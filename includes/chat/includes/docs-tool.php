<?php
/**
 * Document retrieval tool for the Chat module.
 *
 * Provides the read_document tool definition and helpers to read the
 * knowledge base stored in the WordPress uploads folder.
 *
 * Documents live in `wp-content/uploads/rag/` (WP2BCHAT_DOCS_FOLDER) so they
 * can be replaced or edited without touching the plugin files.
 *
 * @package WP2BChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return the path to the docs directory in the uploads folder.
 *
 * @return string Trailing-slashed absolute path.
 */
function wp2bchat_docs_dir(): string {
	$uploads = wp_upload_dir( null, false );

	if ( ! empty( $uploads['error'] ) ) {
		return '';
	}

	$dir = trailingslashit( $uploads['basedir'] ) . WP2BCHAT_DOCS_FOLDER . '/';

	/**
	 * Filter the absolute path of the knowledge-base directory.
	 *
	 * @param string $dir Trailing-slashed directory path.
	 */
	return (string) apply_filters( 'wp2bchat_docs_dir', $dir );
}

/**
 * Return the public URL of the docs directory.
 *
 * @return string Trailing-slashed URL.
 */
function wp2bchat_docs_url(): string {
	$uploads = wp_upload_dir( null, false );

	if ( ! empty( $uploads['error'] ) ) {
		return '';
	}

	$url = trailingslashit( $uploads['baseurl'] ) . WP2BCHAT_DOCS_FOLDER . '/';

	/**
	 * Filter the public URL of the knowledge-base directory.
	 *
	 * @param string $url Trailing-slashed directory URL.
	 */
	return (string) apply_filters( 'wp2bchat_docs_url', $url );
}

/**
 * Create the docs directory if it does not exist yet.
 *
 * @return string The docs directory path, or an empty string on failure.
 */
function wp2bchat_ensure_docs_dir(): string {
	$dir = wp2bchat_docs_dir();

	if ( '' === $dir ) {
		return '';
	}

	if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
		return '';
	}

	$stub = $dir . 'index.php';

	if ( ! file_exists( $stub ) ) {
		file_put_contents( $stub, "<?php\n// Silence is golden.\n" );
	}

	return $dir;
}

/**
 * Return the Markdown files in the docs folder, sorted by name.
 *
 * `index.md` is skipped: it is the catalog, not a document.
 *
 * @param string $dir Docs directory.
 * @return array<int, string> Absolute file paths.
 */
function wp2bchat_docs_files( string $dir ): array {
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return array();
	}

	$files = glob( $dir . '*.md' );

	if ( ! $files ) {
		return array();
	}

	$files = array_values(
		array_filter(
			$files,
			static function ( $file ) {
				return 'index.md' !== strtolower( basename( $file ) );
			}
		)
	);

	sort( $files );

	return $files;
}

/**
 * Build a file list for the prompt when `index.md` is missing or empty.
 *
 * Without this the model has no filenames to call `read_document` with,
 * which looks like "chat cannot find my documents" after the folder has
 * been renamed or filled by hand.
 *
 * @param string $dir Docs directory.
 * @return string Plain-text list, or an empty string when there are no files.
 */
function wp2bchat_build_index_fallback( string $dir ): string {
	$files = wp2bchat_docs_files( $dir );

	if ( empty( $files ) ) {
		return '';
	}

	$lines = array(
		__( 'The index.md catalog is missing, so this list was built from the folder itself. Every entry can be opened with read_document using its exact filename.', 'cw-knowledge-base-and-ai-assistant' ),
		'',
	);

	foreach ( $files as $file ) {
		$name  = basename( $file );
		$size  = (int) @filesize( $file );
		$title = wp2bchat_file_title( $file );

		$lines[] = '* ' . $name . ( '' !== $title ? ' — ' . $title : '' )
			. ' (' . (int) round( $size / 1024 ) . ' KB)';
	}

	return implode( "\n", $lines );
}

/**
 * Return the first heading or first non-empty line of a Markdown file.
 *
 * @param string $file Absolute path.
 * @return string One-line summary, or an empty string.
 */
