# Pagination: always show Previous and Next Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

Status: agreed

**Goal:** Grid, archive and FacetWP pagination show Previous and Next on every page, greyed out and not clickable where there is no page to go to.

**Architecture:** One pair of helpers in `lib/structure/pagination.php` builds the link classes and the disabled control. The grid builder uses them directly. A pure helper adds the controls to the Genesis archive markup that `mai_posts_nav()` already buffers, inside the Mai wrap only. FacetWP's pager builds its own. One CSS rule greys the control.

**Tech Stack:** PHP (WordPress, Genesis), SCSS built with gulp, PHPUnit integration suite, Playwright for browser checks.

**Spec:** `docs/specs/2026-12-07-pagination-disabled-prev-next.md` (binding). Background: `docs/specs/2026-12-06-grid-pagination.md`.

## Global Constraints

- Work on `develop`, commit per task locally, never push, merge or tag. End commit messages with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- New functions get `@since 2.43.0`. Do not change the plugin version.
- Disabled control markup, exactly: a `span` with the link classes plus `pagination-disabled`, `role="link"`, `aria-disabled="true"`, no `href`, no `tabindex`, text equal to the link's text.
- `pagination-disabled` is always present, outside `mai_archive_pagination_link_classes`.
- Single-page lists still print nothing. Load More, single post adjacent links (`.adjacent-entry-pagination`) and WooCommerce pagination do not change.
- The swap script `assets/js/load-more.js` does not change.
- Built CSS is committed and a clean tree rebuilds byte for byte (`npx gulp build:css`, `npx gulp build:js`, then `git status` is empty). Never commit a with-dev composer autoloader.
- No em-dashes in comments, commits, docs or UI text. No client names or local `.test` site names in the repo; the local site is local-site-a.
- Integration tests: `composer test-integration -- --filter <Name>` while working, `composer test-unit` and `composer test-integration -- --order-by=random` once per task before committing. Never two integration runs at once. Baseline: unit 307 (11 skipped), integration 909.

## Review Focus

1. A site filter on `mai_archive_pagination_link_classes` returning `null`, a string or an empty array: the disabled control still has `pagination-disabled` and stays greyed. (Task 1 test.)
2. A FacetWP archive, where the buffer holds FacetWP's own list in front of Genesis's: only the Mai wrap gets controls. (Task 2 test.)
3. Page past the last page (grid page above the total, or above the `mai_grid_max_page` ceiling): a real grid renders No Results and no pagination (`class-mai-grid.php` around :288). The builder called directly for page 6 of 4 shows a disabled Next. (Task 1 test.)
4. The editor preview: the span passes through untouched and is not given `tabindex` or a second `aria-disabled`. (Task 1 test.)
5. A Numeric grid that cannot count, on page 1 with a next page: disabled Previous, live Next. (Task 1 test.)

---

### Task 1: Disabled controls in grid pagination

**Files:**
- Modify: `lib/structure/pagination.php` (`mai_get_posts_nav_with_classes()` around :262-286, `mai_get_grid_pagination_html()` around :304-429)
- Test: `tests/phpunit/integration/GridPaginationMarkupTest.php`

