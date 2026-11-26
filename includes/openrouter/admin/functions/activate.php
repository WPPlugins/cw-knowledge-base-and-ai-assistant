<?php
/**
 * Activation.
 *
 * Mirrors 01-WP2B-DB: activation is deliberately non-destructive and does not
 * create tables. The admin page buttons are the only place that changes the
 * schema, so activation is safe on an existing site. Saving credentials also
 * creates the table on demand as a convenience.
 *
 * @package WP2BOR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Run on activation.
 */
function wp2bor_activate() {
	update_option( 'wp2bor_activated_at', wp2bor_now(), false );
	set_transient( 'wp2bor_activation_notice_' . get_current_user_id(), 1, 60 );
}
