/**
 * 20 Chat — teletype reveal for assistant replies.
 *
 * Walks the rendered Markdown in each new assistant message and prints it
 * block by block, character by character, with a blinking caret. Enabled by
 * the "Teletype replies" option in the Aa appearance panel (body class
 * `wp2bchat-teletype`) and skipped for visitors who prefer reduced motion.
 */
(function () {
	'use strict';

	var REDUCED = !!(window.matchMedia
		&& window.matchMedia('(prefers-reduced-motion: reduce)').matches);

	// Block elements that are typed as one run. Outermost wins, so a list
	// types item by item and a table types row by row.
	var BLOCKS = 'p,h1,h2,h3,h4,h5,h6,li,pre,blockquote,dt,dd,tr,td,th,figcaption,hr';

	// Gap between the caret/last character and the composer input, shared
	// with wp2b-chat.js.
	var GAP = window.wp2bchatComposerGap || 30;
	var caretEl = null;
	var stick = true;

	// The reply currently being typed. A new question ends it, so the reader
	// never watches an old answer print under a new one.
	var active = null;

	function composerTop() {
		if (window.wp2bchatComposerTop) {
			return window.wp2bchatComposerTop();
		}

		var form = document.querySelector('.wp2bchat-form');

		return form ? form.getBoundingClientRect().top : window.innerHeight;
	}

	/**
	 * Follow the caret while it prints, keeping 30px above the input.
	 */
	function followCaret() {
		if (!caretEl || !stick) {
			return;
		}

		var delta = caretEl.getBoundingClientRect().bottom - (composerTop() - GAP);

		if (delta > 0) {
			window.scrollBy(0, delta);
		}
	}

	// If the reader scrolls up, stop pulling the page back down. Scrolling
	// the caret above the composer again re-arms following.
	window.addEventListener('scroll', function () {
		if (!caretEl) {
			return;
		}

		stick = caretEl.getBoundingClientRect().bottom <= composerTop() - GAP + 2;
	}, { passive: true });

	function enabled() {
		return !!(document.body
			&& document.body.classList.contains('wp2bchat-teletype'));
	}

	/**
	 * Outermost typing blocks inside a message body.
	 */
	function collectBlocks(body) {
		var all = Array.prototype.slice.call(body.querySelectorAll(BLOCKS));
		var blocks = all.filter(function (el) {
			var parent = el.parentElement;

			while (parent && parent !== body) {
				if (parent.matches && parent.matches(BLOCKS)) {
					return false;
				}

				parent = parent.parentElement;
			}

			return true;
		});

		return blocks.length ? blocks : [body];
	}

	/**
	 * Reveal the rest of the active reply at once and stop typing it.
	 *
	 * Called when a new question is sent, when New chat is used, or when a
	 * new reply arrives, so the previous answer snaps to its finished state
	 * instead of continuing to print into the new turn.
	 */
	function finishActive() {
		var state = active;

		if (!state) {
			return;
		}

		active = null;
		state.cancelled = true;

		if (state.raf) {
			cancelAnimationFrame(state.raf);
			state.raf = 0;
		}

		if (state.timer) {
			clearTimeout(state.timer);
			state.timer = 0;
		}

		if (state.message.isConnected) {
			state.blocks.forEach(function (block) {
				block.style.display = '';
			});

			state.nodes.forEach(function (node, index) {
				node.nodeValue = state.originals[index];
			});
		}

		if (caretEl && caretEl.parentNode) {
			caretEl.parentNode.removeChild(caretEl);
		}

		caretEl = null;

		if (state.body) {
			state.body.classList.remove('is-typing');
		}
	}

	/**
	 * Print one block, then call done().
	 */
	function typeBlock(block, done, state) {
		var walker = document.createTreeWalker(block, NodeFilter.SHOW_TEXT, null);
		var nodes = [];
		var originals = [];
		var node;
		var total = 0;

		while ((node = walker.nextNode())) {
			if (node.nodeValue && node.nodeValue.length) {
				nodes.push(node);
				originals.push(node.nodeValue);
				total += node.nodeValue.length;
			}
		}

		if (!total) {
			done();
			return;
		}

		// Remembered so finishActive() can put the text back in one go.
		state.nodes = state.nodes.concat(nodes);
		state.originals = state.originals.concat(originals);

		nodes.forEach(function (textNode) {
			textNode.nodeValue = '';
		});

		var caret = document.createElement('span');
		caret.className = 'wp2bchat-caret';
		caret.setAttribute('aria-hidden', 'true');
		caretEl = caret;

		// Long replies still finish in a reasonable time.
		var duration = Math.max(700, Math.min(9000, total * 12));
		var start = null;
		var index = 0;
		var shown = 0;
		var revealed = 0;

		function frame(now) {
			if (state.cancelled) {
				return;
			}

			if (start === null) {
				start = now;
			}

			var t = Math.min(1, (now - start) / duration);
			var target = t >= 1 ? total : Math.floor(t * total);
			var remaining = target - revealed;

			while (remaining > 0 && index < nodes.length) {
				var textNode = nodes[index];
				var original = originals[index];
				var take = Math.min(original.length - shown, remaining);

				shown += take;
				remaining -= take;
				textNode.nodeValue = original.slice(0, shown);

				if (textNode.parentNode) {
					textNode.parentNode.insertBefore(caret, textNode.nextSibling);
				}

				if (shown >= original.length) {
					index += 1;
					shown = 0;
				}
			}

			revealed = target;
			followCaret();

			if (t < 1) {
				state.raf = requestAnimationFrame(frame);
				return;
			}

			state.raf = 0;

			if (caret.parentNode) {
				caret.remove();
			}

			caretEl = null;
			done();
		}

		state.raf = requestAnimationFrame(frame);
	}

	/**
	 * Type a whole message body.
	 */
	function typeMessage(message) {
		var body = message.querySelector('.wp2bchat-message__body');

		if (!body) {
			return;
		}

		// Only one reply prints at a time.
		finishActive();

		var blocks = collectBlocks(body);

		blocks.forEach(function (block) {
			if (block !== body) {
				block.style.display = 'none';
			}
		});

		body.classList.add('is-typing');
		stick = true;

		var state = {
			message: message,
			body: body,
			blocks: blocks,
			nodes: [],
			originals: [],
			raf: 0,
			timer: 0,
			cancelled: false
		};

		active = state;

		var i = 0;

		function next() {
			if (state.cancelled) {
				return;
			}

			if (i >= blocks.length) {
				body.classList.remove('is-typing');

				if (active === state) {
					active = null;
				}

				// The typing loop follows the caret, which leaves the thumbs
				// bar below the last character. Scroll the finished answer's
				// feedback bar fully above the composer.
				if (stick && window.wp2bchatScrollLatest) {
					window.wp2bchatScrollLatest();
				}

				return;
			}

			var block = blocks[i];
			i += 1;

			if (block !== body) {
				block.style.display = '';
			}

			if (block === body || block.textContent.replace(/\s+/g, '')) {
				typeBlock(block, next, state);
			} else {
				// Empty block (horizontal rule, blank paragraph): skip.
				state.timer = setTimeout(next, 0);
			}
		}

		next();
	}

	/**
	 * Type every assistant reply that has not been typed yet.
	 */
	function scan(root) {
		var scope = root || document;
		var messages = scope.querySelectorAll
			? scope.querySelectorAll('.wp2bchat-message--assistant')
			: [];

		Array.prototype.forEach.call(messages, function (message) {
			if (message.dataset.wp2bchatTyped) {
				return;
			}

			message.dataset.wp2bchatTyped = '1';

			if (enabled() && !REDUCED) {
				typeMessage(message);
			}
		});
	}

	if (document.body) {
		document.body.addEventListener('htmx:afterSwap', function (evt) {
			// Any newly swapped message means a new turn has started, so the
			// reply still printing belongs to the previous one.
			var target = evt.detail ? evt.detail.target : null;

			if (target && target.id === 'wp2bchat-messages') {
				finishActive();
			}

			scan(document);
		});

		// Sending a new question, or resetting the chat, stops the previous
		// reply mid-print and shows the rest of it at once.
		document.body.addEventListener('htmx:beforeRequest', function (evt) {
			var elt = evt.detail ? evt.detail.elt : null;

			if (!elt || !elt.classList) {
				return;
			}

			if (elt.classList.contains('wp2bchat-form') || elt.classList.contains('wp2bchat-reset-form')) {
				finishActive();
			}
		});
	}

	scan(document);
})();
