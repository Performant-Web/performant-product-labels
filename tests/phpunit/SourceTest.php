<?php
/**
 * Tests for Labels\Source.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Labels\Source;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Reads only; skips without WooCommerce.
 */
class SourceTest extends WP_UnitTestCase {

	/**
	 * Tax rate inserted by a test, removed in tear_down().
	 *
	 * @var int|null
	 */
	private ?int $tax_rate_id = null;

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
	}

	/**
	 * Puts back the tax settings and removes the rate a test may have added, so later tests see the defaults.
	 */
	public function tear_down() {
		foreach ( array( 'woocommerce_calc_taxes', 'woocommerce_prices_include_tax', 'woocommerce_tax_display_shop' ) as $option ) {
			delete_option( $option );
		}
		if ( null !== $this->tax_rate_id ) {
			\WC_Tax::_delete_tax_rate( $this->tax_rate_id );
			$this->tax_rate_id = null;
		}
		parent::tear_down();
	}

	private function simple( string $sku = '', string $price = '10', array $extra = array() ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Thing ' . $sku );
		$product->set_sku( $sku );
		$product->set_regular_price( $price );
		foreach ( $extra as $key => $value ) {
			$product->{"set_$key"}( $value );
		}
		$product->save();
		return $product;
	}

	/**
	 * Variable product with variations; the second has no SKU of its own.
	 *
	 * @param string $parent_sku SKU of the parent, if any.
	 * @return array{0:int,1:int[]} Parent id and variation ids.
	 */
	private function variable( string $parent_sku = '' ): array {
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$parent->set_sku( $parent_sku );
		$parent->save();
		$ids = array();
		foreach ( array( 'V-1', '', 'V-3' ) as $i => $sku ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_sku( $sku );
			$variation->set_regular_price( '5' );
			$variation->set_menu_order( $i );
			$variation->save();
			$ids[] = $variation->get_id();
		}
		return array( $parent->get_id(), $ids );
	}

	public function test_simple_product_row() {
		$product = $this->simple( 'ABC-123', '12.5' );
		$rows    = Source::rows( array( $product->get_id() ) );
		$this->assertCount( 1, $rows );
		$this->assertSame( $product->get_id(), $rows[0]['id'] );
		$this->assertSame( 'ABC-123', $rows[0]['sku'] );
		$this->assertSame( 'Thing ABC-123', $rows[0]['name'] );
		$this->assertSame( html_entity_decode( wp_strip_all_tags( wc_price( 12.5 ) ), ENT_QUOTES, 'UTF-8' ), $rows[0]['price'] );
	}

	public function test_price_includes_tax_when_the_shop_displays_it() {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_prices_include_tax', 'no' );
		update_option( 'woocommerce_tax_display_shop', 'incl' );
		$this->tax_rate_id = \WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country' => '',
				'tax_rate'         => '10.0000',
				'tax_rate_name'    => 'Tax',
				'tax_rate_class'   => '',
			)
		);

		$product = $this->simple( 'TAX-1', '100' );
		$rows    = Source::rows( array( $product->get_id() ) );
		$this->assertSame( html_entity_decode( wp_strip_all_tags( wc_price( 110 ) ), ENT_QUOTES, 'UTF-8' ), $rows[0]['price'] );
	}

	public function test_sku_is_read_without_the_view_filter() {
		$product = $this->simple( 'RAW-1' );
		$filter  = static fn( $sku ) => $sku . '-VIEW';
		add_filter( 'woocommerce_product_get_sku', $filter );

		$rows = Source::rows( array( $product->get_id() ) );
		remove_filter( 'woocommerce_product_get_sku', $filter );
		$this->assertSame( 'RAW-1', $rows[0]['sku'] );
	}

	public function test_empty_price_is_empty() {
		$product = $this->simple( 'NP-1', '' );
		$this->assertSame( '', Source::rows( array( $product->get_id() ) )[0]['price'] );
	}

	public function test_price_of_zero_prints_the_formatted_zero_not_an_empty_price() {
		$product = $this->simple( 'ZERO-1', '0' );
		$this->assertSame(
			html_entity_decode( wp_strip_all_tags( wc_price( 0 ) ), ENT_QUOTES, 'UTF-8' ),
			Source::rows( array( $product->get_id() ) )[0]['price']
		);
		$this->assertNotSame( '', Source::rows( array( $product->get_id() ) )[0]['price'] );
	}

	public function test_thirty_variations_give_thirty_rows_with_their_own_skus_in_menu_order() {
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Big shirt' );
		$parent->save();
		$expected = array();
		for ( $i = 0; $i < 30; $i++ ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_sku( sprintf( 'BIG-%02d', $i ) );
			$variation->set_regular_price( '5' );
			$variation->set_menu_order( 30 - $i ); // Menu order runs opposite to creation order, so the sort is tested.
			$variation->save();
			array_unshift( $expected, sprintf( 'BIG-%02d', $i ) );
		}
		$rows = Source::rows( array( $parent->get_id() ) );
		$this->assertCount( 30, $rows );
		$this->assertSame( $expected, wp_list_pluck( $rows, 'sku' ) );
	}

	public function test_variable_product_without_sku_gives_only_variations() {
		list( $parent, $children ) = $this->variable();
		$rows                      = Source::rows( array( $parent ) );
		$this->assertSame( $children, wp_list_pluck( $rows, 'id' ) );
		$this->assertSame( array( 'V-1', '', 'V-3' ), wp_list_pluck( $rows, 'sku' ) );
		$this->assertSame( $parent, $rows[0]['parent_id'] );
	}

	public function test_variable_product_with_sku_lists_parent_first_without_price() {
		list( $parent, $children ) = $this->variable( 'PAR' );
		$rows                      = Source::rows( array( $parent ) );
		$this->assertSame( array_merge( array( $parent ), $children ), wp_list_pluck( $rows, 'id' ) );
		$this->assertSame( '', $rows[0]['price'] );
	}

	public function test_stock() {
		$managed   = $this->simple(
			'S-1',
			'1',
			array(
				'manage_stock'   => true,
				'stock_quantity' => 7,
			)
		);
		$negative  = $this->simple(
			'S-2',
			'1',
			array(
				'manage_stock'   => true,
				'stock_quantity' => -3,
			)
		);
		$unmanaged = $this->simple( 'S-3' );
		$rows      = Source::rows( array( $managed->get_id(), $negative->get_id(), $unmanaged->get_id() ) );
		$this->assertSame( array( 7, 0, null ), wp_list_pluck( $rows, 'stock' ) );
	}

	public function test_skips_trashed_pages_and_missing_and_keeps_order() {
		$a     = $this->simple( 'O-1' );
		$b     = $this->simple( 'O-2' );
		$trash = $this->simple( 'O-3' );
		$page  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		wp_trash_post( $trash->get_id() );
		$rows = Source::rows( array( $b->get_id(), $trash->get_id(), $page, 999999, $a->get_id() ) );
		$this->assertSame( array( $b->get_id(), $a->get_id() ), wp_list_pluck( $rows, 'id' ) );
	}

	public function test_page_and_missing_id_give_no_rows() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertSame( array(), Source::rows( array( $page, 999999 ) ) );
	}

	public function test_gtin_is_read_from_woocommerce() {
		if ( ! method_exists( 'WC_Product', 'get_global_unique_id' ) ) {
			$this->markTestSkipped( 'This WooCommerce has no WC_Product::get_global_unique_id().' );
		}
		$product = $this->simple( 'G-1', '1', array( 'global_unique_id' => '4006381333931' ) );
		$this->assertSame( '4006381333931', Source::rows( array( $product->get_id() ) )[0]['gtin'] );
		$plain = $this->simple( 'G-2' );
		$this->assertSame( '', Source::rows( array( $plain->get_id() ) )[0]['gtin'] );
	}

	public function test_reading_250_products_costs_few_more_queries_than_100() {
		global $wpdb;
		$ids = array();
		for ( $i = 0; $i < 250; $i++ ) {
			$ids[] = $this->simple( 'B-' . $i )->get_id();
		}
		wp_cache_flush();
		$before = $wpdb->num_queries;
		Source::rows( array_slice( $ids, 0, 100 ) );
		$small = $wpdb->num_queries - $before;

		wp_cache_flush();
		$before = $wpdb->num_queries;
		Source::rows( $ids );
		$large = $wpdb->num_queries - $before;

		$this->assertLessThanOrEqual( $small + 6, $large );
	}
}
