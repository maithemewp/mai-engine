# Grid pagination and Load More in Mai Engine

Status: agreed (Mike approved 2026-12-06)

## Why

Theme customers have asked for pagination in the Mai Post Grid and Mai Term Grid blocks for years. Mike held off because paging a grid touches the result cache, deferred excludes, the query optimizer, the ID tiebreaker and Exclude Displayed, and it was hard to do safely.

The second reason is security. Mai Load More's signed-out admin-ajax handler runs a WP_Query from whatever args the browser posts (mai-load-more `classes/class-ajax.php` around lines 25, 92 and 187), so anyone can post arbitrary query args. Mike decided to drop that endpoint. Grids get real page URLs, the way core's Query Loop does with `query-{id}-page`, and Load More becomes a link to the next page that a small script fetches and appends.

Mike decided on 2026-12-06 that Load More moves into Mai Engine. Mai Load More is only used on our own sites, so one sweep removes it from the sites that run it, and the repo is then archived.

## Goals

- Post and term grids render page N of themselves from a URL.
- A "Pagination" grid setting: None, Numeric, Previous / Next, Load More.
- Numeric and Previous / Next look exactly like archive pagination.
- Load More works without a nonce, without browser-supplied query args, and without JavaScript (it falls back to a normal link).
- Paging is correct with the result cache, deferred excludes, the optimizer, the tiebreaker, Exclude Displayed and Exclude Current.
- Mai Load More can be removed from every site without editing post content.
- Archive Load More moves into the engine too (phase 2), in the same release.

## Non-goals

- Changing the URL as Load More appends entries (no pushState for Load More). The back button returns to the page as first loaded.
- Infinite scroll.
- Swapping archive pages in place. Archive Numeric and Previous / Next keep full page reloads.
- User grids.
- Any search engine presence for paged grid URLs.

## Anti-goals

- A paged URL that shows a different grid's entries.
- A grid that has no pagination behaving any differently from today, in its query, its cache entry or its markup.
- Any browser input reaching a query, other than one page number per grid.
- A count query on a grid that does not need a total.

## How core does it (for reference)

Read from WordPress 7.1.5.

- The editor gives each Query Loop a `queryId`, its instance number in the editor session, saved with the post (`block-library.js` around line 64831). Blocks never opened in the editor have none and share the fallback key `query-page`. Two Query Loops on one page can share a number.
- The page number is read from `$_GET[ 'query-{id}-page' ]` (`wp-includes/blocks/post-template.php:50`).
- Paging is by offset: `offset = perPage * (page - 1) + offset` (`wp-includes/blocks.php`, `build_query_vars_from_query_block()`).
- The Next and Numbers blocks each run the query again to read `max_num_pages`.
- Core does nothing for search engines. On a singular page `wp_get_canonical_url()` drops unknown query args, so the canonical already points at the base page.

## Decisions Mike made

