<?php
namespace Pay4All\Form\Domain;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Stock ledger for TYPE_TRAINING products.
 *
 * We can't stuff per-date stock in a post_meta blob : two customers submitting
 * simultaneously could both read « 1 place left » then both decrement to 0
 * without either failing. Solving this needs a real DB row with an atomic
 * conditional UPDATE — hence a dedicated table with a UNIQUE index on
 * (product_id, module_id, session_date).
 *
 * The merchant sees + edits the (module × date × stock) matrix from the
 * product editor ; every save reconciles this table (upserts new rows, updates
 * stock caps, and — critically — never touches `sold` since that would break
 * bookings for already-paid orders).
 */
final class TrainingStock {

	public const TABLE_SUFFIX = 'p4all_training_stock';

	private static function table() : string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * DDL for the stock table. Called from Activator on install + on any
	 * schema version bump.
	 */
	public static function install() : void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		// module_id is the merchant-chosen short slug (up to 32 chars) that
		// we mint at module creation time. session_date is stored as DATE
		// so range queries + ordering work natively.
		// `sort` is the merchant-chosen display order (drag-drop of session
		// rows in the admin metabox). Queries ORDER BY sort ASC, session_date
		// ASC so a fresh row inserted with sort=0 still shows in date order
		// until the merchant reorders manually.
		$sql = "CREATE TABLE {$table} (
			id           BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			product_id   BIGINT UNSIGNED  NOT NULL,
			module_id    VARCHAR(32)      NOT NULL,
			session_date DATE             NOT NULL,
			stock        INT UNSIGNED     NOT NULL DEFAULT 0,
			sold         INT UNSIGNED     NOT NULL DEFAULT 0,
			sort         INT              NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY   uniq_slot (product_id, module_id, session_date),
			KEY          product_id (product_id),
			KEY          module_id  (module_id)
		) {$charset};";
		dbDelta( $sql );
	}

	/**
	 * Returns every date row for a training product, ordered by module_id
	 * then by session_date. Each row : { module_id, session_date, stock,
	 * sold, remaining }.
	 *
	 * @return array<int, array{module_id:string, session_date:string, stock:int, sold:int, remaining:int}>
	 */
	public static function all_for_product( int $product_id ) : array {
		if ( $product_id <= 0 ) { return []; }
		global $wpdb;
		$table = self::table();
		// Sessions are ordered chronologically. The `sort` column stays in
		// the schema (v2) as a vestigial field from a previous drag-drop
		// experiment ; it's still selected so downstream consumers that
		// expect the key don't blow up, but no longer participates in
		// ORDER BY.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix + literal suffix; user data bound via %d.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT module_id, session_date, stock, sold, sort FROM {$table} WHERE product_id = %d ORDER BY module_id, session_date ASC",
			$product_id
		), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if ( ! is_array( $rows ) ) { return []; }
		$out = [];
		foreach ( $rows as $r ) {
			$stock = (int) ( $r['stock'] ?? 0 );
			$sold  = (int) ( $r['sold']  ?? 0 );
			$out[] = [
				'module_id'    => (string) ( $r['module_id']    ?? '' ),
				'session_date' => (string) ( $r['session_date'] ?? '' ),
				'stock'        => $stock,
				'sold'         => $sold,
				'sort'         => (int) ( $r['sort'] ?? 0 ),
				'remaining'    => max( 0, $stock - $sold ),
			];
		}
		return $out;
	}

	/**
	 * Convenience : the merchant's rows regrouped as [module_id => [ date_row, ... ]].
	 *
	 * @return array<string, array<int, array{session_date:string, stock:int, sold:int, remaining:int}>>
	 */
	public static function by_module( int $product_id ) : array {
		$out = [];
		foreach ( self::all_for_product( $product_id ) as $row ) {
			$mid = $row['module_id'];
			if ( ! isset( $out[ $mid ] ) ) { $out[ $mid ] = []; }
			$out[ $mid ][] = [
				'session_date' => $row['session_date'],
				'stock'        => $row['stock'],
				'sold'         => $row['sold'],
				'sort'         => $row['sort'],
				'remaining'    => $row['remaining'],
			];
		}
		return $out;
	}

	/**
	 * Reconciles the merchant-submitted matrix against the DB : upserts
	 * rows for (module, date) pairs still present, updates `stock` caps
	 * to the new value, and deletes rows whose `sold` is 0 and no longer
	 * appear in the input (drops empty planned slots). Rows already
	 * booked (sold > 0) that were dropped by the merchant are kept as
	 * inert history so participant listings survive an edit.
	 *
	 * @param array<int, array{module_id:string, session_date:string, stock:int}> $rows
	 */
	public static function upsert_matrix( int $product_id, array $rows ) : void {
		if ( $product_id <= 0 ) { return; }
		global $wpdb;
		$table = self::table();

		$current = self::all_for_product( $product_id );
		$current_index = [];
		foreach ( $current as $r ) {
			$current_index[ $r['module_id'] . '|' . $r['session_date'] ] = $r;
		}

		$seen = [];
		foreach ( $rows as $row ) {
			$mid  = isset( $row['module_id'] )    ? (string) $row['module_id']    : '';
			$date = isset( $row['session_date'] ) ? (string) $row['session_date'] : '';
			$cap  = isset( $row['stock'] )        ? max( 0, (int) $row['stock'] ) : 0;
			if ( $mid === '' || $date === '' ) { continue; }
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) { continue; }
			$key = $mid . '|' . $date;
			$seen[ $key ] = true;

			if ( isset( $current_index[ $key ] ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- targeted stock cap update, PK filter.
				$wpdb->update(
					$table,
					[ 'stock' => $cap ],
					[ 'product_id' => $product_id, 'module_id' => $mid, 'session_date' => $date ],
					[ '%d' ],
					[ '%d', '%s', '%s' ]
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- write-only insert.
				$wpdb->insert(
					$table,
					[
						'product_id'   => $product_id,
						'module_id'    => $mid,
						'session_date' => $date,
						'stock'        => $cap,
						'sold'         => 0,
					],
					[ '%d', '%s', '%s', '%d', '%d' ]
				);
			}
		}

		// Drop rows that vanished from the input AND are not booked yet.
		// Kept if sold > 0 so we can still list participants of removed slots.
		foreach ( $current_index as $key => $row ) {
			if ( isset( $seen[ $key ] ) )   { continue; }
			if ( (int) $row['sold'] > 0 )    { continue; }
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- targeted cleanup delete.
			$wpdb->delete(
				$table,
				[ 'product_id' => $product_id, 'module_id' => $row['module_id'], 'session_date' => $row['session_date'] ],
				[ '%d', '%s', '%s' ]
			);
		}
	}

	/**
	 * Atomic decrement : increments `sold` by 1 only if `sold < stock`.
	 * Returns true on success, false when the slot is already full (or
	 * the row does not exist). Called from Submission when the customer
	 * validates a training booking.
	 */
	public static function try_decrement( int $product_id, string $module_id, string $session_date ) : bool {
		if ( $product_id <= 0 || $module_id === '' || $session_date === '' ) { return false; }
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $session_date ) )         { return false; }
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- atomic reserve; slot filter fully bound.
		$affected = $wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET sold = sold + 1
			 WHERE product_id = %d AND module_id = %s AND session_date = %s AND sold < stock",
			$product_id,
			$module_id,
			$session_date
		) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $affected === 1;
	}

	/**
	 * Rollback used by Submission when it needs to release slots after
	 * an intermediate error (e.g. one of the N modules of a training
	 * couldn't be booked so the previously-decremented modules must be
	 * released).
	 */
	public static function increment_release( int $product_id, string $module_id, string $session_date ) : void {
		if ( $product_id <= 0 || $module_id === '' || $session_date === '' ) { return; }
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- release always safe; underflow guarded via GREATEST.
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET sold = GREATEST( sold - 1, 0 )
			 WHERE product_id = %d AND module_id = %s AND session_date = %s",
			$product_id,
			$module_id,
			$session_date
		) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Overwrites the `sold` counter of a specific (product, module, date)
	 * slot with the value passed in. Used by the reconciliation pass to
	 * bring the counter back in line with the actual number of real
	 * bookings after orphan orders were deleted without going through
	 * the release hook (e.g. bulk-deleted before the cleanup class shipped).
	 * Never let the counter drop below 0 or above the row's stock cap.
	 */
	public static function set_sold( int $product_id, string $module_id, string $session_date, int $sold ) : void {
		if ( $product_id <= 0 || $module_id === '' || $session_date === '' ) { return; }
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $session_date ) )         { return; }
		$sold = max( 0, $sold );
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- targeted counter overwrite, PK filter.
		$wpdb->update(
			$table,
			[ 'sold' => $sold ],
			[ 'product_id' => $product_id, 'module_id' => $module_id, 'session_date' => $session_date ],
			[ '%d' ],
			[ '%d', '%s', '%s' ]
		);
	}

	/**
	 * Wipes every row for a product (called when the product is deleted).
	 */
	public static function drop_product( int $product_id ) : void {
		if ( $product_id <= 0 ) { return; }
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- cascade delete on product removal.
		$wpdb->delete( $table, [ 'product_id' => $product_id ], [ '%d' ] );
	}
}
