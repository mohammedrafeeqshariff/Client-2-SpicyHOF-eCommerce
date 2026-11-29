<?php
namespace Pay4All\Form\Frontend;

use Pay4All\Form\Domain\Customer;
use Pay4All\Form\Domain\Order;
use Pay4All\Form\Domain\Language;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Hooks the shared `p4all_thankyou_view` action to upsert the ordering
 * customer into wp_p4all_customers. Same hook the free plugin fires
 * from Shortcode::render_thankyou() once per page load.
 *
 * Never overwrites `opt_out_promo` : a merchant upload / manual toggle
 * keeps precedence over the automatic capture.
 */
final class CustomerRecorder {

	public static function register() : void {
		add_action( 'p4all_thankyou_view', [ self::class, 'on_thankyou_view' ], 20, 2 );
	}

	public static function on_thankyou_view( int $order_id, string $number = '' ) : void {
		unset( $number );
		if ( $order_id <= 0 ) { return; }

		$customer = (array) Order::customer( $order_id );
		if ( empty( $customer ) ) { return; }

		// Same detection strategy as the abandoned-cart cleaner : first
		// customer value that passes is_email() wins ; fallback on
		// $customer['email'].
		$email = '';
		foreach ( $customer as $value ) {
			if ( ! is_scalar( $value ) ) { continue; }
			$str = trim( (string) $value );
			if ( $str !== '' && is_email( $str ) ) {
				$email = $str;
				break;
			}
		}
		if ( $email === '' && isset( $customer['email'] ) && is_email( (string) $customer['email'] ) ) {
			$email = (string) $customer['email'];
		}
		if ( $email === '' ) { return; }

		$firstname = self::pick( $customer, [ 'firstname', 'first_name', 'prenom', 'first' ] );
		$lastname  = self::pick( $customer, [ 'lastname',  'last_name',  'nom',    'last'  ] );
		$phone     = self::pick( $customer, [ 'phone',     'tel',        'telephone' ] );

		$form_id = (int) Order::form_id( $order_id );

		// Language stashed by Submission on `_p4all_lang` (the locale the
		// customer was browsing in at submit time). Falls back to the
		// current request locale for orders created before the meta shipped.
		$lang = (string) get_post_meta( $order_id, '_p4all_lang', true );
		if ( $lang === '' ) {
			$lang = (string) Language::current();
		}

		Customer::upsert( [
			'email'         => $email,
			'firstname'     => $firstname,
			'lastname'      => $lastname,
			'phone'         => $phone,
			'lang'          => $lang,
			'source'        => Customer::SOURCE_ORDER,
			'is_order'      => true,
			'last_form_id'  => $form_id > 0 ? $form_id : null,
			'last_order_id' => $order_id,
		] );
	}

	private static function pick( array $customer, array $keys ) : string {
		foreach ( $keys as $k ) {
			if ( isset( $customer[ $k ] ) ) {
				$v = trim( (string) $customer[ $k ] );
				if ( $v !== '' ) { return $v; }
			}
		}
		return '';
	}
}
