<?php
namespace Pay4All\Form\Domain;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Product {

	public const META_PRICE         = '_p4all_price';
	public const META_SALE_PRICE    = '_p4all_sale_price';
	public const META_MIN_QTY       = '_p4all_min_qty';
	public const META_MAX_QTY       = '_p4all_max_qty';
	public const META_QTY_STEP      = '_p4all_qty_step';
	public const META_SHORT_DESC    = '_p4all_short_desc';
	public const META_SORT_ORDER    = '_p4all_sort_order';
	// Multi-language storage. Shape: [ lang => string ].
	public const META_DISPLAY_TITLE = '_p4all_display_title_i18n';
	public const META_SHORT_DESC_I18N = '_p4all_short_desc_i18n';
	// Optional Â« en savoir plus Â» link, per language.
	public const META_INFO_URL_I18N  = '_p4all_info_url_i18n';
	public const META_INFO_TEXT_I18N = '_p4all_info_text_i18n';
	// Product type / inventory.
	public const META_TYPE          = '_p4all_product_type';
	public const META_OUT_OF_STOCK  = '_p4all_out_of_stock';
	// Cache complet : le produit n'apparaît plus du tout dans le formulaire
	// (ni grisé, ni avec badge). Différent de OUT_OF_STOCK qui le laisse
	// visible mais désactive le champ quantité.
	public const META_HIDDEN        = '_p4all_hidden';
	// Stock management (optional, opt-in per product).
	public const META_MANAGE_STOCK  = '_p4all_manage_stock';
	public const META_STOCK_QTY     = '_p4all_stock_qty';
	// Per-product VAT rate override. When unset (empty string in DB) the
	// product uses the global `vat_default_rate` (Réglages › Facture).
	// Merchant sets it via the small « TVA incluse X% » badge next to the
	// price input in the product editor.
	public const META_TAX_RATE      = '_p4all_tax_rate';
	// For TYPE_VIRTUAL: relative path under wp-content/uploads/p4all-virtual/
	public const META_VIRTUAL_FILE  = '_p4all_virtual_file';
	// TYPE_VARIABLE: full JSON array of variation groups, each with its
	// own title (per language), required flag, UI mode (buttons/select),
	// stock_managed flag and options[]. See variation_groups() for the
	// exact shape.
	public const META_VARIATIONS    = '_p4all_variations';
	// Legacy per-product UI mode meta. Superseded by per-group ui_mode ;
	// kept as a constant only so any external code that referenced it
	// still resolves at load time.
	public const META_VARIATIONS_UI = '_p4all_variations_ui';
	// TYPE_VARIABLE: cross-product stock matrix — key = concat of picks in
	// stock-managed groups (sorted by gid). See stock_matrix() for shape.
	public const META_STOCK_MATRIX  = '_p4all_stock_matrix';
	// Add-on options (checkboxes) : optional supplements the customer can
	// tick on top of the base product. Independent from variation groups.
	// Applies to every product type. See addons() for the exact shape.
	public const META_ADDONS        = '_p4all_addons';
	// Optional per-product weight (raw decimal, in the unit configured under
	// Settings > Currency & weight > weight_unit). Only meaningful for
	// physical / variable products; virtual and ticket types ignore it.
	// Empty string in DB (or 0) = no weight declared.
	public const META_WEIGHT        = '_p4all_weight';
	// TYPE_DONATION: ordered list of pre-set amounts the donor can pick
	// from (as raw floats). See donation_amounts().
	public const META_DONATION_AMOUNTS       = '_p4all_donation_amounts';
	// TYPE_DONATION: zero-based index of the amount pre-selected on the
	// form. -1 = nothing pre-selected. See donation_default_index().
	public const META_DONATION_DEFAULT_INDEX = '_p4all_donation_default_index';
	// TYPE_DONATION: '1' when the donor may enter a free amount (an extra
	// "Custom amount" button that swaps into a number input on click).
	public const META_DONATION_FREE_ENABLED  = '_p4all_donation_free_enabled';

	// TYPE_TRAINING: ordered list of modules the customer will follow. Each
	// module is an assoc array : { id, labels: { lang => string }, sort }.
	// Dates + per-date stock live in the dedicated wp_p4all_training_stock
	// table so we can decrement atomically at submission time.
	public const META_TRAINING_MODULES    = '_p4all_training_modules';
	// TYPE_TRAINING: '1' when the customer must pick dates in strictly
	// increasing order across modules (module N+1's date > module N's date).
	public const META_TRAINING_SEQUENTIAL = '_p4all_training_sequential';
	// TYPE_TRAINING: minimum number of days between today and any pickable
	// session date. 1 = customer can't sign up for a session happening on
	// the same day. 0 = same-day sign-up allowed. Default 1.
	public const META_TRAINING_LEAD_DAYS  = '_p4all_training_lead_days';

	// TYPE_GIFTCARD (Pro-only): preset amounts the buyer picks from + toggles
	// for free amount, in-store redemption and expiry length (months).
	// META_GIFTCARD_MODE : 'single' = one fixed amount (only amounts[0] used),
	//                     'multiple' = up to 5 tiers the buyer picks from.
	// Defaults to 'multiple' when unset so legacy rows keep working.
	public const META_GIFTCARD_MODE            = '_p4all_giftcard_mode';
	public const META_GIFTCARD_AMOUNTS         = '_p4all_giftcard_amounts';
	public const META_GIFTCARD_DEFAULT_INDEX   = '_p4all_giftcard_default_index';
	public const META_GIFTCARD_FREE_ENABLED    = '_p4all_giftcard_free_enabled';
	public const META_GIFTCARD_ALLOW_IN_STORE  = '_p4all_giftcard_allow_in_store';
	// 0 = never expires. Otherwise validity duration in months applied at issuance.
	public const META_GIFTCARD_VALIDITY_MONTHS = '_p4all_giftcard_validity_months';
	// Optional per-product CTA button label override, keyed by lang :
	//   [ 'fr' => 'Découvrir la boutique', 'de' => '...', ... ]
	// Merchant sets it per gift-card product on the metabox. Overrides the
	// site-wide default and any e-mail-tab override for that language.
	public const META_GIFTCARD_BUTTON_LABELS   = '_p4all_giftcard_button_labels';

	public const GIFTCARD_MODE_SINGLE   = 'single';
	public const GIFTCARD_MODE_MULTIPLE = 'multiple';

	// TYPE_SUBSCRIPTION: keyed array of enabled billing intervals. Only
	// intervals ticked by the merchant appear in the array. Shape :
	//   [
	//     'week'  => [ 'price_normal' => 25.0, 'price_promo' => 20.0,
	//                  'descriptions' => [ 'fr' => '...', 'de' => '...' ] ],
	//     'month' => [ ... ],
	//   ]
	// price_promo = 0 means « no promo, charge price_normal » (kept as an
	// explicit float so a legitimate free tier can still be modelled with
	// price_normal = 0 + price_promo = 0). Descriptions are per-language
	// per-interval so the merchant can pitch each cadence differently.
	public const META_SUBSCRIPTION_INTERVALS  = '_p4all_subscription_intervals';
	// TYPE_SUBSCRIPTION: free-trial length in days, single value applied to
	// whichever interval the customer picks. 0 disables the trial. Stripe-
	// only, other gateways can't defer the first charge.
	public const META_SUBSCRIPTION_TRIAL_DAYS = '_p4all_subscription_trial_days';

	/** Allowed billing intervals for a TYPE_SUBSCRIPTION product. Order
	 *  is display order in the metabox + on the product page. */
	public const SUBSCRIPTION_INTERVALS = [ 'day', 'week', 'month', 'quarter', 'semester', 'year' ];

