<?php
/**
 * BIO post → Markdown catalog generator.
 *
 * @package WP2BRAG
 */

defined( 'ABSPATH' ) || exit;

/**
 * Query BIO posts and write the Markdown knowledge base.
 */
class WP2BRAG_Generator {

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
	 * Build the catalog.
	 *
	 * @return array<string, mixed>|\WP_Error Stats on success, WP_Error on failure.
	 */
	public static function regenerate() {
		$dir = wp2brag_ensure_docs_dir();

		if ( '' === $dir ) {
			return new WP_Error(
				'wp2brag_no_dir',
				__( 'The uploads folder could not be created. Check upload permissions.', 'cw-knowledge-base-and-ai-assistant' )
			);
		}

		if ( ! wp_is_writable( $dir ) ) {
			return new WP_Error(
				'wp2brag_not_writable',
				sprintf(
					/* translators: %s: directory path */
					__( 'The docs folder is not writable: %s', 'cw-knowledge-base-and-ai-assistant' ),
					$dir
				)
			);
		}

		$collected = self::collect_items();
		$items     = $collected['items'];
		$truncated = $collected['truncated'];
		$now       = gmdate( 'c' );
		$written   = 0;
		$keep      = array( 'index.md' );

		// One canonical topic document per post: the answer text lives here
		// only, instead of being copied into every category and tag file.
		$topics = self::group_topics( $items );

		foreach ( $topics as $topic ) {
			$result = self::write_file( $dir . $topic['file'], self::render_topic( $topic ) );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$keep[] = $topic['file'];
			$written++;
		}

		// Category and tag documents become link indexes over those topics.
		$categories = self::build_term_docs( $topics, 'categories', 'category' );
		$tags       = self::build_term_docs( $topics, 'tags', 'tag' );

		// Re-apply the blocks written by Process Chat and Topics, and keep any
		// summary-only category files the posts no longer mention.
		$categories = self::attach_summaries( $categories, $dir );

		// Keep every category seeded from categories.csv, even with no posts.
		$categories = self::attach_seed_categories( $categories );

		uasort( $categories, array( __CLASS__, 'compare_docs' ) );
		uasort( $tags, array( __CLASS__, 'compare_docs' ) );

		foreach ( $categories as $doc ) {
			$result = self::write_file( $dir . $doc['file'], self::render_index_document( $doc, $now ) );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$keep[] = $doc['file'];
			$written++;
		}

		foreach ( $tags as $doc ) {
			$result = self::write_file( $dir . $doc['file'], self::render_index_document( $doc, $now ) );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$keep[] = $doc['file'];
			$written++;
		}

		// Drop generated files whose post is gone. Skipped on a truncated run,
		// where a missing post only means the post limit was reached.
		$removed = $truncated ? 0 : self::remove_stale( $dir, $keep );

		wp2brag_scan_cache_clear( $dir );

		// Read the files back so the index uses the enriched front matter that
		// was just written, not the in-memory rows from before the write.
		$scanned = self::scan_documents( $dir );
		$extras  = $scanned['extras'];
		$index   = self::render_index(
			count( $items ),
			$scanned['topics'],
			$scanned['categories'],
			$scanned['tags'],
			$extras,
			$now
		);
		$alive   = self::write_file( $dir . 'index.md', $index );

		if ( is_wp_error( $alive ) ) {
			return $alive;
		}

		$written++;

		$search = self::write_search_index( $dir, $scanned, $now );

		if ( is_wp_error( $search ) ) {
			return $search;
		}

		// index.md changed, so the cached scan no longer matches the folder.
		wp2brag_scan_cache_clear( $dir );

		$stats = array(
			'posts'      => count( $items ),
			'topics'     => count( $topics ),
			'categories' => count( $categories ),
			'tags'       => count( $tags ),
			'extras'     => count( $extras ),
			'files'      => $written,
			'bytes'      => wp2brag_dir_bytes( $dir ),
			'removed'    => $removed,
			'truncated'  => $truncated,
			'generated'  => $now,
		);

		update_option( 'wp2brag_stats', $stats, false );
		update_option( 'wp2brag_last_generated', $now, false );

		return $stats;
	}

	/**
	 * Rebuild only index.md from the Markdown files already in the docs folder.
	 *
	 * This picks up `.md` files added directly to the uploads folder, such as
	 * hand-written Q&A documents, without rewriting the generated topic,
	 * category and tag files. Those files are listed from their front matter.
	 *
	 * @return array<string, mixed>|\WP_Error Result on success, WP_Error on failure.
	 */
	public static function reindex() {
		$dir = wp2brag_ensure_docs_dir();

		if ( '' === $dir ) {
			return new WP_Error(
				'wp2brag_no_dir',
				__( 'The uploads folder could not be created. Check upload permissions.', 'cw-knowledge-base-and-ai-assistant' )
			);
		}

		if ( ! wp_is_writable( $dir ) ) {
			return new WP_Error(
				'wp2brag_not_writable',
				sprintf(
					/* translators: %s: directory path */
					__( 'The docs folder is not writable: %s', 'cw-knowledge-base-and-ai-assistant' ),
					$dir
				)
			);
		}

		$scanned = self::scan_documents( $dir );
		$stats   = wp2brag_get_stats();
		$now     = gmdate( 'c' );
		$index   = self::render_index(
			(int) $stats['posts'],
			$scanned['topics'],
			$scanned['categories'],
			$scanned['tags'],
			$scanned['extras'],
			$now
		);

		$result = self::write_file( $dir . 'index.md', $index );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$search = self::write_search_index( $dir, $scanned, $now );

		if ( is_wp_error( $search ) ) {
			return $search;
		}

		// index.md changed, so the cached scan no longer matches the folder.
		wp2brag_scan_cache_clear( $dir );

		update_option( 'wp2brag_last_indexed', $now, false );

		return array(
			'topics'     => count( $scanned['topics'] ),
			'categories' => count( $scanned['categories'] ),
			'tags'       => count( $scanned['tags'] ),
			'extras'     => count( $scanned['extras'] ),
			'files'      => 1 + count( $scanned['topics'] ) + count( $scanned['categories'] ) + count( $scanned['tags'] ) + count( $scanned['extras'] ),
			'bytes'      => wp2brag_dir_bytes( $dir ),
			'generated'  => $now,
		);
	}

	/**
	 * Write one approved feedback correction into the catalog.
	 *
	 * The filename is stable per feedback row, so approving the same row
	 * again updates the document instead of creating duplicates. The file
	 * uses the `correction-` prefix, which `remove_stale()` never deletes, and
	 * is picked up by `reindex()` as an additional document.
	 *
	 * @param array<string, mixed> $record Feedback row: feedback_id, question, answer.
	 * @return array{file:string,index:array<string, mixed>}|\WP_Error
	 */
	public static function add_correction( array $record ) {
		$dir = wp2brag_ensure_docs_dir();

		if ( '' === $dir ) {
			return new WP_Error(
				'wp2brag_no_dir',
				__( 'The uploads folder could not be created. Check upload permissions.', 'cw-knowledge-base-and-ai-assistant' )
			);
		}

		if ( ! wp_is_writable( $dir ) ) {
			return new WP_Error(
				'wp2brag_not_writable',
				sprintf(
					/* translators: %s: directory path */
					__( 'The docs folder is not writable: %s', 'cw-knowledge-base-and-ai-assistant' ),
					$dir
				)
			);
		}

		$id       = isset( $record['feedback_id'] ) ? (int) $record['feedback_id'] : 0;
		$question = trim( wp_strip_all_tags( (string) ( $record['question'] ?? '' ) ) );
		$answer   = trim( (string) ( $record['answer'] ?? '' ) );

		if ( '' === $answer ) {
			return new WP_Error(
				'wp2brag_empty_correction',
				__( 'The approved correction is empty.', 'cw-knowledge-base-and-ai-assistant' )
			);
		}

		if ( '' === $question ) {
			$question = __( 'User correction', 'cw-knowledge-base-and-ai-assistant' );
		}

		$suffix = $id > 0 ? (string) $id : substr( md5( $question . '|' . $answer ), 0, 12 );
		$file   = 'correction-feedback-' . $suffix . '.md';
		$now    = gmdate( 'c' );
		$lines  = array(
			'---',
			'title: ' . self::yaml( $question ),
			'type: correction',
			'slug: ' . self::yaml( 'correction-feedback-' . $suffix ),
			'summary: ' . self::yaml( self::summary_from( $answer, 160 ) ),
			'keywords: ' . self::yaml(
				self::keywords_from( array(), array(), $question, array( $question ), $answer )
			),
			'questions: ' . self::yaml( $question ),
			'updated: ' . self::yaml( $now ),
			'source: feedback',
			'feedback_id: ' . $id,
			'---',
			'',
			'## ' . $question,
			'',
			$answer,
			'',
		);

		$written = self::write_file( $dir . $file, implode( "\n", $lines ) );

		if ( is_wp_error( $written ) ) {
			return $written;
		}

		$index = self::reindex();

		if ( is_wp_error( $index ) ) {
			return $index;
		}

		return array(
			'file'  => $file,
			'index' => $index,
		);
	}

	/**
	 * Write the machine-readable search catalog beside `index.md`.
	 *
	 * `index.md` stays the short human/model router. This JSON carries the
	 * full document and section metadata that a search consumer can rank
	 * without parsing Markdown: title, summary, keywords, questions, line
	 * numbers and answer snippets. It is written after `index.md` so the
	 * fingerprint describes the final Markdown folder.
	 *
	 * @param string               $dir       Trailing-slashed docs directory.
	 * @param array<string, mixed> $scanned   Classified scan rows.
	 * @param string               $generated Generation timestamp.
	 * @return true|\WP_Error
	 */
	private static function write_search_index( string $dir, array $scanned, string $generated ) {
		$documents = array();
		$sections  = 0;
		$groups    = array(
			'topic'    => isset( $scanned['topics'] ) ? (array) $scanned['topics'] : array(),
			'category' => isset( $scanned['categories'] ) ? (array) $scanned['categories'] : array(),
			'tag'      => isset( $scanned['tags'] ) ? (array) $scanned['tags'] : array(),
			'extra'    => isset( $scanned['extras'] ) ? (array) $scanned['extras'] : array(),
		);

		foreach ( $groups as $fallback_type => $rows ) {
			foreach ( $rows as $row ) {
				$document = self::build_search_document( $dir, (array) $row, (string) $fallback_type );

				if ( null === $document ) {
					continue;
				}

				$sections     += count( $document['sections'] );
				$documents[]   = $document;
			}
		}

		$payload = array(
			'version'        => 1,
			'plugin_version' => WP2BRAG_VERSION,
			'generated'      => $generated,
			'fingerprint'    => wp2brag_scan_fingerprint( $dir ),
			'document_count' => count( $documents ),
			'section_count'  => $sections,
			'documents'      => $documents,
		);

		$json = wp_json_encode(
			$payload,
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);

		if ( false === $json ) {
			return new WP_Error(
				'wp2brag_search_encode',
				__( 'The search index could not be encoded as JSON.', 'cw-knowledge-base-and-ai-assistant' )
			);
		}

		$path = wp2brag_search_index_path( $dir );

		if ( '' === $path ) {
			return new WP_Error(
				'wp2brag_search_path',
				__( 'The search index path could not be resolved.', 'cw-knowledge-base-and-ai-assistant' )
			);
		}

		return self::write_file( $path, $json . "\n" );
	}

