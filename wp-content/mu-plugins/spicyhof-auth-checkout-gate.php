<?php
/**
 * Plugin Name: SpicyHOF - Authenticated Checkout Gate
 * Description: Keeps browsing and cart open to guests while requiring registration/login before checkout, redirecting back to checkout afterward.
 * Version: 1.0.0
 * Author: SpicyHOF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enforce logged-in checkout at WooCommerce option level (blocks Store API / REST / classic guest checkout).
 */
add_filter( 'pre_option_woocommerce_enable_guest_checkout', function () {
	return 'no';
} );

add_filter( 'pre_option_woocommerce_enable_signup_and_login_from_checkout', function () {
	return 'no';
} );

add_filter( 'pre_option_woocommerce_enable_myaccount_registration', function () {
	return 'yes';
} );

add_filter( 'pre_option_woocommerce_enable_checkout_login_reminder', function () {
	return 'yes';
} );

/**
 * Resolve and validate a redirect target to stay on-site.
 */
function spicyhof_validate_auth_redirect_url( $candidate ) {
	if ( empty( $candidate ) || ! is_string( $candidate ) ) {
		return '';
	}
	$myaccount_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/my-account/' );
	$validated     = wp_validate_redirect( wp_unslash( $candidate ), '' );
	if ( '' === $validated || untrailingslashit( $validated ) === untrailingslashit( $myaccount_url ) ) {
		return '';
	}
	return $validated;
}

/**
 * Persist redirect_to target on WC session when available (survives failed login/register retries).
 */
function spicyhof_store_pending_auth_redirect( $url ) {
	if ( '' === $url || ! function_exists( 'WC' ) || ! WC()->session ) {
		return;
	}
	if ( method_exists( WC()->session, 'set_customer_session_cookie' ) ) {
		WC()->session->set_customer_session_cookie( true );
	}
	WC()->session->set( 'spicyhof_auth_redirect', $url );
}

/**
 * Redirect unauthenticated visitors from Checkout page to My Account login/register page.
 */
add_action( 'template_redirect', 'spicyhof_gate_guest_checkout_page', 5 );
function spicyhof_gate_guest_checkout_page() {
	if ( is_admin() || is_user_logged_in() || wp_doing_ajax() ) {
		return;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}
	// Never block payment gateway callbacks / webhooks (TWINT zahls, Stripe, PayPal).
	if ( isset( $_GET['wc-api'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
		return;
	}
	if ( function_exists( 'is_wc_endpoint_url' ) && ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) ) {
		return;
	}

	$checkout_url  = function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/checkout/' );
	$myaccount_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/my-account/' );

	spicyhof_store_pending_auth_redirect( $checkout_url );

	if ( function_exists( 'wc_add_notice' ) ) {
		$msg = __( 'Please log in or create an account to complete your checkout.', 'woocommerce' );
		if ( ! function_exists( 'wc_has_notice' ) || ! wc_has_notice( $msg, 'notice' ) ) {
			wc_add_notice( $msg, 'notice' );
		}
	}

	nocache_headers();
	wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( $checkout_url ), $myaccount_url ) );
	exit;
}

/**
 * Capture ?redirect_to=... when visiting My Account directly so POST login/register keeps it.
 */
add_action( 'template_redirect', 'spicyhof_capture_myaccount_redirect_param', 6 );
function spicyhof_capture_myaccount_redirect_param() {
	if ( is_user_logged_in() || ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
		return;
	}
	if ( isset( $_GET['redirect_to'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$safe = spicyhof_validate_auth_redirect_url( $_GET['redirect_to'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' !== $safe ) {
			spicyhof_store_pending_auth_redirect( $safe );
		}
	}
}

/**
 * Include hidden redirect field on both WooCommerce login and registration forms.
 */
add_action( 'woocommerce_login_form', 'spicyhof_render_auth_redirect_hidden_field' );
add_action( 'woocommerce_register_form', 'spicyhof_render_auth_redirect_hidden_field' );
function spicyhof_render_auth_redirect_hidden_field() {
	$target = '';
	if ( isset( $_GET['redirect_to'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$target = spicyhof_validate_auth_redirect_url( $_GET['redirect_to'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}
	if ( '' === $target && function_exists( 'WC' ) && WC()->session ) {
		$target = spicyhof_validate_auth_redirect_url( (string) WC()->session->get( 'spicyhof_auth_redirect', '' ) );
	}
	if ( '' !== $target ) {
		printf( '<input type="hidden" name="redirect" value="%s" />', esc_attr( $target ) );
	}
}

/**
 * Redirect back to Checkout (or requested on-site page) right after login or registration.
 */
add_filter( 'woocommerce_login_redirect', 'spicyhof_redirect_after_auth', 50, 1 );
add_filter( 'woocommerce_registration_redirect', 'spicyhof_redirect_after_auth', 50, 1 );
function spicyhof_redirect_after_auth( $redirect ) {
	$target = '';
	// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended
	if ( ! empty( $_POST['redirect'] ) ) {
		$target = spicyhof_validate_auth_redirect_url( $_POST['redirect'] );
	} elseif ( ! empty( $_REQUEST['redirect_to'] ) ) {
		$target = spicyhof_validate_auth_redirect_url( $_REQUEST['redirect_to'] );
	}
	// phpcs:enable

	if ( '' === $target && function_exists( 'WC' ) && WC()->session ) {
		$target = spicyhof_validate_auth_redirect_url( (string) WC()->session->get( 'spicyhof_auth_redirect', '' ) );
	}

	if ( function_exists( 'WC' ) && WC()->session ) {
		WC()->session->set( 'spicyhof_auth_redirect', null );
	}

	return '' !== $target ? $target : $redirect;
}

/**
 * Keep WooCommerce login/register nonces bound to uid 0 instead of an ephemeral WC session ID.
 * Prevents silent 200 reload failures when a guest WC session starts or rotates between GET and POST.
 */
add_filter( 'nonce_user_logged_out', 'spicyhof_stabilize_auth_form_nonce_uid', 20, 2 );
function spicyhof_stabilize_auth_form_nonce_uid( $uid, $action ) {
	if ( is_string( $action ) && ( 'woocommerce-login' === $action || 'woocommerce-register' === $action ) ) {
		return 0;
	}
	return $uid;
}

/**
 * Surface a clear message instead of a silent reload if an already-open tab submits a stale login nonce.
 */
add_action( 'wp_loaded', 'spicyhof_warn_on_stale_login_nonce', 25 );
function spicyhof_warn_on_stale_login_nonce() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( ! isset( $_POST['login'], $_POST['username'], $_POST['password'] ) || is_user_logged_in() ) {
		return;
	}
	if ( function_exists( 'wc_notice_count' ) && wc_notice_count( 'error' ) > 0 ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$nonce_value = isset( $_REQUEST['woocommerce-login-nonce'] ) ? wp_unslash( $_REQUEST['woocommerce-login-nonce'] ) : '';
	if ( ! wp_verify_nonce( $nonce_value, 'woocommerce-login' ) && function_exists( 'wc_add_notice' ) ) {
		wc_add_notice( __( 'Your session token expired or refreshed. Please enter your password and click Log in again.', 'spicyhof' ), 'error' );
	}
}
