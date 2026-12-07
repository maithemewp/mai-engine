# Pagination: always show Previous and Next

Status: agreed (Mike, 2026-12-07, after seeing a mock-up on local-site-a; revised the same day after review)

## Why

Grid and archive pagination leave out Previous on the first page and Next on the last. On a phone, page 1 of a grid fits "1 2 3 4 Next" on one row, and page 2 adds "Previous", which pushes Next onto a second row. Now that grid pages swap in place, the grid grows by that row the moment page 2 arrives. In the mock-up on local-site-a at 390px wide, grid Numeric pagination measured 95px on page 1, 135px on page 2 and 96px on the last page. Showing both controls on every page, greyed out where there is nowhere to go, keeps the bar the same shape and tells the reader where they are. With the mock-up applied the heights were equal on every page: 135px for grid Numeric, 118px for archive Numeric.

Disabled rather than hidden is a common pattern in design systems (New York State, USDA FPAC, Orange, the UK Intelligence Community Design System, Bootstrap). WordPress core and GOV.UK style systems hide them instead.

## Decisions Mike made

1. Previous and Next always show, greyed out and not clickable when unavailable: Previous on page 1, Next on the last page.
2. Grids and archives both change, in the engine, on every Mai site. Grids and archives keep the same pagination markup.
3. The look is the mock-up: the control keeps its button style and arrow, at half opacity.

## Scope

