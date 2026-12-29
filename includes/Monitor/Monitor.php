<?php
/**
 * 404 monitor: records front-end requests that end in "page not found".
 *
 * Runs before the redirects (priority 0), skips URLs a redirect will handle,
 * and never stores IP addresses.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Monitor;

use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Meta\Fields;
use PolarBear\SeoTool\Redirects\Matcher;
use PolarBear\SeoTool\Redirects\Redirector;
use PolarBear\SeoTool\Redirects\Repository as Redirects;

defined( 'ABSPATH' ) || exit;

/**
 * Monitor.
 */
final class Monitor {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hook() {
		add_action( 'template_redirect', array( $this, 'maybe_log' ), 0 );
	}

	/**
	 * Logs the current request when it is a 404.
	 *
	 * @return void
	 */
	public function maybe_log() {
		if ( ! is_404() ) {
			return;
		}
		$request = Redirector::current_request();
		if ( Settings::module_active( 'redirections' ) && null !== Matcher::match( $request, Redirects::active() ) ) {
			return;
		}
		// Matcher::relative() decodes the path, so clean it again before it is stored.
		$uri = Fields::sanitize_text( self::path( $request ) );
		if ( self::excluded( $uri ) ) {
			return;
		}
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( Settings::get( 'monitor_404.ignore_bots' ) && self::is_bot( $agent ) ) {
			return;
		}

		/**
		 * Filters whether a 404 is recorded.
		 *
		 * @param bool   $log Whether to record it.
		 * @param string $uri Path that was not found.
		 */
		if ( ! apply_filters( 'pbseo_log_404', true, $uri ) ) {
			return;
		}

		Log::add(
			$uri,
			esc_url_raw( (string) wp_get_raw_referer() ),
			mb_substr( $agent, 0, 255 ),
			(int) Settings::get( 'monitor_404.limit', 1000 )
		);
	}

	/**
	 * Path to store: leading slash, query string kept unless the setting drops it.
	 *
	 * @param string $request Request relative to the home URL.
	 * @return string
	 */
	public static function path( $request ) {
		$uri = '/' . ltrim( (string) $request, '/' );
		if ( Settings::get( 'monitor_404.ignore_query', true ) ) {
			$uri = strtok( $uri, '?' );
		}
		return rawurldecode( (string) $uri );
	}

	/**
	 * Whether a path matches one of the exclusion lines (plain text, "contains").
	 *
	 * @param string $uri Path.
	 * @return bool
	 */
	private static function excluded( $uri ) {
		$lines = preg_split( '/\R/', (string) Settings::get( 'monitor_404.exclude_paths', '' ) );
		foreach ( (array) $lines as $line ) {
			$line = trim( $line );
			if ( '' !== $line && false !== mb_stripos( $uri, $line, 0, 'UTF-8' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Rough check for crawlers and monitoring tools.
	 *
	 * @param string $agent User agent.
	 * @return bool
	 */
	private static function is_bot( $agent ) {
		return '' === $agent || (bool) preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|curl|wget|python-requests|headless|monitor/i', $agent );
	}

	/**
	 * Removes log entries that the sources of a new redirect now cover.
	 *
	 * @param int $id Redirect ID.
	 * @return void
	 */
	public static function forget_redirected( $id ) {
		$redirect = Redirects::find( (int) $id );
		if ( ! $redirect ) {
			return;
		}
		foreach ( $redirect['sources'] as $source ) {
			if ( 'exact' !== $source['comparison'] ) {
				continue;
			}
			$path = '/' . trim( (string) strtok( $source['pattern'], '?' ), '/' );
			foreach ( array( $path, trailingslashit( $path ), '/' . ltrim( $source['pattern'], '/' ) ) as $uri ) {
				Log::delete_uri( rawurldecode( $uri ) );
			}
		}
	}
}
