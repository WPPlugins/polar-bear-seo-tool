<?php
/**
 * Site audit: site-wide SEO checks with a score and a fix link for each.
 * Everything is read from this site; no external requests.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Audit;

use PolarBear\SeoTool\Bridge\Detector;
use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Links\Counter;
use PolarBear\SeoTool\Links\Store as LinkStore;
use PolarBear\SeoTool\Monitor\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Audit.
 */
final class Audit {

	/**
	 * Option with the last result.
	 */
	const OPTION = 'pbseo_audit_last';

	/**
	 * Weight of each status in the score.
	 */
	const POINTS = array(
		'pass'    => 1,
		'warning' => 0.5,
		'fail'    => 0,
	);

	/**
	 * Runs every check and stores the result.
	 *
	 * @return array{time:string,score:int,checks:array[]}
	 */
	public static function run() {
		$checks = array(
			self::search_visibility(),
			self::permalinks(),
			self::https(),
			self::site_title(),
			self::tagline(),
			self::front_noindex(),
			self::home_description(),
			self::content_noindex(),
			self::robots_txt(),
			self::sitemap(),
			self::knowledge_graph(),
			self::missing_descriptions(),
			self::missing_keywords(),
			self::duplicate_titles(),
			self::image_alt(),
			self::orphans(),
			self::not_found(),
			self::verification(),
			self::other_seo_plugin(),
			self::php_version(),
		);
		$checks = array_values( array_filter( $checks ) );

		$total  = 0;
		$points = 0;
		foreach ( $checks as $check ) {
			if ( isset( self::POINTS[ $check['status'] ] ) ) {
				++$total;
				$points += self::POINTS[ $check['status'] ];
			}
		}
		$result = array(
			'time'   => gmdate( 'c' ),
			'score'  => $total ? (int) round( 100 * $points / $total ) : 100,
			'checks' => $checks,
		);
		update_option( self::OPTION, $result, false );
		return $result;
	}

	/**
	 * Last stored result, or null.
	 *
	 * @return array|null
	 */
	public static function last() {
		$last = get_option( self::OPTION );
		return is_array( $last ) ? $last : null;
	}

	/**
	 * One check result.
	 *
	 * @param string $id      ID.
	 * @param string $label   What is checked.
	 * @param string $status  pass|warning|fail|info.
	 * @param string $message Result.
	 * @param string $fix     Link to fix it (admin URL or "#/page").
	 * @return array
	 */
	private static function check( $id, $label, $status, $message, $fix = '' ) {
		return array(
			'id'      => $id,
			'label'   => $label,
			'status'  => $status,
			'message' => $message,
			'fix'     => $fix,
		);
	}

	/**
	 * Number of published posts of the main types matching a meta condition.
	 *
	 * @param array $meta_query Meta query.
	 * @return int
	 */
	private static function count_posts( array $meta_query = array() ) {
		$args = array(
			'post_type'              => self::content_types(),
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ( $meta_query ) {
			$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Audit runs on demand.
		}
		$query = new \WP_Query( $args );
		return (int) $query->found_posts;
	}

	/**
	 * Public post types without attachments.
	 *
	 * @return string[]
	 */
	private static function content_types() {
		return array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
	}

	/**
	 * Settings → Reading: search engine visibility.
	 *
	 * @return array
	 */
	private static function search_visibility() {
		$label = __( 'Search engine visibility', 'polar-bear-seo-tool' );
		if ( ! get_option( 'blog_public' ) ) {
			return self::check( 'search_visibility', $label, 'fail', __( 'Search engines are asked not to index this site. Untick "Discourage search engines" when the site is ready.', 'polar-bear-seo-tool' ), admin_url( 'options-reading.php' ) );
		}
		return self::check( 'search_visibility', $label, 'pass', __( 'Search engines may index the site.', 'polar-bear-seo-tool' ) );
	}

	/**
	 * Pretty permalinks.
	 *
	 * @return array
	 */
	private static function permalinks() {
		$label     = __( 'Permalinks', 'polar-bear-seo-tool' );
		$structure = (string) get_option( 'permalink_structure' );
		if ( '' === $structure ) {
			return self::check( 'permalinks', $label, 'fail', __( 'Addresses look like ?p=123. Choose "Post name" so URLs describe the page.', 'polar-bear-seo-tool' ), admin_url( 'options-permalink.php' ) );
		}
		if ( false !== strpos( $structure, '%post_id%' ) && false === strpos( $structure, '%postname%' ) ) {
			return self::check( 'permalinks', $label, 'warning', __( 'Addresses use numbers only. Adding the post name makes them easier to read.', 'polar-bear-seo-tool' ), admin_url( 'options-permalink.php' ) );
		}
		return self::check( 'permalinks', $label, 'pass', __( 'Addresses are readable.', 'polar-bear-seo-tool' ) );
	}

	/**
	 * HTTPS.
	 *
	 * @return array
	 */
	private static function https() {
		$label = __( 'Secure connection (HTTPS)', 'polar-bear-seo-tool' );
		if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
			return self::check( 'https', $label, 'fail', __( 'The site address starts with http://. Search engines prefer HTTPS; ask your host for a certificate and change the address under Settings → General.', 'polar-bear-seo-tool' ), admin_url( 'options-general.php' ) );
		}
		return self::check( 'https', $label, 'pass', __( 'The site uses HTTPS.', 'polar-bear-seo-tool' ) );
	}

