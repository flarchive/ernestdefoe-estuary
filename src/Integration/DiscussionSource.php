<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Integration;

use ErnestDefoe\Estuary\Discussions\VisibleDiscussions;
use ErnestDefoe\Estuary\Feed\Entry;
use ErnestDefoe\Estuary\Source\QuerySource;
use ErnestDefoe\Estuary\Sources;
use ErnestDefoe\Estuary\Text;
use Flarum\Discussion\Discussion;
use Flarum\Http\SlugManager;
use Flarum\Http\UrlGenerator;
use Flarum\Post\CommentPost;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Core discussions, by start time, minus the ones another source shows as its own item. */
class DiscussionSource extends QuerySource
{
    public function __construct(
        private readonly VisibleDiscussions $discussions,
        private readonly Sources $sources,
        private readonly SlugManager $slugs,
        private readonly UrlGenerator $url,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'discussions';
    }

    public function label(): string
    {
        return $this->translator->trans('ernestdefoe-estuary.lib.sources.discussions');
    }

    public function icon(): string
    {
        return 'far fa-comments';
    }

    public function color(): ?string
    {
        return null;
    }

    public function available(User $actor): bool
    {
        return $actor->hasPermission('viewForum');
    }

    /** @return Builder<Discussion> */
    protected function query(User $actor): Builder
    {
        $query = $this->discussions->query($actor);

        foreach ($this->sources->claimingDiscussions() as $source) {
            $query->whereNotIn('discussions.id', $source->claimedDiscussionIds());
        }

        return $query;
    }

    protected function publishedColumn(): string
    {
        return 'discussions.created_at';
    }

    public function present(array $items, User $actor): array
    {
        $discussions = $this->collect($items, Discussion::class);
        $discussions->load('firstPost');

        $type = $this->translator->trans('ernestdefoe-estuary.lib.types.discussion');
        $entries = [];
        foreach ($discussions as $id => $discussion) {
            $first = $discussion->firstPost;
            $count = max(0, (int) $discussion->comment_count - 1);
            $replies = $count > 0 ? [['label' => $this->translator->trans('ernestdefoe-estuary.lib.badges.replies', ['count' => $count])]] : [];

            $entries[$id] = new Entry(
                source: $this->key(),
                id: (int) $discussion->id,
                publishedAt: self::stamp($discussion->created_at),
                type: $type,
                title: (string) $discussion->title,
                url: $this->url->to('forum')->route('discussion', ['id' => $this->slugs->forResource(Discussion::class)->toSlug($discussion)]),
                userId: $discussion->user_id !== null ? (int) $discussion->user_id : null,
                // The opening post's own words, only while it is a visible comment.
                excerpt: $first instanceof CommentPost && $first->hidden_at === null ? Text::excerptFromPost($first->parsed_content) : null,
                badges: $replies,
            );
        }

        return $entries;
    }
}
