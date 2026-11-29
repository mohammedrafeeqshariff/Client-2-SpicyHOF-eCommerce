<?php
namespace Pay4All\Form\Services;

use Pay4All\Form\Admin\Settings\Schema;
use Pay4All\Form\Domain\Product;
use Pay4All\Form\Domain\DeliveryMethod;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * VAT (TVA) computation service.
 *
 * All prices in this plugin are treated as TTC (VAT-inclusive) once the
 * merchant enables VAT (Réglages › Facture). This class walks the items
 * of an order and returns the VAT amount « included » in each price,
 * grouped by rate. Formula per line :
 *
 *   VAT included = amount_ttc − (amount_ttc / (1 + rate/100))
 *
 * Rounding is half-up to 2 decimals on the final per-rate total (not on
 * each line) so the ventilation matches the exact ttc→ht math.
 */
final class Tax {

	/**
	 * True when the global VAT toggle is on. Every other method in this
	 * class returns an empty result when this returns false so callers
	 * can render conditionally without checking the schema themselves.
	 */
	public static function is_enabled() : bool {
		return ! empty( Schema::get( 'vat_enabled', 0 ) );
	}

	/**
	 * Default rate (%) merchant configured in Réglages › Facture. Used
	 * as the fallback for products / deliveries that don't override.
	 */
	public static function default_rate() : float {
		return (float) Schema::get( 'vat_default_rate', 8.1 );
	}

	/**
	 * Effective VAT rate for a given product id. Wraps Product::tax_rate()
	 * so callers don't need to know which domain class owns the meta.
	 */
	public static function rate_for_product( int $product_id ) : float {
		return Product::tax_rate( $product_id );
	}

	/**
	 * Effective VAT rate for a delivery mode. Returns 0.0 when the mode
	 * hasn't opted into VAT (has_tax === false), i.e. the delivery price
	 * is VAT-free. Merchant choice — even with global VAT on, a mode can
	 * stay untaxed (e.g. « frais de port hors taxes »).
	 */
	public static function rate_for_delivery( int $delivery_id ) : float {
		if ( $delivery_id <= 0 || ! DeliveryMethod::has_tax( $delivery_id ) ) {
			return 0.0;
		}
		return DeliveryMethod::tax_rate( $delivery_id );
	}

	/**
	 * Compute the VAT « included » amount for a single TTC price at a
	 * given rate. Returns 0 when rate is 0 (exonéré) or when the price
	 * is 0. NOT rounded — the caller aggregates then rounds.
	 */
	public static function included_amount( float $price_ttc, float $rate ) : float {
		if ( $rate <= 0 || $price_ttc <= 0 ) { return 0.0; }
		return $price_ttc - ( $price_ttc / ( 1 + ( $rate / 100.0 ) ) );
	}

	/**
	 * Build the VAT breakdown from a set of typed line items. Each item
	 * is [ 'amount_ttc' => float, 'rate' => float ]. Aggregates the VAT
	 * included per rate, rounded at the end to 2 decimals. Rates that
	 * contribute zero VAT (rate = 0) are dropped from the result.
	 *
	 * @param array<int,array{amount_ttc:float,rate:float}> $items
	 * @return array<string,float> ordered map « rate as string » => VAT amount
	 */
	public static function breakdown_from_items( array $items ) : array {
		$acc = [];
		foreach ( $items as $it ) {
			$rate = (float) ( $it['rate'] ?? 0 );
			if ( $rate <= 0 ) { continue; }
			$vat = self::included_amount( (float) ( $it['amount_ttc'] ?? 0 ), $rate );
			if ( $vat <= 0 ) { continue; }
			// Round-trip the rate as a string key so 8.1 and 8.10 don't
			// end up as separate buckets. Trim trailing zeros for display
			// (8.10 → 8.1) but keep at most 2 decimals of precision.
			$key = rtrim( rtrim( number_format( $rate, 2, '.', '' ), '0' ), '.' );
			if ( $key === '' ) { $key = '0'; }
			$acc[ $key ] = ( $acc[ $key ] ?? 0.0 ) + $vat;
		}
		// Round each bucket to 2 decimals only at the end.
		foreach ( $acc as $k => $v ) {
			$acc[ $k ] = round( $v, 2 );
		}
		// Sort descending by rate so the recap reads « 8.1 % » before
		// « 2.6 % » — matches typical invoice layout in Switzerland.
		uksort( $acc, static function ( $a, $b ) {
			return ( (float) $b ) <=> ( (float) $a );
		} );
		return $acc;
	}

