<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Feed;

/**
 * One feed item as the forum sees it. 🔒 These fields are everything that leaves the server for an
 * item: a source fills them from content the actor may open, and nothing else is serialized.
 */
final class Entry
{
    public ?object $user = null;

    /**
     * @param string $source the source's key
     * @param string $publishedAt 'Y-m-d H:i:s', UTC
     * @param string $type the item's own label ("Course", "New chapter")
     * @param string $url where it lives, absolute
     * @param list<array{label: string, tone?: string}> $badges short facts (stage, status, "Paid");
     *        tone is one of neutral, good, warn, muted
     */
    public function __construct(
        public readonly string $source,
        public readonly int $id,
        public readonly string $publishedAt,
        public readonly string $type,
        public readonly string $title,
        public readonly string $url,
        public readonly ?int $userId = null,
        public readonly ?string $excerpt = null,
        public readonly ?string $imageUrl = null,
        public readonly ?string $context = null,
        public readonly array $badges = [],
    ) {
    }

    public function key(): string
    {
        return $this->source.'-'.$this->id;
    }
}
