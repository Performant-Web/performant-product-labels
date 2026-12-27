<?php
/**
 * Unit tests for Barcode\Svg: bar widths in, one inline SVG out.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Barcode\Code39;
use Performant\ProductLabels\Barcode\Svg;
use Performant\ProductLabels\Barcode\Upca;
use PHPUnit\Framework\TestCase;

/**
 * Covers Barcode\Svg::render().
 */
class SvgTest extends TestCase {

	/** Element widths in modules: bars at indexes 0, 2, 4; spaces at 1, 3, 5. */
	private const WIDTHS = array( 2, 1, 1, 2, 3, 2 );

	/**
	 * The rectangles as x, y, width, height integers, in document order.
	 *
	 * @param string $svg Markup from Svg::render().
	 * @return list<array{int,int,int,int}>
	 */
	private function rects( string $svg ): array {
		preg_match_all( '/<rect x="(\d+)" y="(\d+)" width="(\d+)" height="(\d+)"\/>/', $svg, $matches, PREG_SET_ORDER );
		return array_map(
			static fn( array $m ): array => array( (int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4] ),
			$matches
		);
	}

	public function test_viewbox_width_includes_both_quiet_zones() {
		$svg = Svg::render( self::WIDTHS, 10, 10 );
		$this->assertStringContainsString( 'viewBox="0 0 31 60"', $svg );
	}

	public function test_one_rect_per_bar_at_the_expected_positions() {
		$rects = $this->rects( Svg::render( self::WIDTHS, 10, 10 ) );
		$this->assertSame(
			array(
				array( 10, 0, 2, 60 ),
				array( 13, 0, 1, 60 ),
				array( 16, 0, 3, 60 ),
			),
			$rects
		);
	}

	public function test_nothing_is_drawn_inside_the_quiet_zones() {
		$svg = Svg::render( self::WIDTHS, 10, 10 );
		foreach ( $this->rects( $svg ) as $rect ) {
			$this->assertGreaterThanOrEqual( 10, $rect[0] );
			$this->assertLessThanOrEqual( 21, $rect[0] + $rect[2] );
		}
	}

	public function test_output_has_no_external_or_text_content() {
		$svg = Svg::render( self::WIDTHS, 10, 10 );
		foreach ( array( '<text', '<style', '<script', '<image', '<use', 'href', 'xlink', 'url(' ) as $forbidden ) {
			$this->assertStringNotContainsString( $forbidden, $svg );
		}
	}

	public function test_code_39_svg_has_the_ten_module_quiet_zone_on_both_sides() {
		$widths = Code39::encode( 'ABC-123' );
		$svg    = Svg::render( $widths, Code39::QUIET_ZONE, Code39::QUIET_ZONE );
		$total  = array_sum( $widths ) + 20;
		$this->assertStringContainsString( 'viewBox="0 0 ' . $total . ' 60"', $svg );
		$rects = $this->rects( $svg );
		$this->assertSame( 10, $rects[0][0] );
		$last = end( $rects );
		$this->assertSame( $total - 10, $last[0] + $last[2] );
		foreach ( array( '<text', '<style', '<script', '<image', '<use', 'href', 'xlink', 'url(' ) as $forbidden ) {
			$this->assertStringNotContainsString( $forbidden, $svg );
		}
	}

	public function test_upca_svg_has_the_nine_module_quiet_zone_on_both_sides() {
		$widths = Upca::encode( '036000291452' );
		$svg    = Svg::render( $widths, Upca::QUIET_LEFT, Upca::QUIET_RIGHT );
		$total  = 95 + 18;
		$this->assertStringContainsString( 'viewBox="0 0 ' . $total . ' 60"', $svg );
		$rects = $this->rects( $svg );
		$this->assertSame( 9, $rects[0][0] );
		$last = end( $rects );
		$this->assertSame( $total - 9, $last[0] + $last[2] );
		foreach ( array( '<text', '<style', '<script', '<image', '<use', 'href', 'xlink', 'url(' ) as $forbidden ) {
			$this->assertStringNotContainsString( $forbidden, $svg );
		}
	}

	public function test_output_is_well_formed_xml() {
		$svg = Svg::render( self::WIDTHS, 10, 10 );

		$previous = libxml_use_internal_errors( true );
		$doc      = new \DOMDocument();
		$loaded   = $doc->loadXML( $svg );

		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$this->assertTrue( $loaded );
	}

	/**
	 * Input the encoders can't produce, or a negative quiet zone, gives an empty string.
	 *
	 * @dataProvider invalid_provider
	 * @param array<int, mixed> $widths     Element widths.
	 * @param int               $quiet_left Quiet zone on the left.
	 */
	public function test_invalid_input_renders_nothing( array $widths, int $quiet_left ) {
		$this->assertSame( '', Svg::render( $widths, $quiet_left, 10 ) );
	}

	/**
	 * Inputs that must render as nothing.
	 *
	 * @return array<string, array{array<int, mixed>, int}>
	 */
	public static function invalid_provider(): array {
		return array(
			'empty list'     => array( array(), 10 ),
			'zero width'     => array( array( 2, 0, 1 ), 10 ),
			'non-integer'    => array( array( 2, 'a' ), 10 ),
			'negative quiet' => array( array( 2, 1 ), -1 ),
		);
	}
}