	public const TYPE_PHYSICAL = 'physical';
	public const TYPE_VIRTUAL  = 'virtual';
	// Ticket product type is unlocked by the Pro plugin (QR code per seat
	// + admin validation page). Declared here so a product saved as `ticket`
	// on a Pro install survives a Pro deactivation as an inert row instead
	// of being silently rewritten back to `physical` by self::type().
	public const TYPE_TICKET   = 'ticket';
	// Variable product: one price + stock per variation (T-shirt sizes,
	// menu portions, event dates…). Prices and stocks live inside the
	// per-variation array, not in META_PRICE / META_STOCK_QTY which are
	// ignored for this type.
	public const TYPE_VARIABLE = 'variable';
	// Donation product type is unlocked by the Pro plugin. The customer
	// picks one of the pre-set amounts (or types their own when free
	// amount is enabled). Quantity is always 1. Declared here so a product
	// saved as `donation` on a Pro install survives a Pro deactivation as
	// an inert row.
	public const TYPE_DONATION = 'donation';
	// Training product type is unlocked by the Pro plugin. Ordered list of
	// modules with per-module dated sessions the customer picks one of.
	// Stock is counted per (product_id, module_id, session_date) in a
	// dedicated table to allow atomic decrement without post_meta race
	// conditions. Fixed price per training regardless of module count.
	public const TYPE_TRAINING = 'training';
	// Subscription product type is unlocked by the Pro plugin AND requires
	// pay4all-for-stripe (Stripe is the only supported gateway for recurring
	// billing). Declared here so a product saved as `subscription` on a Pro
	// install survives a Pro deactivation as an inert row instead of being
	// silently rewritten back to `physical` by self::type().
	public const TYPE_SUBSCRIPTION = 'subscription';
	// Gift-card product type is unlocked by the Pro plugin. Buyer picks an
	// amount, sender name / recipient e-mail / message are captured on the
	// form, and Pro issues a unique 6-char redemption code + emails both
	// parties. Declared here so a giftcard product on a Pro install survives
	// a Pro deactivation as an inert row instead of being rewritten to
	// physical by self::type().
	public const TYPE_GIFTCARD = 'giftcard';
	public const TYPES             = [ self::TYPE_PHYSICAL, self::TYPE_VIRTUAL, self::TYPE_TICKET, self::TYPE_VARIABLE, self::TYPE_DONATION, self::TYPE_TRAINING, self::TYPE_SUBSCRIPTION, self::TYPE_GIFTCARD ];

	public const VARIATIONS_UI_MODES = [ 'buttons', 'select' ];

	public static function type( int $product_id ) : string {
		$v = (string) get_post_meta( $product_id, self::META_TYPE, true );
		return in_array( $v, self::TYPES, true ) ? $v : self::TYPE_PHYSICAL;
	}

	public static function is_virtual( int $product_id ) : bool {
		return self::type( $product_id ) === self::TYPE_VIRTUAL;
	}

	public static function is_ticket( int $product_id ) : bool {
		return self::type( $product_id ) === self::TYPE_TICKET;
	}

	public static function is_variable( int $product_id ) : bool {
		return self::type( $product_id ) === self::TYPE_VARIABLE;
	}

	public static function is_donation( int $product_id ) : bool {
		return self::type( $product_id ) === self::TYPE_DONATION;
	}

	public static function is_training( int $product_id ) : bool {
		return self::type( $product_id ) === self::TYPE_TRAINING;
	}

	public static function is_subscription( int $product_id ) : bool {
		return self::type( $product_id ) === self::TYPE_SUBSCRIPTION;
	}

	public static function is_giftcard( int $product_id ) : bool {
		return self::type( $product_id ) === self::TYPE_GIFTCARD;
	}

	public static function giftcard_mode( int $product_id ) : string {
		$raw = (string) get_post_meta( $product_id, self::META_GIFTCARD_MODE, true );
		return $raw === self::GIFTCARD_MODE_SINGLE ? self::GIFTCARD_MODE_SINGLE : self::GIFTCARD_MODE_MULTIPLE;
	}

	/**
	 * Ordered list of preset gift-card amounts (float > 0). Empty when the
	 * merchant hasn't defined any (buyer must use the free-amount input).
	 *
	 * @return array<int,float>
	 */
	public static function giftcard_amounts( int $product_id ) : array {
		$raw = get_post_meta( $product_id, self::META_GIFTCARD_AMOUNTS, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $v ) {
			$f = (float) $v;
			if ( $f > 0 ) { $out[] = $f; }
		}
		return $out;
	}

	public static function giftcard_default_index( int $product_id ) : int {
		$raw = get_post_meta( $product_id, self::META_GIFTCARD_DEFAULT_INDEX, true );
		if ( $raw === '' || $raw === null || $raw === false ) { return -1; }
		$i = (int) $raw;
		$count = count( self::giftcard_amounts( $product_id ) );
		if ( $i < 0 || $count === 0 || $i >= $count ) { return -1; }
		return $i;
	}

	public static function giftcard_free_enabled( int $product_id ) : bool {
		return get_post_meta( $product_id, self::META_GIFTCARD_FREE_ENABLED, true ) === '1';
	}

	public static function giftcard_allow_in_store( int $product_id ) : bool {
		return get_post_meta( $product_id, self::META_GIFTCARD_ALLOW_IN_STORE, true ) === '1';
	}

	/** 0 = never expires. */
	public static function giftcard_validity_months( int $product_id ) : int {
		return max( 0, (int) get_post_meta( $product_id, self::META_GIFTCARD_VALIDITY_MONTHS, true ) );
	}

	/**
	 * Per-language CTA button label for a gift-card product, keyed by lang.
	 * Empty array when the merchant hasn't overridden anything. The mailer
	 * falls back to the e-mail-tab default when a language key is missing.
	 *
	 * @return array<string,string>
	 */
	public static function giftcard_button_labels( int $product_id ) : array {
		$raw = get_post_meta( $product_id, self::META_GIFTCARD_BUTTON_LABELS, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $lang => $label ) {
			$lang  = (string) $lang;
			$label = trim( (string) $label );
			if ( $label !== '' ) { $out[ $lang ] = $label; }
		}
		return $out;
	}

	/** Convenience getter : returns the per-lang label OR empty string. */
	public static function giftcard_button_label( int $product_id, string $lang ) : string {
		$all = self::giftcard_button_labels( $product_id );
		return isset( $all[ $lang ] ) ? (string) $all[ $lang ] : '';
	}

