<?php
declare(strict_types=1);

namespace BizBudding\MaiEngine\Tests\Integration;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WP_HTML_Tag_Processor;

/**
 * Archive Load More: the Customizer choice, when an archive uses it, the pagination type the
 * archive falls back to, the next page URL and the followable link.
 *
 * mai_get_template_args() needs the Customizer settings and caches statically, and the archive
 * loop needs Genesis, so these tests pass template args to the functions directly, and check
 * that without args they read mai_get_template_args().
 */
final class ArchiveLoadMoreTest extends MaiIntegrationTestCase {

	public function tear_down(): void {
		remove_all_filters( 'mai_load_more_archive_should_run' );
		remove_all_filters( 'mai_load_more_args' );
		parent::tear_down();
	}

	/** Archive template args, as mai_get_template_args() returns them on an archive. */
	private function archive( string $posts_nav ): array {
		return [
			'context'   => 'archive',
			'posts_nav' => $posts_nav,
		];
	}

	#[RunInSeparateProcess]
	public function test_customizer_choice_exists(): void {
		$root = dirname( __DIR__, 3 );

		require_once $root . '/lib/functions/images.php';
		require_once $root . '/lib/functions/customizer.php';

		// The real config needs Genesis. The settings only read these defaults, whatever their values.
		$keys = [ 'title_size', 'image_orientation', 'image_size', 'image_position', 'image_alternate', 'image_width', 'header_meta', 'content_limit', 'custom_content', 'more_link_text', 'more_link_style', 'footer_meta', 'align_text', 'align_text_vertical', 'image_stack', 'boxed', 'border_radius', 'columns', 'columns_responsive', 'columns_md', 'columns_sm', 'columns_xs', 'align_columns', 'align_columns_vertical', 'column_gap', 'row_gap', 'posts_per_page', 'page-header-image', 'page-header-background-color', 'page-header-overlay-opacity', 'page-header-text-color' ];
		$post = array_fill_keys( $keys, '' );

		$post['show']      = [];
		$post['posts_nav'] = 'numeric';

		$GLOBALS['mai_test_config'] = [
			'settings'      => [
				'page-header'      => '*',
				'content-archives' => [
					'enable'         => [ 'post' ],
					'more_link_text' => 'Read more',
					'post'           => $post,
				],
			],
			'global-styles' => mai_get_config( 'global-styles' ),
		];

		$choices = [];

		foreach ( mai_get_content_archive_settings( 'post' ) as $setting ) {
			if ( 'posts_nav' === ( $setting['settings'] ?? '' ) ) {
				$choices = $setting['choices'];
			}
		}

		$this->assertSame( [ 'numeric', 'prev-next', 'load-more' ], array_keys( $choices ) );
		$this->assertSame( 'Load More', $choices['load-more'] );

		// The shipped default stays Numeric.
		$this->assertMatchesRegularExpression( "/'posts_nav'\s*=>\s*'numeric'/", (string) file_get_contents( $root . '/config/_default.php' ) );
	}

	public function test_is_archive_load_more(): void {
		$this->assertTrue( mai_is_archive_load_more( $this->archive( 'load-more' ) ), 'set to Load More' );
		$this->assertFalse( mai_is_archive_load_more( $this->archive( 'numeric' ) ), 'numeric' );
		$this->assertFalse( mai_is_archive_load_more( $this->archive( 'prev-next' ) ), 'prev-next' );
		$this->assertFalse( mai_is_archive_load_more( [ 'context' => 'archive' ] ), 'no setting' );
		$this->assertFalse( mai_is_archive_load_more( [ 'context' => 'single', 'posts_nav' => 'load-more' ] ), 'not an archive' );

		// Outside an archive the template args are empty.
		$this->assertSame( [], mai_get_template_args() );
		$this->assertFalse( mai_is_archive_load_more() );

		// The filter forces it, with the second argument Mai Load More passed.
		$seen = null;
		add_filter(
			'mai_load_more_archive_should_run',
			static function ( $run, $args ) use ( &$seen ) {
				$seen = $args;
				return true;
			},
			10,
			2
		);

		$archive = $this->archive( 'numeric' );
		$this->assertTrue( mai_is_archive_load_more( $archive ), 'forced by the filter' );
		$this->assertSame( [ 'params' => [ 'args' => $archive ] ], $seen );
		$this->assertSame( 'archive', $seen['params']['args']['context'] );

		// A filter that returns true everywhere, as Mai Load More, only reaches archives.
		$this->assertFalse( mai_is_archive_load_more( [ 'context' => 'single' ] ) );
		$this->assertFalse( mai_is_archive_load_more( [] ) );
	}

