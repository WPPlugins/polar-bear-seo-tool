<?php
/**
 * Settings store: one option, dot-path access, defaults merged in.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
final class Settings {

	const OPTION = 'pbseo_settings';

	/**
	 * Cached merged settings for this request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default settings. Every key the plugin reads must exist here.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'modules'          => array(
				'titles'           => true,
				'schema'           => true,
				'sitemap'          => true,
				'redirections'     => true,
				'monitor_404'      => false,
				'link_counter'     => true,
				'image_seo'        => false,
				'breadcrumbs'      => true,
				'local_seo'        => false,
				'woocommerce'      => true,
				'instant_indexing' => false,
				'site_audit'       => true,
				'role_manager'     => true,
				'automation'       => true,
			),
			'general'          => array(
				// "auto" = bridge into another active SEO plugin; "off" = always run our own output.
				'bridge'          => 'auto',
				'remove_data'     => false,
				'separator'       => '-',
				'entity_type'     => 'organization',
				'entity_name'     => '',
				'entity_logo'     => 0,
				'social_profiles' => array(),
				'default_image'   => 0,
				'twitter_card'    => 'summary_large_image',
				'twitter_site'    => '',
				'facebook_app_id' => '',
				// Custom robots.txt rules; empty = WordPress default.
				'robots_txt'      => '',
				'setup_done'      => false,
				'verification'    => array(
					'google'    => '',
					'bing'      => '',
					'baidu'     => '',
					'yandex'    => '',
					'pinterest' => '',
					'norton'    => '',
				),
			),
			'titles'           => array(
				'home_title'          => '%sitename% %page% %sep% %sitedesc%',
				'home_description'    => '',
				'home_robots'         => array(),
				'post_types'          => array(),
				'taxonomies'          => array(),
				'author_title'        => '%name% %sep% %sitename% %page%',
				'author_description'  => '',
				'author_noindex'      => false,
				'date_title'          => '%date% %page% %sep% %sitename%',
				'date_noindex'        => true,
				'search_title'        => '%search_query% %page% %sep% %sitename%',
				'not_found_title'     => '%title% %sep% %sitename%',
				'noindex_search'      => true,
				'noindex_empty_terms' => true,
				'noindex_paginated'   => false,
				'noindex_password'    => true,
				'max_snippet'         => -1,
				'max_image_preview'   => 'large',
				'max_video_preview'   => -1,
			),
			'schema'           => array(
				'website_search_action' => true,
			),
			'sitemap'          => array(
				'links_per_sitemap'  => 200,
				'include_images'     => true,
				// Lists of names to leave out; new post types and taxonomies are included by default.
				'exclude_post_types' => array(),
				'exclude_taxonomies' => array( 'post_tag', 'post_format' ),
				'authors'            => false,
				// Comma-separated IDs.
				'exclude_posts'      => '',
				'exclude_terms'      => '',
			),
			'monitor_404'      => array(
				// Most URLs kept; the oldest are removed first.
				'limit'         => 1000,
				'ignore_query'  => true,
				'ignore_bots'   => false,
				// One text per line; URLs containing it are not logged.
				'exclude_paths' => '',
			),
			'woocommerce'      => array(
				'product_schema' => true,
				'noindex_hidden' => true,
				// Taxonomy that holds brands; empty = detect (product_brand, then pa_brand).
				'brand_taxonomy' => '',
				'default_brand'  => '',
			),
			'local_seo'        => array(
				'business_type' => 'LocalBusiness',
				'phone'         => '',
				'email'         => '',
				'price_range'   => '',
				'street'        => '',
				'locality'      => '',
				'region'        => '',
				'postal_code'   => '',
				'country'       => '',
				'latitude'      => '',
				'longitude'     => '',
				// Rows with the days of the week and opening and closing times.
				'hours'         => array(),
			),
			'image_seo'        => array(
				'add_alt'        => true,
				'alt_template'   => '%imagename%',
				'add_title'      => false,
				'title_template' => '%title%',
				'alt_case'       => 'none',
				'title_case'     => 'none',
				'avatar_alt'     => true,
			),
			'instant_indexing' => array(
				// IndexNow key; generated on first use.
				'key'         => '',
				'post_types'  => array( 'post', 'page' ),
				'auto_submit' => true,
			),
			'redirections'     => array(
				'auto_post_redirect' => true,
				'default_type'       => 301,
				// default = normal 404 page, homepage / custom = 301 to that URL.
				'fallback'           => 'default',
				'fallback_url'       => '',
			),
		);
	}

	/**
	 * Default settings for one post type, used when nothing is saved for it.
	 *
	 * @param string $post_type Post type name.
	 * @return array
	 */
	public static function post_type_defaults( $post_type ) {
		return array(
			'title'         => '%title% %page% %sep% %sitename%',
			'description'   => '%excerpt%',
			'robots'        => array(),
			'show_metabox'  => true,
			// Products get their own Product node from the WooCommerce module.
			'schema'        => 'post' === $post_type ? 'BlogPosting' : ( 'page' === $post_type ? 'WebPage' : ( 'product' === $post_type ? 'none' : 'Article' ) ),
			'archive_title' => '%pt_plural% %page% %sep% %sitename%',
		);
	}

	/**
	 * Default settings for one taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return array
	 */
	public static function taxonomy_defaults( $taxonomy ) {
		return array(
			'title'        => '%term% %page% %sep% %sitename%',
			'description'  => '%term_description%',
			'robots'       => 'post_format' === $taxonomy ? array( 'noindex' ) : array(),
			'show_metabox' => true,
		);
	}

	/**
	 * Returns all settings merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = self::merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * Reads one value by dot path, e.g. `general.separator`.
	 *
	 * @param string $path     Dot path.
	 * @param mixed  $fallback Value when the path does not exist.
	 * @return mixed
	 */
	public static function get( $path, $fallback = null ) {
		$value = self::all();
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
				return $fallback;
			}
			$value = $value[ $segment ];
		}
		return $value;
	}

	/**
	 * Settings for one post type, merged over its defaults.
	 *
	 * @param string $post_type Post type.
	 * @return array
	 */
	public static function post_type( $post_type ) {
		$saved = self::get( 'titles.post_types.' . $post_type, array() );
		return self::merge( self::post_type_defaults( $post_type ), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Settings for one taxonomy, merged over its defaults.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array
	 */
	public static function taxonomy( $taxonomy ) {
		$saved = self::get( 'titles.taxonomies.' . $taxonomy, array() );
		return self::merge( self::taxonomy_defaults( $taxonomy ), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Whether a module is switched on.
	 *
	 * @param string $module Module key.
	 * @return bool
	 */
	public static function module_active( $module ) {
		return (bool) self::get( 'modules.' . $module, false );
	}

	/**
	 * Saves a partial settings array (deep-merged into what is stored).
	 *
	 * @param array $changes Partial settings.
	 * @return bool
	 */
	public static function update( array $changes ) {
		$stored      = get_option( self::OPTION, array() );
		$merged      = self::merge( is_array( $stored ) ? $stored : array(), $changes );
		self::$cache = null;
		return update_option( self::OPTION, $merged );
	}

	/**
	 * Recursive merge where associative keys from $over replace $base and lists replace whole.
	 *
	 * @param array $base Base array.
	 * @param array $over Overriding array.
	 * @return array
	 */
	private static function merge( array $base, array $over ) {
		foreach ( $over as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && ! wp_is_numeric_array( $value ) && ! wp_is_numeric_array( $base[ $key ] ) ) {
				$base[ $key ] = self::merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}
}
