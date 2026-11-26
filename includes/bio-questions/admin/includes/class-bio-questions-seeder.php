<?php
/**
 * Seed questions for BIO Questions from CSV files in uploads/questions.
 *
 * @package BIOQuestions
 */

defined( 'ABSPATH' ) || exit;

/**
 * Seed data for the questions table from CSV files in uploads/questions.
 */
class BIO_Questions_Seeder {

	/**
	 * The uploads/questions directory path.
	 *
	 * @return string
	 */
	private static function uploads_dir() {
		$uploads = wp_upload_dir();

		if ( empty( $uploads['basedir'] ) ) {
			return '';
		}

		return trailingslashit( $uploads['basedir'] ) . 'questions';
	}

	/**
	 * Return the WordPress filesystem instance.
	 *
	 * @return WP_Filesystem_Base|null
	 */
	private static function filesystem() {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! $wp_filesystem ) {
			WP_Filesystem();
		}

		return $wp_filesystem ? $wp_filesystem : null;
	}

	/**
	 * Public path to the CSV directory, for the admin screen.
	 *
	 * @return string
	 */
	public static function uploads_dir_path() {
		return self::uploads_dir();
	}

	/**
	 * Create uploads/questions and its silence stub when needed.
	 *
	 * @return string Directory path, or an empty string on failure.
	 */
	private static function ensure_uploads_dir() {
		$dir = self::uploads_dir();

		if ( '' === $dir ) {
			return '';
		}

		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		if ( is_dir( $dir ) && ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php
// Silence is golden.
" );
		}

		return is_dir( $dir ) ? $dir : '';
	}

	/**
	 * Install the table and seed questions from CSVs when the table is empty.
	 *
	 * @return bool True when at least one question was inserted.
	 */
	public static function seed_if_empty() {
		BIO_Questions_DB::install();

		if ( BIO_Questions_DB::count() > 0 ) {
			return false;
		}

		return self::load_from_csvs();
	}

	/**
	 * Clear the table and insert the full seed set from CSV files.
	 *
	 * @return bool True when at least one question was inserted.
	 */
	public static function reseed() {
		BIO_Questions_DB::install();
		BIO_Questions_DB::clear();
		return self::load_from_csvs();
	}

	/**
	 * Sanitise and validate a CSV filename for the questions folder.
	 *
	 * @param string $name Raw filename.
	 * @return string Safe filename, or an empty string when invalid.
	 */
	public static function validate_filename( $name ) {
		$name = wp_basename( sanitize_file_name( (string) $name ) );

		if ( '' === $name || '.' === $name[0] ) {
			return '';
		}

		if ( '.csv' !== strtolower( substr( $name, -4 ) ) ) {
			return '';
		}

		return $name;
	}

	/**
	 * Resolve a CSV filename to a path inside uploads/questions.
	 *
	 * @param string $name CSV filename.
	 * @return string Absolute path, or an empty string when not found.
	 */
	public static function file_path( $name ) {
		$dir  = self::ensure_uploads_dir();
		$name = self::validate_filename( $name );

		if ( '' === $dir || '' === $name ) {
			return '';
		}

		$path = $dir . '/' . $name;

		return ( is_file( $path ) && is_readable( $path ) ) ? $path : '';
	}

	/**
	 * Detail every CSV file in uploads/questions, including row counts.
	 *
	 * @return array<int, array{name: string, count: int, size: int, modified: int}>
	 */
	public static function get_file_info() {
		$files = self::get_csv_files();
		$info  = array();

		sort( $files );

		foreach ( $files as $file ) {
			if ( ! is_file( $file ) ) {
				continue;
			}

			$info[] = array(
				'name'     => basename( $file ),
				'count'    => count( self::parse_csv( $file ) ),
				'size'     => (int) filesize( $file ),
				'modified' => (int) filemtime( $file ),
			);
		}

		return $info;
	}

	/**
	 * Store an uploaded CSV in uploads/questions.
	 *
	 * @param array<string, mixed> $file      Entry from $_FILES.
	 * @param bool                 $overwrite Whether an existing file may be replaced.
	 * @return array{success: bool, message: string, path?: string, name?: string}
	 */
	public static function save_upload( $file, $overwrite = false ) {
		if ( ! is_array( $file ) || empty( $file['name'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'No file was uploaded.', 'cw-knowledge-base-and-ai-assistant' ),
			);
		}

		if ( ! empty( $file['error'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'The upload failed. Please try again.', 'cw-knowledge-base-and-ai-assistant' ),
			);
		}

		if (
			empty( $file['tmp_name'] )
			|| ! is_uploaded_file( $file['tmp_name'] )
		) {
			return array(
				'success' => false,
				'message' => __( 'The uploaded file could not be verified.', 'cw-knowledge-base-and-ai-assistant' ),
			);
		}

		if ( ! empty( $file['size'] ) && (int) $file['size'] > 5 * MB_IN_BYTES ) {
			return array(
				'success' => false,
				'message' => __( 'CSV files must be 5 MB or smaller.', 'cw-knowledge-base-and-ai-assistant' ),
			);
		}

		$name = self::validate_filename( $file['name'] );

		if ( '' === $name ) {
			return array(
				'success' => false,
				'message' => __( 'Only .csv files can be uploaded.', 'cw-knowledge-base-and-ai-assistant' ),
			);
		}

		$dir = self::ensure_uploads_dir();

		if ( '' === $dir ) {
			return array(
				'success' => false,
				'message' => __( 'The uploads/questions folder could not be created.', 'cw-knowledge-base-and-ai-assistant' ),
			);
		}

		if ( count( self::parse_csv( $file['tmp_name'] ) ) < 1 ) {
			return array(
				'success' => false,
				'message' => __( 'The uploaded CSV has no questions. The first row must be the header question,category,tag.', 'cw-knowledge-base-and-ai-assistant' ),
			);
		}

		$path = $dir . '/' . $name;

		if ( file_exists( $path ) && ! $overwrite ) {
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: CSV filename. */
					__( '%s already exists. Tick Replace existing file to overwrite it.', 'cw-knowledge-base-and-ai-assistant' ),
					$name
				),
			);
		}

		$filesystem = self::filesystem();

		if ( ! $filesystem || ! $filesystem->move( $file['tmp_name'], $path, true ) ) {
			return array(
				'success' => false,
				'message' => __( 'The file could not be moved into uploads/questions.', 'cw-knowledge-base-and-ai-assistant' ),
			);
		}

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %s: CSV filename. */
				__( '%s uploaded to uploads/questions.', 'cw-knowledge-base-and-ai-assistant' ),
				$name
			),
			'path'    => $path,
			'name'    => $name,
		);
	}

	/**
	 * Delete a CSV file from uploads/questions.
	 *
	 * @param string $name CSV filename.
	 * @return bool True when the file was removed.
	 */
	public static function delete_file( $name ) {
		$path = self::file_path( $name );

		if ( '' === $path ) {
			return false;
		}

		return (bool) wp_delete_file( $path );
	}

	/**
	 * Find all CSV files in uploads/questions.
	 *
	 * @return array<int, string> Absolute file paths.
	 */
	public static function get_csv_files() {
		$dir = self::ensure_uploads_dir();

		if ( '' === $dir ) {
			return array();
		}

		$files = glob( $dir . '/*.csv' );

		return is_array( $files ) ? $files : array();
	}

	/**
	 * Parse a CSV file and return rows.
	 *
	 * Expects the first row to be a header.
	 * Columns: question, category, tag
	 *
	 * @param string $file Absolute path to a CSV file.
	 * @return array<int, array{question: string, category: string, tag: string}>
	 */
	public static function parse_csv( $file ) {
		$rows = array();

		if ( ! is_readable( $file ) ) {
			return $rows;
		}

		$filesystem = self::filesystem();
		$contents   = $filesystem ? $filesystem->get_contents( $file ) : false;

		if ( false === $contents ) {
			return $rows;
		}

		$lines = preg_split( '/\r\n|\r|\n/', (string) $contents );

		if ( ! is_array( $lines ) || count( $lines ) < 2 ) {
			return $rows;
		}

		array_shift( $lines );

		foreach ( $lines as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}

			$data = str_getcsv( $line, ',', '"', '\\' );

			if ( ! is_array( $data ) || count( $data ) < 2 ) {
				continue;
			}

			$question = isset( $data[0] ) ? trim( (string) $data[0] ) : '';
			$category = isset( $data[1] ) ? trim( (string) $data[1] ) : '';
			$tag      = isset( $data[2] ) ? trim( (string) $data[2] ) : '';

			if ( '' === $question || '' === $category ) {
				continue;
			}

			$rows[] = array(
				'question' => $question,
				'category' => $category,
				'tag'      => $tag,
			);
		}

		return $rows;
	}

	/**
	 * Load all questions from CSV files, skipping duplicates already in the table.
	 *
	 * @return bool True when at least one question was inserted.
	 */
	public static function load_from_csvs() {
		$inserted = 0;
		$existing = self::get_existing_questions();

		foreach ( self::get_csv_files() as $file ) {
			$inserted += self::import_file( $file, $existing );
		}

		return $inserted > 0;
	}

	/**
	 * Load the questions from one CSV file, skipping duplicates.
	 *
	 * @param string $file Absolute path to a CSV file.
	 * @return int Number of inserted questions.
	 */
	public static function load_file( $file ) {
		$existing = self::get_existing_questions();

		return self::import_file( $file, $existing );
	}

	/**
	 * Insert rows from one CSV file, sharing the duplicate lookup.
	 *
	 * @param string             $file     Absolute path to a CSV file.
	 * @param array<string, true> $existing Existing question keys, updated in place.
	 * @return int Number of inserted questions.
	 */
	private static function import_file( $file, &$existing ) {
		$inserted = 0;

		foreach ( self::parse_csv( $file ) as $row ) {
			$key = md5( $row['question'] . '|' . $row['category'] );

			if ( isset( $existing[ $key ] ) ) {
				continue;
			}

			$result = BIO_Questions_DB::insert(
				$row['question'],
				$row['category'],
				$row['tag']
			);

			if ( false !== $result ) {
				$existing[ $key ] = true;
				$inserted++;
			}
		}

		return $inserted;
	}

	/**
	 * Return a lookup of existing questions for duplicate prevention.
	 *
	 * @return array<string, true>
	 */
	private static function get_existing_questions() {
		$existing = array();
		$rows     = BIO_Questions_DB::get_questions();

		foreach ( $rows as $row ) {
			$question = isset( $row['question'] ) ? (string) $row['question'] : '';
			$category = isset( $row['category'] ) ? (string) $row['category'] : '';

			if ( '' !== $question && '' !== $category ) {
				$key              = md5( $question . '|' . $category );
				$existing[ $key ] = true;
			}
		}

		return $existing;
	}
}
