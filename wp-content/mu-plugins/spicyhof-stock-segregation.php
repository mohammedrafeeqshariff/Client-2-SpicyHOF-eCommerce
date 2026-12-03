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

/**
 * 6. Homepage: Exclude out-of-stock products & auto-replace pinned out-of-stock items.
 *
 * Covers all 3 homepage query engines (Pro Elements woocommerce-products, WC [products] shortcode,
 * and Bosa Elementor for WooCommerce widgets) at runtime without mutating DB/plugin files.
 * Replacement priority: Brand + Category -> Brand -> SKU prefix (+ Category) -> Category.
 */
function spicyhof_is_homepage_product_context() {
    if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
        return false;
    }

    return function_exists( 'is_front_page' ) && is_front_page();
}

/**
 * Bump product_query transient version whenever a product stock status changes or product saves.
 */
add_action( 'woocommerce_product_set_stock_status', 'spicyhof_bump_homepage_stock_cache_version' );
add_action( 'woocommerce_variation_set_stock_status', 'spicyhof_bump_homepage_stock_cache_version' );
add_action( 'woocommerce_update_product', 'spicyhof_bump_homepage_stock_cache_version' );
add_action( 'save_post_product', 'spicyhof_bump_homepage_stock_cache_version' );
function spicyhof_bump_homepage_stock_cache_version() {
    if ( class_exists( 'WC_Cache_Helper' ) ) {
        WC_Cache_Helper::get_transient_version( 'product_query', true );
    }
}

/**
 * Ensure tax_query excludes outofstock + exclude-from-catalog visibility terms.
 */
function spicyhof_add_instock_tax_query( $tax_query ) {
    if ( ! is_array( $tax_query ) ) {
        $tax_query = array();
    }

    foreach ( $tax_query as $clause ) {
        if (
            is_array( $clause ) &&
            isset( $clause['taxonomy'], $clause['terms'], $clause['operator'] ) &&
            'product_visibility' === $clause['taxonomy'] &&
            'NOT IN' === strtoupper( $clause['operator'] ) &&
            ( 'outofstock' === $clause['terms'] || ( is_array( $clause['terms'] ) && in_array( 'outofstock', $clause['terms'], true ) ) )
        ) {
            return $tax_query;
        }
    }

    if ( ! isset( $tax_query['relation'] ) ) {
        $tax_query['relation'] = 'AND';
    }

    $tax_query[] = array(
        'taxonomy' => 'product_visibility',
        'field'    => 'name',
        'terms'    => array( 'outofstock', 'exclude-from-catalog' ),
        'operator' => 'NOT IN',
    );

    return $tax_query;
}

/**
 * Find one published, catalog-visible, in-stock replacement for an out-of-stock product ID.
 * Priority:
 *  1) Same product_brand + specific product_cat
 *  2) Same product_brand
 *  3) Same SKU prefix + specific product_cat, then same SKU prefix
 *  4) Same specific product_cat
 *  5) Same broad/fallback product_cat
 */
