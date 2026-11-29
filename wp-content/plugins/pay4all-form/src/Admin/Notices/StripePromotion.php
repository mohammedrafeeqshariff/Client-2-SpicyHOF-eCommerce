<?php
namespace Pay4All\Form\Admin\Notices;

use Pay4All\Form\Admin\Assets;
use Pay4All\Form\Admin\Menu;
use Pay4All\Form\Integrations\Stripe;
use Pay4All\Form\Integrations\MyPos;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Soft, dismissible promotion of Pay4All Stripe. Mirrors ProPromotion
 * (TWINT) and follows the same WP.org-compliant rules:
 *   - dismissible per-user
 *   - shown only on Pay4All Form screens
 *   - never blocks core functionality
 */
final class StripePromotion {

	public const DISMISS_KEY = 'p4all_form_stripe_notice_dismissed';

	public static function register() : void {
		add_action( 'admin_notices',              [ self::class, 'maybe_show_stripe_hint' ] );
		add_action( 'wp_ajax_p4all_dismiss_stripe', [ self::class, 'ajax_dismiss' ] );
		add_action( 'admin_footer',               [ self::class, 'print_dismiss_script' ] );
	}

	public static function maybe_show_stripe_hint() : void {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		// Notice is a nudge to install ANY card gateway — silence it as
		// soon as either Stripe or myPOS is up and running.
		if ( Stripe::is_active() || MyPos::is_active() ) { return; }

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen ) { return; }
		if ( strpos( (string) $screen->id, 'pay4all-form' ) === false
		     && strpos( (string) $screen->post_type, 'p4all_' ) !== 0 ) {
			return;
		}

		if ( get_user_meta( get_current_user_id(), self::DISMISS_KEY, true ) ) { return; }

		$url = admin_url( 'admin.php?page=' . Menu::SLUG_ADDONS );
		?>
		<div class="notice notice-info is-dismissible p4all-stripe-notice"
		     data-nonce="<?php echo esc_attr( wp_create_nonce( 'p4all_dismiss_stripe' ) ); ?>">
			<p>
				<strong><?php esc_html_e( 'Accept credit cards.', 'pay4all-form' ); ?></strong><br>
				<?php esc_html_e( 'Pay4All Stripe and Pay4All for myPOS are secure gateways (Visa, Mastercard, Amex, Apple Pay, Google Pay…) available directly on your forms.', 'pay4all-form' ); ?><br>
				<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'View add-ons', 'pay4all-form' ); ?></a>
			</p>
		</div>
		<?php
	}

	public static function ajax_dismiss() : void {
		check_ajax_referer( 'p4all_dismiss_stripe', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }
		update_user_meta( get_current_user_id(), self::DISMISS_KEY, 1 );
		wp_send_json_success();
	}

	public static function print_dismiss_script() : void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen ) { return; }
		if ( strpos( (string) $screen->id, 'pay4all-form' ) === false
		     && strpos( (string) $screen->post_type, 'p4all_' ) !== 0 ) {
			return;
		}
		// Same reasoning as ProPromotion: use wp_add_inline_script so the
		// enqueue chain stays visible to WP.org reviewers.
		wp_add_inline_script( Assets::HANDLE_JS,
			"(function(){"
			. "document.addEventListener('click', function(e){"
			. "var btn = e.target.closest('.p4all-stripe-notice .notice-dismiss'); if (!btn) return;"
			. "var notice = btn.closest('.p4all-stripe-notice');"
			. "var nonce  = notice ? notice.getAttribute('data-nonce') : '';"
			. "if (!nonce) return;"
			. "var data = new URLSearchParams();"
			. "data.append('action', 'p4all_dismiss_stripe');"
			. "data.append('nonce', nonce);"
			. "fetch(ajaxurl, { method:'POST', credentials:'same-origin', body:data });"
			. "});"
			. "})();"
		);
	}

}
