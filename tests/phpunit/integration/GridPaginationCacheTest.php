<?php
declare(strict_types=1);

namespace BizBudding\MaiEngine\Tests\Integration;

use Mai\Cache\Cache;
use Mai_Grid;
use Mai_Query_Cache;
use Mai_Query_Cache_Queue;
use ReflectionProperty;
use WP_Query;

/**
 * The grid result cache with paginated grids.
 *
 * - Each page of a grid is its own entry, shared by every visitor on that page.
 * - Page 1 of a paginated grid that does not count can still defer its excludes, padding on
 *   top of the extra "has next" row. On the kept path, both fallback paths and the rebuild
 *   after the page, it shows exactly a page of posts and the right has-next answer.
 * - A counting grid reports the same total on a hit as on the miss that stored it.
 * - Page 2 and later never defer.
 */
final class GridPaginationCacheTest extends MaiIntegrationTestCase {

	private const PER_PAGE = 3;

	/** The default soft lifetime. */
	private const SOFT = 4 * HOUR_IN_SECONDS;

	/** @var int[] Posts in the big category, newest first. */
	private array $post_ids = [];

	/** The newest post of all, in no test category until a test moves it in. */
	private int $outsider = 0;

	/** All ten posts. */
	private int $term_id = 0;

	/** The four newest posts only, so a page of three after Exclude current is the last page. */
	private int $small_term_id = 0;

	/** What the mai-cache clock reads. The after-page test moves it forward. */
	private int $now = 0;

	public function set_up(): void {
		parent::set_up();

		$_GET = [];
		mai_reset_grid_keys();
		Mai_Grid::$existing_post_ids = [];

		$this->now = time();

		Cache::set_clock( fn() => $this->now );

		$this->term_id       = self::factory()->term->create( [ 'taxonomy' => 'category' ] );
		$this->small_term_id = self::factory()->term->create( [ 'taxonomy' => 'category' ] );

		// Ten posts one day apart, the newest a day old. Index 0 is the newest.
		for ( $i = 0; $i < 10; $i++ ) {
			$this->post_ids[] = self::factory()->post->create( [
				'post_status'   => 'publish',
				'post_date'     => gmdate( 'Y-m-d H:i:s', strtotime( '-' . ( $i + 1 ) . ' days' ) ),
				'post_category' => $i < 4 ? [ $this->term_id, $this->small_term_id ] : [ $this->term_id ],
			] );
		}

		$this->outsider = self::factory()->post->create( [
			'post_status' => 'publish',
			'post_date'   => gmdate( 'Y-m-d H:i:s', strtotime( '-1 hour' ) ),
		] );

		( new Mai_Query_Cache() )->flush_all();
	}

	public function tear_down(): void {
		Cache::set_clock( null );

		$_GET = [];
		mai_reset_grid_keys();
		Mai_Grid::$existing_post_ids = [];

		parent::tear_down();
	}

	// ---- Helpers ----

	private function grid_args( array $overrides = [], ?int $term_id = null ): array {
		return array_merge( [
			'type'           => 'post',
			'post_type'      => [ 'post' ],
			'query_by'       => 'tax_meta',
			'posts_per_page' => self::PER_PAGE,
			'pagination'     => 'prev-next',
			'excludes'       => [],
			'taxonomies'     => [
				[ 'taxonomy' => 'category', 'terms' => [ $term_id ?? $this->term_id ], 'current' => false, 'operator' => 'IN' ],
			],
		], $overrides );
	}

	/** A paginated grid that defers on a single post: Exclude current, no count. */
	private function deferring_args( int $term_id ): array {
		return $this->grid_args( [ 'excludes' => [ 'exclude_current' ] ], $term_id );
	}

	/**
	 * The two categories the deferral tests run on, each with what page 1 shows on the newest
	 * post and whether it has a next page. The big one has six more posts. The small one has
	 * four, so once the post being viewed is dropped exactly a page is left, and the padding row
	 * the database returned must not count as a next page.
	 *
	 * @return array<string,array{0:int,1:bool}>
	 */
	private function categories(): array {
		return [
			'more posts' => [ $this->term_id, true ],
			'last page'  => [ $this->small_term_id, false ],
		];
	}

