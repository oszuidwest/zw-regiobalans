<?php
/**
 * Rows of the CSV export.
 *
 * @package ZW\Regiobalans
 */

declare(strict_types=1);

namespace ZW\Regiobalans\Tests\Integration;

use ZW\Regiobalans\Csv_Exporter;

final class CsvExporterTest extends \WP_UnitTestCase {

	public function test_names_cannot_start_a_formula(): void {
		// The public export() sends headers and exits.
		$put_row = new \ReflectionMethod( Csv_Exporter::class, 'put_row' );
		$output  = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		$row = get_echo( [ $put_row, 'invoke' ], [ new Csv_Exporter(), $output, [ '=1', '+1', '-1', '@SOM(1+1)', 'Etten-Leur' ] ] );

		$this->assertSame( "'=1;'+1;'-1;'@SOM(1+1);Etten-Leur\n", $row );
	}
}
