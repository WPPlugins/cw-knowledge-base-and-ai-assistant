<?php
/**
 * Feedback, corrections and evaluation data for the Chat module.
 *
 * Collects thumbs up/down ratings and `UPDATE:` corrections into a private
 * table. Nothing is published automatically: an administrator reviews the
 * rows on the Feedback screen and approves a correction, which writes a
 * `correction-*.md` document into the RAG folder through the RAG module.
 *
 * @package WP2BChat
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table is queried directly by design.
// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Every handler verifies a nonce before using request data.

/**
 * Feedback table name.
 *
 * @return string
 */
function wp2bchat_feedback_table(): string {
	global $wpdb;

	return $wpdb->prefix . 'wp2bchat_feedback';
}

/**
 * Create or upgrade the feedback table.
 *
 * @return void
 */
function wp2bchat_feedback_install(): void {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table           = wp2bchat_feedback_table();
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		created DATETIME NOT NULL,
		updated DATETIME NOT NULL,
		user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		session_id CHAR(32) NOT NULL DEFAULT '',
		message_id CHAR(64) NOT NULL DEFAULT '',
		kind VARCHAR(20) NOT NULL DEFAULT 'rating',
		rating TINYINT NOT NULL DEFAULT 0,
		status VARCHAR(20) NOT NULL DEFAULT 'pending',
		source VARCHAR(20) NOT NULL DEFAULT 'wp2bchat',
		model VARCHAR(191) NOT NULL DEFAULT '',
		question LONGTEXT NULL,
		answer LONGTEXT NULL,
		correction LONGTEXT NULL,
		note TEXT NULL,
		documents TEXT NULL,
		ip_hash CHAR(64) NOT NULL DEFAULT '',
		applied_at DATETIME NULL,
		PRIMARY KEY  (id),
		KEY created (created),
		KEY status_kind (status, kind),
		KEY message_id (message_id),
		KEY session_id (session_id)
	) {$charset_collate};";

	dbDelta( $sql );

	update_option( 'wp2bchat_feedback_db_version', WP2BCHAT_FEEDBACK_DB_VERSION, false );
}

/**
 * Install the table after an update or partial install.
 *
 * @return void
 */
function wp2bchat_maybe_install_feedback(): void {
	if ( WP2BCHAT_FEEDBACK_DB_VERSION !== (string) get_option( 'wp2bchat_feedback_db_version', '' ) ) {
		wp2bchat_feedback_install();
	}
}

/**
 * Browser feedback session id from the current request.
 *
 * @return string 32 characters or an empty string.
 */
function wp2bchat_feedback_session_id(): string {
	$value = isset( $_POST['session_id'] )
		? sanitize_text_field( wp_unslash( (string) $_POST['session_id'] ) )
		: '';

	$value = (string) preg_replace( '/[^a-zA-Z0-9_-]/', '', $value );

	return substr( $value, 0, 32 );
}

/**
 * Decode and sanitize the JSON list of documents posted with feedback.
 *
 * The browser posts a JSON array of cited file names. The JSON is decoded
 * only after invalid UTF-8 and oversized values are rejected, then every
 * element is sanitized as text and the list is de-duplicated.
 *
 * @param string $raw Raw JSON value from the request.
 * @return array<int, string>
 */
function wp2bchat_feedback_sanitize_documents( string $raw ): array {
	$raw = wp_check_invalid_utf8( $raw, true );

	if ( '' === $raw || strlen( $raw ) > 8 * KB_IN_BYTES ) {
		return array();
	}

	$decoded = json_decode( $raw, true );

	if ( ! is_array( $decoded ) ) {
		return array();
	}

	// Accept only a JSON list, not an object that decodes to an array.
	if ( array() !== $decoded && array_keys( $decoded ) !== range( 0, count( $decoded ) - 1 ) ) {
		return array();
	}

	$documents = array();

	foreach ( array_slice( $decoded, 0, 25 ) as $document ) {
		if ( ! is_string( $document ) ) {
			continue;
		}

		$document = sanitize_text_field( $document );

		if ( '' === $document ) {
			continue;
		}

		$documents[] = $document;
	}

	return array_values( array_unique( $documents ) );
}

/**
 * Hashed client IP used only for abuse control.
 *
 * @return string
 */
