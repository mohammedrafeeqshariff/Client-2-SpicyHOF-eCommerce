<?php
namespace Pay4All\Form\Frontend;

use Pay4All\Form\Admin\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Public endpoint that renders a full-page standalone signup form.
 * Reached by scanning a QR-code generated in the admin (Pay4All PRO
 * newsletter page). The merchant never has to create a WordPress page
 * — the QR points at `https://site/?p4all_signup=1&lang=fr` and this
 * handler emits a self-contained HTML document.
 *
 * The chosen language is applied via switch_to_locale() so the form
 * fields, buttons, notification e-mail, and success message all render
 * in the visitor's language.
 */
final class SignupEndpoint {

	public const QUERY_KEY = 'p4all_signup';

	public static function register() : void {
		// Priority 0 so we short-circuit theme loading before other
		// plugins get a chance to redirect / hijack the request.
		add_action( 'template_redirect', [ self::class, 'maybe_handle' ], 0 );
	}

	public static function maybe_handle() : void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public read-only endpoint (no state mutation) ; the form itself carries its own nonce.
		if ( empty( $_GET[ self::QUERY_KEY ] ) ) { return; }

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		$lang = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( (string) $_GET['lang'] ) ) : '';
		$lang = strtolower( substr( $lang, 0, 2 ) );
		$supported = (array) Schema::SUPPORTED_LANGUAGES;
		if ( ! in_array( $lang, $supported, true ) ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}

		// Switch WP locale so the shortcode + notification mail render in
		// the chosen language regardless of the site's default.
		$map = [ 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US' ];
		$wp  = $map[ $lang ] ?? '';
		$switched = ( $wp !== '' && function_exists( 'switch_to_locale' ) )
			? switch_to_locale( $wp ) : false;

		try {
			self::render_page( $lang );
		} finally {
			if ( $switched && function_exists( 'restore_previous_locale' ) ) {
				restore_previous_locale();
			}
			exit;
		}
	}

	/**
	 * Emits a minimal standalone HTML document. Bypasses the theme so
	 * the layout is predictable regardless of what the merchant runs
	 * (Elementor / Divi / Astra / custom) — a QR-scan use case is
	 * mobile-first, we want a clean, focused surface.
	 */
	private static function render_page( string $lang ) : void {
		nocache_headers();
		status_header( 200 );
		header( 'Content-Type: text/html; charset=UTF-8' );

		$site_name     = get_bloginfo( 'name' );
		// Merchant name is set in Réglages › Général and is required at
		// save time — but defensive fallback here in case someone POST-ed
		// an empty value before we introduced the required guard, OR the
		// setting was never touched on a fresh install.
		$merchant_name = trim( (string) Schema::get( 'merchant_name', '' ) );
		if ( $merchant_name === '' ) { $merchant_name = $site_name; }
		$logo_html = get_custom_logo();
		$primary   = (string) Schema::get( 'primary_color', '#2271b1' );
		if ( ! preg_match( '/^#[0-9a-f]{3,6}$/i', $primary ) ) { $primary = '#2271b1'; }
		// Merchant-configurable page background + label / form text colour
		// (reused for the H1 so the merchant name matches the visible
		// labels of the form below it). Both fall back to the shipped
		// endpoint defaults when unset.
		$page_bg = trim( (string) Schema::get( 'qr_page_bg', '' ) );
		if ( ! preg_match( '/^#[0-9a-f]{3,6}$/i', $page_bg ) ) { $page_bg = '#f5f5f5'; }
		$text_col = trim( (string) Schema::get( 'color_form_text', '' ) );
		if ( ! preg_match( '/^#[0-9a-f]{3,6}$/i', $text_col ) ) { $text_col = '#333333'; }
		// H1 (merchant name) : dedicated `qr_heading_color` setting for
		// full merchant control. Empty falls back to the signup-button
		// text colour (which mirrors the CTA and reads as one brand),
		// then to the safe white default.
		$heading_col = trim( (string) Schema::get( 'qr_heading_color', '' ) );
		if ( ! preg_match( '/^#[0-9a-f]{3,6}$/i', $heading_col ) ) {
			$heading_col = trim( (string) Schema::get( 'signup_button_text', '' ) );
		}
		if ( ! preg_match( '/^#[0-9a-f]{3,6}$/i', $heading_col ) ) { $heading_col = '#ffffff'; }

		// Trigger the normal enqueue pipeline so wp_register_style / _script
		// runs and `p4all-form-public` (+ its `wp_add_inline_style` colour
		// vars) becomes printable below. We deliberately DO NOT call
		// wp_head() / wp_footer() on this standalone surface because that
		// lets every third-party plugin (cookie banners, analytics, chat
		// widgets, popup builders, theme headers) inject their markup on
		// a page that's meant to be a distraction-free signup surface. The
		// endpoint sets no cookies of its own : no session, no tracking,
		// only a form POST that persists a customer row. So the cookie
		// notice is not just visual noise, it's legally unnecessary here.
		if ( ! did_action( 'wp_enqueue_scripts' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook, we consume it to flush our own asset registrations.
			do_action( 'wp_enqueue_scripts' );
		}

		// Build the form HTML by executing our own shortcode. This reuses
		// the exact same markup + AJAX + success handling as an embed on
		// a regular page — one code path, one behavior. We deliberately
		// do NOT pass a `title` (merchant asked to remove it) nor a
		// `button` (so the merchant-configured signup_button_label +
		// signup_button_bg/text settings from the Newsletters admin panel
		// flow through to this endpoint too).
		$form_html = do_shortcode( '[pay4all_signup fields="firstname,lastname,phone" newsletter="yes" hide_labels="yes"]' );

		?><!doctype html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( self::translate_title( $lang ) ); ?> - <?php echo esc_html( $site_name ); ?></title>
	<?php
	// Print ONLY the pay4all-form public stylesheet (and any inline CSS
	// attached to that handle by Frontend\Assets — colour variables,
	// theme overrides). Skip wp_head() so third-party plugins can't
	// inject a cookie banner / GA / chat widget on this surface.
	// wp_print_styles() also flushes wp_add_inline_style() additions
	// attached to the same handle.
	wp_print_styles( [ 'p4all-form-public' ] );
	?>
	<style>
		html, body {
			margin: 0;
			padding: 0;
			background: <?php echo esc_attr( $page_bg ); ?>;
			color: <?php echo esc_attr( $text_col ); ?>;
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
			min-height: 100vh;
			-webkit-text-size-adjust: 100%;
		}
		body {
			/* Respect the iPhone notch + home indicator on the standalone surface. */
			padding-top: env(safe-area-inset-top);
			padding-bottom: env(safe-area-inset-bottom);
		}
		.p4all-signup-page {
			max-width: 520px;
			margin: 0 auto;
			padding: 32px 20px 60px;
			box-sizing: border-box;
		}
		.p4all-signup-page-header {
			text-align: center;
			margin-bottom: 24px;
		}
		.p4all-signup-page-logo img,
		.p4all-signup-page-logo a img {
			max-height: 80px;
			max-width: 220px;
			width: auto;
			height: auto;
			display: inline-block;
		}
		.p4all-signup-page-site {
			margin: 12px 0 0;
			font-size: 20px;
			font-weight: 600;
			line-height: 1.3;
			/* Merchant name shares the signup-button text colour so the
			   heading + CTA read as one coherent brand block. Matches
			   the admin preview canvas in Newsletters ▸ Shortcodes. */
			color: <?php echo esc_attr( $heading_col ); ?>;
		}
		.p4all-signup-page-footer {
			text-align: center;
			margin-top: 24px;
			font-size: 11px;
			color: #888;
		}
		.p4all-signup-page-footer a {
			color: #888;
			text-decoration: underline;
		}
		/* Standalone surface : keep the form background transparent so
		   the page's grey backdrop shows through (merchant request). No
		   card, no shadow — the form sits directly on the surface. */
		.p4all-signup-page .p4all-signup-wrap {
			max-width: none;
			width: 100%;
			background: transparent;
			padding: 0;
			box-shadow: none;
		}
		/* Smartphone : eat the outer padding so the form card can
		   stretch edge-to-edge on ~360 px viewports, and shrink the
		   header spacing so the CTA stays above the fold. */
		@media (max-width: 600px) {
			.p4all-signup-page {
				padding: 20px 12px 40px;
			}
			.p4all-signup-page-header {
				margin-bottom: 18px;
			}
			.p4all-signup-page-logo img,
			.p4all-signup-page-logo a img {
				max-height: 64px;
			}
			.p4all-signup-page-site {
				font-size: 18px;
			}
		}
		@media (max-width: 380px) {
			.p4all-signup-page {
				padding: 16px 10px 32px;
			}
		}
	</style>
</head>
<body>
	<div class="p4all-signup-page">
		<?php
		// Header composition : merchant toggles independently the logo
		// and the merchant-name heading from the Newsletters admin
		// accordion. Both default to ON on a fresh install to match
		// the header shape shipped before the toggles existed.
		$show_logo = (int) Schema::get( 'qr_show_logo', 1 ) === 1;
		$show_name = (int) Schema::get( 'qr_show_merchant_name', 1 ) === 1;
		$has_header = ( $show_logo && $logo_html !== '' ) || $show_name;
		?>
		<?php if ( $has_header ) : ?>
			<div class="p4all-signup-page-header">
				<?php if ( $show_logo && $logo_html !== '' ) : ?>
					<div class="p4all-signup-page-logo"><?php
						// Trusted core-generated markup.
						echo wp_kses_post( $logo_html );
					?></div>
				<?php endif; ?>
				<?php if ( $show_name ) : ?>
					<h1 class="p4all-signup-page-site"><?php echo esc_html( $merchant_name ); ?></h1>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php
		// Shortcode output already carries its own escaping — echo raw so
		// the <form> + <script> tags survive.
		echo $form_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by our own shortcode, self-escaping.
		?>

	</div>
	<?php
	// Same story as wp_head above : skip wp_footer() so cookie banners /
	// analytics / chat widgets stay off this surface. The signup form's
	// own JS is embedded inline in the shortcode markup, so we don't
	// need wp_print_scripts() to fire either — nothing to print for
	// the p4all-form-public handle in the footer.
	?>
</body>
</html>
		<?php
	}

	// ------------------------------------------------------------------
	// Language-specific defaults for the standalone header + button.
	// Kept out of the shortcode's own default so the shortcode can
	// coexist with a merchant-embedded copy on their theme (which uses
	// its own title / button) without collision.
	// ------------------------------------------------------------------

	private static function translate_title( string $lang ) : string {
		switch ( $lang ) {
			case 'fr': return 'Inscription';
			case 'de': return 'Anmeldung';
			case 'it': return 'Iscrizione';
			default:   return 'Sign up';
		}
	}

	private static function translate_button( string $lang ) : string {
		switch ( $lang ) {
			case 'fr': return 'Je m\'inscris';
			case 'de': return 'Jetzt anmelden';
			case 'it': return 'Iscrivimi';
			default:   return 'Sign me up';
		}
	}
}
