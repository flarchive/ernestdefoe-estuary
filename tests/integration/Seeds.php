<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Tests\integration;

use Illuminate\Database\ConnectionInterface;

/** Rows for every source, written straight to the tables, with the times the tests choose. */
trait Seeds
{
    abstract protected function database(): ConnectionInterface;

    /** @param array<string, mixed> $extra */
    protected function discussion(int $id, string $at, int $userId = 3, array $extra = []): void
    {
        $this->database()->table('discussions')->insert([
            'id' => $id, 'title' => "Discussion $id", 'slug' => "discussion-$id", 'created_at' => $at, 'user_id' => $userId,
            'comment_count' => 1, 'participant_count' => 1, 'last_posted_at' => $at,
            'last_posted_user_id' => $userId, 'last_post_number' => 1, 'is_private' => false, ...$extra,
        ]);
        $this->database()->table('posts')->insert([
            'id' => $id, 'discussion_id' => $id, 'number' => 1, 'created_at' => $at, 'user_id' => $userId, 'type' => 'comment',
            'content' => "<t><p>Opening words of discussion $id</p></t>", 'is_private' => false,
        ]);
        // Linked once the post exists: MySQL and PostgreSQL check the key.
        $this->database()->table('discussions')->where('id', $id)->update(['first_post_id' => $id, 'last_post_id' => $id]);
    }

    protected function garageCategory(): void
    {
        $this->database()->table('garage_categories')->insert(['id' => 900, 'name' => 'Test bench', 'slug' => 'test-bench']);
    }

    protected function build(int $id, ?string $publishedAt, int $userId = 3): void
    {
        $this->database()->table('garage_builds')->insert([
            'id' => $id, 'user_id' => $userId, 'category_id' => 900, 'title' => "Build $id", 'slug' => "build-$id", 'stage' => 'in_progress',
            'tagline' => "Tagline of build $id", 'published_at' => $publishedAt, 'created_at' => $publishedAt ?? '2026-01-01 00:00:00',
        ]);
    }

    protected function course(int $id, string $status, ?string $publishedAt, int $userId = 3): void
    {
        $this->database()->table('syllabus_courses')->insert([
            'id' => $id, 'user_id' => $userId, 'title' => "Course $id", 'slug' => "course-$id", 'summary' => "Summary of course $id",
            'status' => $status, 'difficulty' => 'beginner', 'published_at' => $publishedAt, 'created_at' => $publishedAt ?? '2026-01-01 00:00:00',
        ]);
    }

    /** @param array<string, mixed> $extra */
    protected function call(int $id, string $at, int $userId = 3, array $extra = []): void
    {
        $this->database()->table('callboard_posts')->insert([
            'id' => $id, 'user_id' => $userId, 'title' => "Call $id", 'slug' => "call-$id", 'summary' => "Summary of call $id",
            'type' => 'looking', 'status' => 'open', 'compensation' => 'paid', 'created_at' => $at, ...$extra,
        ]);
    }

    protected function series(int $id, string $at, int $userId = 3): void
    {
        $this->database()->table('anthology_series')->insert([
            'id' => $id, 'user_id' => $userId, 'title' => "Series $id", 'slug' => "series-$id", 'status' => 'ongoing',
            'last_chapter_at' => $at, 'created_at' => $at,
        ]);
    }

    protected function chapter(int $discussionId, int $seriesId, int $position, string $at): void
    {
        $this->database()->table('anthology_chapters')->insert([
            'discussion_id' => $discussionId, 'series_id' => $seriesId, 'position' => $position, 'created_at' => $at,
        ]);
    }

    /**
     * Every entry's id, following page[after] to the end.
     *
     * @param array<string, string> $filter
     * @return list<string>
     */
    protected function feedIds(?int $actor, array $filter = [], int $limit = 50): array
    {
        $ids = [];
        $after = null;
        do {
            $query = ['page' => ['limit' => (string) $limit] + ($after !== null ? ['after' => $after] : [])] + ($filter ? ['filter' => $filter] : []);
            $response = $this->send($this->request('GET', '/api/estuary-entries', ['authenticatedAs' => $actor])->withQueryParams($query));
            $body = json_decode((string) $response->getBody(), true);
            $this->assertSame(200, $response->getStatusCode(), (string) json_encode($body));
            foreach ($body['data'] as $entry) {
                $ids[] = $entry['id'];
            }
            $after = $body['meta']['next'] ?? null;
        } while ($after !== null);

        return $ids;
    }
}
