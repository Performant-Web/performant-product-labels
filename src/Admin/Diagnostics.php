<?php
/**
 * Copy diagnostics: the facts support needs, on the Print labels screen and in Site Health → Info (CORE C8).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Admin;

use Performant\ProductLabels\Labels\Builder;
use Performant\ProductLabels\Layouts\Table;

/**
 * Nothing is sent anywhere: the user copies the block and pastes it into a support request.
 * It never holds a user's prefs, a product, a SKU or a name (SPEC §6).
 */
final class Diagnostics {

	/** Site Health section key. */
	public const SECTION = 'performant-product-labels';

	/** Hook the Site Health section. */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'debug_information' ) );
	}

	/**
	 * Add our section to Site Health → Info.
	 *
	 * @param mixed $info Site Health sections.
	 * @return mixed
	 */
	public static function debug_information( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$fields = array();
		foreach ( self::facts() as $label => $value ) {
			$fields[ sanitize_key( $label ) ] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		$info[ self::SECTION ] = array(
			'label'  => __( 'Performant Product Labels for WooCommerce', 'performant-product-labels' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * The facts, label to value. Both places read this.
	 *
	 * @return array<string,string>
	 */
	public static function facts(): array {
		global $wpdb;
		$layouts = array_keys( Table::all() );
		$facts   = array(
			'Plugin version'        => defined( 'PERFLABELS_VERSION' ) ? (string) PERFLABELS_VERSION : 'unknown',
			'WordPress'             => get_bloginfo( 'version' ),
			'PHP'                   => PHP_VERSION,
			'Database'              => $wpdb->db_server_info(),
			'Web server'            => isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown',
			'WooCommerce'           => defined( 'WC_VERSION' ) ? (string) WC_VERSION : 'not active',
			'Multisite'             => is_multisite() ? 'yes' : 'no',
			'Home URL'              => self::home(),
			'Layouts'               => count( $layouts ) . ' (' . implode( ', ', $layouts ) . ')',
			'Layout rows ignored'   => (string) Table::ignored_count(),
			'Label cap'             => (string) Builder::cap(),
			'GTIN source available' => method_exists( \WC_Product::class, 'get_global_unique_id' ) ? 'yes' : 'no', // @phpstan-ignore function.alreadyNarrowedType
		);
		foreach ( $layouts as $id ) {
			$offset                   = Settings::offset( $id );
			$facts[ 'Offset ' . $id ] = sprintf( '%.1F, %.1F mm', $offset['x'], $offset['y'] );
		}
		$facts['Layouts with an image'] = (string) Logo::count();
		$facts['Active plugins']        = self::plugins();
		$facts['Theme']                 = self::theme();
		return $facts;
	}

	/** Scheme and host of the home URL, nothing else. */
	private static function home(): string {
		$parts = wp_parse_url( home_url() );
		return ( $parts['scheme'] ?? '' ) . '://' . ( $parts['host'] ?? '' );
	}

	/** Names and versions of the active plugins. */
	private static function plugins(): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', array() );
		// Network-active plugins are left out: reading them costs a query the screen's budget (SPEC §10) can't spare.
		$out = array();
		foreach ( $active as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$out[] = $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'];
			}
		}
		return implode( '; ', $out );
	}

	/** Name and version of the active theme. */
	private static function theme(): string {
		$theme = wp_get_theme();
		return $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' );
	}

	/** The facts as `Label: value` lines. */
	public static function text(): string {
		$lines = array();
		foreach ( self::facts() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	/** Echo the block, for people who manage WooCommerce only. */
	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return;
		}
		echo '<details class="perflabels-diagnostics"><summary style="padding:4px 0">' . esc_html__( 'Copy diagnostics', 'performant-product-labels' ) . '</summary>';
		echo '<p><label for="perflabels-diagnostics">' . esc_html__( 'Paste this into a support request. It holds no product, SKU or personal data.', 'performant-product-labels' ) . '</label></p>';
		echo '<textarea id="perflabels-diagnostics" class="large-text code" rows="12" readonly>' . esc_textarea( self::text() ) . '</textarea>';
		echo '<p><button type="button" class="button" id="perflabels-copy">' . esc_html__( 'Copy', 'performant-product-labels' ) . '</button> ';
		echo '<span id="perflabels-copied" aria-live="polite"></span></p></details>';
		$done = wp_json_encode( __( 'Copied.', 'performant-product-labels' ) );
		echo '<script>document.getElementById("perflabels-copy").addEventListener("click",function(){var t=document.getElementById("perflabels-diagnostics");'
			. 'if(navigator.clipboard){navigator.clipboard.writeText(t.value).then(function(){document.getElementById("perflabels-copied").textContent=' . $done . ';});}else{t.select();}});</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static script; $done is JSON-encoded.
	}
}
