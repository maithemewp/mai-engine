# State
Updated: 2026-12-06 by Claude (grid pagination spec and plan agreed)

## Now
- **Grid pagination and Load More: spec and plan agreed with Mike, build not started.** Spec `docs/specs/2026-12-06-grid-pagination.md`, plan `docs/plans/2026-12-06-grid-pagination.md`, both committed on `develop` locally (not pushed). Mai Post Grid and Mai Term Grid get real page URLs (`?mai-grid-{8 hex}-page=N`) and a Pagination setting (None, Numeric, Previous / Next, Load More). Archive Load More joins the existing Customizer "Entry Pagination Type". Mai Load More gets removed from every site in one sweep after the release, closing its open admin-ajax endpoint. Never-count filters: `mai_post_grid_should_count`, `mai_term_grid_should_count`.
- Coordinated with the Mai Load More session (advises only) and the mai-reactions session, which adds its `should_count` callbacks after the engine ships.
- **2.42.0-beta.2 is out (2026-11-24):** `develop` and `beta` on GitHub at `8fd30a48f`. Beta.1 content and the widget area fixes are described in `git show b20281f8b:STATE.md`.

## Next
1. Build the grid pagination plan in a fresh session on a branch from `develop`, committing per task locally. No push until Mike reviews the branch.
2. Beta soak for 2.42.0, then promote to `master` on Mike's yes; Mike publishes the GitHub Release himself.
3. Then walk `TODO.md` with Mike, one item at a time.

## GitHub batch, on hold until Mike names the time
GitHub actions notify the team, so nothing here fires during the workday or without Mike's say-so. Nothing is queued.

## Blocked / waiting on
- Hindsight is off on purpose (`"disabled": true` in `~/.agents/hindsight/coding-agent.json`).
- `develop` has local doc commits not on GitHub (spec, plan, this file). Push only with Mike's yes.

## Verify
- `composer test-unit` (307, 11 skipped), `composer test-integration -- --order-by=random` (831).
- A clean tree must rebuild byte for byte: `npx gulp build:css` and `npx gulp build:js`, then `git status` shows nothing.
- Deployable check on the committed tree: `git worktree add --detach /tmp/tp-guard HEAD && php vendor/bin/deployable-guard check --root=/tmp/tp-guard; git worktree remove --force /tmp/tp-guard`.

## Gotchas
- The integration harness cannot run `Mai_Grid::render()`: `entries.php`, `genesis_markup()` and the real `mai_do_entry()` are not loaded (`plugin-loader.php:76-97`). Test grids through `get_query()` and pure builders; check markup wiring on a local site.
- `lib/fields/wp-term-query.php` is not loaded in the integration harness yet, so a term `Mai_Grid` fatals there until it is added.
- WP_Term_Query builds `"$orderby $order"`, so never append a direction to a term `orderby` clause.
- The pre-commit hook rejects client plugin and site names, even in docs.
- Never give `.entry-image` a global `aspect-ratio`, not even `auto`. It replaces the ratio a lazy `sizes="auto"` image takes from its attributes and the image collapses.
- The browser target also drives cssnano and Parcel, so a target change touches `blocks.js` too. `package-lock.json` is ignored, so pin tool versions in `package.json`.
- In `CHANGES.md`, tagged lines (`[Developers]`, `[Security]`) sit together inside each Added, Changed or Fixed group.
- Never run two integration runs at once. A targeted run reinstalls the shared test DB.
- `phpcs.xml.dist` errors out (`minimum_supported_version`). `php vendor/bin/phpcs --standard=WordPress <file>` works but flags short arrays everywhere.
- The main tree's own `composer.lock` (ignored by git) is stale. Refresh it in a worktree, never with `composer update` in the main tree.
- Update vendored packages only in a clean worktree with `composer dump-autoload --no-dev --optimize`, then run deployable-guard. Never commit a with-dev autoloader: it takes every site down on deploy.
- The integration harness never loads `lib/functions/deprecated.php`; tests that need it, or `lib/functions/images.php`, require it in a separate process. Global function stubs go in `tests/phpunit/integration/plugin-loader.php`.
- `get_attribute()` returns `null` or `true` as well as strings; guard every read with `is_string()`.
- Run `wp` against local sites from `/tmp`. Never write a client site, server or local `.test` name into this repo (stand-ins in `docs-local/site-key.md`).
- Never `wp cache flush` on Redis sites. Use `mai_cache( 'css' )->flush()` (or `'grid'`) through `wp eval`.
- How Mai Engine releases, and older gotchas, are in `git show 0f34a094d:STATE.md`.
