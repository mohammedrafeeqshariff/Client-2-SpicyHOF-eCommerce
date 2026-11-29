<?php
namespace Pay4All\Form\Services;

use Pay4All\Form\Domain\Product;
use Pay4All\Form\Domain\DeliveryMethod;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Totals {

	/**
	 * Build line items + totals from raw input { product_id => qty }.
	 *
	 * $variations optionally maps product_id → [ group_id => variation_id ]
	 * for TYPE_VARIABLE products. Each picked option's price adds to the
	 * item's unit price ; each picked group is remembered on the item as
	 * a `variations` entry (group_id, group_title, variation_id, label,
	 * description, price) so the order stays readable even if the merchant
	 * later renames / deletes any of them.
	 *
	 * $addons optionally maps product_id → [ addon_id, addon_id, … ]. Each
	 * ticked add-on adds its price to the item unit price and gets
	 * snapshotted on the item as `addons` = [ { addon_id, group_id,
	 * group_title, title, description, price, message }, … ].
	 *
	 * $addon_messages optionally maps product_id → [ addon_id => message ]
	 * for options the merchant flagged « allow_message ». Messages the
	 * customer left blank are omitted.
	 *
	 * @param array<int,int>                     $quantities
	 * @param array<int,array<string,string>>    $variations
	 * @param array<int,array<int,string>>       $addons
	 * @param array<int,array<string,string>>    $addon_messages
	 * @param array<int,float>                   $donations     [ pid => picked donation amount ] for TYPE_DONATION products
	 * @param array<int,array{interval:string,amount:float}> $subscriptions [ pid => { interval, amount } ] for TYPE_SUBSCRIPTION products
	 * @param array<int,array{amount:float,sender_name:string,recipient_name:string,recipient_email:string,message:string}> $giftcards
	 * @return array{items:array,subtotal:float}
	 */
	public static function items( array $quantities, array $variations = [], array $addons = [], array $addon_messages = [], array $donations = [], array $subscriptions = [], array $giftcards = [] ) : array {
		$items = [];
		$sub   = 0.0;
		$total_weight = 0.0;
		foreach ( $quantities as $product_id => $qty ) {
			$product_id = (int) $product_id;
			$qty        = (int) $qty;
			if ( $product_id <= 0 || $qty <= 0 ) { continue; }
			$post = get_post( $product_id );
			if ( ! $post ) { continue; }

			// Subscription product : unit price = picked interval's promo
			// (or normal when no promo). Qty is always 1 ; add-ons /
			// variations don't apply. The picked interval is frozen on the
			// item so SubscriptionBridge can pull it at checkout time.
			if ( Product::is_subscription( $product_id ) ) {
				$sub_pick = isset( $subscriptions[ $product_id ] ) ? $subscriptions[ $product_id ] : null;
				if ( ! is_array( $sub_pick ) || empty( $sub_pick['interval'] ) || (float) $sub_pick['amount'] <= 0 ) { continue; }
				$sub_amount = (float) $sub_pick['amount'];
				$item = [
					'product_id'            => $product_id,
					'title'                 => Product::display_title( $product_id ),
					'qty'                   => 1,
					'unit_price'            => $sub_amount,
					'line_total'            => $sub_amount,
					'is_subscription'       => true,
					// SubscriptionBridge (pay4all-pro) reads this exact key
					// to build the Stripe recurring price on checkout.
					'subscription_interval' => (string) $sub_pick['interval'],
				];
				$items[]  = $item;
				$sub     += $sub_amount;
				continue;
			}

			// Donation product : unit price = the amount the donor picked
			// (frozen on the item so historical orders stay readable even if
			// the merchant later edits the presets). Qty is always 1 and add-
			// ons / variations don't apply.
			if ( Product::is_donation( $product_id ) ) {
				$don_amount = isset( $donations[ $product_id ] ) ? (float) $donations[ $product_id ] : 0.0;
				if ( $don_amount <= 0 ) { continue; }
				$item = [
					'product_id'    => $product_id,
					'title'         => Product::display_title( $product_id ),
					'qty'           => 1,
					'unit_price'    => $don_amount,
					'line_total'    => $don_amount,
					'is_donation'   => true,
				];
				$items[]  = $item;
				$sub     += $don_amount;
				continue;
			}

			// Gift-card product : unit price = the buyer-picked amount, qty
			// always 1 (same story as subscription - one card per checkout,
			// one recipient e-mail = one code). The captured sender /
			// recipient / message are frozen on the item under `giftcard`
			// so Pro's GiftCardBridge (on order paid) issues the card with
			// the exact input.
			if ( Product::is_giftcard( $product_id ) ) {
				$gc_pick = isset( $giftcards[ $product_id ] ) ? $giftcards[ $product_id ] : null;
				if ( ! is_array( $gc_pick ) || (float) ( $gc_pick['amount'] ?? 0 ) <= 0 ) { continue; }
				$gc_amount = (float) $gc_pick['amount'];
				$item = [
					'product_id'  => $product_id,
					'title'       => Product::display_title( $product_id ),
					'qty'         => 1,
					'unit_price'  => $gc_amount,
					'line_total'  => $gc_amount,
					'is_giftcard' => true,
					'giftcard'    => [
						'sender_name'     => (string) ( $gc_pick['sender_name']     ?? '' ),
						'recipient_name'  => (string) ( $gc_pick['recipient_name']  ?? '' ),
						'recipient_email' => (string) ( $gc_pick['recipient_email'] ?? '' ),
						'message'         => (string) ( $gc_pick['message']         ?? '' ),
					],
				];
				$items[]  = $item;
				$sub     += $gc_amount;
				continue;
			}

			$unit           = Product::price( $product_id );
			// Base per-unit weight. Variable products ignore the top-level
			// META_WEIGHT (hidden in the admin UI) since weight is defined
			// per variation, matching the price semantics.
			$unit_weight    = Product::is_variable( $product_id )
				? 0.0
				: Product::weight( $product_id );
			$picked_details = []; // list of picked-group snapshots frozen on the item

			$combo_key = '';
			if ( Product::is_variable( $product_id ) ) {
				$per_group = isset( $variations[ $product_id ] ) && is_array( $variations[ $product_id ] )
					? $variations[ $product_id ]
					: [];
				$unit = 0.0;
				foreach ( $per_group as $gid => $vid ) {
					if ( $vid === '' ) { continue; } // optional group, nothing picked
					[ $g, $opt ] = Product::variation_with_group( $product_id, (string) $vid );
					if ( $g === null || $opt === null ) { continue; }
					$unit            += (float) $opt['price'];
					$unit_weight     += (float) ( $opt['weight'] ?? 0 );
					$snap = [
						'group_id'              => (string) $g['id'],
						// Customer-facing per-language title (rendered on the
						// order form) + the merchant's internal label (shown
						// in the admin order screen + emails via
						// group_display_label() which prefers the label,
						// falling back to the title when it's empty).
						'group_title'           => Product::group_title( $g ),
						'group_label'           => Product::group_display_label( $g ),
						'variation_id'          => (string) $opt['id'],
						'variation_label'       => Product::variation_label( $opt ),
						'variation_description' => Product::variation_description( $opt ),
						'variation_price'       => (float) $opt['price'],
					];
					// Freeze the effective VAT rate at order time so historical
					// invoices stay consistent even if the merchant later tweaks
					// the rate. Same fallback chain as the frontend :
					// variation override → product rate.
					if ( array_key_exists( 'tax_rate', $opt ) ) {
						$snap['tax_rate'] = (float) $opt['tax_rate'];
					} else {
						$snap['tax_rate'] = Product::tax_rate( $product_id );
					}
					$picked_details[] = $snap;
				}
				// Snapshot the combo_key : lets Submission / Order.php
				// decrement / restock the right cell in the stock matrix
				// even if the merchant later reorders / renames the groups.
				$combo_key = Product::combo_key( $product_id, $per_group );
			}

			$line = $unit * $qty;
			$line_weight = $unit_weight * $qty;
			// Capture the customer-facing display title in the language they
			// were browsing at submission time. Frozen on the order so admin
			// emails / order screens later show the title the customer saw,
			// not what the merchant happens to display in their own admin
			// language now.
			$item = [
				'product_id' => $product_id,
				'title'      => Product::display_title( $product_id ),
				'qty'        => $qty,
				'unit_price' => $unit,
				'line_total' => $line,
			];
			if ( ! empty( $picked_details ) ) {
				$item['variations'] = $picked_details;
			}
			if ( $combo_key !== '' ) {
				$item['combo_key'] = $combo_key;
			}

			// Add-on options : each picked option adds its price to the
			// item's unit price and gets snapshotted so the order stays
			// readable after any admin rename / delete. The snapshot
			// carries group_id + group_title so the admin sees
			// « Emballage cadeau: Nœud ruban » on the order screen even
			// after a merchant reshuffle.
			$picked_addon_ids = isset( $addons[ $product_id ] ) && is_array( $addons[ $product_id ] )
				? $addons[ $product_id ]
				: [];
			$picked_addon_msgs = isset( $addon_messages[ $product_id ] ) && is_array( $addon_messages[ $product_id ] )
				? $addon_messages[ $product_id ]
				: [];
			if ( ! empty( $picked_addon_ids ) ) {
				$addon_snapshots = [];
				// Fixed « one-off » add-ons (multiply_by_qty = false) are
				// added ONCE per order line, not per unit. Multiplied
				// add-ons (the default) inflate the per-unit price which
				// then gets multiplied by the ordered qty below.
				$fixed_addons_total  = 0.0;
				$fixed_addons_weight = 0.0;
				foreach ( $picked_addon_ids as $aid ) {
					[ $ag, $a ] = Product::addon_with_group( $product_id, (string) $aid );
					if ( $a === null ) { continue; }
					$multiply = ! isset( $a['multiply_by_qty'] ) || ! empty( $a['multiply_by_qty'] );
					if ( $multiply ) {
						$item['unit_price'] += (float) $a['price'];
					} else {
						$fixed_addons_total += (float) $a['price'];
					}
					// Weight has its own multiply flag: default TRUE (per-unit)
					// so a « 250g gift card » add-on grows the shipping weight
					// with the ordered qty. Merchants who set a flat surcharge
					// (e.g. « +2kg gift wrapping ») uncheck the flag.
					$multiply_w = ! isset( $a['multiply_weight_by_qty'] ) || ! empty( $a['multiply_weight_by_qty'] );
					$a_weight   = (float) ( $a['weight'] ?? 0 );
					if ( $a_weight > 0 ) {
						if ( $multiply_w ) {
							$unit_weight += $a_weight;
						} else {
							$fixed_addons_weight += $a_weight;
						}
					}
					$snap = [
						'addon_id'        => (string) $a['id'],
						'group_id'        => $ag !== null ? (string) $ag['id'] : '',
						// Customer-facing per-language title (rendered on the
						// order form) + the merchant's internal label (shown
						// in the admin order screen + emails via
						// addon_group_display_label() which prefers the label,
						// falling back to the title when it's empty).
						'group_title'     => $ag !== null ? Product::addon_group_title( $ag ) : '',
						'group_label'     => $ag !== null ? Product::addon_group_display_label( $ag ) : '',
						'title'           => Product::addon_title( $a ),
						'description'     => Product::addon_description( $a ),
						'price'           => (float) $a['price'],
						'multiply_by_qty' => $multiply,
					];
					// Freeze the effective VAT rate at order time so historical
					// invoices keep matching their totals even after the merchant
					// tweaks the product's rate. Falls back through the same
					// chain the frontend uses : option override → product rate.
					if ( array_key_exists( 'tax_rate', $a ) ) {
						$snap['tax_rate'] = (float) $a['tax_rate'];
					} else {
						$snap['tax_rate'] = Product::tax_rate( $product_id );
					}
					if ( ! empty( $a['allow_message'] ) && isset( $picked_addon_msgs[ (string) $a['id'] ] ) ) {
						$snap['message'] = (string) $picked_addon_msgs[ (string) $a['id'] ];
					}
					$addon_snapshots[] = $snap;
				}
				if ( ! empty( $addon_snapshots ) ) {
					$item['line_total'] = $item['unit_price'] * $item['qty'] + $fixed_addons_total;
					$item['addons']     = $addon_snapshots;
				}
				// Recompute the line weight now that per-unit addon weights
				// grew the unit_weight and any fixed weight surcharges are
				// known. Only add the weight fields to the item when a value
				// is actually declared, so orders that never touched weight
				// don't grow useless zero keys.
				$line_weight = $unit_weight * $qty + $fixed_addons_weight;
			}
			if ( $line_weight > 0 ) {
				$item['unit_weight'] = round( $unit_weight, 4 );
				$item['line_weight'] = round( $line_weight, 4 );
			}

			$items[]       = $item;
			$sub          += $item['line_total'];
			$total_weight += $line_weight;
		}
		return [
			'items'    => $items,
			'subtotal' => round( $sub, 4 ),
			'weight'   => round( $total_weight, 4 ),
		];
	}

	/**
	 * Compute the delivery price.
	 *
	 * $metrics carries the cart aggregates needed by the rate-table delivery
	 * type: `weight` (in the unit configured under Settings > Currency & weight,
	 * so `kg` or `lb`), `quantity` (total item count). $subtotal is already
	 * passed as its own argument and reused as the `amount` basis. Callers
	 * that don't know the metrics (legacy code paths) can omit the argument;
	 * the rate-table basis then applies to a zero value, which selects the
	 * lowest configured tier — safe fallback.
	 *
	 * @param array{weight?:float,quantity?:int} $metrics
	 */
	public static function compute_delivery( int $delivery_id, float $subtotal, array $metrics = [] ) : float {
		if ( $delivery_id <= 0 ) { return 0.0; }
		return round( DeliveryMethod::compute_price( $delivery_id, $subtotal, $metrics ), 4 );
	}
}
