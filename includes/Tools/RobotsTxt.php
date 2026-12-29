<?php
/**
 * Virtual robots.txt: replaces the rules WordPress prints at /robots.txt.
 * Nothing is written to disk; a real robots.txt file on the server wins.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Tools;

use PolarBear\SeoTool\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * RobotsTxt.
 */
final class RobotsTxt {

	/**
	 * Set while the default rules are built, so the custom rules are skipped.
	 *
	 * @var bool
	 */
	private static $building = false;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hook() {
		add_filter( 'robots_txt', array( $this, 'output' ), 10, 2 );
	}

	/**
	 * Custom rules, when set.
	 *
	 * @param string $output    Default output.
	 * @param bool   $is_public Whether search engines may index the site.
	 * @return string
	 */
	public function output( $output, $is_public ) {
		$custom = trim( (string) Settings::get( 'general.robots_txt', '' ) );
		// "Discourage search engines" in Settings → Reading always wins.
		if ( '' === $custom || ! $is_public || self::$building ) {
			return $output;
		}
		return $custom . "\n";
	}

	/**
	 * Whether a physical robots.txt file hides the virtual one.
	 *
	 * @return bool
	 */
	public static function has_file() {
		return file_exists( ABSPATH . 'robots.txt' );
	}

	/**
	 * What /robots.txt shows without custom rules: the WordPress rules plus
	 * those other plugins add (WooCommerce, the sitemap line).
	 *
	 * @return string
	 */
	public static function default_rules() {
		$site_url = wp_parse_url( site_url() );
		$path     = ! empty( $site_url['path'] ) ? $site_url['path'] : '';
		$output   = "User-agent: *\nDisallow: {$path}/wp-admin/\nAllow: {$path}/wp-admin/admin-ajax.php\n";

		self::$building = true;
		// Same filter WordPress runs in do_robots().
		$output         = (string) apply_filters( 'robots_txt', $output, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		self::$building = false;
		return trim( $output ) . "\n";
	}

	/**
	 * Cleans the rules: plain text, at most 500 lines.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize( $value ) {
		$lines = preg_split( '/\r\n|\r|\n/', wp_strip_all_tags( (string) $value ) );
		$lines = array_map( 'rtrim', array_slice( (array) $lines, 0, 500 ) );
		return trim( implode( "\n", $lines ) );
	}
}
