<?php
declare(strict_types=1);

namespace BizBudding\MaiEngine\Tests\Integration;

use Mai_Grid;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use RuntimeException;

/**
 * Coexisting with Mai Load More, and the stubs for its old admin-ajax actions.
 */
final class GridPaginationLegacyTest extends MaiIntegrationTestCase {

	private const ACTIONS = [
		'wp_ajax_mai_load_more_posts',
		'wp_ajax_nopriv_mai_load_more_posts',
		'wp_ajax_mai_load_more_terms',
		'wp_ajax_nopriv_mai_load_more_terms',
	];

	public function set_up(): void {
		parent::set_up();
		$_GET = [];
		mai_reset_grid_keys();
		Mai_Grid::$existing_post_ids = [];
	}

	public function tear_down(): void {
		$_GET = [];
		mai_reset_grid_keys();
		Mai_Grid::$existing_post_ids = [];

		foreach ( self::ACTIONS as $action ) {
			remove_all_actions( $action );
		}

		remove_all_filters( 'wp_doing_ajax' );
		remove_all_filters( 'wp_die_ajax_handler' );
		parent::tear_down();
	}

	/** Builds the grid, runs its query and returns the final query vars and the grid args. */
	private function run_grid( array $overrides ): array {
		mai_reset_grid_keys();

		$grid  = new Mai_Grid( array_merge( [
			'type'           => 'post',
			'post_type'      => [ 'post' ],
			'query_by'       => 'tax_meta',
			'posts_per_page' => 3,
			'excludes'       => [],
		], $overrides ) );
		$query = $grid->get_query();
		$args  = ( new \ReflectionProperty( Mai_Grid::class, 'args' ) )->getValue( $grid );

		return [ $query->query_vars, $args ];
	}

	#[RunInSeparateProcess]
	public function test_legacy_class_left_alone_when_plugin_active(): void {
		eval( 'namespace Mai\LoadMore; class Ajax {}' );

		self::factory()->post->create_many( 5 );

		$args = [ 'class' => 'mai-grid mai-grid-load-more', 'pagination' => 'numeric' ];

		[ $vars, $grid_args ] = $this->run_grid( $args );
		[ $today ]            = $this->run_grid( [ 'class' => '', 'pagination' => '' ] );

		$this->assertSame( '', mai_get_grid_pagination_type( $args + [ 'query_by' => 'tax_meta' ] ) );
		$this->assertSame( '', (string) ( $grid_args['pagination_type'] ?? '' ) );
		$this->assertSame( [], array_filter( array_keys( $grid_args ), static fn( $key ): bool => str_starts_with( (string) $key, 'pagination_' ) ) );
		$this->assertSame( $today, $vars, 'query args equal an unpaginated grid' );

		$atts = [ 'class' => 'entries' ];
		$this->assertSame( $atts, mai_get_grid_entries_atts( $atts, $grid_args ) );
	}

	public function test_legacy_class_means_load_more_without_plugin(): void {
		$base = [ 'query_by' => 'tax_meta', 'posts_per_page' => 12 ];

		$this->assertFalse( mai_has_legacy_load_more() );
		$this->assertSame( 'load-more', mai_get_grid_pagination_type( [ 'class' => 'mai-grid-load-more' ] + $base ) );
		$this->assertSame( 'numeric', mai_get_grid_pagination_type( [ 'class' => 'mai-grid-load-more', 'pagination' => 'numeric' ] + $base ) );
	}

	public function test_stubs_registered_only_without_plugin(): void {
		foreach ( self::ACTIONS as $action ) {
			remove_all_actions( $action );
		}

		mai_register_legacy_load_more_stubs();

		foreach ( self::ACTIONS as $action ) {
			$this->assertSame( 10, has_action( $action, 'mai_legacy_load_more_stub' ), $action );
		}
	}

	#[RunInSeparateProcess]
	public function test_stubs_not_registered_when_plugin_active(): void {
		eval( 'namespace Mai\LoadMore; class Ajax {}' );

		foreach ( self::ACTIONS as $action ) {
			remove_all_actions( $action );
		}

		mai_register_legacy_load_more_stubs();

		foreach ( self::ACTIONS as $action ) {
			$this->assertFalse( has_action( $action ), $action );
		}
	}

	public function test_stubs_hooked_on_init(): void {
		$this->assertSame( 10, has_action( 'init', 'mai_register_legacy_load_more_stubs' ) );
	}

	public function test_stub_answers_json_error(): void {
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', static fn() => static function (): never {
			throw new RuntimeException( 'wp_die' );
		} );

		ob_start();

		try {
			mai_legacy_load_more_stub();
			$this->fail( 'The stub must end the request.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'wp_die', $e->getMessage() );
		}

		$output = (string) ob_get_clean();
		$json   = json_decode( $output, true );

		$this->assertIsArray( $json, $output );
		$this->assertFalse( $json['success'] );
	}
}
