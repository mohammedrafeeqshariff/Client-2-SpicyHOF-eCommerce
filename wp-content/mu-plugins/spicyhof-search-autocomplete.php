<?php
/**
 * Plugin Name: SpicyHOF - Search Autocomplete & Header Enhancements
 * Description: High-performance, instant autocomplete search with catalog pre-caching, stock prioritization, brand, and SKU support.
 * Version: 1.4.0
 * Author: SpicyHOF
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register REST API route.
 */
add_action( 'rest_api_init', 'spicyhof_register_search_rest_routes' );
function spicyhof_register_search_rest_routes() {
    register_rest_route( 'spicyhof/v1', '/search', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'spicyhof_rest_search_callback',
        'permission_callback' => '__return_true',
        'args'                => array(
            'q'       => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            'catalog' => array(
                'required'          => false,
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
            ),
        ),
    ) );
}

add_action( 'wp_ajax_spicyhof_search', 'spicyhof_ajax_search_callback' );
add_action( 'wp_ajax_nopriv_spicyhof_search', 'spicyhof_ajax_search_callback' );

/**
 * REST API Callback.
 */
function spicyhof_rest_search_callback( WP_REST_Request $request ) {
    // 1. Full catalog prefetch request for 0ms client-side search
    if ( $request->get_param( 'catalog' ) ) {
        $catalog = spicyhof_get_full_catalog();
        $response = new WP_REST_Response( array(
            'status'  => 'success',
            'count'   => count( $catalog ),
            'catalog' => $catalog,
        ), 200 );
        $response->header( 'Cache-Control', 'public, max-age=7200' );
        return $response;
    }

    // 2. Query search
    $term = $request->get_param( 'q' );
    $data = spicyhof_execute_product_search( $term );
    return new WP_REST_Response( $data, 200 );
}

/**
 * AJAX Callback.
 */
function spicyhof_ajax_search_callback() {
    if ( isset( $_GET['catalog'] ) && '1' === (string) $_GET['catalog'] ) {
        $catalog = spicyhof_get_full_catalog();
        wp_send_json_success( array(
            'count'   => count( $catalog ),
            'catalog' => $catalog,
        ) );
    }

    $term = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
    $data = spicyhof_execute_product_search( $term );
    wp_send_json_success( $data );
}

/**
 * Invalidate cached catalog when products or stock levels change.
 */
add_action( 'save_post_product', 'spicyhof_invalidate_search_catalog' );
add_action( 'woocommerce_product_set_stock_status', 'spicyhof_invalidate_search_catalog' );
add_action( 'woocommerce_variation_set_stock_status', 'spicyhof_invalidate_search_catalog' );
function spicyhof_invalidate_search_catalog() {
    delete_transient( 'spicyhof_search_catalog' );
    $upload_dir = wp_upload_dir();
    if ( ! empty( $upload_dir['basedir'] ) ) {
        $static_file = trailingslashit( $upload_dir['basedir'] ) . 'spicyhof-catalog.json';
        if ( file_exists( $static_file ) ) {
            @unlink( $static_file );
        }
    }
}

/**
 * Write static JSON catalog copy in uploads for zero-PHP prefetch speed.
 */
function spicyhof_write_static_catalog_file( $catalog ) {
    $upload_dir = wp_upload_dir();
    if ( empty( $upload_dir['basedir'] ) || ! wp_mkdir_p( $upload_dir['basedir'] ) ) {
        return;
    }
    $static_file = trailingslashit( $upload_dir['basedir'] ) . 'spicyhof-catalog.json';
    $json = wp_json_encode( array(
        'status'  => 'success',
        'count'   => count( $catalog ),
        'catalog' => $catalog,
    ) );
    if ( $json ) {
        @file_put_contents( $static_file, $json, LOCK_EX );
    }
}

/**
 * Retrieve the full searchable catalog with 12-hour transient cache.
 * Excludes out-of-stock products for the quick header autocomplete.
 *
 * @return array
 */
