<?php
/**
 * CSV Exporter class file.
 *
 * @package ZW\Regiobalans
 */

declare(strict_types=1);

namespace ZW\Regiobalans;

defined( 'ABSPATH' ) || exit;

/**
 * CSV Exporter
 *
 * Handles CSV export functionality for region statistics.
 *
 * @package ZW\Regiobalans
 */
class Csv_Exporter {

	/**
	 * Export statistics to CSV.
	 *
	 * Generates a CSV file containing region statistics and triggers a download.
	 * The CSV includes a header row and data rows for each region with their
	 * post counts and percentages.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array{term: \WP_Term, count: int, children: array<int, array{term: \WP_Term, count: int}>}> $stats The statistics array containing region data with 'term', 'count', and optional 'children' keys.
	 * @param int                                                                                                    $total_posts Total number of posts for percentage calculations.
	 * @param int                                                                                                    $year        The year being exported (used in filename).
	 * @param int|null                                                                                               $month       Optional. The month being exported (null for full year).
	 *                                                                                                                            Used in filename. Default null.
	 *
	 * @return void This method triggers a file download and exits.
	 *
	 * @throws \RuntimeException If the output stream cannot be opened.
	 */
	public function export( array $stats, int $total_posts, int $year, ?int $month = null ): void {
		$filename = $this->generate_filename( $year, $month );

		// Set headers for CSV download.
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$output = fopen( 'php://output', 'w' );

		if ( false === $output ) {
			return;
		}

		// Add BOM for UTF-8 to ensure proper character encoding in Excel.
		fprintf( $output, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) );

		// Write header row.
		$this->put_row( $output, [ 'Regio', 'Type', 'Aantal berichten', 'Percentage' ] );

		// Write data rows.
		foreach ( $stats as $region ) {
			if ( $region['count'] > 0 ) {
				$name  = $region['term']->name;
				$share = Stats_Data::format_percentage( $region['count'], $total_posts );
				$this->put_row( $output, [ $name, 'Hoofdregio', $region['count'], $share ] );

				foreach ( $region['children'] as $child ) {
					if ( $child['count'] > 0 ) {
						$share = Stats_Data::format_percentage( $child['count'], $total_posts );
						$this->put_row( $output, [ $child['term']->name, 'Subregio van ' . $name, $child['count'], $share ] );
					}
				}
			}
		}

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $output );
		exit;
	}

	/**
	 * Generate filename for CSV export.
	 *
	 * @param int      $year  The year.
	 * @param int|null $month The month (null for full year).
	 *
	 * @return string The filename.
	 */
	private function generate_filename( int $year, ?int $month = null ): string {
		$filename = 'zw-regiobalans-' . $year;

		if ( null !== $month ) {
			$filename .= '-' . str_pad( (string) $month, 2, '0', STR_PAD_LEFT );
		}

		$filename .= '.csv';

		return $filename;
	}

	/**
	 * Write one row in the format Excel expects: semicolons, and no escape character (PHP 8.4 deprecates the default).
	 *
	 * @param resource                    $output File handle.
	 * @param array<int, string|int|null> $fields Row fields.
	 *
	 * @return void
	 */
	private function put_row( $output, array $fields ): void {
		fputcsv( $output, $fields, ';', '"', '' );
	}
}
