<?php
declare(strict_types=1);

namespace BizBudding\MaiEngine\Tests\Integration;

use Mai_Grid;
use Mai_Query_Cache;
use ReflectionProperty;
use WP_HTML_Tag_Processor;

/**
 * The markup of a paginated grid: the .entries attributes, the page links, the Load More link,
 * where the entry index starts and noindex on page 2 and later.
 *
 * The integration harness cannot run mai_do_entries_open(), mai_do_entries_close() or the real
 * Mai_Entry (no Genesis), so these tests assert on the pure builders those call.
 */
final class GridPaginationMarkupTest extends MaiIntegrationTestCase {

	private const KEY = 'abcd1234';

	private string $request_uri = '';

	public function set_up(): void {
		parent::set_up();

		$this->request_uri      = $_SERVER['REQUEST_URI'] ?? '';
		$_SERVER['REQUEST_URI'] = '/blog/';
		$_GET                   = [];
		mai_reset_grid_keys();
	}

	public function tear_down(): void {
		$_GET                   = [];
		$_SERVER['REQUEST_URI'] = $this->request_uri;
		mai_reset_grid_keys();
		Mai_Grid::$existing_post_ids = [];

		remove_all_filters( 'mai_load_more_args' );
		remove_all_filters( 'mai_post_grid_should_count' );
		remove_all_filters( 'mai_grid_max_page' );
		remove_all_filters( 'mai_grid_pagination_reload' );

		parent::tear_down();
	}

	// ---- Helpers ----

	/** The args a paginated grid carries into mai_do_entries_open() and mai_do_entries_close(). */
	private function args( array $overrides = [] ): array {
		return array_merge( [
			'pagination_key'      => self::KEY,
			'pagination_page'     => 1,
			'pagination_type'     => 'numeric',
			'pagination_has_next' => true,
			'pagination_total'    => 4,
		], $overrides );
	}

	/** @return array<int,array{href:string,rel:mixed,class:string,current:mixed,tabindex:mixed,disabled:mixed}> */
	private function links( string $html ): array {
		$links = [];
		$tags  = new WP_HTML_Tag_Processor( $html );

		while ( $tags->next_tag( 'A' ) ) {
			$links[] = [
				'href'     => (string) $tags->get_attribute( 'href' ),
				'rel'      => $tags->get_attribute( 'rel' ),
				'class'    => (string) $tags->get_attribute( 'class' ),
				'current'  => $tags->get_attribute( 'aria-current' ),
				'tabindex' => $tags->get_attribute( 'tabindex' ),
				'disabled' => $tags->get_attribute( 'aria-disabled' ),
			];
		}

		return $links;
	}

	private function page_arg( string $key = self::KEY ): string {
		return mai_get_grid_page_arg( $key );
	}

	/**
	 * Prints attributes the way genesis_attr() does (genesis/lib/functions/markup.php, the loop in
	 * genesis_attr()): falsy values are skipped and true prints the bare name. Genesis is not loaded
	 * in this harness, so the loop is mirrored here.
	 */
	private function genesis_open_tag( array $atts ): string {
		$output = '';

		foreach ( $atts as $key => $value ) {
			if ( ! $value ) {
				continue;
			}

			if ( true === $value ) {
				$output .= esc_html( $key ) . ' ';
			} else {
				$output .= sprintf( '%s="%s" ', esc_html( $key ), esc_attr( $value ) );
			}
		}

		return '<div ' . trim( $output ) . '>';
	}

	// ---- Tests ----

	public function test_unpaginated_atts_unchanged(): void {
		$atts = [
			'class' => 'entries entries-grid mai-grid',
			'style' => '--align-text:start;',
		];

		$this->assertSame( $atts, mai_get_grid_entries_atts( $atts, [ 'class' => 'x' ] ), 'no pagination keys at all' );
		$this->assertSame( $atts, mai_get_grid_entries_atts( $atts, [ 'pagination_type' => '' ] ), 'type empty' );
		$this->assertSame( '', mai_get_grid_pagination_html( [ 'class' => 'x' ] ), 'no pagination markup without a type' );
	}

