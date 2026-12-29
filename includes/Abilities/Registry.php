<?php
/**
 * Abilities API registrations. With the MCP Adapter plugin active, each public
 * ability becomes an MCP tool, so AI clients can read and write SEO data.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Abilities;

use PolarBear\SeoTool\SearchConsole\Client as SearchConsole;
use PolarBear\SeoTool\Core\Activity;
use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Import\Importer;
use PolarBear\SeoTool\Indexing\IndexNow;
use PolarBear\SeoTool\Audit\Audit;
use PolarBear\SeoTool\Links\Counter;
use PolarBear\SeoTool\Links\Store as LinkStore;
use PolarBear\SeoTool\Meta\Access;
use PolarBear\SeoTool\Meta\Repository;
use PolarBear\SeoTool\Publish\Publisher;
use PolarBear\SeoTool\Monitor\Log;
use PolarBear\SeoTool\Redirects\Repository as Redirects;
use PolarBear\SeoTool\Rest\MetaController;
use PolarBear\SeoTool\Rest\RedirectsController;
use PolarBear\SeoTool\Rest\StatusController;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Registry.
 */
final class Registry {

	const CATEGORY = 'polar-bear-seo';

	/**
	 * Hooks registration when the Abilities API exists (WordPress 6.9+).
	 *
	 * @return void
	 */
	public static function hook() {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	/**
	 * Registers the ability category.
	 *
	 * @return void
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Polar Bear SEO Tool', 'polar-bear-seo-tool' ),
				'description' => __( 'Read and write SEO titles, descriptions, robots, social and schema data, and publish posts with SEO.', 'polar-bear-seo-tool' ),
			)
		);
	}

	/**
	 * Registers every ability.
	 *
	 * @return void
	 */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) || ! Settings::module_active( 'automation' ) ) {
			return;
		}

		$id_only = array(
			'type'       => 'object',
			'properties' => array(
				'id' => array(
					'type'        => 'integer',
					'description' => 'Object ID.',
				),
			),
			'required'   => array( 'id' ),
		);
		$fields  = self::object_schema( MetaController::field_args() );

		self::add(
			'pbseo/get-status',
			__( 'Get SEO plugin status', 'polar-bear-seo-tool' ),
			__( 'Version, whether it bridges into another SEO plugin, supported fields and template variables. Call this first.', 'polar-bear-seo-tool' ),
			array(
				'type'       => 'object',
				'properties' => new \stdClass(),
			),
			static function () {
				return StatusController::status();
			},
			static function () {
				return current_user_can( 'edit_posts' );
			},
			true
		);

		foreach ( array( 'post', 'term' ) as $type ) {
			self::add(
				'pbseo/get-' . $type . '-seo',
				/* translators: %s: post or term. */
				sprintf( __( 'Get %s SEO', 'polar-bear-seo-tool' ), $type ),
				/* translators: %s: post or term. */
				sprintf( __( 'Stored SEO fields of a %s and the final values the page outputs.', 'polar-bear-seo-tool' ), $type ),
				$id_only,
				static function ( $input ) use ( $type ) {
					return MetaController::payload( $type, (int) $input['id'] );
				},
				static function ( $input ) use ( $type ) {
					return isset( $input['id'] ) && Access::can_edit_object( $type, (int) $input['id'] );
				},
				true
			);

			self::add(
				'pbseo/update-' . $type . '-seo',
				/* translators: %s: post or term. */
				sprintf( __( 'Update %s SEO', 'polar-bear-seo-tool' ), $type ),
				/* translators: %s: post or term. */
				sprintf( __( 'Change SEO fields of a %s. Only the fields given are changed; an empty value resets a field to its template.', 'polar-bear-seo-tool' ), $type ),
				array(
					'type'       => 'object',
					'properties' => array(
						'id'     => $id_only['properties']['id'],
						'fields' => $fields,
					),
					'required'   => array( 'id', 'fields' ),
				),
				static function ( $input ) use ( $type ) {
					$result = Repository::update( $type, (int) $input['id'], (array) $input['fields'] );
					if ( is_wp_error( $result ) ) {
						return $result;
					}
					return array_merge( MetaController::payload( $type, (int) $input['id'] ), $result );
				},
				static function ( $input ) use ( $type ) {
					return isset( $input['id'] ) && Access::can_edit_object( $type, (int) $input['id'] );
				},
				false
			);
		}

		$can_redirect = static function () {
			return current_user_can( 'pbseo_redirections' );
		};
		self::add(
			'pbseo/list-redirects',
			__( 'List redirects', 'polar-bear-seo-tool' ),
			__( 'Search the redirects of the site (source URLs, destination, type, hits).', 'polar-bear-seo-tool' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'search'   => array( 'type' => 'string' ),
					'status'   => array(
						'type' => 'string',
						'enum' => Redirects::STATUSES,
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 200,
					),
				),
			),
			static function ( $input ) {
				return Redirects::query( $input );
			},
			$can_redirect,
			true
		);
		self::add(
			'pbseo/create-redirect',
			__( 'Create redirect', 'polar-bear-seo-tool' ),
			__( 'Create a redirect, e.g. a 301 from an old URL to a new one, or a 410 for removed content.', 'polar-bear-seo-tool' ),
			self::object_schema( RedirectsController::item_args() ),
			static function ( $input ) {
				return Redirects::create( $input );
			},
			$can_redirect,
			false
		);

		self::add(
			'pbseo/list-404s',
			__( 'List 404 errors', 'polar-bear-seo-tool' ),
			__( 'URLs visitors requested that do not exist, with hit counts and the last referrer. Use with pbseo/create-redirect to fix them. Empty when the 404 monitor module is off.', 'polar-bear-seo-tool' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'search'   => array( 'type' => 'string' ),
					'orderby'  => array(
						'type' => 'string',
						'enum' => array( 'hits', 'last_accessed', 'created' ),
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 200,
					),
				),
			),
			static function ( $input ) {
				$result = Log::query( $input );
				// Agents do not need visitors' browser strings.
				foreach ( $result['items'] as &$item ) {
					unset( $item['user_agent'] );
				}
				return $result;
			},
			static function () {
				return current_user_can( 'pbseo_404' );
			},
			true
		);

		self::add(
			'pbseo/import-seo-data',
			__( 'Import SEO data from another plugin', 'polar-bear-seo-tool' ),
			__( 'Copies titles, descriptions, keywords, robots, social data, schema, settings and redirects from Rank Math, Yoast SEO, SEOPress or All in One SEO. Call with no input to see which sources have data. Call with source to start; if the result has done=false, call again with the returned state until done=true. Values already set in this plugin are kept unless overwrite is true.', 'polar-bear-seo-tool' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'source'    => array(
						'type' => 'string',
						'enum' => array_keys( Importer::sources() ),
					),
					'steps'     => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'string',
							'enum' => Importer::STEPS,
						),
					),
					'overwrite' => array( 'type' => 'boolean' ),
					'state'     => array(
						'type'        => 'object',
						'description' => 'State returned by the previous call, to continue.',
					),
				),
			),
			static function ( $input ) {
				$input = (array) $input;
				if ( ! empty( $input['state'] ) ) {
					return Importer::run( Importer::clean_state( (array) $input['state'] ), 20.0 );
				}
				if ( empty( $input['source'] ) ) {
					return array( 'sources' => Importer::detect() );
				}
				$state = Importer::start( (string) $input['source'], isset( $input['steps'] ) ? (array) $input['steps'] : Importer::STEPS, ! empty( $input['overwrite'] ) );
				return is_wp_error( $state ) ? $state : Importer::run( $state, 20.0 );
			},
			static function () {
				return current_user_can( 'manage_options' );
			},
			false
		);

		self::add(
			'pbseo/site-audit',
			__( 'Run SEO site audit', 'polar-bear-seo-tool' ),
			__( 'Runs site-wide SEO checks (indexing, HTTPS, permalinks, robots.txt, sitemap, home page, missing descriptions, duplicate titles, image ALT, orphan pages, 404s) and returns a 0-100 score with one result and fix link per check.', 'polar-bear-seo-tool' ),
			array(
				'type'       => 'object',
				'properties' => new \stdClass(),
			),
			static function () {
				return Audit::run();
			},
			static function () {
				return current_user_can( 'pbseo_site_audit' );
			},
			true
		);

		self::add(
			'pbseo/search-performance',
			__( 'Get Google Search Console performance', 'polar-bear-seo-tool' ),
			__( 'Clicks, impressions, CTR and average position from Google Search Console for the last 7, 28 or 90 days compared with the period before, plus top queries and pages. Pass page (a full URL) for one page. Needs Search Console to be connected.', 'polar-bear-seo-tool' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'days' => array(
						'type'    => 'integer',
						'enum'    => array( 7, 28, 90 ),
						'default' => 28,
					),
					'page' => array(
						'type'   => 'string',
						'format' => 'uri',
					),
				),
			),
			static function ( $input ) {
				$input = is_array( $input ) ? $input : array();
				return SearchConsole::report( isset( $input['days'] ) ? (int) $input['days'] : 28, isset( $input['page'] ) ? esc_url_raw( (string) $input['page'] ) : '' );
			},
			static function () {
				return current_user_can( 'pbseo_analytics' );
			},
			true
		);

		self::add(
			'pbseo/get-links',
			__( 'Get internal links report', 'polar-bear-seo-tool' ),
			__( 'Without post_id: lists orphan pages (published content no other post links to), useful for choosing internal link targets. With post_id: the outgoing links of that post and the posts linking to it.', 'polar-bear-seo-tool' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'post_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			static function ( $input ) {
				if ( ! Settings::module_active( 'link_counter' ) ) {
					return new WP_Error( 'pbseo_links_off', __( 'Turn on the Link Counter first.', 'polar-bear-seo-tool' ) );
				}
				$id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
				if ( $id ) {
					if ( ! get_post( $id ) || ! current_user_can( 'edit_post', $id ) ) {
						return new WP_Error( 'pbseo_not_found', __( 'Post not found.', 'polar-bear-seo-tool' ) );
					}
					$details = LinkStore::details( $id );
					return array(
						'counts'   => LinkStore::counts( array( $id ) )[ $id ],
						'outgoing' => $details['outgoing'],
						'incoming' => array_map(
							static function ( $pid ) {
								return array(
									'id'    => $pid,
									'title' => get_the_title( $pid ),
									'url'   => get_permalink( $pid ),
								);
							},
							array_values( array_filter( $details['incoming'], array( self::class, 'can_read' ) ) )
						),
					);
				}
				return array(
					'orphans' => array_map(
						static function ( $pid ) {
							return array(
								'id'    => $pid,
								'title' => get_the_title( $pid ),
								'url'   => get_permalink( $pid ),
							);
						},
						array_values( array_filter( LinkStore::orphans( Counter::post_types(), 100 ), array( self::class, 'can_read' ) ) )
					),
				);
			},
			static function () {
				return current_user_can( 'edit_posts' );
			},
			true
		);

		self::add(
			'pbseo/submit-urls',
			__( 'Submit URLs for instant indexing', 'polar-bear-seo-tool' ),
			__( 'Sends URLs of this site to IndexNow (Bing, Yandex and other engines) so new or changed pages are crawled quickly. Needs the Instant Indexing module. Published posts are sent automatically when auto-submit is on.', 'polar-bear-seo-tool' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'urls' => array(
						'type'     => 'array',
						'items'    => array(
							'type'   => 'string',
							'format' => 'uri',
						),
						'minItems' => 1,
						'maxItems' => 10000,
					),
				),
				'required'   => array( 'urls' ),
			),
			static function ( $input ) {
				if ( ! Settings::module_active( 'instant_indexing' ) ) {
					return new WP_Error( 'pbseo_indexnow_off', __( 'Turn on Instant Indexing first.', 'polar-bear-seo-tool' ) );
				}
				return IndexNow::submit( (array) $input['urls'], 'api' );
			},
			static function () {
				return current_user_can( 'pbseo_general' );
			},
			false
		);

		self::add(
			'pbseo/publish-post',
			__( 'Publish post with SEO', 'polar-bear-seo-tool' ),
			__( 'Create or update a post (title, content, status, slug, date, categories, tags, featured image) together with its SEO title, description, focus keywords, robots, social data and schema in one step.', 'polar-bear-seo-tool' ),
			self::object_schema( Publisher::args() ),
			static function ( $input ) {
				return Publisher::publish( (array) $input );
			},
			static function () {
				return Publisher::allowed();
			},
			false
		);
	}

	/**
	 * Registers one public ability.
	 *
	 * @param string   $name        Ability name.
	 * @param string   $label       Label.
	 * @param string   $description Description.
	 * @param array    $input       Input JSON schema.
	 * @param callable $execute     Execute callback.
	 * @param callable $permission  Permission callback.
	 * @param bool     $read_only    Whether it only reads.
	 * @return void
	 */
	private static function add( $name, $label, $description, array $input, callable $execute, callable $permission, $read_only ) {
		wp_register_ability(
			$name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'input_schema'        => $input,
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => static function ( $input = array() ) use ( $execute, $name, $label, $read_only ) {
					$input  = is_array( $input ) ? $input : array();
					$result = call_user_func( $execute, $input );
					if ( ! $read_only && ! $result instanceof WP_Error && 'pbseo/publish-post' !== $name ) {
						$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : ( isset( $input['id'] ) ? (int) $input['id'] : 0 );
						$title   = $post_id ? get_the_title( $post_id ) : '';
						Activity::add( $name, '' !== $title ? $label . ': ' . $title : $label, $post_id );
					}
					return $result instanceof WP_Error ? $result : (array) $result;
				},
				'permission_callback' => static function ( $input = array() ) use ( $permission ) {
					return (bool) call_user_func( $permission, is_array( $input ) ? $input : array() );
				},
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => $read_only,
						// These can overwrite existing content, so clients should ask before running them.
						'destructive' => in_array( $name, array( 'pbseo/publish-post', 'pbseo/update-post-seo', 'pbseo/update-term-seo', 'pbseo/import-seo-data' ), true ),
						'idempotent'  => $read_only,
					),
					'mcp'          => array( 'public' => true ),
				),
			)
		);
	}

	/**
	 * Converts REST-style args (with per-property `required`) to an object schema.
	 *
	 * @param array $args REST args.
	 * @return array
	 */
	private static function object_schema( array $args ) {
		$required   = array();
		$properties = array();
		foreach ( $args as $name => $schema ) {
			if ( ! empty( $schema['required'] ) ) {
				$required[] = $name;
			}
			unset( $schema['required'] );
			$properties[ $name ] = $schema;
		}
		$out = array(
			'type'       => 'object',
			'properties' => $properties,
		);
		if ( $required ) {
			$out['required'] = $required;
		}
		return $out;
	}

	/**
	 * Whether the current user may read a post (lists of posts only name the readable ones).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function can_read( $post_id ) {
		return current_user_can( 'read_post', (int) $post_id );
	}
}
