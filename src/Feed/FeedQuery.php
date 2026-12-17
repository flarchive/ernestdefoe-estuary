<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Feed;

/**
 * One request for a page of the feed. Filters fill it; the page is built once, the first time
 * something asks for it (the "more" meta or the results).
 */
final class FeedQuery
{
    /** @var list<string>|null source keys asked for; null = the default chips */
    public ?array $types = null;

    public ?Cursor $after = null;

    private ?Page $page = null;

    /** @param \Closure(self): Page $build */
    public function __construct(public int $limit, private readonly \Closure $build)
    {
    }

    public function page(): Page
    {
        return $this->page ??= ($this->build)($this);
    }
}
