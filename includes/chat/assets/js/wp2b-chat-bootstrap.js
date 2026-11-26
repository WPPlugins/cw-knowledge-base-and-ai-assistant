/**
 * Chat bootstrap: apply the saved appearance before the first paint.
 *
 * Loaded in the document head on both chat surfaces. The theme attribute is
 * applied immediately; the body class is applied as soon as the body exists.
 */
(function () {
	'use strict';

	function applyBodyClass() {
		var saved = {};
		var teletype = true;

		try {
			saved = JSON.parse(window.localStorage.getItem('wp2bchat-ui-settings:v1')) || {};
		} catch (error) {
			saved = {};
		}

		if (saved.base && saved.base.teletype === false) {
			teletype = false;
		}

		document.body.classList.toggle('wp2bchat-teletype', teletype);
	}

	try {
		var saved = JSON.parse(window.localStorage.getItem('wp2bchat-ui-settings:v1')) || {};
		var mode = saved.mode;
		var dark;

		if (mode !== 'light' && mode !== 'dark' && mode !== 'auto') {
			mode = 'auto';
		}

		dark = mode === 'dark'
			|| (mode === 'auto' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);

		document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
	} catch (error) {
		document.documentElement.setAttribute('data-theme', 'light');
	}

	if (document.body) {
		applyBodyClass();
	} else {
		document.addEventListener('DOMContentLoaded', applyBodyClass);
	}
})();
