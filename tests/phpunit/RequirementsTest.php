<?php
/**
 * Requirement checks: PHP 8.0+ and WordPress 6.8+ (DECISIONS.md row 29), WooCommerce 11.2+ (SPEC §14).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Plugin;
use Performant\ProductLabels\Requirements;
use WP_UnitTestCase;

/**
 * Covers Requirements::unmet().
 */
class RequirementsTest extends WP_UnitTestCase {

	public function test_minimums_match_the_spec() {
		$this->assertSame( '8.0', Requirements::MIN_PHP );
		$this->assertSame( '6.8', Requirements::MIN_WP );
	}

	public function test_supported_versions_have_no_unmet_requirements() {
		$this->assertSame( array(), Requirements::unmet( '8.0.0', '6.8' ) );
		$this->assertSame( array(), Requirements::unmet( '8.5.1', '7.2-alpha-61000' ) );
	}

	public function test_old_php_is_reported() {
		$unmet = Requirements::unmet( '7.4.33', '6.8' );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( '8.0', $unmet[0] );
	}

	public function test_old_wordpress_is_reported() {
		$unmet = Requirements::unmet( '8.3.0', '6.7.2' );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( '6.8', $unmet[0] );
	}

	public function test_both_old_are_both_reported() {
		$this->assertCount( 2, Requirements::unmet( '7.4.0', '6.5' ) );
	}

	public function test_are_met_agrees_with_unmet() {
		$this->assertTrue( Requirements::are_met( '8.0.0', '6.8-RC1' ) );
		$this->assertFalse( Requirements::are_met( '7.4.33', '6.8' ) );
		$this->assertFalse( Requirements::are_met( '8.3.0', '6.7.2' ) );
	}

	public function test_plugin_header_matches_the_minimums() {
		$data = get_plugin_data( PERFLABELS_FILE, false, false );
		$this->assertSame( Requirements::MIN_PHP, $data['RequiresPHP'] );
		$this->assertSame( Requirements::MIN_WP, $data['RequiresWP'] );
	}

	public function test_min_wc_matches_the_header() {
		$data = get_file_data( PERFLABELS_FILE, array( 'wc' => 'WC requires at least' ) );
		$this->assertSame( Requirements::MIN_WC, $data['wc'] );
		$this->assertSame( '11.2', Requirements::MIN_WC );
	}

	public function test_missing_woocommerce_is_reported() {
		$this->assertSame(
			array( 'Performant Product Labels for WooCommerce needs WooCommerce. Install and activate WooCommerce to print labels.' ),
			Requirements::wc_unmet( null )
		);
	}

	public function test_old_woocommerce_is_reported_with_both_versions() {
		$this->assertSame(
			array( 'Performant Product Labels for WooCommerce needs WooCommerce 11.2 or newer; this site runs 11.1.0.' ),
			Requirements::wc_unmet( '11.1.0' )
		);
	}

	public function test_supported_woocommerce_passes() {
		$this->assertSame( array(), Requirements::wc_unmet( '11.2.0' ) );
		$this->assertSame( array(), Requirements::wc_unmet( '11.3.0' ) );
		$this->assertSame( array(), Requirements::wc_unmet( '11.2.0-rc.1' ) );
	}

	public function test_unmet_woocommerce_stops_the_boot_before_perflabels_loaded() {
		$booted = new \ReflectionProperty( Plugin::class, 'booted' );
		$booted->setAccessible( true );
		$was = $booted->getValue();
		$booted->setValue( null, false );
		$before = did_action( 'perflabels_loaded' );

		Plugin::start( '11.1.0' );
		$fired  = did_action( 'perflabels_loaded' ) - $before;
		$hooked = has_action( 'admin_notices', array( Requirements::class, 'render_wc_notice' ) );
		Plugin::start( null );
		$fired += did_action( 'perflabels_loaded' ) - $before;

		$booted->setValue( null, $was );
		remove_action( 'admin_notices', array( Requirements::class, 'render_wc_notice' ) );
		$this->assertSame( 0, $fired );
		$this->assertNotFalse( $hooked );
	}
}