	/**
	 * Build one document row for the search catalog.
	 *
	 * @param string               $dir           Trailing-slashed docs directory.
	 * @param array<string, mixed> $doc           Scan row.
	 * @param string               $fallback_type Type from the scan group.
	 * @return array<string, mixed>|null Null when the file disappeared.
	 */
	private static function build_search_document( string $dir, array $doc, string $fallback_type ): ?array {
		$file = isset( $doc['file'] ) ? (string) $doc['file'] : '';

		if ( '' === $file ) {
			return null;
		}

		$path = trailingslashit( $dir ) . $file;

		if ( ! is_file( $path ) ) {
			return null;
		}

		$title   = isset( $doc['name'] ) ? (string) $doc['name'] : '';
		$summary = isset( $doc['summary'] ) ? (string) $doc['summary'] : '';
		$type    = isset( $doc['type'] ) && '' !== (string) $doc['type']
			? (string) $doc['type']
			: $fallback_type;
		$slug    = isset( $doc['slug'] ) && '' !== (string) $doc['slug']
			? (string) $doc['slug']
			: self::slug_from_file( $file );
		$keywords  = self::keyword_array( isset( $doc['keywords'] ) ? (string) $doc['keywords'] : '' );
		$sections  = self::scan_document_sections( $path );
		$questions = self::keyword_array( isset( $doc['questions'] ) ? (string) $doc['questions'] : '', 50 );

		// Topic headings are exact `##` questions, so prefer them over the
		// comma-separated front matter when a question itself contains a comma.
		if ( in_array( $type, array( 'topic', 'extra' ), true ) && ! empty( $sections ) ) {
			$questions = array();

			foreach ( $sections as $section ) {
				if ( '' !== (string) $section['heading'] ) {
					$questions[] = (string) $section['heading'];
				}
			}
		}

		if ( empty( $sections ) ) {
			$sections[] = array(
				'heading'  => $title,
				'line'     => 1,
				'snippet'  => self::summary_from( $summary, 180 ),
				'keywords' => array_slice( $keywords, 0, 12 ),
			);
		}

		return array(
			'file'      => $file,
			'type'      => $type,
			'title'     => $title,
			'slug'      => $slug,
			'summary'   => $summary,
			'keywords'  => $keywords,
			'questions' => $questions,
			'updated'   => isset( $doc['updated'] ) ? (string) $doc['updated'] : '',
			'count'     => isset( $doc['count'] ) ? (int) $doc['count'] : count( $sections ),
			'bytes'     => isset( $doc['bytes'] ) ? (int) $doc['bytes'] : (int) @filesize( $path ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			'sections'  => $sections,
		);
	}

	/**
	 * Extract `##` sections with line numbers, snippets and keywords.
	 *
	 * The front matter is skipped, summary markers are ignored, topic metadata
	 * lines are removed and Markdown links are reduced to their labels before
	 * the snippet is built.
	 *
	 * @param string $path Absolute Markdown path.
	 * @return array<int, array{heading:string,line:int,snippet:string,keywords:array<int, string>}>
	 */
	private static function scan_document_sections( string $path ): array {
		$text = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( '' === trim( $text ) ) {
			return array();
		}

		$lines = preg_split( '/\R/', $text );
		$lines = is_array( $lines ) ? $lines : array( $text );

		$sections          = array();
		$current           = null;
		$in_front          = false;
		$front_done        = false;
		$in_summary        = false;
		$in_entry          = false;
		$entry_has_heading = false;

		foreach ( $lines as $index => $line ) {
			$trimmed = trim( (string) $line );

			if ( ! $front_done ) {
				if ( 0 === $index && '---' === $trimmed ) {
					$in_front = true;
					continue;
				}

				if ( $in_front ) {
					if ( '---' === $trimmed ) {
						$in_front   = false;
						$front_done = true;
					}

					continue;
				}

				$front_done = true;
			}

			if ( '<!-- wp2brag-summary:start -->' === $trimmed ) {
				if ( null !== $current ) {
					$sections[] = self::finish_search_section( $current );
					$current    = null;
				}

				$in_summary = true;
				continue;
			}

			if ( '<!-- wp2brag-summary:end -->' === $trimmed ) {
				if ( null !== $current ) {
					$sections[] = self::finish_search_section( $current );
					$current    = null;
				}

				$in_summary        = false;
				$in_entry          = false;
				$entry_has_heading = false;
				continue;
			}

			if ( '<!-- wp2brag-entry:start -->' === $trimmed ) {
				if ( null !== $current ) {
					$sections[] = self::finish_search_section( $current );
					$current    = null;
				}

				$in_entry          = true;
				$entry_has_heading = false;
				continue;
			}

			if ( '<!-- wp2brag-entry:end -->' === $trimmed ) {
				if ( null !== $current ) {
					$sections[] = self::finish_search_section( $current );
					$current    = null;
				}

				$in_entry          = false;
				$entry_has_heading = false;
				continue;
			}

			if ( preg_match( '/^(#{2,3})\s+(.+?)\s*$/', (string) $line, $match ) ) {
				$level = strlen( $match[1] );
				$title = self::plain_text( (string) $match[2] );

				if ( $in_entry ) {
					if ( 3 === $level && ! $entry_has_heading ) {
						$current = array(
							'heading' => $title,
							'line'    => (int) $index + 1,
							'body'    => array(),
						);
						$entry_has_heading = true;
						continue;
					}

					// A heading inside an answer stays part of that answer.
					if ( null !== $current ) {
						$current['body'][] = (string) $line;
					}
					continue;
				}

				if ( $in_summary ) {
					// `## Chat summaries` is a container, not an answer section.
					if ( 2 === $level && 0 === strcasecmp( $title, 'Chat summaries' ) ) {
						if ( null !== $current ) {
							$sections[] = self::finish_search_section( $current );
							$current    = null;
						}
						continue;
					}

					// Legacy files without entry markers use ### headings.
					if ( 3 === $level && null !== $current ) {
						$sections[] = self::finish_search_section( $current );
						$current    = null;
					}
				} elseif ( 3 === $level ) {
					// A ### heading outside the summary block is answer body.
					if ( null !== $current ) {
						$current['body'][] = (string) $line;
					}
					continue;
				}

				if ( null !== $current ) {
					$sections[] = self::finish_search_section( $current );
				}

				$current = array(
					'heading' => $title,
					'line'    => (int) $index + 1,
					'body'    => array(),
				);
				continue;
			}

			if (
				null !== $current
				&& 0 !== strpos( $trimmed, '<!-- wp2brag-summary:' )
				&& 0 !== strpos( $trimmed, '<!-- wp2brag-entry:' )
			) {
				$current['body'][] = (string) $line;
			}
		}

		if ( null !== $current ) {
			$sections[] = self::finish_search_section( $current );
		}

		return $sections;
	}

	/**
	 * Turn a collected section into its search row.
	 *
	 * @param array<string, mixed> $section Section with heading, line and body lines.
	 * @return array{heading:string,line:int,snippet:string,keywords:array<int, string>}
	 */
	private static function finish_search_section( array $section ): array {
		$heading = isset( $section['heading'] ) ? (string) $section['heading'] : '';
		$body    = implode( "\n", isset( $section['body'] ) ? (array) $section['body'] : array() );
		$body    = trim( $body );

		// Drop the topic metadata line and reduce links to their labels.
		$body = (string) preg_replace( '/\n_([^\n]*?)_\s*$/u', '', $body );
		$body = (string) preg_replace( '/\[([^\]]+)\]\([^)]+\)/u', '$1', $body );

		$snippet  = self::summary_from( $body, 180 );
		$keywords = self::keywords_from( array(), array(), $heading, array( $heading ), mb_substr( $body, 0, 600 ), 12 );

		return array(
			'heading'  => $heading,
			'line'     => isset( $section['line'] ) ? (int) $section['line'] : 1,
			'snippet'  => $snippet,
			'keywords' => self::keyword_array( $keywords, 12 ),
		);
	}

	/**
	 * Split a comma-separated keyword list into a clean JSON array.
	 *
	 * @param string $keywords Comma-separated list.
	 * @param int    $limit    Maximum entries.
	 * @return array<int, string>
	 */
	private static function keyword_array( string $keywords, int $limit = 40 ): array {
		$parts = preg_split( '/\s*,\s*/u', $keywords );
		$parts = is_array( $parts ) ? $parts : array();
		$out   = array();
		$seen  = array();

		foreach ( $parts as $part ) {
			$part = self::plain_text( (string) $part );
			$key  = strtolower( $part );

			if ( '' === $part || isset( $seen[ $key ] ) ) {
				continue;
			}

			$out[]        = $part;
			$seen[ $key ] = true;

			if ( count( $out ) >= $limit ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Slug fallback for files without front matter.
	 *
	 * @param string $file Markdown filename.
	 * @return string
	 */
	private static function slug_from_file( string $file ): string {
		$slug = (string) preg_replace( '/\.md$/i', '', basename( $file ) );
		$slug = (string) preg_replace( '/^(topic|cat|tag)-/', '', $slug );

		return $slug;
	}

	/**
	 * Create a category document from a seeded category name.
	 *
	 * Used by the `categories.csv` seeding so a category file exists before
	 * any post or chat mentions it. An existing file is never overwritten.
	 *
	 * @param string $name Category name, prefix included.
	 * @param string $slug Category slug.
	 * @param string $dir  Trailing-slashed docs directory.
	 * @return bool|\WP_Error True when written, false when it already exists.
	 */
	public static function ensure_category_file( string $name, string $slug, string $dir ) {
		$slug = self::safe_slug( $slug, $name );

		if ( '' === $slug ) {
			return false;
		}

		$file = 'cat-' . $slug . '.md';
		$path = $dir . $file;

		if ( file_exists( $path ) ) {
			return false;
		}

		$doc = array(
			'name'    => $name,
			'slug'    => $slug,
			'file'    => $file,
			'type'    => 'category',
			'entries' => array(),
		);

		$result = self::write_file( $path, self::render_index_document( $doc, gmdate( 'c' ) ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		wp2brag_scan_cache_clear( $dir );

		return true;
	}

	/**
	 * Add the category documents seeded from `categories.csv` to a run.
	 *
	 * The files stay in the catalog when no post uses them yet, so answers
	 * from the Chat module can be filed under a category that has no BIO posts.
	 *
	 * @param array<string, array<string, mixed>> $docs Category docs keyed by slug.
	 * @return array<string, array<string, mixed>>
	 */
	private static function attach_seed_categories( array $docs ): array {
		foreach ( wp2brag_seed_categories() as $slug => $name ) {
			if ( isset( $docs[ $slug ] ) ) {
				continue;
			}

			$docs[ $slug ] = array(
				'name'    => (string) $name,
				'slug'    => (string) $slug,
				'file'    => 'cat-' . $slug . '.md',
				'type'    => 'category',
				'entries' => array(),
			);
		}

		return $docs;
	}

	/**
	 * Scan the docs folder, using the cached rows when the folder has not
	 * changed since the last run.
	 *
	 * @param string $dir Docs directory.
	 * @return array{topics:array<string, mixed>,categories:array<string, mixed>,tags:array<string, mixed>,extras:array<string, mixed>}
	 */
	private static function scan_documents( string $dir ): array {
		$cached = wp2brag_scan_cache_get( $dir );

		if (
			is_array( $cached )
			&& isset( $cached['topics'], $cached['categories'], $cached['tags'], $cached['extras'] )
		) {
			return $cached;
		}

		$scan = self::scan_documents_fresh( $dir );

		wp2brag_scan_cache_set( $dir, $scan );

		return $scan;
	}

	/**
	 * Read the docs folder once and classify every Markdown file.
	 *
	 * @param string $dir Docs directory.
	 * @return array{topics:array<string, mixed>,categories:array<string, mixed>,tags:array<string, mixed>,extras:array<string, mixed>}
	 */
	private static function scan_documents_fresh( string $dir ): array {
		$topics     = array();
		$categories = array();
		$tags       = array();
		$extras     = array();
		$paths      = glob( $dir . '*.md' );

		if ( ! is_array( $paths ) ) {
			$paths = array();
		}

		foreach ( $paths as $path ) {
			$file = basename( $path );

			if ( 'index.md' === $file ) {
				continue;
			}

			$meta     = self::read_document_meta( $path );
			$keywords = $meta['keywords'];

			// Hand-added files rarely carry keywords. Derive a searchable list
			// at scan time without rewriting the file.
			if ( '' === $keywords ) {
				$keywords = self::keywords_from(
					array(),
					array(),
					$meta['title'],
					array( $meta['questions'] ),
					$meta['summary']
				);
			}

			$entry = array(
				'name'      => $meta['title'],
				'file'      => $file,
				'type'      => $meta['type'],
				'slug'      => $meta['slug'],
				'count'     => $meta['count'],
				'updated'   => $meta['updated'],
				'summary'   => $meta['summary'],
				'keywords'  => $keywords,
				'questions' => $meta['questions'],
				'bytes'     => $meta['bytes'],
			);

			if ( 0 === strpos( $file, 'cat-' ) ) {
				$categories[ $file ] = $entry;
			} elseif ( 0 === strpos( $file, 'tag-' ) ) {
				$tags[ $file ] = $entry;
			} elseif ( 0 === strpos( $file, 'topic-' ) ) {
				$topics[ $file ] = $entry;
			} else {
				$extras[ $file ] = $entry;
			}
		}

		uasort( $topics, array( __CLASS__, 'compare_docs' ) );
		uasort( $categories, array( __CLASS__, 'compare_docs' ) );
		uasort( $tags, array( __CLASS__, 'compare_docs' ) );
		uasort( $extras, array( __CLASS__, 'compare_docs' ) );

		return array(
			'topics'     => $topics,
			'categories' => $categories,
			'tags'       => $tags,
			'extras'     => $extras,
		);
	}

	/**
	 * Read the front matter of a Markdown file.
	 *
	 * Only the first 8 KB is read, so a large document costs little to scan.
	 *
	 * @param string $path Absolute file path.
	 * @return array{title:string,type:string,slug:string,count:int,updated:string,summary:string,keywords:string,questions:string,bytes:int}
	 */
	private static function read_document_meta( string $path ): array {
		$file  = basename( $path );
		$head  = (string) @file_get_contents( $path, false, null, 0, 8192 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$bytes = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		$title     = '';
		$type      = '';
		$slug      = '';
		$updated   = '';
		$summary   = '';
		$keywords  = '';
		$questions = '';
		$count     = null;

		if ( preg_match( '/^---\s*\n(.*?)\n---\s*(?:\n|$)/s', $head, $m ) ) {
			$front = $m[1];

			if ( preg_match( '/^title:\s*(.+)$/m', $front, $tm ) ) {
				$title = trim( trim( $tm[1] ), "\"'" );
			}

			if ( preg_match( '/^type:\s*(.+)$/m', $front, $type_match ) ) {
				$type = trim( trim( $type_match[1] ), "\"'" );
			}

			if ( preg_match( '/^slug:\s*(.+)$/m', $front, $slug_match ) ) {
				$slug = trim( trim( $slug_match[1] ), "\"'" );
			}

			if ( preg_match( '/^updated:\s*(.+)$/m', $front, $um ) ) {
				$updated = trim( trim( $um[1] ), "\"'" );
			}

			if ( preg_match( '/^post_count:\s*(\d+)/m', $front, $cm ) ) {
				$count = (int) $cm[1];
			} elseif ( preg_match( '/^sections:\s*(\d+)/m', $front, $cm ) ) {
				$count = (int) $cm[1];
			}

			if ( preg_match( '/^summary:\s*(.+)$/m', $front, $sm ) ) {
				$summary = trim( trim( $sm[1] ), "\"'" );
			}

			if ( preg_match( '/^keywords:\s*(.+)$/m', $front, $km ) ) {
				$keywords = trim( trim( $km[1] ), "\"'" );
			}

			if ( preg_match( '/^questions:\s*(.+)$/m', $front, $qm ) ) {
				$questions = trim( trim( $qm[1] ), "\"'" );
			}
		}

		if ( '' === $title && preg_match( '/^#\s+(.+)$/m', $head, $hm ) ) {
			$title = trim( $hm[1] );
		}

		if ( '' === $title ) {
			$title = str_replace( array( '-', '_' ), ' ', preg_replace( '/\.md$/i', '', $file ) );
			$title = ucwords( trim( (string) $title ) );
		}

		$title     = html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$summary   = html_entity_decode( wp_strip_all_tags( $summary ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$keywords  = html_entity_decode( wp_strip_all_tags( $keywords ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$questions = html_entity_decode( wp_strip_all_tags( $questions ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$type      = trim( $type );
		$slug      = trim( $slug );

		if ( null === $count ) {
			$count = preg_match_all( '/^## /m', $head );
		}

		return array(
			'title'     => trim( $title ),
			'type'      => $type,
			'slug'      => $slug,
			'count'     => (int) $count,
			'updated'   => $updated,
			'summary'   => trim( $summary ),
			'keywords'  => trim( $keywords ),
			'questions' => trim( $questions ),
			'bytes'     => $bytes,
		);
	}

	/**
	 * Collect and normalise BIO posts.
	 *
	 * @return array{items:array<int, array<string, mixed>>,truncated:bool}
	 */
	private static function collect_items(): array {
		$max = wp2brag_max_posts();

		$args = array(
			'post_type'              => 'post',
			'post_status'            => wp2brag_post_statuses(),
			'posts_per_page'         => $max + 1,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => true,
		);

		/**
		 * Filter the get_posts() arguments used to find BIO posts.
		 *
		 * @param array<string, mixed> $args Query arguments.
		 */
		$args  = (array) apply_filters( 'wp2brag_post_query_args', $args );
		$posts = get_posts( $args );

		if ( ! is_array( $posts ) ) {
			$posts = array();
		}

		$truncated = count( $posts ) > $max;

		if ( $truncated ) {
			$posts = array_slice( $posts, 0, $max );
		}

		$prefix = wp2brag_bio_prefix();
		$items  = array();

		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$categories = self::post_categories( $post, $prefix );
			$has_meta   = '' !== (string) get_post_meta( (int) $post->ID, '_bio_question_id', true );

			if ( empty( $categories ) && ! $has_meta ) {
				continue;
			}

			if ( empty( $categories ) ) {
				$categories = array(
					array(
						'name' => $prefix . __( 'Uncategorised', 'cw-knowledge-base-and-ai-assistant' ),
						'slug' => sanitize_title( $prefix . 'uncategorised' ),
					),
				);
			}

			$items[] = array(
				'post'       => $post,
				'question'   => self::plain_text( get_the_title( $post ) ),
				'answer'     => self::answer_markdown( $post ),
				'status'     => (string) get_post_status( $post ),
				'updated'    => (string) get_post_modified_time( 'Y-m-d', false, $post ),
				'categories' => $categories,
				'tags'       => self::post_tags( $post ),
			);
		}

		return array(
			'items'     => $items,
			'truncated' => $truncated,
		);
	}

	/**
	 * BIO categories assigned to a post.
	 *
	 * @param WP_Post $post   Post object.
	 * @param string  $prefix BIO category prefix.
	 * @return array<int, array{name:string,slug:string}>
	 */
	private static function post_categories( WP_Post $post, string $prefix ): array {
		$terms = wp_get_post_categories( (int) $post->ID, array( 'fields' => 'all' ) );

		if ( ! is_array( $terms ) ) {
			return array();
		}

		$categories = array();

		foreach ( $terms as $term ) {
			if ( ! $term instanceof WP_Term ) {
				continue;
			}

			if ( 0 !== stripos( (string) $term->name, $prefix ) ) {
				continue;
			}

			$slug = self::safe_slug( (string) $term->slug, (string) $term->name );

			if ( '' === $slug ) {
				continue;
			}

			$categories[ $slug ] = array(
				'name' => (string) $term->name,
				'slug' => $slug,
			);
		}

		return array_values( $categories );
	}

	/**
	 * Tags assigned to a post.
	 *
	 * @param WP_Post $post Post object.
	 * @return array<int, array{name:string,slug:string}>
	 */
	private static function post_tags( WP_Post $post ): array {
		$terms = wp_get_post_tags( (int) $post->ID, array( 'fields' => 'all' ) );

		if ( ! is_array( $terms ) ) {
			return array();
		}

		$tags = array();

		foreach ( $terms as $term ) {
			if ( ! $term instanceof WP_Term ) {
				continue;
			}

			$slug = self::safe_slug( (string) $term->slug, (string) $term->name );

			if ( '' === $slug ) {
				continue;
			}

			$tags[ $slug ] = array(
				'name' => (string) $term->name,
				'slug' => $slug,
			);
		}

		return array_values( $tags );
	}

	/**
	 * Sort two document rows by name.
	 *
	 * @param array<string, mixed> $a First document.
	 * @param array<string, mixed> $b Second document.
	 * @return int
	 */
	public static function compare_docs( array $a, array $b ): int {
		return strcasecmp( (string) $a['name'], (string) $b['name'] );
	}

	/**
	 * Group collected items into one canonical topic document per post.
	 *
	 * The answers are written once, here, instead of being copied into every
	 * category and tag file the post belongs to.
	 *
	 * @param array<int, array<string, mixed>> $items Collected items.
	 * @return array<int, array<string, mixed>> Topic rows keyed by post ID.
	 */
	private static function group_topics( array $items ): array {
		$topics = array();
		$used   = array();

		foreach ( $items as $item ) {
			$post = $item['post'];
			$id   = (int) $post->ID;

			if ( ! isset( $topics[ $id ] ) ) {
				$title = self::plain_text( (string) $item['question'] );
				$slug  = self::safe_slug( (string) $post->post_name, $title );
				$base  = 'topic-' . $slug;

				if ( isset( $used[ $base ] ) ) {
					$base .= '-' . $id;
				}

				$used[ $base ] = true;

				$topics[ $id ] = array(
					'name'       => '' !== $title ? $title : sprintf(
						/* translators: %d: post ID */
						__( 'Post %d', 'cw-knowledge-base-and-ai-assistant' ),
						$id
					),
					'slug'       => $slug,
					'file'       => $base . '.md',
					'post_id'    => $id,
					'items'      => array(),
					'categories' => array(),
					'tags'       => array(),
					'updated'    => (string) $item['updated'],
				);
			}

			$topics[ $id ]['items'][] = $item;

			foreach ( (array) $item['categories'] as $category ) {
				if ( ! isset( $topics[ $id ]['categories'][ (string) $category['slug'] ] ) ) {
					$topics[ $id ]['categories'][ (string) $category['slug'] ] = (string) $category['name'];
				}
			}

			foreach ( (array) $item['tags'] as $tag ) {
				if ( ! isset( $topics[ $id ]['tags'][ (string) $tag['slug'] ] ) ) {
					$topics[ $id ]['tags'][ (string) $tag['slug'] ] = (string) $tag['name'];
				}
			}

			if ( strcmp( (string) $item['updated'], (string) $topics[ $id ]['updated'] ) > 0 ) {
				$topics[ $id ]['updated'] = (string) $item['updated'];
			}
		}

		uasort(
			$topics,
			static function ( array $a, array $b ): int {
				return strcasecmp( (string) $a['name'], (string) $b['name'] );
			}
		);

		return $topics;
	}

	/**
	 * Build category or tag index rows from the topic documents.
	 *
	 * @param array<int, array<string, mixed>> $topics Topic rows.
	 * @param string                           $key    Topic key holding the terms.
	 * @param string                           $type   category|tag.
	 * @return array<string, array<string, mixed>>
	 */
	private static function build_term_docs( array $topics, string $key, string $type ): array {
		$docs = array();

		foreach ( $topics as $topic ) {
			foreach ( (array) $topic[ $key ] as $slug => $name ) {
				if ( ! isset( $docs[ $slug ] ) ) {
					$docs[ $slug ] = array(
						'name'    => (string) $name,
						'slug'    => (string) $slug,
						'file'    => ( 'category' === $type ? 'cat-' : 'tag-' ) . $slug . '.md',
						'type'    => $type,
						'entries' => array(),
					);
				}

				$docs[ $slug ]['entries'][] = $topic;
			}
		}

		return $docs;
	}

	/**
	 * Render one canonical topic document.
	 *
	 * Front matter carries the summary and keywords used by the compact index;
	 * the body holds one "## " section per question.
	 *
	 * @param array<string, mixed> $topic Topic row.
	 * @return string
	 */
	private static function render_topic( array $topic ): string {
		$items    = (array) $topic['items'];
		$first    = isset( $items[0]['answer'] ) ? (string) $items[0]['answer'] : '';
		$headings = array();
		$answers  = array();
		$lines    = array();

		foreach ( $items as $item ) {
			$headings[] = (string) $item['question'];
			$answers[]  = mb_substr( (string) $item['answer'], 0, 300 );
		}

		$keywords = self::keywords_from(
			(array) $topic['categories'],
			(array) $topic['tags'],
			(string) $topic['name'],
			$headings,
			implode( ' ', $answers )
		);

		$lines[] = '---';
		$lines[] = 'title: ' . self::yaml( self::plain_text( (string) $topic['name'] ) );
		$lines[] = 'type: topic';
		$lines[] = 'slug: ' . self::yaml( (string) $topic['slug'] );
		$lines[] = 'summary: ' . self::yaml( self::summary_from( $first, 160 ) );
		$lines[] = 'keywords: ' . self::yaml( $keywords );
		$lines[] = 'questions: ' . self::yaml( implode( ', ', array_slice( array_filter( $headings ), 0, 12 ) ) );
		$lines[] = 'updated: ' . self::yaml( (string) $topic['updated'] );
		$lines[] = 'sections: ' . count( $items );
		$lines[] = 'post_id: ' . (int) $topic['post_id'];
		$lines[] = 'source: wordpress';
		$lines[] = '---';
		$lines[] = '';

		foreach ( $items as $item ) {
			$question = self::plain_text( (string) $item['question'] );
			$lines[]  = '## ' . ( '' !== $question ? $question : __( '(Untitled question)', 'cw-knowledge-base-and-ai-assistant' ) );
			$lines[]  = '';
			$lines[]  = (string) $item['answer'];
			$lines[]  = '';

			$meta = array();

			if ( ! empty( $item['categories'] ) ) {
				$meta[] = 'Categories: ' . implode( ', ', wp_list_pluck( (array) $item['categories'], 'name' ) );
			}

			if ( ! empty( $item['tags'] ) ) {
				$meta[] = 'Tags: ' . implode( ', ', wp_list_pluck( (array) $item['tags'], 'name' ) );
			}

			if ( '' !== (string) $item['updated'] ) {
				$meta[] = 'Updated ' . (string) $item['updated'];
			}

			if ( ! empty( $meta ) ) {
				$lines[] = '_' . implode( ' · ', $meta ) . '_';
				$lines[] = '';
			}
		}

		return implode( chr( 10 ), $lines ) . chr( 10 );
	}

	/**
	 * Render one category or tag index document.
	 *
	 * The body lists the topics that belong to the term with a one-line gloss
	 * each, so the answer text is not duplicated into every term file.
	 *
	 * @param array<string, mixed> $doc     Term row.
	 * @param string               $updated Generation timestamp.
	 * @return string
	 */
	private static function render_index_document( array $doc, string $updated ): string {
		$name          = self::plain_text( (string) $doc['name'] );
		$entries       = (array) $doc['entries'];
		$summaries     = isset( $doc['summaries'] ) && is_array( $doc['summaries'] ) ? $doc['summaries'] : array();
		$lines         = array();
		$names         = array();
		$question_list = array();
		$answer_text   = array();

		foreach ( $entries as $entry ) {
			$question_list[] = self::plain_text( (string) $entry['name'] );
			$answer_text[]   = isset( $entry['items'][0]['answer'] ) ? (string) $entry['items'][0]['answer'] : '';
		}

		foreach ( $summaries as $entry ) {
			$question_list[] = self::plain_text( (string) $entry['question'] );
			$answer_text[]   = (string) $entry['answer'];
		}

		$question_list = array_values( array_filter( array_unique( $question_list ) ) );
		$names         = array_slice( $question_list, 0, 6 );

		if ( ! empty( $entries ) ) {
			$summary = sprintf(
				/* translators: 1: number of topics, 2: topic names */
				_n( '%1$d topic: %2$s', '%1$d topics: %2$s', count( $entries ), 'cw-knowledge-base-and-ai-assistant' ),
				count( $entries ),
				implode( ', ', $names )
			);
		} elseif ( ! empty( $summaries ) ) {
			$summary = sprintf(
				/* translators: 1: number of summary entries, 2: question names */
				_n( '%1$d chat summary: %2$s', '%1$d chat summaries: %2$s', count( $summaries ), 'cw-knowledge-base-and-ai-assistant' ),
				count( $summaries ),
				implode( ', ', $names )
			);
		} else {
			$summary = __( 'No topics.', 'cw-knowledge-base-and-ai-assistant' );
		}

		$keywords = self::keywords_from(
			array( $name ),
			array(),
			$name,
			array_slice( $question_list, 0, 30 ),
			implode(
				' ',
				array_map(
					static function ( string $text ): string {
						return mb_substr( $text, 0, 300 );
					},
					array_slice( $answer_text, 0, 20 )
				)
			)
		);

		$lines[] = '---';
		$lines[] = 'title: ' . self::yaml( $name );
		$lines[] = 'type: ' . (string) $doc['type'];
		$lines[] = 'slug: ' . self::yaml( (string) $doc['slug'] );
		$lines[] = 'summary: ' . self::yaml( self::summary_from( $summary, 160 ) );
		$lines[] = 'keywords: ' . self::yaml( $keywords );
		$lines[] = 'questions: ' . self::yaml( implode( ', ', array_slice( $question_list, 0, 12 ) ) );
		$lines[] = 'updated: ' . self::yaml( $updated );
		$lines[] = 'post_count: ' . count( $entries );

		if ( ! empty( $summaries ) ) {
			$lines[] = 'summary_count: ' . count( $summaries );
		}

		$lines[] = 'source: wordpress';
		$lines[] = '---';
		$lines[] = '';
		$lines[] = '# ' . $name;
		$lines[] = '';
		if ( 'category' === (string) $doc['type'] && empty( $entries ) && ! empty( $summaries ) ) {
			$intro = sprintf(
				/* translators: 1: category name, 2: summary count */
				__( 'Biography answers filed under the “%1$s” category (%2$d). Extracted from chats and topic documents.', 'cw-knowledge-base-and-ai-assistant' ),
				$name,
				count( $summaries )
			);
		} elseif ( 'category' === (string) $doc['type'] ) {
			$intro = sprintf(
				/* translators: 1: category name, 2: topic count */
				__( 'Biography topics in the “%1$s” category (%2$d). Each link opens the topic document that holds the answers.', 'cw-knowledge-base-and-ai-assistant' ),
				$name,
				count( $entries )
			);
		} else {
			$intro = sprintf(
				/* translators: 1: tag name, 2: topic count */
				__( 'Biography topics tagged “%1$s” (%2$d). Each link opens the topic document that holds the answers.', 'cw-knowledge-base-and-ai-assistant' ),
				$name,
				count( $entries )
			);
		}

		$lines[] = $intro;
		$lines[] = '';
		$lines[] = '## Topics';
		$lines[] = '';

		if ( empty( $entries ) ) {
			$lines[] = '_' . __( 'No topics.', 'cw-knowledge-base-and-ai-assistant' ) . '_';
		} else {
			foreach ( $entries as $entry ) {
				$answer = isset( $entry['items'][0]['answer'] ) ? (string) $entry['items'][0]['answer'] : '';
				$gloss  = self::summary_from( $answer, 110 );
				$line   = '- [' . self::link_text( (string) $entry['name'] ) . '](' . $entry['file'] . ')';

				if ( '' !== $gloss ) {
					$line .= ' — ' . $gloss;
				}

				$lines[] = $line;
			}
		}

		$lines[] = '';

		return implode( chr( 10 ), $lines ) . chr( 10 ) . self::render_summary_block( $summaries );
	}

	/**
	 * Delete generated files that no longer belong to a post.
	 *
	 * Only `cat-`, `tag-` and `topic-` files are considered, so hand-added
	 * documents and chat transcripts are never touched.
	 *
	 * @param string             $dir  Docs directory.
	 * @param array<int, string> $keep File names written by this run.
	 * @return int Number of files removed.
	 */
	private static function remove_stale( string $dir, array $keep ): int {
		$removed = 0;
		$seeded  = array();
		$paths   = glob( $dir . '*.md' );
		$paths   = is_array( $paths ) ? $paths : array();

		// Seeded category files are kept even when they have no posts left.
		foreach ( array_keys( wp2brag_seed_categories() ) as $seed_slug ) {
			$seeded[] = 'cat-' . $seed_slug . '.md';
		}

		foreach ( $paths as $path ) {
			$file = basename( $path );

			if ( in_array( $file, $keep, true ) || in_array( $file, $seeded, true ) ) {
				continue;
			}

			if (
				0 !== strpos( $file, 'cat-' )
				&& 0 !== strpos( $file, 'tag-' )
				&& 0 !== strpos( $file, 'topic-' )
			) {
				continue;
			}

			if ( wp_delete_file( $path ) ) {
				$removed++;
			}
		}

		return $removed;
	}

	/**
	 * Short single-line gloss for front matter and index rows.
	 *
	 * @param string $text  Raw Markdown.
	 * @param int    $limit Maximum characters.
	 * @return string
	 */
	private static function summary_from( string $text, int $limit = 150 ): string {
		$text = str_replace( array( '**', '__', '##', '#', '`', '*', '_', '>', '[', ']' ), ' ', $text );
		$text = self::plain_text( $text );

		// Removing markup leaves a space before punctuation: "Leeds ." -> "Leeds."
		$text = str_replace(
			array( ' .', ' ,', ' ;', ' :', ' !', ' ?', ' )' ),
			array( '.', ',', ';', ':', '!', '?', ')' ),
			$text
		);

		if ( '' === $text ) {
			return '';
		}

		if ( mb_strlen( $text ) > $limit ) {
			$window = mb_substr( $text, 0, $limit + 1 );

			// Prefer the first complete sentence when it is long enough to be
			// informative; otherwise fall back to the last whole word.
			if ( preg_match( '/^(.+?[.!?])(?:\s|$)/u', $window, $sentence ) ) {
				$candidate = trim( (string) $sentence[1] );

				$minimum = max( 12, min( 30, (int) ( $limit * 0.15 ) ) );

				if ( mb_strlen( $candidate ) >= $minimum ) {
					return $candidate;
				}
			}

			$cut   = mb_substr( $text, 0, $limit );
			$space = mb_strrpos( $cut, ' ' );

			if ( false !== $space && $space > (int) ( $limit * 0.6 ) ) {
				$cut = mb_substr( $cut, 0, (int) $space );
			}

			$text = rtrim( $cut, ' ,.;:-' ) . '…';
		}

		return $text;
	}

	/**
	 * Build a searchable keyword list from names, headings and answer text.
	 *
	 * Category and tag names are kept as display labels without the BIO
	 * prefix. Title, headings and answer words are added lower-case through
	 * the shared tokenizer, then the list is capped. The order is deliberate:
	 * curated names first, then the words a question is likely to use.
	 *
	 * @param array<string, string> $categories Category slug => name.
	 * @param array<string, string> $tags       Tag slug => name.
	 * @param string                $title      Document title.
	 * @param array<int, string>    $headings   Section questions or headings.
	 * @param string                $answer     Answer text.
	 * @param int                   $limit      Maximum keywords.
	 * @return string Comma-separated keyword list.
	 */
	private static function keywords_from( array $categories, array $tags, string $title = '', array $headings = array(), string $answer = '', int $limit = 24 ): string {
		$terms = array();
		$seen  = array();

		foreach ( array_merge( array_values( $categories ), array_values( $tags ) ) as $name ) {
			$label = self::keyword_label( (string) $name );

			if ( '' !== $label && ! isset( $seen[ strtolower( $label ) ] ) ) {
				$terms[]                             = $label;
				$seen[ strtolower( $label ) ]        = true;
			}
		}

		$text = $title . ' ' . implode( ' ', $headings ) . ' ' . $answer;

		foreach ( self::tokens( $text ) as $token ) {
			if ( isset( $seen[ $token ] ) ) {
				continue;
			}

			$terms[]              = $token;
			$seen[ $token ]       = true;

			if ( count( $terms ) >= $limit ) {
				break;
			}
		}

		return implode( ', ', array_slice( $terms, 0, $limit ) );
	}

	/**
	 * Strip the BIO prefix and commas from a keyword label.
	 *
	 * @param string $name Category or tag name.
	 * @return string
	 */
	private static function keyword_label( string $name ): string {
		$name = self::plain_text( self::strip_category_prefix( $name ) );
		$name = str_replace( ',', ' ', $name );

		return trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
	}

	/**
	 * Compact a keyword list for one index row.
	 *
	 * @param string $keywords Comma-separated keywords.
	 * @param int    $limit    Maximum terms.
	 * @param int    $chars    Maximum characters.
	 * @return string
	 */
	private static function compact_keywords( string $keywords, int $limit = 8, int $chars = 90 ): string {
		$parts = preg_split( '/\s*,\s*/u', $keywords );
		$parts = is_array( $parts ) ? $parts : array();
		$out   = array();
		$seen  = array();

		foreach ( $parts as $part ) {
			$part = self::plain_text( (string) $part );
			$key  = strtolower( $part );

			if ( '' === $part || isset( $seen[ $key ] ) ) {
				continue;
			}

			$candidate = implode( ', ', array_merge( $out, array( $part ) ) );

			if ( mb_strlen( $candidate ) > $chars ) {
				break;
			}

			$out[]        = $part;
			$seen[ $key ] = true;

			if ( count( $out ) >= $limit ) {
				break;
			}
		}

		return implode( ', ', $out );
	}

	/**
	 * Render the compact index.
	 *
	 * One short row per document: link, summary, section count. The summaries
	 * are what let the assistant choose a file without opening several.
	 *
	 * @param int                  $post_count Source post count.
	 * @param array<string, mixed> $topics     Topic documents.
	 * @param array<string, mixed> $categories Category documents.
	 * @param array<string, mixed> $tags       Tag documents.
	 * @param array<string, mixed> $extras     Additional Markdown documents.
	 * @param string               $generated  Generation timestamp.
	 * @return string
	 */
	private static function render_index( int $post_count, array $topics, array $categories, array $tags, array $extras, string $generated ): string {
		$lines   = array();
		$lines[] = '# WP2B Chat knowledge base';
		$lines[] = '';
		$lines[] = 'Generated: ' . $generated;
		$lines[] = 'Source posts: ' . $post_count;

		$document_line = count( $topics ) . ' ' . _n( 'topic', 'topics', count( $topics ), 'cw-knowledge-base-and-ai-assistant' ) . ', ' .
			count( $categories ) . ' ' . _n( 'category', 'categories', count( $categories ), 'cw-knowledge-base-and-ai-assistant' ) . ', ' .
			count( $tags ) . ' ' . _n( 'tag', 'tags', count( $tags ), 'cw-knowledge-base-and-ai-assistant' );

		if ( ! empty( $extras ) ) {
			$document_line .= ', ' . count( $extras ) . ' additional ' . _n( 'document', 'documents', count( $extras ), 'cw-knowledge-base-and-ai-assistant' );
		}

		$lines[] = 'Documents: ' . $document_line . '.';
		$lines[] = '';
		$lines[] = wp2brag_index_intro();
		$lines[] = '';
		$lines[] = '## Topics';
		$lines[] = '';

		if ( empty( $topics ) ) {
			$lines[] = '_No topic documents found._';
		} else {
			foreach ( $topics as $doc ) {
				$lines[] = self::index_row( $doc, 'question' );
			}
		}

		$lines[] = '';
		$lines[] = '## Categories';
		$lines[] = '';

		if ( empty( $categories ) ) {
			$lines[] = '_No BIO categories found._';
		} else {
			foreach ( $categories as $doc ) {
				$lines[] = self::index_row( $doc, 'topic' );
			}
		}

		$lines[] = '';
		$lines[] = '## Tags';
		$lines[] = '';

		if ( empty( $tags ) ) {
			$lines[] = '_No tags found._';
		} else {
			foreach ( $tags as $doc ) {
				$lines[] = self::index_row( $doc, 'topic' );
			}
		}

		if ( ! empty( $extras ) ) {
			$lines[] = '';
			$lines[] = '## Additional documents';
			$lines[] = '';

			foreach ( $extras as $doc ) {
				$lines[] = self::index_row( $doc, 'section' );
			}
		}

		return implode( chr( 10 ), $lines ) . chr( 10 );
	}

	/**
	 * One index row: link, one-line summary and a section count.
	 *
	 * @param array<string, mixed> $doc  Document row.
	 * @param string               $unit Unit noun: question|topic|section.
	 * @return string
	 */
	private static function index_row( array $doc, string $unit ): string {
		$count = self::doc_count( $doc );
		$gloss = '';

		if ( isset( $doc['summary'] ) && '' !== trim( (string) $doc['summary'] ) ) {
			$gloss = self::summary_from( (string) $doc['summary'], 120 );
		} elseif ( isset( $doc['entries'] ) && is_array( $doc['entries'] ) && ! empty( $doc['entries'] ) ) {
			// Category and tag rows built in memory carry no summary yet.
			$names = array();

			foreach ( array_slice( $doc['entries'], 0, 3 ) as $entry ) {
				if ( isset( $entry['name'] ) ) {
					$names[] = (string) $entry['name'];
				}
			}

			if ( ! empty( $names ) ) {
				$gloss = self::summary_from( implode( ', ', $names ), 120 );
			}
		} elseif ( ! empty( $doc['summaries'] ) && isset( $doc['summaries'][0]['question'] ) ) {
			$gloss = self::summary_from( (string) $doc['summaries'][0]['question'], 120 );
		} elseif ( isset( $doc['items'][0]['answer'] ) ) {
			$gloss = self::summary_from( (string) $doc['items'][0]['answer'], 120 );
		}

		$keywords = isset( $doc['keywords'] ) ? trim( (string) $doc['keywords'] ) : '';

		if ( '' === $keywords ) {
			$keywords = self::keywords_from(
				array(),
				array(),
				(string) $doc['name'],
				isset( $doc['questions'] ) ? array( (string) $doc['questions'] ) : array(),
				(string) $gloss
			);
		}

		$keywords = self::compact_keywords( $keywords );
		$line     = '- [' . self::link_text( (string) $doc['name'] ) . '](' . $doc['file'] . ')';

		if ( '' !== $gloss ) {
			$line .= ' — ' . $gloss;
		}

		if ( '' !== $keywords ) {
			$line .= ( '' !== $gloss ? ' · ' : ' — ' ) . $keywords;
		}

		if ( $count > 0 ) {
			$line .= ' (' . $count . ' ' . $unit . ( 1 === $count ? '' : 's' ) . ')';
		}

		return $line;
	}

	/**
	 * Question/section count for an index row.
	 *
	 * @param array<string, mixed> $doc Document row.
	 * @return int
	 */
	private static function doc_count( array $doc ): int {
		if ( isset( $doc['count'] ) ) {
			return (int) $doc['count'];
		}

		if ( isset( $doc['posts'] ) ) {
			return count( (array) $doc['posts'] );
		}

		if ( isset( $doc['items'] ) ) {
			return count( (array) $doc['items'] );
		}

		if ( isset( $doc['entries'] ) ) {
			return count( (array) $doc['entries'] );
		}

		return 0;
	}

	/**
	 * Write a Markdown file atomically.
	 *
	 * @param string $path     Destination path.
	 * @param string $contents File contents.
	 * @return true|\WP_Error
	 */
	private static function write_file( string $path, string $contents ) {
		$tmp = $path . '.wp2brag-' . uniqid( '', true ) . '.tmp';
		$ok  = @file_put_contents( $tmp, $contents ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $ok ) {
			return new WP_Error(
				'wp2brag_write_failed',
				sprintf(
					/* translators: %s: file path */
					__( 'Could not write %s. Check folder permissions.', 'cw-knowledge-base-and-ai-assistant' ),
					$path
				)
			);
		}

		$filesystem = self::filesystem();

		if ( ! $filesystem || ! $filesystem->move( $tmp, $path, true ) ) {
			wp_delete_file( $tmp );

			return new WP_Error(
				'wp2brag_rename_failed',
				sprintf(
					/* translators: %s: file path */
					__( 'Could not replace %s. Check folder permissions.', 'cw-knowledge-base-and-ai-assistant' ),
					$path
				)
			);
		}

		// Any write invalidates the cached scan of that folder.
		wp2brag_scan_cache_clear( trailingslashit( dirname( $path ) ) );

		return true;
	}

	/**
	 * Convert post content to Markdown.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private static function answer_markdown( WP_Post $post ): string {
		$content = (string) $post->post_content;

		if ( '' === trim( $content ) ) {
			return wp2brag_empty_answer_text();
		}

		$content = apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core content filter.
		$content = strip_shortcodes( (string) $content );
		$markdown = self::html_to_markdown( (string) $content );

		return '' !== trim( $markdown ) ? trim( $markdown ) : wp2brag_empty_answer_text();
	}

	/**
	 * Convert a limited set of HTML into readable Markdown.
	 *
	 * @param string $html Raw HTML.
	 * @return string
	 */
	public static function html_to_markdown( string $html ): string {
		$html = (string) $html;

		if ( '' === trim( $html ) ) {
			return '';
		}

		$html = str_replace( array( "\r\n", "\r" ), "\n", $html );
		$html = preg_replace( '#<(script|style|noscript|iframe)\b[^>]*>.*?</\1>#is', '', $html );
		$html = preg_replace( '/<!--.*?-->/s', '', (string) $html );

		$blocks = array();
		$seq    = 0;

		$html = preg_replace_callback(
			'#<pre\b[^>]*>(.*?)</pre>#is',
			static function ( $m ) use ( &$blocks, &$seq ) {
				$code            = html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$key             = "\x02PRE" . ( ++$seq ) . "\x03";
				$blocks[ $key ]  = "\n\n```\n" . trim( $code, "\n" ) . "\n```\n\n";
				return $key;
			},
			(string) $html
		);

		$inline = array();
		$html   = preg_replace_callback(
			'#<code\b[^>]*>(.*?)</code>#is',
			static function ( $m ) use ( &$inline, &$seq ) {
				$code            = html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$key             = "\x02CODE" . ( ++$seq ) . "\x03";
				$inline[ $key ]  = '`' . str_replace( '`', '\\`', trim( $code ) ) . '`';
				return $key;
			},
			(string) $html
		);

		$html = preg_replace( '#<br\s*/?>#i', "\n", (string) $html );
		$html = preg_replace( '#<hr\s*/?>#i', "\n\n---\n\n", (string) $html );

		$html = preg_replace_callback(
			'#<h([1-6])\b[^>]*>(.*?)</h\1>#is',
			static function ( $m ) {
				return "\n\n" . str_repeat( '#', (int) $m[1] ) . ' ' . trim( wp_strip_all_tags( $m[2] ) ) . "\n\n";
			},
			(string) $html
		);

		$html = preg_replace( '#<(strong|b)\b[^>]*>(.*?)</\1>#is', '**$2**', (string) $html );
		$html = preg_replace( '#<(em|i)\b[^>]*>(.*?)</\1>#is', '*$2*', (string) $html );

		$html = preg_replace_callback(
			'#<a\b[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
			static function ( $m ) {
				$text = trim( wp_strip_all_tags( $m[3] ) );
				$url  = str_replace( array( ' ', '(', ')' ), array( '%20', '%28', '%29' ), $m[2] );
				return '' === $text ? $url : '[' . $text . '](' . $url . ')';
			},
			(string) $html
		);

		$html = preg_replace_callback(
			'#<img\b[^>]*>#is',
			static function ( $m ) {
				$tag = $m[0];
				$src = '';
				$alt = '';

				if ( preg_match( '#src=(["\'])(.*?)\1#is', $tag, $sm ) ) {
					$src = $sm[2];
				}

				if ( preg_match( '#alt=(["\'])(.*?)\1#is', $tag, $am ) ) {
					$alt = $am[2];
				}

				if ( '' === $src ) {
					return '';
				}

				return '![' . trim( wp_strip_all_tags( $alt ) ) . '](' . str_replace( ' ', '%20', $src ) . ')';
			},
			(string) $html
		);

		$html = preg_replace_callback(
			'#<blockquote\b[^>]*>(.*?)</blockquote>#is',
			static function ( $m ) {
				$inner = preg_replace( '#<br\s*/?>|</p>#i', "\n", $m[1] );
				$inner = trim( wp_strip_all_tags( (string) $inner ) );
				$inner = preg_replace( '/\n{2,}/', "\n", (string) $inner );
				$lines = array();

				foreach ( explode( "\n", (string) $inner ) as $line ) {
					$lines[] = '> ' . trim( $line );
				}

				return "\n\n" . implode( "\n", $lines ) . "\n\n";
			},
			(string) $html
		);

		$html = preg_replace_callback(
			'#<ol\b[^>]*>(.*?)</ol>#is',
			static function ( $m ) {
				$items = preg_split( '#<li\b[^>]*>#i', $m[1] );
				$out   = array();
				$n     = 1;

				foreach ( $items as $item ) {
					$item = trim( wp_strip_all_tags( $item ) );

					if ( '' === $item ) {
						continue;
					}

					$out[] = $n . '. ' . $item;
					$n++;
				}

				return "\n\n" . implode( "\n", $out ) . "\n\n";
			},
			(string) $html
		);

		$html = preg_replace_callback(
			'#<ul\b[^>]*>(.*?)</ul>#is',
			static function ( $m ) {
				$items = preg_split( '#<li\b[^>]*>#i', $m[1] );
				$out   = array();

				foreach ( $items as $item ) {
					$item = trim( wp_strip_all_tags( $item ) );

					if ( '' === $item ) {
						continue;
					}

					$out[] = '- ' . $item;
				}

				return "\n\n" . implode( "\n", $out ) . "\n\n";
			},
			(string) $html
		);

		// Remaining block-level tags become paragraph breaks.
		$html = preg_replace(
			'#</?(p|div|section|article|header|footer|table|thead|tbody|tr|figure|figcaption)\b[^>]*>#i',
			"\n\n",
			(string) $html
		);

		$html = preg_replace( '#<[^>]*>#', '', (string) $html );
		$html = html_entity_decode( (string) $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		$html = preg_replace( '/[ \t]+\n/', "\n", (string) $html );
		$html = preg_replace( '/\n{3,}/', "\n\n", (string) $html );
		$html = trim( (string) $html );

		if ( $blocks ) {
			$html = strtr( $html, $blocks );
		}

		if ( $inline ) {
			$html = strtr( $html, $inline );
		}

		return trim( $html );
	}

	/**
	 * Plain text with collapsed whitespace.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private static function plain_text( string $text ): string {
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text );

		return trim( (string) $text );
	}

	/**
	 * Markdown link label without brackets or newlines.
	 *
	 * @param string $text Raw label.
	 * @return string
	 */
	private static function link_text( string $text ): string {
		$text = self::plain_text( $text );

		return str_replace( array( '\\', '[', ']' ), array( '\\\\', '\\[', '\\]' ), $text );
	}

	/**
	 * Quote a value for YAML front matter.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function yaml( string $value ): string {
		$value = str_replace( array( '\\', '"', "\n", "\r" ), array( '\\\\', '\\"', ' ', ' ' ), $value );

		return '"' . $value . '"';
	}

	/**
	 * Safe filename slug.
	 *
	 * @param string $slug Fallback slug.
	 * @param string $name Fallback name.
	 * @return string
	 */
	private static function safe_slug( string $slug, string $name ): string {
		$slug = sanitize_title( $slug );

		if ( '' === $slug ) {
			$slug = sanitize_title( $name );
		}

		$slug = sanitize_file_name( $slug );
		$slug = preg_replace( '/[^a-z0-9-]/', '', strtolower( $slug ) );
		$slug = trim( (string) $slug, '-' );

		return '' !== $slug ? $slug : substr( md5( $name ), 0, 8 );
	}

	/**
	 * Build chat summaries inside the BIO category documents.
	 *
	 * Reads every `chat-*.md` transcript and `topic-*.md` document, extracts
	 * their question and answer sections, files each entry under the matching
	 * `cat-bio-*.md` category and appends a generated summary block. Topics
	 * already carry their categories, so they are filed directly; chat answers
	 * are matched against the category names and topic titles.
	 *
	 * The merged entries are kept in `.wp2brag-summaries.json`, so a later
	 * **Regenerate catalog** run re-applies them to the rebuilt category files
	 * instead of losing them. Processed transcripts are then moved into
	 * `archive/`; topic documents stay in the catalog and are read again on
	 * the next run. Nothing is deleted except the retired `chat-messages.md`.
	 *
	 * @return array<string, mixed>|\WP_Error Summary on success, WP_Error on failure.
	 */
	public static function create_chat_summary() {
		$dir = wp2brag_ensure_docs_dir();

		if ( '' === $dir ) {
			return new WP_Error(
				'wp2brag_no_dir',
				__( 'The uploads folder could not be created. Check upload permissions.', 'cw-knowledge-base-and-ai-assistant' )
			);
		}

		if ( ! wp_is_writable( $dir ) ) {
			return new WP_Error(
				'wp2brag_not_writable',
				sprintf(
					/* translators: %s: directory path */
					__( 'The docs folder is not writable: %s', 'cw-knowledge-base-and-ai-assistant' ),
					$dir
				)
			);
		}

		$archive = trailingslashit( $dir . 'archive' );

		if ( ! self::ensure_archive_dir( $archive ) ) {
			return new WP_Error(
				'wp2brag_no_archive',
				sprintf(
					/* translators: %s: directory path */
					__( 'The archive folder could not be created: %s', 'cw-knowledge-base-and-ai-assistant' ),
					$archive
				)
			);
		}

		$transcripts = self::chat_transcripts( $dir );
		$topic_paths = glob( $dir . 'topic-*.md' );
		$topic_paths = is_array( $topic_paths ) ? $topic_paths : array();

		if ( empty( $transcripts ) && empty( $topic_paths ) ) {
			return new WP_Error(
				'wp2brag_no_sources',
				__( 'No chat-*.md or topic-*.md files were found to summarise.', 'cw-knowledge-base-and-ai-assistant' )
			);
		}

		$now     = gmdate( 'c' );
		$records = array();
		$files   = 0;
		$topics  = 0;

		foreach ( $transcripts as $path ) {
			$parsed = self::parse_transcript( $path );

			if ( null === $parsed ) {
				continue;
			}

			$files++;

			foreach ( $parsed['items'] as $item ) {
				$records[] = array(
					'question'       => (string) $item['question'],
					'answer'         => (string) $item['answer'],
					'date'           => (string) $item['date'],
					'sources'        => array( basename( $path ) ),
					'category_terms' => array(),
				);
			}
		}

		foreach ( $topic_paths as $path ) {
			$parsed = self::parse_topic_document( $path );

			if ( empty( $parsed ) ) {
				continue;
			}

			$topics++;

			foreach ( $parsed as $record ) {
				$records[] = $record;
			}
		}

		if ( empty( $records ) ) {
			return new WP_Error(
				'wp2brag_no_messages',
				__( 'The transcripts and topic documents did not contain any answers to summarise.', 'cw-knowledge-base-and-ai-assistant' )
			);
		}

		$vocab = self::category_vocabulary( $dir, $records );
		$store = self::load_summary_store( $dir );
		$added = 0;
		$merged = 0;

		foreach ( $records as $record ) {
			$categories = array();

			foreach ( (array) $record['category_terms'] as $term ) {
				$slug = self::safe_slug( (string) $term['slug'], (string) $term['name'] );

				if ( '' === $slug ) {
					continue;
				}

				$categories[ $slug ] = array(
					'slug' => $slug,
					'name' => (string) $term['name'],
				);
			}

			if ( empty( $categories ) ) {
				foreach ( self::classify_record( $record, $vocab ) as $slug => $name ) {
					$categories[ $slug ] = array(
						'slug' => $slug,
						'name' => $name,
					);
				}
			}

			$outcome = self::merge_summary_entry( $store, $record, array_values( $categories ), $now );

			if ( 'added' === $outcome ) {
				$added++;
			} elseif ( 'merged' === $outcome ) {
				$merged++;
			}
		}

		$dropped = self::cap_summary_store( $store );
		$saved   = self::save_summary_store( $dir, $store );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		// Topic documents stay in the folder: they are the canonical BIO
		// answers and are read again on the next run, so their category links
		// must be kept.
		$refreshed = self::refresh_category_files( $dir, $now );

		if ( is_wp_error( $refreshed ) ) {
			return $refreshed;
		}

		// The one-document digest is retired in favour of the category blocks.
		$legacy = $dir . 'chat-messages.md';

		if ( file_exists( $legacy ) ) {
			wp_delete_file( $legacy );
		}

		// Only chat transcripts are consumed. BIO topic documents and any
		// hand-added Markdown remain in the catalog.
		$archived = self::archive_files( $archive, $transcripts );
		$index    = self::reindex();

		if ( is_wp_error( $index ) ) {
			return $index;
		}

		return array(
			'files'          => $files,
			'topics'         => $topics,
			'records'        => count( $records ),
			'added'          => $added,
			'merged'         => $merged,
			'dropped'        => $dropped,
			'entries'        => count( $store['entries'] ),
			'categories'     => (int) $refreshed['with_summaries'],
			'category_files' => (int) $refreshed['files'],
			'archived'       => $archived,
			'bytes'          => wp2brag_dir_bytes( $dir ),
			'generated'      => $now,
		);
	}

	/**
	 * Chat transcript paths waiting to be summarised.
	 *
	 * @param string $dir Trailing-slashed docs directory.
	 * @return array<int, string> Absolute paths, sorted oldest first.
	 */
	private static function chat_transcripts( string $dir ): array {
		$paths = glob( $dir . 'chat-*.md' );
		$paths = is_array( $paths ) ? $paths : array();
		$paths = array_values(
			array_filter(
				$paths,
				static function ( string $path ): bool {
					return 'chat-messages.md' !== strtolower( basename( $path ) );
				}
			)
		);

		sort( $paths, SORT_STRING );

		return $paths;
	}

	/**
	 * Read one topic document into records with its explicit categories.
	 *
	 * @param string $path Absolute file path.
	 * @return array<int, array<string, mixed>>
	 */
	private static function parse_topic_document( string $path ): array {
		$text = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( '' === trim( $text ) ) {
			return array();
		}

		$body    = $text;
		$updated = '';
		$post_id = 0;

		if ( preg_match( '/^---\s*\n(.*?)\n---\s*(?:\n|$)/s', $text, $m ) ) {
			$body  = (string) substr( $text, strlen( $m[0] ) );
			$front = $m[1];

			if ( preg_match( '/^updated:\s*(.+)$/m', $front, $um ) ) {
				$updated = trim( trim( $um[1] ), "\"'" );
			}

			if ( preg_match( '/^post_id:\s*(\d+)/m', $front, $pm ) ) {
				$post_id = (int) $pm[1];
			}
		}

		$date    = self::digest_date( $updated, $path );
		$records = array();
		$parts   = preg_split( '/^##\s+/m', $body );
		$parts   = is_array( $parts ) ? array_slice( $parts, 1 ) : array();

		foreach ( $parts as $part ) {
			$lines    = preg_split( '/\R/', trim( (string) $part ) );
			$lines    = is_array( $lines ) ? $lines : array();
			$question = trim( (string) array_shift( $lines ) );

			if ( '' === $question ) {
				continue;
			}

			$answer     = trim( implode( "\n", $lines ) );
			$categories = array();

			if ( preg_match( '/^_([^\n]*)_\s*$/mu', $answer, $meta ) ) {
				if ( preg_match( '/Categories:\s*(.+?)(?:\s*·|$)/u', $meta[1], $cm ) ) {
					foreach ( explode( ',', $cm[1] ) as $name ) {
						$name = self::plain_text( $name );
						$slug = self::safe_slug( $name, $name );

						if ( '' === $name ) {
							continue;
						}

						$categories[] = array(
							'slug' => '' !== $slug ? $slug : md5( $name ),
							'name' => $name,
						);
					}
				}
			}

			$answer = (string) preg_replace( '/\n_([^\n]*?)_\s*$/', '', $answer );
			$answer = trim( (string) preg_replace( '/\n{3,}/', "\n\n", $answer ) );

			if ( '' === $answer ) {
				continue;
			}

			$records[] = array(
				'question'       => $question,
				'answer'         => $answer,
				'date'           => $date,
				'sources'        => array( basename( $path ) ),
				'category_terms' => $categories,
				'post_id'        => $post_id,
			);
		}

		return $records;
	}

	/**
	 * Category vocabulary used to file chat answers.
	 *
	 * Built from the existing `cat-*.md` files, the BIO category terms and the
	 * categories and titles carried by the topic documents, so a chat about
	 * achievements finds `cat-bio-achievements.md` without an AI call.
	 *
	 * @param string                           $dir     Trailing-slashed docs directory.
	 * @param array<int, array<string, mixed>> $records Parsed records.
	 * @return array<string, array{name:string,tokens:array<int,string>,topic_tokens:array<string,string>}>
	 */
	private static function category_vocabulary( string $dir, array $records ): array {
		$vocab = array();

		foreach ( self::load_category_docs( $dir ) as $slug => $doc ) {
			$vocab[ $slug ] = array(
				'name'         => (string) $doc['name'],
				'tokens'       => self::tokens( self::strip_category_prefix( (string) $doc['name'] ) ),
				'topic_tokens' => array(),
			);
		}

		if ( function_exists( 'get_terms' ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'category',
					'hide_empty' => false,
				)
			);

			if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
				$prefix = wp2brag_bio_prefix();

				foreach ( $terms as $term ) {
					if ( ! $term instanceof WP_Term ) {
						continue;
					}

					if ( '' !== $prefix && 0 !== stripos( (string) $term->name, $prefix ) ) {
						continue;
					}

					$slug = self::safe_slug( (string) $term->slug, (string) $term->name );

					if ( '' === $slug || isset( $vocab[ $slug ] ) ) {
						continue;
					}

					$vocab[ $slug ] = array(
						'name'         => (string) $term->name,
						'tokens'       => self::tokens( self::strip_category_prefix( (string) $term->name ) ),
						'topic_tokens' => array(),
					);
				}
			}
		}

		foreach ( $records as $record ) {
			$title_tokens = self::tokens( (string) $record['question'] );

			foreach ( (array) $record['category_terms'] as $term ) {
				$slug = self::safe_slug( (string) $term['slug'], (string) $term['name'] );

				if ( '' === $slug ) {
					continue;
				}

				if ( ! isset( $vocab[ $slug ] ) ) {
					$vocab[ $slug ] = array(
						'name'         => (string) $term['name'],
						'tokens'       => self::tokens( self::strip_category_prefix( (string) $term['name'] ) ),
						'topic_tokens' => array(),
					);
				}

				foreach ( $title_tokens as $token ) {
					$vocab[ $slug ]['topic_tokens'][ $token ] = $token;
				}
			}
		}

		$fallback = self::safe_slug( (string) apply_filters( 'wp2brag_fallback_category', 'bio-conversations' ), 'bio-conversations' );

		if ( '' === $fallback ) {
			$fallback = 'bio-conversations';
		}

		if ( ! isset( $vocab[ $fallback ] ) ) {
			$vocab[ $fallback ] = array(
				'name'         => self::category_name_from_slug( $fallback ),
				'tokens'       => array(),
				'topic_tokens' => array(),
			);
		}

		return $vocab;
	}

	/**
	 * Pick the category documents a chat answer belongs to.
	 *
	 * Category-name words score highest, topic-title words next. When nothing
	 * matches, the answer is filed under the fallback category so it stays
	 * searchable instead of being dropped.
	 *
	 * @param array<string, mixed> $record Parsed record.
	 * @param array<string, mixed> $vocab  Category vocabulary.
	 * @return array<string, string> Slug => name.
	 */
	private static function classify_record( array $record, array $vocab ): array {
		$words  = self::tokens( (string) $record['question'] . ' ' . (string) $record['answer'] );
		$lookup = array_flip( $words );
		$stems  = array();

		foreach ( $words as $word ) {
			$stem = self::stem_token( $word );

			if ( '' !== $stem ) {
				$stems[ $stem ] = true;
			}
		}

		$scores = array();

		foreach ( $vocab as $slug => $category ) {
			$score = 0;

			foreach ( (array) $category['tokens'] as $token ) {
				if ( self::token_hit( (string) $token, $lookup, $stems, $words ) ) {
					$score += 3;
				}
			}

			foreach ( (array) $category['topic_tokens'] as $token ) {
				if ( self::token_hit( (string) $token, $lookup, $stems, $words ) ) {
					$score += 2;
				}
			}

			if ( $score > 0 ) {
				$scores[ $slug ] = $score;
			}
		}

		$fallback = self::safe_slug( (string) apply_filters( 'wp2brag_fallback_category', 'bio-conversations' ), 'bio-conversations' );

		if ( '' === $fallback ) {
			$fallback = 'bio-conversations';
		}

		if ( empty( $scores ) ) {
			return array( $fallback => self::category_name_from_slug( $fallback ) );
		}

		arsort( $scores );
		$top = (int) reset( $scores );

		if ( $top < 3 ) {
			return array( $fallback => self::category_name_from_slug( $fallback ) );
		}

		$picked = array();

		foreach ( $scores as $slug => $score ) {
			if ( (int) $score !== $top || count( $picked ) >= 3 ) {
				break;
			}

			$picked[ $slug ] = isset( $vocab[ $slug ]['name'] )
				? (string) $vocab[ $slug ]['name']
				: self::category_name_from_slug( (string) $slug );
		}

		return $picked;
	}

	/**
	 * Whether a category or title word appears in the record.
	 *
	 * Exact words match first; then plurals are stemmed and words of four or
	 * more characters match on a shared prefix, so “achievements” finds a
	 * chat that only says “achievement”.
	 *
	 * @param string                $token  Category or title token.
	 * @param array<string, int>    $lookup Record tokens as keys.
	 * @param array<string, bool>   $stems  Stemmed record tokens as keys.
	 * @param array<int, string>    $words  Record tokens.
	 * @return bool
	 */
	private static function token_hit( string $token, array $lookup, array $stems, array $words ): bool {
		if ( isset( $lookup[ $token ] ) ) {
			return true;
		}

		$needle = self::stem_token( $token );

		if ( '' !== $needle && isset( $stems[ $needle ] ) ) {
			return true;
		}

		foreach ( $words as $word ) {
			if ( mb_strlen( $word ) >= 4 && ( 0 === strpos( $word, $token ) || 0 === strpos( $token, $word ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Crude singular stem for plural matching.
	 *
	 * @param string $word Lower-case token.
	 * @return string
	 */
	private static function stem_token( string $word ): string {
		$word = (string) preg_replace( '/ies$/', 'y', $word );
		$word = (string) preg_replace( '/(ses|es|s)$/', '', $word );

		return $word;
	}

	/**
	 * Lower-case search tokens for matching.
	 *
	 * @param string $text Raw text.
	 * @return array<int, string> Unique tokens of three or more characters.
	 */
	private static function tokens( string $text ): array {
		$text = mb_strtolower( self::plain_text( $text ) );
		$text = (string) preg_replace( '/[^a-z0-9]+/u', ' ', $text );
		$words = preg_split( '/\s+/', trim( $text ) );
		$words = is_array( $words ) ? $words : array();
		$stop  = array(
			'bio', 'the', 'and', 'for', 'with', 'from', 'that', 'this', 'was', 'were',
			'are', 'you', 'your', 'what', 'when', 'where', 'who', 'how', 'why', 'did',
			'does', 'have', 'has', 'had', 'about', 'into', 'than', 'then', 'they', 'them',
			'his', 'her', 'its', 'our', 'their', 'there', 'been', 'being', 'also', 'but',
			'not', 'all', 'any', 'can', 'could', 'would', 'should', 'one', 'two', 'out',
		);

		$tokens = array();

		foreach ( $words as $word ) {
			if ( mb_strlen( $word ) < 3 || in_array( $word, $stop, true ) ) {
				continue;
			}

			$tokens[ $word ] = $word;
		}

		return array_values( $tokens );
	}

	/**
	 * Remove the BIO category prefix from a name before matching.
	 *
	 * @param string $name Category name.
	 * @return string
	 */
	private static function strip_category_prefix( string $name ): string {
		$prefix = (string) wp2brag_bio_prefix();

		if ( '' !== $prefix && 0 === stripos( $name, $prefix ) ) {
			$name = (string) substr( $name, strlen( $prefix ) );
		}

		return trim( $name );
	}

	/**
	 * Display name for a category slug.
	 *
	 * @param string                           $slug    Category slug.
	 * @param array<int, array<string, mixed>> $entries Summary entries.
	 * @return string
	 */
	private static function category_name_from_slug( string $slug, array $entries = array() ): string {
		foreach ( $entries as $entry ) {
			foreach ( (array) $entry['categories'] as $category ) {
				if ( isset( $category['slug'] ) && (string) $category['slug'] === $slug ) {
					return (string) $category['name'];
				}
			}
		}

		$name   = ucwords( str_replace( '-', ' ', $slug ) );
		$prefix = (string) wp2brag_bio_prefix();

		if ( '' === $prefix ) {
			return $name;
		}

		$bare = strtolower( trim( $prefix, '-' ) );

		if ( '' !== $bare && 0 === strpos( $slug, $bare . '-' ) ) {
			$name = $prefix . ucwords( str_replace( '-', ' ', substr( $slug, strlen( $bare ) + 1 ) ) );
		}

		return $name;
	}

	/**
	 * Merge one record into the summary store.
	 *
	 * Duplicate questions collapse case- and punctuation-insensitively. The
	 * newest answer wins; on a date tie the longer answer wins. Categories and
	 * sources are always unioned.
	 *
	 * @param array<string, mixed> $store      Summary store.
	 * @param array<string, mixed> $record     Parsed record.
	 * @param array<int, mixed>    $categories Category rows.
	 * @param string               $now        Generation timestamp.
	 * @return string added|merged|skipped
	 */
	private static function merge_summary_entry( array &$store, array $record, array $categories, string $now ): string {
		$question = self::plain_text( (string) $record['question'] );
		$answer   = trim( (string) $record['answer'] );

		if ( '' === $question || '' === $answer ) {
			return 'skipped';
		}

		$key = self::question_key( $question );

		if ( '' === $key ) {
			return 'skipped';
		}

		$sources = array();

		foreach ( (array) $record['sources'] as $source ) {
			$source = trim( (string) $source );

			if ( '' !== $source ) {
				$sources[] = $source;
			}
		}

		$entry = array(
			'question'   => $question,
			'answer'     => $answer,
			'date'       => (string) $record['date'],
			'sources'    => array_values( array_unique( $sources ) ),
			'categories' => $categories,
			'post_id'    => (int) ( $record['post_id'] ?? 0 ),
			'updated'    => $now,
		);

		if ( ! isset( $store['entries'][ $key ] ) ) {
			$store['entries'][ $key ] = $entry;

			return 'added';
		}

		$existing               = $store['entries'][ $key ];
		$existing['sources']    = array_values( array_unique( array_merge( (array) $existing['sources'], $entry['sources'] ) ) );
		$existing['categories'] = self::merge_category_lists( (array) $existing['categories'], $categories );

		if ( strcmp( $entry['date'], (string) $existing['date'] ) > 0 ) {
			if ( self::starts_lowercase( $entry['question'] ) && ! self::starts_lowercase( (string) $existing['question'] ) ) {
				$entry['question'] = (string) $existing['question'];
			}

			$entry['sources']         = $existing['sources'];
			$entry['categories']      = $existing['categories'];
			$store['entries'][ $key ] = $entry;
		} elseif (
			$entry['date'] === (string) $existing['date']
			&& strlen( $entry['answer'] ) > strlen( (string) $existing['answer'] )
		) {
			$existing['answer']       = $entry['answer'];
			$store['entries'][ $key ] = $existing;
		} else {
			$store['entries'][ $key ] = $existing;
		}

		return 'merged';
	}

	/**
	 * Union two category lists by slug.
	 *
	 * @param array<int, mixed> $left  Existing categories.
	 * @param array<int, mixed> $right New categories.
	 * @return array<int, array{slug:string,name:string}>
	 */
	private static function merge_category_lists( array $left, array $right ): array {
		$merged = array();

		foreach ( array_merge( $left, $right ) as $category ) {
			$slug = isset( $category['slug'] ) ? (string) $category['slug'] : '';

			if ( '' === $slug || isset( $merged[ $slug ] ) ) {
				continue;
			}

			$merged[ $slug ] = array(
				'slug' => $slug,
				'name' => isset( $category['name'] ) ? (string) $category['name'] : self::category_name_from_slug( $slug ),
			);
		}

		return array_values( $merged );
	}

	/**
	 * Drop the oldest entries when the store grows past the cap.
	 *
	 * @param array<string, mixed> $store Summary store.
	 * @return int Number of entries dropped.
	 */
	private static function cap_summary_store( array &$store ): int {
		/**
		 * Filter how many summary entries are kept.
		 *
		 * @param int $max Maximum entries, oldest dropped first.
		 */
		$max   = max( 1, (int) apply_filters( 'wp2brag_summary_max_entries', 1000 ) );
		$count = count( $store['entries'] );

		if ( $count <= $max ) {
			return 0;
		}

		uasort(
			$store['entries'],
			static function ( array $a, array $b ): int {
				return strcmp( (string) $a['date'], (string) $b['date'] );
			}
		);

		$drop = $count - $max;
		$seen = 0;

		foreach ( array_keys( $store['entries'] ) as $key ) {
			if ( $seen >= $drop ) {
				break;
			}

			unset( $store['entries'][ $key ] );
			$seen++;
		}

		return $seen;
	}

	/**
	 * Absolute path of the summary store.
	 *
	 * @param string $dir Trailing-slashed docs directory.
	 * @return string
	 */
	private static function summary_store_path( string $dir ): string {
		return $dir . '.wp2brag-summaries.json';
	}

	/**
	 * Load the summary store from disk.
	 *
	 * @param string $dir Trailing-slashed docs directory.
	 * @return array{version:int,updated:string,entries:array<string, mixed>}
	 */
	private static function load_summary_store( string $dir ): array {
		$store = array(
			'version' => 1,
			'updated' => '',
			'entries' => array(),
		);

		$path = self::summary_store_path( $dir );

		if ( ! file_exists( $path ) ) {
			return $store;
		}

		$raw  = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$data = json_decode( $raw, true );

		if ( ! is_array( $data ) || ! isset( $data['entries'] ) || ! is_array( $data['entries'] ) ) {
			return $store;
		}

		$store['version'] = isset( $data['version'] ) ? (int) $data['version'] : 1;
		$store['updated'] = isset( $data['updated'] ) ? (string) $data['updated'] : '';
		$store['entries'] = $data['entries'];

		return $store;
	}

	/**
	 * Write the summary store atomically.
	 *
	 * @param string               $dir   Trailing-slashed docs directory.
	 * @param array<string, mixed> $store Summary store.
	 * @return true|\WP_Error
	 */
	private static function save_summary_store( string $dir, array $store ) {
		$store['version'] = 1;
		$store['updated'] = gmdate( 'c' );

		$json = wp_json_encode(
			$store,
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);

		if ( false === $json ) {
			return new WP_Error(
				'wp2brag_summary_encode',
				__( 'The chat summary could not be encoded as JSON.', 'cw-knowledge-base-and-ai-assistant' )
			);
		}

		return self::write_file( self::summary_store_path( $dir ), $json . "\n" );
	}

	/**
	 * Read the existing category documents back from disk.
	 *
	 * Used by the summary run so it updates the category blocks without
	 * rewriting the topic links that the last regeneration produced.
	 *
	 * @param string $dir Trailing-slashed docs directory.
	 * @return array<string, array<string, mixed>>
	 */
	private static function load_category_docs( string $dir ): array {
		$paths = glob( $dir . 'cat-*.md' );
		$paths = is_array( $paths ) ? $paths : array();
		$docs  = array();

		foreach ( $paths as $path ) {
			$file  = basename( $path );
			$slug  = (string) preg_replace( '/^cat-|\.md$/i', '', $file );
			$slug  = self::safe_slug( $slug, $slug );
			$meta  = self::read_document_meta( $path );
			$name  = '' !== $meta['title'] ? $meta['title'] : self::category_name_from_slug( $slug );
			$body  = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$body  = (string) preg_replace( '/^---\s*\n.*?\n---\s*(?:\n|$)/s', '', $body );
			$body  = (string) preg_replace( '/<!-- wp2brag-summary:start -->.*?<!-- wp2brag-summary:end -->/s', '', $body );
			$rows  = array();

			if ( preg_match_all( '/^- \[((?:\\\]|[^\]])+)\]\(([^)]+)\)(?: — (.*))?$/mu', $body, $matches, PREG_SET_ORDER ) ) {
				foreach ( $matches as $match ) {
					$rows[] = array(
						'name'  => self::unlink_text( (string) $match[1] ),
						'file'  => trim( (string) $match[2] ),
						'items' => array(
							array( 'answer' => isset( $match[3] ) ? trim( (string) $match[3] ) : '' ),
						),
					);
				}
			}

			$docs[ $slug ] = array(
				'name'    => $name,
				'slug'    => $slug,
				'file'    => $file,
				'type'    => 'category',
				'entries' => $rows,
			);
		}

		return $docs;
	}

	/**
	 * Turn a Markdown link label back into plain text.
	 *
	 * @param string $text Escaped link label.
	 * @return string
	 */
	private static function unlink_text( string $text ): string {
		return str_replace( array( '\\\\', '\\[', '\\]' ), array( '\\', '[', ']' ), $text );
	}

	/**
	 * Attach stored summary entries to the category documents.
	 *
	 * @param array<string, mixed> $docs Category documents keyed by slug.
	 * @param string               $dir  Trailing-slashed docs directory.
	 * @return array<string, mixed>
	 */
	private static function attach_summaries( array $docs, string $dir ): array {
		$store   = self::load_summary_store( $dir );
		$grouped = array();

		foreach ( (array) $store['entries'] as $entry ) {
			foreach ( (array) $entry['categories'] as $category ) {
				$slug = isset( $category['slug'] ) ? (string) $category['slug'] : '';

				if ( '' === $slug ) {
					continue;
				}

				$grouped[ $slug ][] = $entry;
			}
		}

		foreach ( $grouped as $slug => $entries ) {
			if ( ! isset( $docs[ $slug ] ) ) {
				$docs[ $slug ] = array(
					'name'    => self::category_name_from_slug( (string) $slug, $entries ),
					'slug'    => (string) $slug,
					'file'    => 'cat-' . $slug . '.md',
					'type'    => 'category',
					'entries' => array(),
				);
			}

			usort(
				$entries,
				static function ( array $a, array $b ): int {
					$cmp = strcmp( (string) $b['date'], (string) $a['date'] );

					return 0 !== $cmp ? $cmp : strcasecmp( (string) $a['question'], (string) $b['question'] );
				}
			);

			$docs[ $slug ]['summaries'] = $entries;
		}

		return $docs;
	}

	/**
	 * Rewrite the category documents with the current summary block.
	 *
	 * @param string $dir Trailing-slashed docs directory.
	 * @param string $now Generation timestamp.
	 * @return array{files:int,with_summaries:int}|\WP_Error
	 */
	private static function refresh_category_files( string $dir, string $now ) {
		$docs = self::attach_summaries( self::load_category_docs( $dir ), $dir );

		uasort( $docs, array( __CLASS__, 'compare_docs' ) );

		$written = 0;
		$with    = 0;

		foreach ( $docs as $doc ) {
			$result = self::write_file( $dir . $doc['file'], self::render_index_document( $doc, $now ) );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$written++;

			if ( ! empty( $doc['summaries'] ) ) {
				$with++;
			}
		}

		return array(
			'files'          => $written,
			'with_summaries' => $with,
		);
	}

	/**
	 * Read one chat transcript into front matter, references and sections.
	 *
	 * @param string $path Absolute file path.
	 * @return array{date:string,references:array<int, string>,items:array<int, array<string, string>>}|null
	 */
	private static function parse_transcript( string $path ): ?array {
		$text = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( '' === trim( $text ) ) {
			return null;
		}

		$body = $text;
		$date = '';
		$refs = array();

		if ( preg_match( '/^---\s*\n(.*?)\n---\s*(?:\n|$)/s', $text, $m ) ) {
			$body = (string) substr( $text, strlen( $m[0] ) );
			$front = $m[1];

			if ( preg_match( '/^created:\s*(.+)$/m', $front, $cm ) ) {
				$date = trim( trim( $cm[1] ), "\"'" );
			} elseif ( preg_match( '/^updated:\s*(.+)$/m', $front, $um ) ) {
				$date = trim( trim( $um[1] ), "\"'" );
			}

			if ( preg_match( '/^references:\s*(.+)$/m', $front, $rm ) ) {
				foreach ( explode( ',', trim( trim( $rm[1] ), "\"'" ) ) as $ref ) {
					$ref = trim( $ref );

					if ( '' !== $ref ) {
						$refs[] = $ref;
					}
				}
			}
		}

		$date = self::digest_date( $date, $path );
		$items = array();
		$parts = preg_split( '/^##\s+/m', $body );
		$parts = is_array( $parts ) ? array_slice( $parts, 1 ) : array();

		foreach ( $parts as $part ) {
			$lines    = preg_split( '/\R/', trim( (string) $part ) );
			$lines    = is_array( $lines ) ? $lines : array();
			$question = trim( (string) array_shift( $lines ) );

			if ( '' === $question ) {
				continue;
			}

			$answer = trim( implode( "\n", $lines ) );

			// Drop the metadata line the Chat module writes under each answer.
			$answer = (string) preg_replace( '/\n_([^\n]*?)_\s*$/', '', $answer );
			$answer = trim( (string) preg_replace( '/\n{3,}/', "\n\n", $answer ) );
			$answer = (string) preg_replace( '/^_No answer yet\._$/i', '', $answer );

			if ( '' === $answer ) {
				continue;
			}

			$items[] = array(
				'question' => $question,
				'answer'   => $answer,
				'date'     => $date,
			);
		}

		if ( empty( $items ) ) {
			return null;
		}

		return array(
			'date'       => $date,
			'references' => $refs,
			'items'      => $items,
		);
	}

	/**
	 * Normalise a transcript date to YYYY-MM-DD.
	 *
	 * @param string $value Raw front-matter value.
	 * @param string $path  File path used as a fallback.
	 * @return string
	 */
	private static function digest_date( string $value, string $path ): string {
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}/', $value, $m ) ) {
			return $m[0];
		}

		$stamp = (int) @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		return $stamp > 0 ? gmdate( 'Y-m-d', $stamp ) : gmdate( 'Y-m-d' );
	}

	/**
	 * Whether a question is lower case and a better-capitalised one exists.
	 *
	 * @param string $question Question text.
	 * @return bool
	 */
	private static function starts_lowercase( string $question ): bool {
		$first = mb_substr( trim( $question ), 0, 1 );

		return '' !== $first && $first === mb_strtolower( $first ) && $first !== mb_strtoupper( $first );
	}

	/**
	 * Comparison key that makes duplicate questions collapse.
	 *
	 * @param string $question Question text.
	 * @return string
	 */
	private static function question_key( string $question ): string {
		$key = strtolower( self::plain_text( $question ) );
		$key = (string) preg_replace( '/[^a-z0-9]+/', ' ', $key );

		return trim( (string) preg_replace( '/\s+/', ' ', $key ) );
	}

	/**
	 * Render the generated summary block appended to a category document.
	 *
	 * The block is fenced with HTML comments so a later run can replace it
	 * instead of appending a second copy.
	 *
	 * @param array<int, array<string, mixed>> $entries Summary entries.
	 * @return string Markdown, or an empty string when there is nothing to add.
	 */
	private static function render_summary_block( array $entries ): string {
		if ( empty( $entries ) ) {
			return '';
		}

		$lines   = array();
		$lines[] = '';
		$lines[] = '<!-- wp2brag-summary:start -->';
		$lines[] = '';
		$lines[] = '## Chat summaries';
		$lines[] = '';
		$lines[] = __( 'Answer text extracted from chat transcripts and topic documents, grouped under this category.', 'cw-knowledge-base-and-ai-assistant' );
		$lines[] = '';

		foreach ( $entries as $entry ) {
			$question = self::plain_text( (string) $entry['question'] );

			// Entry markers let the search index and the Chat module's read_document
			// return one answer at a time instead of the whole category block.
			$lines[] = '<!-- wp2brag-entry:start -->';
			$lines[] = '### ' . ( '' !== $question ? $question : __( '(Untitled question)', 'cw-knowledge-base-and-ai-assistant' ) );
			$lines[] = '';
			$lines[] = (string) $entry['answer'];
			$lines[] = '';

			$meta = array();

			if ( ! empty( $entry['date'] ) ) {
				$meta[] = sprintf(
					/* translators: %s: date */
					__( 'Date %s', 'cw-knowledge-base-and-ai-assistant' ),
					(string) $entry['date']
				);
			}

			if ( ! empty( $entry['sources'] ) ) {
				$sources = array_map( 'sanitize_text_field', array_slice( (array) $entry['sources'], 0, 5 ) );
				$meta[]  = sprintf(
					/* translators: %s: comma-separated file names */
					__( 'Source: %s', 'cw-knowledge-base-and-ai-assistant' ),
					implode( ', ', $sources )
				);
			}

			if ( ! empty( $meta ) ) {
				$lines[] = '_' . implode( ' · ', $meta ) . '_';
				$lines[] = '';
			}

			$lines[] = '<!-- wp2brag-entry:end -->';
			$lines[] = '';
		}

		$lines[] = '<!-- wp2brag-summary:end -->';
		$lines[] = '';

		return implode( "\n", $lines );
	}

	/**
	 * Create the archive folder and its protection stubs when missing.
	 *
	 * @param string $archive Trailing-slashed archive directory.
	 * @return bool True when the folder exists and is usable.
	 */
	private static function ensure_archive_dir( string $archive ): bool {
		if ( ! is_dir( $archive ) && ! wp_mkdir_p( $archive ) ) {
			return false;
		}

		$stubs = array(
			'index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess' => "Require all denied\nDeny from all\n",
		);

		foreach ( $stubs as $name => $contents ) {
			if ( ! file_exists( $archive . $name ) ) {
				@file_put_contents( $archive . $name, $contents ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}

		return is_dir( $archive );
	}

	/**
	 * Move processed source documents into `archive/` so they leave the catalog.
	 *
	 * @param string             $archive Trailing-slashed archive directory.
	 * @param array<int, string> $paths   Absolute source paths.
	 * @return int Number of files moved.
	 */
	private static function archive_files( string $archive, array $paths ): int {
		$paths = array_values(
			array_filter(
				$paths,
				static function ( string $path ): bool {
					return is_file( $path ) && 'chat-messages.md' !== strtolower( basename( $path ) );
				}
			)
		);

		if ( empty( $paths ) ) {
			return 0;
		}

		if ( ! self::ensure_archive_dir( $archive ) ) {
			return 0;
		}

		$moved = 0;

		foreach ( $paths as $path ) {
			$name   = basename( $path );
			$target = $archive . $name;
			$n      = 2;

			while ( file_exists( $target ) && $n < 100 ) {
				$target = $archive . pathinfo( $name, PATHINFO_FILENAME ) . '-' . $n . '.md';
				$n++;
			}

			$filesystem = self::filesystem();

			if ( $filesystem && $filesystem->move( $path, $target, true ) ) {
				$moved++;
				continue;
			}

			if ( @copy( $path, $target ) && wp_delete_file( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$moved++;
			}
		}

		return $moved;
	}
}
