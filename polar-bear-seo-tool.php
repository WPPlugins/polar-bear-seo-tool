<?php
/**
 * Plugin Name:       Polar Bear SEO Tool
 * Description:       Complete SEO toolkit: titles and meta, schema, sitemaps, redirects, content analysis, and a REST + MCP interface for automated publishing.
 * Version:           1.0.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Polar Bear Creative
 * Author URI:        https://polarbearcreative.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       polar-bear-seo-tool
 *
 * @package PolarBear\SeoTool
 */

defined( 'ABSPATH' ) || exit;

define( 'PBSEO_VERSION', '1.0.0' );
define( 'PBSEO_FILE', __FILE__ );
define( 'PBSEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'PBSEO_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'PolarBear\\SeoTool\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file     = PBSEO_DIR . 'includes/' . $relative . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'PolarBear\\SeoTool\\Core\\Installer', 'on_activation' ) );
register_deactivation_hook( __FILE__, array( 'PolarBear\\SeoTool\\Core\\Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'PolarBear\\SeoTool\\Plugin', 'instance' ) );
