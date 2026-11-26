<?php
/**
 * Uninstall CW Knowledge Base and AI Assistant.
 *
 * The knowledge base and the feedback table are deliberately kept by default.
 * The encrypted OpenRouter credentials and the BIO questions table are only
 * dropped when the site owner explicitly opted in.
 *
 * @package WP2BSecondBrain
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall removes plugin-owned tables.

global $wpdb;

/*
 * OpenRouter: keep the encrypted credential table unless the site owner
 * defined WP2BOR_REMOVE_DATA_ON_UNINSTALL.
 */
if ( defined( 'WP2BOR_REMOVE_DATA_ON_UNINSTALL' ) && WP2BOR_REMOVE_DATA_ON_UNINSTALL ) {
	$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}wp2bor_secrets`" ); // phpcs:ignore WordPress.DB.PreparedSQL
	delete_option( 'wp2bor_db_version' );
	delete_option( 'wp2bor_activated_at' );
	delete_option( 'wp2bor_last_test' );
}

/*
 * BIO Questions: keep the questions table unless the admin enabled the
 * delete-table option on the QUESTIONS screen.
 */
if ( '1' === (string) get_option( 'bio_questions_delete_table_on_uninstall', '0' ) ) {
	$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}bio_questions`" ); // phpcs:ignore WordPress.DB.PreparedSQL
}

delete_option( 'bio_questions_count' );
delete_option( 'bio_questions_post_status' );
delete_option( 'bio_questions_delete_table_on_uninstall' );
delete_option( 'bio_questions_db_version' );

/*
 * Chat: remove the generated chat page and its options. The feedback table is
 * kept, matching the original the Chat module behaviour.
 */
$wp2b_page_id = (int) get_option( 'wp2bchat_page_id', 0 );

if ( $wp2b_page_id > 0 ) {
	wp_delete_post( $wp2b_page_id, true );
}

delete_option( 'wp2bchat_page_id' );
delete_option( 'wp2bchat_version' );
delete_option( 'wp2bchat_feedback_db_version' );

/*
 * RAG: keep uploads/rag and the generated Markdown files. Only the bookkeeping
 * options are removed.
 */
delete_option( 'wp2brag_version' );
delete_option( 'wp2brag_last_generated' );
delete_option( 'wp2brag_last_indexed' );
delete_option( 'wp2brag_seed_categories' );
delete_option( 'wp2brag_stats' );
