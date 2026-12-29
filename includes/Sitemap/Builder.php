<?php
/**
 * Collects the URLs of the XML sitemaps: which sitemaps exist, how many pages
 * each has, and the entries of one page.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Sitemap;

use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Meta\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Builder.
 */
final class Builder {

	const AUTHOR = 'author';

	/**
	 * Per-request memo.
	 *
	 * @var array
	 */
	private $memo = array();

	/**
	 * URLs per sitemap page.
	 *
	 * @return int
	 */
	public static function limit() {
		/**
		 * Filters the number of URLs in one sitemap file.
		 *
		 * @param int $limit Limit.
		 */
		return max( 1, (int) apply_filters( 'pbseo_sitemap_limit', (int) Settings::get( 'sitemap.links_per_sitemap', 200 ) ) );
	}

	/**
	 * Post types that get a sitemap.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$excluded = (array) Settings::get( 'sitemap.exclude_post_types', array() );
		$types    = array();
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			if ( 'attachment' === $type || in_array( $type, $excluded, true ) || ! is_post_type_viewable( $type ) ) {
				continue;
			}
			// A post type that is noindex by default would only list noindex URLs.
			if ( in_array( 'noindex', (array) Settings::post_type( $type )['robots'], true ) ) {
				continue;
			}
			$types[] = $type;
		}
		/**
		 * Filters the post types that get a sitemap.
		 *
		 * @param string[] $types Post type names.
		 */
		return array_values( (array) apply_filters( 'pbseo_sitemap_post_types', $types ) );
	}

	/**
	 * Taxonomies that get a sitemap.
	 *
	 * @return string[]
	 */
	public static function taxonomies() {
		$excluded = (array) Settings::get( 'sitemap.exclude_taxonomies', array() );
		$list     = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $tax ) {
			if ( in_array( $tax, $excluded, true ) || ! is_taxonomy_viewable( $tax ) ) {
				continue;
			}
			if ( in_array( 'noindex', (array) Settings::taxonomy( $tax )['robots'], true ) ) {
				continue;
			}
			$list[] = $tax;
		}
		/**
		 * Filters the taxonomies that get a sitemap.
		 *
		 * @param string[] $list Taxonomy names.
		 */
		return array_values( (array) apply_filters( 'pbseo_sitemap_taxonomies', $list ) );
	}

	/**
	 * Whether the author sitemap is on.
	 *
	 * @return bool
	 */
	public static function authors_enabled() {
		return Settings::get( 'sitemap.authors' ) && ! Settings::get( 'titles.author_noindex' );
	}

	/**
	 * Entries of the sitemap index: one per sitemap page.
	 *
	 * @return array<int,array{name:string,page:int,lastmod:string}>
	 */
	public function index() {
		$out   = array();
		$limit = self::limit();
		foreach ( self::post_types() as $type ) {
			$rows = $this->post_rows( $type );
			foreach ( array_chunk( $rows, $limit, true ) as $i => $chunk ) {
				$out[] = array(
					'name'    => $type,
					'page'    => $i + 1,
					'lastmod' => max( $chunk ),
				);
			}
		}
		foreach ( self::taxonomies() as $tax ) {
			$pages = (int) ceil( count( $this->term_ids( $tax ) ) / $limit );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$out[] = array(
					'name'    => $tax,
					'page'    => $i,
					'lastmod' => '',
				);
			}
		}
		if ( self::authors_enabled() ) {
			$pages = (int) ceil( count( $this->author_ids() ) / $limit );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$out[] = array(
					'name'    => self::AUTHOR,
					'page'    => $i,
					'lastmod' => '',
				);
			}
		}
		/**
		 * Filters the entries of the sitemap index. Add-ons append their own
		 * sitemaps here (name, page, lastmod) and serve them with pbseo_sitemap_providers.
		 *
		 * @param array $out Entries.
		 */
		return (array) apply_filters( 'pbseo_sitemap_index', $out );
	}

	/**
	 * Entries of one sitemap page, or null when that sitemap does not exist.
	 *
	 * @param string $name Post type, taxonomy or "author".
	 * @param int    $page Page number from 1.
	 * @return array<int,array{loc:string,lastmod:string,images:string[]}>|null
	 */
	public function urls( $name, $page ) {
		$page  = max( 1, (int) $page );
		$limit = self::limit();

		if ( in_array( $name, self::post_types(), true ) ) {
			$rows  = $this->post_rows( $name );
			$chunk = array_slice( $rows, ( $page - 1 ) * $limit, $limit, true );
			if ( ! $chunk && $page > 1 ) {
				return null;
			}
			$entries = 1 === $page ? $this->extra_entries( $name, $rows ) : array();
			return array_merge( $entries, $this->post_entries( $name, array_keys( $chunk ) ) );
		}
		if ( in_array( $name, self::taxonomies(), true ) ) {
			$ids = array_slice( $this->term_ids( $name ), ( $page - 1 ) * $limit, $limit );
			return ( ! $ids && $page > 1 ) ? null : $this->term_entries( $name, $ids );
		}
		if ( self::AUTHOR === $name && self::authors_enabled() ) {
			$ids = array_slice( $this->author_ids(), ( $page - 1 ) * $limit, $limit );
			return ( ! $ids && $page > 1 ) ? null : $this->author_entries( $ids );
		}
		return null;
	}

	/**
	 * Published, indexable posts of a type as ID => GMT modified date, ordered by ID.
	 *
	 * @param string $type Post type.
	 * @return array<int,string>
	 */
	private function post_rows( $type ) {
		if ( isset( $this->memo[ 'rows_' . $type ] ) ) {
			return $this->memo[ 'rows_' . $type ];
		}
		$cache_key = 'rows_' . $type;
		$rows      = Cache::get( $cache_key );
		if ( ! is_array( $rows ) ) {
			global $wpdb;
			// One light query (two columns) instead of loading every post object; cached in a transient.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached via Cache::set().
			$results  = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_modified_gmt FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_password = '' ORDER BY ID ASC",
					$type
				)
			);
			$excluded = array_flip( $this->excluded_post_ids() );
			$rows     = array();
			foreach ( (array) $results as $row ) {
				if ( ! isset( $excluded[ (int) $row->ID ] ) ) {
					$rows[ (int) $row->ID ] = (string) $row->post_modified_gmt;
				}
			}
			Cache::set( $cache_key, $rows );
		}
		$this->memo[ 'rows_' . $type ] = $rows;
		return $rows;
	}

	/**
	 * Post IDs to leave out: chosen in settings, noindex, or canonical elsewhere.
	 *
	 * @return int[]
	 */
	private function excluded_post_ids() {
		if ( isset( $this->memo['excluded_posts'] ) ) {
			return $this->memo['excluded_posts'];
		}
		$ids = wp_parse_id_list( (string) Settings::get( 'sitemap.exclude_posts', '' ) );

		// Posts whose own robots setting says noindex.
		$noindex = get_posts(
			array(
				'post_type'      => self::post_types(),
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small result set, cached with the sitemap.
				'meta_query'     => array(
					array(
						'key'   => Fields::META_PREFIX . 'robots_custom',
						'value' => '1',
					),
					array(
						'key'     => Fields::META_PREFIX . 'robots',
						'value'   => '"noindex"',
						'compare' => 'LIKE',
					),
				),
			)
		);

		// Posts whose canonical points to another URL.
		$canonical = get_posts(
			array(
				'post_type'      => self::post_types(),
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small result set, cached with the sitemap.
				'meta_key'       => Fields::META_PREFIX . 'canonical',
				'meta_compare'   => 'EXISTS',
			)
		);
		foreach ( $canonical as $id ) {
			$url = (string) get_post_meta( $id, Fields::META_PREFIX . 'canonical', true );
			if ( '' !== $url && untrailingslashit( $url ) !== untrailingslashit( (string) get_permalink( $id ) ) ) {
				$ids[] = (int) $id;
			}
		}

		$ids = array_merge( $ids, array_map( 'intval', $noindex ) );

		/**
		 * Filters post IDs left out of the sitemaps.
		 *
		 * @param int[] $ids Post IDs.
		 */
		$this->memo['excluded_posts'] = array_values( array_unique( array_map( 'intval', (array) apply_filters( 'pbseo_sitemap_exclude_posts', $ids ) ) ) );
		return $this->memo['excluded_posts'];
	}

	/**
	 * Homepage and post type archive entries added to the first page of a sitemap.
	 *
	 * @param string $type Post type.
	 * @param array  $rows ID => modified rows of the type.
	 * @return array
	 */
	private function extra_entries( $type, array $rows ) {
		$out    = array();
		$latest = $rows ? max( $rows ) : '';

		// Blog-style homepage: list it in the first post type sitemap.
		$types = self::post_types();
		if ( 'posts' === get_option( 'show_on_front' ) && isset( $types[0] ) && $types[0] === $type ) {
			$out[] = array(
				'loc'     => home_url( '/' ),
				'lastmod' => $latest,
				'images'  => array(),
			);
		}
		$archive = 'post' === $type ? '' : get_post_type_archive_link( $type );
		if ( $archive ) {
			$out[] = array(
				'loc'     => $archive,
				'lastmod' => $latest,
				'images'  => array(),
			);
		}
		return $out;
	}

	/**
	 * Entries for a set of posts.
	 *
	 * @param string $type Post type.
	 * @param int[]  $ids  Post IDs.
	 * @return array
	 */
	private function post_entries( $type, array $ids ) {
		if ( ! $ids ) {
			return array();
		}
		$posts  = get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => 'publish',
				'post__in'       => $ids,
				'orderby'        => 'post__in',
				'posts_per_page' => count( $ids ),
				'no_found_rows'  => true,
			)
		);
		$images = (bool) Settings::get( 'sitemap.include_images', true );
		$out    = array();
		foreach ( $posts as $post ) {
			$entry = array(
				'loc'     => (string) get_permalink( $post ),
				'lastmod' => (string) $post->post_modified_gmt,
				'images'  => $images ? $this->post_images( $post ) : array(),
			);
			/**
			 * Filters one sitemap entry of a post. Return false to leave it out.
			 *
			 * @param array|false $entry Entry with loc, lastmod and images.
			 * @param \WP_Post    $post  Post.
			 */
			$entry = apply_filters( 'pbseo_sitemap_post_entry', $entry, $post );
			if ( is_array( $entry ) && ! empty( $entry['loc'] ) ) {
				$out[] = $entry;
			}
		}
		return $out;
	}

	/**
	 * Image URLs of a post: featured image plus images in the content from this site.
	 *
	 * @param \WP_Post $post Post.
	 * @return string[]
	 */
	private function post_images( $post ) {
		$urls  = array();
		$thumb = get_post_thumbnail_id( $post );
		if ( $thumb ) {
			$src = wp_get_attachment_image_url( $thumb, 'full' );
			if ( $src ) {
				$urls[] = $src;
			}
		}
		if ( preg_match_all( '/<img\s[^>]*?src=["\']([^"\']+)["\']/i', (string) $post->post_content, $matches ) ) {
			$host = wp_parse_url( home_url(), PHP_URL_HOST );
			foreach ( $matches[1] as $src ) {
				$src = html_entity_decode( $src, ENT_QUOTES, 'UTF-8' );
				if ( 0 === strpos( $src, '//' ) ) {
					$src = set_url_scheme( $src );
				} elseif ( 0 === strpos( $src, '/' ) ) {
					$src = home_url( $src );
				}
				if ( wp_parse_url( $src, PHP_URL_HOST ) === $host ) {
					$urls[] = $src;
				}
			}
		}
		return array_slice( array_values( array_unique( $urls ) ), 0, 100 );
	}

	/**
	 * Indexable term IDs of a taxonomy, ordered by ID.
	 *
	 * @param string $tax Taxonomy.
	 * @return int[]
	 */
	private function term_ids( $tax ) {
		if ( isset( $this->memo[ 'terms_' . $tax ] ) ) {
			return $this->memo[ 'terms_' . $tax ];
		}
		$ids = Cache::get( 'terms_' . $tax );
		if ( ! is_array( $ids ) ) {
			$terms    = get_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => true,
					'orderby'    => 'term_id',
					'order'      => 'ASC',
				)
			);
			$ids      = array();
			$excluded = array_flip( wp_parse_id_list( (string) Settings::get( 'sitemap.exclude_terms', '' ) ) );
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				if ( isset( $excluded[ $term->term_id ] ) || self::object_noindex( 'term', $term->term_id ) ) {
					continue;
				}
				$ids[] = (int) $term->term_id;
			}
			Cache::set( 'terms_' . $tax, $ids );
		}
		$this->memo[ 'terms_' . $tax ] = $ids;
		return $ids;
	}

	/**
	 * Entries for a set of terms.
	 *
	 * @param string $tax Taxonomy.
	 * @param int[]  $ids Term IDs.
	 * @return array
	 */
	private function term_entries( $tax, array $ids ) {
		$out = array();
		foreach ( $ids as $id ) {
			$term = get_term( $id, $tax );
			if ( ! $term || is_wp_error( $term ) ) {
				continue;
			}
			$link = get_term_link( $term );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			$entry = array(
				'loc'     => (string) $link,
				'lastmod' => '',
				'images'  => array(),
			);
			/**
			 * Filters one sitemap entry of a term. Return false to leave it out.
			 *
			 * @param array|false $entry Entry.
			 * @param \WP_Term    $term  Term.
			 */
			$entry = apply_filters( 'pbseo_sitemap_term_entry', $entry, $term );
			if ( is_array( $entry ) && ! empty( $entry['loc'] ) ) {
				$out[] = $entry;
			}
		}
		return $out;
	}

	/**
	 * Author IDs with published posts in the sitemap post types.
	 *
	 * @return int[]
	 */
	private function author_ids() {
		if ( isset( $this->memo['authors'] ) ) {
			return $this->memo['authors'];
		}
		$ids = Cache::get( 'authors' );
		if ( ! is_array( $ids ) ) {
			$types = self::post_types();
			$users = $types ? get_users(
				array(
					'has_published_posts' => $types,
					'orderby'             => 'ID',
					'order'               => 'ASC',
					'fields'              => 'ID',
				)
			) : array();
			$ids   = array();
			foreach ( $users as $id ) {
				if ( ! self::object_noindex( 'user', (int) $id ) ) {
					$ids[] = (int) $id;
				}
			}
			Cache::set( 'authors', $ids );
		}
		$this->memo['authors'] = $ids;
		return $ids;
	}

	/**
	 * Entries for a set of authors.
	 *
	 * @param int[] $ids User IDs.
	 * @return array
	 */
	private function author_entries( array $ids ) {
		$out = array();
		foreach ( $ids as $id ) {
			$out[] = array(
				'loc'     => (string) get_author_posts_url( $id ),
				'lastmod' => '',
				'images'  => array(),
			);
		}
		return $out;
	}

	/**
	 * Whether a term or user has its own noindex setting.
	 *
	 * @param string $type term|user.
	 * @param int    $id   Object ID.
	 * @return bool
	 */
	private static function object_noindex( $type, $id ) {
		if ( ! get_metadata( $type, $id, Fields::META_PREFIX . 'robots_custom', true ) ) {
			return false;
		}
		return in_array( 'noindex', (array) get_metadata( $type, $id, Fields::META_PREFIX . 'robots', true ), true );
	}
}
