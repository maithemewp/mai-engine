# Grid pagination: swap pages in place

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan task by task. Steps use checkbox (`- [ ]`) syntax for tracking.

Status: agreed (Mike chose option A plus the reload filter on 2026-12-06; reviewed and revised the same day)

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

- [x] **Step 1: Failing tests:** `test_swap_marker_for_numeric_and_prev_next` (both types get `data-mai-swap` and `data-page-loaded`); `test_no_swap_marker_for_load_more_unpaginated_or_preview`; `test_reload_filter_keeps_full_reloads` (filter true removes the marker, filter receives the args); `test_page_loaded_text_default_and_filter`; `test_script_enqueued_for_swapping_grid_only` (enqueued for a numeric or prev-next grid that prints links; not enqueued with the reload filter on, for numeric with one page where `mai_get_grid_pagination_html()` returns `''`, in preview, or for an archive with Numeric). Also assert archive `.entries` never gets `data-mai-swap`. If the enqueue call sits in `mai_do_entries_close()`, which the harness cannot run, move the decision into a pure helper (for example `mai_grid_needs_script( array $args, string $pagination_html ): bool`) and test that.
- [x] **Step 2: Run, confirm failure.** `composer test-integration -- --filter GridPaginationMarkupTest`.
- [x] **Step 3: Implement.**
- [x] **Step 4: Run, confirm pass; full suites once** (`composer test-unit`, `composer test-integration -- --order-by=random`).
- [x] **Step 5: Commit.** `Grid pagination: mark grids that swap pages in place`.

### Task 11: Swap grid pages in the script

**Files:**
- Modify: `assets/js/load-more.js` → rebuild `assets/js/min/load-more.min.js`
- Modify: `assets/scss/load-more.scss` only if a loading state for pagination links is needed (keep it tiny)

**Behaviour (spec "Swapping grid pages in place"; implement exactly):**
- **Which clicks.** The delegated click listener also handles `a` inside `[data-mai-grid][data-mai-swap] > .archive-pagination` (the `div.archive-pagination` direct child of `.entries`, built in `lib/structure/pagination.php` `mai_get_grid_pagination_html()`). Links inside entries are never handled. Modified or non-primary clicks are left alone. A link to the page the grid already shows (the `aria-current` link, or a page equal to `data-page`) gets `preventDefault()` and nothing else.
- **Page from a URL.** The page a URL asks for is `Math.max( 1, parseInt( new URL( url, location.href ).searchParams.get( 'mai-grid-' + grid.getAttribute( 'data-mai-grid' ) + '-page' ), 10 ) || 1 )`, matching `mai_get_requested_grid_page()`. `data-mai-grid` already holds the claimed key with any `-2` suffix. No arg means page 1. One helper serves clicks and popstate.
- **Busy state.** `aria-busy="true"` on the grid's `.entries` while a swap fetch runs, cleared in `finally`. It is the click guard: clicks on a busy grid get `preventDefault()` and are ignored. Popstate is not blocked by it (see below).
- **Fetch.** Share the Load More fetch path: same-origin check, `credentials: 'same-origin'`, 15 second abort, DOMParser, find `[data-mai-grid="{key}"]` in the fetched page.
- **Swap.** Replace this grid's `:scope > .entries-wrap` children with the fetched ones (no duplicate skipping). Replace `:scope > .archive-pagination` with the fetched grid's `:scope > .archive-pagination`; if the fetched grid has none, remove the old one; if the old one is missing, insert the new one after `.entries-wrap`. Never touch `:scope > .mai-load-more-live`. Copy `data-page`, `data-pages`, `data-next` (remove an attribute the fetched grid lacks).
- **Images** in swapped entries: `loading="lazy"`, no `fetchpriority`.
- **Click history.** After a successful click swap, `history.pushState( Object.assign( {}, history.state, { maiGrid: key } ), '', url )`, where `url` is the current URL with only this grid's page arg changed (the link's own href can be stale after another grid swapped, which would drop that grid's arg). The state is only a marker; popstate never relies on it.
- **Popstate.** A `popstate` listener on `window`: for every `[data-mai-grid][data-mai-swap]` grid, compare the page `location.href` asks for with the grid's `data-page`. If none differ, do nothing; this covers hash-only entries (anchor clicks, since page links end in `#grid-id`) and entries no swap made. Otherwise fetch `location.href` once and swap every grid that differs, without pushing. Load More grids and archives are never compared or swapped on popstate. No `replaceState` is needed for Back to page 1, because the compare finds the difference.
- **Popstate during a fetch.** Back or Forward cancels any swap still loading on any grid, and a click fetch cancelled this way never pushes, so a pending click never adds history on top.
- **After a click swap:** scroll the grid's top into view only when it is above the viewport (`scrollIntoView` respects `scroll-margin-top`; account for a sticky header the way the theme's other in-page jumps do, or note what you chose), focus the grid (`tabindex="-1"`, `preventScroll: true`), and announce `data-page-loaded` with the page number in the grid's live region (reuse the Load More live region helper). After a popstate swap: no scroll (the browser restores scroll), no focus move, same announcement.
- **Fallbacks.** On a click: clear the busy state, then `window.location.href = url` for an off-origin URL, fetch error or timeout, non-OK status, grid not found, or a fetched `data-page` not equal to the page the link asked for. On a popstate swap the same cases use `location.reload()`, which keeps Forward history. `location.replace()` is not used, because on a URL ending in a #hash it is a same-document jump that fires popstate again and loops.
- Archives never have `data-mai-swap`, so their pagination is untouched.

