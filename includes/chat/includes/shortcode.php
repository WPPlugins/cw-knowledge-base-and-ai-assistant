<?php
/**
 * Shortcode registration for the Chat module.
 *
 * @package WP2BChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Render the chat interface.
 *
 * @param array<string, string>|string $atts    Shortcode attributes (unused).
 * @param string|null                  $content Enclosed content (unused).
 * @return string
 *
 * Template variables: $endpoint, $nonce, $configured, $brain_available and
 * $rag_tools (the current user may upload the transcript and rebuild
 * index.md).
 */
function wp2bchat_shortcode( $atts = array(), ?string $content = null ): string {
	$atts = shortcode_atts( array(), (array) $atts, 'wp2b_chat' );

	return wp2bchat_render_interface();
}

/**
 * Render the shared chat interface markup.
 *
 * Used by the [wp2b_chat] shortcode and the wp-admin Chat screen, so both
 * surfaces always show the same header, transcript, composer and Aa panel.
 *
 * @return string
 */
function wp2bchat_render_interface(): string {
	$endpoint        = wp2bchat_ajax_url();
	$nonce           = wp2bchat_nonce();
	$configured      = wp2bchat_is_configured();
	$brain_available = wp2bchat_2ndbrain_available();
	$rag_tools       = wp2bchat_can_manage_rag();

	ob_start();
	include WP2BCHAT_DIR . 'templates/chat-interface.php';

	return (string) ob_get_clean();
}
