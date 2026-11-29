<?php
/**
 * Stats Data Layer class file.
 *
 * @package ZW\Regiobalans
 */

declare(strict_types=1);

namespace ZW\Regiobalans;

defined( 'ABSPATH' ) || exit;

/**
 * Stats Data Layer
 *
 * Handles all data retrieval and statistics calculations.
 *
 * @package ZW-Regiobalans
 */
class Stats_Data {

	/**
	 * Constructor with promoted properties.
	 *
	 * @param string $taxonomy  The taxonomy name for regions.
	 * @param string $post_type The post type to count.
	 */
	public function __construct(
		private readonly string $taxonomy = 'regio',
		private readonly string $post_type = 'post'
	) {
	}

	/**
	 * Get statistics for a given year and optional month.
	 *
	 * Returns hierarchical data structure with hoofdregio's and their subregio's.
	 *
	 * @param int      $year  The year to filter by.
	 * @param int|null $month The month to filter by (null for entire year).
	 * @return array<int, array{term: \WP_Term, count: int, children: array<int, array{term: \WP_Term, count: int}>}> Hierarchical array of region statistics.
	 * @throws \RuntimeException If taxonomy terms cannot be retrieved.
	 */
	public function get_stats( int $year, ?int $month = null ): array {
		// Get all terms in the taxonomy.
		$terms = get_terms(
			[
				'taxonomy'   => $this->taxonomy,
				'hide_empty' => false,
			]
		);

		if ( is_wp_error( $terms ) ) {
			$this->fail( sprintf( 'Failed to retrieve terms for taxonomy "%s": %s', $this->taxonomy, $terms->get_error_message() ) );
		}

		// Get all post counts in ONE query.
		$counts = $this->get_all_term_counts( $year, $month );

		// Hoofdregio's first, so every subregio finds its hoofdregio whatever the order of the terms.
		$hierarchy = [];
		foreach ( $terms as $term ) {
			if ( 0 === $term->parent ) {
				$hierarchy[ $term->term_id ] = [
					'term'     => $term,
					'count'    => $counts[ $term->term_id ] ?? 0,
					'children' => [],
				];
			}
		}

		foreach ( $terms as $term ) {
			if ( isset( $hierarchy[ $term->parent ] ) ) {
				$count                                    = $counts[ $term->term_id ] ?? 0;
				$hierarchy[ $term->parent ]['count']     += $count;
				$hierarchy[ $term->parent ]['children'][] = [
					'term'  => $term,
					'count' => $count,
				];
			}
		}

		return $hierarchy;
	}

	/**
	 * Get post counts for ALL terms in ONE query (efficient batch counting).
	 *
	 * This method replaces the N+1 query problem of calling count_posts_for_term()
	 * for each term individually. Instead, it uses a single SQL query to count
	 * posts for all terms at once, significantly improving performance.
	 *
	 * @param int      $year  The year to filter by.
	 * @param int|null $month The month to filter by (null for entire year).
	 * @return array<int, int> Associative array of term_id => count.
	 * @throws \RuntimeException If the database query fails.
	 */
	private function get_all_term_counts( int $year, ?int $month = null ): array {
		global $wpdb;

		// Build date conditions for WHERE clause.
		$date_conditions = $wpdb->prepare( 'YEAR(p.post_date) = %d', $year );

		if ( null !== $month ) {
			$date_conditions .= $wpdb->prepare( ' AND MONTH(p.post_date) = %d', $month );
		}

		// Single query to count posts per term (grouped).
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$query = $wpdb->prepare(
			"SELECT tt.term_id, COUNT(DISTINCT p.ID) as post_count
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
            INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
            WHERE p.post_type = %s
                AND p.post_status = 'publish'
                AND tt.taxonomy = %s
                AND {$date_conditions}
            GROUP BY tt.term_id",
			$this->post_type,
			$this->taxonomy
		);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$results = $wpdb->get_results( $query, ARRAY_A );

		// A failed query can return an empty array, which would look like a month without posts.
		if ( null === $results || '' !== $wpdb->last_error ) {
			$this->fail( sprintf( 'Failed to retrieve term counts: %s', $wpdb->last_error ) );
		}

		// Convert to term_id => count array.
		$counts = [];
		foreach ( $results as $row ) {
			$counts[ (int) $row['term_id'] ] = (int) $row['post_count'];
		}

		return $counts;
	}

