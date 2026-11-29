<?php
/**
 * Plugin Name: SpicyHOF Quick Quantity Stepper
 * Description: Interactive quick-quantity stepper for product cards (Add to cart -> [ - 1 + ]).
 * Version: 1.1.0
 * Author: Antigravity
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Get map of product IDs to their current quantity in WooCommerce cart.
 *
 * @return array
 */
function spicyhof_get_cart_quantities_map() {
    if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
        return array();
    }

    $map = array();
    foreach ( WC()->cart->get_cart() as $cart_item ) {
        $pid = absint( $cart_item['product_id'] );
        $qty = absint( $cart_item['quantity'] );
        if ( $pid > 0 ) {
            $map[ $pid ] = isset( $map[ $pid ] ) ? $map[ $pid ] + $qty : $qty;
        }
    }

    return $map;
}

/**
 * AJAX endpoint to set exact quantity of a product in cart.
 * If quantity is 0, removes the item.
 */
add_action( 'wp_ajax_spicyhof_set_cart_qty', 'spicyhof_ajax_set_cart_qty' );
add_action( 'wp_ajax_nopriv_spicyhof_set_cart_qty', 'spicyhof_ajax_set_cart_qty' );
function spicyhof_ajax_set_cart_qty() {
    $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( $_POST['nonce'] ) : '';
    $valid_nonce = wp_verify_nonce( $nonce, 'spicyhof_stepper_nonce' );

    if ( is_user_logged_in() && ! $valid_nonce ) {
        wp_send_json_error( array( 'message' => 'Invalid security token' ) );
    }

    if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
        wp_send_json_error( array( 'message' => 'WooCommerce cart unavailable' ) );
    }

    $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
    $new_qty    = isset( $_POST['quantity'] ) ? max( 0, intval( $_POST['quantity'] ) ) : 0;

    if ( ! $product_id ) {
        wp_send_json_error( array( 'message' => 'Invalid product ID' ) );
    }

    $cart = WC()->cart;
    $found_key = '';

    foreach ( $cart->get_cart() as $key => $item ) {
        if ( absint( $item['product_id'] ) === $product_id ) {
            $found_key = $key;
            break;
        }
    }

    if ( $new_qty <= 0 ) {
        if ( $found_key ) {
            $cart->remove_cart_item( $found_key );
        }
    } else {
        if ( $found_key ) {
            $cart->set_quantity( $found_key, $new_qty, true );
        } else {
            $cart->add_to_cart( $product_id, $new_qty );
        }
    }

    $cart->calculate_totals();

    // Collect fragments for header cart update
    $fragments  = apply_filters( 'woocommerce_add_to_cart_fragments', array() );
    $cart_count = $cart->get_cart_contents_count();
    $cart_total = $cart->get_cart_total();

    wp_send_json_success( array(
        'product_id' => $product_id,
        'quantity'   => $new_qty,
        'cart_count' => $cart_count,
        'cart_total' => $cart_total,
        'fragments'  => $fragments,
        'cart_items' => spicyhof_get_cart_quantities_map(),
    ) );
}

/**
 * Enqueue Quantity Stepper CSS & JS.
 */
add_action( 'wp_enqueue_scripts', 'spicyhof_enqueue_quantity_stepper_assets', 35 );
function spicyhof_enqueue_quantity_stepper_assets() {
    if ( is_admin() ) {
        return;
    }

    $js_path  = WPMU_PLUGIN_DIR . '/assets/quantity-stepper.js';
    $css_path = WPMU_PLUGIN_DIR . '/assets/quantity-stepper.css';

    $js_ver  = file_exists( $js_path ) ? filemtime( $js_path ) : '1.1.0';
    $css_ver = file_exists( $css_path ) ? filemtime( $css_path ) : '1.1.0';

    wp_enqueue_style(
        'spicyhof-quantity-stepper',
        content_url( 'mu-plugins/assets/quantity-stepper.css' ),
        array(),
        $css_ver
    );

    wp_enqueue_script(
        'spicyhof-quantity-stepper',
        content_url( 'mu-plugins/assets/quantity-stepper.js' ),
        array( 'jquery' ),
        $js_ver,
        true
    );

    wp_localize_script(
        'spicyhof-quantity-stepper',
        'spicyhof_stepper_params',
        array(
            'ajax_url'   => admin_url( 'admin-ajax.php' ),
            'nonce'      => wp_create_nonce( 'spicyhof_stepper_nonce' ),
            'cart_items' => spicyhof_get_cart_quantities_map(),
        )
    );
}
