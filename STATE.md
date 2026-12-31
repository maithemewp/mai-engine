# State
Updated: 2026-12-31 by Claude

## Now
- **2.42.0-beta.8 is out (2026-12-31):** `beta` at `ebaf91a80`. Over beta.7 it adds only the self-deactivation fix.
- **Self-deactivation fix (2026-12-31, `61ccb5075`, in beta.8):** `mai_load_files()` used to hook `mai_deactivate_plugin` on `admin_init` for any admin request where `genesis()` or `mai-engine` theme support was missing, so a moment like admin-ajax during an update turned the plugin off for good. A client site lost its styling twice this way, same hour of day, until an admin opened the dashboard. Now it deactivates only on `after_switch_theme` or a normal load of `plugins.php`. Unit tests in `SelfDeactivateTest`. The real trigger on that site is unconfirmed: the client is running a logging mu-plugin and will send the lines after the next break.
- **2.42.0-beta.7 is out (2026-12-28):** `beta` at `8c38ba455`. Over beta.6 it adds the PHP guard and the blank Meta key fix. The browser target moved to 2026-12-28 with no CSS change.
- **Blank Meta key fix (2026-12-28, in beta.7):** a post grid set to Order By "Meta Value Number" with no Meta key now sorts by date in `Mai_Grid::get_post_query_args()`. WordPress already fell back to date, but ElasticPress sent the bad sort to its server and got a 400. Views and Trending are set later by mai-analytics' filter and are unaffected.
- **PHP guard (2026-12-28, in beta.7):** below PHP 8.1, `mai-engine.php` returns before loading anything and admins get a notice. Checked on PHP 7.4.33 with stubbed WordPress functions, not on a full site. PHP still defines the `Mai_Engine` class when the guard bails, so `class_exists( 'Mai_Engine' )` stays true. Harmless today: the plugins that check it carry the same guard at 8.1 or higher, except mai-sellers-json, which only uses it for menu placement.
- **ACF Pro 6.8.13.1 is on `develop` (`c2dc1ef3a`, pushed 2026-12-15),** with wp-dismiss-notice 0.3.8 and composer/installers v2.4.0 (metadata only). 6.8.13 is a big security release; 6.8.13.1 fixes `wp_kses()` mangling field HTML on WP 7.2. Production 2.41.3 still ships 6.8.12. Deployable check OK, unit 307 and integration 932 pass, a Content Area opens clean in the editor on local-site-a. The autoloader was dumped without `--optimize`: the optimized dump adds classmap entries pointing at the gitignored `vendor/composer/installers/`, unlike every earlier commit.
- **2.41.3 is released (2026-12-13):** GitHub release `2.41.3` on `master` at `7f3bfc697`, a hotfix from 2.41.2. `mai_widgets_editor_help_tab()` called `add_help_tab()` on a null screen, because core fires `load-widgets.php` inside `wp_ajax_save_widget()`, so every classic widget save fataled and spun forever (seen on a production site). Merged back into `develop` at `e4e791797`. `npm run release` stopped at gulp (no node_modules in the worktree), which was harmless: the release touched no JS, CSS or Composer files.
- **2.42.0-beta.5 is out (2026-12-15):** `beta` and `develop` at `8b984d2c9`. Over beta.4 it adds the 2.41.3 widget save fix and ACF Pro 6.8.13.1. Browser target moved to 2026-12-15 with no CSS change. Mike chose to soak beta.5, then release 2.42.0, rather than hotfix ACF onto 2.41.x.
- **Mai AI Pack removed (2026-12-16, `46f21bac1`, on `develop` after beta.5):** no longer a product, so the Mai Theme menu link, Customizer section and Mai Plugins card are gone. Ships with 2.42.0.
- **2.42.0-beta.4 is out (2026-12-08):** `develop` and `beta` on GitHub at `5508658cd`. On top of beta.3 it carries the grid cache fix (`fd478653f`: core no longer files a list the grid cache served, so meta-sorted grids such as Trending rebuild in the new order; confirmed by the mai-analytics session on a Redis site, 0 extra queries on a hit), PHPStan at level 5 from the `tests/` project (`composer stan`, baseline 294), fleet `.gitignore` anchors and the `config.platform.php` 8.1 pin.
- beta.3 (`92288acdd`) carried the grid pagination work and the Node build. The 2.43.0 lines were folded into 2.42.0, which never reached production (latest release 2.41.2).
- The Node build: spec `docs/specs/2026-12-07-build-script.md`, plan `docs/plans/2026-12-07-build-script.md`.
- gulp, Parcel and about 1,900 packages are replaced by `bin/build.mjs` (Sass via sass-embedded, PostCSS, esbuild), `bin/browser-target.mjs` and `bin/create.mjs`. Tests in `tests/build`; CI rebuild check in `.github/workflows/build.yml`.
- Asset paths are unchanged. Built CSS and JS changed once, accepted by Mike (including `:is()` folding). `npm audit` 0, 51 packages.
- Visual check on local-site-a: 48 page, width and theme pairs on three Mai themes, 0 px changed. Editor block filters register; minified front-end JS runs with no errors.
- Grid pagination (Numeric, Previous / Next, Load More with real page URLs) and disabled Previous / Next are on `develop` and pushed (`cc113e9d8`). Specs `docs/specs/2026-12-06-grid-pagination.md` and `docs/specs/2026-12-07-pagination-disabled-prev-next.md`.
- Repo conventions now live in `AGENTS.md` (`CLAUDE.md` links to it). `.distignore` and `.gitattributes` match the fleet source.

