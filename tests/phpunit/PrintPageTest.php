<?php
/**
 * Tests for Print\Page: sheets, CSS against the table, self-containment, left-out line and the budget.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Admin\Logo;
use Performant\ProductLabels\Admin\Settings;
use Performant\ProductLabels\Layouts\Custom;
use Performant\ProductLabels\Layouts\Table;
use Performant\ProductLabels\Print\Page;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Covers Print\Page::render() and css().
 */
class PrintPageTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( class_exists( 'WC_Install' ) ) {
			// The test suite resets roles; WooCommerce grants edit_products to shop managers and administrators.
			\WC_Install::create_roles();
			wp_roles()->for_site();
		}
	}

	/**
	 * A built result with the given labels, paged for the layout.
	 *
	 * @param int                 $count  Labels.
	 * @param array<string,mixed> $layout Layout row.
	 * @param string              $name   Product name.
	 * @param int                 $left   Left out.
	 * @param string              $hri    Human-readable line under the bars (GS1-128), or ''.
	 * @return array<string,mixed>
	 */
	private function built( int $count, array $layout, string $name = 'Thing', int $left = 0, string $hri = '' ): array {
		$label = array(
			'name'    => $name,
			'sku'     => 'A1',
			'price'   => '',
			'svg'     => '<svg></svg>',
			'message' => '',
			'hri'     => $hri,
		);
		return array(
			'pages'    => array_chunk( array_fill( 0, $count, $label ), Table::cells_per_page( $layout ) ),
			'total'    => $count + $left,
			'printed'  => $count,
			'left_out' => $left,
		);
	}

	public function test_thirty_labels_make_two_sheets_of_21_and_9(): void {
		$layout = Table::get( 'a4-3x8' );
		$layout = array_merge( $layout, array( 'rows' => 7 ) ); // 21 cells.
		$html   = Page::render( $this->built( 30, $layout ), $layout, 0.0, 0.0 );
		$this->assertSame( 2, substr_count( $html, '<section class="perflabels-sheet">' ) );
		$sheets = explode( '<section class="perflabels-sheet">', $html );
		$this->assertSame( 21, substr_count( $sheets[1], 'class="perflabels-cell' ) );
		$this->assertSame( 9, substr_count( $sheets[2], 'class="perflabels-cell' ) );
	}

	public function test_css_matches_the_table_for_every_layout(): void {
		foreach ( Table::all() as $id => $layout ) {
			$css = Page::css( $layout, 0.0, 0.0 );
			$this->assertStringContainsString( sprintf( '@page { size: %.2Fmm %.2Fmm', $layout['page_w'], $layout['page_h'] ), $css, $id );
			$last  = Table::cells_per_page( $layout ) - 1;
			$cells = array(
				0     => array( $layout['margin_left'], $layout['margin_top'] ),
				$last => array(
					$layout['margin_left'] + ( $last % $layout['cols'] ) * ( $layout['cell_w'] + $layout['gap_x'] ),
					$layout['margin_top'] + intdiv( $last, $layout['cols'] ) * ( $layout['cell_h'] + $layout['gap_y'] ),
				),
			);
			foreach ( $cells as $i => $pos ) {
				$this->assertStringContainsString(
					sprintf( '.perflabels-cell.c%d{left:%.2Fmm;top:%.2Fmm;width:%.2Fmm;height:%.2Fmm}', $i, $pos[0], $pos[1], $layout['cell_w'], $layout['cell_h'] ),
					$css,
					"$id cell $i"
				);
			}
			// SPEC §12: no cell's box crosses its sheet.
			$right  = $cells[ $last ][0] + $layout['cell_w'];
			$bottom = $cells[ $last ][1] + $layout['cell_h'];
			$this->assertLessThanOrEqual( $layout['page_w'], $right, "$id: last cell crosses the sheet's right edge" );
			$this->assertLessThanOrEqual( $layout['page_h'], $bottom, "$id: last cell crosses the sheet's bottom edge" );
		}
	}

	public function test_document_is_self_contained_and_hides_the_toolbar_in_print(): void {
		$layout = Table::get( 'a4-3x8' );
		$html   = Page::render( $this->built( 2, $layout ), $layout, 0.0, 0.0 );
		$this->assertStringNotContainsString( '<link', $html );
		$this->assertDoesNotMatchRegularExpression( '/src="?http/', $html );
		$this->assertStringNotContainsString( 'wp-includes', $html );
		$this->assertStringContainsString( '@media print{.perflabels-toolbar{display:none}}', $html );
		$this->assertSame( 1, substr_count( $html, 'outline:1px dashed' ) );
		$this->assertGreaterThan( strpos( $html, '@media screen' ), strpos( $html, 'outline:1px dashed' ) );
		$this->assertLessThan( strpos( $html, '@media print' ), strpos( $html, 'outline:1px dashed' ) );
	}

	public function test_long_names_are_one_line_with_an_ellipsis_and_markup_is_escaped(): void {
		$layout = Table::get( 'a4-3x8' );
		$html   = Page::render( $this->built( 1, $layout, str_repeat( 'x', 200 ) . '<b>bold</b>' ), $layout, 0.0, 0.0 );
		$this->assertSame( 1, substr_count( $html, 'class="perflabels-cell' ) );
		$this->assertStringContainsString( 'white-space:nowrap;overflow:hidden;text-overflow:ellipsis', $html );
		$this->assertStringContainsString( '&lt;b&gt;bold&lt;/b&gt;', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	public function test_right_to_left_and_emoji_names_are_whole_and_their_text_direction_is_auto(): void {
		$layout = Table::get( 'a4-3x8' );
		$rtl    = 'מדבקה עם שם ארוך מאוד לבדיקה';
		$emoji  = 'Mug ☕ 🍵';
		$html   = Page::render( $this->built( 1, $layout, $rtl ), $layout, 0.0, 0.0 );
		$this->assertStringContainsString( '<div class="perflabels-name" dir="auto">' . esc_html( $rtl ) . '</div>', $html );
		$this->assertStringContainsString( '<div class="perflabels-sku" dir="auto">A1</div>', $html );

		$html = Page::render( $this->built( 1, $layout, $emoji ), $layout, 0.0, 0.0 );
		$this->assertStringContainsString( '<div class="perflabels-name" dir="auto">Mug ☕ 🍵</div>', $html );
	}

	public function test_price_text_is_auto_direction_too(): void {
		$layout = Table::get( 'a4-3x8' );

		$built = $this->built( 1, $layout );

		$built['pages'][0][0]['price'] = '$0.00';
		$this->assertStringContainsString( '<div class="perflabels-price" dir="auto">$0.00</div>', Page::render( $built, $layout, 0.0, 0.0 ) );
	}

	public function test_gs1128_label_prints_the_hri_line_in_place_of_the_sku(): void {
		$layout = Table::get( 'a4-3x8' );
		$built  = $this->built( 1, $layout, 'Thing', 0, '(01) 00036000291452' );

		$built['pages'][0][0]['sku'] = 'ABC-123';

		$html = Page::render( $built, $layout, 0.0, 0.0 );
		$this->assertStringContainsString( '<div class="perflabels-sku" dir="auto">(01) 00036000291452</div>', $html );
		$this->assertStringNotContainsString( 'ABC-123', $html );
	}

	public function test_code128_label_still_prints_the_sku(): void {
		$layout = Table::get( 'a4-3x8' );
		$built  = $this->built( 1, $layout );

		$built['pages'][0][0]['sku'] = 'ABC-123';

		$html = Page::render( $built, $layout, 0.0, 0.0 );
		$this->assertStringContainsString( '<div class="perflabels-sku" dir="auto">ABC-123</div>', $html );
	}

	public function test_label_without_bars_prints_its_message_never_the_hri(): void {
		$layout = Table::get( 'a4-3x8' );
		$built  = $this->built( 1, $layout, 'Thing', 0, '(01) 00036000291452' );

		$built['pages'][0][0]['svg'] = '';

		$built['pages'][0][0]['message'] = 'No GTIN';

		$html = Page::render( $built, $layout, 0.0, 0.0 );
		$this->assertStringContainsString( '<div class="perflabels-sku" dir="auto">No GTIN</div>', $html );
		$this->assertStringNotContainsString( '(01) 00036000291452', $html );
	}

	public function test_hri_text_is_escaped(): void {
		$layout = Table::get( 'a4-3x8' );
		$html   = Page::render( $this->built( 1, $layout, 'Thing', 0, '<b>(01)</b>' ), $layout, 0.0, 0.0 );
		$this->assertStringContainsString( '&lt;b&gt;(01)&lt;/b&gt;', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	public function test_sheet_grid_stays_physical_in_a_right_to_left_site(): void {
		global $wp_locale;
		$layout = Table::get( 'a4-3x8' );
		$ltr    = Page::css( $layout, 0.0, 0.0 );
		$this->assertStringContainsString( '.perflabels-sheet{direction:ltr;', $ltr );

		$previous = $wp_locale->text_direction;

		$wp_locale->text_direction = 'rtl';
		try {
			$this->assertTrue( is_rtl() );
			$this->assertSame( $ltr, Page::css( $layout, 0.0, 0.0 ) );
		} finally {
			$wp_locale->text_direction = $previous;
		}
	}

	/** An image attachment in the media library; returns its ID. */
	private function image(): int {
		return self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
	}

	public function test_every_cell_starts_with_the_layout_image(): void {
		$id     = $this->image();
		$layout = array_merge( Table::get( 'a4-3x8' ), array( 'rows' => 2 ) ); // 6 cells.
		$url    = wp_get_attachment_image_url( $id, 'medium' );
		$html   = Page::render( $this->built( 8, $layout ), $layout, 0.0, 0.0, $url );
		$this->assertSame( 8, substr_count( $html, '<div class="perflabels-logo"><img src="' . esc_url( $url ) . '" alt=""></div>' ) );
		$this->assertSame( 8, preg_match_all( '/<div class="perflabels-cell c\d+"><div class="perflabels-logo">/', $html ) );
		$this->assertStringContainsString( '<body class="has-logo">', $html );
		$this->assertStringContainsString( '.has-logo .perflabels-bars{height:40%}', $html );
		$this->assertDoesNotMatchRegularExpression( '/src="?https?:\/\/(?!' . preg_quote( wp_parse_url( home_url(), PHP_URL_HOST ), '/' ) . ')/', $html );
	}

	public function test_no_image_deleted_or_non_image_draws_nothing(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$product = new WC_Product_Simple();
		$product->set_name( 'P' );
		$product->set_sku( 'S1' );
		$product->save();
		$id    = $this->image();
		$other = self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		$ask   = fn() => Page::response(
			array(
				'_wpnonce' => wp_create_nonce( Page::ACTION ),
				'layout'   => 'a4-3x8',
				'picks'    => array( $product->get_id() => 1 ),
			)
		);

		$this->assertStringNotContainsString( 'perflabels-logo"', $ask()['body'] );
		foreach ( array( $other, 999999 ) as $bad ) {
			update_option( \Performant\ProductLabels\Admin\Logo::OPTION, array( 'a4-3x8' => $bad ) );
			$body = $ask()['body'];
			$this->assertStringNotContainsString( 'perflabels-logo"', $body );
			$this->assertStringNotContainsString( 'not stored on this site', $body );
		}
		update_option( \Performant\ProductLabels\Admin\Logo::OPTION, array( 'a4-3x8' => $id ) );
		$this->assertSame( 1, substr_count( $ask()['body'], '<div class="perflabels-logo">' ) );

		add_filter(
			'wp_get_attachment_image_src',
			static fn( $image ) => is_array( $image ) ? array( 'https://cdn.example.net/x.jpg' ) + $image : $image
		);
		$body = $ask()['body'];
		$this->assertStringNotContainsString( '<img', $body );
		$this->assertStringContainsString( 'The image for this layout is not stored on this site, so the labels are printed without it.', $body );
	}

	public function test_left_out_line_states_the_numbers(): void {
		$layout = Table::get( 'a4-3x8' );
		$html   = Page::render( $this->built( 500, $layout, 'T', 120 ), $layout, 0.0, 0.0 );
		$this->assertStringContainsString( '500 of 620 labels are on this page. Print these, then print the remaining 120', $html );
	}

	public function test_500_labels_from_250_products_stay_in_budget(): void {
		$this->assert_500_labels_in_budget( 'code128' );
	}

	public function test_500_code39_labels_from_250_products_stay_in_budget(): void {
		$this->assert_500_labels_in_budget( 'code39' );
	}

	public function test_500_upca_labels_from_250_products_stay_in_budget(): void {
		$this->assert_500_labels_in_budget( 'upca' );
	}

	public function test_500_gs1128_labels_from_250_products_stay_in_budget(): void {
		$this->assert_500_labels_in_budget( 'gs1128' );
	}

	public function test_500_labels_with_an_image_stay_in_budget(): void {
		$this->assert_500_labels_in_budget( 'code128', true );
	}

	/**
	 * The four stored options are read in one query, not one each (SPEC §10, #115).
	 * Removing Custom::OPTION from the prime list in Page::response() makes this fail.
	 */
	public function test_response_reads_stored_options_in_one_query(): void {
		$product = new WC_Product_Simple();
		$product->set_name( 'Prime' );
		$product->set_sku( 'PRIME-1' );
		$product->save();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Custom::save( $this->custom_sheet( 'Sheet A' ) );
		// Not autoloaded, as SPEC §9 says; update_option() would autoload it and hide it from the prime.
		add_option(
			Settings::OFFSETS_OPTION,
			array(
				'a4-3x8' => array(
					'x' => 1.0,
					'y' => 0.0,
				),
			),
			'',
			'no'
		);
		$this->make_options_cold();

		$names   = array( Settings::OFFSETS_OPTION, Settings::KEEP_OPTION, Custom::OPTION, Logo::OPTION );
		$queries = array();
		$record  = static function ( $sql ) use ( &$queries ) {
			$queries[] = (string) $sql;
			return $sql;
		};
		add_filter( 'query', $record );
		$response = Page::response(
			array(
				'_wpnonce' => wp_create_nonce( Page::ACTION ),
				'layout'   => 'a4-3x8',
				'picks'    => array( $product->get_id() => 1 ),
			)
		);
		remove_filter( 'query', $record );

		$this->assertSame( 200, $response['status'] );
		$naming = array_filter( $queries, static fn( $sql ) => str_contains( $sql, 'option_name' ) && array_filter( $names, static fn( $n ) => str_contains( $sql, $n ) ) );
		$primes = array_filter( $naming, static fn( $sql ) => count( array_filter( $names, static fn( $n ) => str_contains( $sql, $n ) ) ) === count( $names ) );
		$this->assertCount( 1, $primes, 'One query must read all four options together.' );
		foreach ( $names as $name ) {
			$alone = array_filter( $naming, static fn( $sql ) => str_contains( $sql, $name ) && count( array_filter( $names, static fn( $n ) => str_contains( $sql, $n ) ) ) === 1 );
			$this->assertCount( 0, $alone, "$name is read on its own." );
		}
	}

	/**
	 * Valid form input for a custom sheet.
	 *
	 * @param string $label Sheet name.
	 * @return array<string,string>
	 */
	private function custom_sheet( string $label ): array {
		return array(
			'label'       => $label,
			'page_w'      => '210',
			'page_h'      => '297',
			'cols'        => '2',
			'rows'        => '4',
			'cell_w'      => '90',
			'cell_h'      => '60',
			'margin_top'  => '10',
			'margin_left' => '10',
			'gap_x'       => '2',
			'gap_y'       => '2',
		);
	}

	/** Drop the object cache for the four stored options, so the next read goes to the database. */
	private function make_options_cold(): void {
		foreach ( array( Settings::OFFSETS_OPTION, Settings::KEEP_OPTION, Custom::OPTION, Logo::OPTION ) as $name ) {
			wp_cache_delete( $name, 'options' );
		}
		wp_cache_delete( 'notoptions', 'options' );
	}

	private function assert_500_labels_in_budget( string $type, bool $with_image = false ): void {
		global $wpdb;
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$picks = array();
		for ( $i = 0; $i < 250; $i++ ) {
			$product = new WC_Product_Simple();
			$product->set_name( "Item $i" );
			$product->set_sku( "SKU-$i" );
			$product->set_regular_price( '9.99' );
			$product->save();
			$picks[ $product->get_id() ] = 2;
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( $with_image ) {
			update_option( \Performant\ProductLabels\Admin\Logo::OPTION, array( 'a4-3x8' => $this->image() ) );
		}
		// Two stored custom sheets, so the budget covers the custom-layouts option as well (SPEC §9, #96).
		foreach ( array( 'Sheet A', 'Sheet B' ) as $label ) {
			$this->assertTrue( Custom::save( $this->custom_sheet( $label ) )['ok'] );
		}
		$this->make_options_cold(); // Saves above warm the cache; the budget must hold with it cold.
		$nonce    = wp_create_nonce( Page::ACTION ); // Set-up, outside the measured window.
		$before   = $wpdb->num_queries;
		$response = Page::response(
			array(
				'_wpnonce' => $nonce,
				'layout'   => 'a4-3x8',
				'picks'    => $picks,
				'price'    => '1',
				'type'     => $type,
			)
		);
		$used     = $wpdb->num_queries - $before;
		$this->assertSame( 200, $response['status'] );
		$this->assertLessThanOrEqual( 9, $used, "Page::response() ran $used queries; SPEC §10 allows 9." );
		$this->assertLessThanOrEqual( 3145728, strlen( $response['body'] ) );
		$this->assertSame( 500, substr_count( $response['body'], '<div class="perflabels-cell' ) );
		$this->assertSame( $with_image ? 500 : 0, substr_count( $response['body'], '<div class="perflabels-logo">' ) );
	}
}
