<?php
/**
 * Plugin Name: SpicyHOF Quick Quantity Stepper
 * Description: Interactive quick-quantity stepper for product cards (Add to cart -> [ - 1 + ]) with serialized WC-AJAX batching and optimistic updates.
 * Version: 1.2.0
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
 * Shared cart fragment & response builder (renders mini-cart & header link once).
 */
function spicyhof_build_cart_sync_response() {
    $cart       = WC()->cart;
    $cart_map   = spicyhof_get_cart_quantities_map();
    $cart_count = $cart->get_cart_contents_count();
    $cart_total = $cart->get_cart_total();
    $cart_hash  = $cart->get_cart_hash();

    ob_start();
    woocommerce_mini_cart();
    $mini_cart_html = ob_get_clean();

    $cart_link = '';
    if ( function_exists( 'hello_shoppable_cart_link' ) ) {
        ob_start();
        hello_shoppable_cart_link();
        $cart_link = ob_get_clean();
    }

    $fragments = array(
        'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart_html . '</div>',
        '#spicy-cart-data'                 => '<script id="spicy-cart-data" type="application/json">' . wp_json_encode( $cart_map ) . '</script>',
    );
    if ( $cart_link ) {
        $fragments['a.icon-cart'] = $cart_link;
    }

    // Allow third-party plugins to attach their own fragments without re-running our map/link work
    remove_filter( 'woocommerce_add_to_cart_fragments', 'spicyhof_add_cart_data_to_fragments', 99 );
    $fragments = apply_filters( 'woocommerce_add_to_cart_fragments', $fragments );
    add_filter( 'woocommerce_add_to_cart_fragments', 'spicyhof_add_cart_data_to_fragments', 99 );

    return array(
        'cart_count' => $cart_count,
        'cart_total' => $cart_total,
        'cart_hash'  => $cart_hash,
        'fragments'  => $fragments,
        'cart_items' => $cart_map,
    );
}

/**
 * Lightweight WC-AJAX endpoint to apply batched cart quantity updates in one request.
 * Endpoint: /?wc-ajax=spicyhof_batch_cart_qty
 */
add_action( 'wc_ajax_spicyhof_batch_cart_qty', 'spicyhof_wc_ajax_batch_cart_qty' );
add_action( 'wc_ajax_nopriv_spicyhof_batch_cart_qty', 'spicyhof_wc_ajax_batch_cart_qty' );
add_action( 'wp_ajax_spicyhof_set_cart_qty', 'spicyhof_wc_ajax_batch_cart_qty' );
add_action( 'wp_ajax_nopriv_spicyhof_set_cart_qty', 'spicyhof_wc_ajax_batch_cart_qty' );

function spicyhof_wc_ajax_batch_cart_qty() {
    nocache_headers();

    $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
    if ( is_user_logged_in() && ! wp_verify_nonce( $nonce, 'spicyhof_stepper_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
    }

    if ( function_exists( 'wc_load_cart' ) && ( ! function_exists( 'WC' ) || null === WC()->cart ) ) {
        wc_load_cart();
    }

    if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
        wp_send_json_error( array( 'message' => 'WooCommerce cart unavailable' ), 500 );
    }

    // Support batched { items: JSON }, { remove_keys: JSON }, and legacy single { product_id, quantity }
    $updates = array();
    if ( isset( $_POST['items'] ) ) {
        $decoded = json_decode( wp_unslash( $_POST['items'] ), true );
        if ( is_array( $decoded ) ) {
            foreach ( $decoded as $pid => $qty ) {
                $pid = absint( $pid );
                if ( $pid > 0 ) {
                    $updates[ $pid ] = max( 0, intval( $qty ) );
                }
            }
        }
    } elseif ( isset( $_POST['product_id'] ) ) {
        $pid = absint( $_POST['product_id'] );
        if ( $pid > 0 ) {
            $updates[ $pid ] = isset( $_POST['quantity'] ) ? max( 0, intval( $_POST['quantity'] ) ) : 0;
        }
    }

    $remove_keys = array();
    if ( isset( $_POST['remove_keys'] ) ) {
        $decoded_keys = json_decode( wp_unslash( $_POST['remove_keys'] ), true );
        if ( is_array( $decoded_keys ) ) {
            foreach ( $decoded_keys as $rk ) {
                $clean_rk = sanitize_text_field( (string) $rk );
                if ( '' !== $clean_rk ) {
                    $remove_keys[] = $clean_rk;
                }
            }
        }
    }

    if ( empty( $updates ) && empty( $remove_keys ) ) {
        wp_send_json_error( array( 'message' => 'No cart items provided' ), 400 );
    }

    if ( WC()->session && method_exists( WC()->session, 'set_customer_session_cookie' ) && ! WC()->session->has_session() ) {
        WC()->session->set_customer_session_cookie( true );
    }

    $cart = WC()->cart;

    // Remove explicit mini-cart line keys first (supports variable & simple products cleanly)
    foreach ( $remove_keys as $rk ) {
        if ( $cart->get_cart_item( $rk ) ) {
            $cart->remove_cart_item( $rk );
        }
    }

    // Index existing cart keys by product_id (supports merging duplicate simple items cleanly)
    $existing_keys = array();
    foreach ( $cart->get_cart() as $key => $item ) {
        $pid = absint( $item['product_id'] );
        if ( $pid > 0 ) {
            $existing_keys[ $pid ][] = $key;
        }
    }

    foreach ( $updates as $product_id => $new_qty ) {
        $keys = isset( $existing_keys[ $product_id ] ) ? $existing_keys[ $product_id ] : array();

        if ( $new_qty <= 0 ) {
            foreach ( $keys as $k ) {
                $cart->remove_cart_item( $k );
            }
        } elseif ( ! empty( $keys ) ) {
            // Update primary line item without recalculating totals until batch completes
            $primary_key = array_shift( $keys );
            foreach ( $keys as $extra_key ) {
                $cart->remove_cart_item( $extra_key );
            }
            $cart->set_quantity( $primary_key, $new_qty, false );
        } else {
            $product = wc_get_product( $product_id );
            if ( $product && $product->is_purchasable() && $product->is_in_stock() ) {
                $cart->add_to_cart( $product_id, $new_qty );
            }
        }
    }

    $cart->calculate_totals();
    if ( method_exists( $cart, 'maybe_set_cart_cookies' ) ) {
        $cart->maybe_set_cart_cookies();
    }
    if ( WC()->session && method_exists( WC()->session, 'save_data' ) ) {
        WC()->session->save_data();
    }

    wp_send_json_success( spicyhof_build_cart_sync_response() );
}

