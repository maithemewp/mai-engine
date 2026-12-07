<?php
declare(strict_types=1);

namespace BizBudding\MaiEngine\Tests\Integration;

use WP_HTML_Tag_Processor;

/**
 * Archive and FacetWP pagination always show Previous and Next, disabled at the ends.
 *
 * Genesis is not loaded in the integration harness, so the archive tests run
 * mai_add_disabled_posts_nav() on fixture HTML shaped like genesis_numeric_posts_nav() and
 * genesis_prev_next_posts_nav() output with the Mai wrap, after mai_get_posts_nav_with_classes().
 * lib/support/facetwp.php loads only when FacetWP is active, so its test requires it.
 */
final class ArchivePaginationDisabledTest extends MaiIntegrationTestCase {

	private const NUMERIC_OPEN = '<div class="archive-pagination pagination archive-pagination-numeric" role="navigation" aria-label="Pagination"><div class="wrap archive-pagination-wrap archive-pagination-numeric-wrap">';

	private const NUMERIC_CLOSE = '</ul></div></div>' . "\n";

	private const PREV_NEXT_OPEN = '<div class="archive-pagination pagination archive-pagination-prev-next"><div class="wrap archive-pagination-wrap archive-pagination-prev-next-wrap">';

	// The FacetWP pager as mai_facetwp_genesis_pager() builds it on page 2, wrapped by FacetWP.
	private const FACETWP_PAGER = '<div class="wrap facetwp-pager"><ul>'
		. '<li class="pagination-previous"><a class="facetwp-page pagination-link button button-secondary button-small" data-page="1">Previous</a>&nbsp;</li>'
		. '<li><a class="facetwp-page pagination-link button button-secondary button-small" data-page="1"><span class="screen-reader-text">Go to page</span> 1</a>&nbsp;</li>'
		. '<li class="active"><a class="facetwp-page pagination-link button button-small" aria-label="Current page" data-page="2"><span class="screen-reader-text">Go to page</span> 2</a>&nbsp;</li>'
		. '<li class="pagination-next"><a class="facetwp-page pagination-link button button-secondary button-small" data-page="3">Next</a>&nbsp;</li>'
		. '</ul></div>';

	// ---- Fixtures ----

	/** Genesis numeric pagination for a 3-page archive, through Mai's classes. */
	private function numeric( int $page ): string {
		$html = self::NUMERIC_OPEN . '<ul>';

		if ( $page > 1 ) {
			$html .= sprintf( '<li class="pagination-previous"><a href="/page/%d/">Previous</a></li>' . "\n", $page - 1 );
		}

		for ( $i = 1; $i <= 3; $i++ ) {
			$active = $i === $page;
			$html  .= sprintf( '<li%s><a href="/page/%d/"%s><span class="screen-reader-text">Page</span> %d</a></li>' . "\n", $active ? ' class="active" ' : '', $i, $active ? ' aria-current="page"' : '', $i );
		}

		if ( $page < 3 ) {
			$html .= sprintf( '<li class="pagination-next"><a href="/page/%d/">Next</a></li>' . "\n", $page + 1 );
		}

		return mai_get_posts_nav_with_classes( $html . self::NUMERIC_CLOSE, 'numeric' );
	}

	/** Genesis prev-next pagination for a 3-page archive, through Mai's classes. */
	private function prev_next( int $page ): string {
		$html  = $page > 1 ? sprintf( '<div class="pagination-previous"><a href="/page/%d/">Previous</a></div>', $page - 1 ) : '';
		$html .= $page < 3 ? sprintf( '<div class="pagination-next"><a href="/page/%d/">Next</a></div>', $page + 1 ) : '';

		return mai_get_posts_nav_with_classes( self::PREV_NEXT_OPEN . $html . '</div></div>', 'prev-next' );
	}

