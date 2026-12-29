<?php
/**
 * Importer for SEOPress per-post and per-term data.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Import;

use PolarBear\SeoTool\Bridge\SeoPressStore;

defined( 'ABSPATH' ) || exit;

/**
 * SeoPress.
 */
final class SeoPress extends Source {

	/**
	 * Store instance.
	 *
	 * @var SeoPressStore|null
	 */
	private $store;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'seopress';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return 'SEOPress';
	}

	/**
	 * {@inheritDoc}
	 */
	public function store() {
		if ( ! $this->store ) {
			$this->store = new SeoPressStore();
		}
		return $this->store;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $object_type post|term|user.
	 */
	protected function meta_prefix( $object_type ) {
		return 'user' === $object_type ? '' : '_seopress_';
	}
}
