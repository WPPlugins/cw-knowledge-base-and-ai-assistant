<?php
/**
 * Admin-post handlers for the OpenRouter page.
 *
 * Every button posts to admin-post.php with the wp2bor_action field.
 *
 * @package WP2BOR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handle a OpenRouter action.
 */
function wp2bor_handle_action() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have access to this action.', 'cw-knowledge-base-and-ai-assistant' ), 403 );
	}

	check_admin_referer( 'wp2bor_action_nonce' );

	$action = isset( $_POST['wp2bor_action'] )
		? sanitize_key( wp_unslash( $_POST['wp2bor_action'] ) )
		: '';

	switch ( $action ) {
		case 'save':
			wp2bor_handle_save();
			break;

		case 'test':
			wp2bor_handle_test();
			break;

		case 'clear':
			wp2bor_handle_clear();
			break;

		case 'install_table':
			wp2bor_handle_install_table( false );
			break;

		case 'repair_table':
			wp2bor_handle_install_table( true );
			break;

		case 'drop_table':
			wp2bor_handle_drop_table();
			break;

		default:
			wp2bor_redirect_with_notice( 'error', __( 'Unknown action.', 'cw-knowledge-base-and-ai-assistant' ) );
	}
}
add_action( 'admin_post_wp2bor_action', 'wp2bor_handle_action' );

/**
 * Save the API key and model.
 */
function wp2bor_handle_save() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by wp2bor_handle_action().
	$user_id   = get_current_user_id();
	$api_key   = isset( $_POST['wp2bor_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['wp2bor_api_key'] ) ) ) : '';
	$model     = isset( $_POST['wp2bor_model'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['wp2bor_model'] ) ) ) : '';
	$clear_key = ! empty( $_POST['wp2bor_clear_api_key'] );
	$messages  = array();

	if ( $clear_key ) {
		WP2BOR_Secrets::forget( WP2BOR_Secrets::API_KEY );
		$messages[] = __( 'The saved API key was removed.', 'cw-knowledge-base-and-ai-assistant' );
	} elseif ( '' !== $api_key ) {
		$result = WP2BOR_Secrets::save( WP2BOR_Secrets::API_KEY, $api_key, $user_id );

		if ( is_wp_error( $result ) ) {
			wp2bor_redirect_with_notice( 'error', $result->get_error_message() );
		}

		$messages[] = __( 'The API key was encrypted and saved.', 'cw-knowledge-base-and-ai-assistant' );
	}

	if ( '' === $model ) {
		WP2BOR_Secrets::forget( WP2BOR_Secrets::MODEL );
		$messages[] = __( 'The model was cleared; the default will be used.', 'cw-knowledge-base-and-ai-assistant' );
	} else {
		$result = WP2BOR_Secrets::save( WP2BOR_Secrets::MODEL, $model, $user_id );

		if ( is_wp_error( $result ) ) {
			wp2bor_redirect_with_notice( 'error', $result->get_error_message() );
		}

		$messages[] = __( 'The model was saved.', 'cw-knowledge-base-and-ai-assistant' );
	}

	wp2bor_redirect_with_notice( 'success', implode( ' ', $messages ) );
	// phpcs:enable WordPress.Security.NonceVerification.Missing
}

/**
 * Test the stored key against OpenRouter.
 */
function wp2bor_handle_test() {
	$api_key = WP2BOR_Secrets::get( WP2BOR_Secrets::API_KEY );

	if ( '' === $api_key ) {
		wp2bor_redirect_with_notice( 'warning', __( 'Save an API key before testing the connection.', 'cw-knowledge-base-and-ai-assistant' ) );
	}

	$result = WP2BOR_API::check_key( $api_key );

	update_option(
		'wp2bor_last_test',
		array(
			'ok'      => ! empty( $result['ok'] ),
			'status'  => (int) $result['status'],
			'message' => (string) $result['message'],
			'at'      => wp2bor_now(),
		),
		false
	);

	wp2bor_redirect_with_notice( $result['ok'] ? 'success' : 'error', $result['message'] );
}

/**
 * Remove all saved credentials.
 */
function wp2bor_handle_clear() {
	WP2BOR_Secrets::forget_all();
	wp2bor_redirect_with_notice( 'success', __( 'The saved API key and model were removed.', 'cw-knowledge-base-and-ai-assistant' ) );
}

/**
 * Create or repair the credential table.
 *
 * @param bool $repair Whether this is a repair of an existing table.
 */
function wp2bor_handle_install_table( $repair = false ) {
	$ok = $repair ? WP2BOR_Schema::repair() : WP2BOR_Schema::install();

	if ( ! $ok ) {
		wp2bor_redirect_with_notice( 'error', __( 'The credential table could not be created. Check the database user privileges.', 'cw-knowledge-base-and-ai-assistant' ) );
	}

	wp2bor_redirect_with_notice(
		'success',
		$repair
			? __( 'The credential table was repaired. Existing rows were kept.', 'cw-knowledge-base-and-ai-assistant' )
			: __( 'The credential table was created or upgraded.', 'cw-knowledge-base-and-ai-assistant' )
	);
}

/**
 * Drop the credential table.
 */
function wp2bor_handle_drop_table() {
	WP2BOR_Secrets::flush_cache();

	if ( WP2BOR_Schema::drop_table() ) {
		wp2bor_redirect_with_notice( 'success', __( 'The credential table was dropped and all stored credentials are gone.', 'cw-knowledge-base-and-ai-assistant' ) );
	}

	wp2bor_redirect_with_notice( 'error', __( 'The credential table could not be dropped.', 'cw-knowledge-base-and-ai-assistant' ) );
}
