<?php
/**
 * The calibration page: one sheet of the chosen layout as outlines, to set the offsets by eye (SPEC F5).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Print; // phpcs:ignore PHPCompatibility.Keywords.ForbiddenNames -- SPEC §9 names it Print\Calibration; PHP 8 allows it.

use Performant\ProductLabels\Admin\Settings;
use Performant\ProductLabels\Layouts\Custom;
use Performant\ProductLabels\Layouts\Table;

/**
 * Admin only: hooked on admin_post_perflabels_calibration, nothing on the storefront (SPEC §7).
 * Reads only. Cell positions come from Print\Page::css(), so the outlines sit where the labels print.
 */
final class Calibration {

	/** Action name, and the nonce action. */
	public const ACTION = 'perflabels_calibration';

	/** Longest ruler, in millimetres. */
	private const MAX_RULER = 50;

	/** Corner mark arm length, and its distance from the page edges, in millimetres. */
	private const MARK_ARM = 5;

	/** Hook the request, for logged-in users only. */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/** Answer the request: the document, or wp_die() with the status. */
	public static function handle(): void {
		$response = self::response( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked in response().
		if ( 200 !== $response['status'] ) {
			wp_die( esc_html( $response['body'] ), '', array( 'response' => (int) $response['status'] ) );
		}
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo $response['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped in render().
		exit;
	}

	/**
	 * Checks the request in order: capability, nonce, layout.
	 *
	 * @param array<string,mixed> $request The GET fields.
	 * @return array{status:int,body:string}
	 */
	public static function response( array $request ): array {
		if ( ! current_user_can( 'edit_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return array(
				'status' => 403,
				'body'   => __( 'Sorry, you are not allowed to print labels.', 'performant-product-labels' ),
			);
		}
		$nonce = isset( $request['_wpnonce'] ) && is_string( $request['_wpnonce'] ) ? $request['_wpnonce'] : '';
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			return array(
				'status' => 403,
				'body'   => __( 'Sorry, you are not allowed to print labels.', 'performant-product-labels' ),
			);
		}

		// One query for the non-autoloaded options, so custom sheet sizes add none to the budget (SPEC §10).
		wp_prime_option_caches( array( Settings::OFFSETS_OPTION, Settings::KEEP_OPTION, Custom::OPTION ) );
		$layout = Table::get( is_string( $request['layout'] ?? null ) ? $request['layout'] : '' );
		if ( null === $layout ) {
			return array(
				'status' => 400,
				'body'   => __( "This print link isn't valid. Open Print labels and press Print again.", 'performant-product-labels' ),
			);
		}

		$offsets = Settings::offset( $layout['id'] );
		return array(
			'status' => 200,
			'body'   => self::render( $layout, $offsets['x'], $offsets['y'] ),
		);
	}

	/**
	 * The whole document: one sheet, with the toolbar above it.
	 *
	 * @param array<string,mixed> $layout A Layouts\Table row.
	 * @param float               $x      Horizontal offset in mm.
	 * @param float               $y      Vertical offset in mm.
	 */
	public static function render( array $layout, float $x, float $y ): string {
		return '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8">'
			. '<title>' . esc_html__( 'Calibration page', 'performant-product-labels' ) . '</title>'
			. '<style>' . Page::css( $layout, $x, $y ) . self::css() . '</style></head><body>'
			. self::toolbar()
			. self::sheet( $layout )
			. '</body></html>';
	}

	/** Print and Back buttons, and the instructions (screen only: the toolbar is hidden in print). */
	private static function toolbar(): string {
		return '<div class="perflabels-toolbar"><button type="button" onclick="window.print()">' . esc_html__( 'Print', 'performant-product-labels' ) . '</button> '
			. '<a href="' . esc_url( admin_url( 'admin.php?page=perflabels' ) ) . '">' . esc_html__( 'Back', 'performant-product-labels' ) . '</a>'
			. '<p class="perflabels-cal-help">' . esc_html__( 'Print this page on plain paper at 100% scale, hold it over a label sheet against the light, and set the offsets so the outlines sit on the labels.', 'performant-product-labels' ) . '</p>'
			. '</div>';
	}

	/**
	 * The one sheet: an outline per cell numbered from 1, rulers in the first cell, corner marks on the page.
	 *
	 * @param array<string,mixed> $layout A Layouts\Table row.
	 */
	private static function sheet( array $layout ): string {
		$cells = '';
		for ( $i = 0, $n = Table::cells_per_page( $layout ); $i < $n; $i++ ) {
			$cells .= '<div class="perflabels-cell perflabels-cal-cell c' . $i . '">'
				. '<span class="perflabels-cal-num">' . ( $i + 1 ) . '</span>'
				. ( 0 === $i ? self::rulers( $layout ) : '' )
				. '</div>';
		}
		// A roll's one cell is the whole page, so it has no corners to mark.
		return '<section class="perflabels-sheet">' . $cells . ( $layout['roll'] ? '' : self::marks( $layout ) ) . '</section>';
	}

	/**
	 * The horizontal ruler along the first cell's top edge and the vertical one along its left edge.
	 *
	 * @param array<string,mixed> $layout A Layouts\Table row.
	 */
	private static function rulers( array $layout ): string {
		$across = (int) min( self::MAX_RULER, floor( $layout['cell_w'] ) );
		$down   = (int) min( self::MAX_RULER, floor( $layout['cell_h'] ) );
		return self::ruler( true, $across ) . self::ruler( false, $down );
	}

	/**
	 * One ruler as inline SVG in millimetres: a tick every mm, every fifth one longer.
	 *
	 * @param bool $horizontal Along the top edge when true, down the left edge when false.
	 * @param int  $length     Length in millimetres.
	 */
	private static function ruler( bool $horizontal, int $length ): string {
		$lines = '';
		for ( $t = 0; $t <= $length; $t++ ) {
			$lines .= self::tick( $t, $horizontal );
		}
		$thick  = 4;
		$width  = $horizontal ? $length : $thick;
		$height = $horizontal ? $thick : $length;
		return '<svg class="perflabels-ruler ' . ( $horizontal ? 'h' : 'v' ) . '" width="' . $width . 'mm" height="' . $height . 'mm" viewBox="0 0 ' . $width . ' ' . $height . '">'
			. $lines . '</svg>';
	}

	/**
	 * One tick at $t millimetres along a ruler; every fifth is long.
	 *
	 * @param int  $t          Position along the ruler, in millimetres.
	 * @param bool $horizontal Whether the ruler runs across the top edge.
	 */
	private static function tick( int $t, bool $horizontal ): string {
		$long  = 0 === $t % 5;
		$reach = $long ? 4 : 2;
		$at    = $horizontal ? array( $t, 0, $t, $reach ) : array( 0, $t, $reach, $t );
		return '<line class="' . ( $long ? 'long' : 'short' ) . '" x1="' . $at[0] . '" y1="' . $at[1] . '" x2="' . $at[2] . '" y2="' . $at[3] . '"/>';
	}

	/**
	 * An L-shaped mark at each corner of the page: 5 mm arms, 5 mm in from both edges.
	 *
	 * @param array<string,mixed> $layout A Layouts\Table row.
	 */
	private static function marks( array $layout ): string {
		$w   = (float) $layout['page_w'];
		$h   = (float) $layout['page_h'];
		$arm = self::MARK_ARM;

		// Each corner: its point, then the direction its arms run into the page.
		$corners = array(
			array( $arm, $arm, 1, 1 ),
			array( $w - $arm, $arm, -1, 1 ),
			array( $arm, $h - $arm, 1, -1 ),
			array( $w - $arm, $h - $arm, -1, -1 ),
		);

		$paths = implode( '', array_map( static fn( array $c ): string => self::corner_mark( $c[0], $c[1], $c[2], $c[3] ), $corners ) );
		return '<svg class="perflabels-marks" width="' . sprintf( '%.2F', $w ) . 'mm" height="' . sprintf( '%.2F', $h ) . 'mm" viewBox="0 0 ' . sprintf( '%.2F %.2F', $w, $h ) . '">' . $paths . '</svg>';
	}

	/**
	 * One L-shaped mark: the corner at ($x, $y), its arms running by ($dx, $dy) into the page.
	 *
	 * @param float $x  Corner, horizontal, in millimetres.
	 * @param float $y  Corner, vertical, in millimetres.
	 * @param int   $dx Direction of the horizontal arm: 1 or -1.
	 * @param int   $dy Direction of the vertical arm: 1 or -1.
	 */
	private static function corner_mark( float $x, float $y, int $dx, int $dy ): string {
		$arm = self::MARK_ARM;
		return '<path class="perflabels-mark" d="' . sprintf( 'M%.2F %.2F L%.2F %.2F L%.2F %.2F', $x + $dx * $arm, $y, $x, $y, $x, $y + $dy * $arm ) . '"/>';
	}

	/** Calibration styles, after Page::css() so they win over its screen outline. */
	private static function css(): string {
		return '.perflabels-cal-cell{outline:0.2mm solid #000;outline-offset:0}'
			. '.perflabels-cal-num{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);font-size:3mm;line-height:1}'
			. '.perflabels-ruler,.perflabels-marks{position:absolute;left:0;top:0;overflow:visible}'
			. '.perflabels-ruler line,.perflabels-mark{stroke:#000;stroke-width:0.2;fill:none}';
	}
}
