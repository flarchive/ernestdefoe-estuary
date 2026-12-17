<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Source;

use Illuminate\Database\Query\Builder;

/**
 * A source whose items own a discussion (an Anthology chapter, a Callboard call's comments): the
 * discussions source leaves those discussions out, so nothing shows twice.
 */
interface ClaimsDiscussions
{
    /** A one-column query of the discussion ids this source owns, for a `whereNotIn`. */
    public function claimedDiscussionIds(): Builder;
}
