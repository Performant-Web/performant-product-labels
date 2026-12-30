<?php
/**
 * Building labels must not write to the database or fire product save actions (SPEC §6 Must never 1).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Labels\Builder;
use Performant\ProductLabels\Layouts\Table;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Compares the product tables before and after a build.
 */
class NoWriteTest extends WP_UnitTestCase {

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

	/** Every post and postmeta row, plus the lookup table, as one comparable value. */
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the test reads the tables on purpose, to prove nothing was written.
	private function snapshot(): array {
		global $wpdb;
		$lookup = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wc_product_meta_lookup ORDER BY product_id", ARRAY_A );
		return array(
			$wpdb->get_results( "SELECT * FROM {$wpdb->posts} ORDER BY ID", ARRAY_A ),
			$wpdb->get_results( "SELECT * FROM {$wpdb->postmeta} ORDER BY meta_id", ARRAY_A ),
			$lookup,
		);
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery

	public function test_building_labels_writes_nothing() {
		$simple = new WC_Product_Simple();
		$simple->set_name( 'Simple' );
		$simple->set_sku( 'NW-1' );
		$simple->set_regular_price( '9' );
		$simple->save();

		$stocked = new WC_Product_Simple();
		$stocked->set_name( 'Stocked' );
		$stocked->set_sku( 'NW-2' );
		$stocked->set_regular_price( '4' );
		$stocked->set_manage_stock( true );
		$stocked->set_stock_quantity( 12 );
		$stocked->save();

		$variable = new WC_Product_Variable();
		$variable->set_name( 'Variable' );
		$variable->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $variable->get_id() );
		$variation->set_sku( 'NW-3' );
		$variation->set_regular_price( '5' );
		$variation->save();

		$before = $this->snapshot();
		$fired  = 0;
		$count  = static function () use ( &$fired ) {
			++$fired;
		};
		add_action( 'save_post', $count );
		add_action( 'woocommerce_update_product', $count );

		$options = array(
			'price'       => true,
			'type'        => 'code39',
			'source'      => 'sku',
			'check_digit' => false,
			'code39_caps' => false,
			'per_stock'   => false,
		);
		$picks   = array(
			self::pick( $simple->get_id(), 20 ),
			self::pick( $variable->get_id(), 15 ),
			self::pick( $stocked->get_id(), 15 ),
		);
		$out     = Builder::build( $picks, $options, Table::get( 'a4-3x8' ) );
		Builder::build( $picks, array_merge( $options, array( 'type' => 'upca' ) ), Table::get( 'a4-3x8' ) );
		Builder::build( $picks, array_merge( $options, array( 'type' => 'gs1128' ) ), Table::get( 'a4-3x8' ) );

		$this->assertSame( 50, $out['printed'] );
		$this->assertSame( $before, $this->snapshot() );
		$this->assertSame( 0, $fired );
	}

	public function test_rendering_the_picker_writes_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$simple = new WC_Product_Simple();
		$simple->set_name( 'Picker simple' );
		$simple->set_sku( 'NWP-1' );
		$simple->set_regular_price( '9' );
		$simple->save();

		$before = $this->snapshot();
		$_GET   = array(
			'ids' => (string) $simple->get_id(),
			's'   => 'NWP',
		);
		ob_start();
		\Performant\ProductLabels\Admin\Picker::render();
		$html = ob_get_clean();
		$_GET = array();

		$this->assertStringContainsString( 'NWP-1', $html );
		$this->assertSame( $before, $this->snapshot() );
	}
}
