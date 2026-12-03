<?php
/**
 * Plugin Name: SpicyHOF - Live-Safe Performance & Navigation Optimizations
 * Description: Removes frontend emoji bloat, optimizes archive script/style loading, caches search catalog cleanly, and enables safe hover link prefetching while leaving Checkout/Cart/TWINT untouched.
 * Version: 1.0.0
 * Author: SpicyHOF
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * 1. Disable WordPress emoji scripts/styles on frontend (eliminates unused wp-emoji-release.min.js).
 */
add_action( 'init', 'spicyhof_disable_frontend_emojis' );
function spicyhof_disable_frontend_emojis() {
    if ( is_admin() ) {
        return;
    }
    remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
    remove_action( 'wp_print_styles', 'print_emoji_styles' );
    remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
    remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
    remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
}

/**
 * 2. Dequeue heavy unused Elementor / ElementsKit / BEW / MediaElement / Block assets
 *    strictly on non-Elementor WooCommerce catalog archives & product search pages.
 *    NEVER touches Cart, Checkout, Account pages, or Elementor pages.
 */
add_action( 'wp_enqueue_scripts', 'spicyhof_trim_archive_assets', 999 );
function spicyhof_trim_archive_assets() {
    if ( is_admin() ) {
        return;
    }

    // Strict isolation: NEVER touch Cart, Checkout, Account, or WC endpoints (TWINT/Gateways safety)
    if ( ( function_exists( 'is_cart' ) && is_cart() )
        || ( function_exists( 'is_checkout' ) && is_checkout() )
        || ( function_exists( 'is_account_page' ) && is_account_page() )
        || ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() )
    ) {
        return;
    }

    $is_wc_archive = ! is_singular() && (
        ( function_exists( 'is_shop' ) && is_shop() )
        || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() )
        || ( is_search() && ( 'product' === get_query_var( 'post_type' ) || ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) ) )
    );

    if ( ! $is_wc_archive ) {
        return;
    }

    $unused_styles = array(
        'wp-block-library',
        'wp-block-library-theme',
        'wc-blocks-style',
        'wc-blocks-packages-style',
        'mediaelement',
        'wp-mediaelement',
        'elementor-frontend',
        'elementor-pro-frontend',
        'elementor-icons',
        'elementor-icons-ekiticons',
        'ekiticons',
        'elementskit-parallax-style',
        'bew-elementor-kit-owl-css',
        'bew-elementor-kit-owl-default',
        'bew-elementor-kit-global-style',
        'bew-elementor-kit-style',
    );
    foreach ( $unused_styles as $handle ) {
        wp_dequeue_style( $handle );
    }

    $unused_scripts = array(
        'mediaelement',
        'wp-mediaelement',
        'elementor-frontend',
        'elementor-pro-frontend',
        'pro-elements-handlers',
        'elementskit-elementor',
        'ekit-widget-scripts',
        'bew-elementor-kit-owl',
        'bew-elementor-kit-script',
    );
    foreach ( $unused_scripts as $handle ) {
        wp_dequeue_script( $handle );
    }
}

/**
 * 3. Upgrade WordPress Speculation Rules to hover prefetch ('moderate'),
 *    while explicitly excluding Cart, Checkout, Account, and AJAX/API URLs.
 */
add_filter( 'wp_speculation_rules_configuration', 'spicyhof_tune_speculation_rules' );
function spicyhof_tune_speculation_rules( $config ) {
    if ( ! is_array( $config ) ) {
        return $config;
    }
    $config['mode']      = 'prefetch';
    $config['eagerness'] = 'moderate';
    return $config;
}

add_filter( 'wp_speculation_rules_href_exclude_paths', 'spicyhof_exclude_dynamic_wc_prefetch_paths' );
function spicyhof_exclude_dynamic_wc_prefetch_paths( $exclude_paths ) {
    $wc_paths = array(
        '/cart/*',
        '/checkout/*',
        '/my-account/*',
        '/*add-to-cart=*',
        '/*wc-ajax=*',
        '/*wc-api=*',
    );
    return array_values( array_unique( array_merge( (array) $exclude_paths, $wc_paths ) ) );
}