function wp2bchat_feedback_ip_hash(): string {
	$ip = isset( $_SERVER['REMOTE_ADDR'] )
		? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) )
		: '';

	if ( '' === $ip ) {
		return '';
	}

	return hash_hmac( 'sha256', $ip, wp_salt() );
}

/**
 * Stable id for a question + answer + source.
 *
 * @param string $question Question text.
 * @param string $answer   Answer text.
 * @param string $source   Knowledge source.
 * @return string
 */
function wp2bchat_feedback_message_id( string $question, string $answer, string $source ): string {
	return hash( 'sha256', $source . "\n" . $question . "\n" . $answer );
}

/**
 * Find the last user question and last assistant answer in history.
 *
 * @param array<int, array<string, mixed>> $history Conversation history.
 * @return array{question:string,answer:string}
 */
function wp2bchat_feedback_history_pair( array $history ): array {
	$question = '';
	$answer   = '';

	for ( $i = count( $history ) - 1; $i >= 0; $i-- ) {
		$message = $history[ $i ];

		if ( ! is_array( $message ) ) {
			continue;
		}

		$role    = isset( $message['role'] ) ? (string) $message['role'] : '';
		$content = isset( $message['content'] ) ? trim( (string) $message['content'] ) : '';

		if ( '' === $answer && 'assistant' === $role && '' !== $content && empty( $message['tool_calls'] ) ) {
			$answer = $content;
		} elseif ( '' === $question && 'user' === $role && '' !== $content ) {
			$question = $content;
		}

		if ( '' !== $question && '' !== $answer ) {
			break;
		}
	}

	return array(
		'question' => $question,
		'answer'   => $answer,
	);
}

/**
 * Parse an `UPDATE:` chat message.
 *
 * Returns null for a normal message, or an array with the correction text
 * (possibly empty when the user only typed UPDATE).
 *
 * @param string $message Raw chat message.
 * @return array{correction:string}|null
 */
function wp2bchat_parse_update( string $message ): ?array {
	if ( ! preg_match( '/^\s*\/?update\b\s*[:：-]?\s*(.*)$/is', $message, $match ) ) {
		return null;
	}

	return array( 'correction' => trim( (string) $match[1] ) );
}

/**
 * Limit a text field by bytes without breaking UTF-8.
 *
 * @param string $text  Raw text.
 * @param int    $limit Maximum bytes.
 * @return string
 */
function wp2bchat_feedback_clip( string $text, int $limit ): string {
	if ( $limit <= 0 || strlen( $text ) <= $limit ) {
		return $text;
	}

	if ( function_exists( 'mb_strcut' ) ) {
		return mb_strcut( $text, 0, $limit, 'UTF-8' );
	}

	return substr( $text, 0, $limit );
}

/**
 * Store or update one feedback row.
 *
 * @param array<string, mixed> $data Row data.
 * @return int|\WP_Error Feedback id.
 */
function wp2bchat_store_feedback( array $data ) {
	global $wpdb;

	$table = wp2bchat_feedback_table();
	$now   = gmdate( 'Y-m-d H:i:s' );
	$row   = array(
		'created'    => $now,
		'updated'    => $now,
		'user_id'    => get_current_user_id(),
		'session_id' => isset( $data['session_id'] ) ? (string) $data['session_id'] : '',
		'message_id' => isset( $data['message_id'] ) ? (string) $data['message_id'] : '',
		'kind'       => isset( $data['kind'] ) ? (string) $data['kind'] : 'rating',
		'rating'     => isset( $data['rating'] ) ? (int) $data['rating'] : 0,
		'status'     => 'pending',
		'source'     => isset( $data['source'] ) ? (string) $data['source'] : 'wp2bchat',
		'model'      => isset( $data['model'] ) ? (string) $data['model'] : '',
		'question'   => wp2bchat_feedback_clip( (string) ( $data['question'] ?? '' ), 20000 ),
		'answer'     => wp2bchat_feedback_clip( (string) ( $data['answer'] ?? '' ), 20000 ),
		'correction' => wp2bchat_feedback_clip( (string) ( $data['correction'] ?? '' ), 20000 ),
		'note'       => wp2bchat_feedback_clip( (string) ( $data['note'] ?? '' ), 2000 ),
		'documents'  => isset( $data['documents'] ) ? (string) $data['documents'] : '[]',
		'ip_hash'    => wp2bchat_feedback_ip_hash(),
	);

	if ( '' === $row['message_id'] ) {
		$row['message_id'] = wp2bchat_feedback_message_id(
			$row['question'],
			$row['answer'],
			$row['source']
		);
	}

	$existing = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table} WHERE message_id = %s AND session_id = %s LIMIT 1",
			$row['message_id'],
			$row['session_id']
		)
	);

	if ( $existing ) {
		$id = (int) $existing;

		unset( $row['created'] );

		$wpdb->update( $table, $row, array( 'id' => $id ) );

		return $id;
	}

	$inserted = $wpdb->insert( $table, $row );

	if ( false === $inserted ) {
		return new WP_Error(
			'wp2bchat_feedback_db',
			__( 'The feedback could not be saved.', 'cw-knowledge-base-and-ai-assistant' )
		);
	}

	return (int) $wpdb->insert_id;
}

