/* Pay4All Form — Public form runtime
 * Vanilla JS. Manages step transitions, live totals, category-rule validation,
 * delivery prices, and the final AJAX submit.
 */
(function () {
	'use strict';

	if (typeof window.P4ALL_FORM === 'undefined') { return; }
	var I18N = window.P4ALL_FORM.i18n || {};
	var CFG_CURRENCY = window.P4ALL_FORM.currency || {};

	// Elementor's Text Editor widget (and other rich-text widgets that
	// route content through wpautop AFTER do_shortcode) sprinkle stray
	// <p>/<br> tags inside our form markup. That breaks the delivery
	// picker layout and can auto-close nested elements in unexpected
	// ways. Shortcode::render() already converts our own <p> to <div>
	// before returning, so ANY <p> or <br> living inside .p4all-form-wrap
	// at runtime — OUTSIDE the merchant-authored rich-text zones —
	// is guaranteed to be a wpautop artifact. We unwrap each stray <p>
	// (keeping its children) and remove every stray <br>. Rich-text
	// zones (product / addon / method descriptions) are preserved
	// verbatim so a merchant's own paragraphs and line-breaks survive.
	var RICH_TEXT_ZONES = [
		'.p4all-product-desc',
		'.p4all-addon-btn-desc',
		'.p4all-method-desc',
		'.p4all-delivery-desc',
		'.p4all-training-module__desc',
		'.p4all-subscription-desc'
	].join(',');

	function insideRichZone(el) {
		return el.closest && el.closest(RICH_TEXT_ZONES) !== null;
	}

	// Mutual-exclusion (« radio-like ») behaviour for checkbox groups.
	// Since 1.6.x variations and single-mode add-ons render their
	// options as `<input type="checkbox">` (was `radio` before) so the
	// customer can un-pick their selection by clicking it again. Here
	// we enforce that checking one option unchecks every sibling in
	// the same group. Triggered on :
	//   - `.p4all-variation-buttons` : always mutually exclusive (one
	//     variation per group).
	//   - `.p4all-addon-group[data-mode="single"]` : single-mode add-ons
	//     that used to be radios.
	// Delegated at document level so it also covers panels re-rendered
	// after step transitions.
	document.addEventListener('change', function (ev) {
		var t = ev.target;
		if (!t || t.type !== 'checkbox') { return; }
		var wrap = null;
		if (t.closest) {
			wrap = t.closest('.p4all-variation-buttons')
				|| t.closest('.p4all-addon-group[data-mode="single"]');
		}
		if (!wrap) { return; }
		if (!t.checked) {
			// Uncheck attempt on a required group : veto ONLY when no
			// other option is currently checked. When the uncheck is
			// the cascade side-effect of another option being picked
			// (branch below dispatches `change` on the deselected
			// sibling), that other option is already `checked=true`,
			// so `anyChecked` is truthy and we let the swap happen
			// (else we'd end up with two options checked at once).
			var reqGroup = t.closest && t.closest('.p4all-variation-group[data-required="1"]');
			if (reqGroup) {
				var anyChecked = reqGroup.querySelector('input[type="checkbox"]:checked');
				if (!anyChecked) {
					t.checked = true;
				}
			}
			return;
		}
		wrap.querySelectorAll('input[type="checkbox"]').forEach(function (other) {
			if (other !== t && other.checked) {
				other.checked = false;
				// Fire a bubbling change on the deselected input so the
				// price-recompute code (readGrandTotal + summary refresh)
				// picks up the state flip on the sibling too.
				other.dispatchEvent(new Event('change', { bubbles: true }));
			}
		});
	});

	function stripWpautopArtifacts() {
		document.querySelectorAll('.p4all-form-wrap').forEach(function (wrap) {
			// <br>: drop it unless it lives inside a merchant rich-text zone.
			wrap.querySelectorAll('br').forEach(function (br) {
				if (insideRichZone(br)) { return; }
				if (br.parentNode) { br.parentNode.removeChild(br); }
			});
			// <p>: unwrap so children re-attach to <p>'s parent. Snapshot
			// the list first (mutating during iteration confuses live
			// NodeLists returned by getElementsByTagName).
			var stray = Array.prototype.slice.call(wrap.querySelectorAll('p'));
			stray.forEach(function (p) {
				if (insideRichZone(p)) { return; }
				var parent = p.parentNode;
				if (!parent) { return; }
				while (p.firstChild) { parent.insertBefore(p.firstChild, p); }
				parent.removeChild(p);
			});
		});
	}
	stripWpautopArtifacts();

	function money(n) {
		var v = Number(n || 0);
		var d = CFG_CURRENCY.decimals || 2;
		var str = v.toFixed(d);
		var parts = str.split('.');
		parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, CFG_CURRENCY.thou_sep || "'");
		var num = parts.join(CFG_CURRENCY.dec_sep || '.');
		return CFG_CURRENCY.position === 'after'
			? (num + ' ' + (CFG_CURRENCY.symbol || ''))
			: ((CFG_CURRENCY.symbol || '') + ' ' + num);
	}

	function each(list, fn) { Array.prototype.forEach.call(list || [], fn); }

	document.querySelectorAll('.p4all-form').forEach(function (form) {
		var cfg;
		try { cfg = JSON.parse(form.getAttribute('data-config') || '{}'); }
		catch (e) { cfg = {}; }
		var products   = (cfg.products && cfg.products.products) || {};
		var categories = (cfg.products && cfg.products.categories) || {};
		var brands     = (cfg.products && cfg.products.brands)     || {};
		var deliveries = cfg.deliveries || {};
		var formId     = cfg.form_id || 0;

		// Nonce refresh : the form embeds a `wp_create_nonce()` inline in
		// the HTML (see templates/shortcode.php). When the page is served
		// from a page cache or a CDN edge cache older than the nonce's
		// 24 h lifetime, every visitor gets the same expired token and
		// the submit endpoint returns « Session expirée ». Ask the server
		// for a fresh one right after boot so all subsequent calls (promo
		// apply, final submit) use a live nonce. Best-effort : any failure
		// (network, rate limit) leaves the original nonce in place ; the
		// worst case is the old « session expired » message, i.e. no
		// regression compared to today.
		if (formId > 0 && window.P4ALL_FORM && window.P4ALL_FORM.ajax_url) {
			var refreshBody = new FormData();
			refreshBody.append('action', 'p4all_form_nonce');
			refreshBody.append('p4all_form_id', String(formId));
			fetch(window.P4ALL_FORM.ajax_url, {
				method: 'POST',
				credentials: 'same-origin',
				body: refreshBody
			})
				.then(function (r) { return r.json(); })
				.then(function (j) {
					if (!j || !j.success || !j.data || !j.data.nonce) { return; }
					cfg.nonce = String(j.data.nonce);
					var hidden = form.querySelector('input[name="p4all_nonce"]');
					if (hidden) { hidden.value = cfg.nonce; }
				})
				.catch(function () { /* silent — keep the baked-in nonce */ });
		}

		// Lucide « gift » icon (https://lucide.dev, ISC). Inlined so
		// we don't pay a network round-trip for a single glyph, kept
		// as a shared constant to avoid duplicating the SVG in every
		// place that displays a « free product » badge.
		var giftSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;">'
			+ '<rect x="3" y="8" width="18" height="4" rx="1"></rect>'
			+ '<path d="M12 8v13"></path>'
			+ '<path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"></path>'
			+ '<path d="M7.5 8a2.5 2.5 0 0 1 0-5A4.8 8 0 0 1 12 8a4.8 8 0 0 1 4.5-5 2.5 2.5 0 0 1 0 5"></path>'
			+ '</svg>';

		// Step-1 sticky footer : add `is-stuck` when the footer is currently
		// floating (pinned to the viewport bottom), remove it once the shopper
		// scrolls all the way to the natural bottom of the products step.
		// The CSS uses `is-stuck` to draw the top-border only while floating
		// so the transition to the natural position feels seamless. Uses the
		// classic « rootMargin: 0 0 -1px 0 » + `threshold: 1` intersection
		// trick : the footer's intersectionRatio drops below 1 the moment its
		// bottom edge would overlap the extended margin (= it's pinned).
		var stickyFooter = form.querySelector('.p4all-step-products .p4all-products-footer');
		if (stickyFooter && typeof IntersectionObserver === 'function') {
			var stickyObserver = new IntersectionObserver(function (entries) {
				entries.forEach(function (entry) {
					entry.target.classList.toggle('is-stuck', entry.intersectionRatio < 1);
				});
			}, { threshold: [1], rootMargin: '0px 0px -1px 0px' });
			stickyObserver.observe(stickyFooter);
		}

		// Si on revient ici via un lien de récupération de panier abandonné,
		// le contrôleur shortcode a posé un attribut data-recovered avec les
		// items + champs client. On les applique aux inputs juste après la
		// résolution du DOM (avant les bindings d'événements pour que les
		// totaux soient cohérents dès le premier paint).
		try {
			var recovered = JSON.parse(form.getAttribute('data-recovered') || 'null');
			if (recovered && typeof recovered === 'object') {
				// Pré-remplit les inputs nommés p4all_fields[<key>]
				var custFields = recovered.customer || {};
				Object.keys(custFields).forEach(function (k) {
					var el = form.querySelector('[name="p4all_fields[' + k + ']"]');
					if (el) { el.value = custFields[k]; }
				});
				// Pré-remplit les quantités produits
				var items = recovered.items || {};
				Object.keys(items).forEach(function (pid) {
					var el = form.querySelector('input[name="p4all_products[' + pid + ']"]');
					if (el) {
						el.value = items[pid];
						// Trigger les listeners (lignes total, etc.)
						el.dispatchEvent(new Event('input', { bubbles: true }));
					}
				});
				// Mode de livraison
				if (recovered.delivery_id) {
					var dRadio = form.querySelector('input[name="p4all_delivery_id"][value="' + recovered.delivery_id + '"]');
					if (dRadio) {
						dRadio.checked = true;
						dRadio.dispatchEvent(new Event('change', { bubbles: true }));
					}
				}
				// Méthode de paiement
				if (recovered.payment_method) {
					var pRadio = form.querySelector('input[name="p4all_payment_method"][value="' + recovered.payment_method + '"]');
					if (pRadio) { pRadio.checked = true; }
				}
			}
		} catch (e) { /* silent */ }

		// Pay4All Pro "Mon compte" pre-fill : when the visitor is signed
		// in, FormPrefill (companion plugin) injects an `account_customer`
		// bag into data-config. Fill the coordonnées inputs from it - but
		// NEVER overwrite a value the abandoned-cart recovery already
		// restored above, so the customer keeps whatever they had typed
		// most recently.
		try {
			var accCust = (cfg && cfg.account_customer) || null;
			if (accCust && typeof accCust === 'object') {
				Object.keys(accCust).forEach(function (k) {
					var v = accCust[k];
					if (!v) { return; }
					var el = form.querySelector('[name="p4all_fields[' + k + ']"]');
					if (el && !el.value) { el.value = v; }
				});
			}
		} catch (e) { /* silent */ }

		// IP-based country pre-selection. The shortcode template posts
		// data-p4all-country-detect="1" on any country <select> that
		// offers 2+ countries (single-country pickers auto-select their
		// only option server-side). The endpoint is called at most
		// once per (visitor, day) - a localStorage cache keyed by the
		// current URL host survives page reloads, and the server-side
		// transient handles subsequent visits from the same IP.
		(function tryCountryDetect() {
			var picker = form.querySelector('select[data-p4all-country-detect="1"]');
			if (!picker) { return; }
			// Respect any value already set by recovery / merchant JS /
			// browser autofill. Auto-detection is only meant to fill
			// the picker when it's still on the empty "- Choose -"
			// option.
			if (picker.value) { return; }
			var CACHE_KEY = 'p4all_form_country_detect';
			var CACHE_TTL = 24 * 60 * 60 * 1000;

			function setIfKnown(iso) {
				if (!iso) { return false; }
				var target = String(iso).toUpperCase();
				var opt = picker.querySelector('option[value="' + target + '"]');
				if (!opt) { return false; }
				picker.value = target;
				// Fire change so any downstream logic (NPA validator,
				// tax recompute, etc.) sees the new value.
				picker.dispatchEvent(new Event('change', { bubbles: true }));
				return true;
			}

			// 1) Cached ISO from a previous visit ?
			try {
				var raw = window.localStorage.getItem(CACHE_KEY);
				if (raw) {
					var cached = JSON.parse(raw);
					if (cached && cached.ts && (Date.now() - cached.ts) < CACHE_TTL) {
						if (setIfKnown(cached.iso)) { return; }
					} else {
						window.localStorage.removeItem(CACHE_KEY);
					}
				}
			} catch (e) { /* localStorage might be blocked - keep going */ }

			// 2) AJAX lookup.
			if (!window.P4ALL_FORM || !window.P4ALL_FORM.ajax_url) { return; }
			var params = new URLSearchParams();
			params.append('action', 'p4all_form_detect_country');
			fetch(window.P4ALL_FORM.ajax_url, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: params.toString()
			}).then(function (r) {
				return r.ok ? r.json() : null;
			}).then(function (json) {
				if (!json || !json.success || !json.data) { return; }
				var iso = json.data.country || '';
				if (!iso) { return; }
				// Persist the answer even if the option list here doesn't
				// contain it - a different form on the same site might.
				try {
					window.localStorage.setItem(CACHE_KEY, JSON.stringify({ iso: iso, ts: Date.now() }));
				} catch (e) { /* localStorage might be blocked - non-fatal */ }
				setIfKnown(iso);
			}).catch(function () { /* silent - keep the picker empty on failure */ });
		})();

		var steps    = form.querySelectorAll('.p4all-step');
		var stepNav  = form.querySelectorAll('.p4all-steps [data-step]');
		var current  = 1;
		var maxReached = 1; // furthest step the customer has reached so far

		/* Persistence stays disabled until init completes; otherwise the
		 * initial update() calls (one per product row) would wipe the saved
		 * state with default zero values before we have a chance to restore it. */
		var inited = false;

		/* ---- State persistence (localStorage, per form, 2h TTL) ----------- */
		var STORE_KEY = 'p4all_form_state_' + formId;
		var STORE_TTL = 2 * 60 * 60 * 1000; // 2h

		function readStore() {
			try {
				var raw = window.localStorage.getItem(STORE_KEY);
				if (!raw) return null;
				var data = JSON.parse(raw);
				if (!data || !data.ts || (Date.now() - data.ts) > STORE_TTL) {
					window.localStorage.removeItem(STORE_KEY);
					return null;
				}
				return data;
			} catch (e) { return null; }
		}

		function writeStore() {
			if (!inited) return;
			try {
				var state = {
					ts: Date.now(),
					products: {},
					fields: {},
					delivery: chosenDelivery(),
					payment: '',
					current: current,
					maxReached: maxReached
				};
				each(form.querySelectorAll('.p4all-qty-input'), function (i) {
					var row = i.closest('.p4all-product');
					if (row) state.products[row.getAttribute('data-pid')] = parseInt(i.value, 10) || 0;
				});
				each(form.querySelectorAll('[name^="p4all_fields["]'), function (i) {
					// URL-injected readonly / locked fields are per-visit
					// context ; skip them so a later reload without the URL
					// param doesn't restore a stale value.
					if (i.readOnly) return;
					if (i.closest && i.closest('.p4all-field-locked')) return;
					if (i.type === 'checkbox' || i.type === 'radio') {
						if (i.checked) {
							var k = i.name;
							if (state.fields[k] === undefined) state.fields[k] = [];
							if (Array.isArray(state.fields[k])) state.fields[k].push(i.value);
						}
					} else {
						state.fields[i.name] = i.value;
					}
				});
				var pay = form.querySelector('input[name="p4all_payment_method"]:checked');
				if (pay) state.payment = pay.value;
				window.localStorage.setItem(STORE_KEY, JSON.stringify(state));
			} catch (e) {}
		}

		function clearStore() {
			try { window.localStorage.removeItem(STORE_KEY); } catch (e) {}
		}

		// Soft-reset used after a successful order: wipes the cart (products,
		// delivery, payment, step progress) but keeps the customer's contact
		// info so they don't have to re-type their name/email/phone if they
		// place another order from the same browser.
		function clearCart() {
			try {
				var raw = window.localStorage.getItem(STORE_KEY);
				if (!raw) { return; }
				var data = JSON.parse(raw);
				if (!data) { return; }
				var kept = {
					ts: Date.now(),
					products: {},
					fields: data.fields || {},
					delivery: 0,
					payment: '',
					current: 1,
					maxReached: 1
				};
				window.localStorage.setItem(STORE_KEY, JSON.stringify(kept));
			} catch (e) {}
		}

		/* ---- « Se souvenir de moi » long-lived customer memory ------------
		 *
		 * Distinct from the STORE_KEY session (which is a full-cart snapshot
		 * with a 2h TTL). This bucket only stores the customer's identity
		 * fields (name, email, phone, address…) and persists for a year so a
		 * repeat buyer sees his coordinates pre-filled next visit.
		 *
		 * Scoped per form because different forms may reuse the same field
		 * key with different meaning.
		 */
		var MEMORY_KEY = 'p4all_form_customer_memory_' + formId;
		var MEMORY_TTL = 365 * 24 * 60 * 60 * 1000; // 1 year

		function readCustomerMemory() {
			try {
				var raw = window.localStorage.getItem(MEMORY_KEY);
				if (!raw) return null;
				var data = JSON.parse(raw);
				if (!data || !data.ts || (Date.now() - data.ts) > MEMORY_TTL) {
					window.localStorage.removeItem(MEMORY_KEY);
					return null;
				}
				return data;
			} catch (e) { return null; }
		}

		function syncCustomerMemory() {
			var opt = form.querySelector('input[name="p4all_remember_me"]');
			if (!opt) return;
			if (!opt.checked) {
				try { window.localStorage.removeItem(MEMORY_KEY); } catch (e) {}
				return;
			}
			try {
				var data = { ts: Date.now(), fields: {} };
				each(form.querySelectorAll('[name^="p4all_fields["]'), function (i) {
					// URL-injected fields (?casier=44) render as readonly text
					// inputs OR hidden inputs inside a `.p4all-field-locked`
					// wrapper. They are per-visit context (a locker number, a
					// tracking id) so persisting them across sessions would
					// leak the wrong value on the customer's next order. Skip
					// them entirely - the current visit's URL is the only
					// source of truth for those keys.
					if (i.readOnly) return;
					if (i.closest && i.closest('.p4all-field-locked')) return;
					if (i.type === 'checkbox' || i.type === 'radio') {
						if (i.checked) {
							if (data.fields[i.name] === undefined) data.fields[i.name] = [];
							if (Array.isArray(data.fields[i.name])) data.fields[i.name].push(i.value);
						}
					} else {
						data.fields[i.name] = i.value;
					}
				});
				window.localStorage.setItem(MEMORY_KEY, JSON.stringify(data));
			} catch (e) {}
		}

		function applyCustomerMemory() {
			var mem = readCustomerMemory();
			var opt = form.querySelector('input[name="p4all_remember_me"]');
			if (!mem) return;
			if (opt) opt.checked = true;
			if (!mem.fields) return;
			Object.keys(mem.fields).forEach(function (name) {
				var val = mem.fields[name];
				// STORE_KEY wins over MEMORY_KEY on a per-field basis : the
				// short-lived session cart already read into the input has
				// priority so an in-progress edit isn't wiped by a stale
				// memory value. Only fill empty inputs from memory.
				var inputs = form.querySelectorAll('[name="' + name + '"]');
				if (!inputs.length) return;
				each(inputs, function (i) {
					// Never overwrite a URL-injected (readonly / locked) field
					// with a stale memorised value — the URL param is the
					// source of truth for the current visit, and the field is
					// non-editable anyway.
					if (i.readOnly) return;
					if (i.closest && i.closest('.p4all-field-locked')) return;
					if (i.type === 'checkbox' || i.type === 'radio') {
						if (i.checked) return;
						var arr = Array.isArray(val) ? val : [val];
						if (arr.indexOf(i.value) !== -1) i.checked = true;
					} else if ((i.value || '') === '') {
						i.value = String(val == null ? '' : val);
					}
				});
			});
		}

		function applyStore(state) {
			if (!state) return;
			if (state.products) {
				Object.keys(state.products).forEach(function (pid) {
					var row = form.querySelector('.p4all-product[data-pid="' + pid + '"]');
					if (row) {
						var input = row.querySelector('.p4all-qty-input');
						if (input) input.value = String(parseInt(state.products[pid], 10) || 0);
					}
				});
			}
			if (state.fields) {
				Object.keys(state.fields).forEach(function (name) {
					var val = state.fields[name];
					var inputs = form.querySelectorAll('[name="' + name + '"]');
					if (!inputs.length) return;
					each(inputs, function (i) {
						// The URL param that lit up on this visit wins over
						// any older STORE snapshot for the same field key -
						// never overwrite a readonly / locked input.
						if (i.readOnly) return;
						if (i.closest && i.closest('.p4all-field-locked')) return;
						if (i.type === 'checkbox' || i.type === 'radio') {
							var arr = Array.isArray(val) ? val : [val];
							i.checked = arr.indexOf(i.value) !== -1;
						} else {
							i.value = String(val == null ? '' : val);
						}
					});
				});
			}
			if (state.delivery) {
				var d = form.querySelector('input[name="p4all_delivery_id"][value="' + state.delivery + '"]');
				if (d) d.checked = true;
			}
			if (state.payment) {
				var p = form.querySelector('input[name="p4all_payment_method"][value="' + state.payment + '"]');
				if (p) p.checked = true;
			}
			if (state.maxReached) maxReached = parseInt(state.maxReached, 10) || 1;
		}

		// The KYC step (age verification) has no tab of its own in the visible
		// step navigator — the merchant wants the customer to feel like they
		// are still on the « Coordonnées » tab while validating their age.
		// When the internal current step is `kycStep`, the nav highlights
		// `kycVisibleAs` (the customer step) instead. Falls back to the raw
		// step number when the attributes are missing (no KYC on this form).
		var kycStep       = parseInt(form.getAttribute('data-kyc-step')       || '0', 10) || 0;
		var kycVisibleAs  = parseInt(form.getAttribute('data-kyc-visible-as') || '0', 10) || 0;

		function showStep(n) {
			current = n;
			if (n > maxReached) maxReached = n;
			var isSummary = false;
			each(steps, function (s) {
				var sn = parseInt(s.getAttribute('data-step'), 10);
				var match = sn === n;
				s.hidden = !match;
				if (match && s.classList.contains('p4all-step-summary')) { isSummary = true; }
			});
			// Nav highlight : substitute the KYC step for its visible-as tab so
			// the customer sees « Coordonnées » lit up while the address form
			// has been replaced by the ID / selfie panel.
			var navActiveStep = (kycStep && n === kycStep) ? kycVisibleAs : n;
			each(stepNav, function (li) {
				var v = parseInt(li.getAttribute('data-step'), 10);
				li.classList.toggle('is-active', v === navActiveStep);
				li.classList.toggle('is-done',   v <  n && v !== navActiveStep);
				li.classList.toggle('is-clickable', v <= maxReached);
			});
			// Filter widget belongs to the products step (n === 1) — hide it
			// on every other step so the picker doesn't distract during the
			// customer / delivery / payment / summary flow.
			var filterBar = form.querySelector('.p4all-filters');
			if (filterBar) { filterBar.hidden = (n !== 1); }
			// Re-check every delivery-mode availability against the NPA typed
			// so far. The customer may have just edited their zip at step 2
			// then hit Suivant — refreshing here catches the moment they land
			// on the delivery step with a fresh value.
			if (typeof refreshDeliveryModeAvailability === 'function') {
				refreshDeliveryModeAvailability();
			}
			// Also refresh delivery labels : free_from_amount + rate_table
			// depend on the current cart subtotal / weight / quantity, which
			// may have changed since boot (e.g. shopper bumped a qty on
			// step 1 then hit Suivant). Refreshing on every step change is
			// cheap and keeps every price shown in sync.
			if (typeof refreshDeliveryLabels === 'function') {
				refreshDeliveryLabels();
			}
			if (isSummary) {
				renderSummary();
				// Show current rule violations right on the summary — the
				// merchant may have arrived here by walking Precedent/Suivant
				// without ever tripping the products-step banner.
				mirrorRuleErrorsToSummary();
			}
			writeStore();
			// Auto-scroll on step change removed at merchant's request : the
			// smooth-scroll was pulling the viewport away from the input the
			// customer had just interacted with when a cart-rule error surfaced.
		}

		/* Clickable step navigation — jump back (or forward up to maxReached). */
		each(stepNav, function (li) {
			li.addEventListener('click', function () {
				var v = parseInt(li.getAttribute('data-step'), 10);
				if (!v || v > maxReached) return;
				showStep(v);
			});
		});

		/* Step 1 — running total bar (excluded from the per-row loop below). */
		var totalRow   = form.querySelector('.p4all-product-total');
		var totalValue = totalRow ? totalRow.querySelector('.p4all-product-total-value') : null;
		// Read the effective per-unit price for a product row : the
		// recomputeCard() runtime in Frontend/Assets.php writes
		// `data-effective-price` on every card with variations OR add-ons
		// (sum of picked variations + picked per-unit add-ons, plus base
		// price for simple products). Falls back to the catalog base price
		// for pure simple products with no add-ons at all.
		function rowUnitPrice(row) {
			var eff = row.getAttribute('data-effective-price');
			if (eff !== null && eff !== '') {
				var f = parseFloat(eff);
				if (!isNaN(f)) { return f; }
			}
			var pid = row.getAttribute('data-pid');
			var p   = products[pid];
			return p ? (p.price || 0) : 0;
		}
		// One-off add-on fees (multiply_by_qty = false) are added ONCE to
		// the line total, not multiplied by qty. Zero when no such add-on
		// is picked, or when the row has no data-fixed-line-fee attribute
		// yet (initial render for cards without any add-on group).
		function rowFixedFee(row) {
			var f = parseFloat(row.getAttribute('data-fixed-line-fee'));
			return isNaN(f) ? 0 : f;
		}
		function refreshProductsTotal() {
			if (!totalValue) { return; }
			var sub = 0;
			var qty = 0;
			var hasSubscription    = false;
			var hasNonSubscription = false;
			var subInterval        = '';
			each(form.querySelectorAll('.p4all-product:not(.p4all-product-total)'), function (row) {
				var qInput = row.querySelector('.p4all-qty-input');
				if (!qInput) { return; }
				var q = parseInt(qInput.value, 10) || 0;
				if (q <= 0) { return; }
				qty += q;
				sub += q * rowUnitPrice(row) + rowFixedFee(row);
				if (row.getAttribute('data-type') === 'subscription') {
					hasSubscription = true;
					var picked = row.querySelector('.p4all-subscription-radio:checked');
					if (picked && subInterval === '') {
						subInterval = picked.getAttribute('data-interval') || '';
					}
				} else {
					hasNonSubscription = true;
				}
			});
			// « /interval » suffix below the running total when the cart is
			// 100 % subscription and shares a picked interval. Mirrors the
			// same rule used by the step-4 summary (renderSummary).
			var totalHtml = escapeHtml(money(sub));
			if (hasSubscription && !hasNonSubscription && subInterval) {
				var runningIntvLabels = {
					day: (I18N.subscription_per_day || '/day'),
					week: (I18N.subscription_per_week || '/week'),
					month: (I18N.subscription_per_month || '/month'),
					quarter: (I18N.subscription_per_quarter || '/quarter'),
					semester: (I18N.subscription_per_semester || '/semester'),
					year: (I18N.subscription_per_year || '/year')
				};
				var lbl = runningIntvLabels[subInterval];
				if (lbl) {
					totalHtml += '<div class="p4all-total-per" style="font-size:12px;color:#777;font-weight:normal;line-height:1;margin-top:2px;">'
						+ escapeHtml(lbl) + '</div>';
				}
			}
			totalValue.innerHTML = totalHtml;
			updateMinOrderError(sub);
			refreshPaymentSkip(sub, qty);
			syncSubscriptionCookie(hasSubscription);
		}

		/**
		 * Client-side filter for the payment-method picker : when the cart
		 * contains a subscription, non-Stripe methods stay visible but are
		 * greyed out + disabled, and Stripe is force-checked. When the last
		 * subscription is removed, everything is restored.
		 *
		 * The `p4all_cart_has_subscription` cookie previously written here is
		 * intentionally cleared on every call (any value in the merchant's
		 * jar from an older plugin build gets purged on the first form page
		 * load) — the cookie no longer feeds any server-side filter.
		 */
		function syncSubscriptionCookie(hasSub) {
			// Retire any legacy cookie from previous plugin builds so it can
			// never re-appear via a server-side filter or leak state across
			// pages. No new cookie is ever written.
			document.cookie = 'p4all_cart_has_subscription=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT; SameSite=Lax';

			// Payment-method picker : when the cart contains a subscription,
			// leave every method visible but grey out and disable non-Stripe
			// radios so the customer can't pick anything else. Stripe itself
			// stays enabled and gets force-checked. When the subscription is
			// removed from the cart, we restore every disabled radio.
			var methodsWrap = form.querySelector('.p4all-methods');
			if (!methodsWrap) { return; }
			var methods = methodsWrap.querySelectorAll('.p4all-method');
			var stripeInput = null;
			methods.forEach(function (m) {
				var key   = m.getAttribute('data-key') || '';
				var input = m.querySelector('input[type="radio"][name="p4all_payment_method"]');
				var isStripe = key === 'stripe';
				if (hasSub && !isStripe) {
					m.classList.add('is-sub-locked');
					m.style.opacity = '0.5';
					m.style.cursor  = 'not-allowed';
					if (input) {
						input.disabled = true;
						input.checked  = false;
					}
				} else {
					m.classList.remove('is-sub-locked');
					m.style.opacity = '';
					m.style.cursor  = '';
					if (input) { input.disabled = false; }
				}
				if (isStripe && input) { stripeInput = input; }
			});
			if (hasSub && stripeInput && !stripeInput.checked) {
				stripeInput.checked = true;
				stripeInput.dispatchEvent(new Event('change', { bubbles: true }));
			}
			// Hint bar above the picker so the shopper understands why the
			// other methods are locked. Removed when the cart no longer
			// contains a subscription. The id is suffixed with `formId` so
			// two pay4all_form shortcodes on the same page each get their
			// own hint node instead of racing over a single shared id.
			var hintId = 'p4all-methods-sub-hint-' + formId;
			var hint   = methodsWrap.parentNode.querySelector('#' + hintId);
			if (hasSub) {
				if (!hint) {
					hint = document.createElement('p');
					hint.id = hintId;
					hint.className = 'p4all-methods-sub-hint';
					hint.style.cssText = 'margin:0 0 10px;padding:8px 12px;background:#f0f6fc;border-left:3px solid #2271b1;font-size:13px;color:#1d2327;';
					hint.textContent = I18N.subscription_card_only
						|| 'Subscription in cart: recurring billing requires a bank card via Stripe.';
					methodsWrap.parentNode.insertBefore(hint, methodsWrap);
				}
			} else if (hint) {
				hint.parentNode.removeChild(hint);
			}
		}

		/* Hide (or show) the "Payment" step when the cart total drops to
		 * 0.- — the merchant offers free items / a promo code covers
		 * everything / etc. Piggybacks on the existing data-p4all-skip
		 * mechanism used by pay4all-age so nextVisibleStep() walks past
		 * the payment step automatically in both directions.
		 *
		 * Trigger : items in the cart AND subtotal is 0. Empty cart is
		 * NOT enough - the payment tab must remain visible while the
		 * customer is still choosing products, otherwise the step bar
		 * would flicker every time they add / remove the first item. */
		function refreshPaymentSkip(sub, qty) {
			var payStep = form.querySelector('.p4all-step-payment');
			if (!payStep) { return; } /* form with no payment step (e.g. free-only merchant) */
			var stepNum = payStep.getAttribute('data-step');
			var navLi   = stepNum ? form.querySelector('.p4all-steps [data-step="' + stepNum + '"]') : null;

			var shouldSkip = (qty > 0 && sub <= 0);
			if (shouldSkip) {
				payStep.setAttribute('data-p4all-skip', '1');
				if (navLi) { navLi.style.display = 'none'; }
				// Auto-check the first payment radio so the form
				// submission still carries a valid payment_method value —
				// the server-side validator rejects an empty method when
				// the form offers any, even though our zero-total
				// short-circuit in Submission::handle() bypasses the
				// gateway itself afterwards.
				var anyChecked  = form.querySelector('input[name="p4all_payment_method"]:checked');
				if (!anyChecked) {
					var firstRadio = payStep.querySelector('input[name="p4all_payment_method"]');
					if (firstRadio) { firstRadio.checked = true; }
				}
			} else {
				payStep.removeAttribute('data-p4all-skip');
				if (navLi) { navLi.style.display = ''; }
			}
		}

		/* Live minimum-order check. Reads the threshold + localised message
		 * from data-config (parsed as `cfg` at the top of this IIFE) so
		 * we don't need a second AJAX round-trip. The error box is shown
		 * as soon as the customer has picked at least one item but hasn't
		 * reached the merchant-defined minimum. It's hidden again once
		 * they add enough. Also gates the "Suivant" button on step 1. */
		function updateMinOrderError(sub) {
			var box = form.querySelector('.p4all-min-order-error');
			if (!box) { return false; }
			var minAmount = parseFloat(cfg.min_order_amount) || 0;
			var msg = (cfg.min_order_message || '').toString();
			// Skip entirely when the merchant disabled the check, or when
			// no product is selected yet (avoid nagging the customer as
			// soon as they open the form).
			if (minAmount <= 0 || !msg || sub <= 0 || sub + 0.0001 >= minAmount) {
				box.hidden = true;
				box.textContent = '';
				return false;
			}
			box.textContent = msg;
			box.hidden = false;
			return true;
		}

		/* Step 1 — products */
		each(form.querySelectorAll('.p4all-product:not(.p4all-product-total)'), function (row) {
			var input = row.querySelector('.p4all-qty-input');
			var minus = row.querySelector('.p4all-qty-minus');
			var plus  = row.querySelector('.p4all-qty-plus');
			var lt    = row.querySelector('.p4all-line-total');
			var pid   = row.getAttribute('data-pid');
			var p     = products[pid] || { price: 0, step: 1, min: 0, max: 0 };

			function clamp() {
				var v = parseInt(input.value, 10) || 0;
				if (v < 0) v = 0;
				// Snap up to the merchant's min qty ONLY when the customer
				// actually wants some of this product (v > 0). Leaving v = 0
				// alone lets the shopper simply skip the product ; forcing
				// min there would silently « add » it against their will.
				if (v > 0 && p.min > 0 && v < p.min) v = p.min;
				if (p.max > 0 && v > p.max) v = p.max;
				// Enforce the merchant's step : round DOWN to the nearest
				// multiple, but keep at least min when v > 0 (so a step
				// that would round to 0 doesn't strand the customer at 0).
				if (p.step > 1 && v > 0) {
					var stepped = Math.floor(v / p.step) * p.step;
					if (stepped <= 0) { stepped = p.step; }
					v = stepped;
					if (p.min > 0 && v < p.min) v = p.min;
					if (p.max > 0 && v > p.max) v = p.max;
				}
				input.value = String(v);
			}
			function update() {
				clamp();
				var q = parseInt(input.value, 10) || 0;
				// Use the effective per-unit price + any one-off fee (from
				// add-ons flagged multiply_by_qty = false) exposed by
				// recomputeCard(). Without this the line total ignores every
				// picked variation / add-on and shows only qty x base price.
				var unit = rowUnitPrice(row);
				var fixed = rowFixedFee(row);
				// Donation rows have no `.p4all-line-total` span (the picked
				// amount is the button, not a separate cell), so guard against
				// null here — otherwise the whole update() bails before
				// refreshProductsTotal() and the running total never moves.
				if (lt) {
					lt.textContent = q > 0 ? money(q * unit + fixed) : (lt.getAttribute('data-empty') || '—');
				}
				updateCatErrors();
				writeStore();
				refreshProductsTotal();
			}
			// The +/- buttons were removed from the template, but keep the
			// guards so the script stays compatible with older renders.
			if (minus) {
				minus.addEventListener('click', function () {
					var v = (parseInt(input.value, 10) || 0) - (p.step || 1);
					if (v < 0) v = 0;
					input.value = String(v);
					update();
				});
			}
			if (plus) {
				plus.addEventListener('click', function () {
					var v = (parseInt(input.value, 10) || 0) + (p.step || 1);
					input.value = String(v);
					update();
				});
			}
			input.addEventListener('input', update);
			// UX: when the input is focused and currently shows "0", clear
			// it so the customer doesn't have to first delete the zero
			// before typing — matters most on mobile where there's no
			// convenient select-all gesture. On blur, if the field is
			// empty, restore "0" so downstream math and clamp() stay
			// coherent.
			input.addEventListener('focus', function () {
				if (input.value === '0') { input.value = ''; }
			});
			input.addEventListener('blur', function () {
				if (input.value.trim() === '') {
					input.value = '0';
					update();
				}
			});
			update();
		});

		// Donation product wiring. Each `.p4all-donation` block owns:
		//   - a hidden `.p4all-qty-input` (name="p4all_products[pid]") toggled
		//     to 0/1 whenever the donor picks / unpicks an amount ;
		//   - a hidden `.p4all-donation-amount` (name="p4all_donation_amount[pid]")
		//     carrying the picked amount so the server can freeze it on the
		//     order line ;
		//   - one button per preset amount and, optionally, a « Custom amount »
		//     button that swaps into a number input on click.
		// The picked amount is mirrored to `data-effective-price` on the parent
		// row, which the existing rowUnitPrice() already reads — so donations
		// slot into the per-row update()/refreshProductsTotal()/renderSummary()
		// chain without a special path.
		each(form.querySelectorAll('.p4all-donation'), function (donation) {
			var row = donation.closest('.p4all-product');
			if (!row) { return; }
			var qty         = donation.querySelector('.p4all-qty-input');
			var amountInput = donation.querySelector('.p4all-donation-amount');
			var buttons     = donation.querySelectorAll('.p4all-donation-btn');
			var freeValue   = donation.querySelector('.p4all-donation-free-value');

			function applyAmount(amount) {
				row.setAttribute('data-effective-price', String(amount > 0 ? amount : 0));
				amountInput.value = amount > 0 ? String(amount) : '0';
				qty.value = amount > 0 ? '1' : '0';
				qty.dispatchEvent(new Event('input', { bubbles: true }));
			}

			buttons.forEach(function (btn) {
				btn.addEventListener('click', function (ev) {
					ev.preventDefault();
					buttons.forEach(function (b) { b.classList.remove('is-selected'); });
					btn.classList.add('is-selected');
					// Clicking a preset resets the free-amount input so the
					// merchant sees the amount actually picked, not a stale
					// value the donor typed before switching to a preset.
					if (freeValue) { freeValue.value = ''; }
					var amt = parseFloat(btn.getAttribute('data-amount')) || 0;
					applyAmount(amt);
				});
			});

			if (freeValue) {
				// Typing in the free-amount input takes over as the picked
				// amount and deselects every preset button. Clearing the
				// input (or typing 0) goes back to "nothing picked".
				freeValue.addEventListener('input', function () {
					var v = parseFloat((freeValue.value || '').replace(',', '.')) || 0;
					if (v > 0) {
						buttons.forEach(function (b) { b.classList.remove('is-selected'); });
					}
					applyAmount(v);
				});
			}

			// Initial pre-selection : if the merchant picked a default palier,
			// mirror it into data-effective-price so refreshProductsTotal()'s
			// first pass reflects the auto-selected amount.
			var pre = donation.querySelector('.p4all-donation-btn.is-selected');
			if (pre) {
				var preAmt = parseFloat(pre.getAttribute('data-amount')) || 0;
				if (preAmt > 0) {
					row.setAttribute('data-effective-price', String(preAmt));
				}
			}
		});

		// Gift-card product wiring. Amount-picking UX shared with donations
		// (preset tiers with re-click-to-deselect, OR free-amount input, OR
		// single fixed amount already known). Qty is fixed at 0/1 (same as
		// subscription) - the buyer commits to one card per checkout (one
		// recipient e-mail = one code issued).
		//
		// Sender / recipient / message fields are HTML5-required as soon as
		// the customer signals intent (amount picked OR any field typed) so
		// the browser blocks the step transition until they're filled and
		// recipient_email must be a valid e-mail (type=email).
		each(form.querySelectorAll('.p4all-giftcard'), function (gc) {
			var row = gc.closest('.p4all-product');
			if (!row) { return; }
			var amountInput = gc.querySelector('.p4all-giftcard-amount');
			var buttons     = gc.querySelectorAll('.p4all-giftcard-btn');
			var freeValue   = gc.querySelector('.p4all-giftcard-free-value');
			var qtyInput    = gc.querySelector('.p4all-qty-input');
			var mode        = gc.getAttribute('data-mode') || 'multiple';
			// Single-mode fixed amount lives on the initial value of the
			// hidden amount input (merchant-set at publish time).
			var singleFixedAmount = mode === 'single' && amountInput
				? (parseFloat(amountInput.value) || 0)
				: 0;
			var senderInput    = gc.querySelector('input[name*="[sender_name]"]');
			var nameInput      = gc.querySelector('input[name*="[recipient_name]"]');
			var emailInput     = gc.querySelector('input[name*="[recipient_email]"]');
			var textFields     = [ senderInput, nameInput, emailInput ].filter(function (x) { return !!x; });
			var messageInput   = gc.querySelector('textarea[name*="[message]"]');

			function setRequired(on) {
				textFields.forEach(function (el) {
					if (on) { el.setAttribute('required', 'required'); }
					else    { el.removeAttribute('required'); }
				});
			}

			function applyAmount(amount) {
				row.setAttribute('data-effective-price', String(amount > 0 ? amount : 0));
				if (amountInput) { amountInput.value = amount > 0 ? String(amount) : '0'; }
				if (qtyInput) {
					qtyInput.value = amount > 0 ? '1' : '0';
					qtyInput.dispatchEvent(new Event('input', { bubbles: true }));
				}
				setRequired(amount > 0);
			}

			function anyFieldTyped() {
				return textFields.some(function (el) { return (el.value || '').trim() !== ''; })
					|| (messageInput && (messageInput.value || '').trim() !== '');
			}

			// Tier buttons : click to select, re-click to deselect. Deselection
			// clears the amount and drops qty to 0 so the running total
			// forgets the card.
			buttons.forEach(function (btn) {
				btn.addEventListener('click', function (ev) {
					ev.preventDefault();
					var alreadySelected = btn.classList.contains('is-selected');
					buttons.forEach(function (b) { b.classList.remove('is-selected'); });
					if (freeValue) { freeValue.value = ''; }
					if (alreadySelected) {
						applyAmount(0);
					} else {
						btn.classList.add('is-selected');
						var amt = parseFloat(btn.getAttribute('data-amount')) || 0;
						applyAmount(amt);
					}
				});
			});

			if (freeValue) {
				freeValue.addEventListener('input', function () {
					var v = parseFloat((freeValue.value || '').replace(',', '.')) || 0;
					if (v > 0) {
						buttons.forEach(function (b) { b.classList.remove('is-selected'); });
					}
					applyAmount(v);
				});
			}

			// Modes without an explicit picker (single fixed / free-only with
			// no fields typed yet) : typing into ANY of the recipient fields
			// counts as « I want this card » so the row flips into the cart
			// with the merchant-set amount (single) or the current free-value
			// (free-only). Clearing every field drops it back out.
			function onFieldInput() {
				if (mode === 'single') {
					if (anyFieldTyped()) {
						applyAmount(singleFixedAmount);
					} else {
						applyAmount(0);
					}
					return;
				}
				// Multiple mode with a picked tier / free amount stays put ;
				// the fields are just being filled in. Only re-consider when
				// nothing is picked AND the free-value is empty (which means
				// we're in the « no amount yet » state).
				var pickedBtn = gc.querySelector('.p4all-giftcard-btn.is-selected');
				var freeVal   = freeValue ? (parseFloat((freeValue.value || '').replace(',', '.')) || 0) : 0;
				if (!pickedBtn && freeVal <= 0) {
					// Free-only mode with no free-value yet : typing in the
					// fields alone can't set an amount, so leave qty at 0.
					// The `required` still won't fire because there's no
					// picked amount either, so the customer sees the price
					// missing which is the right nudge.
					applyAmount(0);
				}
			}
			textFields.forEach(function (el) { el.addEventListener('input', onFieldInput); });
			if (messageInput) { messageInput.addEventListener('input', onFieldInput); }

			// Initial state : if the merchant pre-selected a tier in the
			// admin, treat it as picked. Single-mode carries the fixed amount
			// via singleFixedAmount but stays qty=0 until the customer
			// signals intent through the fields. This keeps the running total
			// honest on first render.
			var preBtn = gc.querySelector('.p4all-giftcard-btn.is-selected');
			if (preBtn) {
				var preAmt = parseFloat(preBtn.getAttribute('data-amount')) || 0;
				if (preAmt > 0) {
					applyAmount(preAmt);
				}
			} else {
				// Ensure qty starts at 0 for single / free-only modes even
				// though the hidden amount input carries the merchant value.
				applyAmount(0);
			}
		});

		// SUBSCRIPTION (TYPE_SUBSCRIPTION) : the customer picks one billing
		// interval (day / week / month / quarter / semester / year) per
		// product. The row's qty flips 0 -> 1 as soon as any interval is
		// picked ; its effective price mirrors the picked promo price so
		// refreshProductsTotal() bills the right amount without a special
		// per-type branch.
		//
		// Multiple subscription products can coexist in the same order.
		// Stripe requires every recurring line in a mode=subscription
		// Checkout Session to share the same interval, so once the customer
		// picks an interval on ONE subscription product we grey out every
		// non-matching interval on the OTHER subscription products (they
		// stay visible, but disabled + faded) so the mix is impossible from
		// the picker itself.
		var allSubBlocks = form.querySelectorAll('.p4all-subscription');

		/** Returns the currently-picked interval key, or '' if none picked. */
		function getPickedSubscriptionInterval() {
			for (var i = 0; i < allSubBlocks.length; i++) {
				var checked = allSubBlocks[i].querySelector('.p4all-subscription-radio:checked');
				if (checked) { return checked.getAttribute('data-interval') || ''; }
			}
			return '';
		}

		/**
		 * Locks / unlocks intervals across every subscription block to keep
		 * only the one currently picked reachable on the other products.
		 * When nothing is picked, every interval is unlocked.
		 */
		function refreshSubscriptionIntervalLocks() {
			var picked = getPickedSubscriptionInterval();
			each(allSubBlocks, function (block) {
				block.querySelectorAll('.p4all-subscription-radio').forEach(function (r) {
					var thisInterval = r.getAttribute('data-interval') || '';
					var plan = r.closest('.p4all-subscription-plan');
					var lock = picked !== '' && thisInterval !== picked;
					r.disabled = lock;
					if (plan) { plan.classList.toggle('is-interval-locked', lock); }
				});
			});
		}

		each(allSubBlocks, function (sub) {
			var row = sub.closest('.p4all-product');
			if (!row) { return; }
			var qty        = sub.querySelector('.p4all-subscription-qty');
			var priceInput = sub.querySelector('.p4all-subscription-price-input');
			var radios     = sub.querySelectorAll('.p4all-subscription-radio');

			function applyPick(price) {
				var v = price > 0 ? String(price) : '0';
				row.setAttribute('data-effective-price', v);
				if (priceInput) { priceInput.value = v; }
				if (qty) {
					qty.value = price > 0 ? '1' : '0';
					qty.dispatchEvent(new Event('input', { bubbles: true }));
				}
			}

			// Un-check on repeat click : radios don't naturally toggle off,
			// so we snapshot the previously-checked radio on mousedown (fires
			// BEFORE the browser flips `checked`) and clear it inside the
			// click handler when the SAME radio is picked again. Same trick
			// as the donation defaults' « click to unselect » behaviour.
			var lastCheckedRadio = sub.querySelector('.p4all-subscription-radio:checked');
			sub.addEventListener('mousedown', function (e) {
				var r = e.target.closest('.p4all-subscription-radio');
				if (!r) {
					var lbl = e.target.closest('.p4all-subscription-plan');
					if (lbl) { r = lbl.querySelector('.p4all-subscription-radio'); }
				}
				if (!r) { return; }
				lastCheckedRadio = r.checked ? r : null;
			});

			radios.forEach(function (r) {
				r.addEventListener('click', function () {
					if (lastCheckedRadio === r) {
						// Second click on the same interval -> deselect it.
						r.checked = false;
						lastCheckedRadio = null;
						applyPick(0);
						refreshSubscriptionIntervalLocks();
					}
				});
				r.addEventListener('change', function () {
					if (!r.checked) { return; }
					var p = parseFloat(r.getAttribute('data-price')) || 0;
					applyPick(p);
					lastCheckedRadio = r;
					refreshSubscriptionIntervalLocks();
				});
			});

			// Initial pre-selection : none by default (subscription requires
			// an explicit pick), but honour a checked=checked attribute if
			// a merchant hard-codes a default in a future template revision.
			var preRadio = sub.querySelector('.p4all-subscription-radio:checked');
			if (preRadio) {
				var preP = parseFloat(preRadio.getAttribute('data-price')) || 0;
				applyPick(preP);
				lastCheckedRadio = preRadio;
			}
		});

		// One initial pass so a merchant-hardcoded default pick propagates
		// its lock across the other subscription products on first render.
		refreshSubscriptionIntervalLocks();

		// TRAINING (TYPE_TRAINING) : the customer picks one date per module.
		// The row's qty flips 0 -> 1 only when EVERY module has a date picked.
		// When the merchant flagged the training as sequential, each module's
		// date must be strictly greater than the previous module's date, and
		// each subsequent <select>'s options are filtered accordingly.
		each(form.querySelectorAll('.p4all-training'), function (training) {
			var sequential = training.getAttribute('data-sequential') === '1';
			var qty        = training.querySelector('.p4all-training-qty');
			var modules    = Array.prototype.slice.call(training.querySelectorAll('.p4all-training-module'));
			if (modules.length === 0 || !qty) { return; }

			var selects = modules.map(function (mod) { return mod.querySelector('.p4all-training-module__select'); });

			function currentValues() {
				return selects.map(function (sel) { return sel ? sel.value : ''; });
			}

			function refilterSequential() {
				if (!sequential) { return; }
				// Walk selects left-to-right, tracking the latest picked date.
				// Options with a date <= that threshold are DISABLED (greyed
				// out) but stay visible so the customer sees why the choice
				// is constrained. Fully-booked slots stay disabled from the
				// server-side render (data-full="1") and must remain disabled
				// even when the sequential rule would otherwise leave them
				// pickable.
				var threshold = ''; // empty = no constraint
				for (var i = 0; i < selects.length; i++) {
					var sel = selects[i];
					if (!sel) { continue; }
					var options = Array.prototype.slice.call(sel.options);
					options.forEach(function (opt) {
						if (opt.value === '') { return; }
						var isFull  = opt.getAttribute('data-full') === '1';
						var blocked = threshold && opt.value <= threshold; // ISO YYYY-MM-DD lex compare = chrono
						// Never un-hide a full slot when relaxing the rule.
						opt.disabled = !!(isFull || blocked);
						// Kept visible in sequential mode ; only fully-booked
						// slots may carry the strike-through style set inline
						// at render time.
						opt.hidden = false;
					});
					if (sel.value && threshold && sel.value <= threshold) {
						sel.value = '';
					}
					if (sel.value) { threshold = sel.value; }
				}
			}

			function refreshQty() {
				refilterSequential();
				var values = currentValues();
				var allPicked = values.every(function (v) { return v !== ''; });
				var newQty = allPicked ? '1' : '0';
				if (qty.value !== newQty) {
					qty.value = newQty;
					qty.dispatchEvent(new Event('input', { bubbles: true }));
				}
			}

			selects.forEach(function (sel) {
				if (!sel) { return; }
				sel.addEventListener('change', refreshQty);
			});
			refreshQty();
		});

		// Sums quantities per term id for the given "cats" or "brands" key.
		// A product can be assigned to several categories (or brands), and the
		// same quantity counts against each — matches the server-side rule
		// engine in Pay4All\Pro\Domain\Category::qty_error(). Falls back to
		// the legacy singular field (`p.cat` / `p.brand`) so form pages
		// rendered before the Pro data-config bump still validate.
		function termTotals(key) {
			var totals   = {};
			var legacyKey = key === 'cats' ? 'cat' : 'brand';
			each(form.querySelectorAll('.p4all-product'), function (row) {
				var pid = row.getAttribute('data-pid');
				var p   = products[pid];
				if (!p) return;
				var q = parseInt(row.querySelector('.p4all-qty-input').value, 10) || 0;
				if (q <= 0) return;
				var ids = p[key];
				if (!Array.isArray(ids) || ids.length === 0) {
					if (p[legacyKey]) { ids = [p[legacyKey]]; }
					else              { return; }
				}
				ids.forEach(function (tid) {
					totals[tid] = (totals[tid] || 0) + q;
				});
			});
			return totals;
		}

		// Kept as `categoryTotals` for backward-compat with external code
		// that might have relied on the older name — matches the previous
		// signature (returns totals keyed by term id).
		function categoryTotals() { return termTotals('cats'); }

		// Applies a rule row (from the categories or brands map) to a
		// running total. Pushes zero or one error string into $errs. Also
		// records the error keyed by the rule id (term id) into $errByTerm
		// when provided, so the caller can mirror the same message inline
		// beside every product that belongs to the failing term.
		function ruleErrors(rules, totals, errs, errByTerm) {
			Object.keys(rules).forEach(function (rid) {
				var c = rules[rid];
				var q = totals[rid] || 0;
				if (q <= 0) return;
				var custom = c.message || '';
				var msg = '';
				switch (c.type) {
					case 'min':
						if (q < c.min) msg = custom || ('« ' + c.name + ' » : minimum ' + c.min + ' (actuel ' + q + ').');
						break;
					case 'max':
						if (c.max > 0 && q > c.max) msg = custom || ('« ' + c.name + ' » : maximum ' + c.max + '.');
						break;
					case 'multiple':
						if (c.multiple > 1 && (q % c.multiple) !== 0) msg = custom || ('« ' + c.name + ' » : par multiple de ' + c.multiple + '.');
						break;
					case 'min_multiple':
						if (q < c.min) msg = custom || ('« ' + c.name + ' » : minimum ' + c.min + '.');
						else if (c.multiple > 1 && (q % c.multiple) !== 0) msg = custom || ('« ' + c.name + ' » : par multiple de ' + c.multiple + '.');
						break;
					case 'exact':
						if (c.exact > 0 && q !== c.exact) msg = custom || ('« ' + c.name + ' » : commande de ' + c.exact + ' exactement.');
						break;
				}
				if (msg) {
					errs.push(msg);
					if (errByTerm) { errByTerm[rid] = msg; }
				}
			});
		}

		function updateCatErrors() {
			var box = form.querySelector('.p4all-cat-errors');
			if (!box) return [];
			var errs = [];
			// Track per-term error text (categories + brands share the same
			// term-id space in $errByCat / $errByBrand) so we can mirror the
			// message inline on every affected product row — the merchant
			// asked for a compact hint next to the products themselves in
			// addition to the summary at the bottom.
			var errByCat   = {};
			var errByBrand = {};
			ruleErrors(categories, termTotals('cats'),   errs, errByCat);
			ruleErrors(brands,     termTotals('brands'), errs, errByBrand);
			box.innerHTML = errs.length
				? '<ul>' + errs.map(function (e) { return '<li>' + escapeHtml(e) + '</li>'; }).join('') + '</ul>'
				: '';
			// Auto-scroll to the error banner removed at merchant's request :
			// the smooth-scroll to the bottom of the product list was pulling
			// the customer's viewport away from the qty input they were still
			// adjusting. The inline per-product hint injected below (next to
			// each affected qty input) already surfaces the violation in place.

			// Inline per-product hint : create/remove a small warning line
			// beneath the qty input of every product whose category or brand
			// is in error AND that the customer has already picked (qty > 0).
			// A product can belong to several failing terms — we show the
			// first message we hit so the hint stays short.
			each(form.querySelectorAll('.p4all-product:not(.p4all-product-total)'), function (row) {
				var pid = row.getAttribute('data-pid');
				var p   = products[pid];
				var existing = row.querySelector('.p4all-product-warn');
				var qInput = row.querySelector('.p4all-qty-input');
				var q = parseInt((qInput || {}).value, 10) || 0;
				var catMsg = '';
				if (p && q > 0) {
					var cats = Array.isArray(p.cats) ? p.cats : (p.cat ? [p.cat] : []);
					for (var i = 0; i < cats.length && !catMsg; i++) {
						if (errByCat[cats[i]]) { catMsg = errByCat[cats[i]]; }
					}
					if (!catMsg) {
						var brs = Array.isArray(p.brands) ? p.brands : (p.brand ? [p.brand] : []);
						for (var j = 0; j < brs.length && !catMsg; j++) {
							if (errByBrand[brs[j]]) { catMsg = errByBrand[brs[j]]; }
						}
					}
				}
				if (!catMsg) {
					if (existing) existing.parentNode.removeChild(existing);
					return;
				}
				if (existing) {
					if (existing.textContent !== catMsg) existing.textContent = catMsg;
					return;
				}
				var warn = document.createElement('div');
				warn.className = 'p4all-product-warn';
				warn.textContent = catMsg;
				// Anchor just below the qty column so the hint sits next to
				// the +/- input the customer just interacted with.
				var qty = row.querySelector('.p4all-qty');
				if (qty && qty.parentNode) {
					qty.parentNode.appendChild(warn);
				} else {
					row.appendChild(warn);
				}
			});

			return errs;
		}

		function escapeHtml(s) {
			return String(s).replace(/[&<>"']/g, function (c) {
				return { '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c];
			});
		}

		function subtotal() {
			var sub = 0;
			// Skip .p4all-product-total — it's the running-total footer row
			// at the bottom of step 1 and doesn't carry a qty input, so
			// row.querySelector('.p4all-qty-input') would return null and
			// throw a TypeError on .value.
			each(form.querySelectorAll('.p4all-product:not(.p4all-product-total)'), function (row) {
				var qInput = row.querySelector('.p4all-qty-input');
				if (!qInput) { return; }
				var q = parseInt(qInput.value, 10) || 0;
				if (q <= 0) { return; }
				// Same effective-price + fixed-fee model as refreshProductsTotal()
				// above : recomputeCard() in Frontend/Assets.php writes those two
				// attributes on every card with variations OR add-ons ; simple
				// products with no add-ons fall back to the catalog base price.
				sub += q * rowUnitPrice(row) + rowFixedFee(row);
			});
			return sub;
		}

		/* Cart-wide total ordered quantity — used by the rate-table delivery
		 * type when its basis is « quantity ». Sums every step-1 qty input. */
		function cartQuantity() {
			var total = 0;
			each(form.querySelectorAll('.p4all-product:not(.p4all-product-total)'), function (row) {
				var qInput = row.querySelector('.p4all-qty-input');
				if (!qInput) { return; }
				var q = parseInt(qInput.value, 10) || 0;
				if (q > 0) { total += q; }
			});
			return total;
		}

		/* Cart-wide total weight, expressed in the unit configured under
		 * Settings > Currency & weight. Aggregation mirrors Totals::items()
		 * server-side so the frontend rate-table preview matches what the
		 * order will actually be charged:
		 *   - per-line weight = (base + picked variations + per-unit addons) * qty
		 *   - plus fixed addon weight surcharges (multiply-weight = 0) added once
		 * Variable products emit data-base-weight="0" ; each picked variation
		 * contributes its own data-weight. Simple products carry the product
		 * meta on data-base-weight and have no variations, so the loop is
		 * uniform. */
		function cartWeight() {
			var total = 0;
			each(form.querySelectorAll('.p4all-product:not(.p4all-product-total)'), function (row) {
				var qInput = row.querySelector('.p4all-qty-input');
				if (!qInput) { return; }
				var q = parseInt(qInput.value, 10) || 0;
				if (q <= 0) { return; }
				var unitWeight = parseFloat(row.getAttribute('data-base-weight')) || 0;
				var fixedWeight = 0;
				// Picked variations : both the select-driven and the
				// button-driven UIs expose the same data-weight attribute.
				each(row.querySelectorAll('.p4all-variation-group'), function (g) {
					var sel = g.querySelector('.p4all-variation-select');
					if (sel) {
						var opt = sel.options[sel.selectedIndex];
						if (opt) { unitWeight += parseFloat(opt.getAttribute('data-weight')) || 0; }
					} else {
						each(g.querySelectorAll('.p4all-variation-btn input:checked'), function (inp) {
							unitWeight += parseFloat(inp.getAttribute('data-weight')) || 0;
						});
					}
				});
				// Add-ons : multiply-weight = 1 (default) inflates the per-unit
				// weight, = 0 is a fixed surcharge added once per line total.
				each(row.querySelectorAll('.p4all-addon-btn input:checked'), function (inp) {
					var w = parseFloat(inp.getAttribute('data-weight')) || 0;
					if (!w) { return; }
					if (inp.getAttribute('data-multiply-weight') === '0') { fixedWeight += w; }
					else { unitWeight += w; }
				});
				total += unitWeight * q + fixedWeight;
			});
			return total;
		}

		function chosenDelivery() {
			var input = form.querySelector('input[name="p4all_delivery_id"]:checked');
			return input ? parseInt(input.value, 10) : 0;
		}

		/* Pick the winning tier for a rate-table delivery. Tiers are sorted
		 * ascending by `from` server-side (DeliveryMethod::rate_tiers()) so we
		 * keep the last row whose `from` still holds. Returns 0 when the tier
		 * list is empty (merchant hasn't configured any yet) — same safe
		 * fallback as the server. `to` is informational (label rendering
		 * only) ; the winning rule is purely `from`. */
		function rateTablePrice(d, value) {
			var tiers = d && d.rate_tiers;
			if (!tiers || !tiers.length) { return 0; }
			var applied = parseFloat(tiers[0].price) || 0;
			for (var i = 0; i < tiers.length; i++) {
				if ((parseFloat(tiers[i].from) || 0) <= value) {
					applied = parseFloat(tiers[i].price) || 0;
				}
			}
			return applied;
		}

		/* Pick the cart-side value for a rate-table delivery based on the
		 * merchant's chosen basis. `amount` reuses the current subtotal.
		 * `quantity` reuses cartQuantity(). `weight` reuses cartWeight(). */
		function rateTableValue(d) {
			switch (d && d.rate_basis) {
				case 'amount':   return subtotal();
				case 'quantity': return cartQuantity();
				case 'weight':
				default:         return cartWeight();
			}
		}

		function deliveryPrice() {
			var id = chosenDelivery();
			if (!id || !deliveries[id]) return 0;
			var d = deliveries[id];
			switch (d.type) {
				case 'free':
				case 'pickup':
				case 'no_delivery':
					return 0;
				case 'free_from_amount':
					return (d.free_from > 0 && subtotal() >= d.free_from) ? 0 : (d.price || 0);
				case 'rate_table':
					return rateTablePrice(d, rateTableValue(d));
				case 'flat_rate':
				default:
					return d.price || 0;
			}
		}

		/* Step 3 — delivery: update labels based on subtotal */
		function refreshDeliveryLabels() {
			var sub = subtotal();
			each(form.querySelectorAll('.p4all-delivery'), function (label) {
				var id = parseInt(label.getAttribute('data-id'), 10);
				var d  = deliveries[id];
				if (!d) return;
				var span = label.querySelector('.p4all-delivery-price');
				var p = 0;
				if (d.type === 'free' || d.type === 'pickup') p = 0;
				else if (d.type === 'free_from_amount') p = (d.free_from > 0 && sub >= d.free_from) ? 0 : (d.price || 0);
				else if (d.type === 'rate_table') p = rateTablePrice(d, rateTableValue(d));
				else p = d.price || 0;
				span.textContent = p > 0 ? money(p) : '— ' + (p === 0 && (d.type === 'free' || (d.type === 'free_from_amount' && d.free_from > 0 && sub >= d.free_from)) ? 'gratuit' : '');
				span.textContent = p > 0 ? money(p) : ((d.type === 'pickup' || d.type === 'no_delivery') ? '' : (I18N.delivery_free || 'gratuit'));
			});
		}

		/* When the customer picks a delivery method, the available
		   payment methods change (one whitelist per delivery, defined
		   in the delivery edit screen). We hide payment <label>s whose
		   data-method isn't in the new whitelist, and re-pick the first
		   visible radio if the previously-checked one is now hidden. */
		function refreshAvailablePayments() {
			var checked = form.querySelector('input[name="p4all_delivery_id"]:checked');
			var did     = checked ? parseInt(checked.value, 10) : 0;
			var d       = did ? deliveries[did] : null;
			// No delivery picked (yet), or the form has no deliveries at all,
			// or the picked delivery has an empty / missing whitelist: reveal
			// every payment method so the customer can pick one straight away.
			// Interpreting an empty whitelist as "no restriction" matches what
			// merchants intuitively expect when they leave the picker empty on
			// the delivery edit screen.
			if (!d || !d.payment_methods || !Array.isArray(d.payment_methods) || d.payment_methods.length === 0) {
				each(form.querySelectorAll('.p4all-method'), function (label) {
					label.style.display = '';
				});
				return;
			}
			var allowed = d.payment_methods;
			// Reorder the payment-method <label>s in the DOM to match the
			// merchant's drag-drop order (`d.payment_methods` reflects the
			// delivery-mode admin picker exactly). Any label whose key is
			// not in `allowed` gets hidden but stays where it was. Nodes
			// re-appended to their existing parent are moved, not cloned.
			var methodsWrap = form.querySelector('.p4all-methods');
			if (methodsWrap) {
				allowed.forEach(function (key) {
					var lbl = methodsWrap.querySelector('.p4all-method[data-key="' + key + '"]');
					if (lbl) { methodsWrap.appendChild(lbl); }
				});
			}
			var firstVisibleRadio = null;
			each(form.querySelectorAll('.p4all-method'), function (label) {
				var m = label.getAttribute('data-key');
				var ok = allowed.indexOf(m) !== -1;
				label.style.display = ok ? '' : 'none';
				if (ok && !firstVisibleRadio) {
					firstVisibleRadio = label.querySelector('input[name="p4all_payment_method"]');
				}
			});
			// If the previously-selected payment is now hidden, snap to
			// the first visible one so the customer never submits with a
			// disallowed selection.
			var currentChecked = form.querySelector('input[name="p4all_payment_method"]:checked');
			if (currentChecked) {
				var label = currentChecked.closest('.p4all-method');
				if (label && label.style.display === 'none' && firstVisibleRadio) {
					firstVisibleRadio.checked = true;
				}
			} else if (firstVisibleRadio) {
				firstVisibleRadio.checked = true;
			}
		}

		each(form.querySelectorAll('input[name="p4all_delivery_id"]'), function (r) {
			r.addEventListener('change', function () { refreshDeliveryLabels(); refreshAvailablePayments(); refreshDeliverySlotPicker(); writeStore(); });
		});

		/* Re-evaluates every delivery mode against the customer's current NPA.
		 * Since 2.7 the location filter is INDEPENDENT of slot booking : each
		 * .p4all-delivery <label> now carries its own data-location-filter +
		 * data-allowed-npas attributes emitted by the shortcode template.
		 * Modes whose per-mode allow-list rejects the zip get grayed out +
		 * tagged with the « nous ne livrons pas à cette adresse » message ;
		 * the underlying radio is disabled so the customer can't pick it.
		 * If the currently checked mode gets disabled, we auto-pick the first
		 * still-available fallback so the picker + labels stay coherent.
		 * Runs on load, on any NPA change, on any delivery-mode change and
		 * every step transition. */

		// Flag flipped to true once the customer successfully clicks « Suivant »
		// on step 2 (coordonnées). Only then does a later address edit trigger
		// the delivery + payment reset - avoids clearing picks the customer
		// hasn't made yet, and avoids fighting the initial auto-select on load.
		var __wentPastStep2 = false;
		// Wildcard-aware match : merchant patterns may contain « * » as a
		// single-char wildcard so « 20** » covers 2000-2099, « 1*00 »
		// covers 1000/1100/…/1900. Mirrors DeliveryMethod::zip_matches_any()
		// on the server so the customer's visible availability + the
		// server's accept/reject verdict never disagree.
		function zipMatchesAny (zip, patterns) {
			zip = String(zip || '').trim().toUpperCase();
			if (!zip) { return false; }
			for (var i = 0; i < patterns.length; i++) {
				var p = String(patterns[i]);
				if (p.indexOf('*') === -1) {
					if (zip === p) { return true; }
					continue;
				}
				// Escape regex specials except « * », then swap « * » for
				// a single-char wildcard « . ». Anchored to reject partial
				// matches (e.g. « 20** » must not accept « 200 »).
				var escaped = p.replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.');
				try {
					if (new RegExp('^' + escaped + '$', 'i').test(zip)) { return true; }
				} catch (_) {}
			}
			return false;
		}

		// Reads the customer's ISO-3166-1 alpha-2 country pick from the
		// `country` field (a <select> emitted by shortcode.php). Returns
		// uppercase, or '' when the field is absent / empty.
		function readCustomerCountry () {
			var sel = form.querySelector('select[name="p4all_fields[country]"]');
			if (!sel) { return ''; }
			return String(sel.value || '').trim().toUpperCase();
		}

		function refreshDeliveryModeAvailability () {
			var zip     = (typeof readCustomerNpa === 'function') ? readCustomerNpa() : '';
			var country = readCustomerCountry();
			var msg = (I18N.slot_delivery_unavailable || 'Nous ne livrons pas à cette adresse.');
			var checkedReplaced = false;
			var visibleCount    = 0;
			var totalCount      = 0;
			each(form.querySelectorAll('.p4all-delivery'), function (lbl) { totalCount++; });
			each(form.querySelectorAll('.p4all-delivery'), function (lbl) {
				var hasLocFilter = lbl.getAttribute('data-location-filter') === '1';
				var hasCouFilter = lbl.getAttribute('data-country-filter')  === '1';
				var radio  = lbl.querySelector('input[type=radio][name="p4all_delivery_id"]');
				var errEl  = lbl.querySelector('.p4all-delivery-unavailable');
				var ko     = false;
				if (hasLocFilter) {
					var raw = lbl.getAttribute('data-allowed-npas') || '[]';
					var npas = [];
					try { npas = JSON.parse(raw); } catch (_) {}
					if (!Array.isArray(npas)) { npas = []; }
					npas = npas.map(function (n) { return String(n).trim().toUpperCase(); });
					// No zip typed yet → don't gray anything, let the
					// customer enter one at step 2. Empty allow-list =
					// merchant convention « no restriction » (mode visible
					// everywhere) so we ALSO leave it alone.
					if (npas.length > 0 && zip !== '' && !zipMatchesAny(zip, npas)) {
						ko = true;
					}
				}
				if (!ko && hasCouFilter) {
					var rawC = lbl.getAttribute('data-allowed-countries') || '[]';
					var cous = [];
					try { cous = JSON.parse(rawC); } catch (_) {}
					if (!Array.isArray(cous)) { cous = []; }
					cous = cous.map(function (c) { return String(c).trim().toUpperCase(); });
					// Same "no restriction" convention as NPAs : empty list
					// under the flag means "visible everywhere". Countries
					// are ISO2 strings so a strict indexOf is enough - no
					// wildcard support (unlike NPAs).
					if (cous.length > 0 && country !== '' && cous.indexOf(country) === -1) {
						ko = true;
					}
				}
				if (ko) {
					// Full hide (not gray-out) : merchant request — the
					// mode should disappear entirely for shoppers whose
					// NPA isn't covered. The class + message stay for a11y
					// / debugging even though `hidden` short-circuits their
					// visual effect.
					lbl.classList.add('is-unavailable');
					lbl.hidden = true;
					if (radio) {
						if (radio.checked) { radio.checked = false; checkedReplaced = true; }
						radio.disabled = true;
					}
					if (errEl) { errEl.textContent = msg; errEl.hidden = false; }
				} else {
					lbl.classList.remove('is-unavailable');
					lbl.hidden = false;
					if (radio) { radio.disabled = false; }
					if (errEl) { errEl.textContent = ''; errEl.hidden = true; }
					visibleCount++;
				}
			});

			// -------------------------------------------------------------
			// « No delivery available in your region » banner + Next-button
			// lockdown. Fires only when the whole list is gone AND there was
			// something to filter to begin with (empty delivery config keeps
			// the flow open like before).
			// -------------------------------------------------------------
			var wrap = form.querySelector('.p4all-deliveries');
			if (wrap) {
				var banner = wrap.querySelector('.p4all-deliveries-empty');
				if (!banner) {
					banner = document.createElement('div');
					banner.className = 'p4all-deliveries-empty';
					banner.setAttribute('role', 'alert');
					banner.style.margin = '10px 0';
					banner.style.padding = '10px 12px';
					banner.style.background = '#fff8e5';
					banner.style.borderLeft = '4px solid #f0b849';
					banner.style.color = '#8a5a00';
					banner.style.fontSize = '14px';
					banner.style.lineHeight = '1.4';
					banner.hidden = true;
					wrap.insertBefore(banner, wrap.firstChild);
				}
				var allHidden = totalCount > 0 && visibleCount === 0;
				if (allHidden) {
					banner.textContent = I18N.no_delivery_here
						|| 'Nous ne livrons pas à cette adresse. Modifiez votre code postal ou votre pays pour voir les modes de livraison disponibles.';
					banner.hidden = false;
				} else {
					banner.hidden = true;
				}
				// Disable the « Suivant » button of the SAME step so the
				// customer can't advance without a valid delivery mode.
				var stepHost = wrap.closest('.p4all-step');
				var nextBtn  = stepHost ? stepHost.querySelector('.p4all-next') : null;
				if (nextBtn) {
					if (allHidden) {
						nextBtn.disabled = true;
						nextBtn.setAttribute('aria-disabled', 'true');
						nextBtn.classList.add('is-blocked');
					} else {
						nextBtn.disabled = false;
						nextBtn.removeAttribute('aria-disabled');
						nextBtn.classList.remove('is-blocked');
					}
				}
			}

			if (checkedReplaced) {
				var fallback = form.querySelector('.p4all-delivery:not([hidden]) input[type=radio][name="p4all_delivery_id"]');
				if (fallback) { fallback.checked = true; }
				refreshDeliveryLabels();
				refreshAvailablePayments();
				refreshDeliverySlotPicker();
				writeStore();
			}

			// -------------------------------------------------------------
			// Auto-select the first eligible mode when nothing is currently
			// checked - fixes the case where the customer keys their address
			// AFTER landing on the delivery step and would otherwise stay
			// with an empty selection (which hides the date/time picker).
			// -------------------------------------------------------------
			if (visibleCount > 0) {
				var currentlyChecked = form.querySelector(
					'.p4all-delivery:not([hidden]) input[type=radio][name="p4all_delivery_id"]:checked'
				);
				if (!currentlyChecked) {
					var firstVisible = form.querySelector(
						'.p4all-delivery:not([hidden]) input[type=radio][name="p4all_delivery_id"]:not(:disabled)'
					);
					if (firstVisible) {
						firstVisible.checked = true;
						// Dispatch a real change event so downstream listeners
						// (labels refresh, payment gate, slot picker open)
						// react as if the customer had clicked the radio.
						firstVisible.dispatchEvent(new Event('change', { bubbles: true }));
					}
				}
			}
		}
		// Re-check availability every time the NPA input changes at step 2.
		// Same tolerant lookup as readCustomerNpa() — see the comment there
		// for the fallback rationale (id → role → legacy key → name-pattern).
		// The former `#pay4allshop_npa` shorthand is gone : the template
		// now suffixes the id with the form_id (« pay4allshop_npa_<id> »)
		// so several pay4all_form shortcodes on the same page keep valid
		// HTML. `data-purpose="npa"` is always emitted alongside and is a
		// stable, per-form-scope hook.
		var __npaInputs = form.querySelectorAll(
			'input[data-purpose="npa"],'
			+ 'input[name="p4all_fields[zip]"],'
			+ 'input[name^="p4all_fields[npa" i],'
			+ 'input[name*="postal" i],'
			+ 'input[name*="zip" i]'
		);
		each(__npaInputs, function (i) {
			i.addEventListener('input',  refreshDeliveryModeAvailability);
			i.addEventListener('change', refreshDeliveryModeAvailability);
		});
		// Same wiring for the country picker : any change re-evaluates
		// which delivery modes are still eligible.
		var __countryPicker = form.querySelector('select[name="p4all_fields[country]"]');
		if (__countryPicker) {
			__countryPicker.addEventListener('change', refreshDeliveryModeAvailability);
		}

		// -----------------------------------------------------------------
		// « Address changed after picking a delivery + payment » reset flow.
		// When the customer has already advanced past the coordonnées step,
		// coming back and editing an address-critical field (street, NPA,
		// city or country) invalidates their previous delivery + payment
		// choices : they must re-visit those steps and re-pick actively
		// rather than jumping straight to the confirmation step with a
		// potentially-wrong shipping / payment combo.
		//
		// Wired AFTER the existing NPA / country listeners above so any
		// auto-select fired by refreshDeliveryModeAvailability() (see the
		// « auto-pick first eligible » block inside it) is undone in the
		// same event tick.
		// -----------------------------------------------------------------
		function resetDeliveryPaymentOnStep2AddressChange () {
			if ( ! __wentPastStep2 ) { return; }
			each( form.querySelectorAll( 'input[name="p4all_delivery_id"]' ), function ( r ) {
				r.checked = false;
			} );
			each( form.querySelectorAll( 'input[name="p4all_payment_id"]' ), function ( r ) {
				r.checked = false;
			} );
			// Rewind the step-bar cursor so Livraison / Paiement / Validation
			// stop being clickable via the top navigation. `maxReached`
			// drives the .is-clickable class in showStep() ; setting it back
			// to the CURRENT step (2 = Coordonnées) forces the customer to
			// re-advance via the Suivant button through every downstream
			// step, re-picking a valid delivery and payment along the way.
			if ( current < maxReached ) { maxReached = current; }
			// Re-flip the « past step 2 » flag so a second edit doesn't
			// re-fire the reset needlessly (harmless, but avoids churn).
			// It's re-armed the next time the customer clicks Suivant on
			// step 2 successfully.
			__wentPastStep2 = false;
			// Push the cleared state through every downstream renderer so
			// the summary panel, the payment gate, the slot picker and the
			// step navigation all reflect the reset. Missing-function guards
			// keep this safe against hot-reloads / partial builds.
			if ( typeof refreshDeliveryLabels    === 'function' ) { refreshDeliveryLabels(); }
			if ( typeof refreshAvailablePayments === 'function' ) { refreshAvailablePayments(); }
			if ( typeof refreshDeliverySlotPicker === 'function' ) { refreshDeliverySlotPicker(); }
			if ( typeof showStep                  === 'function' ) { showStep( current ); }
			if ( typeof writeStore                === 'function' ) { writeStore(); }
		}
		var __step2ResetFields = form.querySelectorAll(
			'input[name="p4all_fields[address]"],'
			+ 'input[name="p4all_fields[city]"],'
			+ 'input[data-purpose="npa"],'
			+ 'input[name="p4all_fields[zip]"],'
			+ 'input[name^="p4all_fields[npa" i],'
			+ 'select[name="p4all_fields[country]"]'
		);
		each( __step2ResetFields, function ( el ) {
			el.addEventListener( 'change', resetDeliveryPaymentOnStep2AddressChange );
			if ( el.tagName === 'INPUT' ) {
				el.addEventListener( 'input', resetDeliveryPaymentOnStep2AddressChange );
			}
		} );

		/* ---------------- Slot booking picker (Livraison à certains lieux/heures)
		 *
		 * Each slot-booking delivery mode now embeds its OWN picker inside
		 * the .p4all-delivery <label> so the date + time inputs visually
		 * belong to the mode they qualify. Only the CURRENTLY CHECKED mode's
		 * picker is visible + enabled ; every other picker keeps its inputs
		 * `disabled` so the browser doesn't submit their values, guaranteeing
		 * PHP always receives exactly one date + time (or none).
		 *
		 * Config JSON is duplicated across every picker (all identical, built
		 * by DeliveryMethod::slot_booking_config()). We grab it from the
		 * first picker on init and cache at module scope — the payload is
		 * global to the whole form so no per-mode divergence to worry about.
		 */
		var slotCfg  = null;
		var __firstPicker = form.querySelector('.p4all-delivery-slot');
		if (__firstPicker) {
			try { slotCfg = JSON.parse(__firstPicker.getAttribute('data-config') || 'null'); } catch (_) {}
			if (!slotCfg || typeof slotCfg !== 'object') { slotCfg = { interval: 30, days: {}, holidays: [] }; }
			// Since 2.7 the NPA allow-list is per-delivery-mode (emitted as
			// data-allowed-npas on each .p4all-delivery label) so slotCfg
			// no longer carries `npas` — consumers read it from the label.
		}
		var DAY_CODES = [ 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' ]; // JS getDay() index

		function activeSlotBox () {
			var checked = form.querySelector('input[name="p4all_delivery_id"]:checked');
			if (!checked) { return null; }
			var lbl = checked.closest('.p4all-delivery');
			return lbl ? lbl.querySelector('.p4all-delivery-slot') : null;
		}
		function activeSlotDate ()  { var b = activeSlotBox(); return b ? b.querySelector('input[name="p4all_delivery_slot_date"]') : null; }
		function activeSlotTime ()  { var b = activeSlotBox(); return b ? b.querySelector('select[name="p4all_delivery_slot_time"]') : null; }
		function activeSlotError () { var b = activeSlotBox(); return b ? b.querySelector('.p4all-delivery-slot-error') : null; }

		function currentDeliverySlotBooking () {
			var checked = form.querySelector('input[name="p4all_delivery_id"]:checked');
			if (!checked) { return false; }
			var lbl = checked.closest('.p4all-delivery');
			return lbl && lbl.getAttribute('data-slot-booking') === '1';
		}
		function setSlotError (msg) {
			var errEl = activeSlotError();
			if (!errEl) { return; }
			if (msg) { errEl.textContent = msg; errEl.hidden = false; }
			else { errEl.textContent = ''; errEl.hidden = true; }
		}
		function padHM (h, m) {
			return ('0' + h).slice(-2) + ':' + ('0' + m).slice(-2);
		}
		function generateSlots (dayRow, interval) {
			// Walks every configured tranche horaire for the day, emitting
			// one option every N minutes. Empty when the day is closed OR
			// no slot fits (e.g. 08:00-08:15 with interval=30).
			var out = [];
			if (!dayRow || dayRow.closed || !Array.isArray(dayRow.slots)) { return out; }
			dayRow.slots.forEach(function (s) {
				var sm = /^(\d{2}):(\d{2})$/.exec(s.start || '');
				var em = /^(\d{2}):(\d{2})$/.exec(s.end   || '');
				if (!sm || !em) { return; }
				var cur = (+sm[1]) * 60 + (+sm[2]);
				var end = (+em[1]) * 60 + (+em[2]);
				while (cur < end) {
					out.push(padHM(Math.floor(cur / 60), cur % 60));
					cur += interval;
				}
			});
			return out;
		}
		// Earliest allowed pick = now + lead_minutes (from the global
		// settings, exposed by DeliveryMethod::slot_booking_config()).
		// Returned as a Date instance so we can slice « day » vs « time »
		// separately.
		function leadMinutes () {
			if (slotCfg && typeof slotCfg.lead_minutes === 'number') { return slotCfg.lead_minutes; }
			// A browser holding a cached copy of this file from before the
			// setting moved to minutes still receives lead_hours.
			if (slotCfg && typeof slotCfg.lead_hours === 'number') { return slotCfg.lead_hours * 60; }
			return 60;
		}
		function earliestPickDate () {
			return new Date(Date.now() + leadMinutes() * 60 * 1000);
		}
		function isoYMD (d) {
			var y = d.getFullYear();
			var m = ('0' + (d.getMonth() + 1)).slice(-2);
			var da = ('0' + d.getDate()).slice(-2);
			return y + '-' + m + '-' + da;
		}
		// ---- Custom inline month calendar --------------------------------
		// Native <input type=date> can't visually disable specific dates so
		// we render our own simple month grid : each cell shows a day, cells
		// that fall on a closed day-of-week / holiday / before the lead-time
		// horizon are marked disabled and can't be clicked. Selection writes
		// the ISO date into the hidden `p4all_delivery_slot_date` input +
		// dispatches a « change » event so the existing rebuildSlotTimes()
		// pipeline fires unchanged.
		var CAL_MONTH_NAMES = [ 'Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre' ];
		var CAL_DOW_NAMES   = [ 'Lu','Ma','Me','Je','Ve','Sa','Di' ]; // week starts Monday
		// Reindex JS getDay() (0=Sun) → our Mon-first array (0=Mon).
		function dowMondayFirst (jsDay) { return (jsDay + 6) % 7; }
		function isoOfDate (d)          { return isoYMD(d); }
		function isDayClosedForIso (iso) {
			var d = new Date(iso + 'T00:00:00');
			var code = DAY_CODES[d.getDay()];
			var row  = slotCfg && slotCfg.days && slotCfg.days[code];
			if (!row) { return true; }
			if (row.closed) { return true; }
			return !row.slots || row.slots.length === 0;
		}
		function isHolidayIso (iso) {
			return !!(slotCfg && Array.isArray(slotCfg.holidays) && slotCfg.holidays.indexOf(iso) !== -1);
		}
		function isBeforeLead (iso) {
			return iso < isoYMD(earliestPickDate());
		}
		function firstValidDate () {
			// Start from earliest allowed day + walk forward up to 366 days
			// looking for an open day that isn't a holiday. Caps at 1 year
			// so a merchant who forgot to configure any open day doesn't
			// send us into an infinite loop.
			var cursor = earliestPickDate();
			cursor.setHours(0, 0, 0, 0);
			for (var i = 0; i < 366; i++) {
				var iso = isoOfDate(cursor);
				if (!isDayClosedForIso(iso) && !isHolidayIso(iso)) { return iso; }
				cursor.setDate(cursor.getDate() + 1);
			}
			return '';
		}
		function renderCalendarInto (host, viewYear, viewMonth, selectedIso) {
			// viewMonth = 0..11. Builds a 7-column table with the month's
			// day cells, greying out disabled days. Header carries prev/next
			// month buttons + the month title.
			host.innerHTML = '';
			var hdr = document.createElement('div');
			hdr.className = 'p4all-slot-cal-header';
			var prev = document.createElement('button');
			prev.type = 'button';
			prev.className = 'p4all-slot-cal-nav';
			prev.setAttribute('aria-label', (I18N.slot_cal_prev || 'Mois précédent'));
			prev.textContent = '‹';
			var title = document.createElement('span');
			title.className = 'p4all-slot-cal-title';
			title.textContent = (I18N.slot_cal_months || CAL_MONTH_NAMES)[viewMonth] + ' ' + viewYear;
			var next = document.createElement('button');
			next.type = 'button';
			next.className = 'p4all-slot-cal-nav';
			next.setAttribute('aria-label', (I18N.slot_cal_next || 'Mois suivant'));
			next.textContent = '›';
			hdr.appendChild(prev); hdr.appendChild(title); hdr.appendChild(next);
			host.appendChild(hdr);

			var dowRow = document.createElement('div');
			dowRow.className = 'p4all-slot-cal-dow';
			(I18N.slot_cal_dow || CAL_DOW_NAMES).forEach(function (n) {
				var c = document.createElement('span'); c.textContent = n; dowRow.appendChild(c);
			});
			host.appendChild(dowRow);

			var grid = document.createElement('div');
			grid.className = 'p4all-slot-cal-grid';
			var first  = new Date(viewYear, viewMonth, 1);
			var offset = dowMondayFirst(first.getDay());
			var last   = new Date(viewYear, viewMonth + 1, 0).getDate();
			// Leading blanks
			for (var b = 0; b < offset; b++) {
				var pad = document.createElement('span');
				pad.className = 'p4all-slot-cal-pad';
				grid.appendChild(pad);
			}
			var todayIso = isoOfDate(new Date());
			for (var day = 1; day <= last; day++) {
				var d = new Date(viewYear, viewMonth, day);
				var iso = isoOfDate(d);
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'p4all-slot-cal-day';
				btn.textContent = String(day);
				btn.setAttribute('data-iso', iso);
				var disabled = isBeforeLead(iso) || isDayClosedForIso(iso) || isHolidayIso(iso);
				if (disabled) {
					btn.disabled = true;
					btn.classList.add('is-disabled');
					if (isHolidayIso(iso)) { btn.classList.add('is-holiday'); btn.title = (I18N.slot_holiday || 'Ce jour est férié / en vacances.'); }
					else if (isDayClosedForIso(iso)) { btn.classList.add('is-closed'); btn.title = (I18N.slot_closed || 'Aucune tranche horaire disponible pour ce jour.'); }
					else { btn.title = (I18N.slot_lead_time || ''); }
				}
				if (iso === todayIso)     { btn.classList.add('is-today'); }
				if (iso === selectedIso)  { btn.classList.add('is-selected'); }
				grid.appendChild(btn);
			}
			host.appendChild(grid);

			// Wire navigation. Prev/Next never cross an entire year — clamp
			// so the picker doesn't wander off looking for open days that
			// aren't there.
			prev.addEventListener('click', function (e) {
				e.stopPropagation();
				var m = viewMonth - 1, y = viewYear;
				if (m < 0) { m = 11; y = viewYear - 1; }
				renderCalendarInto(host, y, m, selectedIso);
			});
			next.addEventListener('click', function (e) {
				e.stopPropagation();
				var m = viewMonth + 1, y = viewYear;
				if (m > 11) { m = 0; y = viewYear + 1; }
				renderCalendarInto(host, y, m, selectedIso);
			});
			grid.addEventListener('click', function (e) {
				var btn = e.target && e.target.closest ? e.target.closest('.p4all-slot-cal-day') : null;
				if (!btn || btn.disabled) { return; }
				var iso = btn.getAttribute('data-iso');
				if (!iso) { return; }
				// Update hidden input, refresh the trigger button label + close
				// the popup. Dispatch « change » so the existing pipeline
				// (rebuildSlotTimes + writeStore) runs unchanged.
				var box = activeSlotBox();
				if (!box) { return; }
				var hidden = box.querySelector('.p4all-slot-date-hidden');
				if (!hidden) { return; }
				hidden.value = iso;
				try { hidden.dispatchEvent(new Event('change', { bubbles: true })); } catch (_) {}
				refreshTriggerLabel(box);
				closeCalendarPopup(box);
			});
		}
		// Reformat an ISO date « YYYY-MM-DD » into « DD.MM.YYYY » for the
		// human-facing trigger button label. Returns the placeholder text
		// (« Choose a date ») when no date has been picked yet.
		function formatDateLabel (iso) {
			if (!iso) { return (I18N.slot_pick_date || 'Choisir une date'); }
			var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
			return m ? (m[3] + '.' + m[2] + '.' + m[1]) : iso;
		}
		function refreshTriggerLabel (box) {
			if (!box) { return; }
			var hidden  = box.querySelector('.p4all-slot-date-hidden');
			var trigger = box.querySelector('.p4all-slot-date-trigger .p4all-slot-date-label');
			if (hidden && trigger) { trigger.textContent = formatDateLabel(hidden.value); }
		}
		function closeCalendarPopup (box) {
			if (!box) { return; }
			var popup = box.querySelector('.p4all-slot-cal-popup');
			var btn   = box.querySelector('.p4all-slot-date-trigger');
			if (popup) { popup.hidden = true; }
			if (btn)   { btn.setAttribute('aria-expanded', 'false'); }
		}
		function openCalendarPopup (box) {
			if (!box) { return; }
			var popup  = box.querySelector('.p4all-slot-cal-popup');
			var btn    = box.querySelector('.p4all-slot-date-trigger');
			var hidden = box.querySelector('.p4all-slot-date-hidden');
			var calHost = box.querySelector('.p4all-slot-cal');
			if (!popup || !calHost) { return; }
			var iso = (hidden && hidden.value) ? hidden.value : (firstValidDate() || isoYMD(earliestPickDate()));
			var d   = new Date(iso + 'T00:00:00');
			renderCalendarInto(calHost, d.getFullYear(), d.getMonth(), hidden ? hidden.value : '');
			popup.hidden = false;
			if (btn) { btn.setAttribute('aria-expanded', 'true'); }
		}
		function refreshDeliverySlotPicker () {
			// Sweep every picker in the form : hide + disable inputs so
			// non-checked modes don't submit stale values. Only the checked
			// mode's picker (if slot-booking) becomes visible + enabled.
			each(form.querySelectorAll('.p4all-delivery-slot'), function (box) {
				box.hidden = true;
				each(box.querySelectorAll('input,select,textarea'), function (i) { i.disabled = true; });
			});
			if (!currentDeliverySlotBooking()) { return; }
			var box = activeSlotBox();
			if (!box) { return; }
			box.hidden = false;
			each(box.querySelectorAll('input,select,textarea,button'), function (i) { i.disabled = false; });
			// Pre-fill the hidden date input backing the custom calendar
			// with the first valid date (respects lead time, closed days,
			// holidays) so the time dropdown starts populated. Then refresh
			// the trigger button label to reflect that pre-filled value.
			var dateInput = box.querySelector('input[name="p4all_delivery_slot_date"]');
			if (dateInput && !dateInput.value) {
				var pre = firstValidDate();
				if (pre) { dateInput.value = pre; }
			}
			refreshTriggerLabel(box);
			rebuildSlotTimes();
		}
		function rebuildSlotTimes () {
			var dateEl = activeSlotDate();
			var timeEl = activeSlotTime();
			if (!dateEl || !timeEl || !slotCfg) { return; }
			var iso = dateEl.value;
			timeEl.innerHTML = '';
			if (!iso) {
				var opt = document.createElement('option');
				opt.value = ''; opt.textContent = (I18N.slot_pick_date || '— Choisissez une date —');
				timeEl.appendChild(opt);
				timeEl.disabled = true;
				setSlotError('');
				return;
			}
			// Holiday ?
			if (Array.isArray(slotCfg.holidays) && slotCfg.holidays.indexOf(iso) !== -1) {
				timeEl.innerHTML = '';
				timeEl.disabled = true;
				setSlotError(I18N.slot_holiday || 'Ce jour est férié / en vacances.');
				return;
			}
			var d = new Date(iso + 'T00:00:00');
			var code = DAY_CODES[d.getDay()];
			var dayRow = slotCfg.days && slotCfg.days[code];
			var times  = generateSlots(dayRow, slotCfg.interval || 30);
			// Enforce the merchant's notice period : drop every slot whose
			// « chosen day + slot time » is earlier than earliestPickDate().
			var earliest = earliestPickDate();
			var earliestIso = isoYMD(earliest);
			if (iso <= earliestIso) {
				var minMinutes = (iso < earliestIso)
					? Infinity
					: earliest.getHours() * 60 + earliest.getMinutes();
				times = times.filter(function (t) {
					var m = /^(\d{2}):(\d{2})$/.exec(t);
					if (!m) { return false; }
					return ((+m[1]) * 60 + (+m[2])) >= minMinutes;
				});
			}
			if (!times.length) {
				timeEl.innerHTML = '';
				timeEl.disabled = true;
				var lead = leadMinutes();
				if (iso <= earliestIso && lead > 0) {
					setSlotError((I18N.slot_lead_time || 'Aucun créneau disponible pour cette date (délai de commande à respecter).'));
				} else {
					setSlotError(I18N.slot_closed || 'Aucune tranche horaire disponible pour ce jour.');
				}
				return;
			}
			timeEl.disabled = false;
			var placeholder = document.createElement('option');
			placeholder.value = ''; placeholder.textContent = (I18N.slot_pick_time || '— Choisissez un créneau —');
			timeEl.appendChild(placeholder);
			times.forEach(function (t) {
				var o = document.createElement('option');
				o.value = t; o.textContent = t;
				timeEl.appendChild(o);
			});
			setSlotError('');
		}
		// Event delegation on the deliveries list — one listener catches
		// changes on every per-mode picker without us having to bind N
		// times. Stops the label from stealing the click focus too.
		var __deliveriesHost = form.querySelector('.p4all-deliveries');
		if (__deliveriesHost) {
			__deliveriesHost.addEventListener('change', function (e) {
				var t = e.target;
				if (!t) { return; }
				if (t.name === 'p4all_delivery_slot_date') { rebuildSlotTimes(); writeStore(); }
				else if (t.name === 'p4all_delivery_slot_time') { writeStore(); }
			});
			// Toggle the calendar popup when the trigger button is clicked.
			// Delegation on the deliveries host survives per-mode re-renders.
			__deliveriesHost.addEventListener('click', function (e) {
				var trg = e.target && e.target.closest ? e.target.closest('.p4all-slot-date-trigger') : null;
				if (!trg) { return; }
				var box = trg.closest('.p4all-delivery-slot');
				if (!box) { return; }
				var popup = box.querySelector('.p4all-slot-cal-popup');
				if (popup && popup.hidden) { openCalendarPopup(box); }
				else                       { closeCalendarPopup(box); }
			});
		}
		// Close any open calendar popup when the shopper clicks outside of it.
		// The trigger button itself is excluded so clicking it twice toggles
		// (open → close) via the deliveriesHost handler above.
		document.addEventListener('click', function (e) {
			var t = e.target;
			if (!t) { return; }
			var insidePopup   = t.closest && t.closest('.p4all-slot-cal-popup');
			var insideTrigger = t.closest && t.closest('.p4all-slot-date-trigger');
			if (insidePopup || insideTrigger) { return; }
			each(form.querySelectorAll('.p4all-delivery-slot'), closeCalendarPopup);
		});
		refreshDeliverySlotPicker();
		// Initial availability check : e.g. state restored from sessionStorage
		// with a zip already typed. Runs after the module-level slotCfg is
		// set so the NPA lookup below has a config to consult.
		if (typeof refreshDeliveryModeAvailability === 'function') {
			refreshDeliveryModeAvailability();
		}

		/* Validates the slot-booking picker before leaving the delivery step.
		 * Also checks the customer's NPA (discovered via data-purpose="npa"
		 * on any input from the customer step ; fallback = legacy « zip »
		 * key) against the merchant's allow-list. Returns true = OK,
		 * false = blocked. */
		function readCustomerNpa () {
			// Lookup strategy, in order of confidence — every hop is a
			// FORM-SCOPED `form.querySelector(...)` so multiple pay4all_form
			// shortcodes on the same page each see their own NPA input,
			// not the first one in the document. The former document-wide
			// `getElementById('pay4allshop_npa')` was the very cause of the
			// « second form uses the first form's NPA » bug ; the shortcode
			// now emits per-form ids too, so the whole class of collision
			// disappears at both the DOM and the JS level.
			//   1. Explicit role (data-purpose="npa") — canonical hook.
			//   2. Legacy exact key « zip » from older form templates.
			//   3. Field key starts with « npa » (matches « npa », « npa_xxx »
			//      generated by the builder when the merchant duplicated a
			//      field). Case-insensitive via CSS attribute selector « i ».
			//   4. Field key contains « postal » or « zip » anywhere.
			var el = form.querySelector('input[data-purpose="npa"]')
				|| form.querySelector('input[name="p4all_fields[zip]"]')
				|| form.querySelector('input[name^="p4all_fields[npa" i]')
				|| form.querySelector('input[name*="postal" i]')
				|| form.querySelector('input[name*="zip" i]');
			return el ? String(el.value || '').trim().toUpperCase() : '';
		}
		function validateDeliverySlot () {
			if (!currentDeliverySlotBooking()) { return true; }
			// NPA gate handled independently by refreshDeliveryModeAvailability
			// (which disables the whole label + radio when the customer's NPA
			// doesn't match this mode's own allow-list), so if we reach here
			// the picked mode's location filter already accepted the shopper.
			var dateEl = activeSlotDate();
			var timeEl = activeSlotTime();
			if (!dateEl || !dateEl.value) {
				setSlotError((I18N.slot_pick_date_required || 'Merci de choisir une date de livraison.'));
				try { dateEl && dateEl.focus(); } catch (_) {}
				return false;
			}
			if (!timeEl || !timeEl.value) {
				setSlotError((I18N.slot_pick_time_required || 'Merci de choisir un créneau horaire.'));
				try { timeEl && timeEl.focus(); } catch (_) {}
				return false;
			}
			setSlotError('');
			return true;
		}

		/* Persist customer-field changes + payment-method picks. */
		each(form.querySelectorAll('[name^="p4all_fields["]'), function (i) {
			var ev = (i.tagName === 'SELECT' || i.type === 'checkbox' || i.type === 'radio') ? 'change' : 'input';
			i.addEventListener(ev, writeStore);
		});
		each(form.querySelectorAll('input[name="p4all_payment_method"]'), function (r) {
			r.addEventListener('change', writeStore);
		});

		/* Step 5 — summary
		 *
		 * The summary is editable : each line ships its own qty input (with the
		 * same min/max/step attributes as the products step) plus a "remove"
		 * button. On change we mirror the new value back into the step-1 qty
		 * input for the same product ID and dispatch an `input` event — that
		 * fires the existing product-row handler which reclamps, refreshes the
		 * running total, revalidates category rules, and persists the state.
		 * Then we re-render the summary so line totals + delivery + grand total
		 * pick up the change instantly. Merchant-configured limits (min qty,
		 * multiple / step, max qty, out-of-stock cap coming from METAdata) are
		 * enforced by the same clamp() the merchant sees on step 1, so the two
		 * views stay in sync without a duplicate rule engine here. */
		function renderSummary() {
			refreshDeliveryLabels();
			var sub = subtotal();
			var del = deliveryPrice();
			// Promo-code auto-invalidation : a « free shipping » discount
			// only makes sense when the customer picked a paying delivery
			// mode ; a « fixed / percent » discount could exceed the new
			// (smaller) subtotal. Silently drop the applied code when the
			// discount would go non-positive after the cart change.
			// « Free product » codes are gift-based (no monetary discount)
			// so they stay applied as long as the response listed at least
			// one gift ; the cart change doesn't invalidate them.
			var disc = 0;
			if (promoState && promoState.discount_type) {
				var isGift = promoState.discount_type === 'free_product'
					&& promoState.gift_products
					&& promoState.gift_products.length > 0;
				if (isGift) {
					// Gift codes don't reduce the money total ; keep the
					// applied state, skip the invalidation branch.
					disc = 0;
				} else if (promoState.discount_type === 'free_shipping') {
					disc = Math.max(0, del);
				} else if (promoState.discount_type === 'percent') {
					disc = Math.min(sub, sub * (parseFloat(promoState.discount_value) || 0) / 100);
				} else {
					disc = Math.min(sub, parseFloat(promoState.discount_value) || 0);
				}
				disc = Math.round(disc * 100) / 100;
				if (!isGift && !(disc > 0)) {
					// Silent invalidation - keep the typed code so the
					// customer can re-hit Apply, but wipe the badge and
					// the total contribution.
					promoClear('keep');
					disc = 0;
				}
			}
			var tot = sub + del - disc;
			if (tot < 0) { tot = 0; }

			var lines = '';
			// VAT breakdown accumulator : rate-as-string → included VAT amount.
			// Filled as we walk the cart rows below AND as we account for the
			// picked delivery mode further down. Rendered as extra <tr> lines
			// above the total when non-empty. Mirrors the server-side
			// `Tax::breakdown_from_items()` math so client + server never
			// disagree on the amount shown.
			var vatAcc = {};
			function accVat(amountTtc, rate) {
				if (!(amountTtc > 0) || !(rate > 0)) { return; }
				var vat = amountTtc - (amountTtc / (1 + (rate / 100)));
				// Round the rate to 2 decimals then normalise via parseFloat
				// so 8.10 → « 8.1 » but « 10 » stays « 10 ». parseFloat drops
				// only trailing zeros AFTER a decimal separator, unlike the
				// naive `/\.?0+$/` regex which used to chew the « 0 » in
				// « 10 » too (bug : « 10% » rendered as « 1% »).
				var key = String(parseFloat( (Math.round(rate * 100) / 100).toFixed(2) ));
				if (key === '' || key === '-' || key === 'NaN') { key = '0'; }
				vatAcc[key] = (vatAcc[key] || 0) + vat;
			}

			// Track the cart composition to decide where the "/interval"
			// suffix belongs :
			//  - subscription-only cart      -> suffix on the grand Total only
			//    (per-line prices stay pure, matches the checkout Stripe
			//    display and keeps the recap tidy).
			//  - mixed cart (sub + one-shot) -> suffix on each subscription
			//    line only, no suffix on Total (Total is a mix of recurring
			//    + one-shot, would be misleading).
			// A first-pass over the cart rows populates cartHasSubscription /
			// cartHasNonSubscription BEFORE the render loop so the line-level
			// suffix can be applied on the same pass without a second walk.
			var cartHasSubscription    = false;
			var cartHasNonSubscription = false;
			var cartSubscriptionInterval = '';
			each(form.querySelectorAll('.p4all-product:not(.p4all-product-total)'), function (r) {
				var qi = r.querySelector('.p4all-qty-input');
				if (!qi || (parseInt(qi.value, 10) || 0) <= 0) { return; }
				if (r.getAttribute('data-type') === 'subscription') {
					cartHasSubscription = true;
					var pk = r.querySelector('.p4all-subscription-radio:checked');
					if (pk && cartSubscriptionInterval === '') {
						cartSubscriptionInterval = pk.getAttribute('data-interval') || '';
					}
				} else {
					cartHasNonSubscription = true;
				}
			});
			var perLineSubscriptionSuffix = cartHasSubscription && cartHasNonSubscription;

			// Skip .p4all-product-total — it's the running-total footer row
			// inserted at the bottom of step 1 and doesn't carry a qty input
			// nor a data-pid, so it would throw a TypeError otherwise.
			each(form.querySelectorAll('.p4all-product:not(.p4all-product-total)'), function (row) {
				var qInput = row.querySelector('.p4all-qty-input');
				if (!qInput) { return; }
				var q = parseInt(qInput.value, 10) || 0;
				if (q <= 0) return;
				var pid   = row.getAttribute('data-pid');
				// Prefer the styling-free attribute : when the merchant picks a
				// heading level, the title carries no .p4all-product-title class
				// so the theme can style it. The class lookup stays as the
				// fallback for pages served from a cache built before this.
				var titleEl = row.querySelector('[data-p4all-title]') || row.querySelector('.p4all-product-title');
				var title   = titleEl ? (titleEl.textContent || '') : '';
				var p     = products[pid] || { price: 0, step: 1, min: 0, max: 0 };
				// Donation : the picked amount lives on the hidden
				// `.p4all-donation-amount` input (also mirrored on the row's
				// data-effective-price attr). Override p.price so the summary
				// bills the donor for what they picked instead of 0.
				var donationAmountEl = row.querySelector('.p4all-donation-amount');
				var isDonationRow    = row.getAttribute('data-type') === 'donation';
				if (isDonationRow && donationAmountEl) {
					var donAmt = parseFloat(donationAmountEl.value) || 0;
					p = { price: donAmt, step: 1, min: 0, max: 0 };
				}
				// Gift-card : same trick as donations. Picked amount lives on
				// `.p4all-giftcard-amount` (also mirrored on data-effective-
				// price). Override p.price so the summary bills the exact
				// amount rather than the product's zero base price.
				var giftcardAmountEl = row.querySelector('.p4all-giftcard-amount');
				var isGiftcardRow    = row.getAttribute('data-type') === 'giftcard';
				if (isGiftcardRow && giftcardAmountEl) {
					var gcAmt = parseFloat(giftcardAmountEl.value) || 0;
					p = { price: gcAmt, step: 1, min: 0, max: 0 };
				}
				// Subscription : same trick as donations. The picked interval
				// mirrors its promo price onto data-effective-price + the
				// hidden .p4all-subscription-price-input. Override p.price
				// so the recap displays the actual amount instead of 0.
				var isSubscriptionRow = row.getAttribute('data-type') === 'subscription';
				if (isSubscriptionRow) {
					var subPrice = parseFloat(row.getAttribute('data-effective-price') || '0') || 0;
					if (subPrice <= 0) {
						var subInp = row.querySelector('.p4all-subscription-price-input');
						if (subInp) { subPrice = parseFloat(subInp.value) || 0; }
					}
					p = { price: subPrice, step: 1, min: 0, max: 0 };
				}
				// Variable product : sum every picked option across every
				// group to get the effective unit price, and collect one
				// « Group : Option » line per picked group for the summary
				// title cell. Optional groups left blank simply skip.
				var variationLines = [];
				// Per-variation VAT items collected during the loop below and
				// consumed by the accVat() calls further down. Each entry :
				// { amount: variation_price, rate: variation_tax_rate }.
				// Missing data-tax (legacy renders or VAT globally off) falls
				// back to the product rate via origPRate later.
				var variationVatItems = [];
				var groups = row.querySelectorAll('.p4all-variation-group');
				if (groups.length > 0) {
					var totalUnit = 0;
					groups.forEach(function (g) {
						// Since 1.6.x variations render as checkboxes (was
						// radios) - the checked selector must match the new
						// input type or `picked` stays null and the summary
						// line + VAT breakdown miss the variation entirely.
						var picked = g.querySelector('input[type="checkbox"]:checked');
						if (!picked) {
							var sel = g.querySelector('.p4all-variation-select');
							if (sel && sel.options && sel.selectedIndex >= 0) { picked = sel.options[sel.selectedIndex]; }
						}
						if (!picked) { return; }
						var val = picked.value || (picked.getAttribute ? picked.getAttribute('value') : '');
						if (val === '') { return; } // « Sans » on an optional group
						var pp = parseFloat(picked.getAttribute('data-price'));
						if (!isNaN(pp)) { totalUnit += pp; }
						// Collect this variation's own VAT rate (falls back to
						// the product rate when missing / NaN, handled below).
						var vTax = parseFloat(picked.getAttribute('data-tax'));
						if (!isNaN(pp) && pp > 0) {
							variationVatItems.push({ amount: pp, rate: isNaN(vTax) ? null : vTax });
						}
						// Prefer the merchant's INTERNAL label (data-group-label,
						// rendered from Product::group_display_label() in the
						// template) so the order validation + confirmation
						// emails show the stable admin name. Fall back to the
						// customer-facing localised title from the DOM when
						// no label has been set for the group.
						var gTitle = (g.getAttribute('data-group-label') || '').trim();
						if (!gTitle) {
							var gTitleEl = g.querySelector('.p4all-variation-group-title');
							if (gTitleEl) {
								gTitle = (gTitleEl.firstChild ? gTitleEl.firstChild.textContent || '' : '').trim();
								if (!gTitle) { gTitle = (gTitleEl.textContent || '').trim(); }
							}
						}
						// Label lookup depends on the widget kind :
						//   - Radio button variation : the label is a <span
						//     class="p4all-variation-btn-label"> SIBLING of
						//     the input, both wrapped inside a
						//     <label class="p4all-variation-btn">. So we
						//     climb up to that wrapper and query inside.
						//     Reading the input's own children (radios are
						//     void elements) always returned null and made
						//     the variation « invisible » in the summary.
						//   - Select option : `picked` IS the <option>, so
						//     we read its own textContent and strip any
						//     trailing modifier price in parens.
						var optLabel = '';
						if (picked.tagName === 'OPTION') {
							optLabel = (picked.textContent || '').replace(/\([^)]*\)/g, '').trim();
						} else {
							var wrapEl = picked.closest ? picked.closest('.p4all-variation-btn') : null;
							var lblEl  = wrapEl ? wrapEl.querySelector('.p4all-variation-btn-label') : null;
							if (lblEl) { optLabel = (lblEl.textContent || '').trim(); }
						}
						if (optLabel === '') { return; }
						variationLines.push(gTitle ? (gTitle + ': ' + optLabel) : optLabel);
					});
					if (variationLines.length > 0) {
						p = { price: totalUnit, step: p.step, min: p.min, max: p.max };
					}
				}
				// Mirror step-1's <input min max step> attributes so the browser
				// spinner and the p4all-summary-qty +/- buttons agree with the
				// product rules — otherwise a shopper could type past the max
				// in the summary and only discover it after the reclamp fires.
				var minAttr  = ' min="0"';
				var maxAttr  = p.max > 0 ? ' max="' + p.max + '"' : '';
				var stepAttr = ' step="' + (p.step > 0 ? p.step : 1) + '"';
				// One row = title | [qty input + 🗑 trash] | line total. The
				// old −/+ pill buttons were removed in favour of the browser's
				// native number-input spinner (which already respects the
				// min/max/step attributes emitted right below) so the row
				// stays tighter on mobile.
				//
				// The trash button is a dedicated <button> — not part of the
				// qty <td> content flow — so screen readers announce it as a
				// distinct action rather than as a suffix to the number field.
				// The SVG is inline for portability (no icon-font dependency).
				var trashSvg = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"></path></svg>';
				// Collect picked add-on labels + prices + optional customer
				// messages, grouped per add-on group. Works for both
				// checkboxes (mode=multiple) and radios (mode=single). Each
				// option's data-multiply attribute decides whether its price
				// inflates the per-unit price (default) or is added ONCE as
				// a fixed one-off fee to the line total.
				var addonLines = [];
				var lineFixedFee = 0;
				// Snapshot the base unit price BEFORE the addon loop rolls
				// each multiplied add-on into `p.price`. The base price is
				// what the parent product's VAT rate applies to ; each add-
				// on then contributes its own VAT bucket at its own rate.
				var baseUnitPrice = p.price || 0;
				// Track VAT contributions from add-ons separately :
				// [ { amount_ttc, rate } ]. Rates default to the parent
				// product rate when the option didn't override.
				var addonVatItems = [];
				var origPRate = parseFloat( (products[pid] || {}).tax || 0 );
				row.querySelectorAll('.p4all-addon-btn input:checked').forEach(function (inp) {
					var lblEl = inp.parentNode.querySelector('.p4all-addon-btn-label');
					var lbl   = lblEl ? (lblEl.textContent || '').trim() : '';
					if (!lbl) { return; }
					// Prefer the merchant's INTERNAL label (data-group-label,
					// rendered from Product::addon_group_display_label() in
					// the template) so the order validation + confirmation
					// emails show the stable admin name. Fall back to the
					// customer-facing localised title from the DOM when no
					// label has been set for the group.
					var groupEl = inp.closest ? inp.closest('.p4all-addon-group') : null;
					var gTitle = groupEl ? (groupEl.getAttribute('data-group-label') || '').trim() : '';
					if (!gTitle && groupEl) {
						var gTitleEl = groupEl.querySelector('.p4all-addon-group-title');
						gTitle = gTitleEl ? (gTitleEl.textContent || '').trim() : '';
					}
					var prefix = gTitle ? gTitle + ': ' : '';
					var ap = parseFloat(inp.getAttribute('data-price'));
					var isMultiplied = inp.getAttribute('data-multiply') !== '0';
					// Per-option VAT rate. When missing (legacy add-on saved
					// before the badge existed) fall back to the parent
					// product's rate.
					var addonRate = parseFloat(inp.getAttribute('data-tax'));
					if (isNaN(addonRate)) { addonRate = origPRate; }
					if (!isNaN(ap) && ap > 0) {
						if (isMultiplied) {
							p = { price: (p.price || 0) + ap, step: p.step, min: p.min, max: p.max };
							// This add-on gets multiplied by qty ; VAT bucket
							// = qty × addon_price at the addon's own rate.
							addonVatItems.push({ amount: ap, mul: true, rate: addonRate });
						} else {
							lineFixedFee += ap;
							addonVatItems.push({ amount: ap, mul: false, rate: addonRate });
						}
						addonLines.push(prefix + lbl + ' +' + money(ap).trim());
					} else {
						addonLines.push(prefix + lbl);
					}
					// Optional customer message under the option.
					var textarea = row.querySelector('.p4all-addon-message[data-for="' + inp.id + '"]');
					if (textarea && textarea.value.trim() !== '') {
						addonLines.push('    « ' + textarea.value.trim() + ' »');
					}
				});
				// One <div> per variation / add-on line so each renders on its
				// own row without depending on <br> — the wpautop-neutralizing
				// CSS (`.p4all-form-wrap br{display:none}`) would otherwise
				// swallow the line breaks in the summary too. <div> is block-
				// level by default and untouched by that rule.
				var titleCell = '<div class="p4all-summary-title">' + escapeHtml(title) + '</div>';
				if (variationLines.length > 0) {
					variationLines.forEach(function (line) {
						titleCell += '<div class="p4all-summary-sub">' + escapeHtml(line) + '</div>';
					});
				}
				addonLines.forEach(function (line) {
					titleCell += '<div class="p4all-summary-sub">' + escapeHtml(line) + '</div>';
				});
				// Qty cell : donations show a plain « 1 » (single amount picked,
				// no qty needed). Subscriptions AND gift-cards show only the
				// trash icon (the amount picker carries the commitment, a
				// « 1 » would just be visual noise). Other product types keep
				// the editable qty picker.
				var qtyCellHtml;
				if (isSubscriptionRow || isGiftcardRow) {
					qtyCellHtml = '<button type="button" class="p4all-summary-remove" title="' + escapeHtml(I18N.remove || 'Remove') + '" aria-label="' + escapeHtml(I18N.remove || 'Remove') + '">'
						+ trashSvg
						+ '</button>';
				} else if (isDonationRow) {
					qtyCellHtml = '1'
						+ ' <button type="button" class="p4all-summary-remove" title="' + escapeHtml(I18N.remove || 'Remove') + '" aria-label="' + escapeHtml(I18N.remove || 'Remove') + '">'
						+ trashSvg
						+ '</button>';
				} else {
					qtyCellHtml = '<input type="number" class="p4all-summary-qty" value="' + q + '"'
						+ minAttr + maxAttr + stepAttr
						+ ' inputmode="numeric" style="width:70px;text-align:center;">'
						+ ' <button type="button" class="p4all-summary-remove" title="' + escapeHtml(I18N.remove || 'Remove') + '" aria-label="' + escapeHtml(I18N.remove || 'Remove') + '">'
						+ trashSvg
						+ '</button>';
				}

				// Line totals : pure amounts by default. For a MIXED cart
				// (at least one non-subscription item alongside), each
				// subscription line gets an « /interval » suffix underneath
				// so the customer can tell which lines recur and which are
				// billed once. A 100 % subscription cart keeps the per-line
				// prices pure ; the suffix appears only on the grand Total
				// downstream (avoids visual duplication when every line
				// carries the same interval anyway).
				var lineTotalCellHtml = money(q * p.price + lineFixedFee);
				if (isSubscriptionRow && perLineSubscriptionSuffix) {
					var pickedLineRadio = row.querySelector('.p4all-subscription-radio:checked');
					var lineIntv = pickedLineRadio ? (pickedLineRadio.getAttribute('data-interval') || '') : '';
					var lineIntvLabels = {
						day: (I18N.subscription_per_day || '/day'),
						week: (I18N.subscription_per_week || '/week'),
						month: (I18N.subscription_per_month || '/month'),
						quarter: (I18N.subscription_per_quarter || '/quarter'),
						semester: (I18N.subscription_per_semester || '/semester'),
						year: (I18N.subscription_per_year || '/year')
					};
					if (lineIntv && lineIntvLabels[lineIntv]) {
						lineTotalCellHtml += '<div class="p4all-summary-per" style="font-size:12px;color:#777;font-weight:normal;line-height:1;margin-top:2px;">'
							+ escapeHtml(lineIntvLabels[lineIntv]) + '</div>';
					}
				}
				lines += '<tr data-pid="' + pid + '">'
					+ '<td>' + titleCell + '</td>'
					+ '<td style="text-align:right;white-space:nowrap;">' + qtyCellHtml + '</td>'
					+ '<td style="text-align:right;">' + lineTotalCellHtml + '</td>'
					+ '</tr>';

				// VAT accumulation, split per rate bucket :
				// - base product : split across picked variations at each
				//   variation's own rate (falls back to product rate when
				//   the variation didn't override). Any residual base price
				//   that isn't covered by variations lands at the product rate.
				// - each add-on at its own rate (defaults to product rate when
				//   the option didn't override, see the addon loop above).
				// The « tax » field is 0 when VAT is globally off, so accVat
				// safely no-ops in that case.
				if (origPRate > 0 && baseUnitPrice > 0) {
					var variationSum = 0;
					variationVatItems.forEach(function (it) {
						if (it.amount > 0) {
							variationSum += it.amount;
							var vRate = it.rate === null ? origPRate : it.rate;
							if (vRate > 0) { accVat(q * it.amount, vRate); }
						}
					});
					var residual = baseUnitPrice - variationSum;
					if (residual > 0) { accVat(q * residual, origPRate); }
				}
				addonVatItems.forEach(function (it) {
					if (it.rate > 0 && it.amount > 0) {
						var lineAmount = it.mul ? (q * it.amount) : it.amount;
						accVat(lineAmount, it.rate);
					}
				});
			});

			// Free-product gift lines. Rendered right after the
			// customer's cart items so they visually blend with the
			// rest of the recap. No qty input, no delete button - the
			// customer can only get rid of them by removing the promo
			// code above. The « offert / free » badge in the title cell
			// signals the price = 0 isn't a bug.
			if (promoState && promoState.discount_type === 'free_product'
			    && promoState.gift_products && promoState.gift_products.length) {
				promoState.gift_products.forEach(function (g) {
					// Just the gift icon + product title - no trailing
					// « free - promo » badge (redundant with the price
					// column showing 0 and the icon signalling the
					// origin).
					var giftTitle = '<div class="p4all-summary-title" style="color:#0a7d3e;">' + giftSvg + ' '
						+ escapeHtml(String(g.title || ''))
						+ '</div>';
					lines += '<tr class="p4all-summary-gift-line" data-gift-pid="' + (g.id | 0) + '">'
						+ '<td>' + giftTitle + '</td>'
						+ '<td style="text-align:right;white-space:nowrap;">1</td>'
						+ '<td style="text-align:right;">' + money(0) + '</td>'
						+ '</tr>';
				});
			}

			// VAT on delivery, keyed on the currently-picked mode.
			if (del > 0) {
				var __delIdEl = form.querySelector('input[name="p4all_delivery_id"]:checked');
				var __delId   = __delIdEl ? __delIdEl.value : '';
				var __delCfg  = (deliveries && deliveries[__delId]) || {};
				var __delRate = parseFloat(__delCfg.tax || 0);
				if (__delRate > 0) { accVat(del, __delRate); }
			}

			var deliveryRow = (del > 0)
				? '<tr><th colspan="2" style="text-align:right;">' + (I18N.delivery || 'Delivery') + '</th>'
				    + '<td style="text-align:right;">' + money(del) + '</td></tr>'
				: '';
			// Cart total weight. Rendered above the delivery row when > 0
			// so the customer can double-check what will be shipped — useful
			// on rate-table deliveries where the weight drives the price.
			// Formatted with the currency's decimal separator + 3 decimals
			// (matches the admin weight input precision), unit suffix from
			// the merchant setting (kg / lb).
			var totalWeightRow = '';
			var tw = (typeof cartWeight === 'function') ? cartWeight() : 0;
			if (tw > 0) {
				var wUnit = (window.P4ALL_FORM && window.P4ALL_FORM.weight_unit) || 'kg';
				var wDec  = (CFG_CURRENCY && CFG_CURRENCY.dec_sep) || '.';
				var wStr  = tw.toFixed(3).replace('.', wDec);
				// Trim trailing zeros so « 1.500 » shows as « 1.5 » and
				// « 2.000 » shows as « 2 » — cleaner than always printing 3
				// decimals when the merchant only ever set integer weights.
				wStr = wStr.replace(new RegExp('(' + wDec.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\d*?)0+$'), '$1').replace(new RegExp(wDec.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '$'), '');
				totalWeightRow = '<tr><th colspan="2" style="text-align:right;">' + escapeHtml(I18N.total_weight || 'Weight') + '</th>'
					+ '<td style="text-align:right;">' + escapeHtml(wStr) + ' ' + escapeHtml(wUnit) + '</td></tr>';
			}
			// Slot-booking pick : append two extra rows below the delivery
			// price line so the customer can double-check date + time before
			// confirming. Reads the ACTIVE picker (per-mode, inside the
			// checked .p4all-delivery <label>) so multiple slot-booking modes
			// don't step on each other.
			var slotRows = '';
			var __box = (typeof activeSlotBox === 'function') ? activeSlotBox() : null;
			if (__box && !__box.hidden) {
				var sd = __box.querySelector('input[name="p4all_delivery_slot_date"]');
				var st = __box.querySelector('select[name="p4all_delivery_slot_time"]');
				var dateVal = sd ? String(sd.value || '').trim() : '';
				var timeVal = st ? String(st.value || '').trim() : '';
				if (dateVal) {
					// Reformat ISO YYYY-MM-DD → DD.MM.YYYY for the customer.
					var mIso = /^(\d{4})-(\d{2})-(\d{2})$/.exec(dateVal);
					var dateLbl = mIso ? (mIso[3] + '.' + mIso[2] + '.' + mIso[1]) : dateVal;
					slotRows += '<tr><th colspan="2" style="text-align:right;">' + escapeHtml(I18N.slot_summary_date || 'Delivery date') + '</th>'
					         +  '<td style="text-align:right;">' + escapeHtml(dateLbl) + '</td></tr>';
				}
				if (timeVal) {
					slotRows += '<tr><th colspan="2" style="text-align:right;">' + escapeHtml(I18N.slot_summary_time || 'Slot') + '</th>'
					         +  '<td style="text-align:right;">' + escapeHtml(timeVal) + '</td></tr>';
				}
			}
			// Build VAT breakdown rows, sorted descending by rate so
			// « dont TVA 8.1% » comes before « dont TVA 2.6% ». Only when
			// at least one rate contributed (vatAcc empty ↔ VAT off OR
			// no taxable product / delivery picked yet).
			var vatRows = '';
			var vatKeys = Object.keys(vatAcc).sort(function (a, b) {
				return parseFloat(b) - parseFloat(a);
			});
			// The i18n string uses printf-style « %s%% » (PHP convention so
			// translators recognise the escape). JS doesn't know printf, so
			// we manually collapse « %% » to « % » AFTER injecting the rate
			// — otherwise the rendered label reads « 8.1%% » instead of
			// « 8.1% ».
			var vatTpl = (I18N.vat_line || 'incl. VAT %s%%');
			vatKeys.forEach(function (rate) {
				var amount = Math.round(vatAcc[rate] * 100) / 100;
				if (!(amount > 0)) { return; }
				var line = vatTpl.replace('%s', rate).replace(/%%/g, '%');
				vatRows += '<tr><th colspan="2" style="text-align:right;font-weight:400;font-style:italic;font-size:.9em;">'
				         +   escapeHtml(line)
				         + '</th>'
				         + '<td style="text-align:right;font-style:italic;font-size:.9em;">' + money(amount) + '</td></tr>';
			});

			var discountRow = '';
			if (disc > 0 && promoState) {
				var promoLbl = (I18N.promo_row || 'Promo code')
					+ ' [' + escapeHtml(String(promoState.code || '')) + ']';
				discountRow = '<tr class="p4all-summary-discount">'
					+ '<th colspan="2" style="text-align:right;color:#0a7d3e;">' + promoLbl + '</th>'
					+ '<td style="text-align:right;color:#0a7d3e;">- ' + money(disc) + '</td></tr>';
			}
			// (Gift lines are now rendered inline with the customer's
			// cart items above, right after the products loop closes.
			// See the `promoState.gift_products.forEach(...)` block.)
			// « /interval » suffix on Sub-total + Total, but ONLY when the
			// cart is 100% subscription (no physical, virtual, ticket,
			// training or donation lines mixed in). For a mixed cart the
			// suffix would be misleading since the one-shot items are also
			// billed on the same first invoice.
			var subscriptionOnlyCart = cartHasSubscription && !cartHasNonSubscription && cartSubscriptionInterval !== '';
			var totalIntervalLabels  = {
				day: (I18N.subscription_per_day || '/day'),
				week: (I18N.subscription_per_week || '/week'),
				month: (I18N.subscription_per_month || '/month'),
				quarter: (I18N.subscription_per_quarter || '/quarter'),
				semester: (I18N.subscription_per_semester || '/semester'),
				year: (I18N.subscription_per_year || '/year')
			};
			// `<div>` (not span) so the suffix wraps to a new line under the
			// amount, matching the layout used on the per-line prices.
			var totalSuffix = subscriptionOnlyCart && totalIntervalLabels[cartSubscriptionInterval]
				? '<div class="p4all-summary-per" style="font-size:12px;color:#777;font-weight:normal;line-height:1;margin-top:2px;">'
					+ escapeHtml(totalIntervalLabels[cartSubscriptionInterval]) + '</div>'
				: '';

			var html = '<table class="p4all-summary-table"><tbody>'
				+ lines
				+ '<tr><th colspan="2" style="text-align:right;">' + (I18N.subtotal || 'Sub-total') + '</th>'
				+   '<td style="text-align:right;">' + money(sub) + '</td></tr>'
				+ totalWeightRow
				+ deliveryRow
				+ slotRows
				+ vatRows
				+ discountRow
				+ '<tr><th colspan="2" style="text-align:right;font-size:1.1em;"><strong>' + (I18N.total || 'Total') + '</strong></th>'
				+   '<td style="text-align:right;font-size:1.1em;"><strong>' + money(tot) + '</strong>' + totalSuffix + '</td></tr>'
				+ '</tbody></table>';
			form.querySelector('.p4all-summary').innerHTML = html;
		}

		/**
		 * Push a new qty into the step-1 input for the given product id and
		 * dispatch `input` so the existing product-row handler reclamps and
		 * updates every dependent surface (line total, running total, category
		 * errors, delivery labels, persisted store). Then re-render the summary
		 * so the summary reflects the reclamped value. Guarded against no-op
		 * writes so we don't fire a re-render for an unchanged value.
		 */
		function summarySetQty(pid, newQty) {
			var srcRow = form.querySelector('.p4all-product[data-pid="' + pid + '"]');
			if (!srcRow) { return; }
			var srcInput = srcRow.querySelector('.p4all-qty-input');
			if (!srcInput) { return; }
			var current = parseInt(srcInput.value, 10) || 0;
			if (newQty < 0) { newQty = 0; }
			if (newQty === current) { return; }
			srcInput.value = String(newQty);
			srcInput.dispatchEvent(new Event('input', { bubbles: true }));
			renderSummary();
			// The `input` dispatch above triggered updateCatErrors() which
			// only wrote to the products-step's .p4all-cat-errors box —
			// invisible from the summary. Mirror the same rule messages
			// into the summary's own .p4all-errors box so the merchant
			// gets immediate feedback without having to click Confirmer.
			mirrorRuleErrorsToSummary();
		}

		/**
		 * Copies the current category / brand rule violations into the
		 * summary step's `.p4all-errors` box (or clears it when none). Kept
		 * separate from updateCatErrors() so the products step keeps its
		 * dedicated .p4all-cat-errors banner unchanged.
		 */
		function mirrorRuleErrorsToSummary() {
			var box = form.querySelector('.p4all-step-summary .p4all-errors');
			if (!box) { return; }
			var errs = [];
			ruleErrors(categories, termTotals('cats'),   errs);
			ruleErrors(brands,     termTotals('brands'), errs);
			box.innerHTML = errs.length
				? '<div class="p4all-alert"><ul>'
					+ errs.map(function (e) { return '<li>' + escapeHtml(e) + '</li>'; }).join('')
					+ '</ul></div>'
				: '';
		}

		// Delegated handlers on the summary — installed once, immune to the
		// full-body re-render inside renderSummary(). Each hit resolves the
		// pid + product config through the enclosing <tr data-pid>.
		var summaryHost = form.querySelector('.p4all-summary');
		if (summaryHost) {
			// Trash button — set qty to 0. `closest` walks up from the <svg>
			// child element too, so the click still resolves to the button
			// even when the shopper hits the icon's vector path.
			summaryHost.addEventListener('click', function (ev) {
				var t = ev.target;
				var btn = t && t.closest ? t.closest('.p4all-summary-remove') : null;
				if (!btn) { return; }
				var tr = btn.closest('tr[data-pid]');
				if (!tr) { return; }
				summarySetQty(tr.getAttribute('data-pid'), 0);
			});
			summaryHost.addEventListener('change', function (ev) {
				var t = ev.target;
				if (!t || !t.classList || !t.classList.contains('p4all-summary-qty')) { return; }
				var tr = t.closest('tr[data-pid]');
				if (!tr) { return; }
				summarySetQty(tr.getAttribute('data-pid'), parseInt(t.value, 10) || 0);
			});
		}

		/* Step skip helper — companion plugins mark a step with
		 * data-p4all-skip="1" to signal that navigation must walk past it
		 * (e.g. pay4all-age when the cart carries no age-restricted product).
		 * Returns the first step in the given direction that is not skipped. */
		function nextVisibleStep(from, dir) {
			var max = parseInt(form.querySelectorAll('.p4all-step').length, 10);
			var n   = from;
			while (true) {
				n += dir;
				if (n < 1 || n > max) return null;
				var el = form.querySelector('.p4all-step[data-step="' + n + '"]');
				if (!el) return null;
				if (el.getAttribute('data-p4all-skip') === '1') { continue; }
				return n;
			}
		}

		// Clear the .is-invalid decoration on any add-on message textarea
		// as soon as the customer starts typing, so the red state doesn't
		// linger once they've reacted to the « Merci de remplir » error.
		form.addEventListener('input', function (ev) {
			var t = ev.target;
			if (t && t.classList && t.classList.contains('p4all-addon-message')) {
				if (t.value.trim() !== '') { t.classList.remove('is-invalid'); }
			}
		});

		/* Every picked add-on that carries data-message-required="1" must have
		 * its associated textarea filled in before the shopper can leave
		 * step 1. Returns true when at least one required message is empty
		 * (and marks + scrolls to the first offender), false when everything
		 * is fine. Also called from the summary step's re-validation. */
		function validateRequiredAddonMessages() {
			var firstInvalid = null;
			each(form.querySelectorAll('.p4all-product:not(.p4all-product-total)'), function (row) {
				row.querySelectorAll('.p4all-addon-btn input:checked').forEach(function (inp) {
					if (inp.getAttribute('data-message-required') !== '1') { return; }
					var textarea = row.querySelector('.p4all-addon-message[data-for="' + inp.id + '"]');
					if (!textarea) { return; }
					if (textarea.value.trim() === '') {
						textarea.classList.add('is-invalid');
						if (!firstInvalid) { firstInvalid = textarea; }
					} else {
						textarea.classList.remove('is-invalid');
					}
				});
			});
			if (firstInvalid) {
				var msg = (I18N.message_required || 'Merci de remplir le message obligatoire.');
				setError(msg);
				try { firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (_) {}
				try { firstInvalid.focus(); } catch (_) {}
				return true;
			}
			return false;
		}

		/* Gift-card required-fields gate.
		 * For every gift-card row in the cart with a picked amount (qty === 1)
		 * the sender name, recipient name and recipient e-mail become
		 * mandatory. Additionally the e-mail must be a valid address (basic
		 * regex ; server-side is_email() is the final authority). Returns
		 * true when at least one row is invalid (marks + scrolls to the first
		 * offender), false when everything is fine. */
		function validateRequiredGiftcardFields() {
			var firstInvalid = null;
			var emailRe = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
			each(form.querySelectorAll('.p4all-product[data-type="giftcard"]'), function (row) {
				var qi = row.querySelector('.p4all-qty-input');
				if (!qi || (parseInt(qi.value, 10) || 0) <= 0) { return; }
				var gc = row.querySelector('.p4all-giftcard');
				if (!gc) { return; }
				var sender = gc.querySelector('input[name*="[sender_name]"]');
				var name   = gc.querySelector('input[name*="[recipient_name]"]');
				var email  = gc.querySelector('input[name*="[recipient_email]"]');
				[ sender, name, email ].forEach(function (el) { if (el) { el.classList.remove('is-invalid'); } });
				if (sender && sender.value.trim() === '') {
					sender.classList.add('is-invalid');
					if (!firstInvalid) { firstInvalid = sender; }
				}
				if (name && name.value.trim() === '') {
					name.classList.add('is-invalid');
					if (!firstInvalid) { firstInvalid = name; }
				}
				if (email) {
					var v = email.value.trim();
					if (v === '' || !emailRe.test(v)) {
						email.classList.add('is-invalid');
						if (!firstInvalid) { firstInvalid = email; }
					}
				}
			});
			if (firstInvalid) {
				var msg = (I18N.giftcard_required || 'Please complete « From », « Recipient name » and a valid « Recipient e-mail » for every gift card.');
				setError(msg);
				try { firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (_) {}
				try { firstInvalid.focus(); } catch (_) {}
				return true;
			}
			return false;
		}

		/* Step transitions */
		each(form.querySelectorAll('.p4all-next'), function (b) {
			b.addEventListener('click', function () {
				if (current === 1) {
					var sub = subtotal();
					// Free forms (all products at 0.-) or free samples : the
					// "choose a product" gate must fire on ITEM COUNT, not on
					// money total. Otherwise a merchant offering only free
					// products would leave every customer stuck on step 1.
					// The min-order-amount gate below still runs and catches
					// the "0 subtotal but merchant requires N.-" scenario.
					if (cartQuantity() <= 0) { setError(I18N.choose_product); return; }
					if (updateCatErrors().length > 0) { return; }
					// Minimum-order gate. The error message is already
					// rendered by updateMinOrderError() (invoked on every
					// qty change) but we re-check here to catch the case
					// where the customer clicks "Suivant" without ever
					// touching an input.
					if (updateMinOrderError(sub)) { return; }
					// Required add-on message fields — must be filled in
					// before leaving the products step.
					if (validateRequiredAddonMessages()) { return; }
					// Gift-card required-fields gate : as soon as a gift-card
					// row has a picked amount (qty === 1), the sender name,
					// recipient name and recipient e-mail become mandatory.
					// Native HTML5 required alone isn't enough because the
					// step transition doesn't call form.checkValidity() ;
					// this walker enforces the same rule client-side and
					// pins the first offending row into view.
					if (validateRequiredGiftcardFields()) { return; }
				}
				if (current === 2) {
					if (!stepValid(2)) return;
					// Persist the customer info in the long-lived memory
					// bucket when the shopper ticked the « Se souvenir de
					// moi » checkbox. Cleared here too when the box is off.
					syncCustomerMemory();
					// Arm the « reset delivery + payment on later address
					// edit » flow. From now on, if the customer navigates
					// back and edits street / NPA / city / country, their
					// livraison + paiement picks are cleared so they must
					// re-visit those steps.
					__wentPastStep2 = true;
				}
				// Delivery-step gate for the slot-booking flow. Runs regardless
				// of the actual step number (dynamic per form) by checking
				// whether the current step host embeds the slot picker.
				var curStepEl = form.querySelector('.p4all-step[data-step="' + current + '"]');
				if (curStepEl && curStepEl.querySelector('.p4all-delivery-slot')) {
					if (!validateDeliverySlot()) { return; }
				}
				// Sauvegarde abandoned-cart à chaque transition après le step
				// produits (current >= 2). Best-effort, non-bloquant : le
				// serveur ignore les payloads sans email valide ou sans items.
				// Garantit qu'on capture aussi les clients qui passent par
				// Livraison ou Paiement et s'arrêtent là.
				if (current >= 2) {
					saveAbandonedProgress();
				}
				var target = nextVisibleStep(current, +1);
				if (target !== null) showStep(target);
			});
		});

		// Filet de sécurité : si le client ferme l'onglet alors qu'il a saisi
		// son email + items mais sans avoir cliqué « Suivant », on tente un
		// dernier save via Beacon API. Pas garanti sur tous les navigateurs
		// (Safari iOS le bloque), mais c'est gratuit en best-effort.
		window.addEventListener('beforeunload', function () {
			try {
				var emailInput = form.querySelector('input[name="p4all_fields[email]"]')
				              || form.querySelector('input[type="email"]');
				if (!emailInput || !emailInput.value) return;
				// Save the abandoned progress when there's AT LEAST one
				// item in the cart, whatever its price (some merchants
				// only sell free samples / promo codes with 0.- items).
				if (cartQuantity() <= 0) return;
				var data = new FormData(form);
				data.append('action', 'p4all_form_save_progress');
				if (navigator.sendBeacon) {
					navigator.sendBeacon(window.P4ALL_FORM.ajax_url, data);
				}
			} catch (e) { /* silent */ }
		});

		/* Save current cart payload as abandoned. Fire-and-forget : on
		 * ne bloque pas la transition de step si le réseau pose problème. */
		function saveAbandonedProgress() {
			try {
				var data = new FormData(form);
				data.append('action', 'p4all_form_save_progress');
				fetch(window.P4ALL_FORM.ajax_url, {
					method: 'POST',
					credentials: 'same-origin',
					body: data,
					keepalive: true
				}).catch(function () { /* silent */ });
			} catch (e) { /* silent */ }
		}
		each(form.querySelectorAll('.p4all-prev'), function (b) {
			b.addEventListener('click', function () {
				var target = nextVisibleStep(current, -1);
				if (target !== null) showStep(target);
			});
		});

		function stepValid(n) {
			var step = form.querySelector('.p4all-step[data-step="' + n + '"]');
			if (!step) return true;
			var inputs = step.querySelectorAll('input[required],select[required],textarea[required]');
			var ok = true;
			each(inputs, function (i) {
				if (!i.checkValidity()) { ok = false; i.reportValidity(); }
			});
			return ok;
		}

		function setError(msg) {
			var box = form.querySelector('.p4all-errors');
			if (box) box.innerHTML = '<div class="p4all-alert">' + escapeHtml(msg) + '</div>';
		}

		/* Promo code
		 * ---------
		 * `promoState` is the source of truth for what the summary shows
		 * and what the hidden `p4all_promo_code` input carries into the
		 * final submit. Only ever populated by the AJAX response, never
		 * by whatever the customer typed - keeps the server as the
		 * authority on validity + amount.
		 *
		 * Auto-invalidation : any change to the products cart or the
		 * picked delivery may push the subtotal below `min_spend` or make
		 * a « free shipping » discount meaningless. We drop the applied
		 * code silently in that case and force the customer to re-apply.
		 */
		var promoState = null;
		var promoWrap  = form.querySelector('.p4all-promo');
		var promoInput = promoWrap ? promoWrap.querySelector('.p4all-promo-input')       : null;
		var promoHidden= promoWrap ? promoWrap.querySelector('input[name="p4all_promo_code"]') : null;
		var promoApply = promoWrap ? promoWrap.querySelector('.p4all-promo-apply')       : null;
		var promoRemove= promoWrap ? promoWrap.querySelector('.p4all-promo-remove')      : null;
		var promoFeed  = promoWrap ? promoWrap.querySelector('.p4all-promo-feedback')    : null;

		function promoFeedback(kind, text, allowHtml) {
			if (!promoFeed) { return; }
			if (!text) { promoFeed.innerHTML = ''; return; }
			// `allowHtml` is only ever passed by the gift-code success
			// path which needs to embed the Lucide <svg> icon ; every
			// other caller sends plain text through the sanitizer.
			var body = allowHtml ? String(text) : escapeHtml(text);
			promoFeed.innerHTML = '<div class="p4all-promo-msg p4all-promo-msg--'
				+ escapeHtml(kind) + '">' + body + '</div>';
		}

		function promoSetApplied(data) {
			promoState = data;
			if (promoHidden) { promoHidden.value = data.code || ''; }
			if (promoInput)  { promoInput.value = data.code || ''; promoInput.readOnly = true; }
			if (promoApply)  { promoApply.hidden  = true; }
			if (promoRemove) { promoRemove.hidden = false; }
			// For gift codes the badge reads « Promo code applied. <gift
			// icon> Product A, Product B » so the customer knows exactly
			// what they got. Falls back to the generic « (label) » text
			// for money-discount codes. The gift branch injects HTML
			// (Lucide SVG) so we route through promoFeedback with the
			// allowHtml flag - both sides pre-escape the merchant strings
			// separately.
			var baseMsg = data.message || 'Promo code applied.';
			if (data.discount_type === 'free_product'
			    && data.gift_products && data.gift_products.length) {
				var names = data.gift_products.map(function (g) {
					return escapeHtml(String(g.title || ''));
				}).join(', ');
				promoFeedback('ok', escapeHtml(baseMsg) + ' ' + giftSvg + ' ' + names, true);
			} else {
				var msg = baseMsg + (data.label ? (' (' + data.label + ')') : '');
				promoFeedback('ok', msg.trim());
			}
			renderSummary();
		}

		function promoClear(silent) {
			promoState = null;
			if (promoHidden) { promoHidden.value = ''; }
			if (promoInput)  { promoInput.readOnly = false; if (silent !== 'keep') { promoInput.value = ''; } }
			if (promoApply)  { promoApply.hidden  = false; }
			if (promoRemove) { promoRemove.hidden = true; }
			if (silent !== true && silent !== 'keep') { promoFeedback(null, ''); }
			renderSummary();
		}

		if (promoWrap && cfg.has_promo && promoApply) {
			// URL-injected promo code ("?code=SUMMER25") : the input arrives
			// prefilled from the server and the wrap carries data-preapply.
			// Auto-click Apply once so the customer sees the discount card
			// on the summary step without a manual action ; failures fall
			// through to the standard error feedback and let them retry.
			if (promoWrap.getAttribute('data-preapply') === '1'
			    && promoInput && String(promoInput.value || '').trim() !== '') {
				setTimeout(function () { promoApply.click(); }, 0);
			}
			promoApply.addEventListener('click', function () {
				var code = promoInput ? String(promoInput.value || '').trim().toUpperCase() : '';
				if (!code) {
					promoFeedback('error', I18N.promo_enter_code || 'Please enter a promo code.');
					if (promoInput) { promoInput.focus(); }
					return;
				}
				promoApply.disabled = true;
				var previousLabel = promoApply.textContent;
				promoApply.textContent = I18N.promo_applying || 'Checking…';

				// Pick the customer's email from any field that validates
				// as an email - lets the server run the per-email cap
				// check as early as step 5 without knowing the field
				// key. Same approach as CustomerRecorder on the PHP side.
				var email = '';
				each(form.querySelectorAll('input[type="email"], input[type="text"]'), function (inp) {
					if (email) { return; }
					var v = String(inp.value || '').trim();
					if (v.indexOf('@') > 0 && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) {
						email = v;
					}
				});

				// Currently-picked delivery + payment (may be empty if
				// the customer clicked Apply from an earlier step). The
				// server ignores empty values ; when both are set it
				// runs the applies_to_delivery / applies_to_payment
				// checks and returns a friendly error if the code
				// doesn't allow the pick.
				var delRadio = form.querySelector('input[name="p4all_delivery_id"]:checked');
				var payRadio = form.querySelector('input[name="p4all_payment_method"]:checked');

				var body = new FormData();
				body.append('action',            cfg.promo_action || 'p4all_form_apply_promo');
				body.append('p4all_form_id',     String(formId));
				body.append('p4all_nonce',       String(cfg.nonce || ''));
				body.append('p4all_promo_code',  code);
				body.append('p4all_subtotal',    String(subtotal()));
				body.append('p4all_delivery_price', String(deliveryPrice()));
				body.append('p4all_email',       email);
				body.append('p4all_delivery_id',     delRadio ? String(delRadio.value || '') : '');
				body.append('p4all_payment_method',  payRadio ? String(payRadio.value || '') : '');

				fetch(window.P4ALL_FORM.ajax_url, {
					method:      'POST',
					credentials: 'same-origin',
					body:        body
				})
					.then(function (r) { return r.json(); })
					.then(function (j) {
						promoApply.disabled = false;
						promoApply.textContent = previousLabel;
						if (j && j.success && j.data) {
							promoSetApplied(j.data);
						} else {
							var msg = (j && j.data && j.data.message)
								|| I18N.promo_invalid
								|| 'Promo code invalid or expired.';
							promoFeedback('error', msg);
						}
					})
					.catch(function () {
						promoApply.disabled = false;
						promoApply.textContent = previousLabel;
						promoFeedback('error', I18N.promo_network || 'Network error. Try again.');
					});
			});

			if (promoRemove) {
				promoRemove.addEventListener('click', function () { promoClear(); });
			}
			if (promoInput) {
				promoInput.addEventListener('input', function () {
					// A silent clear on typing so the customer isn't
					// stuck with a « valid » badge next to an edited
					// (potentially invalid) code. Keep the typed value.
					if (promoState) { promoClear('keep'); }
				});
			}

			// Auto-invalidation on delivery / payment change : the code
			// may have been accepted against the previous choice but
			// rejected against the new one. Drop the applied state and
			// prompt the customer to re-hit Apply so the server re-runs
			// the applies_to_delivery / applies_to_payment gates.
			each(form.querySelectorAll('input[name="p4all_delivery_id"], input[name="p4all_payment_method"]'), function (radio) {
				radio.addEventListener('change', function () {
					if (!promoState) { return; }
					promoClear('keep');
					promoFeedback('error', I18N.promo_reapply
						|| 'Delivery or payment method changed - please re-apply your promo code.');
				});
			});
		}

		/* Submit */
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var ruleErrs = updateCatErrors();
			if (ruleErrs.length > 0) {
				// Surface the actual per-category / per-brand messages —
				// the merchant just spent time filling every field and now
				// deserves to know exactly what breaks (« Vin : par
				// multiple de 6 »), not a vague « Corrigez les erreurs »
				// heading duplicating what's already in the list.
				form.querySelector('.p4all-errors').innerHTML =
					'<div class="p4all-alert"><ul>'
					+ ruleErrs.map(function (e) { return '<li>' + escapeHtml(e) + '</li>'; }).join('')
					+ '</ul></div>';
				return;
			}

			// Refresh the « Se souvenir de moi » memory bucket right before
			// the actual submit — covers the case where the customer edited
			// their coordinates on the summary step without walking back
			// through step 2.
			syncCustomerMemory();

			var btn = form.querySelector('.p4all-submit');
			btn.disabled = true;
			btn.textContent = I18N.submitting || 'Sending…';

			var data = new FormData(form);
			data.append('action', 'p4all_form_submit');

			fetch(window.P4ALL_FORM.ajax_url, {
				method: 'POST',
				credentials: 'same-origin',
				body: data
			})
				.then(function (r) { return r.json(); })
				.then(function (j) {
					if (j && j.success) {
						// Soft reset: empty the cart but keep the customer's
						// contact info for a faster re-order experience.
						clearCart();
						window.location.href = j.data.redirect;
					} else {
						var msg = (j && j.data && j.data.message) || I18N.fix_errors;
						var errs = (j && j.data && j.data.errors) || [];
						form.querySelector('.p4all-errors').innerHTML =
							'<div class="p4all-alert"><p>' + escapeHtml(msg) + '</p>'
							+ (errs.length ? '<ul>' + errs.map(function (e) { return '<li>' + escapeHtml(e) + '</li>'; }).join('') + '</ul>' : '')
							+ '</div>';
						btn.disabled = false;
						btn.textContent = I18N.submit || 'Confirm';
					}
				})
				.catch(function () {
					setError(I18N.network_error);
					btn.disabled = false;
					btn.textContent = I18N.submit || 'Confirm';
				});
		});

		/* First-paint pass: make sure delivery price labels reflect the current
		 * subtotal (or 0) so a pre-selected option already shows its price.
		 * Also run the payment-methods filter once so the page loads with
		 * only the methods allowed by the pre-checked delivery. */
		refreshDeliveryLabels();
		refreshAvailablePayments();

		/* Restore saved state if any. Done after all listeners are bound so the
		 * input events fire and totals/category errors stay coherent. */
		var saved = readStore();
		if (saved) {
			applyStore(saved);
			each(form.querySelectorAll('.p4all-qty-input'), function (i) {
				i.dispatchEvent(new Event('input', { bubbles: true }));
			});
			refreshDeliveryLabels();
			refreshAvailablePayments();
			updateCatErrors();
		}

		// Long-lived « Se souvenir de moi » — prefill customer fields from
		// the year-long memory bucket. Runs after applyStore() so an in-
		// progress cart wins over stale saved coordinates (applyCustomerMemory
		// only fills empty inputs).
		applyCustomerMemory();

		// Enable persistence from now on. Any subsequent user interaction
		// (qty change, field input, step nav, etc.) will writeStore().
		inited = true;

		// Restore the step AFTER inited=true so showStep persists the position.
		if (saved && saved.current) {
			var stepToShow = parseInt(saved.current, 10) || 1;
			if (stepToShow > maxReached) stepToShow = maxReached;
			if (stepToShow !== 1) showStep(stepToShow);
		}
	});
})();

