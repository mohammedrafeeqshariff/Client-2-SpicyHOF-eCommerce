<?php
namespace Pay4All\Form\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Source of truth for the structure of `p4all_form_settings`.
 */
final class Schema {

	/**
	 * @return array<string,mixed>
	 */
	public static function defaults() : array {
		return [
			// General
			'merchant_name'       => '',
			'notify_email'        => get_option( 'admin_email' ),
			'merchant_phone'      => '',
			'merchant_address'    => '',
			'low_stock_threshold' => 0,
			'terms_page_id'       => 0,

			// Orders
			'order_prefix'        => 'P4ALL',
			'order_use_year'      => 1,
			'order_start_number'  => 1,
			'order_default_status'=> 'p4all_new',
			'allow_delete_orders' => 0,

			// Minimum order amount (in the merchant's currency). Zero disables
			// the check. When above zero, the front-end validator refuses to
			// submit an order whose products subtotal (before delivery) is
			// below this floor.
			'min_order_amount'    => 0,
			// Per-language merchant-defined error message shown when the cart
			// falls under `min_order_amount`. `%s` is replaced with the
			// formatted minimum amount. Shape: [ lang => 'text with %s' ].
			// Empty entries fall back to an auto-generated message.
			'min_order_messages'  => [],

			// Payments. All methods are always exposed at the global level —
			// the per-form picker handles enabling/disabling. We keep the
			// boolean keys (default 1) for back-compat in case any consumer
			// reads them, but the settings UI no longer shows checkboxes.
			'pay_pickup'          => 1,
			'pay_delivery'        => 1,
			'pay_twint'           => 1,
			// Per-method customer-facing description shown under the method
			// title in the form. Empty = fall back to the built-in default.
			'pay_pickup_desc'     => '',
			'pay_delivery_desc'   => '',
			'pay_twint_desc'      => '',

			// Currency
			'currency_code'       => 'CHF',
			'currency_symbol'     => 'CHF',
			'currency_position'   => 'before',
			'currency_decimals'   => 2,
			'currency_dec_sep'    => '.',
			'currency_thou_sep'   => '\'',

			// Weight unit used to display the merchant's per-product
			// weight on the order form / order detail. Accepted values:
			//   'kg' (default, metric)
			//   'lb' (imperial)
			// The stored value on each product (post meta _p4all_weight) is
			// always the raw number the merchant typed; this setting drives
			// the display suffix.
			'weight_unit'         => 'kg',

			// Display
			'primary_color'       => '#2271b1',
			'layout_default'      => 'list',
			'show_photos'         => 1,
			'show_descriptions'   => 1,

			// Colors (steps + buttons + form wrapper) — exposed under
			// Réglages › Couleur. `color_form_text` is also applied to labels
			// inside the form so the customer-facing text stays consistent.
			'color_form_bg'           => '#ffffff',
			'color_form_text'         => '#333333',
			// `color_field_*` paints every interactive surface inside the
			// form: text inputs / textareas / selects (including their
			// placeholders), product cards, the cart summary table, and the
			// delivery / payment rows. One pair of colors â†’ one cohesive
			// "inside-the-form" theme.
			'color_field_bg'          => '#f5f5f5',
			'color_field_text'        => '#333333',
			'color_step_bg'           => '#f5f5f5',
			'color_step_text'         => '#665665',
			'color_step_active_bg'    => '#2271b1',
			'color_step_active_text'  => '#ffffff',
			'color_step_done_bg'      => '#dceddc',
			'color_step_done_text'    => '#0a4b78',
			'color_btn_prev_bg'       => '#f5f5f5',
			'color_btn_prev_text'     => '#665665',
			'color_btn_next_bg'       => '#2271b1',
			'color_btn_next_text'     => '#ffffff',
			'color_alert_bg'          => '#fff4f4',
			'color_alert_text'        => '#990000',

			// Standalone signup form (shortcode + QR endpoint) button
			// customisation. `signup_button_label` is a per-language map
			// [ lang_code => custom label ] ; a missing / empty entry
			// falls back to gettext `__( 'Sign up' )` in that locale.
			// Empty colours fall back to the order-form primary button
			// palette above.
			'signup_button_label'     => [],
			'signup_button_bg'        => '',
			'signup_button_text'      => '',
			// Background colour of the standalone QR-code signup page
			// (SignupEndpoint). Empty falls back to the light grey
			// (#f5f5f5) baked into the endpoint template.
			'qr_page_bg'              => '',
			// Colour of the merchant-name <h1> at the top of the QR
			// signup page. Empty falls back to the signup button text
			// colour (which mirrors the CTA and reads as one brand).
			'qr_heading_color'        => '',
			// Independent toggles for the QR page header : merchant
			// picks logo alone, name alone, both, or neither. Defaults
			// to « show both » so a fresh install renders the same
			// header the previous version did.
			'qr_show_logo'            => 1,
			'qr_show_merchant_name'   => 1,

			// Data
			'delete_on_uninstall' => 0,

			// Anti-spam. The two guards are independent : the honeypot is on
			// by default (invisible to customers, no downside), the minimum
			// submission delay defaults to 2 s and 0 turns it off.
			'antispam_honeypot'   => 1,
			'antispam_min_seconds'=> 2,

			// Abandon panier — Pro feature. Le délai est un scalaire, le contenu
			// du mail est un tableau imbriqué [ $lang => [ subject, body, cta ] ]
			// pour permettre l'édition par langue via des accordéons (même
			// pattern que l'onglet E-mails). Les défauts par langue vivent dans
			// Services\Mailer::abandoned_cart_email_defaults() pour éviter la
			// duplication ; le stockage démarre à [] et chaque champ vide fait
			// tomber le rendu sur la valeur par défaut de la langue voulue.
			'abandoned_cart_delay_days' => 10,
			'abandoned_cart_email'      => [],

			// Newsletter spooler (Pro feature) — throttling for the
			// broadcast queue. Defaults tuned for a shared host without
			// premium SMTP : 20 mails / 15 min = ~1900 / 24h. Both are
			// configurable under Réglages / E-mail / Mailing.
			'newsletter_batch_size'    => 20,
			'newsletter_batch_delay'   => 15,

			// Security — X-Frame-Options / CSP frame-ancestors.
			// Prevents another site from embedding pages containing the
			// pay4all_form shortcode inside an iframe (brand impersonation,
			// per-domain-licence bypass by agencies). Values :
			//   'sameorigin' (default) : block cross-origin iframes.
			//   'deny'                 : block ALL iframes, even own site.
			//   'off'                  : no header emitted.
			'frame_options'       => 'sameorigin',

			// Virtual products — allowed file extensions at upload time.
			// `wp_handle_upload()` runs with `test_type=false` (merchants
			// need PDF/mp3/epub etc.), so we enforce the allowlist ourselves.
			// Comma-separated extensions (no dots). Empty = allow anything
			// (legacy behaviour, not recommended).
			'virtual_allowed_ext' => 'pdf,mp3,mp4,m4a,epub,zip,jpg,jpeg,png,gif,svg,doc,docx,xls,xlsx,ppt,pptx,txt,csv,html',

			// Languages activated for the merchant-facing front-end. At least
			// one must remain selected; defaults to the WP locale (fr/de/it/en)
			// or 'fr' if WP runs in another language.
			'languages'           => self::default_languages(),

			// ISO-3166-1 alpha-2 codes the merchant ships to. An empty array
			// means "no restriction" - the country picker in a form lists all
			// 249 countries. When populated, the picker is filtered down to
			// this whitelist. Managed from Settings > Languages and countries.
			'commerce_countries'  => [],

			// Per-method per-language payment description shown under the
			// method title in the form. Shape:
			//   [ method_key => [ lang => string ] ]
			// Legacy pay_*_desc keys above stay populated for back-compat and
			// are read as a primary-language fallback by payment_description().
			'payment_descriptions' => [],

			// Per-slug per-language confirmation panels rendered on the form
			// page after submission (thank-you / cancelled). Shape:
			//   [ slug => [ lang => [ heading => ..., body => ... ] ] ]
			'confirmation_messages' => [],

			// Per-template per-language email content. Shape:
			//   [ tpl_slug => [ lang => [ subject => ..., heading => ..., intro => ..., outro => ... ] ] ]
			// Empty by default — merchants opt-in to overrides; Mailer falls
			// back to its built-in FR defaults when a slot isn't filled.
			'emails'              => [],

			// Delivery hours + locations (Réglages › Horaires et lieux de
			// livraison). Days are keyed mon..sun ; each entry carries a
			// « closed » flag + an ordered list of time slots (start / end in
			// HH:MM). Holidays is a free-text field, one entry per line, each
			// line either « DD.MM.YYYY » or « DD.MM.YYYY - DD.MM.YYYY ». NPAs
			// is a comma-separated list of postal codes ; empty = delivers
			// everywhere.
			'delivery_days'          => self::default_delivery_days(),
			'delivery_holidays'      => '',
			// Granularity (in minutes) of the client-facing time slot picker
			// when a delivery method opts into « certaines heures ».
			// Whitelisted set : 15, 30 or 60. Default 30 (typical logistics
			// planning cadence).
			'delivery_slot_interval' => 30,
			// Minimum notice period (in MINUTES) the merchant needs before a
			// slot can be picked. Prevents a customer from ordering « 100
			// meals in 30 minutes ». Range 0..10080 (up to a week), 0 meaning
			// no notice period at all. Default 60 min.
			// Installs made before this setting moved to minutes still hold
			// `delivery_lead_hours` ; Schema::delivery_lead_minutes() converts
			// them on read, so no upgrade routine is needed.
			'delivery_lead_minutes'  => 60,

			// Invoicing tab (Réglages › Facture). All fields are opt-in ; a
			// fresh install ships with everything OFF so the plugin behaves
			// exactly like pre-invoicing versions until the merchant picks
			// what they want.
			//
			// Whether the plugin generates an invoice PDF (customer + admin
			// e-mails receive it as attachment ; admin downloads it from the
			// order detail screen).
			'invoice_enabled'        => 0,
			// Whether the plugin generates a delivery-note PDF (admin only,
			// downloaded from the order detail screen ; no prices on the
			// document — reserved for physical order preparation).
			'delivery_note_enabled'  => 0,
			// Media library attachment ID for the logo shown at the top of
			// both the invoice and the delivery note.
			'invoice_logo_id'        => 0,
			// Logo display width in centimeters. Height auto-scales to keep
			// the aspect ratio of the source image. Clamped 1..15 cm.
			'invoice_logo_height_cm' => 1.2,
			// C5 envelope window position + size (in millimeters). Defaults
			// tuned for a standard Swiss C5/6 right-window envelope. Merchant
			// can tweak if their envelopes differ.
			'invoice_window_x_mm'      => 120,
			'invoice_window_y_mm'      => 50,
			'invoice_window_width_mm'  => 75,
			'invoice_window_height_mm' => 45,
			// Envelope window side. « right » is the Swiss C5/6 standard, in
			// which case the header logo + merchant block sits on the LEFT of
			// the page and the address window sits on the right. « left »
			// swaps the two - address on the left, logo/merchant on the right.
			'invoice_window_side'      => 'right',
			// VAT toggle. When off, no VAT line is displayed anywhere (front-
			// end summary, invoice PDF, admin order detail). When on, prices
			// are considered VAT-inclusive (TTC) and the summary + invoice
			// show a « dont TVA X% » breakdown grouped by rate.
			'vat_enabled'            => 0,
			// Default VAT rate applied to every product / delivery unless
			// they carry a per-post override. 8.1% = current Swiss standard
			// rate. Range 0..100.
			'vat_default_rate'       => 8.1,
		];
	}