/**
 * Save an `UPDATE:` correction as a pending row.
 *
 * @param string                           $correction Correction text.
 * @param array<int, array<string, mixed>> $history    Conversation history.
 * @param string                           $source     Knowledge source.
 * @return int|\WP_Error
 */
function wp2bchat_store_update( string $correction, array $history, string $source ) {
	$pair = wp2bchat_feedback_history_pair( $history );

	return wp2bchat_store_feedback(
		array(
			'session_id' => wp2bchat_feedback_session_id(),
			'message_id' => wp2bchat_feedback_message_id(
				$pair['question'],
				$pair['answer'] . "\n" . $correction,
				$source
			),
			'kind'       => 'update',
			'rating'     => 0,
			'source'     => $source,
			'model'      => function_exists( 'wp2bor_get_model' ) ? (string) wp2bor_get_model() : '',
			'question'   => $pair['question'],
			'answer'     => $pair['answer'],
			'correction' => $correction,
			'documents'  => function_exists( 'wp2bchat_collect_document_refs' )
				? (string) wp_json_encode( wp2bchat_collect_document_refs( $history ) )
				: '[]',
		)
	);
}

/**
 * Whether this session/IP has hit the feedback rate limit.
 *
 * @param string $session_id Browser session id.
 * @return bool
 */
function wp2bchat_feedback_rate_limited( string $session_id ): bool {
	$key   = 'wp2bchat_fb_' . md5( $session_id . '|' . wp2bchat_feedback_ip_hash() );
	$count = (int) get_transient( $key );

	/**
	 * Filter the maximum feedback submissions per hour.
	 *
	 * @param int $max Maximum submissions.
	 */
	$max = max( 1, (int) apply_filters( 'wp2bchat_feedback_max_per_hour', 20 ) );

	if ( $count >= $max ) {
		return true;
	}

	set_transient( $key, $count + 1, HOUR_IN_SECONDS );

	return false;
}

/**
 * Public AJAX handler for thumbs ratings and optional notes.
 *
 * @return void
 */
function wp2bchat_feedback_ajax(): void {
	if ( ! wp_verify_nonce( wp2bchat_request_nonce(), 'wp2bchat_request' ) ) {
		wp_send_json_error(
			array( 'message' => __( 'This request expired. Reload the page.', 'cw-knowledge-base-and-ai-assistant' ) ),
			403
		);
	}

	$rating = isset( $_POST['rating'] ) ? (int) $_POST['rating'] : 0;
	$rating = in_array( $rating, array( 1, -1, 0 ), true ) ? $rating : 0;

	$question = isset( $_POST['question'] )
		? sanitize_textarea_field( wp_unslash( (string) $_POST['question'] ) )
		: '';
	$answer   = isset( $_POST['answer'] )
		? sanitize_textarea_field( wp_unslash( (string) $_POST['answer'] ) )
		: '';
	$note     = isset( $_POST['note'] )
		? sanitize_textarea_field( wp_unslash( (string) $_POST['note'] ) )
		: '';
	$model    = isset( $_POST['model'] )
		? sanitize_text_field( wp_unslash( (string) $_POST['model'] ) )
		: '';
	$source   = isset( $_POST['source'] )
		? sanitize_text_field( wp_unslash( (string) $_POST['source'] ) )
		: 'wp2bchat';

	if ( ! in_array( $source, array( 'wp2bchat', '2ndbrain', 'both' ), true ) ) {
		$source = 'wp2bchat';
	}

	if ( '' === $question || '' === $answer ) {
		wp_send_json_error(
			array( 'message' => __( 'There is no answer to rate.', 'cw-knowledge-base-and-ai-assistant' ) ),
			400
		);
	}

	$session_id = wp2bchat_feedback_session_id();

	if ( wp2bchat_feedback_rate_limited( $session_id ) ) {
		wp_send_json_error(
			array( 'message' => __( 'Too many feedback submissions. Try again later.', 'cw-knowledge-base-and-ai-assistant' ) ),
			429
		);
	}

	$raw_documents = isset( $_POST['documents'] )
		? sanitize_textarea_field( wp_unslash( (string) $_POST['documents'] ) )
		: '';
	$documents     = wp2bchat_feedback_sanitize_documents( $raw_documents );

	$id = wp2bchat_store_feedback(
		array(
			'session_id' => $session_id,
			'message_id' => wp2bchat_feedback_message_id( $question, $answer, $source ),
			'kind'       => 'rating',
			'rating'     => $rating,
			'source'     => $source,
			'model'      => $model,
			'question'   => $question,
			'answer'     => $answer,
			'note'       => $note,
			'documents'  => (string) wp_json_encode( $documents ),
		)
	);

	if ( is_wp_error( $id ) ) {
		wp_send_json_error( array( 'message' => $id->get_error_message() ), 500 );
	}

	wp_send_json_success( array( 'id' => (int) $id ) );
}

