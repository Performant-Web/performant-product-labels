<?php
/**
 * Unit tests for Barcode\Upca: UPC-A validation, the leading-zero hand-over to Ean13, and the quiet zone.
 *
 * UPC-A is the EAN-13 symbol of the same number with a leading 0, so the bars are Ean13's. The check digit
 * and the 9-module quiet zone (each side) are from the GS1 General Specifications, UPC-A section; the
 * known numbers are published UPC-A examples, checked against the check-digit formula.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Barcode\Ean13;
use Performant\ProductLabels\Barcode\Upca;
use PHPUnit\Framework\TestCase;

/**
 * Covers Barcode\Upca.
 */
class UpcaTest extends TestCase {

	public function test_quiet_zone_is_nine_modules_each_side(): void {
		$this->assertSame( 9, Upca::QUIET_LEFT );
		$this->assertSame( 9, Upca::QUIET_RIGHT );
	}

	/**
	 * Known twelve-digit UPC-A numbers with their correct check digit.
	 *
	 * @return array<string, array{string}>
	 */
	public function known_numbers_provider(): array {
		return array(
			'036000291452' => array( '036000291452' ),
			'012345678905' => array( '012345678905' ),
			'042100005264' => array( '042100005264' ),
		);
	}

	/**
	 * A valid UPC-A is the EAN-13 encoding of the same number with a leading zero.
	 *
	 * @dataProvider known_numbers_provider
	 *
	 * @param string $upc Twelve digits.
	 */
	public function test_valid_upc_encodes_as_ean13_with_leading_zero( string $upc ): void {
		$this->assertSame( '', Upca::problem( $upc ) );
		$this->assertSame( Ean13::encode( '0' . $upc ), Upca::encode( $upc ) );
	}

	public function test_wrong_check_digit_is_refused(): void {
		$this->assertSame( 'check', Upca::problem( '036000291453' ) );
		$this->assertNull( Upca::to_ean13( '036000291453' ) );
		$this->assertNull( Upca::encode( '036000291453' ) );
	}

	public function test_thirteen_digits_with_leading_zero_and_correct_check_are_accepted(): void {
		$this->assertSame( '', Upca::problem( '0036000291452' ) );
		$this->assertSame( '0036000291452', Upca::to_ean13( '036000291452' ) );
		$this->assertSame( '0036000291452', Upca::to_ean13( '0036000291452' ) );
		$this->assertSame( Ean13::encode( '0036000291452' ), Upca::encode( '0036000291452' ) );
	}

	public function test_thirteen_digits_with_leading_zero_and_wrong_check_are_refused(): void {
		$this->assertSame( 'check', Upca::problem( '0036000291453' ) );
		$this->assertNull( Upca::encode( '0036000291453' ) );
	}

	public function test_thirteen_digits_not_starting_with_zero_are_not_upca(): void {
		$this->assertSame( 'not_upca', Upca::problem( '4006381333931' ) );
		$this->assertNull( Upca::to_ean13( '4006381333931' ) );
		$this->assertNull( Upca::encode( '4006381333931' ) );
	}

	/**
	 * Inputs of the wrong length or with characters that are not digits.
	 *
	 * @return array<string, array{string}>
	 */
	public function refused_length_provider(): array {
		return array(
			'11 digits'    => array( '03600029145' ),
			'14 digits'    => array( '00360002914520' ),
			'letter in it' => array( '03600029145a' ),
			'space in it'  => array( '036000 29145' ),
			'dash in it'   => array( '036000-29145' ),
		);
	}

	/**
	 * Refused input is reported as 'length' and never produces bars.
	 *
	 * @dataProvider refused_length_provider
	 *
	 * @param string $digits The refused input.
	 */
	public function test_wrong_length_or_characters_are_refused( string $digits ): void {
		$this->assertSame( 'length', Upca::problem( $digits ) );
		$this->assertNull( Upca::encode( $digits ) );
	}

	public function test_empty_string_is_reported_as_empty(): void {
		$this->assertSame( 'empty', Upca::problem( '' ) );
		$this->assertNull( Upca::encode( '' ) );
	}

	public function test_with_check_digit_completes_eleven_digits(): void {
		$this->assertSame( '036000291452', Upca::with_check_digit( '03600029145' ) );
		$this->assertSame( '012345678905', Upca::with_check_digit( '01234567890' ) );
	}

	public function test_with_check_digit_refuses_other_lengths(): void {
		$this->assertNull( Upca::with_check_digit( '0360002914' ) );
		$this->assertNull( Upca::with_check_digit( '036000291452' ) );
		$this->assertNull( Upca::with_check_digit( '0360002914a' ) );
		$this->assertNull( Upca::with_check_digit( '' ) );
	}
}