function spicyhof_get_full_catalog() {
    $cached = get_transient( 'spicyhof_search_catalog' );
    if ( false !== $cached && is_array( $cached ) ) {
        return $cached;
    }

    global $wpdb;

    $sql = "
        SELECT 
            p.ID,
            p.post_title,
            lookup.sku,
            lookup.min_price,
            lookup.stock_status,
            (SELECT t.name FROM {$wpdb->term_relationships} tr_b 
                JOIN {$wpdb->term_taxonomy} tt_b ON tr_b.term_taxonomy_id = tt_b.term_taxonomy_id 
                JOIN {$wpdb->terms} t ON tt_b.term_id = t.term_id 
                WHERE tr_b.object_id = p.ID AND tt_b.taxonomy = 'product_brand' LIMIT 1
            ) AS brand,
            (SELECT GROUP_CONCAT(t_c.name SEPARATOR ' ') FROM {$wpdb->term_relationships} tr_c 
                JOIN {$wpdb->term_taxonomy} tt_c ON tr_c.term_taxonomy_id = tt_c.term_taxonomy_id 
                JOIN {$wpdb->terms} t_c ON tt_c.term_id = t_c.term_id 
                WHERE tr_c.object_id = p.ID AND tt_c.taxonomy = 'product_cat'
            ) AS cat_names,
            (SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = p.ID AND meta_key = '_thumbnail_id' LIMIT 1) AS thumb_id
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->prefix}wc_product_meta_lookup lookup ON p.ID = lookup.product_id
        WHERE p.post_type = 'product'
          AND p.post_status = 'publish'
          AND lookup.stock_status = 'instock'
        ORDER BY p.post_title ASC
    ";

    $rows = $wpdb->get_results( $sql );
    $catalog = array();

    foreach ( $rows as $row ) {
        $thumb_url = $row->thumb_id ? wp_get_attachment_image_url( $row->thumb_id, 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );
        $price_num = (float) $row->min_price;
        $cat_display = ! empty( $row->sku ) ? preg_replace( '/-\d+$/', '', trim( $row->sku ) ) : '';
        $real_cat = ! empty( $row->cat_names ) ? html_entity_decode( $row->cat_names, ENT_QUOTES, 'UTF-8' ) : $cat_display;

        $catalog[] = array(
            'id'           => (int) $row->ID,
            'title'        => html_entity_decode( $row->post_title, ENT_QUOTES, 'UTF-8' ),
            'url'          => get_permalink( $row->ID ),
            'sku'          => $row->sku ? $row->sku : '',
            'category'     => $real_cat,
            'cat_display'  => $cat_display,
            'brand'        => $row->brand ? html_entity_decode( $row->brand, ENT_QUOTES, 'UTF-8' ) : '',
            'price_html'   => 'CHF ' . number_format( $price_num, 2, '.', '' ),
            'price'        => $price_num,
            'thumbnail'    => $thumb_url,
            'in_stock'     => true,
            'stock_status' => 'instock',
        );
    }

    set_transient( 'spicyhof_search_catalog', $catalog, 12 * HOUR_IN_SECONDS );
    spicyhof_write_static_catalog_file( $catalog );
    return $catalog;
}

/**
 * Core search query function.
 * Searches in-stock product titles, brands, and SKUs.
 *
 * @param string $query
 * @param int $limit
 * @return array
 */
