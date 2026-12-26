<?php
/**
 * The few WooCommerce symbols the plugin calls, for PHPStan only (never loaded at runtime or by PHPUnit).
 *
 * @package Performant\ProductLabels
 */

// phpcs:disable

class WC_Product {
	public function get_id(): int {}
	public function get_parent_id(): int {}
	public function get_name(): string {}
	public function get_status(): string {}
	public function get_sku( string $context = 'view' ): string {}
	public function get_global_unique_id( string $context = 'view' ): string {}
	/** @return string|float */
	public function get_price( string $context = 'view' ) {}
	public function managing_stock(): bool {}
	public function get_stock_quantity(): ?int {}
	/** @param string|string[] $type */
	public function is_type( $type ): bool {}
}

/** @return WC_Product|false */
function wc_get_product( $the_product = false ) {}
function wc_get_price_to_display( WC_Product $product ): float {}
function wc_price( float $price ): string {}
