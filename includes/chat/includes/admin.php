<?php
/**
 * wp-admin Chat screen.
 *
 * Reuses the front-end chat template and assets so the admin screen and the
 * public [wp2b_chat] page always show the same interface.
 *
 * @package WP2BChat
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin screen routing.

/**
 * Register the Chat admin menu.
 *
 * When the combined SECOND BRAIN menu is active, Chat is a submenu item and
 * its Feedback and Report screens are tabs inside the Chat page. When Chat is
 * used as a standalone plugin, the original top-level menu and submenu items
 * are kept.
 */
function wp2bchat_register_admin_menu(): void {
	$parent = defined( 'WP2B_SECOND_BRAIN_SLUG' ) ? WP2B_SECOND_BRAIN_SLUG : '';

	if ( '' !== $parent ) {
		add_submenu_page(
			$parent,
			__( 'Chat — OpenRouter', 'cw-knowledge-base-and-ai-assistant' ),
			__( 'CHAT', 'cw-knowledge-base-and-ai-assistant' ),
			'manage_options',
			WP2BCHAT_ADMIN_SLUG,
			'wp2bchat_render_admin_page',
			WP2BCHAT_ADMIN_MENU_POSITION
		);
		return;
	}

	add_menu_page(
		__( 'Chat — OpenRouter', 'cw-knowledge-base-and-ai-assistant' ),
		__( 'CHAT', 'cw-knowledge-base-and-ai-assistant' ),
		'manage_options',
		WP2BCHAT_ADMIN_SLUG,
		'wp2bchat_render_admin_page',
		WP2BCHAT_ADMIN_MENU_ICON,
		WP2BCHAT_ADMIN_MENU_POSITION
	);

	add_submenu_page(
		WP2BCHAT_ADMIN_SLUG,
		__( 'Chat Feedback', 'cw-knowledge-base-and-ai-assistant' ),
		__( 'Feedback', 'cw-knowledge-base-and-ai-assistant' ),
		'manage_options',
		'wp2b-chat-feedback',
		'wp2bchat_render_feedback_page'
	);

	add_submenu_page(
		WP2BCHAT_ADMIN_SLUG,
		__( 'Knowledge Base Report', 'cw-knowledge-base-and-ai-assistant' ),
		__( 'Report', 'cw-knowledge-base-and-ai-assistant' ),
		'manage_options',
		'wp2b-chat-report',
		'wp2bchat_render_report_page'
	);
}

/**
 * Tabs shown inside the Chat admin page.
 *
 * @return array<string, string>
 */
function wp2bchat_admin_tabs(): array {
	return array(
		'chat'     => __( 'Chat', 'cw-knowledge-base-and-ai-assistant' ),
		'feedback' => __( 'Feedback', 'cw-knowledge-base-and-ai-assistant' ),
		'report'   => __( 'Report', 'cw-knowledge-base-and-ai-assistant' ),
	);
}

/**
 * Build a URL for one Chat admin tab.
 *
 * @param string $tab Tab slug.
 * @return string
 */
