<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Integration;

use ErnestDefoe\Anthology\Chapter;
use ErnestDefoe\Anthology\Covers;
use ErnestDefoe\Anthology\Series;
use ErnestDefoe\Estuary\Discussions\VisibleDiscussions;
use ErnestDefoe\Estuary\Feed\Entry;
use ErnestDefoe\Estuary\Source\QuerySource;
use ErnestDefoe\Estuary\Text;
use Flarum\Http\UrlGenerator;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * New Anthology series, by the time they were started. Only a series with at least one chapter the
 * actor may read (and the feed may show): an empty series is a draft, even to its owner.
 */
class SeriesSource extends QuerySource
{
    public function __construct(
        private readonly VisibleDiscussions $discussions,
        private readonly Covers $covers,
        private readonly UrlGenerator $url,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'anthology-series';
    }

    public function label(): string
    {
        return $this->translator->trans('ernestdefoe-estuary.lib.sources.anthology_series');
    }

    public function icon(): string
    {
        return 'fas fa-book';
    }

    public function color(): ?string
    {
        return '#8e5ea2';
    }

    public function available(User $actor): bool
    {
        return $actor->hasPermission('anthology.view');
    }

    /**
     * Every series in order; who may see which is keep()'s job, on a window's ids. As one subquery
     * MySQL ran it per row: 27 s at 20,000 discussions.
     *
     * @return Builder<Series>
     */
    protected function query(User $actor): Builder
    {
        return Series::query();
    }

    /**
     * Series the actor may see (Anthology's rule) that hold at least one chapter the feed may show.
     *
     * @param list<int> $ids
     * @return array<int, true>
     */
    protected function keep(User $actor, array $ids): array
    {
        $visible = Series::query()->whereVisibleTo($actor)->whereIn('anthology_series.id', $ids)->pluck('anthology_series.id')->all();
        if ($visible === []) {
            return [];
        }

        $seriesOf = Chapter::query()->whereIn('anthology_chapters.series_id', $visible)->pluck('anthology_chapters.series_id', 'anthology_chapters.discussion_id');
        $readable = $seriesOf->isEmpty() ? [] : $this->discussions->query($actor)->whereIn('discussions.id', $seriesOf->keys()->all())->pluck('discussions.id')->all();

        $keep = [];
        foreach ($readable as $discussionId) {
            $series = $seriesOf[$discussionId] ?? null;
            if (is_numeric($series)) {
                $keep[(int) $series] = true;
            }
        }

        return $keep;
    }

    protected function publishedColumn(): string
    {
        return 'anthology_series.created_at';
    }

    public function present(array $items, User $actor): array
    {
        $type = $this->translator->trans('ernestdefoe-estuary.lib.types.series');
        $entries = [];
        foreach ($this->collect($items, Series::class) as $id => $series) {
            $entries[$id] = new Entry(
                source: $this->key(),
                id: (int) $series->id,
                publishedAt: self::stamp($series->created_at),
                type: $type,
                title: (string) $series->title,
                url: $this->url->to('forum')->route('anthology.series', ['id' => $series->id.'-'.$series->slug]),
                userId: $series->user_id !== null ? (int) $series->user_id : null,
                excerpt: Text::excerpt($series->description),
                imageUrl: $this->covers->url($series),
                badges: [$series->status === 'complete'
                    ? ['label' => $this->translator->trans('ernestdefoe-estuary.lib.badges.series_complete'), 'tone' => 'good']
                    : ['label' => $this->translator->trans('ernestdefoe-estuary.lib.badges.series_ongoing'), 'tone' => 'neutral']],
            );
        }

        return $entries;
    }
}
