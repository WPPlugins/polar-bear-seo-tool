<?php
/**
 * Structured data from the FAQ and How-to blocks in a post.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Schema;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * BlockSchema.
 */
final class BlockSchema {

	/**
	 * HTML allowed inside answers and step texts (what Google reads in FAQ answers).
	 */
	const ALLOWED_HTML = array(
		'a'      => array( 'href' => true ),
		'br'     => array(),
		'p'      => array(),
		'b'      => array(),
		'strong' => array(),
		'i'      => array(),
		'em'     => array(),
		'ul'     => array(),
		'ol'     => array(),
		'li'     => array(),
		'h2'     => array(),
		'h3'     => array(),
		'h4'     => array(),
		'h5'     => array(),
		'h6'     => array(),
	);

	/**
	 * FAQ blocks read for schema: ours, and those left behind by Rank Math and Yoast.
	 */
	const FAQ_BLOCKS = array( 'pbseo/faq', 'rank-math/faq-block', 'yoast/faq-block' );

	/**
	 * How-to blocks read for schema.
	 */
	const HOWTO_BLOCKS = array( 'pbseo/howto', 'rank-math/howto-block', 'yoast/how-to-block' );

	/**
	 * Nodes for the blocks of a post.
	 *
	 * @param WP_Post  $post       Post.
	 * @param string   $url        Page URL.
	 * @param string[] $skip_types Types already present as custom schema.
	 * @return array[]
	 */
	public static function nodes( WP_Post $post, $url, array $skip_types = array() ) {
		// The content of a password-protected post must not appear in the page source.
		if ( post_password_required( $post ) || false === strpos( $post->post_content, '<!-- wp:' ) ) {
			return array();
		}
		$faq    = array();
		$howtos = array();
		foreach ( self::find( parse_blocks( $post->post_content ) ) as $block ) {
			$attrs = LegacyBlocks::normalize( $block['blockName'], (array) $block['attrs'] );
			if ( in_array( $block['blockName'], self::FAQ_BLOCKS, true ) ) {
				$faq = array_merge( $faq, self::questions( $attrs ) );
			} else {
				$node = self::howto( $attrs, $post, $url, count( $howtos ) );
				if ( $node ) {
					$howtos[] = $node;
				}
			}
		}

		$nodes = array();
		if ( $faq && ! in_array( 'FAQPage', $skip_types, true ) ) {
			$nodes[] = array(
				'@type'      => 'FAQPage',
				'@id'        => $url . '#faq',
				'isPartOf'   => array( '@id' => $url . '#webpage' ),
				'mainEntity' => $faq,
			);
		}
		if ( ! in_array( 'HowTo', $skip_types, true ) ) {
			$nodes = array_merge( $nodes, $howtos );
		}
		return $nodes;
	}

	/**
	 * FAQ and How-to blocks, including nested ones.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array[]
	 */
	private static function find( array $blocks ) {
		$out = array();
		foreach ( $blocks as $block ) {
			if ( in_array( $block['blockName'], self::FAQ_BLOCKS, true ) || in_array( $block['blockName'], self::HOWTO_BLOCKS, true ) ) {
				$out[] = $block;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$out = array_merge( $out, self::find( $block['innerBlocks'] ) );
			}
		}
		return $out;
	}

	/**
	 * Question nodes of a FAQ block.
	 *
	 * @param array $attrs Block attributes.
	 * @return array[]
	 */
	private static function questions( array $attrs ) {
		$out = array();
		foreach ( isset( $attrs['questions'] ) ? (array) $attrs['questions'] : array() as $item ) {
			$question = isset( $item['question'] ) ? self::text( $item['question'] ) : '';
			$answer   = isset( $item['answer'] ) ? trim( wp_kses( (string) $item['answer'], self::ALLOWED_HTML ) ) : '';
			if ( '' === $question || '' === $answer ) {
				continue;
			}
			$out[] = array(
				'@type'          => 'Question',
				'name'           => $question,
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $answer,
				),
			);
		}
		return $out;
	}

	/**
	 * HowTo node of a How-to block.
	 *
	 * @param array   $attrs Block attributes.
	 * @param WP_Post $post  Post.
	 * @param string  $url   Page URL.
	 * @param int     $index Number of How-to blocks before this one.
	 * @return array|null
	 */
	private static function howto( array $attrs, WP_Post $post, $url, $index ) {
		$steps = array();
		foreach ( isset( $attrs['steps'] ) ? (array) $attrs['steps'] : array() as $step ) {
			$name = isset( $step['title'] ) ? self::text( $step['title'] ) : '';
			$text = isset( $step['text'] ) ? self::text( $step['text'] ) : '';
			if ( '' === $name && '' === $text ) {
				continue;
			}
			$node = array(
				'@type' => 'HowToStep',
				'name'  => '' !== $name ? $name : wp_html_excerpt( $text, 80, '…' ),
				'text'  => '' !== $text ? $text : $name,
			);
			if ( ! empty( $step['id'] ) ) {
				$node['url'] = $url . '#step-' . sanitize_html_class( (string) $step['id'] );
			}
			if ( ! empty( $step['imageId'] ) ) {
				$image = wp_get_attachment_image_url( (int) $step['imageId'], 'large' );
				if ( $image ) {
					$node['image'] = $image;
				}
			} elseif ( ! empty( $step['imageUrl'] ) ) {
				$node['image'] = esc_url_raw( (string) $step['imageUrl'] );
			}
			$steps[] = $node;
		}
		if ( ! $steps ) {
			return null;
		}
		$node        = array(
			'@type'    => 'HowTo',
			'@id'      => $url . '#howto' . ( $index ? '-' . ( $index + 1 ) : '' ),
			'isPartOf' => array( '@id' => $url . '#webpage' ),
			'name'     => wp_strip_all_tags( get_the_title( $post ), true ),
			'step'     => $steps,
		);
		$description = isset( $attrs['description'] ) ? self::text( $attrs['description'] ) : '';
		if ( '' !== $description ) {
			$node['description'] = $description;
		}
		$hours   = isset( $attrs['hours'] ) ? absint( $attrs['hours'] ) : 0;
		$minutes = isset( $attrs['minutes'] ) ? absint( $attrs['minutes'] ) : 0;
		if ( $hours || $minutes ) {
			$node['totalTime'] = 'PT' . ( $hours ? $hours . 'H' : '' ) . ( $minutes ? $minutes . 'M' : '' );
		}
		return $node;
	}

	/**
	 * Plain text of rich text.
	 *
	 * @param mixed $html HTML.
	 * @return string
	 */
	private static function text( $html ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $html, true ), ENT_QUOTES, 'UTF-8' ) );
	}
}
