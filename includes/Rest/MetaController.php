<?php
/**
 * REST: read and update SEO fields of posts, terms and users.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\Meta\Access;
use PolarBear\SeoTool\Meta\Context;
use PolarBear\SeoTool\Meta\Fields;
use PolarBear\SeoTool\Meta\Repository;
use PolarBear\SeoTool\Meta\Resolver;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * MetaController.
 */
final class MetaController {

	const NAMESPACE_V1 = 'pbseo/v1';

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		foreach ( array( 'post', 'term', 'user' ) as $object_type ) {
			register_rest_route(
				self::NAMESPACE_V1,
				'/meta/' . $object_type . '/(?P<id>\d+)',
				array(
					array(
						'methods'             => WP_REST_Server::READABLE,
						'callback'            => array( $this, 'get_item' ),
						'permission_callback' => array( $this, 'can_edit' ),
						'args'                => array( 'id' => self::id_arg() ),
					),
					array(
						'methods'             => WP_REST_Server::EDITABLE,
						'callback'            => array( $this, 'update_item' ),
						'permission_callback' => array( $this, 'can_edit' ),
						'args'                => array_merge( array( 'id' => self::id_arg() ), self::field_args() ),
					),
					'schema' => array( $this, 'item_schema' ),
				)
			);
		}
	}

	/**
	 * Route args for every SEO field (all optional).
	 *
	 * @return array
	 */
	public static function field_args() {
		$args = array();
		foreach ( Fields::schema() as $field => $schema ) {
			unset( $schema['format'] );
			if ( in_array( $field, array( 'max_snippet', 'max_video_preview' ), true ) ) {
				$schema['type'] = array( 'integer', 'null' );
			}
			$args[ $field ] = $schema;
		}
		return $args;
	}

	/**
	 * JSON schema of a response item.
	 *
	 * @return array
	 */
	public function item_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'pbseo-meta',
			'type'       => 'object',
			'properties' => array(
				'fields'   => array(
					'type'       => 'object',
					'properties' => Fields::schema(),
				),
				'resolved' => array(
					'type'        => 'object',
					'description' => 'Final values after templates and variables (what the page outputs).',
				),
				'store'    => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * Permission check.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function can_edit( WP_REST_Request $request ) {
		$type = self::object_type( $request );
		$id   = (int) $request['id'];
		if ( ! self::object_exists( $type, $id ) ) {
			return new WP_Error( 'pbseo_not_found', __( 'Item not found.', 'polar-bear-seo-tool' ), array( 'status' => 404 ) );
		}
		if ( ! Access::can_edit_object( $type, $id ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You cannot edit this item.', 'polar-bear-seo-tool' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return true;
	}

	/**
	 * GET handler.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_item( WP_REST_Request $request ) {
		return rest_ensure_response( self::payload( self::object_type( $request ), (int) $request['id'] ) );
	}

	/**
	 * POST/PUT/PATCH handler: only fields present in the body are changed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$type   = self::object_type( $request );
		$id     = (int) $request['id'];
		$body   = self::fields_from_request( $request );
		$result = Repository::update( $type, $id, $body );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$payload            = self::payload( $type, $id );
		$payload['updated'] = $result['updated'];
		$payload['skipped'] = $result['skipped'];
		return rest_ensure_response( $payload );
	}

	/**
	 * SEO fields present in a request body (JSON or form).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public static function fields_from_request( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_body_params();
		}
		$fields = array();
		foreach ( array_keys( Fields::schema() ) as $field ) {
			if ( array_key_exists( $field, $params ) ) {
				$fields[ $field ] = $params[ $field ];
			}
		}
		return $fields;
	}

	/**
	 * Stored + resolved values of an object.
	 *
	 * @param string $type post|term|user.
	 * @param int    $id   Object ID.
	 * @return array
	 */
	public static function payload( $type, $id ) {
		$payload = array(
			'object_type' => $type,
			'id'          => $id,
			'store'       => Repository::store()->id(),
			'fields'      => Repository::get( $type, $id ),
		);
		$context = null;
		if ( 'post' === $type ) {
			$post    = get_post( $id );
			$context = $post ? Context::for_post( $post ) : null;
		} elseif ( 'term' === $type ) {
			$term    = get_term( $id );
			$context = $term instanceof \WP_Term ? Context::for_term( $term ) : null;
		}
		if ( $context ) {
			$resolver            = new Resolver( $context );
			$payload['resolved'] = array(
				'title'       => $resolver->title(),
				'description' => $resolver->description(),
				'canonical'   => $resolver->canonical(),
				'robots'      => $resolver->robots(),
				'social'      => $resolver->social(),
			);
		}
		return $payload;
	}

	/**
	 * Object type from the matched route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private static function object_type( WP_REST_Request $request ) {
		if ( preg_match( '#/meta/(post|term|user)/#', $request->get_route(), $m ) ) {
			return $m[1];
		}
		return 'post';
	}

	/**
	 * Whether the object exists.
	 *
	 * @param string $type post|term|user.
	 * @param int    $id   ID.
	 * @return bool
	 */
	private static function object_exists( $type, $id ) {
		switch ( $type ) {
			case 'term':
				return get_term( $id ) instanceof \WP_Term;
			case 'user':
				return (bool) get_userdata( $id );
			default:
				return (bool) get_post( $id );
		}
	}

	/**
	 * Arg definition of the numeric id.
	 *
	 * @return array
	 */
	private static function id_arg() {
		return array(
			'type'     => 'integer',
			'minimum'  => 1,
			'required' => true,
		);
	}
}
