<?php
/**
 * Main plugin class: wires every component together.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool;

use PolarBear\SeoTool\Abilities\Registry as Abilities;
use PolarBear\SeoTool\Admin\Admin;
use PolarBear\SeoTool\Admin\Classic;
use PolarBear\SeoTool\Blocks\Blocks;
use PolarBear\SeoTool\Schema\LegacyBlocks;
use PolarBear\SeoTool\Bridge\Detector;
use PolarBear\SeoTool\Core\Installer;
use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Frontend\Head;
use PolarBear\SeoTool\Meta\Fields;
use PolarBear\SeoTool\Monitor\Monitor;
use PolarBear\SeoTool\Rest\MetaController;
use PolarBear\SeoTool\Indexing\IndexNow;
use PolarBear\SeoTool\Rest\ImportController;
use PolarBear\SeoTool\Rest\IndexingController;
use PolarBear\SeoTool\Rest\LinksController;
use PolarBear\SeoTool\Rest\RenderController;
use PolarBear\SeoTool\Rest\SearchConsoleController;
use PolarBear\SeoTool\SearchConsole\Client as SearchConsole;
use PolarBear\SeoTool\Rest\RolesController;
use PolarBear\SeoTool\Rest\AuditController;
use PolarBear\SeoTool\Links\Counter;
use PolarBear\SeoTool\Images\ImageSeo;
use PolarBear\SeoTool\Local\LocalSeo;
use PolarBear\SeoTool\WooCommerce\WooCommerce;
use PolarBear\SeoTool\Tools\RobotsTxt;
use PolarBear\SeoTool\Rest\MonitorController;
use PolarBear\SeoTool\Redirects\Redirector;
use PolarBear\SeoTool\Rest\PublishController;
use PolarBear\SeoTool\Rest\RedirectsController;
use PolarBear\SeoTool\Rest\SettingsController;
use PolarBear\SeoTool\Rest\StatusController;
use PolarBear\SeoTool\Schema\Graph;
use PolarBear\SeoTool\Sitemap\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
final class Plugin {

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the plugin instance, creating it on first call.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Hooks every component.
	 *
	 * @return void
	 */
	private function boot() {
		Installer::maybe_upgrade();

		add_action( 'init', array( Fields::class, 'register' ) );

		add_action( 'rest_api_init', array( new MetaController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new PublishController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new StatusController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new SettingsController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new RedirectsController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new MonitorController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new ImportController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new IndexingController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new LinksController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new RenderController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new SearchConsoleController(), 'register_routes' ) );
		add_action( 'admin_post_pbseo_gsc_callback', array( SearchConsole::class, 'callback' ) );
		add_action( 'rest_api_init', array( new RolesController(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new AuditController(), 'register_routes' ) );

		// Rewrite rules are rebuilt once after the sitemap module or bridge mode changes.
		add_action( 'update_option_' . Settings::OPTION, array( Sitemap::class, 'on_settings_change' ), 10, 2 );
		add_action( 'init', array( Sitemap::class, 'maybe_flush' ), 99 );

		// Another SEO plugin keeps its own sitemap in bridge mode.
		if ( Settings::module_active( 'sitemap' ) && ! Detector::is_bridge_mode() ) {
			( new Sitemap() )->hook();
		}
		if ( Settings::module_active( 'redirections' ) ) {
			( new Redirector() )->hook();
		}
		if ( ! Detector::is_bridge_mode() ) {
			( new RobotsTxt() )->hook();
		}
		if ( Settings::module_active( 'woocommerce' ) && WooCommerce::active() ) {
			( new WooCommerce() )->hook( ! Detector::is_bridge_mode() );
		}
		if ( Settings::module_active( 'local_seo' ) ) {
			( new LocalSeo() )->hook();
		}
		if ( Settings::module_active( 'link_counter' ) ) {
			( new Counter() )->hook();
		}
		if ( Settings::module_active( 'instant_indexing' ) ) {
			( new IndexNow() )->hook();
		}
		if ( Settings::module_active( 'monitor_404' ) ) {
			( new Monitor() )->hook();
		}
		// A new redirect covers its URL, so the 404 log entry is no longer needed (also when the monitor is paused).
		add_action( 'pbseo_redirect_created', array( Monitor::class, 'forget_redirected' ) );

		Abilities::hook();
		( new Blocks() )->hook();
		LegacyBlocks::hook();

		if ( is_admin() ) {
			( new Admin() )->hook();
			( new Classic() )->hook();
		}

		// Front-end output only when we are the active SEO plugin, never in bridge mode.
		if ( ! is_admin() && ! Detector::is_bridge_mode() ) {
			( new Head() )->hook();
			( new Graph() )->hook();
			if ( Settings::module_active( 'image_seo' ) ) {
				( new ImageSeo() )->hook();
			}
		}

		/**
		 * Fires when the plugin has loaded; add-ons hook in here.
		 *
		 * @param string $version Plugin version.
		 */
		do_action( 'pbseo_loaded', PBSEO_VERSION );
	}
}