1. **Grid ID: a hash of the grid's settings.** Mike delegated this one. The render counter `mai_get_index( 'entries' )` was rejected because it shifts when an earlier grid renders only for some visitors. Core's way (save an ID on the next editor save) was rejected because most saved grids would never get one. The first draft used ACF's block ID, which turned out wrong on two counts, found by the Mai Load More session and confirmed in the code: ACF forces a `block_` prefix onto the ID before the render callback sees it (`acf_render_block()` calls `acf_prepare_block()`, `vendor/wpengine/advanced-custom-fields-pro/pro/blocks.php:884`), and `acf_get_block_id()` returns a saved `id` attribute as is when old content has one (`pro/blocks.php:2047`), so copy-pasted ACF 5 era blocks share it. The engine hashes the settings itself instead (below).
2. **Load More moves into the engine.** Mai Load More is removed or converted on the sites that run it in one sweep, then archived.
3. **Paged grid URLs are invisible to search engines.** "Pretend the extra pages don't exist." Page links and the Load More link carry `rel="nofollow"`. Canonicals and sitemaps are left alone. (Changed 2026-12-07: page 2 and later no longer get `noindex`. Mike judged it too aggressive; indexing is the SEO plugin's call.)
4. **Pagination sits inside the grid.** The grid's Margin Bottom setting applies below the pagination, not below the entries.
5. **"Never count" filters are `mai_post_grid_should_count` and `mai_term_grid_should_count`.** `count_total` stays free for a future filter on the number itself.
6. **Phases 1 and 2 are one plan and one release.** The sweep then deletes Mai Load More from every site at once, closing its admin-ajax endpoint everywhere with no long overlap.
7. **The recent grid cache work must not get worse or stop working.** See "Grid cache safety".
8. **Grid Numeric and Previous / Next swap pages in place** (Mike, 2026-12-06, after the first build). No UI setting. A developer filter keeps full reloads for sites that need a pageview per page. Grids only, never archives. See "Swapping grid pages in place".

## Grid cache safety

This is a hard requirement from Mike. The 2.40 to 2.42 grid cache work (result cache, deferred excludes, after-page rebuild, optimizer, tiebreaker) must work exactly as it does today.

- **Grids without pagination are untouched.** Their final query args, cache key, deferral decision, tiebreaker and markup are identical to today. A test builds each existing grid shape with Pagination off and asserts the final query args are unchanged from the current code.
- **Each page is its own cache entry.** The page number reaches the query only as `offset`, so a page's key is stable and shared by every visitor on that page. Per-view IDs never enter it. The page ceiling bounds how many entries one grid can create.
- **Page 1 deferral with the extra row.** A non-counting paginated grid on page 1 can still defer, padding on top of `per page + 1`. Tests cover the kept path (`Mai_Query_Cache::pre_query_kept()`), the fallback path and the after-page rebuild for such a grid, and confirm the grid shows `per page` entries and the right has-next answer in each.
- **Counting grids.** `can_defer_excludes()` keeps declining them and `pre_query_kept()` keeps refusing them (`class-mai-query-cache.php:716`). A test confirms `found_posts` and `max_num_pages` are right on a cache hit as well as a miss.
- **Optimizer.** It already refuses counting grids (`class-mai-post-grid-query-optimizer.php:681` requires `no_found_rows`). It also declines a grid rendering page 2 or later, so those pages run the normal statement. Proving the swapped statement returns the same rows deep into a list is not worth it for pages most visitors never reach. Page 1, including a grid with its own Offset setting, is treated exactly as today.
- **Tiebreaker.** Every paging grid gets it, so offset pages never overlap or skip on ties.
- **Every existing grid cache test passes unchanged**, including the integration suite in random order.

## Design

### Grid ID and URL

- The grid key is the first 8 hex characters of an md5 of the args passed to `Mai_Grid`'s constructor, with keys sorted recursively and `preview` left out. It is taken before sanitizing and before the `mai_grid_args` filter, so a filter that adds per-viewer or per-request values cannot change the key between page 1 and page 2.
- Block grids and grids built in PHP (`mai_do_post_grid()`, `mai_do_term_grid()`, used by at least one client plugin) get their key the same way. ACF's block ID is not used.
- The key is always 8 hex characters.
- Two grids in one request with the same key get `-2`, `-3` added in render order, tracked in a static registry for the request.
- The page arg is `mai-grid-{key}-page`, for example `?mai-grid-3f9a1c2b-page=2` or `?mai-grid-3f9a1c2b-2-page=2`. It follows core's `query-{id}-page` pattern.
- The page number is `absint()` of that arg. Anything below 2 is page 1, and page 1 links carry no arg.
- Page links are built from the current URL with only this grid's arg changed (`add_query_arg()` / `remove_query_arg()`), so other query args, including another grid's page arg, are kept. Two paginated grids on one page page independently.
- Changing a grid's settings changes its key. An old page 2 link then shows page 1. That is acceptable.

### Pagination setting

- New field "Pagination" in the Entries tab of both grids, after Number of Entries, with choices None (default), Numeric, Previous / Next and Load More. The labels match the archives' "Entry Pagination Type" (`lib/functions/customizer.php:838`).
- Stored as `pagination`: `''`, `numeric`, `prev-next` or `load-more`. Sanitized to that list. Defaults added to the post and term query defaults.
- Hidden when Get Entries By is a hand-picked list (`query_by` = `id`), and ignored when Number of Entries is 0 (show all). Neither case pages.
- A grid with the class `mai-grid-load-more` and no Pagination value counts as Load More. This is how existing Mai Load More content keeps working after the sweep.

### Querying page N

- Offset: `offset = grid offset + (page - 1) * per page`, for post and term grids, the same as core and Mai Load More (`class-ajax.php:120`).
- **Has next page, without a count.** When Pagination is on and the grid does not count, it asks for `per page + 1` rows and drops the extra row before rendering. The extra row's presence means there is a next page. `no_found_rows` stays true. The extra row is added after every `mai_post_grid_query_args` filter has run, in `get_query()`, so filters still see the grid's own per-page number. Term grids do the same with `number + 1`.
- **The extra row is dropped before anything else sees it**: before thumbnail priming, before rendering, and above all before the grid records its shown IDs in `Mai_Grid::$existing_post_ids` or `$existing_term_ids`. Otherwise a lower grid using Exclude Displayed would leave out a post nobody saw. `$query->posts`, `post_count` and `$query->post` are left as if the grid had asked for `per page`. A test covers the Exclude Displayed case.
- **Counting.** Only Numeric counts, and only when `mai_post_grid_should_count` (or `mai_term_grid_should_count`) returns true. Both filters receive `true` and the grid args, and fire only for grids with Pagination on. A counting post grid sets `no_found_rows` false. A counting term grid gets its total from `wp_count_terms()` with the same args less `number` and `offset`, except a hierarchical taxonomy with Hide Empty, where core's count drops empty parents the real query keeps, so it counts the IDs instead. Total pages subtract the grid's own Offset, so it never adds a phantom last page. Mai_Query_Cache already stores `found` with a cache entry (`class-mai-query-cache.php:832`), so cached counting grids keep their total.
- **Numeric on a grid that cannot count** shows Previous / Next instead. mai-reactions and mai-collections return false for their "the person viewing" lists (Mike decided on 2026-12-06 that those lists never show a total, because counting a big list is slow).
- **Deferred excludes.** Unchanged rules. `can_defer_excludes()` already declines any offset, so pages 2 and later never defer, and it declines counting grids. Page 1 of a non-counting paginated grid can still defer, padding on top of `per page + 1`.
- **Tiebreaker.** It applies to every grid that pages, counting or not. The reason counting grids skipped it (Mai Load More reran saved args without the marker, `class-mai-grid.php:264`) disappears once every page renders through Mai_Grid. The one exception is a grid still served by an active Mai Load More plugin, which keeps today's behaviour. The comment at `class-mai-grid.php:886` about counting grids and padding stays true and stays.
- mai-reactions and mai-collections replace the ORDER BY in `posts_clauses`, which runs after `posts_orderby`, so the tiebreaker is dropped there. Their own order ends on the reaction row's primary key, so it is already deterministic (confirmed by the mai-reactions session). Their term grids do the same in `terms_clauses` for `orderby` `reaction_date` and `saved_date`.
- **Term grids have no tiebreaker today.** Sorting by count or name can tie, and offset pages over ties can repeat or skip terms. A paging term grid gets a `term_id` tiebreak appended to its ORDER BY (through `terms_clauses` or `get_terms_orderby`), in the sort's direction, unless the ORDER BY already names the term ID. A `terms_clauses` callback that replaces the ORDER BY later, as mai-reactions does, wins, which is fine because theirs is already deterministic.
- **Page ceiling.** A very large page number becomes a very large OFFSET, which is slow on big tables. A page above `mai_grid_max_page` (filter, default 100, receives the grid args) is treated as past the end without running the query. Pagination links never go above it either.
- **A page past the end**, whether found by the query or by the ceiling, renders the grid's No Results behaviour.
- **Exclude Displayed and Exclude Current** need nothing special. Every page is a full server render for the person viewing, so the grids above render the same posts as on page 1, and per-viewer args (private statuses for editors, `mai_reacted_by`, `mai_saved_by`, `current_children`) come out right.

### Entry index

- On page N the entry index starts after the entries of earlier pages, so the first entry of page 2 gets index `per page + 1`. This keeps `--entry-index` and anything keyed on the index (ad slots, eager first images) from repeating on appended entries.
- Mai Load More advanced the index `paged * per_page` times (`class-ajax.php:172-184`). Whether that was off by one has not been checked. The builder confirms the right start with a test.
- The builder finds every feature keyed on the entry index or on "first image in a grid" (in the engine and in Mai Performance Images) and confirms that none of them run on page 2 or later. Page 2+ images must never load eagerly or with high fetch priority, because they are appended below the fold.
- The same holds for archives in phase 2. An archive's page 2 is a normal page view today, so its first entries can be treated as "first on the page". When those entries are appended by Load More they must not carry eager or high-priority images. The server renders page 2 the same for a visit and a fetch, so the Load More script sets `loading="lazy"` and removes `fetchpriority` on images it appends. Direct visits to archive page 2 are unchanged. (Mai Performance Media, folder `mai-performance-media`, makes the first entries of every loop eager; the script covers that too, and a change there is reported, not made.)

### Markup

On the `.entries` element (`mai_do_entries_open()`), for a grid with Pagination on:

- `data-mai-grid="{key}"`
- `data-page="{N}"`
- `data-pages="{total}"`, only when counted
- `data-next="{url}"`, only when there is a next page
- An `id` when the grid has no anchor: `mai-grid-{key}`. Page links end in `#` plus the grid's id, so the next page opens at the grid.

Inside `.entries`, after `.entries-wrap`:

- **Numeric and Previous / Next:** the same markup and classes as archive pagination (`lib/structure/pagination.php`, `mai_get_posts_nav_with_classes()`), so no new CSS. Every link gets `rel="nofollow"`.
- **Load More:** `<p class="{button_wrap_class}"><a class="mai-load-more {button_class}" href="{next url}#{id}" rel="nofollow">{button_text}</a></p>`, with the classes and text from the existing `mai_load_more_args` filter and its defaults (button_wrap_class `has-xl-margin-top has-text-align-center`, button_class `button`, button_text `Load More`, button_text_loading a spinner SVG, no_entries_text `No more entries to show`, no_entries_class `mai-no-entries has-md-margin-top has-text-align-center`). Only rendered when there is a next page.

### Load More script

- A small script, enqueued only when a Load More grid or archive renders. No page without Load More loads it. See "Script performance" for the loading rules.
- On click: stop the link, show the loading state (`aria-disabled="true"`, text kept at opacity 0 so the width holds, spinner centred, as Mai Load More does today), `fetch()` the link's URL, parse it with DOMParser, find `[data-mai-grid="{key}"]`, append its `.entries-wrap` children into this grid's `.entries-wrap`, then copy over the new `data-page` and `data-next` and the link's href.
- Clicks while a fetch is running are ignored. An `<a>` cannot be disabled, and a double click would otherwise append the same page twice.
- Entries already in the grid are skipped when appending. Page 1 often comes from a page cache for days while page 2, with its query arg, is fresh, so posts published in between shift the offset. Each entry needs a reliable ID marker for this; the builder picks one (for example a `data-id` the engine adds to each entry, or the post class). Mai Load More had the same flaw.
- Accepted as today's behaviour: a Load More grid above a grid using Exclude Displayed can append posts the lower grid already shows, because the Load More grid's own list only excludes the grids above it. Skipping duplicates within the grid can leave a batch short by the entries skipped. Mai Load More behaves the same way.
- Accessibility: focus moves to the first new entry, and an `aria-live="polite"` region announces how many entries loaded.
- When the fetched grid has no next page, remove the link and add the no-entries text in a `<p>` with no_entries_class after `.entries-wrap`.
- When the fetch fails or the grid is not found, follow the link as a normal navigation.
- Without JavaScript the link is a normal link to the next page.
- The fetch sends cookies for the same origin, so a signed-in person gets their own page 2 (private posts, their reactions).
- Scripts inside fetched entries do not run, the same as with Mai Load More today.

### Swapping grid pages in place

Added 2026-12-06 after the first build. Mai Post Grid and Mai Term Grid only.

- Clicking a Numeric or Previous / Next link in a grid fetches the current URL with only this grid's page arg changed to the link's page, with the same fetch, timeout and fallback rules as Load More (Load More fetches the link's own href), and replaces this grid's `.entries-wrap` children and its pagination with the fetched grid's. The page does not reload. Core's Query Loop does the same when "Reload full page" is off: it fetches the whole page, parses it and swaps the query's region (`wp-includes/js/dist/script-modules/interactivity-router/index.js`).
- The server still renders the whole page for each fetch. The saving is in the browser: no reload of styles, scripts and images, no flash, no jump.
- The URL changes with `history.pushState()`, so refresh and sharing show the same page. The pushed URL is built when the swap finishes, from the URL at that moment with only this grid's page arg changed, so a swap that finished on another grid in the meantime is kept. The link's own href is not used, because it can be stale after another grid swapped, which would drop that grid's page arg. Back and Forward cancel any swap still loading on any grid, so a pending click never adds history on top. On Back and Forward, every swapping grid whose page in the URL differs from the page it shows is swapped from one fetch of that URL, without adding history. When no grid differs (an anchor jump, or an entry no swap made), nothing is fetched. A failed fetch there reloads the page with `location.reload()`, which keeps Forward. `location.replace()` is not used, because on a URL ending in a #hash it is a same-document jump that fires popstate again and loops.
- After a swap: copy the fetched `.entries` `data-page`, `data-pages` and `data-next`, scroll the grid's top into view when it is above the viewport, move focus to the grid (`tabindex="-1"`), and announce "Page N loaded" (filterable text) in the grid's polite live region.
- Every image in swapped entries gets `loading="lazy"` and loses `fetchpriority`, as with Load More.
- Fallback to a normal navigation, exactly as Load More does: off-origin URL, fetch error or timeout, non-OK status, the grid not found in the fetched page, or the fetched grid's `data-page` not matching the page asked for (a page cache that ignores query strings). Modified clicks (new tab) are left alone. Without JavaScript the links are normal links.
- Clicks during a fetch are ignored.
- Scripts inside swapped entries do not run, the same as Load More. Analytics see no new pageview.
- **Keeping full reloads.** `mai_grid_pagination_reload` (filter, default `false`, receives the grid args) returning true leaves that grid's links as normal links, for sites that need a pageview and fresh ads per page. No UI setting.
- The script loads on pages with a swapping grid as well as on pages with Load More. A page with only reloading grids, or only archives, loads no script.
- Search engines: unchanged. Links keep `rel="nofollow"`.
- Editor preview: unchanged, links stay inert.

### Script performance

Mike's requirement: the Load More script must never block rendering or slow the page.

- Plain JavaScript with no dependencies. No jQuery, no Interactivity API, no polyfills.
- Enqueued during render only when Load More is used, through the engine's existing `mai_enqueue_asset()` path (`lib/functions/enqueue.php:182`) with `in_footer` and the `defer` strategy. It is never in the head and never render blocking.
- Nothing runs at page load except attaching one delegated click listener on the document, plus one `popstate` listener on the window for grid page swaps. No DOM scanning, no layout reads, no observers, no timers.
- No prefetching on hover or scroll. Each fetch is a full server render, so it only happens on a click.
- Minified and committed built. Target: under 2 KB gzipped. The plan records the measured size.
- The loading spinner's keyframes and the loading state live in a stylesheet, not in a style tag injected per click as Mai Load More does today. That CSS is tiny and only styles states after a click, so it loads with the script in the footer, only on pages using Load More. It never adds to the main stylesheet every page loads.
- Appended images keep `loading="lazy"`, so a click does not download a batch of offscreen images at once.
- The plan checks the result on a test page: no new render-blocking resource in a Lighthouse or DevTools trace, and no long task at load from this script.

### Search engines

- The engine adds no robots directives. Whether a grid page URL is indexed is up to WordPress and the site's SEO plugin, the same as core's Query Loop pages and FacetWP filter URLs. Mike removed the `noindex` filter on 2026-12-07 as too aggressive.
- All page links and the Load More link carry `rel="nofollow"`.
- Canonicals and sitemaps are untouched.

### Coexisting with Mai Load More, and the sweep

- While Mai Load More is active, the engine leaves grids with the `mai-grid-load-more` class exactly as they are today, whatever their Pagination setting says: no engine pagination, no engine script, and Mai Load More's found-rows filter still applies. The plugin adds its button to every grid with the class (`class-post-grid.php:29`, `class-term-grid.php:31`), so anything else would show two.
- When Mai Load More is not active, the engine answers the old admin-ajax actions `mai_load_more_posts` and `mai_load_more_terms` (signed in and out) with `wp_send_json_error()` and nothing else. Old cached pages then remove their button cleanly, because the old script removes it on a false success. A `TODO.md` line records when to remove the stubs.
- The sweep itself is an operations step outside this repo: deactivate and delete Mai Load More on the sites that run it, and move any archive setting (sites turn archive Load More on with the `mai_load_more_archive_should_run` filter in functions.php) to the engine once phase 2 ships.
- Right after deleting the plugin, the sweep purges each site's page cache and CDN. Old cached pages otherwise keep a `<button>` whose script (`plugins/mai-load-more/build/mai-load-more.js`) now returns 404, so it never reaches the stub. The stubs stay as cover for a CDN that still holds the old script.
- The old control was `button.mai-load-more`, the new one is `a.mai-load-more`. The sweep greps child themes for CSS written against `button.mai-load-more`.

### Phase 2: archive Load More (same plan and release)

- **Customizer.** No new panel or section. Each content archive already has its own "Entry Pagination Type" setting (Numeric, Previous / Next) under Customizer > Content Archives, one per post type and taxonomy (`lib/customize/content-archives.php`, `lib/functions/customizer.php:838`). That setting gains a third choice, Load More, stored as `load-more`. So Load More can be on for the blog and off for a product category.
- The engine also honours `mai_load_more_archive_should_run`: when it returns true, that archive uses Load More whatever the setting says, so sites that set it in functions.php keep working after the sweep. Its second argument keeps the shape Mai Load More passed. When an archive is set to Load More but cannot use it (FacetWP, or Mai Load More still active), it shows Numeric pagination.
- Archives already have `/page/N/`, which are real archive pages. The Load More link points at the next archive page (`get_next_posts_page_link()`), and the same script appends from the main `.entries-archive`, which gets the same `data-page`, `data-next` and (as a key) a fixed `data-mai-grid="archive"`.
- Archive links are left followable and archive pages get no noindex. Paged archives are real archives, and their search engine treatment stays exactly as today: core outputs no canonical on archives (`rel_canonical()` returns early when not singular, `wp-includes/link-template.php:4116`), so `/page/N/` is whatever the site's SEO plugin makes it. The Load More link is a plain `<a href>` to the next archive page, so crawlers can still walk every page, the same way they do with Previous / Next today.
- The archive pagination is removed the way Mai Load More does it today: `remove_action( 'genesis_after_endwhile', 'mai_posts_nav', 9 )` and `remove_action( 'genesis_after_endwhile', 'genesis_posts_nav' )`, both needed.
- When FacetWP drives the archive (`mai_do_loop()` wraps it in `.facetwp-template`, `lib/structure/loop.php:75`), Load More falls back to the normal pagination. FacetWP rewrites the query and its own pagination, and appending pages across a faceted URL has never been tested.

### Editor preview

The block preview shows page 1 with its pagination, so editors see what they picked. Links do nothing inside the editor.

## Constraints

- Mai Engine branches deploy as-is, with committed vendor and no build step. A built asset (the Load More script) is committed built, and a clean tree must rebuild byte for byte.
- No shipped asset URL changes.
- PHP floor as declared by the plugin.
- Every count comes from the server. Nothing reaches a query from the browser except one page number.
- No client names anywhere in the repo.

## Performance to measure

- Each Load More click renders the whole page, and page caches often skip URLs with query args. The plan includes timing a page 2 render against a page 1 render on a large local site, with Redis on and off.
- The `per page + 1` row and the count for Numeric are measured against today's grid query on the same site.
- These numbers are reported to Mike before the branch merges into `develop`. They are not an automatic gate: Load More still works when page 2 is slower, and Mike decides whether a result needs a change first.

## Other repos

This plan changes only Mai Engine. Release order: the engine ships first. mai-reactions and mai-collections then add their `mai_post_grid_should_count` and `mai_term_grid_should_count` callbacks in their own releases. Until they do, nobody has Numeric set on those lists, because the Pagination setting is new. Mai Performance Images is only read during the build, to confirm nothing index-keyed runs on page 2 and later; a needed change there is reported, not made.

## Minimum engine version

The first release that includes phases 1 and 2, expected to be 2.43.0 since this adds a feature. Mike decides the release.

## Left to the builder

- Field placement and the exact field key, following `lib/fields/wp-query.php` and the term equivalent.
- How the archive pagination markup is generated for a grid (reuse `paginate_links()` with a custom format, or build the list directly), as long as the output matches archive pagination.
- How the script is built and enqueued, following the engine's existing asset pipeline.
- Test layout, following the existing unit and integration suites.

## Calls made without Mike (confirmed 2026-12-07)

- The Pagination field is hidden for hand-picked lists and ignored for show-all.
- The tiebreaker applies to counting grids too.
- Paging term grids get a `term_id` tiebreaker, which term grids never had.
- Page numbers are capped by `mai_grid_max_page` (default 100) for every grid, and anything past the cap or the last page shows No Results.
- Page links keep every other query arg, so two paginated grids on a page page independently.
- Archive Load More falls back to normal pagination when FacetWP drives the archive.
- The Load More script loads deferred in the footer, only where Load More is used, with no work at page load beyond one click listener.
- No pushState for Load More, so the back button goes to the page as first loaded. Mike decided this on 2026-12-07, as he did the URL push for grid Numeric and Previous / Next.
- The engine answers the old admin-ajax actions with an error until the stubs are removed.
- The grid gets an `id` (`mai-grid-{key}`) when it has no anchor.
- The grid key hashes the constructor args itself instead of using ACF's block ID.
- While Mai Load More is active, any grid with its class is left to it, whatever Pagination says.
- Load More skips entries already in the grid, and moves focus and announces new entries.
- The sweep purges page caches and the CDN right after deleting the plugin.
- Performance numbers go to Mike before merging, not as an automatic gate.
- Other repos stay out of this plan. The engine ships first.
- Swapped grid pages announce "Page N loaded" and move focus to the grid.
- The reload filter is named `mai_grid_pagination_reload`.
