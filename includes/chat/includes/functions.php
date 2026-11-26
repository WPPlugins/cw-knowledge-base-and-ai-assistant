<?php
/**
 * Page creation, helpers, assets and lifecycle for the Chat module.
 *
 * @package WP2BChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Nonce used by every chat request.
 *
 * @return string
 */
function wp2bchat_nonce(): string {
	static $nonce = null;

	if ( null === $nonce ) {
		$nonce = wp_create_nonce( 'wp2bchat_request' );
	}

	return $nonce;
}

/**
 * The admin-ajax endpoint used for all chat fragments.
 *
 * @return string
 */
function wp2bchat_ajax_url(): string {
	return (string) apply_filters( 'wp2bchat_ajax_url', admin_url( 'admin-ajax.php' ) );
}

/**
 * Cached page ID maintained by this plugin.
 *
 * @return int
 */
function wp2bchat_page_id(): int {
	return (int) get_option( 'wp2bchat_page_id', 0 );
}

/**
 * Create the Chat page if it is missing.
 *
 * @return int Page ID, or 0 on failure.
 */
function wp2bchat_ensure_page(): int {
	$page_id = wp2bchat_page_id();

	if ( $page_id && 'page' === get_post_type( $page_id ) && 'publish' === get_post_status( $page_id ) ) {
		update_option( 'wp2bchat_version', WP2BCHAT_VERSION, false );
		return $page_id;
	}

	$found = get_posts(
		array(
			'post_type'        => 'page',
			'post_status'      => 'publish',
			'numberposts'      => 1,
			'fields'           => 'ids',
			'meta_key'         => '_wp2bchat_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required page lookup.
			'meta_value'       => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required page lookup.
			'no_found_rows'    => true,
			'suppress_filters' => false,
		)
	);

	if ( $found ) {
		update_option( 'wp2bchat_page_id', (int) $found[0], false );
		update_option( 'wp2bchat_version', WP2BCHAT_VERSION, false );
		return (int) $found[0];
	}

	$existing = get_page_by_path( 'chat' );

	if (
		$existing
		&& 'page' === $existing->post_type
		&& 'publish' === get_post_status( $existing->ID )
		&& has_shortcode( (string) $existing->post_content, 'wp2b_chat' )
	) {
		update_post_meta( (int) $existing->ID, '_wp2bchat_page', '1' );
		update_option( 'wp2bchat_page_id', (int) $existing->ID, false );
		update_option( 'wp2bchat_version', WP2BCHAT_VERSION, false );
		return (int) $existing->ID;
	}

	$new_id = wp_insert_post(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'post_title'     => __( 'Chat', 'cw-knowledge-base-and-ai-assistant' ),
			'post_name'      => 'chat',
			'post_content'   => '<!-- wp:shortcode -->[wp2b_chat]<!-- /wp:shortcode -->',
			'post_author'    => get_current_user_id(),
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		),
		true
	);

	if ( is_wp_error( $new_id ) || ! $new_id ) {
		return 0;
	}

	update_post_meta( (int) $new_id, '_wp2bchat_page', '1' );
	update_option( 'wp2bchat_page_id', (int) $new_id, false );
	update_option( 'wp2bchat_version', WP2BCHAT_VERSION, false );

	return (int) $new_id;
}

/**
 * Create the page on activation and leave a one-time admin notice.
 */
function wp2bchat_activate(): void {
	wp2bchat_ensure_page();
	wp2bchat_ensure_docs_dir();

	if ( function_exists( 'wp2bchat_feedback_install' ) ) {
		wp2bchat_feedback_install();
	}

	if ( get_current_user_id() ) {
		set_transient( 'wp2bchat_activated_' . get_current_user_id(), 1, 120 );
	}
}

/**
 * Recreate the page after an update or a partial install.
 */
function wp2bchat_maybe_ensure_page(): void {
	if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}

	$page_id = wp2bchat_page_id();
	$exists  = $page_id
		&& 'page' === get_post_type( $page_id )
		&& 'publish' === get_post_status( $page_id );

	if ( WP2BCHAT_VERSION !== get_option( 'wp2bchat_version' ) || ! $exists ) {
		wp2bchat_ensure_page();
	}
}

