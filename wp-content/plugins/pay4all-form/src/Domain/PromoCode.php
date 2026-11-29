<?php
namespace Pay4All\Form\Domain;

use Pay4All\Form\PostTypes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Promo-code entity. One CPT post = one code. Merchant defines the
 * discount, an optional validity window, spend limits, usage caps and
 * the set of order forms the code applies to. The runtime helpers
 * ({@see validate_for_cart}, {@see compute_discount}) are shared by
 * the AJAX endpoint (real-time « Apply » button) and by the order
 * submission handler (server-side re-check + usage insert).
 *
 * Design constraints agreed with the merchant :
 *   - only ONE code per order,
 *   - all created orders count toward the usage caps (even if later
 *     cancelled — prevents retry-abuse of a code),
 *   - fixed-amount discount is capped at the product subtotal
 *     (customer never gets a negative line), so a 50.- voucher on
 *     12.- of products + 20.- shipping means the customer pays 20.-
 *     (only the shipping),
 *   - percentage and fixed apply to the product subtotal, NOT the
 *     shipping,
 *   - free_shipping wipes the current delivery price only.
 */
final class PromoCode {

	// Discount modes ; the storage never mixes them so a change of type
	// zeros out any leftover value on save.
	public const TYPE_FIXED         = 'fixed';
	public const TYPE_PERCENT       = 'percent';
	public const TYPE_FREE_SHIPPING = 'free_shipping';
	// « Free product » : the picked products are appended to the order
	// at price 0 (gift). The customer's own line items are untouched -
	// this type never subtracts from the money total.
	public const TYPE_FREE_PRODUCT  = 'free_product';

	public const TYPES = [ self::TYPE_FIXED, self::TYPE_PERCENT, self::TYPE_FREE_SHIPPING, self::TYPE_FREE_PRODUCT ];

	public const META_CODE                 = '_p4all_promo_code';
	public const META_ENABLED              = '_p4all_promo_enabled';
	public const META_DISCOUNT_TYPE        = '_p4all_promo_discount_type';
	public const META_DISCOUNT_VALUE       = '_p4all_promo_discount_value';
	public const META_START_AT             = '_p4all_promo_start_at';
	public const META_END_AT               = '_p4all_promo_end_at';
	public const META_MIN_SPEND            = '_p4all_promo_min_spend';
	public const META_MAX_SPEND            = '_p4all_promo_max_spend';
	public const META_USAGE_LIMIT          = '_p4all_promo_usage_limit';
	public const META_USAGE_LIMIT_PER_MAIL = '_p4all_promo_usage_limit_per_email';
	public const META_FORM_IDS             = '_p4all_promo_form_ids';
	// Product IDs handed out for free when this code applies. Only
	// consulted when discount_type = TYPE_FREE_PRODUCT ; unset / empty
	// for the other types.
	public const META_FREE_PRODUCT_IDS     = '_p4all_promo_free_product_ids';
	// Optional delivery / payment restrictions. Empty array = « no
	// restriction » (any delivery, any payment method is allowed).
	// Merchant convention agreed with the shop owner : ticking nothing
	// means the code works whatever the customer picked, so a generic
	// « 10 % off » doesn't force the merchant to walk every delivery
	// checkbox by hand.
	public const META_DELIVERY_IDS         = '_p4all_promo_delivery_ids';
	public const META_PAYMENT_METHODS      = '_p4all_promo_payment_methods';

	/**
	 * Normalise a customer-entered code to the canonical stored form
	 * (uppercase, trimmed, non-word chars kept as-is so a merchant can
	 * still create « SUMMER-2026 » style codes).
	 */
	public static function normalize_code( string $code ) : string {
		return strtoupper( trim( $code ) );
	}

	public static function code( int $id ) : string {
		return (string) get_post_meta( $id, self::META_CODE, true );
	}

	public static function is_enabled( int $id ) : bool {
		// Absent meta on a brand-new draft = disabled ; the merchant must
		// tick the toggle explicitly. Prevents a half-configured code
		// from applying as soon as the post is saved.
		return (int) get_post_meta( $id, self::META_ENABLED, true ) === 1;
	}

