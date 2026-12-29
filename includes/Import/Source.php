<?php
/**
 * Base for importers that read another SEO plugin's stored data.
 *
 * The data is read straight from the database, so the other plugin does not
 * need to be active (it can be deactivated before importing).
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Import;

use PolarBear\SeoTool\Meta\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Source.
 */
abstract class Source {

	/**
	 * Identifier, e.g. rank-math.
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Display name.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * Store that reads this plugin's per-object meta.
	 *
	 * @return Store
	 */
	abstract public function store();

	/**
	 * Meta key prefix per object type ('' = the type is not imported this way).
	 *
	 * @param string $object_type post|term|user.
	 * @return string
	 */
	abstract protected function meta_prefix( $object_type );

	/**
	 * Settings converted to our format (partial, unsanitized).
	 *
	 * @return array
	 */
	public function settings() {
		return array();
	}

	/**
	 * Whether the plugin left settings behind.
	 *
	 * @return bool
	 */
	public function has_settings() {
		return false;
	}

	/**
	 * Next batch of redirects after a cursor.
	 *
	 * @param int $cursor Last processed source ID.
	 * @param int $limit  Batch size.
	 * @return array{items: array[], cursor: int}
	 */
	public function redirects( $cursor, $limit ) {
		unset( $cursor, $limit );
		return array(
			'items'  => array(),
			'cursor' => 0,
		);
	}

	/**
	 * Number of redirects stored by the plugin.
	 *
	 * @return int
	 */
	public function count_redirects() {
		return 0;
	}

	/**
	 * Object IDs with this plugin's meta, after a cursor.
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $cursor      Last processed ID.
	 * @param int    $limit       Batch size.
	 * @return int[]
	 */
	public function object_ids( $object_type, $cursor, $limit ) {
		$prefix = $this->meta_prefix( $object_type );
		if ( '' === $prefix ) {
			return array();
		}
		global $wpdb;
		$like = $wpdb->esc_like( $prefix ) . '%';
		if ( 'post' === $object_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import over raw meta; caching would be stale immediately.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.post_id FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE pm.meta_key LIKE %s AND p.post_type <> 'revision' AND pm.post_id > %d ORDER BY pm.post_id ASC LIMIT %d", $wpdb->postmeta, $wpdb->posts, $like, $cursor, $limit ) );
		} elseif ( 'term' === $object_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import over raw meta.
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT term_id FROM %i WHERE meta_key LIKE %s AND term_id > %d ORDER BY term_id ASC LIMIT %d', $wpdb->termmeta, $like, $cursor, $limit ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import over raw meta.
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT user_id FROM %i WHERE meta_key LIKE %s AND user_id > %d ORDER BY user_id ASC LIMIT %d', $wpdb->usermeta, $like, $cursor, $limit ) );
		}
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Number of objects with this plugin's meta.
	 *
	 * @param string $object_type post|term|user.
	 * @return int
	 */
	public function count_objects( $object_type ) {
		$prefix = $this->meta_prefix( $object_type );
		if ( '' === $prefix ) {
			return 0;
		}
		global $wpdb;
		$like = $wpdb->esc_like( $prefix ) . '%';
		if ( 'post' === $object_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counted once per import screen load.
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pm.post_id) FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE pm.meta_key LIKE %s AND p.post_type <> 'revision'", $wpdb->postmeta, $wpdb->posts, $like ) );
		}
		if ( 'term' === $object_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counted once per import screen load.
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT term_id) FROM %i WHERE meta_key LIKE %s', $wpdb->termmeta, $like ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counted once per import screen load.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT user_id) FROM %i WHERE meta_key LIKE %s', $wpdb->usermeta, $like ) );
	}

	/**
	 * Per-object fields, adjusted for import (e.g. dropping data we generate ourselves).
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @return array
	 */
	public function fields( $object_type, $object_id ) {
		return $this->store()->get( $object_type, $object_id );
	}

	/**
	 * Reads an option as an array.
	 *
	 * @param string $name Option name.
	 * @return array
	 */
	protected static function option( $name ) {
		$value = get_option( $name, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Public post types worth importing settings for.
	 *
	 * @return string[]
	 */
	protected static function post_types() {
		return array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
	}

	/**
	 * Public taxonomies.
	 *
	 * @return string[]
	 */
	protected static function taxonomies() {
		return array_values( get_taxonomies( array( 'public' => true ) ) );
	}

	/**
	 * Sets $target[ $key ] when $source[ $from ] exists and is a non-empty scalar.
	 *
	 * @param array    $target   Target (by reference).
	 * @param string   $key      Target key.
	 * @param array    $source   Source array.
	 * @param string   $from     Source key.
	 * @param callable $convert  Optional converter.
	 * @return void
	 */
	protected static function pick( array &$target, $key, array $source, $from, $convert = null ) {
		if ( ! isset( $source[ $from ] ) || '' === $source[ $from ] || ( is_array( $source[ $from ] ) && ! $source[ $from ] ) ) {
			return;
		}
		$target[ $key ] = $convert ? call_user_func( $convert, $source[ $from ] ) : $source[ $from ];
	}
}
