<?php
/**
 * Unit tests for the EAN-13 check digit and bar widths.
 *
 * Expected widths were taken from the GS1 General Specifications EAN-13 tables (L, G, R codes and the parity table).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Barcode\Ean13;
use PHPUnit\Framework\TestCase;

/**
 * Covers Barcode\Ean13.
 */
class Ean13Test extends TestCase {

	/**
	 * Element widths of GTIN 4006381333931 (first digit 4, parity LGLLGG), one digit per element.
	 */
	private const WIDTHS_4006381333931 = '11132111123111414113121122211111141114111411311214112221111';

	/**
	 * Element widths of GTIN 5901234123457 (first digit 5, parity LGGLLG), one digit per element.
	 */
	private const WIDTHS_5901234123457 = '11131121123122221221411231111111222121221411113212311312111';

	/**
	 * Turns a string of single-digit widths into the list Ean13::encode() returns.
	 *
	 * @param string $digits One digit per element.
	 * @return list<int>
	 */
	private static function widths( string $digits ): array {
		return array_map( 'intval', str_split( $digits ) );
	}

	public function test_known_gtins_encode_to_the_gs1_widths(): void {
		$this->assertSame( self::widths( self::WIDTHS_4006381333931 ), Ean13::encode( '4006381333931' ) );
		$this->assertSame( self::widths( self::WIDTHS_5901234123457 ), Ean13::encode( '5901234123457' ) );
	}

	public function test_encoded_widths_sum_to_95_modules_with_guards(): void {
		foreach ( array( '4006381333931', '5901234123457' ) as $digits ) {
			$widths = Ean13::encode( $digits );
			$this->assertIsArray( $widths );
			$this->assertSame( 95, array_sum( $widths ) );
			$this->assertSame( array( 1, 1, 1 ), array_slice( $widths, 0, 3 ) );
			$this->assertSame( array( 1, 1, 1 ), array_slice( $widths, -3 ) );
		}
	}

	public function test_problem_accepts_a_valid_gtin(): void {
		$this->assertSame( '', Ean13::problem( '4006381333931' ) );
	}

	public function test_wrong_check_digit_is_refused(): void {
		$this->assertSame( 'check-digit', Ean13::problem( '4006381333932' ) );
		$this->assertNull( Ean13::encode( '4006381333932' ) );
	}

	/**
	 * Inputs that are not thirteen plain digits.
	 *
	 * @return array<string, array{string}>
	 */
	public function refused_length_provider(): array {
		return array(
			'12 digits'    => array( '400638133393' ),
			'14 digits'    => array( '40063813339310' ),
			'letter in it' => array( '400638133393a' ),
			'space in it'  => array( '4006381333931 ' ),
			'dash in it'   => array( '4006381-33393' ),
		);
	}

	/**
	 * Refused input is reported and never produces bars.
	 *
	 * @dataProvider refused_length_provider
	 *
	 * @param string $digits The refused input.
	 */
	public function test_wrong_length_or_characters_are_refused( string $digits ): void {
		$this->assertSame( 'not-13-digits', Ean13::problem( $digits ) );
		$this->assertNull( Ean13::encode( $digits ) );
	}

	public function test_empty_string_is_reported_as_empty(): void {
		$this->assertSame( 'empty', Ean13::problem( '' ) );
		$this->assertNull( Ean13::encode( '' ) );
	}

	public function test_with_check_digit_completes_twelve_digits(): void {
		$this->assertSame( '4006381333931', Ean13::with_check_digit( '400638133393' ) );
	}

	public function test_with_check_digit_refuses_other_lengths(): void {
		$this->assertNull( Ean13::with_check_digit( '40063813339' ) );
		$this->assertNull( Ean13::with_check_digit( '40063813339310' ) );
		$this->assertNull( Ean13::with_check_digit( '400638133393a' ) );
	}

	/**
	 * First digit and the expected left-half parity from the GS1 parity table.
	 *
	 * @return array<int, array{int, string}>
	 */
	public function first_digit_parity_provider(): array {
		return array(
			array( 0, 'LLLLLL' ),
			array( 1, 'LLGLGG' ),
			array( 2, 'LLGGLG' ),
			array( 3, 'LLGGGL' ),
			array( 4, 'LGLLGG' ),
			array( 5, 'LGGLLG' ),
			array( 6, 'LGGGLL' ),
			array( 7, 'LGLGLG' ),
			array( 8, 'LGLGGL' ),
			array( 9, 'LGGLGL' ),
		);
	}

	/**
	 * The left digits are all 0, so L code 0 gives widths 3,2,1,1 and G code 0 gives 1,1,2,3.
	 *
	 * @dataProvider first_digit_parity_provider
	 *
	 * @param int    $first  The first digit of the GTIN.
	 * @param string $parity The expected L/G pattern for the six left digits.
	 */
	public function test_left_half_follows_the_parity_table( int $first, string $parity ): void {
		$gtin   = Ean13::with_check_digit( $first . '00000000000' );
		$widths = Ean13::encode( (string) $gtin );
		$this->assertIsArray( $widths );

		$left = '';
		for ( $i = 0; $i < 6; $i++ ) {
			$code  = array_slice( $widths, 3 + 4 * $i, 4 );
			$left .= array( 3, 2, 1, 1 ) === $code ? 'L' : ( array( 1, 1, 2, 3 ) === $code ? 'G' : '?' );
		}
		$this->assertSame( $parity, $left );
	}
}
