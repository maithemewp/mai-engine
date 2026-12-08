<?php
declare(strict_types=1);

namespace BizBudding\MaiEngine\Tests\Integration;

use Mai_Grid;
use Mai_Query_Cache;
use ReflectionMethod;
use WP_Query;

/**
 * A list the grid cache served never lands in core's own query cache.
 *
 * Core files every list a query returns in its post-queries cache, under the posts
 * last_changed time, unless it found the list there itself. A list the grid cache served can
 * be out of date on purpose: a post meta update moves last_changed but not the grid cache's
 * version, so a meta-sorted grid keeps its old order until its entry is rebuilt. If core filed
 * that old order under the new time, the rebuild would read it straight back and store the old
 * order again.
 */
final class GridCacheServedListTest extends MaiIntegrationTestCase {

	private const META_KEY = 'mai_test_rank';

	/** @var int[] Five posts, highest rank first. */
	private array $post_ids = [];

	private int $term_id = 0;

	public function set_up(): void {
		parent::set_up();

		mai_reset_grid_keys();
		Mai_Grid::$existing_post_ids = [];

		$this->term_id = self::factory()->term->create( [ 'taxonomy' => 'category' ] );

		foreach ( [ 50, 40, 30, 20, 10 ] as $rank ) {
			$post_id = self::factory()->post->create( [
				'post_status'   => 'publish',
				'post_category' => [ $this->term_id ],
			] );

			update_post_meta( $post_id, self::META_KEY, $rank );

			$this->post_ids[] = $post_id;
		}

		( new Mai_Query_Cache() )->flush_all();

		$this->go_to( home_url( '/' ) );
	}

	public function tear_down(): void {
		mai_reset_grid_keys();
		Mai_Grid::$existing_post_ids = [];

		parent::tear_down();
	}

	/** A grid sorted by a meta value that shows every post and excludes nothing, so it never defers. */
	private function grid_args(): array {
		return [
			'type'             => 'post',
			'post_type'        => [ 'post' ],
			'query_by'         => 'tax_meta',
			'posts_per_page'   => 5,
			'orderby'          => 'meta_value_num',
			'orderby_meta_key' => self::META_KEY,
			'order'            => 'DESC',
			'excludes'         => [],
			'taxonomies'       => [
				[ 'taxonomy' => 'category', 'terms' => [ $this->term_id ], 'current' => false, 'operator' => 'IN' ],
			],
		];
	}

	/**
	 * Runs the grid's query and reports the grid cache key, whether the grid cache answered, and
	 * whether core's post-queries cache holds a list for this query under the current time.
	 *
	 * @return array{ids:int[],key:string,answered:?bool,core_cached:bool,cache_results:mixed}
	 */
	private function run_grid(): array {
		$key      = '';
		$answered = null;
		$core_key = '';
		$salt     = [];

		$capture = static function ( $posts, $query ) use ( &$key, &$answered ) {
			if ( ! empty( $query->query_vars['mai_cache'] ) ) {
				$key      = ( new Mai_Query_Cache() )->cache_key( $query->query_vars, (string) $query->request );
				$answered = null !== $posts;
			}

			return $posts;
		};

		// The key and salt core files this query's list under, worked out the way core does.
		$core = static function ( $posts, $query ) use ( &$core_key, &$salt ) {
			if ( ! empty( $query->query_vars['mai_cache'] ) ) {
				$core_key = ( new ReflectionMethod( WP_Query::class, 'generate_cache_key' ) )->invoke( $query, $query->query_vars, (string) $query->request );
				$salt     = (array) wp_cache_get_last_changed( 'posts' );

				if ( ! empty( $query->tax_query->queries ) ) {
					$salt[] = wp_cache_get_last_changed( 'terms' );
				}
			}

			return $posts;
		};

		add_filter( 'posts_pre_query', $capture, 11, 2 );
		add_filter( 'posts_results', $core, PHP_INT_MAX, 2 );

		mai_reset_grid_keys();

		try {
			$query = ( new Mai_Grid( $this->grid_args() ) )->get_query();
		} finally {
			remove_filter( 'posts_pre_query', $capture, 11 );
			remove_filter( 'posts_results', $core, PHP_INT_MAX );
		}

		$this->assertInstanceOf( WP_Query::class, $query );
		$this->assertNotSame( '', $key, 'the grid query reached the result cache' );
		$this->assertNotSame( '', $core_key, 'core reached posts_results' );

		return [
			'ids'           => array_map( 'intval', wp_list_pluck( $query->posts, 'ID' ) ),
			'key'           => $key,
			'answered'      => $answered,
			'core_cached'   => false !== wp_cache_get_salted( $core_key, 'post-queries', $salt ),
			'cache_results' => $query->query_vars['cache_results'] ?? null,
		];
	}

	public function test_rebuild_picks_up_a_meta_change_the_served_list_missed(): void {
		$miss = $this->run_grid();

		$this->assertFalse( $miss['answered'], 'a cold miss' );
		$this->assertSame( $this->post_ids, $miss['ids'], 'highest rank first' );

		// The fifth post jumps to the top. Core's last_changed moves, the grid cache's version does not.
		update_post_meta( $this->post_ids[4], self::META_KEY, 100 );

		$served = $this->run_grid();

		$this->assertSame( $miss['key'], $served['key'], 'the same grid cache entry' );
		$this->assertTrue( $served['answered'], 'the grid cache served its entry' );
		$this->assertSame( $this->post_ids, $served['ids'], 'the served list is the old order, as designed' );
		$this->assertFalse( $served['core_cached'], 'core did not file the served list' );
		$this->assertTrue( $served['cache_results'], 'cache_results is back on the query once the query is done' );

		// Drop only this grid's entry, so the next run rebuilds it.
		mai_cache( 'grid' )->delete( $served['key'] );

		$rebuilt = $this->run_grid();

		$expected = array_merge( [ $this->post_ids[4] ], array_slice( $this->post_ids, 0, 4 ) );

		$this->assertFalse( $rebuilt['answered'], 'a miss again' );
		$this->assertSame( $expected, $rebuilt['ids'], 'the rebuild shows the new order' );

		$again = $this->run_grid();

		$this->assertTrue( $again['answered'], 'served from the rebuilt entry' );
		$this->assertSame( $expected, $again['ids'], 'and the rebuilt entry holds the new order' );
	}
}
