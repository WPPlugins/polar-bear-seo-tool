<?php
/**
 * URL normalization and redirect matching.
 *
 * Sources are stored relative to the site root without the leading slash
 * ("old-page/", "shop?id=4"). Matching ignores case and a trailing slash.
 * A source without "?" matches the path whatever the query string is; a
 * source with "?" must match path and query string.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Redirects;

defined( 'ABSPATH' ) || exit;

/**
 * Matcher.
 */
final class Matcher {

	/**
	 * Turns a full URL or path into a source relative to the home URL.
	 *
	 * @param string $url URL or path.
	 * @return string
	 */
	public static function relative( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( false === $parts ) {
			return ltrim( $url, '/' );
		}
		$path  = isset( $parts['path'] ) ? $parts['path'] : '';
		$query = isset( $parts['query'] ) ? '?' . $parts['query'] : '';

		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '' !== $home_path && '/' !== $home_path && 0 === stripos( $path, $home_path ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}
		return ltrim( $path, '/' ) . $query;
	}

	/**
	 * Comparable form: decoded, lowercase, no leading or trailing slash.
	 *
	 * @param string $source Relative source.
	 * @return string
	 */
	public static function normalize( $source ) {
		$source = rawurldecode( (string) $source );
		$query  = '';
		$pos    = strpos( $source, '?' );
		if ( false !== $pos ) {
			$query  = substr( $source, $pos );
			$source = substr( $source, 0, $pos );
		}
		return mb_strtolower( trim( $source, '/' ) . $query, 'UTF-8' );
	}

	/**
	 * Whether a pattern compiles as a regular expression.
	 *
	 * @param string $pattern Pattern without delimiters.
	 * @return bool
	 */
	public static function regex_valid( $pattern ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Checking whether user input compiles.
		return false !== @preg_match( self::delimit( $pattern ), '' );
	}

	/**
	 * Wraps a pattern in delimiters with case-insensitive and unicode flags.
	 *
	 * @param string $pattern Pattern.
	 * @return string
	 */
	private static function delimit( $pattern ) {
		return '@' . str_replace( '@', '\\@', $pattern ) . '@iu';
	}

	/**
	 * Cleans a destination: same-site URLs become root-relative paths.
	 *
	 * @param string $url URL or path.
	 * @return string
	 */
	public static function clean_destination( $url ) {
		$url = trim( wp_strip_all_tags( (string) $url ) );
		if ( '' === $url ) {
			return '';
		}
		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$host      = wp_parse_url( $url, PHP_URL_HOST );
		if ( $host && strtolower( $host ) === strtolower( (string) $home_host ) ) {
			return '/' . self::relative( $url );
		}
		if ( $host ) {
			return esc_url_raw( $url );
		}
		// Relative path: keep "$1" back references for regex redirects.
		return '/' . ltrim( str_replace( array( ' ', '"', '<', '>' ), array( '%20', '', '', '' ), $url ), '/' );
	}

	/**
	 * Absolute destination URL.
	 *
	 * @param string $url_to Stored destination.
	 * @return string
	 */
	public static function absolute( $url_to ) {
		return 0 === strpos( $url_to, '/' ) && 0 !== strpos( $url_to, '//' ) ? home_url( $url_to ) : $url_to;
	}

	/**
	 * Finds the redirect for a request.
	 *
	 * @param string $request Request URI relative to the home URL, e.g. "old-page/?a=1".
	 * @param array  $redirects Active redirects (Repository::active()).
	 * @return array{redirect:array,url:string}|null
	 */
	public static function match( $request, array $redirects ) {
		$full = self::normalize( $request );
		$path = strtok( $full, '?' );
		$path = false === $path ? '' : $path;
		$raw  = rawurldecode( trim( (string) $request, '/' ) );

		foreach ( $redirects as $redirect ) {
			foreach ( $redirect['sources'] as $source ) {
				$pattern    = (string) $source['pattern'];
				$comparison = (string) $source['comparison'];

				if ( 'regex' === $comparison ) {
					// People write patterns with or without the leading slash ("^/blog/(.*)" or "^blog/(.*)").
					foreach ( array( $raw, '/' . $raw ) as $subject ) {
                        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A pattern broken by a later PHP version must not break the site.
						if ( @preg_match( self::delimit( $pattern ), $subject, $groups ) ) {
								$url = self::fill_groups( $redirect['url_to'], $groups );
							if ( '' !== $url || '' === (string) $redirect['url_to'] ) {
								return array(
									'redirect' => $redirect,
									'url'      => $url,
								);
							}
						}
					}
					continue;
				}

				$needle  = self::normalize( $pattern );
				$subject = false !== strpos( $needle, '?' ) ? $full : $path;
				if ( '' === $needle ) {
					continue;
				}
				$hit = false;
				switch ( $comparison ) {
					case 'exact':
						$hit = $subject === $needle;
						break;
					case 'contains':
						$hit = false !== strpos( $subject, $needle );
						break;
					case 'start':
						$hit = 0 === strpos( $subject, $needle );
						break;
					case 'end':
						$hit = substr( $subject, -strlen( $needle ) ) === $needle;
						break;
				}
				if ( $hit ) {
					return array(
						'redirect' => $redirect,
						'url'      => $redirect['url_to'],
					);
				}
			}
		}
		return null;
	}

	/**
	 * Replaces $1..$9 in a destination with regex groups. The groups come from the
	 * visitor's URL, so they may never send the visitor to another host than the one
	 * the redirect was created with.
	 *
	 * @param string $url_to Destination.
	 * @param array  $groups Groups.
	 * @return string '' when the result would leave the intended host.
	 */
	private static function fill_groups( $url_to, array $groups ) {
		$url_to = (string) $url_to;
		$url    = (string) preg_replace_callback(
			'/\$(\d)/',
			static function ( $m ) use ( $groups ) {
				return isset( $groups[ (int) $m[1] ] ) ? (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $groups[ (int) $m[1] ] ) : '';
			},
			$url_to
		);
		if ( 0 === strpos( $url_to, '/' ) && 0 !== strpos( $url_to, '//' ) ) {
			// Browsers read "//host" and "/\host" as another site.
			return '/' . ltrim( $url, '/\\' );
		}
		if ( ! preg_match( '#^(?:https?:)?//([^/?\#]+)#i', $url_to, $want ) || ! preg_match( '#^(?:https?:)?//([^/?\#\\\\]+)#i', $url, $got ) ) {
			return '';
		}
		// The host as the admin wrote it; a group right after it ("https://example.com$1") must start the path.
		$want = (string) preg_replace( '/(?:\$\d)+$/', '', $want[1] );
		// A group inside the host ("https://$1.example.com") may only be one subdomain label.
		$pattern = (string) preg_replace( '/\\\\\$\d/', '[a-z0-9-]+', preg_quote( $want, '#' ) );
		return '' !== $want && preg_match( '#^' . $pattern . '$#i', $got[1] ) ? $url : '';
	}
}
