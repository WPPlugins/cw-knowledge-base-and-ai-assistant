<?php
/**
 * Render the QUESTIONS admin page.
 *
 * Only the summary counts are read here; the file list is loaded by the
 * template so the questions table is not rendered on screen.
 *
 * @package BIOQuestions
 */

defined( 'ABSPATH' ) || exit;

/**
 * Render the QUESTIONS page.
 */
function bio_questions_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die(
			esc_html__( 'You do not have permission to view this page.', 'cw-knowledge-base-and-ai-assistant' ),
			403
		);
	}

	$question_count = BIO_Questions_DB::count();
	$notice         = bio_questions_get_notice();

	include BIO_QUESTIONS_DIR . 'admin/templates/admin-page.php';
}