	/**
	 * Order of the days the settings UI walks through, keyed by the short
	 * codes we persist under `delivery_days`. Monday first (ISO 8601).
	 *
	 * @return array<string,string> day_code => human label (localisable)
	 */
	public static function delivery_day_labels() : array {
		return [
			'mon' => __( 'Monday',    'pay4all-form' ),
			'tue' => __( 'Tuesday',    'pay4all-form' ),
			'wed' => __( 'Wednesday', 'pay4all-form' ),
			'thu' => __( 'Thursday',    'pay4all-form' ),
			'fri' => __( 'Friday', 'pay4all-form' ),
			'sat' => __( 'Saturday',   'pay4all-form' ),
			'sun' => __( 'Sunday', 'pay4all-form' ),
		];
	}

	/**
	 * @return array<string,array{closed:int,slots:array<int,array{start:string,end:string}>}>
	 */
	public static function default_delivery_days() : array {
		$out = [];
		foreach ( array_keys( self::delivery_day_labels() ) as $code ) {
			// Default : open Mon-Fri with a single blank slot ready to fill,
			// weekend closed. Merchant can override any of it in the UI.
			$closed = in_array( $code, [ 'sat', 'sun' ], true ) ? 1 : 0;
			$out[ $code ] = [
				'closed' => $closed,
				'slots'  => $closed ? [] : [ [ 'start' => '', 'end' => '' ] ],
			];
		}
		return $out;
	}

	/**
	 * Locale-aware default: pick the 2-char prefix of the WP locale if it's a
	 * supported language, otherwise fall back to French.
	 *
	 * @return string[]
	 */
	public static function default_languages() : array {
		$wp = strtolower( substr( (string) get_locale(), 0, 2 ) );
		return in_array( $wp, self::SUPPORTED_LANGUAGES, true ) ? [ $wp ] : [ 'fr' ];
	}

	/**
	 * Single language allowed on the free version : the site's own locale when
	 * we support it, otherwise English. Multi-language selection is a Pro
	 * feature — this helper is consumed by sanitize() to force the guard and
	 * by the settings template to pre-check the right box.
	 */
	public static function free_language() : string {
		$wp = strtolower( substr( (string) get_locale(), 0, 2 ) );
		return in_array( $wp, self::SUPPORTED_LANGUAGES, true ) ? $wp : 'en';
	}

	/**
	 * Every settings key that stores a hex color. Shared by defaults(),
	 * sanitize() and the Colour tab template so a new color always lands in
	 * every consumer at once.
	 *
	 * @return string[]
	 */
	public static function color_field_keys() : array {
		return [
			'primary_color',
			'color_form_bg',        'color_form_text',
			'color_field_bg',       'color_field_text',
			'color_step_bg',        'color_step_text',
			'color_step_active_bg', 'color_step_active_text',
			'color_step_done_bg',   'color_step_done_text',
			'color_btn_prev_bg',    'color_btn_prev_text',
			'color_btn_next_bg',    'color_btn_next_text',
			'color_alert_bg',       'color_alert_text',
		];
	}

	public const SUPPORTED_LANGUAGES = [ 'fr', 'de', 'it', 'en' ];

