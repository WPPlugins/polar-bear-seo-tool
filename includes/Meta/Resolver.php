<?php
/**
 * Resolves the final SEO values of a context: per-object values first,
 * then the matching template from settings, then sensible fallbacks.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Meta;

use PolarBear\SeoTool\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Resolver.
 */
final class Resolver {

	/**
	 * Context being resolved.
	 *
	 * @var Context
	 */
	private $context;

	/**
	 * Stored per-object fields (empty for archives without an object).
	 *
	 * @var array
	 */
	private $fields;

	/**
	 * Memoized results.
	 *
	 * @var array
	 */
	private $memo = array();

	/**
	 * Constructor.
	 *
	 * @param Context $context Context.
	 */
	public function __construct( Context $context ) {
		$this->context = $context;
		$type          = $context->meta_type();
		$this->fields  = '' === $type ? array() : Repository::get( $type, $context->object_id() );
	}

	/**
	 * A stored field value, or its empty value.
	 *
	 * @param string $field Field.
	 * @return mixed
	 */
	public function stored( $field ) {
		return array_key_exists( $field, $this->fields ) ? $this->fields[ $field ] : Fields::empty_value( $field );
	}

	/**
	 * Final document title.
	 *
	 * @return string
	 */
	public function title() {
		if ( ! isset( $this->memo['title'] ) ) {
			$template = (string) $this->stored( 'title' );
			$template = '' !== $template ? $template : $this->template( 'title' );
			$title    = Variables::replace( $template, $this->context );
			if ( '' === $title ) {
				$title = Variables::replace( '%title% %sep% %sitename%', $this->context );
			}
			/**
			 * Filters the final SEO title.
			 *
			 * @param string  $title   Title.
			 * @param Context $context Context.
			 */
			$this->memo['title'] = (string) apply_filters( 'pbseo_title', $title, $this->context );
		}
		return $this->memo['title'];
	}

	/**
	 * Final meta description (may be empty).
	 *
	 * @return string
	 */
	public function description() {
		if ( ! isset( $this->memo['description'] ) ) {
			$template    = (string) $this->stored( 'description' );
			$template    = '' !== $template ? $template : $this->template( 'description' );
			$description = Variables::replace( $template, $this->context );
			/**
			 * Filters the final meta description.
			 *
			 * @param string  $description Description.
			 * @param Context $context     Context.
			 */
			$this->memo['description'] = (string) apply_filters( 'pbseo_description', $description, $this->context );
		}
		return $this->memo['description'];
	}

	/**
	 * Final robots directives as name => value (true for flags).
	 *
	 * @return array<string,bool|string>
	 */
	public function robots() {
		if ( isset( $this->memo['robots'] ) ) {
			return $this->memo['robots'];
		}
		$flags = $this->stored( 'robots_custom' ) ? (array) $this->stored( 'robots' ) : $this->default_robots();

		// Rules that always apply.
		$post = $this->context->post();
		if ( $post && post_password_required( $post ) && Settings::get( 'titles.noindex_password' ) ) {
			$flags[] = 'noindex';
		}
		if ( $this->context->page > 1 && Settings::get( 'titles.noindex_paginated' ) ) {
			$flags[] = 'noindex';
		}
		if ( in_array( $this->context->type, array( 'search', 'not_found' ), true ) ) {
			$flags[] = 'noindex';
		}

		$flags  = array_unique( $flags );
		$robots = array(
			'index'  => ! in_array( 'noindex', $flags, true ),
			'follow' => ! in_array( 'nofollow', $flags, true ),
		);
		foreach ( array( 'noarchive', 'nosnippet', 'noimageindex' ) as $flag ) {
			if ( in_array( $flag, $flags, true ) ) {
				$robots[ $flag ] = true;
			}
		}
		if ( $robots['index'] && empty( $robots['nosnippet'] ) ) {
			$snippet = $this->stored( 'max_snippet' );
			$image   = $this->stored( 'max_image_preview' );
			$video   = $this->stored( 'max_video_preview' );

			$robots['max-snippet']       = (string) ( null === $snippet ? (int) Settings::get( 'titles.max_snippet', -1 ) : $snippet );
			$robots['max-image-preview'] = '' === $image ? (string) Settings::get( 'titles.max_image_preview', 'large' ) : $image;
			$robots['max-video-preview'] = (string) ( null === $video ? (int) Settings::get( 'titles.max_video_preview', -1 ) : $video );
		}

		/**
		 * Filters the final robots directives.
		 *
		 * @param array   $robots  Directive => true|string.
		 * @param Context $context Context.
		 */
		$this->memo['robots'] = (array) apply_filters( 'pbseo_robots', $robots, $this->context );
		return $this->memo['robots'];
	}

