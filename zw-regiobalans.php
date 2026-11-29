<?php
/**
 * Plugin Name: ZuidWest Regiobalans
 * Plugin URI: https://github.com/oszuidwest/zw-regiobalans
 * Description: Laat zien hoe gepubliceerde berichten verdeeld zijn over de hoofdregio's en subregio's.
 * Version: 0.1.0
 * Requires at least: 7.1
 * Requires PHP: 8.4
 * Author: Streekomroep ZuidWest
 * Author URI: https://www.zuidwesttv.nl
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: zw-regiobalans
 * Domain Path: /languages
 * Update URI: https://github.com/oszuidwest/zw-regiobalans
 *
 * @package ZW\Regiobalans
 */

declare(strict_types=1);

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load Composer autoloader.
if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
} else {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="error"><p>';
			echo esc_html__( 'ZuidWest Regiobalans: Composer autoloader niet gevonden. Run "composer install" in de plugin directory.', 'zw-regiobalans' );
			echo '</p></div>';
		}
	);
	return;
}

/**
 * Initialize the plugin.
 */
function zw_regiobalans_init(): void {
	\ZW\Regiobalans\Plugin::get_instance();
}
add_action( 'plugins_loaded', 'zw_regiobalans_init' );