function wp2bchat_file_title( string $file ): string {
	$head = (string) @file_get_contents( $file, false, null, 0, 2048 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

	if ( '' === $head ) {
		return '';
	}

	foreach ( preg_split( '/\R/', $head ) as $line ) {
		$line = trim( str_replace( '#', '', ltrim( $line, '#' ) ) );

		if ( '' !== $line ) {
			return (string) wp_trim_words( $line, 18, '…' );
		}
	}

	return '';
}

/**
 * Read the index file.
 *
 * Falls back to a generated file list when `index.md` is missing so the
 * model still knows which documents exist.
 *
 * @return string
 */
function wp2bchat_read_index(): string {
	$dir = wp2bchat_docs_dir();

	if ( '' === $dir ) {
		return '';
	}

	$path = $dir . 'index.md';

	if ( file_exists( $path ) ) {
		$index = trim( (string) file_get_contents( $path ) );

		if ( '' !== $index ) {
			return $index;
		}
	}

	return wp2bchat_build_index_fallback( $dir );
}

/**
 * Split a Markdown document into readable sections.
 *
 * Normal documents use `##` headings. Inside the RAG module's
 * `<!-- wp2brag-summary:start -->` block each entry is a `###` question, so
 * those entries become sections too. That lets a search result point at one
 * answer and lets read_document return only that answer. Entry markers are
 * used when present; legacy files with bare `###` headings still work.
 *
 * Front matter is skipped and every section carries its original 1-based
 * heading line plus a raw heading-plus-body string for a section-only read.
 *
 * @param string $markdown Raw Markdown.
 * @return array<int, array{heading:string,line:int,body:string,raw:string}>
 */
function wp2bchat_document_sections( string $markdown ): array {
	if ( '' === trim( $markdown ) ) {
		return array();
	}

	$lines = preg_split( '/\R/', $markdown );
	$lines = is_array( $lines ) ? $lines : array( $markdown );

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
				$sections[] = wp2bchat_finish_document_section( $current );
				$current    = null;
			}

			$in_summary = true;
			continue;
		}

		if ( '<!-- wp2brag-summary:end -->' === $trimmed ) {
			if ( null !== $current ) {
				$sections[] = wp2bchat_finish_document_section( $current );
				$current    = null;
			}

			$in_summary        = false;
			$in_entry          = false;
			$entry_has_heading = false;
			continue;
		}

		if ( '<!-- wp2brag-entry:start -->' === $trimmed ) {
			if ( null !== $current ) {
				$sections[] = wp2bchat_finish_document_section( $current );
				$current    = null;
			}

			$in_entry          = true;
			$entry_has_heading = false;
			continue;
		}

		if ( '<!-- wp2brag-entry:end -->' === $trimmed ) {
			if ( null !== $current ) {
				$sections[] = wp2bchat_finish_document_section( $current );
				$current    = null;
			}

			$in_entry          = false;
			$entry_has_heading = false;
			continue;
		}

		if ( preg_match( '/^(#{2,3})\s+(.+?)\s*$/', (string) $line, $match ) ) {
			$level = strlen( $match[1] );
			$title = wp2bchat_clean_heading( (string) $match[2] );

			if ( $in_entry ) {
				if ( 3 === $level && ! $entry_has_heading ) {
					$current = array(
						'heading' => $title,
						'line'    => (int) $index + 1,
						'body'    => array(),
						'level'   => 3,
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
						$sections[] = wp2bchat_finish_document_section( $current );
						$current    = null;
					}
					continue;
				}

				// Legacy files without entry markers use ### headings.
				if ( 3 === $level && null !== $current ) {
					$sections[] = wp2bchat_finish_document_section( $current );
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
				$sections[] = wp2bchat_finish_document_section( $current );
			}

			$current = array(
				'heading' => $title,
				'line'    => (int) $index + 1,
				'body'    => array(),
				'level'   => $level,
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
		$sections[] = wp2bchat_finish_document_section( $current );
	}

	return $sections;
}

/**
 * Finish one parsed section.
 *
 * @param array<string, mixed> $section Working section.
 * @return array{heading:string,line:int,body:string,raw:string}
 */
function wp2bchat_finish_document_section( array $section ): array {
	$heading = isset( $section['heading'] ) ? (string) $section['heading'] : '';
	$body    = implode( "\n", isset( $section['body'] ) ? (array) $section['body'] : array() );
	$body    = trim( $body );
	$level   = isset( $section['level'] ) ? (int) $section['level'] : 2;
	$level   = $level >= 2 && $level <= 4 ? $level : 2;
	$raw     = str_repeat( '#', $level ) . ' ' . $heading . "\n\n" . $body;

	return array(
		'heading' => $heading,
		'line'    => isset( $section['line'] ) ? (int) $section['line'] : 1,
		'body'    => $body,
		'raw'     => trim( $raw ),
	);
}

/**
 * Plain-text heading.
 *
 * @param string $heading Raw heading.
 * @return string
 */
function wp2bchat_clean_heading( string $heading ): string {
	$heading = wp_strip_all_tags( $heading );
	$heading = html_entity_decode( $heading, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

	return trim( (string) preg_replace( '/\s+/u', ' ', $heading ) );
}

/**
 * Normalise a heading for lenient matching.
 *
 * @param string $heading Raw heading.
 * @return string
 */
function wp2bchat_normalize_heading( string $heading ): string {
	$heading = mb_strtolower( wp2bchat_clean_heading( $heading ) );
	$heading = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $heading );

	return trim( (string) preg_replace( '/\s+/u', ' ', $heading ) );
}

/**
 * Return only one `##` section from a Markdown document.
 *
 * The selector may be the exact heading, a case/punctuation-insensitive
 * heading, a partial heading, or the 1-based line number from the search
 * catalog. The selector is never used as a path.
 *
 * @param string $markdown Full Markdown document.
 * @param string $selector Heading text or line number.
 * @return string|\WP_Error Section Markdown or error.
 */
function wp2bchat_extract_document_section( string $markdown, string $selector ) {
	$selector = trim( $selector );

	if ( '' === $selector ) {
		return $markdown;
	}

	$sections = wp2bchat_document_sections( $markdown );

	if ( empty( $sections ) ) {
		return new WP_Error(
			'no_sections',
			__( 'This document has no ## sections to select.', 'cw-knowledge-base-and-ai-assistant' )
		);
	}

	$needle = wp2bchat_normalize_heading( $selector );
	$match  = null;

	foreach ( $sections as $section ) {
		if ( 0 === strcasecmp( trim( (string) $section['heading'] ), $selector ) ) {
			$match = $section;
			break;
		}
	}

	if ( null === $match && '' !== $needle ) {
		foreach ( $sections as $section ) {
			if ( wp2bchat_normalize_heading( (string) $section['heading'] ) === $needle ) {
				$match = $section;
				break;
			}
		}
	}

	if ( null === $match && preg_match( '/^\d+$/', $selector ) ) {
		$line = (int) $selector;
		$best = null;

		foreach ( $sections as $section ) {
			if ( (int) $section['line'] === $line ) {
				$best = $section;
				break;
			}

			if ( (int) $section['line'] < $line && ( null === $best || (int) $section['line'] > (int) $best['line'] ) ) {
				$best = $section;
			}
		}

		$match = $best;
	}

	if ( null === $match && '' !== $needle ) {
		foreach ( $sections as $section ) {
			if ( false !== mb_strpos( wp2bchat_normalize_heading( (string) $section['heading'] ), $needle ) ) {
				$match = $section;
				break;
			}
		}
	}

	if ( null === $match ) {
		$available = array();

		foreach ( array_slice( $sections, 0, 6 ) as $section ) {
			$available[] = (string) $section['heading'];
		}

		return new WP_Error(
			'section_not_found',
			sprintf(
				/* translators: 1: requested section, 2: available headings */
				__( 'Section not found: %1$s. Available sections: %2$s', 'cw-knowledge-base-and-ai-assistant' ),
				$selector,
				implode( '; ', $available )
			)
		);
	}

	return (string) $match['raw'];
}

/**
 * Read a document by filename, optionally returning only one section.
 *
 * @param string $filename The filename to read.
 * @param string $section  Optional `##` heading or line number.
 * @return string|\WP_Error Document or section content, or an error.
 */
function wp2bchat_read_document( string $filename, string $section = '' ) {
	$filename = basename( $filename );

	if ( ! preg_match( '/\.md$/i', $filename ) ) {
		return new WP_Error(
			'invalid_type',
			__( 'Only markdown documents can be read.', 'cw-knowledge-base-and-ai-assistant' )
		);
	}

	$dir = wp2bchat_docs_dir();

	if ( '' === $dir ) {
		return new WP_Error(
			'not_found',
			__( 'The knowledge-base folder is not available.', 'cw-knowledge-base-and-ai-assistant' )
		);
	}

	$path = $dir . $filename;

	if ( ! file_exists( $path ) ) {
		return new WP_Error(
			'not_found',
			sprintf(
				/* translators: %s: document filename */
				__( 'Document not found: %s', 'cw-knowledge-base-and-ai-assistant' ),
				$filename
			)
		);
	}

	$content = file_get_contents( $path );

	if ( false === $content ) {
		return new WP_Error(
			'read_error',
			sprintf(
				/* translators: %s: document filename */
				__( 'Could not read document: %s', 'cw-knowledge-base-and-ai-assistant' ),
				$filename
			)
		);
	}

	$section = mb_substr( trim( wp_strip_all_tags( $section ) ), 0, 200 );

	if ( '' === $section ) {
		return $content;
	}

	return wp2bchat_extract_document_section( $content, $section );
}

/**
 * Absolute path of the RAG search catalog.
 *
 * @param string $dir Optional docs directory.
 * @return string
 */
function wp2bchat_search_index_path( string $dir = '' ): string {
	if ( '' === $dir ) {
		$dir = wp2bchat_docs_dir();
	}

	if ( '' === $dir ) {
		return '';
	}

	return trailingslashit( $dir ) . '.wp2brag-search.json';
}

/**
 * Load the machine-readable search catalog when it exists.
 *
 * @return array<string, mixed>
 */
function wp2bchat_search_index(): array {
	static $cache = array();

	$path = wp2bchat_search_index_path();

	if ( '' === $path || ! is_readable( $path ) ) {
		return array();
	}

	// the RAG module writes index.md first and .wp2brag-search.json second. If the
	// catalog is newer than the JSON, the previous run was interrupted or a
	// stale file was left behind. Returning an empty array makes the caller
	// fall back to scanning the folder rather than answering from old data.
	$index_path   = trailingslashit( dirname( $path ) ) . 'index.md';
	$index_mtime  = is_readable( $index_path ) ? (int) @filemtime( $index_path ) : 0; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$search_mtime = (int) @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$cache_key    = $path . ':' . $index_mtime . ':' . $search_mtime;

	if ( array_key_exists( $cache_key, $cache ) ) {
		return $cache[ $cache_key ];
	}

	if ( $index_mtime > 0 && $search_mtime > 0 && $search_mtime < $index_mtime ) {
		$cache[ $cache_key ] = array();

		return array();
	}

	$raw  = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$data = json_decode( $raw, true );

	if ( ! is_array( $data ) || empty( $data['documents'] ) || ! is_array( $data['documents'] ) ) {
		$cache[ $cache_key ] = array();

		return array();
	}

	$cache[ $cache_key ] = $data;

	return $data;
}

/**
 * Lower-case search tokens without boilerplate words.
 *
 * @param string $text Raw text.
 * @return array<int, string>
 */
function wp2bchat_search_tokens( string $text ): array {
	$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = mb_strtolower( $text );
	$text = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text );
	$words = preg_split( '/\s+/u', trim( $text ) );
	$words = is_array( $words ) ? $words : array();
	$stop  = array(
		'a', 'an', 'and', 'are', 'as', 'at', 'be', 'been', 'but', 'by', 'can',
		'could', 'did', 'do', 'does', 'for', 'from', 'had', 'has', 'have', 'he',
		'her', 'him', 'his', 'how', 'i', 'if', 'in', 'into', 'is', 'it', 'its',
		'me', 'my', 'of', 'on', 'or', 'our', 'she', 'so', 'than', 'that', 'the',
		'their', 'them', 'then', 'there', 'these', 'they', 'this', 'those', 'to',
		'was', 'we', 'were', 'what', 'when', 'where', 'which', 'who', 'why',
		'will', 'with', 'would', 'you', 'your', 'about', 'tell', 'please',
	);
	$tokens = array();

	foreach ( $words as $word ) {
		if ( mb_strlen( $word ) < 2 || in_array( $word, $stop, true ) ) {
			continue;
		}

		$tokens[ $word ] = $word;
	}

	return array_values( $tokens );
}