- Grid pagination, Numeric and Previous / Next (`mai_get_grid_pagination_html()`, `lib/structure/pagination.php`). This includes a Numeric grid that cannot count and shows Previous / Next instead.
- Content archive pagination, Numeric and Previous / Next (`mai_posts_nav()`, which buffers Genesis `genesis_posts_nav()`). This includes the Numeric fallback when an archive set to Load More cannot use it.
- FacetWP pagination on archives (`mai_facetwp_genesis_pager()`, `lib/support/facetwp.php`), so a faceted archive looks like the rest.
- Not in scope: Load More (no Previous or Next), single post previous and next links (`.adjacent-entry-pagination` in `class-mai-entry.php`, which stay as they are), and WooCommerce pagination (`.woocommerce-pagination`, WooCommerce's own markup).
- The editor preview shows the disabled controls, greyed, like the front end. The preview code only changes links, so the disabled control passes through untouched.

## Design

### Markup

A disabled control is a `<span>`, not a link. It has `role="link"` and `aria-disabled="true"`, so screen readers announce it as an unavailable link ("Previous, link, dimmed"). A plain span with `aria-disabled` and no role is not reliably announced. Being a span, it has no `href`, never takes keyboard focus, and is ignored by everything that acts on `<a>` (the swap script, the class walker, the editor preview).

```html
<li class="pagination-previous">
  <span class="pagination-link button button-small button-secondary pagination-disabled" role="link" aria-disabled="true">Previous</span>
</li>
```

- `pagination-disabled` is always on the span, outside any filter, so the greyed style can never be filtered away.
- The other classes are the ones a link in that spot gets: the same class list the walker builds, through `mai_archive_pagination_link_classes` with `$active` false, merged with `mai_add_classes()`. That class list moves into one helper that the walker and the disabled control both call, so they cannot drift apart.
- The text is the same filtered text the link would have (`genesis_prev_link_text`, `genesis_next_link_text`), so visible text and accessible name match.
- Numeric: an `li.pagination-previous` as the first item and an `li.pagination-next` as the last item of the list, each followed by `"\n"` like the other items, so the inline-block spacing matches.
- Previous / Next: a `div.pagination-previous` or `div.pagination-next` inside the wrap, where a link would be. Previous / Next is already a two-column grid that keeps Next in column 2, so this changes the look, not the height.
- A list with only one page still prints no pagination at all, for grids and archives. A Previous / Next grid on page 1 with no next page still prints nothing.

### Knowing the last page

- Grids already know on every page: counting grids compare the page with the total, and non-counting grids read the extra row (`pagination_has_next`).
- Archives know from `max_num_pages`.
- FacetWP passes `total_pages`.

### Grids

`mai_get_grid_pagination_html()` builds the disabled control where it builds the link today, in the `$page > 1` and `$page < $max` (or `$has_next`) branches.

### Archives

Genesis has no hook to add items to its pagination. The disabled controls are added in a pure helper, for example `mai_add_disabled_posts_nav( string $html, string $type, int $page, int $max ): string`, called from `mai_posts_nav()` after the classes are added. It inserts only inside the Mai wrap (`.archive-pagination-wrap`), never into FacetWP's pager: on a FacetWP archive, `mai_facetwp_archive_pagination()` puts the FacetWP pager's own list in front of Genesis's inside the same buffer, and that list already carries `pagination-previous` items. The helper stays out of `mai_get_posts_nav_with_classes()`, which keeps its current job and tests.

### FacetWP

`mai_facetwp_genesis_pager()` gets its disabled controls in its own markup, copying its own links: the same fixed classes minus `facetwp-page` (FacetWP's script treats that class as clickable), plus `pagination-disabled`, `role="link"` and `aria-disabled="true"`, the same fixed text (`Previous`, `Next`), and `&nbsp;` before `</li>` like its other items.

### Styles

In `assets/scss/components/content/_archive-pagination.scss`, which ships in `footer.min.css` and `editor.min.css`:

```scss
.archive-pagination .pagination-disabled {
	--button-opacity: 0.5;
	--button-cursor: default;

	pointer-events: none;
}
```

- It uses the button's own `--button-opacity` and `--button-cursor` variables (`%button` in `abstracts/_extends.scss`). If a check shows a theme overriding them, fall back to plain `opacity`.
- `pointer-events: none` stops the button hover colour, which the existing `%button-disabled` placeholder does not.
- The selector is a class, not `[aria-disabled]`, because the editor preview sets `aria-disabled` on every grid link, and those must not grey out.
- The arrow is drawn from `.pagination-link`, so the disabled control keeps its arrow.

### The page swap script

No change. Clicks only act on links (`closest( 'a' )`), and a swap replaces the whole pagination element, disabled controls included.

## Tests

Genesis is not loaded in the integration harness, and `lib/support/facetwp.php` loads only when FacetWP is active, so:

- Grid tests run through `mai_get_grid_pagination_html()`.
- Archive tests run the pure helper on fixture HTML shaped like Genesis output, including a FacetWP archive buffer with the FacetWP pager in front, which must stay untouched.
- FacetWP tests `require_once` `lib/support/facetwp.php` and call `mai_facetwp_genesis_pager()`.

Existing tests:

- `test_numeric_falls_back_to_prev_next` asserts page 1 has no Previous. It changes to assert a disabled Previous. 2.43.0 is unreleased, so this is not shipped behaviour.
- `test_two_grids_page_independently` keeps passing (it counts links only), but its message "page 1 shows only Next" is updated.
- `test_numeric_omits_far_pages_and_respects_max_page` renders page 1 and will now include a disabled Previous. Its assertions still hold; confirm.
- `StructureLinksTest` stays unchanged, because the walker is unchanged.

New tests:

- Disabled Previous on page 1 and disabled Next on the last page, for Numeric and Previous / Next grids, and for a Numeric grid that cannot count.
- A one-page grid still renders nothing.
- The disabled control is a span with no `href`, `role="link"`, `aria-disabled="true"`, `pagination-disabled`, and the filtered link classes. A filter that removes all classes still leaves `pagination-disabled`.
- The archive helper adds the controls inside the Mai wrap only, for Numeric and Previous / Next, and leaves a FacetWP pager untouched.
- FacetWP page 1 and the last page, without `facetwp-page` on the disabled control.

## Checks before it ships

- Headless screenshots at 1280 and 390 wide, page 1, a middle page and the last page, for a grid and an archive, on at least two Mai themes and one child theme that styles `.archive-pagination a`. Phone height equal on every page.
- The accessibility tree shows the disabled control as a disabled link, and Tab skips it. A VoiceOver check if possible.
- The page swap still works from every page, and the disabled control never fetches.
- The editor preview shows the greyed controls.

## Calls made without Mike (confirmed 2026-12-07)

- FacetWP pagination gets the disabled controls too, so faceted archives match.
- WooCommerce pagination is left alone.
- The disabled control gets the classes from `mai_archive_pagination_link_classes`, so sites that change link classes change it too, plus a fixed `pagination-disabled`.
- `role="link"` with `aria-disabled="true"`, announced as an unavailable link.
- Half opacity, as in the mock-up, with no hover change.

## Page-number count (found in the build checks)

Numeric pagination, grids and archives alike, shows the current page with up to two pages either side, plus the first and last page (Genesis `genesis_numeric_posts_nav()`, copied by the grid builder). Pages near the ends show fewer numbers than middle pages: on 8 pages, page 1 shows `1 2 3 … 8` and page 4 shows `1 2 3 4 5 6 … 8`. In a theme with narrower buttons, a middle page can wrap to a second row at 390 wide while page 1 and the last page fit one (measured 77 / 106 / 77 px on an archive). Always showing Previous and Next removes the jump they caused; it does not make every page the same width. Mike chose on 2026-12-07 to ship this as it is and shorten the changelog line. Showing the same number of page slots on every page is a separate idea in `TODO.md`.

## Release

Ships in 2.43.0 with grid pagination, in the first beta. One `CHANGES.md` line in the 2.43.0 section: `Changed: Pagination always shows Previous and Next, greyed out when there is no page to go to.` (Shortened 2026-12-07: see "Page-number count" above.)