/**
 * Render the thumbs footer for one final assistant answer.
 *
 * @param array<int, array<string, mixed>> $history Conversation history.
 * @param string                           $source  Knowledge source.
 * @param string                           $model   Model slug.
 * @return string
 */
function wp2bchat_render_feedback_bar( array $history, string $source = 'wp2bchat', string $model = '' ): string {
	$pair = wp2bchat_feedback_history_pair( $history );

	if ( '' === $pair['question'] || '' === $pair['answer'] ) {
		return '';
	}

	$message_id = wp2bchat_feedback_message_id( $pair['question'], $pair['answer'], $source );

	return sprintf(
		'<div class="wp2bchat-feedback" ' .
		'data-message-id="%1$s" data-source="%2$s" data-model="%3$s" ' .
		'data-endpoint="%4$s" data-nonce="%5$s">' .
		'<span class="wp2bchat-feedback__label">%6$s</span>' .
		'<button type="button" class="wp2bchat-feedback__btn" data-rating="1" aria-pressed="false">' .
		'<span aria-hidden="true">👍</span> %7$s</button>' .
		'<button type="button" class="wp2bchat-feedback__btn" data-rating="-1" aria-pressed="false">' .
		'<span aria-hidden="true">👎</span> %8$s</button>' .
		'<div class="wp2bchat-feedback__note" hidden>' .
		'<input type="text" maxlength="500" class="wp2bchat-feedback__input" ' .
		'placeholder="%9$s" aria-label="%9$s">' .
		'<button type="button" class="wp2bchat-feedback__send">%10$s</button>' .
		'</div>' .
		'<p class="wp2bchat-feedback__status" role="status" hidden></p>' .
		'</div>',
		esc_attr( $message_id ),
		esc_attr( $source ),
		esc_attr( $model ),
		esc_url( wp2bchat_ajax_url() ),
		esc_attr( wp2bchat_nonce() ),
		esc_html__( 'Was this helpful?', 'cw-knowledge-base-and-ai-assistant' ),
		esc_html__( 'Helpful', 'cw-knowledge-base-and-ai-assistant' ),
		esc_html__( 'Not quite', 'cw-knowledge-base-and-ai-assistant' ),
		esc_attr__( 'What was wrong? (optional)', 'cw-knowledge-base-and-ai-assistant' ),
		esc_html__( 'Send', 'cw-knowledge-base-and-ai-assistant' )
	);
}

/**
 * Read one feedback row.
 *
 * @param int $id Feedback id.
 * @return object|null
 */
function wp2bchat_feedback_get( int $id ): ?object {
	global $wpdb;

	$table = wp2bchat_feedback_table();
	$row   = $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id )
	);

	return is_object( $row ) ? $row : null;
}

/**
 * Store a one-time admin notice.
 *
 * @param string $type    error|warning|success.
 * @param string $message Message.
 * @return void
 */
function wp2bchat_feedback_notice( string $type, string $message ): void {
	$user_id = get_current_user_id();

	if ( ! $user_id ) {
		return;
	}

	set_transient(
		'wp2bchat_feedback_notice_' . $user_id,
		array( 'type' => $type, 'message' => $message ),
		120
	);
}