/**
 * Crude singular stem for plural matching.
 *
 * @param string $word Lower-case token.
 * @return string
 */
function wp2bchat_search_stem( string $word ): string {
	$word = (string) preg_replace( '/ies$/', 'y', $word );
	$word = (string) preg_replace( '/(ses|es|s)$/', '', $word );

	return $word;
}

/**
 * Small synonym map for biography and app-specific questions.
 *
 * @param string $word Lower-case token.
 * @return array<int, string>
 */
function wp2bchat_search_synonyms( string $word ): array {
	$map = array(
		'born'        => array( 'birth', 'birthplace' ),
		'birth'       => array( 'born', 'birthplace' ),
		'birthplace'  => array( 'born', 'birth' ),
		'job'         => array( 'work', 'career', 'employment' ),
		'work'        => array( 'job', 'career', 'employment' ),
		'career'      => array( 'job', 'work', 'employment' ),
		'employment'  => array( 'job', 'work', 'career' ),
		'mum'         => array( 'mother', 'mom' ),
		'mother'      => array( 'mum', 'mom' ),
		'mom'         => array( 'mum', 'mother' ),
		'dad'         => array( 'father' ),
		'father'      => array( 'dad' ),
		'house'       => array( 'home' ),
		'home'        => array( 'house' ),
		'child'       => array( 'children', 'kid', 'kids' ),
		'children'    => array( 'child', 'kid', 'kids' ),
		'kid'         => array( 'child', 'children', 'kids' ),
		'kids'        => array( 'child', 'children', 'kid' ),
		'award'       => array( 'prize', 'achievement' ),
		'prize'       => array( 'award', 'achievement' ),
		'achievement' => array( 'award', 'prize' ),
		'travel'      => array( 'trip', 'holiday' ),
		'trip'        => array( 'travel', 'holiday' ),
		'holiday'     => array( 'travel', 'trip' ),
		'friend'      => array( 'friendship', 'friends' ),
		'friends'     => array( 'friend', 'friendship' ),
		'friendship'  => array( 'friend', 'friends' ),
		'school'      => array( 'education' ),
		'education'   => array( 'school' ),

		// Technical and app-specific terms.
		'wp'           => array( 'wordpress' ),
		'wordpress'    => array( 'wp' ),
		'js'           => array( 'javascript' ),
		'javascript'   => array( 'js' ),
		'db'           => array( 'database' ),
		'database'     => array( 'db' ),
		'ai'           => array( 'llm' ),
		'llm'          => array( 'ai' ),
		'rag'          => array( 'retrieval', 'catalog', 'knowledge' ),
		'catalog'      => array( 'rag', 'index' ),
		'index'        => array( 'catalog' ),
		'chat'         => array( 'conversation', 'transcript' ),
		'conversation' => array( 'chat', 'transcript' ),
		'transcript'   => array( 'chat', 'conversation' ),
		'plugin'       => array( 'extension' ),
		'htmx'         => array( 'ajax' ),
		'api'          => array( 'endpoint' ),
		'endpoint'     => array( 'api' ),
	);

	return $map[ $word ] ?? array();
}

