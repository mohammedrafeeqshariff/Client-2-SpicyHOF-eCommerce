<?php
namespace Pay4All\Form\Domain;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Repository for the customer directory (`wp_p4all_customers`). One row
 * per unique email. Filled automatically by CustomerRecorder on every
 * thank-you view, plus manual admin imports.
 *
 * `opt_out_promo=1` is a merchant-facing marketing gate : transactional
 * confirmation e-mails ignore it, only future promotional campaigns
 * (built on top of this table) will honour the flag.
 */
final class Customer {

	public const SOURCE_ORDER   = 'order';
	public const SOURCE_IMPORT  = 'import';
	public const SOURCE_MANUAL  = 'manual';
	// Added for Pay4All WIN : rows created when a visitor enters a contest.
	// Kept as its own source so the merchant can filter contest leads from
	// buyers in the customer directory.
	public const SOURCE_CONTEST = 'contest';

	public static function table() : string {
		global $wpdb;
		return $wpdb->prefix . 'p4all_customers';
	}

	/**
	 * Upsert : INSERT when the email is new, UPDATE when it already
	 * exists. Non-empty fields overwrite empty ones ; existing non-empty
	 * fields are preserved unless a non-empty new value is supplied
	 * (avoids blanking a stored name when a later order arrives without
	 * one). `orders_count` auto-increments when $data['is_order'] is
	 * truthy. Returns the row id.
	 *
	 * @param array{
	 *   email?:string, firstname?:string, lastname?:string, phone?:string,
	 *   lang?:string, opt_out_promo?:int, source?:string, is_order?:bool,
	 *   last_form_id?:int, last_order_id?:int
	 * } $data
	 */
	public static function upsert( array $data ) : int {
		global $wpdb;
		$table = self::table();
		$email = strtolower( trim( (string) ( $data['email'] ?? '' ) ) );
		if ( $email === '' || ! is_email( $email ) ) { return 0; }

		$now = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is built from $wpdb->prefix + literal suffix.
		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s LIMIT 1", $email ), ARRAY_A );

		$firstname = trim( (string) ( $data['firstname'] ?? '' ) );
		$lastname  = trim( (string) ( $data['lastname']  ?? '' ) );
		$phone     = trim( (string) ( $data['phone']     ?? '' ) );
		$lang      = self::normalize_lang( (string) ( $data['lang'] ?? '' ) );
		$source    = (string) ( $data['source']          ?? self::SOURCE_ORDER );
		$is_order  = ! empty( $data['is_order'] );
		$form_id   = isset( $data['last_form_id'] )  ? (int) $data['last_form_id']  : null;
		$order_id  = isset( $data['last_order_id'] ) ? (int) $data['last_order_id'] : null;

		if ( $existing ) {
			$payload = [
				'firstname'  => $firstname !== '' ? $firstname : (string) $existing['firstname'],
				'lastname'   => $lastname  !== '' ? $lastname  : (string) $existing['lastname'],
				'phone'      => $phone     !== '' ? $phone     : (string) $existing['phone'],
				'lang'       => $lang      !== '' ? $lang      : (string) $existing['lang'],
				'updated_at' => $now,
			];
			if ( array_key_exists( 'opt_out_promo', $data ) ) {
				$payload['opt_out_promo'] = ! empty( $data['opt_out_promo'] ) ? 1 : 0;
			}
			// Backfill token if the row predates the unsubscribe_token column.
			if ( empty( $existing['unsubscribe_token'] ) ) {
				$payload['unsubscribe_token'] = self::generate_token();
			}
			if ( $is_order ) {
				$payload['orders_count'] = (int) $existing['orders_count'] + 1;
				if ( $form_id  !== null ) { $payload['last_form_id']  = $form_id;  }
				if ( $order_id !== null ) { $payload['last_order_id'] = $order_id; }
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, $payload, [ 'id' => (int) $existing['id'] ] );
			return (int) $existing['id'];
		}

		$payload = [
			'email'             => $email,
			'firstname'         => $firstname,
			'lastname'          => $lastname,
			'phone'             => $phone,
			'lang'              => $lang,
			'opt_out_promo'     => ! empty( $data['opt_out_promo'] ) ? 1 : 0,
			'unsubscribe_token' => self::generate_token(),
			'source'            => $source,
			'orders_count'      => $is_order ? 1 : 0,
			'last_form_id'      => $form_id,
			'last_order_id'     => $order_id,
			'created_at'        => $now,
			'updated_at'        => $now,
		];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert( $table, $payload );
		return (int) $wpdb->insert_id;
	}

