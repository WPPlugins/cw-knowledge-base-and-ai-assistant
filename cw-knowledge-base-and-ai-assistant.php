<?php
/**
 * Plugin Name:       CW Knowledge Base and AI Assistant
 * Description:       A knowledge base and AI assistant for WordPress: an encrypted OpenRouter key store, an AI chat interface, a Markdown RAG knowledge base, and BIO memory-jogger questions.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Craig West
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cw-knowledge-base-and-ai-assistant
 * Domain Path:       /languages
 *
 * @package WP2BSecondBrain
 */

defined( 'ABSPATH' ) || exit;

define( 'WP2B_SECOND_BRAIN_VERSION', '1.0.1' );
define( 'WP2B_SECOND_BRAIN_FILE', __FILE__ );
define( 'WP2B_SECOND_BRAIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WP2B_SECOND_BRAIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WP2B_SECOND_BRAIN_SLUG', 'cw-knowledge-base-and-ai-assistant' );

/**
 * Register the shared SECOND BRAIN admin menu.
 *
 * Every module registers its screen as a submenu of this item. The first
 * submenu entry is the overview page rendered by this callback.
 */
function wp2b_second_brain_register_menu(): void {
	add_menu_page(
		__( 'CW Knowledge Base and AI Assistant', 'cw-knowledge-base-and-ai-assistant' ),
		__( 'SECOND BRAIN', 'cw-knowledge-base-and-ai-assistant' ),
		'manage_options',
		WP2B_SECOND_BRAIN_SLUG,
		'wp2b_second_brain_render_admin_page',
		'dashicons-lightbulb',
		3.3
	);
}
add_action( 'admin_menu', 'wp2b_second_brain_register_menu', 5 );

/**
 * Render the SECOND BRAIN overview page.
 */
function wp2b_second_brain_render_admin_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'cw-knowledge-base-and-ai-assistant' ), 403 );
	}

	$screens = array(
		array(
			'slug'        => defined( 'WP2BOR_SLUG' ) ? WP2BOR_SLUG : '',
			'label'       => __( 'OpenRouter', 'cw-knowledge-base-and-ai-assistant' ),
			'description' => __( 'Store and test the OpenRouter API key and model.', 'cw-knowledge-base-and-ai-assistant' ),
		),
		array(
			'slug'        => defined( 'WP2BCHAT_ADMIN_SLUG' ) ? WP2BCHAT_ADMIN_SLUG : '',
			'label'       => __( 'Chat', 'cw-knowledge-base-and-ai-assistant' ),
			'description' => __( 'Chat with the knowledge base, review feedback and view the report.', 'cw-knowledge-base-and-ai-assistant' ),
		),
		array(
			'slug'        => defined( 'BIO_QUESTIONS_SLUG' ) ? BIO_QUESTIONS_SLUG : '',
			'label'       => __( 'Questions', 'cw-knowledge-base-and-ai-assistant' ),
			'description' => __( 'Import memory-jogger questions and manage their draft posts.', 'cw-knowledge-base-and-ai-assistant' ),
		),
		array(
			'slug'        => defined( 'WP2BRAG_SLUG' ) ? WP2BRAG_SLUG : '',
			'label'       => __( 'RAG', 'cw-knowledge-base-and-ai-assistant' ),
			'description' => __( 'Build and inspect the Markdown knowledge base.', 'cw-knowledge-base-and-ai-assistant' ),
		),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'CW Knowledge Base and AI Assistant', 'cw-knowledge-base-and-ai-assistant' ); ?></h1>
		<p><?php esc_html_e( 'Choose a module to manage.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
		<div class="wp2b-cw-knowledge-base-and-ai-assistant-grid">
			<?php foreach ( $screens as $screen ) : ?>
				<?php if ( '' === $screen['slug'] ) : ?>
					<?php continue; ?>
				<?php endif; ?>
				<div class="card">
					<h2><?php echo esc_html( $screen['label'] ); ?></h2>
					<p><?php echo esc_html( $screen['description'] ); ?></p>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $screen['slug'] ) ); ?>">
							<?php esc_html_e( 'Open', 'cw-knowledge-base-and-ai-assistant' ); ?>
						</a>
					</p>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
}

/*
 * Modules. Each module keeps its own constants and folder layout, so the
 * original plugin code can be maintained in place.
 *
 * Order matters only for readability: OpenRouter provides the API client,
 * BIO Questions provides the memory-jogger prompts, RAG builds the Markdown
 * catalog, and Chat reads the catalog and calls OpenRouter.
 */
/*
 * Each module can also be installed as a standalone plugin. Guard every load
 * so activating this combined plugin while an older single-module plugin is
 * still active cannot redeclare constants, functions or classes.
 */
if ( ! defined( 'WP2BOR_VERSION' ) ) {
	require_once WP2B_SECOND_BRAIN_DIR . 'includes/openrouter/openrouter.php';
}

if ( ! defined( 'BIO_QUESTIONS_VERSION' ) ) {
	require_once WP2B_SECOND_BRAIN_DIR . 'includes/bio-questions/bio-questions.php';
}

if ( ! defined( 'WP2BRAG_VERSION' ) ) {
	require_once WP2B_SECOND_BRAIN_DIR . 'includes/rag/wp2b-rag.php';
}

if ( ! defined( 'WP2BCHAT_VERSION' ) ) {
	require_once WP2B_SECOND_BRAIN_DIR . 'includes/chat/chat.php';
}

/*
 * Activation and deactivation.
 *
 * The module files no longer register their own hooks; the unified plugin
 * registers every module callback against this file so WordPress fires them
 * when the single plugin is activated or deactivated.
 */
if ( function_exists( 'wp2bor_activate' ) ) {
	register_activation_hook( __FILE__, 'wp2bor_activate' );
}

if ( function_exists( 'bio_questions_activate' ) ) {
	register_activation_hook( __FILE__, 'bio_questions_activate' );
}

if ( function_exists( 'wp2brag_activate' ) ) {
	register_activation_hook( __FILE__, 'wp2brag_activate' );
}

if ( function_exists( 'wp2bchat_activate' ) ) {
	register_activation_hook( __FILE__, 'wp2bchat_activate' );
}

if ( function_exists( 'wp2bor_deactivate' ) ) {
	register_deactivation_hook( __FILE__, 'wp2bor_deactivate' );
}

if ( function_exists( 'bio_questions_deactivate' ) ) {
	register_deactivation_hook( __FILE__, 'bio_questions_deactivate' );
}
