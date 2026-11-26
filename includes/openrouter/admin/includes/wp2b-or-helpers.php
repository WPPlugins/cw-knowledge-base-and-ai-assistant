<?php
/**
 * Shared helpers and the public API for other plugins.
 *
 * The wp2bor_* functions at the bottom of this file are the supported way for
 * any other plugin, theme or shortcode to read the stored credentials.
 *
 * @package WP2BOR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Current UTC datetime in MySQL format.
 *
 * @return string
 */
function wp2bor_now() {
	return current_time( 'mysql', true );
}

/**
 * Admin URL for the OpenRouter page.
 *
 * @param array $args Extra query args.
 * @return string
 */
function wp2bor_admin_url( $args = array() ) {
	return add_query_arg(
		array_merge( array( 'page' => WP2BOR_SLUG ), $args ),
		admin_url( 'admin.php' )
	);
}

/**
 * Store a one-time notice for the current user.
 *
 * @param string $type    success|warning|error|info.
 * @param string $message Message.
 */
function wp2bor_set_notice( $type, $message ) {
	set_transient(
		'wp2bor_notice_' . get_current_user_id(),
		array(
			'type'    => $type,
			'message' => $message,
		),
		60
	);
}

/**
 * Read and clear the current user's notice.
 *
 * @return array|null
 */
function wp2bor_get_notice() {
	$key    = 'wp2bor_notice_' . get_current_user_id();
	$notice = get_transient( $key );
	if ( $notice ) {
		delete_transient( $key );
	}
	return is_array( $notice ) ? $notice : null;
}

/**
 * Redirect back to the OpenRouter page with a notice.
 *
 * @param string $type    Notice type.
 * @param string $message Message.
 */
function wp2bor_redirect_with_notice( $type, $message ) {
	wp2bor_set_notice( $type, $message );
	wp_safe_redirect( wp2bor_admin_url() );
	exit;
}

/**
 * Mask a secret for display. Only the last four characters are kept.
 *
 * @param string $value Plain secret.
 * @return string
 */
function wp2bor_mask_secret( $value ) {
	$value = (string) $value;
	$len   = strlen( $value );

	if ( 0 === $len ) {
		return '';
	}

	if ( $len <= 8 ) {
		return str_repeat( '•', 10 );
	}

	return str_repeat( '•', 12 ) . substr( $value, -4 );
}

/**
 * Default model, filterable by site owners.
 *
 * @return string
 */
function wp2bor_default_model() {
	return (string) apply_filters( 'wp2bor_default_model', WP2BOR_DEFAULT_MODEL );
}

/*
 * -------------------------------------------------------------------------
 * Public integration API.
 * -------------------------------------------------------------------------
 */

/**
 * Get the decrypted OpenRouter API key.
 *
 * Returns an empty string when no key is stored or decryption fails.
 *
 * @return string
 */
function wp2bor_get_api_key() {
	$key = WP2BOR_Secrets::get( WP2BOR_Secrets::API_KEY );
	return (string) apply_filters( 'wp2bor_api_key', $key );
}

/**
 * Get the stored OpenRouter model, or the default when none is stored.
 *
 * @param string $default Optional override for the fallback.
 * @return string
 */
function wp2bor_get_model( $default = '' ) {
	$model = WP2BOR_Secrets::get( WP2BOR_Secrets::MODEL );

	if ( '' === $model ) {
		$model = '' !== $default ? $default : wp2bor_default_model();
	}

	return (string) apply_filters( 'wp2bor_model', $model );
}

/**
 * Get every credential and its metadata in one array.
 *
 * Useful for client libraries:
 *
 *     $config = wp2bor_get_settings();
 *     // $config['api_key'], $config['model'], $config['configured']
 *
 * @return array
 */
function wp2bor_get_settings() {
	$api_key = wp2bor_get_api_key();
	$model   = wp2bor_get_model();

	return (array) apply_filters(
		'wp2bor_settings',
		array(
			'api_key'    => $api_key,
			'model'      => $model,
			'configured' => '' !== $api_key,
			'updated_at' => WP2BOR_Secrets::updated_at( WP2BOR_Secrets::API_KEY ),
		)
	);
}

/**
 * Whether an API key has been stored.
 *
 * @return bool
 */
function wp2bor_is_configured() {
	return WP2BOR_Secrets::exists( WP2BOR_Secrets::API_KEY );
}
