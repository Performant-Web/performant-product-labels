<?php
/**
 * Tests for Admin\LayoutEditor.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Admin\LayoutEditor;
use Performant\ProductLabels\Layouts\Custom;
use Performant\ProductLabels\Layouts\Table;
use WP_UnitTestCase;

/**
 * The two actions' checks and outcomes, and the section's output.
 */
class LayoutEditorTest extends WP_UnitTestCase {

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
	 * A valid form submission.
	 *
	 * @param string $name Name.
	 * @return array<string,mixed>
	 */
	private function size( string $name = 'Tag 70x40' ): array {
		return array(
			'label'       => $name,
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
		);
	}

	/**
	 * A POST with the nonce for an action.
	 *
	 * @param string              $action Action.
	 * @param array<string,mixed> $fields Fields.
	 * @return array<string,mixed>
	 */
	private function post( string $action, array $fields = array() ): array {
		return array_merge( array( '_wpnonce' => wp_create_nonce( $action ) ), $fields );
	}

	public function test_refusals_for_both_actions(): void {
		foreach ( array( LayoutEditor::SAVE, LayoutEditor::DELETE ) as $action ) {
			$this->as_role( 'subscriber' );
			$this->assertSame( 403, LayoutEditor::response( $this->post( $action, $this->size() ), $action )['status'] );
			$this->as_role( 'shop_manager' );
			$this->assertSame( 403, LayoutEditor::response( $this->size(), $action )['status'], 'no nonce' );
			$foreign = wp_create_nonce( LayoutEditor::SAVE === $action ? LayoutEditor::DELETE : LayoutEditor::SAVE );
			$this->assertSame( 403, LayoutEditor::response( array( '_wpnonce' => $foreign ) + $this->size(), $action )['status'], 'foreign nonce' );
		}
		$this->assertSame( array(), Custom::rows() );
	}

	public function test_valid_size_is_saved_by_both_roles_and_edit_keeps_the_id(): void {
		foreach ( array( 'administrator', 'shop_manager' ) as $role ) {
			$this->as_role( $role );
			$out = LayoutEditor::response( $this->post( LayoutEditor::SAVE, $this->size( "Size $role" ) ), LayoutEditor::SAVE );
			$this->assertSame( 302, $out['status'] );
			$this->assertStringContainsString( 'perflabels_notice=layout_saved', $out['body'] );
		}
		$this->assertCount( 2, Custom::rows() );
		$this->assertNotNull( Table::get( 'custom-1' ) );

		$out = LayoutEditor::response( $this->post( LayoutEditor::SAVE, array( 'id' => 'custom-1' ) + $this->size( 'Renamed' ) ), LayoutEditor::SAVE );
		$this->assertSame( 302, $out['status'] );
		$this->assertSame( 'Renamed', Table::get( 'custom-1' )['label'] );
		$this->assertCount( 2, Custom::rows() );
	}

	public function test_invalid_size_redirects_with_the_values_and_stores_nothing(): void {
		$this->as_role( 'administrator' );
		$bad = array( 'cell_w' => '500' ) + $this->size( 'Too wide' );
		$out = LayoutEditor::response( $this->post( LayoutEditor::SAVE, $bad ), LayoutEditor::SAVE );
		$this->assertSame( 302, $out['status'] );
		$this->assertStringContainsString( 'perflabels_notice=layout_invalid', $out['body'] );
		$this->assertStringContainsString( 'cell_w=500', $out['body'] );
		$this->assertStringContainsString( 'label=Too%20wide', $out['body'] );
		$this->assertSame( array(), Custom::rows() );
	}

	public function test_the_twenty_first_is_refused(): void {
		$this->as_role( 'administrator' );
		for ( $i = 1; $i <= 20; $i++ ) {
			Custom::save( $this->size( "S$i" ) );
		}
		$out = LayoutEditor::response( $this->post( LayoutEditor::SAVE, $this->size( 'S21' ) ), LayoutEditor::SAVE );
		$this->assertStringContainsString( 'perflabels_notice=layout_full', $out['body'] );
		$this->assertCount( 20, Custom::rows() );
	}

	public function test_delete_removes_a_custom_row_and_refuses_built_in_or_unknown(): void {
		$this->as_role( 'administrator' );
		Custom::save( $this->size() );
		$out = LayoutEditor::response( $this->post( LayoutEditor::DELETE, array( 'id' => 'custom-1' ) ), LayoutEditor::DELETE );
		$this->assertSame( 302, $out['status'] );
		$this->assertStringContainsString( 'layout_deleted', $out['body'] );
		$this->assertSame( array(), Custom::rows() );
		foreach ( array( Table::DEFAULT, 'custom-9', '' ) as $id ) {
			$this->assertSame( 400, LayoutEditor::response( $this->post( LayoutEditor::DELETE, array( 'id' => $id ) ), LayoutEditor::DELETE )['status'] );
		}
		$this->assertSame( 400, LayoutEditor::response( $this->post( LayoutEditor::SAVE, array( 'id' => 'custom-9' ) + $this->size() ), LayoutEditor::SAVE )['status'] );
	}

	private function html(): string {
		ob_start();
		LayoutEditor::render();
		return (string) ob_get_clean();
	}

	public function test_render_hides_the_section_without_manage_woocommerce(): void {
		$this->as_role( 'editor' );
		wp_get_current_user()->add_cap( 'edit_products' );
		$this->assertSame( '', $this->html() );
	}

	public function test_render_shows_the_empty_state_then_rows_in_creation_order(): void {
		$this->as_role( 'administrator' );
		$this->assertStringContainsString( 'No custom sheet sizes yet.', $this->html() );
		Custom::save( $this->size( 'Zebra' ) );
		Custom::save( $this->size( 'Alpha & "Co"' ) );
		$html = $this->html();
		$this->assertStringNotContainsString( 'No custom sheet sizes yet.', $html );
		$this->assertLessThan( strpos( $html, 'Alpha &amp; &quot;Co&quot;' ), strpos( $html, 'Zebra' ) );
		$this->assertStringNotContainsString( 'Alpha & "Co"', $html );
		$this->assertStringContainsString( 'Add sheet size', $html );
	}
}
