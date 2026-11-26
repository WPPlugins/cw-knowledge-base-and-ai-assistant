<?php
/**
 * Chat module: AI chat interface, feedback and transcript upload.
 *
 * Loaded by cw-knowledge-base-and-ai-assistant.php. Keeps its own constants and folder layout.
 *
 * @package WP2BSecondBrain
 */

defined( 'ABSPATH' ) || exit;

// Already loaded, for example by the standalone Chat plugin.
if ( defined( 'WP2BCHAT_VERSION' ) ) {
	return;
}

define( 'WP2BCHAT_VERSION', '2.1.0' );
define( 'WP2BCHAT_FEEDBACK_DB_VERSION', '1.0.0' );
define( 'WP2BCHAT_FILE', __FILE__ );
define( 'WP2BCHAT_DIR', plugin_dir_path( __FILE__ ) );
define( 'WP2BCHAT_URL', plugin_dir_url( __FILE__ ) );
define( 'WP2BCHAT_SLUG', 'wp2b-chat' );

// Admin screen. The menu position sits just above the RAG / 2nd Brain
// screens (3.9) and below the WP2B DB menu (3.3).
define( 'WP2BCHAT_ADMIN_SLUG', 'wp2b-chat' );
define( 'WP2BCHAT_ADMIN_MENU_TITLE', 'Chat — OpenRouter' );
define( 'WP2BCHAT_ADMIN_MENU_NAME', 'CHAT' );
define( 'WP2BCHAT_ADMIN_MENU_ICON', 'dashicons-format-chat' );
define( 'WP2BCHAT_ADMIN_MENU_POSITION', 3.33 );

// Folder inside wp-content/uploads/ that holds the RAG knowledge base.
// Must match WP2BRAG_DOCS_FOLDER in the RAG module (25-RAG).
define( 'WP2BCHAT_DOCS_FOLDER', 'rag' );

// Folder inside wp-content/uploads/ that holds the 2nd Brain wiki (optional
// second source). Must match the output folder of 12 2nd Brain (00-2nd-BRAIN).
define( 'WP2BCHAT_2NDBRAIN_FOLDER', '2ndbrain' );

// Legacy 2nd Brain folder name, still read when the new folder is absent.
define( 'WP2BCHAT_2NDBRAIN_LEGACY_FOLDER', 'SECOND BRAIN' );

require_once WP2BCHAT_DIR . 'includes/functions.php';
require_once WP2BCHAT_DIR . 'includes/rag-tools.php';
require_once WP2BCHAT_DIR . 'includes/docs-tool.php';
require_once WP2BCHAT_DIR . 'includes/markdown.php';
require_once WP2BCHAT_DIR . 'includes/ajax.php';
require_once WP2BCHAT_DIR . 'includes/feedback.php';
require_once WP2BCHAT_DIR . 'includes/report.php';
require_once WP2BCHAT_DIR . 'includes/shortcode.php';
require_once WP2BCHAT_DIR . 'includes/admin.php';
add_action( 'init', 'wp2bchat_maybe_ensure_page' );
add_action( 'wp_enqueue_scripts', 'wp2bchat_enqueue_assets', 40 );
add_action( 'admin_enqueue_scripts', 'wp2bchat_admin_enqueue_assets', 40 );
add_action( 'admin_menu', 'wp2bchat_register_admin_menu' );
add_filter( 'admin_body_class', 'wp2bchat_admin_body_class' );
add_filter( 'body_class', 'wp2bchat_body_class' );
add_action( 'admin_notices', 'wp2bchat_activation_notice' );
add_action( 'admin_notices', 'wp2bchat_docs_notice' );

add_shortcode( 'wp2b_chat', 'wp2bchat_shortcode' );