	public function test_data_attributes(): void {
		$atts = mai_get_grid_entries_atts( [ 'class' => 'entries' ], $this->args( [ 'pagination_page' => 2 ] ) );

		$this->assertSame( self::KEY, $atts['data-mai-grid'] );
		$this->assertSame( '2', $atts['data-page'] );
		$this->assertSame( '4', $atts['data-pages'] );
		$this->assertStringContainsString( $this->page_arg() . '=3', $atts['data-next'] );
		$this->assertStringNotContainsString( '#', $atts['data-next'], 'the script fetches data-next, so it carries no fragment' );

		$last = mai_get_grid_entries_atts( [ 'class' => 'entries' ], $this->args( [ 'pagination_page' => 4, 'pagination_has_next' => false ] ) );

		$this->assertSame( '4', $last['data-page'] );
		$this->assertArrayNotHasKey( 'data-next', $last, 'the last page has no next' );

		$uncounted = mai_get_grid_entries_atts( [ 'class' => 'entries' ], $this->args( [ 'pagination_type' => 'load-more', 'pagination_total' => 0 ] ) );

		$this->assertArrayNotHasKey( 'data-pages', $uncounted, 'only a counted grid has data-pages' );
		$this->assertStringContainsString( $this->page_arg() . '=2', $uncounted['data-next'] );
	}

	public function test_id_added_only_without_anchor(): void {
		$atts = mai_get_grid_entries_atts( [ 'class' => 'entries' ], $this->args() );

		$this->assertSame( 'mai-grid-' . self::KEY, $atts['id'] );

		$anchored = mai_get_grid_entries_atts( [ 'class' => 'entries', 'id' => 'my-grid' ], $this->args( [ 'id' => 'my-grid' ] ) );

		$this->assertSame( 'my-grid', $anchored['id'], 'the anchor is kept' );

		$html = mai_get_grid_pagination_html( $this->args( [ 'id' => 'My Grid!' ] ) );

		foreach ( $this->links( $html ) as $link ) {
			$this->assertStringEndsWith( '#mygrid', $link['href'], 'links jump to the anchor as mai_do_entries_open() prints it' );
		}
	}

	public function test_numeric_markup_matches_archive(): void {
		$html = mai_get_grid_pagination_html( $this->args( [ 'pagination_page' => 2 ] ) );
		$tags = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue( $tags->next_tag( 'DIV' ) );
		$this->assertTrue( $tags->has_class( 'archive-pagination' ) );
		$this->assertTrue( $tags->has_class( 'pagination' ) );
		$this->assertTrue( $tags->has_class( 'archive-pagination-numeric' ) );
		$this->assertSame( 'navigation', $tags->get_attribute( 'role' ) );

		$this->assertTrue( $tags->next_tag( 'DIV' ) );
		$this->assertTrue( $tags->has_class( 'archive-pagination-wrap' ) );
		$this->assertTrue( $tags->has_class( 'archive-pagination-numeric-wrap' ) );

		$this->assertTrue( $tags->next_tag( 'UL' ), 'numbers sit in a list' );
		$this->assertTrue( $tags->next_tag( 'LI' ) );
		$this->assertTrue( $tags->has_class( 'pagination-previous' ) );

		$this->assertNoTagHasClass( $html, 'alignleft' );
		$this->assertNoTagHasClass( $html, 'alignright' );
		$this->assertNoTagHasClass( $html, 'page-numbers' );

		$links   = $this->links( $html );
		$current = array_values( array_filter( $links, static fn( array $link ): bool => 'page' === $link['current'] ) );

		$this->assertCount( 1, $current, 'one current page' );
		$this->assertStringContainsString( $this->page_arg() . '=2', $current[0]['href'] );

		// Previous, 1, 2, 3, 4, Next.
		$this->assertCount( 6, $links );

		foreach ( $links as $link ) {
			$classes = explode( ' ', $link['class'] );

			$this->assertContains( 'pagination-link', $classes );
			$this->assertContains( 'button', $classes );
			$this->assertContains( 'button-small', $classes );

			if ( 'page' === $link['current'] ) {
				$this->assertNotContains( 'button-secondary', $classes, 'the current page is the solid button' );
			} else {
				$this->assertContains( 'button-secondary', $classes );
			}
		}

		// The current page is inside li.active.
		$tags = new WP_HTML_Tag_Processor( $html );

		while ( $tags->next_tag( 'LI' ) ) {
			if ( $tags->has_class( 'active' ) ) {
				break;
			}
		}

		$this->assertTrue( $tags->has_class( 'active' ) );
		$this->assertTrue( $tags->next_tag( 'A' ) );
		$this->assertSame( 'page', $tags->get_attribute( 'aria-current' ) );

		// Previous and page 1 both go to page 1, which carries no page arg.
		$this->assertStringNotContainsString( $this->page_arg(), $links[0]['href'], 'previous to page 1' );
		$this->assertStringNotContainsString( $this->page_arg(), $links[1]['href'], 'page 1' );
		$this->assertStringContainsString( $this->page_arg() . '=3', $links[5]['href'], 'next' );
	}

