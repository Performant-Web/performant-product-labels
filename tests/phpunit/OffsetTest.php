<?php
/**
 * Tests for the print offsets.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Admin\Settings;
use Performant\ProductLabels\Layouts\Table;
use Performant\ProductLabels\Print\Page;
use WP_UnitTestCase;

/**
 * Offsets move the grid, are clamped to ±10 mm and print with dots.
 */
class OffsetTest extends WP_UnitTestCase {

	public function test_offsets_move_the_first_cell(): void {
		update_option( 'perflabels_offsets', array( 'a4-3x8' => array( 1.5, -0.5 ) ) );
		$layout = Table::get( 'a4-3x8' );
		$offset = Settings::offset( 'a4-3x8' );
		$css    = Page::css( $layout, $offset['x'], $offset['y'] );
		$this->assertStringContainsString( sprintf( '.perflabels-cell.c0{left:%.2Fmm;top:%.2Fmm;', $layout['margin_left'] + 1.5, $layout['margin_top'] - 0.5 ), $css );
	}

	public function test_offsets_are_clamped_and_default_to_zero(): void {
		update_option( 'perflabels_offsets', array( 'a4-3x8' => array( 12, -11 ) ) );
		$clamped = Settings::offset( 'a4-3x8' );
		$this->assertSame( 10.0, $clamped['x'] );
		$this->assertSame( -10.0, $clamped['y'] );
		$this->assertSame( 0.0, Settings::offset( 'a4-2x7' )['x'] );
		$this->assertSame( 0.0, Settings::offset( 'a4-2x7' )['y'] );
	}

	public function test_css_uses_dots_under_a_comma_locale(): void {
		$layout = Table::get( 'a4-3x8' );
		$old    = setlocale( LC_NUMERIC, 0 );
		$set    = setlocale( LC_NUMERIC, 'de_DE.UTF-8', 'de_DE', 'de' );
		if ( false === $set ) {
			setlocale( LC_NUMERIC, $old );
			$this->markTestSkipped( 'No de_DE locale in this image; the comma case is not exercised.' );
		}
		try {
			$this->assertSame( ',', localeconv()['decimal_point'], 'The de_DE locale did not change the decimal point.' );
			$css = Page::css( $layout, 1.5, 0.0 );
		} finally {
			setlocale( LC_NUMERIC, $old );
		}
		$this->assertDoesNotMatchRegularExpression( '/\d,\d+mm/', $css );
		$this->assertStringContainsString( '11.25mm', $css );
	}

	public function set_up() {
		parent::set_up();
		if ( class_exists( 'WC_Install' ) ) {
			\WC_Install::create_roles();
			wp_roles()->for_site();
		}
		delete_option( 'perflabels_offsets' );
		delete_option( 'perflabels_keep_data' );
	}

	/**
	 * A valid offsets request, as a shop manager, unless changed.
	 *
	 * @param array<string,mixed> $change Fields to replace.
	 * @return array<string,mixed>
	 */
	private function request( array $change = array() ): array {
		return array_merge(
			array(
				'_wpnonce' => wp_create_nonce( Settings::ACTION ),
				'layout'   => 'a4-3x8',
				'x'        => '1.5',
				'y'        => '-0.5',
			),
			$change
		);
	}

