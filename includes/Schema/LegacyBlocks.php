<?php
/**
 * FAQ and How-to blocks left behind by Rank Math and Yoast SEO.
 *
 * After a site switches to this plugin those blocks keep showing on the page
 * and keep their FAQPage / HowTo schema, so nothing is lost by switching.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Schema;

use WP_Block_Type_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * LegacyBlocks.
 */
final class LegacyBlocks {

	/**
	 * Registers render callbacks for Rank Math's dynamic blocks when Rank Math is gone.
	 * Yoast's blocks save their HTML in the post, so they need no callback.
	 */
	public static function hook() {
		add_action( 'init', array( self::class, 'register' ), 99 );
	}

	/**
	 * Registers the missing block types.
	 */
	public static function register() {
		$registry = WP_Block_Type_Registry::get_instance();
		foreach ( array( 'rank-math/faq-block', 'rank-math/howto-block' ) as $name ) {
			if ( ! $registry->is_registered( $name ) ) {
				register_block_type(
					$name,
					array(
						'render_callback' => array( self::class, 'render' ),
						'uses_context'    => array(),
					)
				);
			}
		}
	}

	/**
	 * Renders a Rank Math block: the saved HTML when there is any, else markup built from its attributes.
	 *
	 * @param array     $attributes Attributes.
	 * @param string    $content    Saved HTML.
	 * @param \WP_Block $block     Block.
	 * @return string
	 */
	public static function render( $attributes, $content = '', $block = null ) {
		if ( '' !== trim( wp_strip_all_tags( (string) $content ) ) ) {
			return wp_kses_post( (string) $content );
		}
		$name  = $block && isset( $block->name ) ? $block->name : 'rank-math/faq-block';
		$attrs = self::normalize( $name, (array) $attributes );
		if ( 'rank-math/faq-block' === $name ) {
			$tag   = self::heading_tag( isset( $attributes['titleWrapper'] ) ? $attributes['titleWrapper'] : 'h3' );
			$items = '';
			foreach ( $attrs['questions'] as $item ) {
				$items .= '<div class="rank-math-faq-item"><' . $tag . ' class="rank-math-question">' . wp_kses_post( $item['question'] ) . '</' . $tag . '><div class="rank-math-answer">' . wp_kses_post( wpautop( $item['answer'] ) ) . '</div></div>';
			}
			return $items ? '<div class="wp-block-rank-math-faq-block rank-math-block"><div class="rank-math-list">' . $items . '</div></div>' : '';
		}

		$tag   = self::heading_tag( isset( $attributes['titleWrapper'] ) ? $attributes['titleWrapper'] : 'h3' );
		$html  = $attrs['description'] ? '<div class="rank-math-howto-description">' . wp_kses_post( wpautop( $attrs['description'] ) ) . '</div>' : '';
		$steps = '';
		foreach ( $attrs['steps'] as $step ) {
			$image  = ! empty( $step['imageUrl'] ) ? '<img src="' . esc_url( $step['imageUrl'] ) . '" alt="" loading="lazy" />' : '';
			$steps .= '<li class="rank-math-step"><' . $tag . ' class="rank-math-step-title">' . wp_kses_post( $step['title'] ) . '</' . $tag . '><div class="rank-math-step-content">' . $image . wp_kses_post( wpautop( $step['text'] ) ) . '</div></li>';
		}
		if ( $steps ) {
			$html .= '<ol class="rank-math-steps">' . $steps . '</ol>';
		}
		return $html ? '<div class="wp-block-rank-math-howto-block rank-math-block">' . $html . '</div>' : '';
	}

	/**
	 * Attributes of any supported FAQ or How-to block in this plugin's shape:
	 * questions[{question, answer}], steps[{id, title, text, imageUrl}], description, hours, minutes.
	 *
	 * @param string $name  Block name.
	 * @param array  $attrs Attributes.
	 * @return array
	 */
	public static function normalize( $name, array $attrs ) {
		switch ( $name ) {
			case 'rank-math/faq-block':
				$questions = array();
				foreach ( self::items( $attrs, 'questions' ) as $item ) {
					if ( isset( $item['visible'] ) && ! $item['visible'] ) {
						continue;
					}
					$questions[] = array(
						'question' => self::string( $item, 'title' ),
						'answer'   => self::string( $item, 'content' ),
					);
				}
				return array( 'questions' => $questions );

			case 'yoast/faq-block':
				$questions = array();
				foreach ( self::items( $attrs, 'questions' ) as $item ) {
					$questions[] = array(
						'question' => self::string( $item, 'jsonQuestion' ),
						'answer'   => self::string( $item, 'jsonAnswer' ),
					);
				}
				return array( 'questions' => $questions );

			case 'rank-math/howto-block':
			case 'yoast/how-to-block':
				$yoast = 'yoast/how-to-block' === $name;
				$steps = array();
				foreach ( self::items( $attrs, 'steps' ) as $step ) {
					if ( isset( $step['visible'] ) && ! $step['visible'] ) {
						continue;
					}
					$steps[] = array(
						'id'       => self::string( $step, 'id' ),
						'title'    => self::string( $step, $yoast ? 'jsonName' : 'title' ),
						'text'     => self::string( $step, $yoast ? 'jsonText' : 'content' ),
						'imageUrl' => self::string( $step, 'imageUrl' ),
					);
				}
				$timed = ! empty( $attrs['hasDuration'] );
				return array(
					'steps'       => $steps,
					'description' => self::string( $attrs, $yoast ? 'jsonDescription' : 'description' ),
					'hours'       => $timed ? absint( isset( $attrs['days'] ) ? $attrs['days'] : 0 ) * 24 + absint( isset( $attrs['hours'] ) ? $attrs['hours'] : 0 ) : 0,
					'minutes'     => $timed ? absint( isset( $attrs['minutes'] ) ? $attrs['minutes'] : 0 ) : 0,
				);
		}
		return $attrs;
	}

	/**
	 * List attribute as an array of arrays.
	 *
	 * @param array  $attrs Attributes.
	 * @param string $key   Key.
	 * @return array[]
	 */
	private static function items( array $attrs, $key ) {
		return isset( $attrs[ $key ] ) && is_array( $attrs[ $key ] ) ? array_filter( $attrs[ $key ], 'is_array' ) : array();
	}

	/**
	 * String value of a key.
	 *
	 * @param array  $item Item.
	 * @param string $key  Key.
	 * @return string
	 */
	private static function string( array $item, $key ) {
		return isset( $item[ $key ] ) && is_scalar( $item[ $key ] ) ? (string) $item[ $key ] : '';
	}

	/**
	 * Safe heading tag.
	 *
	 * @param mixed $tag Tag.
	 * @return string
	 */
	private static function heading_tag( $tag ) {
		return in_array( $tag, array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ), true ) ? $tag : 'h3';
	}
}
