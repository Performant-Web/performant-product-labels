<?php
/**
 * GS1-128 with application identifier (01) only: a GTIN in, the bar widths out.
 *
 * Built on Code 128 set C with FNC1 (ISO/IEC 15417; GS1 General Specifications). Pure PHP: no
 * WordPress call, no drawing (that is Barcode\Svg).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Barcode;

/**
 * Encodes a GTIN-8, -12, -13 or -14 as GS1-128 (01) + GTIN-14 (SPEC §9).
 */
final class Gs1128 {

	/** Quiet zone on each side, in modules: the GS1-128 minimum. */
	public const QUIET_ZONE = 10;

	private const START_C = 105;
	private const FNC1    = 102;
	private const STOP    = 106;

	/**
	 * Why the GTIN can't be encoded: '' (it can), 'empty', 'characters', 'length' or 'check'.
	 *
	 * @param string $gtin GTIN as digits.
	 * @return string
	 */
	public static function problem( string $gtin ): string {
		if ( '' === $gtin ) {
			return 'empty';
		}
		if ( 1 !== preg_match( '/^[0-9]+$/D', $gtin ) ) {
			return 'characters';
		}
		if ( ! in_array( strlen( $gtin ), array( 8, 12, 13, 14 ), true ) ) {
			return 'length';
		}
		return self::check_digit( substr( $gtin, 0, -1 ) ) === (int) substr( $gtin, -1 ) ? '' : 'check';
	}

	/**
	 * Element widths in modules, starting with a bar and alternating bar and space.
	 *
	 * @param string $gtin GTIN as digits.
	 * @return list<int>|null Null when it can't be encoded; see problem().
	 */
	public static function encode( string $gtin ): ?array {
		if ( '' !== self::problem( $gtin ) ) {
			return null;
		}

		$digits = '01' . str_pad( $gtin, 14, '0', STR_PAD_LEFT );
		$values = array( self::START_C, self::FNC1 );
		$sum    = self::START_C + self::FNC1;
		for ( $i = 0; $i < 16; $i += 2 ) {
			$value    = (int) substr( $digits, $i, 2 );
			$values[] = $value;
			$sum     += ( $i / 2 + 2 ) * $value;
		}
		$values[] = $sum % 103;
		$values[] = self::STOP;

		return Code128::widths( $values );
	}

	/**
	 * The human-readable line: "(01) " and the 14 digits, or '' when refused.
	 *
	 * @param string $gtin GTIN as digits.
	 * @return string
	 */
	public static function text( string $gtin ): string {
		return '' === self::problem( $gtin ) ? '(01) ' . str_pad( $gtin, 14, '0', STR_PAD_LEFT ) : '';
	}

	/**
	 * GS1 mod-10 check digit for the digits before it.
	 *
	 * @param string $body Digits without the check digit.
	 * @return int
	 */
	private static function check_digit( string $body ): int {
		$sum    = 0;
		$length = strlen( $body );
		for ( $i = 0; $i < $length; $i++ ) {
			$weight = ( $length - $i ) % 2 === 1 ? 3 : 1;
			$sum   += $weight * (int) $body[ $i ];
		}
		return ( 10 - $sum % 10 ) % 10;
	}
}
