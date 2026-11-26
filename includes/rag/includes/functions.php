<?php
/**
 * Shared helpers for the RAG Markdown catalog.
 *
 * @package WP2BRAG
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default empty stats row.
 *
 * @return array<string, mixed>
 */
function wp2brag_default_stats(): array {
	return array(
		'posts'      => 0,
		'topics'     => 0,
		'categories' => 0,
		'tags'       => 0,
		'extras'     => 0,
		'files'      => 0,
		'bytes'      => 0,
		'removed'    => 0,
		'truncated'  => false,
		'generated'  => '',
	);
}

/**
 * Absolute path of the generated docs directory.
 *
 * @return string Trailing-slashed path, or an empty string when uploads fail.
 */
function wp2brag_docs_dir(): string {
	$uploads = wp_upload_dir( null, false );

	if ( ! empty( $uploads['error'] ) ) {
		return '';
	}

	$dir = trailingslashit( $uploads['basedir'] ) . WP2BRAG_DOCS_FOLDER . '/';

	/**
	 * Filter the absolute output directory for generated Markdown.
	 *
	 * @param string $dir Trailing-slashed directory path.
	 */
	return (string) apply_filters( 'wp2brag_docs_dir', $dir );
}

/**
 * Public URL of the generated docs directory.
 *
 * @return string Trailing-slashed URL, or an empty string when uploads fail.
 */
function wp2brag_docs_url(): string {
	$uploads = wp_upload_dir( null, false );

	if ( ! empty( $uploads['error'] ) ) {
		return '';
	}

	$url = trailingslashit( $uploads['baseurl'] ) . WP2BRAG_DOCS_FOLDER . '/';

	/**
	 * Filter the public URL of the generated Markdown.
	 *
	 * @param string $url Trailing-slashed directory URL.
	 */
	return (string) apply_filters( 'wp2brag_docs_url', $url );
}

/**
 * Absolute path of the machine-readable search index.
 *
 * The file sits beside `index.md` and is rebuilt whenever the folder is
 * re-indexed. It is intentionally separate from `index.md` so the compact
 * Markdown router can stay short while a search consumer can read the full
 * document and section metadata.
 *
 * @param string $dir Optional trailing-slashed docs directory.
 * @return string Path, or an empty string when the docs folder is unavailable.
 */
function wp2brag_search_index_path( string $dir = '' ): string {
	if ( '' === $dir ) {
		$dir = wp2brag_docs_dir();
	}

	if ( '' === $dir ) {
		return '';
	}

	return trailingslashit( $dir ) . '.wp2brag-search.json';
}

/**
 * Create the docs directory and silence stub when missing.
 *
 * @return string Directory path, or an empty string on failure.
 */
