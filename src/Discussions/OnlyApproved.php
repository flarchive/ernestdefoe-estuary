<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Discussions;

use Flarum\Discussion\Discussion;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/** With flarum/approval: discussions still waiting for approval stay out, moderators' feeds included. */
class OnlyApproved
{
    /** @param Builder<Discussion> $query */
    public function __invoke(Builder $query, User $actor): void
    {
        $query->where('discussions.is_approved', true);
    }
}
