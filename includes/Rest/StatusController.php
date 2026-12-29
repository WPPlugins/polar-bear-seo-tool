<?php
/**
 * REST: plugin status, for automation clients to check what they talk to.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Rest;

use PolarBear\SeoTool\Bridge\Detector;
use PolarBear\SeoTool\Core\Activity;
use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Meta\Fields;
use PolarBear\SeoTool\Meta\Repository;
use PolarBear\SeoTool\Meta\Variables;
use PolarBear\SeoTool\Sitemap\Sitemap;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * StatusController.
 */
final class StatusController {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			MetaController::NAMESPACE_V1,
			'/activity',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => static function () {
					return Activity::recent( 8 );
				},
				'permission_callback' => static function () {
					return current_user_can( 'pbseo_general' );
				},
			)
		);
		register_rest_route(
			MetaController::NAMESPACE_V1,
			'/status',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'status' ),
					'permission_callback' => static function () {
						return current_user_can( 'edit_posts' );
					},
				),
			)
		);
	}

	/**
	 * Status data.
	 *
	 * @return array
	 */
	public static function status() {
		$store = Repository::store();
		return array(
			'version'          => PBSEO_VERSION,
			'bridge_mode'      => Detector::is_bridge_mode(),
			'other_seo_plugin' => Detector::active_plugin(),
			'store'            => $store->id(),
			'post_fields'      => $store->supported_fields( 'post' ),
			'term_fields'      => $store->supported_fields( 'term' ),
			'all_fields'       => array_keys( Fields::schema() ),
			'variables'        => Variables::catalog(),
			'separator'        => Settings::get( 'general.separator' ),
			'modules'          => Settings::get( 'modules' ),
			'sitemap_url'      => Settings::module_active( 'sitemap' ) && ! Detector::is_bridge_mode() ? Sitemap::index_url() : null,
		);
	}
}
