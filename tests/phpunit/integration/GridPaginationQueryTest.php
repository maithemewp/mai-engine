<?php
declare(strict_types=1);

namespace BizBudding\MaiEngine\Tests\Integration;

use Mai_Grid;
use Mai_Post_Grid_Query_Optimizer;
use Mai_Query_Cache;
use ReflectionProperty;
use WP_Query;
use WP_Term_Query;

/**
 * Querying page N of a post or term grid: the offset, the extra row that answers "is there a
 * next page", counting for Numeric, the page ceiling, the tiebreakers, and grids without
 * pagination left exactly as they were.
 */
final class GridPaginationQueryTest extends MaiIntegrationTestCase {

	private const PER_PAGE = 3;

	/** What the swapped statement of the grid query optimizer writes. */
	private const SWAP = 'EXISTS ( SELECT ';

	/** @var int[] Newest first. */
	private array $post_ids = [];

	private int $term_id = 0;

	public function set_up(): void {
		parent::set_up();

		$_GET = [];
		mai_reset_grid_keys();
		Mai_Grid::$existing_post_ids = [];
		Mai_Grid::$existing_term_ids = [];

		$this->term_id = self::factory()->term->create( [ 'taxonomy' => 'category' ] );

		// Ten posts one day apart. Index 0 is the newest.
		for ( $i = 0; $i < 10; $i++ ) {
			$this->post_ids[] = self::factory()->post->create( [
				'post_status'   => 'publish',
				'post_date'     => gmdate( 'Y-m-d H:i:s', strtotime( "-{$i} days" ) ),
				'post_category' => [ $this->term_id ],
			] );
		}

		( new Mai_Query_Cache() )->flush_all();
		$this->go_to( home_url( '/' ) );
	}

	public function tear_down(): void {
		$_GET = [];
		mai_reset_grid_keys();
		Mai_Grid::$existing_post_ids = [];
		Mai_Grid::$existing_term_ids = [];

		remove_all_filters( 'mai_grid_max_page' );
		remove_all_filters( 'mai_post_grid_should_count' );
		remove_all_filters( 'mai_term_grid_should_count' );

		foreach ( [ 'mai_page_tag', 'mai_page_cat' ] as $taxonomy ) {
			if ( taxonomy_exists( $taxonomy ) ) {
				unregister_taxonomy( $taxonomy );
			}
		}

		parent::tear_down();
	}

	// ---- Helpers ----

	private function grid_args( array $overrides = [] ): array {
		return array_merge( [
			'type'           => 'post',
			'post_type'      => [ 'post' ],
			'query_by'       => 'tax_meta',
			'posts_per_page' => self::PER_PAGE,
			'excludes'       => [],
			'taxonomies'     => [
				[ 'taxonomy' => 'category', 'terms' => [ $this->term_id ], 'current' => false, 'operator' => 'IN' ],
			],
		], $overrides );
	}

	private function term_grid_args( string $taxonomy, array $overrides = [] ): array {
		return array_merge( [
			'type'     => 'term',
			'show'     => [ 'title' ],
			'taxonomy' => [ $taxonomy ],
			'query_by' => 'name',
			'number'   => self::PER_PAGE,
			'excludes' => [],
			'orderby'  => 'count',
			'order'    => 'DESC',
		], $overrides );
	}

	/** Puts a page number in the URL for the grid built from these args, as a visitor would. */
	private function request_page( array $args, string $page ): void {
		$_GET[ mai_get_grid_page_arg( mai_get_grid_key( $args ) ) ] = $page;
	}

	/**
	 * Builds the grid and runs its query, as a page does.
	 *
	 * @return array{0:Mai_Grid,1:WP_Query|WP_Term_Query|false|null}
	 */
	private function run_grid( array $args ): array {
		mai_reset_grid_keys();

		$grid = new Mai_Grid( $args );

		return [ $grid, $grid->get_query() ];
	}

	/** Runs page $page of the grid and returns the grid and its query. */
	private function run_page( array $args, int $page ): array {
		$_GET = [];
		$this->request_page( $args, (string) $page );

		return $this->run_grid( $args );
	}

	private function ids( WP_Query $query ): array {
		return array_map( 'intval', wp_list_pluck( $query->posts, 'ID' ) );
	}

	private function grid_arg( Mai_Grid $grid, string $name ): mixed {
		$args = ( new ReflectionProperty( Mai_Grid::class, 'args' ) )->getValue( $grid );

		return $args[ $name ] ?? null;
	}