/**
 * Override theme's hello_shoppable_header_cart to pre-render mini-cart contents
 * on server side, eliminating initial empty state and loading lag.
 */
if ( ! function_exists( 'hello_shoppable_header_cart' ) ) {
    function hello_shoppable_header_cart() {
        // Only run wc-cart-fragments AJAX on load when user has active cart cookie / logged-in / non-empty cart
        $has_cart_activity = is_user_logged_in()
            || ! empty( $_COOKIE['woocommerce_items_in_cart'] )
            || ( function_exists( 'WC' ) && WC()->cart && ! WC()->cart->is_empty() );
        if ( $has_cart_activity ) {
            wp_enqueue_script( 'wc-cart-fragments' );
        }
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
    if ( empty( $fragments['a.icon-cart'] ) && function_exists( 'hello_shoppable_cart_link' ) ) {
        ob_start();
        hello_shoppable_cart_link();
        $cart_link = ob_get_clean();
        if ( $cart_link ) {
            $fragments['a.icon-cart'] = $cart_link;
        }
    }

    return $fragments;
}

/**
 * Output initial cart quantities data in footer (outside checkout for TWINT/gateway isolation).
 */
add_action( 'wp_footer', 'spicyhof_output_initial_cart_data', 20 );
function spicyhof_output_initial_cart_data() {
    if ( function_exists( 'is_checkout' ) && is_checkout() ) {
        return;
    }
    $cart_map = spicyhof_get_cart_quantities_map();
    echo '<script id="spicy-cart-data" type="application/json">' . wp_json_encode( $cart_map ) . '</script>';
}

/**
 * Enqueue Quantity Stepper CSS & JS (isolated from Checkout so TWINT & payment gateways are untouched).
 */
add_action( 'wp_enqueue_scripts', 'spicyhof_enqueue_quantity_stepper_assets', 35 );
function spicyhof_enqueue_quantity_stepper_assets() {
    if ( is_admin() || ( function_exists( 'is_checkout' ) && is_checkout() ) ) {
        return;
    }

    $js_path  = WPMU_PLUGIN_DIR . '/assets/quantity-stepper.js';
    $css_path = WPMU_PLUGIN_DIR . '/assets/quantity-stepper.css';

    $js_ver  = file_exists( $js_path ) ? filemtime( $js_path ) : '1.2.0';
    $css_ver = file_exists( $css_path ) ? filemtime( $css_path ) : '1.2.0';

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

    $wc_ajax_url = class_exists( 'WC_AJAX' )
        ? WC_AJAX::get_endpoint( 'spicyhof_batch_cart_qty' )
        : add_query_arg( 'wc-ajax', 'spicyhof_batch_cart_qty', home_url( '/' ) );

    wp_localize_script(
        'spicyhof-quantity-stepper',
        'spicyhof_stepper_params',
        array(
            'wc_ajax_url' => $wc_ajax_url,
            'ajax_url'    => admin_url( 'admin-ajax.php' ),
            'nonce'       => wp_create_nonce( 'spicyhof_stepper_nonce' ),
            'cart_items'  => spicyhof_get_cart_quantities_map(),
        )
    );
}
