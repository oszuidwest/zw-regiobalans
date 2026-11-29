<?php
/**
 * Dashboard Widget
 *
 * Handles the WordPress dashboard widget for region statistics.
 *
 * @package ZW\Regiobalans
 */

declare(strict_types=1);

namespace ZW\Regiobalans;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Dashboard_Widget
 *
 * Responsible for displaying region statistics in the WordPress dashboard.
 */
class Dashboard_Widget {

	/**
	 * Constructor.
	 *
	 * @param Stats_Data $stats_data Stats data instance.
	 * @param Plugin     $plugin     Main plugin instance.
	 */
	public function __construct(
		private readonly Stats_Data $stats_data,
		private readonly Plugin $plugin
	) {
	}

	/**
	 * Initialize the dashboard widget.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'wp_dashboard_setup', [ $this, 'register_widget' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_styles' ] );
	}

	/**
	 * Register the dashboard widget.
	 *
	 * @return void
	 */
	public function register_widget(): void {
		wp_add_dashboard_widget(
			'zw-regiobalans_dashboard_widget',
			'Regiobalans huidige maand',
			[ $this, 'render_widget' ]
		);
	}

	/**
	 * Enqueue dashboard widget styles.
	 *
	 * @param string $hook The current admin page hook.
	 * @return void
	 */
	public function enqueue_styles( string $hook ): void {
		if ( 'index.php' !== $hook ) {
			return;
		}

		$css_file = $this->plugin->get_asset_url( 'assets/css/admin.css' );
		$version  = $this->plugin->get_asset_version( 'assets/css/admin.css' );

		wp_enqueue_style( 'zw-regiobalans-dashboard', $css_file, [], $version );
	}

	/**
	 * Render a region list item for dashboard widget.
	 *
	 * @param array{term: \WP_Term, count: int, children: array<int, array{term: \WP_Term, count: int}>} $region Region data with 'term' and 'count' keys.
	 * @param int                                                                                        $total_posts Total posts for percentage calculation.
	 * @param int                                                                                        $max_count   Maximum count for bar width scaling.
	 */
	private function render_region_list_item( array $region, int $total_posts, int $max_count ): void {
		$percentage = ( $region['count'] / $max_count ) * 100;
		?>
		<li>
			<span class="zw-region-name"><?php echo esc_html( $region['term']->name ); ?></span>
			<span class="zw-region-count">
				<?php echo esc_html( $this->stats_data->format_number( $region['count'] ) ); ?>
				(<?php echo esc_html( $this->stats_data->format_percentage( $region['count'], $total_posts, false ) ); ?>%)
			</span>
			<div class="zw-progress-bar" style="height: 6px;">
				<div class="zw-progress-fill" style="width: <?php echo esc_attr( (string) $percentage ); ?>%"></div>
			</div>
		</li>
		<?php
	}

	/**
	 * Render the dashboard widget content.
	 *
	 * @return void
	 */
	public function render_widget(): void {
		// Posts store their date in site time, so the current month is the site's month too.
		$current_year  = (int) wp_date( 'Y' );
		$current_month = (int) wp_date( 'n' );

		try {
			$stats = $this->stats_data->get_stats( $current_year, $current_month );
		} catch ( \RuntimeException ) {
			echo '<p>' . esc_html( Stats_Data::failure_message() ) . '</p>';
			return;
		}

		// Calculate total.
		$total_posts = $this->stats_data->calculate_total( $stats );

		// Get top 5 hoofdregio's.
		$top_regions = $this->stats_data->get_top_regions( $stats, 5 );
		$max_count   = ! empty( $top_regions ) ? reset( $top_regions )['count'] : 1;

		$month_name = date_i18n( 'F Y' );

		?>
		<div id="regiobalans-widget">
			<div class="activity-block">
				<p style="margin-bottom: 15px; font-size: 13px; color: #646970;">
					<strong style="color: #2271b1; font-size: 24px; font-weight: 600; display: inline-block;"><?php echo esc_html( $this->stats_data->format_number( $total_posts ) ); ?></strong>
					berichten in <?php echo esc_html( $month_name ); ?>
				</p>

				<?php if ( ! empty( $top_regions ) ) : ?>
					<h3>Top 5 hoofdregio's</h3>
					<ul class="zw-region-list">
						<?php foreach ( $top_regions as $region ) : ?>
							<?php if ( $region['count'] > 0 ) : ?>
								<?php $this->render_region_list_item( $region, $total_posts, $max_count ); ?>
							<?php endif; ?>
						<?php endforeach; ?>
					</ul>

					<?php if ( $this->plugin->get_admin_page()->can_access() ) : ?>
						<p class="community-events-footer">
							<a href="<?php echo esc_url( admin_url( 'tools.php?page=zw-regiobalans-stats' ) ); ?>">
								Bekijk volledige statistieken
							</a>
						</p>
					<?php endif; ?>
				<?php else : ?>
					<p><?php esc_html_e( 'Geen statistieken beschikbaar voor deze maand.', 'zw-regiobalans' ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
