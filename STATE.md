# State
Updated: 2026-12-07 by Claude

## Now
- **Grid pagination and disabled Previous / Next are on `develop`, local only, waiting for Mike's review.** `develop` is 43 commits ahead of `origin/develop` and nothing is pushed. The old `grid-pagination` branch is fully merged into `develop`; work continues on `develop`.
- Grid pagination (Numeric, Previous / Next and Load More with real page URLs, grid page swaps in place): spec `docs/specs/2026-12-06-grid-pagination.md`, plans `docs/plans/2026-12-06-grid-pagination.md` and `docs/plans/2026-12-06-grid-pagination-swap.md`. Reviewed per task and with `/pr-review-toolkit:review-pr`.
- Disabled Previous / Next: spec `docs/specs/2026-12-07-pagination-disabled-prev-next.md`, plan `docs/plans/2026-12-07-pagination-disabled-prev-next.md`. Grids, archives and the FacetWP pager always print Previous and Next; at the ends they are a `span.pagination-disabled` with `role="link"` and `aria-disabled="true"`, styled at half opacity with no hover in `_archive-pagination.scss` (inside `.archive-pagination` and `.facetwp-pager`, so a FacetWP shortcode pager under a grid greys too). Reviewed per task and with `/pr-review-toolkit:review-pr`; its fixes are committed.
- Browser checks on local-site-a for disabled Previous / Next: equal pagination height on page 1, a middle page and the last page at 390 and 1280 wide for grids on two Mai themes and a client child theme, and for archives on two Mai themes. One miss: archive Numeric in the client child theme at 390 wide is 77 / 106 / 77 px (see Blocked). Archive Previous / Next was measured on one Mai theme only. Also checked: opacity 0.5, no hover change, Tab skips it, the accessibility tree shows a disabled link, swaps and Back work, a disabled click makes no request, the editor preview greys only the disabled control.
- `CHANGES.md` has a `2.43.0 (TBD)` section. The plugin version is unchanged.
- **2.42.0-beta.2 is out (2026-11-24):** `develop` and `beta` on GitHub at `8fd30a48f`.

## Next
1. Mike reviews `develop`. Nothing is pushed until he has.
2. Mike decides on the grid focus ring (in `TODO.md`). Today a focused grid shows the theme's faint 1px grey outline.
3. Before release, check archive Load More on a post type archive Genesis renders itself (falls back to Numeric by design, not seen on a page yet). Check the FacetWP pager on a site that runs FacetWP; local-site-a has no FacetWP, so only the tests cover it.
4. Push on his yes. The release that carries it is his call (expected 2.43.0).
5. After the release: mai-reactions and mai-collections add their `should_count` callbacks; the Mai Load More sweep (delete the plugin, purge page caches and CDN, check child themes for `button.mai-load-more`, archive the repo).

## Blocked / waiting on
- Mike's review of `develop`, the "Calls made without Mike" lists in both specs.
- Mike's call on the archive height miss: in a child theme with narrower type, Genesis Numeric fits page 1 and the last page on one row at 390 wide but wraps the middle page (more page numbers). Not caused by the disabled controls. Accept it, or soften the CHANGES line and spec ("keeps its shape").
- mai-performance-media needs a change (not made, out of scope): with a grid's Image Loading set to Eager, a direct visit to grid page 2 still gets eager images and can get `fetchpriority="high"`. It restarts its count on every `.entries` open (`class-mai-entry-loading.php:68-74`, `:154-160`) and its marker overrides the engine's `loading="lazy"` (`class-loading-attributes.php:762-763`). Suggested: in `MaiEntryLoading::get_loading()` return `lazy` when the entry args carry `pagination_page` above 1.
- Test content left on local-site-a: posts 467 to 476, pages 477 to 484.
- Hindsight is off on purpose (`"disabled": true` in `~/.agents/hindsight/coding-agent.json`).

## Verify
- `composer test-unit` (307, 11 skipped), then `composer test-integration -- --order-by=random` (930).
- A clean tree must rebuild byte for byte: `npx gulp build:css` and `npx gulp build:js`, then `git status` shows nothing.
- Deployable check on the committed tree, as three commands: `git worktree add --detach /tmp/tp-guard HEAD`, then `php vendor/bin/deployable-guard check --root=/tmp/tp-guard`, then `git worktree remove --force /tmp/tp-guard`.
- Performance of grid pagination on news-site-a, measured 2026-12-06: Load More and Numeric pages cost the same as a page with no grid within noise; Numeric adds `SQL_CALC_FOUND_ROWS`, about 22 ms of SQL per grid on about 85,000 posts.

## Gotchas
- The integration harness cannot run `Mai_Grid::render()` and does not load Genesis. Test grids through `get_query()` and pure builders; check markup on a local site.
- Genesis Numeric archive pagination prints more page numbers on middle pages (page 4 of 8 shows 1 to 6 and 8), so a narrow theme can wrap a middle page to two rows while page 1 fits one. That is Genesis, not the disabled controls.
- The disabled control is a span, so theme rules on `.archive-pagination a` (background, radius) do not reach it. The FacetWP pager's inline style lists `.facetwp-pager .pagination-disabled` next to `.facetwp-page` for the same reason.
- Switching themes on a Mai site runs `mai_default_theme_settings()`, which resets `posts_per_page` and `genesis-settings`. Back up options before a theme check and restore them after.
- WP_Term_Query builds `"$orderby $order"`, so never append a direction to a term `orderby` clause.
- Genesis `genesis_attr()` drops falsy attribute values, so a bare data attribute must be `true`, not `''`. `get_attribute()` returns `null` or `true` as well as strings; guard every read with `is_string()`.
- Grid page links and Load More use `mai_get_grid_page_url()`, which builds from `home_url()`. Never build them from the raw request host.
- The pre-commit hook rejects client plugin and site names, even in docs. Run `wp` against local sites from `/tmp`; stand-ins are in `docs-local/site-key.md`.
- Never `wp cache flush` on Redis sites; use `mai_cache( 'grid' )->flush()` through `wp eval`. `wp redis enable` also flushes all of Redis.
- In `CHANGES.md`, tagged lines (`[Developers]`, `[Security]`) sit after the plain lines inside each Added, Changed or Fixed group.
- Never run two integration runs at once. A targeted run reinstalls the shared test DB. The harness never loads `lib/functions/deprecated.php`.
- Update vendored packages only in a clean worktree with `composer dump-autoload --no-dev --optimize`, then run deployable-guard. Never commit a with-dev autoloader: it takes every site down on deploy. The main tree's own `composer.lock` is stale.
- Never give `.entry-image` a global `aspect-ratio`, not even `auto`. A lazy `sizes="auto"` image collapses.
- `phpcs.xml.dist` errors out (`minimum_supported_version`); `php vendor/bin/phpcs --standard=WordPress <file>` works.
- How Mai Engine releases, and older gotchas, are in `git show 0f34a094d:STATE.md`.
