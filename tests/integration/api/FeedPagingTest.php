<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Tests\integration\api;

use ErnestDefoe\Estuary\Tests\integration\Seeds;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/** The keyset: pages never repeat or skip an entry, even when many share one second across sources. */
class FeedPagingTest extends TestCase
{
    use Seeds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-garage', 'ernestdefoe-estuary');
        $this->prepareDatabase(['users' => [['id' => 3, 'username' => 'author', 'email' => 'author@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => '2026-01-01 00:00:00']]]);
    }

    #[Test]
    public function every_page_size_walks_the_same_order(): void
    {
        $this->app();
        $this->garageCategory();
        for ($i = 1; $i <= 13; $i++) {
            // Two seconds only, shared by both sources.
            $this->discussion($i, $i % 2 ? '2026-04-01 12:00:00' : '2026-04-01 12:00:01');
            $this->build($i, $i % 3 ? '2026-04-01 12:00:00' : '2026-04-01 12:00:01');
        }

        $all = $this->feedIds(null, [], 50);
        $this->assertCount(26, $all);
        $this->assertSame(array_unique($all), $all);

        foreach ([1, 4, 7, 25] as $limit) {
            $this->assertSame($all, $this->feedIds(null, [], $limit), "page[limit]=$limit");
        }

        // Newest second first; within it the source key descending (garage before discussions), ids descending.
        $this->assertSame(['garage-12', 'garage-9', 'garage-6', 'garage-3', 'discussions-12'], array_slice($all, 0, 5));
    }
}