/**
 * Show a one-time activation notice linking to the created page.
 */
function wp2bchat_activation_notice(): void {
	if ( ! get_current_user_id() || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$key = 'wp2bchat_activated_' . get_current_user_id();

	if ( ! get_transient( $key ) ) {
		return;
	}

	delete_transient( $key );

	$page_id = wp2bchat_page_id();
	$url     = $page_id ? get_permalink( $page_id ) : '';

	echo '<div class="notice notice-success is-dismissible"><p><strong>';
	echo esc_html__( 'WP2B Chat is ready.', 'cw-knowledge-base-and-ai-assistant' );
	echo '</strong> ';

	if ( $url ) {
		echo '<a href="' . esc_url( $url ) . '">';
		echo esc_html__( 'Open the Chat page', 'cw-knowledge-base-and-ai-assistant' );
		echo '</a>';
	}

	echo '</p></div>';
}

/**
 * Report the state of the knowledge-base folder.
 *
 * Used by wp2bchat_docs_notice() so a renamed or empty uploads folder is
 * visible instead of silently producing an assistant with no documents.
 *
 * @return array{dir:string,exists:bool,writable:bool,index:bool,index_empty:bool,count:int}
 */
function wp2bchat_docs_status(): array {
	$dir = wp2bchat_docs_dir();

	$exists   = '' !== $dir && is_dir( $dir );
	$index    = $exists && file_exists( $dir . 'index.md' );
	$files    = function_exists( 'wp2bchat_docs_files' ) ? wp2bchat_docs_files( $dir ) : array();
	$index_ok = false;

	if ( $index ) {
		$index_ok = '' !== trim( (string) file_get_contents( $dir . 'index.md' ) );
	}

	return array(
		'dir'         => $dir,
		'exists'      => $exists,
		'writable'    => $exists && wp_is_writable( $dir ),
		'index'       => $index,
		'index_empty' => $index && ! $index_ok,
		'count'       => count( $files ),
	);
}

/**
 * Warn administrators when the knowledge-base folder has no documents.
 *
 * Shows on the Dashboard, Plugins and the RAG screen only.
 */
function wp2bchat_docs_notice(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	$rag_screens = array( 'dashboard', 'plugins', 'toplevel_page_wp2b-rag' );

	if ( defined( 'WP2B_SECOND_BRAIN_SLUG' ) && function_exists( 'get_plugin_page_hookname' ) ) {
		$rag_screens[] = get_plugin_page_hookname( 'wp2b-rag', WP2B_SECOND_BRAIN_SLUG );
	}

	if ( $screen && ! in_array( $screen->id, $rag_screens, true ) ) {
		return;
	}

	$status = wp2bchat_docs_status();

	if ( $status['exists'] && 0 < $status['count'] ) {
		return;
	}

	$rag_url = admin_url( 'admin.php?page=wp2b-rag' );

	echo '<div class="notice notice-warning"><p><strong>';
	echo esc_html__( 'The Chat module cannot see any Markdown documents.', 'cw-knowledge-base-and-ai-assistant' );
	echo '</strong></p><p>';

	if ( '' === $status['dir'] || ! $status['exists'] ) {
		echo esc_html__( 'The knowledge-base folder does not exist:', 'cw-knowledge-base-and-ai-assistant' );
		echo ' <code>' . esc_html( '' !== $status['dir'] ? $status['dir'] : WP2BCHAT_DOCS_FOLDER ) . '</code>';
		echo ' ' . esc_html__( 'Create it, or check the uploads folder permissions.', 'cw-knowledge-base-and-ai-assistant' );
	} else {
		echo esc_html__( 'The folder exists but contains no .md files:', 'cw-knowledge-base-and-ai-assistant' );
		echo ' <code>' . esc_html( $status['dir'] ) . '</code>';
	}

	echo '</p><p>';
	echo '<a class="button" href="' . esc_url( $rag_url ) . '">';
	echo esc_html__( 'Open the RAG screen and regenerate', 'cw-knowledge-base-and-ai-assistant' );
	echo '</a>';
	echo '</p></div>';
}

/**
 * Whether the current request is the Chat page.
 *
 * @return bool
 */
function wp2bchat_should_load(): bool {
	$load = is_singular() && ! is_admin() && ! wp_doing_ajax() && ! is_feed() && ! is_embed();
	$load = $load && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );

	if ( $load ) {
		$post = get_post( get_queried_object_id() );

		$load = $post
			&& (
				has_shortcode( (string) $post->post_content, 'wp2b_chat' )
				|| (int) wp2bchat_page_id() === (int) $post->ID
			);
	}

	return (bool) apply_filters( 'wp2bchat_should_load', $load );
}

