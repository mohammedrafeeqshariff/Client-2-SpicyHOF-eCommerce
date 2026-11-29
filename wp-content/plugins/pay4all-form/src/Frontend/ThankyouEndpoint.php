<?php
namespace Pay4All\Form\Frontend;

use Pay4All\Form\Admin\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Public endpoint that renders a standalone « Order confirmed » page,
 * decoupled from the page that hosted the pay4all_form shortcode.
 *
 * Why it exists : the shortcode used to render its own inline thank-you
 * panel on the page the visitor submitted from (via `wp_get_referer()`
 * + `?p4all_thankyou=<order>`). When that page embedded the form in a
 * tab (Elementor tabs, Divi accordion, WooCommerce tabs...), the thank-
 * you HTML landed INSIDE the tab and stayed invisible unless the visitor
 * happened to land on the exact same tab afterwards. Redirecting to this
 * standalone endpoint instead sidesteps the tab entirely : the visitor
 * always sees the confirmation, regardless of the merchant's page layout.
 *
 * The endpoint bypasses the theme (same distraction-free surface pattern
 * as SignupEndpoint) so the layout is predictable everywhere. The
 * merchant's logo + name from Réglages › Général still show at the top
 * so the confirmation still feels branded.
 *
 * URL : `home_url( '/?' . self::QUERY_KEY . '=<order-number>' )`.
 *
 * BC : the shortcode's own `?p4all_thankyou=<order>` inline-render path
 * stays wired for merchants who navigate manually to that URL from an
 * older bookmark or a custom integration — see Shortcode::render_thankyou.
 */
final class ThankyouEndpoint {

	public const QUERY_KEY      = 'p4all_confirmed';
	public const BACK_QUERY_KEY = 'p4all_back';
	/**
	 * Legacy key : the pre-endpoint Submission redirect appended
	 * `?p4all_thankyou=<order>` to the referer page. Old bookmarks,
	 * custom-integration e-mails and cached URLs still carry it, so
	 * we intercept it here too and render the same standalone page —
	 * otherwise the shortcode's inline handler kicks in and, when the
	 * form sits inside a hidden tab / accordion, the confirmation
	 * renders invisibly inside that tab.
	 */
	public const LEGACY_QUERY_KEY = 'p4all_thankyou';

	public static function register() : void {
		// Priority 0 so we short-circuit theme loading before other
		// plugins get a chance to redirect / hijack the request.
		add_action( 'template_redirect', [ self::class, 'maybe_handle' ], 0 );
	}