function spicyhof_find_instock_replacement( $oos_id, array $used_ids ) {
    global $wpdb;

    $oos_id = absint( $oos_id );
    if ( ! $oos_id ) {
        return 0;
    }

    $lookup_table = $wpdb->prefix . 'wc_product_meta_lookup';
    $vis_ids      = function_exists( 'wc_get_product_visibility_term_ids' ) ? wc_get_product_visibility_term_ids() : array();
    $excl_tt_id   = isset( $vis_ids['exclude-from-catalog'] ) ? absint( $vis_ids['exclude-from-catalog'] ) : 0;

    $used_ids = array_values( array_unique( array_filter( array_map( 'absint', $used_ids ) ) ) );
    if ( empty( $used_ids ) ) {
        $used_ids = array( $oos_id );
    }
    $not_in_sql = implode( ',', $used_ids );

    $excl_sql = $excl_tt_id > 0
        ? " AND NOT EXISTS (
                SELECT 1 FROM {$wpdb->term_relationships} tr_vis
                WHERE tr_vis.object_id = p.ID AND tr_vis.term_taxonomy_id = {$excl_tt_id}
            )"
        : '';

    $run_candidate_query = function ( $extra_joins, $extra_where, $params = array() ) use ( $wpdb, $lookup_table, $not_in_sql, $excl_sql ) {
        $sql = "
            SELECT p.ID
            FROM {$wpdb->posts} p
            INNER JOIN `{$lookup_table}` lk ON lk.product_id = p.ID
            {$extra_joins}
            WHERE p.post_type = 'product'
              AND p.post_status = 'publish'
              AND lk.stock_status = 'instock'
              AND p.ID NOT IN ({$not_in_sql})
              {$excl_sql}
              {$extra_where}
            ORDER BY lk.total_sales DESC, p.menu_order ASC, p.ID DESC
            LIMIT 1
        ";
        if ( ! empty( $params ) ) {
            $sql = $wpdb->prepare( $sql, $params );
        }
        return absint( $wpdb->get_var( $sql ) );
    };

    $brand_ids = taxonomy_exists( 'product_brand' )
        ? wp_get_post_terms( $oos_id, 'product_brand', array( 'fields' => 'ids' ) )
        : array();
    $brand_ids = ( ! is_wp_error( $brand_ids ) && ! empty( $brand_ids ) ) ? array_map( 'absint', $brand_ids ) : array();

    $cat_terms = wp_get_post_terms( $oos_id, 'product_cat' );
    $specific_cat_ids = array();
    $broad_cat_ids    = array();
    if ( ! is_wp_error( $cat_terms ) && ! empty( $cat_terms ) ) {
        // Put child categories (parent > 0) before top-level categories.
        usort( $cat_terms, function ( $a, $b ) {
            return ( $b->parent > 0 ? 1 : 0 ) <=> ( $a->parent > 0 ? 1 : 0 );
        } );
        foreach ( $cat_terms as $term ) {
            $slug = strtolower( $term->slug );
            if ( in_array( $slug, array( 'uncategorized', 'new-arrivals', 'action-products' ), true ) ) {
                $broad_cat_ids[] = absint( $term->term_id );
            } else {
                $specific_cat_ids[] = absint( $term->term_id );
            }
        }
    }

    $cat_join_sql = function ( array $cat_ids, $alias = 'tt_cat', $tr_alias = 'tr_cat' ) use ( $wpdb ) {
        $in = implode( ',', array_map( 'absint', $cat_ids ) );
        return array(
            " INNER JOIN {$wpdb->term_relationships} {$tr_alias} ON {$tr_alias}.object_id = p.ID
              INNER JOIN {$wpdb->term_taxonomy} {$alias} ON {$alias}.term_taxonomy_id = {$tr_alias}.term_taxonomy_id AND {$alias}.taxonomy = 'product_cat' ",
            " AND {$alias}.term_id IN ({$in}) ",
        );
    };

    $brand_join_sql = function ( array $b_ids ) use ( $wpdb ) {
        $in = implode( ',', array_map( 'absint', $b_ids ) );
        return array(
            " INNER JOIN {$wpdb->term_relationships} tr_br ON tr_br.object_id = p.ID
              INNER JOIN {$wpdb->term_taxonomy} tt_br ON tt_br.term_taxonomy_id = tr_br.term_taxonomy_id AND tt_br.taxonomy = 'product_brand' ",
            " AND tt_br.term_id IN ({$in}) ",
        );
    };

    // 1. Same Brand + Same Specific Category.
    if ( ! empty( $brand_ids ) && ! empty( $specific_cat_ids ) ) {
        list( $bj, $bw ) = $brand_join_sql( $brand_ids );
        list( $cj, $cw ) = $cat_join_sql( $specific_cat_ids );
        $cand = $run_candidate_query( $bj . $cj, $bw . $cw );
        if ( $cand ) {
            return $cand;
        }
    }

    // 2. Same Brand.
    if ( ! empty( $brand_ids ) ) {
        list( $bj, $bw ) = $brand_join_sql( $brand_ids );
        $cand = $run_candidate_query( $bj, $bw );
        if ( $cand ) {
            return $cand;
        }
    }

    // 3. Same SKU prefix (+ Specific Category first, then prefix alone) via indexed LIKE.
    $sku = trim( (string) get_post_meta( $oos_id, '_sku', true ) );
    $sku_prefix = '';
    if ( $sku !== '' ) {
        if ( preg_match( '/^([a-zA-Z0-9]{2,}[-._])/', $sku, $m ) ) {
            $sku_prefix = $m[1];
        } else {
            $stripped = preg_replace( '/[-._]?\d+.*$/', '', $sku );
            if ( strlen( $stripped ) >= 2 ) {
                $sku_prefix = $stripped;
            }
        }
    }
    if ( $sku_prefix !== '' ) {
        $sku_like = $wpdb->esc_like( $sku_prefix ) . '%';
        if ( ! empty( $specific_cat_ids ) ) {
            list( $cj, $cw ) = $cat_join_sql( $specific_cat_ids );
            $cand = $run_candidate_query( $cj, $cw . ' AND lk.sku LIKE %s ', array( $sku_like ) );
            if ( $cand ) {
                return $cand;
            }
        }
        $cand = $run_candidate_query( '', ' AND lk.sku LIKE %s ', array( $sku_like ) );
        if ( $cand ) {
            return $cand;
        }
    }

    // 4. Same Specific Category (preferring deepest child categories first).
    foreach ( $specific_cat_ids as $single_cat_id ) {
        list( $cj, $cw ) = $cat_join_sql( array( $single_cat_id ) );
        $cand = $run_candidate_query( $cj, $cw );
        if ( $cand ) {
            return $cand;
        }
    }

    // 5. Fallback broad category.
    if ( ! empty( $broad_cat_ids ) ) {
        list( $cj, $cw ) = $cat_join_sql( $broad_cat_ids );
        $cand = $run_candidate_query( $cj, $cw );
        if ( $cand ) {
            return $cand;
        }
    }

    return 0;
}

/**
 * Resolve a pinned array of product IDs: keep in-stock published catalog-visible IDs,
 * replace any out-of-stock / unavailable IDs in-place without introducing duplicates.
 */
