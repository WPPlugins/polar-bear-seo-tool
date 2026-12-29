<?php
/**
 * Runs redirects on the front end, the 404 fallback, and creates redirects
 * automatically when the URL of a published post changes.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Redirects;

use PolarBear\SeoTool\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Redirector.
 */
final class Redirector {

	/**
	 * Permalinks of posts before an update, by post ID.
	 *
	 * @var array<int,string>
	 */
	private $old_links = array();

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hook() {
		add_action( 'template_redirect', array( $this, 'redirect' ), 1 );
		add_action( 'pre_post_update', array( $this, 'remember_link' ) );
		add_action( 'post_updated', array( $this, 'auto_redirect' ), 10, 3 );
	}

	/**
	 * Request URI relative to the home URL.
	 *
	 * @return string
	 */
	public static function current_request() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return Matcher::relative( (string) $uri );
	}

	/**
	 * Redirects the current request when a rule matches, else applies the 404 fallback.
	 *
	 * @return void
	 */
	public function redirect() {
		$request = self::current_request();
		$found   = '' !== $request ? Matcher::match( $request, Repository::active() ) : null;

		/**
		 * Filters the redirect found for a request (null = none).
		 *
		 * @param array|null $found   Redirect and destination, or null.
		 * @param string     $request Request relative to the home URL.
		 */
		$found = apply_filters( 'pbseo_redirect_match', $found, $request );

		if ( is_array( $found ) ) {
			$this->apply( $found['redirect'], (string) $found['url'], $request );
			return;
		}

		if ( is_404() ) {
			$this->fallback();
		}
	}

	/**
	 * Sends the redirect (or the 410 / 451 status).
	 *
	 * @param array  $redirect Redirect.
	 * @param string $url_to   Destination with regex groups filled in.
	 * @param string $request  Current request.
	 * @return void
	 */
	private function apply( array $redirect, $url_to, $request ) {
		$code = (int) $redirect['header_code'];
		if ( in_array( $code, array( 410, 451 ), true ) ) {
			Repository::hit( $redirect['id'] );
			global $wp_query;
			$wp_query->set_404();
			status_header( $code );
			nocache_headers();
			return;
		}

		$target = Matcher::absolute( $url_to );
		// Never redirect a URL to itself.
		if ( Matcher::normalize( Matcher::relative( $target ) ) === Matcher::normalize( $request ) && self::same_host( $target ) ) {
			return;
		}
		Repository::hit( $redirect['id'] );
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Destinations are set by site admins and may be other domains.
		if ( wp_redirect( $target, $code, 'Polar Bear SEO Tool' ) ) {
			exit;
		}
	}

	/**
	 * 404 fallback from settings.
	 *
	 * @return void
	 */
	private function fallback() {
		$mode = (string) Settings::get( 'redirections.fallback', 'default' );
		if ( 'homepage' === $mode ) {
			$target = home_url( '/' );
		} elseif ( 'custom' === $mode ) {
			$target = (string) Settings::get( 'redirections.fallback_url', '' );
		} else {
			return;
		}
		if ( '' === $target ) {
			return;
		}
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Admin-chosen URL.
		if ( wp_redirect( $target, 301, 'Polar Bear SEO Tool' ) ) {
			exit;
		}
	}

	/**
	 * Whether a URL is on this site.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function same_host( $url ) {
		return strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Stores the permalink of a published post before it is updated.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function remember_link( $post_id ) {
		$post = get_post( $post_id );
		if ( $post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ) {
			$this->old_links[ (int) $post_id ] = (string) get_permalink( $post );
		}
	}

	/**
	 * Creates a 301 from the old URL when a published post's URL changes.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $after   Post after the update.
	 * @param \WP_Post $before  Post before the update.
	 * @return void
	 */
	public function auto_redirect( $post_id, $after, $before ) {
		if ( ! isset( $this->old_links[ $post_id ] ) ) {
			return;
		}
		$old = $this->old_links[ $post_id ];
		unset( $this->old_links[ $post_id ] );

		if ( ! Settings::module_active( 'redirections' ) || ! Settings::get( 'redirections.auto_post_redirect' ) ) {
			return;
		}
		if ( 'publish' !== $before->post_status || 'publish' !== $after->post_status || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$new = (string) get_permalink( $post_id );
		if ( '' === $new || untrailingslashit( $old ) === untrailingslashit( $new ) ) {
			return;
		}

		$old_source = Matcher::relative( $old );
		$new_path   = '/' . Matcher::relative( $new );
		if ( '' === $old_source || false !== strpos( $old_source, '?' ) ) {
			// Plain permalinks (?p=1) keep working on their own.
			return;
		}

		// The new URL must not still redirect somewhere else.
		$loops = Repository::ids_with_exact_source( Matcher::normalize( $new_path ) );
		if ( $loops ) {
			Repository::delete( $loops );
		}
		// Chains: redirects that pointed at the old URL now point at the new one.
		Repository::retarget( '/' . $old_source, $new_path );

		if ( Repository::ids_with_exact_source( Matcher::normalize( $old_source ) ) ) {
			return;
		}
		Repository::create(
			array(
				'sources'     => array(
					array(
						'pattern'    => $old_source,
						'comparison' => 'exact',
					),
				),
				'url_to'      => $new_path,
				'header_code' => 301,
				'status'      => 'active',
			)
		);
	}
}
