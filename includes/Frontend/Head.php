<?php
/**
 * Front-end <head> output: title, description, robots, canonical, social, verification.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Frontend;

use PolarBear\SeoTool\Core\Brand;
use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Meta\Context;
use PolarBear\SeoTool\Meta\Resolver;

defined( 'ABSPATH' ) || exit;

/**
 * Head.
 */
final class Head {

	/**
	 * Resolver of the current request (built lazily after the query runs).
	 *
	 * @var Resolver|null
	 */
	private $resolver = null;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hook() {
		add_filter( 'pre_get_document_title', array( $this, 'filter_title' ), 15 );
		add_filter( 'wp_robots', array( $this, 'filter_robots' ), 20 );
		remove_action( 'wp_head', 'rel_canonical' );
		add_action( 'wp_head', array( $this, 'output' ), 1 );
	}

	/**
	 * Lazily builds the resolver of the current request.
	 *
	 * @return Resolver
	 */
	public function resolver() {
		if ( null === $this->resolver ) {
			$this->resolver = new Resolver( Context::current() );
		}
		return $this->resolver;
	}

	/**
	 * Replaces the document title.
	 *
	 * @param string $title Title computed so far.
	 * @return string
	 */
	public function filter_title( $title ) {
		if ( is_feed() ) {
			return $title;
		}
		$ours = $this->resolver()->title();
		return '' !== $ours ? esc_html( $ours ) : $title;
	}

