<?php
/**
 * Seed BIO category documents and terms from categories.csv.
 *
 * @package WP2BRAG
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read `categories.csv` and create the matching category terms and files.
 *
 * The CSV ships in the plugin folder, so every category file exists before
 * any post or chat mentions it. That lets the Chat module file an answer under a
 * category that has no BIO posts yet.
 */
class WP2BRAG_Categories {

	/**
	 * Absolute path of the categories CSV.
	 *
	 * @return string
	 */
	public static function csv_path(): string {
		/**
		 * Filter the categories CSV used to seed category documents.
		 *
		 * @param string $path Absolute CSV path.
		 */
		return (string) apply_filters( 'wp2brag_categories_csv', WP2BRAG_DIR . 'categories.csv' );
	}

	/**
	 * Read the category rows from the CSV.
	 *
	 * The first non-blank line is the header and is skipped. Blank lines and
	 * lines starting with `#` are ignored. A leading BIO prefix is optional,
	 * so `family`, `Family` and `BIO-Family` all become `BIO-Family`.
	 *
	 * @return array<string, string> Category slug => category name.
	 */
	public static function read_csv(): array {
		$path = self::csv_path();

		if ( '' === $path || ! is_readable( $path ) ) {
			return array();
		}

		$text = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( '' === trim( $text ) ) {
			return array();
		}

		$text  = (string) preg_replace( '/^\x{FEFF}/u', '', $text );
		$lines = (array) preg_split( '/\r\n|\r|\n/', $text );
		$rows  = array();

		if ( ! empty( $lines ) ) {
			// Strip a trailing empty element from a final newline.
			if ( '' === trim( (string) end( $lines ) ) ) {
				array_pop( $lines );
			}
		}

		$prefix = wp2brag_bio_prefix();
		$header = true;

		foreach ( $lines as $line ) {
			$line = trim( (string) $line );

			if ( '' === $line ) {
				continue;
			}

			if ( $header ) {
				$header = false;
				continue;
			}

			if ( 0 === strpos( $line, '#' ) ) {
				continue;
			}

			if ( '"' === substr( $line, 0, 1 ) && '"' === substr( $line, -1 ) ) {
				$line = trim( substr( $line, 1, -1 ) );
			}

			$bare = $line;

			if ( '' !== $prefix && 0 === stripos( $bare, $prefix ) ) {
				$bare = trim( (string) substr( $bare, strlen( $prefix ) ) );
			}

			if ( '' === $bare ) {
				continue;
			}

			$name = $prefix . ucwords( str_replace( array( '-', '_' ), ' ', $bare ) );
			$slug = sanitize_title( $name );

			if ( '' === $slug || isset( $rows[ $slug ] ) ) {
				continue;
			}

			$rows[ $slug ] = $name;
		}

		return $rows;
	}

	/**
	 * Create the CSV category terms and Markdown files, then rebuild the index.
	 *
	 * Idempotent: existing terms and files are left untouched, and a slug is
	 * remembered in the `wp2brag_seed_categories` option so later runs never
	 * delete its file, even when the line is removed from the CSV.
	 *
	 * @return array{csv:int,terms:int,files:int,errors:array<int, string>}
	 */
	public static function seed(): array {
		$stats = array(
			'csv'    => 0,
			'terms'  => 0,
			'files'  => 0,
			'errors' => array(),
		);

		$rows = self::read_csv();
		$stats['csv'] = count( $rows );

		if ( empty( $rows ) || ! class_exists( 'WP2BRAG_Generator' ) ) {
			return $stats;
		}

		$dir = wp2brag_ensure_docs_dir();

		if ( '' === $dir ) {
			$stats['errors'][] = __( 'The uploads folder could not be created.', 'cw-knowledge-base-and-ai-assistant' );

			return $stats;
		}

		$known = wp2brag_seed_categories();

		foreach ( $rows as $slug => $name ) {
			if ( ! term_exists( $slug, 'category' ) ) {
				$term = wp_insert_term(
					$name,
					'category',
					array(
						'slug' => $slug,
					)
				);

				if ( is_wp_error( $term ) ) {
					$stats['errors'][] = $term->get_error_message();
				} else {
					$stats['terms']++;
				}
			}

			$result = WP2BRAG_Generator::ensure_category_file( $name, $slug, $dir );

			if ( is_wp_error( $result ) ) {
				$stats['errors'][] = $result->get_error_message();
			} elseif ( $result ) {
				$stats['files']++;
			}

			$known[ $slug ] = $name;
		}

		update_option( 'wp2brag_seed_categories', $known, false );

		if ( $stats['files'] > 0 ) {
			// List the new category files in index.md straight away.
			WP2BRAG_Generator::reindex();
		}

		return $stats;
	}
}
