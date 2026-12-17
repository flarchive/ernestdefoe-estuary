<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Discussions;

use Flarum\Discussion\Discussion;
use Flarum\Tags\Tag;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** With flarum/tags: discussions in a tag hidden from All Discussions stay out of the feed too. */
class SkipHiddenTags
{
    /** @param Builder<Discussion> $query */
    public function __invoke(Builder $query, User $actor): void
    {
        $query->whereNotIn('discussions.id', function (QueryBuilder $tagged) {
            $tagged->select('discussion_tag.discussion_id')->from('discussion_tag')
                ->whereIn('discussion_tag.tag_id', Tag::query()->where('tags.is_hidden', true)->select('tags.id'));
        });
    }
}
