<?php
/**
 * One image per layout, chosen from the site's own media library (SPEC §7 v0.3, "Logo and image labels").
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Admin;

use Performant\ProductLabels\Layouts\Table;

/**
 * Admin only. Stores an attachment ID per layout; never a URL, so nothing is loaded from outside (SPEC §6).
 * The print page draws the image in a later issue.
 */
final class Logo {

	/** Action name, and the nonce action. */
	public const ACTION = 'perflabels_logo';

	/** Option name: layout id → attachment ID. Not autoloaded. */
	public const OPTION = 'perflabels_logos';

	/** Hook the form handler and the script. */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * The attachment ID for a layout, or 0 when none is set or the attachment is gone or no longer an image.
	 *
	 * @param string $layout_id Layout id.
	 */
	public static function id( string $layout_id ): int {
		$all = get_option( self::OPTION, array() );
		$id  = is_array( $all ) && isset( $all[ $layout_id ] ) && is_numeric( $all[ $layout_id ] ) ? (int) $all[ $layout_id ] : 0;
		return $id > 0 && wp_attachment_is_image( $id ) ? $id : 0;
	}

	/**
	 * How many layouts have an image that still exists.
	 */
	public static function count(): int {
		$all = get_option( self::OPTION, array() );
		$n   = 0;
		foreach ( is_array( $all ) ? array_keys( $all ) : array() as $layout_id ) {
			if ( self::id( (string) $layout_id ) > 0 ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * The media modal and our script, on the Print labels screen for people who may change the image only.
	 *
	 * @param mixed $hook Hook suffix of the current admin screen.
	 */
	public static function enqueue( $hook ): void {
		if ( 'woocommerce_page_' . Picker::SLUG !== $hook || ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'perflabels-logo-picker', plugins_url( 'assets/js/logo-picker.js', PERFLABELS_FILE ), array(), PERFLABELS_VERSION, true );
	}

	/** Answer the form: redirect back to the Print labels screen, or wp_die() with the status. */
	public static function handle(): void {
		$response = self::response( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in response().
		if ( 302 !== $response['status'] ) {
			wp_die( esc_html( $response['body'] ), '', array( 'response' => (int) $response['status'] ) );
		}
		wp_safe_redirect( $response['body'] );
		exit;
	}

	/**
	 * Checks the request in order: capability, nonce, layout, attachment; then saves or removes.
	 *
	 * @param array<string,mixed> $request The POST fields.
	 * @return array{status:int,body:string} Status 302 carries the redirect URL as body.
	 */
	public static function response( array $request ): array {
		$denied = __( 'Sorry, you are not allowed to change the image on the labels.', 'performant-product-labels' );
		$nonce  = isset( $request['_wpnonce'] ) && is_string( $request['_wpnonce'] ) ? $request['_wpnonce'] : '';
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( $nonce, self::ACTION ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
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
		if ( ! empty( $request['remove'] ) ) {
			self::store( $layout['id'], 0 );
			return self::redirect( 'logo_removed' );
		}
		$raw = $request['attachment_id'] ?? 0;
		$id  = is_scalar( $raw ) && ctype_digit( (string) $raw ) ? (int) $raw : 0;
		if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
			return self::redirect( 'logo_invalid' );
		}
		self::store( $layout['id'], $id );
		return self::redirect( 'logo_saved' );
	}

	/**
	 * Save or (with 0) drop a layout's image; the option is deleted with its last entry and never autoloaded.
	 *
	 * @param string $layout_id Layout id.
	 * @param int    $id        Attachment ID, or 0 to remove.
	 */
	private static function store( string $layout_id, int $id ): void {
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		if ( $id > 0 ) {
			$all[ $layout_id ] = $id;
		} else {
			unset( $all[ $layout_id ] );
		}
		if ( array() === $all ) {
			delete_option( self::OPTION );
		} elseif ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $all, '', false );
		} else {
			update_option( self::OPTION, $all, false );
		}
	}

	/**
	 * A redirect back to the screen with a notice code.
	 *
	 * @param string $notice Notice code.
	 * @return array{status:int,body:string}
	 */
	private static function redirect( string $notice ): array {
		return array(
			'status' => 302,
			'body'   => add_query_arg( 'perflabels_notice', $notice, admin_url( 'admin.php?page=' . Picker::SLUG ) ),
		);
	}

	/**
	 * The notice for this section's redirects.
	 *
	 * @param string $notice Notice code.
	 */
	public static function notice( string $notice ): void {
		$text = array(
			'logo_saved'   => array( 'success', __( 'Image saved for this layout.', 'performant-product-labels' ) ),
			'logo_removed' => array( 'success', __( 'Image removed from this layout.', 'performant-product-labels' ) ),
			'logo_invalid' => array( 'error', __( 'Choose an image from the media library.', 'performant-product-labels' ) ),
		);
		if ( isset( $text[ $notice ] ) && current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			echo '<div class="notice notice-' . esc_attr( $text[ $notice ][0] ) . ' inline"><p>' . esc_html( $text[ $notice ][1] ) . '</p></div>';
		}
	}

	/**
	 * The "Image on the labels" fieldset: a thumbnail, and buttons for people who may change it.
	 *
	 * @param string $layout_id Layout id.
	 */
	public static function render( string $layout_id ): void {
		$id    = self::id( $layout_id );
		$thumb = $id > 0 ? wp_get_attachment_image( $id, 'thumbnail', false, array( 'style' => 'width:60px;height:auto' ) ) : '';
		echo '<fieldset class="perflabels-logo"><legend>' . esc_html__( 'Image on the labels', 'performant-product-labels' ) . '</legend>';
		echo '<p>' . ( '' !== $thumb ? wp_kses_post( $thumb ) : esc_html__( 'No image', 'performant-product-labels' ) ) . '</p>';
		if ( current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
			echo '<input type="hidden" name="layout" value="' . esc_attr( $layout_id ) . '">';
			wp_nonce_field( self::ACTION );
			echo '<label id="perflabels-logo-id-label" for="perflabels-logo-id">' . esc_html__( 'Image ID from the media library', 'performant-product-labels' ) . '</label> ';
			echo '<input type="number" min="1" id="perflabels-logo-id" name="attachment_id" value="' . esc_attr( $id > 0 ? (string) $id : '' ) . '"> ';
			echo '<button type="submit" class="button" id="perflabels-logo-choose">' . esc_html__( 'Choose image', 'performant-product-labels' ) . '</button> ';
			if ( $id > 0 ) {
				echo '<button type="submit" class="button" name="remove" value="1">' . esc_html__( 'Remove image', 'performant-product-labels' ) . '</button>';
			}
			echo '</form>';
		}
		echo '</fieldset>';
	}
}
