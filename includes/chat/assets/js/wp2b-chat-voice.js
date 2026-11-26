/**
 * 20 Chat — speak a question into the composer.
 *
 * Ported from 30 Voice Agent: the browser's SpeechRecognition API writes
 * interim and final text straight into #wp2bchat-input. Nothing is sent; the
 * visitor still presses send.
 *
 * - Toggle: tap to listen, tap again to stop.
 * - Space starts listening when the composer is empty, and a second Space
 *   stops the microphone and sends the message as if Enter had been pressed.
 * - A pause of about two seconds ends the dictation, 60 seconds is the max.
 * - Text already in the field is kept, dictation is appended after it.
 * - The field's `input` event is dispatched on every update so the composer
 *   auto-resize and the reserved scroll space stay correct.
 */
(function () {
	'use strict';

	var button = document.getElementById('wp2bchat-voice');
	var input = document.getElementById('wp2bchat-input');
	var status = document.getElementById('wp2bchat-voice-status');
	var Rec = window.SpeechRecognition || window.webkitSpeechRecognition;

	if (!button || !input) {
		return;
	}

	var label = button.querySelector('.wp2bchat-voice__label');
	var idleLabel = button.getAttribute('data-idle') || 'Speak your question';
	var listenLabel = button.getAttribute('data-listening') || 'Listening…';
	var lang = button.getAttribute('data-lang')
		|| document.documentElement.lang
		|| navigator.language
		|| 'en-GB';

	var recognition = null;
	var listening = false;
	var starting = false;
	var manualStop = false;
	var failed = false;
	var base = '';
	var finalText = '';
	var silenceTimer = 0;
	var maxTimer = 0;
	var startTimer = 0;

	// Set when Space (or the button while listening) asks for a send on stop.
	var pendingSend = false;

	/**
	 * Read a translated message from the button's data attributes.
	 */
	function message(key, fallback) {
		return button.getAttribute('data-' + key) || fallback;
	}

	function say(text) {
		if (!status) {
			return;
		}

		status.textContent = text || '';
		status.hidden = !text;
	}

	function setLabel(text) {
		if (label) {
			label.textContent = text;
		} else {
			button.textContent = text;
		}
	}

	function joinText(prefix, text) {
		if (!prefix) {
			return text;
		}

		if (!text) {
			return prefix;
		}

		return prefix + ' ' + text;
	}

	/**
	 * Write the dictation into the composer and tell the chat scripts.
	 */
	function paint(dictation) {
		input.value = joinText(base, dictation);

		input.dispatchEvent(new Event('input', { bubbles: true }));

		try {
			input.setSelectionRange(input.value.length, input.value.length);
		} catch (e) {
			/* Ignore: some browsers refuse on hidden fields. */
		}
	}

	function clearTimers() {
		window.clearTimeout(silenceTimer);
		window.clearTimeout(maxTimer);
		window.clearTimeout(startTimer);
		silenceTimer = 0;
		maxTimer = 0;
		startTimer = 0;
	}

	/**
	 * Stop after a natural pause, so the button does not listen forever.
	 */
	function armSilence(delay) {
		window.clearTimeout(silenceTimer);
		silenceTimer = window.setTimeout(stop, delay);
	}

	function setListening(on) {
		listening = on;
		button.classList.toggle('is-listening', on);
		button.setAttribute('aria-pressed', on ? 'true' : 'false');
		setLabel(on ? listenLabel : idleLabel);
	}

	/**
	 * Send the composer the same way the Enter key does in wp2b-chat.js.
	 */
	function sendMessage() {
		var form = document.querySelector('.wp2bchat-form');

		if (!form || input.value.trim() === '') {
			return;
		}

		if (window.htmx && typeof window.htmx.trigger === 'function') {
			window.htmx.trigger(form, 'submit');
			return;
		}

		if (typeof form.requestSubmit === 'function') {
			form.requestSubmit();
		}
	}

	function fail(text) {
		failed = true;
		clearTimers();
		setListening(false);
		say(text);
	}

	/**
	 * Reasons the microphone cannot be used, checked before listening.
	 */
	function blockedReason() {
		if (!Rec) {
			return message('unsupported', 'This browser cannot listen.');
		}

		if (!window.isSecureContext) {
			return message('insecure', 'Speech input needs HTTPS.');
		}

		return '';
	}

	var blocked = blockedReason();

	if (blocked) {
		button.classList.add('is-unavailable');
		button.setAttribute('aria-disabled', 'true');
		button.title = blocked;
	} else {
		recognition = new Rec();
		recognition.lang = String(lang).replace('_', '-');
		recognition.continuous = true;
		recognition.interimResults = true;
		recognition.maxAlternatives = 1;

		recognition.onstart = function () {
			window.clearTimeout(startTimer);
			startTimer = 0;
			starting = false;
			failed = false;
			say('');
			setListening(true);
			armSilence(9000);

			maxTimer = window.setTimeout(stop, 60000);
		};

		recognition.onresult = function (event) {
			var interim = '';

			for (var i = event.resultIndex; i < event.results.length; i++) {
				var result = event.results[i];
				var text = result[0] ? result[0].transcript : '';

				if (result.isFinal) {
					finalText += text;
				} else {
					interim += text;
				}
			}

			paint((finalText + interim).trim());
			armSilence(2200);
		};

		recognition.onerror = function (event) {
			var code = event.error || '';
			var text = '';

			if (code === 'not-allowed' || code === 'service-not-allowed') {
				text = message('denied', 'Microphone access was blocked.');
			} else if (code === 'audio-capture') {
				text = message('capture', 'No microphone was found.');
			} else if (code === 'network') {
				text = message('network', 'The speech service could not be reached.');
			} else if (code === 'language-not-supported') {
				text = message('language', 'The speech language is not supported.');
			} else if (code === 'no-speech') {
				text = message('nospeech', 'I did not catch that.');
			} else if (code !== 'aborted') {
				text = message('error', 'Speech input failed.');
			}

			if (text) {
				fail(text);
			}
		};

		recognition.onend = function () {
			var hadText = (finalText || input.value).trim() !== '';
			var sendNow = pendingSend;

			clearTimers();
			setListening(false);
			pendingSend = false;

			if (sendNow) {
				say('');
				input.focus();
				sendMessage();
				return;
			}

			if (starting) {
				starting = false;
				fail(message('nostart', 'The microphone did not start. Check the browser permission.'));
				return;
			}

			if (hadText) {
				say('');
				input.focus();
				return;
			}

			if (!manualStop && !failed) {
				say(message('none', 'I did not hear anything.'));
			}
		};
	}

	/**
	 * Start or stop dictation.
	 */
	function stop() {
		clearTimers();

		if (recognition && (listening || starting)) {
			try {
				recognition.stop();
			} catch (e) {
				/* Ignore. */
			}
		}
	}

	/**
	 * Begin dictating, keeping anything already typed as the prefix.
	 */
	function startListening() {
		manualStop = false;
		failed = false;
		pendingSend = false;
		finalText = '';
		base = input.value.trim();
		starting = true;

		say(message('starting', 'Starting the microphone…'));

		try {
			// Start inside the click so the browser keeps the user gesture.
			recognition.start();
		} catch (e) {
			starting = false;
			fail(message('error', 'Speech input failed.'));
			return;
		}

		// No event at all means the browser refused without telling us.
		startTimer = window.setTimeout(function () {
			if (!listening && !failed) {
				try {
					recognition.abort();
				} catch (e) {
					/* Ignore. */
				}

				fail(message('nostart', 'The microphone did not start. Check the browser permission.'));
			}
		}, 6000);
	}

	button.addEventListener('click', function () {
		if (blocked) {
			say(blocked);
			return;
		}

		if (listening || starting) {
			manualStop = true;
			stop();
			return;
		}

		startListening();
	});

	/**
	 * Space toggles the microphone.
	 *
	 * - Composer empty and idle: Space starts listening and inserts no space.
	 * - Composer has text and idle: Space types a space as usual.
	 * - Listening: Space stops the microphone and sends the message.
	 */
	document.addEventListener('keydown', function (evt) {
		if (evt.defaultPrevented || evt.repeat) {
			return;
		}

		if (evt.key !== ' ' && evt.key !== 'Spacebar') {
			return;
		}

		if (evt.ctrlKey || evt.metaKey || evt.altKey) {
			return;
		}

		var active = document.activeElement;

		// Let the focused control handle its own Space: the voice button
		// would otherwise be clicked twice, and other fields/buttons need it.
		if (active && active !== input && active !== document.body) {
			var tag = (active.tagName || '').toLowerCase();

			if (tag === 'button' || tag === 'a' || tag === 'input' || tag === 'select' || active.isContentEditable) {
				return;
			}
		}

		if (listening || starting) {
			evt.preventDefault();
			pendingSend = true;
			manualStop = true;
			stop();
			return;
		}

		// Nothing to dictate over: let the field type a space.
		if (input.value.trim() !== '') {
			return;
		}

		if (blocked) {
			return;
		}

		evt.preventDefault();
		startListening();
	});

	// Sending, or starting a new chat, ends the dictation.
	document.body.addEventListener('htmx:beforeRequest', function (evt) {
		var elt = evt.detail ? evt.detail.elt : null;

		if (!elt || !elt.classList) {
			return;
		}

		if (elt.classList.contains('wp2bchat-form') || elt.classList.contains('wp2bchat-reset-form')) {
			manualStop = true;
			stop();
		}
	});
})();