	/**
	 * Currencies exposed in the "Devise" tab picker. Order matters: the trio
	 * CHF/EUR/USD is intentionally at the top (Swiss + major international
	 * currencies), then the rest alphabetically. Every code here is accepted
	 * by Stripe Checkout — the picker is only shown when TWINT is inactive.
	 *
	 * @return array<string,string> code => human label (localizable via __)
	 */
	public static function available_currencies() : array {
		$prio = [
			'CHF' => __( 'Swiss franc',      'pay4all-form' ),
			'EUR' => __( 'Euro',              'pay4all-form' ),
			'USD' => __( 'US dollar',  'pay4all-form' ),
		];
		$rest = [
			'AED' => __( 'UAE dirham',           'pay4all-form' ),
			'AUD' => __( 'Australian dollar',          'pay4all-form' ),
			'BGN' => __( 'Bulgarian lev',                'pay4all-form' ),
			'BRL' => __( 'Brazilian real',             'pay4all-form' ),
			'CAD' => __( 'Canadian dollar',            'pay4all-form' ),
			'CNY' => __( 'Chinese yuan',               'pay4all-form' ),
			'CZK' => __( 'Czech koruna',           'pay4all-form' ),
			'DKK' => __( 'Danish krone',           'pay4all-form' ),
			'GBP' => __( 'Pound sterling',             'pay4all-form' ),
			'HKD' => __( 'Hong Kong dollar',        'pay4all-form' ),
			'HUF' => __( 'Hungarian forint',            'pay4all-form' ),
			'IDR' => __( 'Indonesian rupiah',        'pay4all-form' ),
			'ILS' => __( 'Israeli shekel',           'pay4all-form' ),
			'INR' => __( 'Indian rupee',            'pay4all-form' ),
			'JPY' => __( 'Japanese yen',               'pay4all-form' ),
			'KRW' => __( 'South Korean won',                 'pay4all-form' ),
			'MAD' => __( 'Moroccan dirham',            'pay4all-form' ),
			'MXN' => __( 'Mexican peso',              'pay4all-form' ),
			'MYR' => __( 'Malaysian ringgit',          'pay4all-form' ),
			'NOK' => __( 'Norwegian krone',       'pay4all-form' ),
			'NZD' => __( 'New Zealand dollar',       'pay4all-form' ),
			'PHP' => __( 'Philippine peso',             'pay4all-form' ),
			'PLN' => __( 'Polish zloty',             'pay4all-form' ),
			'RON' => __( 'Romanian leu',                'pay4all-form' ),
			'SAR' => __( 'Saudi riyal',             'pay4all-form' ),
			'SEK' => __( 'Swedish krona',          'pay4all-form' ),
			'SGD' => __( 'Singapore dollar',        'pay4all-form' ),
			'THB' => __( 'Thai baht',           'pay4all-form' ),
			'TRY' => __( 'Turkish lira',               'pay4all-form' ),
			'TWD' => __( 'Taiwan dollar',           'pay4all-form' ),
			'ZAR' => __( 'South African rand',          'pay4all-form' ),
		];
		return $prio + $rest;
	}

	/**
	 * Default symbol position (before/after the number) for a currency code -
	 * follows the most common local convention:
	 *   - CHF, USD, GBP, JPY, CNY, ₹, ₪, ₩, ฿, etc.  -> symbol BEFORE the number
	 *   - EUR + Nordic + Central-Eastern Europe       -> symbol AFTER
	 *
	 * Used as a UX suggestion in the settings picker: when the merchant
	 * switches currency, the Position dropdown auto-updates unless they've
	 * touched it manually.
	 */
	public static function currency_position_default( string $code ) : string {
		$after = [
			'EUR', 'SEK', 'NOK', 'DKK', 'PLN', 'CZK', 'HUF', 'RON', 'BGN',
			'TRY', 'IDR', 'ZAR', 'MAD',
		];
		return in_array( strtoupper( $code ), $after, true ) ? 'after' : 'before';
	}

	/**
	 * Default symbol to prefill when the merchant picks a currency code. Falls
	 * back to the code itself when no glyph is common enough to be recognised
	 * (e.g. "CHF", "SEK").
	 */
	/**
	 * Returns the country list the merchant ships to, keyed by ISO-3166-1
	 * alpha-2 -> translated name in $lang, sorted alphabetically.
	 *
	 * Empty commerce_countries setting -> full 249-country list is returned.
	 * Fallback to the full list if the Countries class is missing (should
	 * never happen once the plugin is properly deployed).
	 *
	 * Used by :
	 *   - the country picker in the frontend form (field type 'country')
	 *   - any future geo-restricted delivery / tax logic
	 *
	 * @return array<string,string> ISO2 -> translated name
	 */
	public static function commerce_countries( string $lang = 'en' ) : array {
		if ( ! class_exists( '\\Pay4All\\Form\\Domain\\Countries' ) ) {
			return [];
		}
		$all       = \Pay4All\Form\Domain\Countries::all( $lang );
		$whitelist = self::get( 'commerce_countries', [] );
		if ( ! is_array( $whitelist ) || empty( $whitelist ) ) {
			return $all;
		}
		$filtered = [];
		foreach ( $whitelist as $iso2 ) {
			$iso2 = strtoupper( (string) $iso2 );
			if ( isset( $all[ $iso2 ] ) ) {
				$filtered[ $iso2 ] = $all[ $iso2 ];
			}
		}
		// Preserve the alphabetical sort of `$all` : $whitelist iteration
		// above may have re-ordered, so re-sort by translated name.
		asort( $filtered, SORT_NATURAL | SORT_FLAG_CASE );
		return $filtered;
	}

	/**
	 * Repairs the mojibake variants of common currency glyphs (double-
	 * encoded UTF-8 read as Latin-1 then re-saved as UTF-8). A pre-1.x
	 * bug persisted `â‚¬` / `Â£` etc. into the options table ; existing
	 * installs need this on read AND on save so a page reload after the
	 * fix shows the correct glyph without asking the merchant to
	 * re-pick their currency.
	 */
	public static function fix_currency_symbol_mojibake( string $symbol ) : string {
		if ( $symbol === '' ) { return ''; }
		static $map = [
			'â‚¬' => '€',
			'Â£'  => '£',
			'Â¥'  => '¥',
			'â‚¹' => '₹',
			'â‚ª' => '₪',
			'â‚©' => '₩',
			'à¸¿' => '฿',
		];
		return strtr( $symbol, $map );
	}

	public static function currency_symbol_default( string $code ) : string {
		$map = [
			'CHF' => 'CHF',
			'EUR' => '€',
			'USD' => '$',
			'GBP' => '£',
			'JPY' => '¥',
			'CNY' => '¥',
			'INR' => '₹',
			'ILS' => '₪',
			'KRW' => '₩',
			'THB' => '฿',
			'AUD' => 'A$',
			'CAD' => 'C$',
			'NZD' => 'NZ$',
			'HKD' => 'HK$',
			'SGD' => 'S$',
			'MXN' => 'MX$',
			'BRL' => 'R$',
		];
		$code = strtoupper( $code );
		return $map[ $code ] ?? $code;
	}

	/**
	 * Built-in localised descriptions shown under each payment method title in
	 * the form. Used as both the placeholder of the empty input AND the actual
	 * text sent to the customer when the merchant hasn't overridden anything.
	 *
	 * Non-ASCII written as \u{xxxx} escapes (see Mailer::email_defaults for the
	 * same convention) so the file stays pure ASCII.
	 */
	/**
	 * English source strings for the confirmation panels rendered on the form
	 * page after submission. Translations for fr_FR / de_DE / it_IT live in
	 * /languages/*.po|mo and are picked up by translate() inside
	 * confirmation_message_text().
	 *
	 * Supported placeholder: {order_number} (replaced at render time, wrapped
	 * in <strong> so the number stays visually salient).
	 *
	 * Shape: [ slug => [ 'en' => [ heading => ..., body => ... ] ] ].
	 */
	public const CONFIRMATION_MESSAGES_DEFAULTS = [
		'thankyou' => [
			'en' => [
				'heading' => "Thank you for your order!",
				'body'    => "Your order {order_number} has been registered. You will receive a confirmation email shortly.",
			],
		],
		'cancelled' => [
			'en' => [
				'heading' => "Order cancelled",
				'body'    => "Your order {order_number} has been cancelled. You can start over by filling in the form again.",
			],
		],
	];

	/** Editable fields per confirmation message. */
	public const CONFIRMATION_FIELDS = [ 'heading', 'body' ];

	/**
	 * Returns the localised confirmation text for ($slug, $field). Resolution
	 * order:
	 *   1. per-lang merchant override
	 *   2. primary-lang merchant override
	 *   3. gettext translation of the English source for the current locale
	 *   4. raw English source (final fallback)
	 *
	 * The merchant-override branches are preserved so a shop with custom copy
	 * per FR/DE/IT/EN keeps its texts on upgrade. The built-in default is
	 * looked up through the shipped .mo file rather than a hardcoded
	 * per-language subarray.
	 */
	public static function confirmation_message_text( string $slug, string $field, ?string $lang = null ) : string {
		$primary = self::primary_language_code();
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}