/**
 * Cache-busting version from a file's mtime, falling back to the plugin version.
 *
 * @param string $relative_path Path relative to the plugin directory.
 * @return string
 */
function wp2bchat_asset_version( string $relative_path ): string {
	$path = WP2BCHAT_DIR . ltrim( $relative_path, '/\\' );

	if ( file_exists( $path ) ) {
		$mtime = filemtime( $path );

		if ( $mtime ) {
			return (string) $mtime;
		}
	}

	return WP2BCHAT_VERSION;
}

/**
 * Enqueue the chat styles and HTMX runtime on the front-end Chat page only.
 */
function wp2bchat_enqueue_assets(): void {
	if ( ! wp2bchat_should_load() ) {
		return;
	}

	wp2bchat_enqueue_chat_assets();
}

/**
 * Enqueue the shared chat assets for either surface.
 *
 * @param bool $admin Whether this is the wp-admin Chat screen. Admin styles are
 *                    loaded after the front-end component and override sheets.
 */
function wp2bchat_enqueue_chat_assets( bool $admin = false ): void {
	$deps = array();

	// Layer on top of the shared 02 WP2B Front CSS skin when available.
	if ( wp_style_is( 'wp2bfc-astra-anthropic', 'enqueued' ) ) {
		$deps[] = 'wp2bfc-astra-anthropic';
	}

	$htmx_url = (string) apply_filters(
		'wp2bchat_htmx_url',
		WP2BCHAT_URL . 'assets/js/htmx.min.js'
	);

	// Run in the head so the saved theme is applied before the first paint.
	wp_enqueue_script(
		'wp2bchat-bootstrap',
		WP2BCHAT_URL . 'assets/js/wp2b-chat-bootstrap.js',
		array(),
		wp2bchat_asset_version( 'assets/js/wp2b-chat-bootstrap.js' ),
		false
	);

	wp_enqueue_script( 'wp2bchat-htmx', $htmx_url, array(), '2.0.4', true );

	wp_enqueue_script(
		'wp2bchat-client',
		WP2BCHAT_URL . 'assets/js/wp2b-chat.js',
		array( 'wp2bchat-htmx' ),
		wp2bchat_asset_version( 'assets/js/wp2b-chat.js' ),
		true
	);

	wp_enqueue_script(
		'wp2bchat-ui',
		WP2BCHAT_URL . 'assets/js/wp2b-chat-ui.js',
		array( 'wp2bchat-client' ),
		wp2bchat_asset_version( 'assets/js/wp2b-chat-ui.js' ),
		true
	);

	wp_enqueue_script(
		'wp2bchat-download',
		WP2BCHAT_URL . 'assets/js/wp2b-chat-download.js',
		array( 'wp2bchat-client' ),
		wp2bchat_asset_version( 'assets/js/wp2b-chat-download.js' ),
		true
	);

	wp_enqueue_script(
		'wp2bchat-feedback',
		WP2BCHAT_URL . 'assets/js/wp2b-chat-feedback.js',
		array( 'wp2bchat-client' ),
		wp2bchat_asset_version( 'assets/js/wp2b-chat-feedback.js' ),
		true
	);

	wp_enqueue_script(
		'wp2bchat-voice',
		WP2BCHAT_URL . 'assets/js/wp2b-chat-voice.js',
		array( 'wp2bchat-client' ),
		wp2bchat_asset_version( 'assets/js/wp2b-chat-voice.js' ),
		true
	);

	// Only admins see the upload and index controls, so only they need this.
	if ( wp2bchat_can_manage_rag() ) {
		wp_enqueue_script(
			'wp2bchat-rag',
			WP2BCHAT_URL . 'assets/js/wp2b-chat-rag.js',
			array( 'wp2bchat-client', 'wp2bchat-download' ),
			wp2bchat_asset_version( 'assets/js/wp2b-chat-rag.js' ),
			true
		);
	}

	wp_enqueue_script(
		'wp2bchat-typewriter',
		WP2BCHAT_URL . 'assets/js/wp2b-chat-typewriter.js',
		array( 'wp2bchat-ui' ),
		wp2bchat_asset_version( 'assets/js/wp2b-chat-typewriter.js' ),
		true
	);

	wp_enqueue_style(
		'wp2bchat-style',
		WP2BCHAT_URL . 'assets/css/wp2b-chat.css',
		$deps,
		wp2bchat_asset_version( 'assets/css/wp2b-chat.css' )
	);

	// Optional site overrides, loaded after the component stylesheet.
	$custom_css = WP2BCHAT_DIR . 'assets/css/custom.css';

	if ( file_exists( $custom_css ) ) {
		wp_enqueue_style(
			'wp2bchat-custom',
			WP2BCHAT_URL . 'assets/css/custom.css',
			array( 'wp2bchat-style' ),
			wp2bchat_asset_version( 'assets/css/custom.css' )
		);
	}

	if ( $admin ) {
		$admin_deps = array( 'wp2bchat-style' );

		if ( wp_style_is( 'wp2bchat-custom', 'enqueued' ) ) {
			$admin_deps[] = 'wp2bchat-custom';
		}

		wp_enqueue_style(
			'wp2bchat-admin',
			WP2BCHAT_URL . 'assets/admin/css/admin.css',
			$admin_deps,
			wp2bchat_asset_version( 'assets/admin/css/admin.css' )
		);

		$admin_custom = WP2BCHAT_DIR . 'assets/admin/css/custom.css';

		if ( file_exists( $admin_custom ) ) {
			wp_enqueue_style(
				'wp2bchat-admin-custom',
				WP2BCHAT_URL . 'assets/admin/css/custom.css',
				array( 'wp2bchat-admin' ),
				wp2bchat_asset_version( 'assets/admin/css/custom.css' )
			);
		}
	}

	if ( function_exists( 'wp_script_add_data' ) ) {
		wp_script_add_data( 'wp2bchat-htmx', 'strategy', 'defer' );
		wp_script_add_data( 'wp2bchat-client', 'strategy', 'defer' );
		wp_script_add_data( 'wp2bchat-download', 'strategy', 'defer' );
		wp_script_add_data( 'wp2bchat-feedback', 'strategy', 'defer' );
		wp_script_add_data( 'wp2bchat-voice', 'strategy', 'defer' );
		wp_script_add_data( 'wp2bchat-rag', 'strategy', 'defer' );
		wp_script_add_data( 'wp2bchat-ui', 'strategy', 'defer' );
		wp_script_add_data( 'wp2bchat-typewriter', 'strategy', 'defer' );
	}
}

