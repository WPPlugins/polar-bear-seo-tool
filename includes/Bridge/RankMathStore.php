<?php
/**
 * Bridge store for Rank Math meta keys.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Bridge;

defined( 'ABSPATH' ) || exit;

/**
 * RankMathStore. Rank Math uses the same %variable% syntax as we do.
 */
final class RankMathStore extends MappedStore {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'rank-math';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	protected function map( $object_type ) {
		$map = array(
			'title'            => 'rank_math_title',
			'description'      => 'rank_math_description',
			'canonical'        => 'rank_math_canonical_url',
			'og_title'         => 'rank_math_facebook_title',
			'og_description'   => 'rank_math_facebook_description',
			'og_image'         => 'rank_math_facebook_image',
			'og_image_id'      => 'rank_math_facebook_image_id',
			'twitter_card'     => 'rank_math_twitter_card_type',
			'breadcrumb_title' => 'rank_math_breadcrumb_title',
		);
		if ( 'post' === $object_type ) {
			$map['primary_term'] = 'rank_math_primary_category';
			$map['pillar']       = 'rank_math_pillar_content';
		}
		return $map;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	protected function special_fields( $object_type ) {
		$fields = array( 'robots', 'robots_custom', 'max_snippet', 'max_image_preview', 'max_video_preview', 'twitter_title', 'twitter_description', 'twitter_image', 'schema' );
		if ( 'user' !== $object_type ) {
			$fields[] = 'focus_keywords';
		}
		return $fields;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param bool $value Value.
	 */
	protected function encode_bool( $value ) {
		return $value ? 'on' : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $field Field.
	 * @param mixed  $raw   Raw.
	 */
	protected function decode( $field, $raw ) {
		return 'pillar' === $field ? 'on' === $raw : $raw;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 */
	protected function read_special( $object_type, $object_id ) {
		$robots   = (array) get_metadata( $object_type, $object_id, 'rank_math_robots', true );
		$robots   = array_filter( $robots );
		$advanced = (array) get_metadata( $object_type, $object_id, 'rank_math_advanced_robots', true );
		$use_fb   = 'off' !== get_metadata( $object_type, $object_id, 'rank_math_twitter_use_facebook', true );

		$out = array(
			'robots'              => array_values( array_intersect( array( 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' ), $robots ) ),
			'robots_custom'       => ! empty( $robots ),
			'max_snippet'         => isset( $advanced['max-snippet'] ) ? (int) $advanced['max-snippet'] : null,
			'max_video_preview'   => isset( $advanced['max-video-preview'] ) ? (int) $advanced['max-video-preview'] : null,
			'max_image_preview'   => isset( $advanced['max-image-preview'] ) ? (string) $advanced['max-image-preview'] : '',
			'twitter_title'       => $use_fb ? '' : (string) get_metadata( $object_type, $object_id, 'rank_math_twitter_title', true ),
			'twitter_description' => $use_fb ? '' : (string) get_metadata( $object_type, $object_id, 'rank_math_twitter_description', true ),
			'twitter_image'       => $use_fb ? '' : (string) get_metadata( $object_type, $object_id, 'rank_math_twitter_image', true ),
			'schema'              => array(),
		);
		if ( 'user' !== $object_type ) {
			$keywords              = (string) get_metadata( $object_type, $object_id, 'rank_math_focus_keyword', true );
			$out['focus_keywords'] = array_values( array_filter( array_map( 'trim', explode( ',', $keywords ) ), 'strlen' ) );
		}
		foreach ( $this->schema_keys( $object_type, $object_id ) as $key ) {
			$node = get_metadata( $object_type, $object_id, $key, true );
			if ( is_array( $node ) && ! empty( $node['@type'] ) ) {
				unset( $node['metadata'] );
				$out['schema'][] = $node;
			}
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @param array  $fields      Fields.
	 */
	protected function write_special( $object_type, $object_id, array $fields ) {
		$meta = array();

		if ( array_key_exists( 'focus_keywords', $fields ) ) {
			$meta['rank_math_focus_keyword'] = implode( ',', (array) $fields['focus_keywords'] );
		}

		if ( array_key_exists( 'robots', $fields ) || array_key_exists( 'robots_custom', $fields ) ) {
			$custom = array_key_exists( 'robots_custom', $fields ) ? (bool) $fields['robots_custom'] : true;
			$flags  = isset( $fields['robots'] ) ? (array) $fields['robots'] : array();
			if ( $custom ) {
				if ( ! in_array( 'noindex', $flags, true ) ) {
					array_unshift( $flags, 'index' );
				}
				$meta['rank_math_robots'] = $flags;
			} else {
				$meta['rank_math_robots'] = null;
			}
		}

		$advanced_fields = array(
			'max_snippet'       => 'max-snippet',
			'max_video_preview' => 'max-video-preview',
			'max_image_preview' => 'max-image-preview',
		);
		if ( array_intersect_key( $fields, $advanced_fields ) ) {
			$advanced = $object_id ? (array) get_metadata( $object_type, $object_id, 'rank_math_advanced_robots', true ) : array();
			foreach ( $advanced_fields as $field => $key ) {
				if ( ! array_key_exists( $field, $fields ) ) {
					continue;
				}
				if ( null === $fields[ $field ] || '' === $fields[ $field ] ) {
					unset( $advanced[ $key ] );
				} else {
					$advanced[ $key ] = $fields[ $field ];
				}
			}
			$meta['rank_math_advanced_robots'] = $advanced ? array_filter( $advanced, 'strlen' ) : null;
		}

		$twitter = array(
			'twitter_title'       => 'rank_math_twitter_title',
			'twitter_description' => 'rank_math_twitter_description',
			'twitter_image'       => 'rank_math_twitter_image',
		);
		$has_own = false;
		foreach ( $twitter as $field => $key ) {
			if ( array_key_exists( $field, $fields ) ) {
				$meta[ $key ] = $fields[ $field ];
				$has_own      = $has_own || '' !== $fields[ $field ];
			}
		}
		if ( array_intersect_key( $fields, $twitter ) ) {
			$meta['rank_math_twitter_use_facebook'] = $has_own ? 'off' : 'on';
		}

		if ( array_key_exists( 'schema', $fields ) ) {
			if ( $object_id ) {
				foreach ( $this->schema_keys( $object_type, $object_id ) as $key ) {
					$meta[ $key ] = null;
				}
			}
			foreach ( array_values( (array) $fields['schema'] ) as $index => $node ) {
				$types = (array) $node['@type'];
				$type  = preg_replace( '/[^A-Za-z0-9]/', '', (string) reset( $types ) );
				$key   = 'rank_math_schema_' . $type;
				// Two nodes of the same type need distinct keys.
				if ( array_key_exists( $key, $meta ) && null !== $meta[ $key ] ) {
					$key .= '_' . $index;
				}
				$node['metadata'] = array(
					'title'     => $type,
					'type'      => 'custom',
					'isPrimary' => 0 === $index,
				);
				$meta[ $key ]     = $node;
			}
		}
		return $meta;
	}

	/**
	 * Existing Rank Math schema meta keys of an object.
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @return string[]
	 */
	private function schema_keys( $object_type, $object_id ) {
		$all = get_metadata( $object_type, $object_id );
		if ( ! is_array( $all ) ) {
			return array();
		}
		return array_values(
			array_filter(
				array_keys( $all ),
				static function ( $key ) {
					return 0 === strpos( (string) $key, 'rank_math_schema_' );
				}
			)
		);
	}
}