	private static function normalize_lang( string $lang ) : string {
		$lang = strtolower( substr( trim( $lang ), 0, 2 ) );
		$supported = (array) \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES;
		return in_array( $lang, $supported, true ) ? $lang : '';
	}

	/**
	 * 40-char hex token used by future newsletter-unsubscribe links.
	 * Cryptographically strong ; the UNIQUE index on the column catches
	 * the astronomically improbable collision case.
	 */
	private static function generate_token() : string {
		try {
			return bin2hex( random_bytes( 20 ) );
		} catch ( \Throwable $e ) {
			return substr( sha1( wp_generate_password( 40, false ) . microtime( true ) ), 0, 40 );
		}
	}

	public static function find_by_email( string $email ) : ?array {
		global $wpdb;
		$email = strtolower( trim( $email ) );
		if ( $email === '' ) { return null; }
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s LIMIT 1", $email ), ARRAY_A );
		return $row ?: null;
	}

	public static function find_by_unsubscribe_token( string $token ) : ?array {
		global $wpdb;
		$token = trim( $token );
		if ( $token === '' || strlen( $token ) !== 40 ) { return null; }
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE unsubscribe_token = %s LIMIT 1", $token ), ARRAY_A );
		return $row ?: null;
	}

	public static function delete( int $id ) : void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::table(), [ 'id' => $id ] );
	}

	public static function find_by_id( int $id ) : ?array {
		global $wpdb;
		if ( $id <= 0 ) { return null; }
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Merchant-facing edit of a customer row. Only the profile fields the
	 * admin Customers screen exposes are updatable (email stays the row
	 * identity — changing it would need a full re-upsert). Empty strings
	 * clear the corresponding field.
	 *
	 * @param array<string,mixed> $data
	 */
	public static function update_by_id( int $id, array $data ) : void {
		global $wpdb;
		if ( $id <= 0 ) { return; }

		// Whitelist of writable columns. `company / address / npa / city
		// / country` only exist when pay4all-pro added them via its own
		// schema migration ; we filter out unknown columns just below so
		// the free plugin standalone doesn't hit an unknown-column error.
		$whitelist = [ 'firstname', 'lastname', 'phone', 'lang',
			'company', 'address', 'npa', 'city', 'country' ];

		$payload = [ 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ];
		foreach ( $whitelist as $key ) {
			if ( ! array_key_exists( $key, $data ) ) { continue; }
			$val = (string) $data[ $key ];
			if ( $key === 'lang' ) {
				$payload['lang'] = self::normalize_lang( $val );
				continue;
			}
			if ( $key === 'country' ) {
				$payload['country'] = strtoupper( trim( $val ) );
				continue;
			}
			$payload[ $key ] = trim( $val );
		}

		// Filter out columns that don't exist in the current schema so a
		// standalone free plugin (no Pro companion, no company/address
		// columns) doesn't throw an unknown-column error. Cached per
		// request via a static var.
		static $existing_cols = null;
		if ( $existing_cols === null ) {
			$table = self::table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix + literal suffix; SHOW COLUMNS has no user input to bind.
			$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );
			$existing_cols = is_array( $cols ) ? array_flip( $cols ) : [];
		}
		$payload = array_intersect_key( $payload, $existing_cols );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( self::table(), $payload, [ 'id' => $id ] );
	}

	public static function set_opt_out( int $id, bool $optout ) : void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			self::table(),
			[ 'opt_out_promo' => $optout ? 1 : 0, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ],
			[ 'id' => $id ]
		);
	}

	/**
	 * Sorted DESC by updated_at. $search filters on email / firstname /
	 * lastname / phone via LIKE %term%.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function list_rows( int $limit = 200, int $offset = 0, string $search = '' ) : array {
		global $wpdb;
		$table  = self::table();
		$search = trim( $search );
		// Assemble the SQL as a plain concatenation (not a string literal
		// with interpolation) so the Plugin Check InterpolatedNotPrepared
		// sniffer stops flagging the trusted table-name splice. The
		// table name comes from $wpdb->prefix + a literal suffix ; the
		// user-supplied search / limit / offset go through prepare()
		// below with proper %s / %d placeholders.
		if ( $search === '' ) {
			$sql = 'SELECT * FROM ' . $table . ' ORDER BY updated_at DESC LIMIT %d OFFSET %d';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name safe (prefix + literal) ; limit/offset via prepare().
			return (array) $wpdb->get_results( $wpdb->prepare( $sql, $limit, $offset ), ARRAY_A );
		}
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		$sql  = 'SELECT * FROM ' . $table
			. ' WHERE email LIKE %s OR firstname LIKE %s OR lastname LIKE %s OR phone LIKE %s'
			. ' ORDER BY updated_at DESC LIMIT %d OFFSET %d';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name safe (prefix + literal) ; user input via prepare() placeholders.
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $like, $like, $like, $like, $limit, $offset ), ARRAY_A );
	}

	public static function count_all() : int {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Number of customers who accept promotional e-mails
	 * (`opt_out_promo = 0`). Used by the newsletter admin page to display
	 * the estimated audience size before scheduling a campaign.
	 */
	public static function count_active_recipients() : int {
		global $wpdb;
		$table = self::table();
		$sql   = 'SELECT COUNT(*) FROM ' . $table . ' WHERE opt_out_promo = 0';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name safe (prefix + literal) ; no user input.
		return (int) $wpdb->get_var( $sql );
	}

	// -----------------------------------------------------------------
	// Stats helpers (Admin\Customers\StatsPage). All range parameters
	// expect a plain 'Y-m-d' date in the WP timezone ; NULL means « no
	// bound ». Both endpoints are inclusive on the calendar day.
	// -----------------------------------------------------------------

	/**
	 * Count customers created in the [$from ; $to] range, optionally
	 * scoped to a specific source ('order' / 'import' / 'manual').
	 * NULL bounds skip the corresponding filter.
	 */
	public static function count_created_in_range( ?string $from = null, ?string $to = null, ?string $source = null ) : int {
		global $wpdb;
		$table  = self::table();
		[ $where, $args ] = self::range_where( $from, $to, $source );
		$sql = 'SELECT COUNT(*) FROM ' . $table . $where;
		if ( empty( $args ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table built from $wpdb->prefix + literal ; $where is '' here (no user input).
			$val = $wpdb->get_var( $sql );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table safe ; user input passed via prepare()'s %s placeholders in $where.
			$val = $wpdb->get_var( $wpdb->prepare( $sql, $args ) );
		}
		return (int) $val;
	}

	/**
	 * Returns [ source => count ] for the given date range, including
	 * a `total` key. Used by the stats-page counter cards. Missing
	 * source keys are zero-filled so the merchant always sees the same
	 * three cards (order / import / manual) whatever the filter.
	 *
	 * @return array<string,int>
	 */
	public static function count_by_source_in_range( ?string $from = null, ?string $to = null ) : array {
		global $wpdb;
		$table  = self::table();
		[ $where, $args ] = self::range_where( $from, $to, null );
		$sql = 'SELECT source, COUNT(*) AS c FROM ' . $table . $where . ' GROUP BY source';
		if ( empty( $args ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table built from $wpdb->prefix + literal ; $where is '' here (no user input).
			$rows = (array) $wpdb->get_results( $sql, ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table safe ; user input passed via prepare()'s %s placeholders in $where.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		}

		$out = [
			self::SOURCE_ORDER   => 0,
			self::SOURCE_IMPORT  => 0,
			self::SOURCE_MANUAL  => 0,
			self::SOURCE_CONTEST => 0,
			'total'              => 0,
		];
		foreach ( $rows as $r ) {
			$src = (string) ( $r['source'] ?? '' );
			$cnt = (int) ( $r['c'] ?? 0 );
			if ( $src === '' ) { $src = self::SOURCE_ORDER; } // legacy rows w/o source
			if ( ! isset( $out[ $src ] ) ) { $out[ $src ] = 0; }
			$out[ $src ] += $cnt;
			$out['total'] += $cnt;
		}
		return $out;
	}

	/**
	 * Series : [ 'Y-m-d' => [ 'order' => int, 'import' => int, 'manual' => int, 'contest' => int ] ]
	 * ordered ascending. Zero-fills days that had no signup so the
	 * caller doesn't have to. When `$source` is set, the other source
	 * keys stay 0 (the chart then renders a single line).
	 *
	 * @return array<string,array{order:int,import:int,manual:int,contest:int}>
	 */
	public static function signups_by_day( ?string $from = null, ?string $to = null, ?string $source = null ) : array {
		global $wpdb;
		$table  = self::table();
		[ $where, $args ] = self::range_where( $from, $to, $source );
		$sql = 'SELECT DATE(created_at) AS d, source, COUNT(*) AS c FROM ' . $table
			. $where
			. ' GROUP BY DATE(created_at), source'
			. ' ORDER BY d ASC';
		if ( empty( $args ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table built from $wpdb->prefix + literal ; $where is '' here (no user input).
			$rows = (array) $wpdb->get_results( $sql, ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table safe ; user input passed via prepare()'s %s placeholders in $where.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		}

		if ( empty( $rows ) ) { return []; }

		$byday = [];
		foreach ( $rows as $r ) {
			$d   = (string) ( $r['d'] ?? '' );
			$src = (string) ( $r['source'] ?? '' );
			$cnt = (int)    ( $r['c'] ?? 0 );
			if ( $d === '' ) { continue; }
			if ( $src === '' || ! in_array( $src, [ self::SOURCE_ORDER, self::SOURCE_IMPORT, self::SOURCE_MANUAL, self::SOURCE_CONTEST ], true ) ) {
				$src = self::SOURCE_ORDER;
			}
			if ( ! isset( $byday[ $d ] ) ) {
				$byday[ $d ] = [
					self::SOURCE_ORDER   => 0,
					self::SOURCE_IMPORT  => 0,
					self::SOURCE_MANUAL  => 0,
					self::SOURCE_CONTEST => 0,
				];
			}
			$byday[ $d ][ $src ] += $cnt;
		}

		// Zero-fill missing days between the first and last so the SVG
		// chart's X axis reflects real elapsed time, not just days with
		// activity.
		try {
			$keys  = array_keys( $byday );
			$start = new \DateTimeImmutable( $keys[0] . 'T00:00:00', new \DateTimeZone( 'UTC' ) );
			$end   = new \DateTimeImmutable( end( $keys ) . 'T00:00:00', new \DateTimeZone( 'UTC' ) );
			$filled = [];
			for ( $d = $start; $d <= $end; $d = $d->modify( '+1 day' ) ) {
				$k = $d->format( 'Y-m-d' );
				$filled[ $k ] = $byday[ $k ] ?? [
					self::SOURCE_ORDER   => 0,
					self::SOURCE_IMPORT  => 0,
					self::SOURCE_MANUAL  => 0,
					self::SOURCE_CONTEST => 0,
				];
			}
			return $filled;
		} catch ( \Throwable $e ) {
			return $byday;
		}
	}

	/**
	 * Shared WHERE-clause builder for the stats helpers. Returns [$sql,
	 * $args] ready to feed prepare(). Accepts NULL for either bound.
	 *
	 * @return array{0:string, 1:array<int,mixed>}
	 */
	private static function range_where( ?string $from, ?string $to, ?string $source ) : array {
		$parts = [];
		$args  = [];
		if ( $from !== null && $from !== '' ) {
			$parts[] = 'created_at >= %s';
			$args[]  = $from . ' 00:00:00';
		}
		if ( $to !== null && $to !== '' ) {
			$parts[] = 'created_at <= %s';
			$args[]  = $to . ' 23:59:59';
		}
		if ( $source !== null && $source !== '' && in_array( $source, [ self::SOURCE_ORDER, self::SOURCE_IMPORT, self::SOURCE_MANUAL, self::SOURCE_CONTEST ], true ) ) {
			$parts[] = 'source = %s';
			$args[]  = $source;
		}
		if ( empty( $parts ) ) { return [ '', [] ]; }
		return [ ' WHERE ' . implode( ' AND ', $parts ), $args ];
	}

	/**
	 * Iterates through opted-in customers by ascending id, starting AFTER
	 * $after_id (0 = from the beginning). Returns up to $limit rows. Used
	 * by the newsletter spooler which walks the audience once per campaign
	 * — keeping a cursor on the last-processed id lets it resume between
	 * batches without re-scanning the whole table.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function list_for_newsletter( int $after_id = 0, int $limit = 20 ) : array {
		global $wpdb;
		$table = self::table();
		$sql   = 'SELECT * FROM ' . $table . ' WHERE opt_out_promo = 0 AND id > %d ORDER BY id ASC LIMIT %d';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name safe (prefix + literal) ; values via prepare().
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $after_id, $limit ), ARRAY_A );
	}

	/**
	 * Parses a merchant-pasted CSV textarea. Each line is one customer :
	 *   email, firstname, lastname, phone, lang (fr/de/it/en, optional)
	 * The lang token is auto-detected wherever it appears in the row, so
	 * a merchant can drop it in any position (or omit it entirely). The
	 * first is_email() token wins as the customer email. Header line is
	 * skipped. Returns [imported, updated, skipped].
	 *
	 * @return array{imported:int,updated:int,skipped:int}
	 */
	public static function import_csv_text( string $csv ) : array {
		$imported = 0;
		$updated  = 0;
		$skipped  = 0;
		if ( trim( $csv ) === '' ) { return [ 'imported' => 0, 'updated' => 0, 'skipped' => 0 ]; }

		$lines = preg_split( '/\r\n|\r|\n/', $csv );
		foreach ( (array) $lines as $line ) {
			$line = trim( (string) $line );
			if ( $line === '' ) { continue; }
			if ( stripos( $line, 'email' ) === 0 && strpos( $line, '@' ) === false ) {
				$skipped++;
				continue;
			}
			$parts = array_map( 'trim', explode( ',', $line ) );

			$email = '';
			foreach ( $parts as $i => $p ) {
				if ( is_email( $p ) ) {
					$email = $p;
					unset( $parts[ $i ] );
					break;
				}
			}
			if ( $email === '' ) { $skipped++; continue; }
			$parts = array_values( $parts );

			// Extract optional language token (2 chars matching supported set).
			$lang = '';
			foreach ( $parts as $i => $p ) {
				$candidate = self::normalize_lang( (string) $p );
				if ( $candidate !== '' ) {
					$lang = $candidate;
					unset( $parts[ $i ] );
					break;
				}
			}
			$parts     = array_values( $parts );
			$firstname = (string) ( $parts[0] ?? '' );
			$lastname  = (string) ( $parts[1] ?? '' );
			$phone     = (string) ( $parts[2] ?? '' );

			$existed = self::find_by_email( $email ) !== null;
			$id      = self::upsert( [
				'email'     => $email,
				'firstname' => $firstname,
				'lastname'  => $lastname,
				'phone'     => $phone,
				'lang'      => $lang,
				'source'    => self::SOURCE_IMPORT,
			] );
			if ( $id > 0 ) {
				if ( $existed ) { $updated++; } else { $imported++; }
			} else {
				$skipped++;
			}
		}
		return [ 'imported' => $imported, 'updated' => $updated, 'skipped' => $skipped ];
	}
}