/**
 * Read and clear the feedback admin notice.
 *
 * @return array{type:string,message:string}|null
 */
function wp2bchat_feedback_take_notice(): ?array {
	$user_id = get_current_user_id();

	if ( ! $user_id ) {
		return null;
	}

	$key    = 'wp2bchat_feedback_notice_' . $user_id;
	$notice = get_transient( $key );

	if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
		return null;
	}

	delete_transient( $key );

	return array(
		'type'    => isset( $notice['type'] ) ? (string) $notice['type'] : 'success',
		'message' => (string) $notice['message'],
	);
}

/**
 * Redirect back to the feedback screen.
 *
 * @param string $status Status tab.
 * @return void
 */
function wp2bchat_feedback_redirect( string $status = 'pending' ): void {
	wp_safe_redirect(
		add_query_arg(
			array( 'page' => 'wp2b-chat', 'tab' => 'feedback', 'status' => $status ),
			admin_url( 'admin.php' )
		)
	);
	exit;
}

/**
 * Update a feedback row status.
 *
 * @param int         $id         Feedback id.
 * @param string      $status     New status.
 * @param string|null $correction Optional replacement correction.
 * @param bool        $applied    Whether to set applied_at.
 * @return void
 */
function wp2bchat_feedback_set_status( int $id, string $status, ?string $correction = null, bool $applied = false ): void {
	global $wpdb;

	$data = array(
		'status'  => $status,
		'updated' => gmdate( 'Y-m-d H:i:s' ),
	);

	if ( null !== $correction ) {
		$data['correction'] = $correction;
	}

	if ( $applied ) {
		$data['applied_at'] = gmdate( 'Y-m-d H:i:s' );
	}

	$wpdb->update( wp2bchat_feedback_table(), $data, array( 'id' => $id ) );
}

/**
 * Publish an approved correction through the RAG module.
 *
 * @param object $record     Feedback row.
 * @param string $correction Approved correction text.
 * @return array<string, mixed>|\WP_Error
 */
function wp2bchat_feedback_publish( object $record, string $correction ) {
	if ( ! class_exists( 'WP2BRAG_Generator' ) || ! method_exists( 'WP2BRAG_Generator', 'add_correction' ) ) {
		return new WP_Error(
			'wp2bchat_rag_inactive',
			__( 'The RAG module is not available, so the correction was not written to the catalog.', 'cw-knowledge-base-and-ai-assistant' )
		);
	}

	return WP2BRAG_Generator::add_correction(
		array(
			'feedback_id' => (int) $record->id,
			'question'    => (string) $record->question,
			'answer'      => $correction,
		)
	);
}

/**
 * Approve handler.
 *
 * @return void
 */
function wp2bchat_feedback_handle_approve(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to review feedback.', 'cw-knowledge-base-and-ai-assistant' ), 403 );
	}

	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

	check_admin_referer( 'wp2bchat_feedback_approve_' . $id );

	$record = wp2bchat_feedback_get( $id );

	if ( ! $record ) {
		wp2bchat_feedback_notice( 'error', __( 'That feedback row no longer exists.', 'cw-knowledge-base-and-ai-assistant' ) );
		wp2bchat_feedback_redirect();
	}

	if ( 'update' === (string) $record->kind ) {
		$correction = isset( $_POST['correction'] )
			? sanitize_textarea_field( wp_unslash( (string) $_POST['correction'] ) )
			: (string) $record->correction;

		if ( '' === trim( $correction ) ) {
			wp2bchat_feedback_notice( 'error', __( 'The correction is empty.', 'cw-knowledge-base-and-ai-assistant' ) );
			wp2bchat_feedback_redirect();
		}

		$published = wp2bchat_feedback_publish( $record, $correction );

		if ( is_wp_error( $published ) ) {
			wp2bchat_feedback_notice( 'error', $published->get_error_message() );
			wp2bchat_feedback_redirect();
		}

		wp2bchat_feedback_set_status( $id, 'applied', $correction, true );

		wp2bchat_feedback_notice(
			'success',
			sprintf(
				/* translators: %s: file name */
				__( 'Correction published as %s and indexed.', 'cw-knowledge-base-and-ai-assistant' ),
				(string) $published['file']
			)
		);

		wp2bchat_feedback_redirect( 'approved' );
	}

	wp2bchat_feedback_set_status( $id, 'approved' );

	wp2bchat_feedback_notice( 'success', __( 'Rating approved for export.', 'cw-knowledge-base-and-ai-assistant' ) );
	wp2bchat_feedback_redirect( 'approved' );
}

