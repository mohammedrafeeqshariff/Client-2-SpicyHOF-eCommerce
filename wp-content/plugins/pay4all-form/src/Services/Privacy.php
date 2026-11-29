<?php
namespace Pay4All\Form\Services;

use Pay4All\Form\PostTypes;
use Pay4All\Form\Domain\Order;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Wires Pay4All Form into the WordPress Privacy API
 * (Tools › Erase / Export Personal Data).
 *
 * Abandoned-cart export / erase moved to the Pro plugin in 2.0.0.
 */
final class Privacy {

	public static function register() : void {
		add_filter( 'wp_privacy_personal_data_exporters', [ self::class, 'register_exporter' ] );
		add_filter( 'wp_privacy_personal_data_erasers',   [ self::class, 'register_eraser' ] );
	}

	public static function register_exporter( array $exporters ) : array {
		$exporters['pay4all-form'] = [
			'exporter_friendly_name' => __( 'Pay4All Shop orders', 'pay4all-form' ),
			'callback'               => [ self::class, 'export' ],
		];
		return $exporters;
	}

	public static function register_eraser( array $erasers ) : array {
		$erasers['pay4all-form'] = [
			'eraser_friendly_name' => __( 'Pay4All Shop orders', 'pay4all-form' ),
			'callback'             => [ self::class, 'erase' ],
		];
		return $erasers;
	}

	public static function export( string $email, int $page = 1 ) : array {
		$orders = self::orders_for_email( $email, $page );
		$data   = [];
		foreach ( $orders as $order ) {
			$customer = Order::customer( $order->ID );
			$rows = [];
			foreach ( $customer as $k => $v ) {
				$rows[] = [ 'name' => $k, 'value' => is_scalar( $v ) ? (string) $v : wp_json_encode( $v ) ];
			}
			$rows[] = [ 'name' => 'order_number', 'value' => Order::number( $order->ID ) ];
			$rows[] = [ 'name' => 'order_date',   'value' => $order->post_date ];

			$data[] = [
				'group_id'    => 'p4all_form_orders',
				'group_label' => __( 'Pay4All Shop orders', 'pay4all-form' ),
				'item_id'     => 'p4all-order-' . $order->ID,
				'data'        => $rows,
			];
		}
		return [ 'data' => $data, 'done' => count( $orders ) < 20 ];
	}

	public static function erase( string $email, int $page = 1 ) : array {
		$orders = self::orders_for_email( $email, $page );
		$removed = 0;
		foreach ( $orders as $order ) {
			update_post_meta( $order->ID, Order::META_CUSTOMER, [
				'firstname' => __( '— deleted —', 'pay4all-form' ),
				'lastname'  => '',
				'email'     => '',
			] );
			delete_post_meta( $order->ID, Order::META_CLIENT_IP );
			delete_post_meta( $order->ID, Order::META_USER_AGENT );
			$removed++;
		}
		return [
			'items_removed'  => $removed,
			'items_retained' => 0,
			'messages'       => [],
			'done'           => count( $orders ) < 20,
		];
	}

	/**
	 * @return \WP_Post[]
	 */
	private static function orders_for_email( string $email, int $page ) : array {
		global $wpdb;
		$page = max( 1, (int) $page );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-shot privacy lookup, no point caching per-request.
		$ids  = $wpdb->get_col( $wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta}
				WHERE meta_key = %s
				  AND meta_value LIKE %s
				LIMIT %d, 20",
			Order::META_CUSTOMER,
			'%' . $wpdb->esc_like( '"email";s:' . strlen( $email ) . ':"' . $email . '"' ) . '%',
			( $page - 1 ) * 20
		) );

		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( empty( $ids ) ) { return []; }
		return get_posts( [
			'post_type'      => PostTypes::ORDER,
			'post_status'    => 'any',
			'post__in'       => $ids,
			'posts_per_page' => 20,
		] );
	}
}
