<?php
namespace Pay4All\Form\Services;

use Pay4All\Form\Admin\Settings\Schema;
use Pay4All\Form\Domain\Order;
use Pay4All\Form\Admin\Orders\Statuses;
use Pay4All\Form\Admin\Orders\ListTable;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Mailer {

	/** Editable parts of an email template that can be customised per language. */
	public const EDITABLE_FIELDS = [ 'subject', 'heading', 'intro', 'outro' ];

	/** Editable parts of the abandoned-cart recovery mail. */
	public const AC_EDITABLE_FIELDS = [ 'subject', 'body', 'cta' ];

	/**
	 * Per-language defaults for the abandoned-cart recovery e-mail. Exposed
	 * from the free plugin so :
	 *   1. Réglages › Abandon panier can pre-fill the accordion inputs even
	 *      when Pay4All Pro isn't installed (the merchant still sees what
	 *      would be sent once they upgrade),
	 *   2. Pay4All Pro's Services\Mailer uses the same table as its own
	 *      fallback — no risk of drift.
	 *
	 * Values kept literal (not wrapped in __()) so a stock install renders
	 * the expected text before the `pay4all-form-{locale}.mo` bundle is
	 * loaded — same pattern as email_defaults() above.
	 *
	 * @return array<string,array{subject:string,body:string,cta:string}>
	 */
	public static function abandoned_cart_email_defaults() : array {
		return [
			'en' => [
				'subject' => '[{site_name}] Did you forget something?',
				'body'    => "Hello {customer_firstname},\nYou started an order on {site_name} a few days ago but didn't complete it.\nYour cart is still here:",
				'cta'     => 'Recover my cart',
			],
		];
	}

	/**
	 * Returns the abandoned-cart placeholder defaults translated into $lang.
	 * Wraps abandoned_cart_email_defaults() so the settings UI can display a
	 * language-specific preview of the built-in copy without hardcoding per-
	 * locale strings. Falls back to the raw English source when no translation
	 * is available.
	 *
	 * Locale mapping mirrors Domain\Language::wp_locale() but is inlined here
	 * to avoid a circular dependency.
	 *
	 * @return array{subject:string,body:string,cta:string}
	 */
	public static function abandoned_cart_email_defaults_for( string $lang ) : array {
		$en = self::abandoned_cart_email_defaults()['en'];
		$map = [ 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US' ];
		$wp  = $map[ $lang ] ?? '';
		$switched = ( $wp !== '' && $wp !== 'en_US' && function_exists( 'switch_to_locale' ) )
			? switch_to_locale( $wp ) : false;
		$out = [
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- $en values are trusted internal English source strings.
			'subject' => \__( $en['subject'], 'pay4all-form' ),
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
			'body'    => \__( $en['body'],    'pay4all-form' ),
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
			'cta'     => \__( $en['cta'],     'pay4all-form' ),
		];
		if ( $switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		return $out;
	}

	/**
	 * Wire the auto-send-on-completion hook. Called once from Plugin::boot().
	 * Listens to WordPress core's `transition_post_status` action rather than
	 * our own `p4all_order_status_changed`, because admin edits go through
	 * wp_update_post()/wp_insert_post_data — which fire the core action but
	 * bypass Order::update_status().
	 */
	public static function register() : void {
		add_action( 'transition_post_status', [ self::class, 'on_order_transition' ], 20, 3 );
	}

	/**
	 * Fire the customer completion e-mail when a Pay4All Shop order transitions
	 * INTO the « completed » status. Guarded so re-saving an already-completed
	 * order (metabox re-submission) doesn't spam the customer, via a one-shot
	 * meta flag on the order post.
	 *
	 * @param string   $new_status
	 * @param string   $old_status
	 * @param \WP_Post $post
	 */
	public static function on_order_transition( $new_status, $old_status, $post ) : void {
		if ( ! $post instanceof \WP_Post ) { return; }
		if ( $post->post_type !== \Pay4All\Form\PostTypes::ORDER ) { return; }
		if ( $new_status !== \Pay4All\Form\Admin\Orders\Statuses::DONE ) { return; }
		if ( $new_status === $old_status ) { return; }
		$order_id = (int) $post->ID;
		$flag_key = '_p4all_completion_email_sent';
		if ( (int) get_post_meta( $order_id, $flag_key, true ) === 1 ) { return; }
		if ( self::send_customer_order_completed( $order_id ) ) {
			update_post_meta( $order_id, $flag_key, 1 );
		}
	}

	public static function send_customer_new_order( int $order_id ) : bool {
		$tpl = self::render_template( 'customer-new-order', $order_id );
		$attachments = self::invoice_attachments( $order_id );
		return self::send_to_customer( $order_id, $tpl['subject'], $tpl['html'], $tpl['text'], $attachments );
	}

	/**
	 * Customer notification sent as soon as the merchant marks the order as
	 * « Completed » from the back-office. Localised in the customer's own
	 * checkout language via language_for()/_p4all_lang.
	 */
	public static function send_customer_order_completed( int $order_id ) : bool {
		$tpl = self::render_template( 'customer-order-completed', $order_id );
		if ( $tpl['subject'] === '' && $tpl['html'] === '' ) { return false; }
		$attachments = self::invoice_attachments( $order_id );
		return self::send_to_customer( $order_id, $tpl['subject'], $tpl['html'], $tpl['text'], $attachments );
	}

	/**
	 * Absolute file paths of PDF documents to attach to a new-order
	 * confirmation e-mail. Only the invoice is attached when enabled ; the
	 * delivery note stays admin-only per merchant convention. Returns an
	 * empty array when the invoice toggle is off OR Dompdf isn't installed
	 * (soft-fail so the confirmation e-mail still goes out on time).
	 *
	 * @return string[] absolute file paths ready for wp_mail's $attachments arg
	 */
	private static function invoice_attachments( int $order_id ) : array {
		if ( empty( Schema::get( 'invoice_enabled', 0 ) ) ) { return []; }
		// PDF invoice is a Pro-tier feature. Silently skip on the free
		// version — no upsell nag in customer / admin e-mails per merchant
		// decision. Merchant sees the Pro requirement in the Facture
		// settings tab + the order detail metabox.
		if ( ! \Pay4All\Form\Services\PdfGenerator::is_pdf_available() ) { return []; }
		$bytes = \Pay4All\Form\Services\PdfGenerator::generate_invoice( $order_id );
		if ( ! is_string( $bytes ) || $bytes === '' ) { return []; }
		$number = Order::number( $order_id );
		$path   = \Pay4All\Form\Services\PdfGenerator::write_to_temp( $bytes, 'facture-' . $number . '.pdf' );
		return $path ? [ $path ] : [];
	}

	/**
	 * Primary color used by email header banners + totals + CTA button.
	 * Ignores the WordPress-blue Schema default so vanilla installs render
	 * the brand purple; a merchant-picked color always wins.
	 */
	private static function email_primary_color() : string {
		$saved = (string) Schema::get( 'primary_color', '' );
		$saved = strtolower( trim( $saved ) );
		if ( $saved === '' || $saved === '#2271b1' ) {
			return '#7F56D9';
		}
		return $saved;
	}

	public static function send_admin_new_order( int $order_id ) : bool {
		$tpl = self::render_template( 'admin-new-order', $order_id );
		$to  = (string) Schema::get( 'notify_email', get_option( 'admin_email' ) );
		$attachments = self::invoice_attachments( $order_id );
		// Reply-To = customer's e-mail so hitting « Reply » in the admin
		// inbox lands straight in the customer's mailbox instead of the
		// merchant's own notification address.
		$customer  = Order::customer( $order_id );
		$reply_to  = (string) ( $customer['email']     ?? '' );
		$reply_nm  = trim( ( (string) ( $customer['firstname'] ?? '' ) ) . ' ' . ( (string) ( $customer['lastname'] ?? '' ) ) );
		return self::send( $to, $tpl['subject'], $tpl['html'], $tpl['text'], $attachments, $reply_to, $reply_nm );
	}

	/**
	 * Notify the merchant that a customer just signed up via the standalone
	 * [pay4all_signup] shortcode (no order attached). Rendered in the
	 * VISITOR'S language (i.e. the language of the signup page) rather
	 * than the merchant's — the admin gets a mail that mirrors what the
	 * customer just experienced, which reads naturally and is easier to
	 * quote back to the customer if needed.
	 *
	 * @param array{email:string,firstname?:string,lastname?:string,phone?:string,opt_in?:bool,source?:string} $signup
	 * @param string $lang two-letter code of the signup page.
	 */
	public static function send_admin_customer_signup( array $signup, string $lang ) : bool {
		$to = (string) Schema::get( 'notify_email', get_option( 'admin_email' ) );
		if ( $to === '' || ! is_email( $to ) ) { return false; }

		$lang = strtolower( substr( trim( $lang ), 0, 2 ) );
		if ( ! in_array( $lang, Schema::SUPPORTED_LANGUAGES, true ) ) {
			$lang = self::primary_language();
		}

		// The email_text() lookup needs to run under the target locale so
		// gettext (fallback #3 in the resolution chain) resolves to the
		// same language as the merchant overrides / built-in defaults —
		// otherwise a German-speaking visitor triggers a mail whose
		// merchant-overridden intro is DE but whose gettext fallback
		// stays FR.
		$map = [ 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US' ];
		$wp  = $map[ $lang ] ?? '';
		$switched = ( $wp !== '' && $wp !== 'en_US' && function_exists( 'switch_to_locale' ) )
			? switch_to_locale( $wp ) : false;

		try {
			$expand_ctx = [
				'site_name'     => get_bloginfo( 'name' ),
				'merchant_name' => (string) Schema::get( 'merchant_name', get_bloginfo( 'name' ) ),
				'customer'      => [
					'firstname' => (string) ( $signup['firstname'] ?? '' ),
					'lastname'  => (string) ( $signup['lastname'] ?? '' ),
					'email'     => (string) ( $signup['email'] ?? '' ),
					'phone'     => (string) ( $signup['phone'] ?? '' ),
				],
			];
			$subject = self::expand( self::email_text( 'admin-customer-signup', $lang, 'subject' ), $expand_ctx );
			$heading = self::expand( self::email_text( 'admin-customer-signup', $lang, 'heading' ), $expand_ctx );
			$intro   = self::expand( self::email_text( 'admin-customer-signup', $lang, 'intro' ),   $expand_ctx );
			$outro   = self::expand( self::email_text( 'admin-customer-signup', $lang, 'outro' ),   $expand_ctx );

			$now_fmt = trim( (string) get_option( 'date_format', 'Y-m-d' ) . ' ' . (string) get_option( 'time_format', 'H:i' ) );
			$ctx = [
				'site_name'         => (string) $expand_ctx['site_name'],
				'merchant_name'     => (string) $expand_ctx['merchant_name'],
				'primary_color'     => self::email_primary_color(),
				'email_heading'     => $heading,
				'email_intro'       => $intro,
				'email_outro'       => $outro,
				'signup_email'      => (string) ( $signup['email'] ?? '' ),
				'signup_firstname'  => (string) ( $signup['firstname'] ?? '' ),
				'signup_lastname'   => (string) ( $signup['lastname'] ?? '' ),
				'signup_phone'      => (string) ( $signup['phone'] ?? '' ),
				'signup_lang'       => $lang,
				'signup_opt_in'     => ! empty( $signup['opt_in'] ),
				'signup_source'     => (string) ( $signup['source'] ?? '' ),
				'signup_date'       => (string) wp_date( $now_fmt ),
				'admin_customers_url' => admin_url( 'admin.php?page=pay4all-form-customers' ),
			];

			$file = P4ALL_FORM_PATH . 'templates/emails/admin-customer-signup.php';
			ob_start();
			if ( is_file( $file ) ) { include $file; }
			$html = (string) ob_get_clean();
			$text = trim( wp_strip_all_tags( $html ) );

			// Reply-To = the signed-up customer so the admin can answer
			// them directly (welcome message, upsell, etc.) from their
			// mail client without copy-pasting the address.
			$reply_to = (string) ( $signup['email'] ?? '' );
			$reply_nm = trim( ( (string) ( $signup['firstname'] ?? '' ) ) . ' ' . ( (string) ( $signup['lastname'] ?? '' ) ) );
			return self::send( $to, $subject, $html, $text, [], $reply_to, $reply_nm );
		} finally {
			if ( $switched && function_exists( 'restore_previous_locale' ) ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * Known templates exposed to the Réglages › E-mails test panel. Keeping the
	 * list here (rather than scattered in the UI) keeps the contract obvious
	 * and lets us add the upcoming status-change templates in one place.
	 *
	 * @return array<string,string>
	 */
	public static function test_templates() : array {
		return [
			'admin-new-order'          => __( 'Admin notification — new order', 'pay4all-form' ),
			'customer-new-order'       => __( 'Customer confirmation — new order', 'pay4all-form' ),
			// New in this release ; kept between customer-new-order and
			// admin-customer-signup so the merchant sees a natural order-
			// lifecycle progression on the Réglages › E-mails screen.
			// Hyphen (not em-dash) per project style rule.
			'customer-order-completed' => __( 'Customer notification - order completed', 'pay4all-form' ),
			'admin-customer-signup'    => __( 'Admin notification — new customer signup', 'pay4all-form' ),
		];
	}

	/**
	 * Sends a test email to $to using a synthetic order context. No actual
	 * order is touched. Returns true if wp_mail accepted the payload.
	 */
	public static function send_test( string $type, string $to ) : bool {
		if ( ! is_email( $to ) ) { return false; }
		$known = self::test_templates();
		if ( ! isset( $known[ $type ] ) ) { return false; }

		$tpl = self::render_template_with_context( $type, self::synthetic_context() );
		if ( $tpl['subject'] === '' && $tpl['html'] === '' ) { return false; }

		$subject = '[' . __( 'TEST', 'pay4all-form' ) . '] ' . $tpl['subject'];
		return self::send( $to, $subject, $tpl['html'], $tpl['text'] );
	}

	/**
	 * Built-in English source defaults for every editable field of every
	 * template. Translations for fr_FR / de_DE / it_IT live in
	 * /languages/*.po|mo and are resolved via translate() inside email_text().
	 *
	 * Placeholders supported: {site_name}, {order_number}, {customer_firstname},
	 * {customer_lastname}, {customer_email}, {customer_phone}, {total},
	 * {payment_label}, {delivery_label}, {merchant_name}, {admin_order_url}.
	 *
	 * @return array<string,array<string,array<string,string>>>
	 */
	public static function email_defaults() : array {
		return [
			'admin-new-order' => [
				'en' => [
					'subject' => "[{site_name}] New order {order_number}",
					'heading' => "New order {order_number}",
					'intro'   => "A new order has just been placed on your site.",
					'outro'   => "",
				],
			],
			'customer-new-order' => [
				'en' => [
					'subject' => "[{site_name}] Confirmation of your order {order_number}",
					'heading' => "Thank you for your order {order_number}",
					'intro'   => "Hello {customer_firstname},\nWe have received your order. Here is your summary:",
					'outro'   => "Thank you for your trust.",
				],
			],
			'customer-order-completed' => [
				'en' => [
					'subject' => "[{site_name}] Your order {order_number} is completed",
					'heading' => "Your order {order_number} is completed",
					'intro'   => "Hello {customer_firstname},\nGood news: your order has been completed. Here is a copy of your order for your records.",
					'outro'   => "Thank you for your trust, and see you soon.",
				],
			],
			'admin-customer-signup' => [
				'en' => [
					'subject' => "[{site_name}] New customer signup",
					'heading' => "New customer signup",
					'intro'   => "A new customer has just signed up on your site through the standalone signup form.",
					'outro'   => "",
				],
			],
		];
	}

	/**
	 * Returns the built-in email defaults ({ subject, heading, intro, outro })
	 * for ($template) translated into ($lang). Used by the settings UI to
	 * prefill the per-language accordions with the shipped defaults (value
	 * and HTML placeholder) so the merchant sees what will be sent if they
	 * leave the field empty.
	 *
	 * Uses switch_to_locale + restore_previous_locale so the calling admin
	 * screen keeps its own locale after the call.
	 *
	 * @return array<string,string>
	 */
	public static function email_defaults_for( string $template, string $lang ) : array {
		$en = self::email_defaults()[ $template ]['en'] ?? [];
		if ( empty( $en ) ) { return []; }
		$map = [ 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US' ];
		$wp  = $map[ $lang ] ?? '';
		$switched = ( $wp !== '' && $wp !== 'en_US' && function_exists( 'switch_to_locale' ) )
			? switch_to_locale( $wp ) : false;
		$out = [];
		foreach ( $en as $field => $source ) {
			$src = (string) $source;
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- $src is a trusted internal English string from email_defaults()['en'].
			$out[ $field ] = $src !== '' ? \__( $src, 'pay4all-form' ) : '';
		}
		if ( $switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		return $out;
	}

	/**
	 * Returns the text the merchant has saved for ($template, $lang, $field).
	 * Resolution order:
	 *   1. merchant override for $lang
	 *   2. merchant override for the primary activated language
	 *   3. gettext translation of the English built-in default for the current
	 *      locale (via the shipped .mo file)
	 *   4. raw English built-in default (final fallback)
	 *
	 * Always non-null so callers can use it directly.
	 */
	public static function email_text( string $template, string $lang, string $field ) : string {
		$settings = (array) Schema::get( 'emails', [] );
		$defaults = self::email_defaults();
		$primary  = self::primary_language();
		$source   = (string) ( $defaults[ $template ]['en'][ $field ] ?? '' );

		$chain = [
			(string) ( $settings[ $template ][ $lang ][ $field ]    ?? '' ),
			(string) ( $settings[ $template ][ $primary ][ $field ] ?? '' ),
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- $source is a trusted internal English string from email_defaults()['en']; the .pot is generated from that same array.
			$source !== '' ? \__( $source, 'pay4all-form' ) : '',
			$source,
		];
		foreach ( $chain as $v ) {
			if ( trim( (string) $v ) !== '' ) { return (string) $v; }
		}
		return '';
	}

	/**
	 * First activated language from the merchant's Réglages › Langue tab.
	 * Duplicated with Domain\Language::primary() to keep Mailer's dependency
	 * graph flat.
	 *
	 * When no language has been activated (typical on the free plugin, where
	 * the multilingual tab is Pro-only), fall back to the WordPress site
	 * locale so a German / Italian install sends admin e-mails in the site's
	 * own language instead of always French. Final fallback to « fr » covers
	 * exotic locales that aren't in our SUPPORTED_LANGUAGES whitelist.
	 */
	private static function primary_language() : string {
		$langs = (array) Schema::get( 'languages', [] );
		$langs = array_values( array_intersect( $langs, Schema::SUPPORTED_LANGUAGES ) );
		if ( ! empty( $langs ) ) { return $langs[0]; }
		$wp = strtolower( substr( (string) get_locale(), 0, 2 ) );
		return in_array( $wp, Schema::SUPPORTED_LANGUAGES, true ) ? $wp : 'fr';
	}

	/**
	 * Pick the language to render for a given audience.
	 *
	 *   - Admin emails: always the merchant's primary language.
	 *   - Customer emails: the language captured at order submission (stored on
	 *     the order itself) so the email matches the locale the visitor was
	 *     browsing when they checked out. This is robust against WPML/Polylang
	 *     AJAX corner cases AND against later status-change emails sent from
	 *     the back-office, where the staff WP might be in a different language.
	 *     Falls back to the current request locale, then primary language.
	 */
	private static function language_for( string $template, ?int $order_id = null ) : string {
		if ( $template === 'admin-new-order' ) {
			// Prefer the WordPress site locale over the merchant's saved
			// « primary language » : if the site was installed in French
			// but the merchant later switched WP to German, the admin
			// notification should follow the new site locale immediately
			// without requiring a re-save of Réglages › Langue.
			$wp = strtolower( substr( (string) get_locale(), 0, 2 ) );
			if ( in_array( $wp, Schema::SUPPORTED_LANGUAGES, true ) ) {
				return $wp;
			}
			return self::primary_language();
		}
		if ( $order_id !== null && $order_id > 0 ) {
			$saved = strtolower( (string) get_post_meta( $order_id, '_p4all_lang', true ) );
			if ( in_array( $saved, Schema::SUPPORTED_LANGUAGES, true ) ) {
				return $saved;
			}
		}
		return \Pay4All\Form\Domain\Language::current();
	}

	/**
	 * Builds the ordered [ label, value, key ] list of every form field
	 * the customer submitted, translated into the recipient's language.
	 * Skips empty answers so the email doesn't render half-blank rows.
	 * Selects / radios display the chosen option's label ; checkboxes
	 * render "Yes" / "No" ; multi-value fields join with ", ".
	 *
	 * @return array<int, array{key:string, label:string, value:string}>
	 */
	private static function customer_fields_for_email( int $order_id, string $lang ) : array {
		$form_id = \Pay4All\Form\Domain\Order::form_id( $order_id );
		if ( $form_id <= 0 ) { return []; }

		$fields   = \Pay4All\Form\Domain\Form::fields( $form_id );
		$customer = (array) \Pay4All\Form\Domain\Order::customer( $order_id );
		if ( empty( $fields ) ) { return []; }

		$yes_label = __( 'Yes', 'pay4all-form' );
		$no_label  = __( 'No',  'pay4all-form' );

		$out = [];
		foreach ( $fields as $f ) {
			$key = (string) ( $f['key'] ?? '' );
			if ( $key === '' )                       { continue; }
			if ( ! empty( $f['enabled'] ) && (int) $f['enabled'] === 0 ) { continue; }
			if ( ( $f['type'] ?? '' ) === 'html' )   { continue; }
			// Terms & conditions checkbox is a submit gate, not customer
			// data - showing a "Yes" line for it in the email is noise
			// (the fact that the order was placed already implies consent).
			if ( $key === 'terms' )                  { continue; }

			$raw = $customer[ $key ] ?? '';
			if ( is_array( $raw ) ) {
				$raw = array_map( 'strval', $raw );
				$raw = implode( ', ', array_filter( $raw, static function ( $v ) { return trim( $v ) !== ''; } ) );
			} else {
				$raw = trim( (string) $raw );
			}
			if ( $raw === '' ) { continue; }

			$type = (string) ( $f['type'] ?? 'text' );
			if ( $type === 'checkbox' ) {
				$raw = ( $raw === '1' || $raw === 'on' || $raw === 'true' ) ? $yes_label : $no_label;
			}

			$label = self::localized_field_label( $f, $lang );
			$out[] = [ 'key' => $key, 'label' => $label, 'value' => $raw ];
		}

		// URL-injected extras persisted by Validator (?casier=44...) live
		// in $customer under keys that are NOT part of the form definition.
		// Append them at the tail of the email recap so the merchant sees
		// their locker number / tracking id right below the standard bloc.
		$declared_keys = [];
		foreach ( $fields as $ff ) {
			$fk = (string) ( $ff['key'] ?? '' );
			if ( $fk !== '' ) { $declared_keys[ $fk ] = true; }
		}
		foreach ( $customer as $ck => $cv ) {
			$ck = (string) $ck;
			if ( $ck === '' || isset( $declared_keys[ $ck ] ) ) { continue; }
			// Same allow-list as the injection layer - defence in depth.
			if ( ! \Pay4All\Form\Frontend\Shortcode::is_injectable_key( $ck ) ) { continue; }
			$val = is_array( $cv ) ? implode( ', ', array_map( 'strval', $cv ) ) : (string) $cv;
			$val = trim( $val );
			if ( $val === '' ) { continue; }
			// « casier » -> « Casier », « lot_44 » -> « Lot 44 ».
			$label = ucfirst( str_replace( [ '_', '-' ], ' ', $ck ) );
			$out[] = [ 'key' => $ck, 'label' => $label, 'value' => $val ];
		}
		return $out;
	}

	/**
	 * Picks the label of a form field in $lang, falling back to the
	 * top-level `label` (primary lang) then to the raw key.
	 */
	private static function localized_field_label( array $field, string $lang ) : string {
		// Form::ensure_field_shape() casts an EMPTY i18n bag to (object) []
		// so wp_json_encode serialises it as `{}` (JS builder would lose
		// translations otherwise). PHP callers therefore see either an
		// array or a stdClass — normalise here.
		$i18n = $field['i18n'] ?? [];
		if ( is_object( $i18n ) ) { $i18n = (array) $i18n; }
		if ( is_array( $i18n ) && isset( $i18n[ $lang ]['label'] ) ) {
			$candidate = trim( (string) $i18n[ $lang ]['label'] );
			if ( $candidate !== '' ) { return $candidate; }
		}
		$primary = trim( (string) ( $field['label'] ?? '' ) );
		if ( $primary !== '' ) { return $primary; }
		return (string) ( $field['key'] ?? '' );
	}

	/**
	 * Reformats an ISO « YYYY-MM-DD » slot date as « DD.MM.YYYY » for
	 * display. Returns the input untouched when it doesn't match the
	 * pattern (already reformatted / empty / merchant-typed free text).
	 */
	private static function format_slot_date( string $iso ) : string {
		if ( $iso === '' ) { return ''; }
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m ) ) { return $iso; }
		return $m[3] . '.' . $m[2] . '.' . $m[1];
	}

	/** Expand the {placeholder} tokens inside a merchant-edited string. */
	private static function expand( string $text, array $ctx ) : string {
		$map = [
			'{site_name}'           => (string) ( $ctx['site_name']        ?? '' ),
			'{order_number}'        => (string) ( $ctx['order_number']     ?? '' ),
			'{customer_firstname}'  => (string) ( $ctx['customer']['firstname'] ?? '' ),
			'{customer_lastname}'   => (string) ( $ctx['customer']['lastname']  ?? '' ),
			'{customer_email}'      => (string) ( $ctx['customer']['email']     ?? '' ),
			'{customer_phone}'      => (string) ( $ctx['customer']['phone']     ?? '' ),
			'{total}'               => (string) ( $ctx['total']            ?? '' ),
			'{payment_label}'       => (string) ( $ctx['payment_label']    ?? '' ),
			'{delivery_label}'      => (string) ( $ctx['delivery_label']   ?? '' ),
			// Slot-booking pick (empty string when the delivery mode didn't
			// require it, so merchants can safely drop the tokens in every
			// template without cluttering non-slot orders).
			'{delivery_slot_date}'  => (string) ( $ctx['delivery_slot_date'] ?? '' ),
			'{delivery_slot_time}'  => (string) ( $ctx['delivery_slot_time'] ?? '' ),
			'{merchant_name}'       => (string) ( $ctx['merchant_name']    ?? '' ),
			'{admin_order_url}'     => (string) ( $ctx['admin_order_url']  ?? '' ),
		];
		return strtr( $text, $map );
	}

	/**
	 * Synthetic context that mirrors the shape `render_template()` produces
	 * for a real order — minus any DB / order ID lookup. Numbers and names
	 * are obvious placeholders so test mail is never mistaken for a real one.
	 *
	 * @return array<string,mixed>
	 */
	private static function synthetic_context() : array {
		$items = [
			[ 'title' => __( 'Demo product A', 'pay4all-form' ), 'qty' => 2, 'unit_price' => 12.50, 'line_total' => 25.00 ],
			[ 'title' => __( 'Demo product B', 'pay4all-form' ), 'qty' => 1, 'unit_price' => 8.00,  'line_total' => 8.00 ],
		];
		$lines_html = '';
		$lines_txt  = '';
		foreach ( $items as $it ) {
			$lines_html .= '<tr>'
				. '<td>' . esc_html( $it['title'] ) . '</td>'
				. '<td align="right">' . (int) $it['qty'] . '</td>'
				. '<td align="right">' . esc_html( Currency::format( (float) $it['unit_price'] ) ) . '</td>'
				. '<td align="right">' . esc_html( Currency::format( (float) $it['line_total'] ) ) . '</td>'
				. '</tr>';
			$lines_txt .= sprintf( "- %s x%d  %s  =  %s\n",
				$it['title'], (int) $it['qty'],
				Currency::format( (float) $it['unit_price'] ),
				Currency::format( (float) $it['line_total'] )
			);
		}

		return [
			'order_id'         => 0,
			'order_number'     => 'P4ALL-TEST-000123',
			'site_name'        => get_bloginfo( 'name' ),
			'admin_order_url'  => admin_url( 'edit.php?post_type=p4all_order' ),
			'customer'         => [
				'firstname' => __( 'First name', 'pay4all-form' ),
				'lastname'  => __( 'Last name', 'pay4all-form' ),
				'email'     => 'demo@example.com',
				'phone'     => '+41 21 000 00 00',
				'address'   => __( 'Example Street 1', 'pay4all-form' ),
				'zip'       => '1000',
				'city'      => __( 'City', 'pay4all-form' ),
				'country'   => __( 'Switzerland', 'pay4all-form' ),
				'comment'   => __( 'This is a test email sent from Settings › Emails.', 'pay4all-form' ),
			],
			'items_html'       => $lines_html,
			'items_text'       => $lines_txt,
			'subtotal'         => Currency::format( 33.00 ),
			'delivery_label'   => __( 'Pickup at shop', 'pay4all-form' ),
			'delivery_price'   => Currency::format( 0.00 ),
			'delivery_instr'   => __( 'Monday to Friday, 9 a.m.–6 p.m.', 'pay4all-form' ),
			'total'            => Currency::format( 33.00 ),
			'payment_label'    => __( 'Pay at pickup', 'pay4all-form' ),
			'payment_status'   => __( 'Pending', 'pay4all-form' ),
			'payment_instr'    => __( 'Pay at pickup.', 'pay4all-form' ),
			'merchant_name'    => Schema::get( 'merchant_name', get_bloginfo( 'name' ) ),
			'merchant_phone'   => Schema::get( 'merchant_phone', '' ),
			'merchant_address' => Schema::get( 'merchant_address', '' ),
			// Header banner / total accent / call-to-action button color.
			// Falls back to Pay4All's brand purple (#7F56D9) when the
			// merchant hasn't picked a custom primary color in Réglages ›
			// Couleur — we treat the WordPress-blue Schema default as
			// "unset" here so vanilla installs still ship with the brand.
			'primary_color'    => self::email_primary_color(),
			// Preview pairs shown by the "Customer information" section in
			// the templates - synthetic label/value mimicking the real
			// form data structure.
			'customer_fields'  => [
				[ 'key' => 'firstname', 'label' => __( 'First name', 'pay4all-form' ), 'value' => __( 'First name', 'pay4all-form' ) ],
				[ 'key' => 'lastname',  'label' => __( 'Last name',  'pay4all-form' ), 'value' => __( 'Last name',  'pay4all-form' ) ],
				[ 'key' => 'email',     'label' => __( 'Email',      'pay4all-form' ), 'value' => 'demo@example.com' ],
				[ 'key' => 'phone',     'label' => __( 'Phone',      'pay4all-form' ), 'value' => '+41 21 000 00 00' ],
				[ 'key' => 'address',   'label' => __( 'Address',    'pay4all-form' ), 'value' => __( 'Example Street 1', 'pay4all-form' ) ],
				[ 'key' => 'zip',       'label' => __( 'Postal code','pay4all-form' ), 'value' => '1000' ],
				[ 'key' => 'city',      'label' => __( 'City',       'pay4all-form' ), 'value' => __( 'City',       'pay4all-form' ) ],
			],
		];
	}

	/**
	 * @param array<string,mixed> $context
	 * @return array{subject:string,html:string,text:string}
	 */
	private static function render_template_with_context( string $tpl, array $context ) : array {
		// Inject the merchant-edited editable parts (heading / intro / outro),
		// already placeholder-expanded, into $ctx so the template files just
		// echo them as-is — no more hard-coded French strings inside the .php.
		$order_id = isset( $context['order_id'] ) ? (int) $context['order_id'] : null;
		$lang     = self::language_for( $tpl, $order_id );
		$context['email_heading'] = self::expand( self::email_text( $tpl, $lang, 'heading' ), $context );
		$context['email_intro']   = self::expand( self::email_text( $tpl, $lang, 'intro' ),   $context );
		$context['email_outro']   = self::expand( self::email_text( $tpl, $lang, 'outro' ),   $context );

		$file = P4ALL_FORM_PATH . 'templates/emails/' . $tpl . '.php';
		ob_start();
		$ctx = $context;
		if ( is_file( $file ) ) { include $file; }
		$html    = (string) ob_get_clean();
		$text    = trim( wp_strip_all_tags( $html ) );
		$subject = self::subject( $tpl, $context );
		return [ 'subject' => $subject, 'html' => $html, 'text' => $text ];
	}

	public static function send_to_customer( int $order_id, string $subject, string $html, string $text, array $attachments = [] ) : bool {
		$customer = Order::customer( $order_id );
		$to       = (string) ( $customer['email'] ?? '' );
		if ( $to === '' || ! is_email( $to ) ) { return false; }
		return self::send( $to, $subject, $html, $text, $attachments );
	}

	/**
	 * @param string   $reply_to Optional Reply-To address. When set (and
	 *                           valid), the admin can click « Reply » in
	 *                           their mail client and land on the customer
	 *                           directly rather than the merchant's own
	 *                           notification inbox. Ignored when empty.
	 * @param string   $reply_to_name Optional display name for Reply-To.
	 */
	private static function send( string $to, string $subject, string $html, string $text, array $attachments = [], string $reply_to = '', string $reply_to_name = '' ) : bool {
		$from_email = (string) Schema::get( 'notify_email', get_option( 'admin_email' ) );
		$from_name  = (string) Schema::get( 'merchant_name', get_bloginfo( 'name' ) );
		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . sprintf( '%s <%s>', $from_name, $from_email ),
		];
		$reply_to = trim( $reply_to );
		if ( $reply_to !== '' && is_email( $reply_to ) ) {
			$reply_to_name = trim( $reply_to_name );
			$headers[] = $reply_to_name !== ''
				? 'Reply-To: ' . sprintf( '%s <%s>', $reply_to_name, $reply_to )
				: 'Reply-To: ' . $reply_to;
		}
		// Multipart fallback via PHPMailer alt body
		add_action( 'phpmailer_init', static function ( $mailer ) use ( $text ) {
			$mailer->AltBody = $text;
		} );
		return (bool) wp_mail( $to, $subject, $html, $headers, $attachments );
	}

	/**
	 * @return array{subject:string,html:string,text:string}
	 */
	private static function render_template( string $tpl, int $order_id ) : array {
		$order = get_post( $order_id );
		if ( ! $order ) { return [ 'subject' => '', 'html' => '', 'text' => '' ]; }

		$customer = Order::customer( $order_id );
		$items    = Order::items( $order_id );
		$totals   = Order::totals( $order_id );
		$delivery = Order::delivery( $order_id );
		$payment  = Order::payment( $order_id );
		$number   = Order::number( $order_id );
		$cur_ctx  = Order::currency_context( $order_id );
		// Promo snapshot pre-loaded here so the gift-line badge below
		// can show the actual code the customer typed (« SUMMER26 »)
		// rather than a generic « (free - promo) » suffix.
		$order_promo_early = Order::promo( $order_id );
		$order_promo_code  = (string) ( $order_promo_early['code'] ?? '' );

		$lines_html = '';
		$lines_txt  = '';
		foreach ( $items as $it ) {
			$title = (string) ( $it['title'] ?? '' );
			// One line per picked group (variable products with grouped
			// variations). Falls back to the legacy single variation_label
			// field for orders placed before the groups feature landed.
			// Then one line per picked add-on option.
			$picked_groups = isset( $it['variations'] ) && is_array( $it['variations'] ) ? $it['variations'] : [];
			$picked_addons = isset( $it['addons'] )     && is_array( $it['addons'] )     ? $it['addons']     : [];
			// Free-product gift : prepend a Lucide « gift » icon + the
			// promo code the customer used (e.g. « SUMMER26 ») so both
			// customer and merchant instantly see which lines came from
			// a code rather than the cart, AND which specific code. The
			// plain-text version keeps « [GIFT: CODE] » so terminal /
			// accessibility readers still see the mark. Falls back to
			// « [GIFT] » / « (gift) » when the code snapshot is empty
			// (very old order predating META_PROMO).
			$is_gift  = ! empty( $it['is_gift'] );
			$gift_svg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;color:#0a7d3e;"><rect x="3" y="8" width="18" height="4" rx="1"></rect><path d="M12 8v13"></path><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"></path><path d="M7.5 8a2.5 2.5 0 0 1 0-5A4.8 8 0 0 1 12 8a4.8 8 0 0 1 4.5-5 2.5 2.5 0 0 1 0 5"></path></svg>';
			$gift_badge_html = '';
			$gift_badge_txt  = '';
			if ( $is_gift ) {
				$gift_badge_html = $order_promo_code !== ''
					? ' <small style="color:#0a7d3e;font-weight:600;">[' . esc_html( $order_promo_code ) . ']</small>'
					: '';
				$gift_badge_txt  = $order_promo_code !== ''
					? '[' . $order_promo_code . '] '
					: '[GIFT] ';
			}
			$html_title = ( $is_gift ? $gift_svg . ' ' : '' ) . esc_html( $title ) . $gift_badge_html;
			$txt_title  = $gift_badge_txt . $title;
			if ( ! empty( $picked_groups ) ) {
				foreach ( $picked_groups as $pv ) {
					// Prefer the merchant's internal label (visible in the order)
					// over the customer-facing title, with fallback for older
					// orders that only carry group_title.
					$g_title = (string) ( $pv['group_label'] ?? '' );
					if ( $g_title === '' ) { $g_title = (string) ( $pv['group_title'] ?? '' ); }
					$v_label = (string) ( $pv['variation_label'] ?? '' );
					if ( $v_label === '' ) { continue; }
					$prefix_html = $g_title !== '' ? '<strong>' . esc_html( $g_title ) . ':</strong>&nbsp;' : '';
					$html_title .= '<br><small>' . $prefix_html . esc_html( $v_label ) . '</small>';
					$prefix_txt  = $g_title !== '' ? $g_title . ': ' : '';
					$txt_title  .= "\n  " . $prefix_txt . $v_label;
				}
			} else {
				$legacy_label = (string) ( $it['variation_label'] ?? '' );
				if ( $legacy_label !== '' ) {
					$html_title .= '<br><small>' . esc_html( $legacy_label ) . '</small>';
					$txt_title  .= "\n  " . $legacy_label;
				}
			}
			foreach ( $picked_addons as $pa ) {
				$a_title = (string) ( $pa['title'] ?? '' );
				// Prefer the merchant's internal label (visible in the order)
				// over the customer-facing title, with fallback for older
				// orders that only carry group_title.
				$g_title = (string) ( $pa['group_label'] ?? '' );
				if ( $g_title === '' ) { $g_title = (string) ( $pa['group_title'] ?? '' ); }
				$a_price = (float) ( $pa['price'] ?? 0 );
				$a_msg   = (string) ( $pa['message'] ?? '' );
				if ( $a_title === '' ) { continue; }
				$suffix = $a_price > 0 ? ' (+' . Currency::format_amount( $a_price, $cur_ctx ) . ')' : '';
				$prefix_html = $g_title !== '' ? '<strong>' . esc_html( $g_title ) . ':</strong>&nbsp;' : '';
				$html_title .= '<br><small>' . $prefix_html . esc_html( $a_title ) . esc_html( $suffix ) . '</small>';
				if ( $a_msg !== '' ) {
					$html_title .= '<br><small>&nbsp;&nbsp;&nbsp;&nbsp;« ' . esc_html( $a_msg ) . ' »</small>';
				}
				$prefix_txt  = $g_title !== '' ? $g_title . ': ' : '';
				$txt_title  .= "\n  " . $prefix_txt . $a_title . $suffix;
				if ( $a_msg !== '' ) {
					$txt_title .= "\n    « " . $a_msg . ' »';
				}
			}
			// Training modules : one sub-line per module with its picked date,
			// so the customer confirmation + admin notification both list what
			// the training booking actually is. Labels resolved in the order's
			// language snapshot, dates formatted using the site's date format.
			$picked_training = isset( $it['training_picks'] ) && is_array( $it['training_picks'] ) ? $it['training_picks'] : [];
			if ( ! empty( $picked_training ) ) {
				$item_pid   = (int) ( $it['product_id'] ?? 0 );
				$order_lang = strtolower( (string) get_post_meta( $order_id, '_p4all_lang', true ) );
				if ( ! in_array( $order_lang, Schema::SUPPORTED_LANGUAGES, true ) ) { $order_lang = self::primary_language(); }
				$date_fmt = (string) get_option( 'date_format', 'Y-m-d' );
				$module_labels_by_id = [];
				if ( $item_pid > 0 ) {
					foreach ( \Pay4All\Form\Domain\Product::training_modules( $item_pid ) as $mod ) {
						$mid    = (string) $mod['id'];
						$label  = (string) ( $mod['labels'][ $order_lang ] ?? '' );
						if ( $label === '' ) {
							foreach ( $mod['labels'] as $l ) { if ( trim( (string) $l ) !== '' ) { $label = (string) $l; break; } }
						}
						$module_labels_by_id[ $mid ] = $label;
					}
				}
				$module_index = 0;
				foreach ( $picked_training as $pt ) {
					$mid   = (string) ( $pt['module_id']    ?? '' );
					$date  = (string) ( $pt['session_date'] ?? '' );
					if ( $mid === '' || $date === '' ) { continue; }
					$module_index++;
					$label = (string) ( $module_labels_by_id[ $mid ] ?? '' );
					if ( $label === '' ) {
						/* translators: %d = module ordinal */
						$label = sprintf( __( 'Module %d', 'pay4all-form' ), $module_index );
					}
					$ts    = strtotime( $date );
					$d_lbl = $ts ? (string) wp_date( $date_fmt, $ts ) : $date;
					$html_title .= '<br><small><strong>' . esc_html( $label ) . ':</strong>&nbsp;' . esc_html( $d_lbl ) . '</small>';
					$txt_title  .= "\n  " . $label . ': ' . $d_lbl;
				}
			}
			$lines_html .= '<tr>'
				. '<td>' . $html_title . '</td>'
				. '<td align="right">' . (int) ( $it['qty'] ?? 0 ) . '</td>'
				. '<td align="right">' . esc_html( Currency::format_amount( (float) ( $it['unit_price'] ?? 0 ), $cur_ctx ) ) . '</td>'
				. '<td align="right">' . esc_html( Currency::format_amount( (float) ( $it['line_total'] ?? 0 ), $cur_ctx ) ) . '</td>'
				. '</tr>';
			$lines_txt .= sprintf( "- %s x%d  %s  =  %s\n",
				$txt_title,
				(int) ( $it['qty'] ?? 0 ),
				Currency::format_amount( (float) ( $it['unit_price'] ?? 0 ), $cur_ctx ),
				Currency::format_amount( (float) ( $it['line_total'] ?? 0 ), $cur_ctx )
			);
		}

		// Virtual download links — customer-facing template renders them in a
		// dedicated section. Ticket QR-code collection moved to the Pro plugin
		// in 2.0.0. Don't use (array) cast here — get_post_meta returns '' when
		// the meta doesn't exist, and (array) '' yields [ 0 => '' ] (a one-
		// element array with an empty string), which would make the template
		// render an empty `?p4all_dl=` link.
		$downloads = get_post_meta( $order_id, '_p4all_virtual_downloads', true );
		$downloads = is_array( $downloads ) ? $downloads : [];

		$delivery_amount = (float) ( $totals['delivery'] ?? 0 );
		// Promo-code snapshot frozen on the order at creation time.
		// Rendered as an extra line in the totals table by templates
		// that opt in ({promo_row} / has_promo flag) - default templates
		// hide the block entirely when no code was applied.
		$order_promo     = Order::promo( $order_id );
		$discount_amount = isset( $totals['discount'] )
			? (float) $totals['discount']
			: (float) ( $order_promo['discount_amount'] ?? 0 );
		$context = [
			'order_id'         => $order_id,
			'order_number'     => $number,
			'site_name'        => get_bloginfo( 'name' ),
			// Built directly instead of get_edit_post_link() because the mail
			// is triggered from a front-end request where the current user is
			// anonymous — get_edit_post_link() would refuse to return a URL
			// (current_user_can( 'edit_post', … ) is false), leaving the
			// "Voir la commande" button empty in the admin notification.
			'admin_order_url'  => admin_url( 'post.php?post=' . $order_id . '&action=edit' ),
			'customer'         => $customer,
			'items_html'       => $lines_html,
			'items_text'       => $lines_txt,
			'subtotal'         => Currency::format_amount( (float) ( $totals['subtotal'] ?? 0 ), $cur_ctx ),
			'delivery_label'   => (string) ( $delivery['label'] ?? '—' ),
			'delivery_price'   => Currency::format_amount( $delivery_amount, $cur_ctx ),
			'delivery_amount'  => $delivery_amount,
			'has_delivery_fee' => $delivery_amount > 0,
			'delivery_instr'   => (string) ( $delivery['instructions'] ?? '' ),
			// Slot-booking pick — reformatted DD.MM.YYYY for display (kept
			// empty for legacy / pickup deliveries so the template can
			// conditionally hide the row).
			'delivery_slot_date' => self::format_slot_date( (string) ( $delivery['slot_date'] ?? '' ) ),
			'delivery_slot_time' => (string) ( $delivery['slot_time'] ?? '' ),
			'total'            => Currency::format_amount( (float) ( $totals['total'] ?? 0 ), $cur_ctx ),
			// Promo-code context. Consumers use `has_promo` to render
			// (or hide) the discount line ; `promo_code` is the
			// customer-facing uppercase code and `promo_amount` is
			// pre-formatted with the order's currency snapshot.
			// `promo_is_giftcard` = true when the snapshot's promo_id is 0
			// (virtual promo injected by Pro's GiftCardPromoBridge) so the
			// template can swap the « Promo code » label for « Gift card ».
			'has_promo'        => $discount_amount > 0 && ! empty( $order_promo['code'] ),
			'promo_code'       => (string) ( $order_promo['code'] ?? '' ),
			'promo_amount'     => Currency::format_amount( $discount_amount, $cur_ctx ),
			'promo_amount_num' => $discount_amount,
			'promo_is_giftcard' => empty( $order_promo['promo_id'] ) && ! empty( $order_promo['code'] ),
			'payment_label'    => ListTable::payment_method_label( (string) ( $payment['method'] ?? '' ) ),
			'payment_status'   => Statuses::payment_label( (string) ( $payment['status'] ?? 'unpaid' ) ),
			// The customer's own language (persisted on the order at checkout
			// time via _p4all_lang meta) drives the description language, so
			// a fr / de / it / en shopper receives the bank details in the
			// language they used to place the order. See language_for().
			'payment_instr'    => self::payment_instructions( (string) ( $payment['method'] ?? '' ), $number, self::language_for( $tpl, $order_id ) ),
			'merchant_name'    => Schema::get( 'merchant_name', get_bloginfo( 'name' ) ),
			'merchant_phone'   => Schema::get( 'merchant_phone', '' ),
			'merchant_address' => Schema::get( 'merchant_address', '' ),
			// Header banner / total accent / call-to-action button color.
			// Falls back to Pay4All's brand purple (#7F56D9) when the
			// merchant hasn't picked a custom primary color in Réglages ›
			// Couleur — we treat the WordPress-blue Schema default as
			// "unset" here so vanilla installs still ship with the brand.
			'primary_color'    => self::email_primary_color(),
			'downloads'        => $downloads,
			// All the fields the customer filled on the form, translated
			// into the recipient's language. Templates iterate on this to
			// render "label : value" pairs for every non-empty entry so
			// merchant-added custom fields (extra checkboxes, TVA number,
			// company, comment...) always land in the notification email.
			'customer_fields'  => self::customer_fields_for_email( $order_id, self::language_for( $tpl, $order_id ) ),
		];

		// Integration point : companion plugins enrich the email context
		// with feature-specific flags (pay4all-age adds `kyc_required` so
		// admin-new-order.php can render the amber warning banner).
		$context = (array) apply_filters( 'p4all_form_email_context', $context, $tpl, $order_id );

		return self::render_template_with_context( $tpl, $context );
	}

	private static function subject( string $tpl, array $ctx ) : string {
		$order_id = isset( $ctx['order_id'] ) ? (int) $ctx['order_id'] : null;
		$lang     = self::language_for( $tpl, $order_id );
		return self::expand( self::email_text( $tpl, $lang, 'subject' ), $ctx );
	}

	/**
	 * Customer-facing payment instructions for the confirmation email, resolved
	 * in the customer's own language. Reads the merchant-configured description
	 * from Schema (which handles the per-lang override → primary-lang override →
	 * localised default fallback chain), so bank-transfer merchants get their
	 * IBAN block shown correctly in fr / de / it / en.
	 *
	 * Companion plugins can still override via the `p4all_payment_instructions`
	 * filter (typed to receive $method + $order_number + $lang so a Pro plugin
	 * can build language-aware TWINT / Stripe blurbs).
	 */
	private static function payment_instructions( string $method, string $order_number, string $lang = '' ) : string {
		if ( $lang === '' ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}
		$description = Schema::payment_description( $method, $lang );
		return (string) apply_filters( 'p4all_payment_instructions', $description, $method, $order_number, $lang );
	}
}
