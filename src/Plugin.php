<?php
/**
 * Plugin entry point.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		self::start( defined( 'WC_VERSION' ) ? (string) WC_VERSION : null );
	}

	/**
	 * Hook everything up for the given WooCommerce version, once; with WooCommerce missing or too old,
	 * only the notice on the Plugins screen (SPEC §14).
	 *
	 * @param string|null $wc_version Running WooCommerce version, or null when it isn't loaded.
	 */
	public static function start( ?string $wc_version ): void {
		if ( self::$booted ) {
			return;
		}
		if ( array() !== Requirements::wc_unmet( $wc_version ) ) {
			add_action( 'admin_notices', array( Requirements::class, 'render_wc_notice' ) );
			return;
		}
		self::$booted = true;

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		// Unconditional: export and erase requests can run outside wp-admin; the callbacks do the work.
		Privacy::register();

		if ( is_admin() ) {
			Print\Page::register();
			Print\Calibration::register();
			Admin\Picker::register();
			Admin\BulkAction::register();
			Admin\Settings::register();
			Admin\LayoutEditor::register();
			Admin\Logo::register();
			Admin\Diagnostics::register();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perflabels_loaded' );
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFLABELS_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFLABELS_FILE, true );
		}
	}
}
