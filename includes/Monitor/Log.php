<?php
/**
 * 404 log storage: one row per URL with a hit counter, the last referrer and
 * the last user agent. No IP addresses are stored.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Monitor;

defined( 'ABSPATH' ) || exit;

// Data layer of a custom table, so it queries it directly. Writes only happen on 404 requests.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

/**
 * Log.
 */
final class Log {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'pbseo_404_db_version';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'pbseo_404_logs';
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
				uri text NOT NULL,
				uri_hash char(32) NOT NULL,
				hits bigint(20) unsigned NOT NULL DEFAULT 1,
				referer text NULL,
				user_agent varchar(255) NOT NULL DEFAULT '',
				created datetime NOT NULL,
				last_accessed datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY uri_hash (uri_hash),
				KEY last_accessed (last_accessed)
			) {$charset};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Records a hit for a URL.
	 *
	 * @param string $uri        Request path (with or without query string).
	 * @param string $referer    Referring URL.
	 * @param string $user_agent User agent.
	 * @param int    $limit      Most rows to keep.
	 * @return void
	 */
	public static function add( $uri, $referer, $user_agent, $limit ) {
		global $wpdb;
		$uri  = mb_substr( (string) $uri, 0, 2000 );
		$hash = md5( mb_strtolower( $uri, 'UTF-8' ) );
		$now  = current_time( 'mysql', true );

		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE uri_hash = %s', self::table(), $hash ) );
		if ( $id ) {
			$wpdb->query(
				$wpdb->prepare(
					// Keep the last known referrer when this hit has none.
					"UPDATE %i SET hits = hits + 1, last_accessed = %s, referer = CASE WHEN %s = '' THEN referer ELSE %s END, user_agent = %s WHERE id = %d",
					self::table(),
					$now,
					$referer,
					$referer,
					$user_agent,
					$id
				)
			);
			return;
		}

		$wpdb->insert(
			self::table(),
			array(
				'uri'           => $uri,
				'uri_hash'      => $hash,
				'hits'          => 1,
				'referer'       => $referer,
				'user_agent'    => $user_agent,
				'created'       => $now,
				'last_accessed' => $now,
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		self::prune( $limit );
	}

	/**
	 * Keeps the log at most $limit rows by removing the oldest.
	 *
	 * @param int $limit Limit.
	 * @return void
	 */
	public static function prune( $limit ) {
		global $wpdb;
		$limit = max( 1, (int) $limit );
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) );
		if ( $total <= $limit ) {
			return;
		}
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i ORDER BY last_accessed ASC, id ASC LIMIT %d', self::table(), $total - $limit ) );
		self::delete( array_map( 'intval', $ids ) );
	}

	/**
	 * Lists entries.
	 *
	 * @param array $args search, page, per_page, orderby (hits|last_accessed|created), order.
	 * @return array{items:array,total:int,pages:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$table    = self::table();
		$per_page = max( 1, min( 200, (int) ( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$search   = ! empty( $args['search'] ) ? (string) $args['search'] : '';
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$column   = in_array( $args['orderby'] ?? '', array( 'hits', 'last_accessed', 'created' ), true ) ? (string) $args['orderby'] : 'last_accessed';
		$offset   = ( $page - 1 ) * $per_page;

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE (%s = '' OR uri LIKE %s)", $table, $search, $like ) );
		if ( 'ASC' === strtoupper( (string) ( $args['order'] ?? '' ) ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE (%s = '' OR uri LIKE %s) ORDER BY %i ASC, id ASC LIMIT %d OFFSET %d", $table, $search, $like, $column, $per_page, $offset ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE (%s = '' OR uri LIKE %s) ORDER BY %i DESC, id DESC LIMIT %d OFFSET %d", $table, $search, $like, $column, $per_page, $offset ), ARRAY_A );
		}

		return array(
			'items' => array_map( array( self::class, 'hydrate' ), (array) $rows ),
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Reads one entry.
	 *
	 * @param int $id ID.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Deletes entries.
	 *
	 * @param int[] $ids IDs.
	 * @return int Rows deleted.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- A generated list of %d placeholders.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$in})", array_merge( array( self::table() ), $ids ) ) );
	}

	/**
	 * Deletes the entries of URLs that a redirect now covers.
	 *
	 * @param string $uri URL path.
	 * @return void
	 */
	public static function delete_uri( $uri ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE uri_hash = %s', self::table(), md5( mb_strtolower( (string) $uri, 'UTF-8' ) ) ) );
	}

	/**
	 * Empties the log.
	 *
	 * @return int Rows deleted.
	 */
	public static function clear() {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) );
	}

	/**
	 * Row to API shape.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function hydrate( array $row ) {
		return array(
			'id'            => (int) $row['id'],
			'uri'           => (string) $row['uri'],
			'url'           => home_url( (string) $row['uri'] ),
			'hits'          => (int) $row['hits'],
			'referer'       => (string) $row['referer'],
			'user_agent'    => (string) $row['user_agent'],
			'created'       => gmdate( 'c', (int) strtotime( $row['created'] . ' UTC' ) ),
			'last_accessed' => gmdate( 'c', (int) strtotime( $row['last_accessed'] . ' UTC' ) ),
		);
	}
}
// phpcs:enable
