<?php
namespace Pay4All\Form\Frontend;

use Pay4All\Form\PostTypes;
use Pay4All\Form\Domain\Form;
use Pay4All\Form\Domain\Product;
use Pay4All\Form\Domain\DeliveryMethod;
use Pay4All\Form\Services\Currency;
use Pay4All\Form\Admin\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Renders the [pay4all_form id="123"] shortcode.
 *
 * Output is a single-page progressive form:
 *   1) Products picker (with live qty + line totals)
 *   2) Customer fields
 *   3) Delivery picker
 *   4) Payment method
 *   5) Recap + submit
 *
 * Live calc + step transitions happen in assets/public/js/form.js.
 */
final class Shortcode {

	public const TAG = 'pay4all_form';

	public static function register() : void {
		add_shortcode( self::TAG, [ self::class, 'render' ] );
		// Emit X-Frame-Options / CSP frame-ancestors as early as possible
		// so the header lands before ANY output (WP or theme). Guarded on
		// pages that actually contain the pay4all_form shortcode.
		add_action( 'send_headers',        [ self::class, 'maybe_send_frame_headers' ], 1 );
		add_action( 'template_redirect',   [ self::class, 'maybe_send_frame_headers' ], 1 );
		// URL-param injection prefills/appends customer fields from the query
		// string (?casier=44). The resulting HTML embeds those values, so
		// any page cache would freeze them for every visitor — force a cache
		// bypass when at least one accepted param is present.
		add_action( 'template_redirect',   [ self::class, 'maybe_bypass_page_cache_for_injected' ], 5 );
		// wpautop stuffs stray <p>/<br> tags inside our form's markup when
		// the shortcode lives in a widget that runs the_content pipeline
		// AFTER do_shortcode. Two entry points cover the common cases :
		//
		//   1) `the_content` : classic block editor / theme templates that
		//      run apply_filters('the_content', ...) on the post body.
		//
		//   2) `widget_text` : legacy « Text » widget AND Elementor's
		//      « Éditeur de texte » widget. WordPress core attaches wpautop
		//      to `widget_text_content` at priority 8. Removing it there
		//      when our shortcode is present lets our HTML through intact.
		//
		// Priority 0 in both hooks = runs before wpautop, so the removal
		// takes effect BEFORE wpautop would fire. Trade-off : other rich-
		// text in the same widget / post loses auto-paragraphing ;
		// merchants restore it with explicit <p> tags in the editor.
		add_filter( 'the_content',  [ self::class, 'disable_wpautop_when_present' ], 0 );
		add_filter( 'widget_text',  [ self::class, 'disable_widget_wpautop_when_present' ], 0 );
		// Elementor's Text Editor widget calls wpautop() outside the
		// widget_text_content filter chain, so the two removals above don't
		// catch it. The documented merchant workflow is to drop the shortcode
		// into Elementor's dedicated « Shortcode » widget instead of the
		// « Éditeur de texte » widget — the Shortcode widget renders raw
		// output with no wpautop. Front-end CSS (form.css) + JS (form.js)
		// still ship a defensive layer that neutralizes stray <p>/<br>
		// inside .p4all-form-wrap, so a merchant mistake degrades gracefully.
	}

	/**
	 * Detects our shortcode inside the current post content and, when found,
	 * removes wpautop from the_content filter chain. Idempotent — safe to
	 * call every time the_content fires (subsequent calls are no-ops).
	 */
	public static function disable_wpautop_when_present( $content ) {
		if ( is_string( $content ) && has_shortcode( $content, self::TAG ) ) {
			remove_filter( 'the_content', 'wpautop' );
			remove_filter( 'the_excerpt', 'wpautop' );
		}
		return $content;
	}

	/**
	 * Same guard, targeted at the widget pipeline. Elementor's text-editor
	 * widget calls apply_filters('widget_text', $content, $this) as its
	 * first step, then chains to widget_text_content where WP core has
	 * wpautop attached at priority 8. Yanking it here catches Elementor
	 * without needing to hook their internal filters.
	 */
	public static function disable_widget_wpautop_when_present( $content ) {
		if ( is_string( $content ) && has_shortcode( $content, self::TAG ) ) {
			remove_filter( 'widget_text_content', 'wpautop', 8 );
		}
		return $content;
	}

