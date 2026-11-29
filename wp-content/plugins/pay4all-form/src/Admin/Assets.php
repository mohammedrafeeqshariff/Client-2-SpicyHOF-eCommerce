<?php
namespace Pay4All\Form\Admin;

use Pay4All\Form\PostTypes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Central admin asset registration. All metaboxes, list tables and
 * settings pages call wp_add_inline_style() / wp_add_inline_script()
 * against the handles registered here, instead of printing raw
 * <style> / <script> tags in PHP — which is what wp.org's automated
 * review flagged (guideline: use wp_enqueue commands).
 */
final class Assets {

	public const HANDLE_CSS = 'p4all-form-admin';
	public const HANDLE_JS  = 'p4all-form-admin';

	public static function register() : void {
		add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue' ] );
	}

	/**
	 * Cache-busting version for an admin asset : the file's own mtime,
	 * falling back to the plugin version when the file can't be stat'ed.
	 *
	 * The plugin version alone is not enough here. A CSS or JS fix that
	 * ships without a version bump keeps the exact same `?ver=` value, so
	 * every browser (and every page-cache layer) happily serves the stale
	 * copy and the fix looks like it did nothing. Keying on the mtime means
	 * editing the file is enough to invalidate it, which also keeps the
	 * version number free for release management.
	 */
	private static function asset_version( string $relative_path ) : string {
		$mtime = @filemtime( P4ALL_FORM_PATH . $relative_path );
		return $mtime ? (string) $mtime : P4ALL_FORM_VERSION;
	}

	public static function enqueue( $hook ) : void {
		if ( ! self::is_plugin_screen( $hook ) ) { return; }

		wp_enqueue_style(
			self::HANDLE_CSS,
			P4ALL_FORM_URL . 'assets/admin/css/admin.css',
			[],
			self::asset_version( 'assets/admin/css/admin.css' )
		);
		wp_enqueue_script(
			self::HANDLE_JS,
			P4ALL_FORM_URL . 'assets/admin/js/admin.js',
			[],
			self::asset_version( 'assets/admin/js/admin.js' ),
			true
		);

		// The invoicing settings tab needs the WP media library for the
		// logo picker. Enqueueing it here (during admin_enqueue_scripts)
		// guarantees `wp.media` is available BEFORE the inline picker
		// script runs mid-template; enqueueing it inside the template
		// runs too late and the picker bails silently.
		if ( is_string( $hook ) && strpos( $hook, 'pay4all-form-settings' ) !== false ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Whether the current admin screen belongs to Pay4All Form. Used to
	 * limit asset enqueueing AND notice rendering (guideline 11: don't
	 * spam unrelated admin screens).
	 *
	 * Both the hook suffix passed by `admin_enqueue_scripts` and the
	 * current screen object are checked — the suffix is enough for
	 * top-level / submenu pages registered through `add_menu_page()`,
	 * while the screen object covers CPT edit lists and post edit screens.
	 */
	public static function is_plugin_screen( $hook = '' ) : bool {
		if ( is_string( $hook ) && $hook !== '' ) {
			if ( strpos( $hook, 'pay4all-form' ) !== false ) { return true; }
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) { return false; }

		$plugin_post_types = [
			PostTypes::FORM,
			PostTypes::PRODUCT,
			PostTypes::DELIVERY,
			PostTypes::ORDER,
		];
		if ( in_array( $screen->post_type, $plugin_post_types, true ) ) { return true; }
		if ( strpos( (string) $screen->id, 'pay4all-form' ) !== false ) { return true; }
		if ( strpos( (string) $screen->id, 'p4all_' ) !== false ) { return true; }
		return false;
	}
}
