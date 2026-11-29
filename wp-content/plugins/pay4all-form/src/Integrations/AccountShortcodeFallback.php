<?php
namespace Pay4All\Form\Integrations;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Fallback for the `[pay4all_account]` shortcode when Pay4All Pro is
 * absent OR when its licence isn't active.
 *
 * Registration timing :
 *   - Pay4All Pro registers the shortcode with its full « Mon compte »
 *     renderer during its own bootstrap (plugins_loaded, priority 10).
 *   - We run at `init` priority 20 - AFTER Pro's registration - and
 *     re-register the shortcode with our fallback callback whenever we
 *     detect that Pro is missing OR that its licence gate returns false.
 *
 * WordPress lets a later `add_shortcode()` call silently replace a prior
 * one, so this pattern « demotes » Pro's real renderer to our stub
 * message without touching Pro's code. When Pro is installed AND
 * licensed, we don't touch anything and Pro's callback stays in place.
 */
final class AccountShortcodeFallback {

	private const TAG = 'pay4all_account';

	public static function register() : void {
		add_action( 'init', [ self::class, 'maybe_replace' ], 20 );
	}

	public static function maybe_replace() : void {
		if ( self::pro_is_active_and_licensed() ) { return; }
		// Pro is either not loaded at all OR loaded but its licence
		// gate rejected the feature - swap in our stub so the page
		// tells the visitor to upgrade instead of showing an empty
		// container or a WordPress « [pay4all_account] » raw print.
		add_shortcode( self::TAG, [ self::class, 'render_fallback' ] );
	}

	private static function pro_is_active_and_licensed() : bool {
		if ( ! class_exists( '\\Pay4All\\Pro\\License\\LicenseManager' ) ) {
			return false;
		}
		if ( ! method_exists( '\\Pay4All\\Pro\\License\\LicenseManager', 'is_feature_allowed' ) ) {
			// Pro is installed but doesn't expose the licence gate we
			// know how to talk to - be conservative and treat it as
			// unlicensed. Fresh Pro builds always expose this static.
			return false;
		}
		return (bool) \Pay4All\Pro\License\LicenseManager::is_feature_allowed();
	}

	public static function render_fallback() : string {
		$title   = __( 'The Pro version is required', 'pay4all-form' );
		$message = __( 'The « My account » area is a Pay4All Pro feature. Install (or renew) Pay4All Pro to activate it on this site.', 'pay4all-form' );

		$html  = '<div class="p4all-account-pro-required" style="max-width:520px;margin:24px auto;padding:20px 24px;background:#fff8e5;border:1px solid #f5c86c;border-radius:8px;color:#3a2a00;font-family:sans-serif;">';
		$html .= '<h2 style="margin:0 0 8px;font-size:18px;">' . esc_html( $title ) . '</h2>';
		$html .= '<p style="margin:0;">' . esc_html( $message ) . '</p>';
		if ( current_user_can( 'manage_options' ) ) {
			// Admin-only hint : send them to the public pay4all.net product
			// page (localised by admin language) rather than the local admin
			// promo page. Anonymous visitors don't see it (not their problem
			// to fix).
			$lang = strtolower( substr( (string) determine_locale(), 0, 2 ) );
			if ( ! in_array( $lang, [ 'fr', 'de', 'it', 'en' ], true ) ) {
				$lang = 'fr';
			}
			$go_pro_url = add_query_arg( 'lang', $lang, 'https://pay4all.net/p/pay4all-shop-pro' );
			$html      .= '<p style="margin:12px 0 0;">'
				. '<a href="' . esc_url( $go_pro_url ) . '" target="_blank" rel="noopener" style="display:inline-block;background:#7c3aed;color:#fff;padding:8px 16px;border-radius:6px;text-decoration:none;font-weight:600;">'
				. esc_html__( 'Upgrade to PRO', 'pay4all-form' )
				. '</a></p>';
		}
		$html .= '</div>';
		return $html;
	}
}
