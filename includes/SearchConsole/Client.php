<?php
/**
 * Google Search Console with the site owner's own Google Cloud OAuth client.
 * Nothing goes through a third-party server: the site talks to Google directly.
 * Reports are cached for a few hours in transients; no table is created.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\SearchConsole;

use PolarBear\SeoTool\Core\Secret;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Client.
 */
final class Client {

	const OPTION    = 'pbseo_gsc';
	const SCOPE     = 'https://www.googleapis.com/auth/webmasters.readonly';
	const AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
	const TOKEN_URL = 'https://oauth2.googleapis.com/token';
	const API       = 'https://www.googleapis.com/webmasters/v3/';
	const CACHE     = 'pbseo_gsc_';

	/**
	 * Stored connection data.
	 *
	 * @return array{client_id:string,client_secret:string,refresh_token:string,property:string,email:string}
	 */
	public static function data() {
		$data = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'client_id'     => '',
				'client_secret' => '',
				'refresh_token' => '',
				'property'      => '',
				'email'         => '',
			),
			is_array( $data ) ? $data : array()
		);
	}

	/**
	 * Saves connection data.
	 *
	 * @param array $changes Changes.
	 * @return void
	 */
	private static function save( array $changes ) {
		update_option( self::OPTION, array_merge( self::data(), $changes ), false );
	}

	/**
	 * Address Google sends the user back to; it must be added to the OAuth client in Google Cloud.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		return admin_url( 'admin-post.php?action=pbseo_gsc_callback' );
	}

	/**
	 * Status for the settings screen (no secrets).
	 *
	 * @return array
	 */
	public static function status() {
		$data = self::data();
		return array(
			'configured'  => '' !== $data['client_id'] && '' !== $data['client_secret'],
			'connected'   => '' !== $data['refresh_token'],
			'client_id'   => $data['client_id'],
			'property'    => $data['property'],
			'email'       => $data['email'],
			'redirectUri' => self::redirect_uri(),
			'origin'      => untrailingslashit( home_url() ),
		);
	}

	/**
	 * Saves the OAuth client of the user's Google Cloud project.
	 *
	 * @param string $client_id     Client ID.
	 * @param string $client_secret Client secret ('' keeps the saved one).
	 * @return true|WP_Error
	 */
	public static function set_credentials( $client_id, $client_secret ) {
		$client_id = trim( (string) $client_id );
		if ( ! preg_match( '/^[0-9A-Za-z._-]+\.apps\.googleusercontent\.com$/', $client_id ) ) {
			return new WP_Error( 'pbseo_gsc_client_id', __( 'This does not look like a Google OAuth client ID. Copy the Client ID of your Web application client from Google Cloud.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}
		$client_secret = trim( (string) $client_secret );
		$changes       = array( 'client_id' => $client_id );
		if ( '' !== $client_secret ) {
			$changes['client_secret'] = Secret::encrypt( preg_replace( '/[^\x21-\x7E]/', '', $client_secret ) );
		}
		if ( self::data()['client_id'] !== $client_id ) {
			// Another client: the old connection is no longer valid.
			$changes += array(
				'refresh_token' => '',
				'email'         => '',
			);
			delete_transient( self::CACHE . 'access' );
			self::flush();
		}
		self::save( $changes );
		return true;
	}

	/**
	 * Google sign-in URL. The state ties the answer to this user.
	 *
	 * @return string|WP_Error
	 */
	public static function auth_url() {
		$data = self::data();
		if ( '' === $data['client_id'] || '' === $data['client_secret'] ) {
			return new WP_Error( 'pbseo_gsc_no_client', __( 'Save your Google client ID and secret first.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}
		$state = wp_generate_password( 32, false );
		set_transient( self::CACHE . 'state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );
		return add_query_arg(
			array(
				'client_id'     => rawurlencode( $data['client_id'] ),
				'redirect_uri'  => rawurlencode( self::redirect_uri() ),
				'response_type' => 'code',
				'scope'         => rawurlencode( self::SCOPE . ' openid email' ),
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => $state,
			),
			self::AUTH_URL
		);
	}

	/**
	 * Handles Google's answer (admin-post.php?action=pbseo_gsc_callback).
	 *
	 * @return void
	 */
	public static function callback() {
		if ( ! current_user_can( 'pbseo_analytics' ) ) {
			wp_die( esc_html__( 'You are not allowed to connect Search Console.', 'polar-bear-seo-tool' ), '', array( 'response' => 403 ) );
		}
		$key      = self::CACHE . 'state_' . get_current_user_id();
		$expected = (string) get_transient( $key );
		delete_transient( $key );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- OAuth answer; checked with the one-time state instead of a nonce.
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable

		$result = 'connected';
		if ( '' === $expected || ! hash_equals( $expected, $state ) ) {
			$result = 'state';
		} elseif ( '' !== $error || '' === $code ) {
			$result = '' !== $error ? $error : 'denied';
		} else {
			$tokens = self::token_request(
				array(
					'code'         => $code,
					'grant_type'   => 'authorization_code',
					'redirect_uri' => self::redirect_uri(),
				)
			);
			if ( is_wp_error( $tokens ) || empty( $tokens['refresh_token'] ) ) {
				$result = 'token';
			} else {
				self::save(
					array(
						'refresh_token' => Secret::encrypt( (string) $tokens['refresh_token'] ),
						'email'         => self::email_from_id_token( isset( $tokens['id_token'] ) ? (string) $tokens['id_token'] : '' ),
					)
				);
				set_transient( self::CACHE . 'access', Secret::encrypt( (string) $tokens['access_token'] ), max( 60, (int) $tokens['expires_in'] - 120 ) );
				self::flush();
				if ( '' === self::data()['property'] ) {
					self::guess_property();
				}
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=polar-bear-seo-tool&gsc=' . rawurlencode( $result ) . '#/search-console' ) );
		exit;
	}

	/**
	 * Email of the Google account, read from the id_token we just got from Google over TLS.
	 *
	 * @param string $jwt ID token.
	 * @return string
	 */
	private static function email_from_id_token( $jwt ) {
		$parts = explode( '.', $jwt );
		if ( count( $parts ) < 2 ) {
			return '';
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding the JWT payload.
		$payload = json_decode( (string) base64_decode( strtr( $parts[1], '-_', '+/' ) ), true );
		return is_array( $payload ) && isset( $payload['email'] ) ? sanitize_email( (string) $payload['email'] ) : '';
	}

	/**
	 * Picks the property that matches this site, if the account has one.
	 *
	 * @return void
	 */
	private static function guess_property() {
		$sites = self::sites();
		if ( is_wp_error( $sites ) ) {
			return;
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$home = trailingslashit( home_url() );
		foreach ( $sites as $site ) {
			if ( $site['url'] === $home || 'sc-domain:' . preg_replace( '/^www\./', '', $host ) === $site['url'] ) {
				self::save( array( 'property' => $site['url'] ) );
				return;
			}
		}
	}

	/**
	 * Forgets the connection (the client ID and secret are kept).
	 *
	 * @return void
	 */
	public static function disconnect() {
		$token = Secret::decrypt( self::data()['refresh_token'] );
		if ( '' !== $token ) {
			wp_remote_post(
				'https://oauth2.googleapis.com/revoke',
				array(
					'timeout' => 10,
					'body'    => array( 'token' => $token ),
				)
			);
		}
		self::save(
			array(
				'refresh_token' => '',
				'email'         => '',
				'property'      => '',
			)
		);
		delete_transient( self::CACHE . 'access' );
		self::flush();
	}

	/**
	 * Chooses the property.
	 *
	 * @param string $property Property URL or sc-domain:host.
	 * @return true|WP_Error
	 */
	public static function set_property( $property ) {
		$sites = self::sites();
		if ( is_wp_error( $sites ) ) {
			return $sites;
		}
		if ( ! in_array( $property, wp_list_pluck( $sites, 'url' ), true ) ) {
			return new WP_Error( 'pbseo_gsc_property', __( 'This property is not in your Search Console account.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}
		self::save( array( 'property' => $property ) );
		self::flush();
		return true;
	}

	/**
	 * Deletes cached reports.
	 *
	 * @return void
	 */
	public static function flush() {
		$keys = (array) get_option( self::CACHE . 'keys', array() );
		foreach ( $keys as $key ) {
			delete_transient( $key );
		}
		delete_option( self::CACHE . 'keys' );
	}

	/**
	 * A valid access token, refreshed when needed.
	 *
	 * @return string|WP_Error
	 */
	private static function access_token() {
		$cached = get_transient( self::CACHE . 'access' );
		if ( is_string( $cached ) && '' !== $cached ) {
			return Secret::decrypt( $cached );
		}
		$refresh = Secret::decrypt( self::data()['refresh_token'] );
		if ( '' === $refresh ) {
			return new WP_Error( 'pbseo_gsc_not_connected', __( 'Search Console is not connected.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}
		$tokens = self::token_request(
			array(
				'refresh_token' => $refresh,
				'grant_type'    => 'refresh_token',
			)
		);
		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}
		set_transient( self::CACHE . 'access', Secret::encrypt( (string) $tokens['access_token'] ), max( 60, (int) $tokens['expires_in'] - 120 ) );
		return (string) $tokens['access_token'];
	}

	/**
	 * Calls Google's token endpoint.
	 *
	 * @param array $fields Grant fields.
	 * @return array|WP_Error
	 */
	private static function token_request( array $fields ) {
		$data     = self::data();
		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 20,
				'body'    => $fields + array(
					'client_id'     => $data['client_id'],
					'client_secret' => Secret::decrypt( $data['client_secret'] ),
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || empty( $body['access_token'] ) ) {
			if ( is_array( $body ) && isset( $body['error'] ) && 'invalid_grant' === $body['error'] ) {
				// Access was revoked in the Google account: forget the token.
				self::save( array( 'refresh_token' => '' ) );
			}
			$message = is_array( $body ) && isset( $body['error_description'] ) ? (string) $body['error_description'] : __( 'Google did not accept the request.', 'polar-bear-seo-tool' );
			return new WP_Error( 'pbseo_gsc_token', $message, array( 'status' => 502 ) );
		}
		return $body;
	}

	/**
	 * Calls the Search Console API.
	 *
	 * @param string     $method GET or POST.
	 * @param string     $url    Full URL.
	 * @param array|null $body   JSON body.
	 * @return array|WP_Error
	 */
	private static function api( $method, $url, $body = null ) {
		$token = self::access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args     = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
		);
		$args    += null !== $body ? array( 'body' => wp_json_encode( $body ) ) : array();
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			$message = is_array( $data ) && isset( $data['error']['message'] ) ? (string) $data['error']['message'] : '';
			/* translators: 1: HTTP status code, 2: error message from Google. */
			return new WP_Error( 'pbseo_gsc_api', trim( sprintf( __( 'Search Console answered with error %1$d. %2$s', 'polar-bear-seo-tool' ), $code, $message ) ), array( 'status' => 502 ) );
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Cached API call.
	 *
	 * @param string   $key      Cache key.
	 * @param callable $callback Producer.
	 * @param int      $ttl      Seconds.
	 * @return mixed
	 */
	private static function cached( $key, $callback, $ttl = 6 * HOUR_IN_SECONDS ) {
		$key    = self::CACHE . md5( self::data()['property'] . '|' . $key );
		$cached = get_transient( $key );
		if ( false !== $cached ) {
			return $cached;
		}
		$value = call_user_func( $callback );
		if ( ! is_wp_error( $value ) ) {
			set_transient( $key, $value, $ttl );
			$keys   = (array) get_option( self::CACHE . 'keys', array() );
			$keys[] = $key;
			update_option( self::CACHE . 'keys', array_slice( array_unique( $keys ), -200 ), false );
		}
		return $value;
	}

	/**
	 * Properties of the connected account.
	 *
	 * @return array[]|WP_Error Items: url, permission.
	 */
	public static function sites() {
		return self::cached(
			'sites',
			static function () {
				$data = self::api( 'GET', self::API . 'sites' );
				if ( is_wp_error( $data ) ) {
					return $data;
				}
				$out = array();
				foreach ( isset( $data['siteEntry'] ) ? (array) $data['siteEntry'] : array() as $site ) {
					if ( isset( $site['siteUrl'] ) && 'siteUnverifiedUser' !== ( isset( $site['permissionLevel'] ) ? $site['permissionLevel'] : '' ) ) {
						$out[] = array(
							'url'        => (string) $site['siteUrl'],
							'permission' => isset( $site['permissionLevel'] ) ? (string) $site['permissionLevel'] : '',
						);
					}
				}
				return $out;
			},
			HOUR_IN_SECONDS
		);
	}

	/**
	 * Search Analytics query.
	 *
	 * @param array $body Query body (startDate, endDate, dimensions, rowLimit, filters…).
	 * @return array[]|WP_Error Rows.
	 */
	private static function query( array $body ) {
		$property = self::data()['property'];
		if ( '' === $property ) {
			return new WP_Error( 'pbseo_gsc_no_property', __( 'Choose a Search Console property first.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}
		$data = self::api( 'POST', self::API . 'sites/' . rawurlencode( $property ) . '/searchAnalytics/query', $body + array( 'dataState' => 'all' ) );
		return is_wp_error( $data ) ? $data : ( isset( $data['rows'] ) ? (array) $data['rows'] : array() );
	}

	/**
	 * Report of the last N days against the N days before: totals, daily series, top queries and pages.
	 *
	 * @param int    $days Days (7, 28 or 90).
	 * @param string $page Only this page URL ('' = whole site).
	 * @return array|WP_Error
	 */
	public static function report( $days = 28, $page = '' ) {
		$days = in_array( (int) $days, array( 7, 28, 90 ), true ) ? (int) $days : 28;
		return self::cached(
			'report|' . $days . '|' . $page,
			static function () use ( $days, $page ) {
				// Search Console data lags about 2 days.
				$end      = gmdate( 'Y-m-d', strtotime( '-2 days' ) );
				$start    = gmdate( 'Y-m-d', strtotime( '-' . ( $days + 1 ) . ' days' ) );
				$prev_end = gmdate( 'Y-m-d', strtotime( '-' . ( $days + 2 ) . ' days' ) );
				$prev_st  = gmdate( 'Y-m-d', strtotime( '-' . ( 2 * $days + 1 ) . ' days' ) );
				$filter   = '' !== $page ? array(
					'dimensionFilterGroups' => array(
						array(
							'filters' => array(
								array(
									'dimension'  => 'page',
									'operator'   => 'equals',
									'expression' => $page,
								),
							),
						),
					),
				) : array();

				$daily = self::query(
					$filter + array(
						'startDate'  => $start,
						'endDate'    => $end,
						'dimensions' => array( 'date' ),
						'rowLimit'   => 500,
					)
				);
				if ( is_wp_error( $daily ) ) {
					return $daily;
				}
				$previous = self::query(
					$filter + array(
						'startDate' => $prev_st,
						'endDate'   => $prev_end,
					)
				);
				$current  = self::query(
					$filter + array(
						'startDate' => $start,
						'endDate'   => $end,
					)
				);
				$queries  = self::query(
					$filter + array(
						'startDate'  => $start,
						'endDate'    => $end,
						'dimensions' => array( 'query' ),
						'rowLimit'   => 25,
					)
				);
				$pages    = '' === $page ? self::query(
					array(
						'startDate'  => $start,
						'endDate'    => $end,
						'dimensions' => array( 'page' ),
						'rowLimit'   => 25,
					)
				) : array();
				foreach ( array( $previous, $current, $queries, $pages ) as $part ) {
					if ( is_wp_error( $part ) ) {
						return $part;
					}
				}

				return array(
					'range'    => array(
						'start' => $start,
						'end'   => $end,
					),
					'totals'   => self::totals( $current ),
					'previous' => self::totals( $previous ),
					'daily'    => array_map(
						static function ( $row ) {
							return array(
								'date'        => (string) $row['keys'][0],
								'clicks'      => (int) $row['clicks'],
								'impressions' => (int) $row['impressions'],
								'position'    => round( (float) $row['position'], 1 ),
							);
						},
						$daily
					),
					'queries'  => self::rows( $queries ),
					'pages'    => self::rows( $pages ),
					'fetched'  => time(),
				);
			}
		);
	}

	/**
	 * Totals of an undimensioned query.
	 *
	 * @param array $rows Rows.
	 * @return array{clicks:int,impressions:int,ctr:float,position:float}
	 */
	private static function totals( $rows ) {
		$row = is_array( $rows ) && isset( $rows[0] ) ? $rows[0] : array();
		return array(
			'clicks'      => isset( $row['clicks'] ) ? (int) $row['clicks'] : 0,
			'impressions' => isset( $row['impressions'] ) ? (int) $row['impressions'] : 0,
			'ctr'         => isset( $row['ctr'] ) ? round( (float) $row['ctr'] * 100, 2 ) : 0.0,
			'position'    => isset( $row['position'] ) ? round( (float) $row['position'], 1 ) : 0.0,
		);
	}

	/**
	 * Dimensioned rows in a plain shape.
	 *
	 * @param array $rows Rows.
	 * @return array[]
	 */
	private static function rows( $rows ) {
		return array_map(
			static function ( $row ) {
				return array(
					'key'         => (string) $row['keys'][0],
					'clicks'      => (int) $row['clicks'],
					'impressions' => (int) $row['impressions'],
					'ctr'         => round( (float) $row['ctr'] * 100, 2 ),
					'position'    => round( (float) $row['position'], 1 ),
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}
}
