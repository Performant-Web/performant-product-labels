<?php
/**
 * The "Print labels" bulk action on Products → All Products (SPEC F1).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Admin;

/**
 * Admin only. Offers the action and redirects a submission to the Print labels screen; nothing is written (SPEC §6, §9).
 */
final class BulkAction {

	/** The bulk action's key. */
	public const ACTION = 'perflabels_print';

	/** Hook the product list's bulk actions. */
	public static function register(): void {
		add_filter( 'bulk_actions-edit-product', array( self::class, 'offer' ) );
		add_filter( 'handle_bulk_actions-edit-product', array( self::class, 'handle' ), 10, 3 ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's hook name.
	}

	/**
	 * Add "Print labels" for people who may edit products.
	 *
	 * @param array<string,string> $actions The bulk actions.
	 * @return array<string,string>
	 */
	public static function offer( array $actions ): array {
		if ( current_user_can( 'edit_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			$actions[ self::ACTION ] = __( 'Print labels', 'performant-product-labels' );
		}
		return $actions;
	}

	/**
	 * Turn a submission into a redirect to the Print labels screen with the selected ids.
	 *
	 * @param string $redirect The redirect WordPress would use.
	 * @param string $action   The bulk action submitted.
	 * @param int[]  $ids      The selected product ids.
	 * @return string
	 */
	public static function handle( $redirect, $action, $ids ): string {
		if ( self::ACTION !== $action || ! current_user_can( 'edit_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return (string) $redirect;
		}
		$picks = Picker::ids( implode( ',', (array) $ids ) );
		return add_query_arg(
			array(
				'page' => Picker::SLUG,
				'ids'  => implode( ',', $picks ),
			),
			admin_url( 'admin.php' )
		);
	}
}
