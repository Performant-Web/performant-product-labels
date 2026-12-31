<?php
/**
 * Custom sheet sizes: storage, validation, ids and limits.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Layouts\Custom;
use WP_UnitTestCase;

/**
 * Covers Layouts\Custom.
 */
class CustomLayoutsTest extends WP_UnitTestCase {

	/**
	 * Valid form input.
	 *
	 * @param array<string, mixed> $over Fields to change.
	 * @return array<string, mixed>
	 */
	private function input( array $over = array() ): array {
		return array_merge(
			array(
				'label'       => 'My sheet',
				'page_w'      => '210',
				'page_h'      => '297',
				'cols'        => '2',
				'rows'        => '4',
				'cell_w'      => '90,5',
				'cell_h'      => '60',
				'margin_top'  => '10',
				'margin_left' => '10',
				'gap_x'       => '2',
				'gap_y'       => '2',
			),
			$over
		);
	}

	private function stored(): mixed {
		wp_cache_flush();
		return get_option( Custom::OPTION, false );
	}

	public function test_ids_replace_and_delete(): void {
		$this->assertSame( 'custom-1', Custom::save( $this->input() )['id'] );
		$this->assertSame( 'custom-2', Custom::save( $this->input() )['id'] );

		$res = Custom::save( $this->input( array( 'label' => 'Renamed' ) ), 'custom-1' );
		$this->assertTrue( $res['ok'] );
		$this->assertSame( array( 'custom-1', 'custom-2' ), wp_list_pluck( Custom::rows(), 'id' ) );
		$this->assertSame( 'Renamed', Custom::rows()[0]['label'] );
		$this->assertSame( 90.5, Custom::rows()[0]['cell_w'] );

		$this->assertTrue( Custom::delete( 'custom-1' ) );
		$this->assertSame( 'custom-3', Custom::save( $this->input() )['id'] );
	}

	public function test_invalid_input_stores_nothing(): void {
		$bad = array(
			array( 'cols' => '7' ),
			array( 'cols' => '0' ),
			array( 'rows' => '51' ),
			array( 'label' => str_repeat( 'a', 61 ) ),
			array(
				'page_w' => '5',
				'page_h' => '5',
			),
		);
		foreach ( $bad as $over ) {
			$res = Custom::save( $this->input( $over ) );
			$this->assertFalse( $res['ok'] );
			$this->assertSame( 'invalid', $res['error'] );
		}
		$this->assertFalse( $this->stored() );
	}

	public function test_twenty_first_row_is_full(): void {
		for ( $i = 0; $i < 20; $i++ ) {
			$this->assertTrue( Custom::save( $this->input() )['ok'] );
		}
		$this->assertSame( 'full', Custom::save( $this->input() )['error'] );
		$this->assertCount( 20, Custom::rows() );
	}

	public function test_built_in_and_unknown_ids_are_unknown(): void {
		$this->assertSame( 'unknown', Custom::save( $this->input(), 'a4-3x8' )['error'] );
		$this->assertSame( 'unknown', Custom::save( $this->input(), 'custom-9' )['error'] );
		$this->assertFalse( Custom::delete( 'a4-3x8' ) );
	}

	public function test_a_broken_stored_row_is_skipped(): void {
		Custom::save( $this->input() );
		Custom::save( $this->input() );
		$rows              = get_option( Custom::OPTION );
		$rows[0]['cols']   = 99;
		$rows[0]['cell_w'] = 500.0;
		update_option( Custom::OPTION, $rows, false );
		$this->assertSame( array( 'custom-2' ), wp_list_pluck( Custom::rows(), 'id' ) );
	}

	public function test_option_is_not_autoloaded_and_removed_by_last_delete(): void {
		global $wpdb;
		Custom::save(
			$this->input(
				array(
					'cols'   => '1',
					'rows'   => '1',
					'cell_w' => '100',
					'cell_h' => '100',
				)
			)
		);
		$this->assertTrue( Custom::rows()[0]['roll'] );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Custom::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( 'off', $autoload ); // WordPress 6.6+ stores autoload=false as 'off'; the plugin requires 6.8.

		Custom::delete( 'custom-1' );
		$this->assertFalse( $this->stored() );
	}
}
