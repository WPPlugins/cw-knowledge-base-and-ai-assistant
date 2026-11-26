/**
 * 20 Chat — Client-side helpers for the HTMX chat interface.
 */
(function () {
	'use strict';

	var input = document.getElementById('wp2bchat-input');
	var messages = document.getElementById('wp2bchat-messages');

	// Vertical breathing gap between the last printed character and the
	// composer input. Keep in sync with the typewriter script.
	var COMPOSER_GAP = 30;

	// Extra room below the feedback bar so the thumbs controls are never
	// hidden behind the fixed composer on a long answer.
	var FEEDBACK_GAP = 40;

	// Larger gap used while the thinking spinner is showing, so the spinner
	// is never hidden behind the fixed composer.
	var WAITING_GAP = 60;
	var waiting = false;

	/**
	 * Top edge of the composer input in viewport coordinates.
	 */
	function composerTop() {
		var form = document.querySelector('.wp2bchat-form');

		if (form) {
			return form.getBoundingClientRect().top;
		}

		var footer = document.querySelector('.wp2bchat-footer');

		return footer ? footer.getBoundingClientRect().top : window.innerHeight;
	}

	/**
	 * Reserve enough scroll room below the transcript for the fixed composer
	 * plus the 30px gap, however tall the input has grown.
	 */
	function syncComposerSpace() {
		var form = document.querySelector('.wp2bchat-form');
		var wrap = document.querySelector('.wp2bchat-wrap');

		if (!form || !wrap) {
			return;
		}

		// Reserve at least the feedback gap so the page can scroll the last
		// thumbs bar fully above the composer.
		var gap = waiting ? WAITING_GAP : Math.max(COMPOSER_GAP, FEEDBACK_GAP);
		var space = Math.max(0, window.innerHeight - form.getBoundingClientRect().top) + gap;
		wrap.style.setProperty('--wp2bchat-composer-space', space + 'px');
	}

	/**
	 * Scroll only as far as needed to keep an element the given gap above the
	 * input.
	 */
	function scrollAboveComposer(el, gap) {
		if (!el) {
			return;
		}

		gap = typeof gap === 'number' ? gap : COMPOSER_GAP;

		var delta = el.getBoundingClientRect().bottom - (composerTop() - gap);

		if (delta > 0) {
			window.scrollBy(0, delta);
		}
	}

	/**
	 * Tick down until the spinner has a layout box, then lift it 60px above
	 * the composer.
	 */
	function scrollToSpinner(tries) {
		var spinner = document.getElementById('wp2bchat-spinner');

		if (!spinner) {
			return;
		}

		if (!spinner.getBoundingClientRect().height && tries > 0) {
			window.setTimeout(function () {
				scrollToSpinner(tries - 1);
			}, 50);
			return;
		}

		scrollAboveComposer(spinner, WAITING_GAP);
	}

	/**
	 * Reserve the larger waiting gap and reveal the thinking spinner.
	 */
	function beginWaiting() {
		waiting = true;
		syncComposerSpace();

		window.requestAnimationFrame(function () {
			syncComposerSpace();
			scrollToSpinner(4);
		});
	}

	/**
	 * Return to the normal 30px transcript gap.
	 */
	function endWaiting() {
		if (!waiting) {
			return;
		}

		waiting = false;
		syncComposerSpace();
	}

	// Shared with the teletype typewriter so both use the same gap.
	window.wp2bchatComposerTop = composerTop;
	window.wp2bchatComposerGap = COMPOSER_GAP;

	window.wp2bchatScrollLatest = function () {
		var live = document.getElementById('wp2bchat-messages');
		var last = live ? live.lastElementChild : null;
		var feedback = last ? last.querySelector('.wp2bchat-feedback') : null;

		// On a final assistant answer, anchor the thumbs bar itself rather
		// than the end of the typed text, and leave 40px between it and the
		// composer. Messages without feedback keep the normal 30px gap.
		if (feedback) {
			scrollAboveComposer(feedback, FEEDBACK_GAP);
			return;
		}

		scrollAboveComposer(last);
	};

	syncComposerSpace();

	/**
	 * Whether a document tool call is still running.
	 */
	function toolCallInProgress() {
		return !!document.querySelector('.wp2bchat-tool-call');
	}

	/**
	 * Auto-expand the textarea as the user types.
	 */
	function autoResize(el) {
		el.style.height = 'auto';
		var next = Math.min(el.scrollHeight, 200);
		el.style.height = next + 'px';
	}

	if (input) {
		input.addEventListener('input', function () {
			autoResize(input);
			syncComposerSpace();
		});

		input.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && !e.shiftKey) {
				e.preventDefault();
				if (toolCallInProgress()) {
					return;
				}
				var form = input.closest('form');
				if (form) {
					htmx.trigger(form, 'submit');
				}
			}
		});
	}

	var chatForm = document.querySelector('.wp2bchat-form');

	if (chatForm) {
		chatForm.addEventListener(
			'submit',
			function (e) {
				if (toolCallInProgress()) {
					e.preventDefault();
				}
			},
			true
		);
	}

	/**
	 * Scroll the messages container to the bottom after new content arrives.
	 */
	if (document.body) {
		document.body.addEventListener('htmx:afterSwap', function (evt) {
			if (
				evt.detail.target
				&& evt.detail.target.id === 'wp2bchat-messages'
			) {
				// Clear the input after a successful send.
				if (input) {
					input.value = '';
					input.style.height = 'auto';
					input.focus();
				}
			}

			// Let the typewriter hide its as-yet-unprinted blocks first, then
			// keep the latest message 30px above the fixed composer.
			window.requestAnimationFrame(function () {
				syncComposerSpace();
				window.wp2bchatScrollLatest();
			});
		});

		// The form request shows the thinking spinner. Give it 60px of room
		// as soon as the request starts, not when the answer arrives.
		document.body.addEventListener('htmx:beforeRequest', function (evt) {
			var elt = evt.detail ? evt.detail.elt : null;

			if (elt && elt.classList && elt.classList.contains('wp2bchat-form')) {
				beginWaiting();
			}
		});

		['htmx:afterRequest', 'htmx:responseError', 'htmx:sendError', 'htmx:timeout'].forEach(function (name) {
			document.body.addEventListener(name, function (evt) {
				var elt = evt.detail ? evt.detail.elt : null;

				if (elt && elt.classList && elt.classList.contains('wp2bchat-form')) {
					endWaiting();
				}
			});
		});
	}

	// Keep the reserved composer space correct when the input grows or the
	// viewport changes size.
	window.addEventListener('resize', syncComposerSpace);

	if (window.ResizeObserver) {
		var composer = document.querySelector('.wp2bchat-form');

		if (composer) {
			new ResizeObserver(syncComposerSpace).observe(composer);
		}
	}

	/**
	 * Scroll to bottom on initial load if there are messages (should be empty).
	 */
	if (messages) {
		syncComposerSpace();
		scrollAboveComposer(messages.lastElementChild);
	}

	/**
	 * Sync the knowledge-source checkboxes with the hidden form field.
	 *
	 * Rules:
	 * - RAG only          -> 'wp2bchat'
	 * - 2nd Brain only    -> '2ndbrain'
	 * - both ticked       -> 'both' (RAG is searched first, then 2nd Brain)
	 * - neither ticked    -> RAG is re-ticked, 'wp2bchat', and the note shows
	 *                        that RAG is the default and minimum source.
	 */
	var ragBox   = document.getElementById('wp2bchat-source-rag');
	var brainBox = document.getElementById('wp2bchat-source-brain');
	var note     = document.getElementById('wp2bchat-source-note');
	var sourceField = document.getElementById('wp2bchat-source-field');

	function syncSource() {
		if (!ragBox || !sourceField) {
			return;
		}

		var brainOn = !!(brainBox && brainBox.checked);
		var forced  = false;

		if (!ragBox.checked && !brainOn) {
			ragBox.checked = true;
			forced = true;
		}

		if (note) {
			note.hidden = !forced;
		}

		if (ragBox.checked && brainOn) {
			sourceField.value = 'both';
		} else if (brainOn) {
			sourceField.value = '2ndbrain';
		} else {
			sourceField.value = 'wp2bchat';
		}
	}

	if (ragBox) {
		ragBox.addEventListener('change', syncSource);
	}

	if (brainBox) {
		brainBox.addEventListener('change', syncSource);
	}

	syncSource();
})();
