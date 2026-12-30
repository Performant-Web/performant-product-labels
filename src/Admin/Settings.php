<?php
/**
 * Per-user print preferences and per-layout printer offsets (SPEC F2, F5).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Admin;

use Performant\ProductLabels\Layouts\Custom;
use Performant\ProductLabels\Layouts\Table;
use Performant\ProductLabels\Print\Calibration;

/**
 * Admin only. There is no settings page: preferences are saved by printing, and the
 * offsets form lives on the Print labels screen (design-guidance 13).
 */
final class Settings {

	/** Action name, and the nonce action, of the offsets form. */
	public const ACTION = 'perflabels_offsets';

	/** User meta key of the print preferences. */
	public const PREFS_KEY = 'perflabels_prefs';

	/** Option name of the offsets. */
	public const OFFSETS_OPTION = 'perflabels_offsets';

	/** Option name of the "Keep data" box: '1' when ticked, absent otherwise (SPEC §14). */
	public const KEEP_OPTION = 'perflabels_keep_data';

	/** Largest offset either way, in millimetres. */
	private const MAX_OFFSET = 10.0;

	/** Hook the offsets form handler, for logged-in users only. */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * A user's print preferences, with defaults for anything missing or invalid.
	 *
	 * @param int $user_id User id.
	 * @return array{layout:string,price:bool,type:string,source:string,check_digit:bool,code39_caps:bool}
	 */
	public static function prefs( int $user_id ): array {
		$stored = get_user_meta( $user_id, self::PREFS_KEY, true );
		return self::clean_prefs( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Whether the user's stored layout is no longer in the table (so prefs() fell back to the default).
	 *
	 * @param int $user_id User id.
	 */
	public static function layout_missing( int $user_id ): bool {
		$stored = get_user_meta( $user_id, self::PREFS_KEY, true );
		$layout = is_array( $stored ) ? ( $stored['layout'] ?? '' ) : '';
		return is_string( $layout ) && '' !== $layout && null === Table::get( $layout );
	}

	/**
	 * Validate and store a user's preferences; writes only when they changed. Never stores per_stock (a one-off preset).
	 *
	 * @param int                 $user_id User id.
	 * @param array<string,mixed> $prefs   Raw preferences.
	 */
	public static function save_prefs( int $user_id, array $prefs ): void {
		$clean  = self::clean_prefs( $prefs );
		$stored = get_user_meta( $user_id, self::PREFS_KEY, true );
		if ( $stored !== $clean ) {
			update_user_meta( $user_id, self::PREFS_KEY, $clean );
		}
	}

	/**
	 * Preferences with each value checked against its allowed set.
	 *
	 * @param array<string,mixed> $raw Raw preferences.
	 * @return array{layout:string,price:bool,type:string,source:string,check_digit:bool,code39_caps:bool}
	 */
	private static function clean_prefs( array $raw ): array {
		$layout = $raw['layout'] ?? '';
		return array(
			'layout'      => is_string( $layout ) && null !== Table::get( $layout ) ? $layout : Table::DEFAULT,
			'price'       => ! empty( $raw['price'] ),
			'type'        => in_array( $raw['type'] ?? '', array( 'code128', 'ean13', 'upca', 'code39', 'gs1128' ), true ) ? $raw['type'] : 'code128',
			'source'      => in_array( $raw['source'] ?? '', array( 'sku', 'gtin' ), true ) ? $raw['source'] : 'sku',
			'check_digit' => ! empty( $raw['check_digit'] ),
			'code39_caps' => ! empty( $raw['code39_caps'] ),
		);
	}

	/**
	 * The stored offset for a layout, clamped to ±10 mm; 0, 0 when none.
	 *
	 * @param string $layout_id Layout id.
	 * @return array{x:float,y:float}
	 */
	public static function offset( string $layout_id ): array {
		$all = get_option( self::OFFSETS_OPTION, array() );
		$one = is_array( $all ) && is_array( $all[ $layout_id ] ?? null ) ? $all[ $layout_id ] : array();
		$x   = $one['x'] ?? $one[0] ?? 0;
		$y   = $one['y'] ?? $one[1] ?? 0;
		return array(
			'x' => self::clamp( is_scalar( $x ) ? (float) $x : 0.0 ),
			'y' => self::clamp( is_scalar( $y ) ? (float) $y : 0.0 ),
		);
	}

	/**
	 * Round to 0.1 mm and clamp to ±10 mm.
	 *
	 * @param float $value Millimetres.
	 */
	private static function clamp( float $value ): float {
		return max( -self::MAX_OFFSET, min( self::MAX_OFFSET, round( $value, 1 ) ) );
	}

	/** Answer the offsets form: redirect back to the Print labels screen, or wp_die() with the status. */
	public static function handle(): void {
		$response = self::response( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in response().
		if ( 302 !== $response['status'] ) {
			wp_die( esc_html( $response['body'] ), '', array( 'response' => (int) $response['status'] ) );
		}
		wp_safe_redirect( $response['body'] );
		exit;
	}

	/**
	 * Checks the request in order: capability, nonce, layout; then saves the offsets.
	 *
	 * @param array<string,mixed> $request The POST fields.
	 * @return array{status:int,body:string} Status 302 carries the redirect URL as body.
	 */
	public static function response( array $request ): array {
		$denied = __( 'Sorry, you are not allowed to change the printer offset.', 'performant-product-labels' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return array(
				'status' => 403,
				'body'   => $denied,
			);
		}
		$nonce = isset( $request['_wpnonce'] ) && is_string( $request['_wpnonce'] ) ? $request['_wpnonce'] : '';
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			return array(
				'status' => 403,
				'body'   => $denied,
			);
		}
		$layout = Table::get( is_string( $request['layout'] ?? null ) ? $request['layout'] : '' );
		if ( null === $layout ) {
			return array(
				'status' => 400,
				'body'   => __( "This print link isn't valid. Open Print labels and press Print again.", 'performant-product-labels' ),
			);
		}

		$x   = self::parse( $request['x'] ?? 0 );
		$y   = self::parse( $request['y'] ?? 0 );
		$all = get_option( self::OFFSETS_OPTION, array() );
		$all = is_array( $all ) ? $all : array();

		$all[ $layout['id'] ] = array(
			'x' => self::clamp( $x ),
			'y' => self::clamp( $y ),
		);
		// Autoload no: only the admin print screens read it (CORE C2).
		if ( false === get_option( self::OFFSETS_OPTION, false ) ) {
			add_option( self::OFFSETS_OPTION, $all, '', false );
		} else {
			update_option( self::OFFSETS_OPTION, $all, false );
		}

		self::save_keep_data( ! empty( $request['keep_data'] ) );

		$clamped = abs( $x ) > self::MAX_OFFSET || abs( $y ) > self::MAX_OFFSET;
		return array(
			'status' => 302,
			'body'   => add_query_arg(
				'perflabels_notice',
				$clamped ? 'clamped' : 'saved',
				admin_url( 'admin.php?page=perflabels' )
			),
		);
	}

	/**
	 * Store the "Keep data" box: '1' when ticked, not autoloaded; deleted when not.
	 *
	 * @param bool $keep Whether the box is ticked.
	 */
	private static function save_keep_data( bool $keep ): void {
		if ( ! $keep ) {
			delete_option( self::KEEP_OPTION );
		} elseif ( '1' !== get_option( self::KEEP_OPTION ) ) {
			delete_option( self::KEEP_OPTION );
			add_option( self::KEEP_OPTION, '1', '', false );
		}
	}

	/**
	 * A posted number; a comma works as the decimal separator. Anything else is 0.
	 *
	 * @param mixed $raw Posted value.
	 */
	private static function parse( $raw ): float {
		if ( ! is_scalar( $raw ) ) {
			return 0.0;
		}
		$text = str_replace( ',', '.', trim( (string) $raw ) );
		return is_numeric( $text ) ? (float) $text : 0.0;
	}

	/**
	 * The offsets fieldset for the Print labels screen: inputs for users who may change them, values for the rest.
	 *
	 * @param string $layout_id Layout id.
	 */
	public static function render_offsets( string $layout_id ): void {
		// One query for both options (neither is autoloaded), so the "Keep data" box adds none to the page budget (SPEC §10).
		wp_prime_option_caches( array( self::OFFSETS_OPTION, self::KEEP_OPTION, Custom::OPTION ) );
		$offset    = self::offset( $layout_id );
		$can_edit  = current_user_can( 'manage_woocommerce' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
		$calibrate = add_query_arg(
			array(
				'action'   => Calibration::ACTION,
				'layout'   => $layout_id,
				'_wpnonce' => wp_create_nonce( Calibration::ACTION ),
			),
			admin_url( 'admin-post.php' )
		);

		echo '<fieldset class="perflabels-offsets"><legend>' . esc_html__( 'Printer offset for this layout', 'performant-product-labels' ) . '</legend>';
		if ( $can_edit ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
			echo '<input type="hidden" name="layout" value="' . esc_attr( $layout_id ) . '">';
			wp_nonce_field( self::ACTION );
			self::field( 'x', __( 'Horizontal', 'performant-product-labels' ), $offset['x'] );
			self::field( 'y', __( 'Vertical', 'performant-product-labels' ), $offset['y'] );
			echo '<p><label><input type="checkbox" name="keep_data" value="1"' . checked( '1', get_option( self::KEEP_OPTION ), false ) . '> '
				. esc_html__( 'Keep print settings when the plugin is deleted', 'performant-product-labels' ) . '</label></p>';
			echo '<button type="submit" class="button">' . esc_html__( 'Save offsets', 'performant-product-labels' ) . '</button> ';
		} else {
			/* translators: 1: horizontal offset, 2: vertical offset, both in millimetres. */
			echo '<p>' . esc_html( sprintf( __( 'Horizontal %1$s mm, vertical %2$s mm.', 'performant-product-labels' ), self::show( $offset['x'] ), self::show( $offset['y'] ) ) ) . '</p>';
		}
		echo '<a href="' . esc_url( $calibrate ) . '" target="_blank" rel="noopener">' . esc_html__( 'Calibration page', 'performant-product-labels' ) . '</a>';
		echo $can_edit ? '</form>' : '';
		echo '</fieldset>';
	}

	/**
	 * One number input, in millimetres.
	 *
	 * @param string $name  Field name.
	 * @param string $label Visible label.
	 * @param float  $value Current value.
	 */
	private static function field( string $name, string $label, float $value ): void {
		echo '<label>' . esc_html( $label ) . ' <input type="number" name="' . esc_attr( $name ) . '" min="-10" max="10" step="0.1" value="' . esc_attr( self::show( $value ) ) . '"> '
			. esc_html__( 'mm', 'performant-product-labels' ) . '</label> ';
	}

	/**
	 * A value with a dot and one decimal, whatever the locale.
	 *
	 * @param float $value Millimetres.
	 */
	private static function show( float $value ): string {
		return sprintf( '%.1F', $value );
	}
}
