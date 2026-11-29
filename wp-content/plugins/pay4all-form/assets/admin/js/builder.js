/* Pay4All Form — Admin builder
 * Vanilla JS drag-and-drop form builder (no dependencies, uses HTML5 DnD).
 * Renders an editable list of fields; persists JSON into hidden #p4all_form_fields_json.
 */
(function () {
	'use strict';

	if (typeof window.P4ALL_BUILDER === 'undefined') { return; }

	var TYPES = window.P4ALL_BUILDER.fieldTypes || {};
	var I18N  = window.P4ALL_BUILDER.i18n || {};
	var LANGS = Array.isArray(window.P4ALL_BUILDER.languages) ? window.P4ALL_BUILDER.languages : [];
	var PRIMARY = window.P4ALL_BUILDER.primaryLanguage || (LANGS[0] && LANGS[0].code) || 'fr';
	var TRANSLATABLE = Array.isArray(window.P4ALL_BUILDER.translatableKeys)
		? window.P4ALL_BUILDER.translatableKeys
		: ['label', 'placeholder', 'help', 'options', 'html'];
	// Field keys the merchant is not allowed to remove. The delete button
	// is rendered greyed-out for these in render().
	var PROTECTED_KEYS = Array.isArray(window.P4ALL_BUILDER.protectedKeys)
		? window.P4ALL_BUILDER.protectedKeys
		: [];
	// Pinned optional-default fields (address / zip / city / country /
	// phone / company / comment) : re-addable via the picker with the
	// correct pay4all-shop-compatible key + type + per-language labels.
	var PRESET_OPTIONS = Array.isArray(window.P4ALL_BUILDER.presetOptions)
		? window.P4ALL_BUILDER.presetOptions
		: [];

	// Active language for the whole builder UI. Persisted in sessionStorage so
	// switching tabs / saving the post doesn't reset to the primary every time.
	var activeLang = (function () {
		var stored = '';
		try { stored = sessionStorage.getItem('p4all_builder_lang') || ''; } catch (_) {}
		var known = LANGS.map(function (l) { return l.code; });
		return known.indexOf(stored) !== -1 ? stored : PRIMARY;
	})();
	function setActiveLang(code) {
		activeLang = code;
		try { sessionStorage.setItem('p4all_builder_lang', code); } catch (_) {}
	}

	function langLabel(code) {
		for (var i = 0; i < LANGS.length; i++) {
			if (LANGS[i].code === code) { return LANGS[i].label; }
		}
		return code.toUpperCase();
	}

	/* -------------------------------------------------------------------- */
	/* Read/write helpers — all reads go through these so we don't sprinkle */
	/* "is it the primary language?" branches across the codebase.          */
	/* -------------------------------------------------------------------- */

	/** Reads a translatable value for the active language, falling back to the
	 *  primary (top-level) value if no translation is present. */
	function fieldValue(field, key) {
		if (activeLang === PRIMARY) { return field[key]; }
		var bag = field.i18n && field.i18n[activeLang];
		if (bag && bag[key] !== undefined && bag[key] !== '' && !(Array.isArray(bag[key]) && bag[key].length === 0)) {
			return bag[key];
		}
		return field[key];
	}

	/** Same but always returns the primary value — used to show "what the
	 *  default looks like" hints next to a secondary-lang editor. */
	function primaryValue(field, key) {
		return field[key];
	}

	/** Writes a translatable value. Primary lang goes to the top level; others
	 *  go into field.i18n[lang]. Empty values cleanly delete the translation
	 *  so we don't persist empty bags. */
	function setFieldValue(field, key, value) {
		if (activeLang === PRIMARY) {
			field[key] = value;
			return;
		}
		// PHP json_encode turns an empty associative array into `[]` (a JSON
		// array), so an existing form with no translations gives us
		// `field.i18n = []`. Assigning `field.i18n['de'] = {...}` to an Array
		// creates a non-numeric property that JSON.stringify discards, which
		// silently wipes every translation on save. Coerce to a plain object
		// first so the lang keys survive the round-trip.
		if (!field.i18n || Array.isArray(field.i18n)) { field.i18n = {}; }
		if (!field.i18n[activeLang]) { field.i18n[activeLang] = {}; }
		var isEmpty = (typeof value === 'string' && value.trim() === '')
			|| (Array.isArray(value) && value.length === 0);
		if (isEmpty) {
			delete field.i18n[activeLang][key];
			if (Object.keys(field.i18n[activeLang]).length === 0) {
				delete field.i18n[activeLang];
			}
			if (Object.keys(field.i18n).length === 0) {
				delete field.i18n;
			}
		} else {
			field.i18n[activeLang][key] = value;
		}
	}

	/** True if the current activeLang has a non-empty translation for any
	 *  translatable key on this field. Used for the "(non traduit)" badge. */
	function hasAnyTranslation(field) {
		if (activeLang === PRIMARY) { return true; }
		var bag = field.i18n && field.i18n[activeLang];
		if (!bag) { return false; }
		for (var i = 0; i < TRANSLATABLE.length; i++) {
			var v = bag[TRANSLATABLE[i]];
			if (v !== undefined && v !== '' && !(Array.isArray(v) && v.length === 0)) {
				return true;
			}
		}
		return false;
	}

	var root  = document.getElementById('p4all-builder');
	var hidden = document.getElementById('p4all_form_fields_json');
	if (!root || !hidden) { return; }

	var fields = [];
	try {
		fields = JSON.parse(root.getAttribute('data-fields') || '[]');
		if (!Array.isArray(fields)) { fields = []; }
	} catch (e) { fields = []; }

	function uid() {
		return 'f_' + Math.random().toString(36).slice(2, 10);
	}

	function syncHidden() {
		hidden.value = JSON.stringify(fields);
	}

	// Belt-and-braces: re-sync immediately before the post form submits.
	// Without this, an unsaved translation that was only kept in memory
	// (e.g. modal save bypassed render() somehow) would never make it
	// into the POST body when the merchant clicks "Update".
	(function bindFormSubmit() {
		var f = hidden.form;
		if (f && !f.__p4allBuilderBound) {
			f.__p4allBuilderBound = true;
			f.addEventListener('submit', syncHidden, true);
		}
	})();

	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		if (attrs) {
			for (var k in attrs) {
				if (k === 'class') node.className = attrs[k];
				else if (k === 'html') node.innerHTML = attrs[k];
				else if (k === 'text') node.textContent = attrs[k];
				else node.setAttribute(k, attrs[k]);
			}
		}
		if (children) {
			children.forEach(function (c) { if (c) node.appendChild(c); });
		}
		return node;
	}

	function fieldRow(field, index) {
		var typeMeta = TYPES[field.type] || {};
		var li = el('li', {
			'class': 'p4all-field-row' + (field.enabled ? '' : ' is-disabled'),
			'draggable': 'true',
			'data-index': String(index),
		});

		li.appendChild(el('span', { 'class': 'p4all-handle', 'title': I18N.drag_help || '', 'text': '☰' }));

		var displayLabel = fieldValue(field, 'label') || field.key || '—';
		var info = el('div', { 'class': 'p4all-field-info' }, [
			el('strong', { 'text': displayLabel }),
			el('span', { 'class': 'p4all-field-type', 'text': (typeMeta.label || field.type) + ' · ' + field.key }),
		]);
		li.appendChild(info);

		var badges = el('div', { 'class': 'p4all-field-badges' });
		if (field.required) badges.appendChild(el('span', { 'class': 'p4all-badge p4all-badge-req', 'text': I18N.required }));
		if (!field.enabled) badges.appendChild(el('span', { 'class': 'p4all-badge p4all-badge-off', 'text': '×' }));
		// In a secondary language, flag fields that have no translation at all
		// so the merchant can quickly spot what's still to do.
		if (activeLang !== PRIMARY && !hasAnyTranslation(field)) {
			badges.appendChild(el('span', {
				'class': 'p4all-badge p4all-badge-untrans',
				'text': I18N.untranslated || 'not translated',
				'title': I18N.primary_hint || ''
			}));
		}
		li.appendChild(badges);

		// Desktop width tag — shown right next to the Modifier button so the
		// merchant sees at a glance which fields are half-width (50 %), third
		// (33 %) etc. Falls back to 100 for legacy forms that predate the
		// picker. Rendered as a neutral pill so it doesn't compete with the
		// required / disabled / untranslated status badges above.
		var widthVal = parseInt(field.width, 10);
		if ([25, 33, 50, 66, 75, 100].indexOf(widthVal) < 0) { widthVal = 100; }
		var widthBadge = el('span', {
			'class': 'p4all-badge p4all-badge-width',
			'text': widthVal + ' %',
			'title': I18N.width || 'Width'
		});
		li.appendChild(widthBadge);

		var actions = el('div', { 'class': 'p4all-field-actions' });
		var btnEdit = el('button', { 'type': 'button', 'class': 'button button-small', 'text': I18N.edit || 'Edit' });
		btnEdit.addEventListener('click', function () { openEditor(index); });
		actions.appendChild(btnEdit);

		// Delete button. Protected default fields (firstname, lastname,
		// email, address, zip, city) render the button as disabled instead
		// of hiding it, so the admin sees the affordance is intentional
		// and doesn't wonder if the button is broken.
		var isProtected = PROTECTED_KEYS.indexOf(field.key) !== -1;
		var btnDel = el('button', { 'type': 'button', 'class': 'button button-small button-link-delete', 'text': '×' });
		if (isProtected) {
			btnDel.disabled = true;
			btnDel.setAttribute('aria-disabled', 'true');
			btnDel.setAttribute('title', I18N.protected_field || 'Default field, cannot be deleted');
		} else {
			btnDel.addEventListener('click', function () {
				if (window.confirm(I18N.confirm_del || 'Delete?')) {
					fields.splice(index, 1);
					render();
				}
			});
		}
		actions.appendChild(btnDel);

		li.appendChild(actions);

		// Drag handlers
		li.addEventListener('dragstart', function (e) {
			li.classList.add('is-dragging');
			e.dataTransfer.effectAllowed = 'move';
			e.dataTransfer.setData('text/plain', String(index));
		});
		li.addEventListener('dragend', function () { li.classList.remove('is-dragging'); });
		li.addEventListener('dragover', function (e) {
			e.preventDefault();
			e.dataTransfer.dropEffect = 'move';
			li.classList.add('is-drop-target');
		});
		li.addEventListener('dragleave', function () { li.classList.remove('is-drop-target'); });
		li.addEventListener('drop', function (e) {
			e.preventDefault();
			li.classList.remove('is-drop-target');
			var from = parseInt(e.dataTransfer.getData('text/plain'), 10);
			var to   = parseInt(li.getAttribute('data-index'), 10);
			if (isNaN(from) || isNaN(to) || from === to) { return; }
			var moved = fields.splice(from, 1)[0];
			fields.splice(to, 0, moved);
			render();
		});

		return li;
	}

	function render() {
		root.innerHTML = '';

		// Language switcher — only render when more than one language is active.
		// Single-language installs see the builder exactly as before.
		if (LANGS.length > 1) {
			var bar = el('div', { 'class': 'p4all-lang-bar' });
			bar.appendChild(el('span', { 'class': 'p4all-lang-bar-label', 'text': I18N.translate_in || 'Translate in:' }));
			LANGS.forEach(function (L) {
				var btn = el('button', {
					'type': 'button',
					'class': 'button p4all-lang-btn' + (L.code === activeLang ? ' is-active' : '') + (L.isPrimary ? ' is-primary' : '')
				});
				btn.appendChild(document.createTextNode(L.label + ' '));
				btn.appendChild(el('small', { 'text': '(' + L.code + ')' }));
				btn.addEventListener('click', function () {
					if (L.code !== activeLang) {
						setActiveLang(L.code);
						render();
					}
				});
				bar.appendChild(btn);
			});
			root.appendChild(bar);
		}

		var list = el('ul', { 'class': 'p4all-fields-list' });
		if (fields.length === 0) {
			list.appendChild(el('li', { 'class': 'p4all-empty', 'text': I18N.no_fields || '' }));
		} else {
			fields.forEach(function (f, i) { list.appendChild(fieldRow(f, i)); });
		}
		root.appendChild(list);

		var toolbar = el('div', { 'class': 'p4all-toolbar' });
		var sel = el('select', { 'id': 'p4all-add-type' });
		sel.appendChild(el('option', { 'value': '', 'text': '— ' + (I18N.type || 'Type') + ' —' }));

		// Optgroup #1 : pay4all-shop-compatible presets. Each option carries
		// « preset:<key> » so the click handler knows to seed the row from
		// the pinned payload rather than mint a random cf_XXXX key.
		var presentKeys = {};
		fields.forEach(function (f) { if (f && f.key) { presentKeys[f.key] = true; } });
		var availablePresets = PRESET_OPTIONS.filter(function (p) { return !presentKeys[p.key]; });
		if (availablePresets.length > 0) {
			var presetGroup = el('optgroup');
			presetGroup.setAttribute('label', I18N.preset_group || 'Contact-details field types');
			availablePresets.forEach(function (p) {
				presetGroup.appendChild(el('option', {
					'value': 'preset:' + p.key,
					'text': p.label + ' (Pay4All Shop)'
				}));
			});
			sel.appendChild(presetGroup);
		}

		// Optgroup #2 : all standard field types (short text, textarea,
		// email, ...) — the pre-existing picker content.
		var stdGroup = el('optgroup');
		stdGroup.setAttribute('label', I18N.standard_group || 'Standard field types');
		Object.keys(TYPES).forEach(function (t) {
			stdGroup.appendChild(el('option', { 'value': t, 'text': (TYPES[t].label || t) }));
		});
		sel.appendChild(stdGroup);

		toolbar.appendChild(sel);

		var addBtn = el('button', { 'type': 'button', 'class': 'button button-primary', 'text': '+ ' + (I18N.add_field || 'Add field') });
		addBtn.addEventListener('click', function () {
			var v = sel.value;
			if (!v) { return; }

			// Preset : deep-copy the server-provided row payload so the
			// stored `PRESET_OPTIONS` reference stays pristine for the
			// next re-add cycle.
			if (v.indexOf('preset:') === 0) {
				var pkey = v.substring(7);
				var preset = null;
				for (var i = 0; i < PRESET_OPTIONS.length; i++) {
					if (PRESET_OPTIONS[i].key === pkey) { preset = PRESET_OPTIONS[i]; break; }
				}
				if (!preset || !preset.row) { return; }
				var clone = JSON.parse(JSON.stringify(preset.row));
				fields.push(clone);
				render();
				sel.value = '';
				return;
			}

			var t = v;
			var f = {
				key: t + '_' + uid().slice(2, 8),
				type: t,
				label: TYPES[t] ? TYPES[t].label : t,
				placeholder: '',
				help: '',
				required: 0,
				enabled: 1,
				options: [],
				html: ''
			};
			fields.push(f);
			openEditor(fields.length - 1);
		});
		toolbar.appendChild(addBtn);

		root.appendChild(toolbar);
		syncHidden();
	}

	function openEditor(index) {
		var field = fields[index];
		if (!field) { return; }
		var typeMeta = TYPES[field.type] || { supports: {} };
		var supports = typeMeta.supports || {};
		var isSecondary = activeLang !== PRIMARY;

		var backdrop = el('div', { 'class': 'p4all-modal-backdrop' });
		var modal    = el('div', { 'class': 'p4all-modal' });

		var heading = (typeMeta.label || field.type);
		if (isSecondary) { heading += ' — ' + langLabel(activeLang); }
		modal.appendChild(el('h2', { 'text': heading }));

		function row(label, control) {
			var w = el('div', { 'class': 'p4all-row' });
			w.appendChild(el('label', { 'text': label }));
			w.appendChild(control);
			return w;
		}

		/** Build a translation row: the input is for the active language, and
		 *  in a secondary language we render the primary value above as a hint
		 *  so the merchant has a reference of what to translate. */
		function trRow(label, control, primaryRef) {
			var w = el('div', { 'class': 'p4all-row' });
			w.appendChild(el('label', { 'text': label }));
			if (isSecondary && primaryRef !== undefined && primaryRef !== '' && (!Array.isArray(primaryRef) || primaryRef.length > 0)) {
				var refText = Array.isArray(primaryRef) ? primaryRef.join(' / ') : String(primaryRef);
				var hint = el('div', { 'class': 'p4all-tr-hint', 'text': (I18N.primary_hint || '') + ' ' + refText });
				w.appendChild(hint);
			}
			w.appendChild(control);
			return w;
		}

		// Key — language-agnostic. Disabled in secondary mode (only editable
		// in the primary language so it stays the single source of truth).
		var keyInput = el('input', { 'type': 'text', 'value': field.key || '' });
		if (isSecondary) { keyInput.disabled = true; }
		modal.appendChild(row(I18N.key || 'Key', keyInput));

		var labelInput = el('input', { 'type': 'text', 'value': (function () {
			if (!isSecondary) { return field.label || ''; }
			var bag = field.i18n && field.i18n[activeLang];
			return (bag && bag.label !== undefined) ? bag.label : '';
		})() });
		if (isSecondary) { labelInput.placeholder = primaryValue(field, 'label') || ''; }
		if (supports.label !== false) {
			modal.appendChild(trRow(I18N.label || 'Label', labelInput, primaryValue(field, 'label')));
		}

		var phInput = el('input', { 'type': 'text', 'value': (function () {
			if (!isSecondary) { return field.placeholder || ''; }
			var bag = field.i18n && field.i18n[activeLang];
			return (bag && bag.placeholder !== undefined) ? bag.placeholder : '';
		})() });
		if (isSecondary) { phInput.placeholder = primaryValue(field, 'placeholder') || ''; }
		if (supports.placeholder) {
			modal.appendChild(trRow(I18N.placeholder || 'Placeholder', phInput, primaryValue(field, 'placeholder')));
		}

		var helpInput = el('input', { 'type': 'text', 'value': (function () {
			if (!isSecondary) { return field.help || ''; }
			var bag = field.i18n && field.i18n[activeLang];
			return (bag && bag.help !== undefined) ? bag.help : '';
		})() });
		if (isSecondary) { helpInput.placeholder = primaryValue(field, 'help') || ''; }
		if (supports.help) {
			modal.appendChild(trRow(I18N.help || 'Help', helpInput, primaryValue(field, 'help')));
		}

		var optsArea = el('textarea', { 'rows': '5' });
		optsArea.value = (function () {
			var src;
			if (!isSecondary) { src = field.options; }
			else {
				var bag = field.i18n && field.i18n[activeLang];
				src = (bag && Array.isArray(bag.options)) ? bag.options : [];
			}
			return Array.isArray(src) ? src.join('\n') : '';
		})();
		if (isSecondary && Array.isArray(primaryValue(field, 'options'))) {
			optsArea.placeholder = primaryValue(field, 'options').join('\n');
		}
		if (supports.options) {
			modal.appendChild(trRow(I18N.options || 'Options', optsArea, primaryValue(field, 'options')));
		}

		var htmlArea = el('textarea', { 'rows': '5' });
		htmlArea.value = (function () {
			if (!isSecondary) { return field.html || ''; }
			var bag = field.i18n && field.i18n[activeLang];
			return (bag && bag.html !== undefined) ? bag.html : '';
		})();
		if (isSecondary) { htmlArea.placeholder = primaryValue(field, 'html') || ''; }
		if (supports.html) {
			modal.appendChild(trRow(I18N.html || 'HTML', htmlArea, primaryValue(field, 'html')));
		}

		// Required + enabled are language-agnostic flags. We render them only
		// in primary mode so the merchant can't be misled into thinking they
		// can vary by language.
		var reqWrap = el('label', { 'class': 'p4all-check' });
		var reqInput = el('input', { 'type': 'checkbox' });
		if (field.required) reqInput.checked = true;
		reqWrap.appendChild(reqInput);
		reqWrap.appendChild(el('span', { 'text': ' ' + (I18N.required || 'Required') }));
		if (supports.required && !isSecondary) modal.appendChild(reqWrap);

		// Desktop width. Language-agnostic — smartphone layout always collapses
		// to 100 % via the CSS media query on the public form. The current value
		// falls back to 100 for older forms that never persisted a width.
		var widthSelect = el('select', {});
		var widthChoices = [
			{ v: 25,  t: '25 %' },
			{ v: 33,  t: '33 %' },
			{ v: 50,  t: '50 %' },
			{ v: 66,  t: '66 %' },
			{ v: 75,  t: '75 %' },
			{ v: 100, t: '100 %' }
		];
		var currentWidth = parseInt(field.width, 10);
		if ([25, 33, 50, 66, 75, 100].indexOf(currentWidth) < 0) { currentWidth = 100; }
		widthChoices.forEach(function (o) {
			var opt = el('option', { 'value': String(o.v), 'text': o.t });
			if (o.v === currentWidth) { opt.selected = true; }
			widthSelect.appendChild(opt);
		});
		if (!isSecondary) {
			modal.appendChild(row(I18N.width || 'Largeur (desktop)', widthSelect));
		}

		var enWrap = el('label', { 'class': 'p4all-check' });
		var enInput = el('input', { 'type': 'checkbox' });
		if (field.enabled) enInput.checked = true;
		enWrap.appendChild(enInput);
		enWrap.appendChild(el('span', { 'text': ' ' + (I18N.enabled || 'Enabled') }));
		if (!isSecondary) { modal.appendChild(enWrap); }

		var actions = el('div', { 'class': 'p4all-modal-actions' });
		var cancel = el('button', { 'type': 'button', 'class': 'button', 'text': I18N.cancel || 'Cancel' });
		cancel.addEventListener('click', close);
		var save = el('button', { 'type': 'button', 'class': 'button button-primary', 'text': I18N.save || 'Save' });
		save.addEventListener('click', function () {
			if (!isSecondary) {
				field.key   = (keyInput.value || '').toLowerCase().replace(/[^a-z0-9_]+/g, '_').slice(0, 60) || ('field_' + uid().slice(2, 8));
				field.label = labelInput.value || '';
				if (supports.placeholder) field.placeholder = phInput.value || '';
				if (supports.help) field.help = helpInput.value || '';
				if (supports.options) {
					field.options = optsArea.value.split('\n').map(function (s) { return s.trim(); }).filter(Boolean);
				}
				if (supports.html) field.html = htmlArea.value || '';
				field.required = supports.required && reqInput.checked ? 1 : 0;
				field.enabled  = enInput.checked ? 1 : 0;
				var w = parseInt(widthSelect.value, 10);
				field.width = [25, 33, 50, 66, 75, 100].indexOf(w) >= 0 ? w : 100;
			} else {
				if (supports.label !== false) { setFieldValue(field, 'label', labelInput.value || ''); }
				if (supports.placeholder)     { setFieldValue(field, 'placeholder', phInput.value || ''); }
				if (supports.help)            { setFieldValue(field, 'help', helpInput.value || ''); }
				if (supports.options) {
					setFieldValue(field, 'options', optsArea.value.split('\n').map(function (s) { return s.trim(); }).filter(Boolean));
				}
				if (supports.html)            { setFieldValue(field, 'html', htmlArea.value || ''); }
			}
			close();
			render();
			// Defensive: ensure the hidden input is in sync even if render()
			// ever throws before reaching its own syncHidden() call.
			syncHidden();
		});
		actions.appendChild(cancel);
		actions.appendChild(save);
		modal.appendChild(actions);

		backdrop.appendChild(modal);
		document.body.appendChild(backdrop);

		function close() {
			if (backdrop.parentNode) backdrop.parentNode.removeChild(backdrop);
			document.removeEventListener('keydown', escClose);
		}
		// Backdrop click does NOT close the modal — merchants kept losing edits.
		// Only the Cancel button, the Save button, or the Escape key close it.
		function escClose(ev) {
			if (ev.key === 'Escape') { close(); }
		}
		document.addEventListener('keydown', escClose);
	}

	render();

	/* Sortable lists for products / deliveries (same DnD pattern) */
	function bindPickList(listId, pickerId) {
		var list   = document.getElementById(listId);
		var picker = document.getElementById(pickerId);
		if (!list || !picker) { return; }

		function bindLi(li) {
			li.setAttribute('draggable', 'true');
			li.addEventListener('dragstart', function (e) {
				li.classList.add('is-dragging');
				e.dataTransfer.effectAllowed = 'move';
				e.dataTransfer.setData('text/plain', li.getAttribute('data-id') || '');
			});
			li.addEventListener('dragend', function () { li.classList.remove('is-dragging'); });
			li.addEventListener('dragover', function (e) { e.preventDefault(); li.classList.add('is-drop-target'); });
			li.addEventListener('dragleave', function () { li.classList.remove('is-drop-target'); });
			li.addEventListener('drop', function (e) {
				e.preventDefault(); li.classList.remove('is-drop-target');
				var fromId = e.dataTransfer.getData('text/plain');
				if (!fromId) { return; }
				var fromLi = list.querySelector('[data-id="' + fromId + '"]');
				if (!fromLi || fromLi === li) { return; }
				list.insertBefore(fromLi, li);
			});
			var rm = li.querySelector('.p4all-remove');
			if (rm) {
				rm.addEventListener('click', function () {
					var id = li.getAttribute('data-id');
					if (!id) { return; }
					var opt = picker.querySelector('option[value="' + id + '"]');
					if (opt) opt.disabled = false;
					li.parentNode.removeChild(li);
				});
			}
		}

		Array.prototype.forEach.call(list.querySelectorAll('li'), bindLi);

		picker.addEventListener('change', function () {
			var id    = picker.value;
			var opt   = picker.querySelector('option[value="' + id + '"]');
			if (!id || !opt) { return; }
			var title = opt.getAttribute('data-title') || opt.textContent;
			var inputName = (listId.indexOf('product') !== -1) ? 'p4all_form_products[]' : 'p4all_form_deliveries[]';
			var li = document.createElement('li');
			li.setAttribute('data-id', id);
			li.innerHTML = '<span class="p4all-handle">☰</span>'
				+ '<input type="hidden" name="' + inputName + '" value="' + id + '">'
				+ document.createTextNode(title).textContent
				+ ' <button type="button" class="button button-small p4all-remove">×</button>';
			list.appendChild(li);
			bindLi(li);
			opt.disabled = true;
			picker.value = '';
		});
	}

	bindPickList('p4all-form-deliveries', 'p4all-delivery-picker');

	/* Product layout: mixed list of products + section headings (multi-language
	 * H3 titles slotted between groups of products). Same DnD model as
	 * bindPickList, but the picker adds product rows under the new layout
	 * input name, and a separate "+ Add heading" button creates heading rows
	 * with one text input per activated language. */
	(function bindProductLayout() {
		var list   = document.getElementById('p4all-form-products');
		var picker = document.getElementById('p4all-product-picker');
		var addBtn = document.getElementById('p4all-add-heading');
		if (!list) { return; }

		function bindLi(li) {
			li.setAttribute('draggable', 'true');
			li.addEventListener('dragstart', function (e) {
				// Stop the drag if it started from inside a text input — otherwise
				// the merchant can't select text in a heading input without
				// triggering a row drag.
				if (e.target && e.target.tagName === 'INPUT' && e.target.type === 'text') {
					e.preventDefault();
					return;
				}
				li.classList.add('is-dragging');
				e.dataTransfer.effectAllowed = 'move';
				e.dataTransfer.setData('text/plain', li.getAttribute('data-id') || '');
			});
			li.addEventListener('dragend', function () { li.classList.remove('is-dragging'); });
			li.addEventListener('dragover', function (e) { e.preventDefault(); li.classList.add('is-drop-target'); });
			li.addEventListener('dragleave', function () { li.classList.remove('is-drop-target'); });
			li.addEventListener('drop', function (e) {
				e.preventDefault(); li.classList.remove('is-drop-target');
				var fromId = e.dataTransfer.getData('text/plain');
				if (!fromId) { return; }
				var fromLi = list.querySelector('[data-id="' + fromId + '"]');
				if (!fromLi || fromLi === li) { return; }
				list.insertBefore(fromLi, li);
			});
			var rm = li.querySelector('.p4all-remove');
			if (rm) {
				rm.addEventListener('click', function () {
					if (li.getAttribute('data-kind') === 'product' && picker) {
						var opt = picker.querySelector('option[value="' + li.getAttribute('data-id') + '"]');
						if (opt) { opt.disabled = false; }
					}
					li.parentNode.removeChild(li);
					syncStripeLock();
				});
			}
		}

		Array.prototype.forEach.call(list.querySelectorAll('li'), bindLi);

		if (picker) {
			picker.addEventListener('change', function () {
				var id  = picker.value;
				var opt = picker.querySelector('option[value="' + id + '"]');
				if (!id || !opt) { return; }
				var title = opt.getAttribute('data-title') || opt.textContent;
				// Propagate the product type onto the new row so the Stripe-lock
				// detector picks it up without a page reload.
				var ptype = opt.getAttribute('data-type') || '';
				var li = document.createElement('li');
				li.setAttribute('data-kind', 'product');
				li.setAttribute('data-id', id);
				if (ptype) { li.setAttribute('data-type', ptype); }
				li.innerHTML = '<span class="p4all-handle">☰</span>'
					+ '<input type="hidden" name="p4all_form_layout[][product_id]" value="' + id + '">'
					+ '<span class="p4all-product-label"></span>'
					+ ' <button type="button" class="button button-small p4all-remove">×</button>';
				li.querySelector('.p4all-product-label').textContent = title;
				list.appendChild(li);
				bindLi(li);
				opt.disabled = true;
				picker.value = '';
				syncStripeLock();
			});
		}

		/**
		 * Locks the Stripe checkbox in the Payment methods metabox when the
		 * current form layout contains at least one Subscription product :
		 *   - force-checked (subscriptions require Stripe for recurring pull)
		 *   - disabled (merchant can't uncheck it while an abo is in the form)
		 *   - visual "locked" styling + a small hint next to the label
		 * When no subscription is present anymore, we restore the checkbox to
		 * a normal editable state (leave its checked value as the merchant
		 * last set it).
		 */
		function syncStripeLock() {
			var payList = document.getElementById('p4all-form-payments-list');
			if (!payList) { return; }
			var hasSubscription = false;
			Array.prototype.forEach.call(
				list.querySelectorAll('li[data-kind="product"]'),
				function (row) {
					if (row.getAttribute('data-type') === 'subscription') { hasSubscription = true; }
				}
			);

			var stripeCb = payList.querySelector('input[type="checkbox"][value="stripe"]');
			if (!stripeCb) { return; }
			var stripeRow = stripeCb.closest('li');
			var hintClass = 'p4all-stripe-lock-hint';

			if (hasSubscription) {
				stripeCb.checked  = true;
				stripeCb.disabled = true;
				stripeCb.setAttribute('data-p4all-stripe-locked', '1');
				if (stripeRow) {
					stripeRow.style.background = '#f0f6fc';
					stripeRow.style.borderLeft = '3px solid #2271b1';
					if (!stripeRow.querySelector('.' + hintClass)) {
						var hint = document.createElement('small');
						hint.className = hintClass;
						hint.style.cssText = 'display:block;margin:4px 0 0 24px;color:#2271b1;font-weight:600;';
						hint.textContent = payList.getAttribute('data-lock-hint')
							|| 'Stripe is required (subscription in the form).';
						var label = stripeRow.querySelector('label');
						if (label) { label.appendChild(hint); }
					}
				}
				// Because a disabled checkbox does NOT submit its value, mirror
				// the pick with a hidden input carrying the same name so the
				// save handler still receives `stripe` in the array.
				if (!payList.querySelector('input[type="hidden"][data-p4all-stripe-mirror]')) {
					var mirror = document.createElement('input');
					mirror.type  = 'hidden';
					mirror.name  = 'p4all_form_payments[]';
					mirror.value = 'stripe';
					mirror.setAttribute('data-p4all-stripe-mirror', '1');
					payList.appendChild(mirror);
				}
			} else {
				stripeCb.disabled = false;
				stripeCb.removeAttribute('data-p4all-stripe-locked');
				if (stripeRow) {
					stripeRow.style.background = '';
					stripeRow.style.borderLeft = '';
					var h = stripeRow.querySelector('.' + hintClass);
					if (h) { h.parentNode.removeChild(h); }
				}
				var mirror2 = payList.querySelector('input[type="hidden"][data-p4all-stripe-mirror]');
				if (mirror2) { mirror2.parentNode.removeChild(mirror2); }
			}
		}

		// Initial pass on page load + expose for the heading add path (which
		// doesn't change the subscription state) to stay consistent.
		syncStripeLock();

		if (addBtn) {
			addBtn.addEventListener('click', function () {
				var langs = [];
				try { langs = JSON.parse(addBtn.getAttribute('data-langs') || '[]'); } catch (_) {}
				if (!langs.length) { langs = ['fr']; }
				var placeholder = addBtn.getAttribute('data-placeholder') || '';
				var hid = 'h_' + Math.random().toString(36).slice(2, 10);

				var li = document.createElement('li');
				li.className = 'p4all-layout-heading';
				li.setAttribute('data-kind', 'heading');
				li.setAttribute('data-id', hid);

				var html = '<span class="p4all-handle">☰</span>'
					+ '<input type="hidden" name="p4all_form_layout[][heading_id]" value="' + hid + '">'
					+ '<span class="p4all-heading-inputs"></span>'
					+ ' <button type="button" class="button button-small p4all-remove">×</button>';
				li.innerHTML = html;
				var box = li.querySelector('.p4all-heading-inputs');
				langs.forEach(function (code) {
					var label = document.createElement('label');
					label.className = 'p4all-heading-lang';
					var tag = document.createElement('span');
					tag.className = 'p4all-lang-tag';
					tag.textContent = code.toUpperCase();
					var input = document.createElement('input');
					input.type = 'text';
					input.name = 'p4all_form_headings[' + hid + '][' + code + ']';
					input.placeholder = placeholder;
					label.appendChild(tag);
					label.appendChild(input);
					box.appendChild(label);
				});

				list.appendChild(li);
				bindLi(li);
				var firstInput = li.querySelector('input[type="text"]');
				if (firstInput) { firstInput.focus(); }
			});
		}
	})();

	/* DnD reordering for the payments / deliveries checkbox lists. The hidden
	 * inputs (checkboxes share name="..[]") submit in DOM order, so simply
	 * reordering the LI items is enough — no extra JSON state. */
	function bindDragList(listId) {
		var list = document.getElementById(listId);
		if (!list) { return; }
		var current = null;

		function rowFromTarget(t) {
			while (t && t !== list && t.classList && !t.classList.contains('p4all-drag-row')) { t = t.parentNode; }
			return (t && t.classList && t.classList.contains('p4all-drag-row')) ? t : null;
		}

		Array.prototype.forEach.call(list.querySelectorAll('.p4all-drag-row'), function (row) {
			row.addEventListener('dragstart', function (e) {
				current = row;
				row.classList.add('is-dragging');
				if (e.dataTransfer) {
					e.dataTransfer.effectAllowed = 'move';
					// A non-empty payload is required by Firefox to actually
					// initiate the drag. Safari also rejects empty values in
					// some versions.
					try { e.dataTransfer.setData('text/plain', 'p4all-row'); } catch (_) {}
				}
			});
			row.addEventListener('dragend', function () {
				row.classList.remove('is-dragging');
				Array.prototype.forEach.call(list.querySelectorAll('.p4all-drag-row'), function (r) {
					r.classList.remove('is-drop-above', 'is-drop-below');
				});
				current = null;
			});
		});

		list.addEventListener('dragover', function (e) {
			e.preventDefault();
			var target = rowFromTarget(e.target);
			if (!target || target === current) { return; }
			Array.prototype.forEach.call(list.querySelectorAll('.p4all-drag-row'), function (r) {
				r.classList.remove('is-drop-above', 'is-drop-below');
			});
			var rect = target.getBoundingClientRect();
			var above = (e.clientY - rect.top) < (rect.height / 2);
			target.classList.add(above ? 'is-drop-above' : 'is-drop-below');
		});

		list.addEventListener('drop', function (e) {
			e.preventDefault();
			var target = rowFromTarget(e.target);
			if (!target || target === current || !current) { return; }
			var rect = target.getBoundingClientRect();
			var above = (e.clientY - rect.top) < (rect.height / 2);
			target.parentNode.insertBefore(current, above ? target : target.nextSibling);
		});
	}

	bindDragList('p4all-form-payments-list');
	bindDragList('p4all-form-deliveries-list');
})();

