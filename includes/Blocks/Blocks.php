<?php
/**
 * Registers the blocks: FAQ, How-to, Table of contents, Breadcrumbs.
 *
 * FAQ, How-to and Table of contents save static HTML, so the content stays
 * readable if the plugin is ever removed. Breadcrumbs is rendered here,
 * because the trail depends on the page being viewed.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Blocks;

use PolarBear\SeoTool\Local\LocalSeo;
use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Meta\Context;
use PolarBear\SeoTool\Schema\Breadcrumbs;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks.
 */
final class Blocks {

	/**
	 * Block folders under blocks/.
	 */
	const NAMES = array( 'faq', 'howto', 'toc', 'breadcrumbs', 'business' );

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hook() {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Registers assets, blocks and the breadcrumbs shortcode.
	 *
	 * @return void
	 */
	public function register() {
		$asset_file = PBSEO_DIR . 'build/blocks.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;
		wp_register_script( 'pbseo-blocks', PBSEO_URL . 'build/blocks.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'pbseo-blocks', 'polar-bear-seo-tool' );
		wp_register_style( 'pbseo-blocks', PBSEO_URL . 'build/style-blocks.css', array(), $asset['version'] );
		wp_style_add_data( 'pbseo-blocks', 'rtl', 'replace' );
		wp_register_style( 'pbseo-blocks-editor', PBSEO_URL . 'build/blocks.css', array(), $asset['version'] );
		wp_style_add_data( 'pbseo-blocks-editor', 'rtl', 'replace' );

		foreach ( self::NAMES as $name ) {
			$args = array();
			if ( 'breadcrumbs' === $name ) {
				$args['render_callback'] = array( self::class, 'render_breadcrumbs' );
			} elseif ( 'business' === $name ) {
				$args['render_callback'] = array( LocalSeo::class, 'render_block' );
			}
			register_block_type( PBSEO_DIR . 'blocks/' . $name, $args );
		}

		add_shortcode( 'pbseo_breadcrumbs', array( self::class, 'shortcode' ) );
	}

	/**
	 * Shortcode `[pbseo_breadcrumbs separator="/"]` for themes and page builders.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'separator'    => '›',
				'show_current' => 'yes',
			),
			$atts,
			'pbseo_breadcrumbs'
		);
		wp_enqueue_style( 'pbseo-blocks' );
		return self::trail_html(
			(string) $atts['separator'],
			'no' !== $atts['show_current'],
			'class="pbseo-breadcrumbs"'
		);
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_breadcrumbs( $attributes ) {
		$separator = isset( $attributes['separator'] ) ? (string) $attributes['separator'] : '›';
		$current   = ! isset( $attributes['showCurrent'] ) || (bool) $attributes['showCurrent'];
		return self::trail_html( $separator, $current, get_block_wrapper_attributes( array( 'class' => 'pbseo-breadcrumbs' ) ) );
	}

	/**
	 * Breadcrumb markup for the current page.
	 *
	 * @param string $separator    Separator text.
	 * @param bool   $show_current Whether the last (current) item is shown.
	 * @param string $wrapper      Escaped wrapper attributes.
	 * @return string
	 */
	private static function trail_html( $separator, $show_current, $wrapper ) {
		if ( ! Settings::module_active( 'breadcrumbs' ) || is_admin() ) {
			return '';
		}
		$trail = Breadcrumbs::trail( Context::current() );
		if ( ! $show_current && count( $trail ) > 1 ) {
			array_pop( $trail );
		}
		if ( ! $trail ) {
			return '';
		}
		$last  = count( $trail ) - 1;
		$items = '';
		foreach ( array_values( $trail ) as $index => $crumb ) {
			$item = '';
			if ( $index > 0 ) {
				$item .= '<span class="pbseo-breadcrumbs__sep" aria-hidden="true">' . esc_html( mb_substr( $separator, 0, 5 ) ) . '</span>';
			}
			if ( ( $index === $last && $show_current ) || '' === $crumb['url'] ) {
				$item .= '<span aria-current="page">' . esc_html( $crumb['name'] ) . '</span>';
			} else {
				$item .= '<a href="' . esc_url( $crumb['url'] ) . '">' . esc_html( $crumb['name'] ) . '</a>';
			}
			$items .= '<li class="pbseo-breadcrumbs__item">' . $item . '</li>';
		}
		// $wrapper comes from get_block_wrapper_attributes() or a fixed string, both already escaped.
		return '<nav ' . $wrapper . ' aria-label="' . esc_attr__( 'Breadcrumbs', 'polar-bear-seo-tool' ) . '"><ol class="pbseo-breadcrumbs__list">' . $items . '</ol></nav>';
	}
}
