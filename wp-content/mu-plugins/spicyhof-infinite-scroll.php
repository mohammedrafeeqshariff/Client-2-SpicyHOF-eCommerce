<?php
/**
 * Plugin Name: SpicyHOF Infinite Scroll & Catalog Batching
 * Description: Enables infinite scrolling and optimized batch sizes across WooCommerce shop, category, and search archives.
 * Version: 1.0.0
 * Author: SpicyHOF
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * 1. Set generous product batch size so single screen displays full rows of products.
 * Returns 30 products per page (6 full rows of 5 on desktop).
 */
add_filter( 'loop_shop_per_page', 'spicyhof_optimize_products_per_page', 999 );
function spicyhof_optimize_products_per_page( $cols ) {
    if ( is_admin() || is_front_page() ) {
        return $cols;
    }
    return 30;
}

/**
 * 1b. Display 5 columns across WooCommerce shop, category, taxonomy, and product search archives.
 */
add_filter( 'loop_shop_columns', 'spicyhof_archive_loop_columns', 99 );
function spicyhof_archive_loop_columns( $cols ) {
    if ( is_admin() ) {
        return $cols;
    }
    $is_listing = ( function_exists( 'is_shop' ) && is_shop() )
        || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() )
        || ( is_search() && ( 'product' === get_query_var( 'post_type' ) || ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) ) );

    return $is_listing ? 5 : $cols;
}

/**
 * 2. Enqueue Infinite Scroll script and styles on WooCommerce product archives.
 */
add_action( 'wp_enqueue_scripts', 'spicyhof_enqueue_infinite_scroll_assets', 30 );
function spicyhof_enqueue_infinite_scroll_assets() {
    if ( is_admin() ) {
        return;
    }

    $is_product_archive = ( function_exists( 'is_shop' ) && is_shop() )
        || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() )
        || ( is_search() && ( 'product' === get_query_var( 'post_type' ) || ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) ) );

    if ( ! $is_product_archive ) {
        return;
    }

    $js_path  = WPMU_PLUGIN_DIR . '/assets/infinite-scroll.js';
    $css_path = WPMU_PLUGIN_DIR . '/assets/infinite-scroll.css';

    $js_ver  = file_exists( $js_path ) ? filemtime( $js_path ) : '1.0.0';
    $css_ver = file_exists( $css_path ) ? filemtime( $css_path ) : '1.0.0';

    wp_enqueue_style(
        'spicyhof-infinite-scroll',
        content_url( 'mu-plugins/assets/infinite-scroll.css' ),
        array(),
        $css_ver
    );

    wp_enqueue_script(
        'spicyhof-infinite-scroll',
        content_url( 'mu-plugins/assets/infinite-scroll.js' ),
        array(),
        $js_ver,
        true
    );

    wp_localize_script(
        'spicyhof-infinite-scroll',
        'spicyhof_infinite_params',
        array(
            'loading_text' => __( 'Loading more groceries...', 'woocommerce' ),
            'end_text'     => __( 'You have reached the end of the catalog', 'woocommerce' ),
            'retry_text'   => __( 'Failed to load more products. Tap to retry', 'woocommerce' ),
        )
    );
}