/**
 * Add the page-scoped body class.
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function wp2bchat_body_class( array $classes ): array {
	if ( wp2bchat_should_load() ) {
		$classes[] = 'wp2b-chat-page';
	}

	return $classes;
}

/**
 * Load a prompt section from SYSTEM-PROMPT.md.
 *
 * The file uses markdown headings (## <source>) to separate prompts.
 * Returns the text between the matching heading and the next heading,
 * or an empty string when the file or section is missing.
 *
 * @param string $source Section key: wp2bchat, 2ndbrain or both.
 * @return string
 */
function wp2bchat_load_system_prompt_file( string $source ): string {
	$file = WP2BCHAT_DIR . 'SYSTEM-PROMPT.md';

	if ( ! file_exists( $file ) ) {
		return '';
	}

	$raw = (string) @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

	if ( '' === $raw ) {
		return '';
	}

	// Normalise line endings so the regex works on Windows too.
	$raw = str_replace( "\r\n", "\n", $raw );

	// Match the ## <source>\n block up to the next ## or end of file.
	$pattern = '/^## ' . preg_quote( $source, '/' ) . '\s*\n(.*?)(?=^## |\z)/ms';

	if ( preg_match( $pattern, $raw, $matches ) ) {
		return trim( $matches[1] );
	}

	return '';
}

