<?php
/**
 * Add, edit and delete custom sheet sizes on the Print labels screen (SPEC §9, v0.3).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Admin;

use Performant\ProductLabels\Layouts\Custom;

/**
 * Admin only; the section and both actions need manage_woocommerce (shop-wide print settings, SPEC §13).
 */
final class LayoutEditor {

	/** Save action name, and its nonce action. */
	public const SAVE = 'perflabels_layout_save';

	/** Delete action name, and its nonce action. */
	public const DELETE = 'perflabels_layout_delete';

	/** Notices this section owns. */
	private const NOTICES = array( 'layout_saved', 'layout_deleted', 'layout_invalid', 'layout_full' );

	/** Form fields: name => label. Lengths are millimetres. */
	private const FIELDS = array( 'page_w', 'page_h', 'cols', 'rows', 'cell_w', 'cell_h', 'margin_top', 'margin_left', 'gap_x', 'gap_y' );

	/**
	 * Visible labels of the number fields.
	 *
	 * @return array<string,string>
	 */
	private static function labels(): array {
		return array(
			'page_w'      => __( 'Page width', 'performant-product-labels' ),
			'page_h'      => __( 'Page height', 'performant-product-labels' ),
			'cols'        => __( 'Columns', 'performant-product-labels' ),
			'rows'        => __( 'Rows', 'performant-product-labels' ),
			'cell_w'      => __( 'Label width', 'performant-product-labels' ),
			'cell_h'      => __( 'Label height', 'performant-product-labels' ),
			'margin_top'  => __( 'Top margin', 'performant-product-labels' ),
			'margin_left' => __( 'Left margin', 'performant-product-labels' ),
			'gap_x'       => __( 'Horizontal gap', 'performant-product-labels' ),
			'gap_y'       => __( 'Vertical gap', 'performant-product-labels' ),
		);
	}

	/** Hook both handlers. */
	public static function register(): void {
		add_action( 'admin_post_' . self::SAVE, array( self::class, 'handle_save' ) );
		add_action( 'admin_post_' . self::DELETE, array( self::class, 'handle_delete' ) );
	}

	/** Answer the save form. */
	public static function handle_save(): void {
		self::finish( self::response( wp_unslash( $_POST ), self::SAVE ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in response().
	}

	/** Answer the delete form. */
	public static function handle_delete(): void {
		self::finish( self::response( wp_unslash( $_POST ), self::DELETE ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in response().
	}

	/**
	 * Redirect on 302, else wp_die() with the status.
	 *
	 * @param array{status:int,body:string} $response Outcome.
	 */
	private static function finish( array $response ): void {
		if ( 302 !== $response['status'] ) {
			wp_die( esc_html( $response['body'] ), '', array( 'response' => (int) $response['status'] ) );
		}
		wp_safe_redirect( $response['body'] );
		exit;
	}

	/**
	 * Checks in order: capability, nonce; then saves or deletes.
	 *
	 * @param array<string,mixed> $request The POST fields.
	 * @param string              $action  self::SAVE or self::DELETE.
	 * @return array{status:int,body:string} Status 302 carries the redirect URL as body.
	 */
	public static function response( array $request, string $action ): array {
		$denied = __( 'Sorry, you are not allowed to change sheet sizes.', 'performant-product-labels' );
		$nonce  = isset( $request['_wpnonce'] ) && is_string( $request['_wpnonce'] ) ? $request['_wpnonce'] : '';
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( $nonce, $action ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return array(
				'status' => 403,
				'body'   => $denied,
			);
		}
		$id = is_string( $request['id'] ?? null ) ? $request['id'] : '';

		if ( self::DELETE === $action ) {
			if ( ! Custom::delete( $id ) ) {
				return self::gone();
			}
			return self::redirect( 'layout_deleted' );
		}

		$result = Custom::save( $request, $id );
		if ( $result['ok'] ) {
			return self::redirect( 'layout_saved' );
		}
		if ( 'unknown' === $result['error'] ) {
			return self::gone();
		}
		if ( 'full' === $result['error'] ) {
			return self::redirect( 'layout_full' );
		}
		$carry = array();
		foreach ( array_merge( array( 'label' ), self::FIELDS ) as $field ) {
			$carry[ $field ] = is_scalar( $request[ $field ] ?? null ) ? substr( (string) $request[ $field ], 0, 80 ) : '';
		}
		if ( '' !== $id ) {
			$carry['perflabels_edit'] = $id;
		}
		return self::redirect( 'layout_invalid', $carry );
	}

	/**
	 * The 400 for an unknown or built-in id.
	 *
	 * @return array{status:int,body:string}
	 */
	private static function gone(): array {
		return array(
			'status' => 400,
			'body'   => __( 'This sheet size no longer exists.', 'performant-product-labels' ),
		);
	}

	/**
	 * A 302 back to the Print labels screen.
	 *
	 * @param string               $notice Notice code.
	 * @param array<string,string> $extra  More query arguments.
	 * @return array{status:int,body:string}
	 */
	private static function redirect( string $notice, array $extra = array() ): array {
		return array(
			'status' => 302,
			'body'   => add_query_arg( array_map( 'rawurlencode', array_merge( $extra, array( 'perflabels_notice' => $notice ) ) ), admin_url( 'admin.php?page=perflabels' ) ),
		);
	}

	/** Echo the "Custom sheet sizes" section, for users who may change shop-wide print settings. */
	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return;
		}
		$query = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen.
		$rows  = Custom::rows();
		$edit  = is_string( $query['perflabels_edit'] ?? null ) ? $query['perflabels_edit'] : '';
		$open  = '' !== $edit || ( is_string( $query['perflabels_notice'] ?? null ) && in_array( $query['perflabels_notice'], self::NOTICES, true ) );

		echo '<details class="perflabels-layouts"' . ( $open ? ' open' : '' ) . '><summary style="padding:4px 0">' . esc_html__( 'Custom sheet sizes', 'performant-product-labels' ) . '</summary>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No custom sheet sizes yet.', 'performant-product-labels' ) . '</p>';
		} else {
			self::table( $rows );
		}
		$values = array();
		foreach ( $rows as $row ) {
			if ( $row['id'] === $edit ) {
				$values = $row;
			}
		}
		if ( ! $values ) {
			$edit   = '';
			$values = array_intersect_key( $query, array_flip( array_merge( array( 'label' ), self::FIELDS ) ) );
		}
		self::form( $edit, $values );
		echo '</details>';
	}

