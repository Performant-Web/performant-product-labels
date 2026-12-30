<?php
/**
 * Code 128, set B: a string in, the bar and space widths out.
 *
 * The symbol table is the 107 patterns of ISO/IEC 15417 (Code 128 bar code symbology specification,
 * 2007 edition), written as six element widths (bar, space, bar, space, bar, space) that sum to 11
 * modules; Stop has seven (13 modules). Pure PHP: no WordPress call, no drawing (that is Barcode\Svg).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Barcode;

/**
 * Encodes text as Code 128 set B only, never switching to set A or C (SPEC §9).
 */
final class Code128 {

	/** Quiet zone on each side, in modules: the ISO/IEC 15417 minimum. */
	public const QUIET_ZONE = 10;

	private const START_B = 104;
	private const STOP    = 106;

	/**
	 * Element widths for symbol values 0 to 106, as digit strings separated by spaces.
	 */
	private const PATTERNS =
		'212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 ' .
		'221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 ' .
		'221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 ' .
		'212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 ' .
		'231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 ' .
		'231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 ' .
		'314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 ' .
		'112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 ' .
		'111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 ' .
		'214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 ' .
		'114131 311141 411131 211412 211214 211232 2331112';

	/**
	 * Why the text can't be encoded: '' (it can), 'empty' or 'characters' (a byte outside 32 to 126).
	 *
	 * @param string $text Text to encode.
	 * @return string
	 */
	public static function problem( string $text ): string {
		if ( '' === $text ) {
			return 'empty';
		}
		return 1 === preg_match( '/^[\x20-\x7E]+$/D', $text ) ? '' : 'characters';
	}

	/**
	 * Element widths in modules, starting with a bar and alternating bar and space.
	 *
	 * @param string $text Text to encode, exactly: no trimming or transliteration.
	 * @return list<int>|null Null when the text can't be encoded; see problem().
	 */
	public static function encode( string $text ): ?array {
		if ( '' !== self::problem( $text ) ) {
			return null;
		}

		$values = array( self::START_B );
		$sum    = self::START_B;
		$length = strlen( $text );
		for ( $i = 0; $i < $length; $i++ ) {
			$value    = ord( $text[ $i ] ) - 32;
			$values[] = $value;
			$sum     += ( $i + 1 ) * $value;
		}
		$values[] = $sum % 103;
		$values[] = self::STOP;

		return self::widths( $values );
	}

	/**
	 * Element widths for a list of symbol values (0 to 106), from the symbol table.
	 *
	 * @param array<int, int> $values Symbol values, start and stop included.
	 * @return list<int>
	 */
	public static function widths( array $values ): array {
		$patterns = explode( ' ', self::PATTERNS );
		$widths   = array();
		foreach ( $values as $value ) {
			foreach ( str_split( $patterns[ $value ] ) as $width ) {
				$widths[] = (int) $width;
			}
		}
		return $widths;
	}
}
