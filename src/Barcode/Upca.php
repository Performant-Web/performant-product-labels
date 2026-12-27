<?php
/**
 * UPC-A: validates a 12-digit UPC and encodes it as the EAN-13 symbol with a leading zero. Pure PHP, no drawing.
 *
 * The bars are Barcode\Ean13's; this class only decides which numbers may be drawn as UPC-A and adds the
 * quiet zone that UPC-A needs.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Barcode;

/**
 * UPC-A validation and hand-over to Ean13.
 */
final class Upca {

	/** Quiet zone left of the start guard, in modules (GS1 General Specifications, UPC-A). */
	public const QUIET_LEFT = 9;

	/** Quiet zone right of the end guard, in modules (GS1 General Specifications, UPC-A). */
	public const QUIET_RIGHT = 9;

	/**
	 * Says why the digits are refused, or '' when they are a valid UPC-A.
	 *
	 * Accepts twelve digits, or thirteen digits that start with 0 (the EAN-13 form of the same number).
	 * Nothing is stripped: a space or a dash is a 'length' problem.
	 *
	 * @param string $digits The candidate.
	 * @return string '', 'empty', 'length', 'check' or 'not_upca'.
	 */
	public static function problem( string $digits ): string {
		if ( '' === $digits ) {
			return 'empty';
		}
		if ( 1 === preg_match( '/^[0-9]{13}$/', $digits ) ) {
			if ( '0' !== $digits[0] ) {
				return 'not_upca';
			}
		} elseif ( 1 !== preg_match( '/^[0-9]{12}$/', $digits ) ) {
			return 'length';
		}
		return '' === Ean13::problem( self::to_ean13( $digits ) ?? '' ) ? '' : 'check';
	}

	/**
	 * The 13-digit EAN-13 form of a valid UPC-A (a leading 0 added to twelve digits); null when refused.
	 *
	 * @param string $digits Twelve digits, or thirteen digits starting with 0.
	 * @return string|null
	 */
	public static function to_ean13( string $digits ): ?string {
		if ( 1 === preg_match( '/^[0-9]{12}$/', $digits ) ) {
			$digits = '0' . $digits;
		} elseif ( 1 !== preg_match( '/^0[0-9]{12}$/', $digits ) ) {
			return null;
		}
		return '' === Ean13::problem( $digits ) ? $digits : null;
	}

	/**
	 * The twelve-digit UPC-A for eleven digits, with the check digit added; null for any other input.
	 *
	 * @param string $eleven Eleven digits.
	 * @return string|null
	 */
	public static function with_check_digit( string $eleven ): ?string {
		if ( 1 !== preg_match( '/^[0-9]{11}$/', $eleven ) ) {
			return null;
		}
		$ean13 = Ean13::with_check_digit( '0' . $eleven );
		return null === $ean13 ? null : substr( $ean13, 1 );
	}

	/**
	 * Bar and space widths for a valid UPC-A: the EAN-13 widths of the same number.
	 *
	 * @param string $digits Twelve digits, or thirteen digits starting with 0.
	 * @return list<int>|null The 95 modules as run lengths, or null when the digits are refused.
	 */
	public static function encode( string $digits ): ?array {
		$ean13 = self::to_ean13( $digits );
		return null === $ean13 ? null : Ean13::encode( $ean13 );
	}
}
