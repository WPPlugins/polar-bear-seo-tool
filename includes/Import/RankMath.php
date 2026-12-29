<?php
/**
 * Importer for Rank Math data.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Import;

use PolarBear\SeoTool\Bridge\RankMathStore;
use PolarBear\SeoTool\Schema\Graph;

defined( 'ABSPATH' ) || exit;

/**
 * RankMath.
 */
final class RankMath extends Source {

	/**
	 * Store instance.
	 *
	 * @var RankMathStore|null
	 */
	private $store;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'rank-math';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return 'Rank Math';
	}

	/**
	 * {@inheritDoc}
	 */
	public function store() {
		if ( ! $this->store ) {
			$this->store = new RankMathStore();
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
		return 'rank_math_';
	}

	/**
	 * {@inheritDoc}
	 *
	 * Rank Math saves its default Article/WebPage schema on posts with template
	 * variables we do not expand inside custom nodes; we build those nodes
	 * ourselves, so only the extra types (FAQ, HowTo, Product...) are kept.
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 */
	public function fields( $object_type, $object_id ) {
		$fields = parent::fields( $object_type, $object_id );
		if ( ! empty( $fields['schema'] ) ) {
			$kept = array();
			foreach ( $fields['schema'] as $node ) {
				$types = (array) ( isset( $node['@type'] ) ? $node['@type'] : '' );
				$type  = (string) reset( $types );
				if ( in_array( $type, Graph::ARTICLE_TYPES, true ) || in_array( $type, array( 'WebPage', 'Person', 'Organization' ), true ) ) {
					continue;
				}
				$node = self::strip_variables( $node );
				if ( $node ) {
					$kept[] = $node;
				}
			}
			$fields['schema'] = $kept;
		}
		return $fields;
	}

	/**
	 * Removes values that are only Rank Math template variables.
	 *
	 * @param array $node Node.
	 * @return array
	 */
	private static function strip_variables( array $node ) {
		foreach ( $node as $key => $value ) {
			if ( is_array( $value ) ) {
				$node[ $key ] = self::strip_variables( $value );
				if ( ! $node[ $key ] ) {
					unset( $node[ $key ] );
				}
			} elseif ( is_string( $value ) && preg_match( '/^(\s*%[a-z0-9_]+(\([^)]*\))?%\s*)+$/i', $value ) ) {
				unset( $node[ $key ] );
			}
		}
		return $node;
	}

	/**
	 * {@inheritDoc}
	 */
	public function has_settings() {
		return (bool) get_option( 'rank-math-options-titles' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings() {
		$t     = self::option( 'rank-math-options-titles' );
		$g     = self::option( 'rank-math-options-general' );
		$s     = self::option( 'rank-math-options-sitemap' );
		$store = $this->store();
		$text  = array( $store, 'import_text' );
		$on    = static function ( $value ) {
			return 'on' === $value;
		};
		$out   = array(
			'general' => array(),
			'titles'  => array(),
			'sitemap' => array(),
		);

		// General.
		self::pick( $out['general'], 'separator', $t, 'title_separator' );
		if ( isset( $t['knowledgegraph_type'] ) ) {
			$out['general']['entity_type'] = 'person' === $t['knowledgegraph_type'] ? 'person' : 'organization';
		}
		self::pick( $out['general'], 'entity_name', $t, 'knowledgegraph_name' );
		self::pick( $out['general'], 'entity_logo', $t, 'knowledgegraph_logo_id', 'absint' );
		self::pick( $out['general'], 'default_image', $t, 'open_graph_image_id', 'absint' );
		self::pick( $out['general'], 'twitter_site', $t, 'twitter_author_names' );
		self::pick( $out['general'], 'facebook_app_id', $t, 'facebook_app_id' );
		if ( isset( $t['twitter_card_type'] ) ) {
			$out['general']['twitter_card'] = 'summary_card' === $t['twitter_card_type'] ? 'summary' : 'summary_large_image';
		}
		$profiles = array();
		if ( ! empty( $t['social_url_facebook'] ) ) {
			$profiles[] = $t['social_url_facebook'];
		}
		if ( ! empty( $t['social_additional_profiles'] ) ) {
			$profiles = array_merge( $profiles, preg_split( '/\R/', (string) $t['social_additional_profiles'] ) );
		}
		$profiles = array_values( array_filter( array_map( 'trim', $profiles ) ) );
		if ( $profiles ) {
			$out['general']['social_profiles'] = $profiles;
		}
		$verification = array();
		foreach ( array( 'google', 'bing', 'baidu', 'yandex', 'pinterest', 'norton' ) as $engine ) {
			self::pick( $verification, $engine, $g, $engine . '_verify' );
		}
		if ( $verification ) {
			$out['general']['verification'] = $verification;
		}

		// Titles: home and archives.
		self::pick( $out['titles'], 'home_title', $t, 'homepage_title', $text );
		self::pick( $out['titles'], 'home_description', $t, 'homepage_description', $text );
		if ( isset( $t['homepage_custom_robots'] ) && 'on' === $t['homepage_custom_robots'] ) {
			$out['titles']['home_robots'] = isset( $t['homepage_robots'] ) ? (array) $t['homepage_robots'] : array();
		}
		self::pick( $out['titles'], 'author_title', $t, 'author_archive_title', $text );
		self::pick( $out['titles'], 'author_description', $t, 'author_archive_description', $text );
		if ( isset( $t['disable_author_archives'] ) || isset( $t['author_custom_robots'] ) ) {
			$out['titles']['author_noindex'] = $on( isset( $t['disable_author_archives'] ) ? $t['disable_author_archives'] : '' )
				|| ( $on( isset( $t['author_custom_robots'] ) ? $t['author_custom_robots'] : '' ) && in_array( 'noindex', (array) ( isset( $t['author_robots'] ) ? $t['author_robots'] : array() ), true ) );
		}
		self::pick( $out['titles'], 'date_title', $t, 'date_archive_title', $text );
		self::pick( $out['titles'], 'date_noindex', $t, 'disable_date_archives', $on );
		self::pick( $out['titles'], 'search_title', $t, 'search_title', $text );
		self::pick( $out['titles'], 'not_found_title', $t, '404_title', $text );
		self::pick( $out['titles'], 'noindex_search', $t, 'noindex_search', $on );
		self::pick( $out['titles'], 'noindex_empty_terms', $t, 'noindex_empty_taxonomies', $on );
		self::pick( $out['titles'], 'noindex_paginated', $t, 'noindex_paginated_pages', $on );
		self::pick( $out['titles'], 'noindex_password', $t, 'noindex_password_protected', $on );
		if ( ! empty( $t['advanced_robots_global'] ) && is_array( $t['advanced_robots_global'] ) ) {
			$advanced = $t['advanced_robots_global'];
			self::pick( $out['titles'], 'max_snippet', $advanced, 'max-snippet', 'intval' );
			self::pick( $out['titles'], 'max_video_preview', $advanced, 'max-video-preview', 'intval' );
			self::pick( $out['titles'], 'max_image_preview', $advanced, 'max-image-preview' );
		}

		// Post types.
		$skip_types = array();
		$skip_taxes = array();
		foreach ( self::post_types() as $type ) {
			$p = array();
			self::pick( $p, 'title', $t, 'pt_' . $type . '_title', $text );
			self::pick( $p, 'description', $t, 'pt_' . $type . '_description', $text );
			self::pick( $p, 'archive_title', $t, 'pt_' . $type . '_archive_title', $text );
			self::pick( $p, 'show_metabox', $t, 'pt_' . $type . '_add_meta_box', $on );
			if ( isset( $t[ 'pt_' . $type . '_custom_robots' ] ) && 'on' === $t[ 'pt_' . $type . '_custom_robots' ] ) {
				$p['robots'] = isset( $t[ 'pt_' . $type . '_robots' ] ) ? (array) $t[ 'pt_' . $type . '_robots' ] : array();
			}
			if ( isset( $t[ 'pt_' . $type . '_default_rich_snippet' ] ) ) {
				$snippet = $t[ 'pt_' . $type . '_default_rich_snippet' ];
				if ( 'off' === $snippet ) {
					$p['schema'] = 'none';
				} elseif ( 'article' === $snippet ) {
					$p['schema'] = isset( $t[ 'pt_' . $type . '_default_article_type' ] ) ? (string) $t[ 'pt_' . $type . '_default_article_type' ] : 'Article';
				}
			}
			if ( $p ) {
				$out['titles']['post_types'][ $type ] = $p;
			}
			if ( isset( $s[ 'pt_' . $type . '_sitemap' ] ) && 'off' === $s[ 'pt_' . $type . '_sitemap' ] ) {
				$skip_types[] = $type;
			}
		}

		// Taxonomies.
		foreach ( self::taxonomies() as $tax ) {
			$x = array();
			self::pick( $x, 'title', $t, 'tax_' . $tax . '_title', $text );
			self::pick( $x, 'description', $t, 'tax_' . $tax . '_description', $text );
			self::pick( $x, 'show_metabox', $t, 'tax_' . $tax . '_add_meta_box', $on );
			if ( isset( $t[ 'tax_' . $tax . '_custom_robots' ] ) && 'on' === $t[ 'tax_' . $tax . '_custom_robots' ] ) {
				$x['robots'] = isset( $t[ 'tax_' . $tax . '_robots' ] ) ? (array) $t[ 'tax_' . $tax . '_robots' ] : array();
			}
			if ( $x ) {
				$out['titles']['taxonomies'][ $tax ] = $x;
			}
			if ( isset( $s[ 'tax_' . $tax . '_sitemap' ] ) && 'on' !== $s[ 'tax_' . $tax . '_sitemap' ] ) {
				$skip_taxes[] = $tax;
			}
		}

		// Sitemap.
		self::pick( $out['sitemap'], 'links_per_sitemap', $s, 'items_per_page', 'intval' );
		self::pick( $out['sitemap'], 'include_images', $s, 'include_images', $on );
		self::pick( $out['sitemap'], 'authors', $s, 'authors_sitemap', $on );
		self::pick( $out['sitemap'], 'exclude_posts', $s, 'exclude_posts' );
		self::pick( $out['sitemap'], 'exclude_terms', $s, 'exclude_terms' );
		if ( $s ) {
			$out['sitemap']['exclude_post_types'] = $skip_types;
			$out['sitemap']['exclude_taxonomies'] = $skip_taxes;
		}

		return array_filter( $out );
	}

	/**
	 * Redirect table name.
	 *
	 * @return string
	 */
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'rank_math_redirections';
	}

	/**
	 * Whether Rank Math's redirect table exists.
	 *
	 * @return bool
	 */
	private static function has_table() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Existence check of another plugin's table.
		return self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function count_redirects() {
		if ( ! self::has_table() ) {
			return 0;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Another plugin's table, counted once per screen load.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status <> 'trashed'", self::table() ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $cursor Last processed ID.
	 * @param int $limit  Batch size.
	 */
	public function redirects( $cursor, $limit ) {
		$out = array(
			'items'  => array(),
			'cursor' => $cursor,
		);
		if ( ! self::has_table() ) {
			return $out;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import from another plugin's table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, sources, url_to, header_code, status, hits FROM %i WHERE status <> 'trashed' AND id > %d ORDER BY id ASC LIMIT %d", self::table(), $cursor, $limit ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$out['cursor'] = (int) $row['id'];
			$sources       = is_serialized( $row['sources'] ) ? unserialize( trim( $row['sources'] ), array( 'allowed_classes' => false ) ) : $row['sources']; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Rank Math stores arrays serialized; classes are not allowed.
			$clean         = array();
			foreach ( (array) $sources as $source ) {
				if ( is_array( $source ) && isset( $source['pattern'] ) && '' !== $source['pattern'] ) {
					$clean[] = array(
						'pattern'    => (string) $source['pattern'],
						'comparison' => isset( $source['comparison'] ) ? (string) $source['comparison'] : 'exact',
					);
				}
			}
			$out['items'][] = array(
				'sources'     => $clean,
				'url_to'      => (string) $row['url_to'],
				'header_code' => (int) $row['header_code'],
				'status'      => 'active' === $row['status'] ? 'active' : 'inactive',
				'hits'        => (int) $row['hits'],
			);
		}
		return $out;
	}
}
