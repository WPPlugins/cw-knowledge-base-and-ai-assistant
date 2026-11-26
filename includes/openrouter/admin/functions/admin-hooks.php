<?php
/**
 * Admin menu and notices for the OpenRouter key store.
 *
 * When the combined plugin is active, the page is a submenu of SECOND BRAIN.
 * When OpenRouter is installed as a standalone plugin it keeps its own top-level
 * site-admin menu item. The wp2bor_menu_parent filter can override the parent.
 *
 * @package WP2BOR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menu position in the wp-admin sidebar.
 *
 * Set WP2BOR_MENU_POSITION in openrouter.php to change it. 3.4 places the item
 * directly below 01 WP2B DB (3.3). The wp2bor_menu_position filter can override
 * it without editing the file.
 *
 * @return float
 */
function wp2bor_menu_position() {
	$position = defined( 'WP2BOR_MENU_POSITION' ) ? WP2BOR_MENU_POSITION : 3.4;

	return (float) apply_filters( 'wp2bor_menu_position', $position );
}

/**
 * Optional parent slug. Empty means a top-level site-admin menu item. In the
 * combined plugin the default parent is the SECOND BRAIN menu.
 *
 * Examples:
 *
 *     add_filter( 'wp2bor_menu_parent', fn() => 'cw-knowledge-base-and-ai-assistant' );       // WP2B → OpenRouter
 *     add_filter( 'wp2bor_menu_parent', fn() => 'tools.php' ); // Tools → OpenRouter
 *
 * @return string
 */
function wp2bor_menu_parent() {
	$parent = (string) apply_filters( 'wp2bor_menu_parent', '' );

	if ( '' === $parent && defined( 'WP2B_SECOND_BRAIN_SLUG' ) ) {
		$parent = WP2B_SECOND_BRAIN_SLUG;
	}

	return $parent;
}

/**
 * Register the OpenRouter admin page.
 */
function wp2bor_admin_menu() {
	$parent   = wp2bor_menu_parent();
	$position = wp2bor_menu_position();
	$icon     = defined( 'WP2BOR_MENU_ICON' )
		? WP2BOR_MENU_ICON
		: 'dashicons-admin-network';

	if ( '' !== $parent ) {
		add_submenu_page(
			$parent,
			__( 'OpenRouter — Secure Key Store', 'cw-knowledge-base-and-ai-assistant' ),
			__( 'OPENROUTER', 'cw-knowledge-base-and-ai-assistant' ),
			'manage_options',
			WP2BOR_SLUG,
			'wp2bor_render_admin_page',
			$position
		);
		return;
	}

	add_menu_page(
		__( 'OpenRouter — Secure Key Store', 'cw-knowledge-base-and-ai-assistant' ),
		__( 'OPENROUTER', 'cw-knowledge-base-and-ai-assistant' ),
		'manage_options',
		WP2BOR_SLUG,
		'wp2bor_render_admin_page',
		$icon,
		$position
	);
}
add_action( 'admin_menu', 'wp2bor_admin_menu', 20 );

/**
 * One-time activation notice pointing at the page.
 */
function wp2bor_activation_notice() {
	$key = 'wp2bor_activation_notice_' . get_current_user_id();
	if ( ! get_transient( $key ) ) {
		return;
	}
	delete_transient( $key );

	echo '<div class="notice notice-success is-dismissible"><p><strong>'
		. esc_html__( 'OpenRouter is active.', 'cw-knowledge-base-and-ai-assistant' )
		. '</strong> '
		. esc_html__( 'Add your OpenRouter API key and model on the SECOND BRAIN → OpenRouter screen.', 'cw-knowledge-base-and-ai-assistant' )
		. ' '
		. '<a class="button button-primary" href="' . esc_url( wp2bor_admin_url() ) . '">'
		. esc_html__( 'Open OpenRouter settings', 'cw-knowledge-base-and-ai-assistant' )
		. '</a></p></div>';
}
add_action( 'admin_notices', 'wp2bor_activation_notice' );
