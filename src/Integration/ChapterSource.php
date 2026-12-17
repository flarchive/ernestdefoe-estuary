<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Integration;

use ErnestDefoe\Anthology\Chapter;
use ErnestDefoe\Anthology\Covers;
use ErnestDefoe\Anthology\Series;
use ErnestDefoe\Estuary\Discussions\VisibleDiscussions;
use ErnestDefoe\Estuary\Feed\Entry;
use ErnestDefoe\Estuary\Source\ClaimsDiscussions;
use ErnestDefoe\Estuary\Source\QuerySource;
use ErnestDefoe\Estuary\Text;
use Flarum\Discussion\Discussion;
use Flarum\Http\SlugManager;
use Flarum\Http\UrlGenerator;
use Flarum\Post\CommentPost;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * New chapters: a discussion filed under an Anthology series, by the time it was added, with the
 * series and its place in it. The chapter's discussion never shows a second time as a plain
 * discussion; turn this source off in the admin to show only new series.
 */
class ChapterSource extends QuerySource implements ClaimsDiscussions
{
    /** The most chapters of one series read to number the page's chapters. */
    private const NUMBER_CAP = 500;

    public function __construct(
        private readonly VisibleDiscussions $discussions,
        private readonly Covers $covers,
        private readonly SlugManager $slugs,
        private readonly UrlGenerator $url,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'anthology-chapters';
    }

    public function label(): string
    {
        return $this->translator->trans('ernestdefoe-estuary.lib.sources.anthology_chapters');
    }

    public function icon(): string
    {
        return 'fas fa-bookmark';
    }

    public function color(): ?string
    {
        return '#b05f8a';
    }

    public function available(User $actor): bool
    {
        return $actor->hasPermission('anthology.view');
    }

    /**
     * Every chapter in order; who may see which is keep()'s job, on a window's ids. As one subquery
     * MySQL ran it per row: 15 s at 20,000 discussions.
     *
     * @return Builder<Chapter>
     */
    protected function query(User $actor): Builder
    {
        return Chapter::query();
    }

    /**
     * Both halves must hold: the chapter's discussion is one the feed may show, and its series is one
     * the actor may see.
     *
     * @param list<int> $ids
     * @return array<int, true>
     */
    protected function keep(User $actor, array $ids): array
    {
        $readable = array_keys($this->readable($ids, $actor));
        if ($readable === []) {
            return [];
        }

        $seriesOf = Chapter::query()->whereIn('anthology_chapters.discussion_id', $readable)->pluck('anthology_chapters.series_id', 'anthology_chapters.discussion_id');
        $visible = [];
        foreach (Series::query()->whereVisibleTo($actor)->whereIn('anthology_series.id', $seriesOf->unique()->values()->all())->pluck('anthology_series.id') as $id) {
            if (is_numeric($id)) {
                $visible[(int) $id] = true;
            }
        }

        $keep = [];
        foreach ($seriesOf as $discussionId => $seriesId) {
            if (is_numeric($seriesId) && isset($visible[(int) $seriesId])) {
                $keep[(int) $discussionId] = true;
            }
        }

        return $keep;
    }

    protected function publishedColumn(): string
    {
        return 'anthology_chapters.created_at';
    }

    public function claimedDiscussionIds(): QueryBuilder
    {
        return Chapter::query()->select('anthology_chapters.discussion_id')->toBase();
    }

