<?php
/**
 * REST: manage redirects.
 *
 * GET    /pbseo/v1/redirects            list (search, status, page, per_page, orderby, order)
 * POST   /pbseo/v1/redirects            create
 * GET    /pbseo/v1/redirects/{id}       read
 * POST   /pbseo/v1/redirects/{id}       update (PUT/PATCH too)
 * DELETE /pbseo/v1/redirects/{id}       delete
 * POST   /pbseo/v1/redirects/bulk       activate | deactivate | delete
 * GET    /pbseo/v1/redirects/test?url=  which redirect a URL would hit
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\Redirects\Matcher;
use PolarBear\SeoTool\Redirects\Repository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * RedirectsController.
 */
final class RedirectsController {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$ns = MetaController::NAMESPACE_V1;

		register_rest_route(
			$ns,
			'/redirects',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => array( self::class, 'can_manage' ),
					'args'                => array(
						'search'   => array( 'type' => 'string' ),
						'status'   => array(
							'type' => 'string',
							'enum' => array_merge( array( '' ), Repository::STATUSES ),
						),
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
							'enum'    => array( 'id', 'hits', 'last_accessed', 'header_code' ),
							'default' => 'id',
						),
						'order'    => array(
							'type'    => 'string',
							'enum'    => array( 'asc', 'desc' ),
							'default' => 'desc',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( self::class, 'can_manage' ),
					'args'                => self::item_args(),
				),
			)
		);

		register_rest_route(
			$ns,
			'/redirects/bulk',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'bulk' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array(
					'ids'    => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'integer' ),
						'required' => true,
					),
					'action' => array(
						'type'     => 'string',
						'enum'     => array( 'activate', 'deactivate', 'delete' ),
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$ns,
			'/redirects/test',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'test' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array(
					'url' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$ns,
			'/redirects/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( self::class, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( self::class, 'can_manage' ),
					'args'                => self::item_args( false ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( self::class, 'can_manage' ),
				),
			)
		);
	}

	/**
	 * Arguments of a redirect.
	 *
	 * @param bool $creating Whether sources are required.
	 * @return array
	 */
	public static function item_args( $creating = true ) {
		return array(
			'sources'     => array(
				'type'        => 'array',
				'description' => 'Source URLs. Each is a path or full URL of this site, with a comparison: exact, contains, start, end or regex.',
				'items'       => array(
					'type'       => 'object',
					'properties' => array(
						'pattern'    => array( 'type' => 'string' ),
						'comparison' => array(
							'type' => 'string',
							'enum' => Repository::COMPARISONS,
						),
					),
				),
				'required'    => $creating,
			),
			'url_to'      => array(
				'type'        => 'string',
				'description' => 'Destination URL or path. Not used for 410 and 451. Regex redirects may use $1..$9.',
			),
			'header_code' => array(
				'type'        => 'integer',
				'enum'        => Repository::TYPES,
				'description' => '301 permanent, 302 temporary, 307 temporary (keeps method), 410 gone, 451 unavailable for legal reasons.',
			),
			'status'      => array(
				'type' => 'string',
				'enum' => Repository::STATUSES,
			),
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'pbseo_redirections' );
	}

	/**
	 * GET list.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_items( WP_REST_Request $request ) {
		$result   = Repository::query( $request->get_params() );
		$response = rest_ensure_response( $result );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['pages'] );
		return $response;
	}

	/**
	 * POST create.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ) {
		$result = Repository::create( $this->body( $request ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = rest_ensure_response( $result );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * GET one.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		$item = Repository::find( (int) $request['id'] );
		if ( ! $item ) {
			return new WP_Error( 'pbseo_not_found', __( 'Redirect not found.', 'polar-bear-seo-tool' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $item );
	}

	/**
	 * Update.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$result = Repository::update( (int) $request['id'], $this->body( $request ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * Delete.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! Repository::find( $id ) ) {
			return new WP_Error( 'pbseo_not_found', __( 'Redirect not found.', 'polar-bear-seo-tool' ), array( 'status' => 404 ) );
		}
		Repository::delete( array( $id ) );
		return rest_ensure_response(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}

	/**
	 * Bulk action.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function bulk( WP_REST_Request $request ) {
		$ids    = array_map( 'intval', (array) $request['ids'] );
		$action = (string) $request['action'];
		if ( 'delete' === $action ) {
			$count = Repository::delete( $ids );
		} else {
			$count = Repository::set_status( $ids, 'activate' === $action ? 'active' : 'inactive' );
		}
		return rest_ensure_response( array( 'changed' => $count ) );
	}

	/**
	 * Tests which redirect a URL would hit.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function test( WP_REST_Request $request ) {
		$relative = Matcher::relative( (string) $request['url'] );
		$found    = Matcher::match( $relative, Repository::active() );
		return rest_ensure_response(
			array(
				'request'  => $relative,
				'matched'  => (bool) $found,
				'redirect' => $found ? Repository::find( $found['redirect']['id'] ) : null,
				'target'   => $found && $found['url'] ? Matcher::absolute( $found['url'] ) : null,
			)
		);
	}

	/**
	 * Redirect fields from the request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private function body( WP_REST_Request $request ) {
		$out = array();
		foreach ( array( 'sources', 'url_to', 'header_code', 'status' ) as $key ) {
			if ( null !== $request->get_param( $key ) ) {
				$out[ $key ] = $request->get_param( $key );
			}
		}
		return $out;
	}
}