	public function test_numeric_omits_far_pages_and_respects_max_page(): void {
		$html  = mai_get_grid_pagination_html( $this->args( [ 'pagination_page' => 5, 'pagination_total' => 10 ] ) );
		$hrefs = wp_list_pluck( $this->links( $html ), 'href' );

		// Previous, 1, 3, 4, 5, 6, 7, 10, Next.
		$this->assertCount( 9, $hrefs );
		$this->assertSame( 2, substr_count( $html, 'pagination-omission' ) );

		add_filter( 'mai_grid_max_page', static fn(): int => 3 );

		$html = mai_get_grid_pagination_html( $this->args( [ 'pagination_page' => 1, 'pagination_total' => 10 ] ) );

		foreach ( $this->links( $html ) as $link ) {
			$this->assertStringNotContainsString( $this->page_arg() . '=4', $link['href'], 'no link above the ceiling' );
		}
	}

	public function test_links_nofollow_and_fragment(): void {
		foreach ( [ 'numeric', 'prev-next', 'load-more' ] as $type ) {
			$html  = mai_get_grid_pagination_html( $this->args( [ 'pagination_type' => $type, 'pagination_page' => 2 ] ) );
			$links = $this->links( $html );

			$this->assertNotEmpty( $links, $type );

			foreach ( $links as $link ) {
				$this->assertSame( 'nofollow', $link['rel'], "{$type}: nofollow" );
				$this->assertStringEndsWith( '#mai-grid-' . self::KEY, $link['href'], "{$type}: opens at the grid" );
				$this->assertNull( $link['tabindex'], "{$type}: a normal link outside the editor" );
			}
		}
	}

	public function test_preview_links_inert(): void {
		foreach ( [ 'numeric', 'prev-next', 'load-more' ] as $type ) {
			$html = mai_get_grid_pagination_html( $this->args( [ 'pagination_type' => $type, 'pagination_page' => 2, 'preview' => true ] ) );

			foreach ( $this->links( $html ) as $link ) {
				$this->assertNotSame( '', $link['href'], "{$type}: keeps its href" );
				$this->assertSame( '-1', $link['tabindex'], $type );
				$this->assertSame( 'true', $link['disabled'], $type );
			}
		}
	}

	public function test_two_grids_page_independently(): void {
		$other                  = mai_get_grid_page_arg( 'ffffffff' );
		$_SERVER['REQUEST_URI'] = "/blog/?{$other}=3&foo=1";
		$_GET                   = [ $other => '3', 'foo' => '1' ];

		$html  = mai_get_grid_pagination_html( $this->args( [ 'pagination_type' => 'prev-next' ] ) );
		$links = $this->links( $html );

		$this->assertCount( 1, $links, 'page 1 shows only Next' );
		$this->assertStringContainsString( $this->page_arg() . '=2', $links[0]['href'] );
		$this->assertStringContainsString( "{$other}=3", $links[0]['href'], 'the other grid keeps its page' );
		$this->assertStringContainsString( 'foo=1', $links[0]['href'] );
	}

