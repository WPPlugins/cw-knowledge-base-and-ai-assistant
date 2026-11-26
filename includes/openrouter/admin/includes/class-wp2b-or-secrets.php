<?php
/**
 * Encrypted credential storage.
 *
 * Only ciphertext and a display mask are written to the database. Plaintext is
 * decrypted on demand and never persisted anywhere else.
 *
 * @package WP2BOR
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table is queried directly by design.

/**
 * Read and write stored credentials.
 */
class WP2BOR_Secrets {

	const API_KEY = 'api_key';
	const MODEL   = 'model';

	/**
	 * Request-level decrypted value cache.
	 *
	 * @var array<string,string>
	 */
	private static $cache = array();

	/**
	 * Save (insert or update) a secret.
	 *
	 * @param string $secret_key Secret identifier.
	 * @param string $value      Plaintext value. Empty values are stored as-is
	 *                           so a blank model can be persisted.
	 * @param int    $user_id    User performing the change.
	 * @return true|WP_Error
	 */
	public static function save( $secret_key, $value, $user_id = 0 ) {
		global $wpdb;

		$secret_key = sanitize_key( $secret_key );
		$value      = (string) $value;

		if ( '' === $secret_key ) {
			return new WP_Error( 'wp2bor_bad_key', __( 'Unknown credential name.', 'cw-knowledge-base-and-ai-assistant' ) );
		}

		if ( ! WP2BOR_Schema::table_exists() && ! WP2BOR_Schema::install() ) {
			return new WP_Error( 'wp2bor_no_table', __( 'The credential table could not be created.', 'cw-knowledge-base-and-ai-assistant' ) );
		}

		$ciphertext = WP2BOR_Crypto::encrypt( $value );
		if ( is_wp_error( $ciphertext ) ) {
			return $ciphertext;
		}

		$table = WP2BOR_Schema::table();
		$row   = array(
			'secret_key' => $secret_key,
			'ciphertext' => $ciphertext,
			'mask'       => wp2bor_mask_secret( $value ),
			'cipher'     => WP2BOR_Crypto::backend(),
			'updated_at' => wp2bor_now(),
			'updated_by' => (int) $user_id,
		);

		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM `{$table}` WHERE secret_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL
				$secret_key
			)
		);

		if ( $existing ) {
			$written = $wpdb->update( $table, $row, array( 'id' => (int) $existing ) );
		} else {
			$written = $wpdb->insert( $table, $row );
		}

		unset( self::$cache[ $secret_key ] );

		if ( false === $written ) {
			return new WP_Error( 'wp2bor_db_error', __( 'The credential could not be saved.', 'cw-knowledge-base-and-ai-assistant' ) );
		}

		return true;
	}

	/**
	 * Read and decrypt a secret.
	 *
	 * @param string $secret_key Secret identifier.
	 * @return string Empty string when missing or unreadable.
	 */
	public static function get( $secret_key ) {
		global $wpdb;

		$secret_key = sanitize_key( $secret_key );

		if ( isset( self::$cache[ $secret_key ] ) ) {
			return self::$cache[ $secret_key ];
		}

		self::$cache[ $secret_key ] = '';

		if ( '' === $secret_key || ! WP2BOR_Schema::table_exists() ) {
			return '';
		}

		$table = WP2BOR_Schema::table();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT ciphertext FROM `{$table}` WHERE secret_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL
				$secret_key
			),
			ARRAY_A
		);

		if ( empty( $row['ciphertext'] ) ) {
			return '';
		}

		$plain = WP2BOR_Crypto::decrypt( $row['ciphertext'] );
		if ( is_wp_error( $plain ) ) {
			return '';
		}

		self::$cache[ $secret_key ] = (string) $plain;

		return self::$cache[ $secret_key ];
	}

	/**
	 * Whether a non-empty secret is stored.
	 *
	 * @param string $secret_key Secret identifier.
	 * @return bool
	 */
	public static function exists( $secret_key ) {
		return '' !== self::get( $secret_key );
	}

	/**
	 * Number of stored credential rows.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;

		if ( ! WP2BOR_Schema::table_exists() ) {
			return 0;
		}

		$table = WP2BOR_Schema::table();

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Stored display mask for a secret.
	 *
	 * @param string $secret_key Secret identifier.
	 * @return string
	 */
	public static function mask( $secret_key ) {
		global $wpdb;

		$secret_key = sanitize_key( $secret_key );
		if ( '' === $secret_key || ! WP2BOR_Schema::table_exists() ) {
			return '';
		}

		$table = WP2BOR_Schema::table();
		$mask  = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT mask FROM `{$table}` WHERE secret_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL
				$secret_key
			)
		);

		return (string) $mask;
	}

	/**
	 * Last update timestamp (UTC MySQL) for a secret.
	 *
	 * @param string $secret_key Secret identifier.
	 * @return string
	 */
	public static function updated_at( $secret_key ) {
		global $wpdb;

		$secret_key = sanitize_key( $secret_key );
		if ( '' === $secret_key || ! WP2BOR_Schema::table_exists() ) {
			return '';
		}

		$table = WP2BOR_Schema::table();
		$value = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT updated_at FROM `{$table}` WHERE secret_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL
				$secret_key
			)
		);

		return (string) $value;
	}

	/**
	 * Delete one secret.
	 *
	 * @param string $secret_key Secret identifier.
	 * @return bool
	 */
	public static function forget( $secret_key ) {
		global $wpdb;

		$secret_key = sanitize_key( $secret_key );
		if ( '' === $secret_key || ! WP2BOR_Schema::table_exists() ) {
			return false;
		}

		unset( self::$cache[ $secret_key ] );

		$table = WP2BOR_Schema::table();
		$wpdb->delete( $table, array( 'secret_key' => $secret_key ) );

		return true;
	}

	/**
	 * Delete every stored credential.
	 */
	public static function forget_all() {
		self::forget( self::API_KEY );
		self::forget( self::MODEL );
	}

	/**
	 * Clear the request-level cache.
	 */
	public static function flush_cache() {
		self::$cache = array();
	}
}