	/** Puts a page number for the grid built from these args in the URL, as a visitor would. */
	private function request_page( array $args, int $page ): void {
		$_GET = [];

		if ( $page > 1 ) {
			$_GET[ mai_get_grid_page_arg( mai_get_grid_key( $args ) ) ] = (string) $page;
		}
	}

	/**
	 * Renders page $page of a grid on the current request and reports what the result cache
	 * did.
	 *
	 * The key is read at posts_pre_query priority 9, before Mai_Grid puts a deferring grid's
	 * vars back. Whether the cache answered in pre_query is read at priority 11, just after it.
	 * Writes are read off set_transient: there is no persistent object cache in this suite, and
	 * a stored result is the only envelope whose value carries `ids`.
	 *
	 * @param array      $args  The grid args.
	 * @param int        $page  The page in the URL.
	 * @param callable[] $hooks Extra filters as [ hook, callback, priority ], for the run only.
	 *
	 * @return array{grid:Mai_Grid,query:WP_Query,key:string,answered:?bool,selects:string[],writes:array[]}
	 */
	private function render( array $args, int $page = 1, array $hooks = [] ): array {
		$key      = '';
		$answered = null;
		$writes   = [];
		$selects  = [];

		$capture_key    = static function ( $posts, $query ) use ( &$key ) {
			if ( ! empty( $query->query_vars['mai_cache'] ) ) {
				$key = ( new Mai_Query_Cache() )->cache_key( $query->query_vars, (string) $query->request );
			}

			return $posts;
		};
		$capture_answer = static function ( $posts, $query ) use ( &$answered ) {
			if ( ! empty( $query->query_vars['mai_cache'] ) ) {
				$answered = null !== $posts;
			}

			return $posts;
		};
		$record_write   = static function ( $transient, $value ) use ( &$writes ) {
			if ( is_array( $value ) && isset( $value['value']['ids'] ) ) {
				$writes[] = $value['value'];
			}
		};
		$record_select  = static function ( $sql ) use ( &$selects ) {
			if ( self::is_grid_statement( (string) $sql ) ) {
				$selects[] = (string) $sql;
			}

			return $sql;
		};

		$hooks = array_merge(
			[
				[ 'posts_pre_query', $capture_key, 9 ],
				[ 'posts_pre_query', $capture_answer, 11 ],
				[ 'set_transient', $record_write, 10 ],
				[ 'query', $record_select, 10 ],
			],
			$hooks
		);

		foreach ( $hooks as [ $hook, $callback, $priority ] ) {
			add_filter( $hook, $callback, $priority, 2 );
		}

		$this->request_page( $args, $page );
		mai_reset_grid_keys();

		try {
			$grid  = new Mai_Grid( $args );
			$query = $grid->get_query();
		} finally {
			foreach ( $hooks as [ $hook, $callback, $priority ] ) {
				remove_filter( $hook, $callback, $priority );
			}
		}

		$this->assertInstanceOf( WP_Query::class, $query );
		$this->assertNotSame( '', $key, 'the grid query must have reached the result cache' );

		return [ 'grid' => $grid, 'query' => $query, 'key' => $key, 'answered' => $answered, 'selects' => $selects, 'writes' => $writes ];
	}

	/** Whether a statement is a grid statement: against the posts table and carrying a LIMIT. Priming reads have none. */
	private static function is_grid_statement( string $sql ): bool {
		global $wpdb;

		return preg_match( '/\bFROM\s+' . preg_quote( $wpdb->posts, '/' ) . '\b/', $sql ) && str_contains( $sql, 'LIMIT' );
	}

	/**
	 * The filters that send a deferring grid's miss down one fallback path. Copied from
	 * GridKeptOnlyTest::path_hooks().
	 *
	 * - answered_first: another posts_pre_query callback answers the miss before kept-only's
	 *   last-priority one, as The Events Calendar does at priority 100.
	 * - copy_declined: the ID-only copy selects an extra column, so fetch_ids() cannot use it,
	 *   and core runs the grid's own padded query.
	 *
	 * @return array<array{0:string,1:callable,2:int}>
	 */
	private function fallback_hooks( string $path ): array {
		return match ( $path ) {
			'answered_first' => [
				[
					'posts_pre_query',
					static function ( $posts, $query ) {
						global $wpdb;

						if ( null !== $posts || empty( $query->query_vars['mai_cache'] ) ) {
							return $posts;
						}

						return array_map( 'get_post', $wpdb->get_results( $query->request ) );
					},
					100,
				],
			],
			'copy_declined'  => [
				[
					'posts_fields',
					static fn( $fields, $query ) => ( 'ids' === ( $query->query_vars['fields'] ?? '' ) && ! empty( $query->query_vars['mai_grid_tiebreak'] ) ) ? $fields . ', 1 AS mai_test_column' : $fields,
					10,
				],
			],
		};
	}

