<?php
namespace Pay4All\Form\Frontend;

use Pay4All\Form\Admin\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Assets {

	public static function register() : void {
		add_action( 'wp_enqueue_scripts', [ self::class, 'register_assets' ] );
		// Also enqueue (not just register) unconditionally on every frontend
		// page. Enqueuing at shortcode-render time works when the shortcode
		// runs inside `the_content`, but page builders (Elementor…) evaluate
		// shortcodes through their own widget pipeline — the enqueue then
		// misses the wp_head window and the stylesheet never appears in
		// the <head>. Loading always is safe (form.css is < 5 kB) and much
		// more reliable than trying to detect shortcode presence upfront.
		add_action( 'wp_enqueue_scripts', [ self::class, 'enqueue_assets' ], 20 );
	}

	public static function enqueue_assets() : void {
		if ( is_admin() ) { return; }
		wp_enqueue_style( 'p4all-form-public' );
		wp_enqueue_script( 'p4all-form-public' );
	}

	public static function register_assets() : void {
		// Cache-bust: use the plugin version prefixed with the actual file
		// mtime so any edit to form.css / form.js invalidates the browser
		// cache instantly. Falls back gracefully if the file is missing.
		$css_path = P4ALL_FORM_PATH . 'assets/public/css/form.css';
		$js_path  = P4ALL_FORM_PATH . 'assets/public/js/form.js';
		$css_ver  = P4ALL_FORM_VERSION . ( file_exists( $css_path ) ? '.' . filemtime( $css_path ) : '' );
		$js_ver   = P4ALL_FORM_VERSION . ( file_exists( $js_path ) ? '.' . filemtime( $js_path ) : '' );
		wp_register_style( 'p4all-form-public', P4ALL_FORM_URL . 'assets/public/css/form.css', [], $css_ver );
		wp_register_script( 'p4all-form-public', P4ALL_FORM_URL . 'assets/public/js/form.js', [], $js_ver, true );

		// Pull all the per-element colors from settings (Réglages › Couleur).
		// Defaults match Schema::defaults() and stay in sync with form.css.
		$color_vars = [
			'--p4all-primary'           => [ Schema::get( 'primary_color',          '#2271b1' ), '#2271b1' ],
			'--p4all-form-bg'           => [ Schema::get( 'color_form_bg',          '#ffffff' ), '#ffffff' ],
			'--p4all-form-text'         => [ Schema::get( 'color_form_text',        '#333333' ), '#333333' ],
			'--p4all-field-bg'          => [ Schema::get( 'color_field_bg',         '#f5f5f5' ), '#f5f5f5' ],
			'--p4all-field-text'        => [ Schema::get( 'color_field_text',       '#333333' ), '#333333' ],
			'--p4all-step-bg'           => [ Schema::get( 'color_step_bg',          '#f5f5f5' ), '#f5f5f5' ],
			'--p4all-step-text'         => [ Schema::get( 'color_step_text',        '#665665' ), '#665665' ],
			'--p4all-step-active-bg'    => [ Schema::get( 'color_step_active_bg',   '#2271b1' ), '#2271b1' ],
			'--p4all-step-active-text'  => [ Schema::get( 'color_step_active_text', '#ffffff' ), '#ffffff' ],
			'--p4all-step-done-bg'      => [ Schema::get( 'color_step_done_bg',     '#dceddc' ), '#dceddc' ],
			'--p4all-step-done-text'    => [ Schema::get( 'color_step_done_text',   '#0a4b78' ), '#0a4b78' ],
			'--p4all-btn-prev-bg'       => [ Schema::get( 'color_btn_prev_bg',      '#ffffff' ), '#ffffff' ],
			'--p4all-btn-prev-text'     => [ Schema::get( 'color_btn_prev_text',    '#333333' ), '#333333' ],
			'--p4all-btn-next-bg'       => [ Schema::get( 'color_btn_next_bg',      '#2271b1' ), '#2271b1' ],
			'--p4all-btn-next-text'     => [ Schema::get( 'color_btn_next_text',    '#ffffff' ), '#ffffff' ],
			'--p4all-alert-bg'          => [ Schema::get( 'color_alert_bg',         '#fff4f4' ), '#fff4f4' ],
			'--p4all-alert-text'        => [ Schema::get( 'color_alert_text',       '#990000' ), '#990000' ],
		];

		// Build CSS: sanitize each color (validate fallback too), escape late at injection point.
		$css = ':root{';
		foreach ( $color_vars as $prop => [ $raw, $fallback ] ) {
			$color = sanitize_hex_color( (string) $raw );
			if ( ! $color ) {
				$color = sanitize_hex_color( $fallback ) ?: '#2271b1';
			}
			$css .= esc_attr( $prop ) . ':' . esc_attr( $color ) . ';';
		}
		$css .= '}';

		// Variable-product picker styles. Grouped structure : each group is
		// its own section with a title, followed by a Boutons or Liste
		// picker. Buttons mode reuses the same visual language as
		// .p4all-method (delivery + payment pills).
		$css .= '.p4all-variations{margin:8px 0 4px;display:flex;flex-direction:column;gap:10px}';
		$css .= '.p4all-variation-group{display:flex;flex-direction:column;gap:6px}';
		$css .= '.p4all-variation-group-title{font-size:1em !important;font-weight:600;color:inherit;opacity:.85}';
		$css .= '.p4all-variation-group-title .p4all-required{color:#d63638;margin-left:2px}';
		$css .= '.p4all-variation-group-title .p4all-optional{font-weight:400;opacity:.7;margin-left:6px;font-size:11px}';
		$css .= '.p4all-variation-buttons{display:flex;flex-wrap:wrap;gap:8px}';
		$css .= '.p4all-variation-btn{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;background:var(--p4all-step-bg,#f5f5f5);color:var(--p4all-step-text,#665665);border-radius:6px;font-size:13px;cursor:pointer;transition:background .15s,color .15s;user-select:none}';
		$css .= '.p4all-variation-btn input{position:absolute;opacity:0;pointer-events:none}';
		$css .= '.p4all-variation-btn:has(input:checked){background:var(--p4all-step-active-bg,var(--p4all-primary,#2271b1));color:var(--p4all-step-active-text,#fff)}';
		$css .= '.p4all-variation-btn.is-oos{opacity:.5;cursor:not-allowed}';
		$css .= '.p4all-variation-btn-price{font-weight:600;opacity:.8}';
		$css .= '.p4all-variation-btn-oos{font-size:11px;text-transform:uppercase;letter-spacing:.03em;opacity:.7}';
		$css .= '.p4all-variation-select{max-width:100%;padding:8px 10px;border-radius:6px;font-family:inherit}';
		$css .= '.p4all-variation-desc{margin:2px 0 0;font-size:12px;color:var(--p4all-step-text,#665665);opacity:.85}';
		// Stock warning uses the merchant-configured alert text color
		// (Réglages › Couleur › Message d'erreur — texte) instead of the
		// hardcoded orange / red so the tone stays consistent with every
		// other « attention » cue in the form (cat-errors, min-order-error,
		// slot-booking errors, product-warn). !important to beat theme
		// stylesheets that repaint <p>/<small> globally.
		$css .= '.p4all-stock-hint{margin:2px 0 0;font-size:12px;color:var(--p4all-alert-text,#990000) !important;font-weight:600}';
		$css .= '.p4all-stock-hint.is-last{color:var(--p4all-alert-text,#990000) !important}';

		// Add-on options (checkboxes). Same visual language as the variation
		// pills — the checkmark box mimics the « step number » circle so the
		// customer recognises the interaction pattern.
		$css .= '.p4all-addons{margin:8px 0 4px;display:flex;flex-direction:column;gap:10px}';
		$css .= '.p4all-addon-group{display:flex;flex-direction:column;gap:6px}';
		$css .= '.p4all-addon-group-title{font-size:1em !important;font-weight:600;color:inherit;opacity:.85}';
		// Grid layout : extra breathing room above every group title
		// (variations + add-ons) so the picker doesn't visually stick
		// to the description / thumbnail above it. Only applied on grid
		// mode ; list mode keeps its original tight spacing.
		$css .= '.p4all-products.p4all-grid .p4all-variation-group-title,.p4all-products.p4all-grid .p4all-addon-group-title{margin-top:15px}';
		$css .= '.p4all-addon-btn{display:flex;align-items:center;gap:10px;padding:7px 7px;background:var(--p4all-step-bg,#f5f5f5);color:var(--p4all-step-text,#665665);border-radius:6px;font-size:13px;cursor:pointer;transition:background .15s,color .15s;user-select:none;flex-wrap:wrap}';
		$css .= '.p4all-addon-btn input{position:absolute;opacity:0;pointer-events:none}';
		$css .= '.p4all-addon-btn-check{display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;flex:0 0 auto;background:#fff;border:1.5px solid var(--p4all-step-text,#665665);border-radius:4px;color:transparent;transition:background .15s,border-color .15s,color .15s}';
		$css .= '.p4all-addon-btn-radio{display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;flex:0 0 auto;background:#fff;border:1.5px solid var(--p4all-step-text,#665665);border-radius:50%;transition:background .15s,border-color .15s}';
		$css .= '.p4all-addon-btn-radio::after{content:"";width:10px;height:10px;border-radius:50%;background:transparent;transition:background .15s}';
		$css .= '.p4all-addon-btn:has(input:checked){background:var(--p4all-step-active-bg,var(--p4all-primary,#2271b1));color:var(--p4all-step-active-text,#fff)}';
		$css .= '.p4all-addon-btn:has(input:checked) .p4all-addon-btn-check{background:var(--p4all-step-active-bg,var(--p4all-primary,#2271b1));border-color:var(--p4all-step-active-text,#fff);color:var(--p4all-step-active-text,#fff)}';
		$css .= '.p4all-addon-btn:has(input:checked) .p4all-addon-btn-radio{border-color:var(--p4all-step-active-text,#fff)}';
		$css .= '.p4all-addon-btn:has(input:checked) .p4all-addon-btn-radio::after{background:var(--p4all-step-active-text,#fff)}';
		$css .= '.p4all-addon-btn-label{flex:1}';
		$css .= '.p4all-addon-btn-price{font-weight:600;opacity:.85}';
		// Description + message textarea sit under the option row (flex-wrap
		// bumps them onto their own line) and both align flush LEFT so the
		// text sits under the checkbox+label instead of being indented or
		// centred. The description keeps its full width; the textarea keeps
		// its 80 % width (per merchant request) but left-anchored, not
		// centred.
		$css .= '.p4all-addon-btn-desc{flex:1 1 100%;font-size:11px;opacity:.75;margin:0;text-align:left}';
		// The textarea sits INSIDE the .p4all-addon-btn <label> and is only
		// visible once the option is picked, so `color:inherit` +
		// `background-color:inherit` make it match whichever colours the
		// merchant assigned to the option button — background = button bg
		// (its « active » state, since we only show the textarea then), and
		// text colour = button title colour. Border uses currentColor so it
		// stays visible against any merchant-picked palette.
		// Selector deliberately prefixed with « .p4all-form-wrap textarea »
		// so its specificity (0,2,1) beats the sibling « .p4all-form-wrap
		// textarea{padding:20px…!important} » rule shipped in form.css : both
		// carry !important on padding, so specificity alone decides which
		// one wins — and the plain « .p4all-addon-message » (0,1,0) lost
		// against form.css's (0,1,1). Padding kept with !important because
		// merchant themes routinely add their own textarea override too.
		$css .= '.p4all-form-wrap textarea.p4all-addon-message{flex:0 0 80%;width:80%;margin:6px 0 2px;padding:6px 8px !important;font-family:inherit;font-size:12px;border:1px solid currentColor;border-radius:4px;box-sizing:border-box;resize:vertical;cursor:text;color:inherit;background-color:inherit;text-align:left}';
		// Red glow when the shopper tried to move to step 2 without filling
		// in a required addon message. Cleared as soon as they start typing
		// (input listener in form.js). Same specificity bump so the border
		// override actually applies over form.css's textarea rule.
		$css .= '.p4all-form-wrap textarea.p4all-addon-message.is-invalid,.p4all-form-wrap textarea.p4all-addon-message:invalid{border-color:#d63638;box-shadow:0 0 0 2px rgba(214,54,56,.15)}';

		// Delivery slot booking picker : appears below the delivery methods
		// list when the picked mode carries data-slot-booking="1" (see
		// shortcode.php + form.js).
		// The picker is now nested INSIDE each .p4all-delivery <label>. That
		// label is a CSS grid (1fr auto — see form.css) so the picker must
		// span every column to break onto its own row and take the full
		// width beneath the delivery title / price. `background:transparent`
		// + `color:inherit` let the picker blend into the parent label's
		// current colours (which flip to the primary « active » palette when
		// the mode is checked — see form.css `.p4all-delivery:has(input:checked)`).
		$css .= '.p4all-delivery-slot{grid-column:1 / -1;margin:10px 0 4px;padding:12px 14px;background:transparent;color:inherit;border:1px solid rgba(255,255,255,.2);border-radius:6px}';
		$css .= '.p4all-delivery-slot-fields{display:flex;flex-wrap:wrap;gap:14px;align-items:flex-start}';
		$css .= '.p4all-delivery-slot-fields label,.p4all-delivery-slot-fields .p4all-slot-cal-wrap,.p4all-delivery-slot-fields .p4all-slot-time-wrap{display:flex;flex-direction:column;gap:4px;font-size:12px}';
		$css .= '.p4all-delivery-slot-fields select{padding:6px 8px;font-family:inherit;font-size:13px;border:1px solid #c3c4c7;border-radius:4px;background:#fff;color:#333;min-width:160px}';
		$css .= '.p4all-delivery-slot-error{margin:8px 0 0;color:#d63638;font-size:12px;font-weight:600}';
		// Popup month calendar (custom picker — native <input type=date>
		// can't visually disable closed days + holidays). The trigger button
		// shows the picked date (or « Choose a date » when empty) and opens
		// the popup on click ; the popup floats over the delivery mode box
		// via absolute positioning anchored on .p4all-slot-cal-wrap.
		$css .= '.p4all-slot-cal-wrap{position:relative;min-width:180px}';
		$css .= '.p4all-slot-cal-label{display:block}';
		$css .= '.p4all-slot-date-trigger{display:inline-flex;align-items:center;gap:8px;padding:6px 10px;background:#fff;color:#333;border:1px solid #c3c4c7;border-radius:4px;font-family:inherit;font-size:13px;cursor:pointer;min-width:180px;justify-content:space-between}';
		$css .= '.p4all-slot-date-trigger:hover,.p4all-slot-date-trigger[aria-expanded="true"]{border-color:var(--p4all-primary,#2271b1)}';
		// Same theme-button-reset story as the calendar day buttons : the
		// merchant's Elementor kit inflates every <button> to an oval slab
		// (see the trigger visible on the merchant screenshot). Scoped
		// override with high specificity + !important pins the trigger
		// back to a compact date-picker button.
		$css .= '.p4all-form-wrap button.p4all-slot-date-trigger{padding:6px 10px !important;min-width:180px !important;min-height:0 !important;height:auto !important;margin:0 !important;background:#fff !important;color:#333 !important;font-family:inherit !important;font-size:13px !important;font-weight:normal !important;line-height:1.4 !important;letter-spacing:normal !important;text-transform:none !important;box-shadow:none !important;border:1px solid #c3c4c7 !important;border-radius:4px !important;display:inline-flex !important;align-items:center !important;justify-content:space-between !important;gap:8px !important}';
		$css .= '.p4all-form-wrap button.p4all-slot-date-trigger:hover,.p4all-form-wrap button.p4all-slot-date-trigger[aria-expanded="true"]{border-color:var(--p4all-primary,#2271b1) !important}';
		$css .= '.p4all-slot-date-caret{color:#8c8f94;font-size:10px}';
		$css .= '.p4all-slot-cal-popup{position:absolute;top:100%;left:0;z-index:20;margin-top:4px;box-shadow:0 4px 12px rgba(0,0,0,.15);border-radius:6px}';
		$css .= '.p4all-slot-cal{background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:8px;color:#333;user-select:none;min-width:240px;max-width:280px}';
		$css .= '.p4all-slot-cal-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:6px}';
		$css .= '.p4all-slot-cal-nav{background:transparent;border:0;color:inherit;font-size:18px;line-height:1;padding:2px 8px;cursor:pointer;border-radius:4px}';
		$css .= '.p4all-slot-cal-nav:hover{background:#f0f0f1}';
		$css .= '.p4all-slot-cal-title{font-weight:600;font-size:13px;text-transform:capitalize}';
		$css .= '.p4all-slot-cal-dow{display:grid;grid-template-columns:repeat(7,1fr);gap:2px;font-size:10px;color:#8c8f94;text-align:center;margin-bottom:2px;text-transform:uppercase;letter-spacing:.03em}';
		$css .= '.p4all-slot-cal-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:2px}';
		$css .= '.p4all-slot-cal-pad{visibility:hidden}';
		$css .= '.p4all-slot-cal-day{background:#f6f7f7;border:1px solid transparent;color:#1d2327;font-size:12px;padding:6px 0;cursor:pointer;border-radius:4px;text-align:center}';
		$css .= '.p4all-slot-cal-day:hover:not(.is-disabled){background:var(--p4all-primary,#2271b1);color:#fff}';
		$css .= '.p4all-slot-cal-day.is-today{border-color:var(--p4all-primary,#2271b1);font-weight:700}';
		$css .= '.p4all-slot-cal-day.is-selected{background:var(--p4all-primary,#2271b1);color:#fff}';
		// One uniform grey state for every non-clickable day (before-lead
		// horizon, closed day of the week OR holiday). Kept plain — coloured
		// backgrounds + line-through decoration were tripping up some themes
		// and made the picker read as « broken ». The cursor + opacity are
		// enough to communicate « not selectable ».
		$css .= '.p4all-slot-cal-day.is-disabled,.p4all-slot-cal-day.is-holiday,.p4all-slot-cal-day.is-closed{opacity:.35;cursor:not-allowed;background:transparent;color:#8c8f94;text-decoration:none}';
		$css .= '.p4all-slot-cal-day.is-disabled:hover,.p4all-slot-cal-day.is-holiday:hover,.p4all-slot-cal-day.is-closed:hover{background:transparent;color:#8c8f94}';
		// The Elementor Hello theme (and most Elementor kits) pushes global
		// button padding / min-width / margin overrides that inflate every
		// <button> to ~200×60px. Left unchecked, that blows the 7-column
		// day grid to ~1400px wide and the day cells overflow past the
		// popup's white background (the picker looks « broken » — see the
		// screenshot the merchant sent). Two scoped rules with high
		// specificity + !important keep the calendar buttons compact.
		$css .= '.p4all-form-wrap .p4all-slot-cal button.p4all-slot-cal-day{padding:6px 0 !important;min-width:0 !important;min-height:0 !important;width:auto !important;height:auto !important;margin:0 !important;background:#f6f7f7 !important;color:#1d2327 !important;font-size:12px !important;line-height:1.2 !important;letter-spacing:normal !important;text-transform:none !important;box-shadow:none !important;border:1px solid transparent !important;border-radius:4px !important}';
		$css .= '.p4all-form-wrap .p4all-slot-cal button.p4all-slot-cal-nav{padding:2px 8px !important;min-width:0 !important;min-height:0 !important;width:auto !important;height:auto !important;margin:0 !important;background:transparent !important;color:inherit !important;font-size:18px !important;line-height:1 !important;letter-spacing:normal !important;text-transform:none !important;box-shadow:none !important;border:0 !important;border-radius:4px !important}';
		// Rebind the state-dependent visuals AFTER the reset above so
		// hover / selected / today / disabled still win. Same scope keeps
		// the specificity high enough to beat the theme.
		$css .= '.p4all-form-wrap .p4all-slot-cal button.p4all-slot-cal-day.is-today{border-color:var(--p4all-primary,#2271b1) !important;font-weight:700 !important}';
		$css .= '.p4all-form-wrap .p4all-slot-cal button.p4all-slot-cal-day.is-selected{background:var(--p4all-primary,#2271b1) !important;color:#fff !important}';
		$css .= '.p4all-form-wrap .p4all-slot-cal button.p4all-slot-cal-day:hover:not(.is-disabled){background:var(--p4all-primary,#2271b1) !important;color:#fff !important}';
		$css .= '.p4all-form-wrap .p4all-slot-cal button.p4all-slot-cal-day.is-disabled,.p4all-form-wrap .p4all-slot-cal button.p4all-slot-cal-day.is-holiday,.p4all-form-wrap .p4all-slot-cal button.p4all-slot-cal-day.is-closed{opacity:.35 !important;cursor:not-allowed !important;background:transparent !important;color:#8c8f94 !important}';
		// Grayed-out state for a delivery mode whose slot-booking NPA
		// restriction rejects the customer's zip. The inline error message
		// is populated by form.js and the radio input gets a `disabled`
		// attribute so it can't be picked from the keyboard either.
		// Full hide (not gray-out) when the customer's NPA isn't served by
		// this mode — merchant request. `hidden` alone is not enough because
		// `.p4all-delivery { display: grid }` upstream beats the browser's
		// default `[hidden] { display: none }` on specificity, so we double
		// up with an explicit rule on `.is-unavailable` (which the JS
		// toggles in lockstep with `hidden`). `!important` so any theme
		// override loses.
		$css .= '.p4all-delivery.is-unavailable,.p4all-delivery[hidden]{display:none !important}';
		$css .= '.p4all-delivery-unavailable{display:block;margin-top:4px;color:#d63638;font-weight:600;font-size:12px}';

		wp_add_inline_style( 'p4all-form-public', $css );

		// Variable-product runtime : reads every group's currently picked
		// option (or none, for optional groups), sums their prices for the
		// visible total, tightens the qty input's max to the minimum stock
		// across groups, and refreshes the description line under whichever
		// group just changed.
		wp_add_inline_script( 'p4all-form-public',
			'(function () {'
			. 'function formatPrice (v) {'
			. 'try {'
			. 'var cfg = (window.P4ALL_FORM && P4ALL_FORM.currency) || {};'
			. 'var d = parseInt(cfg.decimals, 10); if (isNaN(d)) d = 2;'
			. 'var ds = cfg.dec_sep || "."; var ts = cfg.thou_sep || "";'
			. 'var num = Number(v).toFixed(d).replace(".", " ");'
			. 'var parts = num.split(" ");'
			. 'parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ts);'
			. 'var body = parts.join(ds);'
			. 'var sym = cfg.symbol || ""; var pos = cfg.position || "before";'
			. 'return pos === "after" ? (body + " " + sym).trim() : (sym + " " + body).trim();'
			. '} catch (e) { return String(v); }'
			. '}'
			. 'function recomputeCard (card) {'
			. 'var groups = card.querySelectorAll(".p4all-variation-group");'
			// Simple products keep the merchant-set base price as the anchor;
			// variable products throw it away because the picked variation is
			// itself the absolute unit price (server logic in Totals.php does
			// the same : $unit = 0.0 then += each picked option's price).
			. 'var isVariable = groups.length > 0;'
			. 'var basePrice = parseFloat(card.getAttribute("data-base-price"));'
			. 'if (isNaN(basePrice)) { basePrice = 0; }'
			. 'var total = isVariable ? 0 : basePrice;'
			. 'var minStock = null;'
			. 'var comboParts = [];'   // gid:vid parts from stock-managed groups
			. 'groups.forEach(function (g) {'
			. 'var picked = g.querySelector(\'input[type="checkbox"]:checked\');'
			. 'if (!picked) {'
			. 'var sel = g.querySelector(".p4all-variation-select");'
			. 'if (sel && sel.options && sel.selectedIndex >= 0) { picked = sel.options[sel.selectedIndex]; }'
			. '}'
			. 'if (!picked) { return; }'
			. 'var val = picked.value || (picked.getAttribute ? picked.getAttribute("value") : "");'
			. 'if (val === "") { return; }'
			. 'var p = parseFloat(picked.getAttribute("data-price"));'
			. 'if (!isNaN(p)) { total += p; }'
			// When the group is NOT stock-managed via matrix, its per-option
			// stock still applies (fallback path). When it IS managed, we
			// ignore per-option stock — the matrix lookup below is authoritative.
			. 'if (g.getAttribute("data-stock-managed") === "1") {'
			. 'var gid = g.getAttribute("data-gid") || "";'
			. 'if (gid && val) { comboParts.push(gid + ":" + val); }'
			. '} else {'
			. 'var st = picked.getAttribute("data-stock");'
			. 'if (st !== null && st !== "") {'
			. 'var stInt = parseInt(st, 10);'
			. 'if (!isNaN(stInt) && (minStock === null || stInt < minStock)) { minStock = stInt; }'
			. '}'
			. '}'
			. '});'
			// If any stock-managed group is picked, look up the combo_key
			// in the matrix : missing key = unlimited, else the row wins.
			. 'if (comboParts.length > 0) {'
			. 'comboParts.sort();'
			. 'var comboKey = comboParts.join("|");'
			. 'var matrix = null;'
			. 'try { matrix = JSON.parse(card.getAttribute("data-stock-matrix") || "null"); } catch (_) {}'
			. 'if (matrix && matrix[comboKey]) {'
			. 'var row = matrix[comboKey];'
			. 'if (row.out_of_stock) { minStock = 0; }'
			. 'else if (row.stock_qty !== null && row.stock_qty !== undefined) {'
			. 'var mv = parseInt(row.stock_qty, 10);'
			. 'if (!isNaN(mv) && (minStock === null || mv < minStock)) { minStock = mv; }'
			. '}'
			. '}'
			. '}'
			// Add-on options : each ticked box / picked radio adds its
			// data-price either to the per-unit total (multiply=1, default)
			// or to the FIXED per-line fee (multiply=0, one-off). Also
			// reveal / hide the customer-message textarea tied to each
			// option flagged data-allow-message.
			. 'var fixedLineFee = 0;'
			. 'card.querySelectorAll(".p4all-addon-btn input").forEach(function (inp) {'
			. 'var textarea = inp.getAttribute("data-allow-message") === "1"'
			. '  ? card.querySelector(\'.p4all-addon-message[data-for="\' + inp.id + \'"]\')'
			. '  : null;'
			// data-message-required = "1" adds the browser-native required
			// attribute on the textarea only while the option is picked ;
			// hidden textareas must NOT stay marked required or HTML5 form
			// validation would trip on invisible fields.
			. 'var reqMsg = inp.getAttribute("data-message-required") === "1";'
			. 'if (inp.checked) {'
			. 'var ap = parseFloat(inp.getAttribute("data-price"));'
			. 'if (!isNaN(ap)) {'
			. 'if (inp.getAttribute("data-multiply") === "0") { fixedLineFee += ap; }'
			. 'else { total += ap; }'
			. '}'
			. 'if (textarea) {'
			. 'textarea.removeAttribute("hidden");'
			. 'if (reqMsg) { textarea.setAttribute("required", ""); textarea.setAttribute("aria-required", "true"); }'
			. 'else { textarea.removeAttribute("required"); textarea.removeAttribute("aria-required"); }'
			. '}'
			. '} else {'
			. 'if (textarea) {'
			. 'textarea.setAttribute("hidden", "");'
			. 'textarea.removeAttribute("required");'
			. 'textarea.removeAttribute("aria-required");'
			. 'textarea.value = "";'
			. 'textarea.classList.remove("is-invalid");'
			. '}'
			. '}'
			. '});'
			. 'var strong = card.querySelector(".p4all-product-price strong");'
			. 'if (strong) { strong.textContent = formatPrice(total); }'
			. 'var del = card.querySelector(".p4all-product-price del"); if (del) { del.remove(); }'
			// Expose the effective PER-UNIT price + the FIXED per-line fee so
			// form.js can compute line total = qty*unit + fixed. Without these
			// the running total falls back to the merchant-set base price and
			// ignores variations + add-ons entirely.
			. 'card.setAttribute("data-effective-price", String(total));'
			. 'card.setAttribute("data-fixed-line-fee", String(fixedLineFee));'
			. 'var qty = card.querySelector(".p4all-qty-input");'
			. 'if (qty) {'
			. 'if (minStock !== null) { qty.setAttribute("max", String(minStock)); if (parseInt(qty.value || "0", 10) > minStock) { qty.value = String(minStock); } }'
			. 'else { qty.removeAttribute("max"); }'
			. 'try { qty.dispatchEvent(new Event("input", { bubbles: true })); } catch (_) {}'
			. '}'
			// Low-stock hint under the qty input : « Plus que N en stock »
			// when 2 ≤ stock ≤ 10, « Dernier en stock » (red) when stock=1,
			// hidden otherwise. Threshold hard-coded here — merchants can
			// filter it via `p4all_form_stock_hint_threshold` later if we
			// need to expose the knob.
			. 'var hint = card.querySelector(".p4all-stock-hint");'
			. 'if (hint) {'
			. 'if (minStock !== null && minStock >= 1 && minStock <= 10) {'
			. 'var i18n = (window.P4ALL_FORM && P4ALL_FORM.i18n) || {};'
			. 'if (minStock === 1) {'
			. 'hint.textContent = i18n.stock_last || "Last one";'
			. 'hint.classList.add("is-last");'
			. '} else {'
			. 'var tpl = i18n.stock_remaining || "Only %d left";'
			. 'hint.textContent = tpl.replace("%d", String(minStock));'
			. 'hint.classList.remove("is-last");'
			. '}'
			. 'hint.removeAttribute("hidden");'
			. '} else {'
			. 'hint.textContent = "";'
			. 'hint.setAttribute("hidden", "");'
			. 'hint.classList.remove("is-last");'
			. '}'
			. '}'
			. '}'
			. 'function handle (input) {'
			. 'var group = input.closest ? input.closest(".p4all-variation-group") : null;'
			. 'if (group) {'
			. 'var descEl = group.querySelector(".p4all-variation-desc");'
			. 'if (descEl) {'
			. 'var desc = input.getAttribute("data-desc") || "";'
			. 'if (desc) { descEl.textContent = desc; descEl.removeAttribute("hidden"); }'
			. 'else { descEl.textContent = ""; descEl.setAttribute("hidden", ""); }'
			. '}'
			. '}'
			. 'var card = input.closest ? input.closest(".p4all-product") : null;'
			. 'if (card) { recomputeCard(card); }'
			. '}'
			. 'document.addEventListener("change", function (e) {'
			. 'var t = e.target;'
			. 'if (!t || !t.matches) return;'
			. 'if (t.matches(\'.p4all-variation-group input[type="checkbox"]\')) { handle(t); }'
			. 'else if (t.matches(".p4all-variation-select")) {'
			. 'var opt = t.options[t.selectedIndex]; if (opt) { handle(opt); }'
			. '}'
			// Add-on option toggled (checkbox or radio) : recompute the card
			// total, which also opens / closes any message textarea tied
			// to the option (via data-allow-message + [data-for]).
			. 'else if (t.matches(".p4all-addon-btn input")) {'
			. 'var acard = t.closest ? t.closest(".p4all-product") : null;'
			. 'if (acard) { recomputeCard(acard); }'
			. '}'
			. '});'
			// The customer-message textarea now sits INSIDE the .p4all-addon-btn
			// <label>. Any click on the textarea would otherwise bubble to
			// the label and toggle the addon input off — which hides the
			// textarea the customer just tried to type into. Stop the click
			// (+ mousedown, since some browsers fire label-forwarding on
			// mousedown too) in the capture phase so it never reaches the
			// label.
			. 'function stopIfMessage (e) {'
			. 'var t = e.target;'
			. 'if (t && t.classList && t.classList.contains("p4all-addon-message")) { e.stopPropagation(); }'
			. '}'
			. 'document.addEventListener("click", stopIfMessage, true);'
			. 'document.addEventListener("mousedown", stopIfMessage, true);'
			. 'document.addEventListener("touchstart", stopIfMessage, true);'
			// Initial pass on page load : compute price + stock hint for
			// every product card with variations OR add-ons so the base
			// price reflects the default state without waiting for the
			// customer to change anything.
			. 'function initialPass () {'
			. 'document.querySelectorAll(".p4all-product").forEach(function (card) {'
			. 'if (card.querySelector(".p4all-variation-group") || card.querySelector(".p4all-addon-group") || card.querySelector(".p4all-addon-btn")) { recomputeCard(card); }'
			. '});'
			. '}'
			. 'if (document.readyState === "loading") {'
			. 'document.addEventListener("DOMContentLoaded", initialPass);'
			. '} else { initialPass(); }'
			. '})();'
		);

		// Sanitize currency options before passing to JS (sanitize on retrieval, values go to JSON).
		$currency_symbol   = sanitize_text_field( (string) Schema::get( 'currency_symbol', 'CHF' ) );
		$currency_position = sanitize_key( (string) Schema::get( 'currency_position', 'before' ) );
		$currency_decimals = absint( Schema::get( 'currency_decimals', 2 ) );
		$currency_dec_sep  = sanitize_text_field( (string) Schema::get( 'currency_dec_sep', '.' ) );
		$currency_thou_sep = sanitize_text_field( (string) Schema::get( 'currency_thou_sep', "'" ) );

		if ( ! in_array( $currency_position, [ 'before', 'after' ], true ) ) {
			$currency_position = 'before';
		}
		if ( $currency_decimals > 6 ) {
			$currency_decimals = 2;
		}

		wp_localize_script( 'p4all-form-public', 'P4ALL_FORM', [
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'i18n'     => [
				'choose_product'  => esc_html__( 'Choose at least one product.', 'pay4all-form' ),
				'choose_delivery' => esc_html__( 'Choose a delivery method.', 'pay4all-form' ),
				'fix_errors'      => esc_html__( 'Correct the errors before continuing.', 'pay4all-form' ),
				'submitting'      => esc_html__( 'Sending…', 'pay4all-form' ),
				'submit'          => esc_html__( 'Confirm order', 'pay4all-form' ),
				'next'            => esc_html__( 'Next', 'pay4all-form' ),
				'back'            => esc_html__( 'Previous', 'pay4all-form' ),
				'subtotal'        => esc_html__( 'Subtotal', 'pay4all-form' ),
				'delivery'        => esc_html__( 'Delivery', 'pay4all-form' ),
				'total'           => esc_html__( 'Total', 'pay4all-form' ),
				// Row label shown in the client-side recap when a promo
				// code is applied (JS renders « Promo code [SUMMER26] »).
				'promo_row'       => esc_html__( 'Promo code', 'pay4all-form' ),
				// Weight row shown on the order summary above the delivery
				// price when the cart total weight is greater than 0. The
				// weight_unit key below tells the JS which unit to append.
				'total_weight'    => esc_html__( 'Weight', 'pay4all-form' ),
				// VAT breakdown lines shown above the total when the merchant
				// enabled the « Activer la TVA » toggle. %s = rate (e.g. 8.1).
				/* translators: %s = VAT rate */
				'vat_line'        => esc_html__( 'incl. VAT %s%%', 'pay4all-form' ),
				// Hint bar above the payment methods when the cart holds a
				// subscription : recurring billing only works with a card,
				// so the other methods are locked.
				'subscription_card_only' => esc_html__( 'Subscription in cart: recurring billing requires a bank card via Stripe.', 'pay4all-form' ),
				'required'        => esc_html__( '*', 'pay4all-form' ),
				'network_error'   => esc_html__( 'Network error, please try again.', 'pay4all-form' ),
				// Editable-cart labels used inside the summary step (step 5).
				// The row now shows only a qty input + trash icon — no +/- pill
				// buttons — so `remove` is the only cart-editing label needed.
				'remove'          => esc_html__( 'Remove this product', 'pay4all-form' ),
				// Low-stock hint displayed under the qty input on any
				// stock-managed line (variable products with picked combo
				// or simple products). Threshold hard-coded to 10 in the
				// runtime — anything above stays silent.
				'stock_last'      => esc_html__( 'Last one in stock', 'pay4all-form' ),
				/* translators: %d = units left in stock */
				'stock_remaining' => esc_html__( 'Only %d left in stock', 'pay4all-form' ),
				// Shown near the « Suivant » button when the shopper picked
				// an add-on flagged « Champ obligatoire » but left the
				// associated message textarea empty.
				'message_required'        => esc_html__( 'Please fill in the required message.', 'pay4all-form' ),
				// Delivery slot-booking picker labels (Réglages › Horaires
				// et lieux de livraison + per-delivery toggle).
				'slot_pick_date'          => esc_html__( '— Choose a date —', 'pay4all-form' ),
				'slot_pick_time'          => esc_html__( '— Choose a slot —', 'pay4all-form' ),
				'slot_pick_date_required' => esc_html__( 'Please choose a delivery date.', 'pay4all-form' ),
				'slot_pick_time_required' => esc_html__( 'Please choose a time slot.', 'pay4all-form' ),
				'slot_holiday'            => esc_html__( 'This day is a public holiday / vacation.', 'pay4all-form' ),
				'slot_closed'             => esc_html__( 'No time slot available for this day.', 'pay4all-form' ),
				// Shown when every slot on the chosen day sits inside the
				// merchant's notice period (delivery_lead_minutes).
				'slot_lead_time'          => esc_html__( 'No slot available for this date (please respect the order lead time).', 'pay4all-form' ),
				'slot_npa_ko'             => esc_html__( 'Your postal code is not served by this delivery mode.', 'pay4all-form' ),
				// Inline label attached to a delivery-mode option that gets
				// grayed out because the customer's NPA isn't served.
				'slot_delivery_unavailable' => esc_html__( 'We do not deliver to this address.', 'pay4all-form' ),
				// Rendered inside the delivery step when EVERY mode has been
				// hidden by the NPA / country filters, so the customer knows
				// they can't proceed until they change their address.
				'no_delivery_here'        => esc_html__( 'We do not deliver to this address. Change your postal code or country to see available delivery methods.', 'pay4all-form' ),
				// Slot info shown in the client-side order summary once the
				// picker has been validated.
				'slot_summary_date'       => esc_html__( 'Delivery date', 'pay4all-form' ),
				'slot_summary_time'       => esc_html__( 'Delivery time', 'pay4all-form' ),
				// Inline month calendar labels (custom picker built in JS
				// because native <input type=date> can't visually disable
				// specific dates).
				'slot_cal_prev'           => esc_html__( 'Previous month', 'pay4all-form' ),
				'slot_cal_next'           => esc_html__( 'Next month', 'pay4all-form' ),
				'slot_cal_months'         => [
					esc_html__( 'January',   'pay4all-form' ),
					esc_html__( 'February',   'pay4all-form' ),
					esc_html__( 'March',      'pay4all-form' ),
					esc_html__( 'April',     'pay4all-form' ),
					esc_html__( 'May',       'pay4all-form' ),
					esc_html__( 'June',      'pay4all-form' ),
					esc_html__( 'July',   'pay4all-form' ),
					esc_html__( 'August',      'pay4all-form' ),
					esc_html__( 'September', 'pay4all-form' ),
					esc_html__( 'October',   'pay4all-form' ),
					esc_html__( 'November',  'pay4all-form' ),
					esc_html__( 'December',  'pay4all-form' ),
				],
				'slot_cal_dow'            => [
					esc_html__( 'Mo', 'pay4all-form' ),
					esc_html__( 'Tu', 'pay4all-form' ),
					esc_html__( 'We', 'pay4all-form' ),
					esc_html__( 'Th', 'pay4all-form' ),
					esc_html__( 'Fr', 'pay4all-form' ),
					esc_html__( 'Sa', 'pay4all-form' ),
					esc_html__( 'Su', 'pay4all-form' ),
				],
				// Short cadence label appended under subscription line totals
				// on mixed carts and under the grand Total when the cart is
				// 100 % subscription. Kept short (« /week », « /month »...) so
				// it fits below the amount without wrapping.
				'subscription_per_day'      => esc_html__( '/day',       'pay4all-form' ),
				'subscription_per_week'     => esc_html__( '/week',      'pay4all-form' ),
				'subscription_per_month'    => esc_html__( '/month',     'pay4all-form' ),
				'subscription_per_quarter'  => esc_html__( '/quarter',   'pay4all-form' ),
				'subscription_per_semester' => esc_html__( '/semester',  'pay4all-form' ),
				'subscription_per_year'     => esc_html__( '/year',      'pay4all-form' ),
			],
			'currency' => [
				'symbol'   => $currency_symbol,
				'position' => $currency_position,
				'decimals' => $currency_decimals,
				'dec_sep'  => $currency_dec_sep,
				'thou_sep' => $currency_thou_sep,
			],
			// Weight unit (kg / lb) picked under Settings > Currency &
			// weight. Consumed by the JS summary to append the unit next
			// to the aggregated cart weight — shown only when > 0.
			'weight_unit' => (string) \Pay4All\Form\Admin\Settings\Schema::get( 'weight_unit', 'kg' ),
		] );
	}
}
