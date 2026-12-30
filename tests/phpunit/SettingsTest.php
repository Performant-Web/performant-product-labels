<?php
/**
 * Tests for the per-user print preferences.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Admin\Settings;
use Performant\ProductLabels\Layouts\Table;
use Performant\ProductLabels\Print\Page;
use WP_UnitTestCase;

/**
 * Defaults, saving on print, and the fallback for a layout that is gone.
 */
class SettingsTest extends WP_UnitTestCase {

	/**
	 * The signed-in shop manager.
	 *
	 * @var int
	 */
	private int $user;

	public function set_up() {
		parent::set_up();
		if ( class_exists( 'WC_Install' ) ) {
			\WC_Install::create_roles();
			wp_roles()->for_site();
		}
		$this->user = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		wp_set_current_user( $this->user );
	}

	private function defaults(): array {
		return array(
			'layout'      => 'a4-3x8',
			'price'       => false,
			'type'        => 'code128',
			'source'      => 'sku',
			'check_digit' => false,
			'code39_caps' => false,
		);
	}

	public function test_a_new_user_gets_the_defaults(): void {
		$this->assertSame( $this->defaults(), Settings::prefs( $this->user ) );
	}

	public function test_a_removed_layout_is_reported_and_nothing_is_deleted(): void {
		$stored           = $this->defaults();
		$stored['layout'] = 'roll-gone';
		update_user_meta( $this->user, 'perflabels_prefs', $stored );
		$offsets = array(
			'roll-gone' => array(
				'x' => 1.0,
				'y' => 2.0,
			),
		);
		update_option( 'perflabels_offsets', $offsets );

		$this->assertSame( Table::DEFAULT, Settings::prefs( $this->user )['layout'] );
		$this->assertTrue( Settings::layout_missing( $this->user ) );
		$this->assertSame( $stored, get_user_meta( $this->user, 'perflabels_prefs', true ) );
		$this->assertSame( $offsets, get_option( 'perflabels_offsets' ) );
	}

	public function test_a_known_layout_is_not_missing(): void {
		$this->assertFalse( Settings::layout_missing( $this->user ) );
		Settings::save_prefs( $this->user, array( 'layout' => 'roll-40x30' ) );
		$this->assertFalse( Settings::layout_missing( $this->user ) );
	}

	public function test_a_print_remembers_the_choices_but_not_per_stock(): void {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Thing' );
		$product->set_sku( 'T1' );
		$product->save();
		$result = Page::response(
			array(
				'_wpnonce'  => wp_create_nonce( Page::ACTION ),
				'layout'    => 'a4-2x7',
				'type'      => 'ean13',
				'price'     => '1',
				'per_stock' => '1',
				'picks'     => array( $product->get_id() => 1 ),
			)
		);
		$this->assertSame( 200, $result['status'] );
		$prefs = Settings::prefs( $this->user );
		$this->assertSame( 'a4-2x7', $prefs['layout'] );
		$this->assertSame( 'ean13', $prefs['type'] );
		$this->assertTrue( $prefs['price'] );
		$this->assertArrayNotHasKey( 'per_stock', get_user_meta( $this->user, 'perflabels_prefs', true ) );
	}

	public function test_gs1128_survives(): void {
		Settings::save_prefs( $this->user, array( 'type' => 'gs1128' ) );
		$this->assertSame( 'gs1128', Settings::prefs( $this->user )['type'] );
	}

	public function test_code39_and_its_capitals_box_survive_and_unknown_types_fall_back(): void {
		Settings::save_prefs(
			$this->user,
			array(
				'type'        => 'code39',
				'code39_caps' => true,
			)
		);
		$prefs = Settings::prefs( $this->user );
		$this->assertSame( 'code39', $prefs['type'] );
		$this->assertTrue( $prefs['code39_caps'] );
		Settings::save_prefs( $this->user, array( 'type' => 'code93' ) );
		$this->assertSame( 'code128', Settings::prefs( $this->user )['type'] );
		$this->assertFalse( Settings::prefs( $this->user )['code39_caps'] );
	}

	public function test_upca_survives_a_save_and_reload(): void {
		Settings::save_prefs( $this->user, array( 'type' => 'upca' ) );
		$this->assertSame( 'upca', Settings::prefs( $this->user )['type'] );
	}

	public function test_a_layout_no_longer_in_the_table_gives_the_default(): void {
		$stored           = $this->defaults();
		$stored['layout'] = 'gone';
		$stored['type']   = 'bogus';
		update_user_meta( $this->user, 'perflabels_prefs', $stored );
		$this->assertSame( $this->defaults(), Settings::prefs( $this->user ) );
	}
}