	private function ids( WP_Query $query ): array {
		return array_map( 'intval', wp_list_pluck( $query->posts, 'ID' ) );
	}

	/** The entry stored under a key, read as the cache reads it, against the current version. */
	private function stored( string $key ): ?array {
		return mai_cache( 'grid' )->read_swr( $key, $this->version() );
	}

	private function version(): string {
		return mai_cache( 'grid' )->version( [ 'post' ] );
	}

	/** Goes to the newest post, where Exclude current drops it. */
	private function visit_newest(): void {
		$this->go_to( get_permalink( $this->post_ids[0] ) );
	}

	/** Asserts a deferring page 1 shows exactly a page, the three posts after the one being viewed. */
	private function assert_page_1( array $run, bool $has_next, string $label ): void {
		$query = $run['query'];

		$this->assertStringContainsString( 'LIMIT 0, ' . ( self::PER_PAGE + 2 ), (string) $query->request, "{$label}: deferred, padding one row on top of the extra row" );
		$this->assertSame( array_slice( $this->post_ids, 1, self::PER_PAGE ), $this->ids( $query ), "{$label}: exactly a page, without the post being viewed" );
		$this->assertSame( self::PER_PAGE, $query->post_count, "{$label}: post_count" );
		$this->assertSame( $this->post_ids[1], (int) $query->post->ID, "{$label}: the first shown post" );
		$this->assertSame( self::PER_PAGE, $query->query_vars['posts_per_page'], "{$label}: the page size put back" );
		$this->assertSame( $has_next, $run['grid']->get_has_next(), "{$label}: has next" );
	}

	/**
	 * Renders a run's entries the way a page render does, which records the shown IDs, and
	 * asserts only the page shown is recorded: not the post being viewed, not the padding row and
	 * not the extra "has next" row.
	 */
	private function assert_records_only_shown( array $run, string $label ): void {
		Mai_Grid::$existing_post_ids = [];

		( new ReflectionProperty( Mai_Grid::class, 'query' ) )->setValue( $run['grid'], $run['query'] );

		$run['grid']->do_grid_entries();

		$this->assertSame( [ 'post' => array_slice( $this->post_ids, 1, self::PER_PAGE ) ], Mai_Grid::$existing_post_ids, "{$label}: only the shown posts are recorded" );
		$this->assertNotContains( $this->post_ids[ self::PER_PAGE + 1 ], Mai_Grid::$existing_post_ids['post'], "{$label}: the extra row is not" );

		Mai_Grid::$existing_post_ids = [];
	}

	/**
	 * Adds a post to a category without rotating the version, like a write the cache does not
	 * see, so an entry can only go stale by age. Copied from GridCacheAfterPageTest.
	 */
	private function join_without_rotating( int $post_id, int $term_id ): void {
		$cache  = Mai_Query_Cache::instance();
		$before = $this->version();

		remove_action( 'added_term_relationship', [ $cache, 'on_add_term' ], 10 );
		wp_set_object_terms( $post_id, [ $term_id ], 'category', true );
		add_action( 'added_term_relationship', [ $cache, 'on_add_term' ], 10, 3 );

		$this->assertSame( $before, $this->version(), 'the cache did not see the change, so the version stays' );
	}

	/** Installs a queue that can finish the response early, as on a server with fastcgi_finish_request(). */
	private function install_finishing_queue(): Mai_Query_Cache_Queue {
		$queue = new Mai_Query_Cache_Queue( static fn() => true, static function () {}, static function () {} );

		Mai_Query_Cache::instance()->set_queue( $queue );

		return $queue;
	}

