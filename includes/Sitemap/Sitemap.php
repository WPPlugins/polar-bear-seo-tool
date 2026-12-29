<?php
/**
 * XML sitemap module: URLs, rewrite rules, output and robots.txt.
 *
 * URLs: /sitemap_index.xml, /{name}-sitemap.xml, /{name}-sitemap{n}.xml and
 * /sitemap.xsl, where {name} is a post type, a taxonomy or "author". Without
 * pretty permalinks the same files are served from ?pbseo_sitemap=...
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * Sitemap.
 */
final class Sitemap {

	const QUERY_VAR      = 'pbseo_sitemap';
	const PAGE_QUERY_VAR = 'pbseo_sitemap_page';
	const INDEX          = 'index';
	const XSL            = 'xsl';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hook() {
		add_action( 'init', array( self::class, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'parse_request', array( $this, 'serve' ), 1 );
		add_filter( 'robots_txt', array( $this, 'robots_txt' ), 20, 2 );
		add_filter( 'wp_sitemaps_enabled', '__return_false' );
		add_filter( 'redirect_canonical', array( $this, 'no_canonical_redirect' ) );
		Cache::hook();
	}

	/**
	 * Rewrite rules for the sitemap files.
	 *
	 * @return void
	 */
	public static function add_rewrite_rules() {
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?' . self::QUERY_VAR . '=' . self::INDEX, 'top' );
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?' . self::QUERY_VAR . '=' . self::INDEX, 'top' );
		add_rewrite_rule( '^sitemap\.xsl$', 'index.php?' . self::QUERY_VAR . '=' . self::XSL, 'top' );
		add_rewrite_rule( '^([a-z0-9_-]+?)-sitemap([0-9]+)?\.xml$', 'index.php?' . self::QUERY_VAR . '=$matches[1]&' . self::PAGE_QUERY_VAR . '=$matches[2]', 'top' );
	}

	/**
	 * Public query vars.
	 *
	 * @param string[] $vars Vars.
	 * @return string[]
	 */
	public function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		$vars[] = self::PAGE_QUERY_VAR;
		return $vars;
	}

	/**
	 * Public URL of the sitemap index.
	 *
	 * @return string
	 */
	public static function index_url() {
		return self::url( self::INDEX );
	}

	/**
	 * Public URL of one sitemap file.
	 *
	 * @param string $name Sitemap name, "index" or "xsl".
	 * @param int    $page Page number.
	 * @return string
	 */
	public static function url( $name, $page = 1 ) {
		if ( get_option( 'permalink_structure' ) ) {
			if ( self::INDEX === $name ) {
				return home_url( '/sitemap_index.xml' );
			}
			if ( self::XSL === $name ) {
				return home_url( '/sitemap.xsl' );
			}
			return home_url( '/' . $name . '-sitemap' . ( $page > 1 ? (int) $page : '' ) . '.xml' );
		}
		$args = array( self::QUERY_VAR => $name );
		if ( $page > 1 ) {
			$args[ self::PAGE_QUERY_VAR ] = (int) $page;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Stops WordPress from adding a trailing slash to sitemap URLs.
	 *
	 * @param string|false $redirect Redirect URL.
	 * @return string|false
	 */
	public function no_canonical_redirect( $redirect ) {
		return get_query_var( self::QUERY_VAR ) ? false : $redirect;
	}

	/**
	 * Serves a sitemap file and stops, when the request is for one.
	 *
	 * @param \WP $wp Request.
	 * @return void
	 */
	public function serve( $wp ) {
		if ( empty( $wp->query_vars[ self::QUERY_VAR ] ) ) {
			return;
		}
		$name = sanitize_key( (string) $wp->query_vars[ self::QUERY_VAR ] );
		$page = isset( $wp->query_vars[ self::PAGE_QUERY_VAR ] ) ? (int) $wp->query_vars[ self::PAGE_QUERY_VAR ] : 1;

		if ( self::XSL === $name ) {
			$this->send( Renderer::xsl(), 'text/xsl' );
		}

		$builder = new Builder();
		if ( self::INDEX === $name ) {
			$this->send( Renderer::index( $builder->index() ) );
		}

		/**
		 * Filters extra sitemaps served by add-ons: name => callable( int $page ) that
		 * returns array( 'body' => XML, 'type' => MIME type ) or null for a 404.
		 *
		 * @param array $providers Providers.
		 */
		$providers = (array) apply_filters( 'pbseo_sitemap_providers', array() );
		if ( isset( $providers[ $name ] ) && is_callable( $providers[ $name ] ) ) {
			$out = call_user_func( $providers[ $name ], max( 1, $page ) );
			if ( is_array( $out ) && isset( $out['body'] ) ) {
				$this->send( (string) $out['body'], isset( $out['type'] ) ? (string) $out['type'] : 'text/xml' );
			}
			$wp->query_vars = array( 'error' => '404' );
			return;
		}

		$entries = $builder->urls( $name, max( 1, $page ) );
		if ( null === $entries ) {
			// Unknown sitemap: let WordPress show its normal 404.
			$wp->query_vars = array( 'error' => '404' );
			return;
		}
		$this->send( Renderer::urlset( $entries ) );
	}

	/**
	 * Sends XML and exits.
	 *
	 * @param string $body         Body.
	 * @param string $content_type MIME type.
	 * @return void
	 */
	private function send( $body, $content_type = 'text/xml' ) {
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: ' . $content_type . '; charset=UTF-8' );
			header( 'X-Robots-Tag: noindex, follow', true );
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML built by Renderer, every value escaped there.
		exit;
	}

	/**
	 * Adds the sitemap to robots.txt.
	 *
	 * @param string $output    robots.txt content.
	 * @param bool   $is_public Whether the site is public.
	 * @return string
	 */
	public function robots_txt( $output, $is_public ) {
		if ( ! $is_public || false !== stripos( (string) $output, self::index_url() ) ) {
			return $output;
		}
		return rtrim( (string) $output ) . "\n\nSitemap: " . esc_url_raw( self::index_url() ) . "\n";
	}

	/**
	 * Rebuild rewrite rules on the next request (after the module or permalinks change).
	 *
	 * @return void
	 */
	public static function schedule_flush() {
		update_option( 'pbseo_flush_rewrites', 1, true );
	}

	/**
	 * Flushes rewrite rules when scheduled; runs late on init so every rule is registered.
	 *
	 * @return void
	 */
	public static function maybe_flush() {
		if ( get_option( 'pbseo_flush_rewrites' ) ) {
			delete_option( 'pbseo_flush_rewrites' );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Schedules a flush when the sitemap module is switched on or off.
	 *
	 * @param mixed $old_value Old settings.
	 * @param mixed $value     New settings.
	 * @return void
	 */
	public static function on_settings_change( $old_value, $value ) {
		$keys = static function ( $settings ) {
			return array(
				is_array( $settings ) && ! empty( $settings['modules']['sitemap'] ),
				is_array( $settings ) && isset( $settings['general']['bridge'] ) ? $settings['general']['bridge'] : 'auto',
			);
		};
		if ( $keys( $old_value ) !== $keys( $value ) ) {
			self::schedule_flush();
		}
	}
}
