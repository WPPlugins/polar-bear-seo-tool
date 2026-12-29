<?php
/**
 * REST: rendered content of a post built with a page builder.
 *
 * GET /pbseo/v1/render/(?P<id>)  { builder, content }
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\Analysis\Builders;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * RenderController.
 */
final class RenderController {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			MetaController::NAMESPACE_V1,
			'/render/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'render' ),
				'permission_callback' => static function ( WP_REST_Request $request ) {
					return current_user_can( 'edit_post', (int) $request['id'] );
				},
			)
		);
	}

	/**
	 * Rendered content.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function render( WP_REST_Request $request ) {
		$post = get_post( (int) $request['id'] );
		if ( ! $post ) {
			return new WP_Error( 'pbseo_not_found', __( 'Post not found.', 'polar-bear-seo-tool' ), array( 'status' => 404 ) );
		}
		return array(
			'builder' => Builders::detect( $post->ID ),
			'content' => Builders::content( $post ),
		);
	}
}
