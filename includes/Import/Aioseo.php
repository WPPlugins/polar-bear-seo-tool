<?php
/**
 * Importer for All in One SEO data.
 *
 * AIOSEO keeps per-post data in its own tables (aioseo_posts, and in Pro
 * aioseo_terms and aioseo_redirects) and settings as JSON in options. They
 * are read directly, so AIOSEO does not need to be active.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Import;

use PolarBear\SeoTool\Bridge\AioseoStore;

defined( 'ABSPATH' ) || exit;

/**
 * Aioseo.
 */
final class Aioseo extends Source {

	/**
	 * More AIOSEO smart tags than the bridge needs (import direction only).
	 */
	const EXTRA_TAGS = array(
		'#taxonomy_title'       => '%term%',
		'#taxonomy_description' => '%term_description%',
		'#page_number'          => '%page%',
		'#post_title'           => '%title%',
		'#site_title'           => '%sitename%',
		'#tagline'              => '%sitedesc%',
		'#separator_sa'         => '%sep%',
		'#post_excerpt_only'    => '%excerpt_only%',
		'#post_excerpt'         => '%excerpt%',
		'#categories'           => '%category%',
		'#post_date'            => '%date%',
		'#post_modified_date'   => '%modified%',
		'#author_name'          => '%name%',
		'#author_first_name'    => '%name%',
		'#current_year'         => '%currentyear%',
		'#current_month'        => '%currentmonth%',
		'#current_day'          => '%currentday%',
		'#current_date'         => '%currentdate%',
		'#focus_keyphrase'      => '%focuskw%',
		'#search_term'          => '%search_query%',
		'#archive_title'        => '%pt_plural%',
		'#post_type_plural'     => '%pt_plural%',
		'#post_type_singular'   => '%pt_single%',
		'#parent_title'         => '%parent_title%',
	);

	/**
	 * Social profile keys in AIOSEO's options.
	 */
	const PROFILES = array( 'facebookPageUrl', 'twitterUrl', 'instagramUrl', 'tiktokUrl', 'pinterestUrl', 'youtubeUrl', 'linkedinUrl', 'tumblrUrl', 'yelpPageUrl', 'soundCloudUrl', 'wikipediaUrl', 'myspaceUrl', 'googlePlacesUrl', 'wordPressUrl', 'blueskyUrl', 'threadsUrl' );

