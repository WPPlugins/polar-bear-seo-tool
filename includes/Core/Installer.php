<?php
/**
 * Activation, deactivation and upgrades.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Core;

use PolarBear\SeoTool\Monitor\Log;
use PolarBear\SeoTool\Links\Store;
use PolarBear\SeoTool\Redirects\Repository as Redirects;
use PolarBear\SeoTool\Sitemap\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
final class Installer {

	const VERSION_OPTION = 'pbseo_version';

	/**
	 * Runs on plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		Capabilities::install( false === get_option( self::VERSION_OPTION ) );
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults() );
		}
		Redirects::install();
		Log::install();
		Store::install();
		Sitemap::schedule_flush();
		update_option( self::VERSION_OPTION, PBSEO_VERSION, false );
	}

	/**
	 * Activation only: open the setup wizard once (fresh installs).
	 *
	 * @return void
	 */
	public static function on_activation() {
		self::activate();
		if ( ! Settings::get( 'general.setup_done', false ) ) {
			set_transient( 'pbseo_activation_redirect', 1, 60 );
		}
	}

	/**
	 * Runs on plugin deactivation. Data is kept; uninstall.php removes it.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Our sitemap rules are still registered in this request, so let WordPress rebuild them on the next one.
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Runs pending upgrade routines when the stored version is older.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$stored = get_option( self::VERSION_OPTION, '0' );
		if ( version_compare( $stored, PBSEO_VERSION, '>=' ) ) {
			return;
		}
		self::activate();
	}
}
