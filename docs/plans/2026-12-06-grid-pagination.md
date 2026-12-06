# Grid pagination and Load More Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

Status: agreed (Mike approved 2026-12-06)

**Goal:** Mai Post Grid and Mai Term Grid render page N of themselves from a URL, with Numeric, Previous / Next and Load More pagination, and archives get Load More, so Mai Load More and its open admin-ajax endpoint can be removed everywhere.

**Architecture:** A grid key (8 hex of an md5 of the grid's constructor args) names a `mai-grid-{key}-page` query arg. Mai_Grid reads it, pages by offset, learns "has next" from one extra row (or counts, for Numeric), and prints pagination inside `.entries`. Load More is a deferred, dependency-free script that fetches the next URL and appends the same grid's entries.

**Tech Stack:** PHP (WordPress, ACF Pro blocks, Genesis markup), plain JavaScript built by the engine's Gulp pipeline, SCSS, PHPUnit (unit and WordPress integration suites).

**Spec:** `docs/specs/2026-12-06-grid-pagination.md` (agreed). Read it before any task. Section names below refer to it.

## Global Constraints

- Grids without pagination are untouched: final query args, cache key, deferral decision, tiebreaker and markup identical to today.
- Every existing test passes unchanged: `composer test-unit` and `composer test-integration -- --order-by=random`.
- Nothing reaches a query from the browser except one page number per grid. No nonce.
- Mai Engine branches deploy as-is: built assets are committed built, and a clean tree rebuilds byte for byte (`npx gulp build:css`, `npx gulp build:js`, then `git status` shows nothing).
- Never commit a with-dev composer autoloader. This plan adds no composer packages.
- No shipped asset URL changes.
- PHP floor: as declared in `mai-engine.php` (`Requires PHP`). New files get `declare(strict_types=1)` only if the neighbouring files in `lib/functions/` do; follow the file you are in.
- Hook above the docblock, as everywhere in this repo.
- No em-dashes in user-facing strings, CHANGES.md or docs Mike reads. No client names anywhere in the repo.
- New functions and filters get `@since 2.43.0`.
- Never run two integration runs at once.
- Commit per task locally. Never push; Mike reviews the branch first.

## Review Focus

1. **Two paginated grids on one page.** Clicking grid B's page 2 keeps grid A on its current page. Pinned in Task 5.
2. **A grid whose settings change between page 1 and the page 2 fetch.** The fetched page has no grid with that key, so the script falls back to normal navigation, which shows page 1 of the changed grid. Pinned in Task 7.
3. **A page arg that is not a number, negative, or huge** (`?mai-grid-x-page=abc`, `=-3`, `=99999999`). Treated as page 1, page 1, and past the end with no query run. Pinned in Task 3.
4. **A paginated grid inside the block editor preview.** Shows page 1 with pagination; links do nothing and no `$_GET` page arg is read in the preview. Pinned in Task 3 (`test_preview_ignores_page_arg`).
5. **A signed-in editor using Load More on a grid that includes private posts.** The fetch sends cookies, so page 2 includes their private posts. Pinned in Task 7 (script sends `credentials: 'same-origin'`) and Task 3 (server renders per viewer, already true).

---

## File Structure

- Create `lib/functions/grid-pagination.php`: grid key, page arg, page URL, page ceiling, pagination type, legacy plugin detection, noindex, admin-ajax stubs. Registered in `lib/init.php` next to `functions/entries` and required in `tests/phpunit/integration/plugin-loader.php`.
- Modify `lib/classes/class-mai-grid.php`: key, page, offset, extra row, counting, trim, tiebreak rules, term tiebreak, past-the-end.
- Modify `lib/classes/class-mai-post-grid-query-optimizer.php`: decline page 2+.
- Modify `lib/fields/wp-query.php`, `lib/fields/wp-term-query.php`: Pagination field, default, sanitize.
- Modify `lib/blocks/mai-grid/blocks.php`: nothing in the args (the key comes from the constructor args); only confirm `preview` is the one per-render key.
- Modify `lib/functions/entries.php`: data attributes, id, entry `data-id`, pagination and Load More markup inside `.entries`.
- Modify `lib/classes/class-mai-entry.php`: `data-id` on entries of paginated grids and Load More archives; entry index start on page N; no eager images on appended pages.
- Modify `lib/structure/pagination.php`: shared pagination markup builder for grids; archive Load More.
- Modify `lib/functions/customizer.php`, `config/_default.php` only if the default list needs it: Load More choice in "Entry Pagination Type".
- Create `assets/js/load-more.js` (built to `assets/js/min/load-more.min.js`), `assets/scss/load-more.scss` (built to `assets/css/load-more.min.css`).
- Tests: create `tests/phpunit/integration/GridPaginationKeyTest.php`, `GridPaginationQueryTest.php`, `GridPaginationCacheTest.php`, `GridPaginationMarkupTest.php`, `GridPaginationLegacyTest.php`, `ArchiveLoadMoreTest.php`.

---

### Task 1: Grid key, page arg and pagination type

**Files:**
- Create: `lib/functions/grid-pagination.php`
- Modify: `lib/init.php` (add `'functions/grid-pagination'` to the functions list, after `functions/entries`)
- Modify: `tests/phpunit/integration/plugin-loader.php` (require the new file, and `lib/fields/wp-term-query.php` next to `wp-query.php`; no current test builds a term grid, and a term `Mai_Grid` fatals without it. Term fixtures keep `show` free of `image` unless `mai_get_term_image_id()` loads.)
- Test: `tests/phpunit/integration/GridPaginationKeyTest.php`

**Interfaces:**
- Produces:
  - `mai_get_grid_key( array $args ): string`: 8 lowercase hex. md5 of `wp_json_encode()` of `$args` with keys sorted recursively and `preview` removed.
  - `mai_claim_grid_key( string $key ): string`: returns `$key` the first time in a request, then `{$key}-2`, `{$key}-3`. Backed by a static array. `mai_reset_grid_keys(): void` empties it (tests only, `@access private`).
  - `mai_get_grid_page_arg( string $key ): string`: `"mai-grid-{$key}-page"`.
  - `mai_get_requested_grid_page( string $key ): int`: `(int) wp_unslash()` of the `$_GET` arg (not `absint()`, which turns `-3` into 3); values below 2 give 1. Never reads `$_GET` when `mai_is_editor()` or the grid is a preview (caller passes the result through; see Task 3).
  - `mai_get_grid_page_url( string $key, int $page, string $fragment = '' ): string`: current URL with only this grid's arg set (`add_query_arg()`), or removed for page 1 (`remove_query_arg()`), plus `#{$fragment}` when given. Escaping is the caller's job.
  - `mai_get_grid_max_page( array $args ): int`: `(int) apply_filters( 'mai_grid_max_page', 100, $args )`, minimum 1.
  - `mai_has_legacy_load_more(): bool`: `class_exists( 'Mai\LoadMore\Ajax' )`. The plugin requires its classes at load (`mai-load-more.php`, `new Ajax()` at file scope).
  - `mai_get_grid_pagination_type( array $args ): string`: one of `''`, `'numeric'`, `'prev-next'`, `'load-more'`. Rules in order: `''` when `query_by` is `id`; `''` when the per-page setting (`posts_per_page` or `number`) is 0; when the class list contains `mai-grid-load-more`, `''` if `mai_has_legacy_load_more()`, otherwise `'load-more'` unless `pagination` is set; otherwise `$args['pagination']` if in the list, else `''`.

- [ ] **Step 1: Write the failing tests** in `GridPaginationKeyTest`:
  - `test_key_is_8_hex_and_stable`: same args twice give the same key, matching `/^[a-f0-9]{8}$/`.
  - `test_key_ignores_preview_and_key_order`: `['a'=>1,'b'=>2,'preview'=>true]` and `['b'=>2,'a'=>1]` give the same key.
  - `test_key_changes_with_settings`: changing `posts_per_page` changes the key.
  - `test_duplicate_keys_get_suffixes`: claiming `abcd1234` three times gives `abcd1234`, `abcd1234-2`, `abcd1234-3`.
  - `test_requested_page`: `$_GET` values `'2'`→2, `'abc'`→1, `'-3'`→1, `''`→1, missing→1.
  - `test_page_url_keeps_other_args`: with `$_SERVER['REQUEST_URI'] = '/x/?mai-grid-aaaaaaaa-page=3&foo=1'`, `mai_get_grid_page_url( 'bbbbbbbb', 2, 'g' )` contains `mai-grid-aaaaaaaa-page=3`, `foo=1`, `mai-grid-bbbbbbbb-page=2` and ends `#g`; page 1 for `aaaaaaaa` removes only its arg.
  - `test_pagination_type_rules`: one assertion per rule above, including the legacy class with and without a stub `Mai\LoadMore\Ajax` class (declare the stub in a separate-process test).
  - `test_max_page_filter`: default 100; a filter returning 5 gives 5; returning 0 gives 1.
- [ ] **Step 2: Run them and confirm they fail.** `composer test-integration -- --filter GridPaginationKeyTest`. Expected: fails, functions undefined.
- [ ] **Step 3: Implement the functions** in `lib/functions/grid-pagination.php`, with docblocks in the repo's style.
- [ ] **Step 4: Run the tests and confirm they pass.** Same command. Expected: all pass.
- [ ] **Step 5: Commit.** `git add` the new file, `lib/init.php`, `plugin-loader.php`, the test. Message: `Grid pagination: key, page arg and pagination type helpers`.

### Task 2: Pagination setting on both grids

**Files:**
- Modify: `lib/fields/wp-query.php` (defaults at `mai_get_wp_query_defaults()`, sanitize at `mai_get_wp_query_sanitized()`, field right after Number of Entries, `mai_grid_block_posts_per_page`, `wp-query.php:774`)
- Modify: `lib/fields/wp-term-query.php` (same three places, field right after `mai_grid_block_tax_number`, `wp-term-query.php:466`)
- Test: `tests/phpunit/integration/GridPaginationKeyTest.php` (add)

**Interfaces:**
- Produces: grid arg `pagination` (`''` default). Field keys `mai_grid_block_posts_pagination` and `mai_grid_block_tax_pagination`, name `pagination`, type `select`, label `Pagination`, choices `'' => None`, `numeric => Numeric`, `prev-next => Previous / Next`, `load-more => Load More` (mai-engine text domain). Conditional logic copies the neighbouring Offset field's, which already hides it for `query_by` = `id`. No description text.
- Sanitize: a new `mai_sanitize_grid_pagination( string $value ): string` in `grid-pagination.php` returning the value if in the list, else `''`.

- [ ] **Step 1: Failing tests:** `test_pagination_default_is_none` (both default arrays carry `'pagination' => ''`), `test_pagination_sanitized` (`'load-more'` kept, `'bogus'` → `''`, through `mai_get_wp_query_sanitized()` and the term equivalent), `test_pagination_field_registered` (field key present in `mai_get_wp_query_fields()` and `mai_get_wp_term_query_fields()` with the four choices).
- [ ] **Step 2: Run, confirm failure.** `composer test-integration -- --filter GridPaginationKeyTest`.
- [ ] **Step 3: Implement** the defaults, sanitize entries and fields.
- [ ] **Step 4: Run, confirm pass.**
- [ ] **Step 5: Commit.** `Grid pagination: Pagination setting on post and term grids`.

### Task 3: Querying page N (post and term grids)

**Files:**
- Modify: `lib/classes/class-mai-grid.php` (`__construct()`, `render()`, `get_query()`, `get_post_query_args()`, `get_term_query_args()`, `do_grid_entries()`)
- Modify: `lib/classes/class-mai-post-grid-query-optimizer.php` (the eligibility check near line 681)
- Test: `tests/phpunit/integration/GridPaginationQueryTest.php`

**Interfaces:**
- Consumes: Task 1 helpers, Task 2 `pagination` arg.
- Produces (read by Tasks 4 and 5, all `protected` with public getters):
  - `Mai_Grid::$key` (string, empty when pagination type is `''`), hashed in `__construct()` from the raw `$args` before sanitizing.
  - `Mai_Grid::prepare_pagination(): void`, called at the top of `get_query()` once per instance: claims the key, resolves the type, reads the page, applies the ceiling. Not in `render()`: this harness cannot run `render()` (`GridDeferredExcludesTest.php:69-72`), and every grid test drives `get_query()`.
  - `Mai_Grid::$page` (int ≥ 1), `Mai_Grid::$pagination` (type string), `Mai_Grid::$has_next` (bool), `Mai_Grid::$total_pages` (int, 0 when not counted).
  - Grid args gain `pagination_key`, `pagination_page`, `pagination_type`, `pagination_has_next`, `pagination_total` before `mai_do_entries_open()` runs, so markup code reads them from `$args`.
  - Filters `mai_post_grid_should_count( bool $can, array $args )` and `mai_term_grid_should_count( bool $can, array $args )`, fired only when the type is not `''`.

Rules (from the spec's "Querying page N" and "Grid cache safety"; copy exactly):
- Type `''`: no change at all to today's code path. Assert this with the args snapshot test below.
- Page 1 in the preview or editor, and never read `$_GET` there.
- Page above `mai_get_grid_max_page()`: past the end, `get_query()` returns false without querying, so `render()` takes the No Results branch. At page = max, `has_next` is false, so no link ever points above the ceiling.
- `offset = grid offset + (page - 1) * per page` (post `offset` / `posts_per_page`, term `offset` / `number`).
- Counting: only type `numeric` and the should-count filter returns true. Post: `no_found_rows` false. Term: total from `wp_count_terms()` with the final term args less `number` and `offset`, except for a hierarchical taxonomy with `hide_empty`, where core's count drops empty parents that the real query keeps (`class-wp-term-query.php:618-623` and `:845-864`); there, count with `fields => ids`, `number => 0` and `count()` the result. `total_pages = ceil( max( 0, total - grid offset ) / per page )`, so a grid Offset adds no phantom last page. When it cannot count, type `numeric` renders as `prev-next`.
- Not counting: add one to `posts_per_page` (or `number`) in `get_query()` after the `mai_post_grid_query_args` / `mai_term_grid_query_args` filters and before `effective_excludes()` / `can_defer_excludes()`. After the query (and after the deferral filtering), `has_next = count > per page`; drop the extra item from `$query->posts` / `$query->terms`, fix `post_count`, rewind, and restore `query_vars['posts_per_page']` and `query['posts_per_page']` to the asked value. All of this before `update_post_thumbnail_cache()` and before `do_grid_entries()` records `$existing_post_ids` / `$existing_term_ids`.
- Tiebreaker: set `mai_grid_tiebreak` for every grid whose type is not `''` as well as every non-counting grid, except when `mai_has_legacy_load_more()` and the class `mai-grid-load-more` is present (type is `''` then anyway).
- Term tiebreak: for a term grid with type not `''`, a one-shot `terms_clauses` callback (added right before `new WP_Term_Query()`, removed right after) sets `$clauses['orderby'] .= ' ' . $clauses['order'] . ', t.term_id'` when the clause is non-empty and does not already contain `term_id`, and leaves `$clauses['order']` alone. Core builds `"$orderby $order"` (`class-wp-term-query.php:746`), so the result is `ORDER BY tt.count DESC, t.term_id DESC`; appending a direction to `orderby` instead gives `DESC DESC`, a syntax error. Term grids with type `''` get nothing.
- Optimizer: `Mai_Post_Grid_Query_Optimizer` declines a query carrying `mai_grid_paged` (new query var set by Mai_Grid when page ≥ 2, removed after the query like `mai_grid_tiebreak`). Page 1 unchanged.
- A page past the end found by the query (no posts on page N ≥ 2) renders No Results, as today.

- [ ] **Step 1: Failing tests** in `GridPaginationQueryTest` (fixtures like `GridTiebreakerTest::set_up()`: ten posts in one category, per page 3):
  - `test_unpaginated_args_unchanged`: for several grid shapes (plain, tax_meta, exclude_displayed on a singular, offset 2, query_by id, posts_per_page 0) with `pagination` `''`, the final `$query->query_vars` equal a snapshot taken from the same shapes before this task (record the snapshot in the test from the current code first, then commit it with the test). Fixture IDs change between runs, so store IDs in the snapshot as positions in the fixture list and map them back before comparing.
  - `test_page_2_offset`: `$_GET` page 2 shows posts 4 to 6; with grid offset 1, posts 5 to 7.
  - `test_has_next_without_count`: page 3 of 10 at 3 per page has next; page 4 has not; `found_posts` is 0 and `no_found_rows` true on both.
  - `test_numeric_counts`: type numeric gives `pagination_total` 4; the should-count filter returning false gives total 0 and type `prev-next`.
  - `test_extra_row_never_excluded_downstream`: a paginated grid of 3 followed by an exclude_displayed grid; the second grid still shows post 4 (the first grid's unseen extra row).
  - `test_page_past_max_runs_no_query`: page 101 records no query (`$wpdb->num_queries` unchanged around `get_query()`) and `get_query()` returns false. At page 100 with more posts, `has_next` is false.
  - `test_counted_total_subtracts_offset`: 10 posts, grid offset 1, 3 per page gives `pagination_total` 3, not 4.
  - `test_bad_page_values`: `abc`, `-3` behave as page 1.
  - `test_preview_ignores_page_arg`: with `preview` true and `$_GET` page 2 set, the grid queries page 1.
  - `test_tiebreak_on_counting_paginated_grid`: the ORDER BY of a numeric counting grid ends with the ID tiebreak.
  - `test_term_grid_paging_and_tiebreak`: twelve terms with equal counts sorted by count; pages 1 to 4 at 3 per page cover every term exactly once; a term grid with type `''` has no `term_id` in its ORDER BY.
  - `test_term_numeric_total`: `pagination_total` matches the number of distinct terms actually listed across all pages, with `hide_empty` on and off, in a hierarchical taxonomy that includes an empty parent with a non-empty child.
  - `test_optimizer_declines_page_2`: with the optimizer on (see `PostGridQueryOptimizerGridTest` for how), page 1 is swapped, page 2 is not.
- [ ] **Step 2: Run, confirm failure.** `composer test-integration -- --filter GridPaginationQueryTest`.
- [ ] **Step 3: Implement** in `class-mai-grid.php` and the optimizer. Update the comments at `class-mai-grid.php:264` and the `GridTiebreakerTest` class docblock to the new tiebreak rule; keep the comment at `:886`.
- [ ] **Step 4: Run, confirm pass, then run the full suites:** `composer test-unit`, then `composer test-integration -- --order-by=random`. Expected: all pass, including every `GridCache*`, `GridDeferredExcludes*`, `GridKeptOnly*`, `GridTiebreaker*` and `PostGridQueryOptimizer*` test unchanged.
- [ ] **Step 5: Commit.** `Grid pagination: page N queries, extra row, counting and tiebreaks`.

### Task 4: Grid cache safety tests

**Files:**
- Test: `tests/phpunit/integration/GridPaginationCacheTest.php`

**Interfaces:**
- Consumes: Task 3 behaviour, `Mai_Query_Cache` and the test queue from `MaiIntegrationTestCase`.

- [ ] **Step 1: Write the tests** (patterns from `GridCacheStoreTest`, `GridKeptOnlyTest`, `GridCacheAfterPageTest`):
  - `test_each_page_has_its_own_entry`: pages 1, 2 and 3 store three entries; rendering page 2 again is a hit.
  - `test_page_1_deferral_kept_path`: a paginated, non-counting grid with exclude_current on a singular defers on page 1, answers through the kept path, shows exactly 3 posts and the right has-next.
  - `test_page_1_deferral_fallback_path` and `test_page_1_after_page_rebuild`: same assertions on those paths.
  - `test_counting_grid_total_on_hit_and_miss`: `found_posts` and `max_num_pages` equal on the miss and the following hit.
  - `test_page_2_never_defers`: `mai_post_grid_defer_excludes` receives `false` for page 2.
- [ ] **Step 2: Run them.** `composer test-integration -- --filter GridPaginationCacheTest`. Expected: pass. Any failure is a Task 3 bug: fix it in `class-mai-grid.php`, not in the test.
- [ ] **Step 3: Commit.** `Grid pagination: grid cache safety tests`.

### Task 5: Markup, page links and search engines

**Files:**
- Modify: `lib/functions/entries.php` (`mai_do_entries_open()`, `mai_do_entries_close()`)
- Modify: `lib/classes/class-mai-entry.php` (`render()` atts, entry index, image loading)
- Modify: `lib/structure/pagination.php` (new builder)
- Modify: `lib/functions/grid-pagination.php` (noindex)
- Test: `tests/phpunit/integration/GridPaginationMarkupTest.php`

**Interfaces:**
- Consumes: Task 3 `pagination_*` args.
- Produces:
  - `mai_get_grid_pagination_html( array $args ): string` in `lib/structure/pagination.php`, a pure builder (no globals beyond `mai_get_grid_page_url()`). It builds the list directly, mirroring Genesis's `genesis_numeric_posts_nav()` and `genesis_prev_next_posts_nav()` (Genesis `lib/structure/post.php:929-1024`): `<div class="archive-pagination pagination"><ul><li class="pagination-previous">…`, the current page as `<li class="active"><a aria-current="page">`, with grid URLs. Then strip `alignleft` / `alignright` as `mai_posts_nav()` does and run it through `mai_get_posts_nav_with_classes( $html, $type )` with the grid's own type, and wrap it in `archive-pagination-wrap archive-pagination-{type}-wrap`. Not `paginate_links()`: its flat `<a class="page-numbers">` and `<span>` output gets no button classes from `mai_get_posts_nav_with_classes()`, and it adds `=1` to page 1 links. Not `genesis_markup( 'archive-pagination' )`: its filters read the template's `posts_nav`, not the grid's (`pagination.php:46-75`). Every link `rel="nofollow"` and ending `#{grid id}`. Numeric total is `pagination_total` capped at `mai_get_grid_max_page()`. Prev-next shows Previous when page > 1 and Next when `pagination_has_next`.
  - `mai_get_grid_entries_atts( array $atts, array $args ): array` in `grid-pagination.php`, a pure builder that adds the `.entries` attributes below and returns `$atts` unchanged when the type is `''`. `mai_do_entries_open()` calls it.
  - `mai_get_grid_entry_index_start( int $page, int $per_page ): int`: `( $page - 1 ) * $per_page`. `mai_do_entries_open()` advances the index by this after its reset.
  - `mai_get_load_more_args(): array`: the `mai_load_more_args` filter with the defaults from the spec's Markup section, verbatim.
  - `mai_get_load_more_html( string $url, string $fragment ): string`: `<p class="{button_wrap_class}"><a class="mai-load-more {button_class}" href="{url}#{fragment}" rel="nofollow" data-loading="{button_text_loading}" data-no-entries="{no_entries_text}" data-no-entries-class="{no_entries_class}">{button_text}</a></p>`, escaped. The `rel` is left off for archives (Task 8 passes a flag: add `bool $nofollow = true`).
  - `.entries` attributes for a paginated grid: `data-mai-grid`, `data-page`, `data-pages` (only when counted), `data-next` (only when has next), and `id="mai-grid-{key}"` when there is no anchor.
  - Each entry of a paginated grid: `data-id="{post or term ID}"`.
- Test harness: `entries.php`, `genesis_markup()` and the real `mai_do_entry()` are not loaded in the integration suite (`plugin-loader.php:76-97`), so tests assert on the pure builders above and on `mai_get_load_more_html()`. Wiring (that `mai_do_entries_open()` and `mai_do_entries_close()` call them, the entry index, `data-id`, eager images) is checked on the local site in Task 7 Step 4. Do not add Genesis stand-ins to the loader.
- Entry index: the first entry of page N gets `(N - 1) * per page + 1`. Record in the commit message whether Mai Load More's `paged * per_page` was off by one.
- Images on grids: entries on page ≥ 2 never get eager loading or `fetchpriority="high"`. Find what decides that in the engine (`rg -n "fetchpriority|loading.*eager|wp_get_loading_optimization_attributes" lib`) and stop it for page ≥ 2. The plugin known as Mai Performance Images lives in the folder `mai-performance-media` next to this repo (read only). It counts entries per loop and makes the first N eager on every page (`classes/class-mai-entry-loading.php:154-156`), so grid page 2 can still come out eager from it. Report that as a needed change there; do not edit it. The Load More script also covers it (Task 7).
- Noindex: `add_filter( 'wp_robots', 'mai_grid_page_robots' )`; `mai_grid_page_robots( array $robots ): array` sets `noindex` true when any `$_GET` key matches `/^mai-grid-[a-f0-9]{8}(?:-\d+)?-page$/` with `absint()` value ≥ 2.
- Preview: in the editor preview, links render but carry no `href` behaviour: render them with `href` but add `tabindex="-1"` and `aria-disabled="true"` and rely on ACF's preview not navigating; confirm by loading a page with a paginated grid in the editor.

- [ ] **Step 1: Failing tests:**
  - `test_unpaginated_atts_unchanged`: `mai_get_grid_entries_atts()` returns its input untouched for type `''`.
  - `test_data_attributes`: page 2 of a counted numeric grid gets `data-mai-grid`, `data-page="2"`, `data-pages="4"`, `data-next` with `-page=3`; the last page has no `data-next`.
  - `test_id_added_only_without_anchor`.
  - `test_numeric_markup_matches_archive`: `mai_get_grid_pagination_html()` output has the archive structure (`.archive-pagination ul li`, current page `li.active a[aria-current]`) and the button classes `mai_get_posts_nav_with_classes()` adds; page 1 links carry no page arg.
  - `test_links_nofollow_and_fragment`.
  - `test_two_grids_page_independently`: with grid A on page 3 in the URL, grid B's page 2 link keeps A's arg.
  - `test_numeric_falls_back_to_prev_next` when should-count is false.
  - `test_load_more_link_markup`: classes, text and data attributes from `mai_load_more_args` defaults; a filter changing `button_text` shows up.
  - `test_entry_index_start`: `mai_get_grid_entry_index_start( 2, 3 )` is 3 and page 1 is 0.
  - `test_noindex_on_page_2_only`: `wp_robots` gets noindex for `-page=2`, not for `-page=1` or no arg.
- [ ] **Step 2: Run, confirm failure.** `composer test-integration -- --filter GridPaginationMarkupTest`.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, confirm pass, then the full integration suite in random order.**
- [ ] **Step 5: Commit.** `Grid pagination: markup, page links, entry index and noindex`.

### Task 6: Coexisting with Mai Load More, and the admin-ajax stubs

**Files:**
- Modify: `lib/functions/grid-pagination.php`
- Modify: `TODO.md`
- Test: `tests/phpunit/integration/GridPaginationLegacyTest.php`

**Interfaces:**
- Produces: `mai_register_legacy_load_more_stubs(): void` on `init`, registering `wp_ajax_` and `wp_ajax_nopriv_` for `mai_load_more_posts` and `mai_load_more_terms` only when `! mai_has_legacy_load_more()`, each calling `mai_legacy_load_more_stub(): never`, which calls `wp_send_json_error()`.

- [ ] **Step 1: Failing tests:**
  - `test_legacy_class_left_alone_when_plugin_active` (separate process, stub `Mai\LoadMore\Ajax`): a grid with class `mai-grid-load-more` and `pagination` `numeric` gets type `''`, `mai_get_grid_entries_atts()` adds nothing, and its query args equal today's.
  - `test_legacy_class_means_load_more_without_plugin`.
  - `test_stubs_registered_only_without_plugin`.
  - `test_stub_answers_json_error`: tests must extend `MaiIntegrationTestCase`, so do not switch to `WP_Ajax_UnitTestCase`. Instead filter `wp_doing_ajax` to true and `wp_die_ajax_handler` to a handler that throws, capture the output with `ob_start()`, catch the exception, and assert the JSON has `success` false. Outside that setup `wp_send_json_error()` hits a bare `die` and kills PHPUnit.
- [ ] **Step 2: Run, confirm failure.** `--filter GridPaginationLegacyTest`.
- [ ] **Step 3: Implement.** Add to `TODO.md`: `Remove the mai_load_more_posts / mai_load_more_terms admin-ajax stubs (lib/functions/grid-pagination.php) two minor releases after 2.43.0, once the sweep has purged every site's cache.`
- [ ] **Step 4: Run, confirm pass.**
- [ ] **Step 5: Commit.** `Grid pagination: leave Mai Load More grids alone, stub its old endpoint`.

### Task 7: Load More script and styles

**Files:**
- Create: `assets/js/load-more.js` → built `assets/js/min/load-more.min.js`
- Create: `assets/scss/load-more.scss` → built `assets/css/load-more.min.css`
- Modify: `bin/styles.js` and `bin/tasks.js` (a `loadmore` styles task like `styles.footer`, added to `cssTasks` and exported as `build:load-more-css`; the CSS build lists every stylesheet by name)
- Modify: `lib/functions/grid-pagination.php` (register on `wp_enqueue_scripts`, enqueue from render)
- Modify: `lib/functions/entries.php` (enqueue when Load More markup prints)

**Interfaces:**
- Produces: script handle `mai-engine-load-more` (match `mai_get_handle() . '-load-more'`), registered with `wp_register_script( handle, mai_get_asset_url( 'load-more.js' ), [], mai_get_asset_version( ... ), [ 'in_footer' => true, 'strategy' => 'defer' ] )`, and style handle `mai-engine-load-more` registered the same way with `mai_get_asset_url( 'load-more.css' )`. Check `mai_get_asset_url()` resolves `min/load-more.min.js` and `load-more.min.css` the way it does for `menus`; follow whatever it does. `mai_enqueue_load_more_assets(): void` enqueues both, called from the markup in Task 5 and Task 8. Registration is not done through the `scripts` config because its `condition` runs before render.

Script behaviour (spec "Load More script" and "Script performance"; implement exactly):
- One delegated `click` listener on `document` for `a.mai-load-more`. Nothing else at load.
- Ignore clicks with modifier keys or a non-primary button (let them open new tabs).
- While loading: `aria-disabled="true"`, a loading class, the label kept at opacity 0 via CSS, the `data-loading` spinner shown; further clicks ignored.
- `fetch( href, { credentials: 'same-origin' } )`, `DOMParser`, find the container: the link's closest `[data-mai-grid]`, then the same `[data-mai-grid="{key}"]` in the fetched document.
- Append each `.entries-wrap` child whose `data-id` is not already present; update the container's `data-page`, `data-next` and the link's `href` from the fetched container.
- Before inserting, on every `img` in the fetched entries: set `loading="lazy"` and remove `fetchpriority`. The server renders page 2 the same for a direct visit and a fetch, so only the script can know the entries are being appended (this covers archives and the Mai Performance Media case).
- No next page: remove the link's `<p>`, insert `<p class="{data-no-entries-class}">{data-no-entries}</p>` after `.entries-wrap`.
- Failure (network error, non-OK status, container not found): `window.location.href = href`.
- Focus the first appended entry (give it `tabindex="-1"` first); update one visually hidden `aria-live="polite"` element per grid with "N more entries loaded" (text from a `data-loaded` attribute added by `mai_get_load_more_html()`, default `%d more entries loaded`, filterable through `mai_load_more_args` key `loaded_text`).
- CSS: loading state and spinner only. The default `button_text_loading` SVG drops the inline `style="animation:mailoadmorespin …"` that Mai Load More used (`classes/class-load-more.php:94`); the stylesheet spins any SVG inside the loading link instead (keyframes `mai-load-more-spin`). So a site's own spinner from `mai_load_more_args` spins too, with no animation name to match. No styles for the resting link, which uses `.button`.

- [ ] **Step 1: Write the script and SCSS.**
- [ ] **Step 2: Build:** `npx gulp build:js` and `npx gulp build:css`. Expected: `assets/js/min/load-more.min.js` and `assets/css/load-more.min.css` exist; no other built file changes (`git status`).
- [ ] **Step 3: Record the size:** `gzip -c assets/js/min/load-more.min.js | wc -c`. Expected: under 2048. Put the number in the commit message.
- [ ] **Step 4: Test on a local site** (pick one with `mai-sites-local`; never write its name in the repo): a page with a Load More grid of 3 per page over 10 posts. Headless Playwright script checks: three clicks give 10 entries with no duplicates, the link is gone and the no-entries text shows, focus is on the first new entry each time, a double click appends once, and the script and stylesheet are absent on a page without Load More. Also check the wiring the integration suite cannot: `.entries` carries the data attributes, entries carry `data-id`, the first entry of page 2 has `--entry-index:4`, the pagination sits inside `.entries` after `.entries-wrap`, page 2 images are lazy with no `fetchpriority`, and Numeric and Previous / Next look the same as archive pagination. Then a DevTools performance trace (skill `browser-testing-with-devtools`): no new render-blocking request, no long task from this script at load.
- [ ] **Step 5: Commit** the sources, built files and PHP. `Grid pagination: Load More script and styles`.

### Task 8: Archive Load More

**Files:**
- Modify: `lib/functions/customizer.php:838` (add `'load-more' => __( 'Load More', 'mai-engine' )` to the `posts_nav` choices)
- Modify: `lib/structure/pagination.php` (`mai_genesis_posts_nav()`, `mai_posts_nav()`, archive markup)
- Modify: `lib/functions/entries.php` (archive data attributes and link)
- Test: `tests/phpunit/integration/ArchiveLoadMoreTest.php`

**Interfaces:**
- Consumes: Task 5 `mai_get_load_more_html()`, Task 7 `mai_enqueue_load_more_assets()`.
- Produces: `mai_is_archive_load_more(): bool`: false when `class_exists( 'facetwp' )` (matches `mai_do_loop()`), false when `mai_has_legacy_load_more()`; true when `apply_filters( 'mai_load_more_archive_should_run', false, [ 'params' => [ 'args' => mai_get_template_args() ] ] )` is true or `mai_get_template_args()['posts_nav']` is `'load-more'`. The second argument keeps the shape Mai Load More passed (`class-archive.php:28`), so site callbacks reading `$args['params']['args']` keep working.
- `mai_get_archive_posts_nav(): string`: the template's `posts_nav`, except `'load-more'` becomes `'numeric'` whenever `mai_is_archive_load_more()` is false. Every place that reads `posts_nav` (`mai_genesis_posts_nav()`, `mai_archive_pagination_wrap()`, `mai_archive_pagination_type()`, `mai_posts_nav()`) uses it, so a fallback archive (FacetWP, or Mai Load More still active) shows styled numeric pagination instead of `archive-pagination-load-more` with no button classes.
- `mai_get_archive_next_url(): string`: `get_next_posts_page_link( $max )` when `max( 1, (int) get_query_var( 'paged' ) ) < $max`, where `$max = (int) $wp_query->max_num_pages`, else `''`. A one-page archive gets no link.

Rules:
- When true: `mai_genesis_posts_nav()` returns `'prev-next'` to Genesis so nothing breaks if Genesis reads it, and both `remove_action( 'genesis_after_endwhile', 'mai_posts_nav', 9 )` and `remove_action( 'genesis_after_endwhile', 'genesis_posts_nav' )` run before the loop (hook on `genesis_before_loop`).
- `.entries-archive` gets `data-mai-grid="archive"`, `data-page`, `data-next` from `mai_get_archive_next_url()`, entries get `data-id`, and the Load More link prints inside `.entries` after `.entries-wrap` with `$nofollow` false.
- Archive appended entries: the script makes their images lazy (Task 7). Direct visits to archive page 2 are not changed.
- No noindex and no link changes on archives.
- `mai_get_template_args()` caches statically (`lib/functions/loop.php:166`) and the loop needs Genesis, so tests target the functions above, not a rendered loop.

- [ ] **Step 1: Failing tests:** `test_customizer_choice_exists`; `test_is_archive_load_more` (setting value, filter forcing it with the `params` shape, FacetWP stub in a separate process, legacy plugin stub in a separate process); `test_posts_nav_falls_back_to_numeric`; `test_next_url_empty_on_one_page_and_last_page`; `test_archive_link_is_followable` (`mai_get_load_more_html()` with `$nofollow` false has no `rel`). Stub `mai_get_template_args()` values through whatever the loader offers, or run each case in a separate process.
- [ ] **Step 2: Run, confirm failure.** `--filter ArchiveLoadMoreTest`.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, confirm pass; repeat the Task 7 browser check on the local site's blog archive, including that the archive nav is gone, the link loads page 2 and the last page shows the no-entries text.**
- [ ] **Step 5: Commit.** `Archive Load More in the engine`.

### Task 9: Performance numbers, changelog and state

**Files:**
- Modify: `CHANGES.md` (an unreleased `(TBD)` section, no version bump)
- Modify: `STATE.md`

- [ ] **Step 1: Measure on the largest local copy** (via `mai-sites-local`; site named only by its stand-in from `docs-local/site-key.md`): median of 10 renders each for a page with a paginated grid at page 1 and page 2, with Redis on and off; the grid query alone with and without the extra row; a Numeric count query. Record the numbers in `STATE.md` under Verify and in the message to Mike. They are reported, not a gate.
- [ ] **Step 2: CHANGES.md lines**, in the project's order:
  - `Added: Pagination setting for Mai Post Grid and Mai Term Grid blocks, with Numeric, Previous / Next and Load More.`
  - `Added: Load More option for content archives in the Customizer.`
  - `Added: [Developers] mai_post_grid_should_count, mai_term_grid_should_count and mai_grid_max_page filters.`
  - `Changed: Load More now runs from Mai Engine. The Mai Load More plugin can be removed.`
  - `Changed: [Security] Load More no longer uses an admin-ajax endpoint that ran queries from browser input.`
- [ ] **Step 3: Run everything:** `composer test-unit`, `composer test-integration -- --order-by=random`, the clean rebuild check, and the deployable check from `STATE.md`.
- [ ] **Step 4: Rewrite `STATE.md`** for where the branch stands, and commit both files. `Grid pagination: changelog and state`.
- [ ] **Step 5: Code review:** run `/pr-review-toolkit:review-pr` on the branch and fix what it confirms, one commit per fix. Then stop and report to Mike; do not push or merge.

---

## After this plan (not part of the build)

- Mike reviews the branch, then it merges into `develop` and ships in a release he names.
- mai-reactions and mai-collections add their `should_count` callbacks.
- The sweep: delete Mai Load More on every site that runs it, purge page caches and CDN, grep child themes for `button.mai-load-more`, move `mai_load_more_archive_should_run` sites over (they keep working through the filter), archive the repo.
