<?php
/**
 * Personal-data exporter, eraser and privacy-policy text for the print preferences (SPEC §13).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels;

use Performant\ProductLabels\Admin\Settings;
use Performant\ProductLabels\Layouts\Table;

/**
 * The only personal data the plugin keeps is each user's own print preferences (user meta
 * perflabels_prefs). WordPress's export and erase tools cover user meta only where a plugin
 * registers it, so this does (CORE C13).
 */
final class Privacy {

	/** Id of the exporter and the eraser. */
	public const ID = 'performant-product-labels';

	/** Group id of the exported item. */
	private const GROUP = 'perflabels-prefs';

	/** Plugin name shown with the suggested policy text. */
	private const PLUGIN_NAME = 'Performant Product Labels for WooCommerce';

	/** Hook unconditionally: export and erase requests run in admin and in the privacy request contexts. */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'add_eraser' ) );
		add_action( 'admin_init', array( self::class, 'add_policy_text' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param mixed $exporters Registered exporters.
	 * @return array<string,mixed>
	 */
	public static function add_exporter( $exporters ): array {
		$exporters             = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Label printing preferences', 'performant-product-labels' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param mixed $erasers Registered erasers.
	 * @return array<string,mixed>
	 */
	public static function add_eraser( $erasers ): array {
		$erasers             = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Label printing preferences', 'performant-product-labels' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * The preferences of the user with this email, as one item with readable values.
	 *
	 * @param string $email Email address from the request.
	 * @return array{data:array<int,array<string,mixed>>,done:bool}
	 */
	public static function export( $email ): array {
		$user_id = self::user_id( $email );
		if ( $user_id < 1 || ! metadata_exists( 'user', $user_id, Settings::PREFS_KEY ) ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$prefs  = Settings::prefs( $user_id );
		$layout = Table::get( $prefs['layout'] );
		$yes    = __( 'Yes', 'performant-product-labels' );
		$no     = __( 'No', 'performant-product-labels' );
		$data   = array(
			self::field( __( 'Layout', 'performant-product-labels' ), null !== $layout ? (string) $layout['label'] : $prefs['layout'] ),
			self::field( __( 'Show price', 'performant-product-labels' ), $prefs['price'] ? $yes : $no ),
			self::field( __( 'Barcode type', 'performant-product-labels' ), self::type_label( $prefs['type'] ) ),
			self::field( __( 'Barcode source', 'performant-product-labels' ), 'gtin' === $prefs['source'] ? 'GTIN' : 'SKU' ),
			self::field( __( 'Add the check digit', 'performant-product-labels' ), $prefs['check_digit'] ? $yes : $no ),
			self::field( __( 'Use capitals for Code 39', 'performant-product-labels' ), $prefs['code39_caps'] ? $yes : $no ),
		);

		return array(
			'data' => array(
				array(
					'group_id'    => self::GROUP,
					'group_label' => __( 'Label printing preferences', 'performant-product-labels' ),
					'item_id'     => self::GROUP . '-' . $user_id,
					'data'        => $data,
				),
			),
			'done' => true,
		);
	}

	/**
	 * Delete the preferences of the user with this email.
	 *
	 * @param string $email Email address from the request.
	 * @return array{items_removed:bool,items_retained:bool,messages:array<int,string>,done:bool}
	 */
	public static function erase( $email ): array {
		$user_id = self::user_id( $email );
		$removed = $user_id > 0 && metadata_exists( 'user', $user_id, Settings::PREFS_KEY )
			&& delete_user_meta( $user_id, Settings::PREFS_KEY );

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/** Suggest the privacy-policy text (Settings → Privacy → Policy Guide). */
	public static function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			self::PLUGIN_NAME,
			wp_kses_post(
				wpautop(
					__( "This plugin stores each user's label printing choices (sheet layout, whether to show the price, barcode type and source) in their user profile, to preselect them next time. It stores nothing about customers or visitors and sends nothing off the site.", 'performant-product-labels' )
				)
			)
		);
	}

	/**
	 * Readable name of a barcode type.
	 *
	 * @param string $type Stored type.
	 */
	private static function type_label( string $type ): string {
		$labels = array(
			'ean13'  => 'EAN-13',
			'upca'   => 'UPC-A',
			'code39' => 'Code 39',
			'gs1128' => 'GS1-128',
		);
		return $labels[ $type ] ?? 'Code 128';
	}

	/**
	 * One name and value of the exported item.
	 *
	 * @param string $name  Field name.
	 * @param string $value Readable value.
	 * @return array{name:string,value:string}
	 */
	private static function field( string $name, string $value ): array {
		return array(
			'name'  => $name,
			'value' => $value,
		);
	}

	/**
	 * The id of the user with this email, or 0.
	 *
	 * @param mixed $email Email address.
	 */
	private static function user_id( $email ): int {
		$user = is_string( $email ) && '' !== $email ? get_user_by( 'email', $email ) : false;
		return $user ? (int) $user->ID : 0;
	}
}
