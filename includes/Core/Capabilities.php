<?php
/**
 * Plugin capabilities and their default roles.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Capabilities.
 */
final class Capabilities {

	/**
	 * Every capability the plugin adds. Kept untranslated so it is safe before `init`.
	 */
	const KEYS = array(
		'pbseo_general',
		'pbseo_titles',
		'pbseo_sitemap',
		'pbseo_404',
		'pbseo_redirections',
		'pbseo_role_manager',
		'pbseo_analytics',
		'pbseo_site_audit',
		'pbseo_onpage_general',
		'pbseo_onpage_advanced',
		'pbseo_onpage_snippet',
		'pbseo_onpage_social',
		'pbseo_automation',
	);

	/**
	 * Capability => label. Labels are translated at display time.
	 *
	 * @return array<string,string>
	 */
	public static function all() {
		return array(
			'pbseo_general'         => __( 'General settings', 'polar-bear-seo-tool' ),
			'pbseo_titles'          => __( 'Titles & meta settings', 'polar-bear-seo-tool' ),
			'pbseo_sitemap'         => __( 'Sitemap settings', 'polar-bear-seo-tool' ),
			'pbseo_404'             => __( '404 monitor', 'polar-bear-seo-tool' ),
			'pbseo_redirections'    => __( 'Redirections', 'polar-bear-seo-tool' ),
			'pbseo_role_manager'    => __( 'Role manager', 'polar-bear-seo-tool' ),
			'pbseo_analytics'       => __( 'Analytics', 'polar-bear-seo-tool' ),
			'pbseo_site_audit'      => __( 'Site audit', 'polar-bear-seo-tool' ),
			'pbseo_onpage_general'  => __( 'On-page: general', 'polar-bear-seo-tool' ),
			'pbseo_onpage_advanced' => __( 'On-page: advanced', 'polar-bear-seo-tool' ),
			'pbseo_onpage_snippet'  => __( 'On-page: schema', 'polar-bear-seo-tool' ),
			'pbseo_onpage_social'   => __( 'On-page: social', 'polar-bear-seo-tool' ),
			'pbseo_automation'      => __( 'Automation (REST / MCP publishing)', 'polar-bear-seo-tool' ),
		);
	}

	/**
	 * Default role => capabilities map.
	 *
	 * @return array<string,string[]>
	 */
	public static function defaults() {
		return array(
			'administrator' => self::KEYS,
			'editor'        => array( 'pbseo_onpage_general', 'pbseo_onpage_advanced', 'pbseo_onpage_snippet', 'pbseo_onpage_social' ),
			'author'        => array( 'pbseo_onpage_general', 'pbseo_onpage_snippet', 'pbseo_onpage_social' ),
		);
	}

	/**
	 * Adds default capabilities to roles. After the first install only administrators
	 * are topped up, so choices made in the role manager survive updates.
	 *
	 * @param bool $fresh First install.
	 * @return void
	 */
	public static function install( $fresh = true ) {
		$defaults = $fresh ? self::defaults() : array( 'administrator' => self::KEYS );
		foreach ( $defaults as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->add_cap( $cap );
			}
		}
	}

	/**
	 * Removes every plugin capability from every role.
	 *
	 * @return void
	 */
	public static function uninstall() {
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( self::KEYS as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}
}
