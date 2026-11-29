<?php
namespace Pay4All\Form\Domain;

use Pay4All\Form\PostTypes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Repository for the promo-code usage history (`wp_p4all_promo_usages`).
 * One row per (promo_id, order_id). Written once at order creation by
 * Frontend\Submission ; never mutated afterwards (usage rows are frozen
 * as an audit trail even when the order is later cancelled).
 *
 * Reads :
 *   - {@see count_for_promo} - total usage cap check
 *   - {@see count_for_email} - per-email cap check
 *   - {@see list_for_promo}  - admin history page
 *
 * The order-side link is a raw post ID (no FK - WP core doesn't do FKs).
 * When an order is definitively deleted, {@see delete_for_order} drops
 * the corresponding usage row(s) so the caps stay in sync with reality.
 */
final class PromoUsage {

	public static function table() : string {
		global $wpdb;
		return $wpdb->prefix . 'p4all_promo_usages';
	}

	/**
	 * Insert one usage row. Idempotent - a UNIQUE (promo_id, order_id)
	 * index at the schema level guarantees a re-submission of the same
	 * order (e.g. TWINT retry) can't double-count. Returns the row id or
	 * 0 when the insert was rejected (duplicate) or the payload is bad.
	 *
	 * @param array{promo_id:int,order_id:int,code:string,email:string,discount_amount:float,order_total:float} $data
	 */
	public static function record( array $data ) : int {
		global $wpdb;
		$table = self::table();

		$promo_id = (int)   ( $data['promo_id'] ?? 0 );
		$order_id = (int)   ( $data['order_id'] ?? 0 );
		if ( $promo_id <= 0 || $order_id <= 0 ) { return 0; }

		$payload = [
			'promo_id'        => $promo_id,
			'order_id'        => $order_id,
			'code'            => PromoCode::normalize_code( (string) ( $data['code'] ?? '' ) ),
			'email'           => strtolower( trim( (string) ( $data['email'] ?? '' ) ) ),
			'discount_amount' => (float) ( $data['discount_amount'] ?? 0 ),
			'order_total'     => (float) ( $data['order_total']     ?? 0 ),
			'created_at'      => gmdate( 'Y-m-d H:i:s' ),
		];

		// INSERT IGNORE via a raw query - $wpdb->insert() has no
		// ON-CONFLICT knob so we hand-roll it. The UNIQUE index on
		// (promo_id, order_id) turns a repeat into a silent no-op.
		// The query template is stored in $sql (plain concatenation with
		// the trusted $wpdb->prefix'd table name), then passed to prepare()
		// on a single line so the phpcs:ignore covers the whole call. The
		// same pattern is used by the other SELECT helpers below.
		$sql = 'INSERT IGNORE INTO ' . $table . ' (promo_id, order_id, code, email, discount_amount, order_total, created_at) VALUES (%d, %d, %s, %s, %f, %f, %s)';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name safe (prefix + literal) ; every value passes through prepare().
		$ok = $wpdb->query( $wpdb->prepare( $sql, $payload['promo_id'], $payload['order_id'], $payload['code'], $payload['email'], $payload['discount_amount'], $payload['order_total'], $payload['created_at'] ) );

		if ( $ok === false || $wpdb->insert_id <= 0 ) { return 0; }
		return (int) $wpdb->insert_id;
	}

	/**
	 * Total number of usage rows for a given promo. Powers the
	 * « usage_limit » check.
	 */
	public static function count_for_promo( int $promo_id ) : int {
		global $wpdb;
		if ( $promo_id <= 0 ) { return 0; }
		$table = self::table();
		$sql   = 'SELECT COUNT(*) FROM ' . $table . ' WHERE promo_id = %d';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name safe (prefix + literal) ; promo_id via prepare().
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $promo_id ) );
	}

	/**
	 * Number of times $email has used $promo_id. Powers the
	 * « usage_limit_per_email » check. Empty / invalid email = 0 (the
	 * cap is only meaningful once an email is known).
	 */
	public static function count_for_email( int $promo_id, string $email ) : int {
		global $wpdb;
		$email = strtolower( trim( $email ) );
		if ( $promo_id <= 0 || $email === '' ) { return 0; }
		$table = self::table();
		$sql   = 'SELECT COUNT(*) FROM ' . $table . ' WHERE promo_id = %d AND email = %s';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name safe (prefix + literal) ; values via prepare().
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $promo_id, $email ) );
	}

	/**
	 * List rows for the merchant history page, most recent first.
	 * Returns raw associative rows - the view layer picks the columns
	 * it needs.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function list_for_promo( int $promo_id, int $limit = 200, int $offset = 0 ) : array {
		global $wpdb;
		if ( $promo_id <= 0 ) { return []; }
		$table = self::table();
		$sql   = 'SELECT * FROM ' . $table . ' WHERE promo_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name safe (prefix + literal) ; values via prepare().
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $promo_id, $limit, $offset ), ARRAY_A );
	}

	/**
	 * Wipe every usage row that pointed at $order_id. Fires on
	 * `before_delete_post` for a p4all_order so a permanently deleted
	 * order stops eating its promo cap. Cancelled / trashed orders keep
	 * their row (agreed rule with the merchant : cancelled orders still
	 * count, only a full delete releases the cap slot).
	 */
	public static function delete_for_order( int $order_id ) : void {
		global $wpdb;
		if ( $order_id <= 0 ) { return; }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::table(), [ 'order_id' => $order_id ], [ '%d' ] );
	}

	/**
	 * Sum of discount granted across every usage of $promo_id. Displayed
	 * on the admin history page header so the merchant sees at a glance
	 * how much they've given away.
	 */
	public static function total_discount_for_promo( int $promo_id ) : float {
		global $wpdb;
		if ( $promo_id <= 0 ) { return 0.0; }
		$table = self::table();
		$sql   = 'SELECT COALESCE(SUM(discount_amount), 0) FROM ' . $table . ' WHERE promo_id = %d';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name safe (prefix + literal) ; promo_id via prepare().
		return (float) $wpdb->get_var( $wpdb->prepare( $sql, $promo_id ) );
	}
}