	// ---- Each page its own entry ----

	public function test_each_page_has_its_own_entry(): void {
		$this->go_to( home_url( '/' ) );

		$args = $this->grid_args();
		$keys = [];

		for ( $page = 1; $page <= 3; $page++ ) {
			$run = $this->render( $args, $page );

			$this->assertFalse( $run['answered'], "page {$page}: a miss" );
			$this->assertCount( 1, $run['selects'], "page {$page}: one grid statement" );
			$this->assertCount( 1, $run['writes'], "page {$page}: one entry stored" );
			$this->assertSame( array_slice( $this->post_ids, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE + 1 ), array_map( 'intval', $run['writes'][0]['ids'] ), "page {$page}: the entry holds the page and its extra row" );
			$this->assertSame( array_slice( $this->post_ids, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ), $this->ids( $run['query'] ), "page {$page}: the page shown" );
			$this->assertTrue( $run['grid']->get_has_next(), "page {$page}: has next" );

			$keys[ $page ] = $run['key'];
		}

		$this->assertCount( 3, array_unique( $keys ), 'three keys' );

		foreach ( $keys as $page => $key ) {
			$this->assertNotNull( $this->stored( $key ), "page {$page}: still stored" );
		}

		// Another visitor on page 2.
		$run = $this->render( $args, 2 );

		$this->assertSame( $keys[2], $run['key'], 'the same key as the first visit' );
		$this->assertTrue( $run['answered'], 'a hit' );
		$this->assertSame( [], $run['selects'], 'no grid statement' );
		$this->assertSame( [], $run['writes'], 'nothing stored' );
		$this->assertSame( array_slice( $this->post_ids, 3, self::PER_PAGE ), $this->ids( $run['query'] ), 'the same page' );
		$this->assertSame( self::PER_PAGE, $run['query']->post_count );
		$this->assertTrue( $run['grid']->get_has_next(), 'has next on the hit as well' );

		// The last page, whose extra row is missing, answers no next page on a hit too.
		$miss = $this->render( $args, 4 );
		$hit  = $this->render( $args, 4 );

		$this->assertFalse( $miss['answered'] );
		$this->assertTrue( $hit['answered'] );
		$this->assertSame( [ $this->post_ids[9] ], $this->ids( $hit['query'] ) );
		$this->assertFalse( $miss['grid']->get_has_next() );
		$this->assertFalse( $hit['grid']->get_has_next() );
	}

	// ---- Page 1 deferral ----

	public function test_page_1_deferral_kept_path(): void {
		foreach ( $this->categories() as $label => [ $term_id, $has_next ] ) {
			( new Mai_Query_Cache() )->flush_all();
			$this->visit_newest();

			$args = $this->deferring_args( $term_id );
			$miss = $this->render( $args );

			$this->assertFalse( $miss['answered'], "{$label}: a miss" );
			$this->assertCount( 1, $miss['selects'], "{$label}: only the ID-only copy ran" );
			$this->assertMatchesRegularExpression( '/^\s*SELECT\s+\S+\.ID\s+FROM\s/i', $miss['selects'][0], "{$label}: and it is an ID query" );
			$this->assertCount( 1, $miss['writes'], "{$label}: one entry stored" );
			$this->assertSame( 'ids', $miss['writes'][0]['by'] ?? null, "{$label}: stored by the kept path" );
			$this->assert_page_1( $miss, $has_next, "{$label}, miss" );
			$this->assert_records_only_shown( $miss, "{$label}, miss" );

			$hit = $this->render( $args );

			$this->assertSame( $miss['key'], $hit['key'], "{$label}: the same key" );
			$this->assertTrue( $hit['answered'], "{$label}: a hit" );
			$this->assertSame( [], $hit['selects'], "{$label}: no grid statement" );
			$this->assert_page_1( $hit, $has_next, "{$label}, hit" );
			$this->assert_records_only_shown( $hit, "{$label}, hit" );
		}
	}

