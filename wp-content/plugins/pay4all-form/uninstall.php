<?php
/**
 * Pay4All Form — uninstall.
 *
 * Honors the user setting: only purge data when "delete_on_uninstall" is enabled.
 * Always keeps content unless the option is explicitly set.
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- file runs once in WP uninstall scope; variables are local to that single invocation, not true globals.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }

$settings = get_option( 'p4all_form_settings', [] );
$delete   = is_array( $settings ) && ! empty( $settings['delete_on_uninstall'] );

if ( ! $delete ) {
	return;
}

global $wpdb;

$post_types = [ 'p4all_form', 'p4all_product', 'p4all_delivery', 'p4all_order' ];
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-shot uninstall, no point caching.
$ids = $wpdb->get_col( $wpdb->prepare(
	"SELECT ID FROM {$wpdb->posts} WHERE post_type IN (" . implode( ',', array_fill( 0, count( $post_types ), '%s' ) ) . ')',
	...$post_types
) );

foreach ( (array) $ids as $id ) {
	wp_delete_post( (int) $id, true );
}

delete_option( 'p4all_form_settings' );
delete_option( 'p4all_form_order_counter' );
delete_option( 'p4all_form_activated_at' );
delete_option( 'p4all_form_migrated_pro_split' );
delete_option( 'p4all_form_rewrite_v' );
delete_option( 'p4all_form_page_for_terms' );
delete_transient( 'p4all_form_show_welcome' );

// Per-user dismissals
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-shot uninstall.
$wpdb->query( $wpdb->prepare(
	"DELETE FROM {$wpdb->usermeta} WHERE meta_key = %s",
	'p4all_form_pro_notice_dismissed'
) );

// Legacy custom tables + cron (installed by pre-2.0.0 versions of the plugin).
// Safe to run unconditionally: DROP TABLE IF EXISTS is a no-op when the table
// isn't there, wp_clear_scheduled_hook() is a no-op when the hook isn't queued.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-shot uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}p4all_tickets" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}p4all_abandoned_carts" );
// phpcs:enable

if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	wp_clear_scheduled_hook( 'p4all_abandoned_cart_tick' );
}