	/** Renders a grid's entries the way a page render does, which records the shown IDs. */
	private function render_entries( Mai_Grid $grid ): void {
		$query = $grid->get_query();

		( new ReflectionProperty( Mai_Grid::class, 'query' ) )->setValue( $grid, $query );

		$grid->do_grid_entries();
	}

	/** Renders a term grid's entries the way a page render does, which records the shown term IDs. */
	private function render_term_entries( Mai_Grid $grid ): void {
		$query = $grid->get_query();

		$this->assertInstanceOf( WP_Term_Query::class, $query );

		( new ReflectionProperty( Mai_Grid::class, 'query' ) )->setValue( $grid, $query );

		$grid->do_grid_entries();
	}

	/**
	 * Replaces every fixture ID in the ID-holding query vars with its place in the fixture, so a
	 * snapshot holds across runs where the database hands out different IDs.
	 */
	private function normalize( mixed $value, string $key = '' ): mixed {
		if ( is_array( $value ) ) {
			$out = [];

			foreach ( $value as $k => $v ) {
				$out[ $k ] = $this->normalize( $v, is_string( $k ) ? $k : $key );
			}

			return $out;
		}

		if ( 'category_name' === $key && get_term( $this->term_id )->slug === $value ) {
			return 'term-slug';
		}

		if ( in_array( $key, [ 'post__in', 'post__not_in' ], true ) && is_numeric( $value ) ) {
			$position = array_search( (int) $value, $this->post_ids, true );

			if ( false !== $position ) {
				return "post:{$position}";
			}
		}

		if ( in_array( $key, [ 'terms', 'cat' ], true ) && is_numeric( $value ) && (int) $value === $this->term_id ) {
			return 'term';
		}

		return $value;
	}

	/** The ORDER BY and LIMIT of a statement, with the table prefix taken out and spaces collapsed. */
	private function sql_tail( string $sql ): string {
		global $wpdb;

		$sql = trim( (string) preg_replace( '/\s+/', ' ', str_replace( $wpdb->prefix, '{prefix}', $sql ) ) );
		$at  = strpos( $sql, 'ORDER BY' );

		if ( false === $at ) {
			return '';
		}

		// A hand-picked list orders by its IDs. Swap each for its place in the fixture.
		return (string) preg_replace_callback(
			'/FIELD\(\{prefix\}posts\.ID,([\d,]+)\)/',
			fn( array $m ): string => 'FIELD({prefix}posts.ID,' . implode( ',', array_map( fn( string $id ): string => 'post:' . array_search( (int) $id, $this->post_ids, true ), explode( ',', $m[1] ) ) ) . ')',
			substr( $sql, $at )
		);
	}

	/** Sorts string keys at every level, so two arrays compare by content and not key order. */
	private function sort_keys( array $array ): array {
		foreach ( $array as $k => $v ) {
			if ( is_array( $v ) ) {
				$array[ $k ] = $this->sort_keys( $v );
			}
		}

		ksort( $array );

		return $array;
	}

	/** The grid shapes the snapshot covers, each with Pagination off. */
	private function unpaginated_shapes(): array {
		return [
			'plain'             => [ 'query_by' => '' ],
			'tax_meta'          => [],
			'exclude_displayed' => [ 'excludes' => [ 'exclude_displayed' ] ],
			'offset 2'          => [ 'offset' => 2 ],
			'query_by id'       => [ 'query_by' => 'id', 'post__in' => [ $this->post_ids[3], $this->post_ids[1] ] ],
			'posts_per_page 0'  => [ 'posts_per_page' => 0 ],
			'term grid'         => $this->term_grid_args( 'category' ),
		];
	}

	/** Runs one unpaginated shape the way a page does and returns its normalized query vars. */
	private function run_shape( string $name, array $overrides ): array {
		( new Mai_Query_Cache() )->flush_all();
		Mai_Grid::$existing_post_ids = [];
		$_GET                        = [];

		if ( 'exclude_displayed' === $name ) {
			$this->go_to( get_permalink( $this->post_ids[0] ) );
			Mai_Grid::$existing_post_ids = [ 'post' => [ $this->post_ids[1], $this->post_ids[2] ] ];
		} else {
			$this->go_to( home_url( '/' ) );
		}

		$args = 'term grid' === $name ? $overrides : $this->grid_args( $overrides );

		// A page arg for this grid in the URL, which a grid without pagination must ignore.
		$this->request_page( $args, '2' );

		[ $grid, $query ] = $this->run_grid( $args );

		$grid_args = ( new ReflectionProperty( Mai_Grid::class, 'args' ) )->getValue( $grid );

		return [
			'vars'       => $this->normalize( $query->query_vars ),
			'tail'       => $this->sql_tail( (string) $query->request ),
			'pagination' => array_values( array_filter( array_keys( $grid_args ), static fn( $key ): bool => str_starts_with( (string) $key, 'pagination_' ) ) ),
		];
	}

