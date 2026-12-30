<?php
/**
 * Unit tests for the sheet-size table: built-in rows, the perflabels_layouts filter and the fit check.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Layouts\Table;
use WP_UnitTestCase;

/**
 * Covers Layouts\Table.
 */
class LayoutsTest extends WP_UnitTestCase {

	/** The eight built-in ids, in the order SPEC §9 lists them. */
	private const IDS = array( 'a4-3x8', 'a4-2x7', 'a4-4x11', 'letter-3x10', 'letter-2x5', 'roll-50x25', 'roll-40x30', 'roll-100x50' );

	public function tear_down() {
		remove_all_filters( 'perflabels_layouts' );
		parent::tear_down();
	}

	/**
	 * A valid extra row, copied and changed per test.
	 *
	 * @return array<string, mixed>
	 */
	private function extra_row(): array {
		return array(
			'id'          => 'test-2x2',
			'label'       => 'Test, 2 × 2',
			'page_w'      => 210.0,
			'page_h'      => 297.0,
			'cols'        => 2,
			'rows'        => 2,
			'cell_w'      => 50.0,
			'cell_h'      => 50.0,
			'margin_top'  => 10.0,
			'margin_left' => 10.0,
			'gap_x'       => 0.0,
			'gap_y'       => 0.0,
			'roll'        => false,
		);
	}

	public function test_all_returns_the_eight_built_in_ids_in_order(): void {
		$this->assertSame( self::IDS, array_keys( Table::all() ) );
	}

	public function test_every_built_in_grid_fits_its_page(): void {
		foreach ( Table::all() as $id => $row ) {
			$used_w = $row['margin_left'] + $row['cols'] * $row['cell_w'] + ( $row['cols'] - 1 ) * $row['gap_x'];
			$used_h = $row['margin_top'] + $row['rows'] * $row['cell_h'] + ( $row['rows'] - 1 ) * $row['gap_y'];
			$this->assertLessThanOrEqual( $row['page_w'] + 0.01, $used_w, "$id is wider than its page" );
			$this->assertLessThanOrEqual( $row['page_h'] + 0.01, $used_h, "$id is taller than its page" );
		}
	}

	public function test_the_new_roll_rows_are_one_label_per_page_and_fit(): void {
		foreach ( array(
			'roll-40x30'  => array( 40.0, 30.0 ),
			'roll-100x50' => array( 100.0, 50.0 ),
		) as $id => $size ) {
			$row = Table::get( $id );
			$this->assertTrue( $row['roll'], $id );
			$this->assertSame( 1, Table::cells_per_page( $row ), $id );
			$this->assertSame( $size, array( $row['page_w'], $row['page_h'] ), $id );
			$this->assertSame( $size, array( $row['cell_w'], $row['cell_h'] ), $id );
			$this->assertSame( 0.0, $row['margin_top'] + $row['margin_left'] + $row['gap_x'] + $row['gap_y'], $id );
		}
	}

	public function test_the_roll_row_is_one_label_per_page(): void {
		$roll = Table::get( 'roll-50x25' );
		$this->assertTrue( $roll['roll'] );
		$this->assertSame( 1, $roll['cols'] );
		$this->assertSame( 1, $roll['rows'] );
		$this->assertSame( 50.0, $roll['cell_w'] );
		$this->assertSame( 25.0, $roll['cell_h'] );
	}

	public function test_get_returns_null_for_an_unknown_id(): void {
		$this->assertNull( Table::get( 'nope' ) );
	}

	public function test_get_returns_the_row_for_a_known_id(): void {
		$this->assertSame( 'a4-3x8', Table::get( 'a4-3x8' )['id'] );
	}

	public function test_default_is_the_first_a4_row(): void {
		$this->assertSame( 'a4-3x8', Table::DEFAULT );
		$this->assertNotNull( Table::get( Table::DEFAULT ) );
	}

	public function test_cells_per_page_is_cols_times_rows_for_each_built_in_row(): void {
		$expected = array(
			'a4-3x8'      => 24,
			'a4-2x7'      => 14,
			'a4-4x11'     => 44,
			'letter-3x10' => 30,
			'letter-2x5'  => 10,
			'roll-50x25'  => 1,
		);
		foreach ( $expected as $id => $count ) {
			$this->assertSame( $count, Table::cells_per_page( Table::get( $id ) ), $id );
		}
	}