**Interfaces:**
- Produces: `mai_get_pagination_link_classes( bool $active, string $type ): string`, the filtered class string a pagination link gets: `[ 'pagination-link', 'button', 'button-small' ]`, plus `button-secondary` when not active, through `mai_archive_pagination_link_classes` with `( $classes, $active, $type )`, merged with `mai_add_classes( $classes, '' )`. The walker calls it per link instead of building classes inline (it still merges with the link's existing class), so the filter runs once per link as today.
- Produces: `mai_get_pagination_disabled_html( string $side, string $type, string $tag ): string`. `$side` is `previous` or `next`, `$type` is `numeric` or `prev-next`, `$tag` is `li` or `div`. Returns `<{tag} class="pagination-{side}"><span class="{classes}" role="link" aria-disabled="true">{label}</span></{tag}>`, with `"\n"` after an `li`. `{classes}` is `mai_add_classes( 'pagination-disabled', mai_get_pagination_link_classes( false, $type ) )`, so a filter that returns nothing leaves exactly `pagination-disabled` with no stray space.
- Produces: `mai_get_pagination_label( string $side ): string`, the filtered text: `apply_filters( 'genesis_prev_link_text', esc_html__( 'Previous', 'mai-engine' ) )` for `previous`, the `genesis_next_link_text` equivalent for anything else. The grid builder uses it in place of its inline `$previous` and `$next`.

- [ ] **Step 1: Write the failing tests**
  - `test_numeric_page_1_has_disabled_previous`: page 1 of a numeric grid with 4 pages has one `span.pagination-disabled` inside `li.pagination-previous`, with `role="link"`, `aria-disabled="true"`, no `href`, text `Previous`, and the classes `pagination-link button button-small button-secondary`. The live Next link is still an `a`.
  - `test_numeric_last_page_has_disabled_next`: page 4 of 4 has a disabled span in `li.pagination-next` and a live Previous link.
  - `test_prev_next_page_1_and_last`: prev-next page 1 with a next page has `div.pagination-previous > span.pagination-disabled`; a page with no next page has `div.pagination-next > span.pagination-disabled`.
  - `test_numeric_without_count_falls_back_with_disabled_previous`: numeric with no total on page 1 with a next page renders prev-next with a disabled Previous and a live Next.
  - `test_single_page_still_renders_nothing`: numeric with total 1, and prev-next on page 1 with no next, return `''`.
  - `test_disabled_keeps_its_class_when_filter_strips_classes`: with `mai_archive_pagination_link_classes` returning `null`, then `''`, then `[]`, the span's class is exactly `pagination-disabled`; returning `'one two'`, it is exactly `one two pagination-disabled`.
  - `test_page_past_the_end_has_disabled_next`: the builder for page 6 of 4 has a disabled Next span and no `li.pagination-next > a`.
  - `test_preview_leaves_disabled_span_alone`: in preview, links get `tabindex="-1"`, the span has no `tabindex` and one `aria-disabled`.
  - Update `test_numeric_falls_back_to_prev_next` (GridPaginationMarkupTest.php :277, its page 1 assertion at :317): page 1 now has a disabled Previous span instead of none. Update the message in `test_two_grids_page_independently` (:263, message at :271) from "page 1 shows only Next" to "page 1 links only to Next". Confirm `test_numeric_omits_far_pages_and_respects_max_page` still passes unchanged.
  - Any test class that adds `mai_archive_pagination_link_classes` or `genesis_*_link_text` filters removes them in `tear_down` with `remove_all_filters`, as `StructureLinksTest` does at :23.
- [ ] **Step 2: Run, confirm failure.** `composer test-integration -- --filter GridPaginationMarkupTest`. Expected: the new tests fail; the updated one fails on the missing span.
- [ ] **Step 3: Implement** the three helpers and use them in `mai_get_grid_pagination_html()`: where it prints Previous only when `$page > 1`, print the disabled control otherwise; same for Next with `$page < $max` (numeric) or `$has_next` (prev-next). Single pages: numeric keeps its `$max <= 1` return; prev-next returns `''` when `$page <= 1 && ! $has_next`, checked before either control is built (today's `'' === $html` check would never fire once disabled controls exist). The walker (`mai_get_posts_nav_with_classes()`) only changes to call `mai_get_pagination_link_classes()`; it still walks only `A` tags.
- [ ] **Step 4: Run.** The filter, then `StructureLinksTest` (must pass unchanged), then `composer test-unit` and `composer test-integration -- --order-by=random`. Expected: all pass, integration 909 plus the new tests.
- [ ] **Step 5: Commit.** `Pagination: grids always show Previous and Next, disabled at the ends`.

### Task 2: Disabled controls in archive and FacetWP pagination

**Files:**
- Modify: `lib/structure/pagination.php` (`mai_posts_nav()` around :209-224, new helper below it)
- Modify: `lib/support/facetwp.php` (`mai_facetwp_genesis_pager()` around :101-145)
- Test: create `tests/phpunit/integration/ArchivePaginationDisabledTest.php`

**Interfaces:**
- Consumes: `mai_get_pagination_disabled_html()` and `mai_get_pagination_link_classes()` from Task 1.
- Produces: `mai_add_disabled_posts_nav( string $html, string $type, int $page, int $max ): string`. Finds the element with class `archive-pagination-wrap` and works only inside it. Numeric: when that wrap's list has no `li.pagination-previous` and `$page <= 1`, inserts the disabled Previous `li` right after its `<ul>`; when it has no `li.pagination-next` and `$page >= $max`, inserts the disabled Next `li` right before its `</ul>`. Prev-next: when the wrap holds no `pagination-previous` and `$page <= 1`, inserts the disabled Previous `div` right after the wrap's opening tag; when it holds no `pagination-next` and `$page >= $max`, inserts the disabled Next `div` right after the first `</div>` that follows the wrap's `<div class="pagination-previous` (that div only holds a link, and the last page of a multi-page archive always has one). Returns `$html` unchanged when `$max <= 1`, when the type is not numeric or prev-next, or when no Mai wrap is found. Use string positions found from the wrap's opening tag, not a regex over the whole buffer, so FacetWP's list in front is never matched.

- [ ] **Step 1: Write the failing tests** in `ArchivePaginationDisabledTest`, on fixture HTML shaped like Genesis output after `mai_get_posts_nav_with_classes()` (copy the real shape from `genesis_numeric_posts_nav()` and `genesis_prev_next_posts_nav()` in the Genesis theme, `lib/structure/post.php`, with the Mai wrap from `mai_archive_pagination_wrap()`):
  - `test_numeric_page_1_adds_disabled_previous_first`: the first `li` in the Mai wrap's `ul` is `li.pagination-previous` holding the disabled span.
  - `test_numeric_last_page_adds_disabled_next_last`.
  - `test_middle_page_is_unchanged`: output equals input.
  - `test_prev_next_ends`: page 1 gains a disabled Previous `div` before the Next `div`; last page gains a disabled Next `div` after the Previous `div`.
  - `test_single_page_unchanged`: `$max` 1 returns the input.
  - `test_facetwp_pager_in_front_is_untouched`: a buffer with a `div.facetwp-pager` holding its own `ul` with `li.pagination-previous`, followed by the Mai wrap: the FacetWP part is byte-identical, and the Mai wrap gains the control.
  - `test_facetwp_pager_ends` (require_once `lib/support/facetwp.php`): `mai_facetwp_genesis_pager( '', [ 'page' => 1, 'total_pages' => 3 ] )` has a disabled Previous span without `facetwp-page`, with `pagination-disabled`, `role="link"`, `aria-disabled="true"`, text `Previous`, followed by `&nbsp;</li>`; page 3 of 3 has the disabled Next; `total_pages` 1 adds no controls.
- [ ] **Step 2: Run, confirm failure.** `composer test-integration -- --filter ArchivePaginationDisabledTest`.
- [ ] **Step 3: Implement** `mai_add_disabled_posts_nav()` and call it at the end of `mai_posts_nav()` (add `@since 2.43.0 Disabled Previous and Next at the ends.` to its docblock) with the type, `max( 1, (int) get_query_var( 'paged' ) )` and `(int) $GLOBALS['wp_query']->max_num_pages`. In `mai_facetwp_genesis_pager()`, add the disabled `li` in the `1 < $page` and `$page < $total_pages` else branches, built with its own fixed classes (`pagination-link button button-secondary button-small pagination-disabled`), fixed text, and `&nbsp;` before `</li>`.
- [ ] **Step 4: Run** the filter, then both full suites once.
- [ ] **Step 5: Commit.** `Pagination: archives and FacetWP always show Previous and Next, disabled at the ends`.

### Task 3: Styles, browser checks, changelog and state

**Files:**
- Modify: `assets/scss/components/content/_archive-pagination.scss`, rebuild `assets/css/footer.min.css` and `assets/css/editor.min.css`
- Modify: `CHANGES.md` (2.43.0 section only), `STATE.md`

- [ ] **Step 1: Add the rule from the spec** (`.archive-pagination .pagination-disabled` with `--button-opacity: 0.5`, `--button-cursor: default`, `pointer-events: none`). `npx gulp build:css`; only the SCSS file and the built CSS that include the partial change.
- [ ] **Step 2: Browser checks on local-site-a, headless** (Playwright from `~/.agents/tools`, never headed). Use the existing test pages (`gp-test-numeric`, `gp-test-prev-next`, `gp-test-multi`). For an archive that pages, use the posts page (`/blog/`) with `wp option update posts_per_page 3`, and restore the old value afterwards; check it with the Customizer's Entry Pagination Type set to Numeric and then Previous / Next (the blog archive's `posts_nav` setting), restoring it after. For the editor, log in the way the `mai-sites-local` skill describes for wp-admin, or set both the `SECURE_AUTH_COOKIE` and `LOGGED_IN_COOKIE` cookies minted with `wp eval`. Expected:
  - At 390 and 1280 wide, page 1, a middle page and the last page of the grid and the archive: the pagination element has the same height on every page at each width. Screenshots to `/tmp/pagination-disabled/` with an `index.html`.
  - The disabled control's computed opacity is 0.5 and hovering it does not change its background.
  - Tab from the top of the grid skips the disabled control. The accessibility snapshot (`page.accessibility.snapshot()` or `locator.ariaSnapshot()`) shows it as a link that is disabled.
  - Swapping from page 1 to 2 to the last page and Back works, and clicking a disabled control makes no request.
  - The editor preview of a grid shows the greyed control (screenshot of the block in the editor, logged in through a cookie minted with `wp eval`).
  - Repeat the grid and archive screenshots with a second Mai theme active (`wp theme list`; install none), and with a child theme whose stylesheet styles `.archive-pagination a` (search the local sites' theme stylesheets with `rg -l "archive-pagination"`, copied into local-site-a's themes folder for the check and removed after). Restore the original theme. If no such child theme exists locally, say so in the report.
  - FacetWP is not on local-site-a, so its markup is covered by the Task 2 tests only. Say so in the report.
- [ ] **Step 3: CHANGES.md**, 2.43.0 section, in the Changed group: `Changed: Pagination always shows Previous and Next, greyed out when there is no page to go to, so the bar keeps its shape from page to page.`
- [ ] **Step 4: Run** both suites and the clean rebuild check.
- [ ] **Step 5: Rewrite STATE.md** and commit it with the styles and CHANGES.md: `Pagination: grey out disabled Previous and Next`. Then run the deployable check on the committed tree as three commands: `git worktree add --detach /tmp/tp-guard HEAD`, `php vendor/bin/deployable-guard check --root=/tmp/tp-guard`, `git worktree remove --force /tmp/tp-guard`. Expected: `OK: committed autoloader is deployable as-is.`
- [ ] **Step 6: Run `/pr-review-toolkit:review-pr`** on this plan's commits, fix what it confirms, then stop and report. Do not push.