	public function test_numeric_falls_back_to_prev_next(): void {
		$term = self::factory()->term->create( [ 'taxonomy' => 'category' ] );

		for ( $i = 0; $i < 5; $i++ ) {
			self::factory()->post->create( [
				'post_status'   => 'publish',
				'post_date'     => gmdate( 'Y-m-d H:i:s', strtotime( "-{$i} days" ) ),
				'post_category' => [ $term ],
			] );
		}

		( new Mai_Query_Cache() )->flush_all();
		$this->go_to( home_url( '/' ) );

		add_filter( 'mai_post_grid_should_count', '__return_false' );

		$grid = new Mai_Grid( [
			'type'           => 'post',
			'post_type'      => [ 'post' ],
			'query_by'       => 'tax_meta',
			'posts_per_page' => 2,
			'excludes'       => [],
			'pagination'     => 'numeric',
			'taxonomies'     => [
				[ 'taxonomy' => 'category', 'terms' => [ $term ], 'current' => false, 'operator' => 'IN' ],
			],
		] );
		$grid->get_query();

		$args = ( new ReflectionProperty( Mai_Grid::class, 'args' ) )->getValue( $grid );

		$this->assertSame( 'prev-next', $args['pagination_type'] );

		$html = mai_get_grid_pagination_html( $args );
		$tags = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue( $tags->next_tag( 'DIV' ) );
		$this->assertTrue( $tags->has_class( 'archive-pagination-prev-next' ) );
		$this->assertStringNotContainsString( '<ul', $html );
		$this->assertStringContainsString( 'pagination-next', $html );
		$this->assertStringNotContainsString( 'pagination-previous', $html, 'page 1 has no Previous' );

		// The builder falls back on its own too, for a numeric grid that has no total.
		$html = mai_get_grid_pagination_html( $this->args( [ 'pagination_total' => 0 ] ) );

		$this->assertStringContainsString( 'archive-pagination-prev-next', $html );
	}

	public function test_load_more_link_markup(): void {
		$html = mai_get_grid_pagination_html( $this->args( [ 'pagination_type' => 'load-more', 'pagination_total' => 0 ] ) );
		$tags = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue( $tags->next_tag( 'P' ) );
		$this->assertTrue( $tags->has_class( 'has-xl-margin-top' ) );
		$this->assertTrue( $tags->has_class( 'has-text-align-center' ) );

		$this->assertTrue( $tags->next_tag( 'A' ) );
		$this->assertTrue( $tags->has_class( 'mai-load-more' ) );
		$this->assertTrue( $tags->has_class( 'button' ) );
		$this->assertStringContainsString( $this->page_arg() . '=2', (string) $tags->get_attribute( 'href' ) );
		$this->assertStringContainsString( '<svg', (string) $tags->get_attribute( 'data-loading' ) );
		$this->assertStringNotContainsString( 'animation', (string) $tags->get_attribute( 'data-loading' ), 'the stylesheet spins the spinner' );
		$this->assertSame( '%d more entries loaded', $tags->get_attribute( 'data-loaded' ) );
		$this->assertSame( '1 more entry loaded', $tags->get_attribute( 'data-loaded-one' ) );
		$this->assertSame( 'No more entries to show', $tags->get_attribute( 'data-no-entries' ) );
		$this->assertSame( 'mai-no-entries has-md-margin-top has-text-align-center', $tags->get_attribute( 'data-no-entries-class' ) );
		$this->assertStringContainsString( '>Load More</a>', $html );

		$this->assertSame( '', mai_get_grid_pagination_html( $this->args( [ 'pagination_type' => 'load-more', 'pagination_has_next' => false ] ) ), 'no link without a next page' );

		add_filter( 'mai_load_more_args', static fn( array $args ): array => array_merge( $args, [ 'button_text' => 'More <b>posts</b>', 'loaded_text' => 'Loaded "%d"', 'loaded_text_one' => 'One <new>' ] ) );

		$html = mai_get_load_more_html( 'https://example.org/?a=1', 'my-grid' );

		$this->assertStringContainsString( '>More &lt;b&gt;posts&lt;/b&gt;</a>', $html, 'filtered and escaped' );
		$this->assertStringContainsString( 'data-loaded="Loaded &quot;%d&quot;"', $html, 'loaded text filtered and escaped' );
		$this->assertStringContainsString( 'data-loaded-one="One &lt;new&gt;"', $html, 'one entry text filtered and escaped' );
		$this->assertStringContainsString( 'href="https://example.org/?a=1#my-grid"', $html );
		$this->assertStringContainsString( 'rel="nofollow"', $html );
		$this->assertStringNotContainsString( 'rel=', mai_get_load_more_html( 'https://example.org/page/2/', 'x', false ), 'archives leave rel off' );
	}