	/**
	 * Convenience wrapper : compute the VAT breakdown from a persisted
	 * order (stored under _p4all_order_data). Reads product ids from the
	 * items snapshot so rates reflect the state AT ORDER TIME — a merchant
	 * later changing a product's rate doesn't rewrite historical invoices.
	 *
	 * @param array<string,mixed> $order_data Order snapshot (see Order::data()).
	 * @return array<string,float>
	 */
	public static function breakdown_from_order_data( array $order_data ) : array {
		if ( ! self::is_enabled() ) { return []; }
		$items = [];
		foreach ( (array) ( $order_data['items'] ?? [] ) as $it ) {
			// The order snapshot stores `product_id`, `qty`, `unit_price`,
			// `line_total` and (optional) an `addons` array of per-option
			// snapshots. Falls back to legacy short keys for older orders.
			$pid  = (int)   ( $it['product_id'] ?? ( $it['id']    ?? 0 ) );
			$qty  = (int)   ( $it['qty']        ?? 0 );
			$unit = (float) ( $it['unit_price'] ?? ( $it['unit']  ?? ( $it['price'] ?? 0 ) ) );
			if ( $pid <= 0 || $qty <= 0 ) { continue; }
			$prate = self::rate_for_product( $pid );
			// The product's per-unit price INCLUDES any « multiplied » add-on
			// supplements (Totals::items adds them to unit_price). We need
			// to subtract those supplements so the base line is taxed at
			// the product rate and each supplement at ITS own rate.
			$addons = isset( $it['addons'] ) && is_array( $it['addons'] ) ? $it['addons'] : [];
			$multiplied_addon_sum = 0.0;
			$fixed_addons = [];
			foreach ( $addons as $a ) {
				$aprice = (float) ( $a['price'] ?? 0 );
				$arate  = array_key_exists( 'tax_rate', $a ) ? (float) $a['tax_rate'] : $prate;
				$amul   = ! isset( $a['multiply_by_qty'] ) || ! empty( $a['multiply_by_qty'] );
				if ( $aprice <= 0 ) { continue; }
				if ( $amul ) {
					$multiplied_addon_sum += $aprice;
					$items[] = [ 'amount_ttc' => $qty * $aprice, 'rate' => $arate ];
				} else {
					$fixed_addons[] = [ 'amount_ttc' => $aprice, 'rate' => $arate ];
				}
			}
			$base_unit = $unit - $multiplied_addon_sum;
			// For variable products, the base_unit is the sum of picked
			// variation prices. Each variation can carry its own frozen
			// tax_rate (e.g. bottle at 8.1% + glass at 2.6% in the same
			// item), so split the base line by variation rate. Any residual
			// (variation prices not accounted for, or a base product line
			// with no variations) falls back to the product rate.
			$variations = isset( $it['variations'] ) && is_array( $it['variations'] ) ? $it['variations'] : [];
			$variation_sum = 0.0;
			$variation_items = [];
			foreach ( $variations as $v ) {
				$vprice = (float) ( $v['variation_price'] ?? 0 );
				if ( $vprice <= 0 ) { continue; }
				$vrate = array_key_exists( 'tax_rate', $v ) ? (float) $v['tax_rate'] : $prate;
				$variation_sum      += $vprice;
				$variation_items[]  = [ 'amount_ttc' => $qty * $vprice, 'rate' => $vrate ];
			}
			$residual = $base_unit - $variation_sum;
			if ( $residual > 0 ) {
				$items[] = [ 'amount_ttc' => $qty * $residual, 'rate' => $prate ];
			}
			foreach ( $variation_items as $vi ) { $items[] = $vi; }
			foreach ( $fixed_addons as $fa )    { $items[] = $fa; }
		}
		$delivery = (array) ( $order_data['delivery'] ?? [] );
		$did      = (int)   ( $delivery['id']    ?? 0 );
		$dprice   = (float) ( $delivery['price'] ?? 0 );
		if ( $did > 0 && $dprice > 0 ) {
			$drate = self::rate_for_delivery( $did );
			if ( $drate > 0 ) {
				$items[] = [ 'amount_ttc' => $dprice, 'rate' => $drate ];
			}
		}
		return self::breakdown_from_items( $items );
	}