	/**
	 * The final query vars and the ORDER BY and LIMIT of each shape, recorded from the code
	 * before grid pagination was added.
	 */
	private function snapshot(): array {
		// Every post shape has these, filled in by Mai_Grid and WP_Query.
		$base = [
			'post_type'              => [ 'post' ],
			'post_status'            => 'publish',
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			'mai_cache'              => true,
			'error'                  => '',
			'm'                      => '',
			'p'                      => 0,
			'post_parent'            => '',
			'subpost'                => '',
			'subpost_id'             => '',
			'attachment'             => '',
			'attachment_id'          => 0,
			'name'                   => '',
			'pagename'               => '',
			'page_id'                => 0,
			'second'                 => '',
			'minute'                 => '',
			'hour'                   => '',
			'day'                    => 0,
			'monthnum'               => 0,
			'year'                   => 0,
			'w'                      => 0,
			'tag'                    => '',
			'tag_id'                 => '',
			'author'                 => '',
			'author_name'            => '',
			'feed'                   => '',
			'tb'                     => '',
			'paged'                  => 0,
			'meta_key'               => '',
			'meta_value'             => '',
			'preview'                => '',
			's'                      => '',
			'sentence'               => '',
			'title'                  => '',
			'fields'                 => 'all',
			'menu_order'             => '',
			'embed'                  => '',
			'category__in'           => [],
			'category__not_in'       => [],
			'category__and'          => [],
			'post_name__in'          => [],
			'tag__in'                => [],
			'tag__not_in'            => [],
			'tag__and'               => [],
			'tag_slug__in'           => [],
			'tag_slug__and'          => [],
			'post_parent__in'        => [],
			'post_parent__not_in'    => [],
			'author__in'             => [],
			'author__not_in'         => [],
			'search_columns'         => [],
			'suppress_filters'       => false,
			'cache_results'          => true,
			'update_post_term_cache' => true,
			'update_menu_item_cache' => false,
			'lazy_load_term_meta'    => true,
			'update_post_meta_cache' => true,
			'nopaging'               => false,
			'comments_per_page'      => '50',
		];

		$tax_query = [
			[
				'taxonomy' => 'category',
				'field'    => 'id',
				'terms'    => [ 'term' ],
				'operator' => 'IN',
			],
			'relation' => 'AND',
		];

		$by_date = 'ORDER BY {prefix}posts.post_date DESC, {prefix}posts.ID DESC';

		return [
			'plain'             => [
				'vars' => $base + [
					'posts_per_page' => 3,
					'offset'         => 0,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'category_name'  => '',
					'cat'            => '',
					'post__in'       => [],
					'post__not_in'   => [],
				],
				'tail' => "{$by_date} LIMIT 0, 3",
			],
			'tax_meta'          => [
				'vars' => $base + [
					'posts_per_page' => 3,
					'offset'         => 0,
					'tax_query'      => $tax_query,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'category_name'  => 'term-slug',
					'cat'            => 'term',
					'post__in'       => [],
					'post__not_in'   => [],
				],
				'tail' => "{$by_date} LIMIT 0, 3",
			],
			'exclude_displayed' => [
				'vars' => $base + [
					'posts_per_page' => 3,
					'offset'         => 0,
					'tax_query'      => $tax_query,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'post__not_in'   => [ 'post:1', 'post:2' ],
					'category_name'  => 'term-slug',
					'cat'            => 'term',
					'post__in'       => [],
				],
				'tail' => "{$by_date} LIMIT 0, 5",
			],
			'offset 2'          => [
				'vars' => $base + [
					'posts_per_page' => 3,
					'offset'         => 2,
					'tax_query'      => $tax_query,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'category_name'  => 'term-slug',
					'cat'            => 'term',
					'post__in'       => [],
					'post__not_in'   => [],
				],
				'tail' => "{$by_date} LIMIT 2, 3",
			],
			'query_by id'       => [
				'vars' => $base + [
					'posts_per_page' => 2,
					'offset'         => 0,
					'post__in'       => [ 'post:3', 'post:1' ],
					'orderby'        => 'post__in',
					'order'          => '',
					'category_name'  => '',
					'cat'            => '',
					'post__not_in'   => [],
				],
				'tail' => 'ORDER BY FIELD({prefix}posts.ID,post:3,post:1) LIMIT 0, 2',
			],
			'posts_per_page 0'  => [
				'vars' => $base + [
					'posts_per_page' => 1000,
					'offset'         => 0,
					'tax_query'      => $tax_query,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'category_name'  => 'term-slug',
					'cat'            => 'term',
					'post__in'       => [],
					'post__not_in'   => [],
				],
				'tail' => "{$by_date} LIMIT 0, 1000",
			],
			'term grid'         => [
				'vars' => [
					'taxonomy'               => [ 'category' ],
					'object_ids'             => [],
					'orderby'                => 'count',
					'order'                  => 'DESC',
					'hide_empty'             => false,
					'include'                => [],
					'exclude'                => [],
					'exclude_tree'           => [],
					'number'                 => 3,
					'offset'                 => 0,
					'fields'                 => 'all',
					'name'                   => [],
					'slug'                   => [],
					'term_taxonomy_id'       => [],
					'hierarchical'           => true,
					'search'                 => '',
					'name__like'             => '',
					'description__like'      => '',
					'pad_counts'             => false,
					'get'                    => '',
					'child_of'               => 0,
					'parent'                 => 0,
					'childless'              => false,
					'cache_domain'           => 'core',
					'cache_results'          => true,
					'update_term_meta_cache' => true,
					'meta_query'             => '',
					'meta_key'               => '',
					'meta_value'             => '',
					'meta_type'              => '',
					'meta_compare'           => '',
				],
				'tail' => 'ORDER BY tt.count DESC',
			],
		];
	}

