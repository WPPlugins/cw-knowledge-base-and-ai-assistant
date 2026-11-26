<?php
/**
 * Rebuild only the RAG index.md from the files in the docs folder.
 *
 * Use after adding or editing Markdown files directly in
 * wp-content/uploads/rag/. Category and tag files are not rewritten.
 *
 * Run from the WordPress root:
 *
 *     wp eval-file wp-content/plugins/cw-knowledge-base-and-ai-assistant/includes/rag/tools/reindex.php
 *
 * @package WP2BRAG
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WP-CLI script variables are local to this file.

$failed = false;

if ( ! class_exists( 'WP2BRAG_Generator' ) ) {
	$message = 'the RAG module is not available.';
	$failed  = true;
} else {
	$result = WP2BRAG_Generator::reindex();

	if ( is_wp_error( $result ) ) {
		$message = $result->get_error_message();
		$failed  = true;
	} else {
		$message = sprintf(
			'Index rebuilt: %1$d topics, %2$d categories, %3$d tags and %4$d additional documents (%5$s).',
			(int) $result['topics'],
			(int) $result['categories'],
			(int) $result['tags'],
			(int) $result['extras'],
			size_format( (int) $result['bytes'] )
		);
	}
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
