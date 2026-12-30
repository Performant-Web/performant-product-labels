<?php
/**
 * Tests for Admin\Logo.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Admin\Logo;
use Performant\ProductLabels\Layouts\Custom;
use WP_UnitTestCase;

/**
 * The action's checks and outcomes, the stored option and the script's scope.
 */
class LogoTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( class_exists( 'WC_Install' ) ) {
			\WC_Install::create_roles();
			wp_roles()->for_site();
		}
	}

	private function as_role( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * A POST with the nonce.
	 *
	 * @param array<string,mixed> $fields Fields.
	 * @return array<string,mixed>
	 */
	private function post( array $fields ): array {
		return array_merge( array( '_wpnonce' => wp_create_nonce( Logo::ACTION ) ), $fields );
	}

	private function image(): int {
		return self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/png',
				'file'           => 'logo.png',
			)
		);
	}

	public function test_refusals(): void {
		$fields = array(
			'layout'        => 'a4-3x8',
			'attachment_id' => (string) $this->image(),
		);
		$this->as_role( 'subscriber' );
		$this->assertSame( 403, Logo::response( $this->post( $fields ) )['status'] );
		$this->as_role( 'shop_manager' );
		$this->assertSame( 403, Logo::response( $fields )['status'], 'no nonce' );
		$this->assertSame( 403, Logo::response( array( '_wpnonce' => wp_create_nonce( 'other' ) ) + $fields )['status'], 'foreign nonce' );
		$this->assertSame( 400, Logo::response( $this->post( array( 'layout' => 'nope' ) + $fields ) )['status'] );
		$this->assertFalse( get_option( Logo::OPTION, false ) );
	}

	public function test_invalid_attachments_store_nothing(): void {
		$this->as_role( 'shop_manager' );
		$pdf = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'application/pdf',
				'file'           => 'doc.pdf',
			)
		);
		foreach ( array( '999999', (string) $pdf, 'abc' ) as $id ) {
			$out = Logo::response(
				$this->post(
					array(
						'layout'        => 'a4-3x8',
						'attachment_id' => $id,
					)
				)
			);
			$this->assertStringContainsString( 'perflabels_notice=logo_invalid', $out['body'] );
		}
		$this->assertFalse( get_option( Logo::OPTION, false ) );
	}

	public function test_save_and_remove_for_builtin_and_custom_layouts(): void {
		$this->as_role( 'shop_manager' );
		$saved = Custom::save(
			array(
				'label'       => 'Tag',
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
		$this->assertTrue( $saved['ok'] );
		$a = $this->image();
		$b = $this->image();
		foreach ( array(
			'a4-3x8'     => $a,
			$saved['id'] => $b,
		) as $layout => $id ) {
			$out = Logo::response(
				$this->post(
					array(
						'layout'        => $layout,
						'attachment_id' => (string) $id,
					)
				)
			);
			$this->assertStringContainsString( 'perflabels_notice=logo_saved', $out['body'] );
			$this->assertSame( $id, Logo::id( $layout ) );
		}
		$this->assertSame( 0, (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->options} WHERE option_name = %s AND autoload IN ('yes','on','auto-on','auto')", Logo::OPTION ) ), 'not autoloaded' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( array( 'a4-3x8', $saved['id'] ) as $layout ) {
			$request = $this->post(
				array(
					'layout' => $layout,
					'remove' => '1',
				)
			);
			$out     = Logo::response( $request );
			$this->assertStringContainsString( 'perflabels_notice=logo_removed', $out['body'] );
		}
		$this->assertFalse( get_option( Logo::OPTION, false ) );
	}

	public function test_a_deleted_attachment_counts_as_no_image(): void {
		$id = $this->image();
		update_option( Logo::OPTION, array( 'a4-3x8' => $id ), false );
		$this->assertSame( $id, Logo::id( 'a4-3x8' ) );
		wp_delete_attachment( $id, true );
		$this->assertSame( 0, Logo::id( 'a4-3x8' ) );
	}

	public function test_script_only_on_the_print_screen_for_shop_managers(): void {
		$this->as_role( 'shop_manager' );
		Logo::enqueue( 'edit.php' );
		$this->assertFalse( wp_script_is( 'perflabels-logo-picker', 'enqueued' ) );
		Logo::enqueue( 'woocommerce_page_perflabels' );
		$this->assertTrue( wp_script_is( 'perflabels-logo-picker', 'enqueued' ) );

		wp_dequeue_script( 'perflabels-logo-picker' );
		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_user_by( 'id', $user )->add_cap( 'edit_products' );
		wp_set_current_user( $user );
		Logo::enqueue( 'woocommerce_page_perflabels' );
		$this->assertFalse( wp_script_is( 'perflabels-logo-picker', 'enqueued' ) );
	}
}
