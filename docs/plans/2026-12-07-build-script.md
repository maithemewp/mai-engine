# Build Assets With a Node Script Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

Status: idea (waiting on Mike's review)

**Goal:** Replace gulp, Parcel and about 1,900 build packages with one short Node script that builds the same asset paths, rebuilds byte for byte, and leaves `npm audit` at 0.

**Architecture:** `bin/build.mjs` holds one list of outputs and calls Sass, PostCSS and esbuild directly. Small sibling scripts take over the other gulp jobs (browser target date, theme scaffold, icons). A `node --test` suite pins the output rules, and a CI job proves a clean rebuild matches the committed files.

**Tech Stack:** Node 22 (ESM), Dart Sass 1.x, PostCSS 8 with autoprefixer, cssnano, sort-media-queries, combine-duplicated-selectors, discard-duplicates and pxtorem, esbuild, `node:test`, GitHub Actions, Playwright (already installed in `~/.agents/tools`) for the visual check.

**Spec:** `docs/specs/2026-12-07-build-script.md` (binding).

## Global Constraints

- Work on `develop`, commit per task locally, never push, merge or tag. End commit messages with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Do not change the plugin version.
- Every asset keeps its current path and name: `assets/css/<name>.min.css`, `assets/css/themes/<name>.min.css`, `assets/js/min/<name>.min.js`, `assets/js/min/blocks.js`.
- No built CSS file starts with a UTF-8 byte-order mark. No source maps; `blocks.js` carries no `sourceMappingURL`.
- Sass stays at `^1`, with `charset: false` and the `import` deprecation silenced. Keep `@import`.
- cssnano: `mergeRules` off and `convertValues` off, with the existing reasons as comments. Drop `zindex`, `reduceIdents`, `discardUnused`.
- Rem conversion (`postcss-pxtorem`, `rootValue: 16`, `replace: true`, `mediaQuery: false`, default `propList`) on theme stylesheets and every `assets/scss/plugins/*.scss`. No px conversion anywhere.
- `package.json` `browserslist` is `baseline widely available on YYYY-MM-DD`, pinned; `npm run beta` and `npm run release` move it to the day they run.
- Mike accepted the one-time change in built CSS and JS, including cssnano's `:is()` folding (2026-12-07).
- Never commit a with-dev composer autoloader. No em-dashes in comments, commits, docs or UI text. No client names or local `.test` names in the repo, commits or STATE.md; the local site is local-site-a.
- Shell: one plain command per call, full paths, no shell variables, no `$(...)`, no `&&` chains. Search with `rg`. Never install anything in the home folder or `~/.agents`. Browser work headless only. Never run two integration runs at once.

## Review Focus

1. A new stylesheet dropped into `assets/scss/themes/` or `assets/scss/plugins/` builds without editing the script, and an `_partial.scss` there never becomes an output. (Task 2 test `entries_discover_folders`.)
2. A Sass error while `npm run watch` runs prints the error and keeps watching. (Task 2 step, checked by hand.)
3. Running the build from another folder (`node /full/path/bin/build.mjs` from a temp folder) writes to the repo, not the current folder. (Task 2 test `runs_from_another_folder`.)
4. The blocks script runs in the editor without a `React` global: JSX goes through `wp.element.createElement` and `wp.element.Fragment`. (Task 2 test `blocks_run_with_wp_globals_only`, then the real editor in Task 5.)
5. When beta moves the browser date, the new date and the CSS it changes land in the same commit; on the pinned date nothing changes. (Task 3 Steps 6 and 7.)

---

### Task 1: Baseline screenshots of today's build

Before anything is rebuilt, capture the current look so Task 5 can compare.

**Files:** none in the repo. Script and screenshots under `/tmp/build-visual/`.

- [ ] **Step 1: Pick the pages and themes.** On local-site-a (from `wp theme list` and `wp post list`, run from `/tmp` with `--path`), choose three Mai themes. If fewer than three are installed, copy Mai themes from another local site into local-site-a's themes folder, as earlier checks did, and note it for removal in Task 5. Record the active theme and any option you will change, to restore after Task 5.
- [ ] **Step 2: Write `/tmp/build-visual/shoot.mjs`.** Headless Playwright, imported by the full path of `~/.agents/tools/node_modules/playwright/index.mjs` with `headless: true`, taking an output folder argument. For each theme and each width (1280, 390): the home page, one post, the blog archive, `/gp-test-numeric/`, `/gp-test-prev-next/`, `/gp-test-multi/`, the WooCommerce shop if WooCommerce is active, full-page. Logged in through `SECURE_AUTH_COOKIE` and `LOGGED_IN_COOKIE` minted with `wp eval`, at 1280 only: the block editor with a post open, the Customizer, an ACF field group edit screen, and the Mai add-ons page (`admin.php?page=mai-theme`). Disable animations and wait for network idle so shots are stable. The script switches themes itself with `wp theme activate` and puts the original theme back when it ends, even after an error.
- [ ] **Step 3: Run it twice into `/tmp/build-visual/before-1` and `before-2`.** Expected: the two runs match pixel for pixel. If a page does not (carousels, dates, random posts), exclude that region or page and note it.
- [ ] **Step 4: Restore the theme and options.** Read each back to confirm. No commit.

### Task 2: The build script

**Files:**
- Create: `bin/build.mjs`, `tests/build/build.test.mjs`, `.nvmrc` (`22`)
- Modify: `package.json` (scripts, devDependencies, browserslist), `package-lock.json`, `assets/js/blocks/layout-settings.js:12,63,95,111,127` (`lodash.assign` to `Object.assign`, and the four comments above them), every built file under `assets/css/` and `assets/js/min/`
- Delete: `Gulpfile.js`, `bin/styles.js`, `bin/scripts.js`, `bin/images.js`, `bin/tasks.js`, `bin/watch.js`, `bin/i18n.js`, `bin/config.js`, `.babelrc`, `assets/js/min/blocks.js.map`, and the JS and CSS lint configs whose tools go: `.csscomb.json`, `.eslintignore`, `.eslintrc`, `.eslintrc.js`, `.eslintrc.json`, `.jsbeautifyrc`, `.stylelintignore`, `.stylelintrc`, `.stylelintscssrc`, `stylelint.config.js`. PHP tool configs (`phpcs.xml.dist`, `phpmd.xml`) stay.

**Interfaces:**
- Produces, from `bin/build.mjs`:
  - `ROOT: string`, the repo root, from `import.meta.url`. Every path in the script is joined to it.
  - `cssEntries(): Promise<Array<{ src: string, out: string, rem: boolean }>>`, paths relative to `ROOT`. Fixed names `main, header, page-header, blocks, utilities, footer, load-more, admin, desktop, deprecated, editor, plugins` with `rem: false`; every `assets/scss/themes/*.scss` and `assets/scss/plugins/*.scss` not starting with `_`, with `rem: true`.
  - `jsEntries(): Promise<{ plain: string[], blocks: { src: string, out: string } }>`.
  - `buildCss(): Promise<void>`, `buildJs(): Promise<void>`.
  - CLI: `node bin/build.mjs [css|js] [--watch]`. Runs only when executed directly, so the test can import the module.
- Produces, in `package.json` scripts: `build` (`node bin/build.mjs`), `build:css`, `build:js`, `watch` (`node bin/build.mjs --watch`), `start` (same as `watch`), `test:build` (`node --test tests/build/`).

- [ ] **Step 1: Write the failing tests** in `tests/build/build.test.mjs` (`node:test`, `node:assert/strict`, `node:vm`):
  - `entries_discover_folders`: `cssEntries()` includes `{ src: 'assets/scss/themes/pure.scss', out: 'assets/css/themes/pure.min.css', rem: true }` and `{ src: 'assets/scss/plugins/kirki.scss', out: 'assets/css/kirki.min.css', rem: true }` and `{ src: 'assets/scss/editor.scss', out: 'assets/css/editor.min.css', rem: false }`; its length equals 12 plus the number of non-underscore `.scss` files in the two folders; no `out` repeats.
  - `every_output_exists`: each `out` from both entry functions exists under `ROOT`.
  - `no_bom`: no file under `assets/css` (recursive) starts with bytes `EF BB BF`.
  - `no_source_maps`: `assets/js/min/blocks.js.map` does not exist, and no file in `assets/js/min` contains `sourceMappingURL`.
  - `globals_survive`: running `assets/js/min/global.min.js` in a `vm` context with a minimal `document` and `window` stub leaves `typeof maiToggleAriaValues === 'function'`.
  - `blocks_run_with_wp_globals_only`: running `assets/js/min/blocks.js` in a `vm` context holding only a stub `wp` (hooks recording `addFilter` calls, element with `createElement` and `Fragment`, and the components, compose, blockEditor and i18n members it reads), and no `React`, throws nothing and records exactly these six `addFilter` namespaces: `mai-engine/attribute/layout-settings`, `mai-engine/with-layout-settings`, `mai-engine/with-max-width-settings`, `mai-engine/with-spacing-settings`, `mai-engine/with-margin-settings`, `mai-engine/add-custom-attributes`.
  - `runs_from_another_folder`: `ROOT` equals the folder two levels above the test file. Then `node <ROOT>/bin/build.mjs css`, run with `cwd` set to a fresh `fs.mkdtemp` folder, exits 0 and leaves that folder empty.
  - `browser_target_pinned`: `package.json` `browserslist` is one string matching `/^baseline widely available on \d{4}-\d{2}-\d{2}$/`.
- [ ] **Step 2: Run** `npm run test:build` after adding only the `test:build` script. Expected: fails (no `bin/build.mjs`, BOM-free and map checks may pass or fail against today's files).
- [ ] **Step 3: Swap the packages.** devDependencies become exactly: `sass` (`^1`), `postcss`, `autoprefixer`, `cssnano`, `postcss-sort-media-queries`, `postcss-combine-duplicated-selectors`, `postcss-discard-duplicates`, `postcss-pxtorem`, `esbuild`, at current versions. `dependencies` keeps `@fortawesome/fontawesome-free`. Set `browserslist` to `["baseline widely available on <today>"]`. Remove the npm scripts that call gulp or Parcel (`start`, `styles`, `stylesRTL`, `vendorsJS`, `customJS`, `images`, `clearCache`, `translate`, `blocks`); keep `dev`, `release`, `beta` and `preflight:beta` for Task 3. Remove `package-lock.json` and `node_modules`, then `npm install` in the repo, so the lockfile is built fresh.
- [ ] **Step 4: Write `bin/build.mjs`.** Reference: `/tmp/build-spike/script/build.mjs` and `/tmp/build-spike/script/config.js` (read only, may be gone; the spec has everything). Per CSS entry: Sass `compileAsync` with `style: 'compressed'`, `loadPaths: [assets/scss]`, `charset: false`, `silenceDeprecations: ['import']`; then PostCSS in order sort media queries, autoprefixer, cssnano (`{ disable: ['convertValues'], options: { discardComments: { removeAll: true }, merge: { rules: false } } }`, with the two reasons from today's `bin/config.js` as comments, adjusted if the installed cssnano major wants another shape), combine duplicated selectors, discard duplicates, then pxtorem when `rem`. Throw, naming the file, if the result starts with a BOM. Plain JS: one esbuild call, `minify: true`, no `bundle`, no `format`, `entryNames: '[name].min'`. Blocks: esbuild `bundle: true`, `format: 'iife'`, `minify: true`, `loader: { '.js': 'jsx' }`, `jsxFactory: 'wp.element.createElement'`, `jsxFragment: 'wp.element.Fragment'`. Watch: build everything once, then rebuild the changed side on change under `assets/scss` or `assets/js` (ignoring `assets/js/min`), debounced, and log errors without exiting.
- [ ] **Step 5: Replace `lodash.assign`** in `layout-settings.js`: drop the import, and each `assign( settings.attributes, {` becomes `Object.assign( settings.attributes ?? {}, {`. This keeps lodash's behaviour: it mutates the existing object, and an undefined target becomes a new one. The four comments become `Merge into the existing attributes, or a new object if there are none.`
- [ ] **Step 6: Delete** the gulp files and `.babelrc` listed above, and `assets/js/min/blocks.js.map`. Remove `composer.json`'s `setup` script (it installs Node 11.15.0 for gulp) and its `stylelint` script. `rg -n "gulp" . --glob '!node_modules' --glob '!vendor' --glob '!CHANGES.md' --glob '!docs/**'` lists only README lines, which Task 4 rewrites.
- [ ] **Step 7: Build and test.** `npm run build`, then `npm run test:build`. Expected: all tests pass. Run `npm run build` again: `git status --porcelain` shows no change from the second build.
- [ ] **Step 8: Check watch by hand.** Start `npm run watch` in the background, add a syntax error to `assets/scss/components/content/_widget.scss`, confirm the error prints and the process keeps running, remove the error, confirm it rebuilds, stop it. `git diff` on that partial is empty after.
- [ ] **Step 9: Audit.** `npm audit` reports 0 vulnerabilities.
- [ ] **Step 10: Commit** the script, tests, `.nvmrc`, `package.json`, lockfile, `composer.json`, `layout-settings.js`, deletions and all rebuilt assets: `Build: replace gulp and Parcel with a short Node script`.

### Task 3: Browser target, theme scaffold, icons, release scripts

**Files:**
- Create: `bin/browser-target.mjs`, `bin/create.mjs`, `bin/icons.mjs`, `tests/build/browser-target.test.mjs`
- Modify: `package.json` (scripts `beta`, `release`, `create`, `icons`, `target`)
- Delete: `bin/create.js`

**Interfaces:**
- Consumes: `buildCss()` from `bin/build.mjs`.
- Produces: `withBrowserTargetDate( pkg: object, date: string ): { pkg: object, from: string|null, to: string }` in `bin/browser-target.mjs`, pure, returning a new object whose `browserslist` is `['baseline widely available on ' + date]`; `from` is the old date or `null` if there was none. CLI `node bin/browser-target.mjs [YYYY-MM-DD]` (default: today, local time) writes `package.json` with two-space indent and a final newline, and prints `Browser target: <from> to <to>` or `Browser target unchanged: <to>`.

- [ ] **Step 1: Write the failing tests** in `tests/build/browser-target.test.mjs`: `withBrowserTargetDate({ browserslist: ['baseline widely available on 2026-12-08'] }, '2027-03-01')` returns `from: '2026-12-08'`, `to: '2027-03-01'` and the new `browserslist`; the input object is unchanged; an undated `['baseline widely available']` gives `from: null`; other `package.json` keys come back equal.
- [ ] **Step 2: Run** `npm run test:build`. Expected: the new tests fail (module missing).
- [ ] **Step 3: Implement `bin/browser-target.mjs`.**
- [ ] **Step 4: Port the scaffold to `bin/create.mjs`.** Same behaviour and file templates as `bin/create.js` (theme dir, `style.css`, `functions.php`, `composer.json`, `.gitignore`, `screenshot.png`, config PHP, empty theme SCSS, optional `composer install`), arguments from `node:util` `parseArgs` (`--name` required, `--composer` boolean). After scaffolding, run `buildCss()`. Paths from the repo root, not the current folder. Delete `bin/create.js`; `yargs` is already gone from Task 2.
- [ ] **Step 5: Write `bin/icons.mjs`.** Copies `node_modules/@fortawesome/fontawesome-free/svgs/regular/*` and `.../solid/*` into `assets/svg/regular/` and `assets/svg/solid/`, as the gulp `svg` task did. Run it: `git status --porcelain -- assets/svg` is empty (same Font Awesome version).
- [ ] **Step 6: Scripts.** `create`: `node bin/create.mjs`; `icons`: `node bin/icons.mjs`; `target`: `node bin/browser-target.mjs`. `release`: `composer validate --no-check-lock && node bin/browser-target.mjs && npm run build && composer i18n && composer dump-autoload --no-dev --optimize`. `beta`: today's chain with `gulp build` replaced by `node bin/browser-target.mjs && npm run build && composer i18n`, and `package.json` added to its `git add` list. Leave `preflight:beta` as is.
- [ ] **Step 7: Check.** `npm run test:build` passes. `node bin/browser-target.mjs <the date already pinned>` prints `Browser target unchanged` and `git status --porcelain` is empty. `npm run create -- --name=zzcheck` creates `config/zzcheck.php`, `assets/scss/themes/zzcheck.scss` and the theme folder `../../themes/mai-zzcheck` from the repo root (the same place `bin/create.js` uses, which exists on this Mac), and builds `assets/css/themes/zzcheck.min.css`; then delete all four and confirm `git status --porcelain` is empty. Do not run `beta` or `release`.
- [ ] **Step 8: Commit** `Build: browser target date, theme scaffold and icons as Node scripts`.

### Task 4: CI rebuild check and docs

**Files:**
- Create: `.github/workflows/build.yml`
- Modify: `README.md` (lines about NVM, Node 11.15.0, `composer setup-nvm`, gulp-cli, the "Gulp" section, and the `gulp build:css` note under "Using the CSS system"), `CHANGES.md` (2.43.0 section), `STATE.md`

- [ ] **Step 1: Write `.github/workflows/build.yml`.** Named `Build check`, on push and pull request, `permissions: contents: read`, checkout with `persist-credentials: false`, `actions/setup-node` with `node-version-file: .nvmrc` and npm cache, then `npm ci`, `npm run build`, `npm run test:build`, then `git status --porcelain` and fail with an `::error` explaining "Built assets differ from a clean rebuild. Run npm ci and npm run build, then commit the result." when it prints anything.
- [ ] **Step 2: Check it locally as CI would.** In a clean worktree (`git worktree add --detach /tmp/build-ci HEAD`): `npm ci --prefix /tmp/build-ci`, `npm run build --prefix /tmp/build-ci`, `git -C /tmp/build-ci status --porcelain` is empty, then `git worktree remove --force /tmp/build-ci`.
- [ ] **Step 3: README.** Node from `.nvmrc` (`nvm use`), no global installs, and the scripts: `npm run build`, `build:css`, `build:js`, `watch` (also `npm start`), `create -- --name=themename --composer`, `icons`, `target`, `test:build`. Note that `beta` and `release` move the browser target date. "Using the CSS system" says `npm run build:css`.
- [ ] **Step 4: CHANGES.md**, 2.43.0 (TBD) section, in the Changed group after the plain lines: `Changed: [Developers] Assets build with a short Node script (Sass, PostCSS and esbuild) instead of gulp. Run npm run build or npm run watch.`
- [ ] **Step 5: STATE.md** Verify: the clean rebuild check becomes `npm run build` then `git status`, plus `npm run test:build`.
- [ ] **Step 6: Commit** `Build: CI rebuild check and docs for the Node build`.

### Task 5: Visual check against the baseline

**Files:** none in the repo unless a difference needs a fix. Work under `/tmp/build-visual/`.

- [ ] **Step 1: Shoot the new build** with the same script, themes and pages as Task 1 into `/tmp/build-visual/after`. The site loads the plugin through a symlink to this repo, so it serves the new build with no copy step.
- [ ] **Step 1b: Check the block filters in the real editor.** With a post open in the headless editor, `wp.hooks.hasFilter( 'blocks.registerBlockType', 'mai-engine/attribute/layout-settings' )` and `wp.hooks.hasFilter( 'editor.BlockEdit', 'mai-engine/with-layout-settings' )` are both true, and the console shows no errors from `blocks.js`.
- [ ] **Step 2: Compare** each `after` shot with `before-1`, pixel by pixel, headless: load both PNGs into a page and diff them on a canvas (no new installs). Write `/tmp/build-visual/index.html` listing every pair with its changed-pixel count, side by side, changed pairs first.
- [ ] **Step 3: Explain or fix every changed pair.** Expected sources: the editor and add-ons page if a font size was px (none at default 16px), `:is()` specificity, dropped prefixes. A real regression gets fixed in the SCSS or the build (new commit, rerun Steps 1 and 2); an accepted difference gets one line in the report saying why.
- [ ] **Step 4: Restore** every theme and option changed, delete copied themes, and read each back.
- [ ] **Step 5: Final checks.** `npm audit` 0. `composer test-unit` (307, 11 skipped) and `composer test-integration -- --order-by=random` (930). Deployable check on the committed tree: `git worktree add --detach /tmp/tp-guard HEAD`, `php vendor/bin/deployable-guard check --root=/tmp/tp-guard` prints `OK: committed autoloader is deployable as-is.`, `git worktree remove --force /tmp/tp-guard`. Rewrite STATE.md and commit it.
