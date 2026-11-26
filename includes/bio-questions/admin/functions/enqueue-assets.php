<?php
/**
 * Admin assets for BIO Questions.
 *
 * @package BIOQuestions
 */

defined( 'ABSPATH' ) || exit;

/**
 * Load CSS and JS only on the QUESTIONS page.
 *
 * @param string $hook Current admin page hook.
 */
function bio_questions_enqueue_admin_assets( $hook ) {
	$hooks = array( 'toplevel_page_' . BIO_QUESTIONS_SLUG );

	if ( defined( 'WP2B_SECOND_BRAIN_SLUG' ) && function_exists( 'get_plugin_page_hookname' ) ) {
		$hooks[] = get_plugin_page_hookname( BIO_QUESTIONS_SLUG, WP2B_SECOND_BRAIN_SLUG );
	}

	if ( ! in_array( $hook, $hooks, true ) ) {
		return;
	}

	$css = BIO_QUESTIONS_DIR . 'admin/assets/css/admin.css';
	$js  = BIO_QUESTIONS_DIR . 'admin/assets/js/admin.js';

	wp_enqueue_style(
		'bio-questions-admin',
		BIO_QUESTIONS_URL . 'admin/assets/css/admin.css',
		array(),
		(string) filemtime( $css )
	);

	wp_enqueue_script(
		'bio-questions-admin',
		BIO_QUESTIONS_URL . 'admin/assets/js/admin.js',
		array(),
		(string) filemtime( $js ),
		true
	);
}
add_action( 'admin_enqueue_scripts', 'bio_questions_enqueue_admin_assets' );
