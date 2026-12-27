<?php
/**
 * Code 39 encoder. The table is that of ISO/IEC 16388 (Code 39 bar code symbology specification;
 * the edition in force when this was written is the 2007 one). The standard permits a wide-to-narrow
 * ratio of 2:1 to 3:1; this encoder uses 3:1.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Barcode\Code39;
use PHPUnit\Framework\TestCase;

/**
 * Covers Code39::encode() and Code39::problem().
 */
class Code39Test extends TestCase {

	/** The start and stop `*`, as n (1 module) and w (3 modules), bar first. */
	private const STAR = 'nwnnwnwnn';

	/**
	 * Expected widths from per-character n/w patterns written out from the standard's table.
	 *
	 * @param string[] $patterns Patterns between the start and stop.
	 * @return int[]
	 */
	private static function widths( array $patterns ): array {
		$all    = array_merge( array( self::STAR ), $patterns, array( self::STAR ) );
		$widths = array();
		foreach ( $all as $i => $pattern ) {
			if ( $i > 0 ) {
				$widths[] = 1;
			}
			foreach ( str_split( $pattern ) as $element ) {
				$widths[] = 'w' === $element ? 3 : 1;
			}
		}
		return $widths;
	}

	/**
	 * Text and the expected widths.
	 *
	 * @return array<string, array{string, list<int>}>
	 */
	public static function known_provider(): array {
		return array(
			'A'       => array( 'A', self::widths( array( 'wnnnnwnnw' ) ) ),
			'0'       => array( '0', self::widths( array( 'nnnwwnwnn' ) ) ),
			'ABC-123' => array(
				'ABC-123',
				self::widths( array( 'wnnnnwnnw', 'nnwnnwnnw', 'wnwnnwnnn', 'nwnnnnwnw', 'wnnwnnnnw', 'nnwwnnnnw', 'wnwwnnnnn' ) ),
			),
			'CODE 39' => array(
				'CODE 39',
				self::widths( array( 'wnwnnwnnn', 'wnnnwnnwn', 'nnnnwwnnw', 'wnnnwwnnn', 'nwwnnnwnn', 'wnwwnnnnn', 'nnwwnnwnn' ) ),
			),
			'symbols' => array(
				'$/+%.',
				self::widths( array( 'nwnwnwnnn', 'nwnwnnnwn', 'nwnnnwnwn', 'nnnwnwnwn', 'wwnnnnwnn' ) ),
			),
		);
	}

	/**
	 * Known strings.
	 *
	 * @dataProvider known_provider
	 *
	 * @param string $text     Text to encode.
	 * @param int[]  $expected Expected widths.
	 */
	public function test_known_strings_encode_to_the_standards_widths( string $text, array $expected ) {
		$this->assertSame( '', Code39::problem( $text ) );
		$this->assertSame( $expected, Code39::encode( $text ) );
	}

	public function test_empty_text_is_refused() {
		$this->assertSame( 'empty', Code39::problem( '' ) );
		$this->assertNull( Code39::encode( '' ) );
	}

	/**
	 * Strings outside the table.
	 *
	 * @return array<string, array{string}>
	 */
	public static function refused_provider(): array {
		return array(
			'lowercase' => array( 'abc' ),
			'accent'    => array( 'É' ),
			'asterisk'  => array( 'A*B' ),
			'tilde'     => array( '~' ),
		);
	}

	/**
	 * Refused strings.
	 *
	 * @dataProvider refused_provider
	 *
	 * @param string $text Text outside the 43 characters.
	 */
	public function test_characters_outside_the_table_are_refused( string $text ) {
		$this->assertSame( 'characters', Code39::problem( $text ) );
		$this->assertNull( Code39::encode( $text ) );
	}

	public function test_every_character_has_five_bars_and_three_wide_elements() {
		foreach ( str_split( '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ-. $/+%' ) as $char ) {
			$widths = Code39::encode( $char );
			$symbol = array_slice( $widths, 10, 9 );
			$this->assertCount( 3, array_filter( $symbol, static fn( int $w ): bool => 3 === $w ), $char );
		}
	}

	public function test_eighty_characters_encode_with_the_expected_element_count() {
		$text   = str_repeat( 'AB12-', 16 );
		$widths = Code39::encode( $text );
		$this->assertSame( ( 80 + 2 ) * 9 + ( 80 + 1 ), count( $widths ) );
	}
}
