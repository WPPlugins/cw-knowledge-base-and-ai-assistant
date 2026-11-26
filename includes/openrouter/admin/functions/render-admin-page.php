<?php
/**
 * Admin page renderer.
 *
 * @package WP2BOR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Render the OpenRouter admin page.
 */
function wp2bor_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have access to this page.', 'cw-knowledge-base-and-ai-assistant' ), 403 );
	}

	include WP2BOR_DIR . 'admin/templates/wp2b-or-admin-template.php';
}
