<?php
/**
 * Shared helpers for BIO Questions.
 *
 * @package BIOQuestions
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return the questions table name.
 *
 * @return string
 */
function bio_questions_table() {
	global $wpdb;

	return $wpdb->prefix . 'bio_questions';
}

/**
 * Return the admin page URL.
 *
 * @param array<string, mixed> $args Optional query arguments.
 * @return string
 */
function bio_questions_url( $args = array() ) {
	$args = array_merge( array( 'page' => BIO_QUESTIONS_SLUG ), $args );

	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

/**
 * Store a one-shot admin notice for the current user.
 *
 * @param string $type    Notice type: success, warning or error.
 * @param string $message Notice message.
 */
function bio_questions_set_notice( $type, $message ) {
	set_transient(
		'bio_questions_notice_' . get_current_user_id(),
		array( 'type' => $type, 'message' => $message ),
		60
	);
}

/**
 * Read and clear the current user's admin notice.
 *
 * @return array<string, string>|null
 */
function bio_questions_get_notice() {
	$key    = 'bio_questions_notice_' . get_current_user_id();
	$notice = get_transient( $key );

	if ( false === $notice ) {
		return null;
	}

	delete_transient( $key );

	return is_array( $notice ) ? $notice : null;
}

/**
 * Return the BIO prefix used for generated categories.
 *
 * @return string
 */
function bio_questions_prefix() {
	return 'BIO-';
}

/**
 * Return the default number of questions to generate as posts.
 *
 * @return int
 */
function bio_questions_default_count() {
	return 10;
}

/**
 * Return the saved number of questions to generate.
 *
 * @return int
 */
function bio_questions_get_count() {
	$count = (int) get_option( 'bio_questions_count', bio_questions_default_count() );

	return max( 1, min( 200, $count ) );
}

/**
 * Order used when generating posts from unused questions.
 *
 * @return string sequential|random
 */
function bio_questions_generation_mode() {
	$mode = (string) get_option( 'bio_questions_generation_mode', 'sequential' );

	return in_array( $mode, array( 'sequential', 'random' ), true ) ? $mode : 'sequential';
}

/**
 * Whether the questions table should be deleted on uninstall.
 *
 * @return bool
 */
function bio_questions_delete_table_on_uninstall() {
	return '1' === (string) get_option( 'bio_questions_delete_table_on_uninstall', '0' );
}
