<?php
namespace Pay4All\Form\Frontend;

use Pay4All\Form\Admin\Settings\Schema;
use Pay4All\Form\Domain\Language;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Two public shortcodes for standalone customer signup (no order required).
 *
 *   [pay4all_signup fields="firstname,lastname,phone" title="…" button="…"
 *                   newsletter="yes|no" success="…"]
 *       Renders an inline signup form. E-mail is always required ; the
 *       admin picks which of firstname / lastname / phone appear via the
 *       `fields` attribute. Language is auto-detected via Domain\Language::current()
 *       (WPML / Polylang / site locale — same helper used by the order form).
 *       The « I want to receive promotional e-mails » checkbox was removed :
 *       signing up is implicit opt-in. `newsletter="no"` forces opt-out
 *       for contact-only signups.
 *
 *   [pay4all_signup_qr url="https://…" size="200" caption="…"]
 *       Renders a QR-code image (via api.qrserver.com — same service the
 *       Pro plugin's ticket module already uses) pointing at a URL that
 *       hosts the full signup form. Defaults to the current permalink so
 *       the merchant can drop it on any page without an explicit URL.
 *
 * Both shortcodes share the AJAX endpoint p4all_signup handled by
 * SignupAjax::handle().
 */
final class Signup {

	public const TAG_FORM = 'pay4all_signup';
	public const TAG_QR   = 'pay4all_signup_qr';

	public static function register() : void {
		add_shortcode( self::TAG_FORM, [ self::class, 'render_form' ] );
		add_shortcode( self::TAG_QR,   [ self::class, 'render_qr' ] );
	}

	// ------------------------------------------------------------------
	// [pay4all_signup]
	// ------------------------------------------------------------------

	public static function render_form( $atts ) : string {
		$atts = shortcode_atts( [
			'fields'      => '',
			'title'       => '',
			'button'      => '',
			'newsletter'  => 'check',
			'success'     => '',
			// Labels-into-placeholders is the DEFAULT behaviour :
			// merchant-facing tests showed the placeholder pattern
			// reads cleaner across themes. Set `hide_labels="no"`
			// to opt back into the classic « label above input »
			// stack for accessibility or brand reasons.
			'hide_labels' => 'yes',
		], (array) $atts, self::TAG_FORM );

		$hide_labels = ( $atts['hide_labels'] !== 'no' && $atts['hide_labels'] !== '0' );

		// Fields the merchant asked for on top of the always-shown email.
		$allowed_extras = [ 'firstname', 'lastname', 'phone' ];
		$requested      = array_map( 'trim', explode( ',', strtolower( (string) $atts['fields'] ) ) );
		$extras         = array_values( array_intersect( $allowed_extras, $requested ) );

		// Newsletter opt-in : the checkbox « I want to receive promotional
		// e-mails » was removed everywhere — signing up is implicit
		// consent (merchant decision, keeps forms compact). The attribute
		// still accepts `no` to force opt-out for merchants who want a
		// contact-only signup without newsletter enrolment. `check` is
		// kept as an alias of `yes` for backwards compat on shortcodes
		// authored before the checkbox was retired.
		$newsletter_mode = ( $atts['newsletter'] === 'no' ) ? 'no' : 'yes';

		// Title defaults to empty — the merchant can still opt in with
		// title="..." but the base shortcode renders a chrome-free form
		// suitable for embedding under an existing heading.
		$title   = trim( (string) $atts['title'] );

		// Button label resolution :
		//   1. shortcode attribute button="..." (highest priority)
		//   2. global per-language map signup_button_label[ $lang ]
		//   3. same map's entry for the merchant's primary language
		//   4. gettext `__( 'Sign up' )` in the current locale
		$labels_map = (array) Schema::get( 'signup_button_label', [] );
		$current_lang = Language::current();
		$primary_lang = Language::primary();
		if ( trim( (string) $atts['button'] ) !== '' ) {
			$button = (string) $atts['button'];
		} elseif ( ! empty( $labels_map[ $current_lang ] ) ) {
			$button = (string) $labels_map[ $current_lang ];
		} elseif ( ! empty( $labels_map[ $primary_lang ] ) ) {
			$button = (string) $labels_map[ $primary_lang ];
		} else {
			$button = __( 'Sign up', 'pay4all-form' );
		}

		// Button colours : empty settings mean « keep the CSS variable
		// defaults » (var(--p4all-btn-next-*)). Non-empty values are
		// injected as inline styles with `!important` so they beat merchant
		// themes that repaint every <button> globally.
		$btn_bg   = trim( (string) Schema::get( 'signup_button_bg', '' ) );
		$btn_text = trim( (string) Schema::get( 'signup_button_text', '' ) );
		$btn_style = '';
		if ( $btn_bg   !== '' ) { $btn_style .= 'background:' . $btn_bg . ' !important;'; }
		if ( $btn_text !== '' ) { $btn_style .= 'color:'      . $btn_text . ' !important;'; }

		$success = trim( (string) $atts['success'] ) !== '' ? (string) $atts['success'] : __( 'Thank you, your registration has been recorded.', 'pay4all-form' );

		// Compact mode : when the merchant only asks for the e-mail (no
		// extras), we render an inline layout with the submit button
		// glued to the LEFT of the input, and hide the field label
		// (visually — still readable by screen readers). The placeholder
		// « E-Mail » carries the label visually.
		$compact = empty( $extras );

		$uid   = 'p4all-signup-' . wp_generate_password( 8, false, false );
		$nonce = wp_create_nonce( 'p4all_signup' );
		$lang  = Language::current();

		self::enqueue_assets();

		$wrap_class = 'p4all-signup-wrap' . ( $compact ? ' is-compact' : '' );

		ob_start();

		// Bulletproof inline critical CSS : the wp_add_inline_style path
		// in enqueue_assets() misses page-builder shortcodes rendered
		// before wp_enqueue_scripts (Elementor's Shortcode widget among
		// others). Emitting the compact-mode rules inline right next to
		// the wrap guarantees they land in the DOM. Scoped per-instance
		// via $uid so multiple copies on the same page don't collide.
		if ( $compact ) :
			$scope = '#' . $uid . '.is-compact';
		?>
		<style>
			<?php echo esc_html( $scope ); ?> .p4all-signup-form{display:flex !important;flex-wrap:wrap !important;gap:0 !important;align-items:stretch !important;width:100%;margin:0 !important;}
			<?php echo esc_html( $scope ); ?> .p4all-signup-row{flex:1 1 auto !important;min-width:0 !important;margin:0 !important;padding:0 !important;display:block !important;width:auto !important;}
			<?php echo esc_html( $scope ); ?> .p4all-signup-actions{flex:0 0 auto !important;margin:0 !important;padding:0 !important;display:block !important;width:auto !important;}
			<?php echo esc_html( $scope ); ?> .p4all-signup-form input[type="email"]{border-radius:6px 0 0 6px !important;border:1px solid rgba(0,0,0,.15) !important;border-right:0 !important;height:48px !important;line-height:normal !important;margin:0 !important;width:100% !important;box-sizing:border-box !important;padding:0 14px !important;font-size:16px !important;background:var(--p4all-field-bg,#f5f5f5);color:var(--p4all-field-text,#333);font-family:inherit;}
			<?php echo esc_html( $scope ); ?> .p4all-signup-submit{border-radius:0 6px 6px 0 !important;height:48px !important;line-height:normal !important;padding:0 18px !important;white-space:nowrap !important;margin:0 !important;width:auto !important;display:inline-block !important;background:var(--p4all-btn-next-bg,#2271b1);color:var(--p4all-btn-next-text,#fff);border:0;font-family:inherit;font-size:15px;font-weight:600;cursor:pointer;-webkit-appearance:none;appearance:none;}
			<?php echo esc_html( $scope ); ?> .p4all-signup-submit:hover{filter:brightness(1.05);}
			<?php echo esc_html( $scope ); ?> .p4all-signup-submit:disabled{opacity:.6;cursor:not-allowed;}
			<?php echo esc_html( $scope ); ?> .p4all-signup-msg{flex:1 0 100% !important;order:999 !important;margin-top:10px !important;padding:10px 12px;border-radius:6px;font-size:14px;}
			<?php echo esc_html( $scope ); ?> .p4all-signup-msg.is-error{background:var(--p4all-alert-bg,#fff4f4);color:var(--p4all-alert-text,#990000);border:1px solid rgba(214,54,56,.35);}
			@media (max-width: 380px) {
				<?php echo esc_html( $scope ); ?> .p4all-signup-row{flex:1 0 100% !important;}
				<?php echo esc_html( $scope ); ?> .p4all-signup-form input[type="email"]{border-radius:6px !important;border-right:1px solid rgba(0,0,0,.15) !important;}
				<?php echo esc_html( $scope ); ?> .p4all-signup-submit{border-radius:6px !important;width:100% !important;margin-top:8px !important;}
			}
		</style>
		<?php endif; ?>

		<div class="<?php echo esc_attr( $wrap_class ); ?>" id="<?php echo esc_attr( $uid ); ?>">
			<?php if ( $title !== '' ) : ?>
				<h3 class="p4all-signup-title"><?php echo esc_html( $title ); ?></h3>
			<?php endif; ?>

			<form class="p4all-signup-form" novalidate>
				<input type="hidden" name="action"   value="p4all_signup">
				<input type="hidden" name="_nonce"   value="<?php echo esc_attr( $nonce ); ?>">
				<input type="hidden" name="lang"     value="<?php echo esc_attr( $lang ); ?>">
				<input type="hidden" name="source"   value="signup_form">
				<input type="hidden" name="opt_in" value="<?php echo $newsletter_mode === 'no' ? '0' : '1'; ?>">

				<?php // Honeypot : real users leave it empty, bots fill everything. ?>
				<div class="p4all-signup-hp" aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden;">
					<label>Do not fill this field:
						<input type="text" name="p4all_website" tabindex="-1" autocomplete="off" value="">
					</label>
				</div>

				<div class="p4all-signup-row">
					<?php if ( $compact ) : ?>
						<?php // Compact mode : no visible label, placeholder + aria-label carry the meaning. ?>
						<input type="email" name="email" required autocomplete="email" inputmode="email"
						       placeholder="<?php esc_attr_e( 'E-Mail', 'pay4all-form' ); ?>"
						       aria-label="<?php esc_attr_e( 'E-mail', 'pay4all-form' ); ?>">
					<?php else : ?>
						<label>
							<span class="p4all-signup-label<?php echo $hide_labels ? ' is-sr-only' : ''; ?>">
								<?php esc_html_e( 'E-mail', 'pay4all-form' ); ?>
								<?php if ( ! $hide_labels ) : ?><span class="p4all-signup-req">*</span><?php endif; ?>
							</span>
							<input type="email" name="email" required autocomplete="email" inputmode="email"
							       placeholder="<?php esc_attr_e( 'E-Mail', 'pay4all-form' ); ?>">
						</label>
					<?php endif; ?>
				</div>

				<?php
				// Per-extra-field rendering. When `hide_labels="yes"`,
				// the label text moves into the input's placeholder
				// attribute and the visible label is wrapped with the
				// `is-sr-only` class (visually hidden but readable by
				// screen readers).
				$extras_map = [
					'firstname' => [ __( 'First name', 'pay4all-form' ), 'text', 'given-name' ],
					'lastname'  => [ __( 'Last name',  'pay4all-form' ), 'text', 'family-name' ],
					'phone'     => [ __( 'Phone',      'pay4all-form' ), 'tel',  'tel' ],
				];
				foreach ( $extras_map as $key => $meta ) {
					if ( ! in_array( $key, $extras, true ) ) { continue; }
					[ $field_label, $input_type, $autocomplete ] = $meta;
					?>
					<div class="p4all-signup-row">
						<label>
							<span class="p4all-signup-label<?php echo $hide_labels ? ' is-sr-only' : ''; ?>"><?php echo esc_html( $field_label ); ?></span>
							<input type="<?php echo esc_attr( $input_type ); ?>"
							       name="<?php echo esc_attr( $key ); ?>"
							       autocomplete="<?php echo esc_attr( $autocomplete ); ?>"
							       <?php if ( $hide_labels ) : ?>placeholder="<?php echo esc_attr( $field_label ); ?>"<?php endif; ?>>
						</label>
					</div>
					<?php
				}
				?>

				<div class="p4all-signup-row p4all-signup-actions">
					<button type="submit" class="p4all-signup-submit"
					        <?php if ( $btn_style !== '' ) : ?>style="<?php echo esc_attr( $btn_style ); ?>"<?php endif; ?>>
						<?php echo esc_html( $button ); ?>
					</button>
				</div>

				<div class="p4all-signup-msg" role="status" aria-live="polite" hidden></div>
			</form>

			<?php // Success panel : replaces the form once the signup succeeds. ?>
			<div class="p4all-signup-success" role="status" aria-live="polite" hidden>
				<div class="p4all-signup-success-text"></div>
			</div>
		</div>

		<script>
		(function () {
			var root = document.getElementById(<?php echo wp_json_encode( $uid ); ?>);
			if (!root) { return; }
			var form = root.querySelector('.p4all-signup-form');
			var msg  = root.querySelector('.p4all-signup-msg');
			var btn  = root.querySelector('.p4all-signup-submit');
			var successPanel = root.querySelector('.p4all-signup-success');
			var successText  = <?php echo wp_json_encode( $success ); ?>;
			var i18nSubmitting = <?php echo wp_json_encode( __( 'Sending…', 'pay4all-form' ) ); ?>;
			var i18nOriginal   = btn ? btn.textContent : '';
			var i18nNetwork    = <?php echo wp_json_encode( __( 'Network error, please try again.', 'pay4all-form' ) ); ?>;

			function setError (text) {
				if (!msg) { return; }
				msg.textContent = text;
				msg.hidden = false;
				msg.className = 'p4all-signup-msg is-error';
			}
			function showSuccess (text) {
				// Replace the form with the success panel — the visitor
				// has nothing left to do here, showing the reset form
				// is confusing on mobile (looks like the send failed).
				if (form)         { form.style.display = 'none'; }
				if (successPanel) {
					var slot = successPanel.querySelector('.p4all-signup-success-text');
					if (slot) { slot.textContent = text; }
					successPanel.hidden = false;
					// Scroll the panel into view on small screens where
					// the form filled the whole viewport.
					try { successPanel.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (_) {}
				}
			}

			form.addEventListener('submit', function (e) {
				e.preventDefault();
				if (btn) { btn.disabled = true; btn.textContent = i18nSubmitting; }
				if (msg) { msg.hidden = true; msg.textContent = ''; }

				var data = new FormData(form);
				fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
					method: 'POST',
					credentials: 'same-origin',
					body: data
				}).then(function (r) { return r.json().catch(function () { return null; }); })
				  .then(function (payload) {
					if (payload && payload.success) {
						form.reset();
						showSuccess(successText);
					} else {
						var err = (payload && payload.data && payload.data.message)
							? payload.data.message
							: i18nNetwork;
						setError(err);
						if (btn) { btn.disabled = false; btn.textContent = i18nOriginal; }
					}
				  }).catch(function () {
					setError(i18nNetwork);
					if (btn) { btn.disabled = false; btn.textContent = i18nOriginal; }
				  });
			});
		})();
		</script>
		<?php
		return (string) ob_get_clean();
	}

	// ------------------------------------------------------------------
	// [pay4all_signup_qr]
	// ------------------------------------------------------------------

	public static function render_qr( $atts ) : string {
		$atts = shortcode_atts( [
			'url'     => '',
			'size'    => '200',
			'caption' => '',
			'alt'     => '',
		], (array) $atts, self::TAG_QR );

		$url = trim( (string) $atts['url'] );
		if ( $url === '' ) {
			// Default to the current permalink so the merchant can drop the
			// shortcode on the same page that hosts the signup form (or on
			// a printable poster page).
			$url = (string) ( get_permalink() ?: home_url( '/' ) );
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return '<p class="p4all-error">' . esc_html__( 'Invalid QR-code URL.', 'pay4all-form' ) . '</p>';
		}

		$size = max( 80, min( 800, (int) $atts['size'] ) );
		$alt  = trim( (string) $atts['alt'] ) !== ''
			? (string) $atts['alt']
			: __( 'Scan to sign up', 'pay4all-form' );

		$qr_src = add_query_arg( [
			'size'   => $size . 'x' . $size,
			'margin' => 8,
			'ecc'    => 'M',
			'data'   => $url,
		], 'https://api.qrserver.com/v1/create-qr-code/' );

		self::enqueue_assets();

		ob_start();
		?>
		<div class="p4all-signup-qr">
			<img src="<?php echo esc_url( $qr_src ); ?>"
			     width="<?php echo (int) $size; ?>"
			     height="<?php echo (int) $size; ?>"
			     alt="<?php echo esc_attr( $alt ); ?>"
			     loading="lazy" decoding="async">
			<?php if ( trim( (string) $atts['caption'] ) !== '' ) : ?>
				<div class="p4all-signup-qr-caption"><?php echo esc_html( (string) $atts['caption'] ); ?></div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	// ------------------------------------------------------------------
	// Inline CSS. Emitted once per page via a static guard so both
	// shortcodes (or several instances of the same one) share a single
	// <style> block.
	// ------------------------------------------------------------------

	private static function enqueue_assets() : void {
		static $done = false;
		if ( $done ) { return; }
		$done = true;

		// Reuse the color-vars stylesheet already registered by
		// Frontend\Assets so the signup form matches the main form's
		// palette (Réglages › Couleur). Silently noop if the handle
		// isn't registered (e.g. someone yanked Assets::register()).
		if ( wp_style_is( 'p4all-form-public', 'registered' ) ) {
			wp_enqueue_style( 'p4all-form-public' );
		}

		// Wrapper : transparent by default so the form blends into
		// whatever background the merchant's theme (or the page section)
		// provides. Standalone-endpoint page adds its own white surface
		// via a dedicated `.p4all-signup-page .p4all-signup-wrap` rule.
		$css  = '.p4all-signup-wrap{background:transparent;color:var(--p4all-form-text,inherit);padding:0;max-width:480px;width:100%;box-sizing:border-box;}';
		$css .= '.p4all-signup-title{margin:0 0 16px;font-size:20px;font-weight:600;color:inherit;line-height:1.3;}';
		$css .= '.p4all-signup-form{display:flex;flex-direction:column;gap:14px;}';
		$css .= '.p4all-signup-row label{display:flex;flex-direction:column;gap:6px;font-size:14px;}';
		$css .= '.p4all-signup-label{font-weight:500;color:inherit;}';
		// Visually-hidden helper (WCAG SR-only pattern) : kept in DOM
		// for screen readers when the visible label is suppressed via
		// hide_labels="yes" (used on the standalone QR endpoint).
		$css .= '.p4all-signup-label.is-sr-only{position:absolute !important;width:1px !important;height:1px !important;padding:0 !important;margin:-1px !important;overflow:hidden !important;clip:rect(0,0,0,0) !important;white-space:nowrap !important;border:0 !important;}';
		$css .= '.p4all-signup-req{color:#d63638;}';
		// Inputs : 16 px font-size is the iOS threshold BELOW which Safari
		// zooms the viewport on focus (annoying UX on smartphones). Padding
		// bumped to 12 px vertical → 44 px tap target (Apple HIG minimum).
		$css .= '.p4all-signup-form input[type="email"],.p4all-signup-form input[type="text"],.p4all-signup-form input[type="tel"]{padding:12px 14px;min-height:44px;border:1px solid rgba(0,0,0,.15);border-radius:6px;background:var(--p4all-field-bg,#f5f5f5);color:var(--p4all-field-text,#333);font-family:inherit;font-size:16px;line-height:1.4;box-sizing:border-box;width:100%;-webkit-appearance:none;appearance:none;}';
		$css .= '.p4all-signup-form input:focus{outline:2px solid var(--p4all-primary,#2271b1);outline-offset:1px;}';
		$css .= '.p4all-signup-actions{margin-top:8px;}';
		// Button : full-width on mobile via a media query below, but even
		// on desktop the tap target respects 44 px (accessibility).
		$css .= '.p4all-signup-submit{background:var(--p4all-btn-next-bg,#2271b1);color:var(--p4all-btn-next-text,#fff);border:0;border-radius:6px;padding:12px 22px;min-height:48px;font-family:inherit;font-size:16px;font-weight:600;cursor:pointer;-webkit-appearance:none;appearance:none;}';
		$css .= '.p4all-signup-submit:hover{filter:brightness(1.05);}';
		$css .= '.p4all-signup-submit:disabled{opacity:.6;cursor:not-allowed;}';
		$css .= '.p4all-signup-msg{margin-top:10px;padding:12px 14px;border-radius:6px;font-size:14px;line-height:1.4;}';
		$css .= '.p4all-signup-msg.is-error{background:var(--p4all-alert-bg,#fff4f4);color:var(--p4all-alert-text,#990000);border:1px solid rgba(214,54,56,.35);}';
		// Success panel (replaces the form once signup succeeds).
		// `[hidden]` guard : the block's own `display:flex` would otherwise
		// beat the browser's default `[hidden]{display:none}` on specificity
		// and the panel would leak before the AJAX succeeds.
		$css .= '.p4all-signup-success[hidden]{display:none;}';
		$css .= '.p4all-signup-success{display:flex;flex-direction:column;align-items:center;text-align:center;gap:16px;padding:32px 20px;background:#edfaef;border:1px solid #c9edcf;border-radius:8px;color:#0a5c22;}';
		$css .= '.p4all-signup-success-icon{color:#0a7d3e;line-height:0;}';
		$css .= '.p4all-signup-success-text{font-size:17px;font-weight:500;line-height:1.5;max-width:36ch;}';
		// QR block.
		$css .= '.p4all-signup-qr{display:inline-flex;flex-direction:column;align-items:center;gap:8px;padding:12px;background:#fff;border:1px solid #dcdcde;border-radius:8px;}';
		$css .= '.p4all-signup-qr img{display:block;width:auto;height:auto;max-width:100%;}';
		$css .= '.p4all-signup-qr-caption{font-size:12px;color:#50575e;text-align:center;max-width:200px;}';
		// Mobile refinements (<= 600 px) : shrink the wrapper padding and
		// stretch the submit button so the primary CTA is thumb-reachable
		// across the width of the screen.
		$css .= '@media (max-width: 600px){';
		$css .=   '.p4all-signup-title{font-size:18px;margin-bottom:12px;}';
		$css .=   '.p4all-signup-submit{width:100%;}';
		$css .=   '.p4all-signup-success{padding:28px 16px;gap:14px;}';
		$css .=   '.p4all-signup-success-text{font-size:16px;}';
		$css .= '}';

		// Compact mode : e-mail-only form, button glued to the LEFT of the
		// input. The label is visually hidden (kept in DOM for screen
		// readers) and replaced by the placeholder « E-Mail ». Only inner
		// corners between button and input are squared so the pair reads
		// as one grouped control.
		// `!important` on the layout properties : merchant themes routinely
		// ship `.form-row { display:block }` / `label { display:block }` /
		// margin overrides that beat plain CSS by specificity + import
		// order. We want the compact pair to stay a horizontal grouped
		// control regardless of the theme.
		$css .= '.p4all-signup-wrap.is-compact .p4all-signup-form{display:flex !important;flex-wrap:wrap !important;gap:0 !important;align-items:stretch !important;width:100%;}';
		$css .= '.p4all-signup-wrap.is-compact .p4all-signup-row{flex:1 1 auto !important;min-width:0 !important;margin:0 !important;padding:0 !important;display:block !important;width:auto !important;}';
		$css .= '.p4all-signup-wrap.is-compact .p4all-signup-actions{flex:0 0 auto !important;margin:0 !important;padding:0 !important;display:block !important;width:auto !important;}';
		// Button on the RIGHT : natural DOM order (input row first, actions
		// row second) already places the button after the input inside the
		// flex row. Corners : input rounds LEFT, button rounds RIGHT so the
		// pair reads as one grouped control.
		$css .= '.p4all-signup-wrap.is-compact .p4all-signup-form input[type="email"]{border-radius:6px 0 0 6px !important;border-right:0 !important;height:48px !important;margin:0 !important;width:100%;box-sizing:border-box;}';
		$css .= '.p4all-signup-wrap.is-compact .p4all-signup-submit{border-radius:0 6px 6px 0 !important;height:48px !important;padding:0 18px !important;white-space:nowrap;margin:0 !important;width:auto !important;display:inline-block !important;}';
		// The dynamic status message + success panel must sit BELOW the
		// inline pair on their own line rather than squeeze into the flex
		// row — force full-width via order:999 + flex-basis:100 %.
		$css .= '.p4all-signup-wrap.is-compact .p4all-signup-msg{flex:1 0 100%;order:999;margin-top:10px;}';
		// Very small screens : stack the pair (input on top, button below)
		// so the input keeps a legible width.
		$css .= '@media (max-width: 380px){';
		$css .=   '.p4all-signup-wrap.is-compact .p4all-signup-row{flex:1 0 100%;}';
		$css .=   '.p4all-signup-wrap.is-compact .p4all-signup-form input[type="email"]{border-radius:6px;border-right:1px solid rgba(0,0,0,.15);}';
		$css .=   '.p4all-signup-wrap.is-compact .p4all-signup-submit{border-radius:6px;width:100%;margin-top:8px;}';
		$css .= '}';

		if ( wp_style_is( 'p4all-form-public', 'registered' ) ) {
			wp_add_inline_style( 'p4all-form-public', $css );
		} else {
			// Fallback : emit a stray <style> block if the main form
			// handle isn't around (defensive, shouldn't happen).
			echo '<style>' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS built above.
		}
	}
}
