<?php
namespace Pay4All\Form\Admin\Settings;

use Pay4All\Form\Admin\Menu;
use Pay4All\Form\Admin\Orders\Statuses;
use Pay4All\Form\Integrations\Pro;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Page {

	public static function register() : void {
		add_action( 'admin_init', [ self::class, 'register_settings' ] );
		add_action( 'admin_post_p4all_send_test_email', [ self::class, 'handle_test_email' ] );
		add_action( 'admin_post_p4all_replace_vat_rate', [ self::class, 'handle_replace_vat_rate' ] );
	}

	/**
	 * Bulk-replaces every occurrence of a given VAT rate (across products,
	 * variations, addon options, delivery modes) with a new one. Triggered
	 * from Réglages › TVA - each row of the "Taux existants" table posts
	 * here with its own from/to pair. Bounces back to the TVA tab with a
	 * flash-notice transient describing what was rewritten.
	 */
	public static function handle_replace_vat_rate() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'pay4all-form' ) );
		}
		check_admin_referer( 'p4all_replace_vat_rate', '_p4all_vat_replace_nonce' );

		$from = isset( $_POST['from_rate'] )
			? (float) sanitize_text_field( wp_unslash( (string) $_POST['from_rate'] ) )
			: -1.0;
		$to = isset( $_POST['to_rate'] )
			? (float) sanitize_text_field( wp_unslash( (string) $_POST['to_rate'] ) )
			: -1.0;
		$result = [ 'products' => 0, 'variations' => 0, 'addons' => 0, 'deliveries' => 0, 'total' => 0 ];
		$error  = '';
		if ( $from < 0 || $from > 100 || $to < 0 || $to > 100 ) {
			$error = __( 'Taux TVA invalide (0-100 attendu).', 'pay4all-form' );
		} elseif ( abs( $from - $to ) < 0.001 ) {
			$error = __( 'The replacement rate must be different from the current rate.', 'pay4all-form' );
		} else {
			$result = \Pay4All\Form\Services\Tax::replace_rate( $from, $to );
		}

		set_transient(
			'p4all_vat_replace_result_' . get_current_user_id(),
			[
				'from'   => $from,
				'to'     => $to,
				'error'  => $error,
				'result' => $result,
			],
			60
		);

		wp_safe_redirect( add_query_arg( 'tab', 'vat', admin_url( 'admin.php?page=' . Menu::SLUG_SETTINGS ) ) );
		exit;
	}

	/**
	 * Dispatches a synthetic-context test email and bounces the admin back to
	 * Réglages › E-mails with a transient-backed flash notice.
	 */
	public static function handle_test_email() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'pay4all-form' ) );
		}
		check_admin_referer( 'p4all_send_test_email', '_p4all_test_email_nonce' );

		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( (string) $_POST['type'] ) ) : '';
		$to   = isset( $_POST['recipient'] ) ? sanitize_email( wp_unslash( (string) $_POST['recipient'] ) ) : '';

		$success = false;
		$reason  = '';
		if ( ! is_email( $to ) ) {
			$reason = __( 'Invalid recipient email address.', 'pay4all-form' );
		} elseif ( ! isset( \Pay4All\Form\Services\Mailer::test_templates()[ $type ] ) ) {
			$reason = __( 'Unknown email type.', 'pay4all-form' );
		} else {
			$success = \Pay4All\Form\Services\Mailer::send_test( $type, $to );
			if ( ! $success ) {
				$reason = __( 'The server could not send the email. Check your SMTP / mail server configuration.', 'pay4all-form' );
			} else {
				// Tableau de bord — flip the matching checklist item.
				\Pay4All\Form\Admin\Dashboard\TodoState::mark_done(
					\Pay4All\Form\Admin\Dashboard\TodoState::KEY_TEST_EMAIL
				);
			}
		}

		set_transient(
			'p4all_test_email_result_' . get_current_user_id(),
			[
				'ok'      => (bool) $success,
				'type'    => $type,
				'to'      => $to,
				'reason'  => $reason,
			],
			60
		);

		wp_safe_redirect( add_query_arg( 'tab', 'emails', admin_url( 'admin.php?page=' . Menu::SLUG_SETTINGS ) ) );
		exit;
	}

	public static function register_settings() : void {
		register_setting( 'p4all_form_settings_group', 'p4all_form_settings', [
			'sanitize_callback' => [ Schema::class, 'sanitize' ],
			'default'           => Schema::defaults(),
		] );
	}

	public static function render() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'pay4all-form' ) );
		}
		$s   = Schema::all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selector, no state change.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		$tabs = [
			'general'         => __( 'General',                'pay4all-form' ),
			'language'        => __( 'Languages and countries', 'pay4all-form' ),
			'vat'             => __( 'VAT',                    'pay4all-form' ),
			'orders'          => __( 'Orders',              'pay4all-form' ),
			'delivery_hours'  => __( 'Delivery hours and locations', 'pay4all-form' ),
			'payments'        => __( 'Payments',              'pay4all-form' ),
			'currency'        => __( 'Currency & weight',        'pay4all-form' ),
			'invoicing'       => __( 'Invoice',                'pay4all-form' ),
			'emails'          => __( 'Emails',                'pay4all-form' ),
			'display'         => __( 'Colors',                'pay4all-form' ),
			'kyc'             => __( 'Age verification', 'pay4all-form' ),
			'abandoned_carts' => __( 'Abandoned cart',         'pay4all-form' ),
			'data'            => __( 'Data',                'pay4all-form' ),
		];
		$url  = admin_url( 'admin.php?page=' . Menu::SLUG_SETTINGS );
		include P4ALL_FORM_PATH . 'templates/admin/settings.php';
	}
}
