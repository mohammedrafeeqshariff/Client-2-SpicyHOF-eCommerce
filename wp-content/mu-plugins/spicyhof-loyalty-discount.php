<?php
/**
 * Plugin Name: SpicyHOF - 10x 100 CHF Loyalty Discount
 * Description: Tracks qualifying paid orders (>= 100 CHF product subtotal) per customer up to 10 in user meta and automatically applies a 20 CHF discount on the 11th order (>= 20 CHF product subtotal).
 * Version: 1.0.0
 * Author: SpicyHOF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SPICYHOF_LOYALTY_META_COUNT', '_spicyhof_loyalty_100_count' );
define( 'SPICYHOF_LOYALTY_ORDER_COUNTED', '_spicyhof_loyalty_counted' );
define( 'SPICYHOF_LOYALTY_ORDER_REDEEMED', '_spicyhof_loyalty_redeemed' );
define( 'SPICYHOF_LOYALTY_QUALIFY_MIN', 100.00 );
define( 'SPICYHOF_LOYALTY_REWARD_MIN_CART', 20.00 );
define( 'SPICYHOF_LOYALTY_REWARD_AMOUNT', 20.00 );
define( 'SPICYHOF_LOYALTY_TARGET_ORDERS', 10 );

/**
 * Get customer's current qualifying point count.
 */
function spicyhof_loyalty_get_user_count( $user_id, $fresh = false ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return 0;
	}
	if ( $fresh ) {
		wp_cache_delete( $user_id, 'user_meta' );
	}
	return max( 0, (int) get_user_meta( $user_id, SPICYHOF_LOYALTY_META_COUNT, true ) );
}

/**
 * Compute post-coupon tax-inclusive product total in current WC()->cart (shipping excluded).
 */
function spicyhof_loyalty_get_cart_net_product_total( $cart = null ) {
	$cart = $cart instanceof WC_Cart ? $cart : ( function_exists( 'WC' ) ? WC()->cart : null );
	if ( ! $cart ) {
		return 0.00;
	}

	$net = (float) $cart->get_subtotal()
		+ (float) $cart->get_subtotal_tax()
		- (float) $cart->get_discount_total()
		- (float) $cart->get_discount_tax();

	return round( max( 0.0, $net ), 2 );
}

/**
 * Return loyalty discount amount (20.00 or 0.00) for current logged-in net product cart total.
 */
function spicyhof_loyalty_cart_discount_amount( $cart_subtotal = null ) {
	if ( ! is_user_logged_in() ) {
		return 0.00;
	}

	if ( null === $cart_subtotal ) {
		$cart_subtotal = spicyhof_loyalty_get_cart_net_product_total();
	}

	$cart_subtotal = round( (float) $cart_subtotal, 2 );
	if ( $cart_subtotal < SPICYHOF_LOYALTY_REWARD_MIN_CART ) {
		return 0.00;
	}

	if ( spicyhof_loyalty_get_user_count( get_current_user_id() ) < SPICYHOF_LOYALTY_TARGET_ORDERS ) {
		return 0.00;
	}

	return SPICYHOF_LOYALTY_REWARD_AMOUNT;
}

/**
 * Compute post-coupon tax-inclusive product total of a WC_Order (shipping & fee items excluded).
 */
function spicyhof_loyalty_get_order_product_total( $order ) {
	if ( ! $order instanceof WC_Order ) {
		return 0.00;
	}

	$sum = 0.0;
	foreach ( $order->get_items() as $item ) {
		if ( method_exists( $item, 'get_total' ) ) {
			$sum += (float) $item->get_total();
			$sum += method_exists( $item, 'get_total_tax' ) ? (float) $item->get_total_tax() : 0.0;
		}
	}

	return round( max( 0.0, $sum ), 2 );
}

/**
 * Automatically apply -20.00 CHF fee on eligible 11th/21st/31st... order (Blocks & Classic).
 */
add_action( 'woocommerce_cart_calculate_fees', 'spicyhof_loyalty_apply_cart_fee', 20 );
function spicyhof_loyalty_apply_cart_fee( $cart ) {
	if ( ! $cart instanceof WC_Cart ) {
		return;
	}
	if ( is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}

	$net_total = spicyhof_loyalty_get_cart_net_product_total( $cart );
	$discount  = spicyhof_loyalty_cart_discount_amount( $net_total );
	if ( $discount <= 0.0 ) {
		return;
	}

	$cart->add_fee( __( 'Loyalty Reward (20 CHF Discount)', 'spicyhof' ), -$discount, false );
}

