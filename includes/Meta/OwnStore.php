<?php
/**
 * Our own meta storage (`_pbseo_*` keys).
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * OwnStore.
 */
final class OwnStore implements Store {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'pbseo';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	public function supported_fields( $object_type ) {
		return Fields::names( $object_type );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 */
	public function get( $object_type, $object_id ) {
		$out = array();
		foreach ( $this->supported_fields( $object_type ) as $field ) {
			$key = Fields::META_PREFIX . $field;
			if ( metadata_exists( $object_type, $object_id, $key ) ) {
				$out[ $field ] = Fields::sanitize( $field, get_metadata( $object_type, $object_id, $key, true ) );
			} else {
				$out[ $field ] = Fields::empty_value( $field );
			}
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @param array  $fields      Field => value.
	 */
	public function set( $object_type, $object_id, array $fields ) {
		foreach ( $fields as $field => $value ) {
			$key = Fields::META_PREFIX . $field;
			if ( self::is_empty( $field, $value ) ) {
				delete_metadata( $object_type, $object_id, $key );
			} else {
				update_metadata( $object_type, $object_id, $key, wp_slash( $value ) );
			}
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $fields Field => value.
	 */
	public function post_meta_input( array $fields ) {
		$out = array();
		foreach ( $fields as $field => $value ) {
			if ( ! self::is_empty( $field, $value ) ) {
				$out[ Fields::META_PREFIX . $field ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Empty values are deleted instead of stored, keeping the meta table small.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	private static function is_empty( $field, $value ) {
		if ( 0 === $value ) {
			// 0 is meaningful for max-snippet / max-video-preview, empty for IDs.
			return ! in_array( $field, array( 'max_snippet', 'max_video_preview' ), true );
		}
		return null === $value || '' === $value || array() === $value || false === $value;
	}
}
