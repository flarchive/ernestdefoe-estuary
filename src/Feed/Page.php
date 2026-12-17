<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Feed;

final class Page
{
    /**
     * @param list<Entry> $entries
     * @param Cursor|null $next where the next page starts, null on the last page
     */
    public function __construct(public readonly array $entries, public readonly ?Cursor $next)
    {
    }
}