	/**
	 * Site title.
	 *
	 * @return array
	 */
	private static function site_title() {
		$label = __( 'Site title', 'polar-bear-seo-tool' );
		if ( '' === trim( (string) get_bloginfo( 'name' ) ) ) {
			return self::check( 'site_title', $label, 'fail', __( 'The site has no title. It is used in titles and structured data.', 'polar-bear-seo-tool' ), admin_url( 'options-general.php' ) );
		}
		return self::check( 'site_title', $label, 'pass', __( 'The site has a title.', 'polar-bear-seo-tool' ) );
	}

	/**
	 * Default tagline.
	 *
	 * @return array
	 */
	private static function tagline() {
		$label   = __( 'Tagline', 'polar-bear-seo-tool' );
		$tagline = (string) get_bloginfo( 'description' );
		if ( in_array( $tagline, array( 'Just another WordPress site', __( 'Just another WordPress site' ) ), true ) ) { // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Compare with the core string in the site language.
			return self::check( 'tagline', $label, 'warning', __( 'The tagline is still the WordPress default. Change it or leave it empty.', 'polar-bear-seo-tool' ), admin_url( 'options-general.php' ) );
		}
		return self::check( 'tagline', $label, 'pass', __( 'The tagline is not the default.', 'polar-bear-seo-tool' ) );
	}

	/**
	 * Home page noindex.
	 *
	 * @return array
	 */
	private static function front_noindex() {
		$label   = __( 'Home page indexing', 'polar-bear-seo-tool' );
		$noindex = in_array( 'noindex', (array) Settings::get( 'titles.home_robots', array() ), true );
		$front   = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( $front && get_post_meta( $front, '_pbseo_robots_custom', true ) ) {
			$noindex = in_array( 'noindex', (array) get_post_meta( $front, '_pbseo_robots', true ), true );
		}
		if ( $noindex ) {
			return self::check( 'front_noindex', $label, 'fail', __( 'The home page is set to noindex, so it will drop out of search results.', 'polar-bear-seo-tool' ), $front ? (string) get_edit_post_link( $front, 'raw' ) : '#/titles' );
		}
		return self::check( 'front_noindex', $label, 'pass', __( 'The home page may be indexed.', 'polar-bear-seo-tool' ) );
	}

	/**
	 * Home meta description.
	 *
	 * @return array
	 */
	private static function home_description() {
		$label = __( 'Home page description', 'polar-bear-seo-tool' );
		$desc  = trim( (string) Settings::get( 'titles.home_description', '' ) );
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( $front ) {
			$desc = trim( (string) get_post_meta( $front, '_pbseo_description', true ) );
			$link = (string) get_edit_post_link( $front, 'raw' );
		} else {
			$link = '#/titles';
		}
		if ( '' === $desc ) {
			return self::check( 'home_description', $label, 'warning', __( 'The home page has no meta description of its own, so search engines pick a snippet themselves.', 'polar-bear-seo-tool' ), $link );
		}
		return self::check( 'home_description', $label, 'pass', __( 'The home page has a meta description.', 'polar-bear-seo-tool' ) );
	}

