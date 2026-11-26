/**
 * OpenRouter admin page behaviour.
 *
 * Reveals the key only while it is being typed, confirms destructive actions
 * and prevents accidental double submissions.
 */
(function () {
	'use strict';

	document.querySelectorAll('.wp2bor-toggle-secret').forEach(function (button) {
		button.addEventListener('click', function () {
			var input = document.getElementById(button.getAttribute('data-target'));
			if (!input) {
				return;
			}

			var reveal = input.type === 'password';
			input.type = reveal ? 'text' : 'password';
			button.textContent = reveal ? 'Hide' : 'Show';
		});
	});

	document.querySelectorAll('[data-confirm]').forEach(function (button) {
		button.addEventListener('click', function (event) {
			var message = button.getAttribute('data-confirm');
			if (message && !window.confirm(message)) {
				event.preventDefault();
			}
		});
	});

	document.querySelectorAll('.wp2bor-wrap form').forEach(function (form) {
		form.addEventListener('submit', function () {
			var button = form.querySelector('button[type="submit"]');
			if (button) {
				window.setTimeout(function () {
					button.disabled = true;
				}, 0);
			}
		});
	});
})();
