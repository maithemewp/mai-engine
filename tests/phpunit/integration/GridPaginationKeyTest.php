<?php
declare(strict_types=1);

namespace BizBudding\MaiEngine\Tests\Integration;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * The grid key, its page arg and the pagination type helpers in lib/functions/grid-pagination.php.
 */
final class GridPaginationKeyTest extends MaiIntegrationTestCase {

	private string $request_uri = '';

	public function set_up(): void {
		parent::set_up();
		$this->request_uri = $_SERVER['REQUEST_URI'] ?? '';
		mai_reset_grid_keys();
	}

	public function tear_down(): void {
		$_GET                   = [];
		$_SERVER['REQUEST_URI'] = $this->request_uri;
		mai_reset_grid_keys();
		remove_all_filters( 'mai_grid_max_page' );
		parent::tear_down();
	}

	public function test_key_is_8_hex_and_stable(): void {
		$args = [ 'post_type' => [ 'post' ], 'posts_per_page' => 12 ];

		$this->assertMatchesRegularExpression( '/^[a-f0-9]{8}$/', mai_get_grid_key( $args ) );
		$this->assertSame( mai_get_grid_key( $args ), mai_get_grid_key( $args ) );
	}

	public function test_key_ignores_preview_and_key_order(): void {
		$this->assertSame(
			mai_get_grid_key( [ 'a' => 1, 'b' => 2, 'preview' => true ] ),
			mai_get_grid_key( [ 'b' => 2, 'a' => 1 ] )
		);
		$this->assertSame(
			mai_get_grid_key( [ 'a' => [ 'x' => 1, 'y' => 2 ] ] ),
			mai_get_grid_key( [ 'a' => [ 'y' => 2, 'x' => 1 ] ] ),
			'nested keys are sorted too'
		);
	}

	public function test_key_changes_with_settings(): void {
		$this->assertNotSame(
			mai_get_grid_key( [ 'posts_per_page' => 12 ] ),
			mai_get_grid_key( [ 'posts_per_page' => 6 ] )
		);
	}

	public function test_duplicate_keys_get_suffixes(): void {
		$this->assertSame( 'abcd1234', mai_claim_grid_key( 'abcd1234' ) );
		$this->assertSame( 'abcd1234-2', mai_claim_grid_key( 'abcd1234' ) );
		$this->assertSame( 'abcd1234-3', mai_claim_grid_key( 'abcd1234' ) );
		$this->assertSame( 'ffffffff', mai_claim_grid_key( 'ffffffff' ), 'another key starts fresh' );
	}

	public function test_page_arg(): void {
		$this->assertSame( 'mai-grid-abcd1234-page', mai_get_grid_page_arg( 'abcd1234' ) );
		$this->assertSame( 'mai-grid-abcd1234-2-page', mai_get_grid_page_arg( 'abcd1234-2' ) );
	}

	public function test_requested_page(): void {
		$arg = mai_get_grid_page_arg( 'abcd1234' );

		$_GET = [ $arg => '2' ];
		$this->assertSame( 2, mai_get_requested_grid_page( 'abcd1234' ) );

		$_GET = [ $arg => 'abc' ];
		$this->assertSame( 1, mai_get_requested_grid_page( 'abcd1234' ) );

		$_GET = [ $arg => '-3' ];
		$this->assertSame( 1, mai_get_requested_grid_page( 'abcd1234' ) );

		$_GET = [ $arg => '' ];
		$this->assertSame( 1, mai_get_requested_grid_page( 'abcd1234' ) );

		$_GET = [ $arg => [ '5' ] ];
		$this->assertSame( 1, mai_get_requested_grid_page( 'abcd1234' ), 'an array is not a page' );

		$_GET = [];
		$this->assertSame( 1, mai_get_requested_grid_page( 'abcd1234' ) );
	}

	public function test_page_url_keeps_other_args(): void {
		$_SERVER['REQUEST_URI'] = '/x/?mai-grid-aaaaaaaa-page=3&foo=1';

		$url = mai_get_grid_page_url( 'bbbbbbbb', 2, 'g' );

		$this->assertStringContainsString( 'mai-grid-aaaaaaaa-page=3', $url );
		$this->assertStringContainsString( 'foo=1', $url );
		$this->assertStringContainsString( 'mai-grid-bbbbbbbb-page=2', $url );
		$this->assertStringEndsWith( '#g', $url );

		$first = mai_get_grid_page_url( 'aaaaaaaa', 1 );

		$this->assertStringNotContainsString( 'mai-grid-aaaaaaaa-page', $first );
		$this->assertStringContainsString( 'foo=1', $first );
		$this->assertStringNotContainsString( '#', $first );
	}

	public function test_page_url_stays_on_site(): void {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );

		foreach ( [ '//evil.example/x/?foo=1', '///evil.example/x/?foo=1', '/\\evil.example/x/?foo=1' ] as $uri ) {
			$_SERVER['REQUEST_URI'] = $uri;

			foreach ( [ mai_get_grid_page_url( 'aaaaaaaa', 2, 'g' ), mai_get_grid_page_url( 'aaaaaaaa', 1 ) ] as $url ) {
				$this->assertSame( $host, wp_parse_url( $url, PHP_URL_HOST ), "{$uri} gives {$url}" );
				$this->assertSame( $host, wp_parse_url( esc_url( $url ), PHP_URL_HOST ), "{$uri} escaped" );
				$this->assertStringContainsString( 'foo=1', $url );
			}
		}

		$_SERVER['REQUEST_URI'] = '/x/?foo=1';

