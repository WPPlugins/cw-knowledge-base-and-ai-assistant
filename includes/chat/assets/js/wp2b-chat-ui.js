/**
 * 20 Chat — front-end chat appearance customiser.
 *
 * Mirrors the shared "Aa" site customiser used by generated HTML pages, but
 * only changes chat tokens: text size, UI size, line height, width, bubble
 * width, font and light/dark colours. State is stored in localStorage.
 */
(function () {
	'use strict';

	var STORE = 'wp2bchat-ui-settings:v1';
	var INIT_MODE = 'auto';

	var FONT_OPTIONS = [
		{
			label: 'System sans',
			value: '-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif'
		},
		{
			label: 'Inter / Helvetica',
			value: 'Inter,"Helvetica Neue",Helvetica,Arial,sans-serif'
		},
		{
			label: 'Georgia serif',
			value: 'Georgia,"Times New Roman",Times,serif'
		},
		{
			label: 'Iowan / Palatino',
			value: '"Iowan Old Style",Palatino,"Palatino Linotype","Book Antiqua",Georgia,serif'
		},
		{
			label: 'Monospace',
			value: '"JetBrains Mono","Fira Code",ui-monospace,SFMono-Regular,Consolas,monospace'
		}
	];

	var SPEC = [
		{
			table: 'type',
			title: 'Text',
			items: [
				{ key: 'text_size', cssVar: '--wp2bchat-text-size', kind: 'number', unit: 'px', min: 14, max: 32, step: 0.5, def: 18, label: 'Message text size' },
				{ key: 'ui_size', cssVar: '--wp2bchat-ui-size', kind: 'number', unit: 'px', min: 11, max: 22, step: 0.5, def: 18, label: 'Labels and buttons' },
				{ key: 'line_height', cssVar: '--wp2bchat-line-height', kind: 'number', unit: '', min: 1.2, max: 2, step: 0.01, def: 1.55, label: 'Line height' }
			]
		},
		{
			table: 'layout',
			title: 'Layout',
			items: [
				{ key: 'max_width', cssVar: '--wp2bchat-max-width', kind: 'number', unit: 'px', min: 640, max: 1200, step: 10, def: 900, label: 'Chat width' },
				{ key: 'bubble_width', cssVar: '--wp2bchat-bubble-width', kind: 'number', unit: '%', min: 55, max: 95, step: 1, def: 80, label: 'Bubble width' }
			]
		},
		{
			table: 'font',
			title: 'Font',
			items: [
				{ key: 'font', cssVar: '--wp2bchat-font', kind: 'font', options: FONT_OPTIONS, def: FONT_OPTIONS[0].value, label: 'Chat font' }
			]
		},
		{
			table: 'effects',
			title: 'Effects',
			items: [
				{ key: 'teletype', kind: 'toggle', def: true, label: 'Teletype replies' }
			]
		},
		{
			table: 'colors',
			title: 'Colours',
			colors: true,
			items: [
				{ key: 'paper', cssVar: '--wp2bchat-paper', kind: 'color', label: 'Page background' },
				{ key: 'assistant', cssVar: '--wp2bchat-assistant', kind: 'color', label: 'Message bubble' },
				{ key: 'ink', cssVar: '--wp2bchat-ink', kind: 'color', label: 'Main text' },
				{ key: 'muted', cssVar: '--wp2bchat-muted', kind: 'color', label: 'Secondary text' },
				{ key: 'border', cssVar: '--wp2bchat-border', kind: 'color', label: 'Borders' },
				{ key: 'accent', cssVar: '--wp2bchat-accent', kind: 'color', label: 'Accent / send button' },
				{ key: 'accent_ink', cssVar: '--wp2bchat-accent-ink', kind: 'color', label: 'Accent text' }
			]
		}
	];

	var DEFAULTS = {
		base: {
			text_size: 18,
			ui_size: 18,
			line_height: 1.55,
			max_width: 900,
			bubble_width: 80,
			font: FONT_OPTIONS[0].value,
			teletype: true
		},
		colors: {
			light: {
				paper: '#f0eee6',
				assistant: '#f5f2ea',
				ink: '#1f1e1d',
				muted: '#55524c',
				border: '#e2ddd2',
				accent: '#d97757',
				accent_ink: '#ffffff'
			},
			dark: {
				paper: '#14171b',
				assistant: '#232830',
				ink: '#eef2f6',
				muted: '#9aa7b4',
				border: '#303944',
				accent: '#c9633f',
				accent_ink: '#ffffff'
			}
		}
	};

	var root = document.documentElement;
	var target = document.body;
	var darkQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

	var clone = function (o) {
		return JSON.parse(JSON.stringify(o));
	};

	var copy = function (to, from) {
		Object.keys(to).forEach(function (key) {
			delete to[key];
		});
		Object.keys(clone(from)).forEach(function (key) {
			to[key] = clone(from)[key];
		});
	};

	var saved = {};

	try {
		saved = JSON.parse(localStorage.getItem(STORE)) || {};
	} catch (e) {
		saved = {};
	}

	var state = {
		mode: saved.mode === 'light' || saved.mode === 'dark' || saved.mode === 'auto' ? saved.mode : INIT_MODE,
		base: Object.assign(clone(DEFAULTS.base), saved.base || {}),
		colors: {
			light: Object.assign(clone(DEFAULTS.colors.light), (saved.colors || {}).light || {}),
			dark: Object.assign(clone(DEFAULTS.colors.dark), (saved.colors || {}).dark || {})
		}
	};

	var resolved = function () {
		return state.mode === 'auto'
			? (darkQuery && darkQuery.matches ? 'dark' : 'light')
			: state.mode;
	};

	var currentColors = function () {
		return state.colors[resolved()];
	};

	var cssVal = function (item, value) {
		return item.unit ? value + item.unit : String(value);
	};

	var apply = function () {
		root.setAttribute('data-theme', resolved());

		if (!target) {
			return;
		}

		SPEC.forEach(function (group) {
			group.items.forEach(function (item) {
				if (item.kind === 'toggle') {
					target.classList.toggle('wp2bchat-teletype', state.base[item.key] !== false);
					return;
				}

				if (!item.cssVar) {
					return;
				}

				var value = item.kind === 'color' ? currentColors()[item.key] : state.base[item.key];

				if (value === undefined || value === null || value === '') {
					target.style.removeProperty(item.cssVar);
				} else {
					target.style.setProperty(item.cssVar, cssVal(item, value));
				}
			});
		});
	};

	var persist = function () {
		try {
			localStorage.setItem(STORE, JSON.stringify(state));
		} catch (e) {
			// Private mode or storage disabled; settings still work for this page.
		}
	};

	var panel = document.getElementById('wp2bchat-stylepanel');
	var button = document.getElementById('wp2bchat-stylebtn');
	var panelBody = document.getElementById('wp2bchat-sp-body');
	var modeSelect = document.getElementById('wp2bchat-sp-mode');

	if (!panel || !button || !panelBody || !modeSelect) {
		return;
	}

	var refs = {};

	var hex6 = function (value) {
		var v = String(value || '').trim().replace('#', '');

		if (v.length === 3) {
			v = v.split('').map(function (c) {
				return c + c;
			}).join('');
		}

		return '#' + v.slice(0, 6).padStart(6, '0');
	};

	var ensureFontOption = function (select, value) {
		if (!value) {
			return;
		}

		var found = Array.prototype.some.call(select.options, function (opt) {
			return opt.value === value;
		});

		if (!found) {
			var option = document.createElement('option');
			option.value = value;
			option.textContent = 'Custom';
			select.appendChild(option);
		}
	};

	var addGroup = function (group) {
		var wrap = document.createElement('div');
		wrap.className = 'wp2bchat-sp-group';

		var title = document.createElement('h3');
		title.textContent = group.title;

		if (group.colors) {
			var tag = document.createElement('span');
			tag.className = 'wp2bchat-sp-tag';
			tag.id = 'wp2bchat-sp-modetag';
			title.appendChild(tag);
		}

		wrap.appendChild(title);

		if (group.colors) {
			var grid = document.createElement('div');
			grid.className = 'wp2bchat-sp-colors';

			group.items.forEach(function (item) {
				var label = document.createElement('label');
				var swatch = document.createElement('input');
				swatch.type = 'color';
				swatch.title = item.label + '  (' + item.cssVar + ')';
				swatch.setAttribute('aria-label', item.label);

				var name = document.createElement('span');
				name.className = 'wp2bchat-sp-swatch-label';
				name.textContent = item.label;

				var hex = document.createElement('span');
				hex.className = 'wp2bchat-sp-hex';

				label.append(swatch, name, hex);
				grid.appendChild(label);

				swatch.addEventListener('input', function () {
					currentColors()[item.key] = swatch.value;
					hex.textContent = swatch.value;
					apply();
					persist();
				});

				refs[item.key] = { swatch: swatch, hex: hex };
			});

			wrap.appendChild(grid);
			panelBody.appendChild(wrap);
			return;
		}

		group.items.forEach(function (item) {
			var row = document.createElement('div');
			row.className = 'wp2bchat-sp-row';

			var label = document.createElement('label');
			label.textContent = item.label;
			row.appendChild(label);

			if (item.kind === 'toggle') {
				var checkbox = document.createElement('input');
				checkbox.type = 'checkbox';
				checkbox.setAttribute('aria-label', item.label);
				checkbox.checked = state.base[item.key] !== false;
				row.appendChild(checkbox);

				checkbox.addEventListener('change', function () {
					state.base[item.key] = checkbox.checked;
					apply();
					persist();
				});

				refs[item.key] = { checkbox: checkbox };
			} else if (item.kind === 'font') {
				var select = document.createElement('select');
				select.setAttribute('aria-label', item.label);

				(item.options || []).forEach(function (option) {
					var opt = document.createElement('option');
					opt.value = option.value;
					opt.textContent = option.label;
					select.appendChild(opt);
				});

				ensureFontOption(select, state.base[item.key]);
				select.value = state.base[item.key] || (item.options && item.options[0] ? item.options[0].value : '');
				row.appendChild(select);

				select.addEventListener('change', function () {
					state.base[item.key] = select.value;
					apply();
					persist();
				});

				refs[item.key] = { select: select };
			} else {
				var out = document.createElement('output');
				row.appendChild(out);

				var input = document.createElement('input');
				input.type = 'range';
				input.min = item.min;
				input.max = item.max;
				input.step = item.step;
				input.setAttribute('aria-label', item.label);
				row.appendChild(input);

				input.addEventListener('input', function () {
					state.base[item.key] = Number(input.value);
					out.textContent = input.value + (item.unit || '');
					apply();
					persist();
				});

				refs[item.key] = { input: input, out: out };
			}

			wrap.appendChild(row);
		});

		panelBody.appendChild(wrap);
	};

	SPEC.forEach(addGroup);

	var refresh = function () {
		if (modeSelect.value !== state.mode) {
			modeSelect.value = state.mode;
		}

		var mode = resolved();
		var modeTag = document.getElementById('wp2bchat-sp-modetag');

		if (modeTag) {
			modeTag.textContent = mode;
		}

		button.title = (button.getAttribute('data-title-prefix') || 'Chat appearance') + ' - ' + mode + ' mode';

		SPEC.forEach(function (group) {
			group.items.forEach(function (item) {
				var ref = refs[item.key];

				if (!ref) {
					return;
				}

				if (item.kind === 'color') {
					var value = currentColors()[item.key] || '#000000';
					ref.swatch.value = hex6(value);
					ref.hex.textContent = String(value);
				} else if (item.kind === 'toggle') {
					ref.checkbox.checked = state.base[item.key] !== false;
				} else if (item.kind === 'font') {
					var font = state.base[item.key] || '';
					ensureFontOption(ref.select, font);
					ref.select.value = font;
				} else {
					var n = state.base[item.key];
					ref.input.value = n;
					ref.out.textContent = n + (item.unit || '');
				}
			});
		});
	};

	var reopen = function () {
		apply();
		refresh();
	};

	modeSelect.addEventListener('change', function () {
		state.mode = modeSelect.value;
		reopen();
		persist();
	});

	var onSystemChange = function () {
		if (state.mode === 'auto') {
			reopen();
		}
	};

	if (darkQuery) {
		if (darkQuery.addEventListener) {
			darkQuery.addEventListener('change', onSystemChange);
		} else if (darkQuery.addListener) {
			darkQuery.addListener(onSystemChange);
		}
	}

	window.addEventListener('focus', onSystemChange);

	document.getElementById('wp2bchat-sp-reset').addEventListener('click', function () {
		copy(state.base, DEFAULTS.base);
		copy(state.colors.light, DEFAULTS.colors.light);
		copy(state.colors.dark, DEFAULTS.colors.dark);
		state.mode = INIT_MODE;

		try {
			localStorage.removeItem(STORE);
		} catch (e) {
			// Ignore storage errors.
		}

		reopen();
	});

	var toCss = function () {
		var lines = [
			'/* generated by the chat appearance panel - ' + resolved() + ' mode */',
			'body.wp2b-chat-page{'
		];

		SPEC.forEach(function (group) {
			if (group.colors) {
				return;
			}

			group.items.forEach(function (item) {
				if (!item.cssVar) {
					return;
				}

				lines.push('  ' + item.cssVar + ':' + cssVal(item, state.base[item.key]) + ';');
			});
		});

		SPEC[SPEC.length - 1].items.forEach(function (item) {
			lines.push('  ' + item.cssVar + ':' + state.colors.light[item.key] + ';');
		});

		lines.push('}', '', 'html[data-theme="dark"] body.wp2b-chat-page{');

		SPEC[SPEC.length - 1].items.forEach(function (item) {
			lines.push('  ' + item.cssVar + ':' + state.colors.dark[item.key] + ';');
		});

		lines.push('}');

		return lines.join('\n');
	};

	var copyText = function (text) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			return navigator.clipboard.writeText(text).then(function () {
				return true;
			}, function () {
				return false;
			});
		}

		var area = document.createElement('textarea');
		area.value = text;
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild(area);
		area.select();

		var ok = false;

		try {
			ok = document.execCommand('copy');
		} catch (e) {
			ok = false;
		}

		area.remove();

		return Promise.resolve(ok);
	};

	var copyBtn = document.getElementById('wp2bchat-sp-copy');
	var copyLabel = copyBtn.textContent;
	copyBtn.addEventListener('click', function () {
		copyText(toCss()).then(function (ok) {
			copyBtn.textContent = ok
				? (copyBtn.getAttribute('data-copied') || 'Copied')
				: (copyBtn.getAttribute('data-copy-failed') || 'Copy failed');
			setTimeout(function () {
				copyBtn.textContent = copyLabel;
			}, 1600);
		});
	});

	var toggle = function (open) {
		panel.hidden = !open;
		button.setAttribute('aria-expanded', String(open));

		if (open) {
			refresh();
		}
	};

	button.addEventListener('click', function () {
		toggle(panel.hidden);
	});

	document.getElementById('wp2bchat-sp-close').addEventListener('click', function () {
		toggle(false);
	});

	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && !panel.hidden) {
			toggle(false);
		}
	});

	apply();
	refresh();
})();
