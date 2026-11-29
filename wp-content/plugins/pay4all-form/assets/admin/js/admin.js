/* Pay4All Form — Admin shared JS
 *
 * Tiny utility loaded on every Pay4All Form admin screen. Acts as the
 * base handle for wp_add_inline_script() so that all the small UX
 * scripts (tab switchers, dropdown toggles, copy-to-clipboard, etc.)
 * that used to live inline in PHP can attach themselves here without
 * a separate <script> tag per page.
 */
(function () {
	'use strict';

	// Generic tab switcher used by Product / Delivery i18n meta boxes.
	// Activates the tab + matching pane within a given container.
	// Pattern: container holds .{prefix}-tab[data-target] + .{prefix}-pane[id].
	window.P4allAdmin = window.P4allAdmin || {};

	window.P4allAdmin.bindTabs = function (containerId, tabClass, paneClass) {
		var box = document.getElementById(containerId);
		if (!box) { return; }
		var tabs  = box.querySelectorAll('.' + tabClass);
		var panes = box.querySelectorAll('.' + paneClass);
		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				var target = tab.getAttribute('data-target');
				tabs.forEach(function (t) { t.classList.remove('is-active'); });
				panes.forEach(function (p) { p.classList.remove('is-active'); });
				tab.classList.add('is-active');
				var pane = document.getElementById(target);
				if (pane) {
					pane.classList.add('is-active');
					// Any TinyMCE editor that lived inside a `display:none`
					// pane at page load ends up with a broken layout
					// (0-height iframe, no toolbar). Force a repaint each
					// time a pane becomes visible so the merchant always
					// sees a working editor on every language tab.
					if (window.tinymce) {
						pane.querySelectorAll('textarea.wp-editor-area').forEach(function (ta) {
							var ed = window.tinymce.get(ta.id);
							if (ed) { try { ed.execCommand('mceRepaint'); } catch (_) {} }
						});
					}
				}
			});
		});
	};

	// Mini rich-text editor used by the product short-description fields.
	// Wraps the current selection with <strong>/<em>, or inserts <br>.
	window.P4allAdmin.bindRichText = function (containerId) {
		var box = document.getElementById(containerId);
		if (!box) { return; }
		box.querySelectorAll('.p4all-rt-toolbar').forEach(function (bar) {
			var targetId = bar.getAttribute('data-target');
			var ta = document.getElementById(targetId);
			if (!ta) { return; }
			bar.querySelectorAll('button[data-tag]').forEach(function (btn) {
				btn.addEventListener('click', function (e) {
					e.preventDefault();
					var tag = btn.getAttribute('data-tag');
					var start = ta.selectionStart;
					var end   = ta.selectionEnd;
					var before = ta.value.substring(0, start);
					var sel    = ta.value.substring(start, end);
					var after  = ta.value.substring(end);
					var insert;
					if (tag === 'br') {
						insert = '<br>';
						ta.value = before + insert + after;
						var pos = start + insert.length;
						ta.setSelectionRange(pos, pos);
					} else {
						var open  = '<' + tag + '>';
						var close = '</' + tag + '>';
						insert = open + (sel || '') + close;
						ta.value = before + insert + after;
						var posCursor = sel ? (start + insert.length) : (start + open.length);
						ta.setSelectionRange(posCursor, posCursor);
					}
					ta.focus();
				});
			});
		});
	};

	// Delivery type dropdown handler: shows/hides price / free-from /
	// address rows depending on the selected delivery type, AND rewrites
	// the per-language title / description / address / instructions
	// placeholders + prefilled values so the merchant sees the built-in
	// defaults for whichever type they just picked.
	window.P4allAdmin.bindDeliveryType = function () {
		var sel = document.getElementById('p4all_delivery_type');
		if (!sel) { return; }
		var defaultsAll = window.P4allDeliveryDefaults || {};

		// Snapshot the initial per-field values so we can tell "the merchant
		// typed something" from "this is still a default the server prefilled".
		// A field is treated as "still default" iff its current value matches
		// what defaultsAll[serverType][lang][field] returns. Editing a field
		// pins it - subsequent type changes will only rewrite placeholders,
		// not values.
		function panes() { return document.querySelectorAll('.p4all-delivery-i18n-pane'); }
		var serverType = sel.getAttribute('data-original-value') || sel.value;
		sel.setAttribute('data-original-value', serverType);

		function fieldsIn(pane) {
			return {
				title:        pane.querySelector('input[data-p4all-default-title]'),
				description:  pane.querySelector('textarea[data-p4all-default-description]'),
				address:      pane.querySelector('textarea[data-p4all-default-address]'),
				instructions: pane.querySelector('textarea[data-p4all-default-instructions]'),
			};
		}

		function applyDefaults(newType) {
			panes().forEach(function (pane) {
				var lang = pane.getAttribute('data-lang');
				var newBag = (defaultsAll[newType] && defaultsAll[newType][lang]) || {};
				var oldBag = (defaultsAll[serverType] && defaultsAll[serverType][lang]) || {};
				var f = fieldsIn(pane);
				Object.keys(f).forEach(function (key) {
					var el = f[key];
					if (!el) { return; }
					// Update placeholder to the new type's default (always).
					if (el.placeholder !== undefined) {
						el.placeholder = (newBag[key] != null ? newBag[key] : '');
					}
					// Update value only if the merchant hasn't touched it
					// (current value equals the old type's default OR is
					// empty). Preserves any custom copy already typed.
					var current = (el.value || '').trim();
					var oldDefault = (oldBag[key] != null ? oldBag[key] : '');
					if (current === '' || current === oldDefault) {
						el.value = (newBag[key] != null ? newBag[key] : '');
					}
				});
			});
			serverType = newType;
			sel.setAttribute('data-original-value', newType);
		}

		function show() {
			var v = sel.value;
			var priceRow    = document.querySelector('.p4all-delivery-price-row');
			var freefromRow = document.querySelector('.p4all-delivery-freefrom-row');
			// Since 2.7.3 the pickup-address input lives inside each per-
			// language i18n tab, so there are 4 `.p4all-delivery-address-row`
			// elements (one per language) instead of the single row in the
			// central table. `querySelectorAll` + forEach hides / shows all
			// of them together - otherwise the inactive-language panes leak
			// the address field the next time the merchant clicks a tab.
			var addressRows   = document.querySelectorAll('.p4all-delivery-address-row');
			var rateWrapper   = document.querySelector('.p4all-delivery-rate-table');
			if (priceRow)    { priceRow.style.display    = (v === 'free' || v === 'no_delivery' || v === 'pickup' || v === 'rate_table') ? 'none' : ''; }
			if (freefromRow) { freefromRow.style.display = (v === 'free_from_amount') ? '' : 'none'; }
			addressRows.forEach(function (row) {
				row.style.display = (v === 'pickup') ? '' : 'none';
			});
			if (rateWrapper) { rateWrapper.style.display = (v === 'rate_table') ? '' : 'none'; }
		}
		sel.addEventListener('change', function () {
			applyDefaults(sel.value);
			show();
		});
		show();
	};

	// Rate table (type = 'rate_table') UI: swap per-basis column labels,
	// add / remove tier rows. The <tbody> is a simple row template - each
	// row's inputs are named p4all_delivery_rate_tiers[N][from|to|price],
	// where N is renumbered on every mutation so PHP receives a compact
	// array. Fires only when the metabox is on screen (`bindDeliveryType`
	// is enough of a proxy).
	window.P4allAdmin.bindDeliveryRateTable = function () {
		var basisSelect = document.getElementById('p4all_delivery_rate_basis');
		var body        = document.getElementById('p4all-delivery-tiers-body');
		var addBtn      = document.getElementById('p4all-delivery-tier-add');
		if (!basisSelect || !body || !addBtn) { return; }

		function renumberRows() {
			var rows = body.querySelectorAll('.p4all-delivery-tier-row');
			rows.forEach(function (row, i) {
				row.querySelectorAll('input').forEach(function (input) {
					var name = input.getAttribute('name') || '';
					input.setAttribute('name', name.replace(/rate_tiers\]\[\d+\]/, 'rate_tiers][' + i + ']')
						.replace(/rate_tiers\[\d+\]/, 'rate_tiers[' + i + ']'));
				});
			});
		}

		function swapBasisLabels() {
			var basis = basisSelect.value;
			document.querySelectorAll('[data-p4all-rate-label] > span').forEach(function (span) {
				span.style.display = span.classList.contains('p4all-rate-label-' + basis) ? '' : 'none';
			});
		}

		function addRow() {
			var last = body.querySelector('.p4all-delivery-tier-row:last-child');
			var idx = body.querySelectorAll('.p4all-delivery-tier-row').length;
			var tr = document.createElement('tr');
			tr.className = 'p4all-delivery-tier-row';
			tr.innerHTML =
				'<td><input type="text" inputmode="decimal" name="p4all_delivery_rate_tiers[' + idx + '][from]" value="" style="width:100%;"></td>' +
				'<td><input type="text" inputmode="decimal" name="p4all_delivery_rate_tiers[' + idx + '][to]" value="" style="width:100%;"></td>' +
				'<td><input type="text" inputmode="decimal" name="p4all_delivery_rate_tiers[' + idx + '][price]" value="" style="width:100%;"></td>' +
				'<td style="text-align:center;"><button type="button" class="button-link p4all-delivery-tier-del" style="color:#a00;">×</button></td>';
			body.appendChild(tr);
		}

		addBtn.addEventListener('click', function () { addRow(); });
		body.addEventListener('click', function (ev) {
			var btn = ev.target && ev.target.closest ? ev.target.closest('.p4all-delivery-tier-del') : null;
			if (!btn) { return; }
			ev.preventDefault();
			var row = btn.closest('.p4all-delivery-tier-row');
			if (!row) { return; }
			// Never leave the tbody with zero rows - reset to one blank row
			// so the merchant can start typing again without clicking + Add.
			if (body.querySelectorAll('.p4all-delivery-tier-row').length <= 1) {
				row.querySelectorAll('input').forEach(function (input) { input.value = ''; });
				return;
			}
			row.parentNode.removeChild(row);
			renumberRows();
		});
		basisSelect.addEventListener('change', swapBasisLabels);
		swapBasisLabels();
	};

	// Settings page: at least one language checkbox must remain selected.
	window.P4allAdmin.bindLanguageGuard = function () {
		var form = document.getElementById('p4all-form-settings-form');
		if (!form) { return; }
		form.addEventListener('submit', function (ev) {
			var boxes = form.querySelectorAll('input[name="p4all_form_settings[languages][]"]');
			var any = false;
			boxes.forEach(function (b) { if (b.checked) { any = true; } });
			if (!any && boxes.length > 0) {
				ev.preventDefault();
				window.alert((window.P4allAdminI18n && window.P4allAdminI18n.atLeastOneLang) || 'Veuillez activer au moins une langue.');
			}
		});
	};

	// Pro notice dismiss button (delegated event).
	window.P4allAdmin.bindProDismiss = function () {
		document.addEventListener('click', function (ev) {
			var btn = ev.target && ev.target.closest && ev.target.closest('.p4all-pro-notice-dismiss');
			if (!btn) { return; }
			ev.preventDefault();
			var notice = btn.closest('.p4all-pro-notice');
			if (!notice) { return; }
			notice.style.display = 'none';
			if (window.P4allProDismiss && window.fetch) {
				try {
					var fd = new FormData();
					fd.append('action', 'p4all_dismiss_pro_notice');
					fd.append('nonce', window.P4allProDismiss.nonce);
					fetch(window.P4allProDismiss.url, { method: 'POST', credentials: 'same-origin', body: fd });
				} catch (e) {}
			}
		});
	};

	// Form builder: the "Modes de paiement" metabox visibility is fully
	// derived from the delivery state, not from Screen Options:
	//   - at least one delivery checked → hidden (payment methods are
	//     configured per delivery, this form-level picker is redundant);
	//   - no delivery checked           → force-shown, because the merchant
	//     needs it to configure the form-level picker (the fallback path).
	//
	// Both states are driven by CSS classes (see admin.css) that use
	// `display: … !important` to override whatever WP Screen Options set
	// on the postbox's inline style. Otherwise an admin who unchecked
	// "Modes de paiement" in Options de l'écran once (to hide the redundant
	// notice) would lose access to the picker forever on forms without
	// delivery.
	window.P4allAdmin.bindFormPaymentsToggle = function () {
		var list  = document.getElementById( 'p4all-form-deliveries-list' );
		var box   = document.getElementById( 'p4all_form_payments' );
		if ( ! list || ! box ) { return; }
		function apply() {
			var anyChecked = list.querySelectorAll( 'input[type="checkbox"]:checked' ).length > 0;
			box.classList.toggle( 'p4all-hidden-by-delivery', anyChecked );
			box.classList.toggle( 'p4all-forced-visible',    ! anyChecked );
		}
		list.addEventListener( 'change', apply );
		apply();
	};

	// Product type select. Toggles per-type row visibility :
	//   virtual  → .p4all-row-virtual-file
	//   variable → hides the simple price + stock rows and shows the
	//              variations block (whose price/stock lives inside each
	//              variation, so the flat fields are redundant there).
	window.P4allAdmin.bindProductType = function () {
		var sel = document.getElementById('p4all_product_type');
		if (!sel) { return; }
		function show() {
			var isVirtual      = sel.value === 'virtual';
			var isTicket       = sel.value === 'ticket';
			var isVariable     = sel.value === 'variable';
			var isDonation     = sel.value === 'donation';
			var isTraining     = sel.value === 'training';
			var isSubscription = sel.value === 'subscription';
			var isGiftcard     = sel.value === 'giftcard';
			document.querySelectorAll('.p4all-row-virtual-file').forEach(function (el) {
				el.style.display = isVirtual ? '' : 'none';
			});
			document.querySelectorAll('.p4all-row-price-simple, .p4all-row-stock-simple').forEach(function (el) {
				el.style.display = (isVariable || isDonation || isSubscription || isGiftcard) ? 'none' : '';
			});
			document.querySelectorAll('.p4all-row-variations, .p4all-variable-only').forEach(function (el) {
				el.style.display = isVariable ? '' : 'none';
			});
			document.querySelectorAll('.p4all-row-donation').forEach(function (el) {
				el.style.display = isDonation ? '' : 'none';
			});
			// Weight row: hidden for virtual and ticket (no shipping), variable
			// (weight is set per variation), donation (no shipping), training
			// (booking of dated slots), subscription (intangible recurring
			// plan) and giftcard (intangible voucher). Visible only for simple
			// physical products.
			document.querySelectorAll('.p4all-row-weight').forEach(function (el) {
				el.style.display = (isVirtual || isTicket || isVariable || isDonation || isTraining || isSubscription || isGiftcard) ? 'none' : '';
			});
			// Subscription metabox (Pro) : keep the inner class toggle for
			// backwards compat in case the postbox id can't be resolved (edge
			// cases in tests / custom admin dashboards).
			document.querySelectorAll('.p4all-subscription-only').forEach(function (el) {
				el.style.display = isSubscription ? '' : 'none';
			});
			// Gift-card metabox (Pro) : same pattern as subscription.
			document.querySelectorAll('.p4all-giftcard-only').forEach(function (el) {
				el.style.display = isGiftcard ? '' : 'none';
			});
			// Toggle the WordPress .postbox wrappers by id so the metabox
			// TITLE bar also disappears — the previous inner-div-only toggle
			// left an empty postbox floating on non-matching product types.
			// Pro-only ids may be absent when Pay4All Pro isn't installed ;
			// getElementById() returns null in that case, we just skip.
			var trainingBox = document.getElementById('pay4all-pro-training');
			if (trainingBox) { trainingBox.style.display = isTraining ? '' : 'none'; }

			var subscriptionBox = document.getElementById('pay4all-pro-subscription');
			if (subscriptionBox) { subscriptionBox.style.display = isSubscription ? '' : 'none'; }

			var giftcardBox = document.getElementById('pay4all-pro-giftcard');
			if (giftcardBox) { giftcardBox.style.display = isGiftcard ? '' : 'none'; }

			// Product options (addons) : irrelevant for Subscription (the
			// merchant configures per-interval descriptions instead), Donation
			// (single amount, no add-ons) and Giftcard (voucher amount only).
			var addonsBox = document.getElementById('p4all_product_addons');
			if (addonsBox) { addonsBox.style.display = (isSubscription || isDonation || isGiftcard) ? 'none' : ''; }

			// Stock management metabox : irrelevant for Virtual (downloadable
			// file, no physical stock), Donation (no product being shipped),
			// Subscription (recurring intangible plan) and Giftcard (unlimited
			// virtual voucher).
			var stockBox = document.getElementById('p4all_product_stock');
			if (stockBox) { stockBox.style.display = (isVirtual || isDonation || isSubscription || isGiftcard) ? 'none' : ''; }

			// Quantity metabox : Subscription is always qty=1 (one recurring
			// plan per checkout), Donation same story (single amount). Giftcard
			// KEEPS the qty (a buyer can order 5 cards of 50 CHF at once, each
			// gets its own code) so we don't hide it here.
			var qtyBox = document.getElementById('p4all_product_qty');
			if (qtyBox) { qtyBox.style.display = (isSubscription || isDonation) ? 'none' : ''; }
		}
		sel.addEventListener('change', show);
		show();
	};

	// Donation amounts row: + button to add another amount input, trash to
	// remove one, drag & drop to reorder. Each row carries a radio named
	// `p4all_donation_default_index` with the row index as value ; adding /
	// removing / reordering rows keeps the value attribute of every radio
	// in sync with its DOM position so the picked default stays right.
	// Radios also support un-checking (click the checked one to clear it) so
	// the merchant can revert to « no default preselected ».
	window.P4allAdmin.bindDonationAmounts = function () {
		var list = document.getElementById('p4all-donation-amounts');
		var add  = document.getElementById('p4all-donation-add');
		var tpl  = document.getElementById('p4all-donation-amount-template');
		if (!list || !add || !tpl) { return; }

		function reindex() {
			var rows = list.querySelectorAll('.p4all-donation-amount-row');
			rows.forEach(function (row, i) {
				var radio = row.querySelector('.p4all-donation-default');
				if (radio) { radio.value = String(i); }
			});
		}

		// Radio un-check on repeat click. Radios don't naturally toggle off,
		// so we track the previously-checked one with mousedown (which fires
		// BEFORE the browser flips `checked`) and clear it in the click
		// handler when it matches.
		var lastCheckedRadio = list.querySelector('.p4all-donation-default:checked');
		list.addEventListener('mousedown', function (e) {
			var r = e.target.closest('.p4all-donation-default');
			if (!r) { return; }
			lastCheckedRadio = r.checked ? r : null;
		});
		list.addEventListener('click', function (e) {
			var r = e.target.closest('.p4all-donation-default');
			if (r && r === lastCheckedRadio) {
				r.checked = false;
				lastCheckedRadio = null;
				return;
			}
			if (r) { lastCheckedRadio = r; return; }
			var btn = e.target.closest('.p4all-donation-remove');
			if (!btn) { return; }
			var row  = btn.closest('.p4all-donation-amount-row');
			var rows = list.querySelectorAll('.p4all-donation-amount-row');
			if (row && rows.length > 1) { row.remove(); reindex(); }
		});

		// Drag & drop reordering — mirrors the pattern used in
		// bindProductVariations() for variation groups / options : each row
		// is draggable, dragover-on-a-sibling reorders live via insertBefore.
		function bindDrag(row) {
			row.setAttribute('draggable', 'true');
			row.addEventListener('dragstart', function (e) {
				row.classList.add('is-dragging');
				if (e.dataTransfer) {
					e.dataTransfer.effectAllowed = 'move';
					try { e.dataTransfer.setData('text/plain', ''); } catch (_) {}
				}
			});
			row.addEventListener('dragend', function () {
				row.classList.remove('is-dragging');
				list.querySelectorAll('.p4all-donation-amount-row.is-drop-target').forEach(function (r) {
					r.classList.remove('is-drop-target');
				});
				reindex();
			});
			row.addEventListener('dragover', function (e) {
				var moving = list.querySelector('.p4all-donation-amount-row.is-dragging');
				if (!moving || moving === row) { return; }
				e.preventDefault();
				row.classList.add('is-drop-target');
				var pos = moving.compareDocumentPosition(row);
				if (pos & Node.DOCUMENT_POSITION_FOLLOWING) {
					list.insertBefore(moving, row.nextSibling);
				} else {
					list.insertBefore(moving, row);
				}
			});
			row.addEventListener('dragleave', function () {
				row.classList.remove('is-drop-target');
			});
		}
		list.querySelectorAll('.p4all-donation-amount-row').forEach(bindDrag);

		add.addEventListener('click', function () {
			var frag  = tpl.content.cloneNode(true);
			var count = list.querySelectorAll('.p4all-donation-amount-row').length;
			var radio = frag.querySelector('.p4all-donation-default');
			if (radio) { radio.value = String(count); }
			var newRow = frag.querySelector('.p4all-donation-amount-row');
			list.appendChild(frag);
			if (newRow) { bindDrag(newRow); }
		});
	};

	// « Gérer les stocks » checkbox on the product edit screen : shows /
	// hides the « Quantité disponible » input row beneath it.
	window.P4allAdmin.bindManageStock = function () {
		var cb = document.getElementById('p4all_manage_stock');
		var row = document.getElementById('p4all_stock_qty_row');
		if (!cb || !row) { return; }
		cb.addEventListener('change', function () { row.style.display = cb.checked ? '' : 'none'; });
	};

	// Variable-product variations metabox. Wires up :
	//   – Group-level : language tab switching on the group's title panes,
	//     drag-and-drop reordering of groups, add group + delete group,
	//   – Option-level (nested inside each group) : language tab switching
	//     on the option's label / description panes, drag-and-drop
	//     reordering scoped to the parent group, add option (within a
	//     group) + delete option.
	//
	// DOM contract :
	//   <ul id="p4all-variation-groups"
	//       data-confirm-delete-group="…"
	//       data-confirm-delete-option="…">
	//     <li class="p4all-variation-group" data-gid="g_xxx">
	//       …group title / required / ui_mode fields…
	//       <ul class="p4all-vgroup-options">
	//         <li class="p4all-variation" data-vid="v_xxx">…option fields…</li>
	//         …
	//       </ul>
	//       <p class="p4all-vgroup-addrow">
	//         <button class="p4all-vgroup-add-option">…</button>
	//       </p>
	//     </li>
	//     …
	//   </ul>
	//   <template id="p4all-variation-group-template">  …  </template>
	//   <template id="p4all-variation-option-template"> …  </template>
	window.P4allAdmin.bindProductVariations = function () {
		var groupsList = document.getElementById('p4all-variation-groups');
		var addGroupBtn = document.getElementById('p4all-add-variation-group');
		var groupTpl  = document.getElementById('p4all-variation-group-template');
		var optionTpl = document.getElementById('p4all-variation-option-template');
		if (!groupsList || !addGroupBtn || !groupTpl || !optionTpl) { return; }

		var confirmGroup  = groupsList.getAttribute('data-confirm-delete-group')  || 'Delete group?';
		var confirmOption = groupsList.getAttribute('data-confirm-delete-option') || 'Delete option?';

		function newVid () { return 'v_' + Math.random().toString(16).slice(2, 10); }
		function newGid () { return 'g_' + Math.random().toString(16).slice(2, 10); }

		// Recomputes every group / option index from the current DOM order
		// so the POSTed p4all_variations[gI][options][vI][...] path lines
		// up with what the merchant sees on screen after any add / delete /
		// drag-drop. Called after every mutation.
		function reindex () {
			groupsList.querySelectorAll(':scope > li.p4all-variation-group').forEach(function (gLi, gi) {
				gLi.querySelectorAll('[name]').forEach(function (el) {
					// Rewrite ONLY the outer group index — the inner
					// [options][vI][...] is handled by the per-group loop
					// below with a narrower regex.
					el.name = el.name.replace(/p4all_variations\[[^\]]*\]/, 'p4all_variations[' + gi + ']');
				});
				gLi.querySelectorAll(':scope > ul.p4all-vgroup-options > li.p4all-variation').forEach(function (vLi, vi) {
					vLi.querySelectorAll('[name]').forEach(function (el) {
						el.name = el.name.replace(/\[options\]\[[^\]]*\]/, '[options][' + vi + ']');
					});
				});
			});
		}

		function bindLangTabs (root, tabSelector, paneSelector) {
			root.querySelectorAll(tabSelector).forEach(function (btn) {
				btn.addEventListener('click', function () {
					var lang = btn.getAttribute('data-lang');
					// Constrain the toggle to the immediate parent (group
					// or option) so clicking a group's FR tab doesn't
					// also activate the FR tab of every nested option.
					var host = btn.parentNode.parentNode; // .p4all-vgroup-settings or .p4all-variation
					host.querySelectorAll(tabSelector).forEach(function (b) { b.classList.toggle('is-active', b === btn); });
					host.querySelectorAll(paneSelector).forEach(function (p) {
						p.classList.toggle('is-active', p.getAttribute('data-lang') === lang);
					});
				});
			});
		}

		function bindDragDrop (item, container) {
			item.setAttribute('draggable', 'true');
			item.addEventListener('dragstart', function (e) {
				// A mousedown on a nested button / input / textarea / select /
				// label starts a drag on this LI because it inherits
				// draggable="true" - which swallows the click event and
				// makes the delete (×), the add-option button and the text
				// inputs unresponsive. Bail out here so the native click /
				// focus / typing behaviour fires instead.
				var t = e.target;
				if (t && t.closest && t.closest('button, input, textarea, select, label')) {
					e.preventDefault();
					return;
				}
				e.stopPropagation();
				item.classList.add('is-dragging');
				if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', ''); } catch (_) {} }
			});
			item.addEventListener('dragend', function () { item.classList.remove('is-dragging'); reindex(); });
			item.addEventListener('dragover', function (e) {
				var moving = container.querySelector(':scope > li.is-dragging');
				if (!moving || moving === item) { return; }
				e.preventDefault(); e.stopPropagation();
				item.classList.add('is-drop-target');
			});
			item.addEventListener('dragleave', function () { item.classList.remove('is-drop-target'); });
			item.addEventListener('drop', function (e) {
				var moving = container.querySelector(':scope > li.is-dragging');
				if (!moving || moving === item) { return; }
				e.preventDefault(); e.stopPropagation();
				item.classList.remove('is-drop-target');
				var pos = moving.compareDocumentPosition(item);
				if (pos & Node.DOCUMENT_POSITION_FOLLOWING) {
					container.insertBefore(moving, item.nextSibling);
				} else {
					container.insertBefore(moving, item);
				}
			});
		}

		function bindOption (optLi, optionsList) {
			bindLangTabs(optLi, '.p4all-variation-langtab', '.p4all-variation-langpane');
			var del = optLi.querySelector('.p4all-variation-delete');
			if (del) {
				del.addEventListener('click', function () {
					if (!window.confirm(confirmOption)) { return; }
					optLi.parentNode.removeChild(optLi);
					reindex();
				});
			}
			// Per-variation VAT badge → click reveals the number input for the
			// merchant to override the rate. Mirror of the addon badge UX.
			var vatBadge = optLi.querySelector('.p4all-variation-vat-badge');
			var vatEdit  = optLi.querySelector('.p4all-variation-vat-edit');
			if (vatBadge && vatEdit) {
				vatBadge.addEventListener('click', function () {
					vatBadge.style.display = 'none';
					vatEdit.style.display  = 'inline-flex';
					var input = vatEdit.querySelector('.p4all-variation-vat-rate-input');
					if (input) { input.focus(); input.select(); }
				});
			}
			bindDragDrop(optLi, optionsList);
		}

		function bindGroup (groupLi) {
			bindLangTabs(groupLi, '.p4all-vgroup-langtab', '.p4all-vgroup-langpane');
			var del = groupLi.querySelector('.p4all-vgroup-delete');
			if (del) {
				del.addEventListener('click', function () {
					if (!window.confirm(confirmGroup)) { return; }
					groupLi.parentNode.removeChild(groupLi);
					reindex();
				});
			}
			var optionsList = groupLi.querySelector(':scope > ul.p4all-vgroup-options');
			if (optionsList) {
				optionsList.querySelectorAll(':scope > li.p4all-variation').forEach(function (optLi) {
					bindOption(optLi, optionsList);
				});
			}
			var addOptBtn = groupLi.querySelector('.p4all-vgroup-add-option');
			if (addOptBtn && optionsList) {
				addOptBtn.addEventListener('click', function () {
					var clone = optionTpl.content.cloneNode(true);
					var optLi = clone.querySelector('li.p4all-variation');
					if (!optLi) { return; }
					optLi.setAttribute('data-vid', newVid());
					var idInput = optLi.querySelector('input[name*="[id]"]');
					if (idInput) { idInput.value = optLi.getAttribute('data-vid'); }
					optionsList.appendChild(optLi);
					bindOption(optLi, optionsList);
					reindex();
				});
			}
			bindDragDrop(groupLi, groupsList);
		}

		// Bind every existing group + its options on first render.
		groupsList.querySelectorAll(':scope > li.p4all-variation-group').forEach(bindGroup);

		addGroupBtn.addEventListener('click', function () {
			var clone = groupTpl.content.cloneNode(true);
			var gLi   = clone.querySelector('li.p4all-variation-group');
			if (!gLi) { return; }
			gLi.setAttribute('data-gid', newGid());
			var idInput = gLi.querySelector('input[name*="[id]"]:not([name*="[options]"])');
			if (idInput) { idInput.value = gLi.getAttribute('data-gid'); }
			groupsList.appendChild(gLi);
			bindGroup(gLi);
			reindex();
			if (window.P4allAdmin.rebuildStockMatrix) { window.P4allAdmin.rebuildStockMatrix(); }
		});

		// Any change inside the groups list can affect the stock matrix
		// (label edits, add/delete option, drag-drop, stock_managed toggle).
		// The matrix rebuilder is idempotent, so we just fire it broadly
		// and let it read the current DOM.
		groupsList.addEventListener('input', function () {
			if (window.P4allAdmin.rebuildStockMatrix) { window.P4allAdmin.rebuildStockMatrix(); }
		});
		groupsList.addEventListener('change', function () {
			if (window.P4allAdmin.rebuildStockMatrix) { window.P4allAdmin.rebuildStockMatrix(); }
		});
	};

	// Product add-on options metabox — grouped variant. Two-level DOM :
	// groups + nested options (like bindProductVariations, minus the
	// stock matrix concerns). Each option carries a per-language title,
	// description, message-input placeholder + a checkbox to enable the
	// customer-message field at checkout.
	window.P4allAdmin.bindProductAddons = function () {
		var groupsList = document.getElementById('p4all-addon-groups');
		var addGroupBtn = document.getElementById('p4all-add-addon-group');
		var groupTpl  = document.getElementById('p4all-addon-group-template');
		var optionTpl = document.getElementById('p4all-addon-option-template');
		if (!groupsList || !addGroupBtn || !groupTpl || !optionTpl) { return; }

		var confirmGroup  = groupsList.getAttribute('data-confirm-delete-group')  || 'Delete group?';
		var confirmOption = groupsList.getAttribute('data-confirm-delete-option') || 'Delete option?';

		function newAid () { return 'a_'  + Math.random().toString(16).slice(2, 10); }
		function newGid () { return 'ag_' + Math.random().toString(16).slice(2, 10); }

		function reindex () {
			groupsList.querySelectorAll(':scope > li.p4all-addon-group').forEach(function (gLi, gi) {
				gLi.querySelectorAll('[name]').forEach(function (el) {
					el.name = el.name.replace(/p4all_addons\[[^\]]*\]/, 'p4all_addons[' + gi + ']');
				});
				gLi.querySelectorAll(':scope > ul.p4all-agroup-options > li.p4all-addon').forEach(function (aLi, ai) {
					aLi.querySelectorAll('[name]').forEach(function (el) {
						el.name = el.name.replace(/\[options\]\[[^\]]*\]/, '[options][' + ai + ']');
					});
				});
			});
		}

		function bindLangTabs (root, tabSel, paneSel) {
			root.querySelectorAll(tabSel).forEach(function (btn) {
				btn.addEventListener('click', function () {
					var lang = btn.getAttribute('data-lang');
					var host = btn.parentNode.parentNode;
					host.querySelectorAll(tabSel).forEach(function (b) { b.classList.toggle('is-active', b === btn); });
					host.querySelectorAll(paneSel).forEach(function (p) {
						p.classList.toggle('is-active', p.getAttribute('data-lang') === lang);
					});
				});
			});
		}

		function bindDragDrop (item, container) {
			item.setAttribute('draggable', 'true');
			item.addEventListener('dragstart', function (e) {
				// Same guard as in bindProductVariations : a mousedown on a
				// nested interactive control was starting a drag on this LI
				// (draggable="true" inherits down) and swallowing the click,
				// which is why the group × was completely unresponsive.
				var t = e.target;
				if (t && t.closest && t.closest('button, input, textarea, select, label')) {
					e.preventDefault();
					return;
				}
				e.stopPropagation();
				item.classList.add('is-dragging');
				if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', ''); } catch (_) {} }
			});
			item.addEventListener('dragend', function () { item.classList.remove('is-dragging'); reindex(); });
			item.addEventListener('dragover', function (e) {
				var moving = container.querySelector(':scope > li.is-dragging');
				if (!moving || moving === item) { return; }
				e.preventDefault(); e.stopPropagation();
				item.classList.add('is-drop-target');
			});
			item.addEventListener('dragleave', function () { item.classList.remove('is-drop-target'); });
			item.addEventListener('drop', function (e) {
				var moving = container.querySelector(':scope > li.is-dragging');
				if (!moving || moving === item) { return; }
				e.preventDefault(); e.stopPropagation();
				item.classList.remove('is-drop-target');
				var pos = moving.compareDocumentPosition(item);
				if (pos & Node.DOCUMENT_POSITION_FOLLOWING) {
					container.insertBefore(moving, item.nextSibling);
				} else {
					container.insertBefore(moving, item);
				}
			});
		}

		function bindOption (aLi, optionsList) {
			bindLangTabs(aLi, '.p4all-addon-langtab', '.p4all-addon-langpane');
			var del = aLi.querySelector('.p4all-addon-delete');
			if (del) {
				del.addEventListener('click', function () {
					if (!window.confirm(confirmOption)) { return; }
					aLi.parentNode.removeChild(aLi);
					reindex();
				});
			}
			// The « help-message » field + the « Champ obligatoire » toggle
			// are only meaningful when the merchant enabled « Allow the
			// customer to type a message » on this option. Toggle every
			// per-language placeholder input AND the required-flag checkbox
			// in sync so the panel stays consistent regardless of the
			// active tab. When « Autoriser » is unchecked we also force the
			// required flag off so it can't slip through in stale state.
			var allowCb = aLi.querySelector('.p4all-addon-allowmsg input[type="checkbox"]');
			if (allowCb) {
				var reqCb = aLi.querySelector('.p4all-addon-msgreq input[type="checkbox"]');
				var syncMsgph = function () {
					var visible = allowCb.checked;
					aLi.querySelectorAll('.p4all-addon-msgph, .p4all-addon-msgreq').forEach(function (el) {
						if (visible) { el.removeAttribute('hidden'); }
						else { el.setAttribute('hidden', ''); }
					});
					if (!visible && reqCb) { reqCb.checked = false; }
				};
				allowCb.addEventListener('change', syncMsgph);
				syncMsgph();
			}
			// Per-option VAT badge → click reveals the number input for the
			// merchant to override the rate. Same UX as the product-level
			// badge (see MetaBoxes::render_general_metabox).
			var vatBadge = aLi.querySelector('.p4all-addon-vat-badge');
			var vatEdit  = aLi.querySelector('.p4all-addon-vat-edit');
			if (vatBadge && vatEdit) {
				vatBadge.addEventListener('click', function () {
					vatBadge.style.display = 'none';
					vatEdit.style.display  = 'inline-flex';
					var input = vatEdit.querySelector('.p4all-addon-vat-rate-input');
					if (input) { input.focus(); input.select(); }
				});
			}
			bindDragDrop(aLi, optionsList);
		}

		function bindGroup (gLi) {
			bindLangTabs(gLi, '.p4all-agroup-langtab', '.p4all-agroup-langpane');
			var del = gLi.querySelector('.p4all-agroup-delete');
			if (del) {
				del.addEventListener('click', function () {
					if (!window.confirm(confirmGroup)) { return; }
					gLi.parentNode.removeChild(gLi);
					reindex();
				});
			}
			var optionsList = gLi.querySelector(':scope > ul.p4all-agroup-options');
			if (optionsList) {
				optionsList.querySelectorAll(':scope > li.p4all-addon').forEach(function (aLi) {
					bindOption(aLi, optionsList);
				});
			}
			var addOptBtn = gLi.querySelector('.p4all-agroup-add-option');
			if (addOptBtn && optionsList) {
				addOptBtn.addEventListener('click', function () {
					var clone = optionTpl.content.cloneNode(true);
					var aLi   = clone.querySelector('li.p4all-addon');
					if (!aLi) { return; }
					aLi.setAttribute('data-aid', newAid());
					var idInput = aLi.querySelector('input[name*="[id]"]');
					if (idInput) { idInput.value = aLi.getAttribute('data-aid'); }
					optionsList.appendChild(aLi);
					bindOption(aLi, optionsList);
					reindex();
				});
			}
			bindDragDrop(gLi, groupsList);
		}

		groupsList.querySelectorAll(':scope > li.p4all-addon-group').forEach(bindGroup);

		addGroupBtn.addEventListener('click', function () {
			var clone = groupTpl.content.cloneNode(true);
			var gLi   = clone.querySelector('li.p4all-addon-group');
			if (!gLi) { return; }
			gLi.setAttribute('data-gid', newGid());
			var idInput = gLi.querySelector('input[name*="[id]"]:not([name*="[options]"])');
			if (idInput) { idInput.value = gLi.getAttribute('data-gid'); }
			groupsList.appendChild(gLi);
			bindGroup(gLi);
			reindex();
		});
	};

	// Reads the current groups DOM, keeps only the ones flagged
	// « stock_managed », enumerates their cross-product of options, and
	// renders one <tr> per combo inside #p4all-stock-matrix. Existing
	// stock values keyed by combo_key are preserved across rebuilds so a
	// merchant who adds a new option, edits its label, drags rows around,
	// etc., never loses stock counts they've already typed.
	window.P4allAdmin.rebuildStockMatrix = function () {
		var wrap  = document.getElementById('p4all-stock-matrix');
		var list  = document.getElementById('p4all-variation-groups');
		if (!wrap || !list) { return; }
		var table = wrap.querySelector('.p4all-stock-matrix-table');
		var thead = table.querySelector('thead tr');
		var tbody = table.querySelector('tbody');
		var empty = wrap.querySelector('.p4all-stock-matrix-empty');

		// Snapshot user-typed values BEFORE we blow the table away, so we
		// can restore them by combo_key.
		var typed = {};
		tbody.querySelectorAll('tr[data-combo-key]').forEach(function (tr) {
			var key = tr.getAttribute('data-combo-key');
			var qty = tr.querySelector('input[type="number"]');
			var oos = tr.querySelector('input[type="checkbox"]');
			typed[key] = {
				stock_qty:    qty ? qty.value : '',
				out_of_stock: !!(oos && oos.checked)
			};
		});
		// Fold in the persisted matrix on first pass (before the merchant
		// has touched anything).
		if (!wrap._seededInitial) {
			wrap._seededInitial = true;
			try {
				var seed = JSON.parse(wrap.getAttribute('data-initial-matrix') || '{}');
				Object.keys(seed).forEach(function (k) {
					if (typed[k] === undefined) {
						var row = seed[k] || {};
						typed[k] = {
							stock_qty:    (row.stock_qty === null || row.stock_qty === undefined) ? '' : String(row.stock_qty),
							out_of_stock: !!row.out_of_stock
						};
					}
				});
			} catch (_) {}
		}

		// Snapshot the current groups (stock_managed only), sorted by gid
		// so the combo_key layout matches PHP\'s combo_key().
		var groups = [];
		list.querySelectorAll(':scope > li.p4all-variation-group').forEach(function (gLi) {
			var mgd = gLi.querySelector('.p4all-vgroup-stock-managed');
			if (!mgd || !mgd.checked) { return; }
			var gid = gLi.getAttribute('data-gid') || '';
			if (!gid) { return; }
			// Column header uses the group's « Libellé » (short, admin-facing
			// name — e.g. « Bouteille ») not its « Titre » (customer-facing
			// prompt — e.g. « Choisissez le type de bouteille »). We match
			// by name attribute (`[labels][lang]`) so the selector survives
			// the DOM changes of the group card. Falls back to the title
			// input, then to the collapsed summary text, then to the gid.
			var labelInput = gLi.querySelector('.p4all-vgroup-langpane.is-active input[name*="[labels]"]')
				|| gLi.querySelector('.p4all-vgroup-langpane input[name*="[labels]"]');
			var gTitle = (labelInput && labelInput.value ? labelInput.value : '').trim();
			if (!gTitle) {
				var titleInput = gLi.querySelector('.p4all-vgroup-langpane.is-active input[name*="[titles]"]')
					|| gLi.querySelector('.p4all-vgroup-langpane input[name*="[titles]"]');
				gTitle = (titleInput && titleInput.value ? titleInput.value : '').trim();
			}
			if (!gTitle) {
				var titleSummary = gLi.querySelector('.p4all-vgroup-title');
				if (titleSummary) { gTitle = (titleSummary.textContent || '').trim(); }
			}
			if (!gTitle) { gTitle = gid; }
			var options = [];
			gLi.querySelectorAll(':scope > ul.p4all-vgroup-options > li.p4all-variation').forEach(function (vLi) {
				var vid = vLi.getAttribute('data-vid') || '';
				if (!vid) { return; }
				var lblInput = vLi.querySelector('.p4all-variation-langpane.is-active input[type="text"]')
					|| vLi.querySelector('.p4all-variation-langpane input[type="text"]');
				var vLabel = (lblInput && lblInput.value ? lblInput.value : '').trim() || vid;
				options.push({ vid: vid, label: vLabel });
			});
			if (options.length === 0) { return; }
			groups.push({ gid: gid, title: gTitle, options: options });
		});

		// Display order = merchant order (first group in the metabox = first
		// column in the matrix). combo_key stays gid-sorted for storage
		// stability — we sort ONLY at the join step below, not in the array
		// used to build the header + row layout.

		if (groups.length === 0) {
			wrap.hidden = false;
			thead.innerHTML = '';
			tbody.innerHTML = '';
			if (empty) { empty.hidden = false; }
			// Still visible so the merchant knows the panel exists but is
			// empty until they check « Gérer le stock ». Hide entirely
			// when zero groups exist AT ALL, to avoid clutter on a fresh
			// product with no variations yet.
			if (list.querySelectorAll(':scope > li.p4all-variation-group').length === 0) {
				wrap.hidden = true;
			}
			return;
		}

		wrap.hidden = false;
		if (empty) { empty.hidden = true; }

		// Header row : one <th> per group + Stock + Rupture.
		thead.innerHTML = '';
		groups.forEach(function (g) {
			var th = document.createElement('th');
			th.textContent = g.title;
			thead.appendChild(th);
		});
		var lblStock = wrap.getAttribute('data-label-stock') || 'Stock';
		var lblOos   = wrap.getAttribute('data-label-oos')   || 'Rupture';
		var thStock = document.createElement('th');
		thStock.textContent = lblStock;
		thead.appendChild(thStock);
		var thOos = document.createElement('th');
		thOos.textContent = lblOos;
		thead.appendChild(thOos);

		// Body : cross-product of group[].options.
		tbody.innerHTML = '';
		function combos (i, prefix) {
			if (i >= groups.length) { return [ prefix ]; }
			var out = [];
			groups[i].options.forEach(function (opt) {
				out = out.concat(combos(i + 1, prefix.concat([ { gid: groups[i].gid, vid: opt.vid, label: opt.label } ])));
			});
			return out;
		}
		var allCombos = combos(0, []);
		allCombos.forEach(function (combo) {
			// combo_key stays gid-sorted so it matches PHP\'s combo_key()
			// exactly (storage stability), even though the visual row
			// follows the merchant\'s group order.
			var keyParts = combo.map(function (p) { return p.gid + ':' + p.vid; });
			keyParts.sort();
			var comboKey = keyParts.join('|');
			var tr = document.createElement('tr');
			tr.setAttribute('data-combo-key', comboKey);
			combo.forEach(function (p) {
				var td = document.createElement('td');
				td.textContent = p.label;
				tr.appendChild(td);
			});
			var tdStock = document.createElement('td');
			var qtyInput = document.createElement('input');
			qtyInput.type = 'number'; qtyInput.min = '0'; qtyInput.step = '1';
			qtyInput.name = 'p4all_stock_matrix[' + comboKey + '][stock_qty]';
			qtyInput.value = (typed[comboKey] && typed[comboKey].stock_qty !== undefined) ? typed[comboKey].stock_qty : '';
			qtyInput.placeholder = wrap.getAttribute('data-placeholder-unlimited') || 'illimité';
			tdStock.appendChild(qtyInput);
			tr.appendChild(tdStock);
			var tdOos = document.createElement('td');
			tdOos.className = 'p4all-stock-matrix-oos';
			var oosLbl = document.createElement('label');
			var oosCb  = document.createElement('input');
			oosCb.type = 'checkbox'; oosCb.value = '1';
			oosCb.name = 'p4all_stock_matrix[' + comboKey + '][out_of_stock]';
			if (typed[comboKey] && typed[comboKey].out_of_stock) { oosCb.checked = true; }
			oosLbl.appendChild(oosCb);
			oosLbl.appendChild(document.createTextNode(' ' + (lblOos || 'Rupture')));
			tdOos.appendChild(oosLbl);
			tr.appendChild(tdOos);
			tbody.appendChild(tr);
		});
	};

	// Global confirm prompt for any <form data-confirm="..."> on submit.
	// Used by the tickets admin to guard Validate / Release actions; any
	// other admin form that wants a confirm can just add the attribute.
	window.P4allAdmin.bindConfirmForms = function () {
		document.addEventListener('submit', function (ev) {
			var form = ev.target;
			if (!form || !form.getAttribute) { return; }
			var msg = form.getAttribute('data-confirm');
			if (!msg) { return; }
			if (!window.confirm(msg)) { ev.preventDefault(); }
		});
	};

	// Auto-bind everything that uses well-known IDs on DOMContentLoaded.
	function autoboot() {
		window.P4allAdmin.bindTabs('p4all_product_i18n', 'p4all-i18n-tab', 'p4all-i18n-pane');
		window.P4allAdmin.bindRichText('p4all_product_i18n');
		window.P4allAdmin.bindTabs('p4all_delivery_i18n', 'p4all-delivery-i18n-tab', 'p4all-delivery-i18n-pane');
		window.P4allAdmin.bindDeliveryType();
		window.P4allAdmin.bindDeliveryRateTable();
		window.P4allAdmin.bindLanguageGuard();
		window.P4allAdmin.bindProDismiss();
		window.P4allAdmin.bindProductType();
		window.P4allAdmin.bindManageStock();
		window.P4allAdmin.bindDonationAmounts();
		window.P4allAdmin.bindProductVariations();
		window.P4allAdmin.bindProductAddons();
		if (window.P4allAdmin.rebuildStockMatrix) { window.P4allAdmin.rebuildStockMatrix(); }
		window.P4allAdmin.bindFormPaymentsToggle();
		window.P4allAdmin.bindConfirmForms();
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', autoboot);
	} else {
		autoboot();
	}
})();

