<?php
namespace Pay4All\Form\Admin\Dashboard;

use Pay4All\Form\PostTypes;
use Pay4All\Form\Admin\Menu;
use Pay4All\Form\Admin\Orders\Statuses;
use Pay4All\Form\Domain\Order;
use Pay4All\Form\Services\Currency;
use Pay4All\Form\Integrations\Pro;
use Pay4All\Form\Integrations\Stripe;
use Pay4All\Form\Integrations\MyPos;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Tableau de bord — landing page for the Pay4All Form admin menu.
 *
 * Owns:
 *   - The render() method (used by Menu when the dashboard slug is opened).
 *   - The stats() computation: per-month / per-year / total counters + revenue.
 *
 * The TODO checklist itself lives in TodoState; this page just renders it.
 */
final class Page {

	public static function register() : void {
		// No hooks needed: stats are computed on render and the checklist's
		// persisted flags are written from the matching action sites (Schema
		// sanitize, handle_test_email…). We expose register() to stay
		// consistent with the other Admin\* subsystems.
	}

	public static function render() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'pay4all-form' ) );
		}
		$stats     = self::stats();
		$todo      = TodoState::items();
		$done_count    = (int) count( array_filter( $todo, static function ( $t ) { return ! empty( $t['done'] ); } ) );
		$total_count   = count( $todo );
		$pro_active    = Pro::is_twint_active();
		$stripe_active = Stripe::is_active();
		$mypos_active  = MyPos::is_active();
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$age_active    = is_plugin_active( 'pay4all-age-verification/pay4all-age-verification.php' );
		$win_active    = defined( 'P4ALL_WIN_VERSION' );
		// All integration cards on the dashboard link to the single Add-ons
		// page — one place that presents every companion plugin.
		$addons_url    = admin_url( 'admin.php?page=' . Menu::SLUG_ADDONS );
		$pro_url       = $addons_url;
		$stripe_url    = $addons_url;
		$mypos_url     = $addons_url;
		$age_url       = $addons_url;
		$win_url       = $addons_url;
		include P4ALL_FORM_PATH . 'templates/admin/dashboard.php';
	}

	/**
	 * Compute the counter set shown at the top of the dashboard. Kept here so
	 * the template stays purely presentational.
	 *
	 * @return array<string,int|float>
	 */
	public static function stats() : array {
		global $wpdb;

		$now            = current_time( 'timestamp' );
		$start_month    = gmdate( 'Y-m-01 00:00:00', $now );
		$start_year     = gmdate( 'Y-01-01 00:00:00', $now );

		// All orders by status, all-time. We exclude trash / auto-draft from
		// the totals so the dashboard reflects what the merchant actually has
		// in their backlog.
		$counts = wp_count_posts( PostTypes::ORDER );
		$all_orders = 0;
		$pending    = 0;
		$processing = 0;
		$to_ship    = 0;
		if ( is_object( $counts ) ) {
			foreach ( (array) $counts as $status => $n ) {
				if ( in_array( $status, [ 'auto-draft', 'trash' ], true ) ) { continue; }
				$all_orders += (int) $n;
				if ( $status === Statuses::NEW_ORDER ) { $pending    = (int) $n; }
				if ( $status === Statuses::PROCESS )   { $processing = (int) $n; }
				if ( $status === Statuses::PICKUP )    { $to_ship   += (int) $n; }
				if ( $status === Statuses::SHIPPED )   { /* already shipped */ }
			}
		}

		// Order IDs for the period. We use post_date because Pay4All Form
		// records orders with the WP-local timezone, which is what the
		// merchant uses to reason about "this month".
		$ids_month = self::order_ids_since( $start_month );
		$ids_year  = self::order_ids_since( $start_year );

		return [
			'orders_total'      => $all_orders,
			'orders_pending'    => $pending,
			'orders_processing' => $processing,
			'orders_to_ship'    => $to_ship,
			'orders_month'      => count( $ids_month ),
			'orders_year'       => count( $ids_year ),
			'revenue_month'     => self::sum_totals( $ids_month ),
			'revenue_year'      => self::sum_totals( $ids_year ),
			'revenue_total'     => self::sum_totals( self::all_order_ids() ),
			'products_count'    => self::published_count( PostTypes::PRODUCT ),
			'forms_count'       => self::published_count( PostTypes::FORM ),
		];
	}

	/**
	 * @param string $date_from MySQL datetime, WP-local timezone.
	 * @return int[]
	 */
	private static function order_ids_since( string $date_from ) : array {
		$q = new \WP_Query( [
			'post_type'      => PostTypes::ORDER,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'date_query'     => [ [ 'after' => $date_from, 'inclusive' => true ] ],
			'no_found_rows'  => true,
		] );
		return array_map( 'intval', (array) $q->posts );
	}

	/**
	 * @return int[]
	 */
	private static function all_order_ids() : array {
		$q = new \WP_Query( [
			'post_type'      => PostTypes::ORDER,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		] );
		return array_map( 'intval', (array) $q->posts );
	}

	/**
	 * Sums the order totals for a set of order IDs. Reads Order::totals so
	 * the dashboard stays consistent with what the merchant sees in the list
	 * and on the order detail (paid vs unpaid included — the dashboard shows
	 * gross sales, not collected revenue).
	 *
	 * @param int[] $ids
	 */
	private static function sum_totals( array $ids ) : float {
		$sum = 0.0;
		foreach ( $ids as $id ) {
			$t   = Order::totals( $id );
			$sum += (float) ( $t['total'] ?? 0 );
		}
		return $sum;
	}

	private static function published_count( string $post_type ) : int {
		$counts = wp_count_posts( $post_type );
		if ( ! is_object( $counts ) ) { return 0; }
		return (int) ( $counts->publish ?? 0 );
	}
}
