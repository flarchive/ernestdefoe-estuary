<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Tests\integration\api;

use ErnestDefoe\Estuary\Tests\integration\Seeds;
use ErnestDefoe\FlarumDevKit\AssertsQueryCount;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/** A page costs the same with 1 item of each kind as with 20, each by its own author, guest and admin. */
class FeedQueryCountTest extends TestCase
{
    use AssertsQueryCount;
    use Seeds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'flarum-flags', 'flarum-approval', 'ernestdefoe-garage', 'ernestdefoe-syllabus', 'ernestdefoe-callboard', 'ernestdefoe-anthology', 'ernestdefoe-estuary');
    }

    #[Test]
    public function a_page_does_not_query_per_item(): void
    {
        $this->app();
        $this->garageCategory();

        $counts = $this->assertQueryCountStable(
            seed: function (int $count, int $existing): void {
                for ($i = $existing + 1; $i <= $count; $i++) {
                    $user = 100 + $i;
                    $at = sprintf('2026-05-01 10:%02d:00', $i);
                    $this->database()->table('users')->insert(['id' => $user, 'username' => "author$i", 'email' => "author$i@machine.local", 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => $at]);
                    $this->discussion($i, $at, $user);
                    $this->discussion(1000 + $i, $at, $user);
                    $this->build($i, $at, $user);
                    $this->course($i, 'published', $at, $user);
                    $this->call($i, $at, $user, ['discussion_id' => $i]);
                    $this->series($i, $at, $user);
                    $this->chapter(1000 + $i, $i, 1, $at);
                }
            },
            makeRequest: fn (?int $actor) => $this->request('GET', '/api/estuary-entries', ['authenticatedAs' => $actor])->withQueryParams(['page' => ['limit' => '50']]),
        );

        $this->assertSame(['guest', 'user 1'], array_keys($counts));
        // Six sources (the two Anthology ones check visibility by id afterwards), authors and the actor:
        // 20 as a guest, 25 as the admin (2026-12-17).
        $this->assertLessThanOrEqual(22, $counts['guest']['large']);
        $this->assertLessThanOrEqual(27, $counts['user 1']['large']);
    }
}
