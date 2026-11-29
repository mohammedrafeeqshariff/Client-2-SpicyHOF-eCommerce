<?php
namespace Pay4All\Form\Admin\Notices;

use Pay4All\Form\Admin\Assets;
use Pay4All\Form\Admin\Menu;
use Pay4All\Form\Integrations\Pro;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Soft, dismissible promotion of Pay4All Pro. Compliant with WP.org rules:
 *   - dismissible per-user
 *   - shown only on Pay4All Form screens
 *   - never blocks core functionality
 */
final class ProPromotion {

	public const DISMISS_KEY = 'p4all_form_pro_notice_dismissed';

	public static function register() : void {
		add_action( 'admin_notices',           [ self::class, 'maybe_show_welcome' ] );
		add_action( 'admin_notices',           [ self::class, 'maybe_show_pro_hint' ] );
		add_action( 'wp_ajax_p4all_dismiss_pro', [ self::class, 'ajax_dismiss' ] );
		add_action( 'admin_footer',            [ self::class, 'print_dismiss_script' ] );
	}

	public static function maybe_show_welcome() : void {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		if ( ! get_transient( 'p4all_form_show_welcome' ) ) { return; }
		delete_transient( 'p4all_form_show_welcome' );

		$url = admin_url( 'admin.php?page=' . Menu::SLUG_TOP );
		?>
		<div class="notice notice-success is-dismissible">
			<p>
				<strong><?php esc_html_e( 'Pay4All Shop is activated.', 'pay4all-form' ); ?></strong>
				<?php esc_html_e( 'Create your first order form in a few minutes.', 'pay4all-form' ); ?>
				<a class="button button-primary" style="margin-left:8px;" href="<?php echo esc_url( $url ); ?>">
					<?php esc_html_e( 'Get started', 'pay4all-form' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	public static function maybe_show_pro_hint() : void {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		if ( Pro::is_active() ) { return; }

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen ) { return; }
		if ( strpos( (string) $screen->id, 'pay4all-form' ) === false
		     && strpos( (string) $screen->post_type, 'p4all_' ) !== 0 ) {
			return;
		}

		if ( get_user_meta( get_current_user_id(), self::DISMISS_KEY, true ) ) { return; }

		$url = admin_url( 'admin.php?page=' . Menu::SLUG_ADDONS );
		?>
		<div class="notice notice-info is-dismissible p4all-pro-notice"
		     data-nonce="<?php echo esc_attr( wp_create_nonce( 'p4all_dismiss_pro' ) ); ?>">
			<p>
				<strong><?php esc_html_e( 'Enable automated TWINT payments.', 'pay4all-form' ); ?></strong><br>
				<?php esc_html_e( 'Pay4All for TWINT automatically confirms every TWINT payment and updates the order status.', 'pay4all-form' ); ?><br>
				<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'View add-ons', 'pay4all-form' ); ?></a>
			</p>
		</div>
		<?php
	}

	public static function ajax_dismiss() : void {
		check_ajax_referer( 'p4all_dismiss_pro', 'nonce' );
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
		// Attach the dismiss handler against the central admin JS handle
		// so wp.org's reviewers see proper enqueue usage instead of a
		// raw <script> tag in PHP.
		wp_add_inline_script( Assets::HANDLE_JS,
			"(function(){"
			. "document.addEventListener('click', function(e){"
			. "var btn = e.target.closest('.p4all-pro-notice .notice-dismiss'); if (!btn) return;"
			. "var notice = btn.closest('.p4all-pro-notice');"
			. "var nonce  = notice ? notice.getAttribute('data-nonce') : '';"
			. "if (!nonce) return;"
			. "var data = new URLSearchParams();"
			. "data.append('action', 'p4all_dismiss_pro');"
			. "data.append('nonce', nonce);"
			. "fetch(ajaxurl, { method:'POST', credentials:'same-origin', body:data });"
			. "});"
			. "})();"
		);
	}

}
