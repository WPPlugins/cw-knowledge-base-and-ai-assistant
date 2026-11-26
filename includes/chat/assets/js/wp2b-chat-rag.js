/**
 * 20 Chat — RAG tools in the chat footer.
 *
 * "Upload & Index" needs no file dialog: the current conversation is built
 * with the same Markdown builder the download button uses and posted to
 * admin-post.php, which writes it into uploads/rag/ and rebuilds index.md.
 * The hidden fields live in the footer form; this script fills them on submit.
 */
(function () {
	'use strict';

	var form = document.getElementById('wp2bchat-rag-upload');

	if (!form) {
		return;
	}

	var markdownField = document.getElementById('wp2bchat-transcript-md');
	var nameField = document.getElementById('wp2bchat-transcript-name');
	var uploadHistoryField = document.getElementById('wp2bchat-rag-history');
	var actions = document.querySelector('.wp2bchat-actions');

	/**
	 * Show a short message in the footer without reloading the page.
	 */
	function warn(message) {
		if (!actions) {
			return;
		}

		var notice = document.getElementById('wp2bchat-rag-local-notice');

		if (!notice) {
			notice = document.createElement('p');
			notice.id = 'wp2bchat-rag-local-notice';
			notice.className = 'wp2bchat-rag-notice wp2bchat-rag-notice--error';
			notice.setAttribute('role', 'status');
			actions.insertBefore(notice, actions.firstChild);
		}

		notice.textContent = message;
	}

	/**
	 * True when the hidden history field holds at least one message.
	 */
	function hasHistory() {
		var field = document.getElementById('wp2bchat-history');

		if (!field) {
			return false;
		}

		try {
			var parsed = JSON.parse(field.value || '[]');
			return Array.isArray(parsed) && parsed.length > 0;
		} catch (e) {
			return false;
		}
	}

	form.addEventListener('submit', function (evt) {
		if (!markdownField || !nameField || !window.wp2bchatTranscript || !uploadHistoryField) {
			evt.preventDefault();
			warn('The transcript could not be built. Reload the page and try again.');
			return;
		}

		var transcript = window.wp2bchatTranscript();

		if (transcript.empty && !hasHistory()) {
			evt.preventDefault();
			warn('There is no conversation to upload yet.');
			return;
		}

		markdownField.value = transcript.empty ? '' : transcript.markdown;
		nameField.value = transcript.filename;

		// Keep the server-side fallback history in sync even if an OOB swap
		// was missed (for example after a network retry).
		var historyField = document.getElementById('wp2bchat-history');

		if (uploadHistoryField && historyField) {
			uploadHistoryField.value = historyField.value || '[]';
		}
	});
})();
