<?php
namespace Pay4All\Form\Domain;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class DeliveryMethod {

	public const META_TYPE              = '_p4all_delivery_type';
	public const META_PRICE             = '_p4all_delivery_price';
	public const META_FREE_FROM         = '_p4all_delivery_free_from';
	public const META_ADDRESS           = '_p4all_delivery_address';
	public const META_INSTRUCT          = '_p4all_delivery_instructions';
	public const META_DESCRIPTION       = '_p4all_delivery_description';
	public const META_SORT_ORDER        = '_p4all_delivery_sort';
	// Per-delivery whitelist of payment methods enabled for the customer
	// when this delivery is selected. Empty / unset means "all activated
	// methods" (the all-checked-by-default state expected by merchants
	// who don't touch this setting on a brand-new delivery).
	public const META_PAYMENT_METHODS   = '_p4all_delivery_payment_methods';
	// Multi-language storage. Shape: [ lang => string ].
	public const META_DISPLAY_TITLE_I18N = '_p4all_delivery_display_title_i18n';
	public const META_DESCRIPTION_I18N   = '_p4all_delivery_description_i18n';
	// Since 2.7.3 : pickup address + post-order instructions are also stored
	// per-language, with the same fallback chain as display_title /
	// description. The legacy single-string META_ADDRESS / META_INSTRUCT
	// meta stay as the ultimate fallback so old orders remain readable.
	public const META_ADDRESS_I18N       = '_p4all_delivery_address_i18n';
	public const META_INSTRUCT_I18N      = '_p4all_delivery_instructions_i18n';
	// Slot-booking opt-in : when true, the customer must pick a date + time
	// inside the merchant's global schedule (Réglages › Horaires de livraison).
	// Since 2.7 : NPA restriction moved to its own META_HAS_LOCATION_FILTER
	// meta so a merchant can pick « certain hours only », « certain places
	// only », both, or neither, independently.
	public const META_HAS_SLOT_BOOKING  = '_p4all_delivery_has_slot_booking';
	// Location filter opt-in : when true, the mode is only visible on the
	// order form to customers whose NPA is in META_ALLOWED_NPAS (or to
	// every customer when the list is empty — merchant convention).
	public const META_HAS_LOCATION_FILTER = '_p4all_delivery_has_location_filter';
	// Per-mode NPA allow-list, stored as a raw comma / whitespace separated
	// string identical in shape to what the old global `delivery_npas`
	// setting stored. Parsed on read via allowed_npas($id).
	public const META_ALLOWED_NPAS      = '_p4all_delivery_allowed_npas';
	// Country filter opt-in : when true, the mode is only visible to
	// customers whose selected country is in META_ALLOWED_COUNTRIES (or
	// to everyone when the list is empty - merchant convention "no
	// restriction"). Independent from the NPA / slot filters : any
	// combination is allowed.
	public const META_HAS_COUNTRY_FILTER = '_p4all_delivery_has_country_filter';
	// Per-mode country allow-list, stored as an array of ISO-3166-1
	// alpha-2 codes. Read via allowed_countries($id).
	public const META_ALLOWED_COUNTRIES  = '_p4all_delivery_allowed_countries';
	// VAT opt-in on delivery : when true, the delivery price is treated as
	// TTC and the mode contributes a « dont TVA X% » line to the summary
	// + invoice. Rate override lives alongside — empty = global default.
	public const META_HAS_TAX           = '_p4all_delivery_has_tax';
	public const META_TAX_RATE          = '_p4all_delivery_tax_rate';
	// Rate table (type = 'rate_table'). Basis is one of 'weight' / 'amount' /
	// 'quantity' ; tiers is an ordered array of tier rows, each
	// [ 'from' => float, 'to' => float, 'price' => float ]. The tier that
	// applies to a cart value V is the one with the highest `from` such that
	// `from <= V` (equivalently: at a boundary the priciest tier wins,
	// beyond the last tier the last price applies).
	public const META_RATE_BASIS        = '_p4all_delivery_rate_basis';
	public const META_RATE_TIERS        = '_p4all_delivery_rate_tiers';

	public const TYPES = [ 'pickup', 'free', 'free_from_amount', 'flat_rate', 'no_delivery', 'rate_table' ];
	public const RATE_BASES = [ 'weight', 'amount', 'quantity' ];

