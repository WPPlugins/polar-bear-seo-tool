<?php
/**
 * SEO field definitions: the single description of every per-object SEO value.
 *
 * REST, abilities (MCP), the editor UI, importers and bridge adapters all use
 * these logical field names. Storage keys are `_pbseo_{field}`.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Fields.
 */
final class Fields {

	const META_PREFIX = '_pbseo_';

	const ROBOTS_FLAGS = array( 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' );

	/**
	 * JSON schema of each field (draft-04 subset understood by WordPress REST).
	 *
	 * @return array<string,array>
	 */
	public static function schema() {
		return array(
			'title'               => array(
				'type'        => 'string',
				'description' => 'SEO title. May contain variables such as %title% and %sep%. Empty = use the template.',
			),
			'description'         => array(
				'type'        => 'string',
				'description' => 'Meta description. May contain variables. Empty = use the template.',
			),
			'focus_keywords'      => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'description' => 'Focus keywords; the first one is the primary keyword.',
			),
			'canonical'           => array(
				'type'        => 'string',
				'format'      => 'uri',
				'description' => 'Canonical URL. Empty = the object\'s own permalink.',
			),
			'robots'              => array(
				'type'        => 'array',
				'items'       => array(
					'type' => 'string',
					'enum' => self::ROBOTS_FLAGS,
				),
				'description' => 'Robots directives for this object. Empty = use the post type / taxonomy default.',
			),
			'robots_custom'       => array(
				'type'        => 'boolean',
				'description' => 'True when `robots` overrides the default (an empty list then means index, follow).',
			),
			'max_snippet'         => array(
				'type'        => 'integer',
				'description' => 'max-snippet value; -1 = no limit; null = global default.',
			),
			'max_image_preview'   => array(
				'type'        => 'string',
				'enum'        => array( '', 'none', 'standard', 'large' ),
				'description' => 'max-image-preview value; empty = global default.',
			),
			'max_video_preview'   => array(
				'type'        => 'integer',
				'description' => 'max-video-preview seconds; -1 = no limit; null = global default.',
			),
			'og_title'            => array(
				'type'        => 'string',
				'description' => 'Open Graph (Facebook) title. Empty = SEO title.',
			),
			'og_description'      => array(
				'type'        => 'string',
				'description' => 'Open Graph description. Empty = meta description.',
			),
			'og_image'            => array(
				'type'        => 'string',
				'format'      => 'uri',
				'description' => 'Open Graph image URL. Empty = featured image or site default.',
			),
			'og_image_id'         => array(
				'type'        => 'integer',
				'description' => 'Attachment ID of the Open Graph image (preferred over og_image).',
			),
			'twitter_title'       => array(
				'type'        => 'string',
				'description' => 'X/Twitter title. Empty = Open Graph title.',
			),
			'twitter_description' => array(
				'type'        => 'string',
				'description' => 'X/Twitter description. Empty = Open Graph description.',
			),
			'twitter_image'       => array(
				'type'        => 'string',
				'format'      => 'uri',
				'description' => 'X/Twitter image URL. Empty = Open Graph image.',
			),
			'twitter_card'        => array(
				'type'        => 'string',
				'enum'        => array( '', 'summary', 'summary_large_image' ),
				'description' => 'Card type; empty = global default.',
			),
			'primary_term'        => array(
				'type'        => 'integer',
				'description' => 'Primary category term ID (breadcrumbs, %category%, permalinks).',
			),
			'breadcrumb_title'    => array(
				'type'        => 'string',
				'description' => 'Shorter title used in breadcrumbs.',
			),
			'pillar'              => array(
				'type'        => 'boolean',
				'description' => 'Pillar (cornerstone) content flag.',
			),
			'schema'              => array(
				'type'        => 'array',
				'items'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
				'description' => 'Extra schema.org nodes (JSON-LD objects with @type) added to the page graph. An Article-family node here replaces the automatic one.',
			),
		);
	}

	/**
	 * Field names that apply to terms and users (no pillar, no primary term).
	 *
	 * @param string $object_type post|term|user.
	 * @return string[]
	 */
	public static function names( $object_type = 'post' ) {
		$names = array_keys( self::schema() );
		if ( 'post' !== $object_type ) {
			$names = array_values( array_diff( $names, array( 'pillar', 'primary_term', 'focus_keywords' ) ) );
			if ( 'term' === $object_type ) {
				$names[] = 'focus_keywords';
			}
		}
		return $names;
	}

	/**
	 * Empty value for a field.
	 *
	 * @param string $field Field name.
	 * @return mixed
	 */
	public static function empty_value( $field ) {
		$schema = self::schema();
		switch ( $schema[ $field ]['type'] ) {
			case 'array':
				return array();
			case 'boolean':
				return false;
			case 'integer':
				return in_array( $field, array( 'max_snippet', 'max_video_preview' ), true ) ? null : 0;
			default:
				return '';
		}
	}

