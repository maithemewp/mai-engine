<?php
/**
 * Loads the pieces of mai-engine under test, on muplugins_loaded.
 *
 * The plugin is deliberately NOT activated. lib/init.php expects Genesis as the parent
 * theme, and Genesis is neither in this repo nor composer-installable, so a real activation
 * cannot run here or in CI. That makes this suite "WordPress-loaded tests" rather than
 * full-plugin integration: real WP_HTML_Tag_Processor, WP_Query, options and posts, but no
 * Genesis-dependent code path.
 *
 * Add files here as tests need them, and keep the list curated. Requiring all of lib/ would
 * drag in the Genesis dependency this design exists to avoid.
 */

$plugin_root = dirname( __DIR__, 3 );

// The plugin's committed runtime autoloader. Note this is not inert: it files-autoloads
// plugin-update-checker (registers an autoloader and factory versions) and
// mai-package-loader (defines Mai_Package_Loader, registers the autoloader that serves
// mai-cache's Mai\Cache classes, and adds hooks on four WordPress load stages). This
// suite therefore depends on the committed autoloader being valid.
require_once $plugin_root . '/vendor/autoload.php';

require_once $plugin_root . '/lib/functions/helpers.php';
require_once $plugin_root . '/lib/blocks/general.php';

// Only registers hooks and declares functions at load. Its init callback bails on
// ! is_admin(), so the Genesis-dependent service providers are never constructed here.
require_once $plugin_root . '/lib/admin/setup-wizard.php';

// Only registers ACF hooks at load. The tests call its location rule directly.
require_once $plugin_root . '/lib/admin/hide-elements.php';

