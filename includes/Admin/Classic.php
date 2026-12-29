<?php
/**
 * SEO box for the classic editor and the term edit screen.
 *
 * Both screens save with a normal form post: the React box keeps the changed
 * fields as JSON in a hidden input, and PHP saves them through the same
 * repository (sanitizing and per-field permission checks) the REST API uses.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Admin;

use PolarBear\SeoTool\Bridge\Detector;
use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Meta\Fields;
use PolarBear\SeoTool\Meta\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Classic.
 */
final class Classic {

	/**
	 * Form field holding the changed fields as JSON.
	 */
	const INPUT = 'pbseo_fields';

	/**
	 * Nonce action and field.
	 */
	const NONCE = 'pbseo_classic_save';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hook() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ), 10, 2 );
		add_action( 'save_post', array( $this, 'save_post' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'term_hooks' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Whether this plugin shows its own SEO box at all.
	 *
	 * @return bool
	 */
	private static function enabled() {
		return ! Detector::is_bridge_mode() && current_user_can( 'pbseo_onpage_general' );
	}

	/**
	 * Whether a post type gets the box.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private static function post_type_enabled( $post_type ) {
		$settings = Settings::post_type( $post_type );
		return ! empty( $settings['show_metabox'] ) && is_post_type_viewable( $post_type );
	}

	/**
	 * Whether a taxonomy gets the box.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return bool
	 */
	private static function taxonomy_enabled( $taxonomy ) {
		$tax      = get_taxonomy( $taxonomy );
		$settings = Settings::taxonomy( $taxonomy );
		return $tax && $tax->public && ! empty( $settings['show_metabox'] );
	}

	/**
	 * Adds the meta box (classic editor only; the block editor has the sidebar).
	 *
	 * @param string $post_type Post type.
	 * @return void
	 */
	public function add_meta_box( $post_type ) {
		if ( ! self::enabled() || ! self::post_type_enabled( $post_type ) ) {
			return;
		}
		add_meta_box(
			'pbseo-metabox',
			__( 'SEO', 'polar-bear-seo-tool' ),
			array( $this, 'render_post_box' ),
			$post_type,
			'normal',
			'high',
			array( '__back_compat_meta_box' => true )
		);
	}

	/**
	 * Meta box markup.
	 *
	 * @return void
	 */
	public function render_post_box() {
		self::root();
	}

	/**
	 * Mount point, hidden input and nonce.
	 *
	 * @return void
	 */
	private static function root() {
		wp_nonce_field( self::NONCE, self::NONCE );
		echo '<input type="hidden" name="' . esc_attr( self::INPUT ) . '" id="pbseo-fields" value="" />';
		echo '<div id="pbseo-metabox-root" class="pbseo-metabox"><p class="pbseo-metabox__loading">' . esc_html__( 'Loading SEO settings…', 'polar-bear-seo-tool' ) . '</p></div>';
	}

	/**
	 * Saves the post fields.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @return void
	 */
	public function save_post( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! self::post_type_enabled( $post->post_type ) ) {
			return;
		}
		$fields = self::submitted();
		if ( null === $fields || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		self::store( 'post', $post_id, $fields );
	}

	/**
	 * Hooks into every public taxonomy's edit form.
	 *
	 * @return void
	 */
	public function term_hooks() {
		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
			add_action( $taxonomy . '_edit_form', array( $this, 'render_term_box' ), 10, 2 );
		}
		add_action( 'edited_term', array( $this, 'save_term' ), 10, 3 );
	}

	/**
	 * Term box markup, below the core fields.
	 *
	 * @param \WP_Term $term     Term.
	 * @param string   $taxonomy Taxonomy.
	 * @return void
	 */
	public function render_term_box( $term, $taxonomy ) {
		if ( ! self::enabled() || ! self::taxonomy_enabled( $taxonomy ) || ! current_user_can( 'edit_term', $term->term_id ) ) {
			return;
		}
		echo '<div class="pbseo-term-box postbox"><h2 class="pbseo-term-box__title">' . esc_html__( 'SEO', 'polar-bear-seo-tool' ) . '</h2><div class="inside">';
		self::root();
		echo '</div></div>';
	}

	/**
	 * Saves the term fields.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public function save_term( $term_id, $tt_id, $taxonomy ) {
		unset( $tt_id );
		if ( ! self::taxonomy_enabled( $taxonomy ) ) {
			return;
		}
		$fields = self::submitted();
		if ( null === $fields || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		self::store( 'term', $term_id, $fields );
	}

	/**
	 * Reads the submitted fields after checking the nonce. Null = nothing to save.
	 *
	 * @return array|null
	 */
	private static function submitted() {
		if ( ! isset( $_POST[ self::NONCE ], $_POST[ self::INPUT ] ) ) {
			return null;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return null;
		}
		// A JSON object of SEO fields: decoded, then only known fields are kept, each sanitized for its type.
		$raw = json_decode( (string) wp_unslash( $_POST[ self::INPUT ] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized field by field right below.
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$fields = array();
		foreach ( array_keys( Fields::schema() ) as $field ) {
			if ( array_key_exists( $field, $raw ) ) {
				$fields[ $field ] = Fields::sanitize( $field, $raw[ $field ] );
			}
		}
		return $fields ? $fields : null;
	}

	/**
	 * Saves fields, dropping the ones this user may not change.
	 *
	 * @param string $object_type post|term.
	 * @param int    $object_id   Object ID.
	 * @param array  $fields      Field => value.
	 * @return void
	 */
	private static function store( $object_type, $object_id, array $fields ) {
		foreach ( array_keys( $fields ) as $field ) {
			if ( ! current_user_can( \PolarBear\SeoTool\Meta\Access::capability_for( (string) $field ) ) ) {
				unset( $fields[ $field ] );
			}
		}
		if ( $fields ) {
			Repository::update( $object_type, $object_id, $fields );
		}
	}

	/**
	 * Enqueues the box on classic post screens and term edit screens.
	 *
	 * @return void
	 */
	public function assets() {
		$screen = get_current_screen();
		if ( ! $screen || ! self::enabled() ) {
			return;
		}
		if ( 'post' === $screen->base && ! $screen->is_block_editor() && self::post_type_enabled( $screen->post_type ) ) {
			$post = get_post();
			if ( ! $post ) {
				return;
			}
			$data = Admin::editor_data( $screen->post_type, Settings::post_type( $screen->post_type ) );
			$data = array_merge(
				$data,
				array(
					'objectId'   => (int) $post->ID,
					'values'     => Repository::get( 'post', $post->ID ),
					'permalink'  => (string) get_permalink( $post ),
					'categories' => self::categories( $post->ID ),
				)
			);
		} elseif ( 'term' === $screen->base && self::taxonomy_enabled( $screen->taxonomy ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the ID of the term being viewed.
			$term_id = isset( $_GET['tag_ID'] ) ? absint( $_GET['tag_ID'] ) : 0;
			$term    = $term_id ? get_term( $term_id, $screen->taxonomy ) : null;
			if ( ! $term || is_wp_error( $term ) ) {
				return;
			}
			$data = self::term_data( $term );
		} else {
			return;
		}
		// The panel's styles come from the block editor build.
		if ( ! Admin::register_build( 'metabox' ) || ! Admin::register_build( 'editor' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'pbseo-metabox' );
		wp_enqueue_style( 'pbseo-editor' );
		wp_enqueue_style( 'pbseo-metabox' );
		wp_add_inline_script( 'pbseo-metabox', 'window.pbseoEditor = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * Categories of a post (for the primary category choice).
	 *
	 * @param int $post_id Post ID.
	 * @return array[]
	 */
	private static function categories( $post_id ) {
		$out   = array();
		$terms = get_the_terms( $post_id, 'category' );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$out[] = array(
				'id'   => (int) $term->term_id,
				'name' => $term->name,
			);
		}
		return $out;
	}

	/**
	 * Panel data for a term.
	 *
	 * @param \WP_Term $term Term.
	 * @return array
	 */
	private static function term_data( $term ) {
		$tax      = get_taxonomy( $term->taxonomy );
		$settings = Settings::taxonomy( $term->taxonomy );
		$data     = Admin::editor_data( 'post', Settings::post_type( 'post' ) );
		$link     = get_term_link( $term );
		return array_merge(
			$data,
			array(
				'objectType'    => 'term',
				'objectId'      => (int) $term->term_id,
				'postType'      => '',
				'taxonomy'      => $term->taxonomy,
				'singular'      => $tax ? $tax->labels->singular_name : $term->taxonomy,
				'plural'        => $tax ? $tax->labels->name : $term->taxonomy,
				'titleTemplate' => (string) $settings['title'],
				'descTemplate'  => (string) $settings['description'],
				'defaultRobots' => array_values( (array) $settings['robots'] ),
				'schemaType'    => 'none',
				'hasCategories' => false,
				'values'        => Repository::get( 'term', $term->term_id ),
				'permalink'     => is_wp_error( $link ) ? '' : (string) $link,
				'categories'    => array(),
			)
		);
	}
}