/**
 * Reject handler.
 *
 * @return void
 */
function wp2bchat_feedback_handle_reject(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to review feedback.', 'cw-knowledge-base-and-ai-assistant' ), 403 );
	}

	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

	check_admin_referer( 'wp2bchat_feedback_reject_' . $id );

	wp2bchat_feedback_set_status( $id, 'rejected' );

	wp2bchat_feedback_notice( 'success', __( 'Feedback rejected.', 'cw-knowledge-base-and-ai-assistant' ) );
	wp2bchat_feedback_redirect( 'rejected' );
}

/**
 * Delete handler.
 *
 * @return void
 */
function wp2bchat_feedback_handle_delete(): void {
	global $wpdb;

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to review feedback.', 'cw-knowledge-base-and-ai-assistant' ), 403 );
	}

	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

	check_admin_referer( 'wp2bchat_feedback_delete_' . $id );

	$wpdb->delete( wp2bchat_feedback_table(), array( 'id' => $id ), array( '%d' ) );

	wp2bchat_feedback_notice( 'success', __( 'Feedback deleted.', 'cw-knowledge-base-and-ai-assistant' ) );
	wp2bchat_feedback_redirect();
}

/**
 * Export handler: approved data as JSONL.
 *
 * @return void
 */
function wp2bchat_feedback_handle_export(): void {
	global $wpdb;

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to export feedback.', 'cw-knowledge-base-and-ai-assistant' ), 403 );
	}

	check_admin_referer( 'wp2bchat_feedback_export' );

	$include_pending = ! empty( $_POST['include_pending'] );
	$table           = wp2bchat_feedback_table();
	if ( $include_pending ) {
		$rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE status IN ('pending', 'approved', 'applied', 'rejected') ORDER BY id ASC" );
	} else {
		$rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE status IN ('approved', 'applied') ORDER BY id ASC" );
	}

	nocache_headers();
	header( 'Content-Type: application/x-ndjson; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="wp2bchat-feedback-' . gmdate( 'Ymd' ) . '.jsonl"' );

	foreach ( (array) $rows as $row ) {
		$documents = json_decode( (string) $row->documents, true );
		$documents = is_array( $documents ) ? array_values( array_map( 'strval', $documents ) ) : array();

		$out = array(
			'id'        => (int) $row->id,
			'created'   => (string) $row->created,
			'kind'      => (string) $row->kind,
			'status'    => (string) $row->status,
			'source'    => (string) $row->source,
			'documents' => $documents,
		);

		if ( 'update' === (string) $row->kind ) {
			$out['prompt']   = (string) $row->question;
			$out['chosen']   = (string) $row->correction;
			$out['rejected'] = (string) $row->answer;
		} else {
			$out['rating']   = (int) $row->rating;
			$out['question'] = (string) $row->question;
			$out['answer']   = (string) $row->answer;
		}

		echo wp_json_encode( $out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSONL download.
	}

	exit;
}

/**
 * Counts for the feedback dashboard.
 *
 * @return array<string, int>
 */
function wp2bchat_feedback_counts(): array {
	global $wpdb;

	$table = wp2bchat_feedback_table();

	return array(
		'total'           => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ),
		'ratings'         => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE kind = 'rating'" ),
		'helpful'         => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE kind = 'rating' AND rating = 1" ),
		'pending_updates' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE kind = 'update' AND status = 'pending'" ),
		'applied_updates' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE kind = 'update' AND status = 'applied'" ),
	);
}

/**
 * Render one feedback row's content.
 *
 * @param object $row Feedback row.
 * @return string
 */
