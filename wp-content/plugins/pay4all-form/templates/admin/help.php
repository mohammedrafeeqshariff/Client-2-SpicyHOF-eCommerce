<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

use Pay4All\Form\Admin\Menu;
use Pay4All\Form\Integrations\Pro;
use Pay4All\Form\Integrations\Stripe;
use Pay4All\Form\Integrations\MyPos;

// Route the external tutorial-page link to the correct locale on
// pay4all.net. `determine_locale()` picks up the WPML/Polylang admin
// language when available, otherwise falls back to the WP core locale.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from a method, variables scoped to the call.
$p4all_form_help_lang = strtolower( substr( determine_locale(), 0, 2 ) );
if ( ! in_array( $p4all_form_help_lang, [ 'fr', 'de', 'it', 'en' ], true ) ) {
	$p4all_form_help_lang = 'fr';
}
$p4all_form_tutorials_url = add_query_arg( 'lang', $p4all_form_help_lang, 'https://pay4all.net/p/twint-form-order' );
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="wrap p4all-help">
	<h1><?php esc_html_e( 'Help', 'pay4all-form' ); ?></h1>

	<div class="p4all-card">
		<h2><?php esc_html_e( '1. Video tutorials', 'pay4all-form' ); ?></h2>
		<p><?php esc_html_e( 'Find step-by-step video tutorials (installation, first form, ticketing, TWINT payment, etc.) directly on Pay4All.net.', 'pay4all-form' ); ?></p>
		<p>
			<a class="button button-primary"
			   href="<?php echo esc_url( $p4all_form_tutorials_url ); ?>"
			   target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'See the video tutorials on Pay4All.net', 'pay4all-form' ); ?> ↗
			</a>
		</p>
	</div>

	<div class="p4all-card">
		<h2><?php esc_html_e( '2. Payments', 'pay4all-form' ); ?></h2>
		<p><?php esc_html_e( 'The free version handles manual payments:', 'pay4all-form' ); ?></p>
		<ul>
			<li><?php esc_html_e( 'Pay at pickup', 'pay4all-form' ); ?></li>
			<li><?php esc_html_e( 'Pay on delivery', 'pay4all-form' ); ?></li>
		</ul>
		<?php
			$p4all_form_help_twint  = Pro::is_active();
			$p4all_form_help_stripe = Stripe::is_active();
			$p4all_form_help_mypos  = MyPos::is_active();
		?>
		<ul style="list-style:none;padding-left:0;margin:.8em 0;">
			<?php if ( $p4all_form_help_twint ) : ?>
				<li>✅ <?php esc_html_e( 'Pay4All for TWINT is active: automated TWINT enabled.', 'pay4all-form' ); ?></li>
			<?php else : ?>
				<li>⚪ <?php esc_html_e( 'Pay4All for TWINT is not installed - TWINT payment unavailable.', 'pay4all-form' ); ?></li>
			<?php endif; ?>
			<?php if ( $p4all_form_help_stripe ) : ?>
				<li>✅ <?php esc_html_e( 'Pay4All Stripe is active: card payment via Stripe Checkout enabled.', 'pay4all-form' ); ?></li>
			<?php else : ?>
				<li>⚪ <?php esc_html_e( 'Pay4All Stripe is not installed - card payment via Stripe unavailable.', 'pay4all-form' ); ?></li>
			<?php endif; ?>
			<?php if ( $p4all_form_help_mypos ) : ?>
				<li>✅ <?php esc_html_e( 'Pay4All for myPOS is active: card, TWINT, iDEAL, Satispay via myPOS enabled.', 'pay4all-form' ); ?></li>
			<?php else : ?>
				<li>⚪ <?php esc_html_e( 'Pay4All for myPOS is not installed - myPOS gateway unavailable.', 'pay4all-form' ); ?></li>
			<?php endif; ?>
		</ul>
		<?php if ( ! ( $p4all_form_help_twint && $p4all_form_help_stripe && $p4all_form_help_mypos ) ) : ?>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SLUG_ADDONS ) ); ?>">
					<?php esc_html_e( 'View add-ons', 'pay4all-form' ); ?>
				</a>
			</p>
		<?php endif; ?>
	</div>

	<div class="p4all-card">
		<h2><?php esc_html_e( '3. Contact Pay4All support', 'pay4all-form' ); ?></h2>
		<p><?php esc_html_e( 'Ask a question or suggest an improvement. We reply directly to the e-mail address you provide.', 'pay4all-form' ); ?></p>

		<?php
			$p4all_form_current_user = wp_get_current_user();
			$p4all_form_default_email = $p4all_form_current_user instanceof \WP_User ? (string) $p4all_form_current_user->user_email : '';
			$p4all_form_default_name  = $p4all_form_current_user instanceof \WP_User ? (string) $p4all_form_current_user->display_name : '';
		?>

		<form id="pay4all-form-support" style="max-width:640px;">
			<?php wp_nonce_field( 'pay4all_form_support', 'pay4all_form_support_nonce' ); ?>

			<p>
				<label for="pay4all-form-support-name" style="display:block;font-weight:600;margin-bottom:4px;">
					<?php esc_html_e( 'Your name', 'pay4all-form' ); ?>
				</label>
				<input type="text" id="pay4all-form-support-name" name="name" class="regular-text" style="width:100%;max-width:420px;"
				       value="<?php echo esc_attr( $p4all_form_default_name ); ?>">
			</p>

			<p>
				<label for="pay4all-form-support-email" style="display:block;font-weight:600;margin-bottom:4px;">
					<?php esc_html_e( 'Reply e-mail', 'pay4all-form' ); ?> <span style="color:#d63638;">*</span>
				</label>
				<input type="email" id="pay4all-form-support-email" name="email" required class="regular-text" style="width:100%;max-width:420px;"
				       value="<?php echo esc_attr( $p4all_form_default_email ); ?>">
			</p>

			<p>
				<label for="pay4all-form-support-subject" style="display:block;font-weight:600;margin-bottom:4px;">
					<?php esc_html_e( 'Subject', 'pay4all-form' ); ?>
				</label>
				<input type="text" id="pay4all-form-support-subject" name="subject" class="regular-text" style="width:100%;max-width:420px;">
			</p>

			<p>
				<label for="pay4all-form-support-message" style="display:block;font-weight:600;margin-bottom:4px;">
					<?php esc_html_e( 'Your message', 'pay4all-form' ); ?> <span style="color:#d63638;">*</span>
				</label>
				<textarea id="pay4all-form-support-message" name="message" required rows="8" style="width:100%;max-width:640px;font-family:inherit;"
				          placeholder="<?php esc_attr_e( 'Describe your question or feature request.', 'pay4all-form' ); ?>"></textarea>
			</p>

			<p style="margin-bottom:4px;">
				<span style="display:block;font-weight:600;">
					<?php esc_html_e( 'Attachments (optional)', 'pay4all-form' ); ?>
				</span>
				<span class="description" style="display:block;margin-top:2px;color:#666;font-size:12px;">
					<?php esc_html_e( 'Up to 3 files, 5 MB each. Accepted formats: JPG, PNG, GIF, WEBP, PDF, ZIP.', 'pay4all-form' ); ?>
				</span>
			</p>

			<div class="p4all-support-attachments" style="display:flex;flex-direction:column;gap:8px;margin:8px 0 14px;max-width:640px;">
				<?php for ( $p4all_form_i = 1; $p4all_form_i <= 3; $p4all_form_i++ ) : ?>
					<div class="p4all-support-slot" data-slot="<?php echo (int) $p4all_form_i; ?>">
						<label class="p4all-support-slot-btn" for="pay4all-form-support-file-<?php echo (int) $p4all_form_i; ?>">
							<span class="p4all-support-slot-icon" aria-hidden="true">📎</span>
							<span class="p4all-support-slot-label">
								<?php
								/* translators: %d = attachment slot number (1, 2 or 3) */
								echo esc_html( sprintf( __( 'Send file %d', 'pay4all-form' ), $p4all_form_i ) );
								?>
							</span>
						</label>
						<input type="file"
						       id="pay4all-form-support-file-<?php echo (int) $p4all_form_i; ?>"
						       name="attachments[]"
						       class="p4all-support-slot-input"
						       accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.zip,image/jpeg,image/png,image/gif,image/webp,application/pdf,application/zip"
						       style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0;">
						<button type="button" class="p4all-support-slot-clear" aria-label="<?php esc_attr_e( 'Remove file', 'pay4all-form' ); ?>" hidden>✕</button>
					</div>
				<?php endfor; ?>
			</div>

			<style>
				.p4all-support-slot {
					display:flex;align-items:center;gap:8px;
				}
				.p4all-support-slot-btn {
					display:inline-flex;align-items:center;gap:6px;
					padding:8px 14px;
					background:#f6f7f8;
					border:1px dashed #b7bcc4;
					border-radius:6px;
					font-weight:500;
					color:#1d2327;
					cursor:pointer;
					transition:background .15s,border-color .15s,color .15s;
					user-select:none;
					flex:1 1 auto;
					max-width:520px;
					line-height:1.3;
				}
				.p4all-support-slot-btn:hover {
					background:#eef1f5;border-color:#8c96a3;
				}
				.p4all-support-slot-input:focus + .p4all-support-slot-btn,
				.p4all-support-slot-input:focus-visible + .p4all-support-slot-btn {
					outline:2px solid #2271b1;outline-offset:2px;
				}
				.p4all-support-slot.is-filled .p4all-support-slot-btn {
					background:#e7f5ec;
					border:1px solid #46b450;
					color:#155724;
					font-weight:600;
				}
				.p4all-support-slot.is-filled .p4all-support-slot-icon::before { content:'✓ '; }
				.p4all-support-slot-icon { display:inline-block; }
				.p4all-support-slot-clear {
					background:transparent;border:none;
					color:#d63638;font-size:16px;line-height:1;
					cursor:pointer;padding:6px 8px;border-radius:4px;
				}
				.p4all-support-slot-clear:hover { background:#fbeaea; }
			</style>

			<?php /* Honeypot : jamais rempli par un humain. Caché via aria-hidden + off-screen positioning. */ ?>
			<p aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;">
				<label>Website<input type="text" name="website_url" tabindex="-1" autocomplete="off"></label>
			</p>

			<p>
				<button type="submit" class="button button-primary" id="pay4all-form-support-submit">
					<?php esc_html_e( 'Send my message', 'pay4all-form' ); ?>
				</button>
				<span id="pay4all-form-support-status" style="margin-left:12px;"></span>
			</p>
		</form>

		<script>
		(function () {
			var form = document.getElementById('pay4all-form-support');
			if (!form) { return; }
			var status = document.getElementById('pay4all-form-support-status');
			var btn    = document.getElementById('pay4all-form-support-submit');

			// Boutons de pièces jointes : affichent le nom du fichier une fois
			// choisi + croix pour vider. Les inputs restent dans le DOM pour
			// que FormData les envoie automatiquement.
			var slots = form.querySelectorAll('.p4all-support-slot');
			Array.prototype.forEach.call(slots, function (slot) {
				var input   = slot.querySelector('.p4all-support-slot-input');
				var label   = slot.querySelector('.p4all-support-slot-label');
				var clearBt = slot.querySelector('.p4all-support-slot-clear');
				if (!input || !label || !clearBt) { return; }
				var defaultText = label.textContent;

				input.addEventListener('change', function () {
					if (input.files && input.files.length > 0) {
						label.textContent = input.files[0].name;
						slot.classList.add('is-filled');
						clearBt.hidden = false;
					} else {
						label.textContent = defaultText;
						slot.classList.remove('is-filled');
						clearBt.hidden = true;
					}
				});

				clearBt.addEventListener('click', function () {
					input.value = '';
					label.textContent = defaultText;
					slot.classList.remove('is-filled');
					clearBt.hidden = true;
				});
			});

			form.addEventListener('submit', function (e) {
				e.preventDefault();
				btn.disabled = true;
				status.textContent = <?php echo wp_json_encode( __( 'Sending...', 'pay4all-form' ) ); ?>;
				status.style.color = '';

				var data = new FormData(form);
				data.append('action', 'pay4all_form_support_request');
				data.append('nonce', document.getElementById('pay4all_form_support_nonce').value);

				fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
					method: 'POST',
					credentials: 'same-origin',
					body: data
				})
				.then(function (r) { return r.json().catch(function () { return null; }); })
				.then(function (json) {
					btn.disabled = false;
					if (json && json.success) {
						status.style.color = '#00a32a';
						status.textContent = json.data && json.data.message
							? json.data.message
							: <?php echo wp_json_encode( __( 'Message sent.', 'pay4all-form' ) ); ?>;
						form.reset();
					} else {
						status.style.color = '#d63638';
						status.textContent = (json && json.data && json.data.message)
							? json.data.message
							: <?php echo wp_json_encode( __( 'Unable to send. Please try again.', 'pay4all-form' ) ); ?>;
					}
				})
				.catch(function () {
					btn.disabled = false;
					status.style.color = '#d63638';
					status.textContent = <?php echo wp_json_encode( __( 'Network error. Please try again.', 'pay4all-form' ) ); ?>;
				});
			});
		})();
		</script>
	</div>

</div>
