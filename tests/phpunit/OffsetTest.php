<?php
/**
 * Tests for the print offsets.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Layouts\Table;
use Performant\ProductLabels\Print\Page;
use WP_UnitTestCase;

/**
 * Offsets move the grid, are clamped to ±10 mm and print with dots.
 */
class OffsetTest extends WP_UnitTestCase {

	public function test_offsets_move_the_first_cell(): void {
		update_option( 'perflabels_offsets', array( 'a4-3x8' => array( 1.5, -0.5 ) ) );
		$layout = Table::get( 'a4-3x8' );
		$offset = Page::offsets( 'a4-3x8' );
		$css    = Page::css( $layout, $offset[0], $offset[1] );
		$this->assertStringContainsString( sprintf( '.perflabels-cell.c0{left:%.2Fmm;top:%.2Fmm;', $layout['margin_left'] + 1.5, $layout['margin_top'] - 0.5 ), $css );
	}

	public function test_offsets_are_clamped_and_default_to_zero(): void {
		update_option( 'perflabels_offsets', array( 'a4-3x8' => array( 12, -11 ) ) );
		$this->assertSame( array( 10.0, -10.0 ), Page::offsets( 'a4-3x8' ) );
		$this->assertSame( array( 0.0, 0.0 ), Page::offsets( 'a4-2x7' ) );
	}

	public function test_css_uses_dots_under_a_comma_locale(): void {
		$layout = Table::get( 'a4-3x8' );
		$old    = setlocale( LC_NUMERIC, 0 );
		setlocale( LC_NUMERIC, 'de_DE.UTF-8', 'de_DE', 'de' );
		$css = Page::css( $layout, 1.5, 0.0 );
		setlocale( LC_NUMERIC, $old );
		$this->assertDoesNotMatchRegularExpression( '/\d,\d+mm/', $css );
		$this->assertStringContainsString( '11.25mm', $css );
	}
}
