<?php
namespace Pay4All\Form;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Registers CPTs used by Pay4All Form.
 *
 *  - p4all_form     : commande forms (title only, custom builder for fields)
 *  - p4all_product  : products (title, thumbnail, content for description)
 *  - p4all_delivery : delivery methods (title)
 *  - p4all_order    : orders (title = order number, generated)
 *
 * NOTE — Categories, Brands and Ticket product type moved to Pay4All Pro in
 * 2.0.0. The TAXONOMY / TAXONOMY_BRAND constants and the corresponding
 * `p4all_product_cat` / `p4all_product_brand` taxonomies are no longer
 * registered here; the Pro plugin re-registers them if installed.
 */
final class PostTypes {

	public const FORM     = 'p4all_form';
	public const PRODUCT  = 'p4all_product';
	public const DELIVERY = 'p4all_delivery';
	public const ORDER    = 'p4all_order';
	public const PROMO    = 'p4all_promo';

	public static function register() : void {
		add_action( 'init', [ self::class, 'do_register' ], 5 );
	}

	public static function do_register() : void {
		$cap = 'manage_options';

		register_post_type( self::FORM, [
			'labels'              => [
				'name'          => __( 'Order forms', 'pay4all-form' ),
				'singular_name' => __( 'Form', 'pay4all-form' ),
				'add_new_item'  => __( 'Add a form', 'pay4all-form' ),
				'edit_item'     => __( 'Edit form', 'pay4all-form' ),
				'new_item'      => __( 'New form', 'pay4all-form' ),
				'search_items'  => __( 'Search for a form', 'pay4all-form' ),
				'not_found'     => __( 'No forms', 'pay4all-form' ),
			],
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => false,
			'show_in_rest'        => false,
			'supports'            => [ 'title' ],
			'capability_type'     => 'page',
			'map_meta_cap'        => true,
			'menu_icon'           => 'dashicons-feedback',
		] );

		register_post_type( self::PRODUCT, [
			'labels'              => [
				'name'          => __( 'Products', 'pay4all-form' ),
				'singular_name' => __( 'Product', 'pay4all-form' ),
				'add_new_item'  => __( 'Add a product', 'pay4all-form' ),
				'edit_item'     => __( 'Edit product', 'pay4all-form' ),
				'new_item'      => __( 'New product', 'pay4all-form' ),
				'search_items'  => __( 'Search for a product', 'pay4all-form' ),
				'not_found'     => __( 'No products', 'pay4all-form' ),
			],
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => false,
			'show_in_rest'        => false,
			'supports'            => [ 'title', 'thumbnail' ],
			'capability_type'     => 'page',
			'map_meta_cap'        => true,
		] );

		register_post_type( self::DELIVERY, [
			'labels'              => [
				'name'          => __( 'Deliveries', 'pay4all-form' ),
				'singular_name' => __( 'Delivery', 'pay4all-form' ),
				'add_new_item'  => __( 'Add a delivery method', 'pay4all-form' ),
				'edit_item'     => __( 'Edit delivery method', 'pay4all-form' ),
				'new_item'      => __( 'New delivery method', 'pay4all-form' ),
				'search_items'  => __( 'Search for a delivery method', 'pay4all-form' ),
				'not_found'     => __( 'No delivery method', 'pay4all-form' ),
			],
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => false,
			'show_in_rest'        => false,
			'supports'            => [ 'title' ],
			'capability_type'     => 'page',
			'map_meta_cap'        => true,
		] );

		register_post_type( self::ORDER, [
			'labels'              => [
				'name'          => __( 'Orders', 'pay4all-form' ),
				'singular_name' => __( 'Order', 'pay4all-form' ),
				'edit_item'     => __( 'Order details', 'pay4all-form' ),
				'search_items'  => __( 'Search for an order', 'pay4all-form' ),
				'not_found'     => __( 'No orders', 'pay4all-form' ),
			],
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => \Pay4All\Form\Admin\Menu::SLUG_TOP,
			'show_in_rest'        => false,
			'supports'            => [ 'title' ],
			'capability_type'     => 'page',
			'map_meta_cap'        => true,
			'capabilities'        => [
				'create_posts' => 'do_not_allow',
			],
		] );

		// Promo codes. Same pattern as Delivery : one post = one code,
		// meta boxes handle the rules. The post title is the merchant's
		// internal label (« Summer 2026 », « Loyalty regulars »… ), the
		// actual customer-facing code lives on META_CODE.
		register_post_type( self::PROMO, [
			'labels'              => [
				'name'          => __( 'Promo codes', 'pay4all-form' ),
				'singular_name' => __( 'Promo code', 'pay4all-form' ),
				'add_new_item'  => __( 'Add a promo code', 'pay4all-form' ),
				'edit_item'     => __( 'Edit promo code', 'pay4all-form' ),
				'new_item'      => __( 'New promo code', 'pay4all-form' ),
				'search_items'  => __( 'Search for a promo code', 'pay4all-form' ),
				'not_found'     => __( 'No promo codes', 'pay4all-form' ),
			],
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => false,
			'show_in_rest'        => false,
			'supports'            => [ 'title' ],
			'capability_type'     => 'page',
			'map_meta_cap'        => true,
		] );
	}
}
