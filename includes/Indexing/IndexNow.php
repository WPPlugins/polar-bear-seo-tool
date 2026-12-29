<?php
/**
 * Instant indexing with IndexNow (Bing, Yandex, Seznam, Naver and others).
 *
 * External service: when the module is on, URLs of published or updated
 * content are sent to https://api.indexnow.org/indexnow. Nothing is sent
 * while the module is off (the default).
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Indexing;

use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Meta\Repository;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * IndexNow.
 */
final class IndexNow {

	/**
	 * Endpoint shared by all IndexNow search engines.
	 */
	const ENDPOINT = 'https://api.indexnow.org/indexnow';

	/**
	 * Cron hook for queued submissions.
	 */
	const CRON = 'pbseo_indexnow_submit';

	/**
	 * Log option (last entries only).
	 */
	const LOG = 'pbseo_indexnow_log';

	/**
	 * URLs collected during this request.
	 *
	 * @var string[]
	 */
	private $queue = array();

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hook() {
		add_action( 'parse_request', array( self::class, 'serve_key' ), 0 );
		add_action( self::CRON, array( self::class, 'submit_cron' ) );
		if ( Settings::get( 'instant_indexing.auto_submit', true ) ) {
			add_action( 'transition_post_status', array( $this, 'on_transition' ), 20, 3 );
			add_action( 'shutdown', array( $this, 'flush_queue' ) );
		}
	}

	/**
	 * Current key, created on first use.
	 *
	 * @return string
	 */
	public static function key() {
		$key = (string) Settings::get( 'instant_indexing.key', '' );
		if ( '' === $key ) {
			$key = str_replace( '-', '', wp_generate_uuid4() );
			Settings::update( array( 'instant_indexing' => array( 'key' => $key ) ) );
		}
		return $key;
	}

	/**
	 * Replaces the key (the old key file stops working at once).
	 *
	 * @return string
	 */
	public static function regenerate_key() {
		$key = str_replace( '-', '', wp_generate_uuid4() );
		Settings::update( array( 'instant_indexing' => array( 'key' => $key ) ) );
		return $key;
	}

	/**
	 * Public URL of the key file.
	 *
	 * @return string
	 */
	public static function key_url() {
		return home_url( '/' . self::key() . '.txt' );
	}

	/**
	 * Answers requests for /{key}.txt with the key (no file is written to disk).
	 *
	 * @return void
	 */
	public static function serve_key() {
		$key = (string) Settings::get( 'instant_indexing.key', '' );
		if ( '' === $key || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( untrailingslashit( $home ) . '/' . $key . '.txt' !== $path ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo esc_html( $key );
		exit;
	}

	/**
	 * Queues a post when it is published, or updated while published.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 * @return void
	 */
	public function on_transition( $new_status, $old_status, $post ) {
		unset( $old_status );
		if ( 'publish' !== $new_status || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		if ( ! self::eligible( $post ) ) {
			return;
		}
		$url = get_permalink( $post );
		if ( $url ) {
			$this->queue[] = $url;
		}
	}

	/**
	 * Whether a post should be submitted.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function eligible( WP_Post $post ) {
		$types = (array) Settings::get( 'instant_indexing.post_types', array() );
		if ( ! in_array( $post->post_type, $types, true ) || ! is_post_type_viewable( $post->post_type ) || '' !== $post->post_password ) {
			return false;
		}
		$fields = Repository::get( 'post', $post->ID );
		$robots = ! empty( $fields['robots_custom'] ) ? (array) $fields['robots'] : (array) Settings::post_type( $post->post_type )['robots'];
		return ! in_array( 'noindex', $robots, true );
	}

	/**
	 * Schedules the URLs of this request for a background submission.
	 *
	 * @return void
	 */
	public function flush_queue() {
		$urls = array_values( array_unique( $this->queue ) );
		if ( ! $urls ) {
			return;
		}
		$this->queue = array();
		// A short delay lets several quick saves of the same post collapse into one call.
		wp_schedule_single_event( time() + 10, self::CRON, array( $urls ) );
	}

	/**
	 * Cron callback.
	 *
	 * @param array $urls URLs.
	 * @return void
	 */
	public static function submit_cron( $urls ) {
		self::submit( (array) $urls, 'auto' );
	}

	/**
	 * Sends URLs to IndexNow.
	 *
	 * @param string[] $urls   URLs on this site.
	 * @param string   $source auto|manual|api.
	 * @return array|WP_Error Log entry.
	 */
	public static function submit( array $urls, $source = 'manual' ) {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$list = array();
		foreach ( $urls as $url ) {
			$url = esc_url_raw( trim( (string) $url ) );
			if ( '' !== $url && wp_parse_url( $url, PHP_URL_HOST ) === $host ) {
				$list[] = $url;
			}
		}
		$list = array_slice( array_values( array_unique( $list ) ), 0, 10000 );
		if ( ! $list ) {
			return new WP_Error( 'pbseo_indexnow_urls', __( 'Add at least one URL of this site.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode(
					array(
						'host'        => $host,
						'key'         => self::key(),
						'keyLocation' => self::key_url(),
						'urlList'     => $list,
					)
				),
			)
		);

		$code  = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$entry = array(
			'time'    => gmdate( 'c' ),
			'source'  => $source,
			'count'   => count( $list ),
			'urls'    => array_slice( $list, 0, 5 ),
			'status'  => $code,
			'ok'      => in_array( $code, array( 200, 202 ), true ),
			'message' => is_wp_error( $response ) ? $response->get_error_message() : self::status_message( $code ),
		);
		$log   = get_option( self::LOG, array() );
		$log   = is_array( $log ) ? $log : array();
		array_unshift( $log, $entry );
		update_option( self::LOG, array_slice( $log, 0, 50 ), false );
		return $entry;
	}

	/**
	 * Explanation of an IndexNow status code.
	 *
	 * @param int $code HTTP status.
	 * @return string
	 */
	private static function status_message( $code ) {
		switch ( $code ) {
			case 200:
				return __( 'Submitted.', 'polar-bear-seo-tool' );
			case 202:
				return __( 'Received; the key is being checked.', 'polar-bear-seo-tool' );
			case 400:
				return __( 'Bad request.', 'polar-bear-seo-tool' );
			case 403:
				return __( 'Key not valid or the key file could not be read.', 'polar-bear-seo-tool' );
			case 422:
				return __( 'URLs do not belong to this host or do not match the key.', 'polar-bear-seo-tool' );
			case 429:
				return __( 'Too many requests; try again later.', 'polar-bear-seo-tool' );
			default:
				return __( 'Unexpected response.', 'polar-bear-seo-tool' );
		}
	}

	/**
	 * Recent submissions.
	 *
	 * @return array[]
	 */
	public static function log() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}
}
