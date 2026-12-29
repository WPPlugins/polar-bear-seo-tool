<?php
/**
 * Validates a settings array against the defaults: unknown keys are dropped and
 * every value is coerced to the type of its default.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Core;

use PolarBear\SeoTool\Local\LocalSeo;
use PolarBear\SeoTool\Tools\RobotsTxt;
use PolarBear\SeoTool\Meta\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * SettingsSanitizer.
 */
final class SettingsSanitizer {

	/**
	 * Allowed values for enumerated settings, by dot path.
	 *
	 * @return array<string,string[]>
	 */
	private static function enums() {
		return array(
			'general.bridge'           => array( 'auto', 'off' ),
			'general.entity_type'      => array( 'organization', 'person' ),
			'general.twitter_card'     => array( 'summary', 'summary_large_image' ),
			'titles.max_image_preview' => array( 'none', 'standard', 'large' ),
			'redirections.fallback'    => array( 'default', 'homepage', 'custom' ),
			'image_seo.alt_case'       => array( 'none', 'title', 'sentence', 'lower', 'upper' ),
			'image_seo.title_case'     => array( 'none', 'title', 'sentence', 'lower', 'upper' ),
		);
	}

	/**
	 * Sanitizes a partial settings array (only keys present are returned).
	 *
	 * @param array $input Raw settings.
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$defaults = Settings::defaults();
		$clean    = array();
		foreach ( $input as $section => $values ) {
			if ( ! isset( $defaults[ $section ] ) || ! is_array( $values ) ) {
				continue;
			}
			$clean[ $section ] = self::walk( $defaults[ $section ], $values, $section );
		}
		if ( isset( $input['titles']['post_types'] ) && is_array( $input['titles']['post_types'] ) ) {
			$clean['titles']['post_types'] = self::object_types( $input['titles']['post_types'], 'post_type' );
		}
		if ( isset( $input['titles']['taxonomies'] ) && is_array( $input['titles']['taxonomies'] ) ) {
			$clean['titles']['taxonomies'] = self::object_types( $input['titles']['taxonomies'], 'taxonomy' );
		}
		return $clean;
	}

	/**
	 * Recursive walk over one section.
	 *
	 * @param array  $defaults Defaults of this level.
	 * @param array  $values   Raw values of this level.
	 * @param string $path     Dot path of this level.
	 * @return array
	 */
	private static function walk( array $defaults, array $values, $path ) {
		$out = array();
		foreach ( $values as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults ) || in_array( $key, array( 'post_types', 'taxonomies' ), true ) ) {
				continue;
			}
			$out[ $key ] = self::value( $defaults[ $key ], $value, $path . '.' . $key );
		}
		return $out;
	}

	/**
	 * Coerces one value to the type of its default.
	 *
	 * @param mixed  $default_value Default.
	 * @param mixed  $value         Raw value.
	 * @param string $path          Dot path.
	 * @return mixed
	 */
	private static function value( $default_value, $value, $path ) {
		$enums = self::enums();
		if ( isset( $enums[ $path ] ) ) {
			return in_array( $value, $enums[ $path ], true ) ? $value : $default_value;
		}
		if ( 'general.social_profiles' === $path ) {
			return array_values( array_filter( array_map( 'esc_url_raw', array_map( 'strval', (array) $value ) ) ) );
		}
		if ( 'general.robots_txt' === $path ) {
			return RobotsTxt::sanitize( $value );
		}
		if ( 'local_seo.business_type' === $path ) {
			return in_array( $value, LocalSeo::business_types(), true ) ? $value : $default_value;
		}
		if ( 'woocommerce.brand_taxonomy' === $path ) {
			return sanitize_key( (string) $value );
		}
		if ( 'local_seo.hours' === $path ) {
			return LocalSeo::sanitize_hours( $value );
		}
		if ( 'local_seo.email' === $path ) {
			return sanitize_email( (string) $value );
		}
		if ( in_array( $path, array( 'local_seo.latitude', 'local_seo.longitude' ), true ) ) {
			$value = str_replace( ',', '.', trim( (string) $value ) );
			$limit = 'local_seo.latitude' === $path ? 90 : 180;
			return is_numeric( $value ) && abs( (float) $value ) <= $limit ? (string) round( (float) $value, 7 ) : '';
		}
		if ( 'instant_indexing.key' === $path ) {
			$value = (string) $value;
			return preg_match( '/^[A-Za-z0-9-]{8,128}$/', $value ) ? $value : '';
		}
		if ( in_array( $path, array( 'sitemap.exclude_post_types', 'sitemap.exclude_taxonomies', 'instant_indexing.post_types' ), true ) ) {
			return array_values( array_unique( array_filter( array_map( 'sanitize_key', array_map( 'strval', (array) $value ) ) ) ) );
		}
		if ( in_array( $path, array( 'sitemap.exclude_posts', 'sitemap.exclude_terms' ), true ) ) {
			return implode( ',', array_filter( wp_parse_id_list( (string) $value ) ) );
		}
		if ( 'sitemap.links_per_sitemap' === $path ) {
			return min( 2000, max( 10, (int) $value ) );
		}
		if ( 'redirections.default_type' === $path ) {
			return in_array( (int) $value, array( 301, 302, 307 ), true ) ? (int) $value : $default_value;
		}
		if ( 'monitor_404.limit' === $path ) {
			return min( 100000, max( 10, (int) $value ) );
		}
		if ( 'monitor_404.exclude_paths' === $path ) {
			return Fields::sanitize_text( $value, true );
		}
		if ( 'redirections.fallback_url' === $path ) {
			return esc_url_raw( (string) $value );
		}
		if ( 'titles.home_robots' === $path ) {
			return self::robots( $value );
		}
		if ( 'general.separator' === $path ) {
			$value = trim( Fields::sanitize_text( $value ) );
			return '' === $value ? $default_value : mb_substr( $value, 0, 5 );
		}
		if ( is_bool( $default_value ) ) {
			return (bool) rest_sanitize_boolean( $value );
		}
		if ( is_int( $default_value ) ) {
			return max( -1, (int) $value );
		}
		if ( is_array( $default_value ) ) {
			return is_array( $value ) ? self::walk( $default_value, $value, $path ) : $default_value;
		}
		if ( false !== strpos( $path, 'description' ) ) {
			return Fields::sanitize_text( $value, true );
		}
		return Fields::sanitize_text( $value );
	}

	/**
	 * Sanitizes per post type / taxonomy settings.
	 *
	 * @param array  $input Name => settings.
	 * @param string $kind  post_type|taxonomy.
	 * @return array
	 */
	private static function object_types( array $input, $kind ) {
		$out = array();
		foreach ( $input as $name => $values ) {
			$name = sanitize_key( $name );
			if ( ! is_array( $values ) || ( 'post_type' === $kind ? ! post_type_exists( $name ) : ! taxonomy_exists( $name ) ) ) {
				continue;
			}
			$defaults = 'post_type' === $kind ? Settings::post_type_defaults( $name ) : Settings::taxonomy_defaults( $name );
			$clean    = array();
			foreach ( $values as $key => $value ) {
				if ( ! array_key_exists( $key, $defaults ) ) {
					continue;
				}
				if ( 'robots' === $key ) {
					$clean[ $key ] = self::robots( $value );
				} elseif ( 'schema' === $key ) {
					$clean[ $key ] = in_array( $value, array( 'none', 'WebPage', 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ), true ) ? $value : $defaults[ $key ];
				} elseif ( is_bool( $defaults[ $key ] ) ) {
					$clean[ $key ] = (bool) rest_sanitize_boolean( $value );
				} elseif ( 'description' === $key ) {
					$clean[ $key ] = Fields::sanitize_text( $value, true );
				} else {
					$clean[ $key ] = Fields::sanitize_text( $value );
				}
			}
			$out[ $name ] = $clean;
		}
		return $out;
	}

	/**
	 * Robots flag list.
	 *
	 * @param mixed $value Raw.
	 * @return string[]
	 */
	private static function robots( $value ) {
		return array_values( array_intersect( Fields::ROBOTS_FLAGS, array_map( 'strval', (array) $value ) ) );
	}
}
