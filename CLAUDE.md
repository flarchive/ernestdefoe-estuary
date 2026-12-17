# Estuary (ernestdefoe/estuary)

Flarum 2 extension, id `ernestdefoe-estuary`, namespace `ErnestDefoe\Estuary\`.
Keep that exact case (capital D) in every psr-4 prefix and `namespace` line: listeners, container bindings and
Composer prefixes match class names letter for letter, and the CI's standards job fails `Ernestdefoe\`.

## What this extension is

One chronological feed (`/feed`, optional home page) of discussions plus what other extensions publish:
Garage builds, Syllabus courses, Callboard calls, Anthology series and chapters. Requested by mabioca
(ernestdefoe.online d/324, post 2732). Free MIT.

Design decisions (keep them):
- **No activity table.** mabioca suggested one; we read the sources live instead, so visibility is
  always the source's own and current (nothing stale, nothing to sync or clean up). Each source is a
  `Source\QuerySource`: its query = the extension's whereVisibleTo + a published-only rule (owners and
  moderators see drafts/hidden through visibility alone). 🔒 Allow-list: an `Feed\Entry` carries only
  its fields.
- **Keyset, never OFFSET.** Order = published DESC, source key DESC, id DESC (total). Each source
  fetches limit+1 after the cursor, `Feed\Feed` merges and cuts. `meta.next` is the next cursor.
- **MySQL trap:** `whereIn(id, <visibility subquery with NOT IN>)` ran per row: Anthology sources took
  27 s / 15 s at 20k discussions. Such sources read their table in order and check visibility on the
  window's ids in `keep()` (QuerySource grows windows, bounded by ROUNDS; `stoppedAt()` makes the
  feed cut the page there so nothing is skipped). Measure with a 20k-row EXPLAIN before adding a source
  with a deep rule (the scratch test lived in the build session's scratchpad: ZzExplainTest).
- Discussions a source owns (`ClaimsDiscussions`: Callboard comment threads, Anthology chapters)
  never show as plain discussions; claims apply while the claiming extension is enabled, even if its
  source is switched off in the admin.
- Integrations for other extensions live here behind `Extend\Conditional`; third parties use
  `Extend\Feed`. Labels are our own locale keys, never another extension's.
- Home page = core's Basics "Home page" list (BasicsPage.homePageItems), no setting of our own.

## First steps after generating

1. Check the names: `extra.flarum-extension.title` in composer.json and the README heading come from the
   repo name (a hyphenated name gives "Estuary"); fix the wording, description, icon and category.
2. `composer install`
3. `cd js && npm ci && npm run build`, then commit `js/dist`. The template's dist was built under the
   template's own id, so CI's "committed js/dist must equal a fresh build" check fails until you do.
4. Push. CI runs on git.ernestdefoe.online: `fj status`, `fj wait`, `fj log <repo> "<job name>"`.

## Workflow

- Work on a branch, push to Forgejo (origin); CI runs every lane (style, standards, PHPStan 8.3-8.5,
  MySQL, MariaDB, PostgreSQL, SQLite with and without a prefix, the JS build). Never open a PR; commit
  subjects `feat:` / `fix:`.
- Run the checks locally first: `composer test:unit`, `DB_DRIVER=sqlite composer test:setup && composer test:integration`
  (confirm the driver in `vendor/flarum/testing/src/integration/tmp/config.php`), `composer analyse:phpstan`,
  and in `js/`: `npm run check-typings && npm run format-check && npm run build`.
- Every new list endpoint gets a query-count test (`ErnestDefoe\FlarumDevKit\AssertsQueryCount`, see
  `tests/integration/api/ItemsQueryCountTest.php`): 1 vs 20 items, guest and admin.
- `screens.json` lists the pages the screenshot matrix captures; add every new page.
- Before the first release: the `ship-check` skill (N+1 pass, lean pass, security audit, the
  all-enabled dev check) and `pre-floxum`.
- Rules and traps: `~/claude-memory/rules.md` (UI checklist, server traps, shipping steps).
