<?php
/**
 * Activation for BIO Questions.
 *
 * @package BIOQuestions
 */

defined( 'ABSPATH' ) || exit;

/**
 * Install the table, seed questions and show a welcome notice.
 */
function bio_questions_activate() {
	delete_option( 'bio_questions_skip_auto_seed' );
	BIO_Questions_Seeder::seed_if_empty();
	update_option( 'bio_questions_seeded_version', BIO_QUESTIONS_VERSION, false );

	set_transient(
		'bio_questions_activated_' . get_current_user_id(),
		1,
		60
	);
}
