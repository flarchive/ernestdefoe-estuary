<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Source;

use Carbon\CarbonInterface;
use ErnestDefoe\Estuary\Feed\Cursor;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A source read from one table with a keyset: `published < t OR (published = t AND id < i)`, newest
 * first, LIMIT n. No OFFSET, so page 50 costs what page 1 does, and with an index on the published
 * column the database reads only n rows. A source whose visibility rule is costly as a subquery can
 * check it afterwards on the window's ids instead (keep()); windows then repeat, growing, until the
 * page is full, bounded by ROUNDS.
 */
abstract class QuerySource implements Source
{
    /** Windows read per fetch at most, growing from the page size to MAX_WINDOW. */
    private const ROUNDS = 8;

    private const MAX_WINDOW = 500;

    /** @var array{0: string, 1: int}|null */
    private ?array $stoppedAt = null;

    /**
     * Only what the feed may show the actor: visible to them AND published. Apply the extension's own
     * visibility scope (whereVisibleTo) and then the published rule, since an owner or a moderator
     * also sees drafts and hidden items through visibility alone.
     *
     * @return Builder<covariant Model>
     */
    abstract protected function query(User $actor): Builder;

    /** The qualified column holding the publication time, e.g. `garage_builds.published_at`. */
    abstract protected function publishedColumn(): string;

    /**
     * The qualified id column (the model's key unless a source says otherwise).
     *
     * @param Builder<covariant Model> $query
     */
    protected function idColumn(Builder $query): string
    {
        return $query->getModel()->getQualifiedKeyName();
    }

    public function fetch(User $actor, ?Cursor $cursor, int $limit): array
    {
        $rows = [];
        $size = $limit;

        for ($round = 0; $round < self::ROUNDS; $round++) {
            $window = $this->window($this->query($actor), $cursor, $size);
            $keep = $this->keep($actor, array_map(fn (array $row) => $row[1], $window));
            $this->stoppedAt = null;

            foreach ($window as $row) {
                if ($keep === null || isset($keep[$row[1]])) {
                    $rows[] = $row;
                    if (count($rows) === $limit) {
                        return $rows;
                    }
                }
            }

            if (count($window) < $size) {
                return $rows;
            }

            // Everything this far was read; go on below the last row, in bigger steps.
            [$at, $id] = $window[count($window) - 1];
            $cursor = new Cursor($at, $this->key(), $id);
            $size = min($size * 2, self::MAX_WINDOW);
            // Not exhausted, but the reading stops here: the feed won't show anything older than
            // this point on this page, so nothing of this source below it can be skipped.
            $this->stoppedAt = [$at, $id];
        }

        return $rows;
    }

    /**
     * Where the last fetch() stopped reading without reaching the end, or null when it read all it
     * needed: [published time, id].
     *
     * @return array{0: string, 1: int}|null
     */
    public function stoppedAt(): ?array
    {
        return $this->stoppedAt;
    }

    /**
     * The visible ids among a window of rows, as a set, when query() leaves visibility to this
     * second step; null when query() already applies it (the default).
     *
     * Use it when the visibility rule is a deep subquery that a database would run once per row
     * (MySQL turns `id IN (visible discussions)` into exactly that): query() then only reads the
     * table in order with the published rule, and this checks a few ids by primary key.
     *
     * @param list<int> $ids
     * @return array<int, true>|null
     */
    protected function keep(User $actor, array $ids): ?array
    {
        return null;
    }

    /**
     * One keyset window: `published < t OR (published = t AND id < i)`, newest first, LIMIT n.
     *
     * @param Builder<covariant Model> $query
     * @return list<array{0: string, 1: int, 2: Model}>
     */
    private function window(Builder $query, ?Cursor $cursor, int $limit): array
    {
        $published = $this->publishedColumn();
        $id = $this->idColumn($query);

        if ($cursor !== null) {
            $after = $cursor->forSource($this->key());
            $query->where(function (Builder $q) use ($published, $id, $cursor, $after) {
                $q->where($published, '<', $cursor->at);
                if ($after !== false) {
                    // Same second: this source comes after the cursor's source in the order, or it is
                    // the cursor's source and the id is lower. $after === null: every id here does.
                    $q->orWhere(function (Builder $q) use ($published, $id, $cursor, $after) {
                        $q->where($published, $cursor->at);
                        if ($after !== null) {
                            $q->where($id, '<', $after);
                        }
                    });
                }
            });
        }

        $column = $this->bareColumn($published);
        $key = $this->bareColumn($id);

        $rows = [];
        foreach ($query->whereNotNull($published)->orderByDesc($published)->orderByDesc($id)->limit($limit)->get() as $model) {
            $value = $model->getAttribute($key);
            $rows[] = [self::stamp($model->getAttribute($column)), is_numeric($value) ? (int) $value : 0, $model];
        }

        return $rows;
    }

    /** A publication time as the feed keeps it: 'Y-m-d H:i:s' in UTC. */
    public static function stamp(mixed $at): string
    {
        if ($at instanceof CarbonInterface) {
            return $at->copy()->utc()->format('Y-m-d H:i:s');
        }

        return is_string($at) ? $at : '';
    }

    /**
     * The items fetch() returned that are of the source's model, keyed by id, as an Eloquent
     * collection ready for eager loading.
     *
     * @template T of Model
     * @param array<int, object> $items
     * @param class-string<T> $class
     * @return \Illuminate\Database\Eloquent\Collection<int, T>
     */
    protected function collect(array $items, string $class): \Illuminate\Database\Eloquent\Collection
    {
        $models = [];
        foreach ($items as $id => $item) {
            if ($item instanceof $class) {
                $models[$id] = $item;
            }
        }

        return new \Illuminate\Database\Eloquent\Collection($models);
    }

    private function bareColumn(string $qualified): string
    {
        $dot = strrpos($qualified, '.');

        return $dot === false ? $qualified : substr($qualified, $dot + 1);
    }
}
