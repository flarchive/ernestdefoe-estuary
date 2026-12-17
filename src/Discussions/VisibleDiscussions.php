<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Discussions;

use Flarum\Discussion\Discussion;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The discussions the feed may show an actor: visible to them (tags, private discussions, every
 * extension's visibility rule), and on top of that never hidden, never private (a personal
 * conversation is not a publication, even to its members) and never caught by a registered
 * constraint (unapproved, in a tag hidden from All Discussions). Visibility alone would show a
 * moderator hidden and unapproved discussions; the feed shows everyone only published ones.
 */
class VisibleDiscussions
{
    /** @param list<callable(Builder<Discussion>, User): void> $constraints */
    public function __construct(private readonly array $constraints)
    {
    }

    /** @return Builder<Discussion> */
    public function query(User $actor): Builder
    {
        $query = Discussion::query()
            ->whereVisibleTo($actor)
            ->whereNull('discussions.hidden_at')
            ->where('discussions.is_private', false);

        foreach ($this->constraints as $constraint) {
            $constraint($query, $actor);
        }

        return $query;
    }
}