	/**
	 * Fills core's robots meta tag (WordPress prints it).
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public function filter_robots( array $robots ) {
		// When the site discourages search engines, core already outputs noindex; leave it.
		if ( ! get_option( 'blog_public' ) ) {
			return $robots;
		}
		unset( $robots['noindex'], $robots['nofollow'], $robots['follow'], $robots['index'], $robots['max-image-preview'] );
		foreach ( $this->resolver()->robots() as $name => $value ) {
			if ( 'index' === $name ) {
				$robots[ $value ? 'index' : 'noindex' ] = true;
			} elseif ( 'follow' === $name ) {
				$robots[ $value ? 'follow' : 'nofollow' ] = true;
			} else {
				$robots[ $name ] = $value;
			}
		}
		return $robots;
	}

	/**
	 * Prints our tags at the top of <head>.
	 *
	 * @return void
	 */
	public function output() {
		$resolver = $this->resolver();

		$comment = Brand::get()['html_comment'];
		if ( $comment ) {
			echo "\n<!-- Polar Bear SEO Tool -->\n";
		}

		$description = $resolver->description();
		if ( '' !== $description ) {
			self::meta( 'name', 'description', $description );
		}

		$canonical = $resolver->canonical();
		if ( '' !== $canonical ) {
			printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $canonical ) );
		}
		$this->pagination_links();
		$this->open_graph();
		$this->twitter();
		$this->verification();

		if ( $comment ) {
			echo "<!-- /Polar Bear SEO Tool -->\n\n";
		}
	}

	/**
	 * Prints rel prev/next on paginated archives.
	 *
	 * @return void
	 */
	private function pagination_links() {
		$context = $this->resolver()->context();
		if ( is_singular() || $context->pages < 2 ) {
			return;
		}
		if ( $context->page > 1 ) {
			printf( '<link rel="prev" href="%s" />' . "\n", esc_url( get_pagenum_link( $context->page - 1, false ) ) );
		}
		if ( $context->page < $context->pages ) {
			printf( '<link rel="next" href="%s" />' . "\n", esc_url( get_pagenum_link( $context->page + 1, false ) ) );
		}
	}

	/**
	 * Prints Open Graph tags.
	 *
	 * @return void
	 */
	private function open_graph() {
		$resolver = $this->resolver();
		$context  = $resolver->context();
		$social   = $resolver->social();
		$post     = $context->post();
		$is_post  = 'post' === $context->type && $post;

		self::meta( 'property', 'og:locale', get_locale() );
		self::meta( 'property', 'og:type', $is_post && 'page' !== $post->post_type ? 'article' : ( 'user' === $context->type ? 'profile' : 'website' ) );
		self::meta( 'property', 'og:title', $social['og_title'] );
		if ( '' !== $social['og_description'] ) {
			self::meta( 'property', 'og:description', $social['og_description'] );
		}
		$url = $resolver->canonical();
		if ( '' === $url ) {
			$url = $resolver->permalink();
		}
		if ( '' !== $url ) {
			self::meta( 'property', 'og:url', $url, true );
		}
		self::meta( 'property', 'og:site_name', wp_strip_all_tags( get_bloginfo( 'name' ), true ) );

		$app_id = (string) Settings::get( 'general.facebook_app_id', '' );
		if ( '' !== $app_id ) {
			self::meta( 'property', 'fb:app_id', $app_id );
		}

		if ( $is_post ) {
			if ( 'page' !== $post->post_type ) {
				self::meta( 'property', 'article:published_time', get_post_time( 'c', true, $post ) );
				self::meta( 'property', 'article:modified_time', get_post_modified_time( 'c', true, $post ) );
				foreach ( self::post_terms( $post, 'post_tag' ) as $tag ) {
					self::meta( 'property', 'article:tag', $tag );
				}
				$sections = self::post_terms( $post, 'category' );
				if ( $sections ) {
					self::meta( 'property', 'article:section', reset( $sections ) );
				}
			}
			self::meta( 'property', 'og:updated_time', get_post_modified_time( 'c', true, $post ) );
		}

		$image = $social['og_image'];
		if ( $image ) {
			self::meta( 'property', 'og:image', $image['url'], true );
			if ( 0 === strpos( $image['url'], 'https://' ) ) {
				self::meta( 'property', 'og:image:secure_url', $image['url'], true );
			}
			if ( $image['width'] && $image['height'] ) {
				self::meta( 'property', 'og:image:width', (string) $image['width'] );
				self::meta( 'property', 'og:image:height', (string) $image['height'] );
			}
			if ( '' !== $image['alt'] ) {
				self::meta( 'property', 'og:image:alt', $image['alt'] );
			}
			if ( '' !== $image['type'] ) {
				self::meta( 'property', 'og:image:type', $image['type'] );
			}
		}
	}

	/**
	 * Prints X/Twitter card tags.
	 *
	 * @return void
	 */
	private function twitter() {
		$resolver = $this->resolver();
		$social   = $resolver->social();
		$post     = $resolver->context()->post();

		self::meta( 'name', 'twitter:card', $social['twitter_card'] );
		self::meta( 'name', 'twitter:title', $social['twitter_title'] );
		if ( '' !== $social['twitter_description'] ) {
			self::meta( 'name', 'twitter:description', $social['twitter_description'] );
		}
		if ( '' !== $social['twitter_image'] ) {
			self::meta( 'name', 'twitter:image', $social['twitter_image'], true );
		}
		$site = self::twitter_handle( (string) Settings::get( 'general.twitter_site', '' ) );
		if ( '' !== $site ) {
			self::meta( 'name', 'twitter:site', $site );
		}
		if ( $post && 'post' === $resolver->context()->type && 'page' !== $post->post_type ) {
			$creator = self::twitter_handle( (string) get_the_author_meta( 'twitter', (int) $post->post_author ) );
			if ( '' !== $creator ) {
				self::meta( 'name', 'twitter:creator', $creator );
			}
			self::meta( 'name', 'twitter:label1', __( 'Written by', 'polar-bear-seo-tool' ) );
			self::meta( 'name', 'twitter:data1', get_the_author_meta( 'display_name', (int) $post->post_author ) );
			self::meta( 'name', 'twitter:label2', __( 'Time to read', 'polar-bear-seo-tool' ) );
			/* translators: %d: minutes. */
			self::meta( 'name', 'twitter:data2', sprintf( _n( '%d minute', '%d minutes', self::reading_minutes( $post ), 'polar-bear-seo-tool' ), self::reading_minutes( $post ) ) );
		}
	}

	/**
	 * Prints search engine verification tags (front page only).
	 *
	 * @return void
	 */
	private function verification() {
		if ( ! is_front_page() ) {
			return;
		}
		$names = array(
			'google'    => 'google-site-verification',
			'bing'      => 'msvalidate.01',
			'baidu'     => 'baidu-site-verification',
			'yandex'    => 'yandex-verification',
			'pinterest' => 'p:domain_verify',
			'norton'    => 'norton-safeweb-site-verification',
		);
		$codes = (array) Settings::get( 'general.verification', array() );
		foreach ( $names as $key => $name ) {
			if ( ! empty( $codes[ $key ] ) ) {
				self::meta( 'name', $name, (string) $codes[ $key ] );
			}
		}
	}

	/**
	 * Prints one meta tag.
	 *
	 * @param string $attribute name|property.
	 * @param string $key       Attribute value.
	 * @param string $content   Content.
	 * @param bool   $is_url    Escape as URL.
	 * @return void
	 */
	private static function meta( $attribute, $key, $content, $is_url = false ) {
		printf(
			'<meta %1$s="%2$s" content="%3$s" />' . "\n",
			esc_attr( $attribute ),
			esc_attr( $key ),
			$is_url ? esc_url( $content ) : esc_attr( $content )
		);
	}

	/**
	 * Names of a post's terms.
	 *
	 * @param \WP_Post $post     Post.
	 * @param string   $taxonomy Taxonomy.
	 * @return string[]
	 */
	private static function post_terms( $post, $taxonomy ) {
		$terms = get_the_terms( $post, $taxonomy );
		return is_array( $terms ) ? wp_list_pluck( $terms, 'name' ) : array();
	}

	/**
	 * Normalizes a Twitter handle or profile URL to "@handle".
	 *
	 * @param string $value Handle or URL.
	 * @return string
	 */
	private static function twitter_handle( $value ) {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		$value = (string) preg_replace( '#^https?://(www\.)?(twitter|x)\.com/#i', '', $value );
		return '@' . ltrim( trim( $value, '/' ), '@' );
	}

	/**
	 * Estimated reading time in minutes (200 words per minute).
	 *
	 * @param \WP_Post $post Post.
	 * @return int
	 */
	private static function reading_minutes( $post ) {
		$text  = wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ), true );
		$words = count( preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) );
		return max( 1, (int) ceil( $words / 200 ) );
	}
}
