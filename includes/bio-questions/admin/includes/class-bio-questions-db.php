<?php
/**
 * Questions table schema and queries.
 *
 * @package BIOQuestions
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table is queried directly by design.

/**
 * Database access for BIO Questions.
 */
class BIO_Questions_DB {

	/**
	 * Create or update the questions table.
	 */
	public static function install() {
		global $wpdb;

		$table   = bio_questions_table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			question text NOT NULL,
			category varchar(190) NOT NULL,
			tag varchar(190) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY category (category),
			KEY tag (tag)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'bio_questions_db_version', BIO_QUESTIONS_DB_VERSION );
	}

	/**
	 * Check whether the table exists.
	 *
	 * @return bool
	 */
	public static function table_exists() {
		global $wpdb;

		$table = bio_questions_table();
		$found = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) )
		);

		return $found === $table;
	}

	/**
	 * Count stored questions.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return 0;
		}

		$table = bio_questions_table();

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Return questions ordered by category, tag and ID.
	 *
	 * @param int $limit Optional limit. 0 returns all.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_questions( $limit = 0 ) {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return array();
		}

		$table = bio_questions_table();
		$limit = max( 0, (int) $limit );

		if ( $limit > 0 ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} ORDER BY category ASC, tag ASC, id ASC LIMIT %d",
					$limit
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				"SELECT * FROM {$table} ORDER BY category ASC, tag ASC, id ASC",
				ARRAY_A
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete every question row.
	 *
	 * @return int Number of deleted rows.
	 */
	public static function clear() {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return 0;
		}

		$table = bio_questions_table();

		return (int) $wpdb->query( "DELETE FROM {$table}" );
	}

	/**
	 * Get one question by ID.
	 *
	 * @param int $id Question ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( $id ) {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return null;
		}

		$table = bio_questions_table();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Update one question row.
	 *
	 * @param int    $id       Question ID.
	 * @param string $question Question text.
	 * @param string $category Category name without the BIO- prefix.
	 * @param string $tag      Optional existing tag name. Use '' for none.
	 * @return bool
	 */
	public static function update( $id, $question, $category, $tag ) {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return false;
		}

		$table  = bio_questions_table();
		$result = $wpdb->update(
			$table,
			array(
				'question' => $question,
				'category' => $category,
				'tag'      => $tag,
			),
			array( 'id' => absint( $id ) ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Insert one question.
	 *
	 * @param string $question Question text.
	 * @param string $category Category name without the BIO- prefix.
	 * @param string $tag      Optional existing tag name. Use '' for none.
	 * @return int|false Insert ID or false on failure.
	 */
	public static function insert( $question, $category, $tag ) {
		global $wpdb;

		$table = bio_questions_table();

		return $wpdb->insert(
			$table,
			array(
				'question'   => $question,
				'category'   => $category,
				'tag'        => $tag,
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Drop the questions table.
	 */
	public static function drop() {
		global $wpdb;

		$table = bio_questions_table();
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
}
