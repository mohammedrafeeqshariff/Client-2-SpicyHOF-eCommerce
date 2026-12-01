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

    // Generate refreshed mini-cart HTML exactly like WooCommerce core get_refreshed_fragments()
    ob_start();
    woocommerce_mini_cart();
    $mini_cart_html = ob_get_clean();

    // Build standard WooCommerce fragments including the mini-cart content
    $fragments = apply_filters(
        'woocommerce_add_to_cart_fragments',
        array(
            'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart_html . '</div>',
        )
    );

    $cart_hash  = $cart->get_cart_hash();
    $cart_count = $cart->get_cart_contents_count();
    $cart_total = $cart->get_cart_total();

    wp_send_json_success( array(
        'product_id' => $product_id,
        'quantity'   => $new_qty,
        'cart_count' => $cart_count,
        'cart_total' => $cart_total,
        'cart_hash'  => $cart_hash,
        'fragments'  => $fragments,
        'cart_items' => spicyhof_get_cart_quantities_map(),
    ) );
}

/**
 * Override theme's hello_shoppable_header_cart to pre-render mini-cart contents
 * on server side, eliminating initial empty state and loading lag.
 */
if ( ! function_exists( 'hello_shoppable_header_cart' ) ) {
    function hello_shoppable_header_cart() {
        wp_enqueue_script( 'wc-cart-fragments' );
        ?>
            <div class="header-cart">
                <div class="header-cart-block">
                    <div class="header-cart-inner">
                        <?php if ( function_exists( 'hello_shoppable_cart_link' ) ) { hello_shoppable_cart_link(); } ?>
                        <?php if ( ! ( function_exists( 'is_cart' ) && is_cart() ) && ! ( function_exists( 'is_checkout' ) && is_checkout() ) ) { ?>
                            <ul class="site-header-cart menu list-unstyled m-0">
                                <li>
                                    <div class="widget woocommerce widget_shopping_cart">
                                        <div class="widget_shopping_cart_content">
                                            <?php if ( function_exists( 'woocommerce_mini_cart' ) ) { woocommerce_mini_cart(); } ?>
                                        </div>
                                    </div>
                                </li>
                            </ul>
                        <?php } ?>
                    </div>
                </div>
            </div>
        <?php
    }
}

/**
 * Prevent broken tracking scripts (Reddit, Snapchat, Facebook) from crashing button click handlers.
 */
add_action( 'wp_head', 'spicyhof_tracking_fallback_stubs', 1 );
function spicyhof_tracking_fallback_stubs() {
    echo '<script>window.rdt=window.rdt||function(){};window.snaptr=window.snaptr||function(){};window.fbq=window.fbq||function(){};</script>' . "\n";
}

/**
 * Append cart quantities map fragment to WooCommerce refreshed fragments.
 */
add_filter( 'woocommerce_add_to_cart_fragments', 'spicyhof_add_cart_data_to_fragments', 99 );
function spicyhof_add_cart_data_to_fragments( $fragments ) {
    $cart_map = spicyhof_get_cart_quantities_map();
    $fragments['#spicy-cart-data'] = '<script id="spicy-cart-data" type="application/json">' . wp_json_encode( $cart_map ) . '</script>';

    // Fix theme fragment selector mismatch (theme registers a.cart-icon but markup uses a.icon-cart)
    ob_start();
    if ( function_exists( 'hello_shoppable_cart_link' ) ) {
        hello_shoppable_cart_link();
    }
    $cart_link = ob_get_clean();
    if ( $cart_link ) {
        $fragments['a.icon-cart'] = $cart_link;
    }

    return $fragments;
}

/**
 * Output initial cart quantities data in footer.
 */
add_action( 'wp_footer', 'spicyhof_output_initial_cart_data', 20 );
function spicyhof_output_initial_cart_data() {
    $cart_map = spicyhof_get_cart_quantities_map();
    echo '<script id="spicy-cart-data" type="application/json">' . wp_json_encode( $cart_map ) . '</script>';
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
