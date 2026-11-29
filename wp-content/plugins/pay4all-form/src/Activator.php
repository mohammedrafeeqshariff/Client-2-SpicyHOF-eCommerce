<?php
namespace Pay4All\Form;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Activator {

	// Bumped whenever a new rewrite rule is added OR an existing one
	// changes shape (path, token regex, …). Sites that already have the
	// plugin active will see the gap between this constant and the saved
	// option, and Endpoints::maybe_flush_rewrite_rules() will re-flush
	// automatically on the next admin_init — no manual deactivate /
	// reactivate dance.
	// v4: KYC pretty URL shortened from /p4all-kyc/<32 hex> to
	//     /kyc/<12 hex> so QR codes stay scannable on older phones.
	// v5: KYC subsystem moved to the dedicated pay4all-age plugin ;
	//     bump forces Endpoints::maybe_flush_rewrite_rules() to remove
	//     the now-orphan /kyc/<token> rule from customer sites.
	// v6: Ticket rewrite rules removed (tickets moved to the Pro plugin
	//     in 2.0.0). Bump forces existing sites to drop the stale
	//     /p4all-ticket/... rules from the cached option.
	public const REWRITE_VERSION = 6;

	public static function activate() : void {
		PostTypes::do_register();
		\Pay4All\Form\Admin\Orders\Statuses::do_register();
		self::migrate_from_pre_2_0_0();
		self::install_customers_table();
		self::install_promo_usages_table();
		\Pay4All\Form\Domain\TrainingStock::install();
		flush_rewrite_rules();
		update_option( 'p4all_form_rewrite_v', self::REWRITE_VERSION );

		$defaults = Admin\Settings\Schema::defaults();
		$current  = get_option( 'p4all_form_settings', [] );
		if ( ! is_array( $current ) ) { $current = []; }
		update_option( 'p4all_form_settings', array_merge( $defaults, $current ) );

		if ( ! get_option( 'p4all_form_order_counter' ) ) {
			add_option( 'p4all_form_order_counter', 0 );
		}

		if ( ! get_option( 'p4all_form_activated_at' ) ) {
			add_option( 'p4all_form_activated_at', time() );
		}

		self::maybe_create_terms_page();

		set_transient( 'p4all_form_show_welcome', 1, MINUTE_IN_SECONDS * 60 );
	}

	/**
	 * One-shot cleanup executed on every activation up to 2.0.0. Removes the
	 * artefacts of features that moved to the Pro plugin :
	 *
	 *   - custom tables wp_p4all_tickets and wp_p4all_abandoned_carts,
	 *   - all terms in the p4all_product_cat / p4all_product_brand taxonomies,
	 *   - all p4all_ticket posts,
	 *   - the hourly cron event p4all_abandoned_cart_tick.
	 *
	 * Idempotent : a second run finds nothing to delete and returns quickly.
	 * Guarded by a version option so re-installs on brand-new sites (where
	 * the tables never existed) short-circuit without touching the DB.
	 */
	public static function migrate_from_pre_2_0_0() : void {
		if ( (int) get_option( 'p4all_form_migrated_pro_split', 0 ) >= 1 ) { return; }
		global $wpdb;

		// Drop legacy custom tables — content moves to Pro if the merchant
		// installs it, otherwise it's simply gone (the merchant asked us to
		// remove these features in 2.0.0). SchemaChange is intentional : a
		// pre-2.0.0 install carries these tables and we want them gone once
		// the split is confirmed. Guarded by the `p4all_form_migrated_pro_split`
		// option so a second boot never re-fires.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one-shot uninstall DROP; table name from $wpdb->prefix + literal.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}p4all_tickets" );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one-shot uninstall DROP; table name from $wpdb->prefix + literal.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}p4all_abandoned_carts" );

		// Delete every ticket post ever created.
		$ticket_ids = get_posts( [
			'post_type'      => 'p4all_ticket',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		] );
		foreach ( (array) $ticket_ids as $tid ) {
			wp_delete_post( (int) $tid, true );
		}

		// Drop every term (and every relationship) in the two archived
		// taxonomies. wp_delete_term needs the taxonomy to be registered so
		// we run a raw DB pass, then rely on wp_cache_flush() to invalidate
		// the term-lookup caches on the next request.
		foreach ( [ 'p4all_product_cat', 'p4all_product_brand' ] as $tax ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-shot cleanup, no cache to invalidate for a taxonomy about to disappear.
			$tt_ids = $wpdb->get_col( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $tax ) );
			if ( empty( $tt_ids ) ) { continue; }
			$in = implode( ',', array_map( 'intval', $tt_ids ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $in built from an intval() map, no injection surface.
			$wpdb->query( "DELETE FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN ({$in})" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- same intval-only IN clause.
			$wpdb->query( "DELETE tt, t FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.term_taxonomy_id IN ({$in})" );
		}
		wp_cache_flush();

		// Kill the abandoned-cart cron event.
		$ts = wp_next_scheduled( 'p4all_abandoned_cart_tick' );
		if ( $ts ) { wp_unschedule_event( $ts, 'p4all_abandoned_cart_tick' ); }
		wp_clear_scheduled_hook( 'p4all_abandoned_cart_tick' );

		update_option( 'p4all_form_migrated_pro_split', 1 );
	}

	/**
	 * Customer directory : one row per unique email. Populated on every
	 * order thank-you view (via CustomerRecorder) plus manual admin
	 * imports. `opt_out_promo=1` blocks the merchant's marketing sends -
	 * the transactional order confirmation e-mails ignore this flag.
	 * `unsubscribe_token` powers the future one-click unsubscribe links.
	 */
	/**
	 * Promo-code usage history : one row per (promo_id, order_id).
	 * UNIQUE index guarantees a re-submission of the same order (TWINT
	 * retry, network glitch) doesn't double-count. Everything else is
	 * indexed for the two hot lookups : total-cap check (promo_id) and
	 * per-email-cap check (promo_id + email).
	 */
	public static function install_promo_usages_table() : void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = $wpdb->prefix . 'p4all_promo_usages';
		$charset = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			promo_id BIGINT(20) UNSIGNED NOT NULL,
			order_id BIGINT(20) UNSIGNED NOT NULL,
			code VARCHAR(64) NOT NULL DEFAULT '',
			email VARCHAR(190) NOT NULL DEFAULT '',
			discount_amount DECIMAL(12,4) NOT NULL DEFAULT 0,
			order_total DECIMAL(12,4) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY promo_order (promo_id, order_id),
			KEY promo_email (promo_id, email),
			KEY created_at (created_at)
		) {$charset};";
		dbDelta( $sql );
	}

