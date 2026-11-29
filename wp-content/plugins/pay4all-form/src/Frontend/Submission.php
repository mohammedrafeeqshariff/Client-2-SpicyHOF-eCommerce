<?php
namespace Pay4All\Form\Frontend;

use Pay4All\Form\PostTypes;
use Pay4All\Form\Domain\Form;
use Pay4All\Form\Domain\Order;
use Pay4All\Form\Domain\DeliveryMethod;
use Pay4All\Form\Services\Validator;
use Pay4All\Form\Services\OrderNumber;
use Pay4All\Form\Services\Mailer;
use Pay4All\Form\Services\Totals;
use Pay4All\Form\Admin\Settings\Schema;
use Pay4All\Form\Admin\Orders\Statuses;
use Pay4All\Form\Integrations\Pro;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Handles form submission via admin-ajax.php (logged-out and logged-in).
 * Spec compliance:
 *   - server-side validation (nonce, honeypot, time-trap, fields, categories)
 *   - order creation as p4all_order CPT
 *   - emails to customer + admin
 *   - Pay4All Pro hook for advanced payment processing (if active)
 */
final class Submission {

	public const ACTION = 'p4all_form_submit';

	public static function register() : void {
		add_action( 'wp_ajax_'        . self::ACTION, [ self::class, 'handle' ] );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, [ self::class, 'handle' ] );
	}

	public static function handle() : void {
		$form_id = isset( $_POST['p4all_form_id'] ) ? (int) $_POST['p4all_form_id'] : 0;
		$nonce   = isset( $_POST['p4all_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['p4all_nonce'] ) ) : '';

		if ( $form_id <= 0 || ! wp_verify_nonce( $nonce, 'p4all_form_submit_' . $form_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Session expired. Please reload the page.', 'pay4all-form' ) ], 400 );
		}

		// Rate limit — anonymous public endpoint that creates a CPT and
		// sends 2 mails per hit. A script with a valid nonce could
		// otherwise generate an unbounded flood. Sliding-window counter
		// stored in a transient, keyed by IP + form_id : 5 valid checks
		// per 60 seconds is enough for a legit merchant re-editing a
		// draft, but caps mail bombing well before it dents SMTP reputation.
		$ip = self::client_ip();
		if ( $ip !== '' ) {
			$rate_key   = 'p4all_form_rate_' . md5( $ip . '|' . $form_id );
			$window_max = (int) apply_filters( 'p4all_form_submit_rate_max', 5 );
			$hits       = (int) get_transient( $rate_key );
			if ( $hits >= $window_max ) {
				wp_send_json_error( [ 'message' => __( 'Too many attempts - please wait a minute before trying again.', 'pay4all-form' ) ], 429 );
			}
			// 60-second sliding window (transient auto-expires) — we
			// increment inside the same TTL so quick bursts get counted.
			set_transient( $rate_key, $hits + 1, MINUTE_IN_SECONDS );
		}

		// Anti-spam. The honeypot and the minimum submission delay are two
		// independent guards : either can be turned off in Settings ›
		// Data without weakening the other.
		if ( Schema::get( 'antispam_honeypot', 1 ) ) {
			if ( ! empty( $_POST['p4all_website'] ) ) {
				wp_send_json_error( [ 'message' => __( 'Submission rejected.', 'pay4all-form' ) ], 400 );
			}
		}

		// 0 seconds disables the delay check entirely.
		$min_sec = (int) Schema::get( 'antispam_min_seconds', 2 );
		if ( $min_sec > 0 ) {
			$ts = isset( $_POST['p4all_ts'] ) ? absint( wp_unslash( $_POST['p4all_ts'] ) ) : 0;
			// A missing / zero `p4all_ts` used to silently bypass the min-time
			// check — a trivial way for bots to skip the wait entirely. Treat
			// the absence of a valid timestamp as a failure : the field is
			// rendered by the same template as the form, so a legit visitor
			// always sends it.
			if ( $ts <= 0 || ( time() - $ts ) < $min_sec ) {
				wp_send_json_error( [ 'message' => __( 'Please wait a few seconds before submitting.', 'pay4all-form' ) ], 400 );
			}
		}

		$form = get_post( $form_id );
		if ( ! $form || $form->post_type !== PostTypes::FORM || $form->post_status !== 'publish' ) {
			wp_send_json_error( [ 'message' => __( 'Form unavailable.', 'pay4all-form' ) ], 404 );
		}

		// $_POST['p4all_fields'] / ['p4all_products'] are raw arrays that the
		// Validator sanitizes per-field below. We wp_unslash here as a single
		// pass so Plugin Check sees an explicit normalization at the boundary.
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validator::validate sanitizes each field individually.
		$input = [
			'fields'      => ( isset( $_POST['p4all_fields'] )    && is_array( $_POST['p4all_fields'] ) )    ? wp_unslash( $_POST['p4all_fields'] )    : [],
			'products'    => ( isset( $_POST['p4all_products'] )  && is_array( $_POST['p4all_products'] ) )  ? wp_unslash( $_POST['p4all_products'] )  : [],
			// Per-product picked variation for TYPE_VARIABLE products :
			// [ product_id => variation_id ]. Empty when the cart has no
			// variable product. Sanitised in Validator.
			'variations'  => ( isset( $_POST['p4all_variation'] ) && is_array( $_POST['p4all_variation'] ) ) ? wp_unslash( $_POST['p4all_variation'] ) : [],
			// Per-product picked donation amount (TYPE_DONATION only) :
			// [ product_id => float ]. Validator freezes it as the unit_price
			// on the line item ; ignored for non-donation products.
			'donations'   => ( isset( $_POST['p4all_donation_amount'] ) && is_array( $_POST['p4all_donation_amount'] ) ) ? wp_unslash( $_POST['p4all_donation_amount'] ) : [],
			// Per-product picked billing interval for TYPE_SUBSCRIPTION products :
			// [ product_id => 'day' | 'week' | 'month' | 'quarter' | 'semester' | 'year' ].
			// Validator freezes the picked interval + charged price as the item
			// unit_price ; ignored for non-subscription products.
			'subscriptions' => ( isset( $_POST['p4all_subscription_interval'] ) && is_array( $_POST['p4all_subscription_interval'] ) ) ? wp_unslash( $_POST['p4all_subscription_interval'] ) : [],
			// Per-product picked amount for TYPE_GIFTCARD products :
			// [ product_id => float ]. Validator freezes it as unit_price
			// on the item (same pattern as donation). Ignored for non-
			// gift-card products.
			'giftcards'       => ( isset( $_POST['p4all_giftcard_amount'] )     && is_array( $_POST['p4all_giftcard_amount'] ) )     ? wp_unslash( $_POST['p4all_giftcard_amount'] )     : [],
			// Per-product recipient / sender / message capture for TYPE_GIFTCARD :
			// [ product_id => [ sender_name, recipient_name, recipient_email, message ] ].
			// Sanitised per-field in Validator ; frozen on the item so the
			// GiftCardBridge issues one card per unit with the exact data
			// the buyer typed.
			'giftcard_fields' => ( isset( $_POST['p4all_giftcard_fields'] )     && is_array( $_POST['p4all_giftcard_fields'] ) )     ? wp_unslash( $_POST['p4all_giftcard_fields'] )     : [],
			// Per-product picked add-on options, grouped by add-on group :
			// [ product_id => [ group_id => option_id | [ option_id, … ] ] ].
			// Single-mode groups arrive as a scalar, multiple-mode as array.
			'addons'          => ( isset( $_POST['p4all_addons'] )          && is_array( $_POST['p4all_addons'] ) )          ? wp_unslash( $_POST['p4all_addons'] )          : [],
			// Per-product picked module dates for TYPE_TRAINING products :
			// [ product_id => [ module_id => 'YYYY-MM-DD' ] ]. Every module
			// of a training must have a valid date ; sequential trainings
			// enforce strictly increasing dates. Re-checked + atomically
			// reserved (TrainingStock::try_decrement) below.
			'training_picks'  => ( isset( $_POST['p4all_training_pick'] )   && is_array( $_POST['p4all_training_pick'] ) )   ? wp_unslash( $_POST['p4all_training_pick'] )   : [],
			// Optional customer message per picked add-on option :
			// [ product_id => [ option_id => "…text…" ] ].
			'addon_messages'  => ( isset( $_POST['p4all_addon_messages'] )  && is_array( $_POST['p4all_addon_messages'] ) )  ? wp_unslash( $_POST['p4all_addon_messages'] )  : [],
			'delivery_id' => isset( $_POST['p4all_delivery_id'] ) ? absint( wp_unslash( $_POST['p4all_delivery_id'] ) ) : 0,
			// Slot-booking picks (only used when the picked delivery mode
			// opted in via its « has_slot_booking » toggle). Sanitised in
			// Validator :: hhmm_to_min + checkdate.
			'slot_date'   => isset( $_POST['p4all_delivery_slot_date'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['p4all_delivery_slot_date'] ) ) : '',
			'slot_time'   => isset( $_POST['p4all_delivery_slot_time'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['p4all_delivery_slot_time'] ) ) : '',
		];
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$result = Validator::validate( $form_id, $input );
		if ( ! $result['ok'] ) {
			wp_send_json_error( [ 'message' => __( 'Correct the errors before continuing.', 'pay4all-form' ), 'errors' => $result['errors'] ], 400 );
		}

		// Reject out-of-stock products server-side — the frontend disables
		// the quantity input but a tampered payload could still ask for an
		// out-of-stock item. Bonus check : si la gestion de stock est active,
		// refuser une quantité supérieure au stock restant (volontairement
		// non-verrouillé : on accepte un léger overshoot en cas de double-clic
		// simultané, l'admin pourra annuler la 2e commande au pire).
		foreach ( $result['items'] as $it ) {
			$pid = (int) ( $it['product_id'] ?? 0 );
			$qty = (int) ( $it['qty'] ?? 0 );
			if ( $pid <= 0 || $qty <= 0 ) { continue; }
			// Un produit masqué côté admin ne doit pas pouvoir être commandé
			// même via un payload tampered (la case précédente).
			if ( \Pay4All\Form\Domain\Product::is_hidden( $pid ) ) {
				wp_send_json_error( [ 'message' => __( 'A product in your cart is no longer available. Remove it to continue.', 'pay4all-form' ) ], 400 );
			}
			if ( \Pay4All\Form\Domain\Product::is_out_of_stock( $pid ) ) {
				wp_send_json_error( [ 'message' => __( 'A product in your cart is out of stock. Remove it to continue.', 'pay4all-form' ) ], 400 );
			}
			if ( \Pay4All\Form\Domain\Product::manages_stock( $pid ) ) {
				$available = \Pay4All\Form\Domain\Product::stock_qty( $pid );
				if ( $qty > $available ) {
					wp_send_json_error( [
						'message' => sprintf(
							/* translators: 1: product name, 2: stock left */
							__( '"%1$s": only %2$d item(s) left. Adjust the quantity to continue.', 'pay4all-form' ),
							get_the_title( $pid ),
							$available
						),
					], 400 );
				}
			}

			// Variable product : combo stock first (matrix wins if it
			// exists), then fall back to per-option stock for any group
			// that isn't stock-managed via the matrix.
			if ( \Pay4All\Form\Domain\Product::is_variable( $pid ) ) {
				$combo_key = isset( $it['combo_key'] ) ? (string) $it['combo_key'] : '';
				if ( $combo_key !== '' ) {
					$matrix = \Pay4All\Form\Domain\Product::stock_matrix( $pid );
					if ( isset( $matrix[ $combo_key ] ) ) {
						$row = $matrix[ $combo_key ];
						if ( ! empty( $row['out_of_stock'] ) || ( $row['stock_qty'] !== null && $qty > (int) $row['stock_qty'] ) ) {
							$left = $row['stock_qty'] === null ? 0 : (int) $row['stock_qty'];
							wp_send_json_error( [
								'message' => sprintf(
									/* translators: 1: product name, 2: stock left */
									__( '"%1$s": only %2$d item(s) left. Adjust the quantity to continue.', 'pay4all-form' ),
									get_the_title( $pid ),
									$left
								),
							], 400 );
						}
					}
				}
				$picked = isset( $it['variations'] ) && is_array( $it['variations'] ) ? $it['variations'] : [];
				foreach ( $picked as $pv ) {
					$vid = isset( $pv['variation_id'] ) ? (string) $pv['variation_id'] : '';
					if ( $vid === '' ) { continue; }
					[ $g, $v ] = \Pay4All\Form\Domain\Product::variation_with_group( $pid, $vid );
					// Skip per-option check for stock-managed groups — the
					// matrix above is authoritative for them.
					if ( $g === null || ! empty( $g['stock_managed'] ) ) { continue; }
					if ( $v === null || $v['stock_qty'] === null ) { continue; }
					if ( $qty > (int) $v['stock_qty'] ) {
						wp_send_json_error( [
							'message' => sprintf(
								/* translators: 1: product name, 2: stock left */
								__( '"%1$s": only %2$d item(s) left. Adjust the quantity to continue.', 'pay4all-form' ),
								get_the_title( $pid ),
								(int) $v['stock_qty']
							),
						], 400 );
					}
				}
			}
		}

		// --- Training : validate + atomically reserve seats -----------------
		// Runs BEFORE the cart-rule filter + order creation so we hold the
		// reservation before any downstream side-effect. Reservations are
		// released on every error path below via release_training_slots().
		$reserved_training_slots = [];
		$training_picks_raw      = is_array( $input['training_picks'] ) ? $input['training_picks'] : [];
		foreach ( $result['items'] as $idx => $it ) {
			$pid = (int) ( $it['product_id'] ?? 0 );
			$qty = (int) ( $it['qty'] ?? 0 );
			if ( $pid <= 0 || $qty <= 0 ) { continue; }
			if ( ! \Pay4All\Form\Domain\Product::is_training( $pid ) ) { continue; }

			$modules    = \Pay4All\Form\Domain\Product::training_modules( $pid );
			// Fresh read of the sequential flag to bypass any object cache
			// (bulk-editing tools + REST writes can leave stale caches when
			// they update meta without going through save_post). Comparison
			// is strict against '1' so any other stored value (empty string,
			// '0', false, null) means « not sequential ».
			wp_cache_delete( $pid, 'post_meta' );
			$sequential_meta = get_post_meta( $pid, \Pay4All\Form\Domain\Product::META_TRAINING_SEQUENTIAL, true );
			$sequential      = ( (string) $sequential_meta === '1' );
			$lead_days       = \Pay4All\Form\Domain\Product::training_lead_days( $pid );
			$min_iso         = (string) wp_date( 'Y-m-d', time() + ( max( 0, $lead_days ) * DAY_IN_SECONDS ) );
			if ( empty( $modules ) ) {
				self::release_training_slots( $reserved_training_slots );
				wp_send_json_error( [ 'message' => __( 'This training is not configured yet.', 'pay4all-form' ) ], 400 );
			}

			$picks_for_pid = ( isset( $training_picks_raw[ $pid ] ) && is_array( $training_picks_raw[ $pid ] ) )
				? $training_picks_raw[ $pid ]
				: [];

			$clean_picks = [];
			$prev_date   = '';
			foreach ( $modules as $module ) {
				$mid  = (string) $module['id'];
				$raw  = isset( $picks_for_pid[ $mid ] ) ? sanitize_text_field( (string) $picks_for_pid[ $mid ] ) : '';
				if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
					self::release_training_slots( $reserved_training_slots );
					wp_send_json_error( [ 'message' => __( 'Please pick a date for every module of the training.', 'pay4all-form' ) ], 400 );
				}
				// Sign-up lead time : block bookings that fall before the
				// merchant-configured cutoff (default 1 day, blocks same-day
				// registration). Frontend already filters these out but we
				// re-check server-side against a tampered payload.
				if ( $raw < $min_iso ) {
					self::release_training_slots( $reserved_training_slots );
					wp_send_json_error( [ 'message' => __( 'One of the training sessions is too soon. Pick a later date.', 'pay4all-form' ) ], 400 );
				}
				// Sequential-ordering guard : ONLY runs when the merchant
				// explicitly ticked « Modules must be followed in order ».
				// When the box is unchecked ($sequential = false) this whole
				// branch is skipped, so the customer can pick any date order.
				if ( $sequential === true ) {
					if ( $prev_date !== '' && $raw <= $prev_date ) {
						self::release_training_slots( $reserved_training_slots );
						wp_send_json_error( [ 'message' => __( 'Training module dates must be in strictly increasing order.', 'pay4all-form' ) ], 400 );
					}
					// Track the previous date only in sequential mode - no
					// point building a state that will never be consulted.
					$prev_date = $raw;
				}
				if ( ! \Pay4All\Form\Domain\TrainingStock::try_decrement( $pid, $mid, $raw ) ) {
					self::release_training_slots( $reserved_training_slots );
					wp_send_json_error( [
						'message' => __( 'One of the training sessions is fully booked. Please refresh and pick another date.', 'pay4all-form' ),
					], 409 );
				}
				$reserved_training_slots[] = [ 'product_id' => $pid, 'module_id' => $mid, 'session_date' => $raw ];
				$clean_picks[]             = [ 'module_id' => $mid, 'session_date' => $raw ];
			}
			// Attach the picks to the item bag so they land in the order
			// snapshot and can be listed in emails + participants page.
			$result['items'][ $idx ]['training_picks'] = $clean_picks;
		}

		// Cross-plugin category / brand rule enforcement. Pay4All Pro hooks
		// this filter to tally quantities per category + brand and call its
		// Domain\Category::validate_category() / Domain\Brand::validate_brand()
		// helpers — matching the exact same rule set that the client-side
		// JS validator enforces in form.js. A tampered payload that skipped
		// the JS check (e.g. crafted via curl) still gets rejected here.
		//
		// Handlers must return an array<string> of error messages. Empty
		// array = no rule violation.
		//
		// @param array<string>       $errors
		// @param array<int,array{product_id:int,qty:int}> $items  from Validator::validate()
		// @param int                 $form_id
		$rule_errors = (array) apply_filters( 'p4all_form_cart_rule_errors', [], $result['items'], $form_id );
		if ( ! empty( $rule_errors ) ) {
			// Inline i18n instead of __() : WP prefers the auto-downloaded
			// translations shipped under wp-content/languages/plugins/*.mo
			// (translate.wordpress.org sync) over the plugin's bundled ones,
			// so adding the msgstr to our own .po/.mo doesn't help until
			// GlotPress catches up. This dispatch is guaranteed to follow
			// the customer's active locale regardless of the .mo state.
			$loc = strtolower( substr( function_exists( 'determine_locale' ) ? determine_locale() : get_locale(), 0, 2 ) );
			$fallback_msgs = [
				'de' => 'Einige Bestellregeln sind nicht erfüllt.',
				'it' => 'Alcune regole dell\'ordine non sono rispettate.',
				'en' => 'Some order rules are not satisfied.',
			];
			$rule_msg = $fallback_msgs[ $loc ] ?? 'Certaines règles de commande ne sont pas respectées.';
			self::release_training_slots( $reserved_training_slots );
			wp_send_json_error( [
				'message' => $rule_msg,
				'errors'  => array_values( array_map( 'strval', $rule_errors ) ),
			], 400 );
		}

		$payment_method = isset( $_POST['p4all_payment_method'] ) ? sanitize_key( wp_unslash( (string) $_POST['p4all_payment_method'] ) ) : '';
		$methods        = apply_filters( 'p4all_available_payment_methods', [], $form_id );

		// Enforce the per-delivery payment whitelist server-side — otherwise
		// a tampered payload could request a method the merchant disabled
		// for the picked delivery. When the form has NO delivery configured,
		// fall back to the legacy per-form picker (same logic as Shortcode).
		$delivery_id = (int) ( $result['delivery_id'] ?? 0 );
		if ( $delivery_id > 0 ) {
			$allowed = \Pay4All\Form\Domain\DeliveryMethod::payment_methods( $delivery_id );
			$methods = array_intersect_key( $methods, array_flip( $allowed ) );
		} elseif ( Form::has_payment_methods_set( $form_id ) ) {
			$methods = array_intersect_key( $methods, array_flip( Form::payment_methods( $form_id ) ) );
		}
		if ( ! empty( $methods ) ) {
			if ( ! isset( $methods[ $payment_method ] ) ) {
				wp_send_json_error( [ 'message' => __( 'Please choose a payment method.', 'pay4all-form' ) ], 400 );
			}
		}

		// Compute final totals server-side. Rate-table deliveries also read
		// the cart weight + item count from the validator output — the basis
		// picks which one wins server-side, same rule the frontend applies.
		$subtotal = (float) $result['subtotal'];
		$delivery_price = Totals::compute_delivery( (int) $result['delivery_id'], $subtotal, [
			'weight'   => (float) ( $result['weight']   ?? 0 ),
			'quantity' => (int)   ( $result['quantity'] ?? 0 ),
		] );

		// Promo-code re-check. Even when the customer already validated
		// the code via the AJAX endpoint, we re-run the full rule set
		// here (validity window, spend bounds, caps, form allow-list)
		// so a stale browser response or a tampered POST can't sneak a
		// discount past the server. The customer's email is now known,
		// so the per-email cap check runs for real (AJAX skipped it).
		$promo_snapshot   = [];
		$discount_amount  = 0.0;
		$gift_items       = []; // filled for TYPE_FREE_PRODUCT below
		$promo_code_input = isset( $_POST['p4all_promo_code'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['p4all_promo_code'] ) )
			: '';
		$promo_code_input = trim( $promo_code_input );
		if ( $promo_code_input !== '' ) {
			$customer_email = '';
			if ( isset( $result['customer'] ) && is_array( $result['customer'] ) ) {
				foreach ( $result['customer'] as $val ) {
					if ( is_string( $val ) && is_email( $val ) ) { $customer_email = $val; break; }
				}
			}
			$check = \Pay4All\Form\Domain\PromoCode::validate_for_cart(
				$promo_code_input,
				$form_id,
				$customer_email,
				$subtotal,
				(int) $result['delivery_id'],
				$payment_method
			);
			// Same override hook as PromoAjax : lets Pro (gift-card bridge)
			// re-authorise a code the free plugin's PromoCode couldn't find.
			// Mirrors the AJAX-side call so the browser-approved snapshot
			// survives the final server-side re-check without a fake reject.
			$check = (array) apply_filters( 'p4all_promo_validate_result', $check, $promo_code_input, [ // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				'form_id'        => $form_id,
				'email'          => $customer_email,
				'subtotal'       => $subtotal,
				'delivery'       => $delivery_price,
				'delivery_id'    => (int) $result['delivery_id'],
				'payment_method' => $payment_method,
			] );
			if ( empty( $check['ok'] ) ) {
				wp_send_json_error( [
					'message' => (string) ( $check['error'] ?? __( 'Promo code invalid or expired.', 'pay4all-form' ) ),
				], 400 );
			}
			$discount_amount = \Pay4All\Form\Domain\PromoCode::compute_discount(
				(string) $check['discount_type'],
				(float)  $check['discount_value'],
				$subtotal,
				$delivery_price
			);

			// Free-product handling : build one gift item per still-
			// available product picked by the merchant on the code, at
			// price 0. Total gift value is recorded on the snapshot for
			// merchant analytics ; the customer's money total isn't
			// affected. Stock decrement follows the same loop below.
			$gift_value = 0.0;
			if ( (string) $check['discount_type'] === \Pay4All\Form\Domain\PromoCode::TYPE_FREE_PRODUCT ) {
				foreach ( \Pay4All\Form\Domain\PromoCode::available_free_product_ids( (int) $check['promo_id'] ) as $gpid ) {
					$gprice = (float) \Pay4All\Form\Domain\Product::price( (int) $gpid );
					$gift_items[] = [
						'product_id' => (int) $gpid,
						'title'      => (string) \Pay4All\Form\Domain\Product::display_title( (int) $gpid ),
						'qty'        => 1,
						'unit_price' => 0.0,
						'line_total' => 0.0,
						'is_gift'    => true,
						// Snapshot the current market value so the merchant
						// can later see what they gave away, even if the
						// product's price changes.
						'gift_value' => $gprice,
					];
					$gift_value += $gprice;
				}
			}

			$has_effect = ( $discount_amount > 0 ) || ! empty( $gift_items );
			if ( $has_effect ) {
				$promo_snapshot = [
					'promo_id'        => (int)    $check['promo_id'],
					'code'            => (string) $check['code'],
					'discount_type'   => (string) $check['discount_type'],
					'discount_value'  => (float)  $check['discount_value'],
					'discount_amount' => round( $discount_amount, 4 ),
					'gift_value'      => round( $gift_value, 4 ),
					'email'           => strtolower( $customer_email ),
				];
				// Append the gift lines to the validator's items so the
				// downstream stock decrement + META_ITEMS persistence
				// pick them up automatically.
				if ( ! empty( $gift_items ) ) {
					$result['items'] = array_merge( (array) $result['items'], $gift_items );
				}
			} else {
				// Edge case (e.g. free_shipping with no delivery selected).
				// Zero effect = no snapshot, no usage row.
				$discount_amount = 0.0;
			}
		}

		$total = round( $subtotal + $delivery_price - $discount_amount, 4 );
		if ( $total < 0 ) { $total = 0.0; }

		$delivery_label = '';
		$delivery_instr = '';
		if ( $result['delivery_id'] > 0 ) {
			$d = get_post( $result['delivery_id'] );
			if ( $d ) {
				$delivery_label = DeliveryMethod::display_title( (int) $result['delivery_id'] );
				// Multi-language pickup instructions since 2.7.3 - fallback
				// chain in DeliveryMethod::instructions_l10n() takes care of
				// legacy orders that only have the single-string META_INSTRUCT.
				$delivery_instr = DeliveryMethod::instructions_l10n( (int) $result['delivery_id'] );
			}
		}

		// Pre-creation hook (allows Pro to short-circuit, e.g. reject).
		do_action( 'p4all_before_order_created', [
			'form_id'         => $form_id,
			'customer'        => $result['customer'],
			'items'           => $result['items'],
			'delivery_id'     => $result['delivery_id'],
			'subtotal'        => $subtotal,
			'delivery_price'  => $delivery_price,
			'total'           => $total,
			'payment_method'  => $payment_method,
		] );

		$default_status = (string) Schema::get( 'order_default_status', Statuses::NEW_ORDER );
		$order_number   = OrderNumber::next();

		$order_id = wp_insert_post( [
			'post_type'   => PostTypes::ORDER,
			'post_status' => $default_status,
			'post_title'  => $order_number,
			'post_author' => get_current_user_id(),
		], true );

		if ( is_wp_error( $order_id ) || $order_id <= 0 ) {
			self::release_training_slots( $reserved_training_slots );
			wp_send_json_error( [ 'message' => __( 'Error while creating the order.', 'pay4all-form' ) ], 500 );
		}

		update_post_meta( $order_id, Order::META_NUMBER,    $order_number );
		update_post_meta( $order_id, Order::META_FORM_ID,   $form_id );
		update_post_meta( $order_id, Order::META_CUSTOMER,  $result['customer'] );
		update_post_meta( $order_id, Order::META_ITEMS,     $result['items'] );
		update_post_meta( $order_id, Order::META_TOTALS,    [
			'subtotal' => $subtotal,
			'delivery' => $delivery_price,
			'discount' => round( $discount_amount, 4 ),
			'total'    => $total,
			// Snapshot the full currency context (code + symbol + position +
			// decimals + separators) so the order keeps displaying with the
			// exact format the customer saw at checkout, even if the merchant
			// switches the global currency later.
			'currency' => \Pay4All\Form\Services\Currency::snapshot(),
		] );

		// Promo-code snapshot + usage row. Written when a code was
		// actually applied - either with a positive money discount OR
		// with at least one gift line. The UNIQUE (promo_id, order_id)
		// index on the usage table guarantees idempotency if the
		// customer double-submits.
		if ( ! empty( $promo_snapshot ) ) {
			update_post_meta( $order_id, Order::META_PROMO, $promo_snapshot );
			// For accounting, record the total « value » given away :
			// money discount for the numeric types, gift market value
			// for TYPE_FREE_PRODUCT. Consistent with what the merchant
			// sees in the promo history table.
			$usage_amount = (float) $promo_snapshot['discount_amount'];
			if ( $usage_amount <= 0 && isset( $promo_snapshot['gift_value'] ) ) {
				$usage_amount = (float) $promo_snapshot['gift_value'];
			}
			\Pay4All\Form\Domain\PromoUsage::record( [
				'promo_id'        => (int)    $promo_snapshot['promo_id'],
				'order_id'        => (int)    $order_id,
				'code'            => (string) $promo_snapshot['code'],
				'email'           => (string) ( $promo_snapshot['email'] ?? '' ),
				'discount_amount' => $usage_amount,
				'order_total'     => (float)  $total,
			] );
		}
		update_post_meta( $order_id, Order::META_DELIVERY,  [
			'id'           => (int) $result['delivery_id'],
			'label'        => $delivery_label,
			'price'        => $delivery_price,
			'instructions' => $delivery_instr,
			// Slot-booking pick (empty strings when the delivery mode didn't
			// require them, so downstream consumers can rely on isset() +
			// empty() checks without knowing the toggle state).
			'slot_date'    => (string) ( $result['slot_date'] ?? '' ),
			'slot_time'    => (string) ( $result['slot_time'] ?? '' ),
		] );
		update_post_meta( $order_id, Order::META_PAYMENT,   [
			'method' => $payment_method,
			'status' => 'unpaid',
		] );
		update_post_meta( $order_id, Order::META_CLIENT_IP,  self::client_ip() );
		update_post_meta( $order_id, Order::META_USER_AGENT, isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '' );

		// --- Stock decrement -----------------------------------------------
		// Décrémente le stock pour chaque produit dont la gestion est active,
		// après la création de la commande (= une commande créée = stock pris,
		// peu importe le statut de paiement). Si le stock passe à 0, le
		// drapeau Â« rupture de stock Â» est posé automatiquement par
		// Product::decrement_stock(). Si le stock passe sous ou égale au
		// seuil d'alerte global, on envoie un e-mail au notify_email.
		$low_threshold = (int) Schema::get( 'low_stock_threshold', 0 );
		foreach ( $result['items'] as $it ) {
			$pid = (int) ( $it['product_id'] ?? 0 );
			$qty = (int) ( $it['qty'] ?? 0 );
			if ( $pid <= 0 || $qty <= 0 ) { continue; }

			// Variable product : decrement the stock matrix cell for the
			// picked combo (when the product has a matrix), then decrement
			// per-option stock for any group that isn't stock-managed via
			// the matrix. Options with stock_qty === null are silently
			// skipped by decrement_variation_stock().
			if ( \Pay4All\Form\Domain\Product::is_variable( $pid ) ) {
				$combo_key = isset( $it['combo_key'] ) ? (string) $it['combo_key'] : '';
				if ( $combo_key !== '' ) {
					\Pay4All\Form\Domain\Product::decrement_combo_stock( $pid, $combo_key, $qty );
				}
				$picked = isset( $it['variations'] ) && is_array( $it['variations'] ) ? $it['variations'] : [];
				foreach ( $picked as $pv ) {
					$vid = isset( $pv['variation_id'] ) ? (string) $pv['variation_id'] : '';
					if ( $vid === '' ) { continue; }
					[ $g, $v ] = \Pay4All\Form\Domain\Product::variation_with_group( $pid, $vid );
					// Skip stock-managed groups — the matrix decrement
					// above is authoritative for them.
					if ( $g === null || ! empty( $g['stock_managed'] ) ) { continue; }
					if ( $v === null || $v['stock_qty'] === null ) { continue; }
					$stock_before = (int) $v['stock_qty'];
					$stock_after  = \Pay4All\Form\Domain\Product::decrement_variation_stock( $pid, $vid, $qty );
					if ( $stock_after < 0 ) { continue; }
					if ( $low_threshold > 0 && $stock_before > $low_threshold && $stock_after <= $low_threshold ) {
						self::send_low_stock_alert( $pid, $stock_after, $low_threshold );
					}
				}
				continue;
			}

			if ( ! \Pay4All\Form\Domain\Product::manages_stock( $pid ) ) { continue; }

			$stock_before = \Pay4All\Form\Domain\Product::stock_qty( $pid );
			$stock_after  = \Pay4All\Form\Domain\Product::decrement_stock( $pid, $qty );

			if ( $low_threshold > 0 && $stock_before > $low_threshold && $stock_after <= $low_threshold ) {
				self::send_low_stock_alert( $pid, $stock_after, $low_threshold );
			}
		}

		// --- Virtual downloads ---------------------------------------------
		// One token per order for each product that has an uploaded file
		// (same file downloaded N times). Ticket products moved to the Pro
		// plugin in 2.0.0.
		//
		// The old gate required Product::type() === TYPE_VIRTUAL, but the
		// merchant frequently uploads a PDF without ever touching the
		// "Type" picker (which defaults to physical). Since virtual_file()
		// only returns a value when the merchant actually uploaded
		// something through the virtual-file uploader, its non-empty state
		// is the authoritative "this product is downloadable" signal - the
		// type flag becomes a redundant secondary check that silently
		// broke downloads. We now rely on virtual_file() alone.
		$downloads = [];
		foreach ( $result['items'] as $it ) {
			$pid = (int) ( $it['product_id'] ?? 0 );
			$qty = (int) ( $it['qty'] ?? 0 );
			if ( $pid <= 0 || $qty <= 0 ) { continue; }
			$file = \Pay4All\Form\Domain\Product::virtual_file( $pid );
			if ( $file === '' ) { continue; }
			$downloads[] = [
				'product_id' => $pid,
				'filename'   => $file,
				'token'      => bin2hex( random_bytes( 20 ) ),
				'expires_at' => time() + ( 60 * DAY_IN_SECONDS ),
			];
		}
		if ( ! empty( $downloads ) ) {
			update_post_meta( $order_id, '_p4all_virtual_downloads', $downloads );
		}

		// Persist the visitor's source language so all subsequent emails for
		// this order (confirmation now, status changes later) use the locale
		// the customer was browsing in — even when the back-office staff who
		// triggers the later email runs WP in a different language.
		$lang_in = isset( $_POST['p4all_lang'] ) ? strtolower( sanitize_key( wp_unslash( (string) $_POST['p4all_lang'] ) ) ) : '';
		if ( ! in_array( $lang_in, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) {
			$lang_in = \Pay4All\Form\Domain\Language::current();
		}
		update_post_meta( $order_id, '_p4all_lang', $lang_in );

		// Abandoned-cart mark_converted_for() moved to the Pro plugin in 2.0.0.
		do_action( 'p4all_after_order_created', $order_id, [
			'form_id'        => $form_id,
			'payment_method' => $payment_method,
			'total'          => $total,
			'items'          => $result['items'],
		] );

		// Zero-total short-circuit : if the order costs 0.- (all products
		// free, promo code covering everything, gift subscription...) there
		// is literally nothing to charge - skip the payment gateway entirely
		// so the customer isn't sent to an empty Stripe / TWINT / myPOS
		// Checkout that would just error out with "montant total nul ou
		// négatif". Applies to every payment method - the merchant's pick
		// is honored for the order record but no external gateway session
		// is created. The order is marked as paid + moved to the standard
		// paid post-status so it flows through the merchant's normal
		// fulfilment queue, and the customer lands on the thank-you page
		// exactly like after a successful paid checkout.
		if ( $total <= 0 ) {
			\Pay4All\Form\Domain\Order::update_payment_status( $order_id, 'paid' );

			// Route the order to the same post_status a normal paid checkout
			// would have used - the gateway companion plugins (pay4all-for-
			// stripe / pay4all-for-twint / pay4all-for-mypos) each expose a
			// per-order paid-status helper that respects the merchant's own
			// virtual-vs-physical configuration. When no gateway hooks the
			// filter (e.g. the shopper's method is Retrait / Virement /
			// Livraison contre paiement), we fall back to the standard
			// "processing" status so the merchant still sees the order in
			// their normal fulfilment queue.
			$paid_status = (string) apply_filters(
				'p4all_free_order_paid_status',
				\Pay4All\Form\Admin\Orders\Statuses::PROCESS,
				$order_id,
				$payment_method
			);
			\Pay4All\Form\Domain\Order::update_status( $order_id, $paid_status );

			Mailer::send_admin_new_order( $order_id );
			Mailer::send_customer_new_order( $order_id );

			// Route to the dedicated ThankyouEndpoint instead of appending
			// `?p4all_thankyou` to `wp_get_referer()`. The referer was fine
			// when the form lived on a plain page, but when the shortcode
			// is embedded inside a tab / accordion (Elementor / Divi / etc.)
			// the inline thank-you rendered INSIDE that tab and stayed
			// invisible unless the visitor happened to land on the same
			// tab again. The endpoint side-steps that whole class of layout
			// mismatch by rendering its own standalone confirmation surface.
			// Pass the form page URL (= AJAX referer) + a `#p4all-form-<id>`
			// fragment as `back` so the « Passer une nouvelle commande »
			// CTA brings the customer back AND the browser scrolls
			// natively down to the fresh form (rather than dropping them
			// at the top of what may be a long marketing page).
			$redirect = ThankyouEndpoint::url_for(
				$order_number,
				self::back_url_with_anchor( (string) wp_get_referer(), $form_id )
			);
			wp_send_json_success( [
				'redirect' => esc_url_raw( $redirect ),
				'order'    => $order_number,
			] );
		}

		// Give Pay4All Pro a chance to start the TWINT charge before sending the email.
		$payment_result = apply_filters( 'p4all_process_payment', [
			'success'      => true,
			'redirect_url' => '',
		], $order_id, $payment_method );

		// Always notify the merchant + customer when the order is created,
		// even for TWINT auto. The mail body shows the current payment status
		// (Â« En attente Â» for TWINT in flight), so the merchant knows an order
		// landed even if TWINT never confirms.
		Mailer::send_admin_new_order( $order_id );
		Mailer::send_customer_new_order( $order_id );

		// Payment handler returned a redirect â†’ send the customer to TWINT
		// (or whatever URL the gateway returned).
		if ( ! empty( $payment_result['redirect_url'] ) ) {
			wp_send_json_success( [
				'redirect' => esc_url_raw( (string) $payment_result['redirect_url'] ),
				'order'    => $order_number,
			] );
		}

		// Payment handler failed explicitly (success=false, no URL): the order
		// is created (emails out) but surface the error to the customer
		// instead of pretending everything worked.
		if ( isset( $payment_result['success'] ) && empty( $payment_result['success'] ) ) {
			$msg = ! empty( $payment_result['error'] )
				? (string) $payment_result['error']
				: __( 'The payment could not be initiated. Please try again or choose another method.', 'pay4all-form' );
			wp_send_json_error( [ 'message' => $msg ], 502 );
		}

		// Same standalone-endpoint routing as the fully-paid branch above :
		// avoids the « thank-you rendered inside a hidden tab » class of
		// bugs by NOT relying on the referer page's shortcode.
		$redirect = ThankyouEndpoint::url_for(
			$order_number,
			self::back_url_with_anchor( (string) wp_get_referer(), $form_id )
		);
		wp_send_json_success( [
			'redirect' => esc_url_raw( $redirect ),
			'order'    => $order_number,
		] );
	}

	/**
	 * Envoie un e-mail d'alerte au notify_email quand un produit franchit
	 * le seuil de stock bas suite à une commande. Le sujet et le corps sont
	 * traduits dans la langue active du back-office (locale WordPress) ;
	 * c'est l'admin qui lit ce mail, pas le client.
	 */
	/**
	 * Releases every previously-reserved training slot. Called on the
	 * error paths that discover a problem AFTER the reservation loop has
	 * already atomically decremented one or more (product_id, module_id,
	 * session_date) tuples in wp_p4all_training_stock. Never called on
	 * the success path : a booked slot must survive the request.
	 *
	 * @param array<int, array{product_id:int, module_id:string, session_date:string}> $slots
	 */
	private static function release_training_slots( array $slots ) : void {
		foreach ( $slots as $s ) {
			\Pay4All\Form\Domain\TrainingStock::increment_release(
				(int)    ( $s['product_id']   ?? 0 ),
				(string) ( $s['module_id']    ?? '' ),
				(string) ( $s['session_date'] ?? '' )
			);
		}
	}

	private static function send_low_stock_alert( int $product_id, int $stock_after, int $threshold ) : void {
		$to = (string) Schema::get( 'notify_email', get_option( 'admin_email' ) );
		if ( $to === '' || ! is_email( $to ) ) { return; }

		$name = (string) get_the_title( $product_id );
		$edit = (string) get_edit_post_link( $product_id, 'raw' );

		$subject = sprintf(
			/* translators: 1: product name, 2: stock left */
			__( '[Pay4All Shop] Low stock: %1$s — %2$d piece(s) left', 'pay4all-form' ),
			$name,
			$stock_after
		);

		$lines = [];
		$lines[] = sprintf(
			/* translators: 1: product name, 2: stock left, 3: threshold */
			__( 'Product "%1$s" only has %2$d item(s) left (alert threshold: %3$d).', 'pay4all-form' ),
			$name,
			$stock_after,
			$threshold
		);
		$lines[] = '';
		if ( $stock_after === 0 ) {
			$lines[] = __( 'The product is now out of stock and hidden from ordering.', 'pay4all-form' );
			$lines[] = '';
		}
		if ( $edit !== '' ) {
			$lines[] = __( 'Restock:', 'pay4all-form' );
			$lines[] = $edit;
		}

		$body = implode( "\n", $lines );
		wp_mail( $to, $subject, $body );
	}

	/**
	 * Appends a `#p4all-form-<form_id>` anchor to the given URL so the
	 * « Passer une nouvelle commande » CTA on the ThankyouEndpoint page
	 * lands the visitor scrolled DOWN to the form, not at the top of what
	 * may be a long Elementor page. Preserves any existing fragment the
	 * merchant had on the referer URL by leaving it alone (add_query_arg's
	 * behaviour), and no-ops on an empty referer / an invalid form_id so
	 * the endpoint's own safe-URL guard still sees a well-formed value.
	 */
	private static function back_url_with_anchor( string $referer, int $form_id ) : string {
		if ( $referer === '' || $form_id <= 0 ) { return $referer; }
		// A referer carrying its OWN fragment (unusual — browsers rarely
		// send #frag in the Referer header, but a merchant custom flow
		// could) : we leave the merchant's fragment in place, first-write
		// wins. Otherwise append our own anchor.
		if ( strpos( $referer, '#' ) !== false ) { return $referer; }
		return $referer . '#p4all-form-' . $form_id;
	}

	private static function client_ip() : string {
		// Default = REMOTE_ADDR (the only value the webserver can trust ;
		// forwarding headers can be forged by anyone on the WAN if the
		// site is served directly). Cloudflare's HTTP_CF_CONNECTING_IP is
		// only honored when the request also carries a CF-RAY header,
		// which Cloudflare always injects on transiting requests and
		// which is impractical to forge from outside the CF edge —
		// still not a bullet-proof allowlist (a hardened setup should
		// declare the CF ranges) but blocks the trivial spoof.
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && ! empty( $_SERVER['HTTP_CF_RAY'] ) ) {
			$v = sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			$v = trim( explode( ',', $v )[0] );
			if ( filter_var( $v, FILTER_VALIDATE_IP ) ) {
				return $v;
			}
		}
		// Merchants who declare their reverse-proxy via this filter get
		// the historical X-Forwarded-For behaviour ; everyone else falls
		// back to REMOTE_ADDR.
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] )
			&& (bool) apply_filters( 'p4all_form_trust_forwarded_for', false )
		) {
			$v = sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
			$v = trim( explode( ',', $v )[0] );
			if ( filter_var( $v, FILTER_VALIDATE_IP ) ) {
				return $v;
			}
		}
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$v = sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) );
			if ( filter_var( $v, FILTER_VALIDATE_IP ) ) {
				return $v;
			}
		}
		return '';
	}
}
