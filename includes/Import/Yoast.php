<?php
/**
 * Importer for Yoast SEO data.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Import;

use PolarBear\SeoTool\Bridge\YoastStore;

defined( 'ABSPATH' ) || exit;

/**
 * Yoast.
 */
final class Yoast extends Source {

	/**
	 * Yoast separator keys.
	 */
	const SEPARATORS = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-colon'  => ':',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-star'   => '*',
		'sc-smile'  => '⋆',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-lt'     => '<',
		'sc-gt'     => '>',
	);

	/**
	 * Store instance.
	 *
	 * @var YoastStore|null
	 */
	private $store;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'yoast';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return 'Yoast SEO';
	}

	/**
	 * {@inheritDoc}
	 */
	public function store() {
		if ( ! $this->store ) {
			$this->store = new YoastStore();
		}
		return $this->store;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	protected function meta_prefix( $object_type ) {
		if ( 'post' === $object_type ) {
			return '_yoast_wpseo_';
		}
		return 'user' === $object_type ? 'wpseo_' : '';
	}

	/**
	 * Term IDs stored in Yoast's taxonomy option.
	 *
	 * @return int[]
	 */
	private static function term_ids() {
		$ids = array();
		foreach ( self::option( YoastStore::TERM_OPTION ) as $terms ) {
			if ( is_array( $terms ) ) {
				$ids = array_merge( $ids, array_map( 'intval', array_keys( $terms ) ) );
			}
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $cursor      Last processed ID.
	 * @param int    $limit       Batch size.
	 */
	public function object_ids( $object_type, $cursor, $limit ) {
		if ( 'term' !== $object_type ) {
			return parent::object_ids( $object_type, $cursor, $limit );
		}
		$ids = array_filter(
			self::term_ids(),
			static function ( $id ) use ( $cursor ) {
				return $id > $cursor;
			}
		);
		return array_slice( array_values( $ids ), 0, $limit );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	public function count_objects( $object_type ) {
		return 'term' === $object_type ? count( self::term_ids() ) : parent::count_objects( $object_type );
	}

	/**
	 * {@inheritDoc}
	 */
	public function has_settings() {
		return (bool) get_option( 'wpseo_titles' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings() {
		$t      = self::option( 'wpseo_titles' );
		$w      = self::option( 'wpseo' );
		$social = self::option( 'wpseo_social' );
		$text   = array( $this->store(), 'import_text' );
		$truthy = static function ( $value ) {
			return true === $value || 'on' === $value || '1' === $value || 1 === $value;
		};
		$out    = array(
			'general' => array(),
			'titles'  => array(),
		);

		// General.
		if ( isset( $t['separator'] ) && isset( self::SEPARATORS[ $t['separator'] ] ) ) {
			$out['general']['separator'] = self::SEPARATORS[ $t['separator'] ];
		}
		if ( isset( $t['company_or_person'] ) ) {
			$out['general']['entity_type'] = 'person' === $t['company_or_person'] ? 'person' : 'organization';
			if ( 'person' === $t['company_or_person'] && ! empty( $t['company_or_person_user_id'] ) ) {
				$user = get_userdata( (int) $t['company_or_person_user_id'] );
				if ( $user ) {
					$out['general']['entity_name'] = $user->display_name;
				}
			} else {
				self::pick( $out['general'], 'entity_name', $t, 'company_name' );
				self::pick( $out['general'], 'entity_logo', $t, 'company_logo_id', 'absint' );
			}
		}
		self::pick( $out['general'], 'default_image', $social, 'og_default_image_id', 'absint' );
		self::pick( $out['general'], 'twitter_site', $social, 'twitter_site' );
		self::pick( $out['general'], 'facebook_app_id', $social, 'fbadminapp' );
		$profiles = array();
		if ( ! empty( $social['facebook_site'] ) ) {
			$profiles[] = $social['facebook_site'];
		}
		if ( ! empty( $social['other_social_urls'] ) && is_array( $social['other_social_urls'] ) ) {
			$profiles = array_merge( $profiles, $social['other_social_urls'] );
		}
		if ( ! empty( $social['twitter_site'] ) ) {
			$profiles[] = 'https://x.com/' . ltrim( (string) $social['twitter_site'], '@' );
		}
		$profiles = array_values( array_unique( array_filter( array_map( 'trim', array_map( 'strval', $profiles ) ) ) ) );
		if ( $profiles ) {
			$out['general']['social_profiles'] = $profiles;
		}
		$verification = array();
		$engines      = array(
			'google'    => 'googleverify',
			'bing'      => 'msverify',
			'baidu'     => 'baiduverify',
			'yandex'    => 'yandexverify',
			'pinterest' => 'pinterestverify',
		);
		foreach ( $engines as $engine => $key ) {
			self::pick( $verification, $engine, $w, $key );
			if ( ! isset( $verification[ $engine ] ) ) {
				self::pick( $verification, $engine, $social, $key );
			}
		}
		if ( $verification ) {
			$out['general']['verification'] = $verification;
		}

		// Titles: home and archives.
		self::pick( $out['titles'], 'home_title', $t, 'title-home-wpseo', $text );
		self::pick( $out['titles'], 'home_description', $t, 'metadesc-home-wpseo', $text );
		self::pick( $out['titles'], 'author_title', $t, 'title-author-wpseo', $text );
		self::pick( $out['titles'], 'author_description', $t, 'metadesc-author-wpseo', $text );
		if ( isset( $t['noindex-author-wpseo'] ) || isset( $t['disable-author'] ) ) {
			$out['titles']['author_noindex'] = $truthy( isset( $t['noindex-author-wpseo'] ) ? $t['noindex-author-wpseo'] : false ) || $truthy( isset( $t['disable-author'] ) ? $t['disable-author'] : false );
		}
		self::pick( $out['titles'], 'date_title', $t, 'title-archive-wpseo', $text );
		if ( isset( $t['noindex-archive-wpseo'] ) || isset( $t['disable-date'] ) ) {
			$out['titles']['date_noindex'] = $truthy( isset( $t['noindex-archive-wpseo'] ) ? $t['noindex-archive-wpseo'] : false ) || $truthy( isset( $t['disable-date'] ) ? $t['disable-date'] : false );
		}
		self::pick( $out['titles'], 'search_title', $t, 'title-search-wpseo', $text );
		self::pick( $out['titles'], 'not_found_title', $t, 'title-404-wpseo', $text );

		// Post types.
		foreach ( self::post_types() as $type ) {
			$p = array();
			self::pick( $p, 'title', $t, 'title-' . $type, $text );
			self::pick( $p, 'description', $t, 'metadesc-' . $type, $text );
			self::pick( $p, 'archive_title', $t, 'title-ptarchive-' . $type, $text );
			self::pick( $p, 'show_metabox', $t, 'display-metabox-pt-' . $type, $truthy );
			if ( isset( $t[ 'noindex-' . $type ] ) ) {
				$p['robots'] = $truthy( $t[ 'noindex-' . $type ] ) ? array( 'noindex' ) : array();
			}
			if ( ! empty( $t[ 'schema-article-type-' . $type ] ) ) {
				$article     = (string) $t[ 'schema-article-type-' . $type ];
				$p['schema'] = 'None' === $article ? 'WebPage' : $article;
			}
			if ( $p ) {
				$out['titles']['post_types'][ $type ] = $p;
			}
		}

		// Taxonomies.
		foreach ( self::taxonomies() as $tax ) {
			$x = array();
			self::pick( $x, 'title', $t, 'title-tax-' . $tax, $text );
			self::pick( $x, 'description', $t, 'metadesc-tax-' . $tax, $text );
			self::pick( $x, 'show_metabox', $t, 'display-metabox-tax-' . $tax, $truthy );
			if ( isset( $t[ 'noindex-tax-' . $tax ] ) ) {
				$x['robots'] = $truthy( $t[ 'noindex-tax-' . $tax ] ) ? array( 'noindex' ) : array();
			}
			if ( $x ) {
				$out['titles']['taxonomies'][ $tax ] = $x;
			}
		}

		return array_filter( $out );
	}

	/**
	 * Redirects stored by Yoast SEO Premium, as one list.
	 *
	 * @return array[]
	 */
	private static function all_redirects() {
		$out  = array();
		$base = get_option( 'wpseo-premium-redirects-base' );
		if ( is_array( $base ) && $base ) {
			foreach ( $base as $item ) {
				if ( is_array( $item ) && isset( $item['origin'] ) ) {
					$out[] = array(
						'origin' => (string) $item['origin'],
						'url'    => isset( $item['url'] ) ? (string) $item['url'] : '',
						'type'   => isset( $item['type'] ) ? (int) $item['type'] : 301,
						'regex'  => isset( $item['format'] ) && 'regex' === $item['format'],
					);
				}
			}
			return $out;
		}
		foreach ( array( 'plain', 'regex' ) as $format ) {
			$list = get_option( 'wpseo-premium-redirects-export-' . $format );
			if ( ! is_array( $list ) ) {
				continue;
			}
			foreach ( $list as $origin => $item ) {
				$out[] = array(
					'origin' => (string) $origin,
					'url'    => is_array( $item ) && isset( $item['url'] ) ? (string) $item['url'] : '',
					'type'   => is_array( $item ) && isset( $item['type'] ) ? (int) $item['type'] : 301,
					'regex'  => 'regex' === $format,
				);
			}
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 */
	public function count_redirects() {
		return count( self::all_redirects() );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $cursor Number already processed.
	 * @param int $limit  Batch size.
	 */
	public function redirects( $cursor, $limit ) {
		$items = array();
		foreach ( array_slice( self::all_redirects(), $cursor, $limit ) as $item ) {
			$items[] = array(
				'sources'     => array(
					array(
						'pattern'    => $item['origin'],
						'comparison' => $item['regex'] ? 'regex' : 'exact',
					),
				),
				'url_to'      => $item['url'],
				'header_code' => $item['type'],
				'status'      => 'active',
				'hits'        => 0,
			);
		}
		return array(
			'items'  => $items,
			'cursor' => $cursor + count( $items ),
		);
	}
}
