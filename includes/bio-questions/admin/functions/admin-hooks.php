<?php
/**
 * Admin lifecycle hooks.
 *
 * @package BIOQuestions
 */

defined( 'ABSPATH' ) || exit;

// Publish a generated draft once the user adds body content.
add_action( 'save_post_post', array( 'BIO_Questions_Posts', 'maybe_publish_on_save' ), 10, 3 );

/**
 * Show a one-time activation notice.
 */
function bio_questions_activation_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$key = 'bio_questions_activated_' . get_current_user_id();

	if ( ! get_transient( $key ) ) {
		return;
	}

	delete_transient( $key );

	echo '<div class="notice notice-success is-dismissible"><p>';
	echo esc_html__( 'BIO Questions is active. The question table is ready.', 'cw-knowledge-base-and-ai-assistant' );
	echo ' <a href="' . esc_url( bio_questions_url() ) . '">';
	echo esc_html__( 'Open QUESTIONS', 'cw-knowledge-base-and-ai-assistant' );
	echo '</a></p></div>';
}
add_action( 'admin_notices', 'bio_questions_activation_notice' );

/**
 * Run the schema upgrade when the stored version changes.
 */
function bio_questions_maybe_upgrade() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( get_option( 'bio_questions_db_version' ) !== BIO_QUESTIONS_DB_VERSION ) {
		BIO_Questions_DB::install();
	}

	// Seed when the plugin version changes, or when the table is empty and
	// CSV files exist. The second case covers a CSV copied into
	// uploads/questions/ after the plugin was already active.
	$needs_seed = get_option( 'bio_questions_seeded_version' ) !== BIO_QUESTIONS_VERSION;

	if (
		! $needs_seed
		&& ! get_option( 'bio_questions_skip_auto_seed' )
		&& BIO_Questions_DB::count() === 0
		&& ! empty( BIO_Questions_Seeder::get_csv_files() )
	) {
		$needs_seed = true;
	}

	if ( $needs_seed ) {
		BIO_Questions_Seeder::seed_if_empty();
		update_option( 'bio_questions_seeded_version', BIO_QUESTIONS_VERSION, false );
	}
}
add_action( 'admin_init', 'bio_questions_maybe_upgrade' );
