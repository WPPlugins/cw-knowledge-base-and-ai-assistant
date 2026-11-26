/**
 * 20 Chat — thumbs feedback.
 *
 * Sends a rating for one assistant answer to admin-ajax.php. A thumbs down
 * also reveals an optional “what was wrong?” box. The answer text is read from
 * the rendered DOM, so the bar itself stays small.
 */
(function () {
	'use strict';

	var SESSION_KEY = 'wp2bchat-feedback-session:v1';

	/**
	 * Random id for this browser. Used to prevent duplicate ratings and to
	 * rate-limit submissions.
	 *
	 * @return {string}
	 */
	function sessionId() {
		try {
			var saved = window.localStorage.getItem(SESSION_KEY);
			if (saved && /^[a-zA-Z0-9_-]{8,32}$/.test(saved)) {
				return saved;
			}
		} catch (e) {
			// localStorage can be blocked; fall back to a per-page id.
		}

		var id = '';
		var bytes = new Uint8Array(16);

		if (window.crypto && window.crypto.getRandomValues) {
			window.crypto.getRandomValues(bytes);
			Array.prototype.forEach.call(bytes, function (byte) {
				id += ('0' + byte.toString(16)).slice(-2);
			});
		} else {
			id = String(Date.now()) + Math.random().toString(16).slice(2);
		}

		id = id.replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 32);

		try {
			window.localStorage.setItem(SESSION_KEY, id);
		} catch (e) {
			// Ignore; the id still works for this request.
		}

		return id;
	}

	/**
	 * Find the user question immediately before an assistant message.
	 *
	 * @param {Element} message Assistant message article.
	 * @return {string}
	 */
	function questionFor(message) {
		var node = message ? message.previousElementSibling : null;

		while (node) {
			if (node.classList && node.classList.contains('wp2bchat-message--user')) {
				return textOf(node);
			}

			node = node.previousElementSibling;
		}

		return '';
	}

	/**
	 * Read the body text of a message article.
	 *
	 * @param {Element} message Message article.
	 * @return {string}
	 */
	function textOf(message) {
		var body = message ? message.querySelector('.wp2bchat-message__body') : null;

		if (!body) {
			return '';
		}

		var copy = body.cloneNode(true);

		// The citation line is metadata, not part of the answer text.
		copy.querySelectorAll('.wp2bchat-citation').forEach(function (node) {
			node.remove();
		});

		return String(copy.textContent || '').trim();
	}

	/**
	 * Collect cited filenames from the rendered answer.
	 *
	 * @param {Element} message Assistant message article.
	 * @return {Array<string>}
	 */
	function documentsFor(message) {
		if (!message) {
			return [];
		}

		return Array.prototype.map.call(
			message.querySelectorAll('.wp2bchat-citation code'),
			function (node) {
				return String(node.textContent || '').trim();
			}
		).filter(Boolean);
	}

	/**
	 * Send one feedback request.
	 *
	 * @param {Element} bar    Feedback bar.
	 * @param {number}  rating 1 or -1.
	 * @param {string}  note   Optional note.
	 * @return {Promise}
	 */
	function send(bar, rating, note) {
		var message = bar.closest('.wp2bchat-message');
		var endpoint = bar.getAttribute('data-endpoint') || '';
		var nonce = bar.getAttribute('data-nonce') || '';
		var source = bar.getAttribute('data-source') || 'wp2bchat';
		var model = bar.getAttribute('data-model') || '';
		var question = questionFor(message);
		var answer = textOf(message);

		if (!endpoint || !question || !answer) {
			return Promise.reject(new Error('Feedback is not ready.'));
		}

		var body = new URLSearchParams();
		body.set('action', 'wp2bchat_feedback');
		body.set('rating', String(rating));
		body.set('source', source);
		body.set('model', model);
		body.set('question', question);
		body.set('answer', answer);
		body.set('note', note || '');
		body.set('session_id', sessionId());
		body.set('documents', JSON.stringify(documentsFor(message)));

		return fetch(endpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-WP2BCHAT-NONCE': nonce
			},
			body: body.toString()
		}).then(function (response) {
			return response.json().then(function (json) {
				if (!response.ok || !json || !json.success) {
					throw new Error(
						json && json.data && json.data.message
							? json.data.message
							: 'Feedback could not be saved.'
					);
				}

				return json;
			});
		});
	}

	/**
	 * Show a status message in a bar.
	 *
	 * @param {Element} bar    Feedback bar.
	 * @param {string}  text   Message.
	 * @param {boolean} isError Error styling.
	 */
	function status(bar, text, isError) {
		var node = bar.querySelector('.wp2bchat-feedback__status');

		if (!node) {
			return;
		}

		node.textContent = text;
		node.hidden = !text;
		node.classList.toggle('wp2bchat-feedback__status--error', !!isError);
	}

	/**
	 * Mark one rating button selected.
	 *
	 * @param {Element} bar    Feedback bar.
	 * @param {number}  rating Chosen rating.
	 */
	function select(bar, rating) {
		bar.querySelectorAll('.wp2bchat-feedback__btn').forEach(function (button) {
			var chosen = Number(button.getAttribute('data-rating')) === rating;
			button.setAttribute('aria-pressed', chosen ? 'true' : 'false');
		});
	}

	/**
	 * Disable the rating buttons while a request is running.
	 *
	 * @param {Element} bar  Feedback bar.
	 * @param {boolean} busy Whether the request is running.
	 */
	function setBusy(bar, busy) {
		bar.querySelectorAll('.wp2bchat-feedback__btn').forEach(function (button) {
			button.disabled = busy;
		});
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest ? event.target.closest('.wp2bchat-feedback__btn') : null;

		if (button) {
			var bar = button.closest('.wp2bchat-feedback');
			var rating = Number(button.getAttribute('data-rating'));

			if (!bar || (rating !== 1 && rating !== -1)) {
				return;
			}

			event.preventDefault();
			select(bar, rating);
			setBusy(bar, true);
			status(bar, 'Saving…', false);

			// The note box belongs to the thumbs-down state only. Hide it as
			// soon as thumbs up is chosen, even if it was already open.
			var note = bar.querySelector('.wp2bchat-feedback__note');
			var noteInput = note ? note.querySelector('.wp2bchat-feedback__input') : null;

			if (note) {
				note.hidden = rating !== -1;

				if (rating === 1 && noteInput) {
					noteInput.value = '';
				}
			}

			send(bar, rating, '')
				.then(function () {
					setBusy(bar, false);
					status(bar, rating === 1 ? 'Thanks — saved.' : 'Thanks — saved. Add a note if you want.', false);

					if (rating === -1 && note) {
						note.hidden = false;

						if (noteInput) {
							noteInput.focus();
						}
					}
				})
				.catch(function (error) {
					setBusy(bar, false);
					status(bar, error.message || 'Feedback could not be saved.', true);

					if (rating === -1 && note) {
						note.hidden = false;
					}
				});

			return;
		}

		var sendButton = event.target.closest ? event.target.closest('.wp2bchat-feedback__send') : null;

		if (!sendButton) {
			return;
		}

		var noteBar = sendButton.closest('.wp2bchat-feedback');
		var noteBox = noteBar ? noteBar.querySelector('.wp2bchat-feedback__note') : null;
		var noteInput = noteBox ? noteBox.querySelector('.wp2bchat-feedback__input') : null;
		var note = noteInput ? String(noteInput.value || '').trim() : '';

		if (!noteBar || !note) {
			return;
		}

		event.preventDefault();
		sendButton.disabled = true;
		status(noteBar, 'Saving note…', false);

		send(noteBar, -1, note)
			.then(function () {
				if (noteBox) {
					noteBox.hidden = true;
				}

				status(noteBar, 'Thanks — note saved.', false);
			})
			.catch(function (error) {
				status(noteBar, error.message || 'Note could not be saved.', true);
				sendButton.disabled = false;
			});
	});
})();
