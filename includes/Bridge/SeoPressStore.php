<?php
/**
 * Bridge store for SEOPress (post and term meta share the same keys).
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Bridge;

defined( 'ABSPATH' ) || exit;

/**
 * SeoPressStore.
 */
final class SeoPressStore extends MappedStore {

	const ROBOTS_KEYS = array(
		'noindex'      => '_seopress_robots_index',
		'nofollow'     => '_seopress_robots_follow',
		'noarchive'    => '_seopress_robots_archive',
		'nosnippet'    => '_seopress_robots_snippet',
		'noimageindex' => '_seopress_robots_imageindex',
	);

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'seopress';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function variables() {
		return array(
			'title'            => '%%post_title%%',
			'sitename'         => '%%sitetitle%%',
			'sitedesc'         => '%%tagline%%',
			'sep'              => '%%sep%%',
			'excerpt'          => '%%post_excerpt%%',
			'category'         => '%%post_category%%',
			'tag'              => '%%post_tag%%',
			'term'             => '%%term_title%%',
			'term_description' => '%%term_description%%',
			'date'             => '%%post_date%%',
			'modified'         => '%%post_modified_date%%',
			'name'             => '%%post_author%%',
			'page'             => '%%current_pagination%%',
			'focuskw'          => '%%target_keyword%%',
			'currentyear'      => '%%currentyear%%',
			'currentmonth'     => '%%currentmonth%%',
			'currentday'       => '%%currentday%%',
			'currentdate'      => '%%currentdate%%',
			'search_query'     => '%%search_keywords%%',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	protected function map( $object_type ) {
		if ( 'user' === $object_type ) {
			return array();
		}
		$map = array(
			'title'               => '_seopress_titles_title',
			'description'         => '_seopress_titles_desc',
			'canonical'           => '_seopress_robots_canonical',
			'og_title'            => '_seopress_social_fb_title',
			'og_description'      => '_seopress_social_fb_desc',
			'og_image'            => '_seopress_social_fb_img',
			'og_image_id'         => '_seopress_social_fb_img_attachment_id',
			'twitter_title'       => '_seopress_social_twitter_title',
			'twitter_description' => '_seopress_social_twitter_desc',
			'twitter_image'       => '_seopress_social_twitter_img',
			'breadcrumb_title'    => '_seopress_robots_breadcrumbs',
		);
		if ( 'post' === $object_type ) {
			$map['primary_term'] = '_seopress_robots_primary_cat';
		}
		return $map;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	protected function special_fields( $object_type ) {
		return 'user' === $object_type ? array() : array( 'focus_keywords', 'robots', 'robots_custom' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 */
	protected function read_special( $object_type, $object_id ) {
		if ( 'user' === $object_type ) {
			return array();
		}
		$robots = array();
		foreach ( self::ROBOTS_KEYS as $flag => $key ) {
			if ( 'yes' === get_metadata( $object_type, $object_id, $key, true ) ) {
				$robots[] = $flag;
			}
		}
		$keywords = (string) get_metadata( $object_type, $object_id, '_seopress_analysis_target_kw', true );
		return array(
			'focus_keywords' => array_values( array_filter( array_map( 'trim', explode( ',', $keywords ) ), 'strlen' ) ),
			'robots'         => $robots,
			'robots_custom'  => ! empty( $robots ),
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
		$meta = array();
		if ( array_key_exists( 'focus_keywords', $fields ) ) {
			$meta['_seopress_analysis_target_kw'] = implode( ',', (array) $fields['focus_keywords'] );
		}
		if ( array_key_exists( 'robots', $fields ) || array_key_exists( 'robots_custom', $fields ) ) {
			$custom = ! array_key_exists( 'robots_custom', $fields ) || $fields['robots_custom'];
			$robots = isset( $fields['robots'] ) ? (array) $fields['robots'] : array();
			foreach ( self::ROBOTS_KEYS as $flag => $key ) {
				$meta[ $key ] = ( $custom && in_array( $flag, $robots, true ) ) ? 'yes' : null;
			}
		}
		return $meta;
	}
}
