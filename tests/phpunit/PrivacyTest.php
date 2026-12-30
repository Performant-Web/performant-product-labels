<?php
/**
 * Tests for the personal-data exporter, eraser and privacy-policy text (SPEC §13).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Admin\Settings;
use Performant\ProductLabels\Privacy;
use WP_UnitTestCase;

/**
 * Export, erase and registration of the per-user print preferences.
 */
class PrivacyTest extends WP_UnitTestCase {

	private function user_with_prefs( string $email ): int {
		$user = self::factory()->user->create( array( 'user_email' => $email ) );
		Settings::save_prefs(
			$user,
			array(
				'layout'      => 'a4-2x7',
				'price'       => true,
				'type'        => 'ean13',
				'source'      => 'gtin',
				'check_digit' => true,
			)
		);
		return $user;
	}

	public function test_a_user_with_prefs_exports_one_readable_item(): void {
		$this->user_with_prefs( 'prefs@example.com' );

		$result = Privacy::export( 'prefs@example.com' );

		$this->assertTrue( $result['done'] );
		$this->assertCount( 1, $result['data'] );
		$item = $result['data'][0];
		$this->assertSame( 'perflabels-prefs', $item['group_id'] );
		$this->assertSame( 'Label printing preferences', $item['group_label'] );
		$this->assertSame(
			array(
				array(
					'name'  => 'Layout',
					'value' => 'A4, 2 × 7 (99.1 × 38.1 mm)',
				),
				array(
					'name'  => 'Show price',
					'value' => 'Yes',
				),
				array(
					'name'  => 'Barcode type',
					'value' => 'EAN-13',
				),
				array(
					'name'  => 'Barcode source',
					'value' => 'GTIN',
				),
				array(
					'name'  => 'Add the check digit',
					'value' => 'Yes',
				),
				array(
					'name'  => 'Use capitals for Code 39',
					'value' => 'No',
				),
			),
			$item['data']
		);
	}

	public function test_the_export_shows_upca(): void {
		$user = self::factory()->user->create( array( 'user_email' => 'upca@example.com' ) );
		Settings::save_prefs( $user, array( 'type' => 'upca' ) );
		$this->assertContains(
			array(
				'name'  => 'Barcode type',
				'value' => 'UPC-A',
			),
			Privacy::export( 'upca@example.com' )['data'][0]['data']
		);
	}

	public function test_the_export_names_gs1128(): void {
		$user = self::factory()->user->create( array( 'user_email' => 'gs1@example.com' ) );
		Settings::save_prefs( $user, array( 'type' => 'gs1128' ) );
		$this->assertContains(
			array(
				'name'  => 'Barcode type',
				'value' => 'GS1-128',
			),
			Privacy::export( 'gs1@example.com' )['data'][0]['data']
		);
	}

	public function test_the_export_names_code39_and_its_capitals_box(): void {
		$user = self::factory()->user->create( array( 'user_email' => 'c39@example.com' ) );
		Settings::save_prefs(
			$user,
			array(
				'type'        => 'code39',
				'code39_caps' => true,
			)
		);
		$data = Privacy::export( 'c39@example.com' )['data'][0]['data'];
		$this->assertContains(
			array(
				'name'  => 'Barcode type',
				'value' => 'Code 39',
			),
			$data
		);
		$this->assertContains(
			array(
				'name'  => 'Use capitals for Code 39',
				'value' => 'Yes',
			),
			$data
		);
	}

	public function test_a_user_without_prefs_and_an_unknown_email_export_nothing(): void {
		self::factory()->user->create( array( 'user_email' => 'none@example.com' ) );

		foreach ( array( 'none@example.com', 'nobody@example.com' ) as $email ) {
			$result = Privacy::export( $email );
			$this->assertSame( array(), $result['data'], $email );
			$this->assertTrue( $result['done'], $email );
		}
	}

	public function test_erasing_removes_only_that_users_prefs(): void {
		$user  = $this->user_with_prefs( 'erase@example.com' );
		$other = $this->user_with_prefs( 'keep@example.com' );

		$first = Privacy::erase( 'erase@example.com' );

		$this->assertTrue( $first['items_removed'] );
		$this->assertFalse( $first['items_retained'] );
		$this->assertSame( array(), $first['messages'] );
		$this->assertTrue( $first['done'] );
		$this->assertSame( '', get_user_meta( $user, Settings::PREFS_KEY, true ) );
		$this->assertIsArray( get_user_meta( $other, Settings::PREFS_KEY, true ) );

		$again = Privacy::erase( 'erase@example.com' );
		$this->assertFalse( $again['items_removed'] );
		$this->assertTrue( $again['done'] );

		$unknown = Privacy::erase( 'nobody@example.com' );
		$this->assertFalse( $unknown['items_removed'] );
		$this->assertTrue( $unknown['done'] );
	}

	public function test_the_exporter_and_eraser_are_registered(): void {
		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook.
		$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook.

		$this->assertSame( 'Label printing preferences', $exporters['performant-product-labels']['exporter_friendly_name'] );
		$this->assertSame( array( Privacy::class, 'export' ), $exporters['performant-product-labels']['callback'] );
		$this->assertSame( array( Privacy::class, 'erase' ), $erasers['performant-product-labels']['callback'] );
	}

	public function test_the_policy_text_is_added_on_admin_init(): void {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';

		$this->assertNotFalse( has_action( 'admin_init', array( Privacy::class, 'add_policy_text' ) ) );

		// Core accepts policy text only in admin, during admin_init; run our callback alone there.
		set_current_screen( 'dashboard' );
		remove_all_actions( 'admin_init' );
		add_action( 'admin_init', array( Privacy::class, 'add_policy_text' ) );
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook.

		$texts = wp_list_pluck( \WP_Privacy_Policy_Content::get_suggested_policy_text(), 'policy_text', 'plugin_name' );
		$this->assertArrayHasKey( 'Performant Product Labels for WooCommerce', $texts );
		$this->assertStringContainsString( 'sends nothing off the site', $texts['Performant Product Labels for WooCommerce'] );
	}
}
