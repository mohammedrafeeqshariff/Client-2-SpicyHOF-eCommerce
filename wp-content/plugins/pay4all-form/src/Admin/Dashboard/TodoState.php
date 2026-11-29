<?php
namespace Pay4All\Form\Admin\Dashboard;

use Pay4All\Form\PostTypes;
use Pay4All\Form\Admin\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Tracks the merchant's onboarding progress for the Tableau de bord checklist.
 *
 * Two kinds of state coexist:
 *   - Derived: computed from real data (e.g. "category created" = at least one
 *     term exists in p4all_product_cat). These are always fresh and need no
 *     write hooks.
 *   - Persisted: stored in the `p4all_form_todo_state` option, set when the
 *     merchant explicitly performs an action that doesn't leave a derivable
 *     trace (e.g. saved a settings tab, sent a test email).
 *
 * Keep the list of keys here as the single source of truth so the template,
 * the dashboard page and the various write-sites stay in sync.
 */
final class TodoState {

	public const OPTION = 'p4all_form_todo_state';

	// Persisted-only keys (no derived equivalent).
	public const KEY_LANGUAGES_DONE       = 'languages_done';
	public const KEY_VAT_DONE             = 'vat_done';
	public const KEY_ORDERS_DONE          = 'orders_done';
	public const KEY_DELIVERY_HOURS_DONE  = 'delivery_hours_done';
	public const KEY_TEST_EMAIL           = 'test_email_done';

	public static function mark_done( string $key ) : void {
		$state = self::raw_state();
		if ( ! empty( $state[ $key ] ) ) { return; }
		$state[ $key ] = 1;
		update_option( self::OPTION, $state, false );
	}

	public static function is_persisted_done( string $key ) : bool {
		$state = self::raw_state();
		return ! empty( $state[ $key ] );
	}

	/**
	 * @return array<string,bool>
	 */
	private static function raw_state() : array {
		$opt = get_option( self::OPTION, [] );
		return is_array( $opt ) ? $opt : [];
	}

	/**
	 * The full checklist, ordered as the user requested:
	 *   1) Régler le nom de la boutique
	 *   2) Définir les langues utilisées
	 *   3) Les numéros de commande
	 *   4) Tester les envois d'emails
	 *   5) Créer une catégorie de produit
	 *   6) Ajouter un produit
	 *   7) Régler la livraison
	 *   8) Créer un formulaire de commande
	 *
	 * @return array<int,array{key:string,label:string,done:bool,url:string}>
	 */
	public static function items() : array {
		return [
			[
				'key'   => 'shop_name',
				'label' => __( 'Set the shop name', 'pay4all-form' ),
				'done'  => trim( (string) Schema::get( 'merchant_name', '' ) ) !== '',
				'url'   => admin_url( 'admin.php?page=pay4all-form-settings&tab=general' ),
			],
			[
				'key'   => 'languages',
				'label' => __( 'Define languages used', 'pay4all-form' ),
				'done'  => self::is_persisted_done( self::KEY_LANGUAGES_DONE ),
				'url'   => admin_url( 'admin.php?page=pay4all-form-settings&tab=language' ),
			],
			[
				'key'   => 'vat',
				'label' => __( 'Configure VAT', 'pay4all-form' ),
				'done'  => self::is_persisted_done( self::KEY_VAT_DONE ),
				'url'   => admin_url( 'admin.php?page=pay4all-form-settings&tab=vat' ),
			],
			[
				'key'   => 'order_numbering',
				'label' => __( 'Set up order numbering', 'pay4all-form' ),
				'done'  => self::is_persisted_done( self::KEY_ORDERS_DONE ),
				'url'   => admin_url( 'admin.php?page=pay4all-form-settings&tab=orders' ),
			],
			[
				'key'   => 'delivery_hours',
				'label' => __( 'Configure delivery hours and locations', 'pay4all-form' ),
				'done'  => self::is_persisted_done( self::KEY_DELIVERY_HOURS_DONE ),
				'url'   => admin_url( 'admin.php?page=pay4all-form-settings&tab=delivery_hours' ),
			],
			[
				'key'   => 'test_email',
				'label' => __( 'Test email sending', 'pay4all-form' ),
				'done'  => self::is_persisted_done( self::KEY_TEST_EMAIL ),
				'url'   => admin_url( 'admin.php?page=pay4all-form-settings&tab=emails' ),
			],
			[
				'key'   => 'product',
				'label' => __( 'Add a product', 'pay4all-form' ),
				'done'  => self::has_any_post( PostTypes::PRODUCT ),
				'url'   => admin_url( 'edit.php?post_type=' . PostTypes::PRODUCT ),
			],
			[
				'key'   => 'delivery',
				'label' => __( 'Set up delivery', 'pay4all-form' ),
				'done'  => self::has_any_post( PostTypes::DELIVERY ),
				'url'   => admin_url( 'edit.php?post_type=' . PostTypes::DELIVERY ),
			],
			[
				'key'   => 'form',
				'label' => __( 'Create an order form', 'pay4all-form' ),
				'done'  => self::has_any_post( PostTypes::FORM ),
				'url'   => admin_url( 'edit.php?post_type=' . PostTypes::FORM ),
			],
			self::terms_step(),
		];
	}

	/**
	 * Étape « Modifier les conditions générales de vente ». La page est
	 * créée automatiquement à l'activation. L'étape passe à done dès que
	 * le commerçant l'a sauvegardée au moins une fois après création :
	 * c'est-à-dire que post_modified est postérieur à post_date (qui sont
	 * égaux à la création, puis post_modified s'incrémente à chaque save).
	 */
	private static function terms_step() : array {
		$settings = get_option( 'p4all_form_settings', [] );
		$page_id  = (int) ( ( is_array( $settings ) ? $settings : [] )['terms_page_id'] ?? 0 );
		$done = false;
		$url  = admin_url( 'options-general.php?page=p4all_form_settings' );
		if ( $page_id > 0 ) {
			$post = get_post( $page_id );
			if ( $post && $post->post_type === 'page' ) {
				$url      = (string) get_edit_post_link( $page_id, 'raw' );
				$created  = strtotime( (string) $post->post_date_gmt );
				$modified = strtotime( (string) $post->post_modified_gmt );
				// Tolérance d'une seconde pour les écarts de précision MySQL.
				$done = ( $modified - $created ) > 1;
			}
		}
		return [
			'key'   => 'terms',
			'label' => __( 'Edit the terms and conditions of sale', 'pay4all-form' ),
			'done'  => $done,
			'url'   => $url,
		];
	}

	private static function has_any_post( string $post_type ) : bool {
		$counts = wp_count_posts( $post_type );
		if ( ! is_object( $counts ) ) { return false; }
		foreach ( (array) $counts as $status => $n ) {
			if ( $status === 'auto-draft' ) { continue; }
			if ( (int) $n > 0 ) { return true; }
		}
		return false;
	}

}
