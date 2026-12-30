<?php
/**
 * The WooCommerce → Print labels screen: search, pick, count, options, Print (SPEC F1, F2, F6).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Admin;

use Performant\ProductLabels\Labels\Builder;
use Performant\ProductLabels\Labels\Source;
use Performant\ProductLabels\Layouts\Custom;
use Performant\ProductLabels\Layouts\Table;
use Performant\ProductLabels\Print\Page;
use WC_Product;

/**
 * Admin only. State lives in the URL (ids, s); nothing here writes a product (SPEC §6, §9).
 */
final class Picker {

	/** Menu slug of the screen. */
	public const SLUG = 'perflabels';

	/** Search results shown at most. */
	private const SEARCH_LIMIT = 20;

	/** Hook the menu entry. */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
	}

	/** One submenu under WooCommerce, for people who may edit products. */
	public static function add_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Print labels', 'performant-product-labels' ),
			__( 'Print labels', 'performant-product-labels' ),
			'edit_products', // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/** Echo the screen from the query string. */
	public static function render(): void {
		// One query for the non-autoloaded options, so custom sheet sizes add none to the budget (SPEC §10).
		wp_prime_option_caches( array( Settings::OFFSETS_OPTION, Settings::KEEP_OPTION, Custom::OPTION, Logo::OPTION ) );
		$query = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen; nothing is changed.
		echo '<div class="wrap"><h1>' . esc_html__( 'Print labels', 'performant-product-labels' ) . '</h1>';
		self::notice( $query );
		if ( Settings::layout_missing( get_current_user_id() ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The layout you used last is no longer available, so the default layout is selected.', 'performant-product-labels' ) . '</p></div>';
		}

		$cap = Builder::cap();
		$ids = self::ids( $query['ids'] ?? '' );
		if ( count( $ids ) > $cap ) {
			echo '<div class="notice notice-warning"><p>' . esc_html(
				/* translators: 1: number of products dropped, 2: the label limit. */
				sprintf( __( '%1$d picks were left out: at most %2$d can be printed at once.', 'performant-product-labels' ), count( $ids ) - $cap, $cap )
			) . '</p></div>';
			$ids = array_slice( $ids, 0, $cap );
		}

		$term = is_string( $query['s'] ?? null ) ? trim( $query['s'] ) : '';
		self::search_form( $ids, $term );
		if ( '' !== $term ) {
			self::results( $term, $ids );
		}
		if ( $ids ) {
			self::picked( $ids );
		} else {
			echo '<p>' . esc_html__( 'Pick products to print labels', 'performant-product-labels' ) . '</p>';
		}
		LayoutEditor::render();
		Diagnostics::render();
		echo '</div>';
	}

	/**
	 * Ids from the ids parameter: positive, no duplicates, order kept.
	 *
	 * @param mixed $raw Comma-separated ids.
	 * @return int[]
	 */
	public static function ids( $raw ): array {
		$ids = array_filter( array_map( 'absint', explode( ',', is_string( $raw ) ? $raw : '' ) ) );
		return array_values( array_unique( $ids ) );
	}

	/**
	 * The offsets form's notice, when it just redirected here.
	 *
	 * @param array<string,mixed> $query The query string.
	 */
	private static function notice( array $query ): void {
		$notice = $query['perflabels_notice'] ?? '';
		if ( is_string( $notice ) ) {
			LayoutEditor::notice( $notice );
			Logo::notice( $notice );
		}
		if ( 'saved' === $notice ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Offsets saved.', 'performant-product-labels' ) . '</p></div>';
		} elseif ( 'clamped' === $notice ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Offsets saved, limited to 10 mm either way.', 'performant-product-labels' ) . '</p></div>';
		}
	}

	/**
	 * The screen's URL for a pick list.
	 *
	 * @param int[]  $ids  Picked ids.
	 * @param string $term Search term.
	 */
	private static function url( array $ids, string $term = '' ): string {
		$args = array( 'page' => self::SLUG );
		if ( $ids ) {
			$args['ids'] = implode( ',', $ids );
		}
		if ( '' !== $term ) {
			$args['s'] = $term;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * The search box (GET).
	 *
	 * @param int[]  $ids  Picked ids, carried along.
	 * @param string $term Search term.
	 */
	private static function search_form( array $ids, string $term ): void {
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		if ( $ids ) {
			echo '<input type="hidden" name="ids" value="' . esc_attr( implode( ',', $ids ) ) . '">';
		}
		echo '<p><label for="perflabels-s">' . esc_html__( 'Find products by name or SKU', 'performant-product-labels' ) . '</label> ';
		echo '<input type="search" id="perflabels-s" name="s" value="' . esc_attr( $term ) . '"> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Search', 'performant-product-labels' ) . '</button></p></form>';
	}

	/**
	 * Search results, each with an Add link.
	 *
	 * @param string $term Search term.
	 * @param int[]  $ids  Picked ids.
	 */
	private static function results( string $term, array $ids ): void {
		$found = array();
		if ( class_exists( 'WC_Data_Store' ) ) {
			$found = \WC_Data_Store::load( 'product' )->search_products( $term, '', true, true, self::SEARCH_LIMIT );
		}
		$found = array_slice( array_map( 'absint', $found ), 0, self::SEARCH_LIMIT );
		if ( $found ) {
			_prime_post_caches( $found, true, true );
		}
		$items = '';
		foreach ( $found as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product instanceof WC_Product || 'trash' === $product->get_status() ) {
				continue;
			}
			$sku    = $product->get_sku( 'edit' );
			$items .= '<li>' . esc_html( $product->get_name() . ( '' !== $sku ? ' (' . $sku . ')' : '' ) ) . ' ';
			$items .= '<a href="' . esc_url( self::url( array_values( array_unique( array_merge( $ids, array( $id ) ) ) ), $term ) ) . '">'
				. esc_html__( 'Add', 'performant-product-labels' ) . '</a></li>';
		}
		if ( '' === $items ) {
			/* translators: %s: the search term. */
			echo '<p>' . esc_html( sprintf( __( 'No products match “%s”.', 'performant-product-labels' ), $term ) ) . '</p>';
			return;
		}
		echo '<ul class="perflabels-results">' . $items . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}

	/**
	 * The picked table and the print form.
	 *
	 * @param int[] $ids Picked ids.
	 */
	private static function picked( array $ids ): void {
		$rows  = Source::rows( $ids );
		$prefs = Settings::prefs( get_current_user_id() );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" target="_blank">';
		echo '<input type="hidden" name="action" value="' . esc_attr( Page::ACTION ) . '">';
		wp_nonce_field( Page::ACTION );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Product', 'performant-product-labels' ) . '</th><th>'
			. esc_html__( 'SKU', 'performant-product-labels' ) . '</th><th>' . esc_html__( 'Stock', 'performant-product-labels' ) . '</th><th>'
			. esc_html__( 'Labels', 'performant-product-labels' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			self::row( $row, $ids );
		}
		echo '</tbody></table>';
		/* translators: %d: number of labels. */
		echo '<p class="perflabels-total">' . esc_html( sprintf( __( 'Labels: %d', 'performant-product-labels' ), count( $rows ) ) ) . '</p>';
		self::options( $prefs );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Print labels', 'performant-product-labels' ) . '</button></p></form>';
		Settings::render_offsets( $prefs['layout'] );
		Logo::render( $prefs['layout'] );
	}

	/**
	 * One picked row.
	 *
	 * @param array{id:int,parent_id:int,name:string,sku:string,stock:?int} $row A Source row.
	 * @param int[]                                                         $ids Picked ids.
	 */
	private static function row( array $row, array $ids ): void {
		$remove = in_array( $row['id'], $ids, true ) ? $row['id'] : $row['parent_id'];
		echo '<tr><td>' . esc_html( $row['name'] ) . '</td><td>'
			. esc_html( '' !== $row['sku'] ? $row['sku'] : __( 'no SKU', 'performant-product-labels' ) ) . '</td><td>'
			. esc_html( null === $row['stock'] ? '—' : (string) $row['stock'] ) . '</td>';
		echo '<td><input type="number" name="picks[' . (int) $row['id'] . ']" min="1" max="999" value="1" aria-label="' . esc_attr__( 'Labels', 'performant-product-labels' ) . '"></td>';
		echo '<td><a href="' . esc_url( self::url( array_values( array_diff( $ids, array( $remove ) ) ) ) ) . '">' . esc_html__( 'Remove', 'performant-product-labels' ) . '</a></td></tr>';
	}

	/**
	 * The print options, prefilled from the user's last print.
	 *
	 * @param array{layout:string,price:bool,type:string,source:string,check_digit:bool,code39_caps:bool} $prefs Preferences.
	 */
	private static function options( array $prefs ): void {
		echo '<p><label>' . esc_html__( 'Layout', 'performant-product-labels' ) . ' <select name="layout">';
		foreach ( Table::all() as $id => $layout ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $prefs['layout'], $id, false ) . '>' . esc_html( (string) $layout['label'] ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label><input type="checkbox" name="price" value="1"' . checked( $prefs['price'], true, false ) . '> ' . esc_html__( 'Show price', 'performant-product-labels' ) . '</label></p>';
		echo '<p>' . esc_html__( 'Barcode type', 'performant-product-labels' ) . ' ';
		foreach ( array(
			'code128' => 'Code 128',
			'ean13'   => 'EAN-13',
			'upca'    => 'UPC-A',
			'code39'  => 'Code 39',
			'gs1128'  => 'GS1-128',
		) as $value => $text ) {
			echo '<label><input type="radio" name="type" value="' . esc_attr( $value ) . '"' . checked( $prefs['type'], $value, false ) . '> ' . esc_html( $text ) . '</label> ';
		}
		echo '</p><p><label><input type="checkbox" name="code39_caps" value="1"' . checked( $prefs['code39_caps'], true, false ) . '> ' . esc_html__( 'Use capitals for Code 39', 'performant-product-labels' ) . '</label></p>';
		echo '<p><label>' . esc_html__( 'Barcode source', 'performant-product-labels' ) . ' <select name="source">';
		foreach ( array(
			'sku'  => __( 'SKU', 'performant-product-labels' ),
			'gtin' => __( 'GTIN', 'performant-product-labels' ),
		) as $value => $text ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $prefs['source'], $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label><input type="checkbox" name="check_digit" value="1"' . checked( $prefs['check_digit'], true, false ) . '> ' . esc_html__( 'Add the check digit (EAN-13 and UPC-A)', 'performant-product-labels' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="per_stock" value="1"> ' . esc_html__( 'One label per unit in stock', 'performant-product-labels' ) . '</label></p>';
	}
}