	/**
	 * Enabled billing intervals for a TYPE_SUBSCRIPTION product, keyed by
	 * interval code (day / week / month / quarter / semester / year). Empty
	 * array on other types or when the merchant hasn't enabled any interval.
	 * Each row : { price_normal:float, price_promo:float, descriptions:array }
	 *
	 * @return array<string, array{price_normal:float, price_promo:float, descriptions:array<string,string>}>
	 */
	public static function subscription_intervals( int $product_id ) : array {
		$raw = get_post_meta( $product_id, self::META_SUBSCRIPTION_INTERVALS, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( self::SUBSCRIPTION_INTERVALS as $key ) {
			if ( ! isset( $raw[ $key ] ) || ! is_array( $raw[ $key ] ) ) { continue; }
			$row = $raw[ $key ];
			$descs = isset( $row['descriptions'] ) && is_array( $row['descriptions'] ) ? $row['descriptions'] : [];
			$clean_descs = [];
			foreach ( $descs as $lang => $desc ) {
				$clean_descs[ (string) $lang ] = (string) $desc;
			}
			$out[ $key ] = [
				'price_normal' => isset( $row['price_normal'] ) ? (float) $row['price_normal'] : 0.0,
				'price_promo'  => isset( $row['price_promo'] )  ? (float) $row['price_promo']  : 0.0,
				'descriptions' => $clean_descs,
				// « Par défaut sur le formulaire de commande » flag - the
				// Pro subscription metabox saves it inside each interval
				// row ; the customer-facing template preselects the radio
				// whose row carries is_default=1.
				'is_default'   => ! empty( $row['is_default'] ) ? 1 : 0,
				// « Gratuit du / au » window (YYYY-MM-DD, both optional).
				// Consumed by the Stripe bridge to derive trial_end when
				// the customer subscribes inside the window ; by the
				// customer-facing shortcode to surface a small « Free
				// until DD.MM.YYYY » note under the price. When
				// `free_recurring_yearly` is 1, both dates are treated
				// as month-day anchors that repeat every calendar year.
				'free_from'             => (string) ( $row['free_from']  ?? '' ),
				'free_until'            => (string) ( $row['free_until'] ?? '' ),
				'free_recurring_yearly' => ! empty( $row['free_recurring_yearly'] ) ? 1 : 0,
			];
		}
		return $out;
	}

	/**
	 * Resolves the currently-applicable « free window » for one subscription
	 * interval row. When `free_recurring_yearly` is on, the from/until dates
	 * are treated as month-day anchors that repeat every calendar year, so
	 * the return values slide to the year covering « now ».
	 *
	 * @param array<string,mixed> $row      One entry of subscription_intervals().
	 * @param ?int                $ref_ts   Optional « now » override (unit tests).
	 * @return array{active:bool, from:?\DateTimeImmutable, until:?\DateTimeImmutable}
	 *   `active` is true when now falls inside the window. `until + 1 day`
	 *   is the intended Stripe trial_end when the window is active.
	 */
	public static function subscription_free_window( array $row, ?int $ref_ts = null ) : array {
		$empty = [ 'active' => false, 'from' => null, 'until' => null ];
		$free_until_raw = (string) ( $row['free_until'] ?? '' );
		if ( $free_until_raw === '' ) { return $empty; }

		$tz  = function_exists( '\\wp_timezone' ) ? \wp_timezone() : new \DateTimeZone( 'UTC' );
		$now = $ref_ts !== null ? (int) $ref_ts : time();
		try {
			$ref = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $tz );
		} catch ( \Throwable $e ) {
			return $empty;
		}

		$make = static function ( string $ymd, string $time, \DateTimeZone $tz ) : ?\DateTimeImmutable {
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) ) { return null; }
			try { return new \DateTimeImmutable( $ymd . ' ' . $time, $tz ); }
			catch ( \Throwable $e ) { return null; }
		};
		$rebuild = static function ( \DateTimeImmutable $d, int $year, \DateTimeZone $tz ) : \DateTimeImmutable {
			return new \DateTimeImmutable( sprintf( '%04d-%s', $year, $d->format( 'm-d H:i:s' ) ), $tz );
		};

		$until = $make( $free_until_raw, '23:59:59', $tz );
		if ( $until === null ) { return $empty; }
		$from_raw = (string) ( $row['free_from'] ?? '' );
		$from     = $from_raw !== '' ? $make( $from_raw, '00:00:00', $tz ) : null;
		$recurring = ! empty( $row['free_recurring_yearly'] );

		if ( ! $recurring ) {
			if ( $ref > $until )                             { return [ 'active' => false, 'from' => $from, 'until' => $until ]; }
			if ( $from !== null && $ref < $from )            { return [ 'active' => false, 'from' => $from, 'until' => $until ]; }
			return [ 'active' => true, 'from' => $from, 'until' => $until ];
		}

		// Yearly-recurring : slide the anchors to the year covering « now ».
		$y = (int) $ref->format( 'Y' );
		if ( $from === null ) {
			$this_year_until = $rebuild( $until, $y, $tz );
			if ( $ref <= $this_year_until ) {
				return [ 'active' => true, 'from' => null, 'until' => $this_year_until ];
			}
			return [ 'active' => false, 'from' => null, 'until' => $rebuild( $until, $y + 1, $tz ) ];
		}

		$wrap = ( $from->format( 'md' ) > $until->format( 'md' ) );
		if ( ! $wrap ) {
			$f = $rebuild( $from, $y, $tz );
			$u = $rebuild( $until, $y, $tz );
			if ( $ref >= $f && $ref <= $u ) {
				return [ 'active' => true, 'from' => $f, 'until' => $u ];
			}
			if ( $ref < $f ) {
				return [ 'active' => false, 'from' => $f, 'until' => $u ];
			}
			return [ 'active' => false, 'from' => $rebuild( $from, $y + 1, $tz ), 'until' => $rebuild( $until, $y + 1, $tz ) ];
		}
		// Wrap-around window (e.g. Nov 1 -> Feb 28).
		$f_this = $rebuild( $from, $y, $tz );
		$u_next = $rebuild( $until, $y + 1, $tz );
		$f_prev = $rebuild( $from, $y - 1, $tz );
		$u_this = $rebuild( $until, $y, $tz );
		if ( $ref >= $f_this && $ref <= $u_next ) {
			return [ 'active' => true, 'from' => $f_this, 'until' => $u_next ];
		}
		if ( $ref >= $f_prev && $ref <= $u_this ) {
			return [ 'active' => true, 'from' => $f_prev, 'until' => $u_this ];
		}
		return [ 'active' => false, 'from' => $f_this, 'until' => $u_next ];
	}

	/**
	 * Free-trial length in days for a TYPE_SUBSCRIPTION product. 0 disables
	 * the trial. Applied uniformly regardless of the interval the customer
	 * picks.
	 */
	public static function subscription_trial_days( int $product_id ) : int {
		return max( 0, (int) get_post_meta( $product_id, self::META_SUBSCRIPTION_TRIAL_DAYS, true ) );
	}

	/**
	 * Ordered list of training modules for a TYPE_TRAINING product.
	 * Empty array on other types or when the merchant hasn't added any.
	 * Each entry :
	 *   { id: string,
	 *     labels:       array<string,string>,   // per-language module title
	 *     descriptions: array<string,string>,   // per-language module description
	 *     sort:         int }
	 *
	 * @return array<int, array{id:string, labels:array<string,string>, descriptions:array<string,string>, sort:int}>
	 */
	public static function training_modules( int $product_id ) : array {
		$raw = get_post_meta( $product_id, self::META_TRAINING_MODULES, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) { continue; }
			$id = isset( $row['id'] ) ? (string) $row['id'] : '';
			if ( $id === '' ) { continue; }
			$labels = isset( $row['labels'] ) && is_array( $row['labels'] ) ? $row['labels'] : [];
			$clean_labels = [];
			foreach ( $labels as $lang => $label ) {
				$clean_labels[ (string) $lang ] = (string) $label;
			}
			$descs = isset( $row['descriptions'] ) && is_array( $row['descriptions'] ) ? $row['descriptions'] : [];
			$clean_descs = [];
			foreach ( $descs as $lang => $desc ) {
				$clean_descs[ (string) $lang ] = (string) $desc;
			}
			$out[] = [
				'id'           => $id,
				'labels'       => $clean_labels,
				'descriptions' => $clean_descs,
				'sort'         => isset( $row['sort'] ) ? (int) $row['sort'] : 0,
			];
		}
		usort( $out, static function ( $a, $b ) { return ( $a['sort'] ?? 0 ) <=> ( $b['sort'] ?? 0 ); } );
		return $out;
	}

	/**
	 * True when the merchant flagged the training as « follow modules in
	 * the strict order shown ». Guards frontend + submission date picking :
	 * module N+1's date must be > module N's date.
	 */
	public static function training_is_sequential( int $product_id ) : bool {
		return (string) get_post_meta( $product_id, self::META_TRAINING_SEQUENTIAL, true ) === '1';
	}

	/**
	 * Minimum number of days between « today » and any bookable session.
	 * Default 1 (customer can't register for a session happening the same
	 * day). Merchants who want same-day sign-ups set 0.
	 */
	public static function training_lead_days( int $product_id ) : int {
		$raw = get_post_meta( $product_id, self::META_TRAINING_LEAD_DAYS, true );
		if ( $raw === '' || $raw === null ) { return 1; }
		return max( 0, (int) $raw );
	}


	/**
	 * Ordered list of pre-set donation amounts (as floats > 0). Empty when
	 * the merchant hasn't defined any yet. Only meaningful for TYPE_DONATION.
	 *
	 * @return array<int,float>
	 */
	public static function donation_amounts( int $product_id ) : array {
		$raw = get_post_meta( $product_id, self::META_DONATION_AMOUNTS, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $v ) {
			$f = (float) $v;
			if ( $f > 0 ) { $out[] = $f; }
		}
		return $out;
	}

	/**
	 * Zero-based index of the amount pre-selected on the form. -1 means
	 * nothing is pre-selected. Clamped to the current amounts range.
	 */
	public static function donation_default_index( int $product_id ) : int {
		$raw = get_post_meta( $product_id, self::META_DONATION_DEFAULT_INDEX, true );
		if ( $raw === '' || $raw === null || $raw === false ) { return -1; }
		$i = (int) $raw;
		$count = count( self::donation_amounts( $product_id ) );
		if ( $i < 0 || $count === 0 || $i >= $count ) { return -1; }
		return $i;
	}

	/**
	 * True when the merchant lets the donor type an arbitrary amount on
	 * top of the pre-set paliers.
	 */
	public static function donation_free_enabled( int $product_id ) : bool {
		return get_post_meta( $product_id, self::META_DONATION_FREE_ENABLED, true ) === '1';
	}

	public static function is_out_of_stock( int $product_id ) : bool {
		// Donations never run out — the merchant collects, never sells.
		if ( self::is_donation( $product_id ) ) { return false; }
		// Variable products : sold out when at least one REQUIRED group has
		// zero available options (the customer literally can't proceed).
		// Optional groups don't participate in this check — they can be
		// skipped entirely.
		if ( self::is_variable( $product_id ) ) {
			$groups = self::variation_groups( $product_id );
			if ( empty( $groups ) ) { return true; }
			foreach ( $groups as $g ) {
				if ( empty( $g['required'] ) ) { continue; }
				$has_available = false;
				foreach ( $g['options'] as $v ) {
					if ( ! self::variation_is_out_of_stock( $v ) ) { $has_available = true; break; }
				}
				if ( ! $has_available ) { return true; }
			}
			return false;
		}
		return get_post_meta( $product_id, self::META_OUT_OF_STOCK, true ) === '1';
	}

	/**
	 * Quand true, le produit est entièrement omis du formulaire public
	 * (skipped dans le loop du shortcode). Le serveur refuse aussi toute
	 * tentative de commande sur un produit masqué.
	 */
	public static function is_hidden( int $product_id ) : bool {
		return get_post_meta( $product_id, self::META_HIDDEN, true ) === '1';
	}

	/**
	 * True quand l'admin a coché Â« Gérer les stocks Â» sur le produit.
	 * Si false, le stock n'est pas suivi et la quantité disponible est
	 * considérée comme illimitée (le seul plafond restant est META_MAX_QTY).
	 */
	public static function manages_stock( int $product_id ) : bool {
		return get_post_meta( $product_id, self::META_MANAGE_STOCK, true ) === '1';
	}

	/**
	 * Quantité disponible actuelle. N'a de sens que si manages_stock() = true.
	 * Renvoie 0 si la méta n'a jamais été écrite.
	 */
	public static function stock_qty( int $product_id ) : int {
		$v = get_post_meta( $product_id, self::META_STOCK_QTY, true );
		return $v === '' ? 0 : max( 0, (int) $v );
	}

	/**
	 * Décrémente le stock de $by unités et, si on atteint 0, bascule
	 * automatiquement le drapeau OUT_OF_STOCK à 1. No-op si la gestion
	 * de stock n'est pas activée. Renvoie le nouveau stock.
	 */
	public static function decrement_stock( int $product_id, int $by ) : int {
		if ( ! self::manages_stock( $product_id ) || $by <= 0 ) {
			return self::stock_qty( $product_id );
		}
		$new = max( 0, self::stock_qty( $product_id ) - $by );
		update_post_meta( $product_id, self::META_STOCK_QTY, $new );
		if ( $new === 0 ) {
			update_post_meta( $product_id, self::META_OUT_OF_STOCK, '1' );
		}
		return $new;
	}

	/**
	 * Réincrémente le stock (typiquement à la suppression d'une commande
	 * via before_delete_post). Si le stock repasse > 0, retire le drapeau
	 * OUT_OF_STOCK automatique. No-op si la gestion de stock n'est pas
	 * activée. Renvoie le nouveau stock.
	 */
	public static function increment_stock( int $product_id, int $by ) : int {
		if ( ! self::manages_stock( $product_id ) || $by <= 0 ) {
			return self::stock_qty( $product_id );
		}
		$new = self::stock_qty( $product_id ) + $by;
		update_post_meta( $product_id, self::META_STOCK_QTY, $new );
		if ( $new > 0 && self::is_out_of_stock( $product_id ) ) {
			update_post_meta( $product_id, self::META_OUT_OF_STOCK, '0' );
		}
		return $new;
	}

	/**
	 * Filename (relative to the private virtual-files folder) attached to
	 * this product. Empty string when nothing has been uploaded yet.
	 */
	public static function virtual_file( int $product_id ) : string {
		return (string) get_post_meta( $product_id, self::META_VIRTUAL_FILE, true );
	}

	/**
	 * Absolute path to the private folder where virtual product files are
	 * stored. Created on first use by the upload handler and protected
	 * with a deny-all .htaccess so direct URL access is impossible.
	 */
	public static function virtual_dir() : string {
		$uploads = wp_upload_dir();
		return rtrim( $uploads['basedir'], '/\\' ) . DIRECTORY_SEPARATOR . 'p4all-virtual';
	}

	/**
	 * Subset of HTML tags allowed in the multi-language short description —
	 * what the light TinyMCE editor in the product admin can produce. Anything
	 * else (scripts, headings, images, tables, style attributes, etc.) is
	 * stripped on save and on render.
	 */
	public const ALLOWED_SHORT_DESC_HTML = [
		'strong' => [],
		'em'     => [],
		'b'      => [],
		'i'      => [],
		'br'     => [],
		'ul'     => [],
		'ol'     => [],
		'li'     => [],
		'a'      => [
			'href'   => true,
			'target' => true,
			'rel'    => true,
			'title'  => true,
		],
	];

	public static function price( int $product_id ) : float {
		// Variable products : additive base price = sum of the first option
		// of every REQUIRED group. Optional groups start unselected. The
		// frontend JS then updates the shown price as the customer changes
		// options in any group.
		if ( self::is_variable( $product_id ) ) {
			return self::base_variable_price( $product_id );
		}
		// Donations : baseline is the default palier if any, otherwise 0.
		// The customer's own pick lands in the line item via Totals.
		if ( self::is_donation( $product_id ) ) {
			$amounts = self::donation_amounts( $product_id );
			$idx     = self::donation_default_index( $product_id );
			if ( $idx >= 0 && isset( $amounts[ $idx ] ) ) {
				return (float) $amounts[ $idx ];
			}
			return 0.0;
		}
		$sale = (float) get_post_meta( $product_id, self::META_SALE_PRICE, true );
		if ( $sale > 0 ) { return $sale; }
		return (float) get_post_meta( $product_id, self::META_PRICE, true );
	}

	public static function regular_price( int $product_id ) : float {
		if ( self::is_variable( $product_id ) ) {
			return self::base_variable_price( $product_id );
		}
		return (float) get_post_meta( $product_id, self::META_PRICE, true );
	}

	public static function sale_price( int $product_id ) : float {
		return (float) get_post_meta( $product_id, self::META_SALE_PRICE, true );
	}

	/**
	 * Raw per-product weight (in the unit configured under
	 * Settings > Currency & weight). Returns 0.0 when the merchant hasn't
	 * declared one. Physical / variable products only - virtual and ticket
	 * types shouldn't call this.
	 */
	public static function weight( int $product_id ) : float {
		$raw = get_post_meta( $product_id, self::META_WEIGHT, true );
		if ( $raw === '' || $raw === null ) { return 0.0; }
		return (float) $raw;
	}

	public static function min_qty( int $product_id ) : int {
		$v = (int) get_post_meta( $product_id, self::META_MIN_QTY, true );
		return $v > 0 ? $v : 0;
	}

	public static function max_qty( int $product_id ) : int {
		$v = (int) get_post_meta( $product_id, self::META_MAX_QTY, true );
		return $v > 0 ? $v : 0;
	}

	public static function qty_step( int $product_id ) : int {
		$v = (int) get_post_meta( $product_id, self::META_QTY_STEP, true );
		return $v > 0 ? $v : 1;
	}

	/**
	 * Effective VAT rate for this product (% as float). Falls back to the
	 * global default (Réglages › Facture › Taux TVA par défaut) when the
	 * merchant hasn't overridden it via the badge next to the price. An
	 * override value of 0 is respected (explicit « exonéré ») ; use
	 * {@see has_tax_rate_override()} to distinguish « inherit default »
	 * from « explicit zero ». Rate is always returned even when VAT is
	 * disabled globally — callers should check the toggle themselves.
	 */
	public static function tax_rate( int $product_id ) : float {
		if ( self::has_tax_rate_override( $product_id ) ) {
			return (float) get_post_meta( $product_id, self::META_TAX_RATE, true );
		}
		return (float) \Pay4All\Form\Admin\Settings\Schema::get( 'vat_default_rate', 8.1 );
	}

	/**
	 * True when the merchant explicitly saved a per-product override
	 * (even « 0 »), false when the field is empty and the global default
	 * applies.
	 */
	public static function has_tax_rate_override( int $product_id ) : bool {
		$raw = get_post_meta( $product_id, self::META_TAX_RATE, true );
		return $raw !== '' && $raw !== null && $raw !== false;
	}

	/**
	 * Multi-language: returns the short description (HTML) for the requested
	 * language with fallback to primary language, then to the legacy single
	 * string in META_SHORT_DESC (back-compat).
	 *
	 * Output is pre-sanitised at save time; callers can echo it through
	 * `wp_kses( $html, Product::ALLOWED_SHORT_DESC_HTML )` for extra safety.
	 */
	public static function short_desc( int $product_id, ?string $lang = null ) : string {
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}
		$primary = self::primary_language();

		$bag = get_post_meta( $product_id, self::META_SHORT_DESC_I18N, true );
		if ( is_array( $bag ) ) {
			if ( isset( $bag[ $lang ] )    && trim( (string) $bag[ $lang ] )    !== '' ) { return (string) $bag[ $lang ]; }
			if ( isset( $bag[ $primary ] ) && trim( (string) $bag[ $primary ] ) !== '' ) { return (string) $bag[ $primary ]; }
		}
		// Legacy: single-string meta from before multi-language support.
		$legacy = (string) get_post_meta( $product_id, self::META_SHORT_DESC, true );
		return $legacy;
	}

	/**
	 * Returns the full multi-language short description map for the edit UI.
	 *
	 * @return array<string,string>
	 */
	public static function short_descs( int $product_id ) : array {
		$bag = get_post_meta( $product_id, self::META_SHORT_DESC_I18N, true );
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
	 * Customer-facing display title (shown in the order form). Falls back to
	 * the post_title (the merchant-only internal label) so legacy products
	 * keep rendering without any data migration.
	 */
	public static function display_title( int $product_id, ?string $lang = null ) : string {
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}
		$primary = self::primary_language();

		$bag = get_post_meta( $product_id, self::META_DISPLAY_TITLE, true );
		if ( is_array( $bag ) ) {
			if ( isset( $bag[ $lang ] )    && trim( (string) $bag[ $lang ] )    !== '' ) { return (string) $bag[ $lang ]; }
			if ( isset( $bag[ $primary ] ) && trim( (string) $bag[ $primary ] ) !== '' ) { return (string) $bag[ $primary ]; }
		}
		return (string) get_the_title( $product_id );
	}

	/**
	 * @return array<string,string>
	 */
	public static function display_titles( int $product_id ) : array {
		$bag = get_post_meta( $product_id, self::META_DISPLAY_TITLE, true );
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
	 * URL Â« en savoir plus Â» pour la langue demandée. Retombe sur la langue
	 * principale si la langue courante n'a rien de renseigné. Vide = pas de
	 * lien affiché.
	 */
	public static function info_url( int $product_id, ?string $lang = null ) : string {
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}
		$primary = self::primary_language();
		$bag = get_post_meta( $product_id, self::META_INFO_URL_I18N, true );
		if ( is_array( $bag ) ) {
			if ( isset( $bag[ $lang ] )    && trim( (string) $bag[ $lang ] )    !== '' ) { return (string) $bag[ $lang ]; }
			if ( isset( $bag[ $primary ] ) && trim( (string) $bag[ $primary ] ) !== '' ) { return (string) $bag[ $primary ]; }
		}
		return '';
	}

	/**
	 * Libellé du lien Â« en savoir plus Â». Retombe sur la langue principale
	 * puis sur une chaîne vide, laissant le rendu décider du fallback
	 * traduit (Â« Découvrez en plus… Â»).
	 */
	public static function info_text( int $product_id, ?string $lang = null ) : string {
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}
		$primary = self::primary_language();
		$bag = get_post_meta( $product_id, self::META_INFO_TEXT_I18N, true );
		if ( is_array( $bag ) ) {
			if ( isset( $bag[ $lang ] )    && trim( (string) $bag[ $lang ] )    !== '' ) { return (string) $bag[ $lang ]; }
			if ( isset( $bag[ $primary ] ) && trim( (string) $bag[ $primary ] ) !== '' ) { return (string) $bag[ $primary ]; }
		}
		return '';
	}

	/** @return array<string,string> */
	public static function info_urls( int $product_id ) : array {
		$bag = get_post_meta( $product_id, self::META_INFO_URL_I18N, true );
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
	 * Default "learn more" link label for a given language. Routes the English
	 * source through gettext (with switch_to_locale) so the DE tab shows the
	 * DE version, the IT tab the IT version, etc., regardless of the admin's
	 * current WordPress locale while editing the product.
	 */
	public static function default_info_text( string $lang ) : string {
		$lang = strtolower( $lang );
		$map  = [ 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US' ];
		$wp   = $map[ $lang ] ?? '';
		$switched = ( $wp !== '' && $wp !== 'en_US' && function_exists( 'switch_to_locale' ) )
			? switch_to_locale( $wp ) : false;
		$label = __( 'Learn more…', 'pay4all-form' );
		if ( $switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		return $label;
	}

	/** @return array<string,string> */
	public static function info_texts( int $product_id ) : array {
		$bag = get_post_meta( $product_id, self::META_INFO_TEXT_I18N, true );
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

	// =========================================================================
	// TYPE_VARIABLE — variation groups + options helpers
	// =========================================================================

	/**
	 * Returns the ordered list of variation GROUPS attached to a variable
	 * product. Each group holds its own title (per language), required flag,
	 * ui mode (buttons | select) and options[]. Shape :
	 *   [
	 *     'id'       => 'g_xxx',
	 *     'titles'   => [ 'fr' => '…', 'de' => '…', … ],
	 *     'required' => true,           // must-pick-one when true
	 *     'ui_mode'  => 'buttons',      // 'buttons' | 'select'
	 *     'options'  => [
	 *       [ 'id' => 'v_xxx', 'labels' => [...], 'descriptions' => [...],
	 *         'price' => 25.00, 'stock_qty' => 10|null, 'out_of_stock' => false ],
	 *       …
	 *     ],
	 *   ]
	 *
	 * Non-variable products return an empty array. Malformed rows are
	 * silently dropped so a partial JSON never fatals the frontend.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function variation_groups( int $product_id ) : array {
		$raw = get_post_meta( $product_id, self::META_VARIATIONS, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $g ) {
			if ( ! is_array( $g ) ) { continue; }
			$gid = isset( $g['id'] ) ? (string) $g['id'] : '';
			if ( $gid === '' ) { continue; }
			$options = [];
			$raw_opts = isset( $g['options'] ) && is_array( $g['options'] ) ? $g['options'] : [];
			foreach ( $raw_opts as $v ) {
				if ( ! is_array( $v ) ) { continue; }
				$vid = isset( $v['id'] ) ? (string) $v['id'] : '';
				if ( $vid === '' ) { continue; }
				$opt = [
					'id'           => $vid,
					'labels'       => self::normalize_lang_bag( $v['labels']       ?? [] ),
					'descriptions' => self::normalize_lang_bag( $v['descriptions'] ?? [] ),
					'price'        => (float) ( $v['price'] ?? 0 ),
					// Per-variation weight supplement. First group anchors the
					// product weight; subsequent groups are additive (see the
					// "+" marker rule in MetaBoxes render). Absent key = 0.
					'weight'       => (float) ( $v['weight'] ?? 0 ),
					'stock_qty'    => isset( $v['stock_qty'] ) && $v['stock_qty'] !== null && $v['stock_qty'] !== ''
						? max( 0, (int) $v['stock_qty'] )
						: null,
					'out_of_stock' => ! empty( $v['out_of_stock'] ),
				];
				// Preserve the per-variation VAT rate override when set.
				// Absence of the key means « fall back to the product rate ».
				if ( array_key_exists( 'tax_rate', $v ) && $v['tax_rate'] !== '' && $v['tax_rate'] !== null ) {
					$opt['tax_rate'] = (float) $v['tax_rate'];
				}
				$options[] = $opt;
			}
			$ui_mode = isset( $g['ui_mode'] ) ? (string) $g['ui_mode'] : 'buttons';
			if ( ! in_array( $ui_mode, self::VARIATIONS_UI_MODES, true ) ) { $ui_mode = 'buttons'; }
			$out[] = [
				'id'             => $gid,
				'titles'         => self::normalize_lang_bag( $g['titles'] ?? [] ),
				// Per-language admin label — shown in the order screen +
				// emails in the customer's browsing language, so the merchant
				// sees the same text the customer saw. « label » (single
				// string) is the pre-i18n storage kept for backward compat.
				'labels'         => self::normalize_lang_bag( $g['labels'] ?? [] ),
				'label'          => isset( $g['label'] ) ? (string) $g['label'] : '',
				'required'       => ! empty( $g['required'] ),
				'ui_mode'        => $ui_mode,
				// When true, this group's options participate in the
				// cross-product stock matrix stored under META_STOCK_MATRIX.
				// The per-option stock_qty field is ignored for such groups.
				'stock_managed'  => ! empty( $g['stock_managed'] ),
				'options'        => $options,
			];
		}
		return $out;
	}

	/**
	 * Returns a single variation GROUP by id, or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function variation_group( int $product_id, string $group_id ) : ?array {
		foreach ( self::variation_groups( $product_id ) as $g ) {
			if ( $g['id'] === $group_id ) { return $g; }
		}
		return null;
	}

	/**
	 * Localised group title with the standard fallback chain. Used on the
	 * CUSTOMER-facing form (each shopper sees the title in their language).
	 *
	 * @param array<string,mixed> $group
	 */
	public static function group_title( array $group, ?string $lang = null ) : string {
		return self::pick_lang_string( $group['titles'] ?? [], $lang );
	}

	/**
	 * Per-language admin label — visible in the order screen + emails, in
	 * the customer's browsing language. Prefers the `labels` bag (new
	 * per-language storage), falls back to `label` (legacy single string
	 * kept for backward compat), then to the customer-facing title.
	 *
	 * @param array<string,mixed> $group
	 */
	public static function group_display_label( array $group, ?string $lang = null ) : string {
		if ( isset( $group['labels'] ) && is_array( $group['labels'] ) ) {
			$picked = self::pick_lang_string( $group['labels'], $lang );
			if ( $picked !== '' ) { return $picked; }
		}
		$legacy = isset( $group['label'] ) ? trim( (string) $group['label'] ) : '';
		if ( $legacy !== '' ) { return $legacy; }
		return self::group_title( $group, $lang );
	}

	/**
	 * Convenience : ordered flat list of every option across every group.
	 * Kept for callers that only care about individual options and don't
	 * need the group context — stock decrement / restock, order display
	 * of a picked option by id, etc. Same per-item shape as before the
	 * groups feature landed.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function variations( int $product_id ) : array {
		$out = [];
		foreach ( self::variation_groups( $product_id ) as $g ) {
			foreach ( $g['options'] as $v ) { $out[] = $v; }
		}
		return $out;
	}

	/**
	 * Finds a single option by its variation_id, scanning every group.
	 * Returns null when not found.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function variation( int $product_id, string $variation_id ) : ?array {
		foreach ( self::variations( $product_id ) as $v ) {
			if ( $v['id'] === $variation_id ) { return $v; }
		}
		return null;
	}

	/**
	 * Returns [ group, option ] where the given variation_id lives, or
	 * [ null, null ] when it doesn't. Used at submission time to record
	 * both the group title and the option label on the order item.
	 *
	 * @return array{0:?array<string,mixed>,1:?array<string,mixed>}
	 */
	public static function variation_with_group( int $product_id, string $variation_id ) : array {
		foreach ( self::variation_groups( $product_id ) as $g ) {
			foreach ( $g['options'] as $v ) {
				if ( $v['id'] === $variation_id ) { return [ $g, $v ]; }
			}
		}
		return [ null, null ];
	}

	/**
	 * Base price shown on the product card when a variable product is
	 * first rendered : sum of the FIRST option of each REQUIRED group.
	 * Optional groups start unselected and contribute 0. The frontend JS
	 * then re-computes the running total as the customer clicks options.
	 */
	public static function base_variable_price( int $product_id ) : float {
		$sum = 0.0;
		foreach ( self::variation_groups( $product_id ) as $g ) {
			if ( empty( $g['required'] ) ) { continue; }
			$first = $g['options'][0] ?? null;
			if ( $first !== null ) { $sum += (float) $first['price']; }
		}
		return $sum;
	}

	/**
	 * Cheapest possible order for a variable product : min option of each
	 * required group. Used to render « CHF 12.00 - 18.00 » in the admin
	 * products list column.
	 */
	public static function min_variable_price( int $product_id ) : float {
		$sum = 0.0;
		foreach ( self::variation_groups( $product_id ) as $g ) {
			if ( empty( $g['required'] ) || empty( $g['options'] ) ) { continue; }
			$prices = array_map( static function ( $v ) { return (float) $v['price']; }, $g['options'] );
			$sum   += min( $prices );
		}
		return $sum;
	}

	/**
	 * Priciest possible order : max option of each group (required OR
	 * optional — assumes the customer picks every add-on).
	 */
	public static function max_variable_price( int $product_id ) : float {
		$sum = 0.0;
		foreach ( self::variation_groups( $product_id ) as $g ) {
			if ( empty( $g['options'] ) ) { continue; }
			$prices = array_map( static function ( $v ) { return (float) $v['price']; }, $g['options'] );
			$sum   += max( $prices );
		}
		return $sum;
	}

	/**
	 * Kept for back-compat with any caller still expecting a « first
	 * variation » ; returns the first option of the first group (or null).
	 *
	 * @return array<string,mixed>|null
	 */
	public static function first_variation( int $product_id ) : ?array {
		foreach ( self::variation_groups( $product_id ) as $g ) {
			if ( ! empty( $g['options'] ) ) { return $g['options'][0]; }
		}
		return null;
	}

	/**
	 * Customer-facing label for a variation option, with per-language
	 * fallback : requested locale → primary language → first non-empty
	 * entry → empty.
	 *
	 * @param array<string,mixed> $variation
	 */
	public static function variation_label( array $variation, ?string $lang = null ) : string {
		return self::pick_lang_string( $variation['labels'] ?? [], $lang );
	}

	/**
	 * Same as variation_label() but for the multi-line description.
	 *
	 * @param array<string,mixed> $variation
	 */
	public static function variation_description( array $variation, ?string $lang = null ) : string {
		return self::pick_lang_string( $variation['descriptions'] ?? [], $lang );
	}

	/**
	 * A variation option is out of stock either because the admin explicitly
	 * flipped its `out_of_stock` flag, or because its managed stock_qty
	 * reached 0. stock_qty = null means unmanaged / unlimited.
	 *
	 * @param array<string,mixed> $variation
	 */
	public static function variation_is_out_of_stock( array $variation ) : bool {
		if ( ! empty( $variation['out_of_stock'] ) ) { return true; }
		$qty = $variation['stock_qty'] ?? null;
		if ( $qty === null ) { return false; }
		return (int) $qty <= 0;
	}

	/**
	 * Traverses every group to find the option, decrements its stock and
	 * persists the whole groups JSON. No-op if the option is unmanaged or
	 * missing. Returns the new quantity, or -1 when not applicable.
	 */
	public static function decrement_variation_stock( int $product_id, string $variation_id, int $by ) : int {
		if ( $by <= 0 ) { return -1; }
		$groups = self::variation_groups( $product_id );
		$newQty = -1;
		$touched = false;
		foreach ( $groups as &$g ) {
			foreach ( $g['options'] as &$v ) {
				if ( $v['id'] !== $variation_id ) { continue; }
				if ( $v['stock_qty'] === null ) { $newQty = -1; break 2; } // unmanaged
				$new = max( 0, (int) $v['stock_qty'] - $by );
				$v['stock_qty'] = $new;
				if ( $new === 0 ) { $v['out_of_stock'] = true; }
				$newQty = $new;
				$touched = true;
				break 2;
			}
			unset( $v );
		}
		unset( $g );
		if ( $touched ) {
			update_post_meta( $product_id, self::META_VARIATIONS, $groups );
		}
		return $newQty;
	}

	/**
	 * Mirror of decrement_variation_stock() for order deletion / refund
	 * restock flows.
	 */
	public static function increment_variation_stock( int $product_id, string $variation_id, int $by ) : int {
		if ( $by <= 0 ) { return -1; }
		$groups = self::variation_groups( $product_id );
		$newQty = -1;
		$touched = false;
		foreach ( $groups as &$g ) {
			foreach ( $g['options'] as &$v ) {
				if ( $v['id'] !== $variation_id ) { continue; }
				if ( $v['stock_qty'] === null ) { $newQty = -1; break 2; }
				$new = (int) $v['stock_qty'] + $by;
				$v['stock_qty'] = $new;
				if ( $new > 0 ) { $v['out_of_stock'] = false; }
				$newQty = $new;
				$touched = true;
				break 2;
			}
			unset( $v );
		}
		unset( $g );
		if ( $touched ) {
			update_post_meta( $product_id, self::META_VARIATIONS, $groups );
		}
		return $newQty;
	}

	/** Fresh URL-safe id for a new option. */
	public static function new_variation_id() : string {
		try {
			return 'v_' . bin2hex( random_bytes( 4 ) );
		} catch ( \Throwable $e ) {
			return 'v_' . substr( md5( uniqid( '', true ) ), 0, 8 );
		}
	}

	/** Fresh URL-safe id for a new group. */
	public static function new_group_id() : string {
		try {
			return 'g_' . bin2hex( random_bytes( 4 ) );
		} catch ( \Throwable $e ) {
			return 'g_' . substr( md5( uniqid( '', true ) ), 0, 8 );
		}
	}

	// =========================================================================
	// TYPE_VARIABLE — cross-product stock matrix
	// =========================================================================

	/**
	 * Returns just the groups whose stock is managed via the matrix, in
	 * merchant-defined order. Non-stock-managed groups keep their own
	 * per-option stock_qty (or unlimited when null).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function stock_managed_groups( int $product_id ) : array {
		$out = [];
		foreach ( self::variation_groups( $product_id ) as $g ) {
			if ( ! empty( $g['stock_managed'] ) ) { $out[] = $g; }
		}
		return $out;
	}

	/**
	 * Returns the full stock matrix for a product. Shape :
	 *   [ '<combo_key>' => [ 'stock_qty' => int|null, 'out_of_stock' => bool ], … ]
	 * Empty array when no groups are marked stock_managed. Missing combos
	 * are treated as UNLIMITED (per user's decision : 0 / empty = illimité).
	 *
	 * @return array<string,array{stock_qty:?int,out_of_stock:bool}>
	 */
	public static function stock_matrix( int $product_id ) : array {
		$raw = get_post_meta( $product_id, self::META_STOCK_MATRIX, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $key => $val ) {
			if ( ! is_string( $key ) || $key === '' || ! is_array( $val ) ) { continue; }
			$qty_raw = $val['stock_qty'] ?? null;
			$qty     = ( is_string( $qty_raw ) && trim( $qty_raw ) === '' ) ? null
				: ( $qty_raw === null ? null : max( 0, (int) $qty_raw ) );
			$out[ (string) $key ] = [
				'stock_qty'    => $qty,
				'out_of_stock' => ! empty( $val['out_of_stock'] ),
			];
		}
		return $out;
	}

	/**
	 * Deterministic combo key computed from a per-group pick map. Only the
	 * groups the merchant flagged stock_managed contribute — groups the
	 * customer left blank simply don't appear in the key. Groups are sorted
	 * by group_id so the key stays stable across DOM reorders.
	 *
	 * Example : `g_ab12:v_cd34|g_ef56:v_gh78`
	 *
	 * @param array<string,string> $per_group_picks  [ group_id => variation_id ]
	 * @return string  Empty when no stock-managed group is picked.
	 */
	public static function combo_key( int $product_id, array $per_group_picks ) : string {
		$managed_gids = [];
		foreach ( self::stock_managed_groups( $product_id ) as $g ) {
			$managed_gids[ (string) $g['id'] ] = true;
		}
		$parts = [];
		foreach ( $per_group_picks as $gid => $vid ) {
			$gid = (string) $gid; $vid = (string) $vid;
			if ( $gid === '' || $vid === '' ) { continue; }
			if ( ! isset( $managed_gids[ $gid ] ) ) { continue; }
			$parts[ $gid ] = $vid;
		}
		if ( empty( $parts ) ) { return ''; }
		ksort( $parts );
		$assembled = [];
		foreach ( $parts as $gid => $vid ) { $assembled[] = $gid . ':' . $vid; }
		return implode( '|', $assembled );
	}

	/**
	 * True when a combo is orderable : empty combo_key means the product
	 * has no matrix (fall through to per-option check) or the customer
	 * picked only unmanaged groups. Missing combo entry = unlimited.
	 *
	 * @param array<string,string> $per_group_picks
	 */
	public static function combo_is_available( int $product_id, array $per_group_picks, int $qty_needed = 1 ) : bool {
		$key = self::combo_key( $product_id, $per_group_picks );
		if ( $key === '' ) { return true; }
		$matrix = self::stock_matrix( $product_id );
		if ( ! isset( $matrix[ $key ] ) ) { return true; }
		$row = $matrix[ $key ];
		if ( ! empty( $row['out_of_stock'] ) ) { return false; }
		if ( $row['stock_qty'] === null ) { return true; }
		return (int) $row['stock_qty'] >= $qty_needed;
	}

	/**
	 * Remaining stock for a combo. Returns null when the combo is unmanaged
	 * (missing row or stock_qty null → unlimited).
	 *
	 * @param array<string,string> $per_group_picks
	 */
	public static function combo_stock_left( int $product_id, array $per_group_picks ) : ?int {
		$key = self::combo_key( $product_id, $per_group_picks );
		if ( $key === '' ) { return null; }
		$matrix = self::stock_matrix( $product_id );
		if ( ! isset( $matrix[ $key ] ) ) { return null; }
		$row = $matrix[ $key ];
		if ( ! empty( $row['out_of_stock'] ) ) { return 0; }
		if ( $row['stock_qty'] === null ) { return null; }
		return max( 0, (int) $row['stock_qty'] );
	}

	/**
	 * Decrements a combo's stock and persists the matrix back. No-op when
	 * the combo isn't in the matrix (unlimited) or when the key is empty.
	 * Returns the new quantity, or -1 when the row is unmanaged / missing.
	 */
	public static function decrement_combo_stock( int $product_id, string $combo_key, int $by ) : int {
		if ( $by <= 0 || $combo_key === '' ) { return -1; }
		$matrix = self::stock_matrix( $product_id );
		if ( ! isset( $matrix[ $combo_key ] ) ) { return -1; }
		$row = $matrix[ $combo_key ];
		if ( $row['stock_qty'] === null ) { return -1; }
		$new = max( 0, (int) $row['stock_qty'] - $by );
		$matrix[ $combo_key ]['stock_qty']    = $new;
		$matrix[ $combo_key ]['out_of_stock'] = ( $new === 0 );
		update_post_meta( $product_id, self::META_STOCK_MATRIX, $matrix );
		return $new;
	}

	/** Mirror of decrement_combo_stock() for order deletion / restock flows. */
	public static function increment_combo_stock( int $product_id, string $combo_key, int $by ) : int {
		if ( $by <= 0 || $combo_key === '' ) { return -1; }
		$matrix = self::stock_matrix( $product_id );
		if ( ! isset( $matrix[ $combo_key ] ) ) { return -1; }
		$row = $matrix[ $combo_key ];
		if ( $row['stock_qty'] === null ) { return -1; }
		$new = (int) $row['stock_qty'] + $by;
		$matrix[ $combo_key ]['stock_qty']    = $new;
		if ( $new > 0 ) { $matrix[ $combo_key ]['out_of_stock'] = false; }
		update_post_meta( $product_id, self::META_STOCK_MATRIX, $matrix );
		return $new;
	}

	/**
	 * Filters a per-language bag down to the supported locales and forces
	 * scalar string values, so a stray null / array can't crash the
	 * downstream esc_html() calls.
	 *
	 * @param mixed $bag
	 * @return array<string,string>
	 */
	private static function normalize_lang_bag( $bag ) : array {
		if ( ! is_array( $bag ) ) { return []; }
		$out = [];
		foreach ( $bag as $lang => $val ) {
			$lang = strtolower( (string) $lang );
			if ( in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) {
				$out[ $lang ] = is_scalar( $val ) ? (string) $val : '';
			}
		}
		return $out;
	}

	/**
	 * Language fallback chain used by variation_label() /
	 * variation_description() : requested locale → primary lang → first
	 * non-empty entry → empty string.
	 *
	 * @param array<string,string> $bag
	 */
	private static function pick_lang_string( array $bag, ?string $lang ) : string {
		if ( $lang === null ) { $lang = \Pay4All\Form\Domain\Language::current(); }
		if ( isset( $bag[ $lang ] ) && trim( (string) $bag[ $lang ] ) !== '' ) {
			return (string) $bag[ $lang ];
		}
		$primary = self::primary_language();
		if ( isset( $bag[ $primary ] ) && trim( (string) $bag[ $primary ] ) !== '' ) {
			return (string) $bag[ $primary ];
		}
		foreach ( $bag as $val ) {
			if ( trim( (string) $val ) !== '' ) { return (string) $val; }
		}
		return '';
	}

	// =========================================================================
	// Product add-on options — grouped structure with single / multiple mode
	// per group + optional customer message per option.
	// =========================================================================

	public const ADDON_MODES = [ 'single', 'multiple' ];

	/**
	 * Returns the ordered list of add-on GROUPS attached to a product.
	 * Each group holds its own title (per language), pick mode
	 * ('single' = radio, 'multiple' = checkboxes) and options[]. Shape :
	 *   [
	 *     'id'      => 'ag_xxx',
	 *     'titles'  => [ 'fr' => '…', … ],
	 *     'mode'    => 'multiple' | 'single',
	 *     'options' => [
	 *       [
	 *         'id'                  => 'a_xxx',
	 *         'titles'              => [ 'fr' => '…' ],
	 *         'descriptions'        => [ 'fr' => '…' ],
	 *         'price'               => 1.00,
	 *         'allow_message'       => false,
	 *         'message_placeholder' => [ 'fr' => '…' ],
	 *       ],
	 *       …
	 *     ],
	 *   ]
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function addon_groups( int $product_id ) : array {
		$raw = get_post_meta( $product_id, self::META_ADDONS, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $g ) {
			if ( ! is_array( $g ) ) { continue; }
			$gid = isset( $g['id'] ) ? (string) $g['id'] : '';
			if ( $gid === '' ) { continue; }
			$mode = isset( $g['mode'] ) ? (string) $g['mode'] : 'multiple';
			if ( ! in_array( $mode, self::ADDON_MODES, true ) ) { $mode = 'multiple'; }
			$options = [];
			$raw_opts = isset( $g['options'] ) && is_array( $g['options'] ) ? $g['options'] : [];
			foreach ( $raw_opts as $a ) {
				if ( ! is_array( $a ) ) { continue; }
				$aid = isset( $a['id'] ) ? (string) $a['id'] : '';
				if ( $aid === '' ) { continue; }
				// multiply_by_qty defaults TRUE so add-ons stored before this
				// field existed keep behaving as they always did (price × qty).
				// Merchants opt into « one-off fee » by explicitly unchecking
				// the box in the admin, which persists as false.
				$multiply = array_key_exists( 'multiply_by_qty', $a )
					? ! empty( $a['multiply_by_qty'] )
					: true;
				// Per-unit weight supplement. Same TRUE default for legacy
				// add-ons: a gift-wrap add-on weighs its own value per item.
				$multiply_weight = array_key_exists( 'multiply_weight_by_qty', $a )
					? ! empty( $a['multiply_weight_by_qty'] )
					: true;
				$opt_out = [
					'id'                     => $aid,
					'titles'                 => self::normalize_lang_bag( $a['titles']              ?? [] ),
					'descriptions'           => self::normalize_lang_bag( $a['descriptions']        ?? [] ),
					'price'                  => (float) ( $a['price'] ?? 0 ),
					'weight'                 => (float) ( $a['weight'] ?? 0 ),
					'allow_message'          => ! empty( $a['allow_message'] ),
					// Only honour the required flag when the addon actually
					// lets the customer type a message, so legacy data with
					// stale flags stays consistent.
					'message_required'       => ! empty( $a['allow_message'] ) && ! empty( $a['message_required'] ),
					'message_placeholder'    => self::normalize_lang_bag( $a['message_placeholder'] ?? [] ),
					'multiply_by_qty'        => $multiply,
					'multiply_weight_by_qty' => $multiply_weight,
				];
				// Preserve the per-option VAT rate override when the merchant
				// saved one. Absence of the key means « use the parent product
				// rate », so the admin badge (see MetaBoxes::print_addon_option_card)
				// only surfaces an override when it actually exists in the DB.
				if ( array_key_exists( 'tax_rate', $a ) && $a['tax_rate'] !== '' && $a['tax_rate'] !== null ) {
					$opt_out['tax_rate'] = (float) $a['tax_rate'];
				}
				$options[] = $opt_out;
			}
			$out[] = [
				'id'      => $gid,
				'titles'  => self::normalize_lang_bag( $g['titles'] ?? [] ),
				// Per-language admin label — shown in the order screen +
				// emails in the customer's browsing language. « label »
				// (single string) is the pre-i18n storage kept for backward
				// compat until admins re-save their groups.
				'labels'  => self::normalize_lang_bag( $g['labels'] ?? [] ),
				'label'   => isset( $g['label'] ) ? (string) $g['label'] : '',
				'mode'    => $mode,
				'options' => $options,
			];
		}
		return $out;
	}

	/**
	 * Returns a single add-on group by id, or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function addon_group( int $product_id, string $group_id ) : ?array {
		foreach ( self::addon_groups( $product_id ) as $g ) {
			if ( $g['id'] === $group_id ) { return $g; }
		}
		return null;
	}

	/**
	 * Localised add-on group title with the standard fallback chain. Used
	 * on the CUSTOMER-facing form (each shopper sees the title in their
	 * language).
	 *
	 * @param array<string,mixed> $group
	 */
	public static function addon_group_title( array $group, ?string $lang = null ) : string {
		return self::pick_lang_string( $group['titles'] ?? [], $lang );
	}

	/**
	 * Per-language admin label for an add-on group — visible in the order
	 * screen + emails, in the customer's browsing language. Prefers the
	 * `labels` bag (new per-language storage), falls back to `label`
	 * (legacy single string), then to the customer-facing title.
	 *
	 * @param array<string,mixed> $group
	 */
	public static function addon_group_display_label( array $group, ?string $lang = null ) : string {
		if ( isset( $group['labels'] ) && is_array( $group['labels'] ) ) {
			$picked = self::pick_lang_string( $group['labels'], $lang );
			if ( $picked !== '' ) { return $picked; }
		}
		$legacy = isset( $group['label'] ) ? trim( (string) $group['label'] ) : '';
		if ( $legacy !== '' ) { return $legacy; }
		return self::addon_group_title( $group, $lang );
	}

	/**
	 * Flat convenience view : returns every add-on option, ignoring the
	 * group nesting. Order preserved. Same per-item shape as before the
	 * groups feature landed (plus the extra `allow_message` /
	 * `message_placeholder` fields).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function addons( int $product_id ) : array {
		$out = [];
		foreach ( self::addon_groups( $product_id ) as $g ) {
			foreach ( $g['options'] as $a ) { $out[] = $a; }
		}
		return $out;
	}

	/**
	 * Finds a single add-on option by its id, scanning every group.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function addon( int $product_id, string $addon_id ) : ?array {
		foreach ( self::addons( $product_id ) as $a ) {
			if ( $a['id'] === $addon_id ) { return $a; }
		}
		return null;
	}

	/**
	 * Returns [ group, option ] where the addon lives, or [null, null].
	 *
	 * @return array{0:?array<string,mixed>,1:?array<string,mixed>}
	 */
	public static function addon_with_group( int $product_id, string $addon_id ) : array {
		foreach ( self::addon_groups( $product_id ) as $g ) {
			foreach ( $g['options'] as $a ) {
				if ( $a['id'] === $addon_id ) { return [ $g, $a ]; }
			}
		}
		return [ null, null ];
	}

	/**
	 * Localised add-on title.
	 *
	 * @param array<string,mixed> $addon
	 */
	public static function addon_title( array $addon, ?string $lang = null ) : string {
		return self::pick_lang_string( $addon['titles'] ?? [], $lang );
	}

	/**
	 * Localised add-on description.
	 *
	 * @param array<string,mixed> $addon
	 */
	public static function addon_description( array $addon, ?string $lang = null ) : string {
		return self::pick_lang_string( $addon['descriptions'] ?? [], $lang );
	}

	/**
	 * Localised message-input placeholder.
	 *
	 * @param array<string,mixed> $addon
	 */
	public static function addon_message_placeholder( array $addon, ?string $lang = null ) : string {
		return self::pick_lang_string( $addon['message_placeholder'] ?? [], $lang );
	}

	/** Fresh URL-safe id for a new add-on GROUP. */
	public static function new_addon_group_id() : string {
		try {
			return 'ag_' . bin2hex( random_bytes( 4 ) );
		} catch ( \Throwable $e ) {
			return 'ag_' . substr( md5( uniqid( '', true ) ), 0, 8 );
		}
	}

	/** Fresh URL-safe id for a new add-on option. */
	public static function new_addon_id() : string {
		try {
			return 'a_' . bin2hex( random_bytes( 4 ) );
		} catch ( \Throwable $e ) {
			return 'a_' . substr( md5( uniqid( '', true ) ), 0, 8 );
		}
	}
}
