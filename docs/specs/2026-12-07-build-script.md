# Build assets with a small Node script instead of gulp

Status: agreed (Mike, 2026-12-08)

## Why

Committing `package-lock.json` (cffd75a49) showed GitHub 109 known issues in the engine's build tools: 6 critical, 53 high. None reach sites, because sites get the built CSS and JS, never `node_modules`. But the alerts will keep coming, and the build is heavier than it needs to be: gulp and about 15 gulp plugins, Parcel, an image minifier, and around 20 tools nothing calls (stylelint, eslint, phpcs, phpmd, rtlcss, colorguard, gulp-sass and more). In total 1,952 installed packages.

Mike wants the build modern and simple. A plain `npm audit fix` was tried on 2026-12-07 and rejected: it cleared only 15 issues and changed 15 built files.

## Goals

- `npm audit` on the lockfile reports 0 issues at the time this ships.
- The build is one short script anyone on the team can read top to bottom, driven by one list of outputs.
- Every asset keeps its current path and file name.
- A clean rebuild from the lockfile is byte for byte identical to the committed files, and CI proves it.

## Non-goals

- Leaving Sass. The engine leans on Sass for about 65 `@extend`s of placeholders, about 45 uses of the `mq` mixin, and partial imports across about 150 files. Plain CSS would mean rewriting styles, not tooling.
- Moving from Sass `@import` to `@use`. `@import` is deprecated since Dart Sass 1.80.0 and only removed in Sass 3.0, which has no date. Pin `sass` to `^1` and silence the `import` deprecation. The `@use` move is its own later job.
- A dev server or hot reload inside WordPress.
- Lint tooling (stylelint, eslint, phpcs through gulp). None of it runs today. If lint is wanted later, it comes back on purpose.
- Other repos. Other mai-* plugins with committed lockfiles may show the same alerts; that is separate work.

## Anti-goals

- Changing an asset URL or path. Caching plugins exclude assets by path, and a moved file silently breaks those exclusions.
- Any built CSS file starting with a byte-order mark.
- A build that only works on one machine.

## Approaches considered

Measured in a throwaway test on 2026-12-07 that built the engine's real Sass and JS each way (`/tmp/build-spike`, not kept), plus web research.

- **Plain Node script (chosen).** Sass, PostCSS and esbuild called directly from about 90 lines. 53 packages, 0 audit issues, about 1 second per build, two clean builds byte identical. Meets every requirement with no workarounds.
- **Vite 8.** 60 packages, 0 issues, same speed and output. Needs four workarounds: it rewrites `url()`s in CSS and copies the images (hidden behind a marker hack), it has one PostCSS config per build, its bundler drops or scopes the shared globals in the plain scripts (they must skip it), and the blocks script needs a second build. The workarounds lean on Vite internals that change between majors (Vite 8 swapped its bundler to Rolldown). Its dev server and HMR go unused here.
- **`@wordpress/scripts` (webpack).** What the other 20 mai-* plugins use, for a block or two from `src/`. A poor fit here: about 900 packages, stray `.js`, `.asset.php` and `-rtl.css` files for CSS-only entries that need extra plugins to suppress, one PostCSS config, and the same global-scoping problem as Vite.
- **Slimmed gulp.** Remove the unused tools, keep gulp. Smallest change, but keeps the old plugin chain where most of the alerts come from.

Mike asked for a decision with research behind it; the script was chosen for its fit and for depending only on stable public APIs (`sass.compile`, `postcss().process`, `esbuild.build`).

## What gets built

### The script

- `bin/build.mjs`, an ES module. `npm run build` builds everything; `npm run build:css` and `npm run build:js` build one side; `npm run watch` builds, then rebuilds on change under `assets/scss` and `assets/js`.
- One list of CSS outputs at the top, each with its source, its output path, and whether it gets rem conversion. Theme and plugin stylesheets are discovered from their folders, as today.
- Output paths, exactly as today:
  - `assets/scss/{main,header,page-header,blocks,utilities,footer,load-more,admin,desktop,deprecated,editor,plugins}.scss` to `assets/css/<name>.min.css`.
  - `assets/scss/themes/*.scss` to `assets/css/themes/<name>.min.css`.
  - `assets/scss/plugins/*.scss` to `assets/css/<name>.min.css`.
  - `assets/js/*.js` to `assets/js/min/<name>.min.js`.
  - `assets/js/blocks/blocks.js` to `assets/js/min/blocks.js`.

### CSS steps

Every output: Sass (`style: 'compressed'`, `loadPaths: ['assets/scss']`, `charset: false`, the `import` deprecation silenced), then PostCSS with, in this order: sort media queries, autoprefixer, cssnano, combine duplicated selectors, discard duplicates, then rem conversion where the output gets it.

- **Rem conversion (`postcss-pxtorem`)** on theme stylesheets and on every `assets/scss/plugins/*.scss` file. The current gulp build means to skip advanced-custom-fields and kirki but never has (it compares the file name with `.scss` against a name without it). Today's output is rem for those two, and it stays rem: the dead exclusion is dropped, not fixed.
- **No px conversion.** Today `postcss-rem-to-pixel` turns rem font sizes into px in `editor.min.css` and `plugins.min.css` (the Mai add-ons admin page). Both pages have a 16px root, so rem and px render the same at default browser settings; px only differs for people who set a larger browser font size, and then it ignores their setting. Mike decided on 2026-12-08 to drop the step: those two files keep rem, like the front end. `postcss-rem-to-pixel` (unpublished since 2019, pulls in PostCSS 5) goes.
- **Rem conversion options** stay as today: `rootValue: 16`, `replace: true`, `mediaQuery: false`, and the default font-only `propList` of `postcss-pxtorem`.
- **cssnano** at the current major. Keep `mergeRules` off and `convertValues` off, with the existing comments explaining why (`config.js`). Drop `zindex`, `reduceIdents` and `discardUnused`: they only exist in cssnano's advanced preset, so they never did anything. cssnano 7 and later read options in a different shape from the current config; convert it.
- **No byte-order mark.** `charset: false` on Sass, and the build refuses to write a CSS file that starts with one.
- **No source maps.**

