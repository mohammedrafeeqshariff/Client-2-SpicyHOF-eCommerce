<?php
/**
 * Plugin Name: SpicyHOF - Out-of-Stock Product Segregation
 * Description: Segregates out-of-stock products on category pages (in-stock first, out-of-stock last), excludes out-of-stock products from Shop archive, and styles out-of-stock cards.
 * Version: 1.0.1
 * Author: SpicyHOF
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * 1. Enqueue frontend segregation styles.
 */
add_action( 'wp_enqueue_scripts', 'spicyhof_enqueue_stock_segregation_styles' );
function spicyhof_enqueue_stock_segregation_styles() {
    if ( is_admin() ) {
        return;
    }

    $css_url  = content_url( 'mu-plugins/assets/stock-segregation.css' );
    $css_path = WPMU_PLUGIN_DIR . '/assets/stock-segregation.css';
    $version  = file_exists( $css_path ) ? filemtime( $css_path ) : '1.0.3';

    wp_enqueue_style(
        'spicyhof-stock-segregation',
        $css_url,
        array(),
        $version
    );
}

/**
 * 2. Shop / All Products Archive: Exclude out-of-stock products.
 *
 * Applies strictly to the main Shop archive query (is_shop()).
 * Recalculates found_posts and pagination automatically via product_visibility taxonomy.
 * Does NOT affect category archives, product tags, search, or admin queries.
 */
add_action( 'woocommerce_product_query', 'spicyhof_exclude_outofstock_from_shop', 25 );
function spicyhof_exclude_outofstock_from_shop( $q ) {
    if ( is_admin() || ! $q->is_main_query() ) {
        return;
    }

    // Do not interfere with search queries
    if ( $q->is_search() ) {
        return;
    }

    // Target the Shop archive exclusively (not category, tag, or custom taxonomy archives)
    if ( is_shop() && ! is_product_category() && ! is_product_tag() && ! is_product_taxonomy() ) {
        $tax_query = (array) $q->get( 'tax_query' );
        $tax_query[] = array(
            'taxonomy' => 'product_visibility',
            'field'    => 'name',
            'terms'    => 'outofstock',
            'operator' => 'NOT IN',
        );
        $q->set( 'tax_query', $tax_query );
    }
}

/**
 * 3. Category & Search Archives: In-stock products first, out-of-stock products last.
 *
 * Prepends stock status priority to the ORDER BY clause.
 * Preserves user-selected secondary sorting (popularity, price, date, rating, menu_order, relevance).
 * Joins wp_wc_product_meta_lookup if not already present.
 */
add_filter( 'posts_clauses', 'spicyhof_sort_instock_first_on_categories', 100, 2 );
function spicyhof_sort_instock_first_on_categories( $clauses, $query ) {
    if ( is_admin() || ! $query->is_main_query() ) {
        return $clauses;
    }

    $is_product_search = $query->is_search() && ( 'product' === $query->get( 'post_type' ) || ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) );
    $is_category_archive = is_product_category() || $query->is_tax( 'product_cat' );

    // Apply on product category archives and product search queries
    if ( $is_category_archive || $is_product_search ) {
        global $wpdb;

        // Ensure wc_product_meta_lookup is joined
        if ( false === strpos( $clauses['join'], 'wc_product_meta_lookup' ) ) {
            $clauses['join'] .= " LEFT JOIN {$wpdb->prefix}wc_product_meta_lookup wc_product_meta_lookup ON {$wpdb->posts}.ID = wc_product_meta_lookup.product_id ";
        }

        // Out-of-stock items (1) sort after in-stock items (0)
        $stock_order = " (wc_product_meta_lookup.stock_status = 'outofstock') ASC ";

        $current_orderby = trim( $clauses['orderby'] );
        if ( empty( $current_orderby ) ) {
            $clauses['orderby'] = $stock_order;
        } else {
            $clauses['orderby'] = $stock_order . ', ' . $current_orderby;
        }
    }

    return $clauses;
}

/**
 * 4. Product Card: Replace Add to Cart / Read More with a non-clickable "Out of Stock" label.
 *
 * Strictly limited to out-of-stock product cards in loops.
 * In-stock products retain their functional buttons.
 */
add_filter( 'woocommerce_loop_add_to_cart_link', 'spicyhof_replace_outofstock_loop_button', 25, 3 );
function spicyhof_replace_outofstock_loop_button( $html, $product, $args ) {
    if ( ! $product || $product->is_in_stock() ) {
        return $html;
    }

    return sprintf(
        '<span class="button wp-element-button out-of-stock-label disabled" aria-disabled="true">%s</span>',
        esc_html__( 'Out of Stock', 'woocommerce' )
    );
}

/**
 * 5. Ensure global page banner transparency on all pages.
 */
add_action( 'wp_head', 'spicyhof_force_transparent_page_banner', 9999 );
function spicyhof_force_transparent_page_banner() {
    echo '<style id="spicyhof-transparent-banner">
    .page-head, .page-header, .woocommerce-products-header, .inner-banner-wrap, .inner-banner-wrap .breadcrumb-wrap, body .page-head, body.archive .page-head, body.search .page-head, body.search-results .page-head, body.woocommerce-page .page-head, body.woocommerce-cart .page-head {
        background-color: transparent !important;
        background: none !important;
        background-image: none !important;
        border: none !important;
        box-shadow: none !important;
    }
    </style>';
}
