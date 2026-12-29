<?php
/**
 * REST: import from other SEO plugins.
 *
 * GET  /pbseo/v1/import           sources with data left behind
 * POST /pbseo/v1/import           start ({source, steps[], overwrite}) and run the first batches
 * POST /pbseo/v1/import/continue  continue ({state}) until done
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\Import\Importer;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * ImportController.
 */
final class ImportController {

	/**
	 * Seconds of work per request.
	 */
	const BUDGET = 8.0;

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$ns = MetaController::NAMESPACE_V1;
		register_rest_route(
			$ns,
			'/import',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'sources' ),
					'permission_callback' => array( self::class, 'can_import' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'start' ),
					'permission_callback' => array( self::class, 'can_import' ),
					'args'                => array(
						'source'    => array(
							'type'     => 'string',
							'enum'     => array_keys( Importer::sources() ),
							'required' => true,
						),
						'steps'     => array(
							'type'    => 'array',
							'items'   => array(
								'type' => 'string',
								'enum' => Importer::STEPS,
							),
							'default' => Importer::STEPS,
						),
						'overwrite' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/import/continue',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'continue_import' ),
				'permission_callback' => array( self::class, 'can_import' ),
				'args'                => array(
					'state' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Importing touches every post, term and setting: administrators only.
	 *
	 * @return bool
	 */
	public static function can_import() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET handler.
	 *
	 * @return array
	 */
	public function sources() {
		return array( 'sources' => Importer::detect() );
	}

	/**
	 * POST handler: starts an import.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public function start( WP_REST_Request $request ) {
		$state = Importer::start( (string) $request['source'], (array) $request['steps'], (bool) $request['overwrite'] );
		return is_wp_error( $state ) ? $state : Importer::run( $state, self::BUDGET );
	}

	/**
	 * POST handler: continues an import.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public function continue_import( WP_REST_Request $request ) {
		return Importer::run( Importer::clean_state( (array) $request['state'] ), self::BUDGET );
	}
}