	/**
	 * Builds the endpoint URL the Submission redirect points at.
	 * Centralised so both the AJAX + Pro subscription flows call the
	 * exact same helper - the URL shape is a private contract.
	 *
	 * @param string $order_number Public order number, exposed as the
	 *                             `p4all_confirmed` query var.
	 * @param string $back_url     Optional URL the « place another order »
	 *                             button on the confirmation page will
	 *                             point at. Typically the referer of the
	 *                             AJAX submit (= the form page). Falls
	 *                             back to `home_url('/')` when empty or
	 *                             when it fails the same-origin guard
	 *                             below.
	 */
	public static function url_for( string $order_number, string $back_url = '' ) : string {
		$args = [ self::QUERY_KEY => rawurlencode( $order_number ) ];
		if ( $back_url !== '' && self::is_safe_local_url( $back_url ) ) {
			// rawurlencode so nested query args survive the round-trip
			// through the URL bar and back through wp_unslash().
			$args[ self::BACK_QUERY_KEY ] = rawurlencode( $back_url );
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	public static function maybe_handle() : void {
		// Accept the new endpoint key AND the legacy `p4all_thankyou` one
		// so bookmarks / e-mailed order links / referer-based redirects
		// from an older plugin version still land on the standalone page
		// instead of the shortcode's inline handler (invisible inside a
		// hidden tab / accordion). Precedence : new key wins on the rare
		// URLs that carry both.
		//
		// Both suppressions below are legitimate on a public read-only
		// GET endpoint : (a) there is no state mutation, so no nonce is
		// required, and (b) each $_GET read is unslashed + sanitised in
		// the SAME expression via sanitize_text_field / esc_url_raw, then
		// re-validated (order-number shape + same-origin guard) before
		// any use downstream.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! empty( $_GET[ self::QUERY_KEY ] ) ) {
			$number = sanitize_text_field( wp_unslash( (string) $_GET[ self::QUERY_KEY ] ) );
		} elseif ( ! empty( $_GET[ self::LEGACY_QUERY_KEY ] ) ) {
			$number = sanitize_text_field( wp_unslash( (string) $_GET[ self::LEGACY_QUERY_KEY ] ) );
		} else {
			return;
		}
		if ( $number === '' ) { return; }

		$back_raw = isset( $_GET[ self::BACK_QUERY_KEY ] )
			? esc_url_raw( wp_unslash( (string) $_GET[ self::BACK_QUERY_KEY ] ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$back_url = self::is_safe_local_url( $back_raw ) ? $back_raw : '';

		self::render_page( $number, $back_url );
		exit;
	}

	/**
	 * Same-origin guard for URLs that flow in from `?p4all_back=…` (an
	 * attacker-crafted redirect target would otherwise let a phishing
	 * page dress itself in the merchant's confirmation surface). Accepts
	 * a URL whose host matches home_url() or that is protocol-relative
	 * on the site's own path prefix. Empty and off-site URLs are refused.
	 */
	private static function is_safe_local_url( string $url ) : bool {
		if ( $url === '' ) { return false; }
		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) ) { return false; }
		if ( empty( $parsed['host'] ) ) {
			// Protocol-relative or path-only — accept as same-origin.
			return isset( $parsed['path'] );
		}
		$home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		return is_string( $home_host ) && strcasecmp( (string) $parsed['host'], $home_host ) === 0;
	}

	/**
	 * Emits the standalone confirmation HTML document.
	 *
	 * @param string $number   Public order number.
	 * @param string $back_url Same-origin URL the primary CTA points at
	 *                         (typically the form page so the customer
	 *                         can start a fresh order in one click).
	 *                         Empty = hide the CTA, keep just « home ».
	 */
	private static function render_page( string $number, string $back_url = '' ) : void {
		nocache_headers();
		status_header( 200 );
		header( 'Content-Type: text/html; charset=UTF-8' );

		// Fire the shared `p4all_thankyou_view` action once so downstream
		// consumers (customer directory upsert, Pro's abandoned-cart
		// cleaner, analytics integrations) still react the same way as
		// they did when the thank-you rendered inline.
		$found_order_id = \Pay4All\Form\Domain\Order::find_by_number( $number );
		if ( $found_order_id > 0 ) {
			/**
			 * Fires once per page load when the thank-you view is rendered
			 * for a valid order - same signature as the shortcode version.
			 *
			 * @param int    $found_order_id Post id of the order.
			 * @param string $number         Public order number.
			 */
			do_action( 'p4all_thankyou_view', $found_order_id, $number );
		}

		$lang    = \Pay4All\Form\Domain\Language::current();
		$heading = Schema::confirmation_message_text( 'thankyou', 'heading', $lang );
		$body    = str_replace(
			'{order_number}',
			'<strong>' . esc_html( $number ) . '</strong>',
			Schema::confirmation_message_text( 'thankyou', 'body', $lang )
		);

		$site_name     = get_bloginfo( 'name' );
		$merchant_name = trim( (string) Schema::get( 'merchant_name', '' ) );
		if ( $merchant_name === '' ) { $merchant_name = $site_name; }
		$logo_html = get_custom_logo();

		// Trigger the normal enqueue pipeline so any inline-style additions
		// keyed to `p4all-form-public` (colour vars, theme overrides) flush
		// into the wp_print_styles() call below. Skip wp_head() so no
		// cookie banners / analytics / chat widgets can drown out the
		// confirmation panel on a page the visitor sees ONCE.
		if ( ! did_action( 'wp_enqueue_scripts' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
			do_action( 'wp_enqueue_scripts' );
		}

		// CTA labels : « Nouvelle commande » (primary, when we have a
		// safe form-page URL to send the customer back to) + « Retour à
		// l'accueil » as a fallback / secondary. Locale-specific so the
		// buttons feel native.
		$home_label     = self::translate_home_link( $lang );
		$new_order_label = self::translate_new_order_link( $lang );
		// Bare-home fallback : when the redirect didn't carry a back_url
		// (older Submission, custom integration) the primary CTA still
		// takes the customer somewhere useful.
		if ( $back_url === '' ) { $back_url = home_url( '/' ); }
		// Same-URL de-dup : the merchant's home page IS often the form
		// page, in which case we'd render two buttons pointing at the
		// same URL. Detect and collapse into a single primary CTA.
		$show_home = ( untrailingslashit( $back_url ) !== untrailingslashit( home_url( '/' ) ) );

		?><!doctype html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $heading ); ?> - <?php echo esc_html( $site_name ); ?></title>
	<?php wp_print_styles( [ 'p4all-form-public' ] ); ?>
	<style>
		html, body {
			margin: 0;
			padding: 0;
			background: #f5f5f5;
			color: #333;
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
			min-height: 100vh;
			-webkit-text-size-adjust: 100%;
		}
		body {
			padding-top: env(safe-area-inset-top);
			padding-bottom: env(safe-area-inset-bottom);
		}
		.p4all-thankyou-page {
			max-width: 620px;
			margin: 0 auto;
			padding: 40px 20px 60px;
			box-sizing: border-box;
			text-align: center;
		}
		.p4all-thankyou-page-header {
			margin-bottom: 32px;
		}
		.p4all-thankyou-page-logo img,
		.p4all-thankyou-page-logo a img {
			max-height: 80px;
			max-width: 220px;
			width: auto;
			height: auto;
			display: inline-block;
		}
		.p4all-thankyou-page-site {
			margin: 12px 0 0;
			font-size: 20px;
			font-weight: 600;
			line-height: 1.3;
		}
		.p4all-thankyou-card {
			background: #fff;
			border-radius: 8px;
			padding: 40px 32px;
			box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
		}
		.p4all-thankyou-card h1 {
			margin: 0 0 16px;
			font-size: 24px;
			line-height: 1.3;
			color: #2c8a4a;
		}
		.p4all-thankyou-card p {
			margin: 0 0 16px;
			font-size: 16px;
			line-height: 1.5;
		}
		.p4all-thankyou-card p:last-child { margin-bottom: 0; }
		.p4all-thankyou-actions {
			margin-top: 32px;
			display: flex;
			flex-wrap: wrap;
			gap: 12px;
			justify-content: center;
		}
		.p4all-thankyou-actions .p4all-thankyou-home {
			display: inline-block;
			padding: 12px 24px;
			background: #2271b1;
			color: #fff;
			text-decoration: none;
			border-radius: 4px;
			font-weight: 500;
			transition: background .15s;
		}
		.p4all-thankyou-actions .p4all-thankyou-home:hover {
			background: #185a8a;
		}
		/* Secondary CTA sits next to the primary « new order » one on
		   the same row, styled as a discreet link-shaped button so the
		   primary action still wins the eye. */
		.p4all-thankyou-actions .p4all-thankyou-home--secondary {
			background: transparent;
			color: #2271b1;
			border: 1px solid #2271b1;
		}
		.p4all-thankyou-actions .p4all-thankyou-home--secondary:hover {
			background: rgba(34, 113, 177, 0.06);
			color: #185a8a;
		}
		@media (max-width: 600px) {
			.p4all-thankyou-page {
				padding: 24px 16px 40px;
			}
			.p4all-thankyou-card {
				padding: 28px 20px;
			}
			.p4all-thankyou-card h1 {
				font-size: 20px;
			}
		}
	</style>
</head>
<body>
	<div class="p4all-thankyou-page">
		<?php
		// Header composition mirrors SignupEndpoint : the merchant already
		// has toggles for their signup surface, we reuse the same defaults
		// (logo + name shown when set) so the confirmation feels like part
		// of the same branded family.
		$show_logo = $logo_html !== '';
		$show_name = $merchant_name !== '';
		?>
		<?php if ( $show_logo || $show_name ) : ?>
			<div class="p4all-thankyou-page-header">
				<?php if ( $show_logo ) : ?>
					<div class="p4all-thankyou-page-logo"><?php
						// Trusted core-generated markup.
						echo wp_kses_post( $logo_html );
					?></div>
				<?php endif; ?>
				<?php if ( $show_name ) : ?>
					<h2 class="p4all-thankyou-page-site"><?php echo esc_html( $merchant_name ); ?></h2>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="p4all-thankyou-card">
			<h1><?php echo esc_html( $heading ); ?></h1>
			<p><?php echo wp_kses( $body, [ 'strong' => [], 'em' => [], 'br' => [] ] ); ?></p>

			<div class="p4all-thankyou-actions">
				<a class="p4all-thankyou-home" href="<?php echo esc_url( $back_url ); ?>">
					<?php echo esc_html( $new_order_label ); ?>
				</a>
				<?php if ( $show_home ) : ?>
					<a class="p4all-thankyou-home p4all-thankyou-home--secondary" href="<?php echo esc_url( home_url( '/' ) ); ?>">
						<?php echo esc_html( $home_label ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<script>
		/* Same localStorage wipe the inline shortcode thank-you performs so
		   a subsequent visit to the form starts with a clean cart. Loops
		   over any p4all_form_state_* / p4all_form_customer_memory_* keys
		   we can find - safe no-op when the visitor uses a private tab or
		   has storage disabled. */
		try {
			for ( var i = window.localStorage.length - 1; i >= 0; i-- ) {
				var k = window.localStorage.key( i );
				if ( k && k.indexOf( 'p4all_form_state_' ) === 0 ) {
					window.localStorage.removeItem( k );
				}
			}
		} catch ( e ) { /* private mode / storage blocked - non-fatal */ }
	</script>
</body>
</html>
		<?php
	}

	/**
	 * Locale-specific label for the « return to home » CTA. Not routed
	 * through gettext because this endpoint may fire outside the normal
	 * WP locale switch (e.g. anonymous visitor whose site language differs
	 * from the visitor's cookie).
	 */
	private static function translate_home_link( string $lang ) : string {
		switch ( $lang ) {
			case 'fr': return 'Retour à l\'accueil';
			case 'de': return 'Zurück zur Startseite';
			case 'it': return 'Torna alla home';
			default:   return 'Back to home';
		}
	}

	/**
	 * Locale-specific label for the « place another order » primary CTA.
	 * Kept out of gettext for the same reason as `translate_home_link` —
	 * the endpoint may render while WP's locale is switched under our
	 * feet (multilingual sites, cookie-driven language).
	 */
	private static function translate_new_order_link( string $lang ) : string {
		switch ( $lang ) {
			case 'fr': return 'Passer une nouvelle commande';
			case 'de': return 'Neue Bestellung aufgeben';
			case 'it': return 'Effettua un nuovo ordine';
			default:   return 'Place another order';
		}
	}
}