/**
 * Whether a query token matches any token in a candidate list.
 *
 * @param string             $needle Query token.
 * @param array<int, string> $tokens Candidate tokens.
 * @return bool
 */
function wp2bchat_search_token_hit( string $needle, array $tokens ): bool {
	if ( '' === $needle || empty( $tokens ) ) {
		return false;
	}

	$stem     = wp2bchat_search_stem( $needle );
	$synonyms = wp2bchat_search_synonyms( $needle );

	foreach ( $tokens as $token ) {
		if ( $token === $needle ) {
			return true;
		}

		if ( '' !== $stem && wp2bchat_search_stem( $token ) === $stem ) {
			return true;
		}

		if ( in_array( $token, $synonyms, true ) ) {
			return true;
		}

		if (
			mb_strlen( $token ) >= 4
			&& mb_strlen( $needle ) >= 4
			&& ( 0 === strpos( $token, $needle ) || 0 === strpos( $needle, $token ) )
		) {
			return true;
		}
	}

	return false;
}

/**
 * Score one document/section candidate against the query.
 *
 * @param array<int, string> $query_tokens Query tokens.
 * @param string             $query        Raw query for phrase matching.
 * @param string             $title        Document title.
 * @param array<int, string> $keywords     Document or section keywords.
 * @param string             $summary      Document summary.
 * @param string             $heading      Section heading.
 * @param string             $snippet      Section snippet.
 * @return int
 */