	public static function discount_type( int $id ) : string {
		$t = (string) get_post_meta( $id, self::META_DISCOUNT_TYPE, true );
		return in_array( $t, self::TYPES, true ) ? $t : self::TYPE_FIXED;
	}

	public static function discount_value( int $id ) : float {
		return (float) get_post_meta( $id, self::META_DISCOUNT_VALUE, true );
	}

	public static function start_at( int $id ) : string {
		return (string) get_post_meta( $id, self::META_START_AT, true );
	}

	public static function end_at( int $id ) : string {
		return (string) get_post_meta( $id, self::META_END_AT, true );
	}

	public static function min_spend( int $id ) : float {
		$raw = get_post_meta( $id, self::META_MIN_SPEND, true );
		return $raw === '' ? 0.0 : (float) $raw;
	}

	public static function max_spend( int $id ) : float {
		$raw = get_post_meta( $id, self::META_MAX_SPEND, true );
		return $raw === '' ? 0.0 : (float) $raw;
	}

	public static function usage_limit( int $id ) : int {
		$raw = get_post_meta( $id, self::META_USAGE_LIMIT, true );
		return $raw === '' ? 0 : (int) $raw;
	}

	public static function usage_limit_per_email( int $id ) : int {
		$raw = get_post_meta( $id, self::META_USAGE_LIMIT_PER_MAIL, true );
		return $raw === '' ? 0 : (int) $raw;
	}

	/**
	 * List of form post IDs the merchant ticked in the metabox. Empty
	 * list = code doesn't apply anywhere (matches the strict UX agreed
	 * with the merchant : only the ticked forms allow the code).
	 *
	 * @return int[]
	 */
	public static function form_ids( int $id ) : array {
		$raw = get_post_meta( $id, self::META_FORM_IDS, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $v ) {
			$v = (int) $v;
			if ( $v > 0 ) { $out[] = $v; }
		}
		return array_values( array_unique( $out ) );
	}

	public static function applies_to_form( int $promo_id, int $form_id ) : bool {
		if ( $form_id <= 0 ) { return false; }
		return in_array( $form_id, self::form_ids( $promo_id ), true );
	}

	/**
	 * Delivery methods this code is allowed on. Empty stored value =
	 * merchant convention « no restriction » (works on any delivery).
	 *
	 * @return int[]
	 */
	public static function delivery_ids( int $id ) : array {
		$raw = get_post_meta( $id, self::META_DELIVERY_IDS, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $v ) {
			$v = (int) $v;
			if ( $v > 0 ) { $out[] = $v; }
		}
		return array_values( array_unique( $out ) );
	}

	public static function applies_to_delivery( int $promo_id, int $delivery_id ) : bool {
		$allowed = self::delivery_ids( $promo_id );
		if ( empty( $allowed ) ) { return true; } // no restriction
		if ( $delivery_id <= 0 )  { return false; }
		return in_array( $delivery_id, $allowed, true );
	}

	/**
	 * Payment method keys this code is allowed with (e.g. « twint_auto »,
	 * « stripe », merchant-defined manual keys). Empty stored value =
	 * « no restriction » (any method works).
	 *
	 * @return string[]
	 */
	public static function payment_methods( int $id ) : array {
		$raw = get_post_meta( $id, self::META_PAYMENT_METHODS, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $v ) {
			$v = sanitize_key( (string) $v );
			if ( $v !== '' ) { $out[] = $v; }
		}
		return array_values( array_unique( $out ) );
	}

	public static function applies_to_payment( int $promo_id, string $method ) : bool {
		$allowed = self::payment_methods( $promo_id );
		if ( empty( $allowed ) ) { return true; } // no restriction
		$method  = sanitize_key( $method );
		if ( $method === '' )    { return false; }
		return in_array( $method, $allowed, true );
	}

