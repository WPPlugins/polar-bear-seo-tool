<?php
/**
 * Runs imports from other SEO plugins in resumable batches.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Import;

use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Core\SettingsSanitizer;
use PolarBear\SeoTool\Meta\Fields;
use PolarBear\SeoTool\Meta\OwnStore;
use PolarBear\SeoTool\Redirects\Repository as Redirects;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Importer.
 *
 * State passed between requests:
 * {source, steps[], step, cursor, overwrite, stats{}, done}
 */
final class Importer {

	/**
	 * Steps in the order they run.
	 */
	const STEPS = array( 'settings', 'posts', 'terms', 'users', 'redirects' );

	/**
	 * Objects per batch.
	 */
	const BATCH = 50;

	/**
	 * Available sources.
	 *
	 * @return array<string,Source>
	 */
	public static function sources() {
		$out = array();
		foreach ( array( new RankMath(), new Yoast(), new SeoPress(), new Aioseo() ) as $source ) {
			$out[ $source->id() ] = $source;
		}
		return $out;
	}

	/**
	 * Sources that left data behind, with what each one holds.
	 *
	 * @return array[]
	 */
	public static function detect() {
		$out = array();
		foreach ( self::sources() as $id => $source ) {
			$counts = array(
				'settings'  => $source->has_settings() ? 1 : 0,
				'posts'     => $source->count_objects( 'post' ),
				'terms'     => $source->count_objects( 'term' ),
				'users'     => $source->count_objects( 'user' ),
				'redirects' => $source->count_redirects(),
			);
			if ( ! array_filter( $counts ) ) {
				continue;
			}
			$out[] = array(
				'id'     => $id,
				'label'  => $source->label(),
				'counts' => $counts,
			);
		}
		return $out;
	}

