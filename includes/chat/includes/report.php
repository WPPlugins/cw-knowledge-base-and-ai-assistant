<?php
/**
 * Knowledge base report screen for the Chat module.
 *
 * A read-only summary of the RAG catalog, the feedback queue and the
 * corrections that have actually been applied. It does not change any data.
 *
 * @package WP2BChat
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table is queried directly by design.

/**
 * Whether the feedback table exists yet.
 *
 * @return bool
 */
function wp2bchat_report_feedback_table_exists(): bool {
	global $wpdb;

	if ( ! function_exists( 'wp2bchat_feedback_table' ) ) {
		return false;
	}

	$table = wp2bchat_feedback_table();
	$found = $wpdb->get_var(
		$wpdb->prepare( 'SHOW TABLES LIKE %s', $table )
	);

	return $found === $table;
}

/**
 * Short type key for one catalog file.
 *
 * @param string $name File name.
 * @return string
 */
function wp2bchat_report_file_type( string $name ): string {
	$name = strtolower( $name );

	if ( 0 === strpos( $name, 'topic-' ) ) {
		return 'topic';
	}

	if ( 0 === strpos( $name, 'cat-' ) ) {
		return 'category';
	}

	if ( 0 === strpos( $name, 'tag-' ) ) {
		return 'tag';
	}

	if ( 0 === strpos( $name, 'chat-' ) ) {
		return 'transcript';
	}

	if ( 0 === strpos( $name, 'correction-' ) ) {
		return 'correction';
	}

	return 'additional';
}

/**
 * Human label for a file type key.
 *
 * @param string $type Type key.
 * @return string
 */
function wp2bchat_report_type_label( string $type ): string {
	$labels = array(
		'topic'      => __( 'Topic', 'cw-knowledge-base-and-ai-assistant' ),
		'category'   => __( 'Category', 'cw-knowledge-base-and-ai-assistant' ),
		'tag'        => __( 'Tag', 'cw-knowledge-base-and-ai-assistant' ),
		'transcript' => __( 'Transcript', 'cw-knowledge-base-and-ai-assistant' ),
		'correction' => __( 'Correction', 'cw-knowledge-base-and-ai-assistant' ),
		'additional' => __( 'Additional', 'cw-knowledge-base-and-ai-assistant' ),
	);

	return $labels[ $type ] ?? __( 'Document', 'cw-knowledge-base-and-ai-assistant' );
}

/**
 * Read and classify the Markdown files in the catalog.
 *
 * @param string $dir Trailing-slashed docs directory.
 * @return array{rows:array<int, array<string, mixed>>,counts:array<string, int>,bytes:int}
 */
function wp2bchat_report_documents( string $dir ): array {
	$counts = array(
		'topic'      => 0,
		'category'   => 0,
		'tag'        => 0,
		'transcript' => 0,
		'correction' => 0,
		'additional' => 0,
	);
	$rows  = array();
	$bytes = 0;

	if ( '' === $dir || ! is_dir( $dir ) ) {
		return array( 'rows' => $rows, 'counts' => $counts, 'bytes' => 0 );
	}

	$paths = glob( $dir . '*.md' );
	$paths = is_array( $paths ) ? $paths : array();

	foreach ( $paths as $path ) {
		$name = basename( $path );

		if ( 'index.md' === strtolower( $name ) ) {
			continue;
		}

		$type = wp2bchat_report_file_type( $name );
		$size = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$time = (int) @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		$counts[ $type ]++;
		$bytes += $size;

		$rows[] = array(
			'name'     => $name,
			'type'     => $type,
			'bytes'    => $size,
			'modified' => $time,
		);
	}

	usort(
		$rows,
		static function ( array $a, array $b ): int {
			if ( (int) $a['modified'] !== (int) $b['modified'] ) {
				return (int) $b['modified'] <=> (int) $a['modified'];
			}

			return strcasecmp( (string) $a['name'], (string) $b['name'] );
		}
	);

	return array(
		'rows'   => array_slice( $rows, 0, 20 ),
		'counts' => $counts,
		'bytes'  => $bytes,
	);
}

