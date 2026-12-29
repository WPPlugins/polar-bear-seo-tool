<?php
/**
 * Bridge store for Yoast SEO.
 *
 * Posts use `_yoast_wpseo_*` post meta, users use `wpseo_*` user meta and terms
 * live in the `wpseo_taxonomy_meta` option. After a write, the Yoast indexable
 * of the object is rebuilt so the change shows on the front end at once.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Bridge;

use PolarBear\SeoTool\Meta\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * YoastStore.
 */
final class YoastStore extends MappedStore {

	const TERM_OPTION = 'wpseo_taxonomy_meta';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'yoast';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function variables() {
		return array(
			'title'            => '%%title%%',
			'sitename'         => '%%sitename%%',
			'sitedesc'         => '%%sitedesc%%',
			'sep'              => '%%sep%%',
			'excerpt'          => '%%excerpt%%',
			'excerpt_only'     => '%%excerpt_only%%',
			'category'         => '%%primary_category%%',
			'categories'       => '%%category%%',
			'tag'              => '%%tag%%',
			'term'             => '%%term_title%%',
			'term_description' => '%%term_description%%',
			'date'             => '%%date%%',
			'modified'         => '%%modified%%',
			'name'             => '%%name%%',
			'page'             => '%%page%%',
			'pagenumber'       => '%%pagenumber%%',
			'pagetotal'        => '%%pagetotal%%',
			'focuskw'          => '%%focuskw%%',
			'currentyear'      => '%%currentyear%%',
			'currentmonth'     => '%%currentmonth%%',
			'currentday'       => '%%currentday%%',
			'currentdate'      => '%%currentdate%%',
			'search_query'     => '%%searchphrase%%',
			'pt_single'        => '%%pt_single%%',
			'pt_plural'        => '%%pt_plural%%',
			'id'               => '%%id%%',
			'parent_title'     => '%%parent_title%%',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	protected function map( $object_type ) {
		if ( 'user' === $object_type ) {
			return array(
				'title'       => 'wpseo_title',
				'description' => 'wpseo_metadesc',
			);
		}
		if ( 'term' === $object_type ) {
			// Keys inside the taxonomy option entry.
			return array(
				'title'               => 'wpseo_title',
				'description'         => 'wpseo_desc',
				'canonical'           => 'wpseo_canonical',
				'breadcrumb_title'    => 'wpseo_bctitle',
				'og_title'            => 'wpseo_opengraph-title',
				'og_description'      => 'wpseo_opengraph-description',
				'og_image'            => 'wpseo_opengraph-image',
				'og_image_id'         => 'wpseo_opengraph-image-id',
				'twitter_title'       => 'wpseo_twitter-title',
				'twitter_description' => 'wpseo_twitter-description',
				'twitter_image'       => 'wpseo_twitter-image',
			);
		}
		return array(
			'title'               => '_yoast_wpseo_title',
			'description'         => '_yoast_wpseo_metadesc',
			'canonical'           => '_yoast_wpseo_canonical',
			'breadcrumb_title'    => '_yoast_wpseo_bctitle',
			'og_title'            => '_yoast_wpseo_opengraph-title',
			'og_description'      => '_yoast_wpseo_opengraph-description',
			'og_image'            => '_yoast_wpseo_opengraph-image',
			'og_image_id'         => '_yoast_wpseo_opengraph-image-id',
			'twitter_title'       => '_yoast_wpseo_twitter-title',
			'twitter_description' => '_yoast_wpseo_twitter-description',
			'twitter_image'       => '_yoast_wpseo_twitter-image',
			'primary_term'        => '_yoast_wpseo_primary_category',
			'pillar'              => '_yoast_wpseo_is_cornerstone',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	protected function special_fields( $object_type ) {
		if ( 'user' === $object_type ) {
			return array( 'robots', 'robots_custom' );
		}
		return array( 'focus_keywords', 'robots', 'robots_custom' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $field Field.
	 * @param mixed  $raw   Raw.
	 */
	protected function decode( $field, $raw ) {
		return 'pillar' === $field ? '1' === (string) $raw : $raw;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 */
	public function get( $object_type, $object_id ) {
		if ( 'term' !== $object_type ) {
			return parent::get( $object_type, $object_id );
		}
		$entry = $this->term_entry( $object_id );
		$out   = array();
		foreach ( $this->map( 'term' ) as $field => $key ) {
			$raw           = isset( $entry[ $key ] ) ? $this->translate_variables( $entry[ $key ], true ) : '';
			$out[ $field ] = '' === $raw ? Fields::empty_value( $field ) : Fields::sanitize( $field, $raw );
		}
		$noindex               = isset( $entry['wpseo_noindex'] ) ? (string) $entry['wpseo_noindex'] : 'default';
		$out['focus_keywords'] = isset( $entry['wpseo_focuskw'] ) && '' !== $entry['wpseo_focuskw'] ? array( (string) $entry['wpseo_focuskw'] ) : array();
		$out['robots_custom']  = 'default' !== $noindex;
		$out['robots']         = 'noindex' === $noindex ? array( 'noindex' ) : array();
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
		if ( 'term' !== $object_type ) {
			parent::set( $object_type, $object_id, $fields );
			return;
		}
		$term = get_term( $object_id );
		if ( ! $term instanceof \WP_Term ) {
			return;
		}
		$option = get_option( self::TERM_OPTION, array() );
		$option = is_array( $option ) ? $option : array();
		$entry  = isset( $option[ $term->taxonomy ][ $term->term_id ] ) ? (array) $option[ $term->taxonomy ][ $term->term_id ] : array();
		$map    = $this->map( 'term' );
		foreach ( $fields as $field => $value ) {
			if ( isset( $map[ $field ] ) ) {
				$value                   = in_array( $field, self::TEXT_FIELDS, true ) ? $this->translate_variables( $value ) : $value;
				$entry[ $map[ $field ] ] = ( '' === $value || 0 === $value ) ? '' : $value;
			}
		}
		if ( array_key_exists( 'focus_keywords', $fields ) ) {
			$keywords               = (array) $fields['focus_keywords'];
			$entry['wpseo_focuskw'] = $keywords ? (string) reset( $keywords ) : '';
		}
		if ( array_key_exists( 'robots', $fields ) || array_key_exists( 'robots_custom', $fields ) ) {
			$custom                 = ! array_key_exists( 'robots_custom', $fields ) || $fields['robots_custom'];
			$noindex                = in_array( 'noindex', isset( $fields['robots'] ) ? (array) $fields['robots'] : array(), true );
			$entry['wpseo_noindex'] = $custom ? ( $noindex ? 'noindex' : 'index' ) : 'default';
		}
		$option[ $term->taxonomy ][ $term->term_id ] = array_filter( $entry, 'strlen' );
		update_option( self::TERM_OPTION, $option );
		$this->after_set( 'term', $object_id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 */
	protected function read_special( $object_type, $object_id ) {
		if ( 'user' === $object_type ) {
			$noindex = 'on' === get_user_meta( $object_id, 'wpseo_noindex_author', true );
			return array(
				'robots'        => $noindex ? array( 'noindex' ) : array(),
				'robots_custom' => $noindex,
			);
		}
		$noindex  = (string) get_post_meta( $object_id, '_yoast_wpseo_meta-robots-noindex', true );
		$nofollow = (string) get_post_meta( $object_id, '_yoast_wpseo_meta-robots-nofollow', true );
		$adv      = array_filter( array_map( 'trim', explode( ',', (string) get_post_meta( $object_id, '_yoast_wpseo_meta-robots-adv', true ) ) ) );
		$robots   = array();
		if ( '1' === $noindex ) {
			$robots[] = 'noindex';
		}
		if ( '1' === $nofollow ) {
			$robots[] = 'nofollow';
		}
		$robots = array_merge( $robots, array_intersect( array( 'noarchive', 'nosnippet', 'noimageindex' ), $adv ) );

		$keywords = array();
		$primary  = (string) get_post_meta( $object_id, '_yoast_wpseo_focuskw', true );
		if ( '' !== $primary ) {
			$keywords[] = $primary;
		}
		$extra = json_decode( (string) get_post_meta( $object_id, '_yoast_wpseo_focuskeywords', true ), true );
		if ( is_array( $extra ) ) {
			foreach ( $extra as $item ) {
				if ( ! empty( $item['keyword'] ) ) {
					$keywords[] = (string) $item['keyword'];
				}
			}
		}
		return array(
			'focus_keywords' => $keywords,
			'robots'         => $robots,
			'robots_custom'  => '' !== $noindex || '' !== $nofollow || ! empty( $adv ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @param array  $fields      Fields.
	 */
	protected function write_special( $object_type, $object_id, array $fields ) {
		$meta   = array();
		$robots = isset( $fields['robots'] ) ? (array) $fields['robots'] : array();
		$custom = ! array_key_exists( 'robots_custom', $fields ) || $fields['robots_custom'];
		$has_r  = array_key_exists( 'robots', $fields ) || array_key_exists( 'robots_custom', $fields );

		if ( 'user' === $object_type ) {
			if ( $has_r ) {
				$meta['wpseo_noindex_author'] = ( $custom && in_array( 'noindex', $robots, true ) ) ? 'on' : null;
			}
			return $meta;
		}

		if ( array_key_exists( 'focus_keywords', $fields ) ) {
			$keywords                     = array_values( (array) $fields['focus_keywords'] );
			$meta['_yoast_wpseo_focuskw'] = $keywords ? (string) array_shift( $keywords ) : null;
			$extra                        = array();
			foreach ( $keywords as $keyword ) {
				$extra[] = array(
					'keyword' => $keyword,
					'score'   => 0,
				);
			}
			$meta['_yoast_wpseo_focuskeywords'] = $extra ? wp_json_encode( $extra ) : null;
		}
		if ( $has_r ) {
			if ( $custom ) {
				$meta['_yoast_wpseo_meta-robots-noindex']  = in_array( 'noindex', $robots, true ) ? '1' : '2';
				$meta['_yoast_wpseo_meta-robots-nofollow'] = in_array( 'nofollow', $robots, true ) ? '1' : '0';
				$adv                                       = array_intersect( array( 'noimageindex', 'noarchive', 'nosnippet' ), $robots );
				$meta['_yoast_wpseo_meta-robots-adv']      = $adv ? implode( ',', $adv ) : null;
			} else {
				$meta['_yoast_wpseo_meta-robots-noindex']  = null;
				$meta['_yoast_wpseo_meta-robots-nofollow'] = null;
				$meta['_yoast_wpseo_meta-robots-adv']      = null;
			}
		}
		return $meta;
	}

	/**
	 * Rebuilds the Yoast indexable so cached head output uses the new values.
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @return void
	 */
	protected function after_set( $object_type, $object_id ) {
		$repository_class = 'Yoast\\WP\\SEO\\Repositories\\Indexable_Repository';
		$builder_class    = 'Yoast\\WP\\SEO\\Builders\\Indexable_Builder';
		if ( ! function_exists( 'YoastSEO' ) || ! class_exists( $repository_class ) || ! class_exists( $builder_class ) ) {
			return;
		}
		try {
			$yoast_type = 'user' === $object_type ? 'user' : $object_type;
			$classes    = YoastSEO()->classes;
			$indexable  = $classes->get( $repository_class )->find_by_id_and_type( $object_id, $yoast_type, false );
			$classes->get( $builder_class )->build_for_id_and_type( $object_id, $yoast_type, $indexable ? $indexable : false );
		} catch ( \Throwable $e ) {
			// Yoast internals changed; values are saved and Yoast rebuilds on the next save.
			unset( $e );
		}
	}

	/**
	 * The Yoast option entry of a term.
	 *
	 * @param int $term_id Term ID.
	 * @return array
	 */
	private function term_entry( $term_id ) {
		$term = get_term( $term_id );
		if ( ! $term instanceof \WP_Term ) {
			return array();
		}
		$option = get_option( self::TERM_OPTION, array() );
		return isset( $option[ $term->taxonomy ][ $term->term_id ] ) ? (array) $option[ $term->taxonomy ][ $term->term_id ] : array();
	}
}
