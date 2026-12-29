<?php
/**
 * Image SEO: fills missing ALT and title attributes of images from templates,
 * changes their letter case and gives avatars an ALT text. Works on output only;
 * the media library is not changed.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Images;

use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Meta\Context;
use PolarBear\SeoTool\Meta\Variables;

defined( 'ABSPATH' ) || exit;

/**
 * ImageSeo.
 */
final class ImageSeo {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hook() {
		add_filter( 'wp_content_img_tag', array( $this, 'content_image' ), 20, 3 );
		add_filter( 'wp_get_attachment_image_attributes', array( $this, 'attachment_attributes' ), 20, 2 );
		if ( Settings::get( 'image_seo.avatar_alt', true ) ) {
			add_filter( 'get_avatar', array( $this, 'avatar' ), 20, 6 );
		}
	}

	/**
	 * Image tags inside post content.
	 *
	 * @param string $html          The img tag.
	 * @param string $context       Where it is shown.
	 * @param int    $attachment_id Attachment ID or 0.
	 * @return string
	 */
	public function content_image( $html, $context, $attachment_id ) {
		unset( $context );
		if ( ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( ! $tags->next_tag( 'img' ) ) {
			return $html;
		}
		$src   = (string) $tags->get_attribute( 'src' );
		$alt   = $tags->get_attribute( 'alt' );
		$title = $tags->get_attribute( 'title' );
		$attrs = $this->attributes( is_string( $alt ) ? $alt : '', is_string( $title ) ? $title : '', (int) $attachment_id, $src );
		$tags->set_attribute( 'alt', $attrs['alt'] );
		if ( '' !== $attrs['title'] ) {
			$tags->set_attribute( 'title', $attrs['title'] );
		}
		return $tags->get_updated_html();
	}

	/**
	 * Images printed with wp_get_attachment_image() (featured images and so on).
	 *
	 * @param array    $attr       Attributes.
	 * @param \WP_Post $attachment Attachment.
	 * @return array
	 */
	public function attachment_attributes( $attr, $attachment ) {
		if ( is_admin() ) {
			return $attr;
		}
		$out = $this->attributes(
			isset( $attr['alt'] ) ? (string) $attr['alt'] : '',
			isset( $attr['title'] ) ? (string) $attr['title'] : '',
			(int) $attachment->ID,
			isset( $attr['src'] ) ? (string) $attr['src'] : ''
		);

		$attr['alt'] = $out['alt'];
		if ( '' !== $out['title'] ) {
			$attr['title'] = $out['title'];
		}
		return $attr;
	}

	/**
	 * Final ALT and title of one image.
	 *
	 * @param string $alt           Current ALT.
	 * @param string $title         Current title.
	 * @param int    $attachment_id Attachment ID or 0.
	 * @param string $src           Image URL.
	 * @return array{alt:string,title:string}
	 */
	public function attributes( $alt, $title, $attachment_id, $src ) {
		$s = (array) Settings::get( 'image_seo', array() );
		if ( '' === trim( $alt ) && ! empty( $s['add_alt'] ) ) {
			$alt = $this->render( (string) $s['alt_template'], $attachment_id, $src );
		}
		if ( '' === trim( $title ) && ! empty( $s['add_title'] ) ) {
			$title = $this->render( (string) $s['title_template'], $attachment_id, $src );
		}
		return array(
			'alt'   => self::change_case( $alt, isset( $s['alt_case'] ) ? $s['alt_case'] : 'none' ),
			'title' => self::change_case( $title, isset( $s['title_case'] ) ? $s['title_case'] : 'none' ),
		);
	}

	/**
	 * Fills a template. Image variables come first, then the usual post variables.
	 *
	 * @param string $template      Template.
	 * @param int    $attachment_id Attachment ID or 0.
	 * @param string $src           Image URL.
	 * @return string
	 */
	private function render( $template, $attachment_id, $src ) {
		$file    = $attachment_id ? (string) get_attached_file( $attachment_id ) : '';
		$name    = self::readable_name( '' !== $file ? $file : (string) wp_parse_url( $src, PHP_URL_PATH ) );
		$caption = $attachment_id ? wp_get_attachment_caption( $attachment_id ) : '';

		$template = strtr(
			$template,
			array(
				'%imagename%'    => $name,
				'%imagetitle%'   => $attachment_id ? get_the_title( $attachment_id ) : $name,
				'%imagecaption%' => is_string( $caption ) ? $caption : '',
			)
		);

		$post = get_post();
		if ( $post ) {
			return trim( wp_strip_all_tags( Variables::replace( $template, Context::for_post( $post ) ) ) );
		}
		return trim( wp_strip_all_tags( Variables::replace( $template, Context::current() ) ) );
	}

	/**
	 * "my-photo_01-1024x768.jpg" → "my photo 01".
	 *
	 * @param string $path File path or URL path.
	 * @return string
	 */
	public static function readable_name( $path ) {
		$name = (string) pathinfo( rawurldecode( $path ), PATHINFO_FILENAME );
		$name = (string) preg_replace( '/-\d+x\d+$/', '', $name );
		$name = (string) preg_replace( '/-(scaled|rotated|e\d{10,})$/', '', $name );
		$name = str_replace( array( '-', '_', '.', '+' ), ' ', $name );
		return trim( (string) preg_replace( '/\s+/', ' ', $name ) );
	}

	/**
	 * Letter case.
	 *
	 * @param string $text Text.
	 * @param string $mode none|title|sentence|lower|upper.
	 * @return string
	 */
	public static function change_case( $text, $mode ) {
		if ( '' === $text || 'none' === $mode || ! function_exists( 'mb_convert_case' ) ) {
			return $text;
		}
		switch ( $mode ) {
			case 'title':
				return mb_convert_case( $text, MB_CASE_TITLE, 'UTF-8' );
			case 'lower':
				return mb_strtolower( $text, 'UTF-8' );
			case 'upper':
				return mb_strtoupper( $text, 'UTF-8' );
			case 'sentence':
				$lower = mb_strtolower( $text, 'UTF-8' );
				return mb_strtoupper( mb_substr( $lower, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $lower, 1, null, 'UTF-8' );
		}
		return $text;
	}

	/**
	 * Gives avatars without ALT the person's name.
	 *
	 * @param string $avatar      Avatar HTML.
	 * @param mixed  $id_or_email User, ID, email or comment.
	 * @param int    $size        Size.
	 * @param string $fallback    Default image.
	 * @param string $alt         ALT given by the caller.
	 * @param array  $args        Arguments.
	 * @return string
	 */
	public function avatar( $avatar, $id_or_email, $size, $fallback, $alt, $args = array() ) {
		unset( $size, $fallback, $args );
		if ( '' !== (string) $alt || ! is_string( $avatar ) || '' === $avatar || ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return $avatar;
		}
		$name = '';
		if ( $id_or_email instanceof \WP_Comment ) {
			$name = $id_or_email->comment_author;
		} elseif ( $id_or_email instanceof \WP_User ) {
			$name = $id_or_email->display_name;
		} elseif ( $id_or_email instanceof \WP_Post ) {
			$name = get_the_author_meta( 'display_name', (int) $id_or_email->post_author );
		} elseif ( is_numeric( $id_or_email ) ) {
			$name = get_the_author_meta( 'display_name', (int) $id_or_email );
		} elseif ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
			$user = get_user_by( 'email', $id_or_email );
			$name = $user ? $user->display_name : '';
		}
		if ( '' === $name ) {
			return $avatar;
		}
		$tags = new \WP_HTML_Tag_Processor( $avatar );
		if ( $tags->next_tag( 'img' ) ) {
			/* translators: %s: person's name. */
			$tags->set_attribute( 'alt', sprintf( __( 'Avatar of %s', 'polar-bear-seo-tool' ), $name ) );
		}
		return $tags->get_updated_html();
	}
}
