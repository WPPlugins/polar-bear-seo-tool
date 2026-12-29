<?php
/**
 * Template variables engine: replaces %variable% placeholders.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Meta;

use PolarBear\SeoTool\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Variables.
 */
final class Variables {

	/**
	 * Variable names with a short description, for the UI and for MCP clients.
	 *
	 * @return array<string,string>
	 */
	public static function catalog() {
		return array(
			'sep'              => 'Separator from settings',
			'sitename'         => 'Site title',
			'sitedesc'         => 'Site tagline',
			'title'            => 'Title of the post, page, term or archive',
			'parent_title'     => 'Title of the parent page',
			'excerpt'          => 'Excerpt, or the start of the content when there is none',
			'excerpt_only'     => 'Excerpt only (empty when none)',
			'date'             => 'Publish date (site date format), or archive date',
			'modified'         => 'Last modified date',
			'category'         => 'Primary (or first) category',
			'categories'       => 'All categories, comma separated',
			'tag'              => 'First tag',
			'tags'             => 'All tags, comma separated',
			'term'             => 'Current term name',
			'term_description' => 'Current term description',
			'search_query'     => 'Search query',
			'name'             => 'Author display name',
			'user_description' => 'Author biographical info',
			'currentyear'      => 'Current year',
			'currentmonth'     => 'Current month name',
			'currentday'       => 'Current day of month',
			'currentdate'      => 'Current date',
			'page'             => '"Page X of Y" on paginated views, empty otherwise',
			'pagenumber'       => 'Current page number',
			'pagetotal'        => 'Total pages',
			'focuskw'          => 'Primary focus keyword',
			'pt_single'        => 'Post type singular name',
			'pt_plural'        => 'Post type plural name',
			'id'               => 'Post ID',
			'customfield(key)' => 'Value of a custom field',
			'customterm(tax)'  => 'Terms of a taxonomy, comma separated',
		);
	}

	/**
	 * Replaces every variable in a template.
	 *
	 * @param string  $template Template text.
	 * @param Context $context  What the text is for.
	 * @return string
	 */
	public static function replace( $template, Context $context ) {
		$template = (string) $template;
		if ( false === strpos( $template, '%' ) ) {
			return self::tidy( $template );
		}

		$result = preg_replace_callback(
			'/%([a-z_]+)(?:\(([^)%]*)\))?%/',
			static function ( $matches ) use ( $context ) {
				$value = self::value( $matches[1], isset( $matches[2] ) ? $matches[2] : '', $context );
				return null === $value ? $matches[0] : $value;
			},
			$template
		);

		return self::tidy( (string) $result );
	}

	/**
	 * Resolves one variable. Returns null for unknown variables (left untouched).
	 *
	 * @param string  $name     Variable name.
	 * @param string  $argument Argument inside parentheses.
	 * @param Context $context  Context.
	 * @return string|null
	 */
	private static function value( $name, $argument, Context $context ) {
		$post = $context->post();
		$term = $context->term();
		$user = $context->user();

		switch ( $name ) {
			case 'sep':
				return (string) Settings::get( 'general.separator', '-' );
			case 'sitename':
				return wp_strip_all_tags( get_bloginfo( 'name' ), true );
			case 'sitedesc':
				return wp_strip_all_tags( get_bloginfo( 'description' ), true );
			case 'title':
				return self::title( $context );
			case 'parent_title':
				return ( $post && $post->post_parent ) ? get_the_title( $post->post_parent ) : '';
			case 'excerpt':
				return $post ? self::excerpt( $post, true ) : '';
			case 'excerpt_only':
				return $post ? self::excerpt( $post, false ) : '';
			case 'date':
				if ( $post ) {
					return get_the_date( '', $post );
				}
				return 'date' === $context->type ? self::archive_date() : '';
			case 'modified':
				return $post ? get_the_modified_date( '', $post ) : '';
			case 'category':
				return $post ? self::primary_category( $post ) : '';
			case 'categories':
				return $post ? self::term_list( $post, 'category', 0 ) : '';
			case 'tag':
				return $post ? self::term_list( $post, 'post_tag', 1 ) : '';
			case 'tags':
				return $post ? self::term_list( $post, 'post_tag', 0 ) : '';
			case 'customterm':
				return ( $post && taxonomy_exists( $argument ) ) ? self::term_list( $post, $argument, 0 ) : '';
			case 'term':
				return $term ? $term->name : '';
			case 'term_description':
				return $term ? self::clean( term_description( $term ) ) : '';
			case 'search_query':
				return 'search' === $context->type ? get_search_query( false ) : '';
			case 'name':
				if ( $user ) {
					return $user->display_name;
				}
				return $post ? get_the_author_meta( 'display_name', (int) $post->post_author ) : '';
			case 'user_description':
				$author_id = $user ? $user->ID : ( $post ? (int) $post->post_author : 0 );
				return $author_id ? self::clean( get_the_author_meta( 'description', $author_id ) ) : '';
			case 'currentyear':
				return wp_date( 'Y' );
			case 'currentmonth':
				return wp_date( 'F' );
			case 'currentday':
				return wp_date( 'j' );
			case 'currentdate':
				return wp_date( (string) get_option( 'date_format' ) );
			case 'page':
				if ( $context->page < 2 ) {
					return '';
				}
				/* translators: 1: current page number, 2: total pages. */
				return sprintf( __( 'Page %1$d of %2$d', 'polar-bear-seo-tool' ), $context->page, max( $context->page, $context->pages ) );
			case 'pagenumber':
				return (string) $context->page;
			case 'pagetotal':
				return (string) max( $context->page, $context->pages );
			case 'focuskw':
				return self::focus_keyword( $context );
			case 'pt_single':
			case 'pt_plural':
				$object = get_post_type_object( $post ? $post->post_type : $context->post_type );
				if ( ! $object ) {
					return '';
				}
				return 'pt_single' === $name ? $object->labels->singular_name : $object->labels->name;
			case 'id':
				return $post ? (string) $post->ID : '';
			case 'customfield':
				if ( ! $post || '' === $argument || is_protected_meta( $argument, 'post' ) ) {
					return '';
				}
				$value = get_post_meta( $post->ID, $argument, true );
				return is_scalar( $value ) ? self::clean( (string) $value ) : '';
		}

		/**
		 * Filters the value of a custom template variable.
		 *
		 * Return a string to handle the variable, or null to leave it untouched.
		 *
		 * @param string|null $value    Value.
		 * @param string      $name     Variable name.
		 * @param string      $argument Argument inside parentheses.
		 * @param Context     $context  Context.
		 */
		$value = apply_filters( 'pbseo_variable', null, $name, $argument, $context );
		return null === $value ? null : (string) $value;
	}

