<?php
/**
 * What a title/description is being built for.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Meta;

use WP_Post;
use WP_Term;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Context.
 */
final class Context {

	/**
	 * One of: post, term, user, front, blog, post_type_archive, date, search, not_found, other.
	 *
	 * @var string
	 */
	public $type = 'other';

	/**
	 * The object (WP_Post, WP_Term, WP_User) or null.
	 *
	 * @var WP_Post|WP_Term|WP_User|null
	 */
	public $object = null;

	/**
	 * Post type for archives.
	 *
	 * @var string
	 */
	public $post_type = '';

	/**
	 * Current page number (1-based) of a paginated view.
	 *
	 * @var int
	 */
	public $page = 1;

	/**
	 * Total pages of a paginated view, when known.
	 *
	 * @var int
	 */
	public $pages = 1;

	/**
	 * Context for a post, outside of a request (REST, analysis, previews).
	 *
	 * @param WP_Post $post Post.
	 * @return self
	 */
	public static function for_post( WP_Post $post ) {
		$context         = new self();
		$context->type   = 'post';
		$context->object = $post;
		return $context;
	}

	/**
	 * Context for a term.
	 *
	 * @param WP_Term $term Term.
	 * @return self
	 */
	public static function for_term( WP_Term $term ) {
		$context         = new self();
		$context->type   = 'term';
		$context->object = $term;
		return $context;
	}

	/**
	 * Context of the current front-end request.
	 *
	 * @return self
	 */
	public static function current() {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}
		global $wp_query;

		$context        = new self();
		$context->page  = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		$context->pages = isset( $wp_query->max_num_pages ) ? max( 1, (int) $wp_query->max_num_pages ) : 1;

		if ( is_front_page() && 'page' !== get_option( 'show_on_front' ) ) {
			$context->type = 'front';
		} elseif ( is_front_page() ) {
			// Static front page: the page itself, but titles come from homepage settings.
			$context->type   = 'front';
			$context->object = get_queried_object();
		} elseif ( is_home() ) {
			$context->type   = 'blog';
			$context->object = get_queried_object();
		} elseif ( is_singular() ) {
			$context->type   = 'post';
			$context->object = get_queried_object();
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$context->type   = 'term';
			$context->object = get_queried_object();
		} elseif ( is_author() ) {
			$context->type   = 'user';
			$context->object = get_queried_object();
		} elseif ( is_post_type_archive() ) {
			$context->type      = 'post_type_archive';
			$post_type          = get_query_var( 'post_type' );
			$context->post_type = is_array( $post_type ) ? (string) reset( $post_type ) : (string) $post_type;
		} elseif ( is_date() ) {
			$context->type = 'date';
		} elseif ( is_search() ) {
			$context->type = 'search';
		} elseif ( is_404() ) {
			$context->type = 'not_found';
		}

		// Only cache once the main query has been resolved.
		if ( did_action( 'wp' ) ) {
			$cached = $context;
		}
		return $context;
	}

	/**
	 * The post, when this is a post (or static front/blog page).
	 *
	 * @return WP_Post|null
	 */
	public function post() {
		return $this->object instanceof WP_Post ? $this->object : null;
	}

	/**
	 * The term, when this is a term archive.
	 *
	 * @return WP_Term|null
	 */
	public function term() {
		return $this->object instanceof WP_Term ? $this->object : null;
	}

	/**
	 * The user, when this is an author archive.
	 *
	 * @return WP_User|null
	 */
	public function user() {
		return $this->object instanceof WP_User ? $this->object : null;
	}

	/**
	 * Object type for the meta repository, or '' when none.
	 *
	 * @return string
	 */
	public function meta_type() {
		if ( $this->post() ) {
			return 'post';
		}
		if ( $this->term() ) {
			return 'term';
		}
		if ( $this->user() ) {
			return 'user';
		}
		return '';
	}

	/**
	 * Object ID, or 0.
	 *
	 * @return int
	 */
	public function object_id() {
		if ( $this->post() ) {
			return (int) $this->object->ID;
		}
		if ( $this->term() ) {
			return (int) $this->object->term_id;
		}
		if ( $this->user() ) {
			return (int) $this->object->ID;
		}
		return 0;
	}
}
