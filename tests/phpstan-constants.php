<?php
/**
 * Constants PHPStan cannot see.
 *
 * WordPress and Genesis define these at runtime with define(), so the stub
 * packages do not declare them. Loaded only as a PHPStan bootstrap file, never
 * by the plugin or the test suites. The values only need the right type.
 */

declare(strict_types=1);

define( 'OBJECT', 'OBJECT' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'WP_CONTENT_DIR', '/tmp/wp-content' );
define( 'GENESIS_ADMIN_IMAGES_URL', 'https://example.com/genesis/lib/admin/images' );
