<?php
namespace Pay4All\Form\Frontend;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * AJAX endpoint that hands the browser a fresh `p4all_form_submit_<id>`
 * nonce, without requiring a valid one to begin with (chicken-and-egg).
 *
 * Why it exists : the rendered form embeds a `wp_create_nonce()` inline
 * in the HTML. When an edge CDN (Cloudflare « Cache Everything », a
 * server-level proxy that ignores DONOTCACHEPAGE, …) serves a copy of
 * the page older than the nonce's 24 h lifetime, every visitor gets an
 * expired token and Submission::handle() bails out on
 * `wp_verify_nonce` with « Session expirée. Veuillez recharger la page. ».
 *
 * The frontend form.js pings this endpoint on page load AND right
 * before the final submit call ; the returned nonce replaces the
 * hidden input's value and `cfg.nonce`, so the submit endpoint always
 * verifies against a live token even if the HTML around it was cached
 * for hours.
 *
 * Public endpoint : generating a nonce doesn't change any state and
 * anonymous visitors share the same nonce for a given tick anyway, so
 * exposing it publicly leaks nothing. We still rate-limit per IP + form
 * so a script can't hammer it.
 */
final class NonceRefresh {

	public const ACTION = 'p4all_form_nonce';

	public static function register() : void {
		add_action( 'wp_ajax_'        . self::ACTION, [ self::class, 'handle' ] );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, [ self::class, 'handle' ] );
	}

	public static function handle() : void {
		// The endpoint's whole purpose is to hand out a fresh nonce, so
		// requiring one to reach it would be a chicken-and-egg. Guarded
		// by rate-limiting below (30 requests / min per IP+form) instead.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$form_id = isset( $_POST['p4all_form_id'] ) ? (int) $_POST['p4all_form_id'] : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( $form_id <= 0 ) {
			wp_send_json_error( [ 'message' => 'bad request' ], 400 );
		}

		// Rate limit : 30 refreshes per minute per (IP, form). Higher than
		// the submit endpoint (5/min) because a legit visitor may need
		// several refreshes across a long session, and the op is cheap.
		$ip = self::client_ip();
		if ( $ip !== '' ) {
			$key = 'p4all_nonce_rate_' . md5( $ip . '|' . $form_id );
			$hits = (int) get_transient( $key );
			if ( $hits >= 30 ) {
				wp_send_json_error( [ 'message' => 'rate limit' ], 429 );
			}
			set_transient( $key, $hits + 1, MINUTE_IN_SECONDS );
		}

		wp_send_json_success( [
			'nonce' => wp_create_nonce( 'p4all_form_submit_' . $form_id ),
		] );
	}

	/**
	 * Same helper as Submission::client_ip() — kept private here so this
	 * endpoint stays a self-contained ~60-line file. Prefers the closest
	 * upstream proxy header, falls back to REMOTE_ADDR.
	 */
	private static function client_ip() : string {
		$candidates = [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR' ];
		foreach ( $candidates as $key ) {
			if ( empty( $_SERVER[ $key ] ) ) { continue; }
			// Canonical WP pattern the sniffer recognises : sanitize_text_field
			// on the wp_unslashed value in one expression. `filter_var(
			// FILTER_VALIDATE_IP )` below adds the shape check so an
			// unexpected header value is dropped rather than fed into the
			// rate-limit cache key.
			$raw = sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) );
			if ( $raw === '' ) { continue; }
			$parts = explode( ',', $raw );
			$ip    = trim( (string) $parts[0] );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}
		return '';
	}
}
