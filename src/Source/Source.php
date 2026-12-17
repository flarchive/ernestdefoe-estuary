<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Source;

use ErnestDefoe\Estuary\Feed\Cursor;
use ErnestDefoe\Estuary\Feed\Entry;
use Flarum\User\User;

/**
 * One kind of content in the feed: discussions, Garage builds, courses... Register one with
 * `(new \ErnestDefoe\Estuary\Extend\Feed())->source(MySource::class)`; most sources extend
 * QuerySource, which does the paging, rather than implementing this directly.
 *
 * 🔒 A source decides what reaches the feed, so it allow-lists: only content that is published and
 * that the actor may open, and only the fields an Entry carries.
 */
interface Source
{
    /** Unique, lowercase letters, digits and hyphens: `garage`, `anthology-series`. */
    public function key(): string;

    /** The filter chip's label, plural ("Courses"). */
    public function label(): string;

    /** A Font Awesome class for the chip and the badge. */
    public function icon(): string;

    /** A `#rrggbb` accent for the chip and badge, or null for the forum's primary colour. */
    public function color(): ?string;

    /** Whether the actor could see anything from this source at all (a permission check, no query). */
    public function available(User $actor): bool;

    /**
     * The actor's newest items strictly after the cursor in the feed's order (published time
     * descending, then source key descending, then id descending), at most $limit of them, newest
     * first. Each comes back as [published time 'Y-m-d H:i:s' (UTC), id, the item].
     *
     * @return list<array{0: string, 1: int, 2: object}>
     */
    public function fetch(User $actor, ?Cursor $cursor, int $limit): array;

    /**
     * Entries for the items fetch() returned that made the page, keyed by id. Load what they need
     * here, once for all of them: never a query per item.
     *
     * @param array<int, object> $items keyed by id
     * @return array<int, Entry>
     */
    public function present(array $items, User $actor): array;
}