/* -------------------------------------------------------------------
 * Content picker for the « Learn more » URL fields (one per language
 * tab on the product edit screen). Wraps admin-ajax.php via
 * `p4all_link_search` (see LinkPicker.php) and drops the chosen
 * permalink / media URL into its sibling <input>.
 * ------------------------------------------------------------------- */
(function () {
	'use strict';
	if (!window.p4allLinkPicker) { return; }
	var CFG = window.p4allLinkPicker;
	var L = CFG.labels || {};

	var openPanel = null; // { wrap, panel, input, debounce, xhr }

	function closePanel() {
		if (!openPanel) { return; }
		if (openPanel.xhr && openPanel.xhr.abort) { try { openPanel.xhr.abort(); } catch (e) {} }
		if (openPanel.debounce) { clearTimeout(openPanel.debounce); }
		if (openPanel.panel && openPanel.panel.parentNode) {
			openPanel.panel.parentNode.removeChild(openPanel.panel);
		}
		openPanel = null;
	}

	function buildPanel(wrap) {
		var panel = document.createElement('div');
		panel.className = 'p4all-link-picker__panel';

		var input = document.createElement('input');
		input.type = 'search';
		input.className = 'p4all-link-picker__search';
		input.placeholder = L.search_ph || 'Search…';
		panel.appendChild(input);

		var status = document.createElement('div');
		status.className = 'p4all-link-picker__status';
		panel.appendChild(status);

		var list = document.createElement('ul');
		list.className = 'p4all-link-picker__list';
		panel.appendChild(list);

		wrap.appendChild(panel);
		input.focus();

		return { panel: panel, input: input, status: status, list: list };
	}

	function render(list, status, results) {
		list.innerHTML = '';
		if (!results || results.length === 0) {
			status.textContent = L.no_results || 'No results.';
			return;
		}
		status.textContent = '';
		results.forEach(function (r) {
			var li = document.createElement('li');
			li.className = 'p4all-link-picker__item' + (r.is_media ? ' is-media' : '');
			li.setAttribute('data-url', r.url);

			var title = document.createElement('span');
			title.className = 'p4all-link-picker__title';
			title.textContent = r.title || r.url;
			li.appendChild(title);

			if (r.type_label) {
				var badge = document.createElement('span');
				badge.className = 'p4all-link-picker__badge';
				badge.textContent = r.type_label;
				li.appendChild(badge);
			}

			list.appendChild(li);
		});
	}

	function search(query, lang, status, list) {
		if (openPanel.xhr && openPanel.xhr.abort) { try { openPanel.xhr.abort(); } catch (e) {} }
		status.textContent = L.searching || 'Searching…';
		list.innerHTML = '';

		var body = new URLSearchParams();
		body.set('action', CFG.action);
		body.set('nonce',  CFG.nonce);
		body.set('s',      query);
		body.set('lang',   lang);

		var controller = (typeof AbortController !== 'undefined') ? new AbortController() : null;
		openPanel.xhr = controller ? { abort: function () { controller.abort(); } } : null;

		fetch(CFG.ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString(),
			signal: controller ? controller.signal : undefined
		}).then(function (r) { return r.json(); })
		  .then(function (json) {
			if (!openPanel) { return; }
			if (!json || !json.success) {
				openPanel.status.textContent = L.error || 'Error.';
				return;
			}
			render(openPanel.list, openPanel.status, json.data);
		  })
		  .catch(function (err) {
			if (err && err.name === 'AbortError') { return; }
			if (openPanel) { openPanel.status.textContent = L.error || 'Error.'; }
		  });
	}

	document.addEventListener('click', function (e) {
		var toggle = e.target.closest ? e.target.closest('.p4all-link-picker__toggle') : null;
		if (toggle) {
			e.preventDefault();
			var wrap = toggle.closest('.p4all-link-picker');
			if (!wrap) { return; }
			// Toggle: second click on the same button closes it.
			if (openPanel && openPanel.wrap === wrap) { closePanel(); return; }
			closePanel();
			var parts = buildPanel(wrap);
			openPanel = {
				wrap: wrap,
				panel: parts.panel,
				input: parts.input,
				status: parts.status,
				list: parts.list,
				debounce: null,
				xhr: null
			};
			var urlInput = wrap.querySelector('.p4all-link-picker__input');
			var lang     = wrap.getAttribute('data-lang') || '';

			parts.input.addEventListener('input', function () {
				var q = parts.input.value.trim();
				if (openPanel.debounce) { clearTimeout(openPanel.debounce); }
				if (q.length < 2) {
					parts.status.textContent = '';
					parts.list.innerHTML = '';
					return;
				}
				openPanel.debounce = setTimeout(function () {
					search(q, lang, parts.status, parts.list);
				}, 220);
			});

			parts.list.addEventListener('click', function (ev) {
				var item = ev.target.closest ? ev.target.closest('.p4all-link-picker__item') : null;
				if (!item) { return; }
				var url = item.getAttribute('data-url') || '';
				if (url && urlInput) { urlInput.value = url; urlInput.dispatchEvent(new Event('change')); }
				closePanel();
			});

			return;
		}
		// Click outside → close.
		if (openPanel && !e.target.closest('.p4all-link-picker__panel') && !e.target.closest('.p4all-link-picker__toggle')) {
			closePanel();
		}
	});

	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && openPanel) { closePanel(); }
	});
})();