/**
 * Return matching negative loyalty reward fee items on a WC_Order (supports current & legacy label).
 */
function spicyhof_loyalty_get_order_reward_fees( $order ) {
	if ( ! $order instanceof WC_Order ) {
		return array();
	}
	$labels = array(
		__( 'Loyalty Reward (20 CHF Discount)', 'spicyhof' ),
		__( 'Loyalty Reward (11th Order Discount)', 'spicyhof' ),
	);
	$matches = array();
	foreach ( $order->get_fees() as $fee ) {
		if ( in_array( $fee->get_name(), $labels, true ) && (float) $fee->get_total() < 0 ) {
			$matches[] = $fee;
		}
	}
	return $matches;
}

/**
 * Check whether an order includes our negative Loyalty Reward fee.
 */
function spicyhof_loyalty_order_has_reward_fee( $order ) {
	return ! empty( spicyhof_loyalty_get_order_reward_fees( $order ) );
}

/**
 * Reserve/consume 10-order reward immediately when checkout order is created (prevents concurrent double-redeem).
 */
add_action( 'woocommerce_checkout_order_created', 'spicyhof_loyalty_mark_order_redeemed', 20 );
add_action( 'woocommerce_store_api_checkout_order_processed', 'spicyhof_loyalty_mark_order_redeemed', 20 );
function spicyhof_loyalty_mark_order_redeemed( $order ) {
	if ( ! $order instanceof WC_Order ) {
		$order = wc_get_order( $order );
	}
	if ( ! $order instanceof WC_Order ) {
		return;
	}

	$user_id = absint( $order->get_customer_id() );
	if ( ! $user_id || 'yes' === $order->get_meta( SPICYHOF_LOYALTY_ORDER_REDEEMED ) ) {
		return;
	}

	$reward_fees = spicyhof_loyalty_get_order_reward_fees( $order );
	if ( empty( $reward_fees ) ) {
		return;
	}

	$count = spicyhof_loyalty_get_user_count( $user_id, true );
	if ( $count < SPICYHOF_LOYALTY_TARGET_ORDERS ) {
		// Race condition or stale cart fee on unpaid order: strip unauthorized fee before payment capture.
		if ( ! $order->is_paid() ) {
			foreach ( $reward_fees as $fee ) {
				$order->remove_item( $fee->get_id() );
			}
			$order->calculate_totals();
			$order->add_order_note( __( 'Loyalty reward was already redeemed; discount fee removed before payment.', 'spicyhof' ) );
			$order->save();
		}
		return;
	}

	update_user_meta( $user_id, SPICYHOF_LOYALTY_META_COUNT, max( 0, $count - SPICYHOF_LOYALTY_TARGET_ORDERS ) );
	$order->update_meta_data( SPICYHOF_LOYALTY_ORDER_REDEEMED, 'yes' );
	$order->save_meta_data();
}

/**
 * Increment qualifying counter on paid orders (>= 100.00 CHF post-coupon product total, excluding shipping).
 */
add_action( 'woocommerce_payment_complete', 'spicyhof_loyalty_count_paid_order', 20 );
add_action( 'woocommerce_order_status_processing', 'spicyhof_loyalty_count_paid_order', 20 );
add_action( 'woocommerce_order_status_completed', 'spicyhof_loyalty_count_paid_order', 20 );
function spicyhof_loyalty_count_paid_order( $order_id ) {
	$order = $order_id instanceof WC_Order ? $order_id : wc_get_order( $order_id );
	if ( ! $order instanceof WC_Order ) {
		return;
	}

	$user_id = absint( $order->get_customer_id() );
	if ( ! $user_id ) {
		return;
	}

	// Ensure redeemed 11th/21st/31st rewards reset before evaluating whether this order starts the next cycle.
	spicyhof_loyalty_mark_order_redeemed( $order );

	// Never double-count the same paid order (a redeemed 11th/21st/31st order >= 100 CHF counts as #1 of next cycle).
	if ( 'yes' === $order->get_meta( SPICYHOF_LOYALTY_ORDER_COUNTED ) ) {
		return;
	}

	$product_total = spicyhof_loyalty_get_order_product_total( $order );
	if ( $product_total < SPICYHOF_LOYALTY_QUALIFY_MIN ) {
		return;
	}

	$count = spicyhof_loyalty_get_user_count( $user_id, true );
	update_user_meta( $user_id, SPICYHOF_LOYALTY_META_COUNT, $count + 1 );
	$order->update_meta_data( SPICYHOF_LOYALTY_ORDER_COUNTED, 'yes' );
	$order->save_meta_data();
}

