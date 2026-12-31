<?php
/**
 * GS1-128 (01) encoder. Known values: ISO/IEC 15417 (Code 128, 2007 edition) symbol table and the
 * GS1 General Specifications (GS1-128, AI (01), GTIN formats and mod-10 check digit).
 *
 * How the expected widths were derived: each string is written symbol by symbol from the ISO/IEC 15417
 * Code 128 table (2007 edition), in order: Start C, FNC1, the eight set C pairs of "01" plus the padded
 * GTIN-14, the check symbol, Stop. The 11 symbols before Stop are 11 modules each and Stop is 13, so every
 * pattern must sum to 11 × 11 + 13 = 134; the known-value test asserts that as well.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Barcode\Gs1128;
use PHPUnit\Framework\TestCase;

/**
 * Covers Gs1128::encode(), problem() and text().
 */
class Gs1128Test extends TestCase {

	/**
	 * GTIN, padded GTIN-14 and the expected widths: Start C, FNC1, eight pairs, check symbol, Stop.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function known_provider(): array {
		return array(
			'GTIN-8'  => array( '96385074', '00000096385074', '2112324111312221222122222122222122221143111323112311311422113121132331112' ),
			'GTIN-12' => array( '123601057072', '00123601057072', '2112324111312221222122221122321123132221221312221124121224111323112331112' ),
			'GTIN-13' => array( '9506000134352', '09506000134352', '2112324111312221222212132311313141112122221221321123312133111311412331112' ),
			'GTIN-14' => array( '10614141000415', '10614141000415', '2112324111312221222213122214112313112313112122221213221132221221142331112' ),
		);
	}

	/**
	 * Known GTINs encode to the published widths.
	 *
	 * @dataProvider known_provider
	 * @param string $gtin   Input.
	 * @param string $padded Expected 14 digits.
	 * @param string $digits Expected widths as digits.
	 */
	public function test_known_gtins_encode_to_the_published_widths( string $gtin, string $padded, string $digits ) {
		unset( $padded );
		$expected = array_map( 'intval', str_split( $digits ) );
		$widths   = Gs1128::encode( $gtin );
		$this->assertSame( $expected, $widths );
		$this->assertSame( 134, array_sum( $widths ) );
	}

	/**
	 * The text is the AI and the padded digits.
	 *
	 * @dataProvider known_provider
	 * @param string $gtin   Input.
	 * @param string $padded Expected 14 digits.
	 */
	public function test_text_is_the_ai_and_the_padded_digits( string $gtin, string $padded ) {
		$this->assertSame( '(01) ' . $padded, Gs1128::text( $gtin ) );
	}

	/**
	 * Refused inputs and their reasons.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function refused_provider(): array {
		return array(
			'empty'      => array( '', 'empty' ),
			'characters' => array( '0950600013435A', 'characters' ),
			'7 digits'   => array( '1234567', 'length' ),
			'9 digits'   => array( '123456789', 'length' ),
			'10 digits'  => array( '1234567890', 'length' ),
			'11 digits'  => array( '12345678901', 'length' ),
			'15 digits'  => array( '123456789012345', 'length' ),
			'check'      => array( '9506000134353', 'check' ),
		);
	}

	/**
	 * Refused input has a reason and no bars.
	 *
	 * @dataProvider refused_provider
	 * @param string $gtin    Input.
	 * @param string $problem Expected reason.
	 */
	public function test_refused_input_has_a_reason_and_no_bars( string $gtin, string $problem ) {
		$this->assertSame( $problem, Gs1128::problem( $gtin ) );
		$this->assertNull( Gs1128::encode( $gtin ) );
		$this->assertSame( '', Gs1128::text( $gtin ) );
	}
}
