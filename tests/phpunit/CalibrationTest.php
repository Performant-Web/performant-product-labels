<?php
/**
 * Tests for Print\Calibration: the one-sheet outline page (SPEC F5).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use DOMXPath;
use Performant\ProductLabels\Layouts\Table;
use Performant\ProductLabels\Print\Calibration;
use Performant\ProductLabels\Print\Page;
use WP_UnitTestCase;
use WPDieException;

/**
 * Permissions, the nonce, the layout check, and the sheet's cells, rulers and corner marks.
 */
class CalibrationTest extends WP_UnitTestCase {

	/**
	 * Request fields for a valid, logged-in administrator, with any overrides.
	 *
	 * @param array<string,mixed> $fields Fields to replace.
	 * @return array<string,mixed>
	 */
	private function request( array $fields = array() ): array {
		return array_merge(
			array(
				'layout'   => 'a4-3x8',
				'_wpnonce' => wp_create_nonce( Calibration::ACTION ),
			),
			$fields
		);
	}

	private function sign_in_as_administrator(): void {
		$id   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user = get_user_by( 'id', $id );
		$user->add_cap( 'edit_products' );
		wp_set_current_user( $id );
	}

	/**
	 * The document for a layout, asserted to be a 200.
	 *
	 * @param string $layout Layout id.
	 */
	private function document( string $layout = 'a4-3x8' ): string {
		$this->sign_in_as_administrator();
		$response = Calibration::response( $this->request( array( 'layout' => $layout ) ) );
		$this->assertSame( 200, $response['status'] );
		return $response['body'];
	}

	private function xpath( string $html ): DOMXPath {
		$dom = new \DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		return new DOMXPath( $dom );
	}

	/**
	 * The style rule Print\Page writes for one cell, for comparison.
	 *
	 * @param string $css   Stylesheet text.
	 * @param int    $index Cell index from 0.
	 */
	private function rule_for_cell( string $css, int $index ): string {
		$this->assertSame( 1, preg_match( '/\.perflabels-cell\.c' . $index . '\{[^}]*\}/', $css, $match ) );
		return $match[0];
	}

	public function test_one_sheet_with_24_numbered_outlines_at_the_print_page_positions() {
		$body   = $this->document( 'a4-3x8' );
		$xpath  = $this->xpath( $body );
		$layout = Table::get( 'a4-3x8' );

		$this->assertSame( 1, $xpath->query( "//section[contains(concat(' ', @class, ' '), ' perflabels-sheet ')]" )->length );

		$cells = $xpath->query( "//div[contains(concat(' ', @class, ' '), ' perflabels-cal-cell ')]" );
		$this->assertSame( 24, $cells->length );

		$style = $xpath->query( '//style' )->item( 0 )->nodeValue;
		$page  = Page::css( $layout, 0.0, 0.0 );
		foreach ( range( 0, 23 ) as $i ) {
			$this->assertSame( (string) ( $i + 1 ), trim( $xpath->query( './/span', $cells->item( $i ) )->item( 0 )->textContent ) );
			$this->assertStringContainsString( $this->rule_for_cell( $page, $i ), $style );
		}
	}

	public function test_offsets_move_every_outline_by_those_millimetres() {
		update_option( 'perflabels_offsets', array( 'a4-3x8' => array( 1.5, -0.5 ) ) );
		try {
			$style = $this->xpath( $this->document( 'a4-3x8' ) )->query( '//style' )->item( 0 )->nodeValue;
		} finally {
			delete_option( 'perflabels_offsets' );
		}

		// margin_left is 9.75 mm and margin_top 11.30 mm for a4-3x8.
		$this->assertStringContainsString( '.perflabels-cell.c0{left:11.25mm;top:10.80mm;', $style );
		$this->assertStringContainsString( $this->rule_for_cell( Page::css( Table::get( 'a4-3x8' ), 1.5, -0.5 ), 23 ), $style );
	}