	/** The li or div elements inside the Mai wrap, as [ class, inner html ]. */
	private function wrap_items( string $html, string $tag ): array {
		$start = strpos( $html, 'archive-pagination-wrap' );
		$this->assertNotFalse( $start );

		preg_match_all( '#<' . $tag . '( class="([^"]*)")?\s*>(.*?)</' . $tag . '>#s', substr( $html, $start ), $matches, PREG_SET_ORDER );

		return array_map( static fn( array $m ): array => [ trim( $m[2] ?? '' ), $m[3] ], $matches );
	}

	/** Checks a disabled span's markup: classes, role, aria, no href, no tabindex, text. */
	private function assertDisabled( string $inner, string $label, string $type ): void {
		$tags = new WP_HTML_Tag_Processor( $inner );
		$this->assertTrue( $tags->next_tag() );
		$this->assertSame( 'SPAN', $tags->get_tag() );
		$this->assertSame( 'link', $tags->get_attribute( 'role' ) );
		$this->assertSame( 'true', $tags->get_attribute( 'aria-disabled' ) );
		$this->assertNull( $tags->get_attribute( 'href' ) );
		$this->assertNull( $tags->get_attribute( 'tabindex' ) );
		$this->assertSame( mai_add_classes( 'pagination-disabled', mai_get_pagination_link_classes( false, $type ) ), $tags->get_attribute( 'class' ) );
		$this->assertSame( $label, wp_strip_all_tags( $inner ) );
	}

	// ---- Archives ----

	public function test_numeric_page_1_adds_disabled_previous_first(): void {
		$out   = mai_add_disabled_posts_nav( $this->numeric( 1 ), 'numeric', 1, 3 );
		$items = $this->wrap_items( $out, 'li' );

		$this->assertSame( 'pagination-previous', $items[0][0] );
		$this->assertDisabled( $items[0][1], 'Previous', 'numeric' );
		$this->assertSame( 'pagination-next', end( $items )[0] );
		$this->assertStringContainsString( '<a ', end( $items )[1] );
		$this->assertSame( 1, substr_count( $out, 'pagination-disabled' ) );
		$this->assertStringContainsString( '<ul><li class="pagination-previous"><span', $out );
	}

	public function test_numeric_last_page_adds_disabled_next_last(): void {
		$out   = mai_add_disabled_posts_nav( $this->numeric( 3 ), 'numeric', 3, 3 );
		$items = $this->wrap_items( $out, 'li' );
		$last  = end( $items );

		$this->assertSame( 'pagination-next', $last[0] );
		$this->assertDisabled( $last[1], 'Next', 'numeric' );
		$this->assertSame( 'pagination-previous', $items[0][0] );
		$this->assertStringContainsString( '<a ', $items[0][1] );
		$this->assertSame( 1, substr_count( $out, 'pagination-disabled' ) );
		$this->assertStringEndsWith( '</span></li>' . "\n" . self::NUMERIC_CLOSE, $out );
	}

	public function test_middle_page_is_unchanged(): void {
		$numeric   = $this->numeric( 2 );
		$prev_next = $this->prev_next( 2 );

		$this->assertSame( $numeric, mai_add_disabled_posts_nav( $numeric, 'numeric', 2, 3 ) );
		$this->assertSame( $prev_next, mai_add_disabled_posts_nav( $prev_next, 'prev-next', 2, 3 ) );
	}

	public function test_prev_next_ends(): void {
		$first = mai_add_disabled_posts_nav( $this->prev_next( 1 ), 'prev-next', 1, 3 );
		$items = $this->wrap_items( $first, 'div' );

		$this->assertCount( 2, $items );
		$this->assertSame( 'pagination-previous', $items[0][0] );
		$this->assertDisabled( $items[0][1], 'Previous', 'prev-next' );
		$this->assertSame( 'pagination-next', $items[1][0] );
		$this->assertStringContainsString( '<a ', $items[1][1] );
		$this->assertStringStartsWith( self::PREV_NEXT_OPEN . '<div class="pagination-previous"><span', $first );

		$last  = mai_add_disabled_posts_nav( $this->prev_next( 3 ), 'prev-next', 3, 3 );
		$items = $this->wrap_items( $last, 'div' );

		$this->assertCount( 2, $items );
		$this->assertSame( 'pagination-previous', $items[0][0] );
		$this->assertStringContainsString( '<a ', $items[0][1] );
		$this->assertSame( 'pagination-next', $items[1][0] );
		$this->assertDisabled( $items[1][1], 'Next', 'prev-next' );
		$this->assertStringEndsWith( '</span></div></div></div>', $last );
	}

