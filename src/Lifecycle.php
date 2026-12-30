<?php
/**
 * Uninstall: removes our option and user meta unless "Keep data" is ticked (SPEC §14).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels;

use Performant\ProductLabels\Admin\Settings;
use Performant\ProductLabels\Layouts;

/**
 * Called from uninstall.php. Products are never touched; deactivation does nothing.
 */
final class Lifecycle {

	/**
	 * Clean every site (multisite: each one by its own box), then the network-wide user meta
	 * unless any site keeps its data.
	 */
	public static function uninstall(): void {
		$kept = false;
		if ( is_multisite() ) {
			$sites = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $sites as $site_id ) {
				switch_to_blog( (int) $site_id );
				$kept = self::uninstall_site() || $kept;
				restore_current_blog();
			}
		} else {
			$kept = self::uninstall_site();
		}

		if ( ! $kept ) {
			$prefs_meta = Settings::PREFS_KEY;
			delete_metadata( 'user', 0, $prefs_meta, '', true );
		}
	}

	/**
	 * Remove this site's options unless its box is ticked.
	 *
	 * @return bool Whether this site keeps its data.
	 */
	private static function uninstall_site(): bool {
		if ( '1' === get_option( Settings::KEEP_OPTION ) ) {
			return true;
		}
		delete_option( Settings::OFFSETS_OPTION );
		delete_option( Layouts\Custom::OPTION );
		delete_option( Admin\Logo::OPTION );
		delete_option( Settings::KEEP_OPTION );
		return false;
	}
}
