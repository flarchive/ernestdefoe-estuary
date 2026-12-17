<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Integration;

use Carbon\Carbon;
use ErnestDefoe\Callboard\Post;
use ErnestDefoe\Estuary\Feed\Entry;
use ErnestDefoe\Estuary\Source\ClaimsDiscussions;
use ErnestDefoe\Estuary\Source\QuerySource;
use ErnestDefoe\Estuary\Text;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Callboard calls, by the time they were posted; a status change updates the entry, never adds one.
 * Never a hidden call (not even for moderators), and only open or in-discussion calls that have not
 * ended, unless the admin keeps ended ones. 🔒 Interest, private notes and who is interested are
 * never read: only the fields below.
 */
class CallboardSource extends QuerySource implements ClaimsDiscussions
{
    private const ACTIVE = ['open', 'discussing'];

    private const MAX_SKILLS = 4;

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly UrlGenerator $url,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'callboard';
    }

    public function label(): string
    {
        return $this->translator->trans('ernestdefoe-estuary.lib.sources.callboard');
    }

    public function icon(): string
    {
        return 'fas fa-thumbtack';
    }

    public function color(): ?string
    {
        return '#c9a227';
    }

    public function available(User $actor): bool
    {
        return $actor->hasPermission('ernestdefoe-callboard.view');
    }

    /** @return Builder<Post> */
    protected function query(User $actor): Builder
    {
        $query = Post::query()->whereVisibleTo($actor)->whereNull('callboard_posts.hidden_at');

        if (! in_array($this->settings->get('ernestdefoe-estuary.callboard_ended'), [true, 1, '1'], true)) {
            $query->whereIn('callboard_posts.status', self::ACTIVE)
                ->where(fn (Builder $q) => $q->whereNull('callboard_posts.expires_at')->orWhere('callboard_posts.expires_at', '>', Carbon::now()));
        }

        return $query;
    }

    protected function publishedColumn(): string
    {
        return 'callboard_posts.created_at';
    }

    /** A call's comments discussion is the call's, not an item of its own. */
    public function claimedDiscussionIds(): QueryBuilder
    {
        return Post::query()->whereNotNull('callboard_posts.discussion_id')->select('callboard_posts.discussion_id')->toBase();
    }

    public function present(array $items, User $actor): array
    {
        $posts = $this->collect($items, Post::class);
        $posts->load('skills');

        $entries = [];
        foreach ($posts as $id => $post) {
            $skills = $post->skills->take(self::MAX_SKILLS)->map(fn ($skill) => ['label' => (string) $skill->name, 'tone' => 'muted'])->values()->all();
            $entries[$id] = new Entry(
                source: $this->key(),
                id: (int) $post->id,
                publishedAt: self::stamp($post->created_at),
                type: $this->typeLabel((string) $post->type),
                title: (string) $post->title,
                url: $this->url->to('forum')->route('callboard.post', ['id' => $post->id.'-'.$post->slug]),
                userId: $post->user_id !== null ? (int) $post->user_id : null,
                excerpt: Text::excerpt($post->summary),
                badges: [...$this->stateBadges($post), ...$skills],
            );
        }

        return $entries;
    }

    private function typeLabel(string $type): string
    {
        return match ($type) {
            'looking' => $this->translator->trans('ernestdefoe-estuary.lib.types.call_looking'),
            'offering' => $this->translator->trans('ernestdefoe-estuary.lib.types.call_offering'),
            'specialist' => $this->translator->trans('ernestdefoe-estuary.lib.types.call_specialist'),
            'project' => $this->translator->trans('ernestdefoe-estuary.lib.types.call_project'),
            default => $this->translator->trans('ernestdefoe-estuary.lib.types.call'),
        };
    }

    /** @return list<array{label: string, tone: string}> */
    private function stateBadges(Post $post): array
    {
        $ended = $post->expires_at !== null && $post->expires_at->isPast();
        $status = match (true) {
            $post->status === 'filled' => ['label' => $this->translator->trans('ernestdefoe-estuary.lib.badges.call_filled'), 'tone' => 'muted'],
            $post->status === 'closed' => ['label' => $this->translator->trans('ernestdefoe-estuary.lib.badges.call_closed'), 'tone' => 'muted'],
            $ended => ['label' => $this->translator->trans('ernestdefoe-estuary.lib.badges.call_ended'), 'tone' => 'muted'],
            $post->status === 'discussing' => ['label' => $this->translator->trans('ernestdefoe-estuary.lib.badges.call_discussing'), 'tone' => 'warn'],
            default => ['label' => $this->translator->trans('ernestdefoe-estuary.lib.badges.call_open'), 'tone' => 'good'],
        };

        $badges = [$status];
        if ($post->compensation === 'paid') {
            $badges[] = ['label' => $this->translator->trans('ernestdefoe-estuary.lib.badges.call_paid'), 'tone' => 'neutral'];
        } elseif ($post->compensation === 'volunteer') {
            $badges[] = ['label' => $this->translator->trans('ernestdefoe-estuary.lib.badges.call_volunteer'), 'tone' => 'neutral'];
        }
        if ($post->expires_at !== null && ! $ended && ! in_array($post->status, ['filled', 'closed'], true)) {
            $badges[] = ['label' => $this->translator->trans('ernestdefoe-estuary.lib.badges.call_until', ['date' => $post->expires_at->isoFormat('ll')]), 'tone' => 'muted'];
        }

        return $badges;
    }
}