	/**
	 * Sanitizes one field value. Unknown fields return null.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 */
	public static function sanitize( $field, $value ) {
		switch ( $field ) {
			case 'title':
			case 'og_title':
			case 'twitter_title':
			case 'breadcrumb_title':
				return self::sanitize_text( $value );
			case 'description':
			case 'og_description':
			case 'twitter_description':
				return self::sanitize_text( $value, true );
			case 'canonical':
			case 'og_image':
			case 'twitter_image':
				return esc_url_raw( (string) $value );
			case 'focus_keywords':
				if ( is_string( $value ) ) {
					$value = explode( ',', $value );
				}
				$value = array_map( array( self::class, 'sanitize_text' ), (array) $value );
				return array_values( array_unique( array_filter( array_map( 'trim', $value ), 'strlen' ) ) );
			case 'robots':
				return array_values( array_intersect( self::ROBOTS_FLAGS, array_map( 'strval', (array) $value ) ) );
			case 'robots_custom':
			case 'pillar':
				return (bool) rest_sanitize_boolean( $value );
			case 'max_snippet':
			case 'max_video_preview':
				return ( null === $value || '' === $value ) ? null : max( -1, (int) $value );
			case 'max_image_preview':
				return in_array( $value, array( 'none', 'standard', 'large' ), true ) ? $value : '';
			case 'twitter_card':
				return in_array( $value, array( 'summary', 'summary_large_image' ), true ) ? $value : '';
			case 'og_image_id':
			case 'primary_term':
				return absint( $value );
			case 'schema':
				return self::sanitize_schema( $value );
		}
		return null;
	}

	/**
	 * Like sanitize_text_field(), but keeps "%" sequences intact. Core strips
	 * anything that looks like a URL-encoded byte, which would turn the
	 * template variable %category% into "tegory%" and %date% into "te%".
	 *
	 * @param mixed $value     Raw value.
	 * @param bool  $multiline Keep line breaks (textarea).
	 * @return string
	 */
	public static function sanitize_text( $value, $multiline = false ) {
		$token = '{{pbseo-percent}}';
		$value = str_replace( '%', $token, (string) $value );
		$value = $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
		return str_replace( $token, '%', $value );
	}

	/**
	 * Sanitizes a list of JSON-LD nodes. Strings are run through sanitize_text_field
	 * except URLs; nesting is kept; nodes without @type are dropped.
	 *
	 * @param mixed $value Raw value (array or JSON string).
	 * @return array
	 */
	public static function sanitize_schema( $value ) {
		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		// A single node was passed instead of a list.
		if ( isset( $value['@type'] ) ) {
			$value = array( $value );
		}
		$clean = array();
		foreach ( $value as $node ) {
			if ( is_array( $node ) && ! empty( $node['@type'] ) ) {
				$clean[] = self::sanitize_schema_value( $node );
			}
		}
		return $clean;
	}

	/**
	 * Recursive helper for sanitize_schema().
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function sanitize_schema_value( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$key         = is_int( $key ) ? $key : preg_replace( '/[^A-Za-z0-9@_:\-]/', '', (string) $key );
				$out[ $key ] = self::sanitize_schema_value( $item );
			}
			return $out;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			return $value;
		}
		$value = (string) $value;
		if ( preg_match( '#^https?://#i', $value ) ) {
			return esc_url_raw( $value );
		}
		return wp_kses_post( $value );
	}

	/**
	 * Registers our own meta keys for posts, terms and users so they are editable
	 * through core REST (`meta` property) as well as our own routes.
	 *
	 * @return void
	 */
	public static function register() {
		$schema = self::schema();
		foreach ( array( 'post', 'term', 'user' ) as $object_type ) {
			foreach ( self::names( $object_type ) as $field ) {
				$field_schema = $schema[ $field ];
				$args         = array(
					'type'              => $field_schema['type'],
					'single'            => true,
					'default'           => self::empty_value( $field ),
					'sanitize_callback' => static function ( $value ) use ( $field ) {
						return self::sanitize( $field, $value );
					},
					'auth_callback'     => array( self::class, 'can_edit_meta' ),
					'show_in_rest'      => array( 'schema' => $field_schema ),
				);
				if ( null === $args['default'] ) {
					unset( $args['default'] );
					$args['type']                   = 'integer';
					$args['show_in_rest']['schema'] = array_merge( $field_schema, array( 'type' => array( 'integer', 'null' ) ) );
				}
				register_meta( $object_type, self::META_PREFIX . $field, $args );
			}
		}
	}

	/**
	 * Meta auth callback: core passes the object ID as the third argument.
	 *
	 * @param bool   $allowed   Whether allowed so far.
	 * @param string $meta_key  Meta key.
	 * @param int    $object_id Object ID.
	 * @return bool
	 */
	public static function can_edit_meta( $allowed, $meta_key, $object_id ) {
		unset( $allowed );
		$field = substr( $meta_key, strlen( self::META_PREFIX ) );
		return Access::can_edit_field( $field, self::object_type_from_filter(), (int) $object_id );
	}

	/**
	 * Guesses the object type from the auth filter currently running.
	 *
	 * @return string
	 */
	private static function object_type_from_filter() {
		$filter = current_filter();
		if ( 0 === strpos( $filter, 'auth_term_meta_' ) ) {
			return 'term';
		}
		if ( 0 === strpos( $filter, 'auth_user_meta_' ) ) {
			return 'user';
		}
		return 'post';
	}
}