		$all      = (array) self::get( 'confirmation_messages', [] );
		$defaults = self::CONFIRMATION_MESSAGES_DEFAULTS;
		$source   = (string) ( $defaults[ $slug ]['en'][ $field ] ?? '' );

		$chain = [
			$all[ $slug ][ $lang ][ $field ]    ?? '',
			$all[ $slug ][ $primary ][ $field ] ?? '',
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- $source is a trusted internal English string from CONFIRMATION_MESSAGES_DEFAULTS['en']; the .pot is generated from that same constant.
			$source !== '' ? \__( $source, 'pay4all-form' ) : '',
			$source,
		];
		foreach ( $chain as $v ) {
			if ( trim( (string) $v ) !== '' ) { return (string) $v; }
		}
		return '';
	}

	/**
	 * Returns the built-in confirmation defaults ({ heading, body }) for
	 * ($slug) translated into ($lang). Used by the settings UI to prefill
	 * the per-language accordions with the shipped defaults (value + HTML
	 * placeholder) so the merchant sees what will be sent if they leave
	 * the field empty.
	 *
	 * Uses switch_to_locale + restore_previous_locale so the calling admin
	 * screen keeps its own locale after the call.
	 *
	 * @return array{heading:string,body:string}
	 */
	public static function confirmation_defaults_for( string $slug, string $lang ) : array {
		$en = self::CONFIRMATION_MESSAGES_DEFAULTS[ $slug ]['en'] ?? [ 'heading' => '', 'body' => '' ];
		$map = [ 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US' ];
		$wp  = $map[ $lang ] ?? '';
		$switched = ( $wp !== '' && $wp !== 'en_US' && function_exists( 'switch_to_locale' ) )
			? switch_to_locale( $wp ) : false;
		$out = [
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- $en values are trusted internal English source strings.
			'heading' => $en['heading'] !== '' ? \__( $en['heading'], 'pay4all-form' ) : '',
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
			'body'    => $en['body']    !== '' ? \__( $en['body'],    'pay4all-form' ) : '',
		];
		if ( $switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		return $out;
	}

	/**
	 * Returns the built-in payment description default for ($method) in
	 * ($lang). Same pattern as confirmation_defaults_for(): switch locale,
	 * gettext lookup, restore. Used by the settings UI to prefill the
	 * per-language payment description textareas.
	 */
	public static function payment_default_for( string $method, string $lang ) : string {
		$source = (string) ( self::PAYMENT_DESC_DEFAULTS[ $method ]['en'] ?? '' );
		if ( $source === '' ) { return ''; }
		$map = [ 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US' ];
		$wp  = $map[ $lang ] ?? '';
		$switched = ( $wp !== '' && $wp !== 'en_US' && function_exists( 'switch_to_locale' ) )
			? switch_to_locale( $wp ) : false;
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- $source is a trusted internal English string from PAYMENT_DESC_DEFAULTS['en'].
		$out = \__( $source, 'pay4all-form' );
		if ( $switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		return $out;
	}

	/**
	 * Localised "minimum order" error message for the current request lang.
	 *
	 * Message source resolution : per-form meta (when `$form_id` is
	 * supplied and the form has a saved bag) â†’ legacy global setting
	 * (`min_order_messages`) â†’ auto-generated per-language fallback.
	 */
	public static function min_order_message_text( float $min_amount, ?string $lang = null, int $form_id = 0 ) : string {
		$primary = self::primary_language_code();
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}
		$all = ( $form_id > 0 )
			? \Pay4All\Form\Domain\Form::min_order_messages( $form_id )
			: (array) self::get( 'min_order_messages', [] );
		$formatted = \Pay4All\Form\Services\Currency::format( $min_amount );

		$chain = [
			$all[ $lang ]    ?? '',
			$all[ $primary ] ?? '',
		];
		foreach ( $chain as $tpl ) {
			if ( trim( (string) $tpl ) !== '' ) {
				return strpos( (string) $tpl, '%s' ) !== false
					? sprintf( (string) $tpl, $formatted )
					: (string) $tpl . ' ' . $formatted;
			}
		}
		// Auto-generated fallback: English source routed through gettext for
		// the requested locale (switched temporarily so a merchant querying
		// $lang='de' gets the German translation even from an admin context
		// running in French).
		$map = [ 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US' ];
		$wp  = $map[ $lang ] ?? '';
		$switched = ( $wp !== '' && $wp !== 'en_US' && function_exists( 'switch_to_locale' ) )
			? switch_to_locale( $wp ) : false;
		/* translators: %s = formatted minimum-order amount (currency + value). */
		$tpl = __( 'Minimum order: %s.', 'pay4all-form' );
		if ( $switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		return sprintf( $tpl, $formatted );
	}

	/**
	 * English source strings for the built-in payment method descriptions.
	 * Translations live in /languages/*.po|mo and are resolved via translate()
	 * inside payment_description(). Bank-transfer keeps its multi-line
	 * placeholder shape so the merchant can rewrite it in Réglages › Paiement.
	 *
	 * Shape: [ method_key => [ 'en' => string ] ].
	 */
	public const PAYMENT_DESC_DEFAULTS = [
		'pickup' => [
			'en' => "You pay at pickup.",
		],
		'on_delivery' => [
			'en' => "You pay on delivery.",
		],
		// Bank-transfer template. The IBAN / BIC / beneficiary values below are
		// obvious placeholders - the merchant is expected to replace them in
		// Settings > Payment. Kept as a multi-line string (real newlines, not
		// \n literals) so both the customer checkout picker and the customer
		// confirmation email render the info on separate lines.
		'bank_transfer' => [
			'en' => "Pay by bank transfer to the account below. Please include your order number in the reference.\nBeneficiary: Your company Ltd.\nIBAN: CH00 0000 0000 0000 0000 0\nBIC / SWIFT: XXXXXXXX",
		],
		'twint_auto' => [
			'en' => "Pay your order right away with the TWINT app.",
		],
		'stripe' => [
			'en' => "Pay securely with your credit card. You will be redirected to a secure payment page.",
		],
		'mypos' => [
			'en' => "Pay securely with your credit or debit card via myPOS. You will be redirected to a secure payment page.",
		],
	];

	/**
	 * Returns the customer-facing description for ($method) in the requested
	 * language. Resolution order:
	 *   1. per-lang merchant override
	 *   2. primary-lang merchant override
	 *   3. legacy single-string setting (back-compat with the pre-multi-lang
	 *      flat shape; treated as a primary-lang override)
	 *   4. gettext translation of the English built-in default for the current
	 *      locale (via the shipped .mo file)
	 *   5. raw English built-in default (final fallback)
	 */
	public static function payment_description( string $method, ?string $lang = null ) : string {
		$primary = self::primary_language_code();
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}

		$all          = (array) self::get( 'payment_descriptions', [] );
		$legacy_map   = [ 'pickup' => 'pay_pickup_desc', 'on_delivery' => 'pay_delivery_desc', 'twint_auto' => 'pay_twint_desc', 'stripe' => 'pay_stripe_desc' ];
		$legacy_value = isset( $legacy_map[ $method ] ) ? trim( (string) self::get( $legacy_map[ $method ], '' ) ) : '';
		$source       = (string) ( self::PAYMENT_DESC_DEFAULTS[ $method ]['en'] ?? '' );

		$chain = [
			$all[ $method ][ $lang ]    ?? '',
			$all[ $method ][ $primary ] ?? '',
			$lang === $primary ? $legacy_value : '',
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- $source is a trusted internal English string from PAYMENT_DESC_DEFAULTS['en']; the .pot is generated from that same constant.
			$source !== '' ? \__( $source, 'pay4all-form' ) : '',
			$source,
		];
		foreach ( $chain as $v ) {
			if ( trim( (string) $v ) !== '' ) { return (string) $v; }
		}
		return '';
	}

	/**
	 * First activated language from Réglages › Langue, used as the authoritative
	 * fallback when a translation slot isn't filled. Same shape as
	 * Domain\Language::primary().
	 */
	public static function primary_language_code() : string {
		$langs = (array) self::get( 'languages', [] );
		$langs = array_values( array_intersect( $langs, self::SUPPORTED_LANGUAGES ) );
		return $langs[0] ?? 'fr';
	}

	/**
	 * Coerce raw $_POST values into clean settings.
	 *
	 * @param array<string,mixed> $input
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ) : array {
		$defaults = self::defaults();
		$current  = get_option( 'p4all_form_settings', [] );
		if ( ! is_array( $current ) ) { $current = []; }
		$merged   = array_merge( $defaults, $current );

		if ( ! is_array( $input ) ) { return $merged; }

		$out = $merged;

		$str_fields = [
			'merchant_name', 'merchant_phone', 'order_prefix',
			'currency_code', 'currency_symbol', 'currency_dec_sep', 'currency_thou_sep',
			'pay_pickup_desc', 'pay_delivery_desc', 'pay_twint_desc',
		];
		foreach ( $str_fields as $k ) {
			if ( isset( $input[ $k ] ) ) {
				$out[ $k ] = sanitize_text_field( wp_unslash( (string) $input[ $k ] ) );
			}
		}

		// Signup button label is a per-language map [ lang => label ] so
		// merchants who serve multiple audiences can localise the CTA
		// without touching the shortcode attribute. Empty entries drop
		// out so the resolver in Signup.php falls back to gettext.
		if ( isset( $input['signup_button_label'] ) && is_array( $input['signup_button_label'] ) ) {
			$labels = [];
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each nested value is sanitized in the loop below.
			foreach ( wp_unslash( $input['signup_button_label'] ) as $lang => $raw ) {
				$lang = strtolower( sanitize_key( (string) $lang ) );
				if ( ! in_array( $lang, self::SUPPORTED_LANGUAGES, true ) ) { continue; }
				$val = trim( sanitize_text_field( (string) $raw ) );
				if ( $val === '' ) { continue; }
				$labels[ $lang ] = mb_substr( $val, 0, 60 );
			}
			$out['signup_button_label'] = $labels;
		}

		// Signup button colours accept EMPTY (meaning « use the default
		// order-form primary palette »), unlike the colour_field_keys()
		// pipeline below which refuses empty values. Sanitize inline so
		// clearing the picker stays a valid state.
		// QR-page header toggles. Both accept 0/1 ; missing = no change
		// (allows atomic updates from the Newsletters admin form).
		foreach ( [ 'qr_show_logo', 'qr_show_merchant_name' ] as $k ) {
			if ( array_key_exists( $k, $input ) ) {
				$out[ $k ] = ! empty( $input[ $k ] ) ? 1 : 0;
			}
		}

		foreach ( [ 'signup_button_bg', 'signup_button_text', 'qr_page_bg', 'qr_heading_color' ] as $k ) {
			if ( isset( $input[ $k ] ) ) {
				$raw = trim( (string) wp_unslash( (string) $input[ $k ] ) );
				if ( $raw === '' ) {
					$out[ $k ] = '';
				} else {
					$col = sanitize_hex_color( $raw );
					if ( $col ) { $out[ $k ] = $col; }
				}
			}
		}

		// Merchant name is « required » in the UI (HTML5 attribute) but the
		// form can still POST an empty string if the browser bypasses
		// validation OR if the field never had a value on legacy installs
		// upgrading through this save. Fall back to the WordPress site name
		// so downstream consumers (e-mail from-address, standalone signup
		// header, PDF invoices) always have a non-empty label to render.
		if ( trim( (string) ( $out['merchant_name'] ?? '' ) ) === '' ) {
			$out['merchant_name'] = (string) get_bloginfo( 'name' );
		}

		// Merchant address is multi-line by nature (street on one line, NPA +
		// city on the next, country below). sanitize_text_field() collapses
		// newlines to spaces, which then broke the layout in the PDF invoice
		// and the confirmation e-mail. sanitize_textarea_field() preserves
		// \n while still stripping tags and control chars.
		if ( isset( $input['merchant_address'] ) ) {
			$out['merchant_address'] = sanitize_textarea_field( wp_unslash( (string) $input['merchant_address'] ) );
		}

		if ( isset( $input['notify_email'] ) ) {
			$out['notify_email'] = sanitize_email( wp_unslash( (string) $input['notify_email'] ) );
		}

		// WP-global timezone — exposé ici pour les admins qui ne savent pas où
		// trouver Réglages › Général › Fuseau horaire. La valeur est écrite dans
		// l'option WP standard `timezone_string`, PAS dans p4all_form_settings,
		// afin de ne pas dupliquer l'état.
		if ( isset( $input['wp_timezone_string'] ) ) {
			$tz_raw = sanitize_text_field( wp_unslash( (string) $input['wp_timezone_string'] ) );
			if ( in_array( $tz_raw, timezone_identifiers_list(), true ) ) {
				update_option( 'timezone_string', $tz_raw );
				update_option( 'gmt_offset', 0 );
			} elseif ( preg_match( '/^UTC[+-]?\d+(?:\.\d+)?$/', $tz_raw ) ) {
				// Format décalage manuel "UTC+1", "UTC-3.5"… accepté par WP core.
				update_option( 'timezone_string', '' );
				update_option( 'gmt_offset', (float) str_replace( 'UTC', '', $tz_raw ) );
			}
		}

		$int_fields = [
			'terms_page_id', 'order_start_number',
			'currency_decimals',
			'low_stock_threshold',
		];
		foreach ( $int_fields as $k ) {
			if ( isset( $input[ $k ] ) ) {
				$out[ $k ] = max( 0, (int) $input[ $k ] );
			}
		}

		$bool_fields = [
			'order_use_year', 'allow_delete_orders',
			'pay_pickup', 'pay_delivery', 'pay_twint',
			'show_photos', 'show_descriptions',
		];
		foreach ( $bool_fields as $k ) {
			$out[ $k ] = empty( $input[ $k ] ) ? 0 : 1;
		}

		// Data tab (Réglages › Données). Guarded by its own hidden flag,
		// like the other tabs : an unchecked checkbox simply doesn't post,
		// so without this guard saving ANY other tab would silently switch
		// the honeypot and the uninstall option back off.
		if ( ! empty( $input['data_submitted'] ) ) {
			$out['delete_on_uninstall'] = empty( $input['delete_on_uninstall'] ) ? 0 : 1;
			$out['antispam_honeypot']   = empty( $input['antispam_honeypot'] )   ? 0 : 1;

			// Minimum submission delay, in seconds, now independent from the
			// honeypot : 0 disables the delay check on its own. Capped at
			// 60 s so a typo can't lock every customer out of the form.
			$secs = isset( $input['antispam_min_seconds'] ) ? (int) $input['antispam_min_seconds'] : 2;
			if ( $secs < 0 )  { $secs = 0; }
			if ( $secs > 60 ) { $secs = 60; }
			$out['antispam_min_seconds'] = $secs;
		}

		if ( isset( $input['order_default_status'] ) ) {
			$valid = array_keys( \Pay4All\Form\Admin\Orders\Statuses::all() );
			$val   = sanitize_key( wp_unslash( (string) $input['order_default_status'] ) );
			$out['order_default_status'] = in_array( $val, $valid, true ) ? $val : 'p4all_new';
		}

		if ( isset( $input['currency_position'] ) ) {
			$val = sanitize_key( wp_unslash( (string) $input['currency_position'] ) );
			$out['currency_position'] = in_array( $val, [ 'before', 'after' ], true ) ? $val : 'before';
		}

		if ( isset( $input['weight_unit'] ) ) {
			$val = sanitize_key( wp_unslash( (string) $input['weight_unit'] ) );
			$out['weight_unit'] = in_array( $val, [ 'kg', 'lb' ], true ) ? $val : 'kg';
		}

		if ( isset( $input['layout_default'] ) ) {
			$val = sanitize_key( wp_unslash( (string) $input['layout_default'] ) );
			$out['layout_default'] = in_array( $val, [ 'grid', 'list' ], true ) ? $val : 'grid';
		}

		// Delivery hours + locations (Réglages › Horaires et lieux de livraison).
		// Kicks in only when the form was actually submitted, so a partial POST
		// from another tab can't silently reset the schedule. Also flips the
		// matching Tableau de bord checklist item at the same time.
		if ( ! empty( $input['delivery_hours_submitted'] ) ) {
			\Pay4All\Form\Admin\Dashboard\TodoState::mark_done(
				\Pay4All\Form\Admin\Dashboard\TodoState::KEY_DELIVERY_HOURS_DONE
			);
			$days_in = isset( $input['delivery_days'] ) && is_array( $input['delivery_days'] )
				? $input['delivery_days'] : [];
			$clean_days = [];
			foreach ( array_keys( self::delivery_day_labels() ) as $code ) {
				$row    = isset( $days_in[ $code ] ) && is_array( $days_in[ $code ] ) ? $days_in[ $code ] : [];
				$closed = ! empty( $row['closed'] ) ? 1 : 0;
				$slots  = [];
				if ( ! $closed && isset( $row['slots'] ) && is_array( $row['slots'] ) ) {
					foreach ( $row['slots'] as $slot ) {
						if ( ! is_array( $slot ) ) { continue; }
						$start = self::sanitize_hhmm( (string) ( $slot['start'] ?? '' ) );
						$end   = self::sanitize_hhmm( (string) ( $slot['end']   ?? '' ) );
						// Drop half-filled or reversed slots so the DB only keeps
						// coherent ranges the front-end can act on.
						if ( $start === '' || $end === '' ) { continue; }
						if ( strcmp( $start, $end ) >= 0 )  { continue; }
						$slots[] = [ 'start' => $start, 'end' => $end ];
					}
				}
				$clean_days[ $code ] = [ 'closed' => $closed, 'slots' => $slots ];
			}
			$out['delivery_days'] = $clean_days;

			// Holidays : merchant-typed free text, one entry per line. We only
			// trim + drop blank lines here — the strict DD.MM.YYYY parsing
			// happens at read time so the merchant can still see what they
			// typed even when a line was mistyped.
			$holidays_raw = isset( $input['delivery_holidays'] ) ? (string) $input['delivery_holidays'] : '';
			$holidays_raw = sanitize_textarea_field( wp_unslash( $holidays_raw ) );
			$lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $holidays_raw ) ?: [] ) );
			// Hard cap to prevent DB bloat from a stuck paste.
			if ( count( $lines ) > 500 ) { $lines = array_slice( $lines, 0, 500 ); }
			$out['delivery_holidays'] = implode( "\n", $lines );

			// NPA allow-list is now per-delivery-mode (see DeliveryMethod::
			// META_ALLOWED_NPAS + the « Livraison à certains lieux » checkbox
			// on each delivery post) — no global setting to sanitize anymore.

			// Whitelist the client-picker interval — anything else falls back
			// to the sane 30 min default.
			$iv = isset( $input['delivery_slot_interval'] ) ? (int) $input['delivery_slot_interval'] : 30;
			$out['delivery_slot_interval'] = in_array( $iv, [ 15, 30, 60 ], true ) ? $iv : 30;

			// Clamp the notice period to a sane range (0..10080 minutes =
			// 1 week). Empty / negative / non-numeric input falls back to the
			// 60 min default ; an explicit 0 disables the notice period.
			$lm = isset( $input['delivery_lead_minutes'] ) ? (int) $input['delivery_lead_minutes'] : 60;
			if ( $lm < 0 )     { $lm = 0; }
			if ( $lm > 10080 ) { $lm = 10080; }
			$out['delivery_lead_minutes'] = $lm;
			// Drop the pre-minutes key so the two can never disagree once the
			// merchant has saved this tab.
			unset( $out['delivery_lead_hours'] );
		}

		// Invoicing tab. Guarded by the invoicing_submitted hidden flag so
		// admin paths that don't render this tab (Quick Edit / REST) can't
		// wipe the invoicing config by accident. Also gated on Pro : the
		// UI ships every input `disabled` on the free plugin, but a savvy
		// user lifting the disabled attribute in DevTools would otherwise
		// slip through — reject the write server-side too.
		if ( ! empty( $input['invoicing_submitted'] )
			&& class_exists( '\\Pay4All\\Form\\Integrations\\Pro' )
			&& \Pay4All\Form\Integrations\Pro::is_pay4all_pro_installed() ) {
			$out['invoice_enabled']       = ! empty( $input['invoice_enabled'] ) ? 1 : 0;
			$out['delivery_note_enabled'] = ! empty( $input['delivery_note_enabled'] ) ? 1 : 0;
			$out['invoice_logo_id']       = isset( $input['invoice_logo_id'] ) ? max( 0, (int) $input['invoice_logo_id'] ) : 0;
			$h = isset( $input['invoice_logo_height_cm'] ) ? (float) $input['invoice_logo_height_cm'] : 1.2;
			if ( $h < 1 ) { $h = 1.0; }
			if ( $h > 4 ) { $h = 4.0; }
			$out['invoice_logo_height_cm'] = round( $h, 2 );
			// Envelope window : clamp to [0, 210] mm (A4 width max) so a
			// merchant typo can't push the address off the page.
			foreach ( [ 'invoice_window_x_mm', 'invoice_window_y_mm', 'invoice_window_width_mm', 'invoice_window_height_mm' ] as $k ) {
				$v = isset( $input[ $k ] ) ? (int) $input[ $k ] : 0;
				if ( $v < 0 )   { $v = 0; }
				if ( $v > 297 ) { $v = 297; }
				$out[ $k ] = $v;
			}
			$side = isset( $input['invoice_window_side'] ) ? (string) $input['invoice_window_side'] : 'right';
			$out['invoice_window_side'] = in_array( $side, [ 'right', 'left' ], true ) ? $side : 'right';
		}

		// Abandon panier — délai whitelisté (0 = « Jamais »), contenu du mail
		// stocké sous forme [ $lang => [ subject, body, cta ] ] pour l'édition
		// par langue. Chaque champ est trim() — un champ vide fait tomber le
		// rendu sur le défaut par langue (voir Mailer::abandoned_cart_email_defaults()).
		if ( isset( $input['abandoned_cart_delay_days'] ) ) {
			$val = (int) $input['abandoned_cart_delay_days'];
			$out['abandoned_cart_delay_days'] = in_array( $val, [ 0, 1, 5, 10 ], true ) ? $val : 10;
		}
		// Newsletter throttling — clamp both to sane ranges so a merchant
		// typo can't blast the queue in one tick or stall it forever.
		if ( isset( $input['newsletter_batch_size'] ) ) {
			$bs = (int) $input['newsletter_batch_size'];
			if ( $bs < 1 )   { $bs = 1; }
			if ( $bs > 200 ) { $bs = 200; }
			$out['newsletter_batch_size'] = $bs;
		}
		if ( isset( $input['newsletter_batch_delay'] ) ) {
			$bd = (int) $input['newsletter_batch_delay'];
			if ( $bd < 1 )    { $bd = 1; }
			if ( $bd > 1440 ) { $bd = 1440; }
			$out['newsletter_batch_delay'] = $bd;
		}

		if ( isset( $input['abandoned_cart_email'] ) && is_array( $input['abandoned_cart_email'] ) ) {
			$clean = [];
			foreach ( $input['abandoned_cart_email'] as $lang_key => $fields ) {
				$lang = sanitize_key( (string) $lang_key );
				if ( ! in_array( $lang, self::SUPPORTED_LANGUAGES, true ) ) { continue; }
				if ( ! is_array( $fields ) ) { continue; }
				$row = [];
				foreach ( \Pay4All\Form\Services\Mailer::AC_EDITABLE_FIELDS as $f ) {
					if ( ! isset( $fields[ $f ] ) ) { continue; }
					$raw = wp_unslash( (string) $fields[ $f ] );
					$row[ $f ] = ( $f === 'body' )
						? sanitize_textarea_field( $raw )
						: sanitize_text_field( $raw );
				}
				if ( ! empty( $row ) ) { $clean[ $lang ] = $row; }
			}
			$out['abandoned_cart_email'] = $clean;
		}

		// Tableau de bord — flag the matching checklist items as done as soon
		// as the merchant saves the relevant tab. Idempotent: subsequent saves
		// of the same tab don't churn the option.
		if ( ! empty( $input['languages_submitted'] ) ) {
			\Pay4All\Form\Admin\Dashboard\TodoState::mark_done(
				\Pay4All\Form\Admin\Dashboard\TodoState::KEY_LANGUAGES_DONE
			);
		}
		// VAT toggle + default rate now live on their own dedicated tab
		// (Réglages › TVA). Guarded by vat_submitted so saving any other
		// tab leaves the merchant-configured rate untouched.
		if ( ! empty( $input['vat_submitted'] ) ) {
			\Pay4All\Form\Admin\Dashboard\TodoState::mark_done(
				\Pay4All\Form\Admin\Dashboard\TodoState::KEY_VAT_DONE
			);
			$out['vat_enabled'] = ! empty( $input['vat_enabled'] ) ? 1 : 0;
			$rate = isset( $input['vat_default_rate'] ) ? (float) $input['vat_default_rate'] : 8.1;
			if ( $rate < 0 )   { $rate = 0.0; }
			if ( $rate > 100 ) { $rate = 100.0; }
			$out['vat_default_rate'] = round( $rate, 2 );
		}

		if ( ! empty( $input['orders_submitted'] ) ) {
			\Pay4All\Form\Admin\Dashboard\TodoState::mark_done(
				\Pay4All\Form\Admin\Dashboard\TodoState::KEY_ORDERS_DONE
			);

			// Minimum order amount — float in the merchant's currency. Zero
			// disables the check. Stored as a float rounded to 2 decimals so
			// currency format edge cases don't leak into the DB.
			if ( isset( $input['min_order_amount'] ) ) {
				$raw = (string) $input['min_order_amount'];
				// Accept both "12.50" and "12,50" (French/CH keypad).
				$raw = str_replace( [ ' ', "'" ], '', $raw );
				$raw = str_replace( ',', '.', $raw );
				$val = (float) $raw;
				$out['min_order_amount'] = max( 0.0, round( $val, 2 ) );
			}

			// Per-language override message. Empty entries are dropped so the
			// fallback chain resolves to the auto-generated default.
			$raw_msgs = ( isset( $input['min_order_messages'] ) && is_array( $input['min_order_messages'] ) )
				? $input['min_order_messages']
				: [];
			$clean = [];
			foreach ( $raw_msgs as $lang => $msg ) {
				$lang = strtolower( sanitize_key( (string) $lang ) );
				if ( ! in_array( $lang, self::SUPPORTED_LANGUAGES, true ) ) { continue; }
				$msg = sanitize_text_field( (string) $msg );
				if ( $msg !== '' ) { $clean[ $lang ] = $msg; }
			}
			$out['min_order_messages'] = $clean;
		}

		// Languages — only touched when the dedicated tab was actually
		// submitted (hidden marker), so saving a different tab doesn't wipe
		// the language selection. Empty submission collapses to the default
		// (single WP-locale language) so the "at least one" rule is upheld.
		if ( ! empty( $input['languages_submitted'] ) ) {
			$raw   = isset( $input['languages'] ) && is_array( $input['languages'] ) ? $input['languages'] : [];
			$clean = array_values( array_intersect(
				array_map( static function ( $v ) { return strtolower( sanitize_key( (string) $v ) ); }, $raw ),
				self::SUPPORTED_LANGUAGES
			) );
			if ( empty( $clean ) ) { $clean = self::default_languages(); }
			// Free version: only one language allowed (the site's own). Enforced
			// server-side so a savvy user can't lift the client-side disable and
			// smuggle extra languages through the form. Multi-language selection
			// unlocks with Pay4All Shop Pro — use the strict check so a site
			// running pay4all-for-twint (which also defines P4ALL_PRO_VERSION)
			// but WITHOUT pay4all-pro stays on the single site language.
			if ( ! \Pay4All\Form\Integrations\Pro::is_pay4all_pro_installed() ) {
				$clean = [ self::free_language() ];
			}
			$out['languages'] = $clean;

			// Commerce countries — piggybacks on the same submitted marker
			// as the languages block since both share the tab. Whitelist
			// against Countries::is_valid() so a forged POST can't slip
			// invalid codes into the option. Empty = no restriction.
			$raw_countries = isset( $input['commerce_countries'] ) && is_array( $input['commerce_countries'] )
				? $input['commerce_countries']
				: [];
			$clean_countries = [];
			if ( class_exists( '\\Pay4All\\Form\\Domain\\Countries' ) ) {
				foreach ( $raw_countries as $c ) {
					$iso2 = strtoupper( sanitize_text_field( wp_unslash( (string) $c ) ) );
					if ( \Pay4All\Form\Domain\Countries::is_valid( $iso2 ) ) {
						$clean_countries[ $iso2 ] = true;
					}
				}
				$out['commerce_countries'] = array_keys( $clean_countries );
			}
		}

		// Payment descriptions (per method Ã— per language). Same submitted-marker
		// guard as the language list so saving a different tab doesn't wipe the
		// localised copy. Allowed methods are intentionally hard-coded — only
		// the keys present in PAYMENT_DESC_DEFAULTS are accepted.
		if ( ! empty( $input['payment_descriptions_submitted'] ) ) {
			$known_methods = array_keys( self::PAYMENT_DESC_DEFAULTS );
			$raw           = isset( $input['payment_descriptions'] ) && is_array( $input['payment_descriptions'] )
				? $input['payment_descriptions']
				: [];
			$clean = [];
			foreach ( $raw as $method => $by_lang ) {
				if ( ! in_array( $method, $known_methods, true ) || ! is_array( $by_lang ) ) { continue; }
				foreach ( $by_lang as $lang => $desc ) {
					$lang = strtolower( sanitize_key( (string) $lang ) );
					if ( ! in_array( $lang, self::SUPPORTED_LANGUAGES, true ) ) { continue; }
					// bank_transfer is a multi-line textarea (IBAN / BIC /
					// beneficiary on their own lines) — preserve newlines
					// with sanitize_textarea_field. Every other method is
					// single-line, keep the stricter sanitize_text_field.
					$desc = ( $method === 'bank_transfer' )
						? sanitize_textarea_field( (string) $desc )
						: sanitize_text_field( (string) $desc );
					if ( $desc !== '' ) { $clean[ $method ][ $lang ] = $desc; }
				}
			}
			$out['payment_descriptions'] = $clean;
		}

		// Confirmation messages (thank-you / cancelled) per language. Same
		// submitted-marker guard so saving a different tab doesn't wipe the
		// localised copy. Only the slugs / fields hard-coded in the constants
		// are accepted; anything else is dropped.
		if ( ! empty( $input['confirmation_messages_submitted'] ) ) {
			$known_slugs  = array_keys( self::CONFIRMATION_MESSAGES_DEFAULTS );
			$valid_fields = self::CONFIRMATION_FIELDS;
			$raw          = isset( $input['confirmation_messages'] ) && is_array( $input['confirmation_messages'] )
				? $input['confirmation_messages']
				: [];
			$clean = [];
			foreach ( $raw as $slug => $by_lang ) {
				if ( ! in_array( $slug, $known_slugs, true ) || ! is_array( $by_lang ) ) { continue; }
				foreach ( $by_lang as $lang => $fields ) {
					$lang = strtolower( sanitize_key( (string) $lang ) );
					if ( ! in_array( $lang, self::SUPPORTED_LANGUAGES, true ) || ! is_array( $fields ) ) { continue; }
					foreach ( $valid_fields as $f ) {
						$val = isset( $fields[ $f ] ) ? (string) $fields[ $f ] : '';
						// Heading = single line; body can contain line breaks.
						$val = $f === 'heading'
							? sanitize_text_field( $val )
							: sanitize_textarea_field( $val );
						if ( $val !== '' ) {
							$clean[ $slug ][ $lang ][ $f ] = $val;
						}
					}
				}
			}
			$out['confirmation_messages'] = $clean;
		}

		// Email per-template per-language overrides. Guarded by a hidden marker
		// so saving any other tab leaves the merchant-edited copy intact. We
		// validate the template slug + language code against the known sets so
		// the persisted shape stays predictable.
		if ( ! empty( $input['emails_submitted'] ) ) {
			$known_tpls   = array_keys( \Pay4All\Form\Services\Mailer::test_templates() );
			$valid_fields = \Pay4All\Form\Services\Mailer::EDITABLE_FIELDS;
			$raw          = isset( $input['emails'] ) && is_array( $input['emails'] ) ? $input['emails'] : [];
			$clean        = [];
			foreach ( $raw as $tpl => $by_lang ) {
				if ( ! in_array( $tpl, $known_tpls, true ) || ! is_array( $by_lang ) ) { continue; }
				foreach ( $by_lang as $lang => $fields ) {
					$lang = strtolower( sanitize_key( (string) $lang ) );
					if ( ! in_array( $lang, self::SUPPORTED_LANGUAGES, true ) || ! is_array( $fields ) ) { continue; }
					foreach ( $valid_fields as $f ) {
						$val = isset( $fields[ $f ] ) ? (string) $fields[ $f ] : '';
						// Subject = single line; heading/intro/outro can contain
						// line breaks â†’ use textarea sanitizer to preserve them.
						$val = $f === 'subject'
							? sanitize_text_field( $val )
							: sanitize_textarea_field( $val );
						if ( $val !== '' ) {
							$clean[ $tpl ][ $lang ][ $f ] = $val;
						}
					}
				}
			}
			$out['emails'] = $clean;
		}

		// Currency lock - TWINT settlement runs in CHF only. Whenever
		// pay4all-for-twint is active we force CHF here so a curious admin
		// can't submit another currency via devtools. Uses the strict
		// `is_twint_active()` check ; the older `is_active()` was too broad
		// and triggered the lock for pay4all-pro-only sites even when TWINT
		// charging wasn't available. When TWINT is inactive the merchant is
		// free to pick any Stripe-supported currency ; we validate against
		// `available_currencies()` and fall back to CHF for unknown codes.
		if ( class_exists( '\\Pay4All\\Form\\Integrations\\Pro' )
			 && \Pay4All\Form\Integrations\Pro::is_twint_active() ) {
			$out['currency_code']   = 'CHF';
			$out['currency_symbol'] = 'CHF';
		} else {
			$code = isset( $input['currency_code'] )
				? strtoupper( sanitize_text_field( wp_unslash( (string) $input['currency_code'] ) ) )
				: (string) ( $current['currency_code'] ?? 'CHF' );
			$allowed = array_keys( self::available_currencies() );
			if ( ! in_array( $code, $allowed, true ) ) {
				$code = 'CHF';
			}
			$out['currency_code'] = $code;

			$symbol_raw = isset( $input['currency_symbol'] )
				? sanitize_text_field( wp_unslash( (string) $input['currency_symbol'] ) )
				: '';
			$symbol_raw = self::fix_currency_symbol_mojibake( $symbol_raw );
			$out['currency_symbol'] = $symbol_raw !== ''
				? $symbol_raw
				: self::currency_symbol_default( $code );
		}

		// Color palette is a Pro-only feature — the free version keeps the
		// bundled default palette. Skip the whole block when Pro is missing so
		// a savvy user can't lift the client-side disable and post color values
		// through anyway. Also revert any previously-persisted overrides back
		// to schema defaults so a downgrade from Pro doesn't leave stale colors.
		// Strict check : colour theming ships only with pay4all-pro, not with
		// sibling PRO plugins that also set the shared P4ALL_PRO_VERSION flag.
		if ( ! \Pay4All\Form\Integrations\Pro::is_pay4all_pro_installed() ) {
			foreach ( self::color_field_keys() as $k ) {
				$out[ $k ] = $defaults[ $k ] ?? '';
			}
		} else {
			foreach ( self::color_field_keys() as $k ) {
				if ( isset( $input[ $k ] ) ) {
					$val = sanitize_hex_color( wp_unslash( (string) $input[ $k ] ) );
					if ( $val ) { $out[ $k ] = $val; }
				}
			}
		}

		return $out;
	}

	public static function get( string $key, $default = null ) {
		$settings = get_option( 'p4all_form_settings', [] );
		if ( ! is_array( $settings ) ) { $settings = []; }
		if ( array_key_exists( $key, $settings ) ) {
			$val = $settings[ $key ];
			// Auto-repair mojibaked currency symbols persisted by pre-fix
			// installs. Read-side only : the merchant sees the correct
			// glyph on the next page load without touching Settings.
			if ( $key === 'currency_symbol' && is_string( $val ) ) {
				$val = self::fix_currency_symbol_mojibake( $val );
			}
			return $val;
		}
		$defaults = self::defaults();
		return array_key_exists( $key, $defaults ) ? $defaults[ $key ] : $default;
	}

	/**
	 * Minimum notice period between an order and the picked delivery slot,
	 * in minutes. 0 means no notice period.
	 *
	 * Reads the raw option rather than going through get() so a stored
	 * value can be told apart from a default : installs that predate the
	 * move to minutes only hold `delivery_lead_hours` and are converted
	 * here (× 60), which keeps a merchant's « 3 hours » intact without an
	 * upgrade routine. Saving the Delivery hours tab drops the old key.
	 */
	public static function delivery_lead_minutes() : int {
		$settings = get_option( 'p4all_form_settings', [] );
		if ( ! is_array( $settings ) ) { $settings = []; }

		if ( array_key_exists( 'delivery_lead_minutes', $settings ) ) {
			$minutes = (int) $settings['delivery_lead_minutes'];
		} elseif ( array_key_exists( 'delivery_lead_hours', $settings ) ) {
			$minutes = (int) $settings['delivery_lead_hours'] * 60;
		} else {
			$minutes = 60;
		}

		if ( $minutes < 0 )     { $minutes = 0; }
		if ( $minutes > 10080 ) { $minutes = 10080; }
		return $minutes;
	}

	/**
	 * Normalises « HH:MM » input to a canonical zero-padded « HH:MM » string.
	 * Accepts « 7:5 », « 07:05 », « 24:00 » (interpreted as 00:00 next day —
	 * clamped to 23:59 here since we don't model a rollover). Returns empty
	 * string when the input isn't a valid time.
	 */
	public static function sanitize_hhmm( string $raw ) : string {
		$raw = trim( $raw );
		if ( $raw === '' ) { return ''; }
		if ( ! preg_match( '/^(\d{1,2}):(\d{1,2})$/', $raw, $m ) ) { return ''; }
		$h = (int) $m[1]; $mi = (int) $m[2];
		if ( $h < 0 || $h > 23 || $mi < 0 || $mi > 59 ) { return ''; }
		return sprintf( '%02d:%02d', $h, $mi );
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function all() : array {
		$settings = get_option( 'p4all_form_settings', [] );
		if ( ! is_array( $settings ) ) { $settings = []; }
		$merged = array_merge( self::defaults(), $settings );
		// Same auto-repair as Schema::get() : mojibaked currency symbols
		// persisted by pre-fix installs get patched on read so the
		// settings screen and every runtime consumer see the clean glyph.
		if ( isset( $merged['currency_symbol'] ) && is_string( $merged['currency_symbol'] ) ) {
			$merged['currency_symbol'] = self::fix_currency_symbol_mojibake( $merged['currency_symbol'] );
		}
		return $merged;
	}
}
