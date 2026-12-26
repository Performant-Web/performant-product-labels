<?php
/**
 * Tests for Admin\BulkAction: the "Print labels" bulk action on the product list.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Admin\BulkAction;
use Performant\ProductLabels\Admin\Picker;
use WP_UnitTestCase;

/**
 * Offers the action, and turns its submission into a redirect to the Print labels screen.
 */
class BulkActionTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		\WC_Install::create_roles();
		wp_roles()->for_site();
		BulkAction::register();
	}

	public function tear_down() {
		remove_all_filters( 'bulk_actions-edit-product' );
		remove_all_filters( 'handle_bulk_actions-edit-product' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/** The bulk actions the product list would show to the current user. */
	private function offered(): array {
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook name.
		return apply_filters( 'bulk_actions-edit-product', array( 'trash' => 'Move to Trash' ) );
	}

	/**
	 * The ids parameter of a redirect URL.
	 *
	 * @param string $url The redirect URL.
	 */
	private function ids_in( string $url ): string {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		return $query['ids'] ?? '';
	}

	public function test_administrator_sees_print_labels() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertArrayHasKey( 'perflabels_print', $this->offered() );
		$this->assertSame( 'Print labels', $this->offered()['perflabels_print'] );
	}

	public function test_shop_manager_sees_print_labels() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertArrayHasKey( 'perflabels_print', $this->offered() );
	}

	public function test_user_without_edit_products_does_not_see_print_labels() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertArrayNotHasKey( 'perflabels_print', $this->offered() );
		$this->assertArrayHasKey( 'trash', $this->offered() );
	}

	public function test_submission_redirects_to_the_screen_with_deduplicated_ids_in_order() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$redirect = admin_url( 'edit.php?post_type=product' );
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook name.
		$url = apply_filters( 'handle_bulk_actions-edit-product', $redirect, 'perflabels_print', array( 12, 7, 12, 9 ) );

		$this->assertStringStartsWith( admin_url( 'admin.php' ), $url );
		$this->assertStringContainsString( 'page=' . Picker::SLUG, $url );
		$this->assertSame( '12,7,9', $this->ids_in( $url ) );
	}

	public function test_submission_without_edit_products_returns_the_redirect_unchanged() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$redirect = admin_url( 'edit.php?post_type=product' );
		$this->assertSame( $redirect, BulkAction::handle( $redirect, 'perflabels_print', array( 12 ) ) );
	}

	public function test_another_action_returns_the_redirect_unchanged() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$redirect = admin_url( 'edit.php?post_type=product' );
		$this->assertSame( $redirect, BulkAction::handle( $redirect, 'trash', array( 12, 7 ) ) );
	}

	public function test_offering_the_action_runs_no_queries() {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$before = $wpdb->num_queries;
		$this->offered();
		$this->assertSame( $before, $wpdb->num_queries );
	}
}
