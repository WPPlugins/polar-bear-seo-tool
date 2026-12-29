<?php
/**
 * Storage backend contract for SEO fields.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * A place SEO fields are read from and written to: our own meta, or another
 * SEO plugin's meta when running in bridge mode.
 */
interface Store {

	/**
	 * Machine name, e.g. `pbseo`, `rank-math`, `yoast`.
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Fields this store can hold for an object type.
	 *
	 * @param string $object_type post|term|user.
	 * @return string[]
	 */
	public function supported_fields( $object_type );

	/**
	 * Reads fields of one object. Unsupported fields are omitted.
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @return array<string,mixed>
	 */
	public function get( $object_type, $object_id );

	/**
	 * Writes already-sanitized fields of one object.
	 *
	 * @param string              $object_type post|term|user.
	 * @param int                 $object_id   Object ID.
	 * @param array<string,mixed> $fields      Field => value.
	 * @return void
	 */
	public function set( $object_type, $object_id, array $fields );

	/**
	 * Meta key => value pairs for `wp_insert_post( array( 'meta_input' => ... ) )`,
	 * so fields are in place before `save_post` runs (other plugins rebuild caches there).
	 *
	 * @param array<string,mixed> $fields Field => value.
	 * @return array<string,mixed>
	 */
	public function post_meta_input( array $fields );
}
