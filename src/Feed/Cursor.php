<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Feed;

use Tobyz\JsonApiServer\Exception\BadRequestException;

/**
 * A position in the feed: the last entry a page showed. The feed's order is published time
 * descending, then source key descending, then id descending, so the order is total and a page never
 * repeats or skips an entry that shares a second with another.
 */
final class Cursor
{
    public function __construct(
        public readonly string $at,
        public readonly string $source,
        public readonly int $id,
    ) {
    }

    public static function fromEntry(Entry $entry): self
    {
        return new self($entry->publishedAt, $entry->source, $entry->id);
    }

    /** Parse `page[after]`; anything malformed is a 400, never a guess. */
    public static function decode(string $value): self
    {
        $json = base64_decode(strtr($value, '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true);

        if (
            ! is_array($data) || count($data) !== 3
            || ! is_string($data[0] ?? null) || preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $data[0]) !== 1
            || ! is_string($data[1] ?? null) || preg_match('/^[a-z0-9-]{1,40}$/', $data[1]) !== 1
            || ! is_int($data[2] ?? null) || $data[2] < 0
        ) {
            throw (new BadRequestException('Invalid page[after] cursor'))->setSource(['parameter' => 'page[after]']);
        }

        return new self($data[0], $data[1], $data[2]);
    }

    public function encode(): string
    {
        return rtrim(strtr(base64_encode((string) json_encode([$this->at, $this->source, $this->id])), '+/', '-_'), '=');
    }

    /**
     * Which of a source's items published in the cursor's own second still come after it: false for
     * none (the source sorts before the cursor's), null for all of them (it sorts after), or an id for
     * "below this id" (it is the cursor's own source).
     */
    public function forSource(string $key): int|false|null
    {
        $order = strcmp($key, $this->source);

        return $order > 0 ? false : ($order < 0 ? null : $this->id);
    }
}
