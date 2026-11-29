<?php
namespace Pay4All\Form\Frontend;

use Pay4All\Form\Domain\PromoCode;
use Pay4All\Form\Services\Currency;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * AJAX endpoint that validates a customer-entered promo code against
 * the current cart context and returns the discount amount + a
 * human-readable label the frontend can drop into the totals table.
 *
 * The server owns the discount calculation - form.js only trusts what
 * this endpoint returns, never a value posted by the browser.
 * Frontend\Submission re-runs the same {@see PromoCode::validate_for_cart}
 * check at final order creation so a stale response can't survive.
 */
final class PromoAjax {

	public const ACTION = 'p4all_form_apply_promo';

	public static function register() : void {
		add_action( 'wp_ajax_'        . self::ACTION, [ self::class, 'handle' ] );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, [ self::class, 'handle' ] );
	}

	public static function handle() : void {
		$form_id = isset( $_POST['p4all_form_id'] ) ? (int) $_POST['p4all_form_id'] : 0;
		$nonce   = isset( $_POST['p4all_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['p4all_nonce'] ) ) : '';

		// Reuse the same nonce the main form submission checks - one
		// nonce per form is enough (the customer can only reach the
		// endpoint from a rendered form and both flows must match).
		if ( $form_id <= 0 || ! wp_verify_nonce( $nonce, 'p4all_form_submit_' . $form_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Session expired. Please reload the page.', 'pay4all-form' ) ], 400 );
		}

		// Sanitize BEFORE casting to float so the sniffer sees a
		// sanitize call on the same expression as the $_POST read.
		// The (float) cast alone doesn't count as sanitization for
		// wp.org Plugin Check even though the resulting value is safe.
		$code_in     = isset( $_POST['p4all_promo_code'] )      ? sanitize_text_field( wp_unslash( (string) $_POST['p4all_promo_code'] ) )      : '';
		$subtotal    = isset( $_POST['p4all_subtotal'] )        ? (float) sanitize_text_field( wp_unslash( (string) $_POST['p4all_subtotal'] ) )        : 0.0;
		$delivery    = isset( $_POST['p4all_delivery_price'] )  ? (float) sanitize_text_field( wp_unslash( (string) $_POST['p4all_delivery_price'] ) )  : 0.0;
		$email       = isset( $_POST['p4all_email'] )           ? sanitize_email( wp_unslash( (string) $_POST['p4all_email'] ) )                : '';
		// Optional gates - the customer may have picked a delivery /
		// payment already (summary step) or not (earlier retry). When
		// unknown, the corresponding restriction check is deferred to
		// Submission with the final values.
		$delivery_id = isset( $_POST['p4all_delivery_id'] )     ? (int) $_POST['p4all_delivery_id']                                             : 0;
		$payment_key = isset( $_POST['p4all_payment_method'] )  ? sanitize_key( wp_unslash( (string) $_POST['p4all_payment_method'] ) )         : '';

		$check = PromoCode::validate_for_cart( $code_in, $form_id, $email, $subtotal, $delivery_id, $payment_key );
		/**
		 * Filter : lets a companion plugin overwrite the validation result
		 * BEFORE the endpoint returns to the browser. Pay4All Pro hooks it
		 * to recognise gift-card codes and return a virtual promo with the
		 * card's remaining balance (clamped to the cart subtotal). The
		 * filter runs regardless of whether validate_for_cart succeeded so
		 * a gift-card code that clashes with a real promo slug still gets
		 * the gift-card path (Pro decides the priority).
		 *
		 * @param array<string,mixed> $check      Current validation result.
		 * @param string              $code_in    Raw code the customer typed.
		 * @param array<string,mixed> $context    Cart context (form_id, email, subtotal, …).
		 */
		$check = (array) apply_filters( 'p4all_promo_validate_result', $check, $code_in, [ // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			'form_id'        => $form_id,
			'email'          => $email,
			'subtotal'       => $subtotal,
			'delivery'       => $delivery,
			'delivery_id'    => $delivery_id,
			'payment_method' => $payment_key,
		] );
		if ( empty( $check['ok'] ) ) {
			wp_send_json_error( [ 'message' => (string) ( $check['error'] ?? __( 'Promo code invalid or expired.', 'pay4all-form' ) ) ], 400 );
		}

		$discount = PromoCode::compute_discount(
			(string) $check['discount_type'],
			(float)  $check['discount_value'],
			$subtotal,
			$delivery
		);

		// Free-product codes carry a discount_amount of 0 (the gift
		// lines are appended at price 0 by Submission, so the customer's
		// money total is untouched). We still want to preview the gift
		// in the summary, so we build a `gift_products` payload here.
		$gift_products = [];
		$gift_total    = 0.0;
		if ( (string) $check['discount_type'] === PromoCode::TYPE_FREE_PRODUCT ) {
			foreach ( PromoCode::available_free_product_ids( (int) $check['promo_id'] ) as $pid ) {
				$price = (float) \Pay4All\Form\Domain\Product::price( (int) $pid );
				$gift_products[] = [
					'id'      => (int) $pid,
					'title'   => (string) \Pay4All\Form\Domain\Product::display_title( (int) $pid ),
					'price'   => $price,
					'price_f' => Currency::format( $price ),
				];
				$gift_total += $price;
			}
		}

		// Reject only when NEITHER a monetary discount NOR a gift kicks
		// in - e.g. free_shipping on a cart with no picked delivery yet.
		if ( $discount <= 0 && empty( $gift_products ) ) {
			wp_send_json_error( [ 'message' => __( 'This code has no effect on the current cart.', 'pay4all-form' ) ], 400 );
		}

		$response = [
			'code'              => (string) $check['code'],
			'discount_type'     => (string) $check['discount_type'],
			'discount_value'    => (float)  $check['discount_value'],
			'discount_amount'   => round( $discount, 4 ),
			'discount_amount_f' => Currency::format( $discount ),
			'gift_products'     => $gift_products,
			'gift_total'        => round( $gift_total, 4 ),
			'gift_total_f'      => Currency::format( $gift_total ),
			'label'             => PromoCode::display_discount_label( (string) $check['discount_type'], (float) $check['discount_value'] ),
			'message'           => __( 'Promo code applied.', 'pay4all-form' ),
		];
		/**
		 * Filter : lets a companion plugin rewrite the AJAX response payload
		 * before it hits the browser. Pay4All Pro uses this to swap the
		 * « Promo code applied » message for « Gift card used - X remaining »
		 * when the code turned out to be a gift-card redemption.
		 *
		 * @param array<string,mixed> $response  Payload about to be json-encoded.
		 * @param array<string,mixed> $check     Validated promo/giftcard snapshot.
		 * @param array<string,mixed> $context   Cart context (subtotal, delivery, ...).
		 */
		$response = (array) apply_filters( 'p4all_promo_apply_response', $response, $check, [ // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			'subtotal' => $subtotal,
			'delivery' => $delivery,
		] );
		wp_send_json_success( $response );
	}
}
