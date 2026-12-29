<?php
/**
 * Link table: one row per link found in a post's content.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Links;

defined( 'ABSPATH' ) || exit;

/**
 * Store.
 */
final class Store {

	/**
	 * Schema version and its option.
	 */
	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'pbseo_links_db_version';

	/**
	 * Post meta set once a post's links were read.
	 */
	const INDEXED_META = '_pbseo_links_indexed';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'pbseo_links';
	}

	/**
	 * Creates or upgrades the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL,
				target_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				url text NOT NULL,
				type varchar(8) NOT NULL,
				PRIMARY KEY  (id),
				KEY post_id (post_id),
				KEY target_post_id (target_post_id)
			) {$charset};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Replaces the links of a post.
	 *
	 * @param int     $post_id Post ID.
	 * @param array[] $links   List of {url, type, target}.
	 * @return void
	 */
	public static function replace( $post_id, array $links ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'post_id' => $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, written on save.
		foreach ( $links as $link ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, written on save.
				self::table(),
				array(
					'post_id'        => $post_id,
					'target_post_id' => (int) $link['target'],
					'url'            => (string) $link['url'],
					'type'           => (string) $link['type'],
				),
				array( '%d', '%d', '%s', '%s' )
			);
		}
		update_post_meta( $post_id, self::INDEXED_META, 1 );
	}

	/**
	 * Removes a deleted post's links.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function forget( $post_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'post_id' => $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, written on save.
	}

	/**
	 * Internal, external and incoming counts for several posts.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array<int,array{internal:int,external:int,incoming:int}>
	 */
	public static function counts( array $ids ) {
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = array(
				'internal' => 0,
				'external' => 0,
				'incoming' => 0,
			);
		}
		if ( ! $ids ) {
			return $out;
		}
		global $wpdb;
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $in is a generated list of %d placeholders; own table, counts change on every save.
		$outgoing = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, type, COUNT(*) AS n FROM %i WHERE post_id IN ($in) GROUP BY post_id, type", array_merge( array( self::table() ), $ids ) ), ARRAY_A );
		$incoming = $wpdb->get_results( $wpdb->prepare( "SELECT target_post_id, COUNT(DISTINCT post_id) AS n FROM %i WHERE target_post_id IN ($in) GROUP BY target_post_id", array_merge( array( self::table() ), $ids ) ), ARRAY_A );
		// phpcs:enable
		foreach ( (array) $outgoing as $row ) {
			$out[ (int) $row['post_id'] ][ 'internal' === $row['type'] ? 'internal' : 'external' ] = (int) $row['n'];
		}
		foreach ( (array) $incoming as $row ) {
			$out[ (int) $row['target_post_id'] ]['incoming'] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Outgoing links and incoming sources of one post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{outgoing: array[], incoming: int[]}
	 */
	public static function details( $post_id ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, read on demand.
		$outgoing = $wpdb->get_results( $wpdb->prepare( 'SELECT url, type, target_post_id FROM %i WHERE post_id = %d ORDER BY id ASC', self::table(), $post_id ), ARRAY_A );
		$incoming = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT post_id FROM %i WHERE target_post_id = %d ORDER BY post_id ASC', self::table(), $post_id ) );
		// phpcs:enable
		return array(
			'outgoing' => array_map(
				static function ( $row ) {
					return array(
						'url'     => $row['url'],
						'type'    => $row['type'],
						'post_id' => (int) $row['target_post_id'],
					);
				},
				(array) $outgoing
			),
			'incoming' => array_values(
				array_filter(
					array_map( 'intval', (array) $incoming ),
					static function ( $id ) {
						return current_user_can( 'read_post', $id );
					}
				)
			),
		);
	}

	/**
	 * Published posts with no internal link pointing to them.
	 *
	 * @param string[] $post_types Post types.
	 * @param int      $limit      Maximum rows.
	 * @return int[]
	 */
	public static function orphans( array $post_types, $limit = 100 ) {
		if ( ! $post_types ) {
			return array();
		}
		global $wpdb;
		$in = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $in is a generated list of %s placeholders; report run on demand.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM %i p LEFT JOIN %i l ON l.target_post_id = p.ID AND l.post_id <> p.ID WHERE p.post_status = 'publish' AND p.post_type IN ($in) AND l.id IS NULL ORDER BY p.post_date DESC LIMIT %d", array_merge( array( $wpdb->posts, self::table() ), $post_types, array( $limit ) ) ) );
		// phpcs:enable
		return array_map( 'intval', (array) $ids );
	}
}
