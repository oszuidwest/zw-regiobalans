<?php
/**
 * Main plugin class file.
 *
 * @package ZW\Regiobalans
 */

declare(strict_types=1);

namespace ZW\Regiobalans;

defined( 'ABSPATH' ) || exit;

/**
 * Main Plugin Class
 *
 * Wires the components together.
 *
 * @package ZW\Regiobalans
 */
class Plugin {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Admin page instance.
	 *
	 * @var Admin_Page
	 */
	private readonly Admin_Page $admin_page;

	/**
	 * Get plugin instance (singleton pattern).
	 */
	public static function get_instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$stats_data = new Stats_Data();

		$this->admin_page = new Admin_Page( $stats_data, new Csv_Exporter(), $this );
		$this->admin_page->init();

		( new Dashboard_Widget( $stats_data, $this ) )->init();
	}

	/**
	 * Get admin page instance.
	 */
	public function get_admin_page(): Admin_Page {
		return $this->admin_page;
	}

	/**
	 * Get URL for an asset file.
	 *
	 * @param string $relative_path Relative path to asset (e.g., 'assets/css/admin.css').
	 * @return string Full URL to the asset.
	 */
	public function get_asset_url( string $relative_path ): string {
		return plugins_url( $relative_path, dirname( __DIR__ ) . '/zw-regiobalans.php' );
	}

	/**
	 * Get version string for an asset file based on modification time.
	 *
	 * Uses filemtime for cache busting. Returns false if file doesn't exist.
	 *
	 * @param string $relative_path Relative path to asset (e.g., 'assets/css/admin.css').
	 * @return string|false Version string (timestamp) or false if file doesn't exist.
	 */
	public function get_asset_version( string $relative_path ): string|false {
		$file_path = dirname( __DIR__ ) . '/' . $relative_path;
		return file_exists( $file_path ) ? (string) filemtime( $file_path ) : false;
	}
}
