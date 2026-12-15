# mai-engine: project rules

The plugin that powers Mai child themes. Where the work stands right now is in `STATE.md`; this file holds the rules that stay true.

Follow the `mai-plugin-conventions` skill for layout, shared files and how the plugin is checked.

## Deploys ship the tree as-is

Sites get this repo's files exactly as committed: `vendor/` and the built `assets/css` and `assets/js/min` are committed, and nothing builds on the server.

- Never commit a with-dev composer autoloader. It takes every site down on deploy. Update vendored packages only in a clean worktree with `composer dump-autoload --no-dev --optimize`, then run the deployable check (below). The main tree's own `composer.lock` is stale.
- Never change a built asset's path or file name. Caching plugins exclude assets by path, and a moved file silently breaks those exclusions. A redundant-looking `min/x.min.js` is load-bearing.
- Never edit files in `assets/css` or `assets/js/min` by hand. Change the source in `assets/scss` or `assets/js` and rebuild.

## Building assets

Node comes from `.nvmrc` (`nvm use`), then `npm ci`. Nothing is installed globally.

- `npm run build` builds everything; `build:css` and `build:js` build one side; `npm run watch` (or `npm start`) rebuilds on change.
- `bin/build.mjs` is the whole build: Sass, then PostCSS (sort media queries, autoprefixer, cssnano, combine and discard duplicates, rem conversion for theme and plugin stylesheets), and esbuild for JS. A new stylesheet in `assets/scss/themes/` or `assets/scss/plugins/` builds without editing the script; an `_partial.scss` there never becomes an output.
- A clean rebuild must match the committed files byte for byte. Check with `npm run build` twice, then `git status` is clean. The `Build check` workflow does the same on every push.
- The browser target in `package.json` is `baseline widely available on YYYY-MM-DD`, pinned so a rebuild never drifts. `npm run beta` and `npm run release` move it to the day they run, and the CSS it changes lands in the same commit.
- `npm run icons` refreshes only the Font Awesome icons already committed in `assets/svg`. Add a new icon by copying its SVG in once.

## Releases

- Never change the plugin version (header and constant) unless Mike says so, and never push a tag without his yes for that release.
- Beta: bump `mai-engine.php` and add the `CHANGES.md` section first, because `npm run beta` does neither. If it fails after the date step, run `git checkout package.json` before retrying.
- Production needs an `X.Y.Z` git tag with no `v` prefix. `npm run release` does not tag.
- In `CHANGES.md`, each Added, Changed or Fixed group lists plain lines first, then tagged lines (`[Developers]`, then `[Security]`).

## Tests and checks

- `composer test-unit`, then `composer test-integration -- --order-by=random`. Never run two integration runs at once: a targeted run reinstalls the shared test DB.
- `npm run test:build` for the build.
- `composer stan` runs PHPStan (level 5, baseline in `phpstan-baseline.neon`) from the `tests/` Composer project, not the fleet's root setup, because a root `composer install` needs the ACF Pro license and private repos that CI has no secrets for.
- Deployable check, as three commands: `git worktree add --detach /tmp/tp-guard HEAD`, then `php vendor/bin/deployable-guard check --root=/tmp/tp-guard`, then `git worktree remove --force /tmp/tp-guard`.
- The integration harness cannot run `Mai_Grid::render()` and does not load Genesis, and it never loads `lib/functions/deprecated.php`. Test grids through `get_query()` and pure builders; check markup on a local site.
- `phpcs.xml.dist` errors out (`minimum_supported_version`); `php vendor/bin/phpcs --standard=WordPress <file>` works.

## Gotchas

- The pre-commit hook rejects client plugin and site names, even in docs. Use placeholders such as `local-site-a`. Run `wp` against local sites from `/tmp`.
- Switching themes on a Mai site runs `mai_default_theme_settings()`, which resets `posts_per_page` and `genesis-settings`. Back up options before a theme check and restore them after.
- Never `wp cache flush` on Redis sites; use `mai_cache( 'grid' )->flush()` through `wp eval`. `wp redis enable` also flushes all of Redis.
- `render_block` filters run on the front end only, never in the editor canvas.
- Genesis `genesis_attr()` drops falsy attribute values, so a bare data attribute must be `true`, not `''`. `get_attribute()` can return `null` or `true`; guard every read with `is_string()`.
- `WP_Term_Query` builds `"$orderby $order"`, so never append a direction to a term `orderby` clause.
- Grid page links and Load More use `mai_get_grid_page_url()`, which builds from `home_url()`. Never build them from the raw request host.
- Never give `.entry-image` a global `aspect-ratio`, not even `auto`. A lazy `sizes="auto"` image collapses.
- ACF block inspector JS must subscribe to `new_field` and `remount`, not the legacy `ready_field/key=X`.