	/**
	 * Returns the payment method keys allowed for this delivery. Falls
	 * back to ALL globally-activated methods when nothing has been saved
	 * yet, matching the "tous cochés par défaut" UX agreed with the
	 * merchant. Pass an explicit empty array to disable every method.
	 *
	 * The merchant flag {@see has_payment_methods_set()} distinguishes
	 * "no save yet" from "explicitly cleared".
	 *
	 * @return string[]
	 */
	public static function payment_methods( int $id ) : array {
		$saved = get_post_meta( $id, self::META_PAYMENT_METHODS, true );
		if ( ! is_array( $saved ) ) { return self::all_payment_method_keys(); }
		return array_values( array_map( 'strval', $saved ) );
	}

	public static function has_payment_methods_set( int $id ) : bool {
		return is_array( get_post_meta( $id, self::META_PAYMENT_METHODS, true ) );
	}

	/**
	 * Discovers the payment methods available on this site at runtime by
	 * running the `p4all_available_payment_methods` filter (same chain
	 * used by the checkout to decide what to render). The keys depend on
	 * the install: manual methods always present, plus `twint_auto` when
	 * Pay4All Pro is active.
	 *
	 * @param int $form_id Optional form id passed to the filter.
	 * @return string[] Method keys.
	 */
	public static function all_payment_method_keys( int $form_id = 0 ) : array {
		$methods = apply_filters( 'p4all_available_payment_methods', [], $form_id );
		return array_keys( is_array( $methods ) ? $methods : [] );
	}

	public static function type( int $id ) : string {
		$v = (string) get_post_meta( $id, self::META_TYPE, true );
		return in_array( $v, self::TYPES, true ) ? $v : 'pickup';
	}

	/**
	 * True when this delivery mode requires the customer to pick a date +
	 * time inside the merchant's global delivery schedule. Since 2.7 the
	 * NPA restriction is a separate opt-in — see {@see has_location_filter()}.
	 */
	public static function has_slot_booking( int $id ) : bool {
		return (int) get_post_meta( $id, self::META_HAS_SLOT_BOOKING, true ) === 1;
	}

	/**
	 * True when this delivery mode restricts itself to the postal codes in
	 * {@see allowed_npas_for()}. Independent from {@see has_slot_booking()} :
	 * a mode can be « hours only », « places only », both, or neither.
	 * Empty NPA list under this flag = merchant convention « no restriction »
	 * (mode visible to every customer).
	 */
	public static function has_location_filter( int $id ) : bool {
		return (int) get_post_meta( $id, self::META_HAS_LOCATION_FILTER, true ) === 1;
	}

	/**
	 * True when this delivery mode restricts itself to a country whitelist.
	 * Independent from the NPA filter. Empty allow-list under this flag =
	 * merchant convention "no restriction" (mode visible in every country).
	 */
	public static function has_country_filter( int $id ) : bool {
		return (int) get_post_meta( $id, self::META_HAS_COUNTRY_FILTER, true ) === 1;
	}

	/**
	 * Returns the ISO-3166-1 alpha-2 codes this delivery mode ships to.
	 * Only meaningful when has_country_filter() is true. Empty array =
	 * "no restriction" (merchant convention, same as the NPA path).
	 *
	 * @return string[]
	 */
	public static function allowed_countries( int $id ) : array {
		$raw = get_post_meta( $id, self::META_ALLOWED_COUNTRIES, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $c ) {
			$iso2 = strtoupper( (string) $c );
			if ( $iso2 !== '' ) { $out[ $iso2 ] = true; }
		}
		return array_keys( $out );
	}

	/**
	 * True when this delivery mode contributes to the VAT breakdown of the
	 * order. When false, the delivery price is treated as VAT-free (no line
	 * in the « dont TVA X% » recap). Independent from the global VAT toggle :
	 * a merchant can enable global VAT on products but leave delivery
	 * untaxed by keeping this flag off.
	 */
	public static function has_tax( int $id ) : bool {
		return (int) get_post_meta( $id, self::META_HAS_TAX, true ) === 1;
	}