	/** Registers a flat taxonomy with twelve terms that all have the same count, none. */
	private function twelve_tied_terms(): array {
		register_taxonomy( 'mai_page_tag', 'post', [ 'hierarchical' => false ] );

		$ids = [];

		for ( $i = 0; $i < 12; $i++ ) {
			$ids[] = self::factory()->term->create( [ 'taxonomy' => 'mai_page_tag', 'name' => "Tied {$i}" ] );
		}

		return $ids;
	}

	// ---- Grids without pagination ----

	public function test_unpaginated_args_unchanged(): void {
		$expected = $this->snapshot();

		foreach ( $this->unpaginated_shapes() as $name => $overrides ) {
			$actual = $this->run_shape( $name, $overrides );

			$this->assertSame( $this->sort_keys( $expected[ $name ]['vars'] ), $this->sort_keys( $actual['vars'] ), "{$name}: the final query vars" );
			$this->assertSame( $expected[ $name ]['tail'], $actual['tail'], "{$name}: the ORDER BY and LIMIT" );
			$this->assertSame( [], $actual['pagination'], "{$name}: no pagination keys in the grid args, which Mai Load More serializes into its markup" );
		}
	}

	public function test_unpaginated_grid_claims_no_key_and_has_no_page_state(): void {
		$args = $this->grid_args();

		$this->request_page( $args, '2' );

		$grid  = new Mai_Grid( $args );
		$query = $grid->get_query();

		$this->assertSame( array_slice( $this->post_ids, 0, 3 ), $this->ids( $query ), 'page 1, whatever the URL says' );
		$this->assertSame( '', $grid->get_key() );
		$this->assertSame( '', $grid->get_pagination() );
		$this->assertSame( 1, $grid->get_page() );
		$this->assertFalse( $grid->get_has_next() );
		$this->assertSame( 0, $grid->get_total_pages() );

		$key = mai_get_grid_key( $args );

		$this->assertSame( $key, mai_claim_grid_key( $key ), 'the grid left the key registry alone' );
	}

	public function test_should_count_filter_not_fired_for_unpaginated_grids(): void {
		$fired = 0;

		add_filter(
			'mai_post_grid_should_count',
			static function ( $can ) use ( &$fired ) {
				++$fired;

				return $can;
			}
		);

		$this->run_grid( $this->grid_args() );

		$this->assertSame( 0, $fired );
	}

	// ---- The key ----

