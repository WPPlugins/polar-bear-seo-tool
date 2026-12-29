<?php
/**
 * REST: read and save plugin settings (used by the settings screen).
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Core\SettingsSanitizer;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * SettingsController.
 */
final class SettingsController {

	/**
	 * Capability needed to change each settings section.
	 */
	const SECTION_CAPS = array(
		'modules'          => 'pbseo_general',
		'general'          => 'pbseo_general',
		'titles'           => 'pbseo_titles',
		'schema'           => 'pbseo_titles',
		'sitemap'          => 'pbseo_sitemap',
		'redirections'     => 'pbseo_redirections',
		'instant_indexing' => 'pbseo_general',
		'image_seo'        => 'pbseo_general',
		'local_seo'        => 'pbseo_titles',
		'woocommerce'      => 'pbseo_titles',
		'monitor_404'      => 'pbseo_404',
	);

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			MetaController::NAMESPACE_V1,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'can_read' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'can_read' ),
				),
			)
		);
	}

	/**
	 * Any settings capability allows reading.
	 *
	 * @return bool
	 */
	public function can_read() {
		foreach ( array_unique( self::SECTION_CAPS ) as $cap ) {
			if ( current_user_can( $cap ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * GET handler.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings() {
		return rest_ensure_response( Settings::all() );
	}

	/**
	 * POST handler: deep-merges the sanitized sections the user may change.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_settings( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			return new WP_Error( 'pbseo_invalid', __( 'Send the settings as JSON.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}
		foreach ( array_keys( $params ) as $section ) {
			if ( isset( self::SECTION_CAPS[ $section ] ) && ! current_user_can( self::SECTION_CAPS[ $section ] ) ) {
				return new WP_Error(
					'rest_forbidden',
					/* translators: %s: settings section name. */
					sprintf( __( 'You cannot change the "%s" settings.', 'polar-bear-seo-tool' ), $section ),
					array( 'status' => 403 )
				);
			}
		}
		$clean = SettingsSanitizer::sanitize( $params );

		// Per post type / taxonomy maps replace whole entries, so removed robots flags stay removed.
		$stored = get_option( Settings::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( array( 'post_types', 'taxonomies' ) as $map ) {
			if ( isset( $clean['titles'][ $map ] ) ) {
				foreach ( $clean['titles'][ $map ] as $name => $entry ) {
					$stored['titles'][ $map ][ $name ] = $entry;
				}
				unset( $clean['titles'][ $map ] );
			}
		}
		update_option( Settings::OPTION, $stored );
		Settings::update( $clean );

		return rest_ensure_response( Settings::all() );
	}
}