	public function test_single_page_unchanged(): void {
		$numeric   = self::NUMERIC_OPEN . '<ul></ul></div></div>';
		$prev_next = self::PREV_NEXT_OPEN . '</div></div>';

		$this->assertSame( $numeric, mai_add_disabled_posts_nav( $numeric, 'numeric', 1, 1 ) );
		$this->assertSame( $prev_next, mai_add_disabled_posts_nav( $prev_next, 'prev-next', 1, 1 ) );
		$this->assertSame( $numeric, mai_add_disabled_posts_nav( $numeric, 'numeric', 1, 0 ) );
	}

	public function test_other_types_and_missing_wrap_unchanged(): void {
		$numeric = $this->numeric( 1 );

		$this->assertSame( $numeric, mai_add_disabled_posts_nav( $numeric, 'load-more', 1, 3 ) );
		$this->assertSame( '<div><ul><li><a href="/">1</a></li></ul></div>', mai_add_disabled_posts_nav( '<div><ul><li><a href="/">1</a></li></ul></div>', 'numeric', 1, 3 ) );
		$this->assertSame( '', mai_add_disabled_posts_nav( '', 'numeric', 1, 3 ) );
	}

	public function test_prev_next_type_with_numeric_markup_unchanged(): void {
		// Another filter switched Genesis to numeric, so the Mai wrap holds a list, not prev-next divs.
		$numeric = $this->numeric( 1 );

		$this->assertSame( $numeric, mai_add_disabled_posts_nav( $numeric, 'prev-next', 1, 3 ) );
	}

	public function test_facetwp_pager_in_front_is_untouched(): void {
		// mai_facetwp_archive_pagination() puts the pager in front of the Mai wrap, inside the same element.
		$mai     = $this->numeric( 1 );
		$split   = strlen( '<div class="archive-pagination pagination archive-pagination-numeric" role="navigation" aria-label="Pagination">' );
		$numeric = substr( $mai, 0, $split ) . self::FACETWP_PAGER . substr( $mai, $split );
		$out     = mai_add_disabled_posts_nav( $numeric, 'numeric', 1, 3 );

		$this->assertSame( substr( $numeric, 0, $split + strlen( self::FACETWP_PAGER ) ), substr( $out, 0, $split + strlen( self::FACETWP_PAGER ) ) );
		$this->assertSame( 1, substr_count( $out, 'pagination-disabled' ) );
		$this->assertDisabled( $this->wrap_items( $out, 'li' )[0][1], 'Previous', 'numeric' );

		// The last page: the FacetWP list's pagination-next must not stop Mai's Next.
		$mai     = $this->numeric( 3 );
		$numeric = substr( $mai, 0, $split ) . self::FACETWP_PAGER . substr( $mai, $split );
		$out     = mai_add_disabled_posts_nav( $numeric, 'numeric', 3, 3 );
		$items   = $this->wrap_items( $out, 'li' );

		$this->assertSame( substr( $numeric, 0, $split + strlen( self::FACETWP_PAGER ) ), substr( $out, 0, $split + strlen( self::FACETWP_PAGER ) ) );
		$this->assertDisabled( end( $items )[1], 'Next', 'numeric' );

		// Prev-next with the pager in front.
		$mai       = $this->prev_next( 3 );
		$split     = strlen( '<div class="archive-pagination pagination archive-pagination-prev-next">' );
		$prev_next = substr( $mai, 0, $split ) . self::FACETWP_PAGER . substr( $mai, $split );
		$out       = mai_add_disabled_posts_nav( $prev_next, 'prev-next', 3, 3 );
		$items     = $this->wrap_items( $out, 'div' );

		$this->assertSame( substr( $prev_next, 0, $split + strlen( self::FACETWP_PAGER ) ), substr( $out, 0, $split + strlen( self::FACETWP_PAGER ) ) );
		$this->assertSame( 'pagination-next', end( $items )[0] );
		$this->assertDisabled( end( $items )[1], 'Next', 'prev-next' );

		// Prev-next page 1 with the pager in front: the pager's list and its Previous link stay as they are.
		$mai       = $this->prev_next( 1 );
		$prev_next = substr( $mai, 0, $split ) . self::FACETWP_PAGER . substr( $mai, $split );
		$out       = mai_add_disabled_posts_nav( $prev_next, 'prev-next', 1, 3 );
		$items     = $this->wrap_items( $out, 'div' );

		$this->assertSame( substr( $prev_next, 0, $split + strlen( self::FACETWP_PAGER ) ), substr( $out, 0, $split + strlen( self::FACETWP_PAGER ) ) );
		$this->assertSame( 1, substr_count( $out, 'pagination-disabled' ) );
		$this->assertSame( 'pagination-previous', $items[0][0] );
		$this->assertDisabled( $items[0][1], 'Previous', 'prev-next' );
		$this->assertSame( 'pagination-next', $items[1][0] );
		$this->assertStringContainsString( '<a ', $items[1][1] );
	}

