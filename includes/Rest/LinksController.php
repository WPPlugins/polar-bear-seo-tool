<?php
/**
 * REST: link counter.
 *
 * GET  /pbseo/v1/links           status, orphan pages and the posts with most incoming links
 * POST /pbseo/v1/links/index     read the next batch of posts
 * GET  /pbseo/v1/links/(?P<id>)  links of one post
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\Links\Counter;
use PolarBear\SeoTool\Links\Store;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * LinksController.
 */
final class LinksController {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$ns = MetaController::NAMESPACE_V1;
		register_rest_route(
			$ns,
			'/links',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
		register_rest_route(
			$ns,
			'/links/index',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array(
					'reset' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/links/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'post' ),
				'permission_callback' => static function ( WP_REST_Request $request ) {
					return current_user_can( 'edit_post', (int) $request['id'] );
				},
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
	 * Post summary for lists.
	 *
	 * @param int $id Post ID.
	 * @return array
	 */
	private static function summary( $id ) {
		return array(
			'id'    => (int) $id,
			'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
			'url'   => (string) get_permalink( $id ),
			'edit'  => (string) get_edit_post_link( $id, 'raw' ),
			'type'  => (string) get_post_type( $id ),
		);
	}

	/**
	 * GET /links.
	 *
	 * @return array
	 */
	public function status() {
		$orphans = Store::orphans( Counter::post_types(), 100 );
		$counts  = Store::counts( $orphans );
		$items   = array();
		foreach ( $orphans as $id ) {
			if ( ! current_user_can( 'read_post', $id ) ) {
				continue;
			}
			$items[] = self::summary( $id ) + $counts[ $id ];
		}
		return array(
			'remaining' => Counter::remaining(),
			'orphans'   => $items,
		);
	}

	/**
	 * POST /links/index.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public function index( WP_REST_Request $request ) {
		if ( $request['reset'] ) {
			delete_post_meta_by_key( Store::INDEXED_META );
		}
		$start = microtime( true );
		$done  = 0;
		do {
			$batch = Counter::index_batch( 25 );
			$done += $batch['done'];
		} while ( $batch['done'] && $batch['remaining'] && microtime( true ) - $start < 5 );
		return array(
			'done'      => $done,
			'remaining' => $batch['remaining'],
		);
	}

	/**
	 * GET /links/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function post( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! get_post( $id ) ) {
			return new WP_Error( 'pbseo_not_found', __( 'Post not found.', 'polar-bear-seo-tool' ), array( 'status' => 404 ) );
		}
		$details = Store::details( $id );
		return array(
			'counts'   => Store::counts( array( $id ) )[ $id ],
			'outgoing' => $details['outgoing'],
			'incoming' => array_map( array( self::class, 'summary' ), $details['incoming'] ),
		);
	}
}