	/**
	 * Scans every override in the DB (product tax_rate meta, per-variation
	 * tax_rate inside variation groups, per-addon-option tax_rate inside
	 * addon groups, delivery tax_rate meta) and returns a map
	 *   [ rate_key => [
	 *       'rate'       => float,
	 *       'products'   => int,   // number of products using this rate
	 *       'variations' => int,   // number of variation options
	 *       'addons'     => int,   // number of addon options
	 *       'deliveries' => int,   // number of delivery modes
	 *       'total'      => int,   // sum of the four counters above
	 *   ] ]
	 *
	 * The key is the same 2-decimal trimmed string used by breakdown_from_items()
	 * so 8.10 and 8.1 collapse into a single bucket. Sorted ascending by rate
	 * (lowest first) — matches the merchant-facing UI in Réglages › TVA.
	 *
	 * @return array<string,array{rate:float,products:int,variations:int,addons:int,deliveries:int,total:int}>
	 */
	public static function rate_usage() : array {
		$acc = [];
		$bump = static function ( &$acc, float $rate, string $bucket ) {
			if ( $rate <= 0 ) { return; }
			$key = rtrim( rtrim( number_format( $rate, 2, '.', '' ), '0' ), '.' );
			if ( $key === '' ) { $key = '0'; }
			if ( ! isset( $acc[ $key ] ) ) {
				$acc[ $key ] = [ 'rate' => $rate, 'products' => 0, 'variations' => 0, 'addons' => 0, 'deliveries' => 0, 'total' => 0 ];
			}
			$acc[ $key ][ $bucket ]++;
			$acc[ $key ]['total']++;
		};

		// Products : simple per-post tax_rate meta + walk variations + addons.
		$product_ids = get_posts( [
			'post_type'      => \Pay4All\Form\PostTypes::PRODUCT,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		] );
		foreach ( $product_ids as $pid ) {
			if ( Product::has_tax_rate_override( (int) $pid ) ) {
				$bump( $acc, (float) Product::tax_rate( (int) $pid ), 'products' );
			}
			foreach ( Product::variation_groups( (int) $pid ) as $g ) {
				foreach ( $g['options'] as $v ) {
					if ( array_key_exists( 'tax_rate', $v ) ) {
						$bump( $acc, (float) $v['tax_rate'], 'variations' );
					}
				}
			}
			foreach ( Product::addon_groups( (int) $pid ) as $g ) {
				foreach ( $g['options'] as $a ) {
					if ( array_key_exists( 'tax_rate', $a ) ) {
						$bump( $acc, (float) $a['tax_rate'], 'addons' );
					}
				}
			}
		}

		// Delivery modes : has_tax_rate_override guards against blank meta so
		// a mode that opted out of VAT (has_tax = false) doesn't inflate the
		// zero-rate bucket.
		$delivery_ids = get_posts( [
			'post_type'      => \Pay4All\Form\PostTypes::DELIVERY,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		] );
		foreach ( $delivery_ids as $did ) {
			if ( DeliveryMethod::has_tax( (int) $did ) && DeliveryMethod::has_tax_rate_override( (int) $did ) ) {
				$bump( $acc, (float) DeliveryMethod::tax_rate( (int) $did ), 'deliveries' );
			}
		}

		// Sort ascending by rate — merchants expect « 2.6 » before « 8.1 ».
		uksort( $acc, static function ( $a, $b ) {
			return ( (float) $a ) <=> ( (float) $b );
		} );
		return $acc;
	}

