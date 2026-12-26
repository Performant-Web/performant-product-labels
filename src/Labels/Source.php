<?php
/**
 * Reads what a label needs from WooCommerce products. Never writes.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Labels;

use WC_Product;

/**
 * Turns product ids into label rows, loading products 100 at a time so the queries stay few (SPEC §10).
 */
final class Source {

	/** Products loaded per batch. */
	private const BATCH = 100;

	/**
	 * One row per printable product or variation, in the order of $ids.
	 *
	 * A variable product is replaced by its variations (menu order, then id); the parent comes first only if it has its own SKU.
	 *
	 * @param int[] $ids Product or variation ids.
	 * @return array<int,array{id:int,parent_id:int,name:string,sku:string,gtin:string,price:string,stock:?int}>
	 */
	public static function rows( array $ids ): array {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return array();
		}
		$rows = array();
		foreach ( array_chunk( array_map( 'absint', $ids ), self::BATCH ) as $chunk ) {
			foreach ( self::load( $chunk ) as $product ) {
				foreach ( self::expand( $product ) as $row ) {
					$rows[] = $row;
				}
			}
		}
		return $rows;
	}

	/**
	 * Loads products for one batch of ids, skipping what is not a live product.
	 *
	 * @param int[] $ids At most one batch.
	 * @return WC_Product[]
	 */
	private static function load( array $ids ): array {
		$ids = array_filter( $ids );
		if ( ! $ids ) {
			return array();
		}
		_prime_post_caches( $ids, true, true );
		$products = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof WC_Product && 'trash' !== $product->get_status() ) {
				$products[] = $product;
			}
		}
		return $products;
	}

	/**
	 * The rows a product stands for.
	 *
	 * @param WC_Product $product A loaded product.
	 * @return array<int,array{id:int,parent_id:int,name:string,sku:string,gtin:string,price:string,stock:?int}>
	 */
	private static function expand( WC_Product $product ): array {
		if ( ! $product->is_type( 'variable' ) ) {
			return array( self::row( $product ) );
		}
		$rows = array();
		if ( '' !== $product->get_sku( 'edit' ) ) {
			$rows[] = self::row( $product );
		}
		foreach ( array_chunk( self::variation_ids( $product->get_id() ), self::BATCH ) as $chunk ) {
			foreach ( self::load( $chunk ) as $variation ) {
				$rows[] = self::row( $variation );
			}
		}
		return $rows;
	}

	/**
	 * Variation ids of a parent, every status but trash.
	 *
	 * @param int $parent_id Variable product id.
	 * @return int[]
	 */
	private static function variation_ids( int $parent_id ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'              => 'product_variation',
					'post_parent'            => $parent_id,
					'post_status'            => array( 'publish', 'private', 'draft', 'pending', 'future' ),
					'orderby'                => array(
						'menu_order' => 'ASC',
						'ID'         => 'ASC',
					),
					'fields'                 => 'ids',
					'posts_per_page'         => -1,
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			)
		);
	}

	/**
	 * One label row.
	 *
	 * @param WC_Product $product A loaded product or variation.
	 * @return array{id:int,parent_id:int,name:string,sku:string,gtin:string,price:string,stock:?int}
	 */
	private static function row( WC_Product $product ): array {
		$stock = null;
		if ( $product->managing_stock() ) {
			$quantity = $product->get_stock_quantity();
			$stock    = null === $quantity ? null : max( 0, (int) $quantity );
		}
		return array(
			'id'        => $product->get_id(),
			'parent_id' => $product->get_parent_id(),
			'name'      => $product->get_name(),
			'sku'       => $product->get_sku( 'edit' ),
			'gtin'      => self::gtin( $product ),
			'price'     => self::price( $product ),
			'stock'     => $stock,
		);
	}

	/**
	 * The price as the shop displays it (tax setting included), as plain text.
	 *
	 * @param WC_Product $product A loaded product.
	 * @return string Empty for no price or a variable parent.
	 */
	private static function price( WC_Product $product ): string {
		if ( $product->is_type( 'variable' ) || '' === (string) $product->get_price( 'edit' ) ) {
			return '';
		}
		return html_entity_decode( wp_strip_all_tags( wc_price( (float) wc_get_price_to_display( $product ) ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * The product's GTIN from WooCommerce's own field (WC 9.2+), '' where this WooCommerce has none.
	 *
	 * @param WC_Product $product A loaded product.
	 */
	private static function gtin( WC_Product $product ): string {
		// WooCommerce older than 9.2 lacks the method; the stub PHPStan reads always has it.
		return method_exists( $product, 'get_global_unique_id' ) ? (string) $product->get_global_unique_id( 'edit' ) : ''; // @phpstan-ignore function.alreadyNarrowedType
	}
}
