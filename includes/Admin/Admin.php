<?php
/**
 * Admin menu, settings screen and block editor assets.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Admin;

use PolarBear\SeoTool\Analysis\Builders;
use PolarBear\SeoTool\Local\LocalSeo;
use PolarBear\SeoTool\WooCommerce\WooCommerce;
use PolarBear\SeoTool\Tools\RobotsTxt;
use PolarBear\SeoTool\Rest\SettingsController;
use PolarBear\SeoTool\Bridge\Detector;
use PolarBear\SeoTool\Core\Brand;
use PolarBear\SeoTool\Core\Capabilities;
use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Meta\Access;
use PolarBear\SeoTool\Meta\Variables;
use PolarBear\SeoTool\Redirects\Repository as Redirects;
use PolarBear\SeoTool\Sitemap\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
final class Admin {

	const PAGE = 'polar-bear-seo-tool';

	/**
	 * Hook suffix of the settings screen.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hook() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'settings_assets' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'editor_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PBSEO_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_init', array( $this, 'activation_redirect' ) );
	}

	/**
	 * Opens the setup wizard once after the first activation.
	 *
	 * @return void
	 */
	public function activation_redirect() {
		if ( ! get_transient( 'pbseo_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'pbseo_activation_redirect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads whether several plugins were activated at once.
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=polar-bear-seo-tool#/setup' ) );
		exit;
	}

	/**
	 * Adds the top-level menu.
	 *
	 * @return void
	 */
	public function menu() {
		$this->hook_suffix = (string) add_menu_page(
			esc_html( Brand::get()['name'] ),
			esc_html( Brand::get()['menu'] ),
			self::settings_capability(),
			self::PAGE,
			array( $this, 'render' ),
			'data:image/svg+xml;base64,' . base64_encode( self::menu_icon() ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Data URI for the menu icon.
		);
	}

	/**
	 * Lowest capability that opens the settings screen.
	 *
	 * @return string
	 */
	private static function settings_capability() {
		return current_user_can( 'pbseo_titles' ) && ! current_user_can( 'pbseo_general' ) ? 'pbseo_titles' : 'pbseo_general';
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( array $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ),
				esc_html__( 'Settings', 'polar-bear-seo-tool' )
			)
		);
		return $links;
	}

	/**
	 * Settings screen root; the React app mounts here.
	 *
	 * @return void
	 */
	public function render() {
		echo '<div class="wrap pbseo-wrap"><h1 class="screen-reader-text">' . esc_html__( 'Polar Bear SEO Tool', 'polar-bear-seo-tool' ) . '</h1><div id="pbseo-admin-root"></div></div>';
	}

	/**
	 * Enqueues the settings app on our screen only.
	 *
	 * @param string $hook_suffix Current screen hook.
	 * @return void
	 */
	public function settings_assets( $hook_suffix ) {
		if ( $hook_suffix !== $this->hook_suffix ) {
			return;
		}
		if ( ! self::register_build( 'admin' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'pbseo-admin' );
		wp_enqueue_style( 'pbseo-admin' );
		wp_add_inline_script( 'pbseo-admin', 'window.pbseoAdmin = ' . wp_json_encode( self::admin_data(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * Enqueues the editor sidebar when this plugin owns the SEO fields.
	 *
	 * @return void
	 */
	public function editor_assets() {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base || Detector::is_bridge_mode() || ! current_user_can( 'pbseo_onpage_general' ) ) {
			return;
		}
		$post_type = (string) $screen->post_type;
		$settings  = Settings::post_type( $post_type );
		if ( empty( $settings['show_metabox'] ) || ! is_post_type_viewable( $post_type ) ) {
			return;
		}
		if ( ! self::register_build( 'editor' ) ) {
			return;
		}
		wp_enqueue_script( 'pbseo-editor' );
		wp_enqueue_style( 'pbseo-editor' );
		wp_add_inline_script( 'pbseo-editor', 'window.pbseoEditor = ' . wp_json_encode( self::editor_data( $post_type, $settings ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * Registers a script + style pair from build/.
	 *
	 * @param string $name Entry name.
	 * @return bool
	 */
	public static function register_build( $name ) {
		$asset_file = PBSEO_DIR . 'build/' . $name . '.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return false;
		}
		$asset = require $asset_file;
		wp_register_script( 'pbseo-' . $name, PBSEO_URL . 'build/' . $name . '.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'pbseo-' . $name, 'polar-bear-seo-tool' );
		wp_register_style( 'pbseo-' . $name, PBSEO_URL . 'build/style-' . $name . '.css', array( 'wp-components' ), $asset['version'] );
		wp_style_add_data( 'pbseo-' . $name, 'rtl', 'replace' );
		return true;
	}

	/**
	 * Data for the settings app.
	 *
	 * @return array
	 */
	private static function admin_data() {
		$post_types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			$post_types[] = array(
				'name'       => $type->name,
				'label'      => $type->labels->name,
				'hasArchive' => (bool) $type->has_archive,
				'defaults'   => Settings::post_type_defaults( $type->name ),
				'saved'      => Settings::post_type( $type->name ),
			);
		}
		$taxonomies = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$taxonomies[] = array(
				'name'     => $tax->name,
				'label'    => $tax->labels->name,
				'defaults' => Settings::taxonomy_defaults( $tax->name ),
				'saved'    => Settings::taxonomy( $tax->name ),
			);
		}
		$caps = array();
		foreach ( Capabilities::KEYS as $cap ) {
			$caps[ $cap ] = current_user_can( $cap );
		}
		/**
		 * Filters the data passed to the settings app; add-ons add their own keys.
		 *
		 * @param array $data Data.
		 */
		return (array) apply_filters(
			'pbseo_admin_data',
			array(
				'brand'         => Brand::get(),
				'version'       => PBSEO_VERSION,
				'siteName'      => wp_strip_all_tags( get_bloginfo( 'name' ), true ),
				'siteDesc'      => wp_strip_all_tags( get_bloginfo( 'description' ), true ),
				'homeUrl'       => home_url( '/' ),
				'adminUrl'      => admin_url(),
				'restUrl'       => rest_url(),
				'postTypes'     => $post_types,
				'taxonomies'    => $taxonomies,
				'businessTypes' => LocalSeo::business_types(),
				'wooActive'     => WooCommerce::active(),
				'sectionCaps'   => SettingsController::SECTION_CAPS,
				'robots'        => array(
					'url'      => home_url( '/robots.txt' ),
					'file'     => RobotsTxt::has_file(),
					'public'   => (bool) get_option( 'blog_public' ),
					'defaults' => RobotsTxt::default_rules(),
				),
				'variables'     => Variables::catalog(),
				'caps'          => $caps,
				'bridge'        => array(
					'active' => Detector::is_bridge_mode(),
					'plugin' => Detector::active_plugin(),
					'label'  => self::other_plugin_label(),
				),
				'abilities'     => function_exists( 'wp_register_ability' ),
				'mcpAdapter'    => class_exists( 'WP\\MCP\\Core\\McpAdapter' ) || defined( 'WP_MCP_VERSION' ),
				'appPassword'   => admin_url( 'profile.php#application-passwords-section' ),
				'sitemap'       => array(
					'url'        => Sitemap::index_url(),
					'robots'     => home_url( '/robots.txt' ),
					'permalinks' => (bool) get_option( 'permalink_structure' ),
					'public'     => (bool) get_option( 'blog_public' ),
					'permalink'  => admin_url( 'options-permalink.php' ),
				),
				'redirects'     => array(
					'types'       => Redirects::TYPES,
					'comparisons' => Redirects::COMPARISONS,
				),
			)
		);
	}

	/**
	 * Data for the editor sidebar.
	 *
	 * @param string $post_type Post type.
	 * @param array  $settings  Post type settings.
	 * @return array
	 */
	public static function editor_data( $post_type, array $settings ) {
		$type_obj = get_post_type_object( $post_type );
		$tabs     = array();
		foreach ( array( 'general', 'advanced', 'snippet', 'social' ) as $tab ) {
			$tabs[ $tab ] = current_user_can( 'pbseo_onpage_' . $tab );
		}
		return array(
			'objectType'      => 'post',
			'postType'        => $post_type,
			'singular'        => $type_obj ? $type_obj->labels->singular_name : $post_type,
			'plural'          => $type_obj ? $type_obj->labels->name : $post_type,
			'titleTemplate'   => (string) $settings['title'],
			'descTemplate'    => (string) $settings['description'],
			'defaultRobots'   => array_values( (array) $settings['robots'] ),
			'schemaType'      => (string) $settings['schema'],
			'separator'       => (string) Settings::get( 'general.separator', '-' ),
			'siteName'        => wp_strip_all_tags( get_bloginfo( 'name' ), true ),
			'siteDesc'        => wp_strip_all_tags( get_bloginfo( 'description' ), true ),
			'homeUrl'         => home_url( '/' ),
			'locale'          => get_locale(),
			'isRtl'           => is_rtl(),
			'hasCategories'   => is_object_in_taxonomy( $post_type, 'category' ),
			'twitterCard'     => (string) Settings::get( 'general.twitter_card' ),
			'defaultImage'    => (int) Settings::get( 'general.default_image', 0 ),
			'maxImagePreview' => (string) Settings::get( 'titles.max_image_preview' ),
			'tabs'            => $tabs,
			'builder'         => get_the_ID() ? Builders::detect( (int) get_the_ID() ) : '',
			'fieldCaps'       => array(
				'robots' => Access::capability_for( 'robots' ),
			),
		);
	}

	/**
	 * Label of the detected other SEO plugin.
	 *
	 * @return string
	 */
	private static function other_plugin_label() {
		$id    = Detector::active_plugin();
		$known = Detector::known();
		return '' !== $id ? $known[ $id ]['label'] : '';
	}

	/**
	 * Menu icon: a simple bear-paw-like mark in the admin menu color.
	 *
	 * @return string
	 */
	private static function menu_icon() {
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M10 9c2.8 0 5 2.2 5 4.6 0 2-1.6 3.4-3.4 3.4-.7 0-1.1-.3-1.6-.3s-.9.3-1.6.3C6.6 17 5 15.6 5 13.6 5 11.2 7.2 9 10 9zM4 5.5a1.8 2.2 0 1 1 0 4.4 1.8 2.2 0 0 1 0-4.4zm12 0a1.8 2.2 0 1 1 0 4.4 1.8 2.2 0 0 1 0-4.4zM7.5 2a1.9 2.3 0 1 1 0 4.6 1.9 2.3 0 0 1 0-4.6zm5 0a1.9 2.3 0 1 1 0 4.6 1.9 2.3 0 0 1 0-4.6z"/></svg>';
	}
}
