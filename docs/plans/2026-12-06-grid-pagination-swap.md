# Grid pagination: swap pages in place

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan task by task. Steps use checkbox (`- [ ]`) syntax for tracking.

Status: waiting on Mike's review (he chose option A plus the reload filter on 2026-12-06)

**Goal:** Numeric and Previous / Next links in Mai Post Grid and Mai Term Grid fetch the next page and swap only that grid in place, with the URL updated, instead of reloading the page. Archives are not touched.

**Architecture:** The server marks a swapping grid's `.entries` with `data-mai-swap`. The existing Load More script gains a second click path for pagination links inside a marked grid: fetch, find the same grid, replace its entries and pagination, `pushState`, and a `popstate` handler for Back and Forward. All the Load More fallbacks apply.

**Spec:** `docs/specs/2026-12-06-grid-pagination.md`, section "Swapping grid pages in place" and decision 8. The first plan, `docs/plans/2026-12-06-grid-pagination.md`, is built on branch `grid-pagination`; this plan continues on the same branch.

## Global Constraints

Everything in the first plan's Global Constraints still holds. In particular:

- Grids without pagination, Load More grids and every archive behave exactly as they do on the branch today. Archive Numeric and Previous / Next keep full page reloads.
- The script stays deferred, in the footer, only on pages that need it, under 2 KB gzipped, with nothing at load beyond the click listener and one `popstate` listener.
- Built assets are committed built and a clean tree rebuilds byte for byte.
- Search engine treatment is unchanged: nofollow links, noindex on page 2 and later.
- New functions, filters and keys get `@since 2.43.0`. No em-dashes in UI strings, commits or docs.
- Commit per task locally. Never push.

---

### Task 10: Mark swapping grids and load the script for them

**Files:**
- Modify: `lib/functions/grid-pagination.php` (helper, filter, `.entries` attribute, args key)
- Modify: `lib/functions/entries.php` (enqueue for swapping grids, around line 246)
- Test: `tests/phpunit/integration/GridPaginationMarkupTest.php`

**Interfaces:**
- `mai_grid_swaps_pages( array $args ): bool`: true only when `pagination_type` is `numeric` or `prev-next`, `preview` is empty, and `! apply_filters( 'mai_grid_pagination_reload', false, $args )`. Load More, unpaginated grids and archives are always false.
- `mai_get_grid_entries_atts()`: when `mai_grid_swaps_pages()`, add `data-mai-swap` (empty value) and `data-page-loaded` with the text from `mai_get_load_more_args()['page_loaded_text']`.
- `mai_get_load_more_args()`: new default key `page_loaded_text` => `Page %d loaded` (mai-engine text domain), documented in the filter docblock.
- `mai_do_entries_close()` (entries.php): call `mai_enqueue_load_more_assets()` for a swapping grid that prints pagination, as it does for Load More.

- [ ] **Step 1: Failing tests:** `test_swap_marker_for_numeric_and_prev_next` (both types get `data-mai-swap` and `data-page-loaded`); `test_no_swap_marker_for_load_more_unpaginated_or_preview`; `test_reload_filter_keeps_full_reloads` (filter true removes the marker, filter receives the args); `test_page_loaded_text_default_and_filter`.
- [ ] **Step 2: Run, confirm failure.** `composer test-integration -- --filter GridPaginationMarkupTest`.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, confirm pass; full suites once** (`composer test-unit`, `composer test-integration -- --order-by=random`).
- [ ] **Step 5: Commit.** `Grid pagination: mark grids that swap pages in place`.

### Task 11: Swap grid pages in the script

**Files:**
- Modify: `assets/js/load-more.js` → rebuild `assets/js/min/load-more.min.js`
- Modify: `assets/scss/load-more.scss` only if a loading state for pagination links is needed (keep it tiny)

**Behaviour (spec "Swapping grid pages in place"; implement exactly):**
- The delegated click listener also handles `a` inside the pagination of a `[data-mai-grid][data-mai-swap]` grid. Modified or non-primary clicks are left alone. Clicks during a fetch on that grid are ignored.
- Share the Load More fetch path: same-origin check, `credentials: 'same-origin'`, 15 second abort, DOMParser, find `[data-mai-grid="{key}"]` in the fetched page.
- Replace this grid's `.entries-wrap` children with the fetched ones (no duplicate skipping) and replace its pagination element with the fetched one. Copy `data-page`, `data-pages`, `data-next` (remove the attribute when the fetched grid lacks it).
- Images in swapped entries: `loading="lazy"`, no `fetchpriority`.
- `history.pushState( { maiGrid: key }, '', href )` after a successful swap. A `popstate` listener on `window`: when `event.state` has `maiGrid` (or the URL's page arg for a grid on the page differs from its `data-page`), fetch `location.href` and swap that grid without pushing; when the entry did not come from a swap and no grid differs, do nothing. Record the first page's state with `history.replaceState` on the first swap so Back to page 1 can swap too.
- After a swap: scroll the grid's top into view only when it is above the viewport, focus the grid (`tabindex="-1"`, `preventScroll` so focus does not jump twice), announce `data-page-loaded` with the page number in the grid's live region (reuse the Load More live region helper).
- Fall back to `window.location.href = href` (clear any loading state first) for: off-origin URL, fetch error or timeout, non-OK status, grid not found, or the fetched `data-page` not equal to the page in the link's URL.
- Archives never have `data-mai-swap`, so their pagination is untouched.

- [ ] **Step 1: Write the script changes.**
- [ ] **Step 2: Build:** `npx gulp build:js` (and `build:css` if the SCSS changed). Only the intended built files change. Commit, rebuild again, `git status` empty.
- [ ] **Step 3: Size:** `gzip -c assets/js/min/load-more.min.js | wc -c`, under 2048. Put it in the commit message.
- [ ] **Step 4: Browser checks on local-site-a, headless:** Numeric grid page 1 to 3 swaps without a reload (check `performance.navigation` or a window marker survives), URL updates, refresh shows the same page; Back and Forward swap correctly including back to page 1; Previous / Next grid the same; two grids on one page page independently and keep each other's arg in the URL; a grid with `mai_grid_pagination_reload` true does a full reload and a page with only that grid loads no script; the blog archive Numeric still reloads; double click fetches once; a forced wrong page (Playwright route serving page 1 for page 2) navigates instead; focus lands on the grid and the live region text is right; page 2 images are lazy with no `fetchpriority`; trace shows no new render-blocking request and no long task at load.
- [ ] **Step 5: Commit.** `Grid pagination: swap Numeric and Previous / Next pages in place`.

### Task 12: Changelog, state and review

- [ ] **Step 1: CHANGES.md** in the `2.43.0 (TBD)` section: `Added: Numeric and Previous / Next grid pages load in place without reloading the page.` and extend the `[Developers]` filters line with `mai_grid_pagination_reload`.
- [ ] **Step 2: Run everything:** `composer test-unit`, `composer test-integration -- --order-by=random`, the clean rebuild check, the deployable check from `STATE.md`.
- [ ] **Step 3: Rewrite `STATE.md`** and commit both. `Grid pagination: changelog and state for page swaps`.
- [ ] **Step 4: Run `/pr-review-toolkit:review-pr`** on the commits from this plan and fix what it confirms. Then stop and report to Mike; do not push or merge.
