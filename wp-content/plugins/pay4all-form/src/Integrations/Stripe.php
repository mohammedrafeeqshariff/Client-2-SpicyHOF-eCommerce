<?php
namespace Pay4All\Form\Integrations;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Detection of Pay4All for Stripe. Mirrors the {@see Pro} helper for TWINT.
 *
 * Pay4All for Stripe registers itself into `p4all_available_payment_methods`
 * (adds the `stripe` key), so Pay4All Form doesn't need to do anything
 * beyond detecting the plugin's presence to render a « ✅ actif » banner
 * on the Payments settings tab.
 *
 * The historical `P4S_VERSION` / `\Stripe4All\…` markers are kept in the
 * checks for back-compat with the old « pay4all-stripe » slug ; the
 * current plugin (renamed « pay4all-for-stripe ») exposes
 * `PAY4ALL_FOR_STRIPE_PLUGIN_VERSION` + `\Pay4AllForStripe\…` classes.
 */
final class Stripe {

	public static function is_active() : bool {
		return defined( 'PAY4ALL_FOR_STRIPE_PLUGIN_VERSION' )
			|| class_exists( '\\Pay4AllForStripe\\Backend\\ConfigPage' )
			|| class_exists( '\\Pay4AllForStripe\\Checkout\\StripeGateway' )
			// Legacy markers - kept so an install still running the old
			// « pay4all-stripe » slug keeps being detected.
			|| defined( 'P4S_VERSION' )
			|| class_exists( '\\Stripe4All\\Integrations\\Pay4AllForm' )
			|| class_exists( '\\Stripe4All\\Pay4All\\LicenseManager' );
	}

	public static function version() : string {
		if ( defined( 'PAY4ALL_FOR_STRIPE_PLUGIN_VERSION' ) ) { return (string) PAY4ALL_FOR_STRIPE_PLUGIN_VERSION; }
		if ( defined( 'P4S_VERSION' ) )                      { return (string) P4S_VERSION; }
		return '';
	}
}