	public function test_key_ignores_grid_args_filter_drift(): void {
		$args     = $this->grid_args( [ 'pagination' => 'prev-next' ] );
		$expected = mai_get_grid_key( $args );
		$call     = 0;

		// Adds a value that changes on every call, as a per-viewer or per-request filter would.
		add_filter(
			'mai_grid_args',
			static function ( $grid_args ) use ( &$call ) {
				$grid_args['mai_test_drift'] = ++$call;

				return $grid_args;
			}
		);

		[ $first ]  = $this->run_grid( $args );
		[ $second ] = $this->run_grid( $args );

		$this->assertSame( 2, $call, 'the filter ran once for each grid' );
		$this->assertSame( 1, $this->grid_arg( $first, 'mai_test_drift' ), 'the filter reached the first grid\'s args' );
		$this->assertSame( 2, $this->grid_arg( $second, 'mai_test_drift' ), 'and the second grid\'s, with another value' );
		$this->assertSame( $expected, $first->get_key(), 'the key is hashed from the args as passed' );
		$this->assertSame( $first->get_key(), $second->get_key(), 'the same key for both grids' );
		$this->assertSame( $first->get_key(), $this->grid_arg( $first, 'pagination_key' ) );
		$this->assertSame( $second->get_key(), $this->grid_arg( $second, 'pagination_key' ) );
	}

	// ---- The page size the filters see ----

	public function test_query_args_filters_see_the_grid_page_size(): void {
		$seen = [];

		add_filter(
			'mai_post_grid_query_args',
			static function ( $query_args ) use ( &$seen ) {
				$seen['post'] = $query_args['posts_per_page'] ?? null;

				return $query_args;
			}
		);
		add_filter(
			'mai_term_grid_query_args',
			static function ( $query_args ) use ( &$seen ) {
				$seen['term'] = $query_args['number'] ?? null;

				return $query_args;
			}
		);

		$this->twelve_tied_terms();

		[ , $query ] = $this->run_page( $this->grid_args( [ 'pagination' => 'prev-next' ] ), 2 );

		$this->assertSame( self::PER_PAGE, $seen['post'] ?? null, 'post grid: the grid\'s page size, not the extra row' );
		$this->assertStringContainsString( 'LIMIT 3, 4', (string) $query->request, 'the extra row is still asked for after the filter' );

		[ , $query ] = $this->run_page( $this->term_grid_args( 'mai_page_tag', [ 'pagination' => 'load-more' ] ), 2 );

		$this->assertSame( self::PER_PAGE, $seen['term'] ?? null, 'term grid: the grid\'s page size, not the extra row' );
		$this->assertStringEndsWith( 'LIMIT 3,4', $this->sql_tail( (string) $query->request ), 'the extra term is still asked for after the filter' );
	}

	// ---- Page N ----

	public function test_page_2_offset(): void {
		[ $grid, $query ] = $this->run_page( $this->grid_args( [ 'pagination' => 'prev-next' ] ), 2 );

		$this->assertSame( array_slice( $this->post_ids, 3, 3 ), $this->ids( $query ) );
		$this->assertSame( 2, $grid->get_page() );
		$this->assertSame( 2, $this->grid_arg( $grid, 'pagination_page' ) );
		$this->assertSame( 'prev-next', $this->grid_arg( $grid, 'pagination_type' ) );
		$this->assertSame( $grid->get_key(), $this->grid_arg( $grid, 'pagination_key' ) );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{8}$/', $grid->get_key() );
		$this->assertArrayNotHasKey( 'mai_grid_paged', $query->query_vars, 'the marker is taken off after the query' );
		$this->assertArrayNotHasKey( 'mai_grid_paged', $query->query );

		[ , $query ] = $this->run_page( $this->grid_args( [ 'pagination' => 'prev-next', 'offset' => 1 ] ), 2 );

		$this->assertSame( array_slice( $this->post_ids, 4, 3 ), $this->ids( $query ), 'the grid offset comes first' );
	}

