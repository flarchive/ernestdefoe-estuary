<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Tests\unit;

use ErnestDefoe\Estuary\Feed\Cursor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tobyz\JsonApiServer\Exception\BadRequestException;

class CursorTest extends TestCase
{
    #[Test]
    public function it_round_trips(): void
    {
        $cursor = Cursor::decode((new Cursor('2026-12-17 09:30:00', 'anthology-series', 42))->encode());

        $this->assertSame(['2026-12-17 09:30:00', 'anthology-series', 42], [$cursor->at, $cursor->source, $cursor->id]);
    }

    #[Test]
    public function it_says_which_items_of_its_own_second_come_after_it(): void
    {
        $cursor = new Cursor('2026-12-17 09:30:00', 'garage', 7);

        $this->assertSame(7, $cursor->forSource('garage'));
        $this->assertNull($cursor->forSource('discussions'));
        $this->assertFalse($cursor->forSource('syllabus'));
    }

    /** @return iterable<string, array{string}> */
    public static function bad(): iterable
    {
        yield 'not base64 json' => ['not-a-cursor'];
        yield 'wrong shape' => [rtrim(strtr(base64_encode('{"a":1}'), '+/', '-_'), '=')];
        yield 'bad date' => [rtrim(strtr(base64_encode('["yesterday","garage",1]'), '+/', '-_'), '=')];
        yield 'bad key' => [rtrim(strtr(base64_encode('["2026-12-17 09:30:00","Garage!",1]'), '+/', '-_'), '=')];
        yield 'negative id' => [rtrim(strtr(base64_encode('["2026-12-17 09:30:00","garage",-1]'), '+/', '-_'), '=')];
    }

    #[Test]
    #[DataProvider('bad')]
    public function it_refuses_anything_malformed(string $value): void
    {
        $this->expectException(BadRequestException::class);

        Cursor::decode($value);
    }
}
