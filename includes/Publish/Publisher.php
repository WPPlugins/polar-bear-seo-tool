<?php
/**
 * Creates or updates a post with content, taxonomy and SEO data in one step.
 * Shared by the REST route and the MCP ability.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Publish;

use PolarBear\SeoTool\Core\Activity;
use PolarBear\SeoTool\Meta\Access;
use PolarBear\SeoTool\Meta\Repository;
use PolarBear\SeoTool\Rest\MetaController;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Publisher.
 */
final class Publisher {

	const STATUSES = array( 'draft', 'pending', 'publish', 'future', 'private' );

	/**
	 * Input schema (REST args and ability input).
	 *
	 * @return array<string,array>
	 */
	public static function args() {
		return array(
			'id'             => array(
				'type'        => 'integer',
				'description' => 'Existing post ID to update. Omit to create a new post.',
			),
			'post_type'      => array(
				'type'        => 'string',
				'default'     => 'post',
				'description' => 'Post type (ignored when updating).',
			),
			'title'          => array(
				'type'        => 'string',
				'description' => 'Post title (H1).',
			),
			'content'        => array(
				'type'        => 'string',
				'description' => 'Post content: block markup or HTML.',
			),
			'excerpt'        => array( 'type' => 'string' ),
			'status'         => array(
				'type'        => 'string',
				'enum'        => self::STATUSES,
				'description' => 'Post status. New posts are drafts unless given; an updated post keeps its status.',
			),
			'slug'           => array(
				'type'        => 'string',
				'description' => 'URL slug. Non-Latin slugs are allowed.',
			),
			'date'           => array(
				'type'        => 'string',
				'description' => 'Publish date in site time, ISO 8601 (required for status "future").',
			),
			'author'         => array( 'type' => 'integer' ),
			'parent'         => array( 'type' => 'integer' ),
			'featured_media' => array(
				'type'        => 'integer',
				'description' => 'Attachment ID of the featured image.',
			),
			'categories'     => array(
				'type'        => 'array',
				'items'       => array( 'type' => array( 'integer', 'string' ) ),
				'description' => 'Category IDs or names (names are created when missing and allowed).',
			),
			'tags'           => array(
				'type'        => 'array',
				'items'       => array( 'type' => array( 'integer', 'string' ) ),
				'description' => 'Tag IDs or names.',
			),
			'seo'            => array(
				'type'        => 'object',
				'properties'  => MetaController::field_args(),
				'description' => 'SEO fields: title, description, focus_keywords, canonical, robots, og_*, twitter_*, primary_term, schema...',
			),
		);
	}

	/**
	 * Whether the current user may use the publishing API at all. What they may do with
	 * one post, field or term is checked in publish().
	 *
	 * @return bool
	 */
	public static function allowed() {
		return current_user_can( 'pbseo_automation' ) && current_user_can( 'edit_posts' );
	}

