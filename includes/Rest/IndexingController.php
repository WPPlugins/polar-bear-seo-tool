<?php
/**
 * REST: instant indexing (IndexNow).
 *
 * GET  /pbseo/v1/indexnow          key, key URL and recent submissions
 * POST /pbseo/v1/indexnow/submit   send URLs ({urls})
 * POST /pbseo/v1/indexnow/key      create a new key
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Indexing\IndexNow;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * IndexingController.
 */
final class IndexingController {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$ns = MetaController::NAMESPACE_V1;
		register_rest_route(
			$ns,
			'/indexnow',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
		register_rest_route(
			$ns,
			'/indexnow/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'submit' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array(
					'urls' => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
						'required' => true,
						'maxItems' => 10000,
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/indexnow/key',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'new_key' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'pbseo_general' );
	}

	/**
	 * GET handler.
	 *
	 * @return array
	 */
	public function status() {
		$enabled = Settings::module_active( 'instant_indexing' );
		return array(
			'enabled' => $enabled,
			'key'     => $enabled ? IndexNow::key() : (string) Settings::get( 'instant_indexing.key', '' ),
			'keyUrl'  => $enabled ? IndexNow::key_url() : '',
			'log'     => IndexNow::log(),
		);
	}

	/**
	 * POST handler: manual submission.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function submit( WP_REST_Request $request ) {
		if ( ! Settings::module_active( 'instant_indexing' ) ) {
			return new WP_Error( 'pbseo_indexnow_off', __( 'Turn on Instant Indexing first.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}
		return IndexNow::submit( (array) $request['urls'], 'manual' );
	}

	/**
	 * POST handler: new key.
	 *
	 * @return array
	 */
	public function new_key() {
		$key = IndexNow::regenerate_key();
		return array(
			'key'    => $key,
			'keyUrl' => IndexNow::key_url(),
		);
	}
}