function spicyhof_execute_product_search( $query, $limit = 8 ) {
    global $wpdb;

    $clean_term = trim( $query );
    if ( mb_strlen( $clean_term ) < 2 ) {
        return array(
            'query'        => $clean_term,
            'total'        => 0,
            'results'      => array(),
            'view_all_url' => home_url( '/?s=' . rawurlencode( $clean_term ) . '&post_type=product' ),
        );
    }

    // Check query cache
    $cache_key = 'spicy_s_in_' . md5( strtolower( $clean_term ) );
    $cached_res = get_transient( $cache_key );
    if ( false !== $cached_res && is_array( $cached_res ) ) {
        return $cached_res;
    }

    $limit = absint( $limit );
    if ( $limit <= 0 || $limit > 20 ) {
        $limit = 8;
    }

    $term_like    = '%' . $wpdb->esc_like( $clean_term ) . '%';
    $term_prefix  = $wpdb->esc_like( $clean_term ) . '%';
    $exact_lower  = strtolower( $clean_term );

    // Main ranked search query (strictly in-stock products)
    $sql = "
        SELECT DISTINCT 
            p.ID,
            p.post_title,
            lookup.sku,
            lookup.min_price,
            lookup.max_price,
            lookup.stock_status,
            (SELECT t.name FROM {$wpdb->term_relationships} tr_b 
                JOIN {$wpdb->term_taxonomy} tt_b ON tr_b.term_taxonomy_id = tt_b.term_taxonomy_id 
                JOIN {$wpdb->terms} t ON tt_b.term_id = t.term_id 
                WHERE tr_b.object_id = p.ID AND tt_b.taxonomy = 'product_brand' LIMIT 1
            ) AS brand,
            CASE 
                WHEN LOWER(lookup.sku) = %s OR LOWER(p.post_title) = %s THEN 0
                ELSE 1 
            END AS exact_priority,
            CASE
                WHEN p.post_title LIKE %s THEN 1
                WHEN lookup.sku LIKE %s THEN 2
                ELSE 3
            END AS relevance
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->prefix}wc_product_meta_lookup lookup ON p.ID = lookup.product_id
        LEFT JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
        LEFT JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id AND tt.taxonomy IN ('product_cat', 'product_brand')
        LEFT JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
        WHERE p.post_type = 'product'
          AND p.post_status = 'publish'
          AND lookup.stock_status = 'instock'
          AND (
              p.post_title LIKE %s
              OR lookup.sku LIKE %s
              OR (t.name IS NOT NULL AND t.name LIKE %s)
          )
        ORDER BY 
            exact_priority ASC,
            relevance ASC,
            p.post_title ASC
        LIMIT %d
    ";

    $prepared = $wpdb->prepare(
        $sql,
        $exact_lower,
        $exact_lower,
        $term_prefix,
        $term_prefix,
        $term_like,
        $term_like,
        $term_like,
        $limit
    );

    $posts = $wpdb->get_results( $prepared );

    // Match in-stock count
    $count_sql = "
        SELECT COUNT(DISTINCT p.ID)
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->prefix}wc_product_meta_lookup lookup ON p.ID = lookup.product_id
        LEFT JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
        LEFT JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id AND tt.taxonomy IN ('product_cat', 'product_brand')
        LEFT JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
        WHERE p.post_type = 'product'
          AND p.post_status = 'publish'
          AND lookup.stock_status = 'instock'
          AND (
              p.post_title LIKE %s
              OR lookup.sku LIKE %s
              OR (t.name IS NOT NULL AND t.name LIKE %s)
          )
    ";
    $total_count = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $term_like, $term_like, $term_like ) );

    $results = array();
    foreach ( $posts as $row ) {
        $product = wc_get_product( $row->ID );
        if ( ! $product ) {
            continue;
        }

        $img_id = get_post_thumbnail_id( $row->ID );
        $thumb_url = $img_id ? wp_get_attachment_image_url( $img_id, 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );

        $price_val = $product->get_price();
        $formatted_price = 'CHF ' . number_format( (float) $price_val, 2, '.', '' );
        $cat_display = ! empty( $row->sku ) ? preg_replace( '/-\d+$/', '', trim( $row->sku ) ) : '';

        $results[] = array(
            'id'           => (int) $row->ID,
            'title'        => html_entity_decode( get_the_title( $row->ID ), ENT_QUOTES, 'UTF-8' ),
            'url'          => get_permalink( $row->ID ),
            'sku'          => $row->sku ? $row->sku : '',
            'category'     => $cat_display,
            'brand'        => $row->brand ? html_entity_decode( $row->brand, ENT_QUOTES, 'UTF-8' ) : '',
            'price_html'   => $formatted_price,
            'price'        => (float) $price_val,
            'thumbnail'    => $thumb_url,
            'in_stock'     => true,
            'stock_status' => 'instock',
            'stock_label'  => __( 'In Stock', 'woocommerce' ),
        );
    }

    $payload = array(
        'query'        => $clean_term,
        'total'        => $total_count,
        'results'      => $results,
        'view_all_url' => home_url( '/?s=' . rawurlencode( $clean_term ) . '&post_type=product' ),
    );

    set_transient( $cache_key, $payload, 2 * HOUR_IN_SECONDS );
    return $payload;
}

/**
 * Enqueue scripts and styles.
 */