	/**
	 * Logs why the statistics could not be loaded and stops.
	 *
	 * The details can contain SQL, so they go to the log and not on screen.
	 *
	 * @param string $detail What went wrong.
	 * @throws \RuntimeException Always.
	 */
	private function fail( string $detail ): never {
		error_log( 'zw-regiobalans: ' . $detail ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Also in the server log.
		throw new \RuntimeException( $detail ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Never printed.
	}

	/**
	 * The message users see when the statistics could not be loaded.
	 */
	public static function failure_message(): string {
		return __( 'De regiocijfers konden niet worden geladen. De oorzaak staat in het PHP-foutlog.', 'zw-regiobalans' );
	}

	/**
	 * Calculate total posts from stats array.
	 *
	 * @param array<int, array{term: \WP_Term, count: int, children: array<int, array{term: \WP_Term, count: int}>}> $stats The stats array from get_stats().
	 * @return int Total number of posts.
	 */
	public function calculate_total( array $stats ): int {
		$total = 0;
		foreach ( $stats as $region ) {
			$total += $region['count'];
		}
		return $total;
	}

	/**
	 * Comparison function for sorting by count (descending).
	 *
	 * @param array{term: \WP_Term, count: int, children?: array<int, array{term: \WP_Term, count: int}>} $a First item with 'count' key.
	 * @param array{term: \WP_Term, count: int, children?: array<int, array{term: \WP_Term, count: int}>} $b Second item with 'count' key.
	 * @return int Comparison result.
	 */
	private function compare_by_count_desc( array $a, array $b ): int {
		return $b['count'] - $a['count'];
	}

	/**
	 * Sort stats by count (descending).
	 *
	 * Preserves array keys (associative array sort).
	 *
	 * @param array<int, array{term: \WP_Term, count: int, children: array<int, array{term: \WP_Term, count: int}>}> $stats The stats array to sort.
	 * @return array<int, array{term: \WP_Term, count: int, children: array<int, array{term: \WP_Term, count: int}>}> Sorted stats array.
	 */
	public function sort_by_count( array $stats ): array {
		uasort( $stats, [ $this, 'compare_by_count_desc' ] );
		return $stats;
	}

	/**
	 * Sort children array by count (descending).
	 *
	 * Does not preserve keys (indexed array sort).
	 *
	 * @param array<int, array{term: \WP_Term, count: int}> $children The children array to sort.
	 * @return array<int, array{term: \WP_Term, count: int}> Sorted children array.
	 */
	public function sort_children_by_count( array $children ): array {
		usort( $children, [ $this, 'compare_by_count_desc' ] );
		return $children;
	}

	/**
	 * Get top N regions from stats.
	 *
	 * @param array<int, array{term: \WP_Term, count: int, children: array<int, array{term: \WP_Term, count: int}>}> $stats The stats array.
	 * @param int                                                                                                    $limit Number of regions to return.
	 * @return array<int, array{term: \WP_Term, count: int, children: array<int, array{term: \WP_Term, count: int}>}> Top N regions.
	 */
	public function get_top_regions( array $stats, int $limit = 5 ): array {
		$sorted = $this->sort_by_count( $stats );
		return array_slice( $sorted, 0, $limit, true );
	}

	/**
	 * Format a number with Dutch locale formatting.
	 *
	 * Uses comma as decimal separator and dot as thousands separator.
	 *
	 * @param int $number The number to format.
	 * @return string Formatted number string.
	 */
	public function format_number( int $number ): string {
		return number_format( $number, 0, ',', '.' );
	}

	/**
	 * Calculate and format percentage.
	 *
	 * @param int  $count         The count to calculate percentage for.
	 * @param int  $total_posts   The total posts.
	 * @param bool $include_symbol Whether to include % symbol.
	 * @return string Formatted percentage string.
	 */
	public static function format_percentage( int $count, int $total_posts, bool $include_symbol = true ): string {
		if ( $total_posts > 0 ) {
			$formatted = number_format( ( $count / $total_posts ) * 100, 1, ',', '.' );
			return $include_symbol ? $formatted . '%' : $formatted;
		}
		return $include_symbol ? '0%' : '0';
	}
}
