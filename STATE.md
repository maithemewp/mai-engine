# State
Updated: 2026-12-06 by Claude

## Now
- **Both grid pagination plans are built on branch `grid-pagination`** (from `develop` `922c55baa`), committed locally, not pushed. Spec `docs/specs/2026-12-06-grid-pagination.md`, plans `docs/plans/2026-12-06-grid-pagination.md` and `docs/plans/2026-12-06-grid-pagination-swap.md`. Build ledgers and task reports (git-ignored, local only) in `.superpowers/sdd/`.
- Plan one (Numeric, Previous / Next and Load More with real page URLs, nofollow, noindex on page 2 and later) and plan two (grid Numeric and Previous / Next swap pages in place) were each reviewed per task and with `/pr-review-toolkit:review-pr`, and the confirmed fixes are committed.
- Page swaps: `mai_grid_swaps_pages()` marks grids (`data-mai-swap`), `mai_grid_needs_script()` decides the enqueue, `mai_grid_pagination_reload` keeps full reloads, `mai_load_more_args` has a `page_loaded_text` arg for the announcement. A click fetches the current URL with only that grid's page changed and pushes the URL built when the swap finishes. Back and Forward cancel any pending swap; a failed Back fetch reloads. Archives keep full reloads. Script `assets/js/min/load-more.min.js` is 1985 bytes gzipped (`gzip -c | wc -c`, limit 2048).
- Browser checks on local-site-a: every plan check passes, plus race checks for Back during a pending click and two grids clicked quickly.
- `CHANGES.md` has a `2.43.0 (TBD)` section. The plugin version is unchanged.
- **2.42.0-beta.2 is out (2026-11-24):** `develop` and `beta` on GitHub at `8fd30a48f`.

## Next
1. Mike reviews the branch. Nothing is pushed until he has.
2. Mike decides on the grid focus ring. Today a focused grid shows the theme's faint 1px grey outline.
3. Before release, check noindex on a local site with Rank Math active (Yoast is checked), and archive Load More on a post type archive Genesis renders itself (falls back to Numeric by design, not seen on a page yet).
4. Merge into `develop` on his yes. The release that carries it is his call (expected 2.43.0).
5. After the release: mai-reactions and mai-collections add their `should_count` callbacks; the Mai Load More sweep (delete the plugin, purge page caches and CDN, check child themes for `button.mai-load-more`, archive the repo).

## Blocked / waiting on
- Mike's review of `grid-pagination`, and the "Calls made without Mike" list in the spec.
- mai-performance-media needs a change (not made, out of scope): with a grid's Image Loading set to Eager, a direct visit to grid page 2 still gets eager images and can get `fetchpriority="high"`. It restarts its count on every `.entries` open (`class-mai-entry-loading.php:68-74`, `:154-160`) and its marker overrides the engine's `loading="lazy"` (`class-loading-attributes.php:762-763`). Suggested: in `MaiEntryLoading::get_loading()` return `lazy` when the entry args carry `pagination_page` above 1. Load More appends are already covered by the script.
- Test content left on local-site-a: posts 467 to 476, pages 477 to 484.
- `develop` has local doc commits not on GitHub. Push only with Mike's yes.
- Hindsight is off on purpose (`"disabled": true` in `~/.agents/hindsight/coding-agent.json`).

## Verify
- `composer test-unit` (307, 11 skipped), `composer test-integration -- --order-by=random` (909).
- A clean tree must rebuild byte for byte: `npx gulp build:css` and `npx gulp build:js`, then `git status` shows nothing.
- Deployable check on the committed tree, as three commands: `git worktree add --detach /tmp/tp-guard HEAD`, then `php vendor/bin/deployable-guard check --root=/tmp/tp-guard`, then `git worktree remove --force /tmp/tp-guard`.
- Performance on news-site-a (about 85,000 posts, 12 per page, page cache bypassed with an uncached query arg), measured 2026-12-06, medians of 10:
  - Full page, Redis off: Load More page 1 1089 ms, page 2 1093 ms; Numeric page 1 1119 ms, page 2 1108 ms; a page with no grid 1075 ms.
  - Full page, Redis on: Load More 2604 / 2650 ms, Numeric 2613 / 2611 ms, no grid 2347 ms. The local Redis setup is slower and noisy for every page, grid or not.
  - Grid query alone, caches off: today's query (12 rows) 0.18 to 0.20 ms of SQL; Load More (13 rows) 0.16 to 0.20 ms, page 2 the same. Numeric adds `SQL_CALC_FOUND_ROWS`: 22 ms of SQL, about 24 ms for `get_query()` on page 1 and 2.
- noindex with Yoast active: `noindex, follow` on `?mai-grid-{key}-page=2`; page 1 keeps Yoast's normal index robots.

## Gotchas
- The integration harness cannot run `Mai_Grid::render()`: `entries.php`, `genesis_markup()` and the real `mai_do_entry()` are not loaded (`plugin-loader.php`). Test grids through `get_query()` and pure builders; check markup on a local site.
- WP_Term_Query builds `"$orderby $order"`, so never append a direction to a term `orderby` clause.
- Genesis `genesis_attr()` drops falsy attribute values, so a bare data attribute must be `true`, not `''`. Genesis is not loaded in the integration harness, so `GridPaginationMarkupTest` copies its attribute loop to test the printed markup.
- `get_attribute()` returns `null` or `true` as well as strings; guard every read with `is_string()`.
- Grid page links and Load More use `mai_get_grid_page_url()`, which builds from `home_url()`. Never build them from the raw request host.
- The pre-commit hook rejects client plugin and site names, even in docs. Run `wp` against local sites from `/tmp`; stand-ins are in `docs-local/site-key.md`.
- Never `wp cache flush` on Redis sites; use `mai_cache( 'grid' )->flush()` through `wp eval`. `wp redis enable` also flushes all of Redis.
- In `CHANGES.md`, tagged lines (`[Developers]`, `[Security]`) sit after the plain lines inside each Added, Changed or Fixed group.
- Never run two integration runs at once. A targeted run reinstalls the shared test DB.
- The integration harness never loads `lib/functions/deprecated.php`; tests that need it, or `lib/functions/images.php`, require it in a separate process.
- The main tree's own `composer.lock` (ignored by git) is stale. Refresh it in a worktree, never with `composer update` in the main tree.
- Update vendored packages only in a clean worktree with `composer dump-autoload --no-dev --optimize`, then run deployable-guard. Never commit a with-dev autoloader: it takes every site down on deploy.
- Never give `.entry-image` a global `aspect-ratio`, not even `auto`. A lazy `sizes="auto"` image collapses.
- `phpcs.xml.dist` errors out (`minimum_supported_version`); `php vendor/bin/phpcs --standard=WordPress <file>` works.
- How Mai Engine releases, and older gotchas, are in `git show 0f34a094d:STATE.md`.
