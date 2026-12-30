<?php
/**
 * Code 128 set B encoder. Known values come from the ISO/IEC 15417 symbol table (2007 edition).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Barcode\Code128;
use PHPUnit\Framework\TestCase;

/**
 * Covers Code128::encode() and Code128::problem().
 */
class Code128Test extends TestCase {

	private const START_B = '211214';
	private const STOP    = '2331112';

	private static function widths( string $digits ): array {
		return array_map( 'intval', str_split( $digits ) );
	}

	/**
	 * Text and the expected widths (Start B, symbols, check symbol, Stop).
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function known_provider(): array {
		$start = self::START_B;
		$stop  = self::STOP;
		return array(
			'ABC-123'    => array( 'ABC-123', "{$start}111323131123131321122132123221223211221132112412{$stop}" ),
			'one char'   => array( 'A', "{$start}111323131123{$stop}" ),
			'with space' => array( 'A B', "{$start}111323212222131123111323{$stop}" ),
			'tilde'      => array( '~', "{$start}131141114113{$stop}" ),
			'lowercase'  => array( 'a', "{$start}121124121421{$stop}" ),
		);
	}

	/**
	 * Known strings encode to the published widths.
	 *
	 * @dataProvider known_provider
	 * @param string $text   Text to encode.
	 * @param string $digits Expected widths as digits.
	 */
	public function test_known_strings_encode_to_the_published_widths( string $text, string $digits ) {
		$this->assertSame( self::widths( $digits ), Code128::encode( $text ) );
	}

	public function test_widths_maps_symbol_values_to_the_table_patterns() {
		$this->assertSame( self::widths( '2112141113232331112' ), Code128::widths( array( 104, 33, 106 ) ) );
	}

	public function test_abc_123_has_check_value_70_and_112_modules() {
		$this->assertSame( 70, ( 104 + 1 * 33 + 2 * 34 + 3 * 35 + 4 * 13 + 5 * 17 + 6 * 18 + 7 * 19 ) % 103 );
		$widths = Code128::encode( 'ABC-123' );
		$this->assertSame( 112, array_sum( $widths ) );
		$this->assertSame( self::widths( self::START_B ), array_slice( $widths, 0, 6 ) );
		$this->assertSame( self::widths( self::STOP ), array_slice( $widths, -7 ) );
	}

	public function test_every_symbol_value_is_well_formed() {
		$patterns = explode( ' ', ( new \ReflectionClassConstant( Code128::class, 'PATTERNS' ) )->getValue() );
		$this->assertCount( 107, $patterns );
		$this->assertCount( 107, array_unique( $patterns ) );
		foreach ( $patterns as $value => $pattern ) {
			$expected = 106 === $value ? 13 : 11;
			$this->assertSame( $expected, array_sum( self::widths( $pattern ) ), "value $value" );
			$this->assertSame( 106 === $value ? 7 : 6, strlen( $pattern ), "value $value" );
		}
	}

	public function test_long_sku_encodes() {
		$widths = Code128::encode( str_repeat( 'X', 80 ) );
		$this->assertSame( 11 * 82 + 13, array_sum( $widths ) );
	}

	public function test_empty_is_refused() {
		$this->assertNull( Code128::encode( '' ) );
		$this->assertSame( 'empty', Code128::problem( '' ) );
	}

	/**
	 * Texts with a byte outside 32 to 126.
	 *
	 * @return array<string, array{string}>
	 */
	public static function unsupported_provider(): array {
		return array(
			'multibyte' => array( 'É' ),
			'tab'       => array( "a\tb" ),
			'byte 127'  => array( "a\x7F" ),
			'newline'   => array( "a\n" ),
		);
	}

	/**
	 * Unsupported characters are refused.
	 *
	 * @dataProvider unsupported_provider
	 * @param string $text Text to encode.
	 */
	public function test_unsupported_characters_are_refused( string $text ) {
		$this->assertNull( Code128::encode( $text ) );
		$this->assertSame( 'characters', Code128::problem( $text ) );
	}

	public function test_encodable_text_has_no_problem() {
		$this->assertSame( '', Code128::problem( 'ABC-123' ) );
	}
}
