<?php
/**
 * Uninstall removes our option and user meta unless "Keep data" is ticked (SPEC §14).
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Lifecycle::uninstall(), single site and multisite.
 */
class LifecycleTest extends WP_UnitTestCase {

	/**
	 * Attachment seeded as a logo.
	 *
	 * @var int
	 */
	private int $attachment = 0;

	/**
	 * Our option names in this site's options table.
	 *
	 * @return string[]
	 */
	private function our_options(): array {
		global $wpdb;
		wp_cache_flush();
		return $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", 'perflabels\_%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Our user meta keys, network-wide.
	 *
	 * @return string[]
	 */
	private function our_user_meta(): array {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", 'perflabels\_%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Two users with print preferences and a post with meta, plus offsets on this site.
	 *
	 * @return int The post id.
	 */
	private function seed(): int {
		foreach ( self::factory()->user->create_many( 2 ) as $user_id ) {
			update_user_meta( $user_id, 'perflabels_prefs', array( 'layout' => 'a4-3x8' ) );
		}
		update_option( 'perflabels_offsets', array( 'a4-3x8' => array( 1, 1 ) ), false );
		update_option( 'perflabels_custom_layouts', array( array( 'id' => 'custom-1' ) ), false );
		$this->attachment = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/png',
				'file'           => 'logo.png',
			)
		);
		update_option( 'perflabels_logos', array( 'a4-3x8' => $this->attachment ), false );
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_sku', 'ABC-1' );
		return $post_id;
	}

	public function test_uninstall_removes_everything_and_leaves_products_alone(): void {
		$post_id = $this->seed();
		$before  = get_post_meta( $post_id );

		Lifecycle::uninstall();

		$this->assertSame( array(), $this->our_options() );
		$this->assertSame( array(), $this->our_user_meta() );
		$this->assertNotNull( get_post( $this->attachment ), 'the media library is never touched' );
		wp_cache_flush();
		$this->assertSame( $before, get_post_meta( $post_id ) );
	}

	public function test_keep_data_keeps_offsets_and_prefs(): void {
		$this->seed();
		update_option( 'perflabels_keep_data', '1', false );

		Lifecycle::uninstall();

		$this->assertContains( 'perflabels_offsets', $this->our_options() );
		$this->assertContains( 'perflabels_custom_layouts', $this->our_options() );
		$this->assertContains( 'perflabels_logos', $this->our_options() );
		$this->assertCount( 2, $this->our_user_meta() );
	}

	public function test_multisite_cleans_every_site_and_keeps_a_ticked_one(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite run only.' );
		}
		$this->seed();
		$second = self::factory()->blog->create();
		$third  = self::factory()->blog->create();
		foreach ( array( $second, $third ) as $site ) {
			switch_to_blog( $site );
			update_option( 'perflabels_offsets', array( 'a4-3x8' => array( 1, 1 ) ), false );
			update_option( 'perflabels_custom_layouts', array( array( 'id' => 'custom-1' ) ), false );
			restore_current_blog();
		}

		Lifecycle::uninstall();

		$this->assertSame( array(), $this->our_options() );
		foreach ( array( $second, $third ) as $site ) {
			switch_to_blog( $site );
			$this->assertSame( array(), $this->our_options() );
			restore_current_blog();
		}
		$this->assertSame( array(), $this->our_user_meta() );

		$this->seed();
		foreach ( array( $second, $third ) as $site ) {
			switch_to_blog( $site );
			update_option( 'perflabels_offsets', array( 'a4-3x8' => array( 2, 2 ) ), false );
			update_option( 'perflabels_custom_layouts', array( array( 'id' => 'custom-1' ) ), false );
			restore_current_blog();
		}
		// Only the second site ticks "Keep data"; the third is not ticked and must lose everything.
		switch_to_blog( $second );
		update_option( 'perflabels_keep_data', '1', false );
		restore_current_blog();

		Lifecycle::uninstall();

		$this->assertSame( array(), $this->our_options() );
		switch_to_blog( $second );
		$this->assertContains( 'perflabels_offsets', $this->our_options() );
		$this->assertContains( 'perflabels_custom_layouts', $this->our_options() );
		restore_current_blog();
		switch_to_blog( $third );
		$this->assertNotContains( 'perflabels_custom_layouts', $this->our_options() );
		restore_current_blog();
		$this->assertCount( 2, $this->our_user_meta() );
	}
}
