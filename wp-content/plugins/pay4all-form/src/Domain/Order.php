<?php
namespace Pay4All\Form\Domain;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Order {

	public const META_NUMBER       = '_p4all_order_number';
	public const META_FORM_ID      = '_p4all_form_id';
	public const META_CUSTOMER     = '_p4all_customer';
	public const META_ITEMS        = '_p4all_items';
	public const META_TOTALS       = '_p4all_totals';
	public const META_DELIVERY     = '_p4all_delivery';
	public const META_PAYMENT      = '_p4all_payment';
	public const META_PAYMENT_DATA = '_p4all_payment_data';
	public const META_CLIENT_IP    = '_p4all_client_ip';
	public const META_USER_AGENT   = '_p4all_user_agent';
	// Promo-code snapshot applied to the order. Shape:
	//   [ promo_id, code, discount_type, discount_value, discount_amount ]
	// Frozen at order creation so the admin screen keeps showing the
	// exact discount the customer received even after the merchant later
	// tweaks the code (or deletes it entirely).
	public const META_PROMO        = '_p4all_promo';

	public static function register() : void {
		// Réincrémente le stock des produits gérés quand une commande est
		// supprimée définitivement (corbeille puis suppression, ou clic
		// « Supprimer »). On agit AVANT la suppression de manière à pouvoir
		// lire encore META_ITEMS. Aucune logique sur les changements de
		// statut, c'est uniquement le delete qui restitue le stock.
		add_action( 'before_delete_post', [ self::class, 'on_before_delete' ], 10, 1 );
	}

	public static function on_before_delete( int $post_id ) : void {
		$post = get_post( $post_id );
		if ( ! $post || $post->post_type !== \Pay4All\Form\PostTypes::ORDER ) { return; }

		// Release the promo-code cap slot(s) this order was occupying.
		// Cancelled / trashed orders keep their usage row (agreed rule :
		// they still count against the cap to prevent retry-abuse) ;
		// only a definitive delete frees the slot.
		\Pay4All\Form\Domain\PromoUsage::delete_for_order( $post_id );

		foreach ( self::items( $post_id ) as $it ) {
			$pid = (int) ( $it['product_id'] ?? 0 );
			$qty = (int) ( $it['qty'] ?? 0 );
			if ( $pid <= 0 || $qty <= 0 ) { continue; }
			if ( get_post_status( $pid ) === false ) { continue; } // product gone, nothing to restock

			// Variable products : restock the matrix cell (if any) + every
			// picked option in groups NOT stock-managed via the matrix.
			// Mirrors the decrement done in Submission at order creation.
			if ( \Pay4All\Form\Domain\Product::is_variable( $pid ) ) {
				$combo_key = isset( $it['combo_key'] ) ? (string) $it['combo_key'] : '';
				if ( $combo_key !== '' ) {
					\Pay4All\Form\Domain\Product::increment_combo_stock( $pid, $combo_key, $qty );
				}
				$picked = isset( $it['variations'] ) && is_array( $it['variations'] ) ? $it['variations'] : [];
				foreach ( $picked as $pv ) {
					$vid = isset( $pv['variation_id'] ) ? (string) $pv['variation_id'] : '';
					if ( $vid === '' ) { continue; }
					[ $g, ] = \Pay4All\Form\Domain\Product::variation_with_group( $pid, $vid );
					if ( $g === null || ! empty( $g['stock_managed'] ) ) { continue; }
					\Pay4All\Form\Domain\Product::increment_variation_stock( $pid, $vid, $qty );
				}
				continue;
			}

			\Pay4All\Form\Domain\Product::increment_stock( $pid, $qty );
		}
	}

	/**
	 * Reverse lookup : returns the order post ID whose META_NUMBER
	 * matches the given public order number (e.g. "P4ALL-000158"), or
	 * 0 when nothing matches. Used by the thank-you page renderer to
	 * fire per-order hooks without leaking the internal post id in the
	 * URL. Cache disabled - one-shot lookup on a page hit, not a hot
	 * path.
	 */
	public static function find_by_number( string $number ) : int {
		$number = trim( $number );
		if ( $number === '' ) { return 0; }
		// The plugin's custom order statuses (p4all_new, p4all_processing,
		// p4all_pickup, ...) are registered with `exclude_from_search=true`
		// so a `post_status=any` query silently filters them out. We must
		// pass every accepted status explicitly - use get_post_stati to
		// pick up any future status registered by an add-on.
		$statuses = get_post_stati( [], 'names' );
		$q = new \WP_Query( [
			'post_type'      => \Pay4All\Form\PostTypes::ORDER,
			'post_status'    => $statuses ? array_values( $statuses ) : 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-shot admin/frontend lookup, not repeated.
			'meta_key'       => self::META_NUMBER,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'meta_value'     => $number,
			'no_found_rows'  => true,
			'cache_results'  => false,
		] );
		$ids = $q->posts;
		return ! empty( $ids ) ? (int) $ids[0] : 0;
	}

	public static function number( int $order_id ) : string {
		return (string) get_post_meta( $order_id, self::META_NUMBER, true );
	}