/* Photo-size picklist toggle — kept OUTSIDE the main IIFE so it runs even on
 * admin screens where P4ALL_BUILDER isn't defined (e.g. an early metabox
 * render). Silent no-op when the picklist markup isn't present.
 *
 * Three behaviours :
 *   1. Show/hide the « custom px » input based on the size picker value.
 *   2. Update the « largeur / hauteur en pixels » unit label to the right of
 *      the picklist each time the layout picker toggles between Liste and
 *      Grille — so the pixel input's meaning is always displayed correctly.
 *   3. Rewrite the « Par défaut (XXX px) » option label with the correct
 *      fallback (130 for list, 280 for grid) whenever the layout changes. */
(function () {
	if (typeof document === 'undefined') { return; }
	function bind() {
		var pick   = document.getElementById('p4all_form_display_photo_size');
		var custom = document.getElementById('p4all_form_display_photo_size_custom_px');
		var wrap   = document.querySelector('.p4all-photo-size-wrap');
		var unitEl = wrap && wrap.querySelector('.p4all-photo-size-unit');
		var layout = document.getElementById('p4all_form_display_layout');
		if (!pick || !custom || !wrap) { return; }

		var defaultListPx = parseInt(wrap.getAttribute('data-default-list-px'), 10) || 130;
		var defaultGridPx = parseInt(wrap.getAttribute('data-default-grid-px'), 10) || 280;
		var defaultTpl    = wrap.getAttribute('data-default-label-tpl') || 'Par défaut (%d px)';
		var unitList      = wrap.getAttribute('data-unit-list') || 'largeur en pixels';
		var unitGrid      = wrap.getAttribute('data-unit-grid') || 'hauteur en pixels';

		function syncCustomInput() {
			custom.style.display = pick.value === 'custom' ? '' : 'none';
		}

		function effectiveLayout() {
			// Empty '' = « Par défaut » — the actual layout comes from the
			// leading option's label, which is « Par défaut (Liste) » or
			// « Par défaut (Grille) ». Read the label to resolve.
			var val = layout ? layout.value : '';
			if (val === 'grid' || val === 'list') { return val; }
			if (layout && layout.options.length > 0) {
				var lbl = (layout.options[0].textContent || '').toLowerCase();
				if (lbl.indexOf('grill') !== -1 || lbl.indexOf('grid') !== -1
				    || lbl.indexOf('raster') !== -1 || lbl.indexOf('griglia') !== -1) {
					return 'grid';
				}
			}
			return 'list';
		}

		function syncLayoutDependent() {
			var layoutNow = effectiveLayout();
			// 1. Unit label (« largeur en pixels » / « hauteur en pixels »).
			if (unitEl) {
				unitEl.textContent = layoutNow === 'grid' ? unitGrid : unitList;
			}
			// 2. « Par défaut (XXX px) » option label — first option only.
			if (pick.options.length > 0) {
				var px = layoutNow === 'grid' ? defaultGridPx : defaultListPx;
				pick.options[0].textContent = defaultTpl.replace('%d', px);
			}
		}

		pick.addEventListener('change', syncCustomInput);
		if (layout) { layout.addEventListener('change', syncLayoutDependent); }
		syncCustomInput();
		syncLayoutDependent();
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bind);
	} else {
		bind();
	}
})();
