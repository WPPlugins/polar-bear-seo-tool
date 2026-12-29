<?php
/**
 * Redirect storage in a custom table.
 *
 * A redirect has one or more sources (pattern + comparison), a destination,
 * an HTTP status code, a status (active / inactive) and hit statistics.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Redirects;

use WP_Error;

defined( 'ABSPATH' ) || exit;

// This class is the data layer for a custom table, so it has to query it directly.
// Reads used on every front-end request are cached (see active()).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

/**
 * Repository.
 */
final class Repository {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'pbseo_db_version';
	const CACHE_KEY         = 'pbseo_redirects_active';

	const TYPES       = array( 301, 302, 307, 410, 451 );
	const COMPARISONS = array( 'exact', 'contains', 'start', 'end', 'regex' );
	const STATUSES    = array( 'active', 'inactive' );

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'pbseo_redirects';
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
				sources longtext NOT NULL,
				url_to text NOT NULL,
				header_code smallint(4) unsigned NOT NULL DEFAULT 301,
				status varchar(20) NOT NULL DEFAULT 'active',
				hits bigint(20) unsigned NOT NULL DEFAULT 0,
				created datetime NOT NULL,
				updated datetime NOT NULL,
				last_accessed datetime NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY status (status)
			) {$charset};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Installs the table when missing or outdated.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Lists redirects.
	 *
	 * @param array $args search, status, page, per_page, orderby, order.
	 * @return array{items:array,total:int,pages:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$table    = self::table();
		$per_page = max( 1, min( 200, (int) ( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$status   = ( ! empty( $args['status'] ) && in_array( $args['status'], self::STATUSES, true ) ) ? (string) $args['status'] : '';
		$search   = ! empty( $args['search'] ) ? (string) $args['search'] : '';
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$order    = 'ASC' === strtoupper( (string) ( $args['order'] ?? '' ) ) ? 'ASC' : 'DESC';
		$column   = in_array( $args['orderby'] ?? '', array( 'id', 'hits', 'last_accessed', 'header_code' ), true ) ? (string) $args['orderby'] : 'id';
		$offset   = ( $page - 1 ) * $per_page;

		// Empty filters match everything: "(%s = '' OR ...)".
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE (%s = '' OR status = %s) AND (%s = '' OR sources LIKE %s OR url_to LIKE %s)",
				$table,
				$status,
				$status,
				$search,
				$like,
				$like
			)
		);
		if ( 'ASC' === $order ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE (%s = '' OR status = %s) AND (%s = '' OR sources LIKE %s OR url_to LIKE %s) ORDER BY %i ASC, id ASC LIMIT %d OFFSET %d",
					$table,
					$status,
					$status,
					$search,
					$like,
					$like,
					$column,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE (%s = '' OR status = %s) AND (%s = '' OR sources LIKE %s OR url_to LIKE %s) ORDER BY %i DESC, id DESC LIMIT %d OFFSET %d",
					$table,
					$status,
					$status,
					$search,
					$like,
					$like,
					$column,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		}

		return array(
			'items' => array_map( array( self::class, 'hydrate' ), (array) $rows ),
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Reads one redirect.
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
	 * Validates and creates a redirect.
	 *
	 * @param array $data sources, url_to, header_code, status.
	 * @return array|WP_Error The new redirect.
	 */
	public static function create( array $data ) {
		global $wpdb;
		$clean = self::validate( $data );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$now = current_time( 'mysql', true );
		$wpdb->insert(
			self::table(),
			array(
				'sources'     => wp_json_encode( $clean['sources'] ),
				'url_to'      => $clean['url_to'],
				'header_code' => $clean['header_code'],
				'status'      => $clean['status'],
				'hits'        => 0,
				'created'     => $now,
				'updated'     => $now,
			),
			array( '%s', '%s', '%d', '%s', '%d', '%s', '%s' )
		);
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			return new WP_Error( 'pbseo_db', __( 'The redirect could not be saved.', 'polar-bear-seo-tool' ), array( 'status' => 500 ) );
		}
		self::flush();
		/**
		 * Fires after a redirect is created.
		 *
		 * @param int $id Redirect ID.
		 */
		do_action( 'pbseo_redirect_created', $id );
		return self::find( $id );
	}

	/**
	 * Validates and updates a redirect. Missing keys keep their value.
	 *
	 * @param int   $id   ID.
	 * @param array $data Changes.
	 * @return array|WP_Error
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		$current = self::find( $id );
		if ( ! $current ) {
			return new WP_Error( 'pbseo_not_found', __( 'Redirect not found.', 'polar-bear-seo-tool' ), array( 'status' => 404 ) );
		}
		$clean = self::validate( array_merge( $current, array_intersect_key( $data, array_flip( array( 'sources', 'url_to', 'header_code', 'status' ) ) ) ) );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$wpdb->update(
			self::table(),
			array(
				'sources'     => wp_json_encode( $clean['sources'] ),
				'url_to'      => $clean['url_to'],
				'header_code' => $clean['header_code'],
				'status'      => $clean['status'],
				'updated'     => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
		self::flush();
		return self::find( $id );
	}

	/**
	 * Deletes redirects.
	 *
	 * @param int[] $ids IDs.
	 * @return int Rows deleted.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- A generated list of %d placeholders.
		$count = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$in})", array_merge( array( self::table() ), $ids ) ) );
		self::flush();
		return $count;
	}

	/**
	 * Sets the status of redirects.
	 *
	 * @param int[]  $ids    IDs.
	 * @param string $status active|inactive.
	 * @return int Rows changed.
	 */
	public static function set_status( array $ids, $status ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids || ! in_array( $status, self::STATUSES, true ) ) {
			return 0;
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- A generated list of %d placeholders.
		$count = (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = %s WHERE id IN ({$in})", array_merge( array( self::table(), $status ), $ids ) ) );
		self::flush();
		return $count;
	}

	/**
	 * Records a hit.
	 *
	 * @param int $id ID.
	 * @return void
	 */
	public static function hit( $id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_accessed = %s WHERE id = %d', self::table(), current_time( 'mysql', true ), $id ) );
	}

	/**
	 * Active redirects in the shape the matcher needs, cached until any change.
	 *
	 * @return array<int,array{id:int,sources:array,url_to:string,header_code:int}>
	 */
	public static function active() {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, sources, url_to, header_code FROM %i WHERE status = 'active' ORDER BY id ASC", self::table() ), ARRAY_A );
		$list = array();
		foreach ( (array) $rows as $row ) {
			$list[] = array(
				'id'          => (int) $row['id'],
				'sources'     => self::decode_sources( $row['sources'] ),
				'url_to'      => (string) $row['url_to'],
				'header_code' => (int) $row['header_code'],
			);
		}
		set_transient( self::CACHE_KEY, $list, DAY_IN_SECONDS );
		return $list;
	}

	/**
	 * Finds active redirects with an exact source equal to a path.
	 *
	 * @param string $path Normalized path.
	 * @return int[] IDs.
	 */
	public static function ids_with_exact_source( $path ) {
		$ids = array();
		foreach ( self::active() as $redirect ) {
			foreach ( $redirect['sources'] as $source ) {
				if ( 'exact' === $source['comparison'] && Matcher::normalize( $source['pattern'] ) === $path ) {
					$ids[] = $redirect['id'];
				}
			}
		}
		return $ids;
	}

	/**
	 * Whether a redirect with exactly these (validated) sources already exists.
	 *
	 * @param array $sources Sources as returned by validate().
	 * @return bool
	 */
	public static function exists_with_sources( array $sources ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Duplicate check during import; must see rows inserted moments ago.
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE sources = %s LIMIT 1', self::table(), wp_json_encode( $sources ) ) );
	}

	/**
	 * Points redirects whose destination is $from to $to (avoids chains).
	 *
	 * @param string $from Old destination.
	 * @param string $to   New destination.
	 * @return void
	 */
	public static function retarget( $from, $to ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET url_to = %s, updated = %s WHERE url_to = %s', self::table(), $to, current_time( 'mysql', true ), $from ) );
		self::flush();
	}

	/**
	 * Drops the cached list.
	 *
	 * @return void
	 */
	public static function flush() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Validates input.
	 *
	 * @param array $data Raw data.
	 * @return array|WP_Error
	 */
	public static function validate( array $data ) {
		$sources = array();
		foreach ( (array) ( $data['sources'] ?? array() ) as $source ) {
			if ( is_string( $source ) ) {
				$source = array( 'pattern' => $source );
			}
			if ( ! is_array( $source ) ) {
				continue;
			}
			$comparison = in_array( $source['comparison'] ?? 'exact', self::COMPARISONS, true ) ? $source['comparison'] ?? 'exact' : 'exact';
			$pattern    = trim( wp_strip_all_tags( (string) ( $source['pattern'] ?? '' ) ) );
			if ( 'regex' !== $comparison ) {
				$pattern = Matcher::relative( $pattern );
			}
			if ( '' === $pattern ) {
				continue;
			}
			if ( 'regex' === $comparison && false === Matcher::regex_valid( $pattern ) ) {
				return new WP_Error(
					'pbseo_invalid_regex',
					/* translators: %s: regular expression. */
					sprintf( __( 'The regular expression "%s" is not valid.', 'polar-bear-seo-tool' ), $pattern ),
					array( 'status' => 400 )
				);
			}
			$sources[] = array(
				'pattern'    => $pattern,
				'comparison' => $comparison,
			);
		}
		if ( ! $sources ) {
			return new WP_Error( 'pbseo_no_source', __( 'Add at least one source URL.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}

		$code = (int) ( $data['header_code'] ?? 301 );
		if ( ! in_array( $code, self::TYPES, true ) ) {
			return new WP_Error( 'pbseo_invalid_type', __( 'Choose a redirect type: 301, 302, 307, 410 or 451.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}

		$url_to = trim( (string) ( $data['url_to'] ?? '' ) );
		if ( in_array( $code, array( 410, 451 ), true ) ) {
			$url_to = '';
		} else {
			$url_to = Matcher::clean_destination( $url_to );
			if ( '' === $url_to ) {
				return new WP_Error( 'pbseo_no_destination', __( 'Enter a destination URL.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
			}
			foreach ( $sources as $source ) {
				if ( 'exact' === $source['comparison'] && 0 === strpos( $url_to, '/' ) && Matcher::normalize( $source['pattern'] ) === Matcher::normalize( $url_to ) ) {
					return new WP_Error( 'pbseo_loop', __( 'The destination is the same as a source, which would create a redirect loop.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
				}
			}
		}

		return array(
			'sources'     => $sources,
			'url_to'      => $url_to,
			'header_code' => $code,
			'status'      => in_array( $data['status'] ?? 'active', self::STATUSES, true ) ? $data['status'] ?? 'active' : 'active',
		);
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
			'sources'       => self::decode_sources( $row['sources'] ),
			'url_to'        => (string) $row['url_to'],
			'header_code'   => (int) $row['header_code'],
			'status'        => (string) $row['status'],
			'hits'          => (int) $row['hits'],
			'created'       => self::iso( $row['created'] ),
			'updated'       => self::iso( $row['updated'] ),
			'last_accessed' => self::iso( $row['last_accessed'] ),
		);
	}

	/**
	 * Decodes the stored sources JSON.
	 *
	 * @param string $json JSON.
	 * @return array
	 */
	private static function decode_sources( $json ) {
		$list = json_decode( (string) $json, true );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * GMT MySQL date to ISO 8601, or null.
	 *
	 * @param string|null $date Date.
	 * @return string|null
	 */
	private static function iso( $date ) {
		if ( ! $date || 0 === strpos( (string) $date, '0000' ) ) {
			return null;
		}
		return gmdate( 'c', (int) strtotime( $date . ' UTC' ) );
	}
}
// phpcs:enable