	public static function form_id( int $order_id ) : int {
		return (int) get_post_meta( $order_id, self::META_FORM_ID, true );
	}

	public static function customer( int $order_id ) : array {
		$raw = get_post_meta( $order_id, self::META_CUSTOMER, true );
		return is_array( $raw ) ? $raw : [];
	}

	public static function items( int $order_id ) : array {
		$raw = get_post_meta( $order_id, self::META_ITEMS, true );
		return is_array( $raw ) ? $raw : [];
	}

	public static function totals( int $order_id ) : array {
		$raw = get_post_meta( $order_id, self::META_TOTALS, true );
		return is_array( $raw ) ? $raw : [];
	}

	/**
	 * Extract the currency context snapshotted on the order at creation time.
	 * Used by all order-display code paths (order detail, order list totals
	 * column, e-mails) so a change to the global currency setting doesn't
	 * retro-actively rewrite historical amounts.
	 *
	 * Shape:
	 *   [ code, symbol, position, decimals, dec_sep, thou_sep ]
	 *
	 * Legacy orders stored `currency` as a plain string (the code only). For
	 * those we synthesise a context using the code + a symbol default —
	 * position/decimals fall back to the current globals since they were
	 * never persisted (best-effort; historically these were shared globals
	 * so re-reading them keeps parity with the pre-1.3.7 rendering).
	 *
	 * @return array<string,mixed>
	 */
	public static function currency_context( int $order_id ) : array {
		$totals = self::totals( $order_id );
		$c      = $totals['currency'] ?? null;
		if ( is_array( $c ) && ! empty( $c['symbol'] ) ) {
			return $c;
		}
		if ( is_string( $c ) && $c !== '' ) {
			return [
				'code'     => $c,
				'symbol'   => \Pay4All\Form\Admin\Settings\Schema::currency_symbol_default( $c ),
				'position' => (string) \Pay4All\Form\Admin\Settings\Schema::get( 'currency_position', 'before' ),
				'decimals' => (int)    \Pay4All\Form\Admin\Settings\Schema::get( 'currency_decimals', 2 ),
				'dec_sep'  => (string) \Pay4All\Form\Admin\Settings\Schema::get( 'currency_dec_sep',  '.' ),
				'thou_sep' => (string) \Pay4All\Form\Admin\Settings\Schema::get( 'currency_thou_sep', "'" ),
			];
		}
		return [];
	}

	public static function delivery( int $order_id ) : array {
		$raw = get_post_meta( $order_id, self::META_DELIVERY, true );
		return is_array( $raw ) ? $raw : [];
	}

	public static function payment( int $order_id ) : array {
		$raw = get_post_meta( $order_id, self::META_PAYMENT, true );
		return is_array( $raw ) ? $raw : [ 'method' => '', 'status' => 'unpaid' ];
	}

	/**
	 * Promo-code snapshot applied to the order (or [] if none). Fields :
	 *   - promo_id       : source post id (may point at a deleted post)
	 *   - code           : uppercase string the customer typed
	 *   - discount_type  : one of PromoCode::TYPES
	 *   - discount_value : numeric value the merchant configured (0 for
	 *                      free_shipping)
	 *   - discount_amount: actual amount subtracted from the order total
	 */
	public static function promo( int $order_id ) : array {
		$raw = get_post_meta( $order_id, self::META_PROMO, true );
		return is_array( $raw ) ? $raw : [];
	}

	public static function update_payment_status( int $order_id, string $status ) : void {
		$payment           = self::payment( $order_id );
		$payment['status'] = $status;
		update_post_meta( $order_id, self::META_PAYMENT, $payment );
		do_action( 'p4all_order_payment_status_changed', $order_id, $status );
	}

	public static function update_status( int $order_id, string $status ) : void {
		wp_update_post( [
			'ID'          => $order_id,
			'post_status' => $status,
		] );
		do_action( 'p4all_order_status_changed', $order_id, $status );
	}

	/**
	 * Add an admin note (stored as a comment of type p4all_order_note).
	 */
	public static function add_note( int $order_id, string $note, bool $customer_visible = false, int $user_id = 0 ) : int {
		$comment = [
			'comment_post_ID'      => $order_id,
			'comment_author'       => 'Pay4All',
			'comment_author_email' => 'noreply@' . wp_parse_url( home_url(), PHP_URL_HOST ),
			'comment_content'      => $note,
			'comment_agent'        => 'Pay4All Shop',
			'comment_type'         => 'p4all_order_note',
			'comment_parent'       => 0,
			'user_id'              => $user_id,
			'comment_approved'     => 1,
		];
		$comment_id = wp_insert_comment( $comment );
		if ( $comment_id ) {
			update_comment_meta( $comment_id, '_customer_visible', $customer_visible ? 1 : 0 );
		}
		return (int) $comment_id;
	}

	/**
	 * @return \WP_Comment[]
	 */
	public static function notes( int $order_id ) : array {
		return get_comments( [
			'post_id' => $order_id,
			'type'    => 'p4all_order_note',
			'orderby' => 'comment_ID',
			'order'   => 'ASC',
		] );
	}
}
