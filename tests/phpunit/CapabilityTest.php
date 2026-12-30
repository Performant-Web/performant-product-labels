<?php
/**
 * Tests for who may print.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Print\Page;
use WP_UnitTestCase;

/**
 * Capability, nonce and argument checks of the print request.
 */
class CapabilityTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( class_exists( 'WC_Install' ) ) {
			// The test suite resets roles; WooCommerce grants edit_products to shop managers and administrators.
			\WC_Install::create_roles();
			wp_roles()->for_site();
		}
	}

	/**
	 * A request, valid unless changed.
	 *
	 * @param array<string,mixed> $change Fields to replace.
	 * @return array<string,mixed>
	 */
	private function request( array $change = array() ): array {
		return array_merge(
			array(
				'_wpnonce' => wp_create_nonce( Page::ACTION ),
				'layout'   => 'a4-3x8',
				'picks'    => array( 1 => 1 ),
			),
			$change
		);
	}

	/**
	 * Runs handle() with the request and returns the status wp_die() was given.
	 *
	 * @param array<string,mixed> $post The POST fields.
	 */
	private function die_status( array $post ): int {
		$_POST   = $post;
		$status  = 0;
		$handler = static function () use ( &$status ) {
			return static function ( $message, $title, $args ) use ( &$status ) {
				$status = (int) ( $args['response'] ?? 500 );
				throw new \WPDieException( esc_html( (string) $message ) );
			};
		};
		add_filter( 'wp_die_handler', $handler );
		try {
			Page::handle();
		} catch ( \WPDieException $e ) {
			unset( $e );
		}
		remove_filter( 'wp_die_handler', $handler );
		$_POST = array();
		return $status;
	}

	public function test_subscriber_and_logged_out_get_403(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->die_status( $this->request() ) );
		$this->assertSame( 403, $this->die_status( $this->request( array( 'type' => 'code39' ) ) ) );
		$this->assertSame( 403, $this->die_status( $this->request( array( 'type' => 'upca' ) ) ) );
		$this->assertSame( 403, $this->die_status( $this->request( array( 'type' => 'gs1128' ) ) ) );
		wp_set_current_user( 0 );
		$this->assertSame( 403, $this->die_status( $this->request() ) );
	}

	public function test_missing_or_foreign_nonce_gets_403(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 403, $this->die_status( $this->request( array( '_wpnonce' => '' ) ) ) );
		$this->assertSame( 403, $this->die_status( $this->request( array( '_wpnonce' => wp_create_nonce( 'other' ) ) ) ) );
	}

	public function test_allowed_roles_get_200(): void {
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active (shop_manager needs it).' );
		}
		foreach ( array( 'shop_manager', 'administrator' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertSame( 200, Page::response( $this->request() )['status'], $role );
		}
	}

	public function test_bad_arguments_and_no_picks_get_400(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 400, $this->die_status( $this->request( array( 'layout' => 'nope' ) ) ) );
		$this->assertSame( 400, $this->die_status( $this->request( array( 'type' => 'qr' ) ) ) );
		$this->assertSame( 400, $this->die_status( $this->request( array( 'type' => 'code93' ) ) ) );
		$this->assertSame( 400, $this->die_status( $this->request( array( 'picks' => array() ) ) ) );
	}
}