	/**
	 * Emit `X-Frame-Options` (and mirror it as CSP `frame-ancestors` for
	 * modern browsers) whenever the current front-end page contains the
	 * `[pay4all_form]` shortcode. Merchant-configurable via Réglages ›
	 * Général › Sécurité (option `frame_options`). Defaults to
	 * `SAMEORIGIN` — blocks brand impersonation and per-domain-licence
	 * abuse via cross-origin iframes.
	 */
	public static function maybe_send_frame_headers() : void {
		if ( is_admin() || headers_sent() ) { return; }
		static $sent = false;
		if ( $sent ) { return; }
		$mode = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'frame_options', 'sameorigin' );
		if ( $mode === 'off' ) { $sent = true; return; }
		if ( ! is_singular() ) { return; }
		$post = get_post();
		if ( ! $post || ! has_shortcode( (string) $post->post_content, self::TAG ) ) { return; }
		$value = strtoupper( $mode ) === 'DENY' ? 'DENY' : 'SAMEORIGIN';
		$csp   = strtoupper( $mode ) === 'DENY' ? "frame-ancestors 'none'" : "frame-ancestors 'self'";
		header( 'X-Frame-Options: ' . $value );
		header( 'Content-Security-Policy: ' . $csp, false );
		$sent = true;
	}

	/**
	 * Reserved query-string keys never accepted as injected customer fields.
	 * Matches both our own p4all_* control params AND common WP / cache
	 * plugin keys that could otherwise pollute the order data.
	 *
	 * @return string[]
	 */
	public static function injection_reserved_keys() : array {
		return [
			'hide',
			// `code` has its own dedicated pipeline (see extract_injected_promo_code)
			// so we exclude it from the generic customer-field injector to avoid
			// double-persistence on the order.
			'code',
			'p', 'page', 'page_id', 'post_type', 'preview', 'preview_id',
			'preview_nonce', 'nonce', 's', 'search', 'paged', 'lang',
			'attachment_id', 'action', 'redirect_to',
		];
	}

	/**
	 * Extracts a promo code / gift-card code from the request query string
	 * ("?code=SUMMER25"). Sanitised the same way the AJAX apply endpoint
	 * sanitises the customer-typed value (upper-case, trimmed, letters +
	 * digits + a small punctuation set). Returns '' when nothing applicable
	 * is present.
	 */
	public static function extract_injected_promo_code() : string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only URL parameter, prefills a public form input ; no state change until the customer clicks Apply.
		if ( ! isset( $_GET['code'] ) ) { return ''; }
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw = sanitize_text_field( wp_unslash( (string) $_GET['code'] ) );
		$raw = strtoupper( trim( $raw ) );
		if ( $raw === '' || strlen( $raw ) > 64 ) { return ''; }
		// Same character set the merchant can type in the promo editor
		// (letters + digits + dash/underscore + spaces). Anything else -
		// accents, HTML, quotes - is refused.
		if ( ! preg_match( '/^[A-Z0-9 _\-]+$/', $raw ) ) { return ''; }
		return $raw;
	}

	/**
	 * Returns true when the key passes the injection allow-list (letters,
	 * digits, underscore, hyphen ; 1..40 chars, does NOT start with `p4all_`
	 * or `_` and is not in `injection_reserved_keys()`).
	 */
	public static function is_injectable_key( string $key ) : bool {
		$key = strtolower( $key );
		if ( ! preg_match( '/^[a-z][a-z0-9_\-]{0,39}$/', $key ) ) { return false; }
		if ( strpos( $key, 'p4all_' ) === 0 )                       { return false; }
		return ! in_array( $key, self::injection_reserved_keys(), true );
	}

	/**
	 * Returns true when the value is alphanumeric + space + hyphen only
	 * (1..64 chars). Rejects HTML, quotes, angles, punctuation, accents.
	 * Deliberately narrow — the feature is designed for identifiers like
	 * "44", "A-12", "Lot 44".
	 */
	public static function is_injectable_value( string $value ) : bool {
		if ( $value === '' )                              { return false; }
		if ( strlen( $value ) > 64 )                      { return false; }
		return (bool) preg_match( '/^[A-Za-z0-9 \-]+$/', $value );
	}

	/**
	 * Reads the current request's query string and returns the accepted
	 * key/value pairs plus the global hide flag. Runs `sanitize_key()` on
	 * keys, strict regex on values.
	 *
	 * @return array{params:array<string,string>, hide:bool}
	 */
	public static function extract_injected_params() : array {
		$out  = [];
		$hide = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only URL parameters that only prefill visible form fields ; no state change, no privileged action.
		foreach ( (array) $_GET as $raw_key => $raw_value ) {
			$key = sanitize_key( wp_unslash( (string) $raw_key ) );
			if ( $key === 'hide' ) { $hide = true; continue; }
			if ( is_array( $raw_value ) )     { continue; }
			if ( ! self::is_injectable_key( $key ) ) { continue; }
			$value = sanitize_text_field( wp_unslash( (string) $raw_value ) );
			if ( ! self::is_injectable_value( $value ) ) { continue; }
			$out[ $key ] = $value;
		}
		return [ 'params' => $out, 'hide' => $hide ];
	}

	/**
	 * Any page carrying our shortcode must not be page-cached : the render
	 * emits a `wp_create_nonce()` inline in the HTML (see templates/shortcode.
	 * php:27 - `p4all_form_submit_<form_id>`), and every WP nonce has a hard
	 * 24 h lifetime. A page-cache plugin (WP Rocket, WP Super Cache, W3TC,
	 * LiteSpeed…) or an aggressive CDN edge cache that serves the same HTML
	 * for longer than that ends up handing every visitor the same, expired
	 * token - Submission::handle() then rejects the form with « Session
	 * expirée. Veuillez recharger la page. ».
	 *
	 * URL-injected params (?casier=44) and the promo-code preload push the
	 * same guarantee harder still because the HTML also embeds URL-specific
	 * values that must never leak across visitors, but the nonce itself is
	 * already reason enough to always mark the render un-cacheable when the
	 * shortcode is present. Kept the function name (was
	 * « _for_injected »)  since it's already registered on `template_redirect`
	 * from register() - renaming would need touching every hook wire.
	 * Guidance : feedback_no_ephemeral_in_cached_html.
	 */
	public static function maybe_bypass_page_cache_for_injected() : void {
		if ( is_admin() )       { return; }
		if ( ! is_singular() )  { return; }
		$post = get_post();
		if ( ! $post || ! has_shortcode( (string) $post->post_content, self::TAG ) ) { return; }
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- industry-standard contract read by every page-cache plugin (WP Rocket, W3TC, LiteSpeed, WP Super Cache, ...).
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		nocache_headers();
	}

	public static function render( $atts ) : string {
		$atts = shortcode_atts( [
			'id'     => 0,
			'layout' => '',
		], (array) $atts, self::TAG );

		$form_id = (int) $atts['id'];
		if ( $form_id <= 0 ) {
			return '<p class="p4all-error">' . esc_html__( 'Missing form identifier.', 'pay4all-form' ) . '</p>';
		}
		$post = get_post( $form_id );
		if ( ! $post || $post->post_type !== PostTypes::FORM || $post->post_status !== 'publish' ) {
			return '<p class="p4all-error">' . esc_html__( 'Form unavailable.', 'pay4all-form' ) . '</p>';
		}

		wp_enqueue_style( 'p4all-form-public' );
		wp_enqueue_script( 'p4all-form-public' );

		// Confirmation view if we just submitted successfully. The order number
		// is a public, non-sensitive identifier sourced from our own redirect
		// URL — no nonce is needed (read-only display). We still sanitize +
		// unslash to keep Plugin Check / WPCS happy and to defend against any
		// crafted ?p4all_thankyou= value.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display, no state change.
		if ( ! empty( $_GET['p4all_thankyou'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display.
			return self::render_thankyou( sanitize_text_field( wp_unslash( (string) $_GET['p4all_thankyou'] ) ) );
		}

		// TWINT cancellation view (customer aborted in the TWINT app).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display.
		if ( ! empty( $_GET['p4all_cancelled'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display.
			return self::render_cancelled( sanitize_text_field( wp_unslash( (string) $_GET['p4all_cancelled'] ) ), $form_id );
		}

		// Layout resolution order: shortcode attribute â†’ per-form override â†’ global default.
		$display     = Form::display_settings( $form_id );
		$layout      = $atts['layout']
			?: ( $display['layout'] !== '' ? $display['layout'] : (string) Schema::get( 'layout_default', 'list' ) );
		// Pass the locale-flattened fields to the template so we don't need to
		// touch every $f['label'] / $f['placeholder'] / $f['html'] / etc.
		// lookup. Disabled fields are still filtered out as before.
		$fields      = array_values( array_filter(
			Form::fields_localized( $form_id, \Pay4All\Form\Domain\Language::current() ),
			static function ( $f ) { return ! empty( $f['enabled'] ); }
		) );
		$product_ids = Form::product_ids( $form_id );
		$delivery_ids= Form::delivery_ids( $form_id );
		$products    = $product_ids ? get_posts( [
			'post_type'      => PostTypes::PRODUCT,
			'post_status'    => 'publish',
			'post__in'       => $product_ids,
			'orderby'        => 'post__in',
			'posts_per_page' => -1,
		] ) : [];

		// Build the rich layout for the template: a mix of resolved WP_Post
		// products and localized section headings. Products that don't load
		// (drafts, deleted) are dropped so the layout never carries dead
		// references into the template.
		$products_by_id   = [];
		foreach ( $products as $p ) { $products_by_id[ (int) $p->ID ] = $p; }
		$current_lang     = \Pay4All\Form\Domain\Language::current();
		$product_layout   = [];
		foreach ( Form::product_layout( $form_id ) as $item ) {
			if ( ( $item['type'] ?? '' ) === 'product' ) {
				$pid = (int) ( $item['id'] ?? 0 );
				if ( isset( $products_by_id[ $pid ] ) ) {
					$product_layout[] = [ 'kind' => 'product', 'pid' => $pid, 'post' => $products_by_id[ $pid ] ];
				}
			} elseif ( ( $item['type'] ?? '' ) === 'heading' ) {
				$title = Form::heading_title( $item, $current_lang );
				if ( $title !== '' ) {
					$product_layout[] = [ 'kind' => 'heading', 'title' => $title ];
				}
			}
		}
		$deliveries  = $delivery_ids ? get_posts( [
			'post_type'      => PostTypes::DELIVERY,
			'post_status'    => 'publish',
			'post__in'       => $delivery_ids,
			'orderby'        => 'post__in',
			'posts_per_page' => -1,
		] ) : [];

		$methods = apply_filters( 'p4all_available_payment_methods', [], $form_id );

		// Payment methods now come from the SELECTED delivery method (one
		// list per delivery, defined in the delivery edit screen). When
		// the form has at least one delivery, we render EVERY available
		// method in the template — the frontend JS then hides those not
		// allowed by the currently-checked delivery, and re-runs that
		// pass whenever the customer changes delivery.
		// When the form has NO delivery configured (deliveries array empty),
		// fall back to the legacy per-form picker.
		if ( empty( $deliveries ) && Form::has_payment_methods_set( $form_id ) ) {
			$form_allowed = Form::payment_methods( $form_id );
			$methods = array_intersect_key( $methods, array_flip( $form_allowed ) );
		}

		// Abandoned-cart recovery lived here — moved to the Pro plugin in 2.0.0.
		// The template still receives $recovered so field-level pre-fill paths
		// stay tolerant when the Pro plugin injects a payload via the
		// `p4all_form_recovered_payload` filter. Expected shape:
		//   [ 'customer' => array<string,scalar>, 'items' => array<int,int>,
		//     'delivery_id' => int, 'payment_method' => string ]
		$recovered = (array) apply_filters( 'p4all_form_recovered_payload', [], $form_id );

		// URL-injected customer fields ("?casier=44" prefills / adds a
		// readonly 'casier' field on the coordonnées step ; "?...&hide"
		// switches those to hidden inputs). Extracted once per render.
		$injection_data      = self::extract_injected_params();
		$injected_params     = (array) $injection_data['params'];
		$hide_injected       = (bool) $injection_data['hide'];
		// URL-injected promo / gift-card code ("?code=SUMMER25"). Rendered
		// as the promo input's initial `value=` so the customer sees it
		// prefilled ; form.js then auto-clicks Apply once the promo widget
		// is bound (no discount is actually granted until the AJAX endpoint
		// validates the code + cart context server-side).
		$injected_promo_code = self::extract_injected_promo_code();

		ob_start();
		include P4ALL_FORM_PATH . 'templates/shortcode.php';
		$html = (string) ob_get_clean();
		// Convert every <p ...> in our template to <div ...> so the
		// form.js `stripWpautopArtifacts()` runtime cleanup can assume
		// any <p> inside .p4all-form-wrap is a wpautop artifact and
		// safe to unwrap. Same visual block-level layout in the browser.
		$html = preg_replace( '#<p(\s[^>]*)?>#i', '<div$1>', $html );
		$html = str_replace( '</p>', '</div>', $html );
		// Strip newlines so wpautop (which detects paragraphs from blank
		// lines) has nothing to split on if it runs against our output
		// in an unexpected pipeline.
		$html = str_replace( [ "\r\n", "\n", "\r" ], ' ', $html );
		$html = preg_replace( '/ {2,}/', ' ', $html );
		return $html;
	}

	private static function render_thankyou( string $number ) : string {
		$number  = sanitize_text_field( $number );

		// Fire a per-order hook the first time this thank-you page is
		// rendered so downstream code (Pay4All Pro's abandoned-cart
		// cleaner, integrations, analytics) can react. Ships $order_id
		// too so consumers don't have to reverse-lookup themselves. No
		// action fired when the number matches no known order (crafted
		// URL). Static per-request guard - if the shortcode appears
		// twice on the same page, we still fire only once.
		static $thankyou_fired = [];
		if ( ! isset( $thankyou_fired[ $number ] ) ) {
			$thankyou_fired[ $number ] = true;
			$found_order_id = \Pay4All\Form\Domain\Order::find_by_number( $number );
			if ( $found_order_id > 0 ) {
				/**
				 * Fires once per page load when the thank-you view is
				 * rendered for a valid order.
				 *
				 * @param int    $found_order_id Post id of the order.
				 * @param string $number         Public order number.
				 */
				do_action( 'p4all_thankyou_view', $found_order_id, $number );
			}
		}

		$lang    = \Pay4All\Form\Domain\Language::current();
		$heading = Schema::confirmation_message_text( 'thankyou', 'heading', $lang );
		$body    = self::expand_order_number(
			Schema::confirmation_message_text( 'thankyou', 'body', $lang ),
			$number
		);
		ob_start();
		?>
		<div class="p4all-form p4all-thankyou">
			<h2><?php echo esc_html( $heading ); ?></h2>
			<p><?php echo wp_kses( $body, [ 'strong' => [], 'em' => [], 'br' => [] ] ); ?></p>
			<?php self::print_clear_state_script(); ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Wraps {order_number} in <strong> and HTML-escapes the dynamic part so a
	 * crafted ?p4all_thankyou=… can't smuggle markup into the panel.
	 */
	private static function expand_order_number( string $template, string $number ) : string {
		return str_replace( '{order_number}', '<strong>' . esc_html( $number ) . '</strong>', $template );
	}

	/**
	 * Shown when the customer aborts the TWINT app payment (cancelled webhook).
	 * Wipes the form's localStorage so a brand-new attempt starts clean.
	 */
	private static function render_cancelled( string $number, int $form_id ) : string {
		$number    = sanitize_text_field( $number );
		// Escape at the echo site (line ~160) instead of pre-escaping here so
		// Plugin Check sees the esc_url() call right next to the output.
		$retry_url = remove_query_arg( 'p4all_cancelled' );
		$lang      = \Pay4All\Form\Domain\Language::current();
		$heading   = Schema::confirmation_message_text( 'cancelled', 'heading', $lang );
		$body      = self::expand_order_number(
			Schema::confirmation_message_text( 'cancelled', 'body', $lang ),
			$number
		);
		ob_start();
		?>
		<div class="p4all-form p4all-cancelled">
			<h2><?php echo esc_html( $heading ); ?></h2>
			<p><?php echo wp_kses( $body, [ 'strong' => [], 'em' => [], 'br' => [] ] ); ?></p>
			<p><a class="button" href="<?php echo esc_url( $retry_url ); ?>"><?php esc_html_e( 'Place a new order', 'pay4all-form' ); ?></a></p>
			<?php self::print_clear_state_script( $form_id ); ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Drops the per-form persisted state when we replace the form with a
	 * thank-you or cancelled message — otherwise the next visit would restore
	 * stale quantities / fields.
	 */
	private static function print_clear_state_script( int $form_id = 0 ) : void {
		// Attached against the public form handle so wp.org's automated
		// review doesn't see a raw <script> in PHP. The handle is
		// enqueued by Frontend\Assets on every page that loads the form.
		wp_add_inline_script( 'p4all-form-public',
			"(function () { try { if (!window.localStorage) return;"
			. " var keys = [];"
			. " for (var i = 0; i < localStorage.length; i++) {"
			. " var k = localStorage.key(i);"
			. " if (k && k.indexOf('p4all_form_state_') === 0) { keys.push(k); }"
			. " }"
			. " keys.forEach(function (k) { localStorage.removeItem(k); });"
			. " } catch (e) {} })();"
		);
	}

	/**
	 * Exposes serialized product data for the JS layer (prices + qty bounds).
	 *
	 * @param \WP_Post[] $products
	 * @return array<string,mixed>
	 */
	public static function form_data_for_js( array $products ) : array {
		$out = [
			'products' => [],
		];
		$vat_on = \Pay4All\Form\Services\Tax::is_enabled();
		foreach ( $products as $p ) {
			$pid = (int) $p->ID;
			$out['products'][ $pid ] = [
				'price'   => Product::price( $pid ),
				'regular' => Product::regular_price( $pid ),
				'sale'    => Product::sale_price( $pid ),
				'min'     => Product::min_qty( $pid ),
				'max'     => Product::max_qty( $pid ),
				'step'    => Product::qty_step( $pid ),
				// VAT rate baked in the TTC price. 0 when VAT is globally
				// off — the JS then skips the breakdown entirely.
				'tax'     => $vat_on ? Product::tax_rate( $pid ) : 0.0,
			];
		}
		return $out;
	}

	/**
	 * @param \WP_Post[] $deliveries
	 * @return array<int,array<string,mixed>>
	 */
	public static function delivery_data_for_js( array $deliveries ) : array {
		$out    = [];
		$vat_on = \Pay4All\Form\Services\Tax::is_enabled();
		foreach ( $deliveries as $d ) {
			$id  = (int) $d->ID;
			$row = [
				'name'            => DeliveryMethod::display_title( $id ),
				'type'            => DeliveryMethod::type( $id ),
				'price'           => DeliveryMethod::price( $id ),
				'free_from'       => DeliveryMethod::free_from( $id ),
				// Payment method keys allowed for this delivery. The form
				// JS hides / shows the payment options based on this list
				// when the customer changes delivery.
				'payment_methods' => DeliveryMethod::payment_methods( $id ),
				// VAT rate on delivery. 0 when either the mode opted out
				// (has_tax === false) or the global toggle is off. Used
				// by the frontend summary to grow the VAT breakdown.
				'tax'             => ( $vat_on && DeliveryMethod::has_tax( $id ) )
					? DeliveryMethod::tax_rate( $id )
					: 0.0,
			];
			// Rate-table specific payload : basis (weight / amount / quantity)
			// + the merchant-defined tiers so the frontend JS can display the
			// live delivery price without an AJAX round-trip. Tiers are
			// already sorted asc by DeliveryMethod::rate_tiers().
			if ( $row['type'] === 'rate_table' ) {
				$row['rate_basis'] = DeliveryMethod::rate_basis( $id );
				$row['rate_tiers'] = DeliveryMethod::rate_tiers( $id );
			}
			$out[ $id ] = $row;
		}
		return $out;
	}

}
