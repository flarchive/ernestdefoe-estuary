<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Api;

use ErnestDefoe\Estuary\Feed\Cursor;
use ErnestDefoe\Estuary\Feed\Entry;
use ErnestDefoe\Estuary\Feed\Feed;
use ErnestDefoe\Estuary\Feed\FeedQuery;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractResource;
use Flarum\Api\Resource\Contracts\Listable;
use Flarum\Api\Resource\Contracts\Paginatable;
use Flarum\Api\Schema;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\Guest;
use Tobyz\JsonApiServer\Context as BaseContext;
use Tobyz\JsonApiServer\Exception\BadRequestException;
use Tobyz\JsonApiServer\Pagination\OffsetPagination;
use Tobyz\JsonApiServer\Schema\CustomFilter;

/**
 * The `estuary-entries` type: the feed, read only.
 *
 * GET /api/estuary-entries?filter[type]=discussions,garage&page[limit]=20&page[after]=<cursor>
 *
 * Newest first; `meta.next` is the `page[after]` of the next page, null on the last one. Authors come included. Nothing is stored: every page is read from the sources, each through
 * its own visibility rules, so an item hidden or deleted a second ago is already gone.
 *
 * @extends AbstractResource<Entry>
 */
class EntryResource extends AbstractResource implements Listable, Paginatable
{
    public const MAX_LIMIT = 50;

    public function __construct(
        private readonly Feed $feed,
        private readonly SettingsRepositoryInterface $settings,
    ) {
    }

    public function type(): string
    {
        return 'estuary-entries';
    }

    public function getId(object $model, BaseContext $context): string
    {
        return $model instanceof Entry ? $model->key() : '';
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->defaultInclude(['user'])
                ->meta([
                    Schema\Str::make('next')
                        ->nullable()
                        ->get(fn (BaseContext $context): ?string => $context->query instanceof FeedQuery ? $context->query->page()->next?->encode() : null),
                ]),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('source')->get(fn (Entry $entry) => $entry->source),
            Schema\Str::make('type')->get(fn (Entry $entry) => $entry->type),
            Schema\Str::make('title')->get(fn (Entry $entry) => $entry->title),
            Schema\Str::make('url')->get(fn (Entry $entry) => $entry->url),
            Schema\Str::make('excerpt')->nullable()->get(fn (Entry $entry) => $entry->excerpt),
            // http(s) only, whatever a source hands over.
            Schema\Str::make('imageUrl')->nullable()->get(fn (Entry $entry) => is_string($entry->imageUrl) && preg_match('#^https?://[^\s"<>]+$#i', $entry->imageUrl) === 1 ? $entry->imageUrl : null),
            Schema\Str::make('context')->nullable()->get(fn (Entry $entry) => $entry->context),
            Schema\Arr::make('badges')->get(fn (Entry $entry) => $entry->badges),
            Schema\DateTime::make('publishedAt')->get(fn (Entry $entry) => new \DateTimeImmutable($entry->publishedAt.' UTC')),
            Schema\Relationship\ToOne::make('user')
                ->type('users')
                ->includable()
                ->get(fn (Entry $entry) => $entry->user),
        ];
    }

    public function query(BaseContext $context): object
    {
        $actor = $context instanceof Context ? $context->getActor() : new Guest();
        $page = $context->queryParam('page');
        $page = is_array($page) ? $page : [];

        $query = new FeedQuery(
            $this->limit($page['limit'] ?? null),
            fn (FeedQuery $query) => $this->feed->page($actor, $query),
        );

        if (isset($page['after']) && $page['after'] !== '') {
            $query->after = Cursor::decode(is_string($page['after']) ? $page['after'] : '');
        }

        return $query;
    }

    public function results(object $query, BaseContext $context): iterable
    {
        return $query instanceof FeedQuery ? $query->page()->entries : [];
    }

    /**
     * The feed is paged (by cursor, `page[after]`), so it is Paginatable: Flarum 2.1 refuses `page[...]`
     * on any list that isn't. The Index endpoint has no offset pagination of its own (the feed has no
     * offsets); if one is applied, its limit is taken and its offset refused.
     */
    public function paginate(object $query, OffsetPagination $pagination): void
    {
        if ($pagination->offset > 0) {
            throw (new BadRequestException('The feed pages with page[after], not page[offset]'))->setSource(['parameter' => 'page[offset]']);
        }
        if ($query instanceof FeedQuery) {
            $query->limit = min(self::MAX_LIMIT, max(1, $pagination->limit));
        }
    }

    public function filters(): array
    {
        return [
            CustomFilter::make('type', function (FeedQuery $query, string|array $value): void {
                $keys = is_array($value) ? $value : explode(',', $value);
                $query->types = array_values(array_filter(array_map('trim', array_map('strval', $keys)), fn (string $key) => $key !== ''));
            }),
        ];
    }

    public function sorts(): array
    {
        return [];
    }

    private function limit(mixed $requested): int
    {
        if ($requested === null || $requested === '') {
            $value = $this->settings->get('ernestdefoe-estuary.per_page');

            return max(1, min(self::MAX_LIMIT, is_numeric($value) ? (int) $value : 1));
        }

        if (! is_numeric($requested) || (int) $requested < 1) {
            throw (new BadRequestException('page[limit] must be a positive integer'))->setSource(['parameter' => 'page[limit]']);
        }

        return min(self::MAX_LIMIT, (int) $requested);
    }
}