/**
 * Read the RAG state from options and the index files.
 *
 * @param string $dir Trailing-slashed docs directory.
 * @return array<string, mixed>
 */
function wp2bchat_report_rag_state( string $dir ): array {
	$index_path  = '' !== $dir ? $dir . 'index.md' : '';
	$search_path = '' !== $dir ? $dir . '.wp2brag-search.json' : '';

	$index_mtime  = '' !== $index_path && file_exists( $index_path )
		? (int) @filemtime( $index_path ) // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		: 0;
	$search_mtime = '' !== $search_path && file_exists( $search_path )
		? (int) @filemtime( $search_path ) // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		: 0;

	$search_docs     = 0;
	$search_sections = 0;

	if ( '' !== $search_path && file_exists( $search_path ) ) {
		$raw  = (string) @file_get_contents( $search_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$data = json_decode( $raw, true );

		if ( is_array( $data ) ) {
			$search_docs     = isset( $data['document_count'] ) ? (int) $data['document_count'] : 0;
			$search_sections = isset( $data['section_count'] ) ? (int) $data['section_count'] : 0;
		}
	}

	$stats = function_exists( 'wp2brag_get_stats' )
		? wp2brag_get_stats()
		: get_option( 'wp2brag_stats', array() );
	$stats = is_array( $stats ) ? $stats : array();

	return array(
		'dir'             => $dir,
		'writable'        => '' !== $dir && is_dir( $dir ) && wp_is_writable( $dir ),
		'index_mtime'     => $index_mtime,
		'search_mtime'    => $search_mtime,
		'search_docs'     => $search_docs,
		'search_sections' => $search_sections,
		'stale'           => $index_mtime > 0
			&& ( 0 === $search_mtime || $search_mtime < $index_mtime ),
		'last_generated'  => function_exists( 'wp2brag_last_generated' )
			? (string) wp2brag_last_generated()
			: (string) get_option( 'wp2brag_last_generated', '' ),
		'last_indexed'    => (string) get_option( 'wp2brag_last_indexed', '' ),
		'rag_active'      => class_exists( 'WP2BRAG_Generator' ),
		'stats'           => $stats,
	);
}

/**
 * Recent feedback activity.
 *
 * @param int $limit Maximum rows.
 * @return array<int, object>
 */
function wp2bchat_report_recent_feedback( int $limit = 15 ): array {
	global $wpdb;

	if ( ! wp2bchat_report_feedback_table_exists() ) {
		return array();
	}

	$table = wp2bchat_feedback_table();
	$limit = max( 1, min( 50, $limit ) );

	$rows = $wpdb->get_results(
		$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit )
	);

	return is_array( $rows ) ? $rows : array();
}

/**
 * Applied corrections, newest first.
 *
 * @param int $limit Maximum rows.
 * @return array<int, object>
 */
function wp2bchat_report_applied_corrections( int $limit = 20 ): array {
	global $wpdb;

	if ( ! wp2bchat_report_feedback_table_exists() ) {
		return array();
	}

	$table = wp2bchat_feedback_table();
	$limit = max( 1, min( 50, $limit ) );

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE kind = 'update' AND status = 'applied' " .
			'ORDER BY applied_at DESC, id DESC LIMIT %d',
			$limit
		)
	);

	return is_array( $rows ) ? $rows : array();
}

/**
 * Shorten text for a report table.
 *
 * @param string $text  Raw text.
 * @param int    $limit Character limit.
 * @return string
 */
function wp2bchat_report_short( string $text, int $limit = 180 ): string {
	$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

	if ( mb_strlen( $text ) <= $limit ) {
		return $text;
	}

	return rtrim( mb_substr( $text, 0, $limit ), ' ,.;:-' ) . '…';
}

/**
 * Render the Knowledge Base Report screen.
 *
 * @return void
 */
