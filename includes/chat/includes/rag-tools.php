<?php
/**
 * Admin-only RAG tools for the chat footer.
 *
 * The chat page is public, so the control renders only for users who can
 * manage the site, and the admin-post handler re-checks the capability and the
 * nonce before touching the `uploads/rag/` folder.
 *
 * One button does both jobs: the transcript is written into the folder, then
 * `index.md` is rebuilt with `WP2BRAG_Generator::reindex()` from the RAG module in the
 * same request when that plugin is active.
 *
 * @package WP2BChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the current visitor may use the RAG tools.
 *
 * @return bool
 */
function wp2bchat_can_manage_rag(): bool {
	return current_user_can( 'manage_options' );
}

/**
 * Whether the RAG module is available, so `index.md` can be rebuilt from the chat page.
 *
 * @return bool
 */
function wp2bchat_rag_indexer_available(): bool {
	return class_exists( 'WP2BRAG_Generator' ) && method_exists( 'WP2BRAG_Generator', 'reindex' );
}

/**
 * URL of the wp-admin Chat screen.
 *
 * @return string
 */
function wp2bchat_admin_url(): string {
	return admin_url( 'admin.php?page=' . WP2BCHAT_ADMIN_SLUG );
}

/**
 * URL of the chat page, used as the redirect target after a form post.
 *
 * Keeps the visitor on the wp-admin Chat screen when the form was submitted
 * there, and falls back to the front-end Chat page otherwise.
 *
 * @return string
 */
function wp2bchat_chat_url(): string {
	$referer = (string) wp_get_referer();

	if ( '' !== $referer && false !== strpos( $referer, 'page=' . WP2BCHAT_ADMIN_SLUG ) ) {
		return wp2bchat_admin_url();
	}

	$page_id = wp2bchat_page_id();
	$url     = $page_id ? (string) get_permalink( $page_id ) : '';

	if ( '' === $url ) {
		$url = $referer;
	}

	return '' !== $url ? $url : home_url( '/' );
}

/**
 * Store a one-time notice for the current user.
 *
 * @param string $type    error|warning|success.
 * @param string $message Plain-text message.
 * @return void
 */
function wp2bchat_rag_set_notice( string $type, string $message ): void {
	set_transient(
		'wp2bchat_rag_notice_' . get_current_user_id(),
		array(
			'type'    => $type,
			'message' => $message,
		),
		60
	);
}

/**
 * Read and clear the notice for the current user.
 *
 * @return array{type:string,message:string}|null
 */
function wp2bchat_rag_take_notice(): ?array {
	$key    = 'wp2bchat_rag_notice_' . get_current_user_id();
	$notice = get_transient( $key );

	if ( ! is_array( $notice ) ) {
		return null;
	}

	delete_transient( $key );

	return array(
		'type'    => isset( $notice['type'] ) ? (string) $notice['type'] : 'success',
		'message' => isset( $notice['message'] ) ? (string) $notice['message'] : '',
	);
}

/**
 * Redirect back to the chat page and stop.
 *
 * @return void
 */
function wp2bchat_rag_redirect(): void {
	wp_safe_redirect( wp2bchat_chat_url() );
	exit;
}

/**
 * Find an existing `.md` file whose contents match the transcript.
 *
 * Used so pressing the button twice does not create a second copy. Only the
 * first 300 files are compared.
 *
 * @param string $dir      Trailing-slashed docs directory.
 * @param string $markdown Transcript body.
 * @return string|null File name, or null when the transcript is new.
 */
function wp2bchat_rag_find_same( string $dir, string $markdown ): ?string {
	$size  = strlen( $markdown );
	$hash  = md5( $markdown );
	$files = glob( $dir . '*.md' );
	$files = is_array( $files ) ? array_slice( $files, 0, 300 ) : array();

	foreach ( $files as $file ) {
		$base = basename( $file );

		if ( 'index.md' === strtolower( $base ) ) {
			continue;
		}

		if ( (int) @filesize( $file ) !== $size ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			continue;
		}

		if ( md5_file( $file ) === $hash ) {
			return $base;
		}
	}

	return null;
}

