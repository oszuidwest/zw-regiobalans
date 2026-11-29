<?php
/**
 * PHPUnit bootstrap: WordPress test library with the plugin loaded as an mu-plugin.
 *
 * @package ZW\Regiobalans
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

// Prefer wp-env's matching test library and fall back to wp-phpunit.
$zw_regiobalans_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: getenv( 'WP_PHPUNIT__DIR' );
define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-config.php' );

require_once $zw_regiobalans_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		require dirname( __DIR__ ) . '/zw-regiobalans.php';
	}
);

// The theme registers the region taxonomy.
tests_add_filter(
	'init',
	static function (): void {
		register_taxonomy( 'regio', [ 'post' ], [ 'hierarchical' => true ] );
	}
);

require $zw_regiobalans_tests_dir . '/includes/bootstrap.php';