	/**
	 * The notice for this section's redirects.
	 *
	 * @param string $notice Notice code.
	 */
	public static function notice( string $notice ): void {
		$text = array(
			'layout_saved'   => array( 'success', __( 'Sheet size saved. It is in the Layout list.', 'performant-product-labels' ) ),
			'layout_deleted' => array( 'success', __( 'Sheet size deleted.', 'performant-product-labels' ) ),
			'layout_invalid' => array( 'error', __( "This sheet size doesn't fit its page: check the label sizes, margins and gaps.", 'performant-product-labels' ) ),
			'layout_full'    => array( 'warning', __( 'You have 20 custom sheet sizes, the most this screen keeps. Delete one to add another.', 'performant-product-labels' ) ),
		);
		if ( isset( $text[ $notice ] ) && current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			echo '<div class="notice notice-' . esc_attr( $text[ $notice ][0] ) . ' inline"><p>' . esc_html( $text[ $notice ][1] ) . '</p></div>';
		}
	}

	/**
	 * The table of custom rows.
	 *
	 * @param list<array<string,mixed>> $rows Custom rows.
	 */
	private static function table( array $rows ): void {
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Name', 'performant-product-labels' ), __( 'Page (mm)', 'performant-product-labels' ), __( 'Grid', 'performant-product-labels' ), __( 'Label (mm)', 'performant-product-labels' ), '' ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$edit = add_query_arg(
				array(
					'page'            => 'perflabels',
					'perflabels_edit' => $row['id'],
				),
				admin_url( 'admin.php' )
			);
			echo '<tr><td>' . esc_html( (string) $row['label'] ) . '</td>';
			echo '<td>' . esc_html( self::num( $row['page_w'] ) . ' × ' . self::num( $row['page_h'] ) ) . '</td>';
			echo '<td>' . esc_html( $row['cols'] . ' × ' . $row['rows'] ) . '</td>';
			echo '<td>' . esc_html( self::num( $row['cell_w'] ) . ' × ' . self::num( $row['cell_h'] ) ) . '</td><td>';
			echo '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'performant-product-labels' ) . '</a> ';
			echo '<form method="post" style="display:inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::DELETE ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $row['id'] ) . '">';
			wp_nonce_field( self::DELETE, '_wpnonce', false );
			echo '<button type="submit" class="button-link-delete">' . esc_html__( 'Delete', 'performant-product-labels' ) . '</button></form>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The add/edit form.
	 *
	 * @param string              $edit   Id being edited, or empty.
	 * @param array<string,mixed> $values Prefill values.
	 */
	private static function form( string $edit, array $values ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::SAVE ) . '">';
		if ( '' !== $edit ) {
			echo '<input type="hidden" name="id" value="' . esc_attr( $edit ) . '">';
		}
		wp_nonce_field( self::SAVE, '_wpnonce', false );
		$label = is_scalar( $values['label'] ?? null ) ? (string) $values['label'] : '';
		echo '<p><label>' . esc_html__( 'Name', 'performant-product-labels' ) . ' <input type="text" name="label" maxlength="60" required value="' . esc_attr( $label ) . '"></label></p><p>';
		foreach ( self::labels() as $name => $text ) {
			$whole = in_array( $name, array( 'cols', 'rows' ), true );
			$value = is_scalar( $values[ $name ] ?? null ) ? (string) $values[ $name ] : '';
			echo '<label>' . esc_html( $text ) . ' <input type="number" name="' . esc_attr( $name ) . '" required min="0" step="' . ( $whole ? '1' : '0.1' ) . '" value="' . esc_attr( $value ) . '">'
				. ( $whole ? '' : ' ' . esc_html__( 'mm', 'performant-product-labels' ) ) . '</label> ';
		}
		echo '</p><button type="submit" class="button">' . esc_html( '' === $edit ? __( 'Add sheet size', 'performant-product-labels' ) : __( 'Save sheet size', 'performant-product-labels' ) ) . '</button>';
		if ( '' !== $edit ) {
			echo ' <a href="' . esc_url( admin_url( 'admin.php?page=perflabels' ) ) . '">' . esc_html__( 'Cancel', 'performant-product-labels' ) . '</a>';
		}
		echo '</form>';
	}

	/**
	 * A length with one decimal, whatever the locale.
	 *
	 * @param mixed $value Millimetres.
	 */
	private static function num( $value ): string {
		return sprintf( '%.1F', (float) ( is_scalar( $value ) ? $value : 0 ) );
	}
}