add_action( 'wp_enqueue_scripts', 'spicyhof_enqueue_search_autocomplete_assets', 30 );
function spicyhof_enqueue_search_autocomplete_assets() {
    if ( is_admin() ) {
        return;
    }

    $css_path = WPMU_PLUGIN_DIR . '/assets/search-autocomplete.css';
    $js_path  = WPMU_PLUGIN_DIR . '/assets/search-autocomplete.js';

    $css_ver = file_exists( $css_path ) ? filemtime( $css_path ) : '1.2.0';
    $js_ver  = file_exists( $js_path ) ? filemtime( $js_path ) : '1.2.0';

    wp_enqueue_style(
        'spicyhof-search-autocomplete',
        content_url( 'mu-plugins/assets/search-autocomplete.css' ),
        array(),
        $css_ver
    );

    wp_enqueue_script(
        'spicyhof-search-autocomplete',
        content_url( 'mu-plugins/assets/search-autocomplete.js' ),
        array(),
        $js_ver,
        true
    );

    $static_catalog_url = '';
    $upload_dir         = wp_upload_dir();
    if ( ! empty( $upload_dir['basedir'] ) && ! empty( $upload_dir['baseurl'] ) ) {
        $static_file = trailingslashit( $upload_dir['basedir'] ) . 'spicyhof-catalog.json';
        if ( ! file_exists( $static_file ) ) {
            // Populate static JSON lazily if cached transient already exists
            $cached = get_transient( 'spicyhof_search_catalog' );
            if ( is_array( $cached ) && ! empty( $cached ) ) {
                spicyhof_write_static_catalog_file( $cached );
            }
        }
        if ( file_exists( $static_file ) ) {
            $static_catalog_url = trailingslashit( $upload_dir['baseurl'] ) . 'spicyhof-catalog.json?v=' . filemtime( $static_file );
        }
    }

    wp_localize_script(
        'spicyhof-search-autocomplete',
        'spicyhof_search_params',
        array(
            'rest_url'           => esc_url_raw( rest_url( 'spicyhof/v1/search' ) ),
            'catalog_url'        => esc_url_raw( rest_url( 'spicyhof/v1/search?catalog=1' ) ),
            'static_catalog_url' => esc_url_raw( $static_catalog_url ),
            'ajax_url'           => admin_url( 'admin-ajax.php' ),
            'ajax_catalog_url'   => admin_url( 'admin-ajax.php?action=spicyhof_search&catalog=1' ),
            'min_chars'        => 2,
            'currency'         => 'CHF',
            'i18n'             => array(
                'loading'      => __( 'Searching groceries...', 'woocommerce' ),
                'no_results'   => __( 'No products found for', 'woocommerce' ),
                'view_all'     => __( 'View all results', 'woocommerce' ),
                'error'        => __( 'Unable to load suggestions. Press Enter to view search results.', 'woocommerce' ),
                'in_stock'     => __( 'In Stock', 'woocommerce' ),
                'out_of_stock' => __( 'Out of Stock', 'woocommerce' ),
            ),
        )
    );
}

/**
 * Strict product search query filter:
 * Matches ONLY product name, category, SKU, and brand across all archive/search pages.
 * Eliminates post_content / post_excerpt matches.
 */
add_filter( 'posts_clauses', 'spicyhof_strict_product_search_clauses', 20, 2 );
function spicyhof_strict_product_search_clauses( $clauses, $query ) {
    if ( is_admin() || ! $query->is_search() ) {
        return $clauses;
    }

    $post_types = (array) $query->get( 'post_type' );
    $is_product_search = in_array( 'product', $post_types, true )
        || ( function_exists( 'is_woocommerce' ) && is_woocommerce() );

    if ( ! $is_product_search ) {
        return $clauses;
    }

    $search_term = trim( $query->get( 's' ) );
    if ( empty( $search_term ) ) {
        return $clauses;
    }

    global $wpdb;

    $tokens = preg_split( '/\s+/', $search_term, -1, PREG_SPLIT_NO_EMPTY );
    if ( empty( $tokens ) ) {
        return $clauses;
    }

    if ( false === strpos( $clauses['join'], 'wc_product_meta_lookup' ) ) {
        $clauses['join'] .= " LEFT JOIN {$wpdb->prefix}wc_product_meta_lookup wc_product_meta_lookup ON {$wpdb->posts}.ID = wc_product_meta_lookup.product_id ";
    }

    if ( false === strpos( $clauses['join'], 'spicy_tr' ) ) {
        $clauses['join'] .= " LEFT JOIN {$wpdb->term_relationships} spicy_tr ON {$wpdb->posts}.ID = spicy_tr.object_id ";
        $clauses['join'] .= " LEFT JOIN {$wpdb->term_taxonomy} spicy_tt ON spicy_tr.term_taxonomy_id = spicy_tt.term_taxonomy_id AND spicy_tt.taxonomy IN ('product_cat', 'product_brand') ";
        $clauses['join'] .= " LEFT JOIN {$wpdb->terms} spicy_t ON spicy_tt.term_id = spicy_t.term_id ";
    }

    $token_conditions = array();
    foreach ( $tokens as $token ) {
        $like = '%' . $wpdb->esc_like( $token ) . '%';
        $token_conditions[] = $wpdb->prepare(
            "( {$wpdb->posts}.post_title LIKE %s OR wc_product_meta_lookup.sku LIKE %s OR (spicy_t.name IS NOT NULL AND spicy_t.name LIKE %s) )",
            $like,
            $like,
            $like
        );
    }

    $strict_search_where = ' AND (' . implode( ' AND ', $token_conditions ) . ') ';

    // Replace WP default search where (which includes post_content / post_excerpt)
    $clauses['where'] = preg_replace(
        '/AND\s*\(\s*\(\s*\(?' . preg_quote( $wpdb->posts, '/' ) . '\.post_title\s+LIKE[\s\S]*?\)\s*\)\s*\)?/i',
        '',
        $clauses['where']
    );

    $clauses['where'] .= $strict_search_where;
    $clauses['distinct'] = 'DISTINCT';

    return $clauses;
}
