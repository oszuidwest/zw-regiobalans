<?php
/**
 * Admin Page class file.
 *
 * @package ZW\Regiobalans
 */

declare(strict_types=1);

namespace ZW\Regiobalans;

defined( 'ABSPATH' ) || exit;

/**
 * Admin Page
 *
 * Handles the admin statistics page functionality.
 *
 * @package ZW\Regiobalans
 */
class Admin_Page {

	/**
	 * Required capability for accessing admin features (editors and administrators).
	 */
	private const REQUIRED_CAPABILITY = 'edit_others_posts';

	/**
	 * Constructor.
	 *
	 * @param Stats_Data   $stats_data   Stats data instance.
	 * @param Csv_Exporter $csv_exporter CSV exporter instance.
	 * @param Plugin       $plugin       Main plugin instance.
	 */
	public function __construct(
		private readonly Stats_Data $stats_data,
		private readonly Csv_Exporter $csv_exporter,
		private readonly Plugin $plugin
	) {
	}

	/**
	 * Initialize the admin page.
	 */
	public function init(): void {
		add_action( 'admin_menu', [ $this, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_styles' ] );
		add_action( 'admin_init', [ $this, 'handle_export' ] );
	}

	/**
	 * Register the admin menu page.
	 */
	public function register_menu(): void {
		add_management_page(
			'Regiobalans Statistieken',
			'Regiobalans',
			self::REQUIRED_CAPABILITY,
			'zw-regiobalans-stats',
			[ $this, 'render_page' ]
		);
	}

	/**
	 * Enqueue admin page styles.
	 *
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_styles( string $hook ): void {
		// Load styles only on the stats page.
		if ( 'tools_page_zw-regiobalans-stats' !== $hook ) {
			return;
		}

		$css_file = $this->plugin->get_asset_url( 'assets/css/admin.css' );
		$version  = $this->plugin->get_asset_version( 'assets/css/admin.css' );

		wp_enqueue_style( 'zw-regiobalans-admin', $css_file, [], $version );
	}

	/**
	 * Check if current user can access admin features.
	 *
	 * @return bool True if user has required capability.
	 */
	public function can_access(): bool {
		return current_user_can( self::REQUIRED_CAPABILITY );
	}

	/**
	 * Get filter parameters from GET request.
	 *
	 * @return array{year: int, month: int|null} Filter parameters.
	 */
	private function get_filter_params(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only year filter
		$year = isset( $_GET['year'] ) ? intval( $_GET['year'] ) : (int) wp_date( 'Y' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only month filter
		$month = isset( $_GET['month'] ) && '' !== $_GET['month'] ? intval( $_GET['month'] ) : null;

		return [
			'year'  => $year,
			'month' => $month,
		];
	}

	/**
	 * Get processed statistics with filters applied.
	 *
	 * @return array{
	 *     year: int,
	 *     month: int|null,
	 *     stats: array<int, array{term: \WP_Term, count: int, children: array<int, array{term: \WP_Term, count: int}>}>,
	 *     total_posts: int
	 * } Processed stats data.
	 */
	private function get_processed_stats(): array {
		$filters     = $this->get_filter_params();
		$stats       = $this->stats_data->get_stats( $filters['year'], $filters['month'] );
		$total_posts = $this->stats_data->calculate_total( $stats );
		$stats       = $this->stats_data->sort_by_count( $stats );

		return [
			'year'        => $filters['year'],
			'month'       => $filters['month'],
			'stats'       => $stats,
			'total_posts' => $total_posts,
		];
	}

	/**
	 * Handle CSV export request.
	 */
	public function handle_export(): void {
		if ( ! isset( $_GET['page'] ) || 'zw-regiobalans-stats' !== $_GET['page'] ) {
			return;
		}

		if ( ! isset( $_GET['export'] ) || 'csv' !== $_GET['export'] ) {
			return;
		}

		if ( ! $this->can_access() ) {
			return;
		}

		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'zw_regiobalans_export' ) ) {
			wp_die( esc_html__( 'De beveiligingscontrole is mislukt. Ga terug en probeer het opnieuw.', 'zw-regiobalans' ) );
		}

		try {
			$data = $this->get_processed_stats();
		} catch ( \RuntimeException ) {
			wp_die( esc_html( Stats_Data::failure_message() ) );
		}
		$this->csv_exporter->export( $data['stats'], $data['total_posts'], $data['year'], $data['month'] );
	}

	/**
	 * Render the admin page.
	 */
	public function render_page(): void {
		if ( ! $this->can_access() ) {
			return;
		}

		try {
			$data = $this->get_processed_stats();
		} catch ( \RuntimeException ) {
			wp_admin_notice( esc_html( Stats_Data::failure_message() ), [ 'type' => 'error' ] );
			return;
		}

		$stats         = $data['stats'];
		$total_posts   = $data['total_posts'];
		$current_year  = $data['year'];
		$current_month = $data['month'];

		if ( $current_month ) {
			$period_label = date_i18n( 'F Y', mktime( 0, 0, 0, $current_month, 1, $current_year ) );
		} else {
			$period_label = (string) $current_year;
		}

		?>
		<div class="wrap zw-regiobalans-stats">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php $this->render_filters( $current_year, $current_month ); ?>

			<?php $this->render_summary( $total_posts, count( $stats ), $period_label ); ?>

			<?php $this->render_top_chart( $stats, $total_posts ); ?>

			<?php $this->render_full_table( $stats, $total_posts ); ?>
		</div>
		<?php
	}

	/**
	 * Render the year/month filters.
	 *
	 * @param int      $current_year  Current selected year.
	 * @param int|null $current_month Current selected month.
	 */
	private function render_filters( int $current_year, ?int $current_month ): void {
		$export_url = wp_nonce_url(
			admin_url( 'admin.php?page=zw-regiobalans-stats&export=csv&year=' . $current_year . ( $current_month ? '&month=' . $current_month : '' ) ),
			'zw_regiobalans_export'
		);
		?>
		<form method="get">
			<input type="hidden" name="page" value="zw-regiobalans-stats">

			<div class="tablenav top">
				<div class="alignleft actions">
					<label for="filter-by-year" class="screen-reader-text">Filter op jaar</label>
					<select name="year" id="filter-by-year">
						<?php for ( $y = (int) wp_date( 'Y' ); $y >= 2020; $y-- ) : ?>
							<option value="<?php echo esc_attr( $y ); ?>" <?php selected( $current_year, $y ); ?>>
								<?php echo esc_html( $y ); ?>
							</option>
						<?php endfor; ?>
					</select>

					<label for="filter-by-month" class="screen-reader-text">Filter op maand</label>
					<select name="month" id="filter-by-month">
						<option value="">Alle maanden</option>
						<?php
						$months = [
							1  => 'Januari',
							2  => 'Februari',
							3  => 'Maart',
							4  => 'April',
							5  => 'Mei',
							6  => 'Juni',
							7  => 'Juli',
							8  => 'Augustus',
							9  => 'September',
							10 => 'Oktober',
							11 => 'November',
							12 => 'December',
						];
						foreach ( $months as $num => $name ) :
							?>
							<option value="<?php echo esc_attr( $num ); ?>" <?php selected( $current_month, $num ); ?>>
								<?php echo esc_html( $name ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<input type="submit" name="filter_action" id="post-query-submit" class="button" value="Filter">
				</div>

				<div class="alignleft actions">
					<a href="<?php echo esc_url( $export_url ); ?>" class="button">
						<span class="dashicons dashicons-download" style="vertical-align: middle;"></span> Export naar CSV
					</a>
				</div>

				<br class="clear">
			</div>
		</form>
		<?php
	}

	/**
	 * Render summary statistics.
	 *
	 * @param int    $total_posts  Total number of posts.
	 * @param int    $region_count Number of regions.
	 * @param string $period_label Period description.
	 */
	private function render_summary( int $total_posts, int $region_count, string $period_label ): void {
		?>
		<div id="dashboard-widgets-wrap">
			<div id="dashboard-widgets" class="metabox-holder">
				<div id="postbox-container-1" class="postbox-container">
					<div id="normal-sortables" class="meta-box-sortables ui-sortable">
						<div id="dashboard_right_now" class="postbox">
							<div class="postbox-header">
								<h2 class="hndle">In één oogopslag</h2>
							</div>
							<div class="inside">
								<div class="main">
									<ul>
										<li class="post-count">
											<a href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
												<?php
												// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core SVG, as in At a Glance.
												echo wp_get_icon( 'core-admin/pin', [ 'size' => 20 ] );
												?>
												<?php echo esc_html( $this->stats_data->format_number( $total_posts ) ); ?> Berichten
											</a>
										</li>
										<li class="page-count">
											<a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=regio' ) ); ?>">
												<?php
												// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core SVG, as in At a Glance.
												echo wp_get_icon( 'core-admin/page', [ 'size' => 20 ] );
												?>
												<?php echo esc_html( $region_count ); ?> Hoofdregio's
											</a>
										</li>
									</ul>
									<p class="zw-period-info">
										<span class="dashicons dashicons-calendar-alt" style="vertical-align: middle;"></span>
										<?php echo esc_html( $period_label ); ?>
									</p>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render top 10 chart.
	 *
	 * @param array<int, array{term: \WP_Term, count: int, children: array<int, array{term: \WP_Term, count: int}>}> $stats Statistics array.
	 * @param int                                                                                                    $total_posts Total posts.
	 */
	private function render_top_chart( array $stats, int $total_posts ): void {
		$top_10    = array_slice( $stats, 0, 10, true );
		$chart_max = ! empty( $top_10 ) ? reset( $top_10 )['count'] : 1;

		if ( empty( $top_10 ) ) {
			return;
		}
		?>
		<div class="postbox">
			<div class="postbox-header">
				<h2 class="hndle">Top 10 regio's</h2>
			</div>
			<div class="inside">
				<ul class="zw-region-list">
					<?php foreach ( $top_10 as $region ) : ?>
						<?php if ( $region['count'] > 0 ) : ?>
							<?php $this->render_region_list_item( $region, $total_posts, $chart_max ); ?>
						<?php endif; ?>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a region list item for top regions.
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
				<?php echo esc_html( $this->stats_data->format_number( $region['count'] ) ); ?> berichten
				(<?php echo esc_html( $this->stats_data->format_percentage( $region['count'], $total_posts, false ) ); ?>%)
			</span>
			<div class="zw-progress-bar">
				<div class="zw-progress-fill" style="width: <?php echo esc_attr( $percentage ); ?>%"></div>
			</div>
		</li>
		<?php
	}

	/**
	 * Render full hierarchical table.
	 *
	 * @param array<int, array{term: \WP_Term, count: int, children: array<int, array{term: \WP_Term, count: int}>}> $stats Statistics array.
	 * @param int                                                                                                    $total_posts Total posts.
	 */
	private function render_full_table( array $stats, int $total_posts ): void {
		?>
		<div class="postbox">
			<div class="postbox-header">
				<h2 class="hndle">Alle regio's (met subregio's)</h2>
			</div>
			<div class="inside">
				<table class="widefat fixed striped">
					<thead>
						<tr>
							<th>Regio</th>
							<th class="column-posts" style="width: 15%; text-align: right;">Aantal berichten</th>
							<th class="column-percentage" style="width: 15%; text-align: right;">Percentage</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $stats as $region ) : ?>
							<?php if ( $region['count'] > 0 ) : ?>
								<tr style="background-color: #f6f7f7;">
									<td>
										<strong><?php echo esc_html( $region['term']->name ); ?></strong>
									</td>
									<td style="text-align: right;">
										<strong><?php echo esc_html( $this->stats_data->format_number( $region['count'] ) ); ?></strong>
									</td>
									<td style="text-align: right;">
										<strong style="color: #2271b1;">
											<?php echo esc_html( $this->stats_data->format_percentage( $region['count'], $total_posts ) ); ?>
										</strong>
									</td>
								</tr>

								<?php if ( ! empty( $region['children'] ) ) : ?>
									<?php
									$sorted_children = $this->stats_data->sort_children_by_count( $region['children'] );
									?>
									<?php foreach ( $sorted_children as $child ) : ?>
										<?php if ( $child['count'] > 0 ) : ?>
											<tr>
												<td style="padding-left: 30px; color: #646970;">
													↳ <?php echo esc_html( $child['term']->name ); ?>
												</td>
												<td style="text-align: right;">
													<?php echo esc_html( $this->stats_data->format_number( $child['count'] ) ); ?>
												</td>
												<td style="text-align: right;">
													<?php echo esc_html( $this->stats_data->format_percentage( $child['count'], $total_posts ) ); ?>
												</td>
											</tr>
										<?php endif; ?>
									<?php endforeach; ?>
								<?php endif; ?>
							<?php endif; ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}
}
