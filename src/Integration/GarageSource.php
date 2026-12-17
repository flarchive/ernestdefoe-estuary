<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Integration;

use ErnestDefoe\Estuary\Feed\Entry;
use ErnestDefoe\Estuary\Source\QuerySource;
use ErnestDefoe\Estuary\Text;
use ErnestDefoe\Garage\Build;
use ErnestDefoe\Garage\Storage\Photos;
use Flarum\Http\UrlGenerator;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Garage builds, by the time they were published (editing a build never moves it). */
class GarageSource extends QuerySource
{
    public function __construct(
        private readonly Photos $photos,
        private readonly UrlGenerator $url,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'garage';
    }

    public function label(): string
    {
        return $this->translator->trans('ernestdefoe-estuary.lib.sources.garage');
    }

    public function icon(): string
    {
        return 'fas fa-warehouse';
    }

    public function color(): ?string
    {
        return '#d9822b';
    }

    public function available(User $actor): bool
    {
        return $actor->hasPermission('ernestdefoe-garage.view');
    }

    /** @return Builder<Build> */
    protected function query(User $actor): Builder
    {
        // Garage's own rule, then published only: owners and moderators also see drafts through it.
        return Build::query()->whereVisibleTo($actor)->whereNotNull('garage_builds.published_at');
    }

    protected function publishedColumn(): string
    {
        return 'garage_builds.published_at';
    }

    public function present(array $items, User $actor): array
    {
        $builds = $this->collect($items, Build::class);
        $builds->load('category');

        $type = $this->translator->trans('ernestdefoe-estuary.lib.types.build');
        $entries = [];
        foreach ($builds as $id => $build) {
            $stage = $this->stageLabel((string) $build->stage);
            $entries[$id] = new Entry(
                source: $this->key(),
                id: (int) $build->id,
                publishedAt: self::stamp($build->published_at),
                type: $type,
                title: (string) $build->title,
                url: $this->url->to('forum')->route('garage.build', ['id' => $build->id.'-'.$build->slug]),
                userId: $build->user_id !== null ? (int) $build->user_id : null,
                excerpt: Text::excerpt($build->tagline !== null && $build->tagline !== '' ? $build->tagline : $build->story),
                imageUrl: $this->photos->present($build->photos[0] ?? null)['small'] ?? null,
                context: $build->category?->name,
                badges: $stage !== null ? [['label' => $stage, 'tone' => $build->stage === 'complete' ? 'good' : 'neutral']] : [],
            );
        }

        return $entries;
    }

    private function stageLabel(string $stage): ?string
    {
        return match ($stage) {
            'planning' => $this->translator->trans('ernestdefoe-estuary.lib.badges.garage_planning'),
            'in_progress' => $this->translator->trans('ernestdefoe-estuary.lib.badges.garage_in_progress'),
            'complete' => $this->translator->trans('ernestdefoe-estuary.lib.badges.garage_complete'),
            'for_sale' => $this->translator->trans('ernestdefoe-estuary.lib.badges.garage_for_sale'),
            'retired' => $this->translator->trans('ernestdefoe-estuary.lib.badges.garage_retired'),
            default => null,
        };
    }
}
