<?php

declare(strict_types=1);

/*
 * Estuary for Flarum 2: one chronological feed of discussions and of what other extensions publish
 * (Garage builds, Syllabus courses, Callboard calls, Anthology series and chapters, and any source
 * another extension adds with ErnestDefoe\Estuary\Extend\Feed).
 *
 * Nothing is copied into a table of its own: every page is read from the sources, each through its
 * own visibility rule plus a published-only rule (Source\QuerySource), merged by keyset.
 *
 * String literals only below, never one of our class constants read at load time: it would
 * autoload during boot and fatal every request while a deploy swaps composer's autoload map.
 */

use ErnestDefoe\Estuary\Api\EntryResource;
use ErnestDefoe\Estuary\Api\ForumFields;
use ErnestDefoe\Estuary\Discussions\OnlyApproved;
use ErnestDefoe\Estuary\Discussions\SkipHiddenTags;
use ErnestDefoe\Estuary\EstuaryServiceProvider;
use ErnestDefoe\Estuary\Extend\Feed;
use ErnestDefoe\Estuary\Integration;
use Flarum\Api\Resource\ForumResource;
use Flarum\Extend;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        // The feed page is a lazy chunk, fetched when first opened.
        ->jsDirectory(__DIR__.'/js/dist/forum')
        ->css(__DIR__.'/less/forum.less')
        ->route('/feed', 'estuary'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\ServiceProvider())
        ->register(EstuaryServiceProvider::class),

    new Extend\ApiResource(EntryResource::class),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(ForumFields::class),

    (new Extend\Settings())
        ->default('ernestdefoe-estuary.sources', '[]')
        ->default('ernestdefoe-estuary.per_page', 20)
        ->default('ernestdefoe-estuary.callboard_ended', false),

    (new Feed())
        ->source(Integration\DiscussionSource::class),

    // Each integration only while its extension is enabled; each is listed in composer.json's
    // suggest and optional-dependencies, so it boots first.
    (new Extend\Conditional())
        ->whenExtensionEnabled('flarum-approval', fn (): array => [
            (new Feed())->constrainDiscussions(OnlyApproved::class),
        ])
        ->whenExtensionEnabled('flarum-tags', fn (): array => [
            (new Feed())->constrainDiscussions(SkipHiddenTags::class),
        ])
        ->whenExtensionEnabled('ernestdefoe-garage', fn (): array => [
            (new Feed())->source(Integration\GarageSource::class),
        ])
        ->whenExtensionEnabled('ernestdefoe-syllabus', fn (): array => [
            (new Feed())->source(Integration\SyllabusSource::class),
        ])
        ->whenExtensionEnabled('ernestdefoe-callboard', fn (): array => [
            (new Feed())->source(Integration\CallboardSource::class),
        ])
        ->whenExtensionEnabled('ernestdefoe-anthology', fn (): array => [
            (new Feed())
                ->source(Integration\SeriesSource::class)
                ->source(Integration\ChapterSource::class),
        ]),
];
