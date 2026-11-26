<?php
/**
 * OpenRouter admin page template.
 *
 * Laid out like 01-WP2B-DB: a status panel, the credential form, explicit
 * database action buttons and a danger zone. The stored API key is never
 * rendered; only a masked hint is shown.
 *
 * @package WP2BOR
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the including render method.

$notice      = wp2bor_get_notice();
$post_url    = admin_url( 'admin-post.php' );
$schema      = WP2BOR_Schema::status();
$table_ready = $schema['exists'];
$backend     = WP2BOR_Crypto::backend();
$key_exists  = WP2BOR_Secrets::exists( WP2BOR_Secrets::API_KEY );
$key_mask    = WP2BOR_Secrets::mask( WP2BOR_Secrets::API_KEY );
$model       = WP2BOR_Secrets::get( WP2BOR_Secrets::MODEL );
$key_updated = WP2BOR_Secrets::updated_at( WP2BOR_Secrets::API_KEY );
$row_count   = WP2BOR_Secrets::count();
$last_test   = get_option( 'wp2bor_last_test' );
$integration = "// Any other plugin, theme or shortcode:\n"
	. "\$api_key = wp2bor_get_api_key();\n"
	. "\$model   = wp2bor_get_model();\n"
	. "\$config  = wp2bor_get_settings(); // api_key, model, configured, updated_at\n\n"
	. "if ( wp2bor_is_configured() ) {\n"
	. "    // Call OpenRouter with \$api_key and \$model.\n"
	. "}";
?>
<div class="wrap wp2bor-wrap">
	<h1 class="title"><?php esc_html_e( 'OpenRouter — Secure Key Store', 'cw-knowledge-base-and-ai-assistant' ); ?></h1>

	<p class="wp2bor-lede">
		<?php esc_html_e( 'Save your OpenRouter API key and preferred model once. The key is encrypted with an authenticated cipher before it is written to a custom database table — never to wp_options, post meta or a file — and other plugins read it back with wp2bor_get_api_key() and wp2bor_get_model().', 'cw-knowledge-base-and-ai-assistant' ); ?>
	</p>

	<?php if ( $notice ) : ?>
		<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
			<p><?php echo esc_html( $notice['message'] ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( ! $table_ready ) : ?>
		<div class="notice notice-error">
			<p><?php esc_html_e( 'The credential table does not exist yet. Use “Create / upgrade table” below, or simply save the form and it will be created.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( 'none' === $backend ) : ?>
		<div class="notice notice-error">
			<p><?php esc_html_e( 'No supported encryption backend is available on this server. Enable the PHP sodium or OpenSSL extension before saving a key.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
		</div>
	<?php endif; ?>

	<div class="wp2bor-grid">
		<div class="wp2bor-card">
			<h2><?php esc_html_e( 'Current status', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>

			<div class="wp2bor-summary">
				<div class="wp2bor-summary-item">
					<span class="wp2bor-summary-label"><?php esc_html_e( 'Credential table', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<span class="wp2bor-badge <?php echo $table_ready ? 'wp2bor-badge-ok' : 'wp2bor-badge-bad'; ?>">
						<?php echo $table_ready ? esc_html__( 'Ready', 'cw-knowledge-base-and-ai-assistant' ) : esc_html__( 'Missing', 'cw-knowledge-base-and-ai-assistant' ); ?>
					</span>
				</div>
				<div class="wp2bor-summary-item">
					<span class="wp2bor-summary-label"><?php esc_html_e( 'API key', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<span class="wp2bor-badge <?php echo $key_exists ? 'wp2bor-badge-ok' : 'wp2bor-badge-warn'; ?>">
						<?php echo $key_exists ? esc_html__( 'Saved', 'cw-knowledge-base-and-ai-assistant' ) : esc_html__( 'Not set', 'cw-knowledge-base-and-ai-assistant' ); ?>
					</span>
				</div>
				<div class="wp2bor-summary-item">
					<span class="wp2bor-summary-label"><?php esc_html_e( 'Stored key', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<span class="wp2bor-summary-value"><?php echo esc_html( $key_exists ? $key_mask : '—' ); ?></span>
				</div>
				<div class="wp2bor-summary-item">
					<span class="wp2bor-summary-label"><?php esc_html_e( 'Encryption', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<span class="wp2bor-badge <?php echo 'none' === $backend ? 'wp2bor-badge-bad' : 'wp2bor-badge-ok'; ?>">
						<?php echo esc_html( 'sodium' === $backend ? 'libsodium secretbox' : ( 'openssl' === $backend ? 'AES-256-GCM' : __( 'Unavailable', 'cw-knowledge-base-and-ai-assistant' ) ) ); ?>
					</span>
				</div>
				<div class="wp2bor-summary-item">
					<span class="wp2bor-summary-label"><?php esc_html_e( 'Active model', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<span class="wp2bor-summary-value"><?php echo esc_html( '' !== $model ? $model : wp2bor_default_model() . ' ' . __( '(default)', 'cw-knowledge-base-and-ai-assistant' ) ); ?></span>
				</div>
				<div class="wp2bor-summary-item">
					<span class="wp2bor-summary-label"><?php esc_html_e( 'Schema version', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<span class="wp2bor-summary-value"><?php echo esc_html( '' !== $schema['version'] ? $schema['version'] : '—' ); ?></span>
				</div>
				<div class="wp2bor-summary-item">
					<span class="wp2bor-summary-label"><?php esc_html_e( 'Stored rows', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<span class="wp2bor-summary-value"><?php echo esc_html( (string) $row_count ); ?></span>
				</div>
				<div class="wp2bor-summary-item">
					<span class="wp2bor-summary-label"><?php esc_html_e( 'Key updated', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<span class="wp2bor-summary-value">
						<?php
						echo esc_html(
							$key_updated
								? mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $key_updated ) . ' UTC'
								: '—'
						);
						?>
					</span>
				</div>
			</div>

			<?php if ( is_array( $last_test ) && ! empty( $last_test['at'] ) ) : ?>
				<p class="wp2bor-last-test <?php echo ! empty( $last_test['ok'] ) ? 'is-ok' : 'is-bad'; ?>">
					<strong><?php esc_html_e( 'Last connection test:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php echo esc_html( (string) $last_test['message'] ); ?>
					<span class="description">
						<?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (string) $last_test['at'] ) . ' UTC' ); ?>
					</span>
				</p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="wp2bor-test-form">
				<?php wp_nonce_field( 'wp2bor_action_nonce' ); ?>
				<input type="hidden" name="action" value="wp2bor_action">
				<input type="hidden" name="wp2bor_action" value="test">
				<button type="submit" class="button" <?php disabled( ! $key_exists ); ?>>
					<?php esc_html_e( 'Test connection', 'cw-knowledge-base-and-ai-assistant' ); ?>
				</button>
				<span class="description">
					<?php esc_html_e( 'Calls the OpenRouter key endpoint with the stored key. The key itself is never sent to this page.', 'cw-knowledge-base-and-ai-assistant' ); ?>
				</span>
			</form>
		</div>

		<div class="wp2bor-card">
			<h2><?php esc_html_e( 'Credentials', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>

			<form method="post" action="<?php echo esc_url( $post_url ); ?>">
				<?php wp_nonce_field( 'wp2bor_action_nonce' ); ?>
				<input type="hidden" name="action" value="wp2bor_action">
				<input type="hidden" name="wp2bor_action" value="save">

				<p>
					<label class="wp2bor-label" for="wp2bor-api-key"><?php esc_html_e( 'OpenRouter API key', 'cw-knowledge-base-and-ai-assistant' ); ?></label>
					<span class="wp2bor-input-row">
						<input
							type="password"
							id="wp2bor-api-key"
							name="wp2bor_api_key"
							class="regular-text code wp2bor-secret-input"
							value=""
							autocomplete="new-password"
							spellcheck="false"
							placeholder="<?php echo esc_attr( $key_mask ? $key_mask : 'sk-or-v1-…' ); ?>"
						>
						<button type="button" class="button wp2bor-toggle-secret" data-target="wp2bor-api-key" aria-label="<?php esc_attr_e( 'Show or hide the typed key', 'cw-knowledge-base-and-ai-assistant' ); ?>">
							<?php esc_html_e( 'Show', 'cw-knowledge-base-and-ai-assistant' ); ?>
						</button>
					</span>
					<span class="description">
						<?php if ( $key_exists ) : ?>
							<?php
							printf(
								/* translators: %s: masked key hint */
								esc_html__( 'A key is stored: %s. Leave the field blank to keep it.', 'cw-knowledge-base-and-ai-assistant' ),
								'<code>' . esc_html( $key_mask ) . '</code>'
							);
							?>
						<?php else : ?>
							<?php esc_html_e( 'No key is stored yet. Paste the full key; it is encrypted immediately and never displayed again.', 'cw-knowledge-base-and-ai-assistant' ); ?>
						<?php endif; ?>
					</span>
				</p>

				<?php if ( $key_exists ) : ?>
					<p class="wp2bor-inline-check">
						<label>
							<input type="checkbox" name="wp2bor_clear_api_key" value="1">
							<?php esc_html_e( 'Remove the saved API key', 'cw-knowledge-base-and-ai-assistant' ); ?>
						</label>
					</p>
				<?php endif; ?>

				<p>
					<label class="wp2bor-label" for="wp2bor-model"><?php esc_html_e( 'Model', 'cw-knowledge-base-and-ai-assistant' ); ?></label>
					<input
						type="text"
						id="wp2bor-model"
						name="wp2bor_model"
						class="regular-text code"
						value="<?php echo esc_attr( $model ); ?>"
						placeholder="<?php echo esc_attr( wp2bor_default_model() ); ?>"
						spellcheck="false"
					>
					<span class="description">
						<?php
						printf(
							/* translators: %s: default model id */
							esc_html__( 'OpenRouter model id, for example %s. Blank uses the default.', 'cw-knowledge-base-and-ai-assistant' ),
							'<code>' . esc_html( wp2bor_default_model() ) . '</code>'
						);
						?>
					</span>
				</p>

				<p>
					<button type="submit" class="button button-primary button-hero" <?php disabled( 'none', $backend ); ?>>
						<?php esc_html_e( 'Save credentials', 'cw-knowledge-base-and-ai-assistant' ); ?>
					</button>
				</p>
			</form>
		</div>
	</div>

	<div class="wp2bor-card">
		<h2><?php esc_html_e( 'Database actions', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Mirrors 01 WP2B DB: schema changes only happen from buttons on this page. Activation never creates or alters a table.', 'cw-knowledge-base-and-ai-assistant' ); ?>
		</p>

		<div class="wp2bor-action-grid">
			<form method="post" action="<?php echo esc_url( $post_url ); ?>">
				<?php wp_nonce_field( 'wp2bor_action_nonce' ); ?>
				<input type="hidden" name="action" value="wp2bor_action">
				<input type="hidden" name="wp2bor_action" value="install_table">
				<button type="submit" class="button button-primary button-hero">
					<?php esc_html_e( 'Create / upgrade table', 'cw-knowledge-base-and-ai-assistant' ); ?>
				</button>
				<p class="description"><?php esc_html_e( 'Runs the schema installer and records the current version. Existing credentials are kept.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
			</form>

			<form method="post" action="<?php echo esc_url( $post_url ); ?>">
				<?php wp_nonce_field( 'wp2bor_action_nonce' ); ?>
				<input type="hidden" name="action" value="wp2bor_action">
				<input type="hidden" name="wp2bor_action" value="repair_table">
				<button type="submit" class="button button-hero" <?php disabled( ! $table_ready ); ?>>
					<?php esc_html_e( 'Repair table', 'cw-knowledge-base-and-ai-assistant' ); ?>
				</button>
				<p class="description"><?php esc_html_e( 'Re-runs the schema on an existing table. Rows are kept.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
			</form>

			<form method="post" action="<?php echo esc_url( $post_url ); ?>">
				<?php wp_nonce_field( 'wp2bor_action_nonce' ); ?>
				<input type="hidden" name="action" value="wp2bor_action">
				<input type="hidden" name="wp2bor_action" value="drop_table">
				<button
					type="submit"
					class="button wp2bor-danger button-hero"
					data-confirm="<?php esc_attr_e( 'Drop the credential table and every stored value? This cannot be undone.', 'cw-knowledge-base-and-ai-assistant' ); ?>"
					<?php disabled( ! $table_ready ); ?>
				>
					<?php esc_html_e( 'Drop credential table', 'cw-knowledge-base-and-ai-assistant' ); ?>
				</button>
				<p class="description"><?php esc_html_e( 'Deletes the table and every stored credential. Requires confirmation.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
			</form>
		</div>
	</div>

	<div class="wp2bor-card">
		<h2><?php esc_html_e( 'Use in another plugin', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'These functions are always available once this plugin is active. They decrypt on demand and return an empty string if no key is stored.', 'cw-knowledge-base-and-ai-assistant' ); ?>
		</p>
		<pre class="wp2bor-code"><code><?php echo esc_html( $integration ); ?></code></pre>
		<p class="description">
			<?php esc_html_e( 'Filters are available too: wp2bor_api_key, wp2bor_model, wp2bor_settings and wp2bor_default_model. The underlying class API is WP2BOR_Secrets::get() and WP2BOR_Secrets::save().', 'cw-knowledge-base-and-ai-assistant' ); ?>
		</p>
	</div>

	<div class="wp2bor-card wp2bor-card-danger">
		<h2 class="wp2bor-danger-title"><?php esc_html_e( 'Danger zone', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Deactivating or deleting the plugin never removes saved credentials. This removes the key and model rows but keeps the table.', 'cw-knowledge-base-and-ai-assistant' ); ?>
		</p>

		<div class="wp2bor-danger-actions">
			<form method="post" action="<?php echo esc_url( $post_url ); ?>">
				<?php wp_nonce_field( 'wp2bor_action_nonce' ); ?>
				<input type="hidden" name="action" value="wp2bor_action">
				<input type="hidden" name="wp2bor_action" value="clear">
				<button
					type="submit"
					class="button wp2bor-danger"
					data-confirm="<?php esc_attr_e( 'Remove the saved API key and model? This cannot be undone.', 'cw-knowledge-base-and-ai-assistant' ); ?>"
					<?php disabled( ! $key_exists && '' === $model ); ?>
				>
					<?php esc_html_e( 'Remove saved credentials', 'cw-knowledge-base-and-ai-assistant' ); ?>
				</button>
			</form>
		</div>
	</div>

	<p class="wp2bor-footnote">
		<?php
		printf(
			/* translators: 1: plugin version, 2: table name */
			esc_html__( 'Plugin %1$s · table %2$s · ciphertext only, no plaintext at rest. If the WordPress auth salts are rotated, stored credentials must be re-entered unless WP2BOR_KEY is defined in wp-config.php.', 'cw-knowledge-base-and-ai-assistant' ),
			esc_html( WP2BOR_VERSION ),
			'<code>' . esc_html( $schema['table'] ) . '</code>'
		);
		?>
	</p>
</div>
