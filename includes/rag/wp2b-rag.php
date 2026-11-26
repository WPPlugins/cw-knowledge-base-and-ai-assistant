<?php
/**
 * RAG module: Markdown knowledge-base generator and admin screen.
 *
 * Loaded by cw-knowledge-base-and-ai-assistant.php. Keeps its own constants and folder layout.
 *
 * @package WP2BSecondBrain
 */

defined( 'ABSPATH' ) || exit;

// Already loaded, for example by the standalone RAG plugin.
if ( defined( 'WP2BRAG_VERSION' ) ) {
	return;
}

define( 'WP2BRAG_VERSION', '2.0.0' );
define( 'WP2BRAG_FILE', __FILE__ );
define( 'WP2BRAG_DIR', plugin_dir_path( __FILE__ ) );
define( 'WP2BRAG_URL', plugin_dir_url( __FILE__ ) );
define( 'WP2BRAG_SLUG', 'wp2b-rag' );

/**
 * Admin menu configuration — edit the page title, menu label, icon and
 * position here.
 */
define( 'WP2BRAG_MENU_TITLE', 'RAG — Markdown Catalog' ); // Page title.
define( 'WP2BRAG_MENU_NAME', 'RAG' );                       // Sidebar menu label.
define( 'WP2BRAG_MENU_ICON', 'dashicons-media-text' );
define( 'WP2BRAG_MENU_POSITION', 3.9 );

// Folder inside wp-content/uploads/ that holds the Markdown catalog.
// Must match WP2BCHAT_DOCS_FOLDER in the Chat module (20-CHAT).
define( 'WP2BRAG_DOCS_FOLDER', 'rag' );

require_once WP2BRAG_DIR . 'includes/functions.php';
require_once WP2BRAG_DIR . 'includes/class-wp2brag-generator.php';
require_once WP2BRAG_DIR . 'includes/class-wp2brag-categories.php';
require_once WP2BRAG_DIR . 'includes/class-wp2brag-admin.php';
add_action( 'plugins_loaded', 'wp2brag_bootstrap' );
add_action( 'admin_menu', 'wp2brag_register_admin_menu' );

/**
 * Register the RAG admin menu.
 *
 * The page title, menu label, icon and position come from the WP2BRAG_MENU_*
 * constants defined at the top of this file. In the combined plugin RAG is a
 * submenu of SECOND BRAIN; as a standalone plugin it keeps its top-level menu.
 */
function wp2brag_register_admin_menu(): void {
	$parent = defined( 'WP2B_SECOND_BRAIN_SLUG' ) ? WP2B_SECOND_BRAIN_SLUG : '';

	if ( '' !== $parent ) {
		add_submenu_page(
			$parent,
			__( 'RAG — Markdown Catalog', 'cw-knowledge-base-and-ai-assistant' ),
			__( 'RAG', 'cw-knowledge-base-and-ai-assistant' ),
			'manage_options',
			WP2BRAG_SLUG,
			'wp2brag_render_admin_page',
			WP2BRAG_MENU_POSITION
		);
		return;
	}

	add_menu_page(
		__( 'RAG — Markdown Catalog', 'cw-knowledge-base-and-ai-assistant' ),
		__( 'RAG', 'cw-knowledge-base-and-ai-assistant' ),
		'manage_options',
		WP2BRAG_SLUG,
		'wp2brag_render_admin_page',
		WP2BRAG_MENU_ICON,
		WP2BRAG_MENU_POSITION
	);
}

/**
 * Render the RAG admin screen.
 */
function wp2brag_render_admin_page(): void {
	WP2BRAG_Admin::render_page();
}
