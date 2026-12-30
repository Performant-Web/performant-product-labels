<?php
/**
 * The print request and the standalone, print-styled label document.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Print; // phpcs:ignore PHPCompatibility.Keywords.ForbiddenNames -- SPEC §9 names it Print\Page; PHP 8 allows it.

use Performant\ProductLabels\Admin\Logo;
use Performant\ProductLabels\Admin\Settings;
use Performant\ProductLabels\Labels\Builder;
use Performant\ProductLabels\Layouts\Custom;
use Performant\ProductLabels\Layouts\Table;

/**
 * Admin only: hooked on admin_post_perflabels_print, nothing on the storefront (SPEC §7).
 * The same CSS draws the screen preview and the paper (SPEC §15 item 1).
 */
final class Page {

	/** Action name, and the nonce action. */
	public const ACTION = 'perflabels_print';

	/** Hook the print request, for logged-in users only. */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/** Answer the request: the document, or wp_die() with the status. */
	public static function handle(): void {
		$response = self::response( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in response().
		if ( 200 !== $response['status'] ) {
			wp_die( esc_html( $response['body'] ), '', array( 'response' => (int) $response['status'] ) );
		}
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo $response['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped in render().
		exit;
	}

	/**
	 * Checks the request in order: capability, nonce, arguments, picks.
	 *
	 * @param array<string,mixed> $request The POST fields.
	 * @return array{status:int,body:string}
	 */
	public static function response( array $request ): array {
		$denied = __( 'Sorry, you are not allowed to print labels.', 'performant-product-labels' );
		if ( ! current_user_can( 'edit_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return self::fail( 403, $denied );
		}
		$nonce = isset( $request['_wpnonce'] ) && is_string( $request['_wpnonce'] ) ? $request['_wpnonce'] : '';
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			return self::fail( 403, $denied );
		}

		// One query for the non-autoloaded options, so custom sheet sizes add none to the budget (SPEC §10).
		wp_prime_option_caches( array( Settings::OFFSETS_OPTION, Settings::KEEP_OPTION, Custom::OPTION, Logo::OPTION ) );
		$layout  = Table::get( is_string( $request['layout'] ?? null ) ? $request['layout'] : Table::DEFAULT );
		$options = self::options( $request );
		if ( null === $layout || null === $options ) {
			return self::fail( 400, __( "This print link isn't valid. Open Print labels and press Print again.", 'performant-product-labels' ) );
		}

		$picks = self::picks( $request['picks'] ?? array() );
		if ( ! $picks ) {
			return self::fail( 400, __( 'Pick products to print labels.', 'performant-product-labels' ) );
		}

		Settings::save_prefs(
			get_current_user_id(),
			array(
				'layout'      => $layout['id'],
				'price'       => $options['price'],
				'type'        => $options['type'],
				'source'      => $options['source'],
				'check_digit' => $options['check_digit'],
				'code39_caps' => $options['code39_caps'],
			)
		);

		$offsets = Settings::offset( $layout['id'] );
		$logo    = self::logo( Logo::id( $layout['id'] ) );
		return array(
			'status' => 200,
			'body'   => self::render( Builder::build( $picks, $options, $layout ), $layout, $offsets['x'], $offsets['y'], $logo['url'], $logo['off_site'] ),
		);
	}

	/**
	 * The layout image's URL, only when it is served from this site (SPEC §6 Must never 3).
	 *
	 * @param int $id Attachment ID, 0 for none.
	 * @return array{url:string,off_site:bool}
	 */
	private static function logo( int $id ): array {
		$url = $id > 0 ? wp_get_attachment_image_url( $id, 'medium' ) : false;
		if ( ! is_string( $url ) || '' === $url ) {
			return array(
				'url'      => '',
				'off_site' => false,
			);
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$ours = array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( site_url(), PHP_URL_HOST ) );
		$ok   = is_string( $host ) && in_array( strtolower( $host ), array_map( 'strtolower', array_filter( $ours, 'is_string' ) ), true );
		return array(
			'url'      => $ok ? $url : '',
			'off_site' => ! $ok,
		);
	}

	/**
	 * An error response.
	 *
	 * @param int    $status HTTP status.
	 * @param string $body   Message for wp_die().
	 * @return array{status:int,body:string}
	 */
	private static function fail( int $status, string $body ): array {
		return array(
			'status' => $status,
			'body'   => $body,
		);
	}

	/**
	 * The print options, or null when a value is outside its allowed set.
	 *
	 * @param array<string,mixed> $request The POST fields.
	 * @return array{price:bool,type:string,source:string,check_digit:bool,code39_caps:bool,per_stock:bool}|null
	 */
	private static function options( array $request ): ?array {
		$type   = $request['type'] ?? 'code128';
		$source = $request['source'] ?? 'sku';
		if ( ! in_array( $type, array( 'code128', 'ean13', 'upca', 'code39', 'gs1128' ), true ) || ! in_array( $source, array( 'sku', 'gtin' ), true ) ) {
			return null;
		}
		return array(
			'price'       => ! empty( $request['price'] ),
			'type'        => $type,
			'source'      => $source,
			'check_digit' => ! empty( $request['check_digit'] ),
			'code39_caps' => ! empty( $request['code39_caps'] ),
			'per_stock'   => ! empty( $request['per_stock'] ),
		);
	}

	/**
	 * Picked rows from picks[<id>]=<count>.
	 *
	 * @param mixed $raw The picks field.
	 * @return array<int,array{id:int,count:int}>
	 */
	private static function picks( $raw ): array {
		$picks = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $count ) {
			if ( (int) $id > 0 && is_scalar( $count ) ) {
				$picks[] = array(
					'id'    => (int) $id,
					'count' => (int) $count,
				);
			}
		}
		return $picks;
	}

	/**
	 * The whole document.
	 *
	 * @param array<string,mixed> $built  Builder::build() result.
	 * @param array<string,mixed> $layout A Layouts\Table row.
	 * @param float               $x      Horizontal offset in mm.
	 * @param float               $y      Vertical offset in mm.
	 * @param string              $logo     Site-hosted image URL for every label, or ''.
	 * @param bool                $off_site The layout's image is not on this site, so it is left out.
	 */
	public static function render( array $built, array $layout, float $x, float $y, string $logo = '', bool $off_site = false ): string {
		$image  = '' === $logo ? '' : '<div class="perflabels-logo"><img src="' . esc_url( $logo ) . '" alt=""></div>';
		$sheets = '';
		foreach ( $built['pages'] as $page ) {
			$sheets .= '<section class="perflabels-sheet">';
			foreach ( $page as $i => $label ) {
				$sheets .= '<div class="perflabels-cell c' . (int) $i . '">' . $image . self::label( $label ) . '</div>';
			}
			$sheets .= '</section>';
		}

		return '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8">'
			. '<title>' . esc_html__( 'Print labels', 'performant-product-labels' ) . '</title>'
			. '<style>' . self::css( $layout, $x, $y ) . '</style></head><body' . ( '' === $logo ? '' : ' class="has-logo"' ) . '>'
			. self::toolbar( (int) $built['printed'], (int) $built['total'], (int) $built['left_out'], $off_site )
			. $sheets . '</body></html>';
	}

	/**
	 * One label's inner markup; text is escaped, the SVG is numbers only.
	 *
	 * @param array<string,string> $label A built label.
	 */
	private static function label( array $label ): string {
		// dir="auto" lets the browser lay out right-to-left text and cut its ellipsis at the logical end.
		$html = '<div class="perflabels-name" dir="auto">' . esc_html( $label['name'] ) . '</div>';
		if ( '' !== $label['price'] ) {
			$html .= '<div class="perflabels-price" dir="auto">' . esc_html( $label['price'] ) . '</div>';
		}
		if ( '' !== $label['svg'] ) {
			$html .= '<div class="perflabels-bars">' . $label['svg'] . '</div>'
				. '<div class="perflabels-sku" dir="auto">' . esc_html( '' !== ( $label['hri'] ?? '' ) ? $label['hri'] : $label['sku'] ) . '</div>';
		} else {
			$html .= '<div class="perflabels-sku" dir="auto">' . esc_html( '' !== $label['message'] ? $label['message'] : $label['sku'] ) . '</div>';
		}
		return $html;
	}

	/**
	 * Print and Back buttons, and the left-out notice.
	 *
	 * @param int  $printed  Labels on the page.
	 * @param int  $total    Labels asked for.
	 * @param int  $left_out Labels cut by the cap.
	 * @param bool $off_site The layout's image is not stored on this site.
	 */
	private static function toolbar( int $printed, int $total, int $left_out, bool $off_site ): string {
		$html = '<div class="perflabels-toolbar"><button type="button" onclick="window.print()">' . esc_html__( 'Print', 'performant-product-labels' ) . '</button> '
			. '<a href="' . esc_url( admin_url( 'admin.php?page=perflabels' ) ) . '">' . esc_html__( 'Back', 'performant-product-labels' ) . '</a>';
		if ( $left_out > 0 ) {
			$html .= '<p>' . esc_html(
				sprintf(
					/* translators: 1: labels on this page, 2: labels asked for, 3: labels left out. */
					__( '%1$d of %2$d labels are on this page. Print these, then print the remaining %3$d by picking fewer products or lower counts.', 'performant-product-labels' ),
					$printed,
					$total,
					$left_out
				)
			) . '</p>';
		}
		if ( $off_site ) {
			$html .= '<p>' . esc_html__( 'The image for this layout is not stored on this site, so the labels are printed without it.', 'performant-product-labels' ) . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * The CSS for a layout; numbers use dots whatever the locale.
	 *
	 * @param array<string,mixed> $layout A Layouts\Table row.
	 * @param float               $x      Horizontal offset in mm.
	 * @param float               $y      Vertical offset in mm.
	 */
	public static function css( array $layout, float $x, float $y ): string {
		$mm  = static fn( float $value ): string => sprintf( '%.2Fmm', $value );
		$css = '@page { size: ' . sprintf( '%.2F', $layout['page_w'] ) . 'mm ' . sprintf( '%.2F', $layout['page_h'] ) . 'mm; margin: 0 }'
			. '*{box-sizing:border-box}body{margin:0;font:3mm/1.2 sans-serif}'
			// The sheet is paper: its grid stays physical (mm from the left) even in a right-to-left site.
			. '.perflabels-sheet{direction:ltr;position:relative;width:' . $mm( $layout['page_w'] ) . ';height:' . $mm( $layout['page_h'] ) . ';overflow:hidden;break-after:page}'
			. '.perflabels-sheet:last-of-type{break-after:auto}'
			. '.perflabels-cell{position:absolute;overflow:hidden;break-inside:avoid;padding:1mm}'
			. '.perflabels-name{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-weight:bold}'
			. '.perflabels-logo{height:20%}.perflabels-logo img{display:block;max-height:100%;max-width:100%;object-fit:contain}'
			. '.perflabels-bars{height:45%}.has-logo .perflabels-bars{height:40%}.perflabels-bars svg{display:block;width:100%;height:100%}'
			. '.perflabels-sku,.perflabels-price{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:2.5mm}';
		for ( $i = 0, $n = Table::cells_per_page( $layout ); $i < $n; $i++ ) {
			$col  = $i % $layout['cols'];
			$row  = intdiv( $i, $layout['cols'] );
			$css .= '.perflabels-cell.c' . $i . '{left:' . $mm( $layout['margin_left'] + $col * ( $layout['cell_w'] + $layout['gap_x'] ) + $x )
				. ';top:' . $mm( $layout['margin_top'] + $row * ( $layout['cell_h'] + $layout['gap_y'] ) + $y )
				. ';width:' . $mm( $layout['cell_w'] ) . ';height:' . $mm( $layout['cell_h'] ) . '}';
		}
		return $css
			. '@media screen{body{background:#ddd}.perflabels-sheet{background:#fff;margin:10px auto;box-shadow:0 1px 4px rgba(0,0,0,.4)}'
			. '.perflabels-cell{outline:1px dashed #999;outline-offset:-1px}.perflabels-toolbar{padding:10px;text-align:center}}'
			. '@media print{.perflabels-toolbar{display:none}}';
	}
}
