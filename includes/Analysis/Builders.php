<?php
/**
 * Page builder content for the content analysis.
 *
 * Builders such as Elementor, Bricks or Divi keep the real page content outside
 * post_content (or as shortcodes), so the editor would analyse an empty or
 * stale text. This class gives the analysis the content the visitor sees.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Analysis;

use DOMDocument;
use DOMXPath;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Builders.
 */
final class Builders {

	/**
	 * Builder slug => meta key and value that mark a post as built with it ('' = any non-empty value).
	 */
	const MARKERS = array(
		'elementor' => array( '_elementor_edit_mode', 'builder' ),
		'bricks'    => array( '_bricks_editor_mode', 'bricks' ),
		'divi'      => array( '_et_pb_use_builder', 'on' ),
		'beaver'    => array( '_fl_builder_enabled', '' ),
		'oxygen'    => array( 'ct_builder_shortcodes', '' ),
		'thrive'    => array( 'tcb_editor_enabled', '' ),
		'brizy'     => array( 'brizy_post_uid', '' ),
		'wpbakery'  => array( '_wpb_vc_js_status', 'true' ),
	);

	/**
	 * Builder a post is made with, or ''.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function detect( $post_id ) {
		$found = '';
		foreach ( self::MARKERS as $builder => $marker ) {
			$value = get_post_meta( $post_id, $marker[0], true );
			if ( '' !== $marker[1] ? $marker[1] === (string) $value : ! empty( $value ) ) {
				$found = $builder;
				break;
			}
		}
		/**
		 * Filters the page builder detected for a post ('' for none).
		 *
		 * @param string $found   Builder slug.
		 * @param int    $post_id Post ID.
		 */
		return (string) apply_filters( 'pbseo_page_builder', $found, $post_id );
	}

	/**
	 * Visible content HTML of a post as the visitor sees it.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function content( WP_Post $post ) {
		$builder = self::detect( $post->ID );
		$html    = '';
		if ( 'elementor' === $builder && class_exists( '\Elementor\Plugin' ) ) {
			$html = (string) \Elementor\Plugin::instance()->frontend->get_builder_content_for_display( $post->ID, true );
		}
		if ( '' === trim( wp_strip_all_tags( $html ) ) ) {
			$html = self::fetch( $post );
		}
		/**
		 * Filters the content a page builder renders for a post, as used by the content analysis.
		 *
		 * @param string  $html    HTML.
		 * @param WP_Post $post    Post.
		 * @param string  $builder Builder slug.
		 */
		return (string) apply_filters( 'pbseo_builder_content', $html, $post, $builder );
	}

	/**
	 * Loads the published page from this site, as an anonymous visitor, and keeps its main content.
	 * No cookie or other credential is sent. Unpublished posts are not fetched (Bricks drafts are
	 * rendered in place instead). Every address, also after a redirect, must be on this site, use
	 * the same scheme as the home URL, and TLS is verified.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function fetch( WP_Post $post ) {
		if ( 'publish' !== $post->post_status || ! is_post_publicly_viewable( $post ) || post_password_required( $post ) ) {
			return self::render_bricks( $post );
		}
		$url = (string) get_permalink( $post );
		for ( $hop = 0; $hop < 4; $hop++ ) {
			if ( ! self::is_own_url( $url ) ) {
				return '';
			}
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'     => 15,
					'redirection' => 0,
					'sslverify'   => true,
				)
			);
			$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			if ( 200 === $code ) {
				return self::main_content( (string) wp_remote_retrieve_body( $response ) );
			}
			$next = in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ? wp_remote_retrieve_header( $response, 'location' ) : '';
			if ( ! is_string( $next ) || '' === $next ) {
				return '';
			}
			$url = \WP_Http::make_absolute_url( $next, $url );
		}
		return '';
	}

	/**
	 * Bricks content rendered in this request (for drafts, which are not fetched), or ''.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function render_bricks( WP_Post $post ) {
		if ( 'bricks' !== self::detect( $post->ID ) || ! method_exists( '\Bricks\Database', 'get_data' ) || ! method_exists( '\Bricks\Frontend', 'render_data' ) ) {
			return '';
		}
		$elements = \Bricks\Database::get_data( $post->ID, 'content' );
		return is_array( $elements ) && $elements ? (string) \Bricks\Frontend::render_data( $elements ) : '';
	}

	/**
	 * Whether a URL is served by this site (same host and port as the home URL).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function is_own_url( $url ) {
		$own   = wp_parse_url( home_url() );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'], $own['host'] ) || isset( $parts['user'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return false;
		}
		return strtolower( $parts['scheme'] ) === strtolower( isset( $own['scheme'] ) ? $own['scheme'] : 'https' )
			&& strtolower( $parts['host'] ) === strtolower( $own['host'] )
			&& ( isset( $parts['port'] ) ? (int) $parts['port'] : 0 ) === ( isset( $own['port'] ) ? (int) $own['port'] : 0 );
	}

	/**
	 * Main content of a full HTML page: <main>, else <article>, else <body>, without
	 * header, footer, navigation, sidebars, scripts and forms.
	 *
	 * @param string $page HTML page.
	 * @return string
	 */
	public static function main_content( $page ) {
		if ( '' === trim( $page ) || ! class_exists( DOMDocument::class ) ) {
			return '';
		}
		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $page );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$xpath = new DOMXPath( $doc );
		$root  = null;
		foreach ( array( '//main', '//*[@role="main"]', '//article', '//body' ) as $query ) {
			$nodes = $xpath->query( $query );
			if ( $nodes && $nodes->length ) {
				$root = $nodes->item( 0 );
				break;
			}
		}
		if ( ! $root ) {
			return '';
		}
		$remove = $xpath->query( './/header|.//footer|.//nav|.//aside|.//script|.//style|.//noscript|.//form|.//*[contains(concat(" ", normalize-space(@class), " "), " pbseo-breadcrumbs ")]', $root );
		$nodes  = array();
		foreach ( $remove ? $remove : array() as $node ) {
			$nodes[] = $node;
		}
		foreach ( $nodes as $node ) {
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property name.
			$parent = $node->parentNode;
			if ( $parent ) {
				$parent->removeChild( $node );
			}
		}
		$html = '';
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property names.
		foreach ( $root->childNodes as $child ) {
			$html .= $doc->saveHTML( $child );
		}
		// phpcs:enable
		return trim( $html );
	}
}
