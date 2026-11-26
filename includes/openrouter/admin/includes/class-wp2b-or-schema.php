<?php
/**
 * Credential table schema.
 *
 * Deliberately not named wp_wp2b_* so the 01 WP2B DB danger-zone button that
 * drops every WP2B application table cannot delete stored credentials.
 *
 * @package WP2BOR
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table schema is managed directly by design.

/**
 * Table install and status.
 */
class WP2BOR_Schema {

	/**
	 * Table suffix without the WordPress prefix.
	 */
	const SUFFIX = 'wp2bor_secrets';

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::SUFFIX;
	}

	/**
	 * Whether the credential table exists.
	 *
	 * @return bool
	 */
	public static function table_exists() {
		global $wpdb;
		$table = self::table();
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $found === $table;
	}

	/**
	 * Create or upgrade the credential table.
	 *
	 * @return bool True when the table exists afterwards.
	 */
	public static function install() {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  secret_key varchar(64) NOT NULL,
  ciphertext longtext NOT NULL,
  mask varchar(64) NOT NULL DEFAULT '',
  cipher varchar(20) NOT NULL DEFAULT '',
  updated_at datetime NULL DEFAULT NULL,
  updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY secret_key (secret_key)
) {$charset};";

		dbDelta( $sql );

		if ( self::table_exists() ) {
			update_option( 'wp2bor_db_version', WP2BOR_DB_VERSION, false );
			return true;
		}

		return false;
	}

	/**
	 * Re-run the schema without deleting rows.
	 *
	 * dbDelta only adds or upgrades columns and keys, so stored credentials
	 * survive a repair.
	 *
	 * @return bool
	 */
	public static function repair() {
		return self::install();
	}

	/**
	 * Status summary for the admin page.
	 *
	 * @return array{exists:bool,version:string,expected:string,table:string}
	 */
	public static function status() {
		return array(
			'exists'   => self::table_exists(),
			'version'  => (string) get_option( 'wp2bor_db_version', '' ),
			'expected' => WP2BOR_DB_VERSION,
			'table'    => self::table(),
		);
	}

	/**
	 * Remove the credential table.
	 *
	 * Only called by the explicit danger-zone action on the admin page and by
	 * an opt-in uninstall.
	 *
	 * @return bool
	 */
	public static function drop_table() {
		global $wpdb;
		$table = self::table();
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL
		delete_option( 'wp2bor_db_version' );
		return ! self::table_exists();
	}
}
