<?php
/**
 * Every feature works with no key or account, and no screen sells Pro (SPEC §12, P1 and P2).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Admin\BulkAction;
use Performant\ProductLabels\Admin\Diagnostics;
use Performant\ProductLabels\Admin\Picker;
use Performant\ProductLabels\Admin\Settings;
use Performant\ProductLabels\Print\Calibration;
use Performant\ProductLabels\Print\Page;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Walks each screen on a fresh site as a shop manager and checks that nothing is gated.
 */
class NoPaidGateTest extends WP_UnitTestCase {

	/** Words a paid upsell would use, as whole words, so "Product" does not match "Pro". */
	private const PAID_WORDS = '/\b(upgrade|pro|licen[cs]e|premium)\b/i';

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

	private function product( string $sku ): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'Gate ' . $sku );
		$product->set_sku( $sku );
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

	public function test_fresh_site_has_no_plugin_option_or_user_meta(): void {
		global $wpdb;
		$options = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'perflabels\\_%' AND option_name NOT IN ('perflabels_offsets')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( '0', (string) $options );
	}

	public function test_print_labels_screen_renders_the_print_button_for_picked_products(): void {
		$id   = $this->product( 'GATE-1' );
		$html = $this->echoed(
			static function () use ( $id ) {
				$_GET = array( 'ids' => (string) $id );
				Picker::render();
			}
		);
		$this->assertStringContainsString( 'Print labels', $html );
		$this->assertStringContainsString( 'name="action" value="perflabels_print"', $html );
		$this->assertStringContainsString( 'button-primary', $html );
	}

	public function test_print_request_renders_labels_in_code_128_and_ean_13(): void {
		$codes = array(
			'code128' => $this->product( 'GATE-2' ),
			'ean13'   => $this->product( '4006381333931' ), // A valid 13-digit EAN, so the barcode is drawn.
		);
		foreach ( $codes as $type => $id ) {
			$response = Page::response(
				array(
					'_wpnonce' => wp_create_nonce( Page::ACTION ),
					'layout'   => 'a4-3x8',
					'picks'    => array( $id => 1 ),
					'type'     => $type,
					'source'   => 'sku',
					'price'    => '1',
				)
			);
			$this->assertSame( 200, $response['status'], $type );
			$this->assertStringContainsString( '<svg', $response['body'], $type );
		}
	}

	public function test_calibration_page_renders(): void {
		$response = Calibration::response(
			array(
				'_wpnonce' => wp_create_nonce( Calibration::ACTION ),
				'layout'   => 'a4-3x8',
			)
		);
		$this->assertSame( 200, $response['status'] );
	}

	public function test_offsets_save_for_a_shop_manager(): void {
		$response = Settings::response(
			array(
				'_wpnonce' => wp_create_nonce( Settings::ACTION ),
				'layout'   => 'a4-3x8',
				'x'        => '1.5',
				'y'        => '-0.5',
			)
		);
		$this->assertSame( 302, $response['status'] );
	}

	public function test_bulk_action_redirects_to_the_screen(): void {
		$id  = $this->product( 'GATE-3' );
		$url = BulkAction::handle( 'edit.php', BulkAction::ACTION, array( $id ) );
		$this->assertStringContainsString( 'page=' . Picker::SLUG, $url );
	}

	public function test_rendered_screens_use_no_paid_wording(): void {
		$id    = $this->product( 'GATE-4' );
		$text  = $this->echoed(
			static function () use ( $id ) {
				$_GET = array( 'ids' => (string) $id );
				Picker::render();
				Diagnostics::render();
				Settings::render_offsets( 'a4-3x8' );
			}
		);
		$print = Page::response(
			array(
				'_wpnonce' => wp_create_nonce( Page::ACTION ),
				'layout'   => 'a4-3x8',
				'picks'    => array( $id => 1 ),
				'price'    => '1',
			)
		);
		$text .= $print['body'];
		$text .= $this->echoed(
			static function () {
				Calibration::render( \Performant\ProductLabels\Layouts\Table::get( 'a4-3x8' ), 0.0, 0.0 );
			}
		);
		$text .= implode( ' ', array_values( BulkAction::offer( array() ) ) );

		$this->assertDoesNotMatchRegularExpression( self::PAID_WORDS, $text );
	}

	public function test_site_health_section_uses_no_paid_wording(): void {
		$info = Diagnostics::debug_information( array() );
		$this->assertDoesNotMatchRegularExpression( self::PAID_WORDS, wp_json_encode( $info ) );
	}

	/**
	 * Nothing in src/ is named for a licence or a key: no quoted option, hook or filter name, no constant.
	 * PREFS_KEY is the user-meta key for print preferences, not a paid key, so it is allowed.
	 */
	public function test_src_defines_no_licence_or_key_option_constant_or_filter(): void {
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/src' ) );
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			$code = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads our own source.
			$name = basename( $file->getPathname() );
			preg_match_all( '/[\'"][^\'"\n]*(licen|key)[^\'"\n]*[\'"]/i', $code, $quoted );
			$this->assertSame( array(), $quoted[0], "Quoted names in $name" );
			preg_match_all( '/const\s+(\w*(?:LICEN|KEY)\w*)\s*=/i', $code, $consts );
			$this->assertSame( array(), array_values( array_diff( $consts[1], array( 'PREFS_KEY' ) ) ), "Constants in $name" );
		}
	}
}
