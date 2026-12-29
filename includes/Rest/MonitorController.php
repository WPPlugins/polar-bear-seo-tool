<?php
/**
 * REST: 404 log.
 *
 * GET    /pbseo/v1/404          list (search, page, per_page, orderby, order)
 * DELETE /pbseo/v1/404/{id}     delete one entry
 * POST   /pbseo/v1/404/bulk     delete several entries ({ids})
 * POST   /pbseo/v1/404/clear    empty the log
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\Monitor\Log;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * MonitorController.
 */
final class MonitorController {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$ns = MetaController::NAMESPACE_V1;

		register_rest_route(
			$ns,
			'/404',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_items' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => self::list_args(),
			)
		);
		register_rest_route(
			$ns,
			'/404/bulk',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'bulk_delete' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array(
					'ids' => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'integer' ),
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/404/clear',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'clear' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
		register_rest_route(
			$ns,
			'/404/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_item' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
	}

	/**
	 * Arguments of the list endpoint.
	 *
	 * @return array
	 */
	public static function list_args() {
		return array(
			'search'   => array( 'type' => 'string' ),
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 200,
				'default' => 20,
			),
			'orderby'  => array(
				'type'    => 'string',
				'enum'    => array( 'hits', 'last_accessed', 'created' ),
				'default' => 'last_accessed',
			),
			'order'    => array(
				'type'    => 'string',
				'enum'    => array( 'asc', 'desc' ),
				'default' => 'desc',
			),
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'pbseo_404' );
	}

	/**
	 * GET list.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_items( WP_REST_Request $request ) {
		$result   = Log::query( $request->get_params() );
		$response = rest_ensure_response( $result );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['pages'] );
		return $response;
	}

	/**
	 * DELETE one.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! Log::find( $id ) ) {
			return new \WP_Error( 'pbseo_not_found', __( 'Log entry not found.', 'polar-bear-seo-tool' ), array( 'status' => 404 ) );
		}
		Log::delete( array( $id ) );
		return rest_ensure_response(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}

	/**
	 * POST bulk delete.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function bulk_delete( WP_REST_Request $request ) {
		return rest_ensure_response( array( 'deleted' => Log::delete( (array) $request['ids'] ) ) );
	}

	/**
	 * POST clear.
	 *
	 * @return \WP_REST_Response
	 */
	public function clear() {
		return rest_ensure_response( array( 'deleted' => Log::clear() ) );
	}
}
