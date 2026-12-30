<?php
/**
 * Tests for Labels\Builder.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Barcode\Code128;
use Performant\ProductLabels\Barcode\Svg;
use Performant\ProductLabels\Labels\Builder;
use Performant\ProductLabels\Layouts\Table;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Counts, cap, pages, barcodes and the label filter; skips without WooCommerce.
 */
class BuilderTest extends WP_UnitTestCase {

	private const OPTIONS = array(
		'price'       => true,
		'type'        => 'code128',
		'source'      => 'sku',
		'check_digit' => false,
		'code39_caps' => false,
		'per_stock'   => false,
	);

	private static function pick( int $id, int $count ): array {
		return array(
			'id'    => $id,
			'count' => $count,
		);
	}

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
	}

	private function product( string $sku, array $extra = array() ): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'P ' . $sku );
		$product->set_sku( $sku );
		$product->set_regular_price( '3' );
		foreach ( $extra as $key => $value ) {
			$product->{"set_$key"}( $value );
		}
		return $product->save();
	}

	private function build( array $picks, array $options = array() ): array {
		return Builder::build( $picks, array_merge( self::OPTIONS, $options ), Table::get( 'a4-3x8' ) );
	}

	private function one( string $sku, array $options = array(), array $extra = array() ): array {
		$out = $this->build( array( self::pick( $this->product( $sku, $extra ), 1 ) ), $options );
		return $out['pages'][0][0];
	}

	public function test_pages_follow_the_layout_in_screen_order() {
		$ids   = array( $this->product( 'A' ), $this->product( 'B' ), $this->product( 'C' ) );
		$picks = array_map( static fn( $id ) => self::pick( $id, 10 ), $ids );
		$out   = $this->build( $picks );
		$this->assertSame( array( 24, 6 ), array_map( 'count', $out['pages'] ) );
		$names = array_column( array_merge( ...$out['pages'] ), 'name' );
		$this->assertSame( array_merge( array_fill( 0, 10, 'P A' ), array_fill( 0, 10, 'P B' ), array_fill( 0, 10, 'P C' ) ), $names );
	}

	public function test_counts_are_clamped() {
		$zero = $this->build( array( self::pick( $this->product( 'Z' ), 0 ) ) );
		$this->assertSame( 1, $zero['total'] );
		$many = $this->build( array( self::pick( $this->product( 'M' ), 1000 ) ), array() );
		$this->assertSame( 999, $many['total'] );
		$this->assertSame( 500, $many['printed'] );
	}

	public function test_the_cap_cuts_the_crossing_row() {
		$picks = array(
			self::pick( $this->product( 'A' ), 300 ),
			self::pick( $this->product( 'B' ), 300 ),
			self::pick( $this->product( 'C' ), 20 ),
		);
		$out   = $this->build( $picks );
		$this->assertSame( 620, $out['total'] );
		$this->assertSame( 500, $out['printed'] );
		$this->assertSame( 120, $out['left_out'] );
		$all = array_merge( ...$out['pages'] );
		$this->assertSame( 'P B', end( $all )['name'] );
	}

	public function test_the_cap_filter_is_bounded() {
		$picks = array( self::pick( $this->product( 'A' ), 999 ), self::pick( $this->product( 'B' ), 999 ), self::pick( $this->product( 'C' ), 999 ) );
		add_filter( 'perflabels_max_labels', static fn() => 5000 );
		$this->assertSame( 2000, $this->build( $picks )['printed'] );
		remove_all_filters( 'perflabels_max_labels' );
		add_filter( 'perflabels_max_labels', static fn() => 0 );
		$this->assertSame( 1, $this->build( $picks )['printed'] );
	}

	private function stocked( string $sku, int $quantity ): int {
		return $this->product(
			$sku,
			array(
				'manage_stock'   => true,
				'stock_quantity' => $quantity,
			)
		);
	}

	public function test_per_stock() {
		$ids = array( $this->stocked( 'S1', 4 ), $this->product( 'S2' ), $this->stocked( 'S3', 5000 ) );
		$out = $this->build(
			array( self::pick( $ids[0], 9 ), self::pick( $ids[1], 9 ), self::pick( $ids[2], 9 ) ),
			array( 'per_stock' => true )
		);
		$this->assertSame( 4 + 1 + 999, $out['total'] );
	}

	public function test_code128_barcode() {
		$label = $this->one( 'ABC-123' );
		$this->assertSame( Svg::render( Code128::encode( 'ABC-123' ), 10, 10 ), $label['svg'] );
		$this->assertSame( '', $label['message'] );
		$this->assertNotSame( '', $label['price'] );
		$this->assertSame( '', $this->one( 'ABC-124', array( 'price' => false ) )['price'] );
	}

	public function test_unencodable_and_empty_sku() {
		$bad = $this->one( 'É' );
		$this->assertSame( '', $bad['svg'] );
		$this->assertSame( 'Barcode not possible: SKU has characters Code 128 cannot hold', $bad['message'] );
		$this->assertSame( 'no SKU', $this->one( '' )['message'] );
	}

	public function test_code39_barcode() {
		$c39 = array( 'type' => 'code39' );
		$ok  = $this->one( 'XYZ-123', $c39 );
		$this->assertSame( Svg::render( \Performant\ProductLabels\Barcode\Code39::encode( 'XYZ-123' ), 10, 10 ), $ok['svg'] );

		$lower = $this->one( 'abc-123', $c39 );
		$this->assertSame( '', $lower['svg'] );
		$this->assertSame( 'Barcode not possible: SKU has characters Code 39 cannot hold', $lower['message'] );

		$caps = $this->one( 'abc-124', $c39 + array( 'code39_caps' => true ) );
		$this->assertSame( Svg::render( \Performant\ProductLabels\Barcode\Code39::encode( 'ABC-124' ), 10, 10 ), $caps['svg'] );
		$this->assertSame( 'abc-124', $caps['sku'] );

		$this->assertSame( 'Barcode not possible: SKU has characters Code 39 cannot hold', $this->one( 'É', $c39 )['message'] );
		$this->assertSame( 'no SKU', $this->one( '', $c39 )['message'] );
	}

	public function test_gs1128() {
		$opts = array(
			'type'   => 'gs1128',
			'source' => 'gtin',
		);
		$this->assertSame( 'no GTIN', $this->one( 'S1', $opts )['message'] );
		add_filter( 'perflabels_barcode_source', static fn() => '9506000134352' );
		$ok = $this->one( 'S2', $opts );
		$this->assertSame( Svg::render( \Performant\ProductLabels\Barcode\Gs1128::encode( '9506000134352' ), 10, 10 ), $ok['svg'] );
		$this->assertSame( '(01) 09506000134352', $ok['hri'] );
		add_filter( 'perflabels_label_data', static fn( $label ) => array_merge( $label, array( 'hri' => 'x' ) ) );
		$this->assertSame( '(01) 09506000134352', $this->one( 'S3', $opts )['hri'] );
		remove_all_filters( 'perflabels_label_data' );
		remove_all_filters( 'perflabels_barcode_source' );
		$msg = 'Barcode not possible: not a valid GTIN for GS1-128';
		add_filter( 'perflabels_barcode_source', static fn() => '9506000134353' );
		$bad = $this->one( 'S4', $opts );
		$this->assertSame( '', $bad['svg'] );
		$this->assertSame( $msg, $bad['message'] );
		remove_all_filters( 'perflabels_barcode_source' );
		$sku = $this->one( 'ABC-123', array( 'type' => 'gs1128' ) );
		$this->assertSame( '', $sku['svg'] );
		$this->assertSame( $msg, $sku['message'] );
		$this->assertSame( '', $this->one( 'ABC-124' )['hri'] );
	}

	public function test_ean13() {
		$gtin = array(
			'type'   => 'ean13',
			'source' => 'gtin',
		);
		$none = $this->one( 'G1', $gtin );
		$this->assertSame( 'no GTIN', $none['message'] );
		add_filter( 'perflabels_barcode_source', static fn() => '4006381333931' );
		$ok = $this->one( 'G2', $gtin );
		$this->assertNotSame( '', $ok['svg'] );
		remove_all_filters( 'perflabels_barcode_source' );
		add_filter( 'perflabels_barcode_source', static fn() => '4006381333932' );
		$bad = $this->one( 'G3', $gtin );
		$this->assertSame( '', $bad['svg'] );
		$this->assertSame( 'Barcode not possible: not a valid EAN-13 number', $bad['message'] );
		remove_all_filters( 'perflabels_barcode_source' );

		add_filter( 'perflabels_barcode_source', static fn() => '400638133393' );
		$with = $this->one( 'G4', $gtin + array( 'check_digit' => true ) );
		$this->assertSame( \Performant\ProductLabels\Barcode\Svg::render( \Performant\ProductLabels\Barcode\Ean13::encode( '4006381333931' ), 11, 7 ), $with['svg'] );
		$this->assertSame( '', $this->one( 'G5', $gtin )['svg'] );
	}

	public function test_upca() {
		$svg  = static fn( string $n ) => \Performant\ProductLabels\Barcode\Svg::render( \Performant\ProductLabels\Barcode\Ean13::encode( $n ), 9, 9 );
		$upca = array( 'type' => 'upca' );
		$this->assertSame( $svg( '0036000291452' ), $this->one( '036000291452', $upca )['svg'] );
		$bad = $this->one( '036000291453', $upca );
		$this->assertSame( '', $bad['svg'] );
		$this->assertSame( 'Barcode not possible: not a valid UPC-A number', $bad['message'] );
		$this->assertSame( 'Barcode not possible: not a valid UPC-A number', $this->one( '03600029145', $upca )['message'] );
		wp_delete_post( wc_get_product_id_by_sku( '03600029145' ), true );
		$this->assertSame( $svg( '0036000291452' ), $this->one( '03600029145', $upca + array( 'check_digit' => true ) )['svg'] );

		$gtin = $upca + array( 'source' => 'gtin' );
		$this->assertSame( 'no GTIN', $this->one( 'X1', $gtin )['message'] );
		add_filter( 'perflabels_barcode_source', static fn() => '0036000291452' );
		$this->assertSame( $svg( '0036000291452' ), $this->one( 'X2', $gtin )['svg'] );
		remove_all_filters( 'perflabels_barcode_source' );
		add_filter( 'perflabels_barcode_source', static fn() => '4006381333931' );
		$this->assertSame( 'Barcode not possible: not a UPC-A number', $this->one( 'X3', $gtin )['message'] );
		remove_all_filters( 'perflabels_barcode_source' );
	}

	public function test_filter_cannot_change_the_bars() {
		add_filter(
			'perflabels_label_data',
			static function ( $label ) {
				$label['svg']  = '<svg><script/></svg>';
				$label['name'] = 'Renamed';
				return $label;
			}
		);
		$label = $this->one( 'ABC-123' );
		$this->assertSame( Svg::render( Code128::encode( 'ABC-123' ), 10, 10 ), $label['svg'] );
		$this->assertSame( 'Renamed', $label['name'] );
	}
}