	// ---- FacetWP ----

	public function test_facetwp_pager_ends(): void {
		require_once dirname( __DIR__, 3 ) . '/lib/support/facetwp.php';

		$disabled = '<span class="pagination-link button button-secondary button-small pagination-disabled" role="link" aria-disabled="true">%s</span>&nbsp;</li>';

		$first = mai_facetwp_genesis_pager( '', [ 'page' => 1, 'total_pages' => 3 ] );
		$this->assertStringStartsWith( '<ul><li class="pagination-previous">' . sprintf( $disabled, 'Previous' ), $first );
		$this->assertStringContainsString( '<li class="pagination-next"><a class="facetwp-page', $first );
		$this->assertSame( 1, substr_count( $first, 'aria-disabled="true"' ) );

		$last = mai_facetwp_genesis_pager( '', [ 'page' => 3, 'total_pages' => 3 ] );
		$this->assertStringContainsString( '<li class="pagination-next">' . sprintf( $disabled, 'Next' ), $last );
		$this->assertStringContainsString( '<li class="pagination-previous"><a class="facetwp-page', $last );
		$this->assertSame( 1, substr_count( $last, 'aria-disabled="true"' ) );

		// The disabled span is not a FacetWP page link.
		$tags = new WP_HTML_Tag_Processor( $last );
		while ( $tags->next_tag( 'SPAN' ) ) {
			if ( $tags->has_class( 'pagination-disabled' ) ) {
				$this->assertFalse( $tags->has_class( 'facetwp-page' ) );
				$this->assertNull( $tags->get_attribute( 'data-page' ) );
			}
		}

		// A middle page links both ways, with nothing disabled.
		$middle = mai_facetwp_genesis_pager( '', [ 'page' => 2, 'total_pages' => 3 ] );
		$this->assertStringNotContainsString( 'aria-disabled', $middle );
		$this->assertStringContainsString( '<li class="pagination-previous"><a class="facetwp-page', $middle );
		$this->assertStringContainsString( '<li class="pagination-next"><a class="facetwp-page', $middle );

		$single = mai_facetwp_genesis_pager( '', [ 'page' => 1, 'total_pages' => 1 ] );
		$this->assertStringNotContainsString( 'aria-disabled', $single );
		$this->assertStringNotContainsString( '<li', $single );
	}
}