function wp2bchat_search_score( array $query_tokens, string $query, string $title, array $keywords, string $summary, string $heading, string $snippet ): int {
	$title_tokens   = wp2bchat_search_tokens( $title );
	$keyword_tokens = wp2bchat_search_tokens( implode( ' ', $keywords ) );
	$heading_tokens = wp2bchat_search_tokens( $heading );
	$body_tokens    = wp2bchat_search_tokens( $summary . ' ' . $snippet );
	$score          = 0;

	foreach ( $query_tokens as $token ) {
		if ( wp2bchat_search_token_hit( $token, $title_tokens ) ) {
			$score += 4;
		}

		if ( wp2bchat_search_token_hit( $token, $keyword_tokens ) ) {
			$score += 3;
		}

		if ( wp2bchat_search_token_hit( $token, $heading_tokens ) ) {
			$score += 2;
		}

		if ( wp2bchat_search_token_hit( $token, $body_tokens ) ) {
			$score += 1;
		}
	}

	$phrase = mb_strtolower( trim( $query ) );

	if ( '' !== $phrase ) {
		if ( false !== mb_strpos( mb_strtolower( $title ), $phrase ) ) {
			$score += 6;
		}

		if ( false !== mb_strpos( mb_strtolower( $heading ), $phrase ) ) {
			$score += 5;
		}

		if ( false !== mb_strpos( mb_strtolower( $summary ), $phrase ) ) {
			$score += 3;
		}

		if ( false !== mb_strpos( mb_strtolower( $snippet ), $phrase ) ) {
			$score += 2;
		}
	}

	return $score;
}

