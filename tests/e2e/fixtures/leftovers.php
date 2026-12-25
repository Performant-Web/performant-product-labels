<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\ProductLabels
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perflabels_like  = '%' . $wpdb->esc_like( 'perflabels' ) . '%';
$perflabels_found = array();
$perflabels_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perflabels_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perflabels_found[] = $where . ':' . $name;
	}
};

$perflabels_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perflabels_sites as $perflabels_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perflabels_site );
	}
	$perflabels_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perflabels_like ) );
	$perflabels_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perflabels_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perflabels_hooks ) {
		foreach ( array_keys( (array) $perflabels_hooks ) as $perflabels_hook ) {
			if ( false !== strpos( (string) $perflabels_hook, 'perflabels' ) ) {
				$perflabels_found[] = 'cron:' . $perflabels_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perflabels_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perflabels' ) . '%' ) );
	$perflabels_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perflabels_groups ) ) ) ) {
		$perflabels_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perflabels_groups} WHERE slug LIKE %s", $perflabels_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perflabels_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perflabels_like ) );
}
$perflabels_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perflabels_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perflabels*' ) as $perflabels_path ) {
	$perflabels_found[] = 'uploads:' . basename( (string) $perflabels_path );
}

$perflabels_found = array_values( array_unique( $perflabels_found ) );
sort( $perflabels_found );
echo wp_json_encode( $perflabels_found );
