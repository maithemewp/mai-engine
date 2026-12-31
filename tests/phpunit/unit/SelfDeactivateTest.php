<?php
declare(strict_types=1);

namespace BizBudding\MaiEngine\Tests\Unit;

use Brain\Monkey\Functions;
use BizBudding\MaiEngine\Tests\TestCase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Mai Engine turns itself off only after a real theme switch or on the Plugins screen.
 *
 * A production site lost its styling several times when an admin request, such as
 * admin-ajax during an update, saw Genesis missing for a moment and the plugin
 * deactivated itself. Genesis is never loaded here, so every test is the
 * "theme not supported" case.
 *
 * Each test runs in its own process because lib/init.php defines functions.
 */
final class SelfDeactivateTest extends TestCase {

	/**
	 * Loads lib/init.php and runs mai_load_files() as if on the given screen.
	 *
	 * @param string $pagenow   The admin file, or '' for the front end.
	 * @param bool   $ajax      Whether this is an admin-ajax request.
	 * @param bool   $can_admin Whether the user can activate plugins.
	 */
	private function load( string $pagenow, bool $ajax = false, bool $can_admin = true ): void {
		$GLOBALS['pagenow'] = $pagenow;

		Functions\when( 'is_admin' )->justReturn( '' !== $pagenow );
		Functions\when( 'wp_doing_ajax' )->justReturn( $ajax );
		Functions\when( 'current_user_can' )->justReturn( $can_admin );
		Functions\when( 'current_theme_supports' )->justReturn( false );

		require_once dirname( __DIR__, 3 ) . '/lib/init.php';

		mai_load_files();
	}

	#[RunInSeparateProcess]
	public function test_ajax_request_does_not_deactivate(): void {
		$this->load( 'admin-ajax.php', true );

		$this->assertFalse( has_action( 'admin_init', 'mai_deactivate_plugin' ) );
		$this->assertNotFalse( has_action( 'after_switch_theme', 'mai_deactivate_plugin' ) );
	}

	#[RunInSeparateProcess]
	public function test_other_admin_screen_does_not_deactivate(): void {
		$this->load( 'update-core.php' );

		$this->assertFalse( has_action( 'admin_init', 'mai_deactivate_plugin' ) );
	}

	#[RunInSeparateProcess]
	public function test_front_end_does_not_deactivate(): void {
		$this->load( '' );

		$this->assertFalse( has_action( 'admin_init', 'mai_deactivate_plugin' ) );
		$this->assertNotFalse( has_action( 'after_switch_theme', 'mai_deactivate_plugin' ) );
	}

	#[RunInSeparateProcess]
	public function test_plugins_screen_deactivates_for_an_admin(): void {
		$this->load( 'plugins.php' );

		$this->assertNotFalse( has_action( 'admin_init', 'mai_deactivate_plugin' ) );
	}

	#[RunInSeparateProcess]
	public function test_plugins_screen_waits_for_a_user_who_can_activate(): void {
		$this->load( 'plugins.php', false, false );

		$this->assertFalse( has_action( 'admin_init', 'mai_deactivate_plugin' ) );
	}
}