	/**
	 * Canonical URL, or '' when the page should not have one (e.g. noindex, 404).
	 *
	 * @return string
	 */
	public function canonical() {
		if ( isset( $this->memo['canonical'] ) ) {
			return $this->memo['canonical'];
		}
		$url    = (string) $this->stored( 'canonical' );
		$robots = $this->robots();
		if ( '' === $url && $robots['index'] ) {
			$url = $this->permalink();
		}
		/**
		 * Filters the canonical URL.
		 *
		 * @param string  $url     URL.
		 * @param Context $context Context.
		 */
		$this->memo['canonical'] = (string) apply_filters( 'pbseo_canonical', $url, $this->context );
		return $this->memo['canonical'];
	}

	/**
	 * Own URL of the context, including the page number.
	 *
	 * @return string
	 */
	public function permalink() {
		$context = $this->context;
		$url     = '';
		switch ( $context->type ) {
			case 'front':
				$url = home_url( '/' );
				break;
			case 'blog':
			case 'post':
				$url = $context->post() ? (string) get_permalink( $context->post() ) : '';
				break;
			case 'term':
				$link = get_term_link( $context->term() );
				$url  = is_wp_error( $link ) ? '' : $link;
				break;
			case 'user':
				$url = get_author_posts_url( $context->user()->ID );
				break;
			case 'post_type_archive':
				$url = (string) get_post_type_archive_link( $context->post_type );
				break;
			case 'date':
				$url = $this->date_archive_url();
				break;
		}
		if ( '' !== $url && $context->page > 1 ) {
			if ( 'post' === $context->type ) {
				$url = trailingslashit( $url ) . user_trailingslashit( (string) $context->page, 'single_paged' );
			} else {
				$url = (string) get_pagenum_link( $context->page, false );
			}
		}
		return $url;
	}

	/**
	 * Social (Open Graph + Twitter) values.
	 *
	 * @return array{og_title:string,og_description:string,og_image:array,twitter_title:string,twitter_description:string,twitter_image:string,twitter_card:string}
	 */
	public function social() {
		if ( isset( $this->memo['social'] ) ) {
			return $this->memo['social'];
		}
		$og_title = Variables::replace( (string) $this->stored( 'og_title' ), $this->context );
		$og_title = '' !== $og_title ? $og_title : $this->title();
		$og_desc  = Variables::replace( (string) $this->stored( 'og_description' ), $this->context );
		$og_desc  = '' !== $og_desc ? $og_desc : $this->description();
		$image    = $this->image();

		$tw_title = Variables::replace( (string) $this->stored( 'twitter_title' ), $this->context );
		$tw_desc  = Variables::replace( (string) $this->stored( 'twitter_description' ), $this->context );
		$tw_image = (string) $this->stored( 'twitter_image' );
		$card     = (string) $this->stored( 'twitter_card' );

		$this->memo['social'] = array(
			'og_title'            => $og_title,
			'og_description'      => $og_desc,
			'og_image'            => $image,
			'twitter_title'       => '' !== $tw_title ? $tw_title : $og_title,
			'twitter_description' => '' !== $tw_desc ? $tw_desc : $og_desc,
			'twitter_image'       => '' !== $tw_image ? $tw_image : ( $image ? $image['url'] : '' ),
			'twitter_card'        => '' !== $card ? $card : (string) Settings::get( 'general.twitter_card', 'summary_large_image' ),
		);
		return $this->memo['social'];
	}

