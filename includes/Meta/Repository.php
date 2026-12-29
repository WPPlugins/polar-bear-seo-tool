<?php
/**
 * Single entry point to read and write SEO fields of any object.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Meta;

use PolarBear\SeoTool\Bridge\Detector;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Repository.
 */
final class Repository {

	/**
	 * The store in use (own meta or a bridge adapter).
	 *
	 * @return Store
	 */
	public static function store() {
		$bridge = Detector::bridge_store();
		return $bridge ? $bridge : new OwnStore();
	}

	/**
	 * Reads every supported field of an object.
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @return array<string,mixed>
	 */
	public static function get( $object_type, $object_id ) {
		return self::store()->get( $object_type, (int) $object_id );
	}

	/**
	 * Reads one field (sanitized). Missing/unsupported = empty value.
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @param string $field       Field name.
	 * @return mixed
	 */
	public static function field( $object_type, $object_id, $field ) {
		$all = self::get( $object_type, $object_id );
		return array_key_exists( $field, $all ) ? $all[ $field ] : Fields::empty_value( $field );
	}

	/**
	 * Sanitizes a raw field array. Unknown fields and fields the store cannot hold
	 * are reported as skipped rather than silently dropped.
	 *
	 * @param string $object_type post|term|user.
	 * @param array  $raw         Raw field => value.
	 * @return array{fields: array, skipped: string[]}
	 */
	public static function prepare( $object_type, array $raw ) {
		$supported = self::store()->supported_fields( $object_type );
		$fields    = array();
		$skipped   = array();
		foreach ( $raw as $field => $value ) {
			if ( ! in_array( $field, $supported, true ) ) {
				$skipped[] = (string) $field;
				continue;
			}
			$fields[ $field ] = Fields::sanitize( $field, $value );
		}
		return array(
			'fields'  => $fields,
			'skipped' => $skipped,
		);
	}

	/**
	 * Updates fields of an object after permission checks per field.
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @param array  $raw         Raw field => value.
	 * @return array{updated: string[], skipped: string[]}|WP_Error
	 */
	public static function update( $object_type, $object_id, array $raw ) {
		$object_id = (int) $object_id;
		if ( ! Access::can_edit_object( $object_type, $object_id ) ) {
			return new WP_Error( 'pbseo_forbidden', __( 'You cannot edit this item.', 'polar-bear-seo-tool' ), array( 'status' => 403 ) );
		}
		$prepared = self::prepare( $object_type, $raw );
		foreach ( array_keys( $prepared['fields'] ) as $field ) {
			if ( ! Access::can_edit_field( $field, $object_type, $object_id ) ) {
				return new WP_Error(
					'pbseo_forbidden_field',
					/* translators: %s: SEO field name. */
					sprintf( __( 'You cannot edit the SEO field "%s".', 'polar-bear-seo-tool' ), $field ),
					array( 'status' => 403 )
				);
			}
		}
		self::store()->set( $object_type, $object_id, $prepared['fields'] );

		/**
		 * Fires after SEO fields of an object were saved.
		 *
		 * @param string $object_type post|term|user.
		 * @param int    $object_id   Object ID.
		 * @param array  $fields      Saved field => value.
		 */
		do_action( 'pbseo_meta_updated', $object_type, $object_id, $prepared['fields'] );

		return array(
			'updated' => array_keys( $prepared['fields'] ),
			'skipped' => $prepared['skipped'],
		);
	}
}
