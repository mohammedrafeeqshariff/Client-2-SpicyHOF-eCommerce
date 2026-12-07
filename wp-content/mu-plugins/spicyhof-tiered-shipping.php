<?php
/**
 * Plugin Name: SpicyHOF - Tiered Delivery & Pickup Calculation
 * Description: Calculates delivery fees by order value regardless of address (CHF 0-49.99 => 9.90, CHF 50-74.99 => 6.90, CHF 75+ => Free) and keeps Pickup free.
 * Version: 1.0.0
 * Author: SpicyHOF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Do not withhold delivery rates waiting for full shipping address, hide paid rates when free applies, and suppress shipping debug notices.
 */
add_filter( 'pre_option_woocommerce_shipping_cost_requires_address', function () {
	return 'no';
} );

add_filter( 'pre_option_woocommerce_shipping_hide_rates_when_free', function () {
	return 'yes';
} );

add_filter( 'pre_option_woocommerce_shipping_debug_mode', function () {
	return 'no';
} );

/**
 * Default empty destination country to store base country (CH) and version packages so stale pre-deploy session rates refresh.
 */
add_filter( 'woocommerce_cart_shipping_packages', 'spicyhof_prepare_shipping_packages', 10 );
function spicyhof_prepare_shipping_packages( $packages ) {
	$base_country = '';
	if ( function_exists( 'wc_get_base_location' ) ) {
		$base         = wc_get_base_location();
		$base_country = ! empty( $base['country'] ) ? $base['country'] : 'CH';
	}
	if ( '' === $base_country ) {
		$base_country = 'CH';
	}

	foreach ( $packages as $idx => $package ) {
		if ( empty( $package['destination']['country'] ) ) {
			$packages[ $idx ]['destination']['country'] = $base_country;
		}
		// Ensure rate cache depends on current tiered calculation version & active loyalty discount.
		$packages[ $idx ]['spicyhof_tier_ver']         = '1.0.2';
		$packages[ $idx ]['spicyhof_loyalty_discount'] = function_exists( 'spicyhof_loyalty_cart_discount_amount' )
			? spicyhof_loyalty_cart_discount_amount()
			: 0.0;
	}

	return $packages;
}

/**
 * Compute post-coupon tax-inclusive order value after any active loyalty discount for a shipping package.
 */
function spicyhof_get_package_order_value( $package = array() ) {
	if ( function_exists( 'WC' ) && WC()->cart ) {
		$net_total = function_exists( 'spicyhof_loyalty_get_cart_net_product_total' )
			? spicyhof_loyalty_get_cart_net_product_total( WC()->cart )
			: round( (float) WC()->cart->get_displayed_subtotal(), 2 );
		$discount = function_exists( 'spicyhof_loyalty_cart_discount_amount' )
			? spicyhof_loyalty_cart_discount_amount( $net_total )
			: 0.0;
		return round( max( 0.0, $net_total - $discount ), 2 );
	}

	$sum = 0.0;
	if ( ! empty( $package['contents'] ) && is_array( $package['contents'] ) ) {
		foreach ( $package['contents'] as $item ) {
			$sum += isset( $item['line_total'] ) ? (float) $item['line_total'] : ( isset( $item['line_subtotal'] ) ? (float) $item['line_subtotal'] : 0.0 );
			$sum += isset( $item['line_tax'] ) ? (float) $item['line_tax'] : ( isset( $item['line_subtotal_tax'] ) ? (float) $item['line_subtotal_tax'] : 0.0 );
		}
	}

	$sum      = round( $sum, 2 );
	$discount = function_exists( 'spicyhof_loyalty_cart_discount_amount' )
		? spicyhof_loyalty_cart_discount_amount( $sum )
		: 0.0;

	return round( max( 0.0, $sum - $discount ), 2 );
}

/**
 * Target customer-facing (tax-inclusive) delivery fee for an order value.
 *  - CHF 0.00  - CHF 49.99 : CHF 9.90
 *  - CHF 50.00 - CHF 74.99 : CHF 6.90
 *  - CHF 75.00 and above   : CHF 0.00 (Free)
 */
function spicyhof_get_tiered_delivery_fee( $order_value ) {
	$order_value = round( (float) $order_value, 2 );
	if ( $order_value >= 75.00 ) {
		return 0.00;
	}
	if ( $order_value >= 50.00 ) {
		return 6.90;
	}
	return 9.90;
}

/**
 * Unlock Free Shipping at CHF 75.00+ (overrides DB threshold e.g. 76).
 */
add_filter( 'woocommerce_shipping_free_shipping_is_available', 'spicyhof_free_shipping_threshold_75', 50, 3 );
function spicyhof_free_shipping_threshold_75( $is_available, $package, $method ) {
	return spicyhof_get_package_order_value( $package ) >= 75.00;
}