function wp2brag_ensure_docs_dir(): string {
	$dir = wp2brag_docs_dir();

	if ( '' === $dir ) {
		return '';
	}

	if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
		return '';
	}

	$stub = $dir . 'index.php';

	if ( ! file_exists( $stub ) ) {
		@file_put_contents( $stub, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	return $dir;
}

/**
 * BIO category prefix used by the BIO Questions module.
 *
 * @return string
 */
function wp2brag_bio_prefix(): string {
	$prefix = function_exists( 'bio_questions_prefix' )
		? (string) bio_questions_prefix()
		: 'BIO-';

	if ( '' === $prefix ) {
		$prefix = 'BIO-';
	}

	/**
	 * Filter the category prefix that marks a post as a BIO post.
	 *
	 * @param string $prefix Category-name prefix.
	 */
	return (string) apply_filters( 'wp2brag_bio_prefix', $prefix );
}

/**
 * Post statuses included in the catalog.
 *
 * Drafts are included because BIO posts are generated as drafts.
 *
 * @return string[]
 */
function wp2brag_post_statuses(): array {
	$statuses = array( 'publish', 'draft', 'private' );

	/**
	 * Filter the post statuses included in the catalog.
	 *
	 * @param string[] $statuses Post statuses.
	 */
	return (array) apply_filters( 'wp2brag_post_statuses', $statuses );
}

/**
 * Placeholder used when a BIO post has no answer yet.
 *
 * @return string
 */
function wp2brag_empty_answer_text(): string {
	/**
	 * Filter the placeholder written for posts without content.
	 *
	 * @param string $text Placeholder Markdown.
	 */
	return (string) apply_filters( 'wp2brag_empty_answer_text', __( '_No answer recorded yet._', 'cw-knowledge-base-and-ai-assistant' ) );
}

/**
 * Intro line used in index.md.
 *
 * @return string
 */
function wp2brag_index_intro(): string {
	$intro = __( 'Topic files hold the answers, one “## ” heading per question — read those first. Category and tag files are link indexes: open them only to see what a term contains. Searchable keywords follow the middle dot (·) on each row. Hand-added documents are listed last.', 'cw-knowledge-base-and-ai-assistant' );

	/**
	 * Filter the explanatory line in index.md.
	 *
	 * @param string $intro Intro text.
	 */
	return (string) apply_filters( 'wp2brag_index_intro', $intro );
}

/**
 * Maximum number of posts processed in one regenerate run.
 *
 * @return int
 */
function wp2brag_max_posts(): int {
	/**
	 * Filter the maximum number of BIO posts processed per run.
	 *
	 * @param int $max Maximum posts.
	 */
	$max = (int) apply_filters( 'wp2brag_max_posts', 500 );

	return max( 1, $max );
}

/**
 * Current generated stats.
 *
 * @return array<string, mixed>
 */
function wp2brag_get_stats(): array {
	$stats = get_option( 'wp2brag_stats', array() );

	if ( ! is_array( $stats ) ) {
		$stats = array();
	}

	return array_merge( wp2brag_default_stats(), $stats );
}

/**
 * Fingerprint of the Markdown folder: file names plus modification times.
 *
 * Stat calls only, so it is cheap enough to check on every re-index. Any
 * added, removed or edited file changes the fingerprint.
 *
 * @param string $dir Trailing-slashed docs directory.
 * @return string Empty when the folder is unavailable.
 */
function wp2brag_scan_fingerprint( string $dir ): string {
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return '';
	}

	$paths = glob( $dir . '*.md' );
	$paths = is_array( $paths ) ? $paths : array();

	sort( $paths, SORT_STRING );

	$parts = array();

	foreach ( $paths as $path ) {
		$parts[] = basename( $path ) . ':' . (int) @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	return md5( implode( '|', $parts ) );
}

/**
 * Cached scan of the docs folder.
 *
 * Reading the first 8 KB of every file to recover its title and summary is
 * the slowest part of a re-index. The rows are cached against the folder
 * fingerprint, so an unchanged folder costs one option read.
 *
 * @param string $dir Trailing-slashed docs directory.
 * @return array<string, mixed>|null Null when there is no usable cache.
 */
function wp2brag_scan_cache_get( string $dir ): ?array {
	if ( '' === $dir ) {
		return null;
	}

	$key    = 'wp2brag_scan_' . md5( $dir );
	$cached = get_transient( $key );

	if (
		! is_array( $cached )
		|| empty( $cached['fingerprint'] )
		|| ! isset( $cached['scan'] )
		|| ! isset( $cached['version'] )
		|| WP2BRAG_VERSION !== (string) $cached['version']
	) {
		return null;
	}

	if ( (string) $cached['fingerprint'] !== wp2brag_scan_fingerprint( $dir ) ) {
		return null;
	}

	return is_array( $cached['scan'] ) ? $cached['scan'] : null;
}

/**
 * Store a scan of the docs folder against its current fingerprint.
 *
 * @param string               $dir  Trailing-slashed docs directory.
 * @param array<string, mixed> $scan Scan rows.
 * @return void
 */
function wp2brag_scan_cache_set( string $dir, array $scan ): void {
	if ( '' === $dir ) {
		return;
	}

	set_transient(
		'wp2brag_scan_' . md5( $dir ),
		array(
			'version'     => WP2BRAG_VERSION,
			'fingerprint' => wp2brag_scan_fingerprint( $dir ),
			'scan'        => $scan,
		),
		12 * HOUR_IN_SECONDS
	);
}

/**
 * Drop the cached scan so the next run re-reads the folder.
 *
 * @param string $dir Trailing-slashed docs directory. Empty for the default.
 * @return void
 */
function wp2brag_scan_cache_clear( string $dir = '' ): void {
	if ( '' === $dir ) {
		$dir = wp2brag_docs_dir();
	}

	if ( '' !== $dir ) {
		delete_transient( 'wp2brag_scan_' . md5( $dir ) );
	}
}

/**
 * Total size of the Markdown documents in a folder.
 *
 * @param string $dir Trailing-slashed docs directory.
 * @return int Bytes.
 */
function wp2brag_dir_bytes( string $dir ): int {
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return 0;
	}

	$paths = glob( $dir . '*.md' );
	$paths = is_array( $paths ) ? $paths : array();
	$bytes = 0;

	foreach ( $paths as $path ) {
		$bytes += (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	return $bytes;
}

/**
 * Last generated time as a MySQL/UTC string.
 *
 * @return string
 */
function wp2brag_last_generated(): string {
	return (string) get_option( 'wp2brag_last_generated', '' );
}

/**
 * Admin screen URL.
 *
 * @param array<string, mixed> $args Extra query arguments.
 * @return string
 */
function wp2brag_admin_url( array $args = array() ): string {
	$args = array_merge( array( 'page' => WP2BRAG_SLUG ), $args );

	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

/**
 * Store a one-time admin notice for the current user.
 *
 * @param string $type    success|error|warning.
 * @param string $message Notice text.
 * @return void
 */
function wp2brag_set_notice( string $type, string $message ): void {
	if ( ! get_current_user_id() ) {
		return;
	}

	set_transient(
		'wp2brag_notice_' . get_current_user_id(),
		array(
			'type'    => $type,
			'message' => $message,
		),
		120
	);
}

/**
 * Read and clear the current user's admin notice.
 *
 * @return array{type:string,message:string}|null
 */
function wp2brag_take_notice(): ?array {
	$user_id = get_current_user_id();

	if ( ! $user_id ) {
		return null;
	}

	$notice = get_transient( 'wp2brag_notice_' . $user_id );

	if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
		return null;
	}

	delete_transient( 'wp2brag_notice_' . $user_id );

	return array(
		'type'    => isset( $notice['type'] ) ? (string) $notice['type'] : 'success',
		'message' => (string) $notice['message'],
	);
}

/**
 * Category slugs seeded from categories.csv.
 *
 * Stored in an option so a seeded category file is never treated as stale,
 * even after its line is removed from the CSV.
 *
 * @return array<string, string> Slug => category name.
 */
function wp2brag_seed_categories(): array {
	$seeded = get_option( 'wp2brag_seed_categories', array() );

	return is_array( $seeded ) ? $seeded : array();
}

/**
 * Activation: create the docs folder, seed categories and remember the version.
 *
 * @return void
 */
function wp2brag_activate(): void {
	wp2brag_ensure_docs_dir();
	update_option( 'wp2brag_version', WP2BRAG_VERSION, false );
	WP2BRAG_Categories::seed();
}

/**
 * Register admin hooks after all plugins have loaded.
 *
 * @return void
 */
function wp2brag_bootstrap(): void {
	if ( WP2BRAG_VERSION !== get_option( 'wp2brag_version' ) ) {
		wp2brag_ensure_docs_dir();
		update_option( 'wp2brag_version', WP2BRAG_VERSION, false );

		// Re-seed on upgrade so a new categories.csv is picked up.
		WP2BRAG_Categories::seed();
	}

	WP2BRAG_Admin::hooks();
}