	private function as_role( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	public function test_a_shop_manager_saves_and_is_redirected_with_saved(): void {
		$this->as_role( 'shop_manager' );
		$response = Settings::response( $this->request() );
		$this->assertSame( 302, $response['status'] );
		$this->assertStringContainsString( 'perflabels_notice=saved', $response['body'] );
		$this->assertSame(
			array(
				'x' => 1.5,
				'y' => -0.5,
			),
			Settings::offset( 'a4-3x8' )
		);
	}

	public function test_out_of_range_values_are_clamped_and_said_so(): void {
		$this->as_role( 'shop_manager' );
		$response = Settings::response(
			$this->request(
				array(
					'x' => '12',
					'y' => '-10.04',
				)
			)
		);
		$this->assertStringContainsString( 'perflabels_notice=clamped', $response['body'] );
		$this->assertSame(
			array(
				'x' => 10.0,
				'y' => -10.0,
			),
			Settings::offset( 'a4-3x8' )
		);
	}

	public function test_a_comma_is_a_decimal_separator(): void {
		$this->as_role( 'shop_manager' );
		Settings::response( $this->request( array( 'x' => '1,5' ) ) );
		$this->assertSame( 1.5, Settings::offset( 'a4-3x8' )['x'] );
	}

	public function test_the_option_is_not_autoloaded(): void {
		$this->as_role( 'shop_manager' );
		Settings::response( $this->request() );
		global $wpdb;
		$this->assertContains( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perflabels_offsets' ) ), array( 'no', 'off' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_saved_offsets_shift_the_print_css(): void {
		$this->as_role( 'shop_manager' );
		Settings::response( $this->request() );
		$layout = Table::get( 'a4-3x8' );
		$offset = Settings::offset( 'a4-3x8' );
		$this->assertStringContainsString( sprintf( '.perflabels-cell.c0{left:%.2Fmm;', $layout['margin_left'] + 1.5 ), Page::css( $layout, $offset['x'], $offset['y'] ) );
	}

	public function test_edit_products_without_manage_woocommerce_gets_403_and_no_inputs(): void {
		$this->as_role( 'subscriber' );
		wp_get_current_user()->add_cap( 'edit_products' );
		$this->assertFalse( current_user_can( 'manage_woocommerce' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
		$this->assertSame( 403, Settings::response( $this->request() )['status'] );
		ob_start();
		Settings::render_offsets( 'a4-3x8' );
		$html = ob_get_clean();
		$this->assertStringNotContainsString( '<input', $html );
		$this->assertStringContainsString( 'Calibration page', $html );
	}

	public function test_a_new_roll_row_takes_an_offset_from_a_manager_only(): void {
		$this->as_role( 'shop_manager' );
		$this->assertSame( 302, Settings::response( $this->request( array( 'layout' => 'roll-40x30' ) ) )['status'] );
		$this->assertSame( 1.5, Settings::offset( 'roll-40x30' )['x'] );

		$before = get_option( 'perflabels_offsets' );
		$this->as_role( 'subscriber' );
		wp_get_current_user()->add_cap( 'edit_products' );
		$request = $this->request(
			array(
				'layout' => 'roll-40x30',
				'x'      => '5',
			)
		);
		$this->assertSame( 403, Settings::response( $request )['status'] );
		$this->assertSame( $before, get_option( 'perflabels_offsets' ) );
	}

	public function test_a_missing_nonce_gets_403(): void {
		$this->as_role( 'shop_manager' );
		$this->assertSame( 403, Settings::response( $this->request( array( '_wpnonce' => '' ) ) )['status'] );
	}

	public function test_an_unknown_layout_gets_400(): void {
		$this->as_role( 'shop_manager' );
		$this->assertSame( 400, Settings::response( $this->request( array( 'layout' => 'nope' ) ) )['status'] );
	}

	public function test_a_manager_sees_the_inputs(): void {
		$this->as_role( 'shop_manager' );
		ob_start();
		Settings::render_offsets( 'a4-3x8' );
		$this->assertStringContainsString( 'name="x"', ob_get_clean() );
	}

	public function test_ticking_keep_data_stores_one_unautoloaded(): void {
		$this->as_role( 'shop_manager' );
		Settings::response( $this->request( array( 'keep_data' => '1' ) ) );
		$this->assertSame( '1', get_option( 'perflabels_keep_data' ) );
		global $wpdb;
		$this->assertContains( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perflabels_keep_data' ) ), array( 'no', 'off' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_unticking_keep_data_deletes_it(): void {
		$this->as_role( 'shop_manager' );
		update_option( 'perflabels_keep_data', '1', false );
		Settings::response( $this->request() );
		$this->assertFalse( get_option( 'perflabels_keep_data' ) );
	}

	public function test_the_keep_data_box_reflects_the_option(): void {
		$this->as_role( 'shop_manager' );
		ob_start();
		Settings::render_offsets( 'a4-3x8' );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Keep print settings when the plugin is deleted', $html );
		$this->assertStringNotContainsString( 'checked', $html );
		update_option( 'perflabels_keep_data', '1', false );
		ob_start();
		Settings::render_offsets( 'a4-3x8' );
		$this->assertStringContainsString( "checked='checked'", (string) ob_get_clean() );
	}
}