function wp2bchat_feedback_row_content( object $row ): string {
	$question   = trim( (string) $row->question );
	$answer     = trim( (string) $row->answer );
	$correction = trim( (string) $row->correction );
	$docs       = json_decode( (string) $row->documents, true );
	$docs       = is_array( $docs ) ? array_map( 'strval', $docs ) : array();
	$out        = array();

	if ( '' !== $question ) {
		$out[] = '<p><strong>' . esc_html__( 'Question:', 'cw-knowledge-base-and-ai-assistant' ) . '</strong> ' . esc_html( $question ) . '</p>';
	}

	if ( '' !== $answer ) {
		$out[] = '<p><strong>' . esc_html__( 'Original answer:', 'cw-knowledge-base-and-ai-assistant' ) . '</strong> ' . esc_html( $answer ) . '</p>';
	}

	if ( '' !== $correction ) {
		$out[] = '<p><strong>' . esc_html__( 'Correction:', 'cw-knowledge-base-and-ai-assistant' ) . '</strong> ' . esc_html( $correction ) . '</p>';
	}

	if ( ! empty( $docs ) ) {
		$out[] = '<p><strong>' . esc_html__( 'Documents:', 'cw-knowledge-base-and-ai-assistant' ) . '</strong> ' .
			esc_html( implode( ', ', $docs ) ) . '</p>';
	}

	return implode( '', $out );
}

/**
 * Render the admin Feedback screen.
 *
 * @return void
 */