/**
 * Return the default system prompt.
 *
 * @param string $source Knowledge source: wp2bchat|2ndbrain|both.
 * @return string
 */
function wp2bchat_system_prompt( string $source = 'wp2bchat' ): string {
	if ( '2ndbrain' === $source ) {
		$prompt = wp2bchat_load_system_prompt_file( $source );

		if ( '' === $prompt ) {
			$prompt = __( 'You are a helpful assistant for the CW Knowledge Base and AI Assistant WordPress plugin. You can use the read_2ndbrain_document tool to access the 2nd Brain wiki in uploads/2ndbrain/. Use the index below to find the right document. When you need to answer a question about WP2B, always check the relevant document first.', 'cw-knowledge-base-and-ai-assistant' );
		}

		$index = wp2bchat_read_2ndbrain_index();

		if ( '' !== $index ) {
			$prompt .= "\n\n" . $index;
		}

		return (string) apply_filters( 'wp2bchat_system_prompt', $prompt, $source );
	}

	if ( 'both' === $source ) {
		$prompt = wp2bchat_load_system_prompt_file( $source );

		if ( '' === $prompt ) {
			$prompt = __( 'You are a helpful assistant for the CW Knowledge Base and AI Assistant WordPress plugin. You have access to TWO knowledge bases:\n\n1. PRIORITY — search_documents then read_document: the RAG knowledge base in uploads/rag/. This is the authoritative source and must be searched FIRST for every question.\n2. FALLBACK — read_2ndbrain_document: the 2nd Brain wiki in uploads/2ndbrain/. Only search this when the RAG knowledge base has no document that answers the question, and say which source you used.\n\nStart with search_documents for RAG questions, then call read_document with the returned filename and section. Use the indexes below as a fallback. Never answer from the 2nd Brain wiki while a relevant RAG document exists.', 'cw-knowledge-base-and-ai-assistant' );
		}

		$index = wp2bchat_read_index();

		if ( '' !== $index ) {
			$prompt .= "\n\n--- PRIMARY INDEX ---\n" . $index;
		}

		$index2 = wp2bchat_read_2ndbrain_index();

		if ( '' !== $index2 ) {
			$prompt .= "\n\n--- 2ND BRAIN INDEX ---\n" . $index2;
		}

		return (string) apply_filters( 'wp2bchat_system_prompt', $prompt, $source );
	}

	$prompt = wp2bchat_load_system_prompt_file( $source );

	if ( '' === $prompt ) {
		$prompt = __( 'You are a helpful assistant for the CW Knowledge Base and AI Assistant WordPress plugin. Use search_documents to find candidate documents from the knowledge base, then read_document to read the best file. Pass read_document a section heading when the search result names one, so you read only the relevant part. Use the index below as a fallback. When you need to answer a question about WP2B, always check the relevant document first.', 'cw-knowledge-base-and-ai-assistant' );
	}

	$index = wp2bchat_read_index();

	if ( '' !== $index ) {
		$prompt .= "\n\n" . $index;
	}

	return (string) apply_filters( 'wp2bchat_system_prompt', $prompt, $source );
}

/**
 * Return the folder name actually used for the Second Brain wiki.
 *
 * `WP2BCHAT_2NDBRAIN_FOLDER` wins when it exists; otherwise the legacy
 * `SECOND BRAIN` folder is used so existing sites keep working.
 *
 * @return string Folder name without slashes, or an empty string.
 */
function wp2bchat_2ndbrain_folder(): string {
	$uploads = wp_upload_dir( null, false );

	if ( ! empty( $uploads['error'] ) ) {
		return '';
	}

	$base = trailingslashit( $uploads['basedir'] );

	if ( is_dir( $base . WP2BCHAT_2NDBRAIN_FOLDER ) ) {
		return WP2BCHAT_2NDBRAIN_FOLDER;
	}

	if ( is_dir( $base . WP2BCHAT_2NDBRAIN_LEGACY_FOLDER ) ) {
		return WP2BCHAT_2NDBRAIN_LEGACY_FOLDER;
	}

	return WP2BCHAT_2NDBRAIN_FOLDER;
}

