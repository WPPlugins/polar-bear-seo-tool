<?php
/**
 * Names shown for the plugin. Agencies can replace them (white label) through the
 * pbseo_brand filter; the Pro add-on does this from its settings.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Brand.
 */
final class Brand {

	/**
	 * Brand values: name (page title), menu (menu label), html_comment (bool: mark our tags in <head>).
	 *
	 * @return array{name:string,menu:string,html_comment:bool}
	 */
	public static function get() {
		static $brand = null;
		if ( null === $brand ) {
			$defaults = array(
				'name'         => __( 'Polar Bear SEO Tool', 'polar-bear-seo-tool' ),
				'menu'         => __( 'SEO Tool', 'polar-bear-seo-tool' ),
				'html_comment' => true,
			);
			/**
			 * Filters the names shown for the plugin.
			 *
			 * @param array $defaults Brand values.
			 */
			$brand = array_merge( $defaults, (array) apply_filters( 'pbseo_brand', $defaults ) );
			$brand = array(
				'name'         => '' !== trim( (string) $brand['name'] ) ? (string) $brand['name'] : $defaults['name'],
				'menu'         => '' !== trim( (string) $brand['menu'] ) ? (string) $brand['menu'] : $defaults['menu'],
				'html_comment' => (bool) $brand['html_comment'],
			);
		}
		return $brand;
	}
}
