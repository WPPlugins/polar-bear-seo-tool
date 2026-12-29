<?php
/**
 * Short log of changes made through the API and abilities (AI agents, MCP,
 * automation), shown on the dashboard. Kept on the site: the last 50 entries.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Activity.
 */
final class Activity {

	const OPTION = 'pbseo_activity';
	const KEEP   = 50;

	/**
	 * Adds an entry.
	 *
	 * @param string $action  Machine name (ability name or "publish").
	 * @param string $message What happened, readable.
	 * @param int    $post_id Related post (0 = none).
	 * @return void
	 */
	public static function add( $action, $message, $post_id = 0 ) {
		$log = get_option( self::OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'    => time(),
				'action'  => (string) $action,
				'message' => wp_strip_all_tags( (string) $message ),
				'post'    => (int) $post_id,
				'user'    => get_current_user_id(),
			)
		);
		update_option( self::OPTION, array_slice( $log, 0, self::KEEP ), false );
	}

	/**
	 * Entries for the dashboard, with user names and edit links.
	 *
	 * @param int $limit How many.
	 * @return array[]
	 */
	public static function recent( $limit = 10 ) {
		$log   = get_option( self::OPTION, array() );
		$out   = array();
		$limit = max( 1, (int) $limit );
		foreach ( is_array( $log ) ? $log : array() as $entry ) {
			if ( count( $out ) >= $limit ) {
				break;
			}
			// Entries about a post name it, so skip the ones this user may not read (private posts, drafts).
			if ( ! empty( $entry['post'] ) && ! current_user_can( 'read_post', (int) $entry['post'] ) ) {
				continue;
			}
			$user  = ! empty( $entry['user'] ) ? get_userdata( (int) $entry['user'] ) : false;
			$out[] = array(
				'time'    => (int) $entry['time'],
				'action'  => (string) $entry['action'],
				'message' => (string) $entry['message'],
				'user'    => $user ? $user->display_name : '',
				'link'    => ! empty( $entry['post'] ) && current_user_can( 'edit_post', (int) $entry['post'] ) ? (string) get_edit_post_link( (int) $entry['post'], 'raw' ) : '',
			);
		}
		return $out;
	}
}