/**
 * Roll back qualifying credit and restore redeemed 10-order reward if order is cancelled, failed, or fully refunded.
 */
add_action( 'woocommerce_order_status_cancelled', 'spicyhof_loyalty_rollback_order', 20 );
add_action( 'woocommerce_order_status_failed', 'spicyhof_loyalty_rollback_order', 20 );
add_action( 'woocommerce_order_status_refunded', 'spicyhof_loyalty_rollback_order', 20 );
function spicyhof_loyalty_rollback_order( $order_id ) {
	$order = $order_id instanceof WC_Order ? $order_id : wc_get_order( $order_id );
	if ( ! $order instanceof WC_Order || ! $order->has_status( array( 'cancelled', 'failed', 'refunded' ) ) ) {
		return;
	}

	$user_id = absint( $order->get_customer_id() );
	if ( ! $user_id ) {
		return;
	}

	$dirty = false;

	if ( 'yes' === $order->get_meta( SPICYHOF_LOYALTY_ORDER_COUNTED ) ) {
		$count = spicyhof_loyalty_get_user_count( $user_id, true );
		update_user_meta( $user_id, SPICYHOF_LOYALTY_META_COUNT, max( 0, $count - 1 ) );
		$order->delete_meta_data( SPICYHOF_LOYALTY_ORDER_COUNTED );
		$dirty = true;
	}

	// Clear REDEEMED meta immediately so multiple cancel/refund status events cannot restore twice.
	if ( 'yes' === $order->get_meta( SPICYHOF_LOYALTY_ORDER_REDEEMED ) ) {
		$order->delete_meta_data( SPICYHOF_LOYALTY_ORDER_REDEEMED );
		$dirty = true;
		if ( spicyhof_loyalty_order_has_reward_fee( $order ) ) {
			$count = spicyhof_loyalty_get_user_count( $user_id, true );
			update_user_meta( $user_id, SPICYHOF_LOYALTY_META_COUNT, $count + SPICYHOF_LOYALTY_TARGET_ORDERS );
		}
	}

	if ( $dirty ) {
		$order->save_meta_data();
	}
}

/**
 * Enqueue live loyalty streak reminder on Cart & Checkout pages for logged-in users only.
 */
add_action( 'wp_enqueue_scripts', 'spicyhof_enqueue_loyalty_reminder_assets', 32 );
function spicyhof_enqueue_loyalty_reminder_assets() {
	if ( is_admin() || ! is_user_logged_in() ) {
		return;
	}

	$is_checkout_page = function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url();
	$is_cart_page     = function_exists( 'is_cart' ) && is_cart();
	if ( ! $is_checkout_page && ! $is_cart_page ) {
		return;
	}

	$css_path = WPMU_PLUGIN_DIR . '/assets/loyalty-reminder.css';
	$js_path  = WPMU_PLUGIN_DIR . '/assets/loyalty-reminder.js';

	if ( file_exists( $css_path ) ) {
		wp_enqueue_style(
			'spicyhof-loyalty-reminder',
			content_url( 'mu-plugins/assets/loyalty-reminder.css' ),
			array(),
			filemtime( $css_path )
		);
	}

	if ( file_exists( $js_path ) ) {
		$count = spicyhof_loyalty_get_user_count( get_current_user_id() );
		wp_enqueue_script(
			'spicyhof-loyalty-reminder',
			content_url( 'mu-plugins/assets/loyalty-reminder.js' ),
			array( 'wp-data' ),
			filemtime( $js_path ),
			true
		);
		wp_add_inline_script(
			'spicyhof-loyalty-reminder',
			'window.spicyhofLoyaltyConfig = ' . wp_json_encode(
				array(
					'count'       => $count,
					'target'      => SPICYHOF_LOYALTY_TARGET_ORDERS,
					'qualifyMin'  => SPICYHOF_LOYALTY_QUALIFY_MIN,
					'rewardMin'   => SPICYHOF_LOYALTY_REWARD_MIN_CART,
					'rewardAmt'   => SPICYHOF_LOYALTY_REWARD_AMOUNT,
					'initialSub'  => function_exists( 'spicyhof_loyalty_get_cart_net_product_total' ) ? spicyhof_loyalty_get_cart_net_product_total() : 0.0,
				)
			) . ';',
			'before'
		);
	}
}
