<?php
namespace Pay4All\Form;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * i18n bootstrap.
 *
 * On WP.org-distributed plugins, WordPress 4.6+ loads the text domain
 * automatically from the plugin slug, so an explicit load_plugin_textdomain()
 * call here would be redundant (and is flagged by Plugin Check). We keep the
 * class around as the dedicated extension point in case we ever need to inject
 * a custom .mo lookup path or filter the locale.
 */
final class I18n {

	public static function register() : void {
		// Intentionally empty — relying on WP core auto-loading from
		// /languages/pay4all-form-{locale}.mo. Hook a callback here if a
		// future need requires custom locale handling.
	}
}
