/**
 * 20 Chat — Download the current conversation as a Markdown file.
 *
 * The transcript is rebuilt in the browser, so no request is sent and nothing
 * is stored on the server. It contains every question and answer in the
 * conversation, shaped for the 25 RAG catalog and the 2nd Brain builder:
 *
 * - YAML front matter with title, type, created/updated and references.
 * - One `## ` heading per question, so 25 RAG counts sections and 2nd Brain
 *   turns each answered question into its own entry.
 *
 * The hidden history field is replaced out of band on every reply, so it is
 * looked up again on each click; a reference captured at load goes stale after
 * the first swap. The rendered transcript is used as a fallback.
 */
(function () {
	'use strict';

	var button = document.getElementById('wp2bchat-download');

	if (!button) {
		return;
	}

	/**
	 * Read the hidden history field into an array of messages.
	 *
	 * The field is recreated by every reply, hence the fresh lookup.
	 */
	function readHistory() {
		var field = document.getElementById('wp2bchat-history');

		if (!field) {
			return [];
		}

		try {
			var parsed = JSON.parse(field.value || '[]');
			return Array.isArray(parsed) ? parsed : [];
		} catch (e) {
			return [];
		}
	}

	/**
	 * Collapse a question onto one line so it can be a Markdown heading.
	 */
	function oneLine(text, max) {
		var line = String(text || '').replace(/\s+/g, ' ').trim();

		if (line.length > max) {
			line = line.slice(0, max - 1).replace(/\s+\S*$/, '') + '…';
		}

		return line;
	}

	/**
	 * Read the document filenames from an assistant turn's tool calls.
	 */
	function toolSources(message) {
		var names = [];
		var calls = Array.isArray(message.tool_calls) ? message.tool_calls : [];

		calls.forEach(function (call) {
			var args = call && call.function ? call.function.arguments : null;
			var parsed = null;

			try {
				parsed = typeof args === 'string' ? JSON.parse(args) : args;
			} catch (e) {
				parsed = null;
			}

			if (parsed && parsed.filename) {
				var name = String(parsed.filename).trim();

				if (name && names.indexOf(name) === -1) {
					names.push(name);
				}
			}
		});

		return names;
	}

	/**
	 * Normalise messages into { role, content, sources } entries.
	 *
	 * History entries carry tool calls; transcript entries carry the citation
	 * block instead. Both end up with a plain list of source filenames.
	 */
	function normalise(messages) {
		var list = [];

		messages.forEach(function (message) {
			if (!message || typeof message !== 'object') {
				return;
			}

			var role = message.role ? String(message.role) : '';

			if (role === 'tool' || !role) {
				return;
			}

			list.push({
				role: role,
				content: typeof message.content === 'string'
					? message.content.trim()
					: '',
				sources: Array.isArray(message.sources) ? message.sources : toolSources(message)
			});
		});

		return list;
	}

	/**
	 * Turn normalised messages into question/answer pairs.
	 *
	 * Unanswered questions are kept so the download always matches what the
	 * reader sees on screen.
	 */
	function pair(messages) {
		var exchanges = [];
		var current = null;
		var sources = [];

		function close() {
			if (!current) {
				return;
			}

			current.sources = sources;
			exchanges.push(current);
			current = null;
			sources = [];
		}

		messages.forEach(function (message) {
			message.sources.forEach(function (name) {
				if (sources.indexOf(name) === -1) {
					sources.push(name);
				}
			});

			if (message.role === 'user') {
				close();
				current = {
					question: oneLine(message.content, 120) || 'Question',
					answers: [],
					sources: []
				};
				return;
			}

			if (message.role !== 'assistant' || !message.content) {
				return;
			}

			if (!current) {
				current = {
					question: oneLine(message.content, 120) || 'Answer',
					answers: [],
					sources: []
				};
				return;
			}

			current.answers.push(message.content);
		});

		close();

		return exchanges;
	}

	/**
	 * Rebuild exchanges from the rendered transcript.
	 *
	 * Used when the hidden history field is missing, which is what happens if
	 * a swap failed: the messages are still on screen, so the download stays
	 * useful instead of producing front matter only.
	 */
	function fromTranscript() {
		var messages = [];
		var scope = document.getElementById('wp2bchat-messages');
		var articles = scope ? scope.querySelectorAll('.wp2bchat-message') : [];

		Array.prototype.forEach.call(articles, function (article) {
			var role = article.getAttribute('data-role') || '';
			var body = article.querySelector('.wp2bchat-message__body');

			if (!role || !body) {
				return;
			}

			var clone = body.cloneNode(true);
			var sources = [];

			Array.prototype.forEach.call(clone.querySelectorAll('.wp2bchat-citation'), function (cite) {
				Array.prototype.forEach.call(cite.querySelectorAll('code'), function (code) {
					var name = (code.textContent || '').trim();

					if (name && sources.indexOf(name) === -1) {
						sources.push(name);
					}
				});

				if (cite.parentNode) {
					cite.parentNode.removeChild(cite);
				}
			});

			messages.push({
				role: role,
				content: (clone.textContent || '').trim(),
				sources: sources
			});
		});

		return pair(messages);
	}

	/**
	 * Shift answer headings one level down so each question stays the only
	 * `## ` section. Lines inside fenced code blocks are left alone.
	 */
	function demoteHeadings(text) {
		var fence = false;

		return String(text)
			.split('\n')
			.map(function (line) {
				if (/^\s*(```|~~~)/.test(line)) {
					fence = !fence;
					return line;
				}

				if (fence) {
					return line;
				}

				return /^#{1,5} /.test(line) ? '#' + line : line;
			})
			.join('\n');
	}

	function pad(value) {
		return value < 10 ? '0' + value : String(value);
	}

	/**
	 * Human-readable local stamp: 2026-05-21 14:03.
	 */
	function stamp(date) {
		return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()) +
			' ' + pad(date.getHours()) + ':' + pad(date.getMinutes());
	}

	/**
	 * Filename-safe stamp: 2026-05-21-1403.
	 */
	function fileStamp(date) {
		return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()) +
			'-' + pad(date.getHours()) + pad(date.getMinutes());
	}

	/**
	 * Build the Markdown document.
	 */
	function buildMarkdown(exchanges, date) {
		var references = [];
		var lines = [];
		var when = stamp(date);
		var iso = date.toISOString();

		exchanges.forEach(function (item) {
			item.sources.forEach(function (name) {
				if (references.indexOf(name) === -1) {
					references.push(name);
				}
			});
		});

		lines.push('---');
		lines.push('title: "Chat — ' + when + '"');
		lines.push('type: chat');
		lines.push('source: wp2bchat');
		lines.push('created: ' + iso);
		lines.push('updated: ' + iso);
		lines.push('exchanges: ' + exchanges.length);

		if (references.length) {
			lines.push('references: ' + references.join(', '));
		}

		lines.push('---');
		lines.push('');
		lines.push('# Chat — ' + when);
		lines.push('');

		exchanges.forEach(function (item) {
			lines.push('## ' + item.question);
			lines.push('');

			if (item.answers.length) {
				lines.push(item.answers.map(demoteHeadings).join('\n\n'));
			} else {
				lines.push('_No answer yet._');
			}

			lines.push('');
		});

		return lines.join('\n');
	}

	/**
	 * Trigger a browser download for a text file.
	 */
	function save(text, filename) {
		var blob = new Blob([text], { type: 'text/markdown;charset=utf-8' });
		var url = URL.createObjectURL(blob);
		var link = document.createElement('a');

		link.href = url;
		link.download = filename;
		link.rel = 'noopener';

		document.body.appendChild(link);
		link.click();
		document.body.removeChild(link);

		window.setTimeout(function () {
			URL.revokeObjectURL(url);
		}, 1000);
	}

	var labelTimer = 0;

	/**
	 * Briefly show the "Downloaded" label after a successful save.
	 */
	function flash() {
		var label = button.getAttribute('data-label') || button.textContent;
		var saved = button.getAttribute('data-saved') || 'Downloaded';

		button.textContent = saved;
		window.clearTimeout(labelTimer);

		labelTimer = window.setTimeout(function () {
			button.textContent = label;
		}, 1600);
	}

	/**
	 * The current conversation as Markdown, for the Upload to RAG button.
	 *
	 * Exposed so an upload is byte-identical to a download: both use this one
	 * builder instead of duplicating the format in PHP.
	 *
	 * @return {markdown: string, filename: string, empty: boolean}
	 */
	window.wp2bchatTranscript = function () {
		var exchanges = pair(normalise(readHistory()));

		if (!exchanges.length) {
			exchanges = fromTranscript();
		}

		var now = new Date();

		return {
			markdown: buildMarkdown(exchanges, now),
			filename: 'chat-' + fileStamp(now) + '.md',
			empty: exchanges.length === 0
		};
	};

	/**
	 * Download the current conversation. The button is always active: on a
	 * fresh page it writes a valid, empty transcript rather than nothing.
	 */
	button.addEventListener('click', function () {
		var transcript = window.wp2bchatTranscript();

		save(transcript.markdown, transcript.filename);
		flash();
	});
})();