	/**
	 * Publishes.
	 *
	 * @param array $params Input (see args()).
	 * @return array|WP_Error
	 */
	public static function publish( array $params ) {
		$id        = isset( $params['id'] ) ? absint( $params['id'] ) : 0;
		$existing  = $id ? get_post( $id ) : null;
		$post_type = $existing ? $existing->post_type : ( isset( $params['post_type'] ) ? sanitize_key( $params['post_type'] ) : 'post' );
		$type_obj  = get_post_type_object( $post_type );

		if ( $id && ! $existing ) {
			return new WP_Error( 'pbseo_not_found', __( 'Post not found.', 'polar-bear-seo-tool' ), array( 'status' => 404 ) );
		}
		if ( ! $type_obj || ! $type_obj->show_in_rest || 'attachment' === $post_type || ! is_post_type_viewable( $type_obj ) ) {
			return new WP_Error( 'pbseo_invalid_post_type', __( 'Invalid post type.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}
		if ( $existing ? ! current_user_can( 'edit_post', $id ) : ! current_user_can( $type_obj->cap->create_posts ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You cannot create or edit this post.', 'polar-bear-seo-tool' ), array( 'status' => rest_authorization_required_code() ) );
		}

		$status = isset( $params['status'] ) && in_array( $params['status'], self::STATUSES, true ) ? $params['status'] : ( $existing ? $existing->post_status : 'draft' );
		if ( in_array( $status, array( 'publish', 'future', 'private' ), true ) && ! current_user_can( $type_obj->cap->publish_posts ) ) {
			return new WP_Error( 'rest_cannot_publish', __( 'You cannot publish posts of this type.', 'polar-bear-seo-tool' ), array( 'status' => 403 ) );
		}

		$postarr = array(
			'post_type'   => $post_type,
			'post_status' => $status,
		);
		if ( $existing ) {
			$postarr['ID'] = $id;
		}
		$map = array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
			'slug'    => 'post_name',
		);
		foreach ( $map as $param => $key ) {
			if ( isset( $params[ $param ] ) && is_string( $params[ $param ] ) ) {
				$postarr[ $key ] = 'slug' === $param ? sanitize_title( $params[ $param ] ) : $params[ $param ];
			}
		}
		if ( ! empty( $params['date'] ) ) {
			$dates = rest_get_date_with_gmt( (string) $params['date'] );
			if ( ! $dates ) {
				return new WP_Error( 'pbseo_invalid_date', __( 'Invalid date.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
			}
			$postarr['post_date']     = $dates[0];
			$postarr['post_date_gmt'] = $dates[1];
			$postarr['edit_date']     = true;
		}
		if ( ! empty( $params['author'] ) ) {
			$author = absint( $params['author'] );
			if ( get_current_user_id() !== $author && ! current_user_can( $type_obj->cap->edit_others_posts ) ) {
				return new WP_Error( 'rest_cannot_edit_others', __( 'You cannot set another author.', 'polar-bear-seo-tool' ), array( 'status' => 403 ) );
			}
			if ( ! get_userdata( $author ) ) {
				return new WP_Error( 'pbseo_invalid_author', __( 'Invalid author.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
			}
			$postarr['post_author'] = $author;
		}
		if ( isset( $params['parent'] ) ) {
			$postarr['post_parent'] = absint( $params['parent'] );
		}

		// Taxonomies.
		$tax_input = array();
		foreach ( array(
			'categories' => 'category',
			'tags'       => 'post_tag',
		) as $param => $taxonomy ) {
			if ( ! isset( $params[ $param ] ) || ! is_object_in_taxonomy( $post_type, $taxonomy ) ) {
				continue;
			}
			$terms = self::resolve_terms( (array) $params[ $param ], $taxonomy );
			if ( is_wp_error( $terms ) ) {
				return $terms;
			}
			$tax_input[ $taxonomy ] = $terms;
		}

		// SEO fields: permission per field, then storage-specific meta keys.
		$seo      = isset( $params['seo'] ) && is_array( $params['seo'] ) ? $params['seo'] : array();
		$prepared = Repository::prepare( 'post', $seo );
		foreach ( array_keys( $prepared['fields'] ) as $field ) {
			$allowed = $existing ? Access::can_edit_field( $field, 'post', $id ) : current_user_can( Access::capability_for( $field ) );
			if ( ! $allowed ) {
				return new WP_Error(
					'pbseo_forbidden_field',
					/* translators: %s: SEO field name. */
					sprintf( __( 'You cannot edit the SEO field "%s".', 'polar-bear-seo-tool' ), $field ),
					array( 'status' => 403 )
				);
			}
		}
		$store                 = Repository::store();
		$postarr['meta_input'] = $store->post_meta_input( $prepared['fields'] );

		$post_id = $existing ? wp_update_post( wp_slash( $postarr ), true ) : wp_insert_post( wp_slash( $postarr ), true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		$post_id = (int) $post_id;

		foreach ( $tax_input as $taxonomy => $terms ) {
			wp_set_object_terms( $post_id, $terms, $taxonomy );
		}
		if ( isset( $params['featured_media'] ) ) {
			$media = absint( $params['featured_media'] );
			if ( $media && wp_attachment_is_image( $media ) ) {
				set_post_thumbnail( $post_id, $media );
			} elseif ( 0 === $media ) {
				delete_post_thumbnail( $post_id );
			}
		}

		// Write again through the store: covers stores that do not read meta_input
		// and rebuilds caches other SEO plugins keep.
		if ( $prepared['fields'] ) {
			$store->set( 'post', $post_id, $prepared['fields'] );
			/** This action is documented in includes/Meta/Repository.php */
			do_action( 'pbseo_meta_updated', 'post', $post_id, $prepared['fields'] );
		}

		/**
		 * Fires after a post was published through the automation API.
		 *
		 * @param int   $post_id Post ID.
		 * @param array $params  Input.
		 * @param bool  $created Whether it was created.
		 */
		do_action( 'pbseo_published', $post_id, $params, ! $existing );

		Activity::add(
			'publish',
			sprintf(
				/* translators: 1: "Created" or "Updated", 2: post title. */
				__( '%1$s "%2$s" through the API', 'polar-bear-seo-tool' ),
				$existing ? __( 'Updated', 'polar-bear-seo-tool' ) : __( 'Created', 'polar-bear-seo-tool' ),
				get_the_title( $post_id )
			),
			$post_id
		);
		return array(
			'created'   => ! $existing,
			'id'        => $post_id,
			'status'    => get_post_status( $post_id ),
			'link'      => get_permalink( $post_id ),
			'edit_link' => get_edit_post_link( $post_id, 'raw' ),
			'skipped'   => $prepared['skipped'],
			'seo'       => MetaController::payload( 'post', $post_id ),
		);
	}

	/**
	 * Turns IDs or names into term IDs, creating missing names when allowed.
	 *
	 * @param array  $values   IDs or names.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]|WP_Error
	 */
	private static function resolve_terms( array $values, $taxonomy ) {
		$tax = get_taxonomy( $taxonomy );
		if ( ! $tax || ! current_user_can( $tax->cap->assign_terms ) ) {
			return new WP_Error( 'rest_cannot_assign_term', __( 'You cannot assign these terms.', 'polar-bear-seo-tool' ), array( 'status' => 403 ) );
		}
		$ids = array();
		foreach ( $values as $value ) {
			if ( is_numeric( $value ) ) {
				$term = get_term( (int) $value, $taxonomy );
				if ( ! $term instanceof \WP_Term ) {
					/* translators: %d: term ID. */
					return new WP_Error( 'pbseo_invalid_term', sprintf( __( 'Term %d does not exist.', 'polar-bear-seo-tool' ), (int) $value ), array( 'status' => 400 ) );
				}
				$ids[] = (int) $term->term_id;
				continue;
			}
			$name = sanitize_text_field( (string) $value );
			if ( '' === $name ) {
				continue;
			}
			$found = get_term_by( 'name', $name, $taxonomy );
			if ( $found ) {
				$ids[] = (int) $found->term_id;
				continue;
			}
			if ( ! current_user_can( $tax->cap->edit_terms ) ) {
				return new WP_Error( 'rest_cannot_create_term', __( 'You cannot create new terms.', 'polar-bear-seo-tool' ), array( 'status' => 403 ) );
			}
			$created = wp_insert_term( $name, $taxonomy );
			if ( is_wp_error( $created ) ) {
				return $created;
			}
			$ids[] = (int) $created['term_id'];
		}
		return array_values( array_unique( $ids ) );
	}
}
