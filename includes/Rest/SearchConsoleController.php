<?php
/**
 * REST: Google Search Console.
 *
 * GET  /pbseo/v1/gsc              status (+ properties when connected)
 * POST /pbseo/v1/gsc/credentials  { client_id, client_secret }
 * POST /pbseo/v1/gsc/auth-url     Google sign-in URL
 * POST /pbseo/v1/gsc/property     { property }
 * POST /pbseo/v1/gsc/disconnect
 * GET  /pbseo/v1/gsc/report       ?days=7|28|90&page=URL&refresh=1
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\SearchConsole\Client;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * SearchConsoleController.
 */
final class SearchConsoleController {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$ns   = MetaController::NAMESPACE_V1;
		$perm = static function () {
			return current_user_can( 'pbseo_analytics' );
		};
		register_rest_route(
			$ns,
			'/gsc',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			$ns,
			'/gsc/credentials',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => static function ( WP_REST_Request $request ) {
					$result = Client::set_credentials( (string) $request['client_id'], (string) $request['client_secret'] );
					return is_wp_error( $result ) ? $result : Client::status();
				},
				'permission_callback' => $perm,
				'args'                => array(
					'client_id'     => array(
						'type'     => 'string',
						'required' => true,
					),
					'client_secret' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/gsc/auth-url',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => static function () {
					$url = Client::auth_url();
					return is_wp_error( $url ) ? $url : array( 'url' => $url );
				},
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			$ns,
			'/gsc/property',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => function ( WP_REST_Request $request ) {
					$result = Client::set_property( (string) $request['property'] );
					return is_wp_error( $result ) ? $result : $this->status();
				},
				'permission_callback' => $perm,
				'args'                => array(
					'property' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/gsc/disconnect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => static function () {
					Client::disconnect();
					return Client::status();
				},
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			$ns,
			'/gsc/report',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => static function ( WP_REST_Request $request ) {
					if ( $request['refresh'] ) {
						Client::flush();
					}
					return Client::report( (int) $request['days'], esc_url_raw( (string) $request['page'] ) );
				},
				'permission_callback' => $perm,
				'args'                => array(
					'days'    => array(
						'type'    => 'integer',
						'default' => 28,
						'enum'    => array( 7, 28, 90 ),
					),
					'page'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'refresh' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * Status, with the account's properties when connected.
	 *
	 * @return array
	 */
	public function status() {
		$status = Client::status();
		if ( $status['connected'] ) {
			$sites = Client::sites();
			if ( is_wp_error( $sites ) ) {
				$status['error'] = $sites->get_error_message();
				$sites           = array();
			}
			$status['sites'] = $sites;
		}
		return $status;
	}
}
