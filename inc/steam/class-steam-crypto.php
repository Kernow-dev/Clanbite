<?php
/**
 * Sealing of the stored Steam Web API key.
 *
 * @package clanbite
 */

namespace Kernowdev\Clanbite\Steam;

defined( 'ABSPATH' ) || exit;

/**
 * Seals a value with libsodium (secretbox) under a key derived from the site's auth salt, so the Steam Web API key is not readable in a
 * database dump or backup. The key is bound to the site: moving the database to another site without its salts makes the value
 * unreadable, so the owner enters it again.
 *
 * @since 1.15.0
 */
final class Crypto {

	/**
	 * Encrypt a value.
	 *
	 * @since 1.15.0
	 *
	 * @param string $plain Plain text.
	 * @return string `s1:` and base64, or `p1:` and base64 when libsodium is missing.
	 */
	public static function seal( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return 'p1:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Fallback only when libsodium is missing.
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		return 's1:' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary cipher text, not obfuscation.
	}

	/**
	 * Decrypt a value.
	 *
	 * @since 1.15.0
	 *
	 * @param string $stored Stored value.
	 * @return string Empty when it cannot be read.
	 */
	public static function open( string $stored ): string {
		if ( 0 === strpos( $stored, 'p1:' ) ) {
			return (string) base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Matches the fallback above.
		}
		if ( 0 !== strpos( $stored, 's1:' ) || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary cipher text.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );

		return false === $plain ? '' : $plain;
	}

	/**
	 * Settings sanitizer for the key field: a new key is sealed, a value that is already sealed (the field shows it back) is kept.
	 *
	 * @since 1.15.0
	 *
	 * @param mixed $value Submitted value.
	 * @return string What to store.
	 */
	public static function sanitize_setting( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return '';
		}
		if ( 0 === strpos( $value, 's1:' ) || 0 === strpos( $value, 'p1:' ) ) {
			return '' !== self::open( $value ) ? $value : '';
		}

		return self::seal( preg_replace( '/[^A-Za-z0-9]/', '', $value ) );
	}

	/**
	 * Encryption key.
	 *
	 * @return string
	 */
	private static function key(): string {
		return sodium_crypto_generichash( wp_salt( 'auth' ) . 'clanbite-steam-key', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