/**
 * Turn plain Markdown into a short search snippet.
 *
 * @param string $text  Raw Markdown.
 * @param int    $limit Maximum characters.
 * @return string
 */
function wp2bchat_search_plain_excerpt( string $text, int $limit = 220 ): string {
	$text = (string) preg_replace( '/```.*?```/s', ' ', $text );
	$text = (string) preg_replace( '/!\[[^\]]*\]\([^)]+\)/u', ' ', $text );
	$text = (string) preg_replace( '/\[([^\]]+)\]\([^)]+\)/u', '$1', $text );
	$text = (string) preg_replace( '/[#>*_`~]+/u', ' ', $text );
	$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

	if ( mb_strlen( $text ) <= $limit ) {
		return $text;
	}

	$cut   = mb_substr( $text, 0, $limit );
	$space = mb_strrpos( $cut, ' ' );

	if ( false !== $space && $space > (int) ( $limit * 0.6 ) ) {
		$cut = mb_substr( $cut, 0, (int) $space );
	}

	return rtrim( $cut, ' ,.;:-' ) . '…';
}

/**
 * Rank catalog or fallback documents for a query.
 *
 * One best section is kept per normal document so a long file cannot fill
 * every result slot. Category files are allowed two sections because they hold
 * the extracted chat-summary answers as well as the topic link list.
 *
 * @param array<int, array<string, mixed>> $documents Document rows.
 * @param string                           $query     Search query.
 * @param int                              $limit     Maximum results.
 * @return array<int, array<string, mixed>>
 */
function wp2bchat_search_rank_documents( array $documents, string $query, int $limit = 5 ): array {
	$limit        = max( 1, min( 10, $limit ) );
	$query_tokens = wp2bchat_search_tokens( $query );

	if ( empty( $query_tokens ) ) {
		return array();
	}

	$candidates = array();

	foreach ( $documents as $document ) {
		if ( ! is_array( $document ) ) {
			continue;
		}

		$file     = isset( $document['file'] ) ? (string) $document['file'] : '';
		$title    = isset( $document['title'] ) ? (string) $document['title'] : '';
		$summary  = isset( $document['summary'] ) ? (string) $document['summary'] : '';
		$keywords = isset( $document['keywords'] ) && is_array( $document['keywords'] )
			? array_map( 'strval', $document['keywords'] )
			: array();
		$sections = isset( $document['sections'] ) && is_array( $document['sections'] )
			? $document['sections']
			: array();

		if ( '' === $file ) {
			continue;
		}

		if ( empty( $sections ) ) {
			$sections = array(
				array(
					'heading'  => $title,
					'line'     => 1,
					'snippet'  => $summary,
					'keywords' => $keywords,
				),
			);
		}

		foreach ( $sections as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}

			$heading      = isset( $section['heading'] ) ? (string) $section['heading'] : $title;
			$snippet      = isset( $section['snippet'] ) ? (string) $section['snippet'] : '';
			$section_keys = isset( $section['keywords'] ) && is_array( $section['keywords'] )
				? array_map( 'strval', $section['keywords'] )
				: $keywords;
			$type         = isset( $document['type'] ) ? (string) $document['type'] : '';
			$score        = wp2bchat_search_score(
				$query_tokens,
				$query,
				$title,
				array_merge( $keywords, $section_keys ),
				$summary,
				$heading,
				$snippet
			);

			// Prefer answer-bearing documents over category/tag link indexes.
			if ( in_array( $type, array( 'topic', 'extra', 'document' ), true ) ) {
				$score += 2;
			}

			if ( $score <= 0 ) {
				continue;
			}

			$candidates[] = array(
				'file'    => $file,
				'type'    => $type,
				'title'   => $title,
				'heading' => $heading,
				'line'    => isset( $section['line'] ) ? (int) $section['line'] : 1,
				'snippet' => $snippet,
				'score'   => $score,
			);
		}
	}

	$by_file = array();

	foreach ( $candidates as $candidate ) {
		$by_file[ $candidate['file'] ][] = $candidate;
	}

	$compare = static function ( array $a, array $b ): int {
		if ( (int) $a['score'] !== (int) $b['score'] ) {
			return (int) $b['score'] <=> (int) $a['score'];
		}

		$title_cmp = strcasecmp( (string) $a['title'], (string) $b['title'] );

		if ( 0 !== $title_cmp ) {
			return $title_cmp;
		}

		$heading_cmp = strcasecmp( (string) $a['heading'], (string) $b['heading'] );

		return 0 !== $heading_cmp
			? $heading_cmp
			: strcasecmp( (string) $a['file'], (string) $b['file'] );
	};

	$results = array();

	foreach ( $by_file as $rows ) {
		usort( $rows, $compare );

		// Category files hold the chat-summary answers. Returning the best two
		// sections there finds an answer that is buried behind a link index,
		// while topic and extra documents still return one section per file.
		$keep = isset( $rows[0]['type'] ) && 'category' === (string) $rows[0]['type'] ? 2 : 1;

		foreach ( array_slice( $rows, 0, $keep ) as $row ) {
			$results[] = $row;
		}
	}

	usort( $results, $compare );

	return array_slice( $results, 0, $limit );
}
/**
 * Build a fallback catalog by scanning the docs folder.
 *
 * Used when `.wp2brag-search.json` is missing or invalid.
 *
 * @return array<int, array<string, mixed>>
 */
