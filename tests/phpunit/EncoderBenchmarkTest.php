<?php
/**
 * Encoder benchmark (SPEC §10): 500 barcodes in under 200 ms of PHP time.
 *
 * Kept out of the PR gate: phpunit.xml.dist excludes the benchmark group. Run it in the dev
 * stack with `vendor/bin/phpunit --group benchmark`.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Barcode\Code128;
use Performant\ProductLabels\Barcode\Code39;
use Performant\ProductLabels\Barcode\Ean13;
use Performant\ProductLabels\Barcode\Gs1128;
use Performant\ProductLabels\Barcode\Svg;
use Performant\ProductLabels\Barcode\Upca;
use PHPUnit\Framework\TestCase;

/**
 * Times encode plus SVG render against the SPEC §10 budget. Code 128 and EAN-13 share one test
 * (250 each, the v0.1 mix); Code 39 and UPC-A each have their own test of 500.
 *
 * @group benchmark
 */
class EncoderBenchmarkTest extends TestCase {

	/** Budget from SPEC §10, in milliseconds of PHP time. */
	private const BUDGET_MS = 200;

	private const CODE128_COUNT = 250;
	private const EAN13_COUNT   = 250;
	private const CODE39_COUNT  = 500;

	/**
	 * SKUs of 8 to 20 printable ASCII characters, built from the index so the list is fixed.
	 *
	 * @return list<string>
	 */
	private static function skus(): array {
		$skus = array();
		for ( $i = 0; $i < self::CODE128_COUNT; $i++ ) {
			$length = 8 + ( $i % 13 );
			$sku    = '';
			for ( $j = 0; $j < $length; $j++ ) {
				$sku .= chr( 32 + ( ( $i * 31 + $j * 7 ) % 95 ) );
			}
			$skus[] = $sku;
		}
		return $skus;
	}

	/**
	 * Code 39 SKUs of 8 to 20 characters from the 43-character set, built from the index.
	 *
	 * @return list<string>
	 */
	private static function code39_skus(): array {
		$set  = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ-. $/+%';
		$skus = array();
		for ( $i = 0; $i < self::CODE39_COUNT; $i++ ) {
			$sku = '';
			for ( $j = 0, $n = 8 + ( $i % 13 ); $j < $n; $j++ ) {
				$sku .= $set[ ( $i * 31 + $j * 7 ) % 43 ];
			}
			$skus[] = $sku;
		}
		return $skus;
	}

	/**
	 * Valid GTIN-13 values built from fixed twelve-digit prefixes.
	 *
	 * @return list<string>
	 */
	private static function gtins(): array {
		$gtins = array();
		for ( $i = 0; $i < self::EAN13_COUNT; $i++ ) {
			$gtins[] = Ean13::with_check_digit( sprintf( '%012d', 400000000000 + $i * 7919 ) );
		}
		return $gtins;
	}

	/**
	 * 500 UPC-A numbers encode and render within the SPEC §10 budget (v0.2 row); the measured time is in the message.
	 */
	public function test_five_hundred_upca_encode_and_render_under_the_budget() {
		$upcs = array();
		for ( $i = 0; $i < 500; $i++ ) {
			$upcs[] = Upca::with_check_digit( sprintf( '%011d', 3600000000 + $i * 7919 ) );
		}

		$start = hrtime( true );
		$bytes = 0;
		foreach ( $upcs as $upc ) {
			$bytes += strlen( Svg::render( Upca::encode( $upc ), Upca::QUIET_LEFT, Upca::QUIET_RIGHT ) );
		}
		$elapsed_ms = ( hrtime( true ) - $start ) / 1e6;

		$this->assertGreaterThan( 0, $bytes );
		$this->assertLessThan(
			self::BUDGET_MS,
			$elapsed_ms,
			sprintf( 'UPC-A encoder took %.2f ms for 500 barcodes; budget is %d ms.', $elapsed_ms, self::BUDGET_MS )
		);
	}

	/**
	 * 250 Code 128 and 250 EAN-13 barcodes encode and render within the SPEC §10 budget (v0.1 row);
	 * the measured time is in the message.
	 */
	public function test_five_hundred_barcodes_encode_and_render_under_the_budget() {
		$skus  = self::skus();
		$gtins = self::gtins();

		$start = hrtime( true );
		$bytes = 0;
		foreach ( $skus as $sku ) {
			$bytes += strlen( Svg::render( Code128::encode( $sku ), Code128::QUIET_ZONE, Code128::QUIET_ZONE ) );
		}
		foreach ( $gtins as $gtin ) {
			$bytes += strlen( Svg::render( Ean13::encode( $gtin ), Ean13::QUIET_LEFT, Ean13::QUIET_RIGHT ) );
		}
		$elapsed_ms = ( hrtime( true ) - $start ) / 1e6;

		$this->assertGreaterThan( 0, $bytes );
		$this->assertLessThan(
			self::BUDGET_MS,
			$elapsed_ms,
			sprintf( 'Encoder took %.2f ms for 500 barcodes; budget is %d ms.', $elapsed_ms, self::BUDGET_MS )
		);
	}

	/**
	 * 500 Code 39 barcodes encode and render within the SPEC §10 budget (v0.2 row); the measured time is in the message.
	 */
	public function test_five_hundred_code39_encode_and_render_under_the_budget() {
		$skus = self::code39_skus();

		$start = hrtime( true );
		$bytes = 0;
		foreach ( $skus as $sku ) {
			$bytes += strlen( Svg::render( Code39::encode( $sku ), Code39::QUIET_ZONE, Code39::QUIET_ZONE ) );
		}
		$elapsed_ms = ( hrtime( true ) - $start ) / 1e6;

		$this->assertGreaterThan( 0, $bytes );
		$this->assertLessThan(
			self::BUDGET_MS,
			$elapsed_ms,
			sprintf( 'Code 39 encoder took %.2f ms for 500 barcodes; budget is %d ms.', $elapsed_ms, self::BUDGET_MS )
		);
	}

	/**
	 * 500 GS1-128 barcodes encode and render within the budget.
	 */
	public function test_five_hundred_gs1128_encode_and_render_under_the_budget() {
		$start = hrtime( true );
		$bytes = 0;
		for ( $i = 0; $i < 500; $i++ ) {
			$body = str_pad( (string) $i, 12, '0', STR_PAD_LEFT );
			$sum  = 0;
			for ( $j = 0; $j < 12; $j++ ) {
				$sum += (int) $body[ $j ] * ( 0 === $j % 2 ? 1 : 3 );
			}
			$gtin   = $body . ( ( 10 - $sum % 10 ) % 10 );
			$bytes += strlen( Svg::render( Gs1128::encode( $gtin ), Gs1128::QUIET_ZONE, Gs1128::QUIET_ZONE ) );
		}
		$elapsed_ms = ( hrtime( true ) - $start ) / 1e6;

		$this->assertGreaterThan( 0, $bytes );
		$this->assertLessThan(
			self::BUDGET_MS,
			$elapsed_ms,
			sprintf( 'GS1-128 encoder took %.2f ms for 500 barcodes; budget is %d ms.', $elapsed_ms, self::BUDGET_MS )
		);
	}
}