/**
 * Return the path to the Second Brain output directory.
 *
 * @return string Trailing-slashed absolute path.
 */
function wp2bchat_2ndbrain_dir(): string {
	$uploads = wp_upload_dir( null, false );

	if ( ! empty( $uploads['error'] ) ) {
		return '';
	}

	$dir = trailingslashit( $uploads['basedir'] ) . wp2bchat_2ndbrain_folder() . '/';

	/**
	 * Filter the absolute path of the Second Brain directory.
	 *
	 * @param string $dir Trailing-slashed directory path.
	 */
	return (string) apply_filters( 'wp2bchat_2ndbrain_dir', $dir );
}

/**
 * Return the public URL of the Second Brain directory.
 *
 * @return string Trailing-slashed URL.
 */
function wp2bchat_2ndbrain_url(): string {
	$uploads = wp_upload_dir( null, false );

	if ( ! empty( $uploads['error'] ) ) {
		return '';
	}

	$url = trailingslashit( $uploads['baseurl'] ) . wp2bchat_2ndbrain_folder() . '/';

	/**
	 * Filter the public URL of the Second Brain directory.
	 *
	 * @param string $url Trailing-slashed directory URL.
	 */
	return (string) apply_filters( 'wp2bchat_2ndbrain_url', $url );
}

/**
 * Return the Markdown files in the Second Brain wiki, recursively.
 *
 * @param string $dir Absolute directory path.
 * @param string $prefix Relative path prefix (empty at the top level).
 * @return array<int, string> Relative paths, sorted.
 */
function wp2bchat_2ndbrain_files( string $dir, string $prefix = '' ): array {
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return array();
	}

	$found = array();
	$items = @scandir( $dir );

	if ( ! $items ) {
		return array();
	}

	sort( $items );

	foreach ( $items as $item ) {
		if ( '.' === $item || '..' === $item || 0 === strpos( $item, '.' ) ) {
			continue;
		}

		$path = $dir . $item;

		if ( is_dir( $path ) ) {
			$found = array_merge( $found, wp2bchat_2ndbrain_files( $path . '/', $prefix . $item . '/' ) );
			continue;
		}

		if ( preg_match( '/\.md$/i', $item ) && 'index.md' !== strtolower( $item ) ) {
			$found[] = $prefix . $item;
		}
	}

	return $found;
}

/**
 * Whether the Second Brain wiki is available.
 *
 * True when the folder holds an index or at least one Markdown file.
 *
 * @return bool
 */
function wp2bchat_2ndbrain_available(): bool {
	$dir = wp2bchat_2ndbrain_dir();

	if ( '' === $dir || ! is_dir( $dir ) ) {
		return false;
	}

	if ( file_exists( $dir . 'index.md' ) ) {
		return true;
	}

	return ! empty( wp2bchat_2ndbrain_files( $dir ) );
}

/**
 * Read the Second Brain index file.
 *
 * Falls back to a generated list of the Markdown files in the folder when
 * `index.md` is missing or empty.
 *
 * @return string
 */
function wp2bchat_read_2ndbrain_index(): string {
	$dir = wp2bchat_2ndbrain_dir();

	if ( '' === $dir ) {
		return '';
	}

	$path = $dir . 'index.md';

	if ( file_exists( $path ) ) {
		$content = trim( (string) file_get_contents( $path ) );

		if ( '' !== $content ) {
			return $content;
		}
	}

	$files = wp2bchat_2ndbrain_files( $dir );

	if ( empty( $files ) ) {
		return '';
	}

	$lines = array(
		__( 'The 2nd Brain index.md is missing, so this list was built from the folder itself. Read a file with read_2ndbrain_document using its exact relative path.', 'cw-knowledge-base-and-ai-assistant' ),
		'',
	);

	foreach ( $files as $relative ) {
		$lines[] = '* ' . $relative;
	}

	return implode( "\n", $lines );
}

/**
 * Whether OpenRouter is configured via the OpenRouter module.
 *
 * @return bool
 */
function wp2bchat_is_configured(): bool {
	return function_exists( 'wp2bor_is_configured' ) && wp2bor_is_configured();
}
