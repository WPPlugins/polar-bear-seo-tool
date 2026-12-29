<?php
/**
 * Encrypts secrets (API tokens) at rest with the site's secret keys, so a database dump alone
 * does not reveal it.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Secret.
 */
final class Secret {

	const METHOD = 'aes-256-ctr';

	/**
	 * Encryption key from the site salts.
	 *
	 * @return string
	 */
	private static function key() {
		return hash( 'sha256', wp_salt( 'secure_auth' ) . 'pbseo', true );
	}

	/**
	 * Encrypts a value (stored as "enc:" + base64).
	 *
	 * @param string $value Plain value.
	 * @return string
	 */
	public static function encrypt( $value ) {
		if ( '' === $value || ! function_exists( 'openssl_encrypt' ) ) {
			return $value;
		}
		$iv     = random_bytes( 16 );
		$cipher = openssl_encrypt( $value, self::METHOD, self::key(), OPENSSL_RAW_DATA, $iv );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storing binary cipher text.
		return false === $cipher ? $value : 'enc:' . base64_encode( $iv . $cipher );
	}

	/**
	 * Decrypts a stored value.
	 *
	 * @param string $value Stored value.
	 * @return string
	 */
	public static function decrypt( $value ) {
		$value = (string) $value;
		if ( 0 !== strpos( $value, 'enc:' ) || ! function_exists( 'openssl_decrypt' ) ) {
			return $value;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reading binary cipher text.
		$raw = base64_decode( substr( $value, 4 ), true );
		if ( false === $raw || strlen( $raw ) < 17 ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 16 ), self::METHOD, self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
		return false === $plain ? '' : $plain;
	}
}
