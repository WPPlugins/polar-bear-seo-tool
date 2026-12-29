<?php
/**
 * REST: role manager.
 *
 * GET  /pbseo/v1/roles  roles with their plugin capabilities
 * POST /pbseo/v1/roles  {roles: {role: {capability: bool}}}
 *
 * Administrators always keep every capability, so nobody can lock
 * themselves out of the settings.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\Core\Capabilities;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * RolesController.
 */
final class RolesController {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			MetaController::NAMESPACE_V1,
			'/roles',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_roles' ),
					'permission_callback' => array( self::class, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_roles' ),
					'permission_callback' => array( self::class, 'can_manage' ),
					'args'                => array(
						'roles' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'pbseo_role_manager' ) && current_user_can( 'promote_users' );
	}

	/**
	 * GET handler.
	 *
	 * @return array
	 */
	public function get_roles() {
		$roles = array();
		foreach ( wp_roles()->role_objects as $name => $role ) {
			$caps = array();
			foreach ( Capabilities::KEYS as $cap ) {
				$caps[ $cap ] = $role->has_cap( $cap );
			}
			$roles[] = array(
				'name'   => $name,
				'label'  => translate_user_role( wp_roles()->role_names[ $name ] ),
				'locked' => 'administrator' === $name,
				'caps'   => $caps,
			);
		}
		$labels = array();
		foreach ( Capabilities::all() as $cap => $label ) {
			$labels[] = array(
				'cap'   => $cap,
				'label' => $label,
			);
		}
		return array(
			'roles'        => $roles,
			'capabilities' => $labels,
		);
	}

	/**
	 * POST handler.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function update_roles( WP_REST_Request $request ) {
		$input = (array) $request['roles'];
		foreach ( $input as $name => $caps ) {
			$name = sanitize_key( (string) $name );
			$role = get_role( $name );
			if ( ! $role ) {
				return new WP_Error( 'pbseo_role', __( 'Unknown role.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
			}
			if ( 'administrator' === $name || ! is_array( $caps ) ) {
				continue;
			}
			foreach ( $caps as $cap => $grant ) {
				if ( ! in_array( $cap, Capabilities::KEYS, true ) ) {
					continue;
				}
				if ( rest_sanitize_boolean( $grant ) ) {
					$role->add_cap( $cap );
				} else {
					$role->remove_cap( $cap );
				}
			}
		}
		return $this->get_roles();
	}
}