	/**
	 * Title of the current object or archive.
	 *
	 * @param Context $context Context.
	 * @return string
	 */
	private static function title( Context $context ) {
		if ( $context->post() ) {
			return self::clean( get_the_title( $context->post() ) );
		}
		if ( $context->term() ) {
			return $context->term()->name;
		}
		if ( $context->user() ) {
			return $context->user()->display_name;
		}
		switch ( $context->type ) {
			case 'post_type_archive':
				$object = get_post_type_object( $context->post_type );
				return $object ? $object->labels->name : '';
			case 'date':
				return self::archive_date();
			case 'search':
				/* translators: %s: search query. */
				return sprintf( __( 'Search results for "%s"', 'polar-bear-seo-tool' ), get_search_query( false ) );
			case 'not_found':
				return __( 'Page not found', 'polar-bear-seo-tool' );
		}
		return '';
	}

	/**
	 * Excerpt or generated summary (≈ 156 characters, word-safe).
	 *
	 * @param \WP_Post $post     Post.
	 * @param bool     $generate Generate from content when there is no excerpt.
	 * @return string
	 */
	private static function excerpt( $post, $generate ) {
		if ( post_password_required( $post ) ) {
			return '';
		}
		$text = (string) $post->post_excerpt;
		if ( '' === trim( $text ) ) {
			if ( ! $generate ) {
				return '';
			}
			$text = excerpt_remove_blocks( strip_shortcodes( (string) $post->post_content ) );
		}
		return self::truncate( self::clean( $text ), 156 );
	}

	/**
	 * Truncates at a word boundary without breaking multibyte characters.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Maximum characters.
	 * @return string
	 */
	public static function truncate( $text, $limit ) {
		if ( mb_strlen( $text ) <= $limit ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $limit + 1 );
		$space = mb_strrpos( $cut, ' ' );
		if ( false !== $space && $space > $limit * 0.6 ) {
			$cut = mb_substr( $cut, 0, $space );
		} else {
			$cut = mb_substr( $cut, 0, $limit );
		}
		// Multibyte-safe trim of trailing punctuation (rtrim() works on bytes).
		return (string) preg_replace( '/[\s.,;:،؛\-]+$/u', '', $cut ) . '…';
	}

	/**
	 * Primary category name (falls back to the first category).
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function primary_category( $post ) {
		$primary = (int) Repository::field( 'post', $post->ID, 'primary_term' );
		if ( $primary ) {
			$term = get_term( $primary );
			if ( $term && ! is_wp_error( $term ) ) {
				return $term->name;
			}
		}
		return self::term_list( $post, 'category', 1 );
	}

	/**
	 * Comma-separated term names.
	 *
	 * @param \WP_Post $post     Post.
	 * @param string   $taxonomy Taxonomy.
	 * @param int      $limit    Max terms, 0 = all.
	 * @return string
	 */
	private static function term_list( $post, $taxonomy, $limit ) {
		$terms = get_the_terms( $post, $taxonomy );
		if ( ! is_array( $terms ) ) {
			return '';
		}
		$names = wp_list_pluck( $terms, 'name' );
		if ( $limit > 0 ) {
			$names = array_slice( $names, 0, $limit );
		}
		return implode( ', ', $names );
	}

	/**
	 * Primary focus keyword of the current object.
	 *
	 * @param Context $context Context.
	 * @return string
	 */
	private static function focus_keyword( Context $context ) {
		$type = $context->meta_type();
		if ( '' === $type ) {
			return '';
		}
		$keywords = (array) Repository::field( $type, $context->object_id(), 'focus_keywords' );
		return $keywords ? (string) reset( $keywords ) : '';
	}

	/**
	 * Human date of a date archive.
	 *
	 * @return string
	 */
	private static function archive_date() {
		if ( is_day() ) {
			return get_the_date();
		}
		if ( is_month() ) {
			return get_the_date( 'F Y' );
		}
		if ( is_year() ) {
			return get_the_date( 'Y' );
		}
		return '';
	}

	/**
	 * Strips tags and collapses whitespace.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function clean( $text ) {
		$text = wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, get_bloginfo( 'charset' ) ), true );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Removes double spaces and separators left dangling by empty variables.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function tidy( $text ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		$sep  = trim( (string) Settings::get( 'general.separator', '-' ) );
		if ( '' !== $sep ) {
			$quoted = preg_quote( $sep, '/' );
			// Collapse repeated separators ("a - - b") and trim them from the edges.
			$text = (string) preg_replace( '/(' . $quoted . ')(\s*' . $quoted . ')+/u', '$1', $text );
			$text = (string) preg_replace( '/^(\s*' . $quoted . '\s*)+|(\s*' . $quoted . '\s*)+$/u', '', $text );
		}
		return trim( $text );
	}
}