	public function test_filter_receives_template_args_without_args(): void {
		$seen = null;
		add_filter(
			'mai_load_more_archive_should_run',
			static function ( $run, $args ) use ( &$seen ) {
				$seen = $args;
				return $run;
			},
			10,
			2
		);

		$this->assertFalse( mai_is_archive_load_more( $this->archive( 'numeric' ) ) );
		$this->assertSame( [ 'params' => [ 'args' => $this->archive( 'numeric' ) ] ], $seen );
	}

	#[RunInSeparateProcess]
	public function test_not_with_facetwp(): void {
		eval( 'class FacetWP {}' );

		add_filter( 'mai_load_more_archive_should_run', '__return_true' );

		$this->assertFalse( mai_is_archive_load_more( $this->archive( 'load-more' ) ) );
		$this->assertSame( 'numeric', mai_get_archive_posts_nav( $this->archive( 'load-more' ) ) );
	}

	#[RunInSeparateProcess]
	public function test_not_with_legacy_plugin(): void {
		eval( 'namespace Mai\LoadMore; class Ajax {}' );

		add_filter( 'mai_load_more_archive_should_run', '__return_true' );

		$this->assertTrue( mai_has_legacy_load_more() );
		$this->assertFalse( mai_is_archive_load_more( $this->archive( 'load-more' ) ) );
		$this->assertSame( 'numeric', mai_get_archive_posts_nav( $this->archive( 'load-more' ) ) );
	}

	/**
	 * An archive Genesis renders instead of the engine loop (mai_has_custom_loop() false) never
	 * prints the link, so it must keep its pagination, even when the filter forces Load More.
	 * mai_has_custom_loop() caches statically, so this runs in its own process.
	 */
	#[RunInSeparateProcess]
	public function test_not_without_engine_loop(): void {
		$asked = 0;

		add_filter(
			'mai_has_custom_loop',
			static function () use ( &$asked ) {
				++$asked;
				return false;
			}
		);
		add_filter( 'mai_load_more_archive_should_run', '__return_true' );

		$this->assertFalse( mai_is_archive_load_more() );
		$this->assertSame( 1, $asked, 'the real request checks the engine loop' );
		$this->assertSame( 'numeric', mai_get_archive_posts_nav() );
		$this->assertSame( 'numeric', mai_genesis_posts_nav( 'numeric' ) );

		// Nothing is removed, so Genesis prints its pagination.
		mai_archive_load_more_remove_nav();
		$this->assertSame( 9, has_action( 'genesis_after_endwhile', 'mai_posts_nav' ) );
	}

	/** Passed args skip the engine loop check, so the tests above still cover the setting and filter. */
	#[RunInSeparateProcess]
	public function test_passed_args_skip_engine_loop_check(): void {
		$asked = 0;

		add_filter(
			'mai_has_custom_loop',
			static function () use ( &$asked ) {
				++$asked;
				return false;
			}
		);

		$this->assertTrue( mai_is_archive_load_more( $this->archive( 'load-more' ) ) );
		$this->assertSame( 'load-more', mai_get_archive_posts_nav( $this->archive( 'load-more' ) ) );
		$this->assertSame( 0, $asked );
	}

	public function test_posts_nav_falls_back_to_numeric(): void {
		$this->assertSame( 'numeric', mai_get_archive_posts_nav( $this->archive( 'numeric' ) ) );
		$this->assertSame( 'prev-next', mai_get_archive_posts_nav( $this->archive( 'prev-next' ) ) );
		$this->assertSame( 'load-more', mai_get_archive_posts_nav( $this->archive( 'load-more' ) ) );
		$this->assertSame( 'numeric', mai_get_archive_posts_nav( [ 'context' => 'archive' ] ), 'no setting' );

		// Set to Load More where it cannot run: a single has no archive Load More.
		$this->assertSame( 'numeric', mai_get_archive_posts_nav( [ 'context' => 'single', 'posts_nav' => 'load-more' ] ) );

		// Without args it reads the template args, which are empty here. Same as today.
		$this->assertSame( 'numeric', mai_get_archive_posts_nav() );
		$this->assertSame( 'numeric', mai_genesis_posts_nav( 'prev-next' ) );
	}

	public function test_forced_archive_keeps_its_type_for_the_nav(): void {
		add_filter( 'mai_load_more_archive_should_run', '__return_true' );

		// Forced Load More on an archive set to numeric: the nav is removed, the setting is kept.
		$this->assertSame( 'numeric', mai_get_archive_posts_nav( $this->archive( 'numeric' ) ) );
	}

