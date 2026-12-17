# Estuary

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/ernestdefoe/estuary.svg)](https://packagist.org/packages/ernestdefoe/estuary)

A [Flarum 2](https://flarum.org) extension. One chronological feed of everything your community publishes: new discussions, and new content from your other extensions, newest first, with a filter for each kind.

![The feed](https://raw.githubusercontent.com/ernestdefoe/estuary/1.0.0/screenshots/feed.png)

## What it does

- **One feed.** The Feed page (`/feed`, linked in the sidebar under All Discussions) mixes new discussions with what your other extensions publish, in the order it was published. Each entry keeps its own kind, title, author, date, picture and short description, and links to its own page. Nothing is turned into a discussion.
- **Filters.** A chip per kind (Discussions, Builds, Courses, Calls, Series, Chapters). Tap one to show only that kind, tap more to combine them, or "All". The choice stays in the address (`/feed?type=garage,syllabus`), so a filtered feed can be shared.
![Builds and courses only, dark](https://raw.githubusercontent.com/ernestdefoe/estuary/1.0.0/screenshots/feed-filtered-dark.png)

![On a phone](https://raw.githubusercontent.com/ernestdefoe/estuary/1.0.0/screenshots/phone.png) ![On a phone, dark](https://raw.githubusercontent.com/ernestdefoe/estuary/1.0.0/screenshots/phone-dark.png)

- **Your home page, if you like.** Choose "Feed" under Basics, Home page. All Discussions stays at `/all`.
- **Only what each visitor may see.** Every kind is read through its own extension's permission rules, on every page, so nothing private, hidden, unapproved, in draft or in a tag the visitor can't open ever shows, and a deleted item is gone at once. A moderator's feed shows published content only, too.
- **New, not edited.** Entries sort by when the item was first published. Editing a build or changing a call's status updates its entry; it never moves it to the top.

### What it shows from each extension

All optional; each kind appears only while its extension is enabled.

| Extension | Entry | Sorted by | Shows |
| --- | --- | --- | --- |
| Discussions | each discussion | start time | opening words, reply count |
| [Garage](https://github.com/ernestdefoe/garage) | each published build | publish time | photo, tagline, category, stage |
| [Syllabus](https://github.com/ernestdefoe/syllabus) | each published course | publish time | cover, summary, level |
| [Callboard](https://github.com/ernestdefoe/callboard) | each call | posting time | kind of call, summary, status, paid or volunteer, end date, skills |
| [Anthology](https://github.com/ernestdefoe/anthology) | each new series, each new chapter | start time / when it was added | cover, description, status; "Chapter 3 of …" |

- A Callboard call's comments discussion and an Anthology chapter's discussion don't show again as plain discussions.
- Only open and in-discussion calls that haven't ended show, unless you keep ended ones (a setting). A call a moderator hid never shows. Who is interested in a call is never shown.
- A series shows once it has a chapter the visitor can read.
- With Flarum Approval, discussions waiting for approval stay out. With Tags, discussions in a tag hidden from All Discussions stay out.

## Install

```sh
composer require ernestdefoe/estuary
```

Then enable it in your admin panel under Extensions.

## Update

```sh
composer update ernestdefoe/estuary
php flarum cache:clear
```

## Settings

![Sources in the admin](https://raw.githubusercontent.com/ernestdefoe/estuary/1.0.0/screenshots/admin-sources.png)

- **Sources**: turn each kind on or off, choose which filters start selected, and put them in order. A kind from an extension you enable later starts on, at the end.
- **Entries per page**: 20 by default, up to 50.
- **Keep ended Callboard calls in the feed**: off by default.

## For developers: add your own kind

An extension adds a source with an extender, wrapped so it only runs while Estuary is enabled. Extend `ErnestDefoe\Estuary\Source\QuerySource`: give it a key, a label and icon, a query that applies **your own visibility rule plus your "published" rule**, the column holding the publication time, and `present()`, which turns the page's items into entries (load what they need once for all of them).

```php
(new Flarum\Extend\Conditional())->whenExtensionEnabled('ernestdefoe-estuary', fn () => [
    (new ErnestDefoe\Estuary\Extend\Feed())->source(MySource::class),
]),
```

List `ernestdefoe/estuary` in your composer.json `suggest` and `extra.flarum-extension.optional-dependencies`. If your items own a discussion, implement `ClaimsDiscussions` so it doesn't show twice. Index your publication column: each page reads it newest-first with a keyset (no OFFSET).

The API is `GET /api/estuary-entries?filter[type]=discussions,garage&page[limit]=20&page[after]=…`, newest first; `meta.next` is the next page's `page[after]`.

## Links

- [Support](https://ernestdefoe.online)
- [Packagist](https://packagist.org/packages/ernestdefoe/estuary)
- [Buy me a coffee](https://buymeacoffee.com/ernestdefoe)