	/**
	 * Posts or pages noindex by default.
	 *
	 * @return array
	 */
	private static function content_noindex() {
		$label   = __( 'Content types in search', 'polar-bear-seo-tool' );
		$blocked = array();
		foreach ( self::content_types() as $type ) {
			if ( in_array( 'noindex', (array) Settings::post_type( $type )['robots'], true ) ) {
				$object    = get_post_type_object( $type );
				$blocked[] = $object ? $object->labels->name : $type;
			}
		}
		if ( $blocked ) {
			return self::check(
				'content_noindex',
				$label,
				'warning',
				/* translators: %s: list of content types. */
				sprintf( __( 'These content types are noindex by default: %s. Check that this is intended.', 'polar-bear-seo-tool' ), implode( ', ', $blocked ) ),
				'#/titles'
			);
		}
		return self::check( 'content_noindex', $label, 'pass', __( 'All public content types may be indexed.', 'polar-bear-seo-tool' ) );
	}

	/**
	 * Whether robots.txt blocks everything.
	 *
	 * @return array
	 */
	private static function robots_txt() {
		$label = __( 'robots.txt', 'polar-bear-seo-tool' );
		$rules = file_exists( ABSPATH . 'robots.txt' ) ? (string) file_get_contents( ABSPATH . 'robots.txt' ) : (string) Settings::get( 'general.robots_txt', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$agent = '';
		foreach ( preg_split( '/\r\n|\r|\n/', $rules ) as $line ) {
			$line = trim( preg_replace( '/#.*/', '', $line ) );
			if ( preg_match( '/^user-agent:\s*(.+)$/i', $line, $m ) ) {
				$agent = trim( $m[1] );
			} elseif ( '*' === $agent && preg_match( '/^disallow:\s*\/\s*$/i', $line ) ) {
				return self::check( 'robots_txt', $label, 'fail', __( 'robots.txt blocks all crawlers from the whole site (Disallow: /).', 'polar-bear-seo-tool' ), '#/tools' );
			}
		}
		return self::check( 'robots_txt', $label, 'pass', __( 'robots.txt does not block the site.', 'polar-bear-seo-tool' ) );
	}

	/**
	 * XML sitemap.
	 *
	 * @return array
	 */
	private static function sitemap() {
		$label = __( 'XML sitemap', 'polar-bear-seo-tool' );
		if ( Detector::is_bridge_mode() ) {
			return self::check( 'sitemap', $label, 'info', __( 'Another SEO plugin is active and provides the sitemap.', 'polar-bear-seo-tool' ) );
		}
		if ( ! Settings::module_active( 'sitemap' ) ) {
			return self::check( 'sitemap', $label, 'warning', __( 'The sitemap module is off. A sitemap helps search engines find new pages.', 'polar-bear-seo-tool' ), '#/dashboard' );
		}
		return self::check( 'sitemap', $label, 'pass', __( 'The sitemap is on. Submit it in Google Search Console and Bing Webmaster Tools.', 'polar-bear-seo-tool' ), home_url( '/sitemap_index.xml' ) );
	}

	/**
	 * Organization / person name and logo.
	 *
	 * @return array
	 */
	private static function knowledge_graph() {
		$label = __( 'Organization or person', 'polar-bear-seo-tool' );
		$logo  = (int) Settings::get( 'general.entity_logo', 0 ) || (int) get_theme_mod( 'custom_logo' );
		if ( 'person' !== Settings::get( 'general.entity_type' ) && ! $logo ) {
			return self::check( 'knowledge_graph', $label, 'warning', __( 'No logo is set. Google can show it next to your site in results.', 'polar-bear-seo-tool' ), '#/general' );
		}
		return self::check( 'knowledge_graph', $label, 'pass', __( 'Who runs the site is described in the structured data.', 'polar-bear-seo-tool' ) );
	}

	/**
	 * Posts without their own description.
	 *
	 * @return array
	 */
	private static function missing_descriptions() {
		$label = __( 'Meta descriptions', 'polar-bear-seo-tool' );
		$all   = self::count_posts();
		if ( ! $all ) {
			return null;
		}
		$missing = self::count_posts(
			array(
				'relation' => 'OR',
				array(
					'key'     => '_pbseo_description',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => '_pbseo_description',
					'value' => '',
				),
			)
		);
		$share   = $missing / $all;
		/* translators: 1: number of posts without a description, 2: total posts. */
		$message = sprintf( __( '%1$d of %2$d published posts and pages have no description of their own; the template is used for them.', 'polar-bear-seo-tool' ), $missing, $all );
		if ( 0 === $missing ) {
			return self::check( 'missing_descriptions', $label, 'pass', __( 'Every published post and page has its own description.', 'polar-bear-seo-tool' ) );
		}
		return self::check( 'missing_descriptions', $label, $share > 0.5 ? 'warning' : 'info', $message, admin_url( 'edit.php' ) );
	}

	/**
	 * Posts without a focus keyword.
	 *
	 * @return array|null
	 */
	private static function missing_keywords() {
		$all = self::count_posts();
		if ( ! $all ) {
			return null;
		}
		$missing = self::count_posts(
			array(
				array(
					'key'     => '_pbseo_focus_keywords',
					'compare' => 'NOT EXISTS',
				),
			)
		);
		return self::check(
			'missing_keywords',
			__( 'Focus keywords', 'polar-bear-seo-tool' ),
			$missing ? 'info' : 'pass',
			/* translators: 1: number of posts without a keyword, 2: total posts. */
			sprintf( __( '%1$d of %2$d published posts and pages have no focus keyword, so they are not scored.', 'polar-bear-seo-tool' ), $missing, $all ),
			$missing ? admin_url( 'edit.php' ) : ''
		);
	}

	/**
	 * Published posts sharing the same title.
	 *
	 * @return array|null
	 */
	private static function duplicate_titles() {
		global $wpdb;
		$types = self::content_types();
		if ( ! $types ) {
			return null;
		}
		$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $in is a generated list of %s placeholders; audit runs on demand.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT post_title FROM %i WHERE post_status = 'publish' AND post_type IN ($in) AND post_title <> '' GROUP BY post_title HAVING COUNT(*) > 1 LIMIT 10", array_merge( array( $wpdb->posts ), $types ) ) );
		// phpcs:enable
		$label = __( 'Duplicate titles', 'polar-bear-seo-tool' );
		if ( $rows ) {
			return self::check(
				'duplicate_titles',
				$label,
				'warning',
				/* translators: %s: list of titles. */
				sprintf( __( 'Several published items share these titles: %s. Give each page a unique title.', 'polar-bear-seo-tool' ), implode( ', ', array_map( 'wp_strip_all_tags', $rows ) ) ),
				admin_url( 'edit.php' )
			);
		}
		return self::check( 'duplicate_titles', $label, 'pass', __( 'No two published items share a title.', 'polar-bear-seo-tool' ) );
	}

	/**
	 * Images without ALT text.
	 *
	 * @return array|null
	 */
	private static function image_alt() {
		$label   = __( 'Image ALT text', 'polar-bear-seo-tool' );
		$query   = new \WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_mime_type'         => 'image',
				'post_status'            => 'inherit',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Audit runs on demand.
				'meta_query'             => array(
					'relation' => 'OR',
					array(
						'key'     => '_wp_attachment_image_alt',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'   => '_wp_attachment_image_alt',
						'value' => '',
					),
				),
			)
		);
		$missing = (int) $query->found_posts;
		if ( ! $missing ) {
			return self::check( 'image_alt', $label, 'pass', __( 'Every image in the media library has ALT text.', 'polar-bear-seo-tool' ) );
		}
		if ( Settings::module_active( 'image_seo' ) && Settings::get( 'image_seo.add_alt', true ) ) {
			/* translators: %d: number of images. */
			return self::check( 'image_alt', $label, 'info', sprintf( _n( '%d image has no ALT text; Image SEO fills it in from your template when it is shown.', '%d images have no ALT text; Image SEO fills it in from your template when they are shown.', $missing, 'polar-bear-seo-tool' ), $missing ), admin_url( 'upload.php' ) );
		}
		/* translators: %d: number of images. */
		return self::check( 'image_alt', $label, 'warning', sprintf( _n( '%d image has no ALT text. Add it in the media library or turn on Image SEO.', '%d images have no ALT text. Add it in the media library or turn on Image SEO.', $missing, 'polar-bear-seo-tool' ), $missing ), '#/images' );
	}

	/**
	 * Orphan pages (needs the link counter).
	 *
	 * @return array|null
	 */
	private static function orphans() {
		if ( ! Settings::module_active( 'link_counter' ) ) {
			return null;
		}
		$label = __( 'Orphan pages', 'polar-bear-seo-tool' );
		$count = count( LinkStore::orphans( Counter::post_types(), 100 ) );
		if ( $count ) {
			return self::check(
				'orphans',
				$label,
				$count > 10 ? 'warning' : 'info',
				/* translators: %d: number of pages. */
				sprintf( _n( '%d published item has no internal link pointing to it.', '%d published items have no internal link pointing to them.', $count, 'polar-bear-seo-tool' ), $count ),
				'#/links'
			);
		}
		return self::check( 'orphans', $label, 'pass', __( 'Every published item is linked from another one.', 'polar-bear-seo-tool' ) );
	}

	/**
	 * Logged 404s.
	 *
	 * @return array|null
	 */
	private static function not_found() {
		if ( ! Settings::module_active( 'monitor_404' ) ) {
			return null;
		}
		$total = (int) Log::query( array( 'per_page' => 1 ) )['total'];
		return self::check(
			'not_found',
			__( 'Pages not found', 'polar-bear-seo-tool' ),
			$total ? 'info' : 'pass',
			/* translators: %d: number of addresses. */
			sprintf( _n( '%d missing address is in the 404 log. Redirect the ones that still get visits.', '%d missing addresses are in the 404 log. Redirect the ones that still get visits.', $total, 'polar-bear-seo-tool' ), $total ),
			$total ? '#/404' : ''
		);
	}

	/**
	 * Webmaster verification.
	 *
	 * @return array
	 */
	private static function verification() {
		$codes = array_filter( (array) Settings::get( 'general.verification', array() ) );
		return self::check(
			'verification',
			__( 'Search engine tools', 'polar-bear-seo-tool' ),
			'info',
			$codes ? __( 'Verification codes are set. Check Search Console and Bing Webmaster Tools for crawl errors now and then.', 'polar-bear-seo-tool' ) : __( 'No verification code is set. That is fine if you verified another way (for example DNS); otherwise add Google Search Console and Bing Webmaster Tools.', 'polar-bear-seo-tool' ),
			'#/general'
		);
	}

	/**
	 * Another SEO plugin active.
	 *
	 * @return array|null
	 */
	private static function other_seo_plugin() {
		$other = Detector::active_plugin();
		if ( ! $other ) {
			return null;
		}
		$known = Detector::known();
		return self::check(
			'other_seo_plugin',
			__( 'Other SEO plugin', 'polar-bear-seo-tool' ),
			'info',
			/* translators: %s: plugin name. */
			sprintf( __( '%s is active. This plugin works in bridge mode and prints nothing itself. Import its data and deactivate it to switch.', 'polar-bear-seo-tool' ), isset( $known[ $other ]['label'] ) ? $known[ $other ]['label'] : $other ),
			'#/tools'
		);
	}

	/**
	 * PHP version (speed).
	 *
	 * @return array
	 */
	private static function php_version() {
		$label = __( 'PHP version', 'polar-bear-seo-tool' );
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			/* translators: %s: PHP version. */
			return self::check( 'php_version', $label, 'warning', sprintf( __( 'The server runs PHP %s. Newer versions are faster and still get security fixes; ask your host to update.', 'polar-bear-seo-tool' ), PHP_VERSION ), admin_url( 'site-health.php' ) );
		}
		/* translators: %s: PHP version. */
		return self::check( 'php_version', $label, 'pass', sprintf( __( 'PHP %s is current.', 'polar-bear-seo-tool' ), PHP_VERSION ) );
	}
}
