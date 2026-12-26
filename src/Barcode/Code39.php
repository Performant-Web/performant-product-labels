<?php
/**
 * Code 39: a string in, the bar and space widths out.
 *
 * The 43-character table plus the `*` start and stop is that of ISO/IEC 16388 (Code 39 bar code
 * symbology specification). Each character is nine elements (five bars, four spaces), three of them
 * wide. No check character (it is optional in the standard). Pure PHP: no drawing (that is Barcode\Svg).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Barcode;

/**
 * Encodes text as Code 39 (not Full ASCII): the table's characters only, capitals only.
 */
final class Code39 {

	/** Quiet zone on each side, in modules: the standard's minimum of 10 narrow elements. */
	public const QUIET_ZONE = 10;

	/** Width of a wide element, in modules (wide to narrow 3:1). */
	private const WIDE = 3;

	/**
	 * Characters in table order, matching PATTERNS.
	 */
	private const CHARACTERS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ-. $/+%*';

	/**
	 * Element patterns, bar first, n = narrow and w = wide, one per character in CHARACTERS.
	 */
	private const PATTERNS =
		'nnnwwnwnn wnnwnnnnw nnwwnnnnw wnwwnnnnn nnnwwnnnw wnnwwnnnn nnwwwnnnn nnnwnnwnw wnnwnnwnn nnwwnnwnn ' .
		'wnnnnwnnw nnwnnwnnw wnwnnwnnn nnnnwwnnw wnnnwwnnn nnwnwwnnn nnnnnwwnw wnnnnwwnn nnwnnwwnn nnnnwwwnn ' .
		'wnnnnnnww nnwnnnnww wnwnnnnwn nnnnwnnww wnnnwnnwn nnwnwnnwn nnnnnnwww wnnnnnwwn nnwnnnwwn nnnnwnwwn ' .
		'wwnnnnnnw nwwnnnnnw wwwnnnnnn nwnnwnnnw wwnnwnnnn nwwnwnnnn ' .
		'nwnnnnwnw wwnnnnwnn nwwnnnwnn nwnwnwnnn nwnwnnnwn nwnnnwnwn nnnwnwnwn nwnnwnwnn';

	/**
	 * Why the text can't be encoded: '' (it can), 'empty' or 'characters' (not in the 43, or a `*`).
	 *
	 * @param string $text Text to encode.
	 * @return string
	 */
	public static function problem( string $text ): string {
		if ( '' === $text ) {
			return 'empty';
		}
		return 1 === preg_match( '/^[0-9A-Z. $\/+%-]+$/D', $text ) ? '' : 'characters';
	}

	/**
	 * Element widths in modules, starting with a bar and alternating bar and space.
	 *
	 * @param string $text Text to encode, exactly: no trimming or case change.
	 * @return list<int>|null Null when the text can't be encoded; see problem().
	 */
	public static function encode( string $text ): ?array {
		if ( '' !== self::problem( $text ) ) {
			return null;
		}

		$patterns = explode( ' ', self::PATTERNS );
		$widths   = array();
		foreach ( str_split( '*' . $text . '*' ) as $index => $char ) {
			if ( $index > 0 ) {
				$widths[] = 1; // The narrow space between characters.
			}
			foreach ( str_split( $patterns[ strpos( self::CHARACTERS, $char ) ] ) as $element ) {
				$widths[] = 'w' === $element ? self::WIDE : 1;
			}
		}
		return $widths;
	}
}
