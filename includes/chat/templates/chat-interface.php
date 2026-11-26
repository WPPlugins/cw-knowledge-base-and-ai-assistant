<?php
/**
 * Chat interface template.
 *
 * @var string $endpoint        Admin-ajax URL.
 * @var string $nonce           Page nonce.
 * @var bool   $configured      Whether OpenRouter is configured.
 * @var bool   $brain_available Whether the Second Brain wiki is available.
 * @var bool   $rag_tools       Whether the visitor may upload and index.
 *
 * @package WP2BChat
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the including render method.
?>
<div class="wp2bchat-wrap">

	<header class="wp2bchat-header">
		<div class="wp2bchat-header__left">
			<h2 class="wp2bchat-header__title"><?php echo esc_html( get_bloginfo( 'name' ) ); ?> <?php esc_html_e( 'Chat', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
			<fieldset class="wp2bchat-source" aria-label="<?php echo esc_attr__( 'Knowledge sources', 'cw-knowledge-base-and-ai-assistant' ); ?>">
				<label class="wp2bchat-source__option">
					<input type="checkbox" id="wp2bchat-source-rag" value="wp2bchat" checked>
					<span><?php esc_html_e( 'RAG', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
				</label>
				<?php if ( $brain_available ) : ?>
					<label class="wp2bchat-source__option">
						<input type="checkbox" id="wp2bchat-source-brain" value="2ndbrain">
						<span><?php esc_html_e( '2nd Brain', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					</label>
				<?php endif; ?>
				<p class="wp2bchat-source__note" id="wp2bchat-source-note" role="status" hidden>
					<?php esc_html_e( 'RAG is the default and minimum source, so it stays ticked when nothing is selected.', 'cw-knowledge-base-and-ai-assistant' ); ?>
				</p>
			</fieldset>
		</div>
		<form
			method="post"
			action="<?php echo esc_url( $endpoint ); ?>"
			class="wp2bchat-reset-form"
			hx-post="<?php echo esc_url( $endpoint ); ?>"
			hx-target="#wp2bchat-messages"
			hx-swap="outerHTML"
			hx-headers='{"X-WP2BCHAT-NONCE": "<?php echo esc_js( $nonce ); ?>"}'
		>
			<input type="hidden" name="action" value="wp2bchat_reset">
			<input type="hidden" name="wp2bnonce" value="<?php echo esc_attr( $nonce ); ?>">
			<button type="submit" class="wp2bchat-reset wp2bchat-reset--top">
				<?php esc_html_e( 'New chat', 'cw-knowledge-base-and-ai-assistant' ); ?>
			</button>
		</form>
		<?php if ( ! $configured ) : ?>
			<p class="wp2bchat-header__notice wp2bchat-header__notice--warning">
				<?php esc_html_e( 'OpenRouter is not configured. Go to OpenRouter in the admin and save an API key.', 'cw-knowledge-base-and-ai-assistant' ); ?>
			</p>
		<?php endif; ?>
	</header>

	<div class="wp2bchat-main">
		<div id="wp2bchat-messages" class="wp2bchat-messages"></div>

		<div id="wp2bchat-spinner" class="wp2bchat-spinner">
			<span class="wp2bchat-spinner__dot"></span>
			<span class="wp2bchat-spinner__dot"></span>
			<span class="wp2bchat-spinner__dot"></span>
			<span class="wp2bchat-spinner__label"><?php esc_html_e( 'Thinking…', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
		</div>
	</div>

	<div class="wp2bchat-footer">
		<form
			method="post"
			action="<?php echo esc_url( $endpoint ); ?>"
			class="wp2bchat-form"
			hx-post="<?php echo esc_url( $endpoint ); ?>"
			hx-target="#wp2bchat-messages"
			hx-swap="beforeend"
			hx-indicator="#wp2bchat-spinner"
			hx-headers='{"X-WP2BCHAT-NONCE": "<?php echo esc_js( $nonce ); ?>"}'
		>
			<input type="hidden" name="action" value="wp2bchat_message">
			<input type="hidden" name="wp2bnonce" value="<?php echo esc_attr( $nonce ); ?>">
			<input type="hidden" name="source" id="wp2bchat-source-field" value="wp2bchat">

			<div id="wp2bchat-history-wrapper" class="wp2bchat-history-wrapper">
				<input type="hidden" name="history" id="wp2bchat-history" value="[]">
			</div>

			<textarea
				id="wp2bchat-input"
				name="message"
				class="wp2bchat-input"
				rows="1"
				placeholder="<?php echo esc_attr__( 'Ask anything…', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				required
			></textarea>
			<button type="submit" class="wp2bchat-send" aria-label="<?php esc_attr_e( 'Send message', 'cw-knowledge-base-and-ai-assistant' ); ?>"></button>
		</form>

		<div class="wp2bchat-voice-bar">
			<button
				type="button"
				id="wp2bchat-voice"
				class="wp2bchat-voice"
				aria-pressed="false"
				aria-controls="wp2bchat-input"
				title="<?php echo esc_attr__( 'Press Space to listen, Space again to stop and send', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-lang="<?php echo esc_attr( str_replace( '_', '-', get_locale() ) ); ?>"
				data-idle="<?php echo esc_attr__( 'Speak your question', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-listening="<?php echo esc_attr__( 'Listening…', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-starting="<?php echo esc_attr__( 'Starting the microphone…', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-denied="<?php echo esc_attr__( 'Microphone access was blocked.', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-capture="<?php echo esc_attr__( 'No microphone was found.', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-network="<?php echo esc_attr__( 'The speech service could not be reached.', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-language="<?php echo esc_attr__( 'The speech language is not supported.', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-nospeech="<?php echo esc_attr__( 'I did not catch that.', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-nostart="<?php echo esc_attr__( 'The microphone did not start. Check the browser permission.', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-none="<?php echo esc_attr__( 'I did not hear anything.', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-error="<?php echo esc_attr__( 'Speech input failed.', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-unsupported="<?php echo esc_attr__( 'This browser cannot listen.', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-insecure="<?php echo esc_attr__( 'Speech input needs HTTPS.', 'cw-knowledge-base-and-ai-assistant' ); ?>"
			>
				<span class="wp2bchat-voice__dot" aria-hidden="true"></span>
				<span class="wp2bchat-voice__label"><?php esc_html_e( 'Speak your question', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
			</button>
			<p id="wp2bchat-voice-status" class="wp2bchat-voice__status" role="status" aria-live="polite" hidden></p>
		</div>

		<div class="wp2bchat-actions">
			<?php if ( $rag_tools ) : ?>
				<?php $rag_notice = wp2bchat_rag_take_notice(); ?>

				<?php if ( $rag_notice && '' !== $rag_notice['message'] ) : ?>
					<p class="wp2bchat-rag-notice wp2bchat-rag-notice--<?php echo esc_attr( $rag_notice['type'] ); ?>" role="status">
						<?php echo esc_html( $rag_notice['message'] ); ?>
					</p>
				<?php endif; ?>

				<div class="wp2bchat-actions__tools">
					<form
						id="wp2bchat-rag-upload"
						class="wp2bchat-rag-form"
						method="post"
						action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
					>
						<input type="hidden" name="action" value="wp2bchat_rag_upload">
						<?php wp_nonce_field( 'wp2bchat_rag' ); ?>
						<input type="hidden" name="wp2bchat_markdown" id="wp2bchat-transcript-md" value="">
						<input type="hidden" name="wp2bchat_filename" id="wp2bchat-transcript-name" value="">
						<input type="hidden" name="wp2bchat_history" id="wp2bchat-rag-history" value="[]">
						<button type="submit" class="wp2bchat-tool wp2bchat-tool--primary">
							<?php esc_html_e( 'Upload & Index', 'cw-knowledge-base-and-ai-assistant' ); ?>
						</button>
					</form>
				</div>
			<?php endif; ?>

			<button
				type="button"
				id="wp2bchat-download"
				class="wp2bchat-download"
				data-label="<?php echo esc_attr__( 'Download transcript', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-saved="<?php echo esc_attr__( 'Downloaded', 'cw-knowledge-base-and-ai-assistant' ); ?>"
			><?php esc_html_e( 'Download transcript', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
		</div>
	</div>

	<button id="wp2bchat-stylebtn" class="wp2bchat-style-button" type="button" aria-expanded="false"
		aria-controls="wp2bchat-stylepanel"
		aria-label="<?php echo esc_attr__( 'Chat appearance', 'cw-knowledge-base-and-ai-assistant' ); ?>"
		title="<?php echo esc_attr__( 'Chat appearance', 'cw-knowledge-base-and-ai-assistant' ); ?>"
		data-title-prefix="<?php echo esc_attr__( 'Chat appearance', 'cw-knowledge-base-and-ai-assistant' ); ?>">Aa</button>

<aside id="wp2bchat-stylepanel" class="wp2bchat-style-panel" hidden aria-label="Chat appearance">
	<div class="wp2bchat-sp-head">
		<h2><?php esc_html_e( 'Chat appearance', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
		<select id="wp2bchat-sp-mode" aria-label="<?php echo esc_attr__( 'Colour mode', 'cw-knowledge-base-and-ai-assistant' ); ?>">
			<option value="auto"><?php esc_html_e( 'System', 'cw-knowledge-base-and-ai-assistant' ); ?></option>
			<option value="light"><?php esc_html_e( 'Light', 'cw-knowledge-base-and-ai-assistant' ); ?></option>
			<option value="dark"><?php esc_html_e( 'Dark', 'cw-knowledge-base-and-ai-assistant' ); ?></option>
		</select>
		<button id="wp2bchat-sp-close" class="wp2bchat-sp-close" type="button" aria-label="<?php echo esc_attr__( 'Close chat appearance', 'cw-knowledge-base-and-ai-assistant' ); ?>">&#10005;</button>
	</div>
	<div class="wp2bchat-sp-body" id="wp2bchat-sp-body"></div>
	<div class="wp2bchat-sp-foot">
		<button id="wp2bchat-sp-reset" type="button"><?php esc_html_e( 'Reset', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
		<span class="wp2bchat-sp-spacer"></span>
		<button id="wp2bchat-sp-copy" type="button"
				data-copied="<?php echo esc_attr__( 'Copied', 'cw-knowledge-base-and-ai-assistant' ); ?>"
				data-copy-failed="<?php echo esc_attr__( 'Copy failed', 'cw-knowledge-base-and-ai-assistant' ); ?>"><?php esc_html_e( 'Copy CSS', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
	</div>
</aside>

</div>
