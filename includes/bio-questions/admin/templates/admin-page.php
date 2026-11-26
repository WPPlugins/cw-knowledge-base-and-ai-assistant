<?php
/**
 * QUESTIONS admin page.
 *
 * @var int                        $question_count
 * @var array<string, string>|null $notice
 *
 * @package BIOQuestions
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the including render method.

$generated_count = BIO_Questions_Posts::count_generated();
$prefix          = bio_questions_prefix();
$count           = bio_questions_get_count();
$generation_mode = bio_questions_generation_mode();
$delete_table    = bio_questions_delete_table_on_uninstall();
$file_info       = BIO_Questions_Seeder::get_file_info();
$file_total      = 0;

foreach ( $file_info as $file_item ) {
	$file_total += (int) $file_item['count'];
}
?>
<div class="wrap bio-questions-wrap">
	<header class="bio-questions-header">
		<p class="bio-questions-eyebrow"><?php esc_html_e( 'BIO Questions', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
		<h1><?php esc_html_e( 'Memory jogger questions', 'cw-knowledge-base-and-ai-assistant' ); ?></h1>
		<p class="bio-questions-lede">
			<?php esc_html_e( 'Seed biography questions, organise them by life area, then generate BIO-prefixed posts. Create and manage tags on the posts yourself.', 'cw-knowledge-base-and-ai-assistant' ); ?>
		</p>
	</header>

	<?php if ( $notice ) : ?>
		<?php
		$notice_class = 'notice-info';
		if ( 'success' === $notice['type'] ) {
			$notice_class = 'notice-success';
		} elseif ( 'warning' === $notice['type'] ) {
			$notice_class = 'notice-warning';
		} elseif ( 'error' === $notice['type'] ) {
			$notice_class = 'notice-error';
		}
		?>
		<div class="notice <?php echo esc_attr( $notice_class ); ?> is-dismissible">
			<p><?php echo esc_html( $notice['message'] ); ?></p>
		</div>
	<?php endif; ?>

	<div class="bio-questions-summary">
		<div class="bio-questions-stat">
			<span class="bio-questions-stat-value"><?php echo esc_html( (string) $question_count ); ?></span>
			<span class="bio-questions-stat-label"><?php esc_html_e( 'questions in the table', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
		</div>
		<div class="bio-questions-stat">
			<span class="bio-questions-stat-value"><?php echo esc_html( (string) $generated_count ); ?></span>
			<span class="bio-questions-stat-label"><?php esc_html_e( 'generated posts', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
		</div>
		<div class="bio-questions-stat">
			<span class="bio-questions-stat-value"><?php echo esc_html( $prefix ); ?></span>
			<span class="bio-questions-stat-label"><?php esc_html_e( 'category prefix', 'cw-knowledge-base-and-ai-assistant' ); ?></span>
		</div>
	</div>

	<div class="bio-questions-grid">
		<section class="bio-questions-card" id="section-bio-settings-AA000001">
			<h2><?php esc_html_e( 'Generate posts', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
			<p><?php esc_html_e( 'Posts are created as drafts with only the question title. Add body content to a draft and it is published automatically. Questions that already have a generated post are skipped, so each run works through unused questions only.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bio_questions_action">
				<?php wp_nonce_field( 'bio_questions_action' ); ?>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row">
								<label for="bio-count"><?php esc_html_e( 'Number of questions', 'cw-knowledge-base-and-ai-assistant' ); ?></label>
							</th>
							<td>
								<input id="bio-count" name="bio_count" type="number" min="1" max="200" step="1" value="<?php echo esc_attr( (string) $count ); ?>">
								<p class="description"><?php esc_html_e( 'How many questions to process when generating posts. Maximum 200.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Selection order', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
							<td>
								<fieldset>
									<legend class="screen-reader-text"><?php esc_html_e( 'Selection order', 'cw-knowledge-base-and-ai-assistant' ); ?></legend>
									<label>
										<input type="radio" name="bio_generation_mode" value="sequential" <?php checked( 'sequential', $generation_mode ); ?>>
										<strong><?php esc_html_e( 'SEQUENTIAL', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
										— <?php esc_html_e( 'use the next unused questions in table order.', 'cw-knowledge-base-and-ai-assistant' ); ?>
									</label>
									<br>
									<label>
										<input type="radio" name="bio_generation_mode" value="random" <?php checked( 'random', $generation_mode ); ?>>
										<strong><?php esc_html_e( 'RANDOM', 'cw-knowledge-base-and-ai-assistant' ); ?></strong>
										— <?php esc_html_e( 'pick random unused questions.', 'cw-knowledge-base-and-ai-assistant' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Both modes skip questions that already have a generated post. Random mode reshuffles the remaining unused questions on every run.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Uninstall', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
							<td>
								<label for="bio-delete-table">
									<input id="bio-delete-table" name="bio_delete_table_on_uninstall" type="checkbox" value="1" <?php checked( $delete_table ); ?>>
									<?php esc_html_e( 'Delete the questions table when the plugin is uninstalled.', 'cw-knowledge-base-and-ai-assistant' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Leave this unchecked to keep the table and all questions when the plugin is removed.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="bio-questions-actions">
					<button type="submit" class="button button-primary" name="bio_task" value="generate_posts"><?php esc_html_e( 'Generate posts', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
					<button type="submit" class="button" name="bio_task" value="save_settings"><?php esc_html_e( 'Save settings', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
				</p>
			</form>
		</section>

		<section class="bio-questions-card" id="section-bio-maintenance-AA000002">
			<h2><?php esc_html_e( 'Questions table', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
			<p><?php esc_html_e( 'Reseed clears the table and reloads every CSV file in uploads/questions. Duplicate questions are skipped. Tags are not seeded. Clearing questions leaves generated posts in place.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
			<p><?php esc_html_e( 'CSV folder:', 'cw-knowledge-base-and-ai-assistant' ); ?> <code><?php echo esc_html( BIO_Questions_Seeder::uploads_dir_path() ); ?></code> <span class="description"><?php
				printf(
					/* translators: %d: number of CSV files. */
					esc_html__( '%d CSV file(s) found.', 'cw-knowledge-base-and-ai-assistant' ),
					count( $file_info )
				);
			?></span></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bio-questions-inline-form">
				<input type="hidden" name="action" value="bio_questions_action">
				<input type="hidden" name="bio_task" value="reseed_questions">
				<?php wp_nonce_field( 'bio_questions_action' ); ?>
				<button type="submit" class="button bio-confirm" data-confirm="<?php esc_attr_e( 'Replace all questions with the CSV files in uploads/questions?', 'cw-knowledge-base-and-ai-assistant' ); ?>"><?php esc_html_e( 'Reseed questions', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bio-questions-inline-form">
				<input type="hidden" name="action" value="bio_questions_action">
				<input type="hidden" name="bio_task" value="clear_questions">
				<?php wp_nonce_field( 'bio_questions_action' ); ?>
				<button type="submit" class="button bio-confirm" data-confirm="<?php esc_attr_e( 'Clear every question row? Generated posts will stay.', 'cw-knowledge-base-and-ai-assistant' ); ?>"><?php esc_html_e( 'Clear questions', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bio-questions-inline-form">
				<input type="hidden" name="action" value="bio_questions_action">
				<input type="hidden" name="bio_task" value="fill_demo_answers">
				<?php wp_nonce_field( 'bio_questions_action' ); ?>
				<button type="submit" class="button bio-confirm" data-confirm="<?php esc_attr_e( 'Fill every generated post that has no content with dummy answers? Existing content is not changed and drafts stay drafts.', 'cw-knowledge-base-and-ai-assistant' ); ?>"><?php esc_html_e( 'Fill demo answers', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
				<p class="description"><?php esc_html_e( 'Testing aid: adds relevance-based sample answers to empty generated posts only.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bio-questions-inline-form">
				<input type="hidden" name="action" value="bio_questions_action">
				<input type="hidden" name="bio_task" value="clear_posts">
				<?php wp_nonce_field( 'bio_questions_action' ); ?>
				<button type="submit" class="button button-link-delete bio-confirm" data-confirm="<?php esc_attr_e( 'Delete every generated post? This cannot be undone.', 'cw-knowledge-base-and-ai-assistant' ); ?>"><?php esc_html_e( 'Delete generated posts', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bio-questions-inline-form">
				<input type="hidden" name="action" value="bio_questions_action">
				<input type="hidden" name="bio_task" value="drop_table">
				<?php wp_nonce_field( 'bio_questions_action' ); ?>
				<button type="submit" class="button button-link-delete bio-confirm" data-confirm="<?php esc_attr_e( 'Completely remove the questions table? All question rows and the table itself will be deleted. Generated posts will remain.', 'cw-knowledge-base-and-ai-assistant' ); ?>"><?php esc_html_e( 'Remove table', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
			</form>
		</section>
	</div>

	<section class="bio-questions-table-card" id="section-bio-files-AA000003">
		<h2><?php esc_html_e( 'Question files', 'cw-knowledge-base-and-ai-assistant' ); ?></h2>
		<p><?php esc_html_e( 'These are the CSV files in uploads/questions. Each file is loaded into the questions table on activation and when you use Reseed questions; duplicate questions are skipped.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
		<p>
			<?php esc_html_e( 'CSV folder:', 'cw-knowledge-base-and-ai-assistant' ); ?>
			<code><?php echo esc_html( BIO_Questions_Seeder::uploads_dir_path() ); ?></code>
			&middot;
			<?php
			printf(
				/* translators: 1: number of CSV files, 2: number of questions across the files. */
				esc_html__( '%1$d file(s), %2$d question(s) in files.', 'cw-knowledge-base-and-ai-assistant' ),
				(int) count( $file_info ),
				(int) $file_total
			);
			?>
		</p>

		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bio-questions-upload-form">
			<input type="hidden" name="action" value="bio_questions_action">
			<input type="hidden" name="bio_task" value="upload_file">
			<?php wp_nonce_field( 'bio_questions_action' ); ?>

			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="bio-csv-file"><?php esc_html_e( 'Upload a CSV file', 'cw-knowledge-base-and-ai-assistant' ); ?></label></th>
						<td>
							<input id="bio-csv-file" name="bio_csv_file" type="file" accept=".csv,text/csv">
							<p class="description"><?php esc_html_e( 'The first row must be the header question,category,tag. Maximum 5 MB.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
							<p>
								<label><input name="bio_overwrite" type="checkbox" value="1"> <?php esc_html_e( 'Replace an existing file with the same name.', 'cw-knowledge-base-and-ai-assistant' ); ?></label>
							</p>
							<p>
								<label><input name="bio_import" type="checkbox" value="1" checked> <?php esc_html_e( 'Load the new file into the questions table now.', 'cw-knowledge-base-and-ai-assistant' ); ?></label>
							</p>
						</td>
					</tr>
				</tbody>
			</table>

			<p class="bio-questions-actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Upload CSV', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
			</p>
		</form>

		<?php if ( empty( $file_info ) ) : ?>
			<p><?php esc_html_e( 'No CSV files found in uploads/questions. Upload one above or copy files into the folder.', 'cw-knowledge-base-and-ai-assistant' ); ?></p>
		<?php else : ?>
			<div class="bio-questions-table-wrap">
				<table class="widefat striped bio-questions-table bio-questions-files-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'File', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Questions', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Size', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Modified', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Actions', 'cw-knowledge-base-and-ai-assistant' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $file_info as $file_item ) : ?>
							<?php
							$file_name    = (string) $file_item['name'];
							$download_url = wp_nonce_url(
								add_query_arg(
									array(
										'action'   => 'bio_questions_download',
										'bio_file' => $file_name,
									),
									admin_url( 'admin-post.php' )
								),
								'bio_questions_download_' . $file_name
							);
							?>
							<tr>
								<td><code><?php echo esc_html( $file_name ); ?></code></td>
								<td><?php echo esc_html( (string) $file_item['count'] ); ?></td>
								<td><?php echo esc_html( size_format( (int) $file_item['size'], 1 ) ); ?></td>
								<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $file_item['modified'] ) ); ?></td>
								<td>
									<div class="bio-questions-file-actions">
										<a class="button button-small" href="<?php echo esc_url( $download_url ); ?>"><?php esc_html_e( 'Download', 'cw-knowledge-base-and-ai-assistant' ); ?></a>

										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bio-questions-inline-form">
											<input type="hidden" name="action" value="bio_questions_action">
											<input type="hidden" name="bio_task" value="import_file">
											<input type="hidden" name="bio_file" value="<?php echo esc_attr( $file_name ); ?>">
											<?php wp_nonce_field( 'bio_questions_action' ); ?>
											<button type="submit" class="button button-small"><?php esc_html_e( 'Load into table', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
										</form>

										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bio-questions-inline-form">
											<input type="hidden" name="action" value="bio_questions_action">
											<input type="hidden" name="bio_task" value="delete_file">
											<input type="hidden" name="bio_file" value="<?php echo esc_attr( $file_name ); ?>">
											<?php wp_nonce_field( 'bio_questions_action' ); ?>
											<button type="submit" class="button button-small button-link-delete bio-confirm" data-confirm="<?php esc_attr_e( 'Delete this CSV file from uploads/questions? Questions already loaded into the table are kept.', 'cw-knowledge-base-and-ai-assistant' ); ?>"><?php esc_html_e( 'Delete', 'cw-knowledge-base-and-ai-assistant' ); ?></button>
										</form>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>
</div>
