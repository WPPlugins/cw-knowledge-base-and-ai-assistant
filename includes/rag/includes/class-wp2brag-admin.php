<?php
/**
 * Admin screen and regenerate handler for the RAG catalog.
 *
 * @package WP2BRAG
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen, assets and regenerate action.
 */
class WP2BRAG_Admin {

	/**
	 * Return the WordPress filesystem instance.
	 *
	 * @return WP_Filesystem_Base|null
	 */
	private static function filesystem() {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! $wp_filesystem ) {
			WP_Filesystem();
		}

		return $wp_filesystem ? $wp_filesystem : null;
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		add_action( 'admin_post_wp2brag_regenerate', array( __CLASS__, 'handle_regenerate' ) );
		add_action( 'admin_post_wp2brag_rebuild', array( __CLASS__, 'handle_rebuild' ) );
		add_action( 'admin_post_wp2brag_reindex', array( __CLASS__, 'handle_reindex' ) );
		add_action( 'admin_post_wp2brag_summary', array( __CLASS__, 'handle_chat_summary' ) );
		add_action( 'admin_post_wp2brag_upload', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Load the admin stylesheet only on the RAG screen.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook ): void {
		$hooks = array( 'toplevel_page_' . WP2BRAG_SLUG );

		if ( defined( 'WP2B_SECOND_BRAIN_SLUG' ) && function_exists( 'get_plugin_page_hookname' ) ) {
			$hooks[] = get_plugin_page_hookname( WP2BRAG_SLUG, WP2B_SECOND_BRAIN_SLUG );
		}

		if ( ! in_array( $hook, $hooks, true ) ) {
			return;
		}

		$path    = WP2BRAG_DIR . 'assets/css/admin.css';
		$version = WP2BRAG_VERSION;

		if ( file_exists( $path ) ) {
			$mtime = filemtime( $path );

			if ( $mtime ) {
				$version = (string) $mtime;
			}
		}

		wp_enqueue_style(
			'wp2brag-admin',
			WP2BRAG_URL . 'assets/css/admin.css',
			array(),
			$version
		);

		// Button spinner while a form posts.
		$script = WP2BRAG_DIR . 'assets/js/admin.js';

		if ( file_exists( $script ) ) {
			$mtime = filemtime( $script );

			wp_enqueue_script(
				'wp2brag-admin',
				WP2BRAG_URL . 'assets/js/admin.js',
				array(),
				$mtime ? (string) $mtime : WP2BRAG_VERSION,
				true
			);
		}

		self::enqueue_custom_css();
	}

	/**
	 * Load the optional custom overrides after admin.css.
	 *
	 * Keeping overrides in their own file means admin.css stays the plain
	 * component stylesheet and custom.css can win without !important. The
	 * dependency on `wp2brag-admin` guarantees the order.
	 *
	 * @return void
	 */
	private static function enqueue_custom_css(): void {
		$path = WP2BRAG_DIR . 'assets/css/custom.css';

		if ( ! file_exists( $path ) ) {
			return;
		}

		$mtime   = filemtime( $path );
		$version = $mtime ? (string) $mtime : WP2BRAG_VERSION;

		wp_enqueue_style(
			'wp2brag-custom',
			WP2BRAG_URL . 'assets/css/custom.css',
			array( 'wp2brag-admin' ),
			$version
		);
	}

