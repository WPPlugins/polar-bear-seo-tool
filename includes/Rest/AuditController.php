<?php
/**
 * REST: site audit.
 *
 * GET  /pbseo/v1/audit  last result (null when never run)
 * POST /pbseo/v1/audit  run the checks now
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\Audit\Audit;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * AuditController.
 */
final class AuditController {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			MetaController::NAMESPACE_V1,
			'/audit',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static function () {
						return rest_ensure_response( Audit::last() );
					},
					'permission_callback' => array( self::class, 'can_audit' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => static function () {
						return rest_ensure_response( Audit::run() );
					},
					'permission_callback' => array( self::class, 'can_audit' ),
				),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public static function can_audit() {
		return current_user_can( 'pbseo_site_audit' );
	}
}