	public function test_next_url_empty_on_one_page_and_last_page(): void {
		self::factory()->post->create_many( 7 );
		update_option( 'posts_per_page', 3 );

		$this->go_to( home_url( '/' ) );
		$this->assertSame( 3, (int) $GLOBALS['wp_query']->max_num_pages );

		$next = mai_get_archive_next_url();
		$this->assertSame( get_next_posts_page_link( 3 ), $next );
		$this->assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( $next, PHP_URL_HOST ), 'same origin' );
		$this->assertStringStartsWith( 'http', $next, 'absolute' );
		$this->assertStringContainsString( 'paged=2', $next );

		$this->go_to( add_query_arg( 'paged', 2, home_url( '/' ) ) );
		$this->assertStringContainsString( 'paged=3', mai_get_archive_next_url() );

		$this->go_to( add_query_arg( 'paged', 3, home_url( '/' ) ) );
		$this->assertSame( '', mai_get_archive_next_url(), 'last page' );

		update_option( 'posts_per_page', 10 );
		$this->go_to( home_url( '/' ) );
		$this->assertSame( 1, (int) $GLOBALS['wp_query']->max_num_pages );
		$this->assertSame( '', mai_get_archive_next_url(), 'one page' );
	}

	/**
	 * Page 2 of an archive gets the same robots directives as before grid pagination, with
	 * Numeric and with Load More forced on: the grid page robots filter changes nothing there.
	 */
	public function test_paged_archive_keeps_its_robots(): void {
		self::factory()->post->create_many( 7 );
		update_option( 'posts_per_page', 3 );

		$this->go_to( add_query_arg( 'paged', 2, home_url( '/' ) ) );

		$this->assertTrue( is_paged(), 'an archive on page 2' );
		$this->assertSame( 2, (int) get_query_var( 'paged' ) );

		$without = static function (): array {
			remove_filter( 'wp_robots', 'mai_grid_page_robots' );
			$robots = apply_filters( 'wp_robots', [] );
			add_filter( 'wp_robots', 'mai_grid_page_robots' );

			return $robots;
		};

		foreach ( [ 'paged in the URL' => $_GET, 'empty $_GET' => [] ] as $label => $get ) {
			$_GET = $get;

			$this->assertArrayNotHasKey( 'noindex', apply_filters( 'wp_robots', [] ), "numeric, {$label}" );
			$this->assertSame( $without(), apply_filters( 'wp_robots', [] ), "numeric, {$label}: the same as without the grid filter" );
		}

		// Load More on this archive, as the Customizer setting or the filter turns it on.
		add_filter( 'mai_has_custom_loop', '__return_true' );
		add_filter( 'mai_load_more_archive_should_run', '__return_true' );

		$this->assertTrue( mai_is_archive_load_more( $this->archive( 'load-more' ) ) );

		foreach ( [ 'paged in the URL' => [ 'paged' => '2' ], 'empty $_GET' => [] ] as $label => $get ) {
			$_GET = $get;

			$this->assertArrayNotHasKey( 'noindex', apply_filters( 'wp_robots', [] ), "load more, {$label}" );
			$this->assertSame( $without(), apply_filters( 'wp_robots', [] ), "load more, {$label}: the same as without the grid filter" );
		}

		$_GET = [];
		update_option( 'posts_per_page', 10 );
	}

	public function test_archive_link_is_followable(): void {
		$html = mai_get_load_more_html( 'https://example.org/page/2/', '', false );
		$tags = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue( $tags->next_tag( 'A' ) );
		$this->assertNull( $tags->get_attribute( 'rel' ) );
		$this->assertSame( 'https://example.org/page/2/', $tags->get_attribute( 'href' ), 'no fragment' );
		$this->assertTrue( $tags->has_class( 'mai-load-more' ) );

		// The grid link keeps nofollow.
		$tags = new WP_HTML_Tag_Processor( mai_get_load_more_html( 'https://example.org/?a=2', 'g' ) );
		$tags->next_tag( 'A' );
		$this->assertSame( 'nofollow', $tags->get_attribute( 'rel' ) );
	}

	public function test_nav_removed_before_the_loop(): void {
		$this->assertSame( 10, has_action( 'genesis_before_loop', 'mai_archive_load_more_remove_nav' ) );

		add_action( 'genesis_after_endwhile', 'mai_posts_nav', 9 );
		add_action( 'genesis_after_endwhile', 'genesis_posts_nav' );

		// Not Load More here (no archive args): both stay.
		mai_archive_load_more_remove_nav();
		$this->assertSame( 9, has_action( 'genesis_after_endwhile', 'mai_posts_nav' ) );
		$this->assertSame( 10, has_action( 'genesis_after_endwhile', 'genesis_posts_nav' ) );

		remove_action( 'genesis_after_endwhile', 'genesis_posts_nav' );
	}
}
