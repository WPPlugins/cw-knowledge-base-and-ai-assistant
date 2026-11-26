<?php
/**
 * Admin-post actions for BIO Questions.
 *
 * @package BIOQuestions
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handle every QUESTIONS action.
 */
function bio_questions_handle_action() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die(
			esc_html__( 'You do not have permission to do that.', 'cw-knowledge-base-and-ai-assistant' ),
			403
		);
	}

	check_admin_referer( 'bio_questions_action' );

	$task = isset( $_POST['bio_task'] )
		? sanitize_key( wp_unslash( $_POST['bio_task'] ) )
		: '';

	switch ( $task ) {
		case 'save_settings':
			bio_questions_save_settings();
			bio_questions_set_notice(
				'success',
				__( 'Settings saved.', 'cw-knowledge-base-and-ai-assistant' )
			);
			break;

		case 'generate_posts':
			bio_questions_save_settings();
			$result = BIO_Questions_Posts::generate(
				bio_questions_get_count(),
				bio_questions_generation_mode()
			);
			$message = sprintf(
				/* translators: 1: generated count, 2: skipped count, 3: error count. */
				__( 'Generated %1$d posts. Skipped %2$d already generated. %3$d errors.', 'cw-knowledge-base-and-ai-assistant' ),
				$result['generated'],
				$result['skipped'],
				$result['errors']
			);
			bio_questions_set_notice(
				$result['errors'] > 0 ? 'warning' : 'success',
				$message
			);
			break;

		case 'fill_demo_answers':
			$result  = BIO_Questions_Posts::fill_demo_answers();
			$message = sprintf(
				/* translators: 1: filled count, 2: skipped count, 3: error count. */
				__( 'Filled %1$d empty generated posts with demo answers. Skipped %2$d with existing content. %3$d errors.', 'cw-knowledge-base-and-ai-assistant' ),
				$result['filled'],
				$result['skipped'],
				$result['errors']
			);
			bio_questions_set_notice(
				$result['errors'] > 0 ? 'warning' : 'success',
				$message
			);
			break;

		case 'reseed_questions':
			delete_option( 'bio_questions_skip_auto_seed' );
			$seeded = BIO_Questions_Seeder::reseed();
			bio_questions_set_notice(
				$seeded ? 'success' : 'error',
				$seeded
					? __( 'Questions table cleared and reseeded.', 'cw-knowledge-base-and-ai-assistant' )
					: __( 'The questions table could not be seeded.', 'cw-knowledge-base-and-ai-assistant' )
			);
			break;

		case 'clear_questions':
			update_option( 'bio_questions_skip_auto_seed', '1', false );
			$deleted = BIO_Questions_DB::clear();
			bio_questions_set_notice(
				'success',
				sprintf(
					/* translators: %d: number of deleted question rows. */
					__( 'Cleared %d question rows. Generated posts were not removed.', 'cw-knowledge-base-and-ai-assistant' ),
					$deleted
				)
			);
			break;

		case 'clear_posts':
			$deleted = BIO_Questions_Posts::clear_generated();
			bio_questions_set_notice(
				'success',
				sprintf(
					/* translators: %d: number of deleted posts. */
					__( 'Deleted %d generated posts.', 'cw-knowledge-base-and-ai-assistant' ),
					$deleted
				)
			);
			break;

		case 'upload_file':
			$overwrite = isset( $_POST['bio_overwrite'] ) && '1' === $_POST['bio_overwrite'];
			$import    = isset( $_POST['bio_import'] ) && '1' === $_POST['bio_import'];
			$file      = isset( $_FILES['bio_csv_file'] ) ? $_FILES['bio_csv_file'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by BIO_Questions_Seeder::save_upload().
			$result    = BIO_Questions_Seeder::save_upload( $file, $overwrite );

			if ( empty( $result['success'] ) ) {
				bio_questions_set_notice( 'error', $result['message'] );
				break;
			}

			$message = $result['message'];

			if ( $import && ! empty( $result['path'] ) ) {
				$inserted = BIO_Questions_Seeder::load_file( $result['path'] );
				$message .= ' ' . sprintf(
					/* translators: %d: number of newly inserted questions. */
					__( 'Loaded %d new question(s) into the questions table.', 'cw-knowledge-base-and-ai-assistant' ),
					$inserted
				);
			}

			bio_questions_set_notice( 'success', $message );
			break;

		case 'delete_file':
			$name   = isset( $_POST['bio_file'] )
				? sanitize_file_name( wp_unslash( $_POST['bio_file'] ) )
				: '';
			$deleted = BIO_Questions_Seeder::delete_file( $name );
			bio_questions_set_notice(
				$deleted ? 'success' : 'error',
				$deleted
					? sprintf(
						/* translators: %s: CSV filename. */
						__( 'Deleted %s from uploads/questions. Questions already loaded into the table were kept.', 'cw-knowledge-base-and-ai-assistant' ),
						$name
					)
					: __( 'The CSV file could not be deleted.', 'cw-knowledge-base-and-ai-assistant' )
			);
			break;

		case 'import_file':
			$name = isset( $_POST['bio_file'] )
				? sanitize_file_name( wp_unslash( $_POST['bio_file'] ) )
				: '';
			$path = BIO_Questions_Seeder::file_path( $name );

			if ( '' === $path ) {
				bio_questions_set_notice(
					'error',
					__( 'The CSV file could not be found in uploads/questions.', 'cw-knowledge-base-and-ai-assistant' )
				);
				break;
			}

			$inserted = BIO_Questions_Seeder::load_file( $path );
			bio_questions_set_notice(
				'success',
				sprintf(
					/* translators: 1: inserted count, 2: CSV filename. */
					__( 'Loaded %1$d new question(s) from %2$s. Duplicates were skipped.', 'cw-knowledge-base-and-ai-assistant' ),
					$inserted,
					$name
				)
			);
			break;

		case 'drop_table':
			BIO_Questions_DB::drop();
			bio_questions_set_notice(
				'success',
				__( 'The questions table has been removed. Reseed or reactivate the plugin to recreate it.', 'cw-knowledge-base-and-ai-assistant' )
			);
			break;

		default:
			bio_questions_set_notice(
				'error',
				__( 'Unknown action.', 'cw-knowledge-base-and-ai-assistant' )
			);
			break;
	}

	wp_safe_redirect( bio_questions_url() );
	exit;
}
add_action( 'admin_post_bio_questions_action', 'bio_questions_handle_action' );