	public static function install_customers_table() : void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = $wpdb->prefix . 'p4all_customers';
		$charset = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			email VARCHAR(190) NOT NULL DEFAULT '',
			firstname VARCHAR(100) NOT NULL DEFAULT '',
			lastname VARCHAR(100) NOT NULL DEFAULT '',
			phone VARCHAR(50) NOT NULL DEFAULT '',
			lang VARCHAR(8) NOT NULL DEFAULT '',
			opt_out_promo TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			unsubscribe_token CHAR(40) NOT NULL DEFAULT '',
			source VARCHAR(20) NOT NULL DEFAULT 'order',
			orders_count INT UNSIGNED NOT NULL DEFAULT 0,
			last_form_id BIGINT(20) UNSIGNED NULL,
			last_order_id BIGINT(20) UNSIGNED NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY email (email),
			UNIQUE KEY unsubscribe_token (unsubscribe_token),
			KEY opt_out_promo (opt_out_promo),
			KEY updated_at (updated_at)
		) {$charset};";
		dbDelta( $sql );
	}

	/**
	 * Creates the "Terms and Conditions of Sale" page at activation, in the
	 * current site language (FR/DE/IT/EN, EN fallback). Skipped if a page has
	 * already been picked in the settings (terms_page_id > 0 and pointing to
	 * an existing published page). Content comes from the HTML templates in
	 * templates/cgv/; the site URL is pre-filled, the remaining placeholders
	 * ([NOM_DE_L_ENTREPRISE], etc.) are left as-is for the merchant to
	 * complete. Titles stay hardcoded per language because activation may run
	 * before the plugin's .mo bundle is loaded.
	 */
	private static function maybe_create_terms_page() : void {
		$settings  = get_option( 'p4all_form_settings', [] );
		$existing  = (int) ( $settings['terms_page_id'] ?? 0 );
		if ( $existing > 0 ) {
			$post = get_post( $existing );
			if ( $post && $post->post_type === 'page' && $post->post_status === 'publish' ) {
				return;
			}
		}

		$lang = self::detect_lang();
		$file = P4ALL_FORM_PATH . 'templates/cgv/' . $lang . '.html';
		if ( ! is_readable( $file ) ) {
			$file = P4ALL_FORM_PATH . 'templates/cgv/fr.html';
			if ( ! is_readable( $file ) ) { return; }
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled plugin template, not user-supplied.
		$html = (string) file_get_contents( $file );
		// Resolve every known placeholder from the current settings
		// (merchant name / address / e-mail + website URL + update date).
		// Unknown placeholders like [FORME_JURIDIQUE] stay in the text so
		// the merchant can fill them by hand. Same helper is re-run when
		// the merchant edits their info in Settings > General.
		$html = \Pay4All\Form\Services\TermsPageSync::resolve( $html );

		$titles = [
			'fr' => 'Conditions générales de vente',
			'de' => 'Allgemeine Geschäftsbedingungen',
			'it' => 'Condizioni generali di vendita',
			'en' => 'Terms and Conditions of Sale',
		];

		$page_id = wp_insert_post( [
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $titles[ $lang ] ?? $titles['fr'],
			'post_content' => $html,
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		], true );

		if ( is_wp_error( $page_id ) || ! $page_id ) { return; }

		// Branche la page nouvellement créée dans les réglages et expose son
		// ID dans une option dédiée pour permettre au tag visuel
		// (display_post_states) de la repérer indépendamment du dropdown.
		$settings = is_array( $settings ) ? $settings : [];
		$settings['terms_page_id'] = (int) $page_id;
		update_option( 'p4all_form_settings', $settings );
		update_option( 'p4all_form_page_for_terms', (int) $page_id );
	}

	private static function detect_lang() : string {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$short  = strtolower( substr( (string) $locale, 0, 2 ) );
		return in_array( $short, [ 'fr', 'de', 'it', 'en' ], true ) ? $short : 'fr';
	}
}
