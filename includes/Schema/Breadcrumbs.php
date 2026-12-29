<?php
/**
 * Breadcrumb trail builder (used by schema now, by the breadcrumbs block/shortcode later).
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Schema;

use PolarBear\SeoTool\Meta\Context;
use PolarBear\SeoTool\Meta\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Breadcrumbs.
 */
final class Breadcrumbs {

	/**
	 * Trail for a context: list of [ name, url ]. The last item is the current page.
	 *
	 * @param Context $context Context.
	 * @return array<int,array{name:string,url:string}>
	 */
	public static function trail( Context $context ) {
		$trail = array(
			array(
				'name' => __( 'Home', 'polar-bear-seo-tool' ),
				'url'  => home_url( '/' ),
			),
		);

		$post = $context->post();
		$term = $context->term();

		if ( 'post' === $context->type && $post ) {
			if ( 'post' === $post->post_type ) {
				$category = self::primary_category( $post );
				if ( $category ) {
					$trail = array_merge( $trail, self::term_ancestors( $category ) );
				}
			} elseif ( is_post_type_hierarchical( $post->post_type ) ) {
				foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor_id ) {
					$trail[] = array(
						'name' => self::post_crumb_name( (int) $ancestor_id ),
						'url'  => (string) get_permalink( $ancestor_id ),
					);
				}
			} else {
				$archive = get_post_type_archive_link( $post->post_type );
				$object  = get_post_type_object( $post->post_type );
				if ( $archive && $object ) {
					$trail[] = array(
						'name' => $object->labels->name,
						'url'  => $archive,
					);
				}
			}
			$trail[] = array(
				'name' => self::post_crumb_name( (int) $post->ID ),
				'url'  => (string) get_permalink( $post ),
			);
		} elseif ( 'term' === $context->type && $term ) {
			$trail = array_merge( $trail, self::term_ancestors( $term ) );
		} elseif ( 'blog' === $context->type && $post ) {
			$trail[] = array(
				'name' => self::post_crumb_name( (int) $post->ID ),
				'url'  => (string) get_permalink( $post ),
			);
		} elseif ( 'user' === $context->type && $context->user() ) {
			$trail[] = array(
				'name' => $context->user()->display_name,
				'url'  => get_author_posts_url( $context->user()->ID ),
			);
		} elseif ( 'post_type_archive' === $context->type ) {
			$object = get_post_type_object( $context->post_type );
			if ( $object ) {
				$trail[] = array(
					'name' => $object->labels->name,
					'url'  => (string) get_post_type_archive_link( $context->post_type ),
				);
			}
		} elseif ( 'search' === $context->type ) {
			$trail[] = array(
				/* translators: %s: search query. */
				'name' => sprintf( __( 'Search results for "%s"', 'polar-bear-seo-tool' ), get_search_query( false ) ),
				'url'  => '',
			);
		}

		/**
		 * Filters the breadcrumb trail.
		 *
		 * @param array   $trail   List of [ name, url ].
		 * @param Context $context Context.
		 */
		return (array) apply_filters( 'pbseo_breadcrumbs', $trail, $context );
	}

	/**
	 * Breadcrumb title of a post (custom field or title).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function post_crumb_name( $post_id ) {
		$name = (string) Repository::field( 'post', $post_id, 'breadcrumb_title' );
		return '' !== $name ? $name : wp_strip_all_tags( get_the_title( $post_id ), true );
	}

	/**
	 * Primary or first category of a post.
	 *
	 * @param \WP_Post $post Post.
	 * @return \WP_Term|null
	 */
	private static function primary_category( $post ) {
		$primary = (int) Repository::field( 'post', $post->ID, 'primary_term' );
		if ( $primary ) {
			$term = get_term( $primary, 'category' );
			if ( $term instanceof \WP_Term ) {
				return $term;
			}
		}
		$terms = get_the_terms( $post, 'category' );
		return is_array( $terms ) && $terms ? reset( $terms ) : null;
	}

	/**
	 * A term and its ancestors, root first.
	 *
	 * @param \WP_Term $term Term.
	 * @return array<int,array{name:string,url:string}>
	 */
	private static function term_ancestors( $term ) {
		$items = array();
		$ids   = array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) );
		$ids[] = $term->term_id;
		foreach ( $ids as $id ) {
			$item = get_term( $id, $term->taxonomy );
			if ( ! $item instanceof \WP_Term ) {
				continue;
			}
			$link    = get_term_link( $item );
			$items[] = array(
				'name' => $item->name,
				'url'  => is_wp_error( $link ) ? '' : $link,
			);
		}
		return $items;
	}
}