### JS steps

- **Plain scripts:** esbuild, minified one file at a time, no bundling and no output format, so top-level functions stay global. `global.js` defines `maiToggleAriaValues`, which `menus.js` and others call; this must keep working.
- **Blocks script:** esbuild, bundled as an IIFE, JSX through `wp.element.createElement`, replacing Parcel. `assets/js/blocks/layout-settings.js` imports `lodash.assign`; replace its calls with `Object.assign`, which behaves the same there, so the package can go (builder's call, made in review). No source map. Delete the committed `assets/js/min/blocks.js.map`; the new `blocks.js` must not carry a `sourceMappingURL` comment.

### Other gulp jobs

- **Theme scaffolder** (`gulp create --name=x --composer`): becomes `npm run create -- --name=x --composer`, a plain Node script (`bin/create.mjs`) using `node:util` `parseArgs` instead of yargs. It then runs the CSS build, as `gulp create` does today.
- **Icons:** the gulp `svg` task copies Font Awesome's regular and solid SVGs from `node_modules` into `assets/svg/`. Becomes `npm run icons`, run when Font Awesome is updated. `@fortawesome/fontawesome-free` stays.
- **Translations:** `composer i18n` already does the work. `npm run build` no longer runs it; `npm run release` and `npm run beta` call `composer i18n` directly.
- **Image minification:** dropped. It only touched `assets/img`, which rarely changes.

### Packages

Dev dependencies after the change: `sass` (^1), `postcss`, `autoprefixer`, `cssnano`, `postcss-sort-media-queries`, `postcss-combine-duplicated-selectors`, `postcss-discard-duplicates`, `postcss-pxtorem`, `esbuild`, at current versions. Everything else in `devDependencies` goes, along with `gulpfile.js` and `bin/{styles,scripts,images,tasks,watch,i18n,config}.js` (the cssnano and unit settings move into the build script). `browserslist` stays in `package.json`; autoprefixer reads it.

### Browser target

Mike wants a few browser versions back supported, and old ones dropped as they age (2026-12-08). The target stays Baseline widely available, but pinned to a date so a rebuild never changes on its own: `baseline widely available on YYYY-MM-DD`, starting at the day this ships. Undated, browserslist works the target out from today's date, so the CSS would drift between commits and fail the CI rebuild check.

Nobody has to remember to move it. `npm run beta` and `npm run release` set the date to the day they run, before they build, so each release drops browsers that have aged out, and the change ships inside that release's commit. A small script does the edit (`bin/browser-target.mjs` or a step in the build script, builder's choice), and it prints the old and new date so the release log shows it.

### Built output changes once

The newer PostCSS, cssnano and minifier change the built CSS and JS once. Mike accepted this on 2026-12-07, including cssnano folding selectors into `:is()`. Measured in the test: CSS about 9 KB smaller across 48 files; 10 files identical, 10 differ only in formatting, 28 have equivalent rewrites (`:is()` folding, shorthand merging, dropped defaults, declarations kept in source order instead of sorted). JS within about 100 bytes per file. After this change, rebuilds are byte for byte again.

### CI

Add a job (in a new workflow or `deployable.yml`) that runs `npm ci`, `npm run build`, then fails if `git status --porcelain` shows any change. It pins the Node major it uses, and the repo gets an `.nvmrc` with the same major.

### Docs

- `README.md`: replace the gulp sections (global `gulp-cli` install, `gulp`, `gulp build:css`, `gulp build:js`, `gulp create`) with the npm scripts.
- `package.json` `release` and `beta` scripts: `npm run build` plus `composer i18n` in place of `gulp build`.
- `STATE.md` Verify: the clean-rebuild check becomes `npm run build` then `git status`.
- `CHANGES.md`, 2.43.0 section: `Changed: [Developers] Assets build with a short Node script (Sass, PostCSS and esbuild) instead of gulp. Run npm run build or npm run watch.`

## Checks before it ships

- `npm audit` reports 0.
- Two clean builds (`rm -rf node_modules`, `npm ci`, `npm run build`) are byte identical, and match the committed files.
- No built CSS file starts with a byte-order mark. `blocks.js` has no `sourceMappingURL`.
- `global.min.js` still defines `maiToggleAriaValues` as a global, checked by running it.
- The block editor still registers the engine's block filters (`blocks.js`), checked in the editor.
- Visual check on local-site-a (a local burner copy; the build prompt names it, and themes and options may be switched there and restored after), headless, old build against new: the same pages before and after at 1280 and 390 wide, on at least three Mai themes, compared by pixel diff. Pages: home, a post, an archive, the grid test pages, a WooCommerce shop page if active, the block editor with a post open, and the Customizer and an ACF field group screen in admin. Any visible difference is explained or fixed before merge.
- Unit and integration suites still pass. The deployable check still passes.

## Left to the builder

- `sass` or `sass-embedded`, by measured build time.
- How `watch` debounces and reports errors, as long as a Sass error does not stop it.
- Whether the build writes files that did not change. Today every file is rewritten.
- The exact cssnano option shape for its current major, keeping `mergeRules` and `convertValues` off.