	/**
	 * Builds a fresh state.
	 *
	 * @param string   $source_id Source ID.
	 * @param string[] $steps     Steps to run.
	 * @param bool     $overwrite Replace values already set in this plugin.
	 * @return array|WP_Error
	 */
	public static function start( $source_id, array $steps, $overwrite ) {
		if ( ! isset( self::sources()[ $source_id ] ) ) {
			return new WP_Error( 'pbseo_import_source', __( 'Unknown import source.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}
		$steps = array_values( array_intersect( self::STEPS, $steps ) );
		if ( ! $steps ) {
			return new WP_Error( 'pbseo_import_steps', __( 'Choose at least one thing to import.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}
		return array(
			'source'    => $source_id,
			'steps'     => $steps,
			'step'      => $steps[0],
			'cursor'    => 0,
			'overwrite' => (bool) $overwrite,
			'stats'     => array_fill_keys( $steps, 0 ),
			'skipped'   => 0,
			'errors'    => array(),
			'done'      => false,
		);
	}

	/**
	 * Sanitizes a state sent back by a client.
	 *
	 * @param array $raw Raw state.
	 * @return array
	 */
	public static function clean_state( array $raw ) {
		$steps = isset( $raw['steps'] ) ? array_values( array_intersect( self::STEPS, array_map( 'strval', (array) $raw['steps'] ) ) ) : array();
		$stats = array();
		foreach ( $steps as $step ) {
			$stats[ $step ] = isset( $raw['stats'][ $step ] ) ? absint( $raw['stats'][ $step ] ) : 0;
		}
		return array(
			'source'    => isset( $raw['source'] ) ? sanitize_key( (string) $raw['source'] ) : '',
			'steps'     => $steps,
			'step'      => isset( $raw['step'] ) ? sanitize_key( (string) $raw['step'] ) : '',
			'cursor'    => isset( $raw['cursor'] ) ? absint( $raw['cursor'] ) : 0,
			'overwrite' => ! empty( $raw['overwrite'] ),
			'stats'     => $stats,
			'skipped'   => isset( $raw['skipped'] ) ? absint( $raw['skipped'] ) : 0,
			'errors'    => isset( $raw['errors'] ) ? array_slice( array_map( 'sanitize_text_field', array_map( 'strval', (array) $raw['errors'] ) ), 0, 20 ) : array(),
			'done'      => ! empty( $raw['done'] ),
		);
	}

	/**
	 * Runs batches until the time budget is used or the import is done.
	 *
	 * @param array $state   State from start() or a previous run().
	 * @param float $seconds Time budget.
	 * @return array|WP_Error Updated state.
	 */
	public static function run( array $state, $seconds = 10.0 ) {
		$sources = self::sources();
		if ( empty( $state['source'] ) || ! isset( $sources[ $state['source'] ] ) || empty( $state['steps'] ) || ! in_array( $state['step'], (array) $state['steps'], true ) ) {
			return new WP_Error( 'pbseo_import_state', __( 'The import state is invalid. Start again.', 'polar-bear-seo-tool' ), array( 'status' => 400 ) );
		}
		$source = $sources[ $state['source'] ];
		$start  = microtime( true );
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}

		while ( ! $state['done'] ) {
			$state = self::batch( $source, $state );
			if ( microtime( true ) - $start > $seconds ) {
				break;
			}
		}
		if ( $state['done'] ) {
			/**
			 * Fires after an import from another SEO plugin finished.
			 *
			 * @param string $source Source ID.
			 * @param array  $stats  Items imported per step.
			 */
			do_action( 'pbseo_import_finished', $state['source'], $state['stats'] );
		}
		return $state;
	}

	/**
	 * Runs one batch of the current step.
	 *
	 * @param Source $source Source.
	 * @param array  $state  State.
	 * @return array
	 */
	private static function batch( Source $source, array $state ) {
		$step   = $state['step'];
		$cursor = (int) $state['cursor'];
		$more   = false;

		switch ( $step ) {
			case 'settings':
				$state['stats']['settings'] = self::import_settings( $source, ! empty( $state['overwrite'] ) );
				break;

			case 'posts':
			case 'terms':
			case 'users':
				$type = rtrim( $step, 's' );
				$ids  = $source->object_ids( $type, $cursor, self::BATCH );
				foreach ( $ids as $id ) {
					$written = self::import_object( $source, $type, $id, ! empty( $state['overwrite'] ) );
					if ( $written ) {
						++$state['stats'][ $step ];
					} else {
						++$state['skipped'];
					}
					$cursor = $id;
				}
				$more = count( $ids ) === self::BATCH;
				break;

			case 'redirects':
				$batch = $source->redirects( $cursor, self::BATCH );
				foreach ( $batch['items'] as $item ) {
					$result = self::import_redirect( $item );
					if ( true === $result ) {
						++$state['stats']['redirects'];
					} elseif ( is_wp_error( $result ) ) {
						if ( count( $state['errors'] ) < 20 ) {
							$first             = isset( $item['sources'][0]['pattern'] ) ? $item['sources'][0]['pattern'] : '';
							$state['errors'][] = $first . ': ' . $result->get_error_message();
						}
					} else {
						++$state['skipped'];
					}
				}
				$cursor = (int) $batch['cursor'];
				$more   = count( $batch['items'] ) === self::BATCH;
				break;
		}

		if ( $more ) {
			$state['cursor'] = $cursor;
			return $state;
		}
		$index = array_search( $step, $state['steps'], true );
		if ( false === $index || ! isset( $state['steps'][ $index + 1 ] ) ) {
			$state['done']   = true;
			$state['cursor'] = 0;
			return $state;
		}
		$state['step']   = $state['steps'][ $index + 1 ];
		$state['cursor'] = 0;
		return $state;
	}

	/**
	 * Imports settings. Without overwrite, only values still at their defaults change.
	 *
	 * @param Source $source    Source.
	 * @param bool   $overwrite Replace customized values.
	 * @return int Number of settings changed.
	 */
	private static function import_settings( Source $source, $overwrite ) {
		$incoming = SettingsSanitizer::sanitize( $source->settings() );
		if ( ! $incoming ) {
			return 0;
		}
		if ( ! $overwrite ) {
			$incoming = self::only_defaults( $incoming );
		}
		Settings::update( $incoming );
		return self::count_leaves( $incoming );
	}

	/**
	 * Keeps only values whose current setting is still the default.
	 *
	 * @param array    $incoming New values.
	 * @param string[] $path     Path of this level.
	 * @return array
	 */
	private static function only_defaults( array $incoming, array $path = array() ) {
		foreach ( $incoming as $key => $value ) {
			$here = array_merge( $path, array( (string) $key ) );
			if ( is_array( $value ) && $value && ! wp_is_numeric_array( $value ) ) {
				$value = self::only_defaults( $value, $here );
				if ( $value ) {
					$incoming[ $key ] = $value;
				} else {
					unset( $incoming[ $key ] );
				}
				continue;
			}
			if ( self::current( $here, false ) !== self::current( $here, true ) ) {
				unset( $incoming[ $key ] );
			}
		}
		return $incoming;
	}

	/**
	 * Current or default value of a settings path.
	 *
	 * @param string[] $path     Path segments.
	 * @param bool     $defaults True for the default value.
	 * @return mixed
	 */
	private static function current( array $path, $defaults ) {
		if ( 4 === count( $path ) && 'titles' === $path[0] && in_array( $path[1], array( 'post_types', 'taxonomies' ), true ) ) {
			$is_type = 'post_types' === $path[1];
			if ( $defaults ) {
				$values = $is_type ? Settings::post_type_defaults( $path[2] ) : Settings::taxonomy_defaults( $path[2] );
			} else {
				$values = $is_type ? Settings::post_type( $path[2] ) : Settings::taxonomy( $path[2] );
			}
			return isset( $values[ $path[3] ] ) ? $values[ $path[3] ] : null;
		}
		$value = $defaults ? Settings::defaults() : Settings::all();
		foreach ( $path as $segment ) {
			if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
				return null;
			}
			$value = $value[ $segment ];
		}
		return $value;
	}

	/**
	 * Counts scalar values in a nested settings array.
	 *
	 * @param array $values Values.
	 * @return int
	 */
	private static function count_leaves( array $values ) {
		$count = 0;
		foreach ( $values as $value ) {
			$count += is_array( $value ) && ! wp_is_numeric_array( $value ) && $value ? self::count_leaves( $value ) : 1;
		}
		return $count;
	}

	/**
	 * Copies one object's fields into our meta.
	 *
	 * @param Source $source    Source.
	 * @param string $type      post|term|user.
	 * @param int    $id        Object ID.
	 * @param bool   $overwrite Replace values already set.
	 * @return bool Whether anything was written.
	 */
	private static function import_object( Source $source, $type, $id, $overwrite ) {
		if ( ( 'post' === $type && ! get_post( $id ) ) || ( 'term' === $type && ! get_term( $id ) ) || ( 'user' === $type && ! get_userdata( $id ) ) ) {
			return false;
		}
		$own      = new OwnStore();
		$allowed  = $own->supported_fields( $type );
		$existing = $own->get( $type, $id );
		$fields   = array();
		foreach ( $source->fields( $type, $id ) as $field => $value ) {
			if ( ! in_array( $field, $allowed, true ) || self::blank( $field, $value ) ) {
				continue;
			}
			if ( ! $overwrite && isset( $existing[ $field ] ) && ! self::blank( $field, $existing[ $field ] ) ) {
				continue;
			}
			$clean = Fields::sanitize( $field, $value );
			if ( null !== $clean && ! self::blank( $field, $clean ) ) {
				$fields[ $field ] = $clean;
			}
		}
		// Robots flags only mean something when custom robots are on.
		if ( isset( $fields['robots'] ) && empty( $fields['robots_custom'] ) && empty( $existing['robots_custom'] ) ) {
			$fields['robots_custom'] = true;
		}
		if ( ! $fields ) {
			return false;
		}
		$own->set( $type, $id, $fields );

		/** This action is documented in includes/Meta/Repository.php */
		do_action( 'pbseo_meta_updated', $type, $id, $fields );
		return true;
	}

	/**
	 * Whether a field value is empty.
	 *
	 * @param string $field Field.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	private static function blank( $field, $value ) {
		if ( null === $value || '' === $value || array() === $value || false === $value ) {
			return true;
		}
		return 0 === $value && ! in_array( $field, array( 'max_snippet', 'max_video_preview' ), true );
	}

	/**
	 * Creates one redirect unless the same one exists.
	 *
	 * @param array $item Redirect data.
	 * @return true|false|WP_Error True when created, false when skipped as duplicate.
	 */
	private static function import_redirect( array $item ) {
		$clean = Redirects::validate( $item );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		if ( Redirects::exists_with_sources( $clean['sources'] ) ) {
			return false;
		}
		$created = Redirects::create( $item );
		return is_wp_error( $created ) ? $created : true;
	}
}
