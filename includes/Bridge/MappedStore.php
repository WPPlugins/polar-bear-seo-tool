<?php
/**
 * Base for stores that map our fields onto another plugin's meta keys.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Bridge;

use PolarBear\SeoTool\Meta\Fields;
use PolarBear\SeoTool\Meta\Store;

defined( 'ABSPATH' ) || exit;

/**
 * MappedStore.
 *
 * Subclasses describe simple 1:1 fields in map() and handle the rest
 * (robots, keywords, schema...) in read_special() / write_special().
 */
abstract class MappedStore implements Store {

	/**
	 * Field => meta key, per object type, for plain string/int/bool fields.
	 *
	 * @param string $object_type post|term|user.
	 * @return array<string,string>
	 */
	abstract protected function map( $object_type );

	/**
	 * Fields handled by read_special()/write_special().
	 *
	 * @param string $object_type post|term|user.
	 * @return string[]
	 */
	protected function special_fields( $object_type ) {
		unset( $object_type );
		return array();
	}

	/**
	 * Reads special fields.
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @return array
	 */
	protected function read_special( $object_type, $object_id ) {
		unset( $object_type, $object_id );
		return array();
	}

	/**
	 * Converts special fields into meta key => value (null = delete).
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID (0 when building meta_input for a new post).
	 * @param array  $fields      Special fields being written.
	 * @return array<string,mixed>
	 */
	protected function write_special( $object_type, $object_id, array $fields ) {
		unset( $object_type, $object_id, $fields );
		return array();
	}

	/**
	 * Our variable name => the other plugin's placeholder, for text fields.
	 * Empty when the other plugin uses the same %variable% syntax.
	 *
	 * @return array<string,string>
	 */
	protected function variables() {
		return array();
	}

	/**
	 * Translates our %variables% to the other plugin's syntax (or back).
	 *
	 * @param string $text    Text.
	 * @param bool   $reverse True to translate their syntax into ours.
	 * @return string
	 */
	protected function translate_variables( $text, $reverse = false ) {
		$map = array();
		foreach ( $this->variables() as $ours => $theirs ) {
			$map[ '%' . $ours . '%' ] = $theirs;
		}
		if ( ! $map || ! is_string( $text ) ) {
			return $text;
		}
		return strtr( $text, $reverse ? array_flip( $map ) : $map );
	}

	/**
	 * Translates a template written for the other plugin into our %variable% syntax (used by importers).
	 *
	 * @param string $text Template.
	 * @return string
	 */
	public function import_text( $text ) {
		return (string) $this->translate_variables( (string) $text, true );
	}

	/**
	 * Text fields whose variables are translated.
	 */
	const TEXT_FIELDS = array( 'title', 'description', 'og_title', 'og_description', 'twitter_title', 'twitter_description' );

	/**
	 * How a boolean is stored by the other plugin.
	 *
	 * @param bool $value Value.
	 * @return mixed
	 */
	protected function encode_bool( $value ) {
		return $value ? '1' : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	public function supported_fields( $object_type ) {
		return array_values( array_unique( array_merge( array_keys( $this->map( $object_type ) ), $this->special_fields( $object_type ) ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 */
	public function get( $object_type, $object_id ) {
		$out = array();
		foreach ( $this->map( $object_type ) as $field => $key ) {
			$raw = get_metadata( $object_type, $object_id, $key, true );
			if ( in_array( $field, self::TEXT_FIELDS, true ) ) {
				$raw = $this->translate_variables( $raw, true );
			}
			$out[ $field ] = '' === $raw ? Fields::empty_value( $field ) : Fields::sanitize( $field, $this->decode( $field, $raw ) );
		}
		return array_merge( $out, $this->read_special( $object_type, $object_id ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @param array  $fields      Field => value.
	 */
	public function set( $object_type, $object_id, array $fields ) {
		foreach ( $this->to_meta( $object_type, $object_id, $fields ) as $key => $value ) {
			if ( null === $value || '' === $value ) {
				delete_metadata( $object_type, $object_id, $key );
			} else {
				update_metadata( $object_type, $object_id, $key, wp_slash( $value ) );
			}
		}
		$this->after_set( $object_type, $object_id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $fields Field => value.
	 */
	public function post_meta_input( array $fields ) {
		return array_filter(
			$this->to_meta( 'post', 0, $fields ),
			static function ( $value ) {
				return null !== $value && '' !== $value;
			}
		);
	}

	/**
	 * Hook for caches the other plugin keeps (e.g. Yoast indexables).
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @return void
	 */
	protected function after_set( $object_type, $object_id ) {
		unset( $object_type, $object_id );
	}

	/**
	 * Converts fields into meta key => value.
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @param array  $fields      Field => value.
	 * @return array<string,mixed>
	 */
	private function to_meta( $object_type, $object_id, array $fields ) {
		$map     = $this->map( $object_type );
		$special = array();
		$meta    = array();
		foreach ( $fields as $field => $value ) {
			if ( in_array( $field, self::TEXT_FIELDS, true ) ) {
				$value = $this->translate_variables( $value );
			}
			if ( isset( $map[ $field ] ) ) {
				$meta[ $map[ $field ] ] = is_bool( $value ) ? $this->encode_bool( $value ) : ( 0 === $value ? null : $value );
			} elseif ( in_array( $field, $this->special_fields( $object_type ), true ) ) {
				$special[ $field ] = $value;
			}
		}
		if ( $special ) {
			$meta = array_merge( $meta, $this->write_special( $object_type, $object_id, $special ) );
		}
		return $meta;
	}

	/**
	 * Converts a stored raw value to our field format.
	 *
	 * @param string $field Field.
	 * @param mixed  $raw   Raw value.
	 * @return mixed
	 */
	protected function decode( $field, $raw ) {
		unset( $field );
		return $raw;
	}
}
