<?php
/**
 * Fill empty generated BIO posts with demo answers.
 *
 * Run from the WordPress root:
 *
 *     wp eval-file wp-content/plugins/cw-knowledge-base-and-ai-assistant/includes/bio-questions/tools/fill-demo-answers.php
 *
 * Existing post content is never overwritten. Drafts stay drafts.
 *
 * @package BIOQuestions
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WP-CLI script variables are local to this file.

$failed = false;

if ( ! class_exists( 'BIO_Questions_Posts' ) ) {
	$message = 'BIO Questions is not active.';
	$failed  = true;
} else {
	$result  = BIO_Questions_Posts::fill_demo_answers();
	$message = sprintf(
		'Filled %1$d empty generated posts. Skipped %2$d with existing content. %3$d errors.',
		(int) $result['filled'],
		(int) $result['skipped'],
		(int) $result['errors']
	);
	$failed  = $result['errors'] > 0;
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	if ( $failed ) {
		WP_CLI::error( $message );
	}

	WP_CLI::success( $message );
} else {
	echo esc_html( $message ) . "\n";

	if ( $failed ) {
		exit( 1 );
	}
}