function wp2bchat_render_feedback_page(): void {
	global $wpdb;

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to view feedback.', 'cw-knowledge-base-and-ai-assistant' ), 403 );
	}

	$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : 'pending';
	$status = in_array( $status, array( 'pending', 'approved', 'rejected', 'all' ), true ) ? $status : 'pending';
	$notice = wp2bchat_feedback_take_notice();
	$counts = wp2bchat_feedback_counts();
	$table  = wp2bchat_feedback_table();

	if ( 'all' === $status ) {
		$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 100" );
	} else {
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT 100", $status )
		);
	}

	$tabs = array(
		'pending'  => __( 'Pending', 'cw-knowledge-base-and-ai-assistant' ),
		'approved' => __( 'Approved / applied', 'cw-knowledge-base-and-ai-assistant' ),
		'rejected' => __( 'Rejected', 'cw-knowledge-base-and-ai-assistant' ),
		'all'      => __( 'All', 'cw-knowledge-base-and-ai-assistant' ),
	);
	?>
	<div class="wrap wp2bchat-feedback-admin">
		<h1><?php esc_html_e( 'Chat Feedback', 'cw-knowledge-base-and-ai-assistant' ); ?></h1>

		<?php wp2bchat_render_admin_tabs( 'feedback' ); ?>

		<?php if ( $notice ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
				<p><?php echo esc_html( $notice['message'] ); ?></p>
			</div>
		<?php endif; ?>

		<p>
			<?php esc_html_e( 'Thumbs ratings and UPDATE corrections from the Chat module. Nothing is added to the knowledge base until a correction is approved.', 'cw-knowledge-base-and-ai-assistant' ); ?>
		</p>

		<div class="wp2bchat-feedback-stats">
			<div><strong><?php echo esc_html( (string) $counts['total'] ); ?></strong> <?php esc_html_e( 'total', 'cw-knowledge-base-and-ai-assistant' ); ?></div>
			<div><strong><?php echo esc_html( (string) $counts['ratings'] ); ?></strong> <?php esc_html_e( 'ratings', 'cw-knowledge-base-and-ai-assistant' ); ?></div>
			<div><strong><?php echo esc_html( (string) $counts['helpful'] ); ?></strong> <?php esc_html_e( 'helpful', 'cw-knowledge-base-and-ai-assistant' ); ?></div>
			<div><strong><?php echo esc_html( (string) $counts['pending_updates'] ); ?></strong> <?php esc_html_e( 'pending corrections', 'cw-knowledge-base-and-ai-assistant' ); ?></div>
		</div>

		<nav class="nav-tab-wrapper wp2bchat-feedback-tabs">
			<?php foreach ( $tabs as $slug => $label ) : ?>
				<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'wp2b-chat', 'tab' => 'feedback', 'status' => $slug ), admin_url( 'admin.php' ) ) ); ?>"
					class="nav-tab <?php echo $status === $slug ? 'nav-tab-active' : ''; ?>">
					<?php echo esc_html( $label ); ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wp2bchat-feedback-export">
			<input type="hidden" name="action" value="wp2bchat_feedback_export">
			<?php wp_nonce_field( 'wp2bchat_feedback_export' ); ?>
			<label>
				<input type="checkbox" name="include_pending" value="1">
				<?php esc_html_e( 'Include pending and rejected rows', 'cw-knowledge-base-and-ai-assistant' ); ?>
			</label>
			<button type="submit" class="button"><?php esc_html_e( 'Export JSONL', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
		</form>

		<?php if ( empty( $rows ) ) : ?>
			<p><?php esc_html_e( 'No feedback in this tab yet.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
		<?php else : ?>
			<table class="widefat striped wp2bchat-feedback-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'Type', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'Status', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'Feedback', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( (string) wp_date( 'Y-m-d H:i', (int) strtotime( (string) $row->created ) ) ); ?></td>
							<td>
								<?php
								echo 'update' === (string) $row->kind
									? esc_html__( 'UPDATE', 'cw-knowledge-base-and-ai-assistant' )
									: esc_html( ( (int) $row->rating === 1 ? '👍' : ( (int) $row->rating === -1 ? '👎' : '•' ) ) );
								?>
							</td>
							<td><code><?php echo esc_html( (string) $row->status ); ?></code></td>
							<td>
								<details>
									<summary>
										<?php
										$summary_text = trim( (string) $row->question );

										if ( '' === $summary_text ) {
											$summary_text = trim( (string) $row->correction );
										}

										if ( '' === $summary_text ) {
											$summary_text = __( '(no question)', 'cw-knowledge-base-and-ai-assistant' );
										}

										echo esc_html( mb_substr( $summary_text, 0, 100 ) );
										?>
									</summary>
									<?php echo wp2bchat_feedback_row_content( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
								</details>

								<?php if ( 'update' === (string) $row->kind && 'pending' === (string) $row->status ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wp2bchat-feedback-approve">
										<input type="hidden" name="action" value="wp2bchat_feedback_approve">
										<input type="hidden" name="id" value="<?php echo esc_attr( (string) $row->id ); ?>">
										<?php wp_nonce_field( 'wp2bchat_feedback_approve_' . (int) $row->id ); ?>
										<textarea name="correction" rows="4" class="large-text"><?php echo esc_textarea( (string) $row->correction ); ?></textarea>
										<button type="submit" class="button button-primary"><?php esc_html_e( 'Approve correction', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
							<td class="wp2bchat-feedback-actions">
								<?php if ( 'pending' === (string) $row->status && 'rating' === (string) $row->kind ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wp2bchat-feedback-inline-form">
										<input type="hidden" name="action" value="wp2bchat_feedback_approve">
										<input type="hidden" name="id" value="<?php echo esc_attr( (string) $row->id ); ?>">
										<?php wp_nonce_field( 'wp2bchat_feedback_approve_' . (int) $row->id ); ?>
										<button type="submit" class="button button-primary"><?php esc_html_e( 'Approve rating', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
									</form>
								<?php endif; ?>

								<?php if ( 'pending' === (string) $row->status ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wp2bchat-feedback-inline-form">
										<input type="hidden" name="action" value="wp2bchat_feedback_reject">
										<input type="hidden" name="id" value="<?php echo esc_attr( (string) $row->id ); ?>">
										<?php wp_nonce_field( 'wp2bchat_feedback_reject_' . (int) $row->id ); ?>
										<button type="submit" class="button"><?php esc_html_e( 'Reject', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
									</form>
								<?php endif; ?>

								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wp2bchat-feedback-inline-form">
									<input type="hidden" name="action" value="wp2bchat_feedback_delete">
									<input type="hidden" name="id" value="<?php echo esc_attr( (string) $row->id ); ?>">
									<?php wp_nonce_field( 'wp2bchat_feedback_delete_' . (int) $row->id ); ?>
									<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}

// Install/upgrade the feedback table.
add_action( 'plugins_loaded', 'wp2bchat_maybe_install_feedback', 20 );

// Public feedback endpoint.
add_action( 'wp_ajax_wp2bchat_feedback', 'wp2bchat_feedback_ajax' );
add_action( 'wp_ajax_nopriv_wp2bchat_feedback', 'wp2bchat_feedback_ajax' );

// Admin review actions.
add_action( 'admin_post_wp2bchat_feedback_approve', 'wp2bchat_feedback_handle_approve' );
add_action( 'admin_post_wp2bchat_feedback_reject', 'wp2bchat_feedback_handle_reject' );
add_action( 'admin_post_wp2bchat_feedback_delete', 'wp2bchat_feedback_handle_delete' );
add_action( 'admin_post_wp2bchat_feedback_export', 'wp2bchat_feedback_handle_export' );

// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
