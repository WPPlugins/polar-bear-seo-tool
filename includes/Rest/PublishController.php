<?php
/**
 * REST: create or update a post together with all its SEO data in one call.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\Publish\Publisher;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * PublishController.
 */
final class PublishController {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			MetaController::NAMESPACE_V1,
			'/publish',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'publish' ),
					'permission_callback' => array( $this, 'can_publish' ),
					'args'                => Publisher::args(),
				),
			)
		);
	}

	/**
	 * Automation capability; checks per post, field and term run in the publisher.
	 *
	 * @return bool
	 */
	public function can_publish() {
		return Publisher::allowed();
	}

	/**
	 * Handler.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function publish( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$result = Publisher::publish( $params );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = rest_ensure_response( $result );
		$response->set_status( $result['created'] ? 201 : 200 );
		return $response;
	}
}
