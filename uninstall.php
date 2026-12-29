<?php
/**
 * Uninstall: removes data only when the site owner chose so in settings
 * (Tools > "Remove all data on uninstall"). SEO data is kept by default, so a
 * reinstall does not lose every title and description.
 *
 * @package PolarBear\SeoTool
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$pbseo_settings = get_option( 'pbseo_settings', array() );
if ( empty( $pbseo_settings['general']['remove_data'] ) ) {
	return;
}

require_once __DIR__ . '/includes/Core/Capabilities.php';

PolarBear\SeoTool\Core\Capabilities::uninstall();

delete_option( 'pbseo_settings' );
delete_option( 'pbseo_version' );
delete_option( 'pbseo_db_version' );
delete_option( 'pbseo_404_db_version' );
delete_option( 'pbseo_sitemap_version' );
delete_option( 'pbseo_flush_rewrites' );
delete_transient( 'pbseo_redirects_active' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own table on uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}pbseo_redirects" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own table on uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}pbseo_404_logs" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own table on uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}pbseo_links" );
delete_post_meta_by_key( '_pbseo_links_indexed' );
delete_option( 'pbseo_links_db_version' );
delete_option( 'pbseo_indexnow_log' );
delete_option( 'pbseo_audit_last' );
foreach ( (array) get_option( 'pbseo_gsc_keys', array() ) as $pbseo_key ) {
	delete_transient( $pbseo_key );
}
delete_transient( 'pbseo_gsc_access' );
delete_option( 'pbseo_gsc' );
delete_option( 'pbseo_activity' );
delete_option( 'pbseo_gsc_keys' );

$pbseo_fields = array( 'title', 'description', 'focus_keywords', 'canonical', 'robots', 'robots_custom', 'max_snippet', 'max_image_preview', 'max_video_preview', 'og_title', 'og_description', 'og_image', 'og_image_id', 'twitter_title', 'twitter_description', 'twitter_image', 'twitter_card', 'primary_term', 'breadcrumb_title', 'pillar', 'schema' );
foreach ( array( 'post', 'term', 'user' ) as $pbseo_type ) {
	foreach ( $pbseo_fields as $pbseo_field ) {
		delete_metadata( $pbseo_type, 0, '_pbseo_' . $pbseo_field, '', true );
	}
}
