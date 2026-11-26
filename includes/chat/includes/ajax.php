<?php
/**
 * HTMX ajax handlers for the Chat module.
 *
 * Every endpoint returns HTML. Requests are public because the chat page is
 * public, so each one is protected by a page nonce sent in the X-WP2BCHAT-Nonce
 * header (or a hidden wp2bnonce field for form posts).
 *
 * @package WP2BChat
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Nonce is verified by wp2bchat_guard() before request data is used.

/**
 * Read the request nonce from the header, POST body or query string.
 *
 * @return string
 */
function wp2bchat_request_nonce(): string {
	$nonce = '';

	if ( isset( $_SERVER['HTTP_X_WP2BCHAT_NONCE'] ) ) {
		$nonce = sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_X_WP2BCHAT_NONCE'] ) );
	}

	if ( '' === $nonce && isset( $_POST['wp2bnonce'] ) ) {
		$nonce = sanitize_text_field( wp_unslash( (string) $_POST['wp2bnonce'] ) );
	}

	if ( '' === $nonce && isset( $_GET['wp2bnonce'] ) ) {
		$nonce = sanitize_text_field( wp_unslash( (string) $_GET['wp2bnonce'] ) );
	}

	return $nonce;
}

/**
 * Validate the nonce and set fragment-appropriate headers.
 *
 * @return void
 */
function wp2bchat_guard(): void {
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Robots-Tag: noindex, nofollow' );

	if ( ! wp_verify_nonce( wp2bchat_request_nonce(), 'wp2bchat_request' ) ) {
		wp_die(
			'<p class="wp2bchat-error">' . esc_html__( 'This chat request expired. Reload the page and try again.', 'cw-knowledge-base-and-ai-assistant' ) . '</p>',
			'',
			array( 'response' => 403 )
		);
	}
}

/**
 * Print a fragment and end the request.
 *
 * @param string $html Fragment HTML.
 * @return void
 */
function wp2bchat_finish( string $html ): void {
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the fragment builders.
	exit;
}

/**
 * Decode the conversation history JSON sent from the client.
 *
 * @return array<int, array<string, mixed>>
 */
function wp2bchat_get_history(): array {
	$raw = isset( $_POST['history'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['history'] ) ) : '';

	if ( '' === $raw ) {
		return array();
	}

	$decoded = json_decode( $raw, true );

	if ( ! is_array( $decoded ) ) {
		return array();
	}

	$messages = array();

	foreach ( $decoded as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}

		$role = isset( $item['role'] ) ? sanitize_text_field( (string) $item['role'] ) : '';

		if ( '' === $role ) {
			continue;
		}

		$message = array( 'role' => $role );

		if ( isset( $item['content'] ) ) {
			$message['content'] = sanitize_textarea_field( (string) $item['content'] );
		}

		if ( isset( $item['tool_calls'] ) && is_array( $item['tool_calls'] ) ) {
			$message['tool_calls'] = $item['tool_calls'];
		}

		if ( isset( $item['tool_call_id'] ) ) {
			$message['tool_call_id'] = sanitize_text_field( (string) $item['tool_call_id'] );
		}

		$messages[] = $message;
	}

	return $messages;
}

/**
 * Read the selected knowledge source from the request.
 *
 * @return string wp2bchat|2ndbrain|both
 */
function wp2bchat_request_source(): string {
	$source = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['source'] ) ) : 'wp2bchat';

	if ( '2ndbrain' === $source && wp2bchat_2ndbrain_available() ) {
		return '2ndbrain';
	}

	if ( 'both' === $source && wp2bchat_2ndbrain_available() ) {
		return 'both';
	}

	return 'wp2bchat';
}

/**
 * Call the OpenRouter chat completions API.
 *
 * @param array<int, array<string, mixed>> $messages Messages array.
 * @param array<int, array<string, mixed>> $tools    Optional tool definitions.
 * @param string                           $source   Knowledge source.
 * @return array<string, mixed>|\WP_Error Assistant message on success, WP_Error on failure.
 */
