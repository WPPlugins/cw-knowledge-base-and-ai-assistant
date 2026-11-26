<?php
/**
 * Admin assets for the OpenRouter page.
 *
 * @package WP2BOR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enqueue CSS and JS only on the OpenRouter page.
 *
 * @param string $hook Current admin page hook.
 */
function wp2bor_enqueue_admin_assets( $hook ) {
	$hooks = array(
		'toplevel_page_' . WP2BOR_SLUG, // Default standalone menu item.
		'cw-knowledge-base-and-ai-assistant_page_' . WP2BOR_SLUG, // wp2bor_menu_parent = "cw-knowledge-base-and-ai-assistant".
		'tools_page_' . WP2BOR_SLUG,   // wp2bor_menu_parent = "tools.php".
	);

	if ( defined( 'WP2B_SECOND_BRAIN_SLUG' ) && function_exists( 'get_plugin_page_hookname' ) ) {
		$hooks[] = get_plugin_page_hookname( WP2BOR_SLUG, WP2B_SECOND_BRAIN_SLUG );
	}

	if ( ! in_array( $hook, $hooks, true ) ) {
		return;
	}

	wp_enqueue_style(
		'wp2bor-admin-styles',
		WP2BOR_URL . 'admin/assets/css/admin-styles.css',
		array(),
		WP2BOR_VERSION
	);

	// Optional site overrides, loaded after the component stylesheet.
	$custom_path = WP2BOR_DIR . 'admin/assets/css/custom.css';

	if ( file_exists( $custom_path ) ) {
		$custom_mtime   = filemtime( $custom_path );
		$custom_version = $custom_mtime ? (string) $custom_mtime : WP2BOR_VERSION;

		wp_enqueue_style(
			'wp2bor-admin-custom',
			WP2BOR_URL . 'admin/assets/css/custom.css',
			array( 'wp2bor-admin-styles' ),
			$custom_version
		);
	}

	wp_enqueue_script(
		'wp2bor-admin-js',
		WP2BOR_URL . 'admin/assets/js/wp2b-or-admin.js',
		array(),
		WP2BOR_VERSION,
		true
	);
}