    public function present(array $items, User $actor): array
    {
        $chapters = $this->collect($items, Chapter::class);
        $ids = $chapters->keys()->all();
        $numbers = $this->numbers($chapters, $actor);

        $discussions = Discussion::query()->whereIn('discussions.id', $ids)->with('firstPost')->get()->keyBy('id');
        $series = Series::query()->whereIn('anthology_series.id', $chapters->pluck('series_id')->unique()->values()->all())->get()->keyBy('id');

        $type = $this->translator->trans('ernestdefoe-estuary.lib.types.chapter');
        $entries = [];
        foreach ($chapters as $id => $chapter) {
            $discussion = $discussions->get($id);
            $book = $series->get($chapter->series_id);
            if (! $discussion instanceof Discussion || ! $book instanceof Series) {
                continue;
            }
            $first = $discussion->firstPost;

            $entries[$id] = new Entry(
                source: $this->key(),
                id: (int) $id,
                publishedAt: self::stamp($chapter->created_at),
                type: $type,
                title: (string) $discussion->title,
                url: $this->url->to('forum')->route('discussion', ['id' => $this->slugs->forResource(Discussion::class)->toSlug($discussion)]),
                userId: $discussion->user_id !== null ? (int) $discussion->user_id : null,
                excerpt: $first instanceof CommentPost && $first->hidden_at === null ? Text::excerptFromPost($first->parsed_content) : null,
                imageUrl: $this->covers->url($book),
                context: isset($numbers[$id])
                    ? $this->translator->trans('ernestdefoe-estuary.lib.chapter_of', ['number' => $numbers[$id], 'series' => (string) $book->title])
                    : $this->translator->trans('ernestdefoe-estuary.lib.chapter_in', ['series' => (string) $book->title]),
            );
        }

        return $entries;
    }

    /**
     * Each chapter's number as Anthology shows it to this reader: its place among the series'
     * chapters they can read, by position then id. A hidden chapter is never counted, so a number
     * can't hint that one exists. Ids only, each series read up to its own furthest chapter on the
     * page, in two queries. Past NUMBER_CAP ids per series on the page, the page gets no numbers
     * (each entry then names just its series): reading stays bounded however long a series is.
     *
     * @param \Illuminate\Database\Eloquent\Collection<int, Chapter> $chapters
     * @return array<int, int>
     */
    private function numbers(\Illuminate\Database\Eloquent\Collection $chapters, User $actor): array
    {
        $upTo = [];
        foreach ($chapters as $chapter) {
            $series = (int) $chapter->series_id;
            $upTo[$series] = max($upTo[$series] ?? 0, (int) $chapter->position);
        }

        // One query for every series on the page, each up to its own furthest chapter.
        $cap = self::NUMBER_CAP * count($upTo);
        $found = Chapter::query()
            ->where(function (Builder $q) use ($upTo) {
                foreach ($upTo as $series => $position) {
                    $q->orWhere(fn (Builder $one) => $one->where('anthology_chapters.series_id', $series)->where('anthology_chapters.position', '<=', $position));
                }
            })
            ->orderBy('anthology_chapters.position')->orderBy('anthology_chapters.discussion_id')
            ->limit($cap + 1)
            ->toBase()->get(['anthology_chapters.discussion_id', 'anthology_chapters.series_id']);
        if ($found->count() > $cap) {
            return [];
        }

        $rows = [];
        foreach ($found as $row) {
            if (is_numeric($row->series_id ?? null) && is_numeric($row->discussion_id ?? null)) {
                $rows[(int) $row->series_id][] = (int) $row->discussion_id;
            }
        }

        $readable = $this->readable(array_merge(...array_values($rows)), $actor);
        $numbers = [];
        foreach ($rows as $ids) {
            $count = 0;
            foreach ($ids as $id) {
                if (isset($readable[$id])) {
                    $numbers[$id] = ++$count;
                }
            }
        }

        return $numbers;
    }

    /**
     * The discussions among $ids the feed may show the actor, as a set: one primary-key query.
     *
     * @param list<int> $ids
     * @return array<int, true>
     */
    private function readable(array $ids, User $actor): array
    {
        $readable = [];
        foreach ($ids === [] ? [] : $this->discussions->query($actor)->whereIn('discussions.id', $ids)->pluck('discussions.id') as $id) {
            if (is_numeric($id)) {
                $readable[(int) $id] = true;
            }
        }

        return $readable;
    }
}