/**
 * Collapse a question onto one line for use as a Markdown heading.
 *
 * @param string $text Raw text.
 * @param int    $max  Maximum length.
 * @return string
 */
function wp2bchat_rag_one_line( string $text, int $max ): string {
	$line = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

	if ( function_exists( 'mb_strlen' ) && mb_strlen( $line ) > $max ) {
		$cut = mb_substr( $line, 0, max( 1, $max - 1 ) );
		$pos = mb_strrpos( $cut, ' ' );

		if ( false !== $pos && $pos > 0 ) {
			$cut = mb_substr( $cut, 0, $pos );
		}

		return rtrim( $cut, " \t,.;:-" ) . '…';
	}

	return substr( $line, 0, $max );
}

/**
 * Shift answer headings down one level, leaving fenced code untouched.
 *
 * @param string $text Markdown answer.
 * @return string
 */
function wp2bchat_rag_demote_headings( string $text ): string {
	$lines = preg_split( '/\n/', $text );
	$lines = is_array( $lines ) ? $lines : array( $text );
	$fence = false;

	foreach ( $lines as $i => $line ) {
		if ( preg_match( '/^\s*(```|~~~)/', $line ) ) {
			$fence = ! $fence;
			continue;
		}

		if ( ! $fence && preg_match( '/^#{1,5} /', $line ) ) {
			$lines[ $i ] = '#' . $line;
		}
	}

	return implode( "\n", $lines );
}

/**
 * Sanitize Markdown before it is written to `uploads/rag/`.
 *
 * The transcript is built in the browser and posted back, so it is treated
 * as untrusted input. Invalid UTF-8, HTML tags, null bytes and control
 * characters are removed, and line endings are normalised. Markdown
 * punctuation is kept because the knowledge base stores plain Markdown.
 *
 * @param string $markdown Raw Markdown.
 * @return string
 */
function wp2bchat_rag_sanitize_markdown( string $markdown ): string {
	$markdown = wp_check_invalid_utf8( $markdown, true );
	$markdown = str_replace( array( "\r\n", "\r" ), "\n", $markdown );
	$markdown = wp_strip_all_tags( $markdown, false );
	$markdown = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $markdown );

	return trim( $markdown );
}

/**
 * Sanitize decoded conversation history before it is converted to Markdown.
 *
 * Only the fields the transcript needs are kept: a whitelisted role, the
 * sanitized message content, and the file names cited by tool calls.
 *
 * @param array<int, mixed> $history Decoded JSON history.
 * @return array<int, array<string, mixed>>
 */
function wp2bchat_rag_sanitize_history( array $history ): array {
	$clean = array();
	$limit = 200;

	// The browser posts a JSON list of messages, not an object.
	if ( array() !== $history && array_keys( $history ) !== range( 0, count( $history ) - 1 ) ) {
		return $clean;
	}

	foreach ( $history as $message ) {
		if ( count( $clean ) >= $limit ) {
			break;
		}

		if ( ! is_array( $message ) ) {
			continue;
		}

		$role = isset( $message['role'] ) && is_string( $message['role'] )
			? sanitize_key( $message['role'] )
			: '';

		if ( ! in_array( $role, array( 'user', 'assistant', 'system' ), true ) ) {
			continue;
		}

		$content = isset( $message['content'] ) && is_string( $message['content'] )
			? wp2bchat_rag_sanitize_markdown( $message['content'] )
			: '';

		if ( '' === $content ) {
			continue;
		}

		$entry = array(
			'role'    => $role,
			'content' => $content,
		);

		if ( ! empty( $message['tool_calls'] ) && is_array( $message['tool_calls'] ) ) {
			$calls = array();

			foreach ( array_slice( $message['tool_calls'], 0, 20 ) as $call ) {
				if ( ! is_array( $call ) || ! isset( $call['function']['arguments'] ) ) {
					continue;
				}

				$arguments = $call['function']['arguments'];
				$parsed    = is_string( $arguments ) ? json_decode( $arguments, true ) : null;

				// Only the cited file name is needed for the transcript references.
				if ( is_array( $parsed ) && isset( $parsed['filename'] ) && is_string( $parsed['filename'] ) ) {
					$calls[] = array(
						'function' => array(
							'arguments' => (string) wp_json_encode( array( 'filename' => sanitize_text_field( $parsed['filename'] ) ) ),
						),
					);
				}
			}

			if ( ! empty( $calls ) ) {
				$entry['tool_calls'] = $calls;
			}
		}

		$clean[] = $entry;
	}

	return $clean;
}