- [x] **Step 1: Write the script changes.**
- [x] **Step 2: Build:** `npx gulp build:js` (and `build:css` if the SCSS changed). Only the intended built files change. Commit, rebuild again, `git status` empty.
- [x] **Step 3: Size:** `gzip -c assets/js/min/load-more.min.js | wc -c`, under 2048. Put it in the commit message.
- [x] **Step 4: Browser checks on local-site-a, headless:**
  - Numeric grid page 1 to 3 swaps without a reload (a window marker survives), the URL updates, and refresh shows the same page. Then refresh, Back twice: each step shows the page the URL names.
  - Back and Forward swap correctly, including back to page 1. Previous / Next grid the same.
  - Two swap grids on one page, each paged, then Back three times: both grids match the URL at every step, and each keeps the other's arg in the URL.
  - Two identical grids (keys `x` and `x-2`): each pages on its own, and the wrong-page fallback reads the `-2` arg.
  - A Load More grid on the same page clicked once, then a swap grid paged, then Back: the Load More entries stay and the Load More grid is not fetched.
  - An anchor link clicked after a swap, then Back and Forward: no fetch.
  - Back pressed twice quickly while the first fetch is slowed (Playwright route delay): the grid ends on the page the URL names.
  - A popstate fetch forced to fail: `location.replace` is used and Forward still works.
  - A grid with `mai_grid_pagination_reload` true does a full reload, and a page with only that grid loads no script. The blog archive Numeric still reloads.
  - Double click fetches once. Clicking the current page fetches nothing.
  - A forced wrong page (route serving page 1 for page 2) navigates instead of swapping.
  - Focus lands on the grid, the focus ring on the whole grid looks acceptable with keyboard navigation (screenshot), and the live region text is right. Page 2 images are lazy with no `fetchpriority`.
  - A trace shows no new render-blocking request and no long task at load.
- [x] **Step 5: Commit.** `Grid pagination: swap Numeric and Previous / Next pages in place`.

### Task 12: Changelog, state and review

- [x] **Step 1: CHANGES.md** in the `2.43.0 (TBD)` section: `Added: Numeric and Previous / Next grid pages load in place without reloading the page.` and extend the `[Developers]` filters line with `mai_grid_pagination_reload`.
- [x] **Step 2: Run everything:** `composer test-unit`, `composer test-integration -- --order-by=random`, the clean rebuild check, the deployable check from `STATE.md`.
- [x] **Step 3: Rewrite `STATE.md`** and commit both. `Grid pagination: changelog and state for page swaps`.
- [x] **Step 4: Run `/pr-review-toolkit:review-pr`** on the commits from this plan and fix what it confirms. Then stop and report to Mike; do not push or merge.