		$this->assertSame( home_url( '/x/?foo=1&mai-grid-aaaaaaaa-page=2' ), mai_get_grid_page_url( 'aaaaaaaa', 2 ), 'path and args kept' );

		// A site in a subfolder keeps the folder once.
		$sub = static fn(): string => 'http://example.org/sub';
		add_filter( 'home_url', $sub );
		$_SERVER['REQUEST_URI'] = '/sub/x/?foo=1';

		$this->assertSame( 'http://example.org/sub/x/?foo=1&mai-grid-aaaaaaaa-page=2', mai_get_grid_page_url( 'aaaaaaaa', 2 ) );

		remove_filter( 'home_url', $sub );
	}

	public function test_pagination_type_rules(): void {
		$base = [ 'query_by' => 'tax_meta', 'posts_per_page' => 12, 'number' => 12, 'class' => '' ];

		$this->assertSame( '', mai_get_grid_pagination_type( $base ), 'no pagination setting' );

		foreach ( [ 'numeric', 'prev-next', 'load-more' ] as $type ) {
			$this->assertSame( $type, mai_get_grid_pagination_type( $base + [ 'pagination' => $type ] ), $type );
		}

		$this->assertSame( '', mai_get_grid_pagination_type( [ 'pagination' => 'bogus' ] + $base ), 'unknown value' );
		$this->assertSame( '', mai_get_grid_pagination_type( [ 'query_by' => 'id', 'pagination' => 'numeric' ] + $base ), 'hand-picked list' );
		$this->assertSame( '', mai_get_grid_pagination_type( [ 'posts_per_page' => 0, 'pagination' => 'numeric' ] + $base ), 'show all posts' );
		$this->assertSame( '', mai_get_grid_pagination_type( [ 'number' => 0, 'pagination' => 'numeric' ] + $base ), 'show all terms' );

		// The class counts as Load More only when nothing is set.
		$class = [ 'class' => 'mai-grid foo mai-grid-load-more' ];
		$this->assertSame( 'load-more', mai_get_grid_pagination_type( $class + $base ) );
		$this->assertSame( 'numeric', mai_get_grid_pagination_type( $class + $base + [ 'pagination' => 'numeric' ] ) );
		$this->assertSame( '', mai_get_grid_pagination_type( [ 'class' => 'mai-grid-load-more', 'query_by' => 'id' ] + $base ) );
		$this->assertSame( '', mai_get_grid_pagination_type( [ 'class' => 'mai-grid-load-more-2' ] + $base ), 'whole class only' );
	}

	public function test_without_legacy_plugin(): void {
		$this->assertFalse( mai_has_legacy_load_more() );
	}

	#[RunInSeparateProcess]
	public function test_legacy_plugin_keeps_the_class_grid(): void {
		eval( 'namespace Mai\LoadMore; class Ajax {}' );

		$this->assertTrue( mai_has_legacy_load_more() );

		$args = [ 'query_by' => 'tax_meta', 'posts_per_page' => 12, 'class' => 'mai-grid-load-more' ];

		$this->assertSame( '', mai_get_grid_pagination_type( $args ), 'the plugin serves it' );
		$this->assertSame( '', mai_get_grid_pagination_type( $args + [ 'pagination' => 'numeric' ] ), 'the plugin serves it even with a setting' );
	}

	public function test_max_page_filter(): void {
		$this->assertSame( 100, mai_get_grid_max_page( [] ) );

		add_filter( 'mai_grid_max_page', static fn() => 5 );
		$this->assertSame( 5, mai_get_grid_max_page( [] ) );

		remove_all_filters( 'mai_grid_max_page' );
		add_filter( 'mai_grid_max_page', static fn() => 0 );
		$this->assertSame( 1, mai_get_grid_max_page( [] ) );
	}

	public function test_pagination_default_is_none(): void {
		$this->assertSame( '', mai_get_wp_query_defaults()['pagination'] );
		$this->assertSame( '', mai_get_wp_term_query_defaults()['pagination'] );
	}

	public function test_pagination_sanitized(): void {
		$this->assertSame( 'load-more', mai_get_wp_query_sanitized( [ 'pagination' => 'load-more' ] )['pagination'] );
		$this->assertSame( '', mai_get_wp_query_sanitized( [ 'pagination' => 'bogus' ] )['pagination'] );
		$this->assertSame( 'prev-next', mai_get_wp_term_query_sanitized( [ 'pagination' => 'prev-next' ] )['pagination'] );
		$this->assertSame( '', mai_get_wp_term_query_sanitized( [ 'pagination' => 'bogus' ] )['pagination'] );
		$this->assertSame( 'numeric', mai_sanitize_grid_pagination( 'numeric' ) );
		$this->assertSame( '', mai_sanitize_grid_pagination( '' ) );
	}

	public function test_pagination_field_registered(): void {
		$expected = [
			''          => 'None',
			'numeric'   => 'Numeric',
			'prev-next' => 'Previous / Next',
			'load-more' => 'Load More',
		];

		$sets = [
			'mai_grid_block_posts_pagination' => mai_get_wp_query_fields(),
			'mai_grid_block_tax_pagination'   => mai_get_wp_term_query_fields(),
		];

		foreach ( $sets as $key => $fields ) {
			$found = array_values( array_filter( $fields, static fn( $field ) => ( $field['key'] ?? '' ) === $key ) );

			$this->assertCount( 1, $found, $key );
			$this->assertSame( 'pagination', $found[0]['name'] );
			$this->assertSame( 'select', $found[0]['type'] );
			$this->assertSame( $expected, $found[0]['choices'] );
			$this->assertArrayNotHasKey( 'desc', $found[0] );
		}
	}
}
