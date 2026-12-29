<?php
/**
 * Link counter: reads links from post content on save, shows counts in the
 * post lists and indexes existing posts in batches.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Links;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Counter.
 */
final class Counter {

	/**
	 * Counts prefetched for the current list table.
	 *
	 * @var array|null
	 */
	private $counts = null;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hook() {
		add_action( 'save_post', array( $this, 'on_save' ), 20, 2 );
		add_action( 'deleted_post', array( Store::class, 'forget' ) );
		add_action( 'admin_init', array( $this, 'columns' ) );
	}

	/**
	 * Post types whose links are counted.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		/**
		 * Filters the post types the link counter reads.
		 *
		 * @param string[] $types Post types.
		 */
		return (array) apply_filters( 'pbseo_link_counter_post_types', $types );
	}

	/**
	 * Re-reads links when a post is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return;
		}
		if ( 'publish' !== $post->post_status ) {
			Store::forget( $post_id );
			return;
		}
		self::index_post( $post );
	}

	/**
	 * Reads and stores the links of one post.
	 *
	 * @param WP_Post $post Post.
	 * @return int Number of links.
	 */
	public static function index_post( WP_Post $post ) {
		$links = self::extract( $post->post_content, (int) $post->ID );
		Store::replace( (int) $post->ID, $links );
		return count( $links );
	}

	/**
	 * Links in HTML: {url, type, target}.
	 *
	 * @param string $html    Content.
	 * @param int    $post_id ID of the post itself (self links are skipped).
	 * @return array[]
	 */
	public static function extract( $html, $post_id = 0 ) {
		if ( ! preg_match_all( '/<a\s[^>]*?href\s*=\s*(["\'])(.*?)\1/is', (string) $html, $matches ) ) {
			return array();
		}
		$home_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$out       = array();
		foreach ( $matches[2] as $href ) {
			$href = trim( html_entity_decode( $href, ENT_QUOTES, 'UTF-8' ) );
			if ( '' === $href || '#' === $href[0] || preg_match( '/^(mailto|tel|javascript|data|sms):/i', $href ) ) {
				continue;
			}
			if ( 0 === strpos( $href, '//' ) ) {
				$href = ( is_ssl() ? 'https:' : 'http:' ) . $href;
			} elseif ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $href ) ) {
				$href = '/' === $href[0] ? home_url( $href ) : home_url( '/' . $href );
			}
			$host = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
			if ( '' === $host ) {
				continue;
			}
			$internal = in_array( $home_host, array( $host, 'www.' . $host ), true ) || 'www.' . $home_host === $host;
			$target   = 0;
			if ( $internal ) {
				$target = url_to_postid( strtok( $href, '#' ) );
				if ( $target === $post_id && $post_id ) {
					continue;
				}
			}
			$out[] = array(
				'url'    => esc_url_raw( $href ),
				'type'   => $internal ? 'internal' : 'external',
				'target' => (int) $target,
			);
		}
		return $out;
	}

	/**
	 * Indexes the next batch of published posts not read yet.
	 *
	 * @param int $limit Batch size.
	 * @return array{done:int, remaining:int}
	 */
	public static function index_batch( $limit = 25 ) {
		$query = new \WP_Query(
			array(
				'post_type'              => self::post_types(),
				'post_status'            => 'publish',
				'posts_per_page'         => $limit,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin batch job, runs a few times.
				'meta_query'             => array(
					array(
						'key'     => Store::INDEXED_META,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		foreach ( $query->posts as $post ) {
			self::index_post( $post );
		}
		return array(
			'done'      => count( $query->posts ),
			'remaining' => self::remaining(),
		);
	}

	/**
	 * Published posts whose links were never read.
	 *
	 * @return int
	 */
	public static function remaining() {
		$query = new \WP_Query(
			array(
				'post_type'              => self::post_types(),
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin status, read on demand.
				'meta_query'             => array(
					array(
						'key'     => Store::INDEXED_META,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * Adds the Links column to post lists.
	 *
	 * @return void
	 */
	public function columns() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		foreach ( self::post_types() as $type ) {
			add_filter( 'manage_' . $type . '_posts_columns', array( $this, 'add_column' ) );
			add_action( 'manage_' . $type . '_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
		}
	}

	/**
	 * Column header.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function add_column( $columns ) {
		$columns['pbseo_links'] = esc_html__( 'Links', 'polar-bear-seo-tool' );
		return $columns;
	}

	/**
	 * Column cell: internal / external / incoming.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function render_column( $column, $post_id ) {
		if ( 'pbseo_links' !== $column ) {
			return;
		}
		if ( null === $this->counts ) {
			global $wp_query;
			$ids          = $wp_query && $wp_query->posts ? wp_list_pluck( $wp_query->posts, 'ID' ) : array( $post_id );
			$this->counts = Store::counts( $ids );
		}
		$c = isset( $this->counts[ $post_id ] ) ? $this->counts[ $post_id ] : Store::counts( array( $post_id ) )[ $post_id ];
		printf(
			'<span style="white-space:nowrap" title="%1$s">%2$s %3$d &nbsp; %4$s %5$d &nbsp; %6$s %7$d</span>',
			esc_attr__( 'Internal links, external links, internal links pointing here', 'polar-bear-seo-tool' ),
			'<span aria-hidden="true">↗</span><span class="screen-reader-text">' . esc_html__( 'Internal:', 'polar-bear-seo-tool' ) . '</span>',
			(int) $c['internal'],
			'<span aria-hidden="true">⇗</span><span class="screen-reader-text">' . esc_html__( 'External:', 'polar-bear-seo-tool' ) . '</span>',
			(int) $c['external'],
			'<span aria-hidden="true">↙</span><span class="screen-reader-text">' . esc_html__( 'Incoming:', 'polar-bear-seo-tool' ) . '</span>',
			(int) $c['incoming']
		);
	}
}