function wp2bchat_search_scan_documents(): array {
	static $cache = array();

	$dir = wp2bchat_docs_dir();

	if ( '' === $dir ) {
		return array();
	}

	if ( array_key_exists( $dir, $cache ) ) {
		return $cache[ $dir ];
	}

	$documents = array();

	foreach ( wp2bchat_docs_files( $dir ) as $path ) {
		$text = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( '' === trim( $text ) ) {
			continue;
		}

		$sections = wp2bchat_document_sections( $text );
		$rows     = array();
		$keywords = array();

		foreach ( $sections as $section ) {
			$heading   = (string) $section['heading'];
			$snippet   = wp2bchat_search_plain_excerpt( (string) $section['body'] );
			$section_k = wp2bchat_search_tokens( $heading . ' ' . $snippet );
			$keywords  = array_merge( $keywords, $section_k );
			$rows[]    = array(
				'heading'  => $heading,
				'line'     => (int) $section['line'],
				'snippet'  => $snippet,
				'keywords' => $section_k,
			);
		}

		if ( empty( $rows ) ) {
			$rows[] = array(
				'heading'  => wp2bchat_file_title( $path ),
				'line'     => 1,
				'snippet'  => wp2bchat_search_plain_excerpt( $text ),
				'keywords' => wp2bchat_search_tokens( $text ),
			);
		}

		$documents[] = array(
			'file'     => basename( $path ),
			'type'     => 'document',
			'title'    => wp2bchat_file_title( $path ),
			'summary'  => isset( $rows[0]['snippet'] ) ? (string) $rows[0]['snippet'] : '',
			'keywords' => array_values( array_unique( $keywords ) ),
			'sections' => $rows,
		);
	}

	$cache[ $dir ] = $documents;

	return $documents;
}

/**
 * Format ranked results for the tool response.
 *
 * @param string                           $query   Search query.
 * @param array<int, array<string, mixed>> $results Ranked results.
 * @return string
 */
function wp2bchat_search_format_results( string $query, array $results ): string {
	if ( empty( $results ) ) {
		return sprintf(
			/* translators: %s: search query */
			__( 'No documents matched “%s”. Try broader words or check the index.', 'cw-knowledge-base-and-ai-assistant' ),
			$query
		);
	}

	$lines   = array();
	$lines[] = sprintf(
		/* translators: %s: search query */
		__( 'Search results for “%s”:', 'cw-knowledge-base-and-ai-assistant' ),
		$query
	);
	$lines[] = '';

	foreach ( $results as $index => $result ) {
		$lines[] = sprintf(
			'%d. %s — %s (line %d)',
			(int) $index + 1,
			(string) $result['file'],
			'' !== (string) $result['heading'] ? (string) $result['heading'] : (string) $result['title'],
			(int) $result['line']
		);

		if ( '' !== (string) $result['snippet'] ) {
			$lines[] = '   ' . (string) $result['snippet'];
		}

		$lines[] = '   read_document: filename="' . (string) $result['file'] . '" section="' . (string) $result['heading'] . '"';
	}

	return implode( "\n", $lines );
}

/**
 * Search the primary knowledge base.
 *
 * Reads `.wp2brag-search.json` when available and falls back to scanning the
 * docs folder. Returns plain text for the tool response, or WP_Error when the
 * query is empty.
 *
 * @param string $query Search query.
 * @param int    $limit Maximum results.
 * @return string|\WP_Error
 */
function wp2bchat_search_documents( string $query, int $limit = 5 ) {
	$query = mb_substr( trim( wp_strip_all_tags( $query ) ), 0, 300 );

	if ( '' === $query ) {
		return new WP_Error(
			'empty_query',
			__( 'Provide a search query.', 'cw-knowledge-base-and-ai-assistant' )
		);
	}

	$index     = wp2bchat_search_index();
	$documents = ! empty( $index['documents'] ) && is_array( $index['documents'] )
		? $index['documents']
		: wp2bchat_search_scan_documents();
	$results   = wp2bchat_search_rank_documents( $documents, $query, $limit );

	return wp2bchat_search_format_results( $query, $results );
}