	public function test_a4_rulers_are_50_and_34_mm_with_a_tick_every_mm_and_a_long_one_every_5() {
		$xpath = $this->xpath( $this->document( 'a4-3x8' ) );

		$horizontal = $xpath->query( "//svg[contains(concat(' ', @class, ' '), ' h ')]" )->item( 0 );
		$vertical   = $xpath->query( "//svg[contains(concat(' ', @class, ' '), ' v ')]" )->item( 0 );
		$this->assertSame( '50mm', $horizontal->getAttribute( 'width' ) );
		$this->assertSame( '34mm', $vertical->getAttribute( 'height' ) );
		$this->assertSame( 51, $xpath->query( './line', $horizontal )->length );
		$this->assertSame( 35, $xpath->query( './line', $vertical )->length );
		$this->assertLongEveryFifth( $xpath, $horizontal );
		$this->assertLongEveryFifth( $xpath, $vertical );
	}

	public function test_four_corner_marks_on_a_grid_layout() {
		$xpath = $this->xpath( $this->document( 'a4-3x8' ) );

		$marks = $xpath->query( "//path[contains(concat(' ', @class, ' '), ' perflabels-mark ')]" );
		$this->assertSame( 4, $marks->length );
		// Top-left: 5 mm arms, 5 mm in from both edges.
		$this->assertSame( 'M10.00 5.00 L5.00 5.00 L5.00 10.00', $marks->item( 0 )->getAttribute( 'd' ) );
	}

	public function test_roll_layout_is_one_cell_with_50_and_25_mm_rulers_and_no_corner_marks() {
		$xpath = $this->xpath( $this->document( 'roll-50x25' ) );

		$this->assertSame( 1, $xpath->query( "//div[contains(concat(' ', @class, ' '), ' perflabels-cal-cell ')]" )->length );
		$horizontal = $xpath->query( "//svg[contains(concat(' ', @class, ' '), ' h ')]" )->item( 0 );
		$vertical   = $xpath->query( "//svg[contains(concat(' ', @class, ' '), ' v ')]" )->item( 0 );
		$this->assertSame( '50mm', $horizontal->getAttribute( 'width' ) );
		$this->assertSame( '25mm', $vertical->getAttribute( 'height' ) );
		$this->assertSame( 0, $xpath->query( "//path[contains(concat(' ', @class, ' '), ' perflabels-mark ')]" )->length );
	}

	public function test_the_document_loads_no_outside_file() {
		$body = $this->document( 'a4-3x8' );

		$this->assertSame( 0, preg_match( '/<(link|script|img|iframe|object)\b|src=|@import|url\(/i', $body ) );
	}

	public function test_a_subscriber_gets_403_through_the_request() {
		$this->sign_in_as_subscriber();

		$response = Calibration::response( $this->request() );

		$this->assertSame( 403, $response['status'] );
		$this->assertSame( 'Sorry, you are not allowed to print labels.', $response['body'] );
	}

	public function test_a_subscriber_gets_a_wp_die_for_the_request() {
		$this->sign_in_as_subscriber();
		$_GET = $this->request();
		try {
			$this->expectException( WPDieException::class );
			Calibration::handle();
		} finally {
			$_GET = array();
		}
	}

	public function test_a_missing_nonce_gets_403() {
		$this->sign_in_as_administrator();

		$response = Calibration::response( $this->request( array( '_wpnonce' => '' ) ) );

		$this->assertSame( 403, $response['status'] );
	}

	public function test_an_unknown_layout_gets_400_and_wp_die() {
		$this->sign_in_as_administrator();

		$response = Calibration::response( $this->request( array( 'layout' => 'no-such-sheet' ) ) );
		$this->assertSame( 400, $response['status'] );

		$_GET = $this->request( array( 'layout' => 'no-such-sheet' ) );
		try {
			$this->expectException( WPDieException::class );
			Calibration::handle();
		} finally {
			$_GET = array();
		}
	}

	private function sign_in_as_subscriber(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
	}

	/**
	 * Ticks are numbered from 0; every tick whose number is a multiple of 5 is marked long.
	 *
	 * @param DOMXPath $xpath Query helper for the document.
	 * @param \DOMNode $ruler The ruler's svg element.
	 */
	private function assertLongEveryFifth( DOMXPath $xpath, \DOMNode $ruler ): void {
		foreach ( $xpath->query( './line', $ruler ) as $i => $line ) {
			$is_long = str_contains( ' ' . $line->getAttribute( 'class' ) . ' ', ' long ' );
			$this->assertSame( 0 === $i % 5, $is_long, "Tick $i" );
		}
	}
}