## Next
1. Beta soak for 2.42.0-beta.8. Mike decides when 2.42.0 goes to production. Version bump and tag only on his word.
2. The plugin check flags mai-engine's PHPStan setup as non-standard (it runs from `tests/` because the root install needs the ACF license). Phase 2 of the mai-plugins spec gives mai-engine its own PHPStan item.
3. Mike decides on the grid focus ring (in `TODO.md`). Today a focused grid shows the theme's faint 1px grey outline.
4. Done 2026-12-15 on beta.5: archive Load More on a CPT archive (tourism-site-a, `mai_location`) and the FacetWP fallback and pager with disabled Previous / Next (sports-site-d's local copy, FacetWP turned on briefly). Both pass, all settings restored. Note: any active FacetWP turns archive Load More off on every archive, not only faceted ones (`mai_is_archive_load_more()`).
5. After the release: mai-reactions and mai-collections add their `should_count` callbacks; the Mai Load More sweep (delete the plugin, purge page caches and CDN, check child themes for `button.mai-load-more`, archive the repo).

## Blocked / waiting on
- mai-performance-media: with a grid's Image Loading set to Eager, grid page 2 still gets eager images. Suggested fix: `MaiEntryLoading::get_loading()` returns `lazy` when entry args carry `pagination_page` above 1.
- Test content left on local-site-a: posts 467 to 476, pages 477 to 484.
- Browser target pinned to `baseline widely available on 2026-12-08`.

## Verify
- `npm run build` twice, then `git status` is clean. Then `npm run test:build` and `npm audit`.
- `composer test-unit` (307, 11 skipped), then `composer test-integration -- --order-by=random` (930).
- Deployable check, as three commands: `git worktree add --detach /tmp/tp-guard HEAD`, then `php vendor/bin/deployable-guard check --root=/tmp/tp-guard`, then `git worktree remove --force /tmp/tp-guard`.

## Gotchas
- If `npm run beta` fails after the date step, run `git checkout package.json` before retrying.
- `npm run beta` ends with `composer install`, which fails on the stale `composer.lock` after everything is pushed. The release is done by then; the local tree keeps the no-dev autoloader.
- Built CSS for plugins and themes not on local-site-a (WooCommerce, LearnDash, EDD and others) was not checked on screen.
- local-site-a is shared with other sessions; content can change during a screenshot run.
- The integration harness cannot run `Mai_Grid::render()` and does not load Genesis. Test grids through `get_query()`; check markup on a local site.
- Switching themes on a Mai site runs `mai_default_theme_settings()`, which resets `posts_per_page` and `genesis-settings`. Back up options first and restore after.
- Genesis `genesis_attr()` drops falsy attribute values, so a bare data attribute must be `true`. Guard `get_attribute()` reads with `is_string()`.
- The pre-commit hook rejects client plugin and site names, even in docs. Run `wp` against local sites from `/tmp`; stand-ins are in `docs-local/site-key.md`.
- Never `wp cache flush` on Redis sites; use `mai_cache( 'grid' )->flush()` through `wp eval`.
- Never run two integration runs at once. Never commit a with-dev autoloader: it takes every site down on deploy.
- Never give `.entry-image` a global `aspect-ratio`. `phpcs.xml.dist` errors out; use `php vendor/bin/phpcs --standard=WordPress <file>`.
- Older gotchas and the release flow are in `git show 0f34a094d:STATE.md`.
