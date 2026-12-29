<?php
/**
 * Detects another active SEO plugin and picks the bridge store for it.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Bridge;

use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Meta\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Detector.
 */
final class Detector {

	/**
	 * Store instance cache.
	 *
	 * @var Store|false|null
	 */
	private static $store = null;

	/**
	 * Known SEO plugins: id => [ label, detection callback, store class ].
	 *
	 * @return array<string,array{label:string,active:callable,store:string}>
	 */
	public static function known() {
		return array(
			'rank-math' => array(
				'label'  => 'Rank Math',
				'active' => static function () {
					return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
				},
				'store'  => RankMathStore::class,
			),
			'yoast'     => array(
				'label'  => 'Yoast SEO',
				'active' => static function () {
					return defined( 'WPSEO_VERSION' );
				},
				'store'  => YoastStore::class,
			),
			'seopress'  => array(
				'label'  => 'SEOPress',
				'active' => static function () {
					return defined( 'SEOPRESS_VERSION' );
				},
				'store'  => SeoPressStore::class,
			),
			'aioseo'    => array(
				'label'  => 'All in One SEO',
				'active' => static function () {
					return defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' );
				},
				'store'  => AioseoStore::class,
			),
		);
	}

	/**
	 * ID of the first active other SEO plugin, or ''.
	 *
	 * @return string
	 */
	public static function active_plugin() {
		foreach ( self::known() as $id => $plugin ) {
			if ( call_user_func( $plugin['active'] ) ) {
				return $id;
			}
		}
		return '';
	}

	/**
	 * Whether we run in bridge mode (another SEO plugin owns the front end).
	 *
	 * @return bool
	 */
	public static function is_bridge_mode() {
		return 'off' !== Settings::get( 'general.bridge', 'auto' ) && '' !== self::active_plugin();
	}

	/**
	 * Bridge store in use, or null when we use our own meta.
	 *
	 * @return Store|null
	 */
	public static function bridge_store() {
		if ( null === self::$store ) {
			self::$store = false;
			if ( self::is_bridge_mode() ) {
				$known       = self::known();
				$class       = $known[ self::active_plugin() ]['store'];
				self::$store = new $class();
			}
		}
		return self::$store ? self::$store : null;
	}

	/**
	 * Store class for a plugin id, used by importers even when that plugin is inactive.
	 *
	 * @param string $id Plugin id.
	 * @return Store|null
	 */
	public static function store_for( $id ) {
		$known = self::known();
		if ( ! isset( $known[ $id ] ) ) {
			return null;
		}
		$class = $known[ $id ]['store'];
		return new $class();
	}
}
