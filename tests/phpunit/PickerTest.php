<?php
/**
 * Tests for Admin\Picker: the Print labels screen.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Admin\Picker;
use Performant\ProductLabels\Admin\Settings;
use Performant\ProductLabels\Print\Page;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Renders the screen from a query string and reads the HTML.
 */
class PickerTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		\WC_Install::create_roles();
		wp_roles()->for_site();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	private function simple( string $name, string $sku ): int {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_sku( $sku );
		$product->set_regular_price( '5' );
		return $product->save();
	}

	/**
	 * The screen's HTML.
	 *
	 * @param array<string,string> $query Query string.
	 */
	private function screen( array $query = array() ): string {
		$_GET = $query;
		ob_start();
		Picker::render();
		return (string) ob_get_clean();
	}

	public function test_three_ids_list_three_rows_in_order() {
		$a    = $this->simple( 'Alpha', 'PK-A' );
		$b    = $this->simple( 'Bravo', 'PK-B' );
		$c    = $this->simple( 'Charlie', 'PK-C' );
		$html = $this->screen( array( 'ids' => "$c,$a,$b" ) );

		$this->assertSame( 3, substr_count( $html, 'type="number" name="picks[' ) );
		$this->assertMatchesRegularExpression( '/Charlie.*Alpha.*Bravo/s', $html );
		$this->assertStringContainsString( 'name="picks[' . $c . ']" min="1" max="999" value="1"', $html );
		$this->assertStringContainsString( 'Labels: 3', $html );
	}

	public function test_variable_product_lists_its_variations() {
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$parent->save();
		foreach ( array( 'PK-S', 'PK-M' ) as $sku ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_sku( $sku );
			$variation->save();
		}
		$html = $this->screen( array( 'ids' => (string) $parent->get_id() ) );

		$this->assertSame( 2, substr_count( $html, 'type="number" name="picks[' ) );
		$this->assertStringContainsString( 'PK-S', $html );
		$this->assertStringContainsString( 'PK-M', $html );
	}

	public function test_empty_state_has_no_print_button() {
		$html = $this->screen();

		$this->assertStringContainsString( 'Pick products to print labels', $html );
		$this->assertStringNotContainsString( 'button-primary', $html );
		$this->assertStringNotContainsString( '<table', $html );
		$this->assertStringContainsString( 'name="s"', $html );
	}

	public function test_search_caps_at_twenty_and_finds_a_variation() {
		for ( $i = 0; $i < 25; $i++ ) {
			$this->simple( "Widget $i", "SRCH-$i" );
		}
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Hat' );
		$parent->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_sku( 'VARSKU-9' );
		$variation->save();

		$this->assertSame( 20, substr_count( $this->screen( array( 's' => 'SRCH' ) ), '>Add</a>' ) );
		$this->assertStringContainsString( 'VARSKU-9', $this->screen( array( 's' => 'VARSKU' ) ) );
	}

	public function test_search_without_match_says_so() {
		$this->assertStringContainsString( 'No products match “zzzqqq”.', $this->screen( array( 's' => 'zzzqqq' ) ) );
	}

	public function test_ids_over_the_cap_are_dropped_and_said() {
		$id   = $this->simple( 'Only', 'PK-ONLY' );
		$ids  = array_merge( array( $id ), range( 900000, 900598 ) );
		$html = $this->screen( array( 'ids' => implode( ',', $ids ) ) );

		$this->assertStringContainsString( '100 picks were left out: at most 500', $html );
	}

	public function test_upca_is_offered_and_the_check_digit_box_names_it() {
		$id   = $this->simple( 'UPC', 'PK-UPC' );
		$html = $this->screen( array( 'ids' => (string) $id ) );
		$this->assertMatchesRegularExpression( '/value="upca"[^>]*> UPC-A/', $html );
		$this->assertStringContainsString( 'Add the check digit (EAN-13 and UPC-A)', $html );
	}

	public function test_code39_is_offered_and_preselected_with_its_box() {
		$id = $this->simple( 'C39', 'PK-C39' );
		$this->assertMatchesRegularExpression( '/value="code39"/', $this->screen( array( 'ids' => (string) $id ) ) );
		Settings::save_prefs(
			get_current_user_id(),
			array(
				'type'        => 'code39',
				'code39_caps' => true,
			)
		);
		$html = $this->screen( array( 'ids' => (string) $id ) );
		$this->assertMatchesRegularExpression( '/value="code39" checked/', $html );
		$this->assertMatchesRegularExpression( '/name="code39_caps" value="1" checked/', $html );
		$this->assertStringContainsString( 'Use capitals for Code 39', $html );
	}

	public function test_gs1128_is_offered_and_preselected() {
		$id = $this->simple( 'G1', 'PK-G1' );
		$this->assertMatchesRegularExpression( '/value="gs1128"[^>]*> GS1-128/', $this->screen( array( 'ids' => (string) $id ) ) );
		Settings::save_prefs( get_current_user_id(), array( 'type' => 'gs1128' ) );
		$this->assertMatchesRegularExpression( '/value="gs1128" checked/', $this->screen( array( 'ids' => (string) $id ) ) );
	}

	public function test_preferences_are_preselected_and_layouts_described() {
		$id = $this->simple( 'Pref', 'PK-PREF' );
		Settings::save_prefs(
			get_current_user_id(),
			array(
				'layout' => 'a4-2x7',
				'type'   => 'ean13',
			)
		);
		$html = $this->screen( array( 'ids' => (string) $id ) );

		$this->assertMatchesRegularExpression( '/<option value="a4-2x7" selected/', $html );
		$this->assertMatchesRegularExpression( '/value="ean13" checked/', $html );
		$this->assertCount( 8, \Performant\ProductLabels\Layouts\Table::all() );
		foreach ( \Performant\ProductLabels\Layouts\Table::all() as $layout ) {
			$this->assertStringContainsString( esc_html( $layout['label'] ), $html );
		}
		$this->assertStringContainsString( 'A4, 2 × 7 (99.1 × 38.1 mm)', $html );
	}

	public function test_a_removed_layout_shows_the_notice_and_selects_the_default() {
		$id = $this->simple( 'Gone', 'PK-GONE' );
		update_user_meta( get_current_user_id(), 'perflabels_prefs', array( 'layout' => 'roll-gone' ) );
		$html = $this->screen( array( 'ids' => (string) $id ) );

		$this->assertStringContainsString( 'The layout you used last is no longer available, so the default layout is selected.', $html );
		$this->assertStringContainsString( 'notice notice-warning inline', $html );
		$this->assertMatchesRegularExpression( '/<option value="a4-3x8" selected/', $html );
	}

	public function test_a_known_layout_shows_no_missing_layout_notice() {
		$id = $this->simple( 'Here', 'PK-HERE' );
		Settings::save_prefs( get_current_user_id(), array( 'layout' => 'roll-40x30' ) );
		$html = $this->screen( array( 'ids' => (string) $id ) );

		$this->assertStringNotContainsString( 'no longer available', $html );
	}

	public function test_form_posts_to_print_with_nonce_in_new_tab() {
		$id   = $this->simple( 'Form', 'PK-FORM' );
		$html = $this->screen( array( 'ids' => (string) $id ) );

		$this->assertStringContainsString( 'target="_blank"', $html );
		$this->assertStringContainsString( 'name="action" value="perflabels_print"', $html );
		preg_match( '/name="_wpnonce" value="([^"]+)"/', $html, $m );
		$this->assertNotEmpty( $m );
		$this->assertSame( 1, wp_verify_nonce( $m[1], Page::ACTION ) );
	}

	public function test_subscriber_has_no_submenu() {
		global $submenu;
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The test resets the menu.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		Picker::add_menu();
		$this->assertEmpty( $submenu['woocommerce'] ?? array() );
	}

	public function test_render_stays_within_the_query_budget() {
		global $wpdb;
		$ids = array();
		for ( $i = 0; $i < 200; $i++ ) {
			$ids[] = $this->simple( "Bulk $i", "BULK-$i" );
		}
		wp_cache_flush();
		$before = $wpdb->num_queries;
		$this->screen( array( 'ids' => implode( ',', array_slice( $ids, 0, 20 ) ) ) );

		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
	}

	public function test_two_custom_rows_add_at_most_one_query() {
		$count = function (): int {
			global $wpdb;
			wp_cache_flush();
			$before = $wpdb->num_queries;
			$this->screen();
			return $wpdb->num_queries - $before;
		};
		$none  = $count();
		foreach ( array( 'One', 'Two' ) as $name ) {
			\Performant\ProductLabels\Layouts\Custom::save(
				array(
					'label'       => $name,
					'page_w'      => '70',
					'page_h'      => '40',
					'cols'        => '1',
					'rows'        => '1',
					'cell_w'      => '70',
					'cell_h'      => '40',
					'margin_top'  => '0',
					'margin_left' => '0',
					'gap_x'       => '0',
					'gap_y'       => '0',
				)
			);
		}
		$this->assertLessThanOrEqual( $none + 1, $count() );
	}
}