	public function test_a_filter_adding_a_valid_row_appends_it_after_the_six(): void {
		add_filter(
			'perflabels_layouts',
			function ( $rows ) {
				$rows[] = $this->extra_row();
				return $rows;
			}
		);
		$this->assertSame( array_merge( self::IDS, array( 'test-2x2' ) ), array_keys( Table::all() ) );
	}

	public function test_a_filter_row_with_zero_cols_is_dropped_and_the_others_remain(): void {
		add_filter(
			'perflabels_layouts',
			function ( $rows ) {
				$bad         = $this->extra_row();
				$bad['cols'] = 0;
				$rows[]      = $bad;
				return $rows;
			}
		);
		$this->assertSame( self::IDS, array_keys( Table::all() ) );
	}

	public function test_a_filter_row_with_a_missing_field_is_dropped(): void {
		add_filter(
			'perflabels_layouts',
			function ( $rows ) {
				$bad = $this->extra_row();
				unset( $bad['label'] );
				$rows[] = $bad;
				return $rows;
			}
		);
		$this->assertSame( self::IDS, array_keys( Table::all() ) );
	}

	public function test_a_filter_row_whose_grid_is_wider_than_its_page_is_dropped(): void {
		add_filter(
			'perflabels_layouts',
			function ( $rows ) {
				$bad           = $this->extra_row();
				$bad['cell_w'] = 120.0; // 2 × 120 mm does not fit 210 mm.
				$rows[]        = $bad;
				return $rows;
			}
		);
		$this->assertSame( self::IDS, array_keys( Table::all() ) );
	}

	public function test_a_filter_row_with_a_bad_type_is_dropped(): void {
		add_filter(
			'perflabels_layouts',
			function ( $rows ) {
				$bad         = $this->extra_row();
				$bad['roll'] = 'no';
				$rows[]      = $bad;
				return $rows;
			}
		);
		$this->assertSame( self::IDS, array_keys( Table::all() ) );
	}

	public function test_a_filter_returning_a_string_gives_the_six_built_in_rows(): void {
		add_filter(
			'perflabels_layouts',
			static function () {
				return 'not a table';
			}
		);
		$this->assertSame( self::IDS, array_keys( Table::all() ) );
	}

	public function test_a_filter_dropping_every_row_gives_the_built_in_rows(): void {
		add_filter(
			'perflabels_layouts',
			static function () {
				return array();
			}
		);
		$this->assertSame( self::IDS, array_keys( Table::all() ) );
	}

	public function test_a_filter_can_change_a_built_in_row_by_id(): void {
		add_filter(
			'perflabels_layouts',
			function ( $rows ) {
				foreach ( $rows as $i => $row ) {
					if ( 'a4-3x8' === $row['id'] ) {
						$rows[ $i ]['label'] = 'Changed';
					}
				}
				return $rows;
			}
		);
		$this->assertSame( 'Changed', Table::get( 'a4-3x8' )['label'] );
		$this->assertSame( self::IDS, array_keys( Table::all() ) );
	}

	public function test_custom_rows_follow_built_ins_and_the_filter_sees_them(): void {
		$input = array(
			'label'       => 'Mine',
			'page_w'      => '210',
			'page_h'      => '297',
			'cols'        => '2',
			'rows'        => '2',
			'cell_w'      => '50',
			'cell_h'      => '50',
			'margin_top'  => '0',
			'margin_left' => '0',
			'gap_x'       => '0',
			'gap_y'       => '0',
		);
		\Performant\ProductLabels\Layouts\Custom::save( $input );
		\Performant\ProductLabels\Layouts\Custom::save( $input );
		$this->assertSame( array_merge( self::IDS, array( 'custom-1', 'custom-2' ) ), array_keys( Table::all() ) );
		$this->assertSame( 4, Table::cells_per_page( Table::get( 'custom-1' ) ) );

		add_filter(
			'perflabels_layouts',
			static function ( $rows ) {
				foreach ( $rows as $i => $row ) {
					if ( 'custom-2' === $row['id'] ) {
						$rows[ $i ]['label'] = 'Changed';
					}
				}
				return $rows;
			}
		);
		$this->assertSame( 'Changed', Table::get( 'custom-2' )['label'] );
	}
}
