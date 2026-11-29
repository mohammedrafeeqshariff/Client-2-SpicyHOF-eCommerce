<?php
namespace Pay4All\Form\Domain;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Small helper around per-request language detection. Consumed everywhere
 * a multi-language field (product title, description, delivery method, form
 * field labels, etc.) needs to be resolved for the visitor's current locale.
 *
 * Honours WPML and Polylang when either is active; otherwise falls back to
 * the WordPress locale, then to the first activated language configured in
 * the plugin settings, then to French.
 */
final class Language {

	public static function current() : string {
		// WPML — apply_filters returns null when WPML is missing.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML-owned filter, we consume it.
		if ( has_filter( 'wpml_current_language' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML-owned filter.
			$lang = apply_filters( 'wpml_current_language', null );
			if ( is_string( $lang ) && $lang !== '' ) {
				return strtolower( substr( $lang, 0, 2 ) );
			}
		}
		if ( function_exists( 'pll_current_language' ) ) {
			$lang = pll_current_language( 'slug' );
			if ( is_string( $lang ) && $lang !== '' ) {
				return strtolower( substr( $lang, 0, 2 ) );
			}
		}
		$wp = strtolower( substr( (string) get_locale(), 0, 2 ) );
		return in_array( $wp, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ? $wp : self::primary();
	}

	/**
	 * First activated language in the merchant's settings — authoritative
	 * fallback when a per-language field has nothing for the current locale.
	 *
	 * When nothing has been activated (typical on the free plugin, where the
	 * multilingual tab is Pro-only), fall back to the WordPress site locale
	 * so German / Italian sites don't spuriously fall back to French.
	 */
	public static function primary() : string {
		$langs = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
		$langs = array_values( array_intersect( $langs, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES ) );
		if ( ! empty( $langs ) ) { return $langs[0]; }
		$wp = strtolower( substr( (string) get_locale(), 0, 2 ) );
		return in_array( $wp, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ? $wp : 'fr';
	}
}