	public function test_swap_marker_for_numeric_and_prev_next(): void {
		foreach ( [ 'numeric', 'prev-next' ] as $type ) {
			$atts = mai_get_grid_entries_atts( [ 'class' => 'entries' ], $this->args( [ 'pagination_type' => $type ] ) );

			$this->assertArrayHasKey( 'data-mai-swap', $atts, $type );
			$this->assertTrue( $atts['data-mai-swap'], $type );
			$this->assertSame( 'Page %d loaded', $atts['data-page-loaded'], $type );
		}
	}

	public function test_swap_marker_survives_rendering(): void {
		foreach ( [ 'numeric', 'prev-next' ] as $type ) {
			$atts = mai_get_grid_entries_atts( [ 'class' => 'entries' ], $this->args( [ 'pagination_type' => $type ] ) );
			$tags = new WP_HTML_Tag_Processor( $this->genesis_open_tag( $atts ) );

			$this->assertTrue( $tags->next_tag( 'DIV' ), $type );
			$this->assertTrue( $tags->get_attribute( 'data-mai-swap' ), $type . ': printed bare' );
			$this->assertSame( 'Page %d loaded', $tags->get_attribute( 'data-page-loaded' ), $type );
			$this->assertSame( self::KEY, $tags->get_attribute( 'data-mai-grid' ), $type );
		}

		$cases = [
			'load-more' => $this->args( [ 'pagination_type' => 'load-more' ] ),
			'archive'   => $this->args( [ 'context' => 'archive' ] ),
			'preview'   => $this->args( [ 'preview' => true ] ),
		];

		foreach ( $cases as $name => $args ) {
			$tags = new WP_HTML_Tag_Processor( $this->genesis_open_tag( mai_get_grid_entries_atts( [ 'class' => 'entries' ], $args ) ) );

			$this->assertTrue( $tags->next_tag( 'DIV' ), $name );
			$this->assertNull( $tags->get_attribute( 'data-mai-swap' ), $name );
		}
	}

	public function test_swap_pagination_markup_the_script_selects(): void {
		foreach ( [ 'numeric', 'prev-next' ] as $type ) {
			$tags = new WP_HTML_Tag_Processor( mai_get_grid_pagination_html( $this->args( [ 'pagination_type' => $type, 'pagination_page' => 2 ] ) ) );

			// The script selects .entries > .archive-pagination, so the markup starts with it.
			$this->assertTrue( $tags->next_tag(), $type );
			$this->assertTrue( $tags->has_class( 'archive-pagination' ), $type . ': top-level element is .archive-pagination' );
		}

		$current = array_filter( $this->links( mai_get_grid_pagination_html( $this->args( [ 'pagination_page' => 2 ] ) ) ), static fn( array $link ): bool => 'page' === $link['current'] );

		$this->assertCount( 1, $current, 'numeric marks the current page link with aria-current' );
		$this->assertStringContainsString( $this->page_arg() . '=2', array_values( $current )[0]['href'] );
	}

	public function test_no_swap_marker_for_load_more_unpaginated_or_preview(): void {
		$cases = [
			'load-more'   => $this->args( [ 'pagination_type' => 'load-more' ] ),
			'unpaginated' => [ 'pagination_type' => '' ],
			'preview'     => $this->args( [ 'preview' => true ] ),
			'archive'     => $this->args( [ 'context' => 'archive' ] ),
		];

		foreach ( $cases as $name => $args ) {
			$atts = mai_get_grid_entries_atts( [ 'class' => 'entries' ], $args );

			$this->assertArrayNotHasKey( 'data-mai-swap', $atts, $name );
			$this->assertArrayNotHasKey( 'data-page-loaded', $atts, $name );
			$this->assertFalse( mai_grid_swaps_pages( $args ), $name );
		}
	}

	public function test_reload_filter_keeps_full_reloads(): void {
		$seen = null;

		add_filter(
			'mai_grid_pagination_reload',
			static function ( $reload, $args ) use ( &$seen ) {
				$seen = $args;
				return true;
			},
			10,
			2
		);

		$args = $this->args();
		$atts = mai_get_grid_entries_atts( [ 'class' => 'entries' ], $args );

		$this->assertArrayNotHasKey( 'data-mai-swap', $atts );
		$this->assertSame( $args, $seen, 'the filter receives the grid args' );
		$this->assertFalse( mai_grid_swaps_pages( $args ) );
	}