/**
 * Build a fallback transcript from the posted conversation history.
 *
 * The browser normally posts Markdown built by window.wp2bchatTranscript().
 * If that field is empty for any reason, the server uses the same history
 * JSON to build the file, so a conversation is never saved as an empty file.
 *
 * @param array<int, array<string, mixed>> $history Conversation messages.
 * @return string Markdown, or an empty string when there is nothing to write.
 */
function wp2bchat_rag_history_markdown( array $history ): string {
	$messages = array();

	foreach ( $history as $message ) {
		if ( ! is_array( $message ) ) {
			continue;
		}

		$role = isset( $message['role'] ) ? sanitize_key( (string) $message['role'] ) : '';

		if ( ! in_array( $role, array( 'user', 'assistant', 'system' ), true ) ) {
			continue;
		}

		$content = isset( $message['content'] ) && is_string( $message['content'] )
			? wp2bchat_rag_sanitize_markdown( $message['content'] )
			: '';

		if ( '' === $content ) {
			continue;
		}

		$sources = array();

		if ( ! empty( $message['tool_calls'] ) && is_array( $message['tool_calls'] ) ) {
			foreach ( $message['tool_calls'] as $call ) {
				$args   = isset( $call['function']['arguments'] ) ? $call['function']['arguments'] : null;
				$parsed = is_string( $args ) ? json_decode( $args, true ) : $args;

				if ( is_array( $parsed ) && ! empty( $parsed['filename'] ) ) {
					$name = sanitize_text_field( (string) $parsed['filename'] );

					if ( '' !== $name && ! in_array( $name, $sources, true ) ) {
						$sources[] = $name;
					}
				}
			}
		}

		$messages[] = array(
			'role'    => $role,
			'content' => $content,
			'sources' => $sources,
		);
	}

	$exchanges = array();
	$current   = null;
	$sources   = array();

	$close = static function () use ( &$current, &$sources, &$exchanges ): void {
		if ( null === $current ) {
			return;
		}

		$current['sources'] = $sources;
		$exchanges[]        = $current;
		$current            = null;
		$sources            = array();
	};

	foreach ( $messages as $message ) {
		foreach ( $message['sources'] as $name ) {
			if ( ! in_array( $name, $sources, true ) ) {
				$sources[] = $name;
			}
		}

		if ( 'user' === $message['role'] ) {
			$close();
			$current = array(
				'question' => wp2bchat_rag_one_line( $message['content'], 120 ),
				'answers'  => array(),
				'sources'  => array(),
			);

			if ( '' === $current['question'] ) {
				$current['question'] = 'Question';
			}

			continue;
		}

		if ( 'assistant' !== $message['role'] || '' === $message['content'] ) {
			continue;
		}

		if ( null === $current ) {
			$question = wp2bchat_rag_one_line( $message['content'], 120 );
			$current  = array(
				'question' => '' !== $question ? $question : 'Answer',
				'answers'  => array(),
				'sources'  => array(),
			);
			continue;
		}

		$current['answers'][] = $message['content'];
	}

	$close();

	if ( empty( $exchanges ) ) {
		return '';
	}

	$references = array();

	foreach ( $exchanges as $exchange ) {
		foreach ( $exchange['sources'] as $name ) {
			if ( ! in_array( $name, $references, true ) ) {
				$references[] = $name;
			}
		}
	}

	$now  = current_datetime();
	$when = $now->format( 'Y-m-d H:i' );
	$iso  = $now->format( 'c' );
	$out  = array(
		'---',
		'title: "Chat — ' . $when . '"',
		'type: chat',
		'source: wp2bchat',
		'created: ' . $iso,
		'updated: ' . $iso,
		'exchanges: ' . count( $exchanges ),
	);

	if ( ! empty( $references ) ) {
		$out[] = 'references: ' . implode( ', ', $references );
	}

	$out[] = '---';
	$out[] = '';
	$out[] = '# Chat — ' . $when;
	$out[] = '';

	foreach ( $exchanges as $exchange ) {
		$out[] = '## ' . $exchange['question'];
		$out[] = '';

		if ( ! empty( $exchange['answers'] ) ) {
			$answers = array_map( 'wp2bchat_rag_demote_headings', $exchange['answers'] );
			$out[]   = implode( "\n\n", $answers );
		} else {
			$out[] = '_No answer yet._';
		}

		$out[] = '';
	}

	return rtrim( implode( "\n", $out ) ) . "\n";
}

