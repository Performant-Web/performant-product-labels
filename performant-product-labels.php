<?php
/**
 * Plugin Name:       Performant Product Labels for WooCommerce
 * Description:       Print product and shelf labels with name, SKU, price and a barcode on common label sheets, from your browser. No account, nothing sent anywhere.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.2
 * WC tested up to:     11.4.1
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-product-labels
 *
 * @package Performant\ProductLabels
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFLABELS_VERSION', '0.1.0' );
define( 'PERFLABELS_FILE', __FILE__ );
define( 'PERFLABELS_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\ProductLabels\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\ProductLabels\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\ProductLabels\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\ProductLabels\Plugin::class, 'boot' ) );
