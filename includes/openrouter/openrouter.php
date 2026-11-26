<?php
/**
 * OpenRouter module: secure API key storage and model settings.
 *
 * Loaded by cw-knowledge-base-and-ai-assistant.php. Keeps its own constants and folder layout.
 *
 * @package WP2BSecondBrain
 */

defined( 'ABSPATH' ) || exit;

// Already loaded, for example by the standalone OpenRouter plugin.
if ( defined( 'WP2BOR_VERSION' ) ) {
	return;
}

define( 'WP2BOR_VERSION', '1.0.3' );
define( 'WP2BOR_DB_VERSION', '1.0.0' );
define( 'WP2BOR_FILE', __FILE__ );
define( 'WP2BOR_DIR', plugin_dir_path( __FILE__ ) );
define( 'WP2BOR_URL', plugin_dir_url( __FILE__ ) );
define( 'WP2BOR_SLUG', 'wp2b-openrouter' );

/**
 * Admin menu configuration — edit the page title, menu label, icon and
 * position here. 3.4 places the item directly below 01 WP2B DB (3.3).
 */
define( 'WP2BOR_MENU_TITLE', 'OpenRouter — Secure Key Store' ); // Page title.
define( 'WP2BOR_MENU_NAME', 'OPENROUTER' );                     // Sidebar menu label.
define( 'WP2BOR_MENU_ICON', 'dashicons-admin-network' );
define( 'WP2BOR_MENU_POSITION', 3.4 );

define( 'WP2BOR_DEFAULT_MODEL', 'deepseek/deepseek-v4.1-flash-1017' );

/*
 * Data modules.
 *
 * The layout mirrors 01-WP2B-DB: a thin procedural entry, hook files in
 * admin/functions, a template in admin/templates, assets in admin/assets and
 * focused classes in admin/includes.
 */
require_once WP2BOR_DIR . 'admin/includes/wp2b-or-helpers.php';
require_once WP2BOR_DIR . 'admin/includes/class-wp2b-or-crypto.php';
require_once WP2BOR_DIR . 'admin/includes/class-wp2b-or-schema.php';
require_once WP2BOR_DIR . 'admin/includes/class-wp2b-or-secrets.php';
require_once WP2BOR_DIR . 'admin/includes/class-wp2b-or-api.php';

/*
 * Admin entry points, 01-WP2B-DB style.
 */
require_once WP2BOR_DIR . 'admin/functions/admin-hooks.php';
require_once WP2BOR_DIR . 'admin/functions/render-admin-page.php';
require_once WP2BOR_DIR . 'admin/functions/enqueue_assets.php';
require_once WP2BOR_DIR . 'admin/functions/actions.php';
require_once WP2BOR_DIR . 'admin/functions/activate.php';
require_once WP2BOR_DIR . 'admin/functions/deactivate.php';

add_action( 'admin_enqueue_scripts', 'wp2bor_enqueue_admin_assets' );