	/**
	 * Effective VAT rate for this delivery mode (% as float). Falls back
	 * to the global default when no override exists. Only meaningful when
	 * has_tax() is true.
	 */
	public static function tax_rate( int $id ) : float {
		if ( self::has_tax_rate_override( $id ) ) {
			return (float) get_post_meta( $id, self::META_TAX_RATE, true );
		}
		return (float) \Pay4All\Form\Admin\Settings\Schema::get( 'vat_default_rate', 8.1 );
	}

	public static function has_tax_rate_override( int $id ) : bool {
		$raw = get_post_meta( $id, self::META_TAX_RATE, true );
		return $raw !== '' && $raw !== null && $raw !== false;
	}

	/**
	 * Parse the free-text « delivery_holidays » textarea (one entry per line,
	 * either « DD.MM.YYYY » or « DD.MM.YYYY - DD.MM.YYYY ») into a flat set
	 * of ISO dates the JS date-picker can grey out.
	 *
	 * Silently drops malformed lines so a typo doesn't block the whole list.
	 *
	 * @return string[] ordered list of « YYYY-MM-DD » strings
	 */
	public static function holiday_iso_dates() : array {
		$raw = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'delivery_holidays', '' );
		if ( $raw === '' ) { return []; }
		$out = [];
		foreach ( preg_split( '/\r?\n/', $raw ) ?: [] as $line ) {
			$line = trim( $line );
			if ( $line === '' ) { continue; }
			// Range « DD.MM.YYYY - DD.MM.YYYY ».
			if ( preg_match( '/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{2,4})\s*-\s*(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{2,4})$/', $line, $m ) ) {
				$s = self::iso_from_parts( $m[1], $m[2], $m[3] );
				$e = self::iso_from_parts( $m[4], $m[5], $m[6] );
				if ( $s === '' || $e === '' ) { continue; }
				$start = strtotime( $s );
				$end   = strtotime( $e );
				if ( $start === false || $end === false || $end < $start ) { continue; }
				for ( $t = $start; $t <= $end; $t += 86400 ) {
					$out[ gmdate( 'Y-m-d', $t ) ] = true;
				}
				continue;
			}
			// Single date « DD.MM.YYYY ».
			if ( preg_match( '/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{2,4})$/', $line, $m ) ) {
				$iso = self::iso_from_parts( $m[1], $m[2], $m[3] );
				if ( $iso !== '' ) { $out[ $iso ] = true; }
			}
		}
		ksort( $out );
		return array_keys( $out );
	}

	private static function iso_from_parts( string $d, string $m, string $y ) : string {
		$d = (int) $d; $m = (int) $m; $y = (int) $y;
		if ( $y < 100 ) { $y += 2000; }
		if ( ! checkdate( $m, $d, $y ) ) { return ''; }
		return sprintf( '%04d-%02d-%02d', $y, $m, $d );
	}

	/**
	 * Per-mode NPA allow-list, stored on each delivery post as a raw
	 * comma / whitespace / semicolon separated string. Returns a flat
	 * uppercase string[] (empty = merchant chose « no NPA restriction »,
	 * mode visible everywhere).
	 *
	 * PHP auto-casts numeric-string array keys to int, so we deduplicate
	 * via a separate lookup rather than using $out[ $p ] = true — that
	 * keeps « 2000 » a string in the returned array, which is required
	 * for the strict-equality NPA gate on both the JS side (Array.indexOf)
	 * and the PHP side (in_array with $strict = true).
	 *
	 * @return string[]
	 */
	public static function allowed_npas( int $id ) : array {
		$raw = (string) get_post_meta( $id, self::META_ALLOWED_NPAS, true );
		if ( $raw === '' ) { return []; }
		$parts = preg_split( '/[,;\s]+/', $raw ) ?: [];
		$out   = [];
		$seen  = [];
		foreach ( $parts as $p ) {
			$p = trim( strtoupper( $p ) );
			if ( $p !== '' && ! isset( $seen[ '_' . $p ] ) ) {
				$seen[ '_' . $p ] = true;
				$out[]            = $p;
			}
		}
		return $out;
	}

	/**
	 * Raw, unparsed NPA textarea value for a given mode. Used by the
	 * admin metabox to round-trip the merchant's own formatting (line
	 * breaks, spacing) instead of showing the normalised array.
	 */
	public static function allowed_npas_raw( int $id ) : string {
		return (string) get_post_meta( $id, self::META_ALLOWED_NPAS, true );
	}

	/**
	 * Test whether a customer's postal code matches any of the merchant's
	 * allowed NPA patterns for a given delivery mode. Patterns may contain
	 * `*` as a wildcard for a single character — « 20** » matches every 4-
	 * digit code starting with « 20 » (i.e. 2000 through 2099), « 1*00 »
	 * matches 1000, 1100, 1200, … Comparison is case-insensitive because
	 * both sides are already uppercased at parse time.
	 *
	 * @param string   $zip      Customer's postcode (uppercased upstream).
	 * @param string[] $patterns Merchant allow-list from allowed_npas().
	 */
	public static function zip_matches_any( string $zip, array $patterns ) : bool {
		$zip = trim( strtoupper( $zip ) );
		if ( $zip === '' ) { return false; }
		foreach ( $patterns as $p ) {
			$p = (string) $p;
			if ( strpos( $p, '*' ) === false ) {
				if ( $zip === $p ) { return true; }
				continue;
			}
			// Wildcard : escape everything else, then swap the literal
			// « \* » sequences the escape produced back to a « . » single-
			// character regex. Anchored so partial matches don't sneak in.
			$regex = '/^' . str_replace( '\\*', '.', preg_quote( $p, '/' ) ) . '$/i';
			if ( preg_match( $regex, $zip ) === 1 ) { return true; }
		}
		return false;
	}

	/**
	 * Slot picker configuration exposed to the frontend JS : per-day slot
	 * bounds (in HH:MM) + the granularity in minutes + holidays. Since
	 * 2.7 the NPA allow-list is per-delivery (see {@see allowed_npas()})
	 * so it's no longer part of this global bundle. Shape :
	 *   [
	 *     'interval'     => 30,
	 *     'lead_minutes' => 1440,
	 *     'days'         => [ 'mon' => [ 'closed'=>false, 'slots'=>[...] ], ... ],
	 *     'holidays'     => [ 'YYYY-MM-DD', ... ],
	 *   ]
	 *
	 * @return array<string,mixed>
	 */
	public static function slot_booking_config() : array {
		$days_raw = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'delivery_days', [] );
		$days     = [];
		foreach ( \Pay4All\Form\Admin\Settings\Schema::delivery_day_labels() as $code => $_lbl ) {
			$row    = isset( $days_raw[ $code ] ) && is_array( $days_raw[ $code ] ) ? $days_raw[ $code ] : [];
			$closed = ! empty( $row['closed'] );
			$slots  = [];
			if ( ! $closed && isset( $row['slots'] ) && is_array( $row['slots'] ) ) {
				foreach ( $row['slots'] as $slot ) {
					if ( ! is_array( $slot ) ) { continue; }
					$s = isset( $slot['start'] ) ? (string) $slot['start'] : '';
					$e = isset( $slot['end'] )   ? (string) $slot['end']   : '';
					if ( $s === '' || $e === '' ) { continue; }
					$slots[] = [ 'start' => $s, 'end' => $e ];
				}
			}
			$days[ $code ] = [ 'closed' => $closed, 'slots' => $slots ];
		}
		$iv = (int) \Pay4All\Form\Admin\Settings\Schema::get( 'delivery_slot_interval', 30 );
		if ( ! in_array( $iv, [ 15, 30, 60 ], true ) ) { $iv = 30; }
		$lm = \Pay4All\Form\Admin\Settings\Schema::delivery_lead_minutes();
		return [
			'interval'     => $iv,
			// Minimum notice period in MINUTES. Consumed by form.js to grey
			// out too-early slots + by Validator.php to reject tampered
			// payloads.
			'lead_minutes' => $lm,
			'days'         => $days,
			'holidays'     => self::holiday_iso_dates(),
		];
	}

	public static function price( int $id ) : float {
		return (float) get_post_meta( $id, self::META_PRICE, true );
	}

	public static function free_from( int $id ) : float {
		return (float) get_post_meta( $id, self::META_FREE_FROM, true );
	}

	/**
	 * Legacy single-string description accessor — kept for back-compat with
	 * code paths that haven't moved to {@see description_l10n()} yet.
	 */
	public static function description( int $id ) : string {
		return (string) get_post_meta( $id, self::META_DESCRIPTION, true );
	}

	/**
	 * Multi-language description with fallback chain:
	 *   META_DESCRIPTION_I18N[$lang] â†’ META_DESCRIPTION_I18N[$primary]
	 *   â†’ legacy META_DESCRIPTION (single-string).
	 */
	public static function description_l10n( int $id, ?string $lang = null ) : string {
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}
		$primary = self::primary_language();

		$bag = get_post_meta( $id, self::META_DESCRIPTION_I18N, true );
		if ( is_array( $bag ) ) {
			if ( isset( $bag[ $lang ] )    && trim( (string) $bag[ $lang ] )    !== '' ) { return (string) $bag[ $lang ]; }
			if ( isset( $bag[ $primary ] ) && trim( (string) $bag[ $primary ] ) !== '' ) { return (string) $bag[ $primary ]; }
		}
		return (string) get_post_meta( $id, self::META_DESCRIPTION, true );
	}

	/**
	 * @return array<string,string>
	 */
	public static function descriptions( int $id ) : array {
		$bag = get_post_meta( $id, self::META_DESCRIPTION_I18N, true );
		if ( ! is_array( $bag ) ) { $bag = []; }
		$out = [];
		foreach ( $bag as $lang => $val ) {
			$lang = strtolower( (string) $lang );
			if ( in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) {
				$out[ $lang ] = (string) $val;
			}
		}
		return $out;
	}

	/**
	 * Customer-facing display title. Falls back through:
	 *   META_DISPLAY_TITLE_I18N[$lang] â†’ META_DISPLAY_TITLE_I18N[$primary]
	 *   â†’ post_title.
	 */
	public static function display_title( int $id, ?string $lang = null ) : string {
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}
		$primary = self::primary_language();

		$bag = get_post_meta( $id, self::META_DISPLAY_TITLE_I18N, true );
		if ( is_array( $bag ) ) {
			if ( isset( $bag[ $lang ] )    && trim( (string) $bag[ $lang ] )    !== '' ) { return (string) $bag[ $lang ]; }
			if ( isset( $bag[ $primary ] ) && trim( (string) $bag[ $primary ] ) !== '' ) { return (string) $bag[ $primary ]; }
		}
		return (string) get_the_title( $id );
	}

	/**
	 * @return array<string,string>
	 */
	public static function display_titles( int $id ) : array {
		$bag = get_post_meta( $id, self::META_DISPLAY_TITLE_I18N, true );
		if ( ! is_array( $bag ) ) { $bag = []; }
		$out = [];
		foreach ( $bag as $lang => $val ) {
			$lang = strtolower( (string) $lang );
			if ( in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) {
				$out[ $lang ] = (string) $val;
			}
		}
		return $out;
	}

	private static function primary_language() : string {
		$langs = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
		$langs = array_values( array_intersect( $langs, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES ) );
		return $langs[0] ?? 'fr';
	}

	public static function address( int $id ) : string {
		return (string) get_post_meta( $id, self::META_ADDRESS, true );
	}

	/**
	 * Multi-language pickup address with fallback chain:
	 *   META_ADDRESS_I18N[$lang] → META_ADDRESS_I18N[$primary]
	 *   → legacy META_ADDRESS (single-string).
	 */
	public static function address_l10n( int $id, ?string $lang = null ) : string {
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}
		$primary = self::primary_language();
		$bag = get_post_meta( $id, self::META_ADDRESS_I18N, true );
		if ( is_array( $bag ) ) {
			if ( isset( $bag[ $lang ] )    && trim( (string) $bag[ $lang ] )    !== '' ) { return (string) $bag[ $lang ]; }
			if ( isset( $bag[ $primary ] ) && trim( (string) $bag[ $primary ] ) !== '' ) { return (string) $bag[ $primary ]; }
		}
		return (string) get_post_meta( $id, self::META_ADDRESS, true );
	}

	/**
	 * @return array<string,string>
	 */
	public static function addresses( int $id ) : array {
		$bag = get_post_meta( $id, self::META_ADDRESS_I18N, true );
		if ( ! is_array( $bag ) ) { $bag = []; }
		$out = [];
		foreach ( $bag as $lang => $val ) {
			$lang = strtolower( (string) $lang );
			if ( in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) {
				$out[ $lang ] = (string) $val;
			}
		}
		return $out;
	}

	public static function instructions( int $id ) : string {
		return (string) get_post_meta( $id, self::META_INSTRUCT, true );
	}

	/**
	 * Multi-language post-order instructions with fallback chain:
	 *   META_INSTRUCT_I18N[$lang] → META_INSTRUCT_I18N[$primary]
	 *   → legacy META_INSTRUCT (single-string).
	 */
	public static function instructions_l10n( int $id, ?string $lang = null ) : string {
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}
		$primary = self::primary_language();
		$bag = get_post_meta( $id, self::META_INSTRUCT_I18N, true );
		if ( is_array( $bag ) ) {
			if ( isset( $bag[ $lang ] )    && trim( (string) $bag[ $lang ] )    !== '' ) { return (string) $bag[ $lang ]; }
			if ( isset( $bag[ $primary ] ) && trim( (string) $bag[ $primary ] ) !== '' ) { return (string) $bag[ $primary ]; }
		}
		return (string) get_post_meta( $id, self::META_INSTRUCT, true );
	}

	/**
	 * @return array<string,string>
	 */
	public static function instructions_all( int $id ) : array {
		$bag = get_post_meta( $id, self::META_INSTRUCT_I18N, true );
		if ( ! is_array( $bag ) ) { $bag = []; }
		$out = [];
		foreach ( $bag as $lang => $val ) {
			$lang = strtolower( (string) $lang );
			if ( in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) {
				$out[ $lang ] = (string) $val;
			}
		}
		return $out;
	}

	/**
	 * English source defaults for each delivery type. Merchants see these
	 * as placeholders (and as prefilled values on brand-new deliveries) in
	 * the delivery edit metabox so they don't have to write a description
	 * from scratch for every new pickup / free / flat-rate mode.
	 *
	 * Kept as an English-source array so gettext can translate them into
	 * fr/de/it via the shipped .mo files. Look up per-locale copies with
	 * type_defaults_for( $type, $lang ) which handles the switch_to_locale
	 * dance.
	 *
	 * @return array<string,array{title:string,description:string,address:string,instructions:string}>
	 */
	public static function type_defaults_en() : array {
		return [
			'pickup' => [
				'title'        => 'Pick up',
				'description'  => 'Pick up your order at our address at no extra cost.',
				'address'      => '',
				'instructions' => 'We will contact you as soon as your order is ready. Please bring the order confirmation email with you.',
			],
			'free' => [
				'title'        => 'Free delivery',
				'description'  => 'Delivered to your door, free of charge.',
				'address'      => '',
				'instructions' => '',
			],
			'free_from_amount' => [
				'title'        => 'Free delivery from an amount',
				'description'  => 'Delivery is free once your order reaches the minimum amount.',
				'address'      => '',
				'instructions' => '',
			],
			'flat_rate' => [
				'title'        => 'Flat-rate shipping',
				'description'  => 'Fixed shipping fee regardless of order size.',
				'address'      => '',
				'instructions' => '',
			],
			'no_delivery' => [
				'title'        => 'No delivery',
				'description'  => 'No shipping address required for this method.',
				'address'      => '',
				'instructions' => '',
			],
			'rate_table' => [
				'title'        => 'Rate table',
				'description'  => 'Shipping price is calculated from a rate table.',
				'address'      => '',
				'instructions' => '',
			],
		];
	}

	/**
	 * Returns the type_defaults_en() entry for $type translated into $lang.
	 * Uses switch_to_locale + gettext so the shipped .mo file resolves each
	 * value in the merchant's chosen language.
	 *
	 * Special case for 'pickup': the address default is the merchant's own
	 * shop address saved under Settings > General (`merchant_address`), so
	 * a brand-new pickup delivery starts prefilled with the real address
	 * the customer should visit. Address stays language-agnostic (physical
	 * location doesn't get translated) - same value in all 4 tabs.
	 *
	 * @return array{title:string,description:string,address:string,instructions:string}
	 */
	public static function type_defaults_for( string $type, string $lang ) : array {
		$en = self::type_defaults_en()[ $type ] ?? self::type_defaults_en()['pickup'];
		$map = [ 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US' ];
		$wp  = $map[ $lang ] ?? '';
		$switched = ( $wp !== '' && $wp !== 'en_US' && function_exists( 'switch_to_locale' ) )
			? switch_to_locale( $wp ) : false;
		$out = [];
		foreach ( $en as $field => $source ) {
			$src = (string) $source;
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- $src is a trusted internal English string from type_defaults_en().
			$out[ $field ] = $src !== '' ? \__( $src, 'pay4all-form' ) : '';
		}
		if ( $switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		if ( $type === 'pickup' ) {
			$merchant_addr = trim( (string) \Pay4All\Form\Admin\Settings\Schema::get( 'merchant_address', '' ) );
			if ( $merchant_addr !== '' ) {
				$out['address'] = $merchant_addr;
			}
		}
		return $out;
	}

	/**
	 * Rate-table basis: one of 'weight' / 'amount' / 'quantity'. Defaults to
	 * 'weight' when the merchant hasn't picked one yet (matches the type
	 * selector default order).
	 */
	public static function rate_basis( int $id ) : string {
		$v = (string) get_post_meta( $id, self::META_RATE_BASIS, true );
		return in_array( $v, self::RATE_BASES, true ) ? $v : 'weight';
	}

	/**
	 * Rate-table tiers, sorted by `from` ascending. Empty array when the
	 * merchant hasn't defined any tier yet.
	 *
	 * @return array<int,array{from:float,to:float,price:float}>
	 */
	public static function rate_tiers( int $id ) : array {
		$raw = get_post_meta( $id, self::META_RATE_TIERS, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) { continue; }
			$out[] = [
				'from'  => (float) ( $row['from']  ?? 0 ),
				'to'    => (float) ( $row['to']    ?? 0 ),
				'price' => (float) ( $row['price'] ?? 0 ),
			];
		}
		usort( $out, static function ( $a, $b ) : int {
			return $a['from'] <=> $b['from'];
		} );
		return $out;
	}

	/**
	 * Rate-table price applied to a cart whose measured value (weight in kg,
	 * order amount in currency, or item count depending on the basis) is
	 * $value. The tier with the highest `from` such that `from <= $value`
	 * wins. Returns 0.0 when no tier is defined so a not-yet-configured
	 * rate table doesn't accidentally block or overprice a checkout.
	 */
	public static function rate_table_price( int $id, float $value ) : float {
		$tiers = self::rate_tiers( $id );
		if ( empty( $tiers ) ) { return 0.0; }
		// tiers[] already sorted asc by `from`; the last row with from<=value wins.
		$applied = (float) $tiers[0]['price'];
		foreach ( $tiers as $tier ) {
			if ( (float) $tier['from'] <= $value ) {
				$applied = (float) $tier['price'];
			}
		}
		return $applied;
	}

	/**
	 * Compute the price given a cart subtotal and optional cart metrics.
	 *
	 * $metrics carries the aggregates the rate-table type needs: `weight`
	 * (cart total in the unit picked under Settings > Currency & weight) and
	 * `quantity` (total item count across all lines). The `amount` basis
	 * reuses $subtotal directly. Callers that don't have these aggregates
	 * (legacy code paths) can omit $metrics; the rate table then applies to
	 * a value of 0, which selects the lowest configured tier.
	 *
	 * @param array{weight?:float,quantity?:int} $metrics
	 */
	public static function compute_price( int $id, float $subtotal, array $metrics = [] ) : float {
		$type = self::type( $id );
		switch ( $type ) {
			case 'free':
				return 0.0;
			case 'free_from_amount':
				$threshold = self::free_from( $id );
				if ( $threshold > 0 && $subtotal >= $threshold ) { return 0.0; }
				return self::price( $id );
			case 'pickup':
				return 0.0;
			case 'no_delivery':
				return 0.0;
			case 'rate_table':
				$basis = self::rate_basis( $id );
				switch ( $basis ) {
					case 'amount':
						$value = $subtotal;
						break;
					case 'quantity':
						$value = (float) ( $metrics['quantity'] ?? 0 );
						break;
					case 'weight':
					default:
						$value = (float) ( $metrics['weight'] ?? 0 );
						break;
				}
				return self::rate_table_price( $id, $value );
			case 'flat_rate':
			default:
				return self::price( $id );
		}
	}
}