	/**
	 * Store instance.
	 *
	 * @var AioseoStore|null
	 */
	private $store;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'aioseo';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return 'All in One SEO';
	}

	/**
	 * {@inheritDoc}
	 */
	public function store() {
		if ( ! $this->store ) {
			$this->store = new AioseoStore();
		}
		return $this->store;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	protected function meta_prefix( $object_type ) {
		unset( $object_type );
		return '';
	}

	/**
	 * Table name per object type ('' = none).
	 *
	 * @param string $object_type post|term|user.
	 * @return string
	 */
	private static function table( $object_type ) {
		global $wpdb;
		$names = array(
			'post'     => 'aioseo_posts',
			'term'     => 'aioseo_terms',
			'redirect' => 'aioseo_redirects',
		);
		if ( ! isset( $names[ $object_type ] ) ) {
			return '';
		}
		$table         = $wpdb->prefix . $names[ $object_type ];
		static $exists = array();
		if ( ! isset( $exists[ $table ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Existence check of another plugin's table.
			$exists[ $table ] = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		}
		return $exists[ $table ] ? $table : '';
	}

	/**
	 * Key column of a table.
	 *
	 * @param string $object_type post|term.
	 * @return string
	 */
	private static function key( $object_type ) {
		return 'term' === $object_type ? 'term_id' : 'post_id';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $cursor      Last processed ID.
	 * @param int    $limit       Batch size.
	 */
	public function object_ids( $object_type, $cursor, $limit ) {
		$table = self::table( $object_type );
		if ( '' === $table || 'user' === $object_type ) {
			return array();
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import from another plugin's table.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i > %d ORDER BY %i ASC LIMIT %d', self::key( $object_type ), $table, self::key( $object_type ), $cursor, self::key( $object_type ), $limit ) );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	public function count_objects( $object_type ) {
		$table = self::table( $object_type );
		if ( '' === $table || 'user' === $object_type ) {
			return 0;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counted once per import screen load.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 */
	public function fields( $object_type, $object_id ) {
		$table = self::table( $object_type );
		if ( '' === $table ) {
			return array();
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import from another plugin's table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %d LIMIT 1', $table, self::key( $object_type ), $object_id ) );
		if ( ! $row ) {
			return array();
		}
		// Text columns: translate smart tags first, then let the store convert the rest.
		foreach ( array( 'title', 'description', 'og_title', 'og_description', 'twitter_title', 'twitter_description' ) as $column ) {
			if ( isset( $row->$column ) && is_string( $row->$column ) ) {
				$row->$column = self::import_text( $row->$column );
			}
		}
		$fields = AioseoStore::from_row( $row );

		// Custom images only count when chosen as the image source.
		if ( isset( $row->og_image_type ) && 'custom' !== $row->og_image_type ) {
			$fields['og_image'] = '';
		}
		if ( ! empty( $row->twitter_use_og ) ) {
			$fields['twitter_title']       = '';
			$fields['twitter_description'] = '';
			$fields['twitter_image']       = '';
		} elseif ( isset( $row->twitter_image_type ) && 'custom' !== $row->twitter_image_type ) {
			$fields['twitter_image'] = '';
		}
		if ( ! empty( $row->twitter_card ) && 'default' !== $row->twitter_card ) {
			$fields['twitter_card'] = 'summary' === $row->twitter_card ? 'summary' : 'summary_large_image';
		}
		if ( 'term' === $object_type ) {
			unset( $fields['pillar'], $fields['primary_term'] );
		}
		return $fields;
	}

	/**
	 * Translates AIOSEO smart tags into our variables; unknown tags are dropped.
	 *
	 * @param string $text Template.
	 * @return string
	 */
	public static function import_text( $text ) {
		$keys = array_keys( self::EXTRA_TAGS );
		// Longest first so #post_excerpt_only is not read as #post_excerpt.
		usort(
			$keys,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		$map = array();
		foreach ( $keys as $key ) {
			$map[ $key ] = self::EXTRA_TAGS[ $key ];
		}
		$text = strtr( (string) $text, $map );
		$text = preg_replace( '/#[a-z]+(?:_[a-z0-9]+)+(?:-[a-z0-9_-]+)?/', '', $text );
		return trim( preg_replace( '/\s{2,}/u', ' ', $text ) );
	}

	/**
	 * AIOSEO options (JSON in the option value).
	 *
	 * @param string $name Option name.
	 * @return array
	 */
	private static function json_option( $name ) {
		$raw = get_option( $name );
		if ( is_array( $raw ) ) {
			return $raw;
		}
		$data = json_decode( (string) $raw, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Reads a nested value by dot path.
	 *
	 * @param array  $data Data.
	 * @param string $path Dot path.
	 * @return mixed|null
	 */
	private static function at( array $data, $path ) {
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $data ) || ! array_key_exists( $segment, $data ) ) {
				return null;
			}
			$data = $data[ $segment ];
		}
		return $data;
	}

	/**
	 * Sets $target[ $key ] from a dot path when the value is a non-empty string.
	 *
	 * @param array    $target  Target (by reference).
	 * @param string   $key     Target key.
	 * @param array    $data    Source.
	 * @param string   $path    Dot path.
	 * @param callable $convert Optional converter.
	 * @return void
	 */
	private static function pick_path( array &$target, $key, array $data, $path, $convert = null ) {
		$value = self::at( $data, $path );
		if ( null === $value || '' === $value || is_array( $value ) ) {
			return;
		}
		$target[ $key ] = $convert ? call_user_func( $convert, $value ) : $value;
	}

	/**
	 * {@inheritDoc}
	 */
	public function has_settings() {
		return (bool) get_option( 'aioseo_options' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings() {
		$o    = self::json_option( 'aioseo_options' );
		$d    = self::json_option( 'aioseo_options_dynamic' );
		$text = array( self::class, 'import_text' );
		$out  = array(
			'general' => array(),
			'titles'  => array(),
			'sitemap' => array(),
		);

		// General.
		$separator = self::at( $o, 'searchAppearance.global.separator' );
		if ( is_string( $separator ) && '' !== $separator ) {
			$out['general']['separator'] = html_entity_decode( $separator, ENT_QUOTES, 'UTF-8' );
		}
		$represents = self::at( $o, 'searchAppearance.global.schema.siteRepresents' );
		if ( is_string( $represents ) ) {
			$out['general']['entity_type'] = 'person' === $represents ? 'person' : 'organization';
		}
		self::pick_path( $out['general'], 'entity_name', $o, 'searchAppearance.global.schema.organizationName' );
		$logo = self::at( $o, 'searchAppearance.global.schema.organizationLogo' );
		if ( is_string( $logo ) && '' !== $logo ) {
			$logo_id = attachment_url_to_postid( $logo );
			if ( $logo_id ) {
				$out['general']['entity_logo'] = $logo_id;
			}
		}
		$image = self::at( $o, 'social.facebook.general.defaultImagePosts' );
		if ( is_string( $image ) && '' !== $image ) {
			$image_id = attachment_url_to_postid( $image );
			if ( $image_id ) {
				$out['general']['default_image'] = $image_id;
			}
		}
		$card = self::at( $o, 'social.twitter.general.defaultCardType' );
		if ( is_string( $card ) && '' !== $card ) {
			$out['general']['twitter_card'] = 'summary' === $card ? 'summary' : 'summary_large_image';
		}
		$twitter = self::at( $o, 'social.profiles.urls.twitterUrl' );
		if ( is_string( $twitter ) && preg_match( '~(?:twitter|x)\.com/@?([A-Za-z0-9_]{1,15})~', $twitter, $m ) ) {
			$out['general']['twitter_site'] = $m[1];
		}
		$profiles = array();
		foreach ( self::PROFILES as $key ) {
			$url = self::at( $o, 'social.profiles.urls.' . $key );
			if ( is_string( $url ) && '' !== trim( $url ) ) {
				$profiles[] = trim( $url );
			}
		}
		$additional = self::at( $o, 'social.profiles.additionalUrls' );
		if ( is_string( $additional ) && '' !== $additional ) {
			$profiles = array_merge( $profiles, array_filter( array_map( 'trim', preg_split( '/\R/', $additional ) ) ) );
		}
		if ( $profiles ) {
			$out['general']['social_profiles'] = array_values( array_unique( $profiles ) );
		}
		$verification = array();
		foreach ( array( 'google', 'bing', 'yandex', 'baidu', 'pinterest' ) as $engine ) {
			self::pick_path( $verification, $engine, $o, 'webmasterTools.' . $engine );
		}
		if ( $verification ) {
			$out['general']['verification'] = $verification;
		}

		// Titles.
		self::pick_path( $out['titles'], 'home_title', $o, 'searchAppearance.global.siteTitle', $text );
		self::pick_path( $out['titles'], 'home_description', $o, 'searchAppearance.global.metaDescription', $text );
		self::pick_path( $out['titles'], 'author_title', $o, 'searchAppearance.archives.author.title', $text );
		self::pick_path( $out['titles'], 'author_description', $o, 'searchAppearance.archives.author.metaDescription', $text );
		self::pick_path( $out['titles'], 'date_title', $o, 'searchAppearance.archives.date.title', $text );
		self::pick_path( $out['titles'], 'search_title', $o, 'searchAppearance.archives.search.title', $text );
		$author_show = self::at( $o, 'searchAppearance.archives.author.show' );
		if ( is_bool( $author_show ) ) {
			$out['titles']['author_noindex'] = ! $author_show;
		}
		$date_show = self::at( $o, 'searchAppearance.archives.date.show' );
		if ( is_bool( $date_show ) ) {
			$out['titles']['date_noindex'] = ! $date_show;
		}

		foreach ( self::post_types() as $type ) {
			$base = 'searchAppearance.postTypes.' . $type;
			$p    = array();
			self::pick_path( $p, 'title', $d, $base . '.title', $text );
			self::pick_path( $p, 'description', $d, $base . '.metaDescription', $text );
			$show = self::at( $d, $base . '.show' );
			if ( is_bool( $show ) ) {
				$p['robots'] = $show ? array() : array( 'noindex' );
			}
			$article = self::at( $d, $base . '.articleType' );
			$schema  = self::at( $d, $base . '.schemaType' );
			if ( 'none' === $schema ) {
				$p['schema'] = 'none';
			} elseif ( 'Article' === $schema && is_string( $article ) && '' !== $article ) {
				$p['schema'] = $article;
			} elseif ( 'WebPage' === $schema ) {
				$p['schema'] = 'WebPage';
			}
			if ( $p ) {
				$out['titles']['post_types'][ $type ] = $p;
			}
		}
		foreach ( self::taxonomies() as $tax ) {
			$base = 'searchAppearance.taxonomies.' . $tax;
			$x    = array();
			self::pick_path( $x, 'title', $d, $base . '.title', $text );
			self::pick_path( $x, 'description', $d, $base . '.metaDescription', $text );
			$show = self::at( $d, $base . '.show' );
			if ( is_bool( $show ) ) {
				$x['robots'] = $show ? array() : array( 'noindex' );
			}
			if ( $x ) {
				$out['titles']['taxonomies'][ $tax ] = $x;
			}
		}

		// Sitemap.
		self::pick_path( $out['sitemap'], 'links_per_sitemap', $o, 'sitemap.general.linksPerIndex', 'intval' );
		$exclude_images = self::at( $o, 'sitemap.general.advancedSettings.excludeImages' );
		if ( is_bool( $exclude_images ) ) {
			$out['sitemap']['include_images'] = ! $exclude_images;
		}

		return array_filter( $out );
	}

	/**
	 * {@inheritDoc}
	 */
	public function count_redirects() {
		$table = self::table( 'redirect' );
		if ( '' === $table ) {
			return 0;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counted once per import screen load.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $cursor Last processed ID.
	 * @param int $limit  Batch size.
	 */
	public function redirects( $cursor, $limit ) {
		$out   = array(
			'items'  => array(),
			'cursor' => $cursor,
		);
		$table = self::table( 'redirect' );
		if ( '' === $table ) {
			return $out;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import from another plugin's table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d', $table, $cursor, $limit ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$out['cursor']  = (int) $row['id'];
			$out['items'][] = array(
				'sources'     => array(
					array(
						'pattern'    => (string) $row['source_url'],
						'comparison' => empty( $row['regex'] ) ? 'exact' : 'regex',
					),
				),
				'url_to'      => isset( $row['target_url'] ) ? (string) $row['target_url'] : '',
				'header_code' => isset( $row['type'] ) ? (int) $row['type'] : 301,
				'status'      => ! isset( $row['enabled'] ) || ! empty( $row['enabled'] ) ? 'active' : 'inactive',
				'hits'        => 0,
			);
		}
		return $out;
	}
}