function wp2bchat_admin_tab_url( string $tab ): string {
	return add_query_arg(
		array(
			'page' => WP2BCHAT_ADMIN_SLUG,
			'tab'  => $tab,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Render the Chat admin tab navigation.
 *
 * @param string $active Active tab slug.
 * @return void
 */
function wp2bchat_render_admin_tabs( string $active ): void {
	$tabs = wp2bchat_admin_tabs();

	echo '<nav class="nav-tab-wrapper wp2bchat-admin-tabs">';

	foreach ( $tabs as $slug => $label ) {
		printf(
			'<a class="nav-tab %1$s" href="%2$s">%3$s</a>',
			$active === $slug ? 'nav-tab-active' : '',
			esc_url( wp2bchat_admin_tab_url( $slug ) ),
			esc_html( $label )
		);
	}

	echo '</nav>';
}

/**
 * Render the wp-admin Chat screen.
 */
function wp2bchat_render_admin_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die(
			esc_html__( 'You do not have permission to use Chat.', 'cw-knowledge-base-and-ai-assistant' ),
			403
		);
	}

	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'chat';
	$tabs = wp2bchat_admin_tabs();

	if ( ! isset( $tabs[ $tab ] ) ) {
		$tab = 'chat';
	}

	if ( 'feedback' === $tab ) {
		wp2bchat_render_feedback_page();
		return;
	}

	if ( 'report' === $tab ) {
		wp2bchat_render_report_page();
		return;
	}

	echo '<div class="wrap wp2bchat-admin-wrap">';
	wp2bchat_render_admin_tabs( 'chat' );
	echo '<div class="wp2bchat-admin-page">';
	echo wp2bchat_render_interface(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal template markup.
	echo '</div>';
	echo '</div>';
}

/**
 * Load the chat assets on the wp-admin Chat screen only.
 *
 * @param string $hook Current admin page hook.
 */
function wp2bchat_admin_enqueue_assets( string $hook ): void {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'chat';

	if ( 'wp2b-chat-feedback' === $page || ( 'wp2b-chat' === $page && 'feedback' === $tab ) ) {
		wp2bchat_enqueue_feedback_assets();

		return;
	}

	if ( 'wp2b-chat-report' === $page || ( 'wp2b-chat' === $page && 'report' === $tab ) ) {
		wp2bchat_enqueue_report_assets();

		return;
	}

	if ( 'wp2b-chat' === $page ) {
		wp2bchat_enqueue_chat_assets( true );
	}
}

/**
 * Load the Feedback screen stylesheet and its optional override layer.
 *
 * @return void
 */
function wp2bchat_enqueue_feedback_assets(): void {
	wp_enqueue_style(
		'wp2bchat-feedback-admin',
		WP2BCHAT_URL . 'assets/admin/css/feedback.css',
		array(),
		wp2bchat_asset_version( 'assets/admin/css/feedback.css' )
	);

	$custom = WP2BCHAT_DIR . 'assets/admin/css/feedback-custom.css';

	if ( file_exists( $custom ) ) {
		wp_enqueue_style(
			'wp2bchat-feedback-admin-custom',
			WP2BCHAT_URL . 'assets/admin/css/feedback-custom.css',
			array( 'wp2bchat-feedback-admin' ),
			wp2bchat_asset_version( 'assets/admin/css/feedback-custom.css' )
		);
	}
}

/**
 * Load the Report screen stylesheet and its optional override layer.
 *
 * @return void
 */
function wp2bchat_enqueue_report_assets(): void {
	wp_enqueue_style(
		'wp2bchat-report-admin',
		WP2BCHAT_URL . 'assets/admin/css/report.css',
		array(),
		wp2bchat_asset_version( 'assets/admin/css/report.css' )
	);

	$custom = WP2BCHAT_DIR . 'assets/admin/css/report-custom.css';

	if ( file_exists( $custom ) ) {
		wp_enqueue_style(
			'wp2bchat-report-admin-custom',
			WP2BCHAT_URL . 'assets/admin/css/report-custom.css',
			array( 'wp2bchat-report-admin' ),
			wp2bchat_asset_version( 'assets/admin/css/report-custom.css' )
		);
	}
}

/**
 * Add the front-end chat body classes to the admin screen.
 *
 * The front-end component stylesheet scopes its custom properties and 18px
 * text floor to body.wp2b-chat-page. `wp2b-chat-admin` adds the wp-admin layout
 * fixes from assets/admin/css/admin.css.
 *
 * @param string $classes Space-separated admin body classes.
 * @return string
 */
function wp2bchat_admin_body_class( string $classes ): string {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'chat';

	if ( 'wp2b-chat' !== $page || in_array( $tab, array( 'feedback', 'report' ), true ) ) {
		return $classes;
	}

	return trim( $classes . ' wp2b-chat-page wp2b-chat-admin' );
}

// phpcs:enable WordPress.Security.NonceVerification.Recommended
