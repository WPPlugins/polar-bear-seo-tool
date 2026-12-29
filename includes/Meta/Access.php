<?php
/**
 * Permission checks for SEO fields.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Access.
 */
final class Access {

	/**
	 * Which on-page capability guards each field.
	 *
	 * @param string $field Field name.
	 * @return string
	 */
	public static function capability_for( $field ) {
		switch ( $field ) {
			case 'robots':
			case 'robots_custom':
			case 'max_snippet':
			case 'max_image_preview':
			case 'max_video_preview':
			case 'canonical':
			case 'breadcrumb_title':
				return 'pbseo_onpage_advanced';
			case 'schema':
				return 'pbseo_onpage_snippet';
			case 'og_title':
			case 'og_description':
			case 'og_image':
			case 'og_image_id':
			case 'twitter_title':
			case 'twitter_description':
			case 'twitter_image':
			case 'twitter_card':
				return 'pbseo_onpage_social';
			default:
				return 'pbseo_onpage_general';
		}
	}

	/**
	 * Whether the current user may read/edit the object at all.
	 *
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @return bool
	 */
	public static function can_edit_object( $object_type, $object_id ) {
		switch ( $object_type ) {
			case 'term':
				return current_user_can( 'edit_term', $object_id );
			case 'user':
				return current_user_can( 'edit_user', $object_id );
			default:
				return current_user_can( 'edit_post', $object_id );
		}
	}

	/**
	 * Whether the current user may edit one field of one object.
	 *
	 * @param string $field       Field name.
	 * @param string $object_type post|term|user.
	 * @param int    $object_id   Object ID.
	 * @return bool
	 */
	public static function can_edit_field( $field, $object_type, $object_id ) {
		return self::can_edit_object( $object_type, $object_id ) && current_user_can( self::capability_for( $field ) );
	}
}