	public function test_has_next_without_count(): void {
		[ $grid, $query ] = $this->run_page( $this->grid_args( [ 'pagination' => 'load-more' ] ), 3 );

		$this->assertSame( array_slice( $this->post_ids, 6, 3 ), $this->ids( $query ) );
		$this->assertTrue( $grid->get_has_next() );
		$this->assertTrue( $this->grid_arg( $grid, 'pagination_has_next' ) );
		$this->assertSame( 3, $query->post_count );
		$this->assertSame( 0, $query->found_posts );
		$this->assertTrue( $query->query_vars['no_found_rows'] );
		$this->assertSame( 3, $query->query_vars['posts_per_page'], 'the extra row is not left in the vars' );
		$this->assertSame( 3, $query->query['posts_per_page'] );
		$this->assertSame( $this->post_ids[6], (int) $query->post->ID );
		$this->assertStringContainsString( 'LIMIT 6, 4', (string) $query->request, 'one extra row asked for' );

		[ $grid, $query ] = $this->run_page( $this->grid_args( [ 'pagination' => 'load-more' ] ), 4 );

		$this->assertSame( [ $this->post_ids[9] ], $this->ids( $query ) );
		$this->assertFalse( $grid->get_has_next() );
		$this->assertSame( 0, $query->found_posts );
		$this->assertTrue( $query->query_vars['no_found_rows'] );
	}

	public function test_numeric_counts(): void {
		[ $grid, $query ] = $this->run_grid( $this->grid_args( [ 'pagination' => 'numeric' ] ) );

		$this->assertSame( 'numeric', $grid->get_pagination() );
		$this->assertSame( 4, $this->grid_arg( $grid, 'pagination_total' ) );
		$this->assertSame( 4, $grid->get_total_pages() );
		$this->assertTrue( $grid->get_has_next() );
		$this->assertSame( 10, $query->found_posts );
		$this->assertStringContainsString( 'LIMIT 0, 3', (string) $query->request, 'a counting grid asks for no extra row' );

		$seen = [];

		add_filter(
			'mai_post_grid_should_count',
			static function ( $can, $args ) use ( &$seen ) {
				$seen[] = [ $can, $args['pagination'] ?? null ];

				return false;
			},
			10,
			2
		);

		[ $grid, $query ] = $this->run_grid( $this->grid_args( [ 'pagination' => 'numeric' ] ) );

		$this->assertSame( [ [ true, 'numeric' ] ], $seen, 'the filter gets true and the grid args' );
		$this->assertSame( 0, $this->grid_arg( $grid, 'pagination_total' ) );
		$this->assertSame( 'prev-next', $this->grid_arg( $grid, 'pagination_type' ) );
		$this->assertSame( 'prev-next', $grid->get_pagination() );
		$this->assertTrue( $grid->get_has_next(), 'the extra row answers instead' );
		$this->assertSame( 0, $query->found_posts );
	}

	public function test_extra_row_never_excluded_downstream(): void {
		mai_reset_grid_keys();

		$this->render_entries( new Mai_Grid( $this->grid_args( [ 'pagination' => 'prev-next' ] ) ) );

		$this->assertSame( [ 'post' => array_slice( $this->post_ids, 0, 3 ) ], Mai_Grid::$existing_post_ids, 'only the shown posts are recorded' );

		$query = ( new Mai_Grid( $this->grid_args( [ 'excludes' => [ 'exclude_displayed' ] ] ) ) )->get_query();

		$this->assertSame( array_slice( $this->post_ids, 3, 3 ), $this->ids( $query ), 'the first grid\'s unseen extra row still shows' );
	}

	public function test_term_extra_row_never_recorded(): void {
		$terms = $this->twelve_tied_terms();

		// Tied counts, so the tiebreaker orders them newest ID first.
		rsort( $terms );

		mai_reset_grid_keys();

		$grid = new Mai_Grid( $this->term_grid_args( 'mai_page_tag', [ 'pagination' => 'prev-next' ] ) );

		$this->render_term_entries( $grid );

		$this->assertTrue( $grid->get_has_next(), 'more terms than one page' );
		$this->assertSame( array_slice( $terms, 0, self::PER_PAGE ), array_map( 'intval', Mai_Grid::$existing_term_ids ), 'exactly the shown terms are recorded' );
		$this->assertNotContains( $terms[ self::PER_PAGE ], array_map( 'intval', Mai_Grid::$existing_term_ids ), 'the extra term is not' );
	}