/**
 * Save the current transcript to `uploads/rag/` and rebuild `index.md`.
 *
 * The chat footer posts the conversation as Markdown, built in the browser by
 * the same routine the download button uses. The server validates it, writes
 * it into the folder, then calls the RAG module's reindex so the transcript appears
 * under "Additional documents" straight away. No file dialog is involved.
 *
 * A hidden copy of the history JSON is also posted. If the Markdown field is
 * empty, the server builds the document itself from that history.
 *
 * @return void
 */
function wp2bchat_handle_rag_upload(): void {
	if ( ! wp2bchat_can_manage_rag() ) {
		wp_die( esc_html__( 'You do not have permission to upload documents.', 'cw-knowledge-base-and-ai-assistant' ), 403 );
	}

	check_admin_referer( 'wp2bchat_rag' );

	$dir = wp2bchat_ensure_docs_dir();

	if ( '' === $dir || ! wp_is_writable( $dir ) ) {
		wp2bchat_rag_set_notice(
			'error',
			__( 'The uploads/rag folder is missing or not writable. Check upload permissions.', 'cw-knowledge-base-and-ai-assistant' )
		);
		wp2bchat_rag_redirect();
	}

	$markdown = isset( $_POST['wp2bchat_markdown'] )
		? sanitize_textarea_field( wp_unslash( (string) $_POST['wp2bchat_markdown'] ) )
		: '';

	$markdown = wp2bchat_rag_sanitize_markdown( $markdown );

	// Server-side fallback: rebuild from the hidden history if the browser
	// did not fill the Markdown field, or filled it with front matter only
	// (stale script, failed swap, blocked JS).
	$needs_fallback = '' === trim( $markdown ) || ! preg_match( '/^## /m', $markdown );

	if ( $needs_fallback && isset( $_POST['wp2bchat_history'] ) ) {
		$raw_history = sanitize_textarea_field( wp_unslash( (string) $_POST['wp2bchat_history'] ) );

		if ( strlen( $raw_history ) <= MB_IN_BYTES ) {
			$history = json_decode( $raw_history, true );

			if ( is_array( $history ) ) {
				$history  = wp2bchat_rag_sanitize_history( $history );
				$fallback = wp2bchat_rag_history_markdown( $history );

				if ( '' !== $fallback ) {
					$markdown = $fallback;
				}
			}
		}
	}

	// Sanitize again after the fallback so every write path is covered.
	$markdown = wp2bchat_rag_sanitize_markdown( $markdown );

	if ( '' === $markdown ) {
		wp2bchat_rag_set_notice(
			'error',
			__( 'There is no conversation to upload yet. Ask a question first.', 'cw-knowledge-base-and-ai-assistant' )
		);
		wp2bchat_rag_redirect();
	}

	// A chat transcript is one `##` section per exchange. Reject anything else
	// so the handler only writes the document shape it was designed for.
	if ( ! preg_match( '/^## /m', $markdown ) ) {
		wp2bchat_rag_set_notice(
			'error',
			__( 'The conversation could not be validated. Ask a question and try again.', 'cw-knowledge-base-and-ai-assistant' )
		);
		wp2bchat_rag_redirect();
	}

	/**
	 * Filter the maximum size of a transcript written to uploads/rag.
	 *
	 * @param int $max_bytes Maximum bytes of Markdown. Use 0 to disable.
	 */
	$max_bytes = (int) apply_filters( 'wp2bchat_upload_max_bytes', 512 * KB_IN_BYTES );

	if ( $max_bytes > 0 && strlen( $markdown ) > $max_bytes ) {
		wp2bchat_rag_set_notice(
			'error',
			sprintf(
				/* translators: %s: maximum size */
				__( 'This conversation is too large to upload. The limit is %s.', 'cw-knowledge-base-and-ai-assistant' ),
				size_format( $max_bytes )
			)
		);
		wp2bchat_rag_redirect();
	}

	$fallback = 'chat-' . gmdate( 'Y-m-d-His' ) . '.md';
	$name     = isset( $_POST['wp2bchat_filename'] )
		? sanitize_file_name( wp_unslash( (string) $_POST['wp2bchat_filename'] ) )
		: '';

	if ( '' === $name || 'md' !== strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
		$name = $fallback;
	}

	// Keep the extension lowercase so the folder glob finds it on Linux.
	$name = (string) pathinfo( $name, PATHINFO_FILENAME ) . '.md';

	// Never write over the files the RAG module generates.
	if (
		'index.md' === strtolower( $name )
		|| 0 === stripos( $name, 'cat-' )
		|| 0 === stripos( $name, 'tag-' )
	) {
		$name = $fallback;
	}

	$saved = false;
	$same  = wp2bchat_rag_find_same( $dir, $markdown );

	if ( null !== $same ) {
		$name = $same;
	} else {
		$target = $dir . $name;

		if ( file_exists( $target ) ) {
			$base = (string) pathinfo( $name, PATHINFO_FILENAME );
			$n    = 2;

			while ( $n < 100 && file_exists( $dir . $base . '-' . $n . '.md' ) ) {
				$n++;
			}

			$name   = $base . '-' . $n . '.md';
			$target = $dir . $name;
		}

		$written = @file_put_contents( $target, $markdown ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $written || strlen( $markdown ) !== (int) $written ) {
			wp2bchat_rag_set_notice(
				'error',
				sprintf(
					/* translators: %s: file name */
					__( 'Could not save %s to uploads/rag. Check folder permissions.', 'cw-knowledge-base-and-ai-assistant' ),
					$name
				)
			);
			wp2bchat_rag_redirect();
		}

		$saved = true;
	}

	// Drop any cached folder scan so the new transcript is definitely seen.
	if ( function_exists( 'wp2brag_scan_cache_clear' ) ) {
		wp2brag_scan_cache_clear( $dir );
	}

	$stored = sprintf(
		/* translators: %s: file name */
		__( '%s is in uploads/rag.', 'cw-knowledge-base-and-ai-assistant' ),
		$name
	);

	if ( ! wp2bchat_rag_indexer_available() ) {
		wp2bchat_rag_set_notice(
			'warning',
			$stored . ' ' . __( 'The RAG module is not available, so index.md was not rebuilt.', 'cw-knowledge-base-and-ai-assistant' )
		);
		wp2bchat_rag_redirect();
	}

	$result = WP2BRAG_Generator::reindex();

	if ( is_wp_error( $result ) ) {
		wp2bchat_rag_set_notice(
			'warning',
			$stored . ' ' . sprintf(
				/* translators: %s: error message */
				__( 'index.md could not be rebuilt: %s', 'cw-knowledge-base-and-ai-assistant' ),
				$result->get_error_message()
			)
		);
		wp2bchat_rag_redirect();
	}

	wp2bchat_rag_set_notice(
		'success',
		( $saved
			? sprintf(
				/* translators: %s: file name */
				__( 'Saved %s to uploads/rag.', 'cw-knowledge-base-and-ai-assistant' ),
				$name
			)
			: sprintf(
				/* translators: %s: file name */
				__( '%s is already in uploads/rag.', 'cw-knowledge-base-and-ai-assistant' ),
				$name
			)
		) . ' ' . sprintf(
			/* translators: %d: document count */
			__( 'Index rebuilt: index.md now links %d documents.', 'cw-knowledge-base-and-ai-assistant' ),
			max( 0, (int) $result['files'] - 1 )
		) . ' ' . __( 'Run RAG → Rebuild knowledge to file the conversation into the category summaries.', 'cw-knowledge-base-and-ai-assistant' )
	);

	wp2bchat_rag_redirect();
}

add_action( 'admin_post_wp2bchat_rag_upload', 'wp2bchat_handle_rag_upload' );
