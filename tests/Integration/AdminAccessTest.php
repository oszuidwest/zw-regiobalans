<?php
/**
 * Who sees the statistics page and the dashboard widget.
 *
 * @package ZW\Regiobalans
 */

declare(strict_types=1);

namespace ZW\Regiobalans\Tests\Integration;

use ZW\Regiobalans\Dashboard_Widget;
use ZW\Regiobalans\Plugin;
use ZW\Regiobalans\Stats_Data;

final class AdminAccessTest extends \WP_UnitTestCase {

	private function login_as( string $role ): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
	}

	/**
	 * Renders the dashboard widget for a user with the given role.
	 */
	private function widget_as( string $role, ?Stats_Data $data = null ): string {
		$this->login_as( $role );
		$widget = new Dashboard_Widget( $data ?? new Stats_Data(), Plugin::get_instance() );

		return get_echo( [ $widget, 'render_widget' ] );
	}

	public function test_editors_can_open_the_page_and_authors_cannot(): void {
		$page = Plugin::get_instance()->get_admin_page();

		$this->login_as( 'editor' );
		$this->assertTrue( $page->can_access() );

		$this->login_as( 'author' );
		$this->assertFalse( $page->can_access() );
	}

	public function test_widget_links_to_the_page_only_for_users_who_can_open_it(): void {
		// A post in the current month, in site time.
		$region = self::factory()->term->create(
			[
				'taxonomy' => 'regio',
				'name'     => 'Halderberge',
			]
		);
		wp_set_object_terms( self::factory()->post->create( [ 'post_date' => current_time( 'mysql' ) ] ), [ $region ], 'regio' );

		$editor = $this->widget_as( 'editor' );

		$this->assertStringContainsString( 'Halderberge', $editor );
		$this->assertStringContainsString( 'page=zw-regiobalans-stats', $editor );
		$this->assertStringNotContainsString( 'page=zw-regiobalans-stats', $this->widget_as( 'author' ) );
	}

	public function test_widget_counts_the_month_in_site_time(): void {
		// Pin the site's current month to March 2020, far from the real clock.
		$pin = static fn ( string $date, string $format ): string => [
			'Y' => '2020',
			'n' => '3',
		][ $format ] ?? $date;
		add_filter( 'wp_date', $pin, 10, 2 );

		$region = self::factory()->term->create(
			[
				'taxonomy' => 'regio',
				'name'     => 'Woensdrecht',
			]
		);
		foreach ( [ '2020-03-01 00:30:00', '2020-03-31 23:30:00' ] as $date ) {
			wp_set_object_terms( self::factory()->post->create( [ 'post_date' => $date ] ), [ $region ], 'regio' );
		}

		$output = $this->widget_as( 'editor' );

		$this->assertStringContainsString( 'Woensdrecht', $output );
		$this->assertMatchesRegularExpression( '/>2<\/strong>\s*berichten in/', $output );
	}

	public function test_widget_shows_an_error_instead_of_breaking_the_dashboard(): void {
		$output = $this->widget_as( 'editor', new Stats_Data( 'not-a-taxonomy' ) );

		$this->assertStringContainsString( esc_html( Stats_Data::failure_message() ), $output );
		$this->assertStringNotContainsString( 'not-a-taxonomy', $output );
	}

	public function test_widget_styles_load_on_the_dashboard_only(): void {
		// Core's own admin_enqueue_scripts callbacks need a screen.
		set_current_screen( 'dashboard' );

		do_action( 'admin_enqueue_scripts', 'edit.php' );
		$this->assertFalse( wp_style_is( 'zw-regiobalans-dashboard', 'enqueued' ) );

		do_action( 'admin_enqueue_scripts', 'index.php' );
		$this->assertTrue( wp_style_is( 'zw-regiobalans-dashboard', 'enqueued' ) );
	}
}