/* --- Product filter widget (dynamic dropdowns per parent term + price sort) ---
 *
 * The template renders one <select class="p4all-filter-select"> per parent
 * category / brand that owns at least one visible child. Each dropdown lists
 * the localised "Tous les X" as its first option, followed by that parent's
 * children. Filtering is OR within a taxonomy (union of matching products
 * across every dropdown of the same taxonomy) and AND between taxonomies
 * (a product must satisfy every taxonomy that has at least one selection).
 * Example : pick "frites" in the « Nourriture » dropdown and "soda" in the
 * « Boisson » dropdown → see all frites + all sodas. */
(function () {
	'use strict';
	function initOne(bar) {
		if (bar.__p4allInited) { return; }
		bar.__p4allInited = true;

		var form = bar.closest ? bar.closest('.p4all-form') : null;
		if (!form) { return; }

		var selects = Array.prototype.slice.call(bar.querySelectorAll('.p4all-filter-select'));
		var sortSel = bar.querySelector('.p4all-filter-sort');
		var listWrap = form.querySelector('.p4all-products');

		// Wire the custom dropdowns : each .p4all-cs wraps a button + a
		// styled list + a hidden <select>. Clicks on the button toggle
		// open, clicks on an option write into the hidden <select> and
		// dispatch a `change` event so applyFilters() runs as if the
		// user had picked from a native <select>.
		var customs = Array.prototype.slice.call(bar.querySelectorAll('.p4all-cs'));
		function closeAll(except) {
			customs.forEach(function (cs) {
				if (cs === except) { return; }
				var l = cs.querySelector('.p4all-cs-list');
				var b = cs.querySelector('.p4all-cs-btn');
				cs.classList.remove('is-open');
				if (l) { l.hidden = true; }
				if (b) { b.setAttribute('aria-expanded', 'false'); }
			});
		}
		customs.forEach(function (cs) {
			var btn     = cs.querySelector('.p4all-cs-btn');
			var list    = cs.querySelector('.p4all-cs-list');
			var current = cs.querySelector('.p4all-cs-current');
			// The hidden state <select> is either .p4all-filter-select (cat /
			// brand pickers) or .p4all-filter-sort (Tri) — grab whichever is
			// inside this .p4all-cs so both dropdown types get the same
			// open/close/dispatch behaviour.
			var sel     = cs.querySelector('select');
			if (!btn || !list || !current || !sel) { return; }
			btn.addEventListener('click', function (e) {
				e.stopPropagation();
				var open = !cs.classList.contains('is-open');
				closeAll(cs);
				cs.classList.toggle('is-open', open);
				list.hidden = !open;
				btn.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
			list.addEventListener('click', function (e) {
				var li = e.target.closest ? e.target.closest('.p4all-cs-option') : null;
				if (!li) { return; }
				var v = li.getAttribute('data-value') || '';
				sel.value = v;
				// Update the visible label and selection state.
				var lbl = li.querySelector('.p4all-cs-option-label');
				current.textContent = lbl ? lbl.textContent : '';
				list.querySelectorAll('.p4all-cs-option').forEach(function (o) { o.classList.remove('is-selected'); });
				li.classList.add('is-selected');
				closeAll(null);
				// Trigger the shared filter logic (bound below on .p4all-filter-select).
				sel.dispatchEvent(new Event('change', { bubbles: true }));
			});
		});
		document.addEventListener('click', function () { closeAll(null); });
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') { closeAll(null); }
		});
		// Snapshot the initial child order of the product list so we can
		// restore it verbatim whenever the user clears every filter + sort.
		// Includes both product cards AND the merchant-defined section
		// headings (h2.p4all-product-section) so the interleaving stays
		// intact when we roll back a previous sort.
		var originalChildren = listWrap ? Array.prototype.slice.call(listWrap.children) : [];
		// 'or' (union) or 'and' (intersection) for several values of the same
		// taxonomy. Written on the product list by the template; anything else,
		// or a missing attribute on a cached page, falls back to the historical
		// union so a stale asset can never silently hide products.
		var filterLogic = (listWrap && listWrap.getAttribute('data-filter-logic') === 'and') ? 'and' : 'or';

		function anyActive() {
			var hit = false;
			selects.forEach(function (sel) { if (sel.value) { hit = true; } });
			if (sortSel && sortSel.value) { hit = true; }
			return hit;
		}

		function applyFilters() {
			var products = form.querySelectorAll('.p4all-product[data-pid]');
			// Group selected values per taxonomy so we can enforce
			// "product has AT LEAST ONE of these child ids" per taxonomy.
			var wantByTax = {};
			selects.forEach(function (sel) {
				var v = parseInt(sel.value, 10) || 0;
				if (!v) { return; }
				var tax = sel.getAttribute('data-tax') || '';
				if (!wantByTax[tax]) { wantByTax[tax] = []; }
				wantByTax[tax].push(v);
			});

			products.forEach(function (el) {
				var attrs = {
					cats:   (el.getAttribute('data-cats')   || '').split(',').map(function (x) { return parseInt(x, 10); }).filter(Boolean),
					brands: (el.getAttribute('data-brands') || '').split(',').map(function (x) { return parseInt(x, 10); }).filter(Boolean)
				};
				var pass = true;
				Object.keys(wantByTax).forEach(function (tax) {
					if (!pass) { return; }
					var have = attrs[tax] || [];
					// Within a taxonomy, the merchant picks the combination
					// (Affichage › Quand plusieurs options sont sélectionnées) :
					//   'or'  — union, the product matches ANY selected value ;
					//   'and' — intersection, it must carry EVERY one of them.
					// Between taxonomies it is always AND, which iterating over
					// Object.keys(wantByTax) already gives us.
					var wanted = wantByTax[tax];
					var matched;
					if (filterLogic === 'and') {
						matched = true;
						for (var j = 0; j < wanted.length; j++) {
							if (have.indexOf(wanted[j]) === -1) { matched = false; break; }
						}
					} else {
						matched = false;
						for (var i = 0; i < wanted.length; i++) {
							if (have.indexOf(wanted[i]) !== -1) { matched = true; break; }
						}
					}
					if (!matched) { pass = false; }
				});
				el.classList.toggle('is-filter-hidden', !pass);
			});

			// Section titles: visible while no filter is picked, hidden
			// as soon as anything's active (sorting also mixes across
			// merchant-defined sections).
			form.classList.toggle('p4all-filter-active', anyActive());

			applySort();
		}

		function applySort() {
			if (!listWrap) { return; }
			var mode = sortSel ? sortSel.value : '';

			if (mode !== 'price_asc' && mode !== 'price_desc') {
				// No sort → restore the initial DOM order (products +
				// section headings interleaved). This runs both on the
				// first ever call and whenever the user clears a
				// previously-applied sort.
				originalChildren.forEach(function (el) { listWrap.appendChild(el); });
				return;
			}

			// Sort mode active. Move product cards to the end of the list
			// in price order. Section headings stay where they are, but
			// they are hidden by the .p4all-filter-active CSS class since
			// their grouping no longer aligns with the reordered products.
			var cards = Array.prototype.slice.call(listWrap.querySelectorAll('.p4all-product[data-pid]'));
			if (!cards.length) { return; }
			cards.sort(function (a, b) {
				var pa = parseFloat(a.getAttribute('data-price')) || 0;
				var pb = parseFloat(b.getAttribute('data-price')) || 0;
				return mode === 'price_asc' ? pa - pb : pb - pa;
			}).forEach(function (el) { listWrap.appendChild(el); });
		}

		selects.forEach(function (sel) { sel.addEventListener('change', applyFilters); });
		// Sort also participates in the "any filter active" test used to
		// hide/show section titles, so route it through applyFilters (which
		// internally also runs applySort).
		if (sortSel) { sortSel.addEventListener('change', applyFilters); }
	}

	document.addEventListener('DOMContentLoaded', function () {
		var bars = document.querySelectorAll('.p4all-filters');
		bars.forEach(initOne);
	});
})();

