<?php
declare( strict_types=1 );
// Shared by every Mai plugin. PHP 7.4 safe.
defined( 'ABSPATH' ) || exit;

return function ( $min, $name ) {
	if ( version_compare(
		PHP_VERSION, $min, '>='
	) ) {
		return true;
	}
	$notice = function () use ( $min, $name ) {
		if ( ! current_user_can(
			'activate_plugins'
		) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html( sprintf(
				'%s needs PHP %s or newer and is not running. This site is on PHP %s. Ask your host to upgrade.',
				$name, $min, PHP_VERSION
			) )
		);
	};
	add_action( 'admin_notices', $notice );
	add_action(
		'network_admin_notices', $notice
	);
	return false;
};
