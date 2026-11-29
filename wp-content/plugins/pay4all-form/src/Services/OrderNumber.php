<?php
namespace Pay4All\Form\Services;

use Pay4All\Form\Admin\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Atomically generates the next order number using a counter option,
 * guarded by a transient mutex to limit concurrent collisions.
 */
final class OrderNumber {

	public static function next() : string {
		$prefix    = (string) Schema::get( 'order_prefix', 'P4ALL' );
		$use_year  = (int) Schema::get( 'order_use_year', 1 );
		$start     = (int) Schema::get( 'order_start_number', 1 );

		// Simple lock to reduce race conditions on busy installs.
		$lock_key = 'p4all_form_order_lock';
		$waited   = 0;
		while ( get_transient( $lock_key ) && $waited < 5 ) {
			usleep( 100000 );
			$waited++;
		}
		set_transient( $lock_key, 1, 5 );

		$current = (int) get_option( 'p4all_form_order_counter', 0 );
		$next    = max( $current + 1, $start );
		update_option( 'p4all_form_order_counter', $next, false );

		delete_transient( $lock_key );

		$parts = array_filter( [
			$prefix !== '' ? $prefix : null,
			$use_year ? gmdate( 'Y' ) : null,
			str_pad( (string) $next, 6, '0', STR_PAD_LEFT ),
		] );

		return implode( '-', $parts );
	}
}
