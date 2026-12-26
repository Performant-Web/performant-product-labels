<?php
/**
 * Uninstall: removes the plugin's option and user meta unless "Keep data" is ticked (SPEC §14).
 *
 * @package Performant\ProductLabels
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

// The plugin's classes need PHP 8: on older PHP they can't load, and the data stays.
if ( version_compare( PHP_VERSION, Performant\ProductLabels\Requirements::MIN_PHP, '>=' ) ) {
	require_once __DIR__ . '/src/Autoloader.php';
	Performant\ProductLabels\Autoloader::register( __DIR__ . '/src' );
	Performant\ProductLabels\Lifecycle::uninstall();
}
