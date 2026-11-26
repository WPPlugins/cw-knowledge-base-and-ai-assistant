<?php
/**
 * Rebuild the RAG Markdown catalog.
 *
 * Run from the WordPress root:
 *
 *     wp eval-file wp-content/plugins/cw-knowledge-base-and-ai-assistant/includes/rag/tools/regenerate.php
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
	$result = WP2BRAG_Generator::regenerate();

	if ( is_wp_error( $result ) ) {
		$message = $result->get_error_message();
		$failed  = true;
	} else {
		$message = sprintf(
			'Catalog regenerated: %1$d posts as %2$d topic documents, %3$d categories, %4$d tags, %5$d files written (%6$s).',
			(int) $result['posts'],
			(int) $result['topics'],
			(int) $result['categories'],
			(int) $result['tags'],
			(int) $result['files'],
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