	public function test_page_1_deferral_fallback_path(): void {
		foreach ( [ 'answered_first', 'copy_declined' ] as $path ) {
			foreach ( $this->categories() as $category => [ $term_id, $has_next ] ) {
				$label = "{$path}, {$category}";

				( new Mai_Query_Cache() )->flush_all();
				$this->visit_newest();

				$args = $this->deferring_args( $term_id );
				$miss = $this->render( $args, 1, $this->fallback_hooks( $path ) );

				$this->assertFalse( $miss['answered'], "{$label}: a miss" );
				$this->assertCount( 1, $miss['writes'], "{$label}: one entry stored" );
				$this->assertArrayNotHasKey( 'by', $miss['writes'][0], "{$label}: stored on the_posts, not by the kept path" );
				$this->assertContains( $this->post_ids[0], array_map( 'intval', $miss['writes'][0]['ids'] ), "{$label}: the entry holds the unfiltered list" );
				$this->assert_page_1( $miss, $has_next, "{$label}, miss" );
				$this->assert_records_only_shown( $miss, "{$label}, miss" );

				$hit = $this->render( $args, 1, $this->fallback_hooks( $path ) );

				$this->assertTrue( $hit['answered'], "{$label}: a hit" );
				$this->assertSame( [], $hit['selects'], "{$label}: no grid statement" );
				$this->assert_page_1( $hit, $has_next, "{$label}, hit" );
				$this->assert_records_only_shown( $hit, "{$label}, hit" );
			}
		}
	}

	/**
	 * The small category, so the rebuild flips has-next: the stale entry has exactly a page
	 * after the post being viewed, and the post that joined meanwhile adds a next page.
	 */
	public function test_page_1_after_page_rebuild(): void {
		$args = $this->deferring_args( $this->small_term_id );

		// A cold render on a server that finishes the response early. The entry is stored after the page.
		$queue = $this->install_finishing_queue();
		$this->visit_newest();

		$warm = $this->render( $args );

		$this->assertFalse( $warm['answered'], 'a cold miss' );
		$this->assert_page_1( $warm, false, 'warm' );

		Mai_Query_Cache::instance()->run_queue();

		$stored = $this->stored( $warm['key'] );

		$this->assertTrue( $stored['fresh'] ?? false, 'stored after the page' );
		$this->assertSame( 'ids', $stored['value']['by'] ?? null, 'built by the ID-only copy, so it can be rebuilt after the page' );
		$this->assertSame( array_slice( $this->post_ids, 0, 4 ), array_map( 'intval', $stored['value']['ids'] ), 'the padded list, the post being viewed included' );

		// A post joins without the cache seeing it, and the entry ages out.
		$this->join_without_rotating( $this->outsider, $this->small_term_id );
		$this->now += self::SOFT + 1;

		$queue = $this->install_finishing_queue();
		$this->visit_newest();

		$stale = $this->render( $args );

		$this->assertSame( 'age', $this->stored( $warm['key'] )['stale'] );
		$this->assertTrue( $stale['answered'], 'served from the aged-out entry' );
		$this->assertSame( [], $stale['selects'], 'no grid statement during the page' );
		$this->assert_page_1( $stale, false, 'stale' );

		$jobs = $queue->jobs();

		$this->assertCount( 1, $jobs, 'one job queued' );
		$this->assertSame( $warm['key'], $jobs[0]['key'] );
		$this->assertSame( self::PER_PAGE + 2, $jobs[0]['args']['posts_per_page'], 'the job runs the padded page with its extra row' );
		$this->assertArrayNotHasKey( 'offset', array_filter( $jobs[0]['args'] ), 'page 1 has no offset' );

		Mai_Query_Cache::instance()->run_queue();

		$stored = $this->stored( $warm['key'] );

		$this->assertTrue( $stored['fresh'] ?? false, 'rebuilt after the page' );
		$this->assertSame( 'ids', $stored['value']['by'] ?? null );
		$this->assertSame( array_merge( [ $this->outsider ], array_slice( $this->post_ids, 0, 4 ) ), array_map( 'intval', $stored['value']['ids'] ), 'the rebuilt list holds the post that joined' );

		// The next visitor gets the rebuilt entry.
		$this->install_finishing_queue();
		$this->visit_newest();

		$rebuilt = $this->render( $args );

		$this->assertTrue( $rebuilt['answered'], 'a hit' );
		$this->assertSame( [], $rebuilt['selects'] );
		$this->assertSame( [ $this->outsider, $this->post_ids[1], $this->post_ids[2] ], $this->ids( $rebuilt['query'] ), 'exactly a page, the joined post first' );
		$this->assertSame( self::PER_PAGE, $rebuilt['query']->post_count );
		$this->assertTrue( $rebuilt['grid']->get_has_next(), 'the joined post pushed one onto a next page' );
	}