	public function test_page_loaded_text_default_and_filter(): void {
		$this->assertSame( 'Page %d loaded', mai_get_load_more_args()['page_loaded_text'] );

		add_filter( 'mai_load_more_args', static fn( array $args ): array => array_merge( $args, [ 'page_loaded_text' => 'On page %d' ] ) );

		$atts = mai_get_grid_entries_atts( [ 'class' => 'entries' ], $this->args() );

		$this->assertSame( 'On page %d', $atts['data-page-loaded'] );
	}

	public function test_grid_needs_script_for_swapping_grid_only(): void {
		$html = '<div>links</div>';

		$this->assertTrue( mai_grid_needs_script( $this->args(), $html ), 'numeric' );
		$this->assertTrue( mai_grid_needs_script( $this->args( [ 'pagination_type' => 'prev-next' ] ), $html ), 'prev-next' );
		$this->assertTrue( mai_grid_needs_script( $this->args( [ 'pagination_type' => 'load-more' ] ), $html ), 'load more, as today' );

		$this->assertFalse( mai_grid_needs_script( $this->args(), '' ), 'one page, no links' );
		$this->assertFalse( mai_grid_needs_script( $this->args( [ 'pagination_type' => 'load-more' ] ), '' ), 'load more without a link' );
		$this->assertFalse( mai_grid_needs_script( $this->args( [ 'preview' => true ] ), $html ), 'preview' );
		$this->assertFalse( mai_grid_needs_script( $this->args( [ 'pagination_type' => 'load-more', 'preview' => true ] ), $html ), 'load more preview' );
		$this->assertFalse( mai_grid_needs_script( $this->args( [ 'context' => 'archive' ] ), $html ), 'archive numeric' );
		$this->assertFalse( mai_grid_needs_script( [ 'pagination_type' => '' ], $html ), 'unpaginated' );

		add_filter( 'mai_grid_pagination_reload', '__return_true' );

		$this->assertFalse( mai_grid_needs_script( $this->args(), $html ), 'reload filter on' );
		$this->assertTrue( mai_grid_needs_script( $this->args( [ 'pagination_type' => 'load-more' ] ), $html ), 'load more ignores the reload filter' );
	}

	public function test_entry_index_start(): void {
		$this->assertSame( 3, mai_get_grid_entry_index_start( 2, 3 ) );
		$this->assertSame( 0, mai_get_grid_entry_index_start( 1, 3 ) );
		$this->assertSame( 24, mai_get_grid_entry_index_start( 3, 12 ) );

		// As mai_do_entries_open() uses it: reset, advance, then each entry takes the next index.
		$context = 'entry-grid'; // mai_get_entry_index_context( 'block' ), in entries.php, which the harness does not load.

		mai_get_index( $context, true );

		for ( $i = 0; $i < mai_get_grid_entry_index_start( 2, 3 ); $i++ ) {
			mai_get_index( $context );
		}

		$this->assertSame( 4, mai_get_index( $context ), 'the first entry of page 2 is per page + 1' );

		mai_get_index( $context, true );
	}

	public function test_noindex_on_page_2_only(): void {
		$arg = $this->page_arg();

		$_GET = [ $arg => '2' ];
		$this->assertTrue( apply_filters( 'wp_robots', [] )['noindex'] ?? false, 'page 2' );

		$_GET = [ mai_get_grid_page_arg( self::KEY . '-2' ) => '5' ];
		$this->assertTrue( apply_filters( 'wp_robots', [] )['noindex'] ?? false, 'a suffixed key' );

		$_GET = [ $arg => '1' ];
		$this->assertArrayNotHasKey( 'noindex', apply_filters( 'wp_robots', [] ), 'page 1' );

		$_GET = [];
		$this->assertArrayNotHasKey( 'noindex', apply_filters( 'wp_robots', [] ), 'no arg' );

		$_GET = [ 'mai-grid-nothex00-page' => '2', 'mai-grid-abcd123-page' => '2' ];
		$this->assertArrayNotHasKey( 'noindex', apply_filters( 'wp_robots', [] ), 'not a grid key' );

		$_GET = [ $arg => [ '2' ] ];
		$this->assertArrayNotHasKey( 'noindex', apply_filters( 'wp_robots', [] ), 'an array value' );
	}
}
