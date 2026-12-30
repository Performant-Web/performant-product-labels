<?php
/**
 * No screen or request makes an outbound HTTP request (SPEC §12 and §13: External requests: none).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Admin\BulkAction;
use Performant\ProductLabels\Admin\Diagnostics;
use Performant\ProductLabels\Admin\Picker;
use Performant\ProductLabels\Admin\Settings;
use Performant\ProductLabels\Layouts\Table;
use Performant\ProductLabels\Print\Calibration;
use Performant\ProductLabels\Print\Page;
use WC_Product_Simple;
use WP_Error;
use WP_UnitTestCase;

/**
 * Records every call to the WordPress HTTP API while each screen runs; the record must stay empty.
 */
class NoRequestTest extends WP_UnitTestCase {

	/**
	 * URLs the HTTP API was asked for.
	 *
	 * @var string[]
	 */
	private array $requested = array();

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		\WC_Install::create_roles();
		wp_roles()->for_site();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Refuses every request and records its URL, so nothing leaves the test.
	 *
	 * @param mixed  $preempt Filter value, unused.
	 * @param array  $args    Request arguments, unused.
	 * @param string $url     The URL requested.
	 * @return WP_Error
	 */
	public function record( $preempt, $args, $url ) {
		$this->requested[] = (string) $url;
		return new WP_Error( 'perflabels_no_request', 'Outbound request blocked by NoRequestTest.' );
	}

	private function product(): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'No request' );
		$product->set_sku( 'NR-1' );
		$product->set_regular_price( '9.99' );
		return $product->save();
	}

	/**
	 * Runs a callback and returns what it echoed.
	 *
	 * @param callable $render The code that echoes.
	 */
	private function echoed( callable $render ): string {
		ob_start();
		$render();
		return (string) ob_get_clean();
	}

	public function test_no_screen_or_request_makes_an_outbound_request(): void {
		$id = $this->product();
		add_filter( 'pre_http_request', array( $this, 'record' ), 10, 3 );
		try {
			$this->echoed(
				static function () use ( $id ) {
					$_GET = array( 'ids' => (string) $id );
					Picker::render();
					Diagnostics::render();
					Settings::render_offsets( 'a4-3x8' );
				}
			);
			$this->echoed(
				static function () {
					Calibration::render( Table::get( 'a4-3x8' ), 0.0, 0.0 );
				}
			);
			foreach ( array( 'code128', 'ean13', 'upca', 'code39', 'gs1128' ) as $type ) {
				Page::response(
					array(
						'_wpnonce' => wp_create_nonce( Page::ACTION ),
						'layout'   => 'a4-3x8',
						'picks'    => array( $id => 1 ),
						'type'     => $type,
						'source'   => 'sku',
						'price'    => '1',
					)
				);
			}
			Calibration::response(
				array(
					'_wpnonce' => wp_create_nonce( Calibration::ACTION ),
					'layout'   => 'a4-3x8',
				)
			);
			Settings::response(
				array(
					'_wpnonce' => wp_create_nonce( Settings::ACTION ),
					'layout'   => 'a4-3x8',
					'x'        => '1.5',
					'y'        => '-0.5',
				)
			);
			BulkAction::handle( 'edit.php', BulkAction::ACTION, array( $id ) );
			Diagnostics::debug_information( array() );
			Diagnostics::text();
		} finally {
			remove_filter( 'pre_http_request', array( $this, 'record' ), 10 );
		}
		$this->assertSame( array(), $this->requested );
	}
}