function wp2bchat_call_openrouter( array $messages, array $tools = array(), string $source = 'wp2bchat' ) {
	if ( ! wp2bchat_is_configured() ) {
		return new WP_Error( 'not_configured', __( 'OpenRouter is not configured.', 'cw-knowledge-base-and-ai-assistant' ) );
	}

	$api_key = function_exists( 'wp2bor_get_api_key' ) ? wp2bor_get_api_key() : '';
	$model   = function_exists( 'wp2bor_get_model' ) ? wp2bor_get_model() : '';

	if ( '' === $api_key ) {
		return new WP_Error( 'no_key', __( 'No API key available.', 'cw-knowledge-base-and-ai-assistant' ) );
	}

	$system = wp2bchat_system_prompt( $source );

	if ( '' !== $system ) {
		array_unshift( $messages, array( 'role' => 'system', 'content' => $system ) );
	}

	$payload = array(
		'model'    => $model,
		'messages' => $messages,
	);

	if ( ! empty( $tools ) ) {
		$payload['tools']       = $tools;
		$payload['tool_choice'] = 'auto';
	}

	$body = wp_json_encode( $payload );

	$response = wp_remote_post(
		'https://openrouter.ai/api/v1/chat/completions', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- OpenRouter is an explicit plugin feature.
		array(
			'timeout' => 60,
			'headers' => array(
				'Authorization' => 'Bearer ' . $api_key,
				'Content-Type'  => 'application/json',
				'HTTP-Referer'  => home_url(),
				'X-Title'       => get_bloginfo( 'name' ),
			),
			'body'    => $body,
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$status = (int) wp_remote_retrieve_response_code( $response );

	if ( 200 !== $status ) {
		$error_body = wp_remote_retrieve_body( $response );
		$error_data = json_decode( $error_body, true );
		$error_msg  = isset( $error_data['error']['message'] ) ? (string) $error_data['error']['message'] : __( 'OpenRouter returned an error.', 'cw-knowledge-base-and-ai-assistant' );

		return new WP_Error( 'openrouter_error', $error_msg );
	}

	$json = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( ! is_array( $json ) || ! isset( $json['choices'][0]['message'] ) ) {
		return new WP_Error( 'parse_error', __( 'Could not parse the assistant response.', 'cw-knowledge-base-and-ai-assistant' ) );
	}

	$message = $json['choices'][0]['message'];

	if ( isset( $message['content'] ) && is_string( $message['content'] ) ) {
		// Strip control characters that can break JSON when echoed back.
		$message['content'] = preg_replace( '/[\x00-\x08\x0b\x0c\x0e-\x1f]/', '', $message['content'] );
	}

	return $message;
}

/**
 * Build a message bubble HTML fragment.
 *
 * @param string $role        user|assistant.
 * @param string $content     Message content.
 * @param string $footer_html Internal footer markup (the feedback bar).
 * @return string
 */
function wp2bchat_render_message( string $role, string $content, string $footer_html = '' ): string {
	$class = 'wp2bchat-message--' . sanitize_html_class( $role );
	$label = 'user' === $role ? __( 'You', 'cw-knowledge-base-and-ai-assistant' ) : __( 'Assistant', 'cw-knowledge-base-and-ai-assistant' );
	$safe  = wp_kses_post( $content );

	return sprintf(
		'<article class="wp2bchat-message %1$s" data-role="%2$s">' .
		'<header class="wp2bchat-message__label">%3$s</header>' .
		'<div class="wp2bchat-message__body">%4$s</div>%5$s' .
		'</article>',
		esc_attr( $class ),
		esc_attr( $role ),
		esc_html( $label ),
		$safe,
		$footer_html
	);
}

/**
 * Build the hidden history input as an out-of-band swap.
 *
 * @param array<int, array<string, mixed>> $messages Messages array.
 * @return string
 */
function wp2bchat_render_history_oob( array $messages ): string {
	$json  = esc_attr( wp_json_encode( $messages ) );
	$extra = '';

	// Keep the admin upload form in sync with the conversation too, so its
	// server-side fallback can rebuild the transcript without JavaScript.
	if ( function_exists( 'wp2bchat_can_manage_rag' ) && wp2bchat_can_manage_rag() ) {
		$extra = sprintf(
			'<input type="hidden" name="wp2bchat_history" id="wp2bchat-rag-history" value="%1$s" hx-swap-oob="true">',
			$json
		);
	}

	return sprintf(
		'<div id="wp2bchat-history-wrapper" class="wp2bchat-history-wrapper" hx-swap-oob="true">' .
		'<input type="hidden" name="history" id="wp2bchat-history" value="%1$s">' .
		'</div>%2$s',
		$json,
		$extra
	);
}

/**
 * Build a tool-call spinner fragment that runs a tool via HTMX.
 *
 * @param string                           $tool_id   Tool call ID.
 * @param string                           $tool_name Tool function name.
 * @param array<string, mixed>             $args      Decoded tool arguments.
 * @param array<int, array<string, mixed>> $history   Conversation history.
 * @return string
 */
function wp2bchat_render_tool_call( string $tool_id, string $tool_name, array $args, array $history ): string {
	$vals = array(
		'action'       => 'wp2bchat_tool',
		'tool_call_id' => $tool_id,
		'tool_name'    => $tool_name,
		'source'       => wp2bchat_request_source(),
		'wp2bnonce'     => wp2bchat_nonce(),
		'history'      => wp_json_encode( $history ),
	);

	$meta = esc_html__( 'Tool:', 'cw-knowledge-base-and-ai-assistant' ) . ' <code>' . esc_html( $tool_name ) . '</code>';

	if ( 'search_documents' === $tool_name ) {
		$query = isset( $args['query'] ) ? sanitize_text_field( (string) $args['query'] ) : '';
		$limit = isset( $args['limit'] ) ? (int) $args['limit'] : 5;
		$limit = max( 1, min( 10, $limit ) );

		$vals['query'] = $query;
		$vals['limit'] = $limit;
		$meta         .= ' · ' . esc_html__( 'Search:', 'cw-knowledge-base-and-ai-assistant' ) . ' <code>' . esc_html( '“' . $query . '”' ) . '</code>';
	} else {
		$filename = isset( $args['filename'] ) ? sanitize_text_field( (string) $args['filename'] ) : '';
		$section  = isset( $args['section'] ) ? sanitize_text_field( (string) $args['section'] ) : '';

		$vals['filename'] = $filename;

		if ( '' !== $section ) {
			$vals['section'] = $section;
		}

		$meta .= ' · ' . esc_html__( 'Document:', 'cw-knowledge-base-and-ai-assistant' ) . ' <code>' . esc_html( '“' . $filename . '”' ) . '</code>';

		if ( '' !== $section ) {
			$meta .= ' · ' . esc_html__( 'Section:', 'cw-knowledge-base-and-ai-assistant' ) . ' <code>' . esc_html( '“' . $section . '”' ) . '</code>';
		}
	}

	return sprintf(
		'<div class="wp2bchat-tool-call" ' .
		'hx-post="%1$s" ' .
		'hx-trigger="load" ' .
		'hx-target="this" ' .
		'hx-swap="outerHTML" ' .
		'hx-disabled-elt=".wp2bchat-send" ' .
		'hx-vals=\'%2$s\'>' .
		'<div class="wp2bchat-spinner wp2bchat-spinner--tool">' .
		'<span class="wp2bchat-spinner__dot"></span>' .
		'<span class="wp2bchat-spinner__dot"></span>' .
		'<span class="wp2bchat-spinner__dot"></span>' .
		'<span class="wp2bchat-spinner__label">' .
		'<span class="wp2bchat-spinner__title">%3$s</span>' .
		'<span class="wp2bchat-spinner__meta">%4$s</span>' .
		'</span>' .
		'</div>' .
		'</div>',
		esc_url( wp2bchat_ajax_url() ),
		esc_attr( wp_json_encode( $vals ) ),
		esc_html__( 'Thinking…', 'cw-knowledge-base-and-ai-assistant' ),
		$meta
	);
}

/**
 * Collect document references (filename + source) from tool calls in the history.
 *
 * @param array<int, array<string, mixed>> $history Conversation history.
 * @return array<int, array{filename:string,source:string}>
 */
function wp2bchat_collect_document_refs( array $history ): array {
	$refs = array();

	foreach ( $history as $message ) {
		if ( empty( $message['tool_calls'] ) || ! is_array( $message['tool_calls'] ) ) {
			continue;
		}

		foreach ( $message['tool_calls'] as $tool_call ) {
			if ( ! isset( $tool_call['function']['arguments'] ) ) {
				continue;
			}

			$name = isset( $tool_call['function']['name'] ) ? (string) $tool_call['function']['name'] : 'read_document';
			$args = json_decode( (string) $tool_call['function']['arguments'], true );

			if ( isset( $args['filename'] ) ) {
				$filename = sanitize_text_field( (string) $args['filename'] );

				if ( '' !== $filename ) {
					$source = 'read_2ndbrain_document' === $name ? '2ndbrain' : 'wp2bchat';
					$refs[ $filename ] = array( 'filename' => $filename, 'source' => $source );
				}
			}
		}
	}

	return array_values( $refs );
}

/**
 * Render a reference citation block for the assistant message.
 *
 * @param array<int, array{filename:string,source:string}> $refs Document references.
 * @return string
 */
function wp2bchat_render_citations( array $refs ): string {
	$links = array();

	foreach ( $refs as $ref ) {
		$url = '2ndbrain' === $ref['source']
			? wp2bchat_2ndbrain_url() . rawurlencode( $ref['filename'] )
			: wp2bchat_docs_url() . rawurlencode( $ref['filename'] );

		$links[] = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer"><code>' . esc_html( $ref['filename'] ) . '</code></a>';
	}

	return '<p class="wp2bchat-citation">' .
		esc_html__( 'Reference:', 'cw-knowledge-base-and-ai-assistant' ) . ' ' .
		implode( ', ', $links ) .
		'</p>';
}

/**
 * Finish an assistant response, rendering a tool call or the final answer.
 *
 * @param array<int, array<string, mixed>> $history           Conversation history.
 * @param array<string, mixed>             $assistant_message Assistant message.
 * @param string                           $prefix_html       HTML to render before the response.
 * @return void
 */
function wp2bchat_finish_assistant(
	array $history,
	array $assistant_message,
	string $prefix_html = '',
	string $source = 'wp2bchat',
	string $model = ''
): void {
	if ( ! empty( $assistant_message['tool_calls'] ) ) {
		$tool_call = $assistant_message['tool_calls'][0];
		$tool_id   = isset( $tool_call['id'] ) ? (string) $tool_call['id'] : '';
		$function  = isset( $tool_call['function'] ) ? $tool_call['function'] : array();
		$tool_name = isset( $function['name'] ) ? (string) $function['name'] : 'read_document';
		$args      = isset( $function['arguments'] ) ? json_decode( (string) $function['arguments'], true ) : array();
		$args      = is_array( $args ) ? $args : array();

		$history[] = array(
			'role'       => 'assistant',
			'content'    => null,
			'tool_calls' => $assistant_message['tool_calls'],
		);

		wp2bchat_finish(
			$prefix_html .
			wp2bchat_render_tool_call( $tool_id, $tool_name, $args, $history ) .
			wp2bchat_render_history_oob( $history )
		);
	}

	$content   = isset( $assistant_message['content'] ) ? (string) $assistant_message['content'] : '';
	$history[] = array( 'role' => 'assistant', 'content' => $content );

	$render_content = wp2bchat_markdown_to_html( $content );
	$refs           = wp2bchat_collect_document_refs( $history );

	if ( ! empty( $refs ) ) {
		$render_content .= wp2bchat_render_citations( $refs );
	}

	$feedback_html = function_exists( 'wp2bchat_render_feedback_bar' )
		? wp2bchat_render_feedback_bar( $history, $source, $model )
		: '';

	wp2bchat_finish(
		$prefix_html .
		wp2bchat_render_message( 'assistant', $render_content, $feedback_html ) .
		wp2bchat_render_history_oob( $history )
	);
}

/**
 * Build tools array based on the selected source.
 *
 * @param string $source wp2bchat|2ndbrain|both.
 * @return array<int, array<string, mixed>>
 */
function wp2bchat_tools_for_source( string $source ): array {
	$tools = array();

	if ( '2ndbrain' === $source && wp2bchat_2ndbrain_available() ) {
		$tools[] = wp2bchat_2ndbrain_tool_definition();
	} elseif ( 'both' === $source && wp2bchat_2ndbrain_available() ) {
		$tools[] = wp2bchat_search_tool_definition();
		$tools[] = wp2bchat_tool_definition();
		$tools[] = wp2bchat_2ndbrain_tool_definition();
	} else {
		$tools[] = wp2bchat_search_tool_definition();
		$tools[] = wp2bchat_tool_definition();
	}

	return $tools;
}

/**
 * Build the user message and then call OpenRouter for the assistant response.
 *
 * Expects POST fields: message, history (JSON string), wp2bnonce, source.
 *
 * @return void
 */
function wp2bchat_ajax_message(): void {
	wp2bchat_guard();

	$raw_message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['message'] ) ) : '';
	$message     = trim( $raw_message );

	if ( '' === $message ) {
		wp2bchat_finish(
			wp2bchat_render_message( 'assistant', __( 'Say something first.', 'cw-knowledge-base-and-ai-assistant' ) )
		);
	}

	$history = wp2bchat_get_history();
	$source  = wp2bchat_request_source();

	// `UPDATE:` is a correction, not a prompt. Store it for review and never
	// send it to OpenRouter.
	$update = function_exists( 'wp2bchat_parse_update' ) ? wp2bchat_parse_update( $message ) : null;

	if ( null !== $update ) {
		$correction = trim( (string) $update['correction'] );
		$saved      = false;

		if ( '' !== $correction && function_exists( 'wp2bchat_store_update' ) ) {
			$result = wp2bchat_store_update( $correction, $history, $source );
			$saved  = ! is_wp_error( $result );
		}

		if ( '' === $correction ) {
			$reply = __( 'Type the correction after UPDATE, for example: UPDATE: The main language is Rust.', 'cw-knowledge-base-and-ai-assistant' );
		} elseif ( $saved ) {
			$reply = __( 'Correction saved for review. An administrator will approve it before it enters the knowledge base.', 'cw-knowledge-base-and-ai-assistant' );
		} else {
			$reply = __( 'The correction could not be saved. Try again.', 'cw-knowledge-base-and-ai-assistant' );
		}

		$history[] = array( 'role' => 'user', 'content' => $message );
		$history[] = array( 'role' => 'assistant', 'content' => $reply );

		wp2bchat_finish(
			wp2bchat_render_message( 'user', $message ) .
			wp2bchat_render_message( 'assistant', $reply ) .
			wp2bchat_render_history_oob( $history )
		);
	}

	$history[] = array( 'role' => 'user', 'content' => $message );

	$tools             = wp2bchat_tools_for_source( $source );
	$assistant_message = wp2bchat_call_openrouter( $history, $tools, $source );

	if ( is_wp_error( $assistant_message ) ) {
		$history[] = array( 'role' => 'assistant', 'content' => $assistant_message->get_error_message() );

		wp2bchat_finish(
			wp2bchat_render_message( 'user', $message ) .
			wp2bchat_render_message( 'assistant', $assistant_message->get_error_message() ) .
			wp2bchat_render_history_oob( $history )
		);
	}

	wp2bchat_finish_assistant(
		$history,
		$assistant_message,
		wp2bchat_render_message( 'user', $message ),
		$source,
		function_exists( 'wp2bor_get_model' ) ? (string) wp2bor_get_model() : ''
	);
}