	public function test_page_past_max_runs_no_query(): void {
		global $wpdb;

		$args = $this->grid_args( [ 'pagination' => 'prev-next' ] );

		$this->request_page( $args, '101' );
		mai_reset_grid_keys();

		$grid   = new Mai_Grid( $args );
		$before = $wpdb->num_queries;
		$query  = $grid->get_query();

		$this->assertSame( $before, $wpdb->num_queries, 'no statement was sent' );
		$this->assertFalse( $query );
		$this->assertFalse( $grid->get_has_next() );

		// The ceiling, set low enough for this fixture to have posts past it.
		add_filter( 'mai_grid_max_page', static fn() => 3 );

		[ $grid, $query ] = $this->run_page( $args, 3 );

		$this->assertSame( array_slice( $this->post_ids, 6, 3 ), $this->ids( $query ) );
		$this->assertFalse( $grid->get_has_next(), 'no link points past the ceiling' );

		[ , $query ] = $this->run_page( $args, 4 );

		$this->assertFalse( $query );

		[ $grid ] = $this->run_page( $this->grid_args( [ 'pagination' => 'numeric', 'posts_per_page' => 2 ] ), 1 );

		$this->assertSame( 3, $grid->get_total_pages(), 'the counted total stops at the ceiling' );
	}

	public function test_page_past_the_end_found_by_the_query(): void {
		[ $grid, $query ] = $this->run_page( $this->grid_args( [ 'pagination' => 'prev-next' ] ), 5 );

		$this->assertSame( [], $query->posts );
		$this->assertFalse( $query->have_posts() );
		$this->assertFalse( $grid->get_has_next() );
	}

	public function test_counted_total_subtracts_offset(): void {
		[ $grid ] = $this->run_grid( $this->grid_args( [ 'pagination' => 'numeric', 'offset' => 1 ] ) );

		$this->assertSame( 3, $this->grid_arg( $grid, 'pagination_total' ) );

		[ $grid, $query ] = $this->run_page( $this->grid_args( [ 'pagination' => 'numeric', 'offset' => 1 ] ), 3 );

		$this->assertSame( array_slice( $this->post_ids, 7, 3 ), $this->ids( $query ) );
		$this->assertFalse( $grid->get_has_next() );
	}

	public function test_bad_page_values(): void {
		foreach ( [ 'abc', '-3', '0', '1' ] as $value ) {
			$args = $this->grid_args( [ 'pagination' => 'prev-next' ] );

			$_GET = [];
			$this->request_page( $args, $value );

			[ $grid, $query ] = $this->run_grid( $args );

			$this->assertSame( 1, $grid->get_page(), "{$value} is page 1" );
			$this->assertSame( array_slice( $this->post_ids, 0, 3 ), $this->ids( $query ), "{$value} shows page 1" );
		}
	}

	public function test_preview_ignores_page_arg(): void {
		$args = $this->grid_args( [ 'pagination' => 'prev-next', 'preview' => true ] );

		$this->request_page( $args, '2' );

		[ $grid, $query ] = $this->run_grid( $args );

		$this->assertSame( 1, $grid->get_page() );
		$this->assertSame( array_slice( $this->post_ids, 0, 3 ), $this->ids( $query ) );
		$this->assertTrue( $grid->get_has_next(), 'the preview still shows its pagination' );
	}

	// ---- Tiebreakers ----

	public function test_tiebreak_on_counting_paginated_grid(): void {
		global $wpdb;

		[ , $query ] = $this->run_grid( $this->grid_args( [ 'pagination' => 'numeric' ] ) );

		$this->assertStringContainsString( 'SQL_CALC_FOUND_ROWS', (string) $query->request, 'the grid counts' );
		$this->assertStringEndsWith( ", {$wpdb->posts}.ID DESC LIMIT 0, 3", (string) preg_replace( '/\s+/', ' ', trim( (string) $query->request ) ) );
		$this->assertArrayNotHasKey( 'mai_grid_tiebreak', $query->query_vars );
	}

	public function test_term_grid_paging_and_tiebreak(): void {
		$terms = $this->twelve_tied_terms();
		$args  = $this->term_grid_args( 'mai_page_tag', [ 'pagination' => 'prev-next' ] );
		$seen  = [];

		for ( $page = 1; $page <= 4; $page++ ) {
			[ $grid, $query ] = $this->run_page( $args, $page );

			$this->assertCount( 3, $query->terms, "page {$page} shows a full page" );
			$this->assertSame( $page < 4, $grid->get_has_next(), "page {$page} has next" );
			$this->assertSame( 3, $query->query_vars['number'], 'the extra row is not left in the vars' );
			$this->assertSame( 'ORDER BY tt.count DESC, t.term_id DESC LIMIT ' . ( $page > 1 ? ( ( $page - 1 ) * 3 ) . ',' : '' ) . '4', $this->sql_tail( (string) $query->request ) );
			$this->assertArrayNotHasKey( 'mai_grid_tiebreak', $query->query_vars );

			$seen = array_merge( $seen, array_map( 'intval', wp_list_pluck( $query->terms, 'term_id' ) ) );
		}

		$this->assertCount( 12, array_unique( $seen ), 'no term repeats' );
		$this->assertEqualsCanonicalizing( $terms, $seen, 'every term shows exactly once' );

		[ , $query ] = $this->run_grid( $this->term_grid_args( 'mai_page_tag' ) );

		$this->assertSame( 'ORDER BY tt.count DESC LIMIT 3', $this->sql_tail( (string) $query->request ), 'a term grid without pagination keeps its own order' );
	}