function spicyhof_resolve_pinned_homepage_ids( array $ids ) {
    global $wpdb;

    $ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
    if ( empty( $ids ) ) {
        return $ids;
    }

    $cache_version = class_exists( 'WC_Cache_Helper' ) ? WC_Cache_Helper::get_transient_version( 'product_query' ) : '1';
    $transient_key = 'spicyhof_home_swap_' . md5( wp_json_encode( $ids ) );
    $cached        = get_transient( $transient_key );
    if ( is_array( $cached ) && isset( $cached['v'], $cached['ids'] ) && $cached['v'] === $cache_version ) {
        return $cached['ids'];
    }

    $lookup_table = $wpdb->prefix . 'wc_product_meta_lookup';
    $in_sql       = implode( ',', $ids );
    $vis_ids      = function_exists( 'wc_get_product_visibility_term_ids' ) ? wc_get_product_visibility_term_ids() : array();
    $excl_tt_id   = isset( $vis_ids['exclude-from-catalog'] ) ? absint( $vis_ids['exclude-from-catalog'] ) : 0;
    $excl_sql     = $excl_tt_id > 0
        ? " AND NOT EXISTS (
                SELECT 1 FROM {$wpdb->term_relationships} tr_vis
                WHERE tr_vis.object_id = p.ID AND tr_vis.term_taxonomy_id = {$excl_tt_id}
            )"
        : '';

    $valid_instock = $wpdb->get_col(
        "SELECT p.ID
         FROM {$wpdb->posts} p
         INNER JOIN `{$lookup_table}` lk ON lk.product_id = p.ID
         WHERE p.ID IN ({$in_sql})
           AND p.post_type = 'product'
           AND p.post_status = 'publish'
           AND lk.stock_status = 'instock'
           {$excl_sql}"
    );
    $valid_map = array_flip( array_map( 'absint', (array) $valid_instock ) );

    $needs_swap = false;
    foreach ( $ids as $pid ) {
        if ( ! isset( $valid_map[ $pid ] ) ) {
            $needs_swap = true;
            break;
        }
    }

    if ( ! $needs_swap ) {
        set_transient( $transient_key, array( 'v' => $cache_version, 'ids' => $ids ), DAY_IN_SECONDS );
        return $ids;
    }

    $used_ids = $ids;
    $resolved = array();
    foreach ( $ids as $pid ) {
        if ( isset( $valid_map[ $pid ] ) ) {
            $resolved[] = $pid;
            continue;
        }
        $rep = spicyhof_find_instock_replacement( $pid, $used_ids );
        if ( $rep > 0 ) {
            $resolved[] = $rep;
            $used_ids[] = $rep;
        }
    }

    // Preserve empty fallback sentinel if every item was unreplaceable.
    if ( empty( $resolved ) ) {
        $resolved = array( 0 );
    }

    set_transient( $transient_key, array( 'v' => $cache_version, 'ids' => $resolved ), DAY_IN_SECONDS );
    return $resolved;
}

/**
 * 6a. WooCommerce Shortcode & Pro Elements Products widget hook (runs before transient hash).
 */
add_filter( 'woocommerce_shortcode_products_query', 'spicyhof_homepage_shortcode_stock_filter', 50, 3 );
function spicyhof_homepage_shortcode_stock_filter( $query_args, $attributes, $type ) {
    if ( ! spicyhof_is_homepage_product_context() ) {
        return $query_args;
    }

    $query_args['_spicyhof_home_resolved'] = true;
    $query_args['tax_query'] = spicyhof_add_instock_tax_query( $query_args['tax_query'] ?? array() );

    if ( ! empty( $query_args['post__in'] ) && is_array( $query_args['post__in'] ) ) {
        $query_args['post__in'] = spicyhof_resolve_pinned_homepage_ids( $query_args['post__in'] );
    }

    return $query_args;
}

/**
 * 6b. BEW widgets & any direct WP_Query product loops on the homepage.
 */
add_action( 'pre_get_posts', 'spicyhof_homepage_wp_query_stock_filter', 50 );
function spicyhof_homepage_wp_query_stock_filter( $query ) {
    if ( ! spicyhof_is_homepage_product_context() || $query->is_main_query() ) {
        return;
    }

    if ( $query->get( '_spicyhof_home_resolved' ) ) {
        return;
    }

    $post_type = $query->get( 'post_type' );
    $is_product_query = ( 'product' === $post_type ) || ( is_array( $post_type ) && in_array( 'product', $post_type, true ) );
    if ( ! $is_product_query ) {
        return;
    }

    // Skip single product lookups.
    if ( $query->get( 'p' ) || $query->get( 'name' ) || $query->get( 'product' ) ) {
        return;
    }

    $query->set( '_spicyhof_home_resolved', true );
    $query->set( 'tax_query', spicyhof_add_instock_tax_query( $query->get( 'tax_query' ) ) );

    $post_in = $query->get( 'post__in' );
    if ( ! empty( $post_in ) && is_array( $post_in ) ) {
        $query->set( 'post__in', spicyhof_resolve_pinned_homepage_ids( $post_in ) );
    }
}
