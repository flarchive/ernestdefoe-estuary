<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Tests\integration\api;

use ErnestDefoe\Estuary\Tests\integration\Seeds;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 🔒 The privacy gate: one forum with something of every kind that must NOT reach a feed (private,
 * hidden, unapproved, hidden-tag and restricted-tag discussions; drafts; a hidden call; ended calls;
 * an empty series), read as a guest, as the member who owns the drafts, and as the administrator.
 */
class FeedVisibilityTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use Seeds;

    private const PUBLIC = [
        'anthology-chapters-7', 'callboard-1', 'anthology-series-1', 'syllabus-1', 'garage-1', 'discussions-1',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'flarum-flags', 'flarum-approval', 'ernestdefoe-garage', 'ernestdefoe-syllabus', 'ernestdefoe-callboard', 'ernestdefoe-anthology', 'ernestdefoe-estuary');

        $this->prepareDatabase([
            'users' => [$this->normalUser(), ['id' => 3, 'username' => 'author', 'email' => 'author@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => '2026-01-01 00:00:00']],
            'tags' => [
                ['id' => 1, 'name' => 'Hidden', 'slug' => 'hidden', 'is_hidden' => true, 'position' => 0],
                ['id' => 2, 'name' => 'Staff', 'slug' => 'staff', 'is_restricted' => true, 'position' => 1],
            ],
        ]);
    }

    private function seedForum(): void
    {
        $this->discussion(1, '2026-03-01 10:00:00');
        $this->discussion(2, '2026-03-01 10:01:00', 3, ['is_private' => true]);
        $this->discussion(3, '2026-03-01 10:02:00', 3, ['hidden_at' => '2026-03-02 00:00:00']);
        $this->discussion(4, '2026-03-01 10:03:00', 3, ['is_approved' => false]);
        $this->discussion(5, '2026-03-01 10:04:00');
        $this->discussion(6, '2026-03-01 10:05:00');
        $this->discussion(7, '2026-03-01 10:06:00');
        $this->discussion(8, '2026-03-01 10:07:00');
        $this->database()->table('discussion_tag')->insert([['discussion_id' => 5, 'tag_id' => 1], ['discussion_id' => 6, 'tag_id' => 2]]);

        $this->garageCategory();
        $this->build(1, '2026-03-02 10:00:00');
        $this->build(2, null, 2);

        $this->course(1, 'published', '2026-03-03 10:00:00');
        $this->course(2, 'draft', null);

        $this->call(1, '2026-03-05 10:00:00', 3, ['discussion_id' => 8, 'expires_at' => '2099-01-01 00:00:00']);
        $this->call(2, '2026-03-05 10:01:00', 2, ['hidden_at' => '2026-03-05 11:00:00']);
        $this->call(3, '2026-03-05 10:02:00', 3, ['status' => 'filled']);
        $this->call(4, '2026-03-05 10:03:00', 3, ['expires_at' => '2020-01-01 00:00:00']);

        $this->series(1, '2026-03-04 10:00:00');
        $this->chapter(7, 1, 1, '2026-03-06 10:00:00');
        $this->series(2, '2026-03-04 11:00:00', 2);
    }

    #[Test]
    public function a_guest_sees_only_published_public_content_newest_first(): void
    {
        $this->app();
        $this->seedForum();

        $this->assertSame(self::PUBLIC, $this->feedIds(null));
    }

    #[Test]
    public function a_member_never_sees_their_own_drafts_hidden_call_or_empty_series(): void
    {
        $this->app();
        $this->seedForum();

        $this->assertSame(self::PUBLIC, $this->feedIds(2));
    }

    #[Test]
    public function an_admin_sees_restricted_tags_but_never_private_hidden_unapproved_or_drafts(): void
    {
        $this->app();
        $this->seedForum();

        $this->assertSame([...array_slice(self::PUBLIC, 0, 5), 'discussions-6', 'discussions-1'], $this->feedIds(1));
    }

    #[Test]
    public function ended_calls_show_when_the_admin_keeps_them_but_a_hidden_call_never_does(): void
    {
        $this->setting('ernestdefoe-estuary.callboard_ended', '1');
        $this->app();
        $this->seedForum();

        $ids = $this->feedIds(1, ['type' => 'callboard']);
        $this->assertSame(['callboard-4', 'callboard-3', 'callboard-1'], $ids);
    }

    #[Test]
    public function a_type_filter_narrows_the_feed_and_an_unknown_type_shows_nothing(): void
    {
        $this->app();
        $this->seedForum();

        $this->assertSame(['garage-1', 'discussions-1'], $this->feedIds(null, ['type' => 'garage,discussions']));
        $this->assertSame([], $this->feedIds(null, ['type' => 'nope']));
    }

    #[Test]
    public function a_source_turned_off_in_the_admin_is_gone_and_its_discussions_stay_claimed(): void
    {
        $this->setting('ernestdefoe-estuary.sources', json_encode([['key' => 'anthology-chapters', 'on' => false, 'chip' => true]]));
        $this->app();
        $this->seedForum();

        $this->assertSame(['callboard-1', 'anthology-series-1', 'syllabus-1', 'garage-1', 'discussions-1'], $this->feedIds(null));
    }

    #[Test]
    public function an_entry_carries_only_its_own_fields(): void
    {
        $this->app();
        $this->seedForum();

        $response = $this->send($this->request('GET', '/api/estuary-entries')->withQueryParams(['filter' => ['type' => 'callboard']]));
        $body = json_decode((string) $response->getBody(), true);
        $entry = $body['data'][0];

        $this->assertSame(['source', 'type', 'title', 'url', 'excerpt', 'imageUrl', 'context', 'badges', 'publishedAt'], array_keys($entry['attributes']));
        $this->assertSame('Call 1', $entry['attributes']['title']);
        $this->assertStringEndsWith('/callboard/1-call-1', $entry['attributes']['url']);
        $this->assertSame('users', $entry['relationships']['user']['data']['type']);

        $chapter = json_decode((string) $this->send($this->request('GET', '/api/estuary-entries')->withQueryParams(['filter' => ['type' => 'anthology-chapters']]))->getBody(), true)['data'][0];
        // The test app loads no locale strings, so the label is its key here; the number is checked on a forum.
        $this->assertSame('ernestdefoe-estuary.lib.chapter_of', $chapter['attributes']['context']);
        $this->assertSame('Discussion 7', $chapter['attributes']['title']);
    }

    #[Test]
    public function a_bad_cursor_is_refused(): void
    {
        $response = $this->send($this->request('GET', '/api/estuary-entries')->withQueryParams(['page' => ['after' => 'not-a-cursor']]));

        $this->assertSame(400, $response->getStatusCode());
    }
}