/**
 * Apply exact gross tiered fee (accounting for inclusive shipping VAT when taxable) and keep Pickup free.
 */
add_filter( 'woocommerce_package_rates', 'spicyhof_apply_tiered_shipping_rates', 50, 2 );
function spicyhof_apply_tiered_shipping_rates( $rates, $package ) {
	if ( empty( $rates ) || ! is_array( $rates ) ) {
		return $rates;
	}

	$order_value   = spicyhof_get_package_order_value( $package );
	$target_fee    = spicyhof_get_tiered_delivery_fee( $order_value );
	$is_free_tier  = ( $order_value >= 75.00 );
	$has_free_rate = false;

	foreach ( $rates as $rate ) {
		if ( $rate instanceof WC_Shipping_Rate && 'free_shipping' === $rate->get_method_id() ) {
			$has_free_rate = true;
			$rate->set_cost( '0' );
			$rate->set_taxes( array() );
		}
	}

	foreach ( $rates as $rate_id => $rate ) {
		if ( ! $rate instanceof WC_Shipping_Rate ) {
			continue;
		}

		$method_id = $rate->get_method_id();

		// Local Pickup / WooCommerce Pickup Location must always stay free.
		if ( in_array( $method_id, array( 'pickup_location', 'local_pickup' ), true ) ) {
			$rate->set_cost( '0' );
			$rate->set_taxes( array() );
			continue;
		}

		if ( 'flat_rate' === $method_id ) {
			// When >= CHF 75 and Free shipping rate exists, hide paid flat_rate option.
			if ( $is_free_tier && $has_free_rate ) {
				unset( $rates[ $rate_id ] );
				continue;
			}

			if ( $target_fee <= 0.0 ) {
				$rate->set_cost( '0' );
				$rate->set_taxes( array() );
				$rate->set_label( __( 'Free shipping', 'woocommerce' ) );
				continue;
			}

			// Compute net cost + shipping tax so displayed tax-inclusive delivery fee equals exact $target_fee.
			$taxes_exist = wc_tax_enabled() && 'taxable' === $rate->get_tax_status();
			$tax_rates   = $taxes_exist ? WC_Tax::get_shipping_tax_rates() : array();

			if ( ! empty( $tax_rates ) ) {
				$raw_taxes     = WC_Tax::calc_inclusive_tax( $target_fee, $tax_rates );
				$rounded_taxes = array();
				foreach ( $raw_taxes as $tax_rate_id => $amount ) {
					$rounded_taxes[ $tax_rate_id ] = round( (float) $amount, wc_get_price_decimals() );
				}
				$net_cost = round( $target_fee - array_sum( $rounded_taxes ), wc_get_price_decimals() );
				$rate->set_cost( wc_format_decimal( $net_cost, wc_get_price_decimals() ) );
				$rate->set_taxes( $rounded_taxes );
			} else {
				$rate->set_cost( wc_format_decimal( $target_fee, wc_get_price_decimals() ) );
				$rate->set_taxes( array() );
			}
		}
	}

	return $rates;
}

/**
 * Enqueue free-delivery reminder assets cleanly on Checkout and Cart pages.
 */
add_action( 'wp_enqueue_scripts', 'spicyhof_enqueue_checkout_shipping_reminder', 30 );
function spicyhof_enqueue_checkout_shipping_reminder() {
	if ( is_admin() ) {
		return;
	}

	$is_checkout_page = function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url();
	$is_cart_page     = function_exists( 'is_cart' ) && is_cart();
	if ( ! $is_checkout_page && ! $is_cart_page ) {
		return;
	}

	$css_path = WPMU_PLUGIN_DIR . '/assets/checkout-shipping-reminder.css';
	$js_path  = WPMU_PLUGIN_DIR . '/assets/checkout-shipping-reminder.js';

	if ( file_exists( $css_path ) ) {
		wp_enqueue_style(
			'spicyhof-checkout-shipping-reminder',
			content_url( 'mu-plugins/assets/checkout-shipping-reminder.css' ),
			array(),
			filemtime( $css_path )
		);
	}

	if ( file_exists( $js_path ) ) {
		wp_enqueue_script(
			'spicyhof-checkout-shipping-reminder',
			content_url( 'mu-plugins/assets/checkout-shipping-reminder.js' ),
			array( 'wp-data' ),
			filemtime( $js_path ),
			true
		);
		wp_add_inline_script(
			'spicyhof-checkout-shipping-reminder',
			'window.spicyhofShippingReminderConfig = ' . wp_json_encode( array( 'freeThreshold' => 75.00 ) ) . ';',
			'before'
		);
	}
}