	/**
	 * Bulk-replaces one VAT rate with another across every override site :
	 * product META_TAX_RATE, per-variation tax_rate inside META_VARIATIONS,
	 * per-addon-option tax_rate inside META_ADDONS, and delivery META_TAX_RATE.
	 *
	 * Compared by 2-decimal float equality (epsilon 0.001) so 8.10 and 8.1
	 * are treated as the same rate. Returns per-category counts of the rows
	 * that were actually rewritten.
	 *
	 * @return array{products:int,variations:int,addons:int,deliveries:int,total:int}
	 */
	public static function replace_rate( float $from, float $to ) : array {
		$out = [ 'products' => 0, 'variations' => 0, 'addons' => 0, 'deliveries' => 0, 'total' => 0 ];
		if ( $from < 0 || $to < 0 || $from > 100 || $to > 100 ) { return $out; }
		$from = round( $from, 2 );
		$to   = round( $to, 2 );
		$match = static function ( float $a, float $b ) : bool {
			return abs( $a - $b ) < 0.001;
		};

		$product_ids = get_posts( [
			'post_type'      => \Pay4All\Form\PostTypes::PRODUCT,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		] );
		foreach ( $product_ids as $pid ) {
			$pid = (int) $pid;
			// Product-level rate override.
			if ( Product::has_tax_rate_override( $pid ) && $match( (float) Product::tax_rate( $pid ), $from ) ) {
				update_post_meta( $pid, Product::META_TAX_RATE, $to );
				$out['products']++;
				$out['total']++;
			}
			// Variation-level overrides — persist the whole meta blob.
			$vars_raw = get_post_meta( $pid, Product::META_VARIATIONS, true );
			if ( is_array( $vars_raw ) ) {
				$changed = false;
				foreach ( $vars_raw as $gi => $g ) {
					if ( ! is_array( $g ) || ! isset( $g['options'] ) || ! is_array( $g['options'] ) ) { continue; }
					foreach ( $g['options'] as $vi => $v ) {
						if ( is_array( $v ) && array_key_exists( 'tax_rate', $v ) && $match( (float) $v['tax_rate'], $from ) ) {
							$vars_raw[ $gi ]['options'][ $vi ]['tax_rate'] = $to;
							$changed = true;
							$out['variations']++;
							$out['total']++;
						}
					}
				}
				if ( $changed ) { update_post_meta( $pid, Product::META_VARIATIONS, $vars_raw ); }
			}
			// Addon-option overrides.
			$adds_raw = get_post_meta( $pid, Product::META_ADDONS, true );
			if ( is_array( $adds_raw ) ) {
				$changed = false;
				foreach ( $adds_raw as $gi => $g ) {
					if ( ! is_array( $g ) || ! isset( $g['options'] ) || ! is_array( $g['options'] ) ) { continue; }
					foreach ( $g['options'] as $ai => $a ) {
						if ( is_array( $a ) && array_key_exists( 'tax_rate', $a ) && $match( (float) $a['tax_rate'], $from ) ) {
							$adds_raw[ $gi ]['options'][ $ai ]['tax_rate'] = $to;
							$changed = true;
							$out['addons']++;
							$out['total']++;
						}
					}
				}
				if ( $changed ) { update_post_meta( $pid, Product::META_ADDONS, $adds_raw ); }
			}
		}

		$delivery_ids = get_posts( [
			'post_type'      => \Pay4All\Form\PostTypes::DELIVERY,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		] );
		foreach ( $delivery_ids as $did ) {
			$did = (int) $did;
			if ( DeliveryMethod::has_tax_rate_override( $did ) && $match( (float) DeliveryMethod::tax_rate( $did ), $from ) ) {
				update_post_meta( $did, DeliveryMethod::META_TAX_RATE, $to );
				$out['deliveries']++;
				$out['total']++;
			}
		}
		return $out;
	}
}