/* -------------------------------------------------------------------
 * Product-photo lightbox.
 *
 * A shopper who clicks (or presses Enter/Space on) a product thumbnail
 * gets the full-size photo overlaid on top of the form. The overlay
 * closes on ESC, on click outside the image, or via the close button.
 *
 * The template flags each zoomable thumb with
 *   class="p4all-product-thumb is-zoomable"
 *   data-lightbox-src="<full-size URL>"
 *   data-lightbox-alt="<product display title>"
 * so we can delegate a single event listener at document level and stay
 * agnostic to how products are dynamically filtered/sorted.
 * ------------------------------------------------------------------- */
(function () {
	'use strict';

	var current = null; // { overlay, previouslyFocused }

	function open(src, alt) {
		if (current) { close(); }
		var overlay = document.createElement('div');
		overlay.className = 'p4all-lightbox';
		overlay.setAttribute('role', 'dialog');
		overlay.setAttribute('aria-modal', 'true');
		overlay.setAttribute('aria-label', alt || 'Photo');

		var img = document.createElement('img');
		img.className = 'p4all-lightbox__img';
		img.src = src;
		img.alt = alt || '';
		overlay.appendChild(img);

		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'p4all-lightbox__close';
		btn.setAttribute('aria-label', 'Fermer');
		btn.innerHTML = '&times;';
		overlay.appendChild(btn);

		document.body.appendChild(overlay);
		document.body.style.overflow = 'hidden';
		current = { overlay: overlay, previouslyFocused: document.activeElement };
		btn.focus();

		btn.addEventListener('click', close);
		overlay.addEventListener('click', function (e) {
			// Only close when the click landed on the backdrop, not on the
			// image itself — otherwise the shopper trying to inspect the
			// photo triggers an accidental close.
			if (e.target === overlay) { close(); }
		});
	}

	function close() {
		if (!current) { return; }
		var overlay = current.overlay;
		var prev = current.previouslyFocused;
		current = null;
		if (overlay && overlay.parentNode) { overlay.parentNode.removeChild(overlay); }
		document.body.style.overflow = '';
		if (prev && typeof prev.focus === 'function') { prev.focus(); }
	}

	function handleThumbActivation(target) {
		var thumb = target.closest ? target.closest('.p4all-product-thumb.is-zoomable') : null;
		if (!thumb) { return false; }
		var src = thumb.getAttribute('data-lightbox-src');
		if (!src) { return false; }
		open(src, thumb.getAttribute('data-lightbox-alt') || '');
		return true;
	}

	document.addEventListener('click', function (e) {
		if (handleThumbActivation(e.target)) { e.preventDefault(); }
	});
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && current) { close(); return; }
		if ((e.key === 'Enter' || e.key === ' ') && e.target && e.target.classList
		    && e.target.classList.contains('p4all-product-thumb')) {
			if (handleThumbActivation(e.target)) { e.preventDefault(); }
		}
	});
})();