	// ---- Counting ----

	public function test_counting_grid_total_on_hit_and_miss(): void {
		$this->go_to( home_url( '/' ) );

		// Overrides, page, the posts shown, and the total pages.
		$cases = [
			'page 1'           => [ [], 1, array_slice( $this->post_ids, 0, 3 ), 4 ],
			'page 2'           => [ [], 2, array_slice( $this->post_ids, 3, 3 ), 4 ],
			'offset 1, page 3' => [ [ 'offset' => 1 ], 3, array_slice( $this->post_ids, 7, 3 ), 3 ],
		];

		foreach ( $cases as $label => [ $overrides, $page, $shown, $total ] ) {
			$args = $this->grid_args( array_merge( [ 'pagination' => 'numeric' ], $overrides ) );
			$miss = $this->render( $args, $page );
			$hit  = $this->render( $args, $page );

			$this->assertFalse( $miss['answered'], "{$label}: a miss" );
			$this->assertStringContainsString( 'SQL_CALC_FOUND_ROWS', $miss['selects'][0] ?? '', "{$label}: the miss counts" );
			$this->assertCount( 1, $miss['writes'], "{$label}: one entry stored" );
			$this->assertSame( 10, $miss['writes'][0]['found'], "{$label}: the entry keeps the count" );

			$this->assertTrue( $hit['answered'], "{$label}: a hit" );
			$this->assertSame( [], $hit['selects'], "{$label}: no grid statement on the hit" );

			foreach ( [ 'miss' => $miss, 'hit' => $hit ] as $which => $run ) {
				$this->assertSame( 'numeric', $run['grid']->get_pagination(), "{$label}, {$which}: still numeric" );
				$this->assertSame( 10, $run['query']->found_posts, "{$label}, {$which}: found_posts" );
				$this->assertSame( 4, (int) $run['query']->max_num_pages, "{$label}, {$which}: max_num_pages" );
				$this->assertSame( $total, $run['grid']->get_total_pages(), "{$label}, {$which}: total pages" );
				$this->assertSame( $page < $total, $run['grid']->get_has_next(), "{$label}, {$which}: has next" );
				$this->assertSame( $shown, $this->ids( $run['query'] ), "{$label}, {$which}: the page shown" );
			}
		}
	}

	// ---- Page 2 ----

	public function test_page_2_never_defers(): void {
		$seen   = [];
		$record = static function ( $enabled ) use ( &$seen ) {
			$seen[] = $enabled;

			return $enabled;
		};

		$this->visit_newest();

		$args = $this->deferring_args( $this->term_id );

		add_filter( 'mai_post_grid_defer_excludes', $record );

		try {
			$first  = $this->render( $args, 1 );
			$second = $this->render( $args, 2 );
		} finally {
			remove_filter( 'mai_post_grid_defer_excludes', $record );
		}

		$this->assertSame( [ true, false ], $seen, 'page 1 defers, page 2 does not' );

		$this->assertStringContainsString( 'LIMIT 0, 5', (string) $first['query']->request, 'page 1 is padded' );

		// Page 2 keeps the post being viewed in its SQL, with its own entry.
		$query = $second['query'];

		$this->assertStringContainsString( 'LIMIT 3, 4', (string) $query->request, 'page 2 asks for a page and its extra row, no padding' );
		$this->assertStringContainsString( 'NOT IN (' . $this->post_ids[0] . ')', (string) $query->request, 'the post being viewed stays in the SQL' );
		$this->assertNotSame( $first['key'], $second['key'] );
		$this->assertArrayNotHasKey( 'by', $second['writes'][0] ?? [], 'stored on the_posts, not by the kept path' );
		$this->assertSame( array_slice( $this->post_ids, 4, self::PER_PAGE ), $this->ids( $query ), 'the next three after the post being viewed and page 1' );
		$this->assertTrue( $second['grid']->get_has_next() );
	}
}
