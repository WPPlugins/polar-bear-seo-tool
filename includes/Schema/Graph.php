<?php
/**
 * JSON-LD schema graph: one linked @graph per page.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Schema;

use PolarBear\SeoTool\Local\LocalSeo;
use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Meta\Context;
use PolarBear\SeoTool\Meta\Resolver;

defined( 'ABSPATH' ) || exit;

/**
 * Graph.
 */
final class Graph {

	/**
	 * Schema.org types that count as "the article" of a page.
	 */
	const ARTICLE_TYPES = array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle', 'ScholarlyArticle', 'Report' );

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hook() {
		if ( ! Settings::module_active( 'schema' ) ) {
			return;
		}
		add_action( 'wp_head', array( $this, 'output' ), 2 );
	}

	/**
	 * Prints the JSON-LD script.
	 *
	 * @return void
	 */
	public function output() {
		$graph = self::build( new Resolver( Context::current() ) );
		if ( ! $graph ) {
			return;
		}
		wp_print_inline_script_tag(
			(string) wp_json_encode(
				array(
					'@context' => 'https://schema.org',
					'@graph'   => $graph,
				),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
			),
			array(
				'type'  => 'application/ld+json',
				'class' => 'pbseo-schema',
			)
		);
	}

	/**
	 * Builds the list of graph nodes for a page.
	 *
	 * @param Resolver $resolver Resolver of the page.
	 * @return array[]
	 */
	public static function build( Resolver $resolver ) {
		$context = $resolver->context();
		$home    = home_url( '/' );
		$url     = $resolver->canonical();
		$url     = '' !== $url ? $url : $resolver->permalink();
		$url     = '' !== $url ? $url : $home;
		$nodes   = array();

		// Publisher: organization or person.
		$publisher = self::publisher( $home );
		$nodes[]   = $publisher;

		// Website.
		$website = array(
			'@type'      => 'WebSite',
			'@id'        => $home . '#website',
			'url'        => $home,
			'name'       => wp_strip_all_tags( get_bloginfo( 'name' ), true ),
			'publisher'  => array( '@id' => $publisher['@id'] ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		$tagline = wp_strip_all_tags( get_bloginfo( 'description' ), true );
		if ( '' !== $tagline ) {
			$website['description'] = $tagline;
		}
		if ( Settings::get( 'schema.website_search_action' ) ) {
			$website['potentialAction'] = array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => home_url( '/?s={search_term_string}' ),
				),
				'query-input' => 'required name=search_term_string',
			);
		}
		$nodes[] = $website;

		if ( 'not_found' === $context->type ) {
			return self::filter( $nodes, $context );
		}

		// Primary image.
		$image = $resolver->image();
		if ( $image ) {
			$image_node = array(
				'@type'      => 'ImageObject',
				'@id'        => $url . '#primaryimage',
				'url'        => $image['url'],
				'contentUrl' => $image['url'],
			);
			if ( $image['width'] && $image['height'] ) {
				$image_node['width']  = $image['width'];
				$image_node['height'] = $image['height'];
			}
			if ( '' !== $image['alt'] ) {
				$image_node['caption'] = $image['alt'];
			}
			$nodes[] = $image_node;
		}

		// Breadcrumbs.
		$crumbs = Breadcrumbs::trail( $context );
		if ( count( $crumbs ) > 1 ) {
			$items = array();
			foreach ( array_values( $crumbs ) as $index => $crumb ) {
				$item = array(
					'@type'    => 'ListItem',
					'position' => $index + 1,
					'name'     => $crumb['name'],
				);
				if ( '' !== $crumb['url'] ) {
					$item['item'] = $crumb['url'];
				}
				$items[] = $item;
			}
			$nodes[] = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $url . '#breadcrumb',
				'itemListElement' => $items,
			);
		}

