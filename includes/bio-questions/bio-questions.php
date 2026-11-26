<?php
/**
 * BIO Questions module: CSV memory-jogger questions and draft posts.
 *
 * Loaded by cw-knowledge-base-and-ai-assistant.php. Keeps its own constants and folder layout.
 *
 * @package WP2BSecondBrain
 */

defined( 'ABSPATH' ) || exit;

// Already loaded, for example by the standalone BIO Questions plugin.
if ( defined( 'BIO_QUESTIONS_VERSION' ) ) {
	return;
}

define( 'BIO_QUESTIONS_VERSION', '1.5.1' );
define( 'BIO_QUESTIONS_DB_VERSION', '1.0.0' );
define( 'BIO_QUESTIONS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BIO_QUESTIONS_URL', plugin_dir_url( __FILE__ ) );
define( 'BIO_QUESTIONS_SLUG', 'bio-questions' );

/**
 * Admin menu configuration — edit the page title, menu label, icon and
 * position here.
 */
define( 'BIO_QUESTIONS_MENU_TITLE', 'BIO Questions' ); // Page title.
define( 'BIO_QUESTIONS_MENU_NAME', 'QUESTIONS' );       // Sidebar menu label.
define( 'BIO_QUESTIONS_MENU_ICON', 'dashicons-format-chat' );
define( 'BIO_QUESTIONS_MENU_POSITION', 3.5 );

require_once BIO_QUESTIONS_DIR . 'admin/includes/helpers.php';
require_once BIO_QUESTIONS_DIR . 'admin/includes/class-bio-questions-db.php';
require_once BIO_QUESTIONS_DIR . 'admin/includes/class-bio-questions-seeder.php';
require_once BIO_QUESTIONS_DIR . 'admin/includes/class-bio-questions-posts.php';
require_once BIO_QUESTIONS_DIR . 'admin/functions/admin-hooks.php';
require_once BIO_QUESTIONS_DIR . 'admin/functions/enqueue-assets.php';
require_once BIO_QUESTIONS_DIR . 'admin/functions/render-admin-page.php';
require_once BIO_QUESTIONS_DIR . 'admin/functions/actions.php';
require_once BIO_QUESTIONS_DIR . 'admin/functions/activate.php';
require_once BIO_QUESTIONS_DIR . 'admin/functions/deactivate.php';

/**
 * Return the admin menu position.
 *
 * @return float
 */
function bio_questions_menu_position() {
	$position = defined( 'BIO_QUESTIONS_MENU_POSITION' )
		? BIO_QUESTIONS_MENU_POSITION
		: 3.5;

	return (float) apply_filters( 'bio_questions_menu_position', $position );
}

/**
 * Register the QUESTIONS admin menu.
 *
 * In the combined plugin QUESTIONS is a submenu of SECOND BRAIN; as a
 * standalone plugin it keeps its top-level menu.
 */
function bio_questions_register_menu() {
	$parent = defined( 'WP2B_SECOND_BRAIN_SLUG' ) ? WP2B_SECOND_BRAIN_SLUG : '';

	if ( '' !== $parent ) {
		add_submenu_page(
			$parent,
			__( 'BIO Questions', 'cw-knowledge-base-and-ai-assistant' ),
			__( 'QUESTIONS', 'cw-knowledge-base-and-ai-assistant' ),
			'manage_options',
			BIO_QUESTIONS_SLUG,
			'bio_questions_render_admin_page',
			bio_questions_menu_position()
		);
		return;
	}

	add_menu_page(
		__( 'BIO Questions', 'cw-knowledge-base-and-ai-assistant' ),
		__( 'QUESTIONS', 'cw-knowledge-base-and-ai-assistant' ),
		'manage_options',
		BIO_QUESTIONS_SLUG,
		'bio_questions_render_admin_page',
		BIO_QUESTIONS_MENU_ICON,
		bio_questions_menu_position()
	);
}
add_action( 'admin_menu', 'bio_questions_register_menu' );
