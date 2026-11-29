<?php
namespace Pay4All\Form\Services;

use Pay4All\Form\Domain\Form;
use Pay4All\Form\Domain\Product;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Server-side validation of a submitted form. Returns sanitized data + errors.
 */
final class Validator {

	/**
	 * @param array<string,mixed> $input  raw POST
	 * @return array{ok:bool,errors:array<int,string>,customer:array<string,mixed>,items:array,delivery_id:int,subtotal:float}
	 */
	public static function validate( int $form_id, array $input ) : array {
		$errors = [];

		// Form fields
		$customer = [];
		$fields   = Form::fields( $form_id );
		foreach ( $fields as $f ) {
			if ( empty( $f['enabled'] ) ) { continue; }
			$key = $f['key'];
			$val = isset( $input['fields'][ $key ] ) ? $input['fields'][ $key ] : '';

			if ( in_array( $f['type'], [ 'paragraph', 'divider', 'hidden' ], true ) ) {
				continue;
			}

			if ( is_array( $val ) ) {
				$val = array_map( 'sanitize_text_field', array_map( 'wp_unslash', $val ) );
				$val = array_values( array_filter( $val ) );
				$empty = empty( $val );
			} else {
				$val   = sanitize_textarea_field( wp_unslash( (string) $val ) );
				$empty = trim( $val ) === '';
			}

			if ( ! empty( $f['required'] ) && $empty ) {
				/* translators: %s = field label */
				$errors[] = sprintf( __( 'The "%s" field is required.', 'pay4all-form' ), $f['label'] );
				continue;
			}

			if ( $f['type'] === 'email' && ! $empty && ! is_email( (string) $val ) ) {
				/* translators: %s = field label */
				$errors[] = sprintf( __( '"%s" must be a valid email address.', 'pay4all-form' ), $f['label'] );
			}

			// « npa » type : strip whitespace, uppercase, alnum + « - » only,
			// 2..10 chars. Matches what slot_booking sanitises against the
			// allow-list so a customer typing « 2000 » or « 2000 » with a
			// stray space both round-trip correctly.
			if ( $f['type'] === 'npa' && ! $empty ) {
				$val = strtoupper( preg_replace( '/[^A-Z0-9-]/i', '', (string) $val ) ?? '' );
				if ( strlen( $val ) < 2 || strlen( $val ) > 10 ) {
					/* translators: %s = field label */
					$errors[] = sprintf( __( '« %s » must be a valid postal code.', 'pay4all-form' ), $f['label'] );
				}
			}

			// « country » type : value must be an ISO-3166-1 alpha-2 code
			// present in the merchant's commerce_countries whitelist
			// (front-end forces the required flag when 2+ options are
			// available, auto-fills the single option ; a hand-crafted
			// POST that bypasses the picker still has to pass this).
			if ( $f['type'] === 'country' ) {
				$val = strtoupper( (string) $val );
				$empty = $val === '';
				$country_whitelist = \Pay4All\Form\Admin\Settings\Schema::commerce_countries( \Pay4All\Form\Domain\Language::current() );
				if ( ! $empty && ! isset( $country_whitelist[ $val ] ) ) {
					/* translators: %s = field label */
					$errors[] = sprintf( __( '"%s" must be a country from the allowed list.', 'pay4all-form' ), $f['label'] );
					$val = '';
					$empty = true;
				}
				// 2+ countries => picking one is mandatory even if the
				// admin left required=0. Single country auto-fills so it's
				// never empty in practice.
				if ( count( $country_whitelist ) > 1 && $empty ) {
					/* translators: %s = field label */
					$errors[] = sprintf( __( 'The "%s" field is required.', 'pay4all-form' ), $f['label'] );
				}
				// Single-country fallback : if the picker was hidden and the
				// browser submitted nothing, auto-fill server-side so
				// downstream code doesn't have to null-check.
				if ( count( $country_whitelist ) === 1 && $empty ) {
					$val = (string) array_key_first( $country_whitelist );
				}
			}

			$customer[ $key ] = $val;
		}

		// URL-injected extras (?casier=44...). The form template renders
		// these as `p4all_fields[<key>]=<value>` alongside the declared
		// fields, so they land here in $input['fields'] with keys the loop
		// above did not process. Accept them one by one under strict rules :
		//   - Key : letters+digits+_-, 1..40 chars, does NOT start with
		//     `p4all_` or `_`, and is not in the reserved list.
		//   - Value : `[A-Za-z0-9 -]{1,64}`, single string only.
		// Anything failing either check is silently dropped - a hostile
		// POST that manufactures an unknown key just gets it discarded.
		$declared_keys = [];
		foreach ( $fields as $fdecl ) {
			$fkey = (string) ( $fdecl['key'] ?? '' );
			if ( $fkey !== '' ) { $declared_keys[ $fkey ] = true; }
		}
		$raw_fields = isset( $input['fields'] ) && is_array( $input['fields'] ) ? $input['fields'] : [];
		foreach ( $raw_fields as $raw_key => $raw_val ) {
			$k = sanitize_key( (string) $raw_key );
			if ( isset( $declared_keys[ $k ] ) )                                       { continue; }
			if ( ! \Pay4All\Form\Frontend\Shortcode::is_injectable_key( $k ) )         { continue; }
			if ( is_array( $raw_val ) )                                                { continue; }
			$v = sanitize_text_field( (string) $raw_val );
			if ( ! \Pay4All\Form\Frontend\Shortcode::is_injectable_value( $v ) )       { continue; }
			$customer[ $k ] = $v;
		}

		// Products
		$products_in       = isset( $input['products'] )       && is_array( $input['products'] )       ? $input['products']       : [];
		$variations_in     = isset( $input['variations'] )     && is_array( $input['variations'] )     ? $input['variations']     : [];
		$addons_in         = isset( $input['addons'] )         && is_array( $input['addons'] )         ? $input['addons']         : [];
		$addon_messages_in = isset( $input['addon_messages'] ) && is_array( $input['addon_messages'] ) ? $input['addon_messages'] : [];
		$donations_in      = isset( $input['donations'] )      && is_array( $input['donations'] )      ? $input['donations']      : [];
		$subscriptions_in  = isset( $input['subscriptions'] )  && is_array( $input['subscriptions'] )  ? $input['subscriptions']  : [];
		$giftcards_in      = isset( $input['giftcards'] )      && is_array( $input['giftcards'] )      ? $input['giftcards']      : [];
		$giftcard_fields_in = isset( $input['giftcard_fields'] ) && is_array( $input['giftcard_fields'] ) ? $input['giftcard_fields'] : [];
		$quantities        = [];
		// Resolved [ product_id => float ] map of picked donation amounts,
		// forwarded to Totals so it can freeze the customer's pick as the
		// item unit_price. Non-donation products don't appear.
		$donations         = [];
		// Resolved [ product_id => [ 'interval' => string, 'amount' => float ] ]
		// for TYPE_SUBSCRIPTION products so Totals can freeze the picked
		// interval + charged price on the item.
		$subscriptions     = [];
		// Resolved [ product_id => [ amount, sender_name, recipient_name,
		// recipient_email, message ] ] for TYPE_GIFTCARD products.
		$giftcards         = [];
		// Resolved [ product_id => [ group_id => variation_id ] ] passed
		// through to Totals. Optional groups the customer skipped never
		// enter the map — Totals interprets an absent key as « nothing
		// picked for that group ».
		$variations        = [];
		// Resolved [ product_id => [ addon_id, addon_id, … ] ]. Empty
		// arrays mean no add-on picked for that product. Order preserved
		// so single-mode groups end up first-wins on collisions.
		$addons            = [];
		// Resolved [ product_id => [ addon_id => "customer message" ] ].
		$addon_messages    = [];
		foreach ( $products_in as $pid => $qty ) {
			$pid = (int) $pid;
			$qty = (int) $qty;
			if ( $pid <= 0 || $qty <= 0 ) { continue; }
			$post = get_post( $pid );
			if ( ! $post || $post->post_type !== \Pay4All\Form\PostTypes::PRODUCT ) { continue; }

			$step = Product::qty_step( $pid );
			$min  = Product::min_qty( $pid );
			$max  = Product::max_qty( $pid );

			// Donation products : ignore qty (always 1) + step/min/max, and
			// pin the customer's picked amount to the item so Totals bills the
			// donation for what they actually chose. The amount must either
			// match a preset palier OR fall in the free-amount range when the
			// merchant enabled it. Missing / invalid = reject the item so a
			// tampered payload can't sneak a 0 CHF donation past the server.
			// Subscription products : qty always 1, price = picked interval's
			// promo (or normal when no promo). The interval must be one the
			// merchant actually enabled ; otherwise reject the item.
			if ( Product::is_subscription( $pid ) ) {
				$sub_interval = isset( $subscriptions_in[ $pid ] ) ? sanitize_key( (string) $subscriptions_in[ $pid ] ) : '';
				$sub_intervals = Product::subscription_intervals( $pid );
				if ( $sub_interval === '' || ! isset( $sub_intervals[ $sub_interval ] ) ) {
					/* translators: %s = product title */
					$errors[] = sprintf( __( '« %s »: please pick a billing interval.', 'pay4all-form' ), $post->post_title );
					continue;
				}
				$sub_row      = $sub_intervals[ $sub_interval ];
				$sub_charged  = $sub_row['price_promo'] > 0 ? (float) $sub_row['price_promo'] : (float) $sub_row['price_normal'];
				$sub_charged  = round( $sub_charged, 2 );
				if ( $sub_charged <= 0 ) {
					/* translators: %s = product title */
					$errors[] = sprintf( __( '« %s »: this subscription has no price for the picked interval.', 'pay4all-form' ), $post->post_title );
					continue;
				}
				$subscriptions[ $pid ] = [
					'interval' => $sub_interval,
					'amount'   => $sub_charged,
				];
				$quantities[ $pid ] = 1;
				continue;
			}

			if ( Product::is_donation( $pid ) ) {
				$raw_amt = isset( $donations_in[ $pid ] ) ? (float) $donations_in[ $pid ] : 0.0;
				$raw_amt = round( $raw_amt, 2 );
				if ( $raw_amt <= 0 ) {
					/* translators: %s = product title */
					$errors[] = sprintf( __( '« %s »: please pick a donation amount.', 'pay4all-form' ), $post->post_title );
					continue;
				}
				$paliers = Product::donation_amounts( $pid );
				$is_preset = false;
				foreach ( $paliers as $p_amt ) {
					if ( abs( ( (float) $p_amt ) - $raw_amt ) < 0.005 ) { $is_preset = true; break; }
				}
				if ( ! $is_preset && ! Product::donation_free_enabled( $pid ) ) {
					/* translators: %s = product title */
					$errors[] = sprintf( __( '« %s »: this donation amount is not allowed.', 'pay4all-form' ), $post->post_title );
					continue;
				}
				$donations[ $pid ]  = $raw_amt;
				$quantities[ $pid ] = 1;
				continue;
			}

			// Gift-card product : same amount-picking semantics as a donation
			// (preset amount or free amount, qty always kept as passed so a
			// merchant can sell « 5 x 50 CHF » in one shot). Additionally we
			// capture the sender name, recipient e-mail / name and optional
			// message. Recipient e-mail is REQUIRED so the delivery mail can
			// actually be sent.
			if ( Product::is_giftcard( $pid ) ) {
				$raw_amt = isset( $giftcards_in[ $pid ] ) ? (float) $giftcards_in[ $pid ] : 0.0;
				$raw_amt = round( $raw_amt, 2 );
				if ( $raw_amt <= 0 ) {
					/* translators: %s = product title */
					$errors[] = sprintf( __( '« %s »: please pick a gift-card amount.', 'pay4all-form' ), $post->post_title );
					continue;
				}
				// Single mode : the merchant persisted exactly one amount ;
				// we accept it verbatim. Multiple mode : the buyer must
				// pick one of the tiers (or the free amount when enabled).
				$mode    = Product::giftcard_mode( $pid );
				$paliers = Product::giftcard_amounts( $pid );
				$is_preset = false;
				foreach ( $paliers as $p_amt ) {
					if ( abs( ( (float) $p_amt ) - $raw_amt ) < 0.005 ) { $is_preset = true; break; }
				}
				if ( $mode === Product::GIFTCARD_MODE_SINGLE ) {
					if ( ! $is_preset ) {
						/* translators: %s = product title */
						$errors[] = sprintf( __( '« %s »: this gift-card amount is not allowed.', 'pay4all-form' ), $post->post_title );
						continue;
					}
				} else {
					if ( ! $is_preset && ! Product::giftcard_free_enabled( $pid ) ) {
						/* translators: %s = product title */
						$errors[] = sprintf( __( '« %s »: this gift-card amount is not allowed.', 'pay4all-form' ), $post->post_title );
						continue;
					}
				}

				$raw_fields = isset( $giftcard_fields_in[ $pid ] ) && is_array( $giftcard_fields_in[ $pid ] )
					? $giftcard_fields_in[ $pid ]
					: [];
				$rcpt_email = isset( $raw_fields['recipient_email'] ) ? sanitize_email( (string) $raw_fields['recipient_email'] ) : '';
				$rcpt_name  = isset( $raw_fields['recipient_name'] )  ? sanitize_text_field( (string) $raw_fields['recipient_name'] )  : '';
				$sender     = isset( $raw_fields['sender_name'] )     ? sanitize_text_field( (string) $raw_fields['sender_name'] )     : '';
				$message    = isset( $raw_fields['message'] )         ? sanitize_textarea_field( (string) $raw_fields['message'] )     : '';

				// Three fields REQUIRED : the buyer's name (printed in the
				// recipient e-mail as « X sent you a gift card »), the
				// recipient's name (printed as « Hello Y ») and a valid
				// recipient e-mail (delivery address, must pass is_email).
				// The message stays optional.
				if ( trim( $sender ) === '' ) {
					/* translators: %s = product title */
					$errors[] = sprintf( __( '« %s »: please enter your name (« From ») so the recipient knows who sent the card.', 'pay4all-form' ), $post->post_title );
					continue;
				}
				if ( trim( $rcpt_name ) === '' ) {
					/* translators: %s = product title */
					$errors[] = sprintf( __( '« %s »: please enter the recipient name.', 'pay4all-form' ), $post->post_title );
					continue;
				}
				if ( ! is_email( $rcpt_email ) ) {
					/* translators: %s = product title */
					$errors[] = sprintf( __( '« %s »: please enter a valid recipient e-mail so we can deliver the card.', 'pay4all-form' ), $post->post_title );
					continue;
				}

				$giftcards[ $pid ] = [
					'amount'          => $raw_amt,
					'sender_name'     => $sender,
					'recipient_name'  => $rcpt_name,
					'recipient_email' => $rcpt_email,
					'message'         => $message,
				];
				// Qty always 1 (same story as subscription) : one card per
				// checkout, one recipient e-mail captured on the item. Buyers
				// who want several cards for different recipients place
				// several orders (each with distinct recipient fields).
				$quantities[ $pid ] = 1;
				continue;
			}

			// For variable products : validate every REQUIRED group has a
			// picked-and-in-stock option ; ignore absent optional groups ;
			// cap the effective max by the tightest per-option stock across
			// picked options.
			if ( Product::is_variable( $pid ) ) {
				$groups = Product::variation_groups( $pid );
				if ( empty( $groups ) ) {
					/* translators: %s = product title */
					$errors[] = sprintf( __( '« %s »: this product has no configured variations.', 'pay4all-form' ), $post->post_title );
					continue;
				}
				$picked_map = isset( $variations_in[ $pid ] ) && is_array( $variations_in[ $pid ] ) ? $variations_in[ $pid ] : [];
				$resolved   = [];
				$group_error = false;
				foreach ( $groups as $g ) {
					$gid = (string) $g['id'];
					$vid = isset( $picked_map[ $gid ] ) ? sanitize_key( (string) $picked_map[ $gid ] ) : '';
					if ( $vid === '' ) {
						if ( ! empty( $g['required'] ) ) {
							$errors[] = sprintf(
								/* translators: 1: product title, 2: group title */
								__( '« %1$s »: choose an option for « %2$s ».', 'pay4all-form' ),
								$post->post_title,
								Product::group_title( $g ) ?: __( 'Group', 'pay4all-form' )
							);
							$group_error = true;
						}
						continue; // optional group left blank → OK
					}
					$opt = null;
					foreach ( $g['options'] as $o ) {
						if ( (string) $o['id'] === $vid ) { $opt = $o; break; }
					}
					if ( $opt === null ) {
						$errors[] = sprintf(
							/* translators: 1: product title, 2: group title */
							__( '« %1$s »: invalid option for « %2$s ».', 'pay4all-form' ),
							$post->post_title,
							Product::group_title( $g ) ?: __( 'Group', 'pay4all-form' )
						);
						$group_error = true;
						continue;
					}
					if ( Product::variation_is_out_of_stock( $opt ) ) {
						$errors[] = sprintf(
							/* translators: 1: product title, 2: option label */
							__( '« %1$s »: « %2$s » is out of stock.', 'pay4all-form' ),
							$post->post_title,
							Product::variation_label( $opt )
						);
						$group_error = true;
						continue;
					}
					if ( $opt['stock_qty'] !== null ) {
						$max = $max > 0 ? min( $max, (int) $opt['stock_qty'] ) : (int) $opt['stock_qty'];
					}
					$resolved[ $gid ] = (string) $opt['id'];
				}
				if ( $group_error ) { continue; }
				$variations[ $pid ] = $resolved;

				// Combo stock check : when at least one group is stock-managed,
				// the matrix wins over per-option stock. Missing / unlimited
				// combos are silently allowed. Explicit out_of_stock or a
				// combo with < qty available cancels the item.
				$combo_left = Product::combo_stock_left( $pid, $resolved );
				if ( $combo_left !== null ) {
					if ( $combo_left <= 0 ) {
						/* translators: %s = product title */
						$errors[] = sprintf( __( '« %s »: this combination is out of stock.', 'pay4all-form' ), $post->post_title );
						continue;
					}
					$max = $max > 0 ? min( $max, (int) $combo_left ) : (int) $combo_left;
				}
			}

			if ( $step > 1 && ( $qty % $step ) !== 0 ) {
				/* translators: 1: product title, 2: quantity step */
				$errors[] = sprintf( __( '"%1$s": quantity in steps of %2$d.', 'pay4all-form' ), $post->post_title, $step );
				continue;
			}
			if ( $min > 0 && $qty < $min ) {
				/* translators: 1: product title, 2: minimum quantity */
				$errors[] = sprintf( __( '"%1$s": minimum %2$d.', 'pay4all-form' ), $post->post_title, $min );
				continue;
			}
			if ( $max > 0 && $qty > $max ) {
				/* translators: 1: product title, 2: maximum quantity */
				$errors[] = sprintf( __( '"%1$s": maximum %2$d.', 'pay4all-form' ), $post->post_title, $max );
				continue;
			}

			// Add-on option GROUPS : the POST payload is
			// [ product_id => [ group_id => option_id | [ option_id, … ] ] ].
			// Walk the product's configured groups, keep only picks that
			// resolve to a real option in the matching group. Single-mode
			// groups are capped to the first valid pick (defensive against
			// tampered payloads with multiple values).
			$picked_addons_map = isset( $addons_in[ $pid ] ) && is_array( $addons_in[ $pid ] ) ? $addons_in[ $pid ] : [];
			$msgs_map_raw      = isset( $addon_messages_in[ $pid ] ) && is_array( $addon_messages_in[ $pid ] ) ? $addon_messages_in[ $pid ] : [];
			if ( ! empty( $picked_addons_map ) ) {
				$resolved_addons = [];
				$resolved_msgs   = [];
				foreach ( Product::addon_groups( $pid ) as $ag ) {
					$gid = (string) $ag['id'];
					if ( ! isset( $picked_addons_map[ $gid ] ) ) { continue; }
					$raw = $picked_addons_map[ $gid ];
					$candidates = is_array( $raw ) ? $raw : [ $raw ];
					$valid_option_ids = [];
					foreach ( $ag['options'] as $opt ) { $valid_option_ids[ (string) $opt['id'] ] = $opt; }
					$cap = ( $ag['mode'] === 'single' ) ? 1 : PHP_INT_MAX;
					$picked_for_group = 0;
					foreach ( $candidates as $aid_raw ) {
						if ( $picked_for_group >= $cap ) { break; }
						$aid = sanitize_key( (string) $aid_raw );
						if ( $aid === '' || ! isset( $valid_option_ids[ $aid ] ) ) { continue; }
						if ( in_array( $aid, $resolved_addons, true ) ) { continue; }
						$opt_def = $valid_option_ids[ $aid ];
						$resolved_addons[] = $aid;
						$picked_for_group++;
						// If this option allows a message AND the customer
						// typed one, sanitise + attach.
						$typed_msg = '';
						if ( ! empty( $opt_def['allow_message'] )
							&& isset( $msgs_map_raw[ $aid ] ) ) {
							$typed_msg = sanitize_textarea_field( (string) $msgs_map_raw[ $aid ] );
							$typed_msg = mb_substr( $typed_msg, 0, 500 );
							if ( $typed_msg !== '' ) { $resolved_msgs[ $aid ] = $typed_msg; }
						}
						// Message is mandatory — reject when empty. Mirrors the
						// client-side gate + prevents tampered payloads from
						// bypassing the requirement.
						if ( ! empty( $opt_def['allow_message'] )
							&& ! empty( $opt_def['message_required'] )
							&& $typed_msg === '' ) {
							$errors[] = sprintf(
								/* translators: %s = add-on option title */
								__( 'Please fill in the required message for the « %s » option.', 'pay4all-form' ),
								Product::addon_title( $opt_def ) ?: __( 'Option', 'pay4all-form' )
							);
						}
					}
				}
				if ( ! empty( $resolved_addons ) ) { $addons[ $pid ]         = $resolved_addons; }
				if ( ! empty( $resolved_msgs ) )   { $addon_messages[ $pid ] = $resolved_msgs; }
			}

			$quantities[ $pid ] = $qty;
		}

		$totals = Totals::items( $quantities, $variations, $addons, $addon_messages, $donations, $subscriptions, $giftcards );
		$items  = $totals['items'];

		if ( empty( $items ) ) {
			$errors[] = __( 'Please choose at least one product.', 'pay4all-form' );
		}

		// Minimum order amount check (products subtotal, before delivery).
		// Per-form threshold — configured on the form editor screen. When
		// left at 0 the check is disabled entirely (legacy global setting
		// is used as fallback until the merchant reconfigures per form).
		$min_amount = Form::min_order_amount( $form_id );
		if ( $min_amount > 0 && ! empty( $items ) ) {
			$subtotal = (float) ( $totals['subtotal'] ?? 0 );
			if ( $subtotal + 0.0001 < $min_amount ) {
				$errors[] = \Pay4All\Form\Admin\Settings\Schema::min_order_message_text( $min_amount, null, $form_id );
			}
		}

		// Delivery
		$form_deliveries = Form::delivery_ids( $form_id );
		$delivery_id     = isset( $input['delivery_id'] ) ? (int) $input['delivery_id'] : 0;
		if ( ! empty( $form_deliveries ) ) {
			if ( $delivery_id <= 0 || ! in_array( $delivery_id, $form_deliveries, true ) ) {
				$errors[] = __( 'Please choose a delivery method.', 'pay4all-form' );
				$delivery_id = 0;
			}
		}

		// Location filter gate — enforced independently of slot booking.
		// The mode's per-post NPA allow-list rejects payloads where the
		// customer's postal code isn't served (or is missing entirely).
		// Empty allow-list under this flag = merchant convention « visible
		// everywhere », so no gate is applied.
		if ( $delivery_id > 0 && \Pay4All\Form\Domain\DeliveryMethod::has_location_filter( $delivery_id ) ) {
			$mode_npas = \Pay4All\Form\Domain\DeliveryMethod::allowed_npas( $delivery_id );
			if ( ! empty( $mode_npas ) ) {
				$npa_key = Form::npa_field_key( $form_id );
				$zip     = ( $npa_key !== '' && isset( $customer[ $npa_key ] ) )
					? strtoupper( trim( (string) $customer[ $npa_key ] ) )
					: '';
				// Wildcard-aware match : merchant patterns may contain « * »
				// as a single-char wildcard so « 20** » covers 2000-2099.
				// See DeliveryMethod::zip_matches_any() for the parser.
				if ( $zip === '' || ! \Pay4All\Form\Domain\DeliveryMethod::zip_matches_any( $zip, $mode_npas ) ) {
					$errors[] = __( 'Your postal code is not served by this delivery mode.', 'pay4all-form' );
				}
			}
		}

		// Country filter gate — mirrors the client-side check in
		// refreshDeliveryModeAvailability(). Empty allow-list under the
		// flag = "visible everywhere" (same merchant convention as NPAs).
		if ( $delivery_id > 0 && \Pay4All\Form\Domain\DeliveryMethod::has_country_filter( $delivery_id ) ) {
			$mode_countries = \Pay4All\Form\Domain\DeliveryMethod::allowed_countries( $delivery_id );
			if ( ! empty( $mode_countries ) ) {
				$country = isset( $customer['country'] )
					? strtoupper( trim( (string) $customer['country'] ) )
					: '';
				if ( $country === '' || ! in_array( $country, $mode_countries, true ) ) {
					$errors[] = __( 'Your country is not served by this delivery mode.', 'pay4all-form' );
				}
			}
		}

		// Slot-booking gate — mirrors the client-side validateDeliverySlot()
		// in form.js. Only enforced when the picked delivery mode opted in
		// (per-delivery post_meta), so simple modes stay unaffected. Since
		// 2.7 this NO LONGER includes the NPA check — that moved above into
		// the location-filter block.
		$slot_date = '';
		$slot_time = '';
		if ( $delivery_id > 0 && \Pay4All\Form\Domain\DeliveryMethod::has_slot_booking( $delivery_id ) ) {
			$cfg      = \Pay4All\Form\Domain\DeliveryMethod::slot_booking_config();
			$slot_date_raw = isset( $input['slot_date'] ) ? sanitize_text_field( (string) $input['slot_date'] ) : '';
			$slot_time_raw = isset( $input['slot_time'] ) ? sanitize_text_field( (string) $input['slot_time'] ) : '';
			// Date must be a real ISO date, not in the past, and not a holiday.
			if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $slot_date_raw, $m )
				|| ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				$errors[] = __( 'Please choose a delivery date.', 'pay4all-form' );
			} else {
				$today_iso = gmdate( 'Y-m-d' );
				if ( $slot_date_raw < $today_iso ) {
					$errors[] = __( 'The delivery date cannot be in the past.', 'pay4all-form' );
				}
				$holidays = isset( $cfg['holidays'] ) && is_array( $cfg['holidays'] ) ? $cfg['holidays'] : [];
				if ( in_array( $slot_date_raw, $holidays, true ) ) {
					$errors[] = __( 'This day is a public holiday or vacation.', 'pay4all-form' );
				}
				// Verify the day is open + the time actually falls inside one of
				// the tranche horaires (defensive against tampered payloads
				// that skipped the JS-generated dropdown).
				if ( ! preg_match( '/^(\d{2}):(\d{2})$/', $slot_time_raw ) ) {
					$errors[] = __( 'Please choose a time slot.', 'pay4all-form' );
				} else {
					$day_codes = [ 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' ];
					$w = (int) gmdate( 'w', strtotime( $slot_date_raw ) );
					$code = $day_codes[ $w ] ?? '';
					$day_row = ( $code !== '' && isset( $cfg['days'][ $code ] ) ) ? $cfg['days'][ $code ] : null;
					$fits = false;
					if ( $day_row && empty( $day_row['closed'] ) && ! empty( $day_row['slots'] ) ) {
						$t_minutes = self::hhmm_to_min( $slot_time_raw );
						foreach ( $day_row['slots'] as $sl ) {
							$s = self::hhmm_to_min( (string) ( $sl['start'] ?? '' ) );
							$e = self::hhmm_to_min( (string) ( $sl['end']   ?? '' ) );
							if ( $s < 0 || $e < 0 ) { continue; }
							if ( $t_minutes >= $s && $t_minutes < $e ) { $fits = true; break; }
						}
					}
					if ( ! $fits ) {
						$errors[] = __( 'The chosen time slot is outside the ranges configured for this day.', 'pay4all-form' );
					} else {
						// Notice-period gate — mirrors the client-side filter
						// in form.js. Merchant's local timezone is used so
						// « lead 60 min » means « 60 min from the merchant
						// clock », not from UTC (avoids a rejection racing
						// with the merchant's own opening time in edge time
						// zones).
						$lead = isset( $cfg['lead_minutes'] ) ? (int) $cfg['lead_minutes'] : 0;
						if ( $lead > 0 ) {
							try {
								$tz = wp_timezone();
								$picked = new \DateTimeImmutable( $slot_date_raw . 'T' . $slot_time_raw . ':00', $tz );
								$now    = new \DateTimeImmutable( 'now', $tz );
								$min    = $now->modify( '+' . $lead . ' minutes' );
								if ( $picked < $min ) {
									$errors[] = __( 'This slot does not respect the minimum order lead time.', 'pay4all-form' );
								} else {
									$slot_time = $slot_time_raw;
								}
							} catch ( \Exception $e ) {
								// Malformed date/time already flagged above ; skip
								// the lead-time check silently in that case.
							}
						} else {
							$slot_time = $slot_time_raw;
						}
					}
				}
				$slot_date = $slot_date_raw;
			}
		}

		// Cart-wide total item count. Passed to the rate-table delivery type
		// when its basis = « quantity » so a « 1 to 5 items » tier fires
		// server-side just like it does in the frontend live preview.
		$total_qty = 0;
		foreach ( $items as $it ) { $total_qty += (int) ( $it['qty'] ?? 0 ); }

		return [
			'ok'          => empty( $errors ),
			'errors'      => $errors,
			'customer'    => $customer,
			'items'       => $items,
			'delivery_id' => $delivery_id,
			'slot_date'   => $slot_date,
			'slot_time'   => $slot_time,
			'subtotal'    => $totals['subtotal'],
			'weight'      => (float) ( $totals['weight'] ?? 0 ),
			'quantity'    => $total_qty,
		];
	}

	private static function hhmm_to_min( string $hhmm ) : int {
		if ( ! preg_match( '/^(\d{2}):(\d{2})$/', $hhmm, $m ) ) { return -1; }
		return ( (int) $m[1] ) * 60 + (int) $m[2];
	}
}
