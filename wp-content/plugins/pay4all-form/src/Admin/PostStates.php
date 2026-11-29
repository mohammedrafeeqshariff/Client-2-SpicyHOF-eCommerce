<?php
namespace Pay4All\Form\Admin;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Ajoute un libellé « — Conditions générales de vente » à côté du titre
 * de la page CGV dans la liste WordPress des pages (wp-admin/edit.php
 * ?post_type=page), à l'image de ce que WordPress fait nativement pour
 * la page d'accueil ou la politique de confidentialité.
 *
 * La page CGV est identifiée par l'ID stocké dans `p4all_form_page_for_terms`
 * (renseigné à l'activation) avec fallback sur le réglage `terms_page_id`.
 */
final class PostStates {

	public static function register() : void {
		add_filter( 'display_post_states', [ self::class, 'tag' ], 10, 2 );
	}

	public static function tag( array $states, \WP_Post $post ) : array {
		if ( $post->post_type !== 'page' ) { return $states; }
		$terms_id = (int) get_option( 'p4all_form_page_for_terms', 0 );
		if ( $terms_id <= 0 ) {
			$settings = get_option( 'p4all_form_settings', [] );
			$terms_id = (int) ( ( is_array( $settings ) ? $settings : [] )['terms_page_id'] ?? 0 );
		}
		if ( $terms_id > 0 && (int) $post->ID === $terms_id ) {
			$states['p4all_terms'] = __( 'Page "Terms and Conditions of Sale"', 'pay4all-form' );
		}
		return $states;
	}
}