	/**
	 * Handle the regenerate form post and redirect back to the screen.
	 *
	 * @return void
	 */
	public static function handle_regenerate(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to process posts.', 'cw-knowledge-base-and-ai-assistant' ),
				403
			);
		}

		check_admin_referer( 'wp2brag_regenerate' );

		$result = WP2BRAG_Generator::regenerate();

		if ( is_wp_error( $result ) ) {
			wp2brag_set_notice( 'error', $result->get_error_message() );
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		$message = sprintf(
			/* translators: 1: posts, 2: topic documents, 3: categories, 4: tags, 5: total size */
			__( 'Posts processed: %1$d posts written as %2$d topic documents, %3$d category and %4$d tag indexes. The folder now holds %5$s of Markdown.', 'cw-knowledge-base-and-ai-assistant' ),
			(int) $result['posts'],
			(int) $result['topics'],
			(int) $result['categories'],
			(int) $result['tags'],
			size_format( (int) $result['bytes'] )
		);

		if ( ! empty( $result['removed'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of files */
				__( '%d stale file(s) removed.', 'cw-knowledge-base-and-ai-assistant' ),
				(int) $result['removed']
			);
		}

		if ( ! empty( $result['truncated'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %d: maximum posts */
				__( 'Only the first %d posts were processed; use the wp2brag_max_posts filter to raise the limit.', 'cw-knowledge-base-and-ai-assistant' ),
				wp2brag_max_posts()
			);
		}

		wp2brag_set_notice( 'success', $message );
		wp_safe_redirect( wp2brag_admin_url() );
		exit;
	}

	/**
	 * Rebuild everything a normal publish needs in one request.
	 *
	 * Process Posts first so BIO topic documents and their category links
	 * exist, then fold waiting chat transcripts into the category summaries.
	 * The summary run reindexes the folder at the end. A site with no waiting
	 * transcripts is a normal outcome, not an error.
	 *
	 * @return void
	 */
	public static function handle_rebuild(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to rebuild the knowledge base.', 'cw-knowledge-base-and-ai-assistant' ),
				403
			);
		}

		check_admin_referer( 'wp2brag_rebuild' );

		$posts = WP2BRAG_Generator::regenerate();

		if ( is_wp_error( $posts ) ) {
			wp2brag_set_notice( 'error', $posts->get_error_message() );
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		$message = sprintf(
			/* translators: 1: posts, 2: topic documents, 3: categories, 4: tags */
			__( 'Knowledge rebuilt: %1$d posts as %2$d topic documents, %3$d category and %4$d tag indexes.', 'cw-knowledge-base-and-ai-assistant' ),
			(int) $posts['posts'],
			(int) $posts['topics'],
			(int) $posts['categories'],
			(int) $posts['tags']
		);

		$summary = WP2BRAG_Generator::create_chat_summary();

		if ( is_wp_error( $summary ) ) {
			if ( 'wp2brag_no_sources' !== (string) $summary->get_error_code() ) {
				$message .= ' ' . sprintf(
					/* translators: %s: error message */
					__( 'Chat transcripts could not be processed: %s', 'cw-knowledge-base-and-ai-assistant' ),
					$summary->get_error_message()
				);
			} else {
				$message .= ' ' . __( 'No chat transcripts were waiting.', 'cw-knowledge-base-and-ai-assistant' );
			}
		} else {
			$message .= ' ' . sprintf(
				/* translators: 1: transcripts, 2: new entries, 3: merged entries, 4: archived files */
				__( '%1$d chat transcript(s) processed: %2$d new entr(ies), %3$d merged, %4$d archived.', 'cw-knowledge-base-and-ai-assistant' ),
				(int) $summary['files'],
				(int) $summary['added'],
				(int) $summary['merged'],
				(int) $summary['archived']
			);
		}

		$message .= ' ' . __( 'index.md and .wp2brag-search.json are up to date.', 'cw-knowledge-base-and-ai-assistant' );

		wp2brag_set_notice( 'success', $message );
		wp_safe_redirect( wp2brag_admin_url() );
		exit;
	}

	/**
	 * Handle the re-index form post and redirect back to the screen.
	 *
	 * Re-indexes the files already in the docs folder, including Markdown
	 * files added directly by hand, without rewriting category/tag files.
	 *
	 * @return void
	 */
	public static function handle_reindex(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to re-index the catalog.', 'cw-knowledge-base-and-ai-assistant' ),
				403
			);
		}

		check_admin_referer( 'wp2brag_reindex' );

		$result = WP2BRAG_Generator::reindex();

		if ( is_wp_error( $result ) ) {
			wp2brag_set_notice( 'error', $result->get_error_message() );
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		$message = sprintf(
			/* translators: 1: topics, 2: categories, 3: tags, 4: additional documents, 5: total documents, 6: total size */
			__( 'Index rebuilt: %1$d topic documents, %2$d categories, %3$d tags and %4$d additional documents. index.md now links %5$d documents (%6$s).', 'cw-knowledge-base-and-ai-assistant' ),
			(int) $result['topics'],
			(int) $result['categories'],
			(int) $result['tags'],
			(int) $result['extras'],
			(int) $result['files'] - 1,
			size_format( (int) $result['bytes'] )
		);

		wp2brag_set_notice( 'success', $message );
		wp_safe_redirect( wp2brag_admin_url() );
		exit;
	}

	/**
	 * Extract chat and topic answers into the category documents.
	 *
	 * Only the source `chat-*.md` files are moved into `archive/`; topic
	 * documents stay in place and are read again on the next run.
	 *
	 * @return void
	 */
	public static function handle_chat_summary(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to create the chat summary.', 'cw-knowledge-base-and-ai-assistant' ),
				403
			);
		}

		check_admin_referer( 'wp2brag_summary' );

		$result = WP2BRAG_Generator::create_chat_summary();

		if ( is_wp_error( $result ) ) {
			wp2brag_set_notice( 'error', $result->get_error_message() );
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		$message = sprintf(
			/* translators: 1: transcripts read, 2: topic documents, 3: new entries, 4: merged entries, 5: category files updated, 6: transcript files archived */
			__( 'Chat summary created from %1$d transcript(s) and %2$d topic document(s): %3$d new entries, %4$d merged, %5$d category file(s) updated. %6$d transcript(s) moved to archive/.', 'cw-knowledge-base-and-ai-assistant' ),
			(int) $result['files'],
			(int) $result['topics'],
			(int) $result['added'],
			(int) $result['merged'],
			(int) $result['categories'],
			(int) $result['archived']
		);

		if ( ! empty( $result['dropped'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of entries */
				__( '%d older entr(ies) were dropped by the summary cap; raise the wp2brag_summary_max_entries filter to keep them.', 'cw-knowledge-base-and-ai-assistant' ),
				(int) $result['dropped']
			);
		}

		wp2brag_set_notice( 'success', $message );
		wp_safe_redirect( wp2brag_admin_url() );
		exit;
	}

	/**
	 * Handle a Markdown upload, then rebuild index.md automatically.
	 *
	 * The file is validated and moved straight into the docs folder. Generated
	 * files (`index.md`, `cat-*.md`, `tag-*.md`) cannot be overwritten through
	 * this form.
	 *
	 * @return void
	 */
	public static function handle_upload(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to upload documents.', 'cw-knowledge-base-and-ai-assistant' ),
				403
			);
		}

		check_admin_referer( 'wp2brag_upload' );

		$dir = wp2brag_ensure_docs_dir();

		if ( '' === $dir || ! wp_is_writable( $dir ) ) {
			wp2brag_set_notice(
				'error',
				__( 'The docs folder is missing or not writable. Check upload permissions.', 'cw-knowledge-base-and-ai-assistant' )
			);
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		$file = isset( $_FILES['wp2brag_md'] ) && is_array( $_FILES['wp2brag_md'] )
			? $_FILES['wp2brag_md'] // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below.
			: array();

		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;

		if ( UPLOAD_ERR_OK !== $error ) {
			wp2brag_set_notice( 'error', self::upload_error_message( $error ) );
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		$tmp = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';

		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			wp2brag_set_notice( 'error', __( 'The uploaded file could not be read.', 'cw-knowledge-base-and-ai-assistant' ) );
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		$name = isset( $file['name'] )
			? sanitize_file_name( wp_unslash( (string) $file['name'] ) )
			: '';

		if ( '' === $name || ! preg_match( '/\.md$/i', $name ) ) {
			wp2brag_set_notice( 'error', __( 'Only Markdown (.md) files can be uploaded.', 'cw-knowledge-base-and-ai-assistant' ) );
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		// Keep the extension lowercase so the docs folder glob finds it on Linux.
		$name = (string) preg_replace( '/\.md$/i', '.md', $name );

		if ( '' === pathinfo( $name, PATHINFO_FILENAME ) ) {
			wp2brag_set_notice( 'error', __( 'The Markdown file needs a name.', 'cw-knowledge-base-and-ai-assistant' ) );
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		if (
			'index.md' === strtolower( $name )
			|| 0 === stripos( $name, 'cat-' )
			|| 0 === stripos( $name, 'tag-' )
			|| 0 === stripos( $name, 'topic-' )
		) {
			wp2brag_set_notice(
				'error',
				__( 'index.md, cat-*.md, tag-*.md and topic-*.md are generated by this plugin and cannot be uploaded.', 'cw-knowledge-base-and-ai-assistant' )
			);
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		$target = $dir . $name;

		if ( file_exists( $target ) ) {
			wp2brag_set_notice(
				'error',
				sprintf(
					/* translators: %s: file name */
					__( 'A document named %s already exists. Rename the file and try again.', 'cw-knowledge-base-and-ai-assistant' ),
					$name
				)
			);
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		/**
		 * Filter the maximum upload size for Markdown documents.
		 *
		 * @param int $max Maximum bytes. Use 0 to disable the check.
		 */
		$max_bytes = (int) apply_filters( 'wp2brag_upload_max_bytes', 5 * MB_IN_BYTES );
		$size      = isset( $file['size'] ) ? (int) $file['size'] : 0;

		if ( $max_bytes > 0 && $size > $max_bytes ) {
			wp2brag_set_notice(
				'error',
				sprintf(
					/* translators: %s: maximum size */
					__( 'The file is too large. The maximum upload size is %s.', 'cw-knowledge-base-and-ai-assistant' ),
					size_format( $max_bytes )
				)
			);
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		$filesystem = self::filesystem();

		if ( ! $filesystem || ! $filesystem->move( $tmp, $target, true ) ) {
			wp2brag_set_notice(
				'error',
				sprintf(
					/* translators: %s: file name */
					__( 'Could not save %s to the docs folder. Check folder permissions.', 'cw-knowledge-base-and-ai-assistant' ),
					$name
				)
			);
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		$index = WP2BRAG_Generator::reindex();

		if ( is_wp_error( $index ) ) {
			wp2brag_set_notice(
				'warning',
				sprintf(
					/* translators: 1: file name, 2: error message */
					__( '%1$s was uploaded, but index.md could not be rebuilt: %2$s', 'cw-knowledge-base-and-ai-assistant' ),
					$name,
					$index->get_error_message()
				)
			);
			wp_safe_redirect( wp2brag_admin_url() );
			exit;
		}

		wp2brag_set_notice(
			'success',
			sprintf(
				/* translators: 1: file name, 2: document count */
				__( '%1$s was uploaded and indexed automatically. index.md now links %2$d documents.', 'cw-knowledge-base-and-ai-assistant' ),
				$name,
				max( 0, (int) $index['files'] - 1 )
			)
		);

		wp_safe_redirect( wp2brag_admin_url() );
		exit;
	}

	/**
	 * Human-readable message for a PHP upload error code.
	 *
	 * @param int $error PHP upload error code.
	 * @return string
	 */
	private static function upload_error_message( int $error ): string {
		switch ( $error ) {
			case UPLOAD_ERR_INI_SIZE:
			case UPLOAD_ERR_FORM_SIZE:
				return __( 'The file is larger than the server upload limit.', 'cw-knowledge-base-and-ai-assistant' );
			case UPLOAD_ERR_PARTIAL:
				return __( 'The file was only partially uploaded. Try again.', 'cw-knowledge-base-and-ai-assistant' );
			case UPLOAD_ERR_NO_FILE:
				return __( 'Choose a Markdown file to upload.', 'cw-knowledge-base-and-ai-assistant' );
			case UPLOAD_ERR_NO_TMP_DIR:
				return __( 'The server has no temporary upload folder.', 'cw-knowledge-base-and-ai-assistant' );
			case UPLOAD_ERR_CANT_WRITE:
				return __( 'The server could not write the uploaded file.', 'cw-knowledge-base-and-ai-assistant' );
			case UPLOAD_ERR_EXTENSION:
				return __( 'A server extension stopped the upload.', 'cw-knowledge-base-and-ai-assistant' );
			default:
				return __( 'The upload failed. Try again.', 'cw-knowledge-base-and-ai-assistant' );
		}
	}

	/**
	 * Render the RAG admin screen.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to view this page.', 'cw-knowledge-base-and-ai-assistant' ),
				403
			);
		}

		$dir       = wp2brag_docs_dir();
		$url       = wp2brag_docs_url();
		$exists    = '' !== $dir && is_dir( $dir );
		$writable  = '' !== $dir && is_dir( $dir ) && wp_is_writable( $dir );
		$stats     = wp2brag_get_stats();
		$generated = wp2brag_last_generated();
		$notice    = wp2brag_take_notice();
		$files     = self::list_files( $dir );

		$transcripts = self::transcript_files( $dir );
		$archived    = self::transcript_files( '' !== $dir ? trailingslashit( $dir . 'archive' ) : '' );
		$summary     = self::summary_info( $dir );

		$index_file   = '' !== $dir ? $dir . 'index.md' : '';
		$search_file  = '' !== $dir ? wp2brag_search_index_path( $dir ) : '';
		$index_mtime  = '' !== $index_file && file_exists( $index_file )
			? (int) filemtime( $index_file )
			: 0;
		$search_mtime = '' !== $search_file && file_exists( $search_file )
			? (int) filemtime( $search_file )
			: 0;
		$index_stale  = $index_mtime > 0
			&& ( 0 === $search_mtime || $search_mtime < $index_mtime );
		$last_indexed = (string) get_option( 'wp2brag_last_indexed', '' );
		?>
		<div class="wrap wp2brag-settings">
			<h1><?php esc_html_e( 'RAG — Markdown Catalog', 'cw-knowledge-base-and-ai-assistant' ); ?></h1>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<p>
				<?php esc_html_e( 'Converts BIO posts into Markdown documents for the Chat knowledge base. Regenerate after adding, editing or publishing BIO posts.', 'cw-knowledge-base-and-ai-assistant' ); ?>
			</p>

			<div class="wp2brag-publish-card">
				<h2><?php esc_html_e( 'Rebuild knowledge', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'The normal publish action: rebuilds BIO topic documents, files any waiting chat transcripts into the category summaries, then rebuilds index.md and .wp2brag-search.json. Topic documents are kept in the catalog.', 'cw-knowledge-base-and-ai-assistant' ); ?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wp2brag-publish-form">
					<input type="hidden" name="action" value="wp2brag_rebuild" />
					<?php wp_nonce_field( 'wp2brag_rebuild' ); ?>
					<?php submit_button( __( 'Rebuild knowledge', 'cw-knowledge-base-and-ai-assistant' ), 'primary', 'submit', false ); ?>
				</form>
			</div>

			<div class="wp2brag-cards">
				<div class="wp2brag-card">
					<h2><?php esc_html_e( 'Location', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
					<p>
						<strong><?php esc_html_e( 'Path:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<code><?php echo esc_html( '' !== $dir ? $dir : __( 'Unavailable — check upload settings.', 'cw-knowledge-base-and-ai-assistant' ) ); ?></code>
					</p>
					<p>
						<strong><?php esc_html_e( 'URL:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php if ( '' !== $url ) : ?>
							<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
								<code><?php echo esc_html( $url ); ?></code>
							</a>
						<?php else : ?>
							<code><?php esc_html_e( 'Unavailable', 'cw-knowledge-base-and-ai-assistant' ); ?></code>
						<?php endif; ?>
					</p>
					<p>
						<strong><?php esc_html_e( 'Status:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php if ( $writable ) : ?>
							<span class="wp2brag-state wp2brag-state--ok"><?php esc_html_e( 'Writable', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
						<?php elseif ( $exists ) : ?>
							<span class="wp2brag-state wp2brag-state--bad"><?php esc_html_e( 'Not writable', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
						<?php else : ?>
							<span class="wp2brag-state wp2brag-state--bad"><?php esc_html_e( 'Not created', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
						<?php endif; ?>
					</p>
				</div>

				<div class="wp2brag-card">
					<h2><?php esc_html_e( 'Catalog', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
					<p>
						<strong><?php esc_html_e( 'BIO posts:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php echo esc_html( (string) (int) $stats['posts'] ); ?>
						&nbsp;·&nbsp;
						<strong><?php esc_html_e( 'Topic documents:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php echo esc_html( (string) (int) $stats['topics'] ); ?>
					</p>
					<p>
						<strong><?php esc_html_e( 'Categories:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php echo esc_html( (string) (int) $stats['categories'] ); ?>
						&nbsp;·&nbsp;
						<strong><?php esc_html_e( 'Tags:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php echo esc_html( (string) (int) $stats['tags'] ); ?>
						&nbsp;·&nbsp;
						<strong><?php esc_html_e( 'Additional docs:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php echo esc_html( (string) (int) $stats['extras'] ); ?>
					</p>
					<p>
						<strong><?php esc_html_e( 'Generated files:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php echo esc_html( (string) count( $files ) ); ?>
						&nbsp;·&nbsp;
						<strong><?php esc_html_e( 'Total size:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php echo esc_html( size_format( wp2brag_dir_bytes( $dir ) ) ); ?>
					</p>
					<p>
						<strong><?php esc_html_e( 'Last generated:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php
						echo esc_html(
							'' !== $generated
								? (string) wp_date( 'Y-m-d H:i:s', (int) strtotime( $generated ) )
								: __( 'Never', 'cw-knowledge-base-and-ai-assistant' )
						);
						?>
					</p>
					<p>
						<strong><?php esc_html_e( 'BIO prefix:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<code><?php echo esc_html( wp2brag_bio_prefix() ); ?></code>
					</p>
				</div>

				<div class="wp2brag-card wp2brag-card--status">
					<h2><?php esc_html_e( 'Knowledge status', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
					<p>
						<strong><?php esc_html_e( 'Waiting transcripts:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php echo esc_html( (string) count( $transcripts ) ); ?>
						&nbsp;·&nbsp;
						<strong><?php esc_html_e( 'Archived:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php echo esc_html( (string) count( $archived ) ); ?>
					</p>
					<p>
						<strong><?php esc_html_e( 'Summary entries:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php echo esc_html( (string) (int) $summary['entries'] ); ?>
						&nbsp;·&nbsp;
						<strong><?php esc_html_e( 'Categories:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php echo esc_html( (string) (int) $summary['categories'] ); ?>
					</p>
					<p>
						<strong><?php esc_html_e( 'index.md:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php
						echo esc_html(
							$index_mtime > 0
								? (string) wp_date( 'Y-m-d H:i:s', $index_mtime )
								: __( 'Not written yet', 'cw-knowledge-base-and-ai-assistant' )
						);
						?>
					</p>
					<p>
						<strong><?php esc_html_e( 'Search index:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php
						echo esc_html(
							$search_mtime > 0
								? (string) wp_date( 'Y-m-d H:i:s', $search_mtime )
								: __( 'Not written yet', 'cw-knowledge-base-and-ai-assistant' )
						);
						?>
						<?php if ( $index_stale ) : ?>
							<span class="wp2brag-state wp2brag-state--bad"><?php esc_html_e( 'Stale', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
						<?php elseif ( $search_mtime > 0 ) : ?>
							<span class="wp2brag-state wp2brag-state--ok"><?php esc_html_e( 'Current', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
						<?php endif; ?>
					</p>
					<p>
						<strong><?php esc_html_e( 'Last indexed:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
						<?php
						echo esc_html(
							'' !== $last_indexed
								? (string) wp_date( 'Y-m-d H:i:s', (int) strtotime( $last_indexed ) )
								: __( 'Never', 'cw-knowledge-base-and-ai-assistant' )
						);
						?>
					</p>
					<?php if ( $index_stale ) : ?>
						<p class="description">
							<?php esc_html_e( 'The search index is older than index.md. Click Re-index folder so the Chat module does not search stale data.', 'cw-knowledge-base-and-ai-assistant' ); ?>
						</p>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( ! empty( $stats['truncated'] ) ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<?php
						printf(
							/* translators: %d: maximum posts */
							esc_html__( 'The last run hit the %d post limit. Use the wp2brag_max_posts filter to raise it.', 'cw-knowledge-base-and-ai-assistant' ),
							(int) wp2brag_max_posts()
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Process Posts', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>

			<div class="wp2brag-actions">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wp2brag-regenerate">
					<input type="hidden" name="action" value="wp2brag_regenerate" />
					<?php wp_nonce_field( 'wp2brag_regenerate' ); ?>
					<?php submit_button( __( 'Process Posts', 'cw-knowledge-base-and-ai-assistant' ), 'primary', 'submit', false ); ?>
					<p class="description">
						<?php esc_html_e( 'Scans all BIO posts, converts them into topic Markdown documents, and rebuilds the category and tag index files. Run this after adding, editing or publishing BIO posts.', 'cw-knowledge-base-and-ai-assistant' ); ?>
					</p>
				</form>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wp2brag-regenerate">
					<input type="hidden" name="action" value="wp2brag_reindex" />
					<?php wp_nonce_field( 'wp2brag_reindex' ); ?>
					<?php submit_button( __( 'Re-index folder', 'cw-knowledge-base-and-ai-assistant' ), 'secondary', 'submit', false ); ?>
					<p class="description">
						<?php esc_html_e( 'Rebuilds index.md only, from the .md files currently in the folder. Use this after adding or editing Markdown files directly. Category and tag files are not rewritten.', 'cw-knowledge-base-and-ai-assistant' ); ?>
					</p>
				</form>

			</div>

			<div class="wp2brag-compress-card" id="wp2brag-summary">
				<h2><?php esc_html_e( 'Process Chat and Topics', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Reads every chat-*.md transcript and topic-*.md document, extracts their answers and files them under the matching cat-bio-*.md category. Duplicate questions are merged, then the chat transcripts are moved into archive/. Topic documents stay in the catalog.', 'cw-knowledge-base-and-ai-assistant' ); ?>
				</p>

				<p class="wp2brag-transcript-count">
					<?php if ( empty( $transcripts ) ) : ?>
						<?php esc_html_e( 'No chat transcripts are waiting to be summarised.', 'cw-knowledge-base-and-ai-assistant' ); ?>
					<?php else : ?>
						<strong><?php echo esc_html( (string) count( $transcripts ) ); ?></strong>
						<?php
						echo esc_html(
							_n(
								'chat transcript is waiting to be summarised.',
								'chat transcripts are waiting to be summarised.',
								count( $transcripts ),
								'cw-knowledge-base-and-ai-assistant'
							)
						);
						?>
					<?php endif; ?>
					<?php if ( ! empty( $archived ) ) : ?>
						&nbsp;·&nbsp;
						<strong><?php echo esc_html( (string) count( $archived ) ); ?></strong>
						<?php esc_html_e( 'already in archive/', 'cw-knowledge-base-and-ai-assistant' ); ?>
					<?php endif; ?>
				</p>

				<?php if ( ! empty( $summary['entries'] ) ) : ?>
					<p class="wp2brag-summary-info description">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: summary entries, 2: category files, 3: last updated */
								__( 'The category files currently hold %1$d summary entries across %2$d categories (updated %3$s).', 'cw-knowledge-base-and-ai-assistant' ),
								(int) $summary['entries'],
								(int) $summary['categories'],
								'' !== $summary['updated']
									? (string) wp_date( 'Y-m-d H:i', (int) strtotime( $summary['updated'] ) )
									: __( 'never', 'cw-knowledge-base-and-ai-assistant' )
							)
						);
						?>
					</p>
				<?php endif; ?>

				<?php if ( ! empty( $transcripts ) ) : ?>
					<ul class="wp2brag-transcripts">
						<?php foreach ( array_slice( $transcripts, 0, 20 ) as $transcript ) : ?>
							<li><code><?php echo esc_html( $transcript ); ?></code></li>
						<?php endforeach; ?>
						<?php if ( count( $transcripts ) > 20 ) : ?>
							<li>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: remaining file count */
										__( '…and %d more', 'cw-knowledge-base-and-ai-assistant' ),
										count( $transcripts ) - 20
									)
								);
								?>
							</li>
						<?php endif; ?>
					</ul>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wp2brag-compress-form">
					<input type="hidden" name="action" value="wp2brag_summary" />
					<?php wp_nonce_field( 'wp2brag_summary' ); ?>
					<?php submit_button( __( 'Process Chat and Topics', 'cw-knowledge-base-and-ai-assistant' ), 'primary', 'submit', false ); ?>
				</form>
			</div>

			<div class="wp2brag-upload-card">
				<h2><?php esc_html_e( 'Upload Markdown document', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Uploaded .md files are saved in the docs folder and indexed in index.md automatically, so the Chat module can find them immediately.', 'cw-knowledge-base-and-ai-assistant' ); ?>
				</p>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wp2brag-upload">
					<input type="hidden" name="action" value="wp2brag_upload" />
					<?php wp_nonce_field( 'wp2brag_upload' ); ?>
					<input type="file" name="wp2brag_md" accept=".md,text/markdown,text/plain" required />
					<?php submit_button( __( 'Upload and index', 'cw-knowledge-base-and-ai-assistant' ), 'secondary', 'submit', false ); ?>
					<p class="description">
						<?php esc_html_e( 'Only .md files can be uploaded. index.md, cat-*.md and tag-*.md are generated by the plugin and cannot be replaced here.', 'cw-knowledge-base-and-ai-assistant' ); ?>
					</p>
				</form>
			</div>

			<h2><?php esc_html_e( 'Markdown files', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>

			<?php if ( empty( $files ) ) : ?>
				<p><?php esc_html_e( 'No Markdown files have been added yet.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
			<?php else : ?>
				<table class="widefat striped wp2brag-files">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'File', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Type', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Questions', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Modified', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $files as $file ) : ?>
							<tr>
								<td>
									<?php if ( '' !== $url ) : ?>
										<a href="<?php echo esc_url( $url . rawurlencode( $file['name'] ) ); ?>" target="_blank" rel="noopener noreferrer">
											<code><?php echo esc_html( $file['name'] ); ?></code>
										</a>
									<?php else : ?>
										<code><?php echo esc_html( $file['name'] ); ?></code>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $file['type'] ); ?></td>
								<td><?php echo esc_html( (string) $file['questions'] ); ?></td>
								<td><?php echo esc_html( (string) wp_date( 'Y-m-d H:i', (int) $file['modified'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<p class="description">
				<?php esc_html_e( 'The Chat module reads index.md and the category/tag files from this folder using its read_document tool.', 'cw-knowledge-base-and-ai-assistant' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * List the chat transcript files in a folder.
	 *
	 * The retired `chat-messages.md` digest is excluded when it still exists:
	 * it shares the `chat-` prefix but is not a transcript waiting to be
	 * summarised.
	 *
	 * @param string $dir Trailing-slashed folder.
	 * @return array<int, string> File names, sorted.
	 */
	private static function transcript_files( string $dir ): array {
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return array();
		}

		$paths = glob( $dir . 'chat-*.md' );
		$paths = is_array( $paths ) ? $paths : array();
		$files = array();

		foreach ( $paths as $path ) {
			$name = basename( $path );

			if ( 'chat-messages.md' === strtolower( $name ) ) {
				continue;
			}

			$files[] = $name;
		}

		sort( $files, SORT_STRING );

		return $files;
	}

	/**
	 * Entry, category and update counts from the summary store.
	 *
	 * @param string $dir Trailing-slashed docs folder.
	 * @return array{exists:bool,entries:int,categories:int,updated:string}
	 */
	private static function summary_info( string $dir ): array {
		$info = array(
			'exists'     => false,
			'entries'    => 0,
			'categories' => 0,
			'updated'    => '',
		);

		if ( '' === $dir ) {
			return $info;
		}

		$path = $dir . '.wp2brag-summaries.json';

		if ( ! file_exists( $path ) ) {
			return $info;
		}

		$raw  = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$data = json_decode( $raw, true );

		if ( ! is_array( $data ) || ! isset( $data['entries'] ) || ! is_array( $data['entries'] ) ) {
			return $info;
		}

		$slugs = array();

		foreach ( $data['entries'] as $entry ) {
			foreach ( (array) ( $entry['categories'] ?? array() ) as $category ) {
				if ( isset( $category['slug'] ) && '' !== (string) $category['slug'] ) {
					$slugs[ (string) $category['slug'] ] = true;
				}
			}
		}

		$info['exists']     = true;
		$info['entries']    = count( $data['entries'] );
		$info['categories'] = count( $slugs );
		$info['updated']    = isset( $data['updated'] ) ? (string) $data['updated'] : '';

		return $info;
	}

	/**
	 * List generated Markdown files.
	 *
	 * @param string $dir Docs directory.
	 * @return array<int, array{name:string,type:string,questions:int,modified:int}>
	 */
	private static function list_files( string $dir ): array {
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return array();
		}

		$paths = glob( $dir . '*.md' );

		if ( ! is_array( $paths ) ) {
			return array();
		}

		sort( $paths );
		$files = array();

		foreach ( $paths as $path ) {
			$name = basename( $path );

			if ( 'index.md' === $name ) {
				$type = __( 'Index', 'cw-knowledge-base-and-ai-assistant' );
			} elseif ( 0 === strpos( $name, 'cat-' ) ) {
				$type = __( 'Category', 'cw-knowledge-base-and-ai-assistant' );
			} elseif ( 0 === strpos( $name, 'tag-' ) ) {
				$type = __( 'Tag', 'cw-knowledge-base-and-ai-assistant' );
			} elseif ( 0 === strpos( $name, 'topic-' ) ) {
				$type = __( 'Topic', 'cw-knowledge-base-and-ai-assistant' );
			} elseif ( 0 === strpos( $name, 'chat-' ) ) {
				$type = __( 'Transcript', 'cw-knowledge-base-and-ai-assistant' );
			} else {
				$type = __( 'Document', 'cw-knowledge-base-and-ai-assistant' );
			}

			$contents  = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$questions = preg_match_all( '/^## /m', $contents );

			$files[] = array(
				'name'      => $name,
				'type'      => $type,
				'questions' => (int) $questions,
				'modified'  => (int) filemtime( $path ),
			);
		}

		return $files;
	}
}