/**
 * Read a document from the Second Brain wiki by relative path.
 *
 * @param string $rel_path Relative path within the 2nd Brain folder.
 * @return string|\WP_Error Document content or error.
 */
function wp2bchat_read_2ndbrain_document( string $rel_path ) {
	$rel_path = ltrim( $rel_path, '/\\' );

	if ( ! preg_match( '/\.md$/i', $rel_path ) ) {
		return new WP_Error(
			'invalid_type',
			__( 'Only markdown documents can be read.', 'cw-knowledge-base-and-ai-assistant' )
		);
	}

	$dir = wp2bchat_2ndbrain_dir();

	if ( '' === $dir ) {
		return new WP_Error(
			'not_found',
			__( '2nd Brain folder is not available.', 'cw-knowledge-base-and-ai-assistant' )
		);
	}

	$path = $dir . $rel_path;

	// Prevent directory traversal.
	$real_dir = realpath( $dir );
	$real_path = realpath( $path );

	if ( false === $real_dir || false === $real_path || 0 !== strpos( $real_path, $real_dir ) ) {
		return new WP_Error(
			'not_found',
			sprintf(
				/* translators: %s: document path */
				__( 'Document not found: %s', 'cw-knowledge-base-and-ai-assistant' ),
				$rel_path
			)
		);
	}

	if ( ! file_exists( $path ) ) {
		return new WP_Error(
			'not_found',
			sprintf(
				/* translators: %s: document path */
				__( 'Document not found: %s', 'cw-knowledge-base-and-ai-assistant' ),
				$rel_path
			)
		);
	}

	$content = file_get_contents( $path );

	if ( false === $content ) {
		return new WP_Error(
			'read_error',
			sprintf(
				/* translators: %s: document path */
				__( 'Could not read document: %s', 'cw-knowledge-base-and-ai-assistant' ),
				$rel_path
			)
		);
	}

	return $content;
}

/**
 * Return the tool definition for the primary knowledge base
 * (WP2BCHAT_DOCS_FOLDER).
 *
 * @return array<string, mixed>
 */
function wp2bchat_tool_definition(): array {
	return array(
		'type'     => 'function',
		'function' => array(
			'name'        => 'read_document',
			'description' => 'Read a document from the primary WP2B knowledge base. Use search_documents first when you do not already know the exact file. Pass section to return only one matching ## section instead of the whole document.',
			'parameters'  => array(
				'type'       => 'object',
				'properties' => array(
					'filename' => array(
						'type'        => 'string',
						'description' => 'The filename of the document to read, e.g. "topic-where-were-you-born.md".',
					),
					'section'  => array(
						'type'        => 'string',
						'description' => 'Optional ## heading or line number. Omit to read the whole document.',
					),
				),
				'required'   => array( 'filename' ),
			),
		),
	);
}

/**
 * Return the tool definition for the primary search catalog.
 *
 * @return array<string, mixed>
 */
function wp2bchat_search_tool_definition(): array {
	return array(
		'type'     => 'function',
		'function' => array(
			'name'        => 'search_documents',
			'description' => 'Search the primary WP2B knowledge base and return the best matching documents and sections. Use this when you do not already know which file contains the answer, then call read_document with the returned filename and section.',
			'parameters'  => array(
				'type'       => 'object',
				'properties' => array(
					'query' => array(
						'type'        => 'string',
						'description' => 'Words to search for, e.g. "first job" or "photography award".',
					),
					'limit' => array(
						'type'        => 'integer',
						'description' => 'Maximum number of documents to return, 1–10. Defaults to 5.',
					),
				),
				'required'   => array( 'query' ),
			),
		),
	);
}

/**
 * Return the tool definition for the 2nd Brain wiki.
 *
 * @return array<string, mixed>
 */
function wp2bchat_2ndbrain_tool_definition(): array {
	return array(
		'type'     => 'function',
		'function' => array(
			'name'        => 'read_2ndbrain_document',
			'description' => 'Read a document from the Second Brain wiki (fallback knowledge base). Use this ONLY when the primary knowledge base does not contain the answer. The index shows available documents and their relative paths.',
			'parameters'  => array(
				'type'       => 'object',
				'properties' => array(
					'filename' => array(
						'type'        => 'string',
						'description' => 'The relative path of the document to read, e.g. "entries/getting-started.md" or "categories/bio.md".',
					),
				),
				'required'   => array( 'filename' ),
			),
		),
	);
}
