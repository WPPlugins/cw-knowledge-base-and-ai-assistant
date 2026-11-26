<?php
/**
 * Authenticated encryption for stored credentials.
 *
 * Uses libsodium secretbox when available (WordPress bundles sodium_compat and
 * PHP 7.2+ ships the extension), with an OpenSSL AES-256-GCM fallback. The
 * encryption key is derived from the WordPress auth salt, so it never lives in
 * the database and is not stored alongside the ciphertext.
 *
 * Define WP2BOR_KEY in wp-config.php to pin the key independently of the salts.
 *
 * @package WP2BOR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Encrypt / decrypt small secret strings.
 */
class WP2BOR_Crypto {

	const PREFIX_SODIUM  = 'wp2bor1:';
	const PREFIX_OPENSSL = 'wp2bor2:';

	/**
	 * Derived binary key cache.
	 *
	 * @var string|null
	 */
	private static $key = null;

	/**
	 * Which cipher backend is usable.
	 *
	 * @return string sodium|openssl|none
	 */
	public static function backend() {
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			return 'sodium';
		}

		if ( function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			return 'openssl';
		}

		return 'none';
	}

	/**
	 * Encrypt a plaintext value.
	 *
	 * @param string $plain Plaintext.
	 * @return string|WP_Error Encoded payload or error.
	 */
	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		$key   = self::key();

		if ( '' === $key ) {
			return new WP_Error( 'wp2bor_no_crypto', __( 'No supported encryption backend is available on this server.', 'cw-knowledge-base-and-ai-assistant' ) );
		}

		$backend = self::backend();

		if ( 'sodium' === $backend ) {
			try {
				$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				$cipher = sodium_crypto_secretbox( $plain, $nonce, $key );
			} catch ( Exception $e ) {
				return new WP_Error( 'wp2bor_encrypt_failed', __( 'The credential could not be encrypted.', 'cw-knowledge-base-and-ai-assistant' ) );
			}

			return self::PREFIX_SODIUM . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}

		if ( 'openssl' === $backend ) {
			$nonce = random_bytes( 12 );
			$tag   = '';
			$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag );

			if ( false === $cipher ) {
				return new WP_Error( 'wp2bor_encrypt_failed', __( 'The credential could not be encrypted.', 'cw-knowledge-base-and-ai-assistant' ) );
			}

			return self::PREFIX_OPENSSL . base64_encode( $nonce . $tag . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}

		return new WP_Error( 'wp2bor_no_crypto', __( 'No supported encryption backend is available on this server.', 'cw-knowledge-base-and-ai-assistant' ) );
	}

	/**
	 * Decrypt a stored payload.
	 *
	 * @param string $payload Encoded payload.
	 * @return string|WP_Error Plaintext or error.
	 */
	public static function decrypt( $payload ) {
		$payload = (string) $payload;
		$key     = self::key();

		if ( '' === $payload || '' === $key ) {
			return new WP_Error( 'wp2bor_decrypt_failed', __( 'The credential could not be decrypted.', 'cw-knowledge-base-and-ai-assistant' ) );
		}

		if ( 0 === strpos( $payload, self::PREFIX_SODIUM ) ) {
			if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
				return new WP_Error( 'wp2bor_decrypt_failed', __( 'This credential needs the sodium extension to decrypt.', 'cw-knowledge-base-and-ai-assistant' ) );
			}

			$raw = base64_decode( substr( $payload, strlen( self::PREFIX_SODIUM ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions

			if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return new WP_Error( 'wp2bor_decrypt_failed', __( 'The credential could not be decrypted.', 'cw-knowledge-base-and-ai-assistant' ) );
			}

			$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

			try {
				$plain = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
			} catch ( Exception $e ) {
				return new WP_Error( 'wp2bor_decrypt_failed', __( 'The credential could not be decrypted.', 'cw-knowledge-base-and-ai-assistant' ) );
			}

			if ( false === $plain ) {
				return new WP_Error( 'wp2bor_decrypt_failed', __( 'The credential could not be decrypted.', 'cw-knowledge-base-and-ai-assistant' ) );
			}

			return $plain;
		}

		if ( 0 === strpos( $payload, self::PREFIX_OPENSSL ) ) {
			$raw = base64_decode( substr( $payload, strlen( self::PREFIX_OPENSSL ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions

			if ( false === $raw || strlen( $raw ) <= 28 ) {
				return new WP_Error( 'wp2bor_decrypt_failed', __( 'The credential could not be decrypted.', 'cw-knowledge-base-and-ai-assistant' ) );
			}

			$nonce  = substr( $raw, 0, 12 );
			$tag    = substr( $raw, 12, 16 );
			$cipher = substr( $raw, 28 );
			$plain  = openssl_decrypt( $cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag );

			if ( false === $plain ) {
				return new WP_Error( 'wp2bor_decrypt_failed', __( 'The credential could not be decrypted.', 'cw-knowledge-base-and-ai-assistant' ) );
			}

			return $plain;
		}

		return new WP_Error( 'wp2bor_decrypt_failed', __( 'The credential could not be decrypted.', 'cw-knowledge-base-and-ai-assistant' ) );
	}

	/**
	 * Derive the 32-byte encryption key.
	 *
	 * @return string Binary key, or an empty string when no secret material exists.
	 */
	private static function key() {
		if ( null !== self::$key ) {
			return self::$key;
		}

		if ( defined( 'WP2BOR_KEY' ) && '' !== (string) WP2BOR_KEY ) {
			$material = (string) WP2BOR_KEY;
		} else {
			$material = wp_salt( 'auth' );
		}

		if ( '' === $material ) {
			self::$key = '';
			return self::$key;
		}

		if ( function_exists( 'hash_hkdf' ) ) {
			self::$key = hash_hkdf( 'sha256', $material, 32, 'wp2b-openrouter/v1' );
		} else {
			self::$key = hash( 'sha256', 'wp2b-openrouter/v1|' . $material, true );
		}

		return self::$key;
	}
}
