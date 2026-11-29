<?php
/**
 * Counting published posts per region.
 *
 * @package ZW\Regiobalans
 */

declare(strict_types=1);

namespace ZW\Regiobalans\Tests\Integration;

use ZW\Regiobalans\Stats_Data;

final class StatsDataTest extends \WP_UnitTestCase {

	/**
	 * Creates a published post in the given regions on the given date.
	 *
	 * @param int[]  $regions Term IDs.
	 * @param string $date    Post date in site time.
	 * @param array<string, mixed> $args Extra post fields.
	 */
	private function post_in( array $regions, string $date = '2026-10-15 12:00:00', array $args = [] ): int {
		$post_id = self::factory()->post->create( array_merge( [ 'post_date' => $date ], $args ) );
		wp_set_object_terms( $post_id, $regions, 'regio' );
		return $post_id;
	}

	private function region( string $name, int $parent_id = 0 ): int {
		return self::factory()->term->create(
			[
				'taxonomy' => 'regio',
				'name'     => $name,
				'parent'   => $parent_id,
			]
		);
	}

	public function test_hoofdregio_total_includes_every_subregio(): void {
		// Subregio names sort before and after their hoofdregio.
		$zundert   = $this->region( 'Zundert' );
		$achtmaal  = $this->region( 'Achtmaal', $zundert );
		$zundert_2 = $this->region( 'Zundert-Kern', $zundert );

		$this->post_in( [ $zundert ] );
		$this->post_in( [ $achtmaal ] );
		$this->post_in( [ $achtmaal ] );
		$this->post_in( [ $zundert_2 ] );

		$stats    = ( new Stats_Data() )->get_stats( 2026, 10 );
		$children = [];
		foreach ( $stats[ $zundert ]['children'] as $child ) {
			$children[ $child['term']->name ] = $child['count'];
		}

		$this->assertSame( 4, $stats[ $zundert ]['count'] );
		$this->assertSame(
			[
				'Achtmaal'     => 2,
				'Zundert-Kern' => 1,
			],
			$children
		);
	}

	public function test_counts_only_published_posts_in_the_period(): void {
		$region = $this->region( 'Rucphen' );

		$this->post_in( [ $region ] );
		$this->post_in( [ $region ], '2026-10-01 00:00:00' );
		$this->post_in( [ $region ], '2026-10-31 23:59:59' );
		$this->post_in( [ $region ], '2026-09-30 23:59:59' );
		$this->post_in( [ $region ], '2026-11-01 00:00:00' );
		$this->post_in( [ $region ], '2026-10-15 12:00:00', [ 'post_status' => 'draft' ] );
		$this->post_in( [ $region ], '2026-10-15 12:00:00', [ 'post_type' => 'page' ] );

		$data = new Stats_Data();

		$this->assertSame( 3, $data->get_stats( 2026, 10 )[ $region ]['count'] );
		$this->assertSame( 5, $data->get_stats( 2026 )[ $region ]['count'] );
	}

	public function test_lists_regions_without_posts(): void {
		$empty = $this->region( 'Moerdijk' );

		$this->assertSame( 0, ( new Stats_Data() )->get_stats( 2026, 10 )[ $empty ]['count'] );
	}

	public function test_failed_count_query_throws_instead_of_counting_zero(): void {
		global $wpdb;

		$this->region( 'Bergen op Zoom' );
		$break    = static fn ( string $query ): string => str_contains( $query, 'post_count' ) ? 'SELECT post_count FROM no_such_table' : $query;
		add_filter( 'query', $break );
		$suppress = $wpdb->suppress_errors( true );
		$this->expectException( \RuntimeException::class );

		try {
			( new Stats_Data() )->get_stats( 2026, 10 );
		} finally {
			$wpdb->suppress_errors( $suppress );
		}
	}
}
