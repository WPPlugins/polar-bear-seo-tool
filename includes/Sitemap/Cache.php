<?php
/**
 * Sitemap cache: transients keyed by a version number that is raised whenever
 * content or settings change, so stale entries are never read again.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * Cache.
 */
final class Cache {

	const VERSION_OPTION = 'pbseo_sitemap_version';

	/**
	 * Reads a cached value.
	 *
	 * @param string $key Key.
	 * @return mixed False when missing.
	 */
	public static function get( $key ) {
		return get_transient( self::key( $key ) );
	}

	/**
	 * Stores a value for 12 hours.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public static function set( $key, $value ) {
		set_transient( self::key( $key ), $value, 12 * HOUR_IN_SECONDS );
	}

	/**
	 * Invalidates everything cached so far.
	 *
	 * @return void
	 */
	public static function clear() {
		update_option( self::VERSION_OPTION, (int) get_option( self::VERSION_OPTION, 0 ) + 1, true );
	}

	/**
	 * Invalidates on post changes, ignoring revisions and autosaves.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function clear_for_post( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		self::clear();
	}

	/**
	 * Hooks invalidation.
	 *
	 * @return void
	 */
	public static function hook() {
		add_action( 'save_post', array( self::class, 'clear_for_post' ) );
		add_action( 'deleted_post', array( self::class, 'clear_for_post' ) );
		foreach ( array( 'created_term', 'edited_term', 'delete_term', 'pbseo_meta_updated', 'update_option_pbseo_settings', 'profile_update', 'deleted_user' ) as $hook ) {
			add_action( $hook, array( self::class, 'clear' ) );
		}
	}

	/**
	 * Transient name.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function key( $key ) {
		return 'pbseo_sm_' . (int) get_option( self::VERSION_OPTION, 0 ) . '_' . md5( $key );
	}
}
