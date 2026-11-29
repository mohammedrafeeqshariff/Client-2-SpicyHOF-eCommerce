<?php
namespace Pay4All\Form\Integrations;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Detection of Pay4All for myPOS. Mirrors the {@see Stripe} helper for cards.
 *
 * Pay4All for myPOS registers itself into `p4all_available_payment_methods`
 * (adds the `mypos` key), so Pay4All Form doesn't need to do anything beyond
 * detecting the plugin's presence to render an « actif ✓ » banner on the
 * add-ons page.
 */
final class MyPos {

	public static function is_active() : bool {
		return defined( 'PAY4ALL_FOR_MYPOS_PLUGIN_VERSION' )
			|| class_exists( '\\Pay4AllForMypos\\Bootstrap' )
			|| class_exists( '\\Pay4AllForMypos\\Integrations\\Pay4AllForm' );
	}

	public static function version() : string {
		if ( defined( 'PAY4ALL_FOR_MYPOS_PLUGIN_VERSION' ) ) { return (string) PAY4ALL_FOR_MYPOS_PLUGIN_VERSION; }
		return '';
	}
}