/**
 * Run the requested tool and continue the conversation.
 *
 * Expects POST fields: tool_call_id, tool_name, filename, section, query,
 * limit, history (JSON string), wp2bnonce and source. Document tools use
 * filename/section; search_documents uses query/limit.
 *
 * @return void
 */
function wp2bchat_ajax_tool(): void {
	wp2bchat_guard();

	$tool_call_id = isset( $_POST['tool_call_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['tool_call_id'] ) ) : '';
	$tool_name    = isset( $_POST['tool_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['tool_name'] ) ) : 'read_document';
	$filename     = isset( $_POST['filename'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['filename'] ) ) : '';
	$section      = isset( $_POST['section'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['section'] ) ) : '';
	$query        = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['query'] ) ) : '';
	$limit        = isset( $_POST['limit'] ) ? (int) $_POST['limit'] : 5;
	$limit        = max( 1, min( 10, $limit ) );
	$history      = wp2bchat_get_history();

	if ( '' === $tool_call_id ) {
		wp2bchat_finish(
			wp2bchat_render_message( 'assistant', __( 'The tool request was incomplete.', 'cw-knowledge-base-and-ai-assistant' ) )
		);
	}

	if ( 'search_documents' === $tool_name ) {
		if ( '' === $query ) {
			wp2bchat_finish(
				wp2bchat_render_message( 'assistant', __( 'The search request was incomplete.', 'cw-knowledge-base-and-ai-assistant' ) )
			);
		}

		$document = wp2bchat_search_documents( $query, $limit );
	} elseif ( 'read_2ndbrain_document' === $tool_name ) {
		if ( '' === $filename ) {
			wp2bchat_finish(
				wp2bchat_render_message( 'assistant', __( 'The document request was incomplete.', 'cw-knowledge-base-and-ai-assistant' ) )
			);
		}

		$document = wp2bchat_read_2ndbrain_document( $filename );
	} else {
		if ( '' === $filename ) {
			wp2bchat_finish(
				wp2bchat_render_message( 'assistant', __( 'The document request was incomplete.', 'cw-knowledge-base-and-ai-assistant' ) )
			);
		}

		$document = wp2bchat_read_document( $filename, $section );
	}

	if ( is_wp_error( $document ) ) {
		$error     = $document->get_error_message();
		$history[] = array( 'role' => 'tool', 'tool_call_id' => $tool_call_id, 'content' => $error );
		$history[] = array( 'role' => 'assistant', 'content' => $error );

		wp2bchat_finish(
			wp2bchat_render_message( 'assistant', $error ) .
			wp2bchat_render_history_oob( $history )
		);
	}

	$history[] = array( 'role' => 'tool', 'tool_call_id' => $tool_call_id, 'content' => $document );

	$source            = wp2bchat_request_source();
	$tools             = wp2bchat_tools_for_source( $source );
	$assistant_message = wp2bchat_call_openrouter( $history, $tools, $source );

	if ( is_wp_error( $assistant_message ) ) {
		$history[] = array( 'role' => 'assistant', 'content' => $assistant_message->get_error_message() );

		wp2bchat_finish(
			wp2bchat_render_message( 'assistant', $assistant_message->get_error_message() ) .
			wp2bchat_render_history_oob( $history )
		);
	}

	wp2bchat_finish_assistant(
		$history,
		$assistant_message,
		'',
		$source,
		function_exists( 'wp2bor_get_model' ) ? (string) wp2bor_get_model() : ''
	);
}

/**
 * Reset the conversation and return an empty state.
 *
 * @return void
 */
function wp2bchat_ajax_reset(): void {
	wp2bchat_guard();

	$html = '<div id="wp2bchat-messages" class="wp2bchat-messages" hx-swap-oob="true"></div>';
	$html .= wp2bchat_render_history_oob( array() );

	wp2bchat_finish( $html );
}

// Register ajax actions.
add_action( 'wp_ajax_wp2bchat_message', 'wp2bchat_ajax_message' );
add_action( 'wp_ajax_nopriv_wp2bchat_message', 'wp2bchat_ajax_message' );
add_action( 'wp_ajax_wp2bchat_tool', 'wp2bchat_ajax_tool' );
add_action( 'wp_ajax_nopriv_wp2bchat_tool', 'wp2bchat_ajax_tool' );
add_action( 'wp_ajax_wp2bchat_reset', 'wp2bchat_ajax_reset' );
add_action( 'wp_ajax_nopriv_wp2bchat_reset', 'wp2bchat_ajax_reset' );

// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
