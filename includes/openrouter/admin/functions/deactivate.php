<?php
/**
 * Deactivation.
 *
 * Keeps the credential table and every stored value. Deleting data requires
 * the explicit danger-zone action or WP2BOR_REMOVE_DATA_ON_UNINSTALL.
 *
 * @package WP2BOR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Run on deactivation.
 */
function wp2bor_deactivate() {
	// Intentionally non-destructive.
}