	/**
	 * Main image: explicit OG image, featured image, first content image, site default.
	 *
	 * @return array{url:string,width:int,height:int,alt:string,type:string,id:int}|array{}
	 */
	public function image() {
		if ( isset( $this->memo['image'] ) ) {
			return $this->memo['image'];
		}
		$image = array();
		$id    = (int) $this->stored( 'og_image_id' );
		$url   = (string) $this->stored( 'og_image' );
		$post  = $this->context->post();

		if ( ! $id && '' === $url && $post && has_post_thumbnail( $post ) ) {
			$id = (int) get_post_thumbnail_id( $post );
		}
		if ( ! $id && '' === $url && $post && ! post_password_required( $post ) && preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', (string) $post->post_content, $m ) ) {
			$url = $m[1];
			$id  = (int) attachment_url_to_postid( $url );
		}
		if ( ! $id && '' === $url ) {
			$id = (int) Settings::get( 'general.default_image', 0 );
		}

		if ( $id ) {
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( $src ) {
				$image = array(
					'id'     => $id,
					'url'    => $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
					'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
					'type'   => (string) get_post_mime_type( $id ),
				);
			}
		} elseif ( '' !== $url ) {
			$filetype = wp_check_filetype( (string) wp_parse_url( $url, PHP_URL_PATH ) );
			$image    = array(
				'id'     => 0,
				'url'    => $url,
				'width'  => 0,
				'height' => 0,
				'alt'    => '',
				'type'   => (string) $filetype['type'],
			);
		}
		$this->memo['image'] = $image;
		return $image;
	}

	/**
	 * The context being resolved.
	 *
	 * @return Context
	 */
	public function context() {
		return $this->context;
	}

	/**
	 * Settings template for a key (title|description) of the current context type.
	 *
	 * @param string $key title|description.
	 * @return string
	 */
	private function template( $key ) {
		$context = $this->context;
		switch ( $context->type ) {
			case 'front':
				return (string) Settings::get( 'titles.home_' . $key, '' );
			case 'blog':
			case 'post':
				$post = $context->post();
				return $post ? (string) Settings::post_type( $post->post_type )[ $key ] : '';
			case 'term':
				return (string) Settings::taxonomy( $context->term()->taxonomy )[ $key ];
			case 'user':
				return (string) Settings::get( 'titles.author_' . $key, '' );
			case 'post_type_archive':
				return 'title' === $key ? (string) Settings::post_type( $context->post_type )['archive_title'] : '';
			case 'date':
				return 'title' === $key ? (string) Settings::get( 'titles.date_title', '' ) : '';
			case 'search':
				return 'title' === $key ? (string) Settings::get( 'titles.search_title', '' ) : '';
			case 'not_found':
				return 'title' === $key ? (string) Settings::get( 'titles.not_found_title', '' ) : '';
		}
		return 'title' === $key ? '%title% %sep% %sitename%' : '';
	}

	/**
	 * Default robots flags of the current context type.
	 *
	 * @return string[]
	 */
	private function default_robots() {
		$context = $this->context;
		switch ( $context->type ) {
			case 'front':
				return (array) Settings::get( 'titles.home_robots', array() );
			case 'blog':
			case 'post':
				$post = $context->post();
				return $post ? (array) Settings::post_type( $post->post_type )['robots'] : array();
			case 'term':
				$term  = $context->term();
				$flags = (array) Settings::taxonomy( $term->taxonomy )['robots'];
				if ( 0 === (int) $term->count && Settings::get( 'titles.noindex_empty_terms' ) ) {
					$flags[] = 'noindex';
				}
				return $flags;
			case 'user':
				return Settings::get( 'titles.author_noindex' ) ? array( 'noindex' ) : array();
			case 'date':
				return Settings::get( 'titles.date_noindex' ) ? array( 'noindex' ) : array();
			case 'search':
				return Settings::get( 'titles.noindex_search' ) ? array( 'noindex' ) : array();
		}
		return array();
	}

	/**
	 * URL of the current date archive.
	 *
	 * @return string
	 */
	private function date_archive_url() {
		$year  = (int) get_query_var( 'year' );
		$month = (int) get_query_var( 'monthnum' );
		$day   = (int) get_query_var( 'day' );
		if ( $day ) {
			return (string) get_day_link( $year, $month, $day );
		}
		if ( $month ) {
			return (string) get_month_link( $year, $month );
		}
		return $year ? (string) get_year_link( $year ) : '';
	}
}