// Mirrors the runtime autoloader in lib/functions/autoload.php without loading it, because
// that file depends on mai_get_dir() from lib/init.php, which drags in Genesis. Same mapping:
// Mai_Grid -> lib/classes/class-mai-grid.php.
spl_autoload_register(
	static function ( $class ) use ( $plugin_root ) {
		if ( ! str_starts_with( $class, 'Mai_' ) ) {
			return;
		}

		$file = $plugin_root . '/lib/classes/class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

// Mirrors mai_register_post_grid_query_optimizer() in lib/functions/performance.php, which this
// file cannot load. Tests never call register() themselves.
add_action( 'init', static fn() => Mai_Post_Grid_Query_Optimizer::instance()->register(), 9 );

// The lowest MariaDB that may take the faster query. The Docker runs set it to test MariaDB.
Mai_Post_Grid_Query_Optimizer_Database::$mariadb_min = (string) ( getenv( 'WP_TESTS_MARIADB_MIN' ) ?: Mai_Post_Grid_Query_Optimizer_Database::$mariadb_min );

// Mai_Grid::__construct() calls get_sanitized_args() and get_defaults(), which need the
// display, layout and query field helpers. These declare functions and register ACF hooks;
// they do not need Genesis.
require_once $plugin_root . '/lib/fields/grid-display.php';
require_once $plugin_root . '/lib/fields/grid-layout.php';
require_once $plugin_root . '/lib/fields/wp-query.php';
require_once $plugin_root . '/lib/fields/wp-term-query.php';
require_once $plugin_root . '/lib/functions/grid-pagination.php';

// MUST come before query-cache.php. That file hooks Mai_Query_Cache::on_delete to
// deleted_post, and wp-phpunit's bootstrap calls _delete_all_posts() while setting up, which
// fires that hook and calls mai_cache(). Without this require the whole bootstrap dies with
// "Call to undefined function mai_cache()" before a single test runs, including the two that
// already pass today. Measured, not theoretical.
require_once $plugin_root . '/lib/functions/cache.php';

// Registers Mai_Query_Cache on posts_pre_query and the_posts. Hooks on init, so it has to be
// required here on muplugins_loaded; requiring it from inside a test is too late.
require_once $plugin_root . '/lib/functions/query-cache.php';

// Mai_Grid::do_grid_entries() renders each entry through mai_do_entry() before recording its
// ID in Mai_Grid::$existing_post_ids, and mai_do_entry() builds a Mai_Entry, which reads the
// Genesis-dependent config layer (mai_get_config()) this harness cannot load. A no-op keeps
// the loop itself testable, which matters because that loop is the only thing that fills the
// static behind the "Exclude displayed" setting. The markup it drops is not what any test
// here asserts on.
//
// If lib/functions/entries.php is ever added to this file, delete this stub. Required above,
// the guard stands down; required below, PHP fatals on the redeclare.
if ( ! function_exists( 'mai_do_entry' ) ) {
	/**
	 * Test-harness no-op for the real mai_do_entry().
	 *
	 * @param WP_Post|WP_Term $entry The entry object.
	 * @param array           $args  The grid args.
	 *
	 * @return void
	 */
	function mai_do_entry( $entry, $args = [] ) {}
}

// Widget editor setting (#672). The real mai_get_handle(), mai_get_config() and mai_get_version() live in
// lib/init.php, and the real config pulls in Genesis-dependent helpers. These stand-ins
// return the plugin handle and only the settings the widget and page header code read. Tests change the
// config through $GLOBALS['mai_test_config'].
if ( ! function_exists( 'mai_get_handle' ) ) {
	/**
	 * Test-harness stand-in for the real mai_get_handle().
	 *
	 * @return string
	 */
	function mai_get_handle() {
		return 'mai-engine';
	}
}

if ( ! function_exists( 'mai_get_config' ) ) {
	/**
	 * Test-harness stand-in for the real mai_get_config().
	 *
	 * @param string $sub_config The config name.
	 *
	 * @return array
	 */
	function mai_get_config( $sub_config ) {
		// The global-styles block is the real one from config/_default.php. Without
		// contrast-limit, mai_is_light_color() is always false. Without the whole block,
		// mai_get_global_styles() falls back to the entire array for a missing key.
		$config = $GLOBALS['mai_test_config'] ?? [
			'settings'      => [
				'page-header' => '*',
				'widgets'     => [
					'block-editor' => true,
				],
			],
			'global-styles' => [
				'breakpoint'     => 1200,
				'contrast-limit' => 160,
				'colors'         => [
					'black'      => '#000000',
					'white'      => '#ffffff',
					'header'     => '#ffffff',
					'background' => '#ffffff',
					'alt'        => '#f8f9fa',
					'body'       => '#6c747d',
					'heading'    => '#343a40',
					'link'       => '#007bff',
					'primary'    => '#007bff',
					'secondary'  => '#6c747d',
				],
				'custom-colors' => [],
			],
		];

		return $config[ $sub_config ] ?? [];
	}
}

if ( ! function_exists( 'mai_get_version' ) ) {
	/**
	 * Test-harness stand-in for the real mai_get_version().
	 *
	 * @return string
	 */
	function mai_get_version() {
		return '2.41.0';
	}
}

require_once $plugin_root . '/lib/functions/utilities.php';

// Only declares functions. The archive post type tests call its loop checks directly (#673).
require_once $plugin_root . '/lib/functions/loop.php';

require_once $plugin_root . '/lib/functions/options.php';
require_once $plugin_root . '/lib/functions/widgets.php';
require_once $plugin_root . '/lib/admin/upgrade.php';
require_once $plugin_root . '/lib/admin/notices.php';
require_once $plugin_root . '/lib/admin/template-parts.php';

// Files the Tag Processor conversion touches, and the helpers they call. None of them needs
// Genesis at load: they declare functions and register hooks. Genesis-only calls inside them
// stay untested here.
require_once $plugin_root . '/packages/kirki/lib/class-aricolor.php';
require_once $plugin_root . '/lib/functions/colors.php';
require_once $plugin_root . '/lib/functions/columns.php';
require_once $plugin_root . '/lib/blocks/mai-grid/functions.php';
require_once $plugin_root . '/lib/blocks/paragraph.php';
require_once $plugin_root . '/lib/blocks/heading.php';
require_once $plugin_root . '/lib/blocks/group.php';
require_once $plugin_root . '/lib/blocks/button.php';
require_once $plugin_root . '/lib/structure/single.php';
require_once $plugin_root . '/lib/structure/comments.php';
require_once $plugin_root . '/lib/structure/pagination.php';
require_once $plugin_root . '/lib/functions/shortcodes.php';
require_once $plugin_root . '/lib/functions/icons.php';
require_once $plugin_root . '/lib/functions/templates.php';
require_once $plugin_root . '/lib/support/woocommerce.php';
require_once $plugin_root . '/lib/support/wp-recipe-maker.php';

// Declares functions and registers hooks only. No test fires the enqueue hooks it adds, so
// Mai's own assets never load here. The legacy block CSS tests call its wp_head callback.
require_once $plugin_root . '/lib/functions/enqueue.php';

// The real mai_get_dir() is in lib/init.php, which the suite does not load.
if ( ! function_exists( 'mai_get_dir' ) ) {
	/**
	 * Test-harness stand-in for the real mai_get_dir().
	 *
	 * @return string
	 */
	function mai_get_dir() {
		return trailingslashit( dirname( __DIR__, 3 ) );
	}
}

// Points icon lookups at a small fixture set instead of the plugin's full icon library.
if ( ! function_exists( 'mai_icons_get_dir' ) ) {
	/**
	 * Test-harness stand-in for the real mai_icons_get_dir().
	 *
	 * @return string
	 */
	function mai_icons_get_dir() {
		return dirname( __DIR__, 3 ) . '/tests/phpunit/integration/fixtures/icons';
	}
}

// WooCommerce is not installed. Tests set $GLOBALS['mai_test_wc_loop_columns'] to change the
// column count; it defaults to 4.
if ( ! function_exists( 'wc_get_loop_prop' ) ) {
	/**
	 * Test-harness stand-in for the real wc_get_loop_prop().
	 *
	 * @param string $prop The loop property.
	 *
	 * @return mixed
	 */
	function wc_get_loop_prop( $prop ) {
		return 'columns' === $prop ? ( $GLOBALS['mai_test_wc_loop_columns'] ?? 4 ) : null;
	}
}