		// Web page.
		$page = array(
			'@type'      => self::page_type( $context ),
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => $resolver->title(),
			'isPartOf'   => array( '@id' => $home . '#website' ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		if ( '' !== $resolver->description() ) {
			$page['description'] = $resolver->description();
		}
		if ( $image ) {
			$page['primaryImageOfPage'] = array( '@id' => $url . '#primaryimage' );
		}
		if ( count( $crumbs ) > 1 ) {
			$page['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
		}
		$post = $context->post();
		if ( $post ) {
			$page['datePublished'] = get_post_time( 'c', true, $post );
			$page['dateModified']  = get_post_modified_time( 'c', true, $post );
		}
		if ( 'front' === $context->type ) {
			$page['about'] = array( '@id' => $publisher['@id'] );
		}
		$nodes[] = $page;

		// Custom nodes stored on the object.
		$custom      = $post && post_password_required( $post ) ? array() : (array) $resolver->stored( 'schema' );
		$has_article = false;
		foreach ( $custom as $node ) {
			$types = (array) $node['@type'];
			if ( array_intersect( $types, self::ARTICLE_TYPES ) ) {
				$has_article = true;
			}
		}

		// Automatic article + author for posts.
		if ( $post && 'post' === $context->type && ! $has_article ) {
			$type = (string) Settings::post_type( $post->post_type )['schema'];
			if ( in_array( $type, self::ARTICLE_TYPES, true ) ) {
				$author_node = self::author( (int) $post->post_author, $home );
				$nodes[]     = $author_node;
				$nodes[]     = self::article( $type, $post, $resolver, $url, $publisher['@id'], $author_node['@id'], (bool) $image );
			}
		}

		$custom_types = array();
		foreach ( $custom as $node ) {
			$nodes[]      = self::link_custom( $node, $url, $publisher['@id'] );
			$custom_types = array_merge( $custom_types, (array) $node['@type'] );
		}

		// FAQ and How-to blocks in the content.
		if ( $post && 'post' === $context->type ) {
			$nodes = array_merge( $nodes, BlockSchema::nodes( $post, $url, $custom_types ) );
		}

		return self::filter( $nodes, $context );
	}

	/**
	 * Organization or person that represents the site.
	 *
	 * @param string $home Home URL.
	 * @return array
	 */
	private static function publisher( $home ) {
		$is_person = 'person' === Settings::get( 'general.entity_type' );
		$name      = (string) Settings::get( 'general.entity_name', '' );
		$name      = '' !== $name ? $name : wp_strip_all_tags( get_bloginfo( 'name' ), true );
		$node      = array(
			'@type' => $is_person ? array( 'Person', 'Organization' ) : 'Organization',
			'@id'   => $home . ( $is_person ? '#person' : '#organization' ),
			'name'  => $name,
			'url'   => $home,
		);
		$profiles  = array_values( array_filter( array_map( 'esc_url_raw', (array) Settings::get( 'general.social_profiles', array() ) ) ) );
		if ( $profiles ) {
			$node['sameAs'] = $profiles;
		}
		$logo_id = (int) Settings::get( 'general.entity_logo', 0 );
		if ( ! $logo_id ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
		}
		$logo = $logo_id ? wp_get_attachment_image_src( $logo_id, 'full' ) : false;
		if ( $logo ) {
			$node['logo']  = array(
				'@type'      => 'ImageObject',
				'@id'        => $home . '#logo',
				'url'        => $logo[0],
				'contentUrl' => $logo[0],
				'width'      => (int) $logo[1],
				'height'     => (int) $logo[2],
				'caption'    => $name,
			);
			$node['image'] = array( '@id' => $home . '#logo' );
		}
		if ( ! $is_person && Settings::module_active( 'local_seo' ) ) {
			$node = LocalSeo::extend( $node );
		}
		return $node;
	}

	/**
	 * Author node.
	 *
	 * @param int    $user_id User ID.
	 * @param string $home    Home URL.
	 * @return array
	 */
	private static function author( $user_id, $home ) {
		$url  = get_author_posts_url( $user_id );
		$node = array(
			'@type' => 'Person',
			'@id'   => $home . '#/schema/person/' . md5( (string) $user_id ),
			'name'  => get_the_author_meta( 'display_name', $user_id ),
			'url'   => $url,
		);
		$bio  = wp_strip_all_tags( (string) get_the_author_meta( 'description', $user_id ), true );
		if ( '' !== $bio ) {
			$node['description'] = $bio;
		}
		$same_as = array();
		foreach ( array( 'user_url', 'facebook', 'twitter', 'linkedin', 'instagram' ) as $field ) {
			$value = trim( (string) get_the_author_meta( $field, $user_id ) );
			if ( preg_match( '#^https?://#i', $value ) ) {
				$same_as[] = esc_url_raw( $value );
			}
		}
		if ( $same_as ) {
			$node['sameAs'] = $same_as;
		}
		$avatar = get_avatar_url( $user_id, array( 'size' => 256 ) );
		if ( $avatar ) {
			$node['image'] = array(
				'@type' => 'ImageObject',
				'url'   => $avatar,
			);
		}
		return $node;
	}

	/**
	 * Article node.
	 *
	 * @param string   $type      schema.org type.
	 * @param \WP_Post $post      Post.
	 * @param Resolver $resolver  Resolver.
	 * @param string   $url       Page URL.
	 * @param string   $publisher Publisher @id.
	 * @param string   $author    Author @id.
	 * @param bool     $has_image Whether a primary image node exists.
	 * @return array
	 */
	private static function article( $type, $post, Resolver $resolver, $url, $publisher, $author, $has_image ) {
		$text = wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ), true );
		$node = array(
			'@type'            => $type,
			'@id'              => $url . '#article',
			'headline'         => wp_strip_all_tags( get_the_title( $post ), true ),
			'description'      => $resolver->description(),
			'datePublished'    => get_post_time( 'c', true, $post ),
			'dateModified'     => get_post_modified_time( 'c', true, $post ),
			'author'           => array( '@id' => $author ),
			'publisher'        => array( '@id' => $publisher ),
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
			'isPartOf'         => array( '@id' => $url . '#webpage' ),
			'wordCount'        => count( preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) ),
			'inLanguage'       => get_bloginfo( 'language' ),
		);
		if ( $has_image ) {
			$node['image'] = array( '@id' => $url . '#primaryimage' );
		}
		$keywords = (array) $resolver->stored( 'focus_keywords' );
		$tags     = get_the_terms( $post, 'post_tag' );
		if ( is_array( $tags ) ) {
			$keywords = array_merge( $keywords, wp_list_pluck( $tags, 'name' ) );
		}
		if ( $keywords ) {
			$node['keywords'] = implode( ', ', array_unique( $keywords ) );
		}
		$categories = get_the_terms( $post, 'category' );
		if ( is_array( $categories ) ) {
			$node['articleSection'] = wp_list_pluck( $categories, 'name' );
		}
		if ( '' === $node['description'] ) {
			unset( $node['description'] );
		}
		return $node;
	}

	/**
	 * Gives a stored node an @id and links it to the page when it has neither.
	 *
	 * @param array  $node      Node.
	 * @param string $url       Page URL.
	 * @param string $publisher Publisher @id.
	 * @return array
	 */
	private static function link_custom( array $node, $url, $publisher ) {
		$types   = (array) $node['@type'];
		$primary = (string) reset( $types );
		if ( empty( $node['@id'] ) ) {
			$node['@id'] = $url . '#' . strtolower( preg_replace( '/[^A-Za-z0-9]/', '', $primary ) );
		}
		if ( array_intersect( $types, self::ARTICLE_TYPES ) ) {
			$node += array(
				'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				'publisher'        => array( '@id' => $publisher ),
			);
		} elseif ( ! isset( $node['isPartOf'] ) && ! isset( $node['mainEntityOfPage'] ) ) {
			$node['isPartOf'] = array( '@id' => $url . '#webpage' );
		}
		return $node;
	}

	/**
	 * WebPage subtype for the context.
	 *
	 * @param Context $context Context.
	 * @return string
	 */
	private static function page_type( Context $context ) {
		switch ( $context->type ) {
			case 'search':
				return 'SearchResultsPage';
			case 'user':
				return 'ProfilePage';
			case 'term':
			case 'blog':
			case 'post_type_archive':
			case 'date':
				return 'CollectionPage';
		}
		return 'WebPage';
	}

	/**
	 * Applies the public filter.
	 *
	 * @param array[] $nodes   Nodes.
	 * @param Context $context Context.
	 * @return array[]
	 */
	private static function filter( array $nodes, Context $context ) {
		/**
		 * Filters the schema graph nodes of a page.
		 *
		 * @param array[] $nodes   Graph nodes.
		 * @param Context $context Context.
		 */
		return array_values( array_filter( (array) apply_filters( 'pbseo_schema_graph', $nodes, $context ) ) );
	}
}
