<?php
/**
 * Bridge store for All in One SEO (posts only; it keeps data in its own table).
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Bridge;

use PolarBear\SeoTool\Meta\Fields;
use PolarBear\SeoTool\Meta\Store;

defined( 'ABSPATH' ) || exit;

/**
 * AioseoStore. Uses AIOSEO's own model class so its caches stay valid.
 */
final class AioseoStore implements Store {

	const MODEL = 'AIOSEO\\Plugin\\Common\\Models\\Post';

	/**
	 * Our field => AIOSEO column for plain values.
	 */
	const COLUMNS = array(
		'title'               => 'title',
		'description'         => 'description',
		'canonical'           => 'canonical_url',
		'og_title'            => 'og_title',
		'og_description'      => 'og_description',
		'og_image'            => 'og_image_custom_url',
		'twitter_title'       => 'twitter_title',
		'twitter_description' => 'twitter_description',
		'twitter_image'       => 'twitter_image_custom_url',
		'pillar'              => 'pillar_content',
	);

	/**
	 * Our variables => AIOSEO smart tags.
	 */
	const TAGS = array(
		'%title%'       => '#post_title',
		'%sitename%'    => '#site_title',
		'%sitedesc%'    => '#tagline',
		'%sep%'         => '#separator_sa',
		'%excerpt%'     => '#post_excerpt',
		'%category%'    => '#categories',
		'%date%'        => '#post_date',
		'%name%'        => '#author_name',
		'%currentyear%' => '#current_year',
		'%focuskw%'     => '#focus_keyphrase',
	);

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'aioseo';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	public function supported_fields( $object_type ) {
		if ( 'post' !== $object_type || ! class_exists( self::MODEL ) ) {
			return array();
		}
		return array_merge( array_keys( self::COLUMNS ), array( 'focus_keywords', 'robots', 'robots_custom', 'max_snippet', 'max_video_preview', 'max_image_preview', 'primary_term' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 */
	public function get( $object_type, $object_id ) {
		$out = array();
		if ( ! $this->supported_fields( $object_type ) ) {
			return $out;
		}
		$model = call_user_func( array( self::MODEL, 'getPost' ), $object_id );
		return self::from_row( $model );
	}

	/**
	 * Converts an AIOSEO post/term row (model object or stdClass) to our fields.
	 * Also used by the importer, which reads the table without AIOSEO active.
	 *
	 * @param object $model Row.
	 * @return array
	 */
	public static function from_row( $model ) {
		$out = array();
		foreach ( self::COLUMNS as $field => $column ) {
			$value = isset( $model->$column ) ? $model->$column : '';
			if ( is_string( $value ) ) {
				$value = strtr( $value, array_flip( self::TAGS ) );
			}
			$out[ $field ] = ( '' === $value || null === $value ) ? Fields::empty_value( $field ) : Fields::sanitize( $field, $value );
		}
		$keyphrases            = json_decode( (string) ( isset( $model->keyphrases ) ? $model->keyphrases : '' ), true );
		$out['focus_keywords'] = array();
		if ( ! empty( $keyphrases['focus']['keyphrase'] ) ) {
			$out['focus_keywords'][] = (string) $keyphrases['focus']['keyphrase'];
		}
		if ( ! empty( $keyphrases['additional'] ) && is_array( $keyphrases['additional'] ) ) {
			foreach ( $keyphrases['additional'] as $item ) {
				if ( ! empty( $item['keyphrase'] ) ) {
					$out['focus_keywords'][] = (string) $item['keyphrase'];
				}
			}
		}
		$out['robots_custom'] = empty( $model->robots_default );
		$out['robots']        = array();
		foreach ( Fields::ROBOTS_FLAGS as $flag ) {
			$column = 'robots_' . $flag;
			if ( ! empty( $model->$column ) ) {
				$out['robots'][] = $flag;
			}
		}
		$out['max_snippet']       = $out['robots_custom'] && isset( $model->robots_max_snippet ) ? (int) $model->robots_max_snippet : null;
		$out['max_video_preview'] = $out['robots_custom'] && isset( $model->robots_max_videopreview ) ? (int) $model->robots_max_videopreview : null;
		$out['max_image_preview'] = $out['robots_custom'] && isset( $model->robots_max_imagepreview ) ? (string) $model->robots_max_imagepreview : '';
		$primary                  = json_decode( (string) ( isset( $model->primary_term ) ? $model->primary_term : '' ), true );
		$out['primary_term']      = isset( $primary['category'] ) ? (int) $primary['category'] : 0;
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @param array  $fields      Fields.
	 */
	public function set( $object_type, $object_id, array $fields ) {
		if ( ! $this->supported_fields( $object_type ) ) {
			return;
		}
		$model = call_user_func( array( self::MODEL, 'getPost' ), $object_id );
		if ( empty( $model->post_id ) ) {
			$model->post_id = $object_id;
		}
		foreach ( self::COLUMNS as $field => $column ) {
			if ( ! array_key_exists( $field, $fields ) ) {
				continue;
			}
			$value          = $fields[ $field ];
			$model->$column = is_string( $value ) ? strtr( $value, self::TAGS ) : $value;
			if ( 'og_image' === $field ) {
				$model->og_image_type = '' === $value ? 'default' : 'custom_image';
			}
			if ( 'twitter_image' === $field ) {
				$model->twitter_image_type = '' === $value ? 'default' : 'custom_image';
				$model->twitter_use_og     = '' === $value;
			}
		}
		if ( array_key_exists( 'focus_keywords', $fields ) ) {
			$keywords   = array_values( (array) $fields['focus_keywords'] );
			$additional = array();
			foreach ( array_slice( $keywords, 1 ) as $keyword ) {
				$additional[] = array( 'keyphrase' => $keyword );
			}
			$model->keyphrases = wp_json_encode(
				array(
					'focus'      => array( 'keyphrase' => $keywords ? $keywords[0] : '' ),
					'additional' => $additional,
				)
			);
		}
		if ( array_key_exists( 'robots', $fields ) || array_key_exists( 'robots_custom', $fields ) ) {
			$custom                = ! array_key_exists( 'robots_custom', $fields ) || $fields['robots_custom'];
			$robots                = isset( $fields['robots'] ) ? (array) $fields['robots'] : array();
			$model->robots_default = ! $custom;
			foreach ( Fields::ROBOTS_FLAGS as $flag ) {
				$column         = 'robots_' . $flag;
				$model->$column = $custom && in_array( $flag, $robots, true );
			}
		}
		$advanced = array(
			'max_snippet'       => 'robots_max_snippet',
			'max_video_preview' => 'robots_max_videopreview',
			'max_image_preview' => 'robots_max_imagepreview',
		);
		foreach ( $advanced as $field => $column ) {
			if ( array_key_exists( $field, $fields ) && null !== $fields[ $field ] && '' !== $fields[ $field ] ) {
				$model->$column = $fields[ $field ];
			}
		}
		if ( array_key_exists( 'primary_term', $fields ) ) {
			$model->primary_term = $fields['primary_term'] ? wp_json_encode( array( 'category' => (int) $fields['primary_term'] ) ) : null;
		}
		$model->save();
	}

	/**
	 * AIOSEO does not read post meta, so new posts are written after insert.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public function post_meta_input( array $fields ) {
		unset( $fields );
		return array();
	}
}
