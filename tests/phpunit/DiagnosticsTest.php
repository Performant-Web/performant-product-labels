<?php
/**
 * Tests for Admin\Diagnostics: the Copy diagnostics facts and block.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Admin\Diagnostics;
use Performant\ProductLabels\Admin\Picker;
use Performant\ProductLabels\Admin\Settings;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Facts, privacy of the text, Site Health section and who sees the block.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		\WC_Install::create_roles();
		wp_roles()->for_site();
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	public function test_facts_hold_each_item() {
		$facts = Diagnostics::facts();
		foreach ( array( 'Plugin version', 'WordPress', 'PHP', 'Database', 'Web server', 'WooCommerce', 'Multisite', 'Home URL', 'Layouts', 'Layout rows ignored', 'Label cap', 'GTIN source available', 'Active plugins', 'Theme' ) as $key ) {
			$this->assertArrayHasKey( $key, $facts );
		}
		$this->assertSame( PERFLABELS_VERSION, $facts['Plugin version'] );
		$this->assertStringStartsWith( '8 (a4-3x8', $facts['Layouts'] );
	}

	public function test_layout_filter_rows_are_counted() {
		add_filter(
			'perflabels_layouts',
			static function ( $rows ) {
				$rows[] = array_merge( $rows[0], array( 'id' => 'extra' ) );
				$rows[] = array( 'id' => 'broken' );
				return $rows;
			}
		);
		$facts = Diagnostics::facts();
		$this->assertStringStartsWith( '9 (', $facts['Layouts'] );
		$this->assertSame( '1', $facts['Layout rows ignored'] );
	}

	public function test_label_cap_has_its_ceiling() {
		add_filter( 'perflabels_max_labels', static fn() => 5000 );
		$this->assertSame( '2000', Diagnostics::facts()['Label cap'] );
	}

	public function test_layouts_with_an_image_counts_only_existing_images() {
		$image = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/png',
				'file'           => 'logo.png',
			)
		);
		$gone  = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/png',
				'file'           => 'logo.png',
			)
		);
		update_option(
			'perflabels_logos',
			array(
				'a4-3x8' => $image,
				'a4-2x7' => $gone,
			),
			false
		);
		$this->assertSame( '2', Diagnostics::facts()['Layouts with an image'] );
		wp_delete_attachment( $gone, true );
		$this->assertSame( '1', Diagnostics::facts()['Layouts with an image'] );
	}

	public function test_offsets_show_per_layout() {
		$stored = array(
			'a4-3x8' => array(
				'x' => 1.5,
				'y' => -0.5,
			),
		);
		update_option( Settings::OFFSETS_OPTION, $stored );
		$this->assertSame( '1.5, -0.5 mm', Diagnostics::facts()['Offset a4-3x8'] );
	}

	public function test_text_leaks_no_user_or_product_data() {
		$user = self::factory()->user->create( array( 'user_email' => 'secret.person@example.org' ) );
		wp_set_current_user( $user );
		$product = new WC_Product_Simple();
		$product->set_name( 'Zebra Widget' );
		$product->set_sku( 'ZEB-123' );
		$product->save();
		$text = Diagnostics::text();
		foreach ( array( 'secret.person@example.org', 'Zebra Widget', 'ZEB-123' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $text );
		}
		$this->assertMatchesRegularExpression( '/^Home URL: https?:\/\/[^\/\s]+$/m', $text );
	}

	public function test_site_health_section_has_the_same_keys() {
		Diagnostics::register();
		$info   = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
		$fields = $info[ Diagnostics::SECTION ]['fields'];
		$this->assertSame( 'Performant Product Labels for WooCommerce', $info[ Diagnostics::SECTION ]['label'] );
		$this->assertCount( count( Diagnostics::facts() ), $fields );
		foreach ( Diagnostics::facts() as $label => $value ) {
			$this->assertSame( $value, $fields[ sanitize_key( $label ) ]['value'] );
		}
	}

	private function screen_html(): string {
		ob_start();
		Picker::render();
		return (string) ob_get_clean();
	}

	public function test_shop_manager_sees_the_block() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$html = $this->screen_html();
		$this->assertStringContainsString( 'Copy diagnostics', $html );
		$this->assertStringContainsString( 'Plugin version: ', $html );
	}

	public function test_edit_products_without_manage_woocommerce_does_not() {
		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_user_by( 'id', $user )->add_cap( 'edit_products' );
		wp_set_current_user( $user );
		$this->assertStringNotContainsString( 'Copy diagnostics', $this->screen_html() );
	}

	public function test_screen_stays_within_the_query_budget() {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		wp_cache_flush();
		$before = $wpdb->num_queries;
		$this->screen_html();
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
	}
}
