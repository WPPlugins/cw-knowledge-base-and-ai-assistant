<?php
/**
 * Minimal Markdown renderer for chat replies.
 *
 * Converts the Markdown that language models usually return into safe HTML.
 * Raw HTML in the source is escaped; the result is sanitised with
 * wp_kses_post() by the message fragment builder.
 *
 * @package WP2BChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Convert inline Markdown to HTML.
 *
 * @param string $text Inline Markdown.
 * @return string HTML.
 */
function wp2bchat_markdown_inline( string $text ): string {
	$tokens = array();
	$seq    = 0;

	$store = static function ( string $html ) use ( &$tokens, &$seq ): string {
		$key            = "\x02MD" . ( ++$seq ) . "\x03";
		$tokens[ $key ] = $html;

		return $key;
	};

	// Inline code first, so its contents are never parsed as Markdown.
	$text = preg_replace_callback(
		'/`([^`\n]+)`/',
		static function ( $m ) use ( $store ) {
			return $store( '<code>' . esc_html( $m[1] ) . '</code>' );
		},
		$text
	);

	// Escape all remaining raw HTML; only our own generated tags survive.
	$text = esc_html( $text );

	// Images and links become placeholders so emphasis cannot touch URLs.
	$text = preg_replace_callback(
		'/!\[([^\]]*)\]\((https?:\/\/[^\s)]+)\)/',
		static function ( $m ) use ( $store ) {
			return $store(
				'<img src="' . esc_url( $m[2] ) . '" alt="' .
				esc_attr( $m[1] ) . '" loading="lazy">'
			);
		},
		$text
	);

	$text = preg_replace_callback(
		'/\[([^\]]+)\]\((https?:\/\/[^\s)]+|mailto:[^\s)]+)\)/',
		static function ( $m ) use ( $store ) {
			return $store(
				'<a href="' . esc_url( $m[2] ) .
				'" target="_blank" rel="noopener noreferrer">' .
				$m[1] . '</a>'
			);
		},
		$text
	);

	$text = preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text );
	$text = preg_replace( '/__(.+?)__/s', '<strong>$1</strong>', $text );
	$text = preg_replace(
		'/(?<![\*\w])\*(?!\s)(.+?)(?<!\s)\*(?!\*)/s',
		'<em>$1</em>',
		$text
	);
	$text = preg_replace(
		'/(?<![\w_])_(?!\s)(.+?)(?<!\s)_(?![\w_])/s',
		'<em>$1</em>',
		$text
	);
	$text = preg_replace( '/~~(.+?)~~/s', '<del>$1</del>', $text );

	$text = str_replace( "\n", '<br>', (string) $text );

	return strtr( $text, $tokens );
}

/**
 * Convert block Markdown to HTML.
 *
 * Supports headings, paragraphs, unordered and ordered lists, blockquotes,
 * fenced code blocks, horizontal rules and inline formatting.
 *
 * @param string $markdown Markdown source.
 * @return string HTML.
 */
function wp2bchat_markdown_to_html( string $markdown ): string {
	$text = str_replace( array( "\r\n", "\r" ), "\n", $markdown );
	$text = trim( $text );

	if ( '' === $text ) {
		return '';
	}

	$lines = explode( "\n", $text );
	$count = count( $lines );
	$html  = '';
	$i     = 0;

	while ( $i < $count ) {
		$line = $lines[ $i ];

		if ( '' === trim( $line ) ) {
			$i++;
			continue;
		}

		// Fenced code block.
		if ( preg_match( '/^\s*```([A-Za-z0-9_+\-]*)\s*$/', $line, $m ) ) {
			$lang = strtolower( $m[1] );
			$code = array();
			$i++;

			while ( $i < $count && ! preg_match( '/^\s*```\s*$/', $lines[ $i ] ) ) {
				$code[] = $lines[ $i ];
				$i++;
			}

			$i++; // Skip the closing fence.
			$class = '' !== $lang ? ' class="language-' . esc_attr( $lang ) . '"' : '';
			$html .= '<pre><code' . $class . '>' .
				esc_html( implode( "\n", $code ) ) .
				'</code></pre>';
			continue;
		}

		// ATX heading.
		if ( preg_match( '/^(#{1,6})\s+(.*)$/', $line, $m ) ) {
			$level = strlen( $m[1] );
			$html .= '<h' . $level . '>' . wp2bchat_markdown_inline( $m[2] ) .
				'</h' . $level . '>';
			$i++;
			continue;
		}

		// Horizontal rule.
		if ( preg_match( '/^\s*([-*_])(?:\s*\1){2,}\s*$/', $line ) ) {
			$html .= '<hr>';
			$i++;
			continue;
		}

		// Blockquote.
		if ( preg_match( '/^\s*>\s?(.*)$/', $line ) ) {
			$quote = array();

			while ( $i < $count && preg_match( '/^\s*>\s?(.*)$/', $lines[ $i ], $qm ) ) {
				$quote[] = $qm[1];
				$i++;
			}

			$html .= '<blockquote>' .
				wp2bchat_markdown_to_html( implode( "\n", $quote ) ) .
				'</blockquote>';
			continue;
		}

		// Unordered list.
		if ( preg_match( '/^\s*[-*+]\s+(.*)$/', $line, $m ) ) {
			$items = array();

			while ( $i < $count && preg_match( '/^\s*[-*+]\s+(.*)$/', $lines[ $i ], $lm ) ) {
				$items[] = '<li>' . wp2bchat_markdown_inline( $lm[1] ) . '</li>';
				$i++;
			}

			$html .= '<ul>' . implode( '', $items ) . '</ul>';
			continue;
		}

		// Ordered list.
		if ( preg_match( '/^\s*\d+[.)]\s+(.*)$/', $line, $m ) ) {
			$items = array();

			while ( $i < $count && preg_match( '/^\s*\d+[.)]\s+(.*)$/', $lines[ $i ], $lm ) ) {
				$items[] = '<li>' . wp2bchat_markdown_inline( $lm[1] ) . '</li>';
				$i++;
			}

			$html .= '<ol>' . implode( '', $items ) . '</ol>';
			continue;
		}

		// Paragraph: collect until a blank line or the start of another block.
		$para = array();

		while (
			$i < $count &&
			'' !== trim( $lines[ $i ] ) &&
			! preg_match( '/^(#{1,6})\s+/', $lines[ $i ] ) &&
			! preg_match( '/^\s*[-*+]\s+/', $lines[ $i ] ) &&
			! preg_match( '/^\s*\d+[.)]\s+/', $lines[ $i ] ) &&
			! preg_match( '/^\s*>\s?/', $lines[ $i ] ) &&
			! preg_match( '/^\s*([-*_])(?:\s*\1){2,}\s*$/', $lines[ $i ] ) &&
			! preg_match( '/^\s*```/', $lines[ $i ] )
		) {
			$para[] = trim( $lines[ $i ] );
			$i++;
		}

		if ( empty( $para ) ) {
			$i++;
			continue;
		}

		$html .= '<p>' . wp2bchat_markdown_inline( implode( "\n", $para ) ) . '</p>';
	}

	return $html;
}
