/**
 * 25 RAG — busy state for the action buttons.
 *
 * Regenerating, re-indexing, creating chat summaries and uploading all post a
 * form and then redirect. While the request runs, the pressed button keeps its
 * size, shows the WordPress spinner and cannot be pressed twice.
 */
(function () {
	'use strict';

	var forms = document.querySelectorAll('.wp2brag-settings form');

	if (!forms.length) {
		return;
	}

	Array.prototype.forEach.call(forms, function (form) {
		form.addEventListener('submit', function (evt) {
			if (form.dataset.wp2bragBusy) {
				evt.preventDefault();
				return;
			}

			form.dataset.wp2bragBusy = '1';

			var button = form.querySelector('input[type="submit"], button[type="submit"]');

			if (!button) {
				return;
			}

			button.classList.add('wp2brag-is-busy');
			button.setAttribute('aria-busy', 'true');

			var spinner = document.createElement('span');
			spinner.className = 'spinner is-active wp2brag-spinner';
			spinner.setAttribute('aria-hidden', 'true');

			if (button.nextSibling) {
				button.parentNode.insertBefore(spinner, button.nextSibling);
			} else {
				button.parentNode.appendChild(spinner);
			}

			// The POST already carries every field, so disabling is safe and
			// stops a double submit.
			button.disabled = true;
		});
	});
})();