	public function test_term_numeric_total(): void {
		register_taxonomy( 'mai_page_cat', 'post', [ 'hierarchical' => true ] );

		// Six terms with a post each, a parent with no posts whose child has one, and two
		// terms with nothing at all.
		for ( $i = 0; $i < 6; $i++ ) {
			$term = self::factory()->term->create( [ 'taxonomy' => 'mai_page_cat', 'name' => "Full {$i}" ] );
			wp_set_object_terms( $this->post_ids[ $i ], [ $term ], 'mai_page_cat' );
		}

		$parent = self::factory()->term->create( [ 'taxonomy' => 'mai_page_cat', 'name' => 'Empty parent' ] );
		$child  = self::factory()->term->create( [ 'taxonomy' => 'mai_page_cat', 'name' => 'Full child', 'parent' => $parent ] );
		wp_set_object_terms( $this->post_ids[6], [ $child ], 'mai_page_cat' );

		self::factory()->term->create( [ 'taxonomy' => 'mai_page_cat', 'name' => 'Empty 1' ] );
		self::factory()->term->create( [ 'taxonomy' => 'mai_page_cat', 'name' => 'Empty 2' ] );

		$cases = [
			'hide empty' => [ [ 'hide_empty' ], 7 ],
			'show empty' => [ [], 9 ],
		];

		foreach ( $cases as $label => [ $excludes, $listed ] ) {
			$args = $this->term_grid_args( 'mai_page_cat', [ 'pagination' => 'numeric', 'excludes' => $excludes, 'orderby' => 'name', 'order' => 'ASC' ] );

			[ $grid ] = $this->run_page( $args, 1 );

			$total = $grid->get_total_pages();
			$seen  = [];

			for ( $page = 1; $page <= $total + 1; $page++ ) {
				[ $paged, $query ] = $this->run_page( $args, $page );

				$this->assertSame( $page < $total, $paged->get_has_next(), "{$label}: page {$page} has next" );

				$seen = array_merge( $seen, wp_list_pluck( (array) $query->terms, 'term_id' ) );
			}

			$this->assertCount( $listed, $seen, "{$label}: the terms listed" );
			$this->assertCount( $listed, array_unique( $seen ), "{$label}: no term repeats" );
			$this->assertSame( (int) ceil( $listed / 3 ), $total, "{$label}: the total matches what is listed" );
			$this->assertSame( $total, $this->grid_arg( $grid, 'pagination_total' ) );
		}
	}

	// ---- Optimizer ----

	public function test_optimizer_declines_page_2(): void {
		$args = $this->grid_args( [ 'pagination' => 'prev-next' ] );

		$this->assertNotEmpty( $this->swapped_statements( $args, 1 ), 'page 1 is swapped' );
		$this->assertSame( [], $this->swapped_statements( $args, 2 ), 'page 2 runs the normal statement' );
	}

	/** Runs a page of the grid as a new request and returns the statements the optimizer swapped. */
	private function swapped_statements( array $args, int $page ): array {
		wp_cache_flush();
		( new Mai_Query_Cache() )->flush_all();
		Mai_Post_Grid_Query_Optimizer::instance()->reset();

		$statements = [];
		$capture    = static function ( $sql ) use ( &$statements ) {
			if ( is_string( $sql ) && str_contains( $sql, self::SWAP ) ) {
				$statements[] = $sql;
			}

			return $sql;
		};

		add_filter( 'query', $capture, PHP_INT_MAX );

		try {
			[ , $query ] = $this->run_page( $args, $page );
		} finally {
			remove_filter( 'query', $capture, PHP_INT_MAX );
		}

		$this->assertSame( array_slice( $this->post_ids, ( $page - 1 ) * 3, 3 ), $this->ids( $query ) );

		return $statements;
	}
}