	/**
	 * List of product post IDs the merchant picked to give away when
	 * this code applies. Empty for non-TYPE_FREE_PRODUCT codes and for
	 * a merchant who hasn't picked anything yet.
	 *
	 * @return int[]
	 */
	public static function free_product_ids( int $id ) : array {
		$raw = get_post_meta( $id, self::META_FREE_PRODUCT_IDS, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( $raw as $v ) {
			$v = (int) $v;
			if ( $v > 0 ) { $out[] = $v; }
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Subset of {@see free_product_ids()} filtered against runtime
	 * availability : hidden products and out-of-stock products are
	 * dropped so the customer never gets promised a gift the shop
	 * can't fulfill. Same filter runs both on the AJAX response
	 * (customer preview) and in Frontend\Submission (order creation)
	 * so the two paths agree on what actually ships.
	 *
	 * @return int[]
	 */
	public static function available_free_product_ids( int $promo_id ) : array {
		$out = [];
		foreach ( self::free_product_ids( $promo_id ) as $pid ) {
			if ( get_post_status( $pid ) !== 'publish' ) { continue; }
			if ( class_exists( '\\Pay4All\\Form\\Domain\\Product' ) ) {
				if ( \Pay4All\Form\Domain\Product::is_hidden( $pid ) )       { continue; }
				if ( \Pay4All\Form\Domain\Product::is_out_of_stock( $pid ) ) { continue; }
			}
			$out[] = $pid;
		}
		return $out;
	}

	/**
	 * Look up a promo post by its canonical code. Only enabled AND
	 * published posts qualify - drafts / trashed codes never resolve.
	 * Returns 0 when nothing matches.
	 */
	public static function find_by_code( string $code ) : int {
		$code = self::normalize_code( $code );
		if ( $code === '' ) { return 0; }
		$q = new \WP_Query( [
			'post_type'      => PostTypes::PROMO,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-shot lookup, not repeated.
			'meta_key'       => self::META_CODE,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'meta_value'     => $code,
			'no_found_rows'  => true,
			'cache_results'  => false,
		] );
		return ! empty( $q->posts ) ? (int) $q->posts[0] : 0;
	}

	/**
	 * True when at least one enabled + published promo has this form in
	 * its allow-list. Used by the frontend Shortcode to decide whether to
	 * render the « code promo » input at all (no visible input on forms
	 * with no active code = zero UX friction for merchants who don't use
	 * the feature).
	 */
	public static function has_active_promo_for_form( int $form_id ) : bool {
		if ( $form_id <= 0 ) { return false; }
		// Cheap query : IDs only, look up the FORM_IDS meta AND the
		// ENABLED meta at once so we don't paginate through every code.
		$q = new \WP_Query( [
			'post_type'      => PostTypes::PROMO,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'cache_results'  => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-shot admin gate per form render ; a shop with 3-4 codes has 3-4 rows scanned, not a hot loop.
			'meta_query'     => [
				[
					'key'   => self::META_ENABLED,
					'value' => '1',
				],
			],
		] );
		$has = false;
		foreach ( (array) $q->posts as $pid ) {
			if ( self::applies_to_form( (int) $pid, $form_id ) ) { $has = true; break; }
		}
		// Companion plugins (Pay4All Pro's GiftCardPromoBridge) can force
		// the input on when the customer would otherwise have no way to
		// redeem a legitimate voucher — typically when the merchant sells
		// only gift cards on this form and hasn't defined any promo CPT.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- plugin-family public filter.
		return (bool) apply_filters( 'p4all_has_active_promo_for_form', $has, $form_id );
	}

	/**
	 * Full validation of a customer-entered code against a cart context.
	 * Callable both from the real-time AJAX endpoint (Frontend\PromoAjax)
	 * and from the final order submission (Frontend\Submission) so the
	 * two paths agree on every rule.
	 *
	 * `email` may be empty when the customer hasn't filled the field yet
	 * (AJAX path called before form submission) - the per-email cap check
	 * is then skipped and re-run at submission time when the email is
	 * known.
	 *
	 * On success, the returned promo_id + discount details are the source
	 * of truth for {@see compute_discount()} - the caller must NOT trust
	 * whatever discount value the browser sent.
	 *
	 * `delivery_id` / `payment_method` may be empty when the customer
	 * hasn't reached the summary step yet (very early AJAX). The
	 * corresponding restriction check is then skipped ; Submission
	 * re-runs the full validation with the final values before it
	 * writes the order.
	 *
	 * @return array{
	 *   ok:bool,
	 *   error?:string,
	 *   promo_id?:int,
	 *   code?:string,
	 *   discount_type?:string,
	 *   discount_value?:float
	 * }
	 */
	public static function validate_for_cart( string $code, int $form_id, string $email, float $subtotal, int $delivery_id = 0, string $payment_method = '' ) : array {
		$code = self::normalize_code( $code );
		if ( $code === '' ) {
			return [ 'ok' => false, 'error' => __( 'Please enter a promo code.', 'pay4all-form' ) ];
		}

		$promo_id = self::find_by_code( $code );
		if ( $promo_id <= 0 || ! self::is_enabled( $promo_id ) ) {
			return [ 'ok' => false, 'error' => __( 'Promo code invalid or expired.', 'pay4all-form' ) ];
		}

		if ( ! self::applies_to_form( $promo_id, $form_id ) ) {
			return [ 'ok' => false, 'error' => __( 'Promo code invalid or expired.', 'pay4all-form' ) ];
		}

		// Delivery-mode restriction. Skipped when the customer hasn't
		// picked a delivery yet (AJAX called too early) - the check
		// re-runs at Submission with the final id. When the code lists
		// specific deliveries and the customer picked one outside the
		// list, we surface an explicit message so they know they need to
		// switch delivery (rather than a generic « invalid » that would
		// send them looking for a typo).
		if ( $delivery_id > 0 && ! self::applies_to_delivery( $promo_id, $delivery_id ) ) {
			return [ 'ok' => false, 'error' => __( 'This code does not apply to the selected delivery method.', 'pay4all-form' ) ];
		}

		// Same logic for payment methods.
		if ( $payment_method !== '' && ! self::applies_to_payment( $promo_id, $payment_method ) ) {
			return [ 'ok' => false, 'error' => __( 'This code does not apply to the selected payment method.', 'pay4all-form' ) ];
		}

		// Validity window - inclusive on both ends. Merchant enters plain
		// YYYY-MM-DD dates ; the check compares against the site's local
		// « today ». Empty ends mean « no bound ».
		$today = current_time( 'Y-m-d' );
		$start = self::start_at( $promo_id );
		$end   = self::end_at( $promo_id );
		if ( $start !== '' && $today < $start ) {
			return [ 'ok' => false, 'error' => __( 'Promo code not yet active.', 'pay4all-form' ) ];
		}
		if ( $end !== '' && $today > $end ) {
			return [ 'ok' => false, 'error' => __( 'Promo code has expired.', 'pay4all-form' ) ];
		}

		// Spend bounds - compared against the product subtotal only,
		// never the shipping. Zero means « no bound ».
		$min = self::min_spend( $promo_id );
		$max = self::max_spend( $promo_id );
		if ( $min > 0 && $subtotal + 0.0001 < $min ) {
			return [ 'ok' => false, 'error' => sprintf(
				/* translators: %s = formatted minimum spend (currency-formatted by the caller when needed) */
				__( 'Minimum spend of %s required to use this code.', 'pay4all-form' ),
				\Pay4All\Form\Services\Currency::format( $min )
			) ];
		}
		if ( $max > 0 && $subtotal - 0.0001 > $max ) {
			return [ 'ok' => false, 'error' => sprintf(
				/* translators: %s = formatted maximum spend */
				__( 'This code applies to orders up to %s.', 'pay4all-form' ),
				\Pay4All\Form\Services\Currency::format( $max )
			) ];
		}

		// Total usage cap - hit by every created order regardless of
		// payment status (agreed rule : cancelled orders still count).
		$total_cap = self::usage_limit( $promo_id );
		if ( $total_cap > 0 && PromoUsage::count_for_promo( $promo_id ) >= $total_cap ) {
			return [ 'ok' => false, 'error' => __( 'This promo code has reached its usage limit.', 'pay4all-form' ) ];
		}

		// Per-email cap - skipped when the customer hasn't entered an
		// email yet (AJAX called on subtotal change before the field is
		// filled). Server-side Submission re-runs the check with the
		// final email.
		$email = strtolower( trim( $email ) );
		if ( $email !== '' && is_email( $email ) ) {
			$per_mail_cap = self::usage_limit_per_email( $promo_id );
			if ( $per_mail_cap > 0 && PromoUsage::count_for_email( $promo_id, $email ) >= $per_mail_cap ) {
				return [ 'ok' => false, 'error' => __( 'You have already used this code the allowed number of times.', 'pay4all-form' ) ];
			}
		}

		// Free-product codes require at least one still-available gift
		// (published + not hidden + not out of stock). A merchant who
		// picked 3 products and let 3 of them run out shouldn't hand out
		// a « valid » code that promises nothing.
		if ( self::discount_type( $promo_id ) === self::TYPE_FREE_PRODUCT ) {
			$available = self::available_free_product_ids( $promo_id );
			if ( empty( $available ) ) {
				return [ 'ok' => false, 'error' => __( 'The gift for this code is currently out of stock.', 'pay4all-form' ) ];
			}
		}

		return [
			'ok'             => true,
			'promo_id'       => $promo_id,
			'code'           => self::code( $promo_id ),
			'discount_type'  => self::discount_type( $promo_id ),
			'discount_value' => self::discount_value( $promo_id ),
		];
	}

	/**
	 * Compute the actual discount amount for a validated code. Returns
	 * a positive float ; the caller subtracts it from the total.
	 *
	 *   - fixed    : discount = min( value, subtotal ). Cap prevents a
	 *                negative line when the voucher exceeds the cart.
	 *   - percent  : discount = subtotal * value / 100. Capped at the
	 *                subtotal too (defensive - a merchant who types 150%
	 *                shouldn't hand out cashback).
	 *   - free_ship: discount = current delivery price. The customer
	 *                still pays the products at full price.
	 */
	public static function compute_discount( string $type, float $value, float $subtotal, float $delivery_price ) : float {
		switch ( $type ) {
			case self::TYPE_FREE_SHIPPING:
				return max( 0.0, $delivery_price );
			case self::TYPE_PERCENT:
				$disc = round( $subtotal * ( $value / 100 ), 4 );
				return max( 0.0, min( $disc, $subtotal ) );
			case self::TYPE_FREE_PRODUCT:
				// Free-product codes don't reduce the money total ; the
				// gift lines are appended by Submission at price 0. The
				// AJAX response still reports a positive value in
				// `gift_total` for the summary badge.
				return 0.0;
			case self::TYPE_FIXED:
			default:
				return max( 0.0, min( $value, $subtotal ) );
		}
	}

	/**
	 * Human-readable summary of a discount config. Used on the promo
	 * list column, on the admin order screen and on the customer-facing
	 * « Code applied » badge. Formats the amount / percent via the
	 * merchant's currency + locale so a Swiss shop reads « 10.00 CHF »
	 * where a French one reads « 10,00 EUR ».
	 */
	public static function display_discount_label( string $type, float $value ) : string {
		switch ( $type ) {
			case self::TYPE_FREE_SHIPPING:
				return __( 'Free shipping', 'pay4all-form' );
			case self::TYPE_FREE_PRODUCT:
				return __( 'Free product', 'pay4all-form' );
			case self::TYPE_PERCENT:
				$pretty = rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' );
				return sprintf(
					/* translators: %s = percentage number (e.g. « 10 » or « 12.5 ») */
					__( '%s%% off', 'pay4all-form' ),
					$pretty
				);
			case self::TYPE_FIXED:
			default:
				return sprintf(
					/* translators: %s = formatted currency amount */
					__( '%s off', 'pay4all-form' ),
					\Pay4All\Form\Services\Currency::format( $value )
				);
		}
	}
}
