<?php
namespace Pay4All\Form\Frontend;

use Pay4All\Form\Domain\Customer;
use Pay4All\Form\Domain\Language;
use Pay4All\Form\Services\Mailer;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * AJAX endpoint fed by [pay4all_signup]. Creates or updates a row in
 * `wp_p4all_customers` with source='manual' and no attached order.
 *
 * Defences in order :
 *   1. Nonce check (single « p4all_signup » nonce, shared across every
 *      instance of the shortcode on the same page).
 *   2. Honeypot field « p4all_website » — real users leave it empty,
 *      naive bots fill everything.
 *   3. Per-IP rate limit : 5 accepted signups per 15 minutes via a
 *      transient. Doesn't gate reads / repeat clicks of the same visitor
 *      typing their own e-mail twice, just caps the burst rate.
 *   4. Optional server-side validation of the extra fields (email is
 *      mandatory + validated ; the rest are best-effort sanitized).
 */
final class SignupAjax {

	public const ACTION = 'p4all_signup';

	public static function register() : void {
		add_action( 'wp_ajax_'        . self::ACTION, [ self::class, 'handle' ] );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, [ self::class, 'handle' ] );
	}

	public static function handle() : void {
		$nonce = isset( $_POST['_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			wp_send_json_error( [ 'message' => __( 'Session expired. Please reload the page.', 'pay4all-form' ) ], 400 );
		}

		// Honeypot — bail with a silent success so bots stop retrying.
		$hp = isset( $_POST['p4all_website'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['p4all_website'] ) ) : '';
		if ( trim( $hp ) !== '' ) {
			wp_send_json_success( [ 'ignored' => true ] );
		}

		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : '';
		if ( $email === '' || ! is_email( $email ) ) {
			wp_send_json_error( [ 'message' => __( 'Please enter a valid e-mail address.', 'pay4all-form' ) ], 400 );
		}

		// Per-IP burst gate.
		$ip_key = self::client_ip_key();
		if ( $ip_key !== '' ) {
			$hits = (int) get_transient( 'p4all_signup_rl_' . $ip_key );
			if ( $hits >= 5 ) {
				wp_send_json_error( [ 'message' => __( 'Too many signups from this address, please try again later.', 'pay4all-form' ) ], 429 );
			}
		}

		$firstname = isset( $_POST['firstname'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['firstname'] ) ) : '';
		$lastname  = isset( $_POST['lastname'] )  ? sanitize_text_field( wp_unslash( (string) $_POST['lastname'] ) )  : '';
		$phone     = isset( $_POST['phone'] )     ? sanitize_text_field( wp_unslash( (string) $_POST['phone'] ) )     : '';

		// Cap lengths so a crafted POST can't blow up the columns (which
		// are VARCHAR-bounded in the schema anyway, but MySQL's strict
		// mode will 500 on overflow — cheaper to trim here).
		$firstname = mb_substr( $firstname, 0, 100 );
		$lastname  = mb_substr( $lastname,  0, 100 );
		$phone     = mb_substr( $phone,     0, 40  );

		// Language : trust the client-provided value only if it maps to a
		// supported code, otherwise fall back to Language::current() —
		// which itself reads WPML / Polylang / <html lang> / site locale.
		$lang_in  = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : '';
		$lang_in  = strtolower( substr( $lang_in, 0, 2 ) );
		$supported = (array) \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES;
		$lang     = in_array( $lang_in, $supported, true ) ? $lang_in : Language::current();

		// Opt-in : the form ships opt_in=1 (checkbox checked or forced
		// via newsletter="yes"), 0 (forced via newsletter="no") or absent
		// (checkbox unchecked). Store as opt_OUT so 0 = subscribed.
		$opt_in       = isset( $_POST['opt_in'] ) && (string) $_POST['opt_in'] === '1';
		$opt_out_promo = $opt_in ? 0 : 1;

		$id = Customer::upsert( [
			'email'         => $email,
			'firstname'     => $firstname,
			'lastname'      => $lastname,
			'phone'         => $phone,
			'lang'          => $lang,
			'opt_out_promo' => $opt_out_promo,
			'source'        => Customer::SOURCE_MANUAL,
		] );

		if ( $id <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Could not save your registration, please try again.', 'pay4all-form' ) ], 500 );
		}

		// Bump the rate-limit counter only after a real INSERT/UPDATE
		// went through — makes the gate resilient to bots probing with
		// obviously invalid e-mails.
		if ( $ip_key !== '' ) {
			set_transient( 'p4all_signup_rl_' . $ip_key, ( $hits ?? 0 ) + 1, 15 * MINUTE_IN_SECONDS );
		}

		// Notify the merchant (Réglages › Général › E-mail de notification).
		// Rendered in the visitor's language — the language of the page
		// that hosted the signup form, resolved above via `$lang`. Wrapped
		// in try/catch so a mailer hiccup never blocks the customer's
		// success response (they signed up ; that's what matters).
		try {
			Mailer::send_admin_customer_signup( [
				'email'     => $email,
				'firstname' => $firstname,
				'lastname'  => $lastname,
				'phone'     => $phone,
				'opt_in'    => $opt_in,
				'source'    => 'signup_form',
			], $lang );
		} catch ( \Throwable $e ) {
			// Silent — the admin notice is best-effort. Same failure
			// mode as wp_mail() returning false without raising.
		}

		/**
		 * Fires after a successful standalone signup. Consumers (Pay4All
		 * Pro double-opt-in mailer, CRM sync, analytics) can hook here
		 * without touching Domain\Customer.
		 *
		 * @param int   $customer_id Row id in wp_p4all_customers.
		 * @param array $context     [email, lang, opt_in, source].
		 */
		do_action( 'p4all_customer_signed_up', $id, [
			'email'  => $email,
			'lang'   => $lang,
			'opt_in' => $opt_in,
			'source' => 'signup_form',
		] );

		wp_send_json_success( [
			'customer_id' => $id,
			'message'     => __( 'Thank you, your registration has been recorded.', 'pay4all-form' ),
		] );
	}

	/**
	 * Short hash of the client IP for the rate-limit key. Returns an
	 * empty string if the IP is unavailable (CLI, buggy proxy) so the
	 * caller can skip the gate rather than allowing a global counter to
	 * pile up under one shared key.
	 */
	private static function client_ip_key() : string {
		$ip = '';
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = (string) filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP );
		}
		if ( $ip === '' || $ip === false ) { return ''; }
		return substr( md5( $ip ), 0, 20 );
	}
}
