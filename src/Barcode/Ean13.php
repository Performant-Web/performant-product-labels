<?php
/**
 * EAN-13: validates a GTIN-13 and encodes it to bar widths. Pure PHP, no drawing.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Barcode;

/**
 * Tables from the GS1 General Specifications, EAN-13 symbol. A bar list is run lengths in modules, starting with a bar.
 */
final class Ean13 {

	/** Quiet zone left of the start guard, in modules. */
	public const QUIET_LEFT = 11;

	/** Quiet zone right of the end guard, in modules. */
	public const QUIET_RIGHT = 7;

	/** Left-half odd-parity codes (L), indexed by digit. */
	private const L_CODES = array(
		'0001101',
		'0011001',
		'0010011',
		'0111101',
		'0100011',
		'0110001',
		'0101111',
		'0111011',
		'0110111',
		'0001011',
	);

	/** Left-half even-parity codes (G), indexed by digit. */
	private const G_CODES = array(
		'0100111',
		'0110011',
		'0011011',
		'0100001',
		'0011101',
		'0111001',
		'0000101',
		'0010001',
		'0001001',
		'0010111',
	);

	/** Right-half codes (R), indexed by digit. */
	private const R_CODES = array(
		'1110010',
		'1100110',
		'1101100',
		'1000010',
		'1011100',
		'1001110',
		'1010000',
		'1000100',
		'1001000',
		'1110100',
	);

	/** Left-half parity by the first digit: L for an odd-parity code, G for an even one. */
	private const PARITY = array(
		'LLLLLL',
		'LLGLGG',
		'LLGGLG',
		'LLGGGL',
		'LGLLGG',
		'LGGLLG',
		'LGGGLL',
		'LGLGLG',
		'LGLGGL',
		'LGGLGL',
	);

	/**
	 * Says why the digits are refused, or '' when they are a valid GTIN-13.
	 *
	 * @param string $digits The candidate; no spaces, dashes or trimming.
	 * @return string '', 'empty', 'not-13-digits' or 'check-digit'.
	 */
	public static function problem( string $digits ): string {
		if ( '' === $digits ) {
			return 'empty';
		}
		if ( 1 !== preg_match( '/^[0-9]{13}$/', $digits ) ) {
			return 'not-13-digits';
		}
		return self::check_digit( substr( $digits, 0, 12 ) ) === (int) $digits[12] ? '' : 'check-digit';
	}

	/**
	 * Bar and space widths for a valid GTIN-13, starting with the start guard's bar.
	 *
	 * @param string $digits Thirteen digits.
	 * @return list<int>|null The 95 modules as run lengths, or null when the digits are refused.
	 */
	public static function encode( string $digits ): ?array {
		if ( '' !== self::problem( $digits ) ) {
			return null;
		}
		$bits = '101';
		foreach ( str_split( substr( $digits, 1, 6 ) ) as $i => $digit ) {
			$code  = 'L' === self::PARITY[ (int) $digits[0] ][ $i ] ? self::L_CODES : self::G_CODES;
			$bits .= $code[ (int) $digit ];
		}
		$bits .= '01010';
		foreach ( str_split( substr( $digits, 7, 6 ) ) as $digit ) {
			$bits .= self::R_CODES[ (int) $digit ];
		}
		return self::run_lengths( $bits . '101' );
	}

	/**
	 * The 13 digits for exactly twelve digits, with the check digit added; null for any other input.
	 *
	 * @param string $twelve Twelve digits.
	 * @return string|null
	 */
	public static function with_check_digit( string $twelve ): ?string {
		if ( 1 !== preg_match( '/^[0-9]{12}$/', $twelve ) ) {
			return null;
		}
		return $twelve . self::check_digit( $twelve );
	}

	/**
	 * Weights 1 and 3 alternate from the left over the first twelve digits.
	 *
	 * @param string $twelve Twelve digits.
	 * @return int The check digit.
	 */
	private static function check_digit( string $twelve ): int {
		$sum = 0;
		foreach ( str_split( $twelve ) as $i => $digit ) {
			$sum += (int) $digit * ( 0 === $i % 2 ? 1 : 3 );
		}
		return ( 10 - $sum % 10 ) % 10;
	}

	/**
	 * Run lengths of a bit string; the first bit is a bar, so the list starts with a bar.
	 *
	 * @param string $bits A string of 0 and 1.
	 * @return list<int>
	 */
	private static function run_lengths( string $bits ): array {
		$runs    = array();
		$current = $bits[0];
		$length  = 0;
		foreach ( str_split( $bits ) as $bit ) {
			if ( $bit !== $current ) {
				$runs[]  = $length;
				$current = $bit;
				$length  = 0;
			}
			++$length;
		}
		$runs[] = $length;
		return $runs;
	}
}