function wp2bchat_render_report_page(): void {
	global $wpdb;

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to view this report.', 'cw-knowledge-base-and-ai-assistant' ), 403 );
	}

	$dir       = wp2bchat_docs_dir();
	$url       = wp2bchat_docs_url();
	$documents = wp2bchat_report_documents( $dir );
	$rag       = wp2bchat_report_rag_state( $dir );
	$counts    = $documents['counts'];
	$feedback  = wp2bchat_report_feedback_table_exists() ? wp2bchat_feedback_counts() : array(
		'total'           => 0,
		'ratings'         => 0,
		'helpful'         => 0,
		'pending_updates' => 0,
		'applied_updates' => 0,
	);
	$applied   = wp2bchat_report_applied_corrections();
	$recent    = wp2bchat_report_recent_feedback();

	$helpful_pct = (int) $feedback['ratings'] > 0
		? (int) round( ( (int) $feedback['helpful'] / (int) $feedback['ratings'] ) * 100 )
		: 0;

	$doc_total    = array_sum( $counts );
	$feedback_url = add_query_arg(
		array( 'page' => 'wp2b-chat', 'tab' => 'feedback' ),
		admin_url( 'admin.php' )
	);
	$rag_url      = add_query_arg(
		array( 'page' => 'wp2b-rag' ),
		admin_url( 'admin.php' )
	);
	?>
	<div class="wrap wp2bchat-report-admin">
		<h1><?php esc_html_e( 'Knowledge Base Report', 'cw-knowledge-base-and-ai-assistant' ); ?></h1>

		<?php wp2bchat_render_admin_tabs( 'report' ); ?>

		<p class="wp2bchat-report-intro">
			<?php esc_html_e( 'A read-only summary of the RAG catalog, feedback ratings and applied corrections. Nothing on this page changes the knowledge base.', 'cw-knowledge-base-and-ai-assistant' ); ?>
		</p>

		<div class="wp2bchat-report-actions">
			<a class="button button-primary" href="<?php echo esc_url( $feedback_url ); ?>">
				<?php esc_html_e( 'Review feedback', 'cw-knowledge-base-and-ai-assistant' ); ?>
			</a>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<a class="button" href="<?php echo esc_url( $rag_url ); ?>">
					<?php esc_html_e( 'Open RAG', 'cw-knowledge-base-and-ai-assistant' ); ?>
				</a>
			<?php endif; ?>
		</div>

		<div class="wp2bchat-report-stats">
			<div><strong><?php echo esc_html( (string) $doc_total ); ?></strong> <?php esc_html_e( 'documents', 'cw-knowledge-base-and-ai-assistant' ); ?></div>
			<div><strong><?php echo esc_html( (string) $counts['topic'] ); ?></strong> <?php esc_html_e( 'topics', 'cw-knowledge-base-and-ai-assistant' ); ?></div>
			<div><strong><?php echo esc_html( (string) ( $counts['category'] + $counts['tag'] ) ); ?></strong> <?php esc_html_e( 'category/tag indexes', 'cw-knowledge-base-and-ai-assistant' ); ?></div>
			<div><strong><?php echo esc_html( (string) $counts['correction'] ); ?></strong> <?php esc_html_e( 'corrections', 'cw-knowledge-base-and-ai-assistant' ); ?></div>
			<div><strong><?php echo esc_html( (string) $feedback['ratings'] ); ?></strong> <?php esc_html_e( 'ratings', 'cw-knowledge-base-and-ai-assistant' ); ?></div>
			<div><strong><?php echo esc_html( (string) $helpful_pct . '%' ); ?></strong> <?php esc_html_e( 'helpful', 'cw-knowledge-base-and-ai-assistant' ); ?></div>
			<div><strong><?php echo esc_html( (string) $feedback['pending_updates'] ); ?></strong> <?php esc_html_e( 'pending corrections', 'cw-knowledge-base-and-ai-assistant' ); ?></div>
			<div><strong><?php echo esc_html( (string) $feedback['applied_updates'] ); ?></strong> <?php esc_html_e( 'applied corrections', 'cw-knowledge-base-and-ai-assistant' ); ?></div>
		</div>

		<div class="wp2bchat-report-grid">
			<section class="wp2bchat-report-card">
				<h2><?php esc_html_e( 'Catalog state', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
				<p>
					<strong><?php esc_html_e( 'Folder:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<code><?php echo esc_html( '' !== $dir ? $dir : __( 'Unavailable', 'cw-knowledge-base-and-ai-assistant' ) ); ?></code>
				</p>
				<p>
					<strong><?php esc_html_e( 'Writable:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php if ( $rag['writable'] ) : ?>
						<span class="wp2bchat-report-state wp2bchat-report-state--ok"><?php esc_html_e( 'Yes', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<?php else : ?>
						<span class="wp2bchat-report-state wp2bchat-report-state--bad"><?php esc_html_e( 'No', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<?php endif; ?>
					&nbsp;·&nbsp;
					<strong><?php esc_html_e( 'RAG:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php if ( $rag['rag_active'] ) : ?>
						<span class="wp2bchat-report-state wp2bchat-report-state--ok"><?php esc_html_e( 'Active', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<?php else : ?>
						<span class="wp2bchat-report-state wp2bchat-report-state--bad"><?php esc_html_e( 'Inactive', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<?php endif; ?>
				</p>
				<p>
					<strong><?php esc_html_e( 'index.md:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php
					echo esc_html(
						$rag['index_mtime'] > 0
							? (string) wp_date( 'Y-m-d H:i', (int) $rag['index_mtime'] )
							: __( 'Not written yet', 'cw-knowledge-base-and-ai-assistant' )
					);
					?>
				</p>
				<p>
					<strong><?php esc_html_e( 'Search index:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php
					echo esc_html(
						$rag['search_mtime'] > 0
							? (string) wp_date( 'Y-m-d H:i', (int) $rag['search_mtime'] )
							: __( 'Not written yet', 'cw-knowledge-base-and-ai-assistant' )
					);
					?>
					<?php if ( $rag['stale'] ) : ?>
						<span class="wp2bchat-report-state wp2bchat-report-state--bad"><?php esc_html_e( 'Stale', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
					<?php endif; ?>
				</p>
				<p>
					<strong><?php esc_html_e( 'Indexed documents:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php echo esc_html( (string) $rag['search_docs'] ); ?>
					&nbsp;·&nbsp;
					<strong><?php esc_html_e( 'Sections:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php echo esc_html( (string) $rag['search_sections'] ); ?>
				</p>
				<p>
					<strong><?php esc_html_e( 'Last generated:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php
					echo esc_html(
						'' !== $rag['last_generated']
							? (string) wp_date( 'Y-m-d H:i', (int) strtotime( (string) $rag['last_generated'] ) )
							: __( 'Never', 'cw-knowledge-base-and-ai-assistant' )
					);
					?>
					&nbsp;·&nbsp;
					<strong><?php esc_html_e( 'Last indexed:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php
					echo esc_html(
						'' !== $rag['last_indexed']
							? (string) wp_date( 'Y-m-d H:i', (int) strtotime( (string) $rag['last_indexed'] ) )
							: __( 'Never', 'cw-knowledge-base-and-ai-assistant' )
					);
					?>
				</p>
			</section>

			<section class="wp2bchat-report-card">
				<h2><?php esc_html_e( 'Feedback summary', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
				<p>
					<strong><?php esc_html_e( 'Total feedback rows:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php echo esc_html( (string) $feedback['total'] ); ?>
				</p>
				<p>
					<strong><?php esc_html_e( 'Ratings:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php echo esc_html( (string) $feedback['ratings'] ); ?>
					&nbsp;·&nbsp;
					<strong><?php esc_html_e( 'Helpful:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php echo esc_html( (string) $helpful_pct . '%' ); ?>
				</p>
				<p>
					<strong><?php esc_html_e( 'Pending corrections:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php echo esc_html( (string) $feedback['pending_updates'] ); ?>
				</p>
				<p>
					<strong><?php esc_html_e( 'Applied corrections:', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
					<?php echo esc_html( (string) $feedback['applied_updates'] ); ?>
				</p>
				<p class="description">
					<?php esc_html_e( 'Pending UPDATE corrections do not change the catalog until an administrator approves them on the Feedback screen.', 'cw-knowledge-base-and-ai-assistant' ); ?>
				</p>
			</section>
		</div>

		<h2><?php esc_html_e( 'Recent knowledge file changes', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>

		<?php if ( empty( $documents['rows'] ) ) : ?>
			<p><?php esc_html_e( 'No Markdown documents found yet.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
		<?php else : ?>
			<table class="widefat striped wp2bchat-report-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'File', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'Type', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'Modified', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'Size', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $documents['rows'] as $file ) : ?>
						<tr>
							<td>
								<?php if ( '' !== $url && file_exists( $dir . $file['name'] ) ) : ?>
									<a href="<?php echo esc_url( $url . rawurlencode( (string) $file['name'] ) ); ?>" target="_blank" rel="noopener noreferrer">
										<code><?php echo esc_html( (string) $file['name'] ); ?></code>
									</a>
								<?php else : ?>
									<code><?php echo esc_html( (string) $file['name'] ); ?></code>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( wp2bchat_report_type_label( (string) $file['type'] ) ); ?></td>
							<td><?php echo esc_html( (string) wp_date( 'Y-m-d H:i', (int) $file['modified'] ) ); ?></td>
							<td><?php echo esc_html( size_format( (int) $file['bytes'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Applied corrections', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>

		<?php if ( empty( $applied ) ) : ?>
			<p><?php esc_html_e( 'No corrections have been approved yet.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
		<?php else : ?>
			<table class="widefat striped wp2bchat-report-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Applied', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'Question', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'Correction', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'File', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $applied as $row ) : ?>
						<?php
						$file = 'correction-feedback-' . (int) $row->id . '.md';
						$when = '' !== (string) $row->applied_at ? (string) $row->applied_at : (string) $row->updated;
						?>
						<tr>
							<td><?php echo esc_html( (string) wp_date( 'Y-m-d H:i', (int) strtotime( $when ) ) ); ?></td>
							<td><?php echo esc_html( wp2bchat_report_short( (string) $row->question, 120 ) ); ?></td>
							<td><?php echo esc_html( wp2bchat_report_short( (string) $row->correction, 220 ) ); ?></td>
							<td>
								<?php if ( '' !== $url && '' !== $dir && file_exists( $dir . $file ) ) : ?>
									<a href="<?php echo esc_url( $url . rawurlencode( $file ) ); ?>" target="_blank" rel="noopener noreferrer">
										<code><?php echo esc_html( $file ); ?></code>
									</a>
								<?php else : ?>
									<code><?php echo esc_html( $file ); ?></code>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Recent feedback activity', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>

		<?php if ( empty( $recent ) ) : ?>
			<p><?php esc_html_e( 'No feedback has been submitted yet.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
		<?php else : ?>
			<table class="widefat striped wp2bchat-report-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'Type', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'Status', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						<th><?php esc_html_e( 'Detail', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $recent as $row ) : ?>
						<tr>
							<td><?php echo esc_html( (string) wp_date( 'Y-m-d H:i', (int) strtotime( (string) $row->created ) ) ); ?></td>
							<td>
								<?php
								if ( 'update' === (string) $row->kind ) {
									esc_html_e( 'UPDATE', 'cw-knowledge-base-and-ai-assistant' );
								} elseif ( (int) $row->rating === 1 ) {
									esc_html_e( 'Thumbs up', 'cw-knowledge-base-and-ai-assistant' );
								} elseif ( (int) $row->rating === -1 ) {
									esc_html_e( 'Thumbs down', 'cw-knowledge-base-and-ai-assistant' );
								} else {
									esc_html_e( 'Rating', 'cw-knowledge-base-and-ai-assistant' );
								}
								?>
							</td>
							<td><code><?php echo esc_html( (string) $row->status ); ?></code></td>
							<td>
								<?php
								$detail = 'update' === (string) $row->kind
									? (string) $row->correction
									: (string) $row->question;

								echo esc_html( wp2bchat_report_short( $detail, 180 ) );
								?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<p class="description wp2bchat-report-note">
			<?php esc_html_e( 'This report is built from the files in uploads/rag/, the WP2B RAG options and the wp2bchat_feedback table. It does not store a separate history.', 'cw-knowledge-base-and-ai-assistant' ); ?>
		</p>
	</div>
	<?php
}