/**
 * Download a CSV file from uploads/questions.
 *
 * Uses a GET request with a per-file nonce so the browser saves the file.
 */
function bio_questions_download_file() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die(
			esc_html__( 'You do not have permission to do that.', 'cw-knowledge-base-and-ai-assistant' ),
			403
		);
	}

	$name = isset( $_GET['bio_file'] )
		? sanitize_file_name( wp_unslash( $_GET['bio_file'] ) )
		: '';

	check_admin_referer( 'bio_questions_download_' . $name );

	$path = BIO_Questions_Seeder::file_path( $name );

	if ( '' === $path ) {
		wp_die(
			esc_html__( 'The CSV file could not be found.', 'cw-knowledge-base-and-ai-assistant' ),
			404
		);
	}

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $name . '"' );
	header( 'Content-Length: ' . (string) filesize( $path ) );

	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}

	WP_Filesystem();

	global $wp_filesystem;

	$contents = $wp_filesystem ? $wp_filesystem->get_contents( $path ) : false;

	if ( false === $contents ) {
		wp_die(
			esc_html__( 'The CSV file could not be read.', 'cw-knowledge-base-and-ai-assistant' ),
			404
		);
	}

	echo $contents; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download response.
	exit;
}
add_action( 'admin_post_bio_questions_download', 'bio_questions_download_file' );

/**
 * Save the QUESTIONS settings.
 */
function bio_questions_save_settings() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by bio_questions_handle_action().
	$count = isset( $_POST['bio_count'] )
		? absint( wp_unslash( $_POST['bio_count'] ) )
		: bio_questions_default_count();
	$count = max( 1, min( 200, $count ) );

	$delete_table = isset( $_POST['bio_delete_table_on_uninstall'] ) ? '1' : '0';
	$mode         = isset( $_POST['bio_generation_mode'] )
		? sanitize_key( wp_unslash( $_POST['bio_generation_mode'] ) )
		: bio_questions_generation_mode();

	if ( ! in_array( $mode, array( 'sequential', 'random' ), true ) ) {
		$mode = 'sequential';
	}

	update_option( 'bio_questions_count', $count );
	update_option( 'bio_questions_delete_table_on_uninstall', $delete_table );
	update_option( 'bio_questions_generation_mode', $mode );
	// phpcs:enable WordPress.Security.NonceVerification.Missing
}
