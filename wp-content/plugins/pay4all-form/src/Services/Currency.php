<?php
namespace Pay4All\Form\Services;

use Pay4All\Form\Admin\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Currency {

	public static function code() : string {
		return strtoupper( (string) Schema::get( 'currency_code', 'CHF' ) );
	}

	public static function symbol() : string {
		return (string) Schema::get( 'currency_symbol', 'CHF' );
	}

	public static function format( float $amount ) : string {
		return self::format_amount( $amount, null );
	}

	/**
	 * Format an amount with an optional currency context (code + symbol +
	 * position + decimals + separators). When `$ctx` is null the current
	 * global settings are used — matching the existing `format()` behaviour
	 * for prices displayed in product/delivery configuration screens.
	 *
	 * Order-scoped callers pass the context stored on the order at creation
	 * time (via `Order::currency_context()`) so historical orders keep
	 * displaying the currency that was in effect when the customer paid,
	 * even after the merchant switches the global currency in Réglages.
	 *
	 * @param float|null            $amount
	 * @param array<string,mixed>|null $ctx
	 */
	public static function format_amount( float $amount, ?array $ctx = null ) : string {
		if ( $ctx !== null && $ctx !== [] ) {
			$decimals = (int) ( $ctx['decimals'] ?? Schema::get( 'currency_decimals', 2 ) );
			$dec_sep  = (string) ( $ctx['dec_sep']  ?? Schema::get( 'currency_dec_sep',  '.' ) );
			$thou_sep = (string) ( $ctx['thou_sep'] ?? Schema::get( 'currency_thou_sep', "'" ) );
			$position = (string) ( $ctx['position'] ?? Schema::get( 'currency_position', 'before' ) );
			$symbol   = (string) ( $ctx['symbol']   ?? self::symbol() );
		} else {
			$decimals = (int) Schema::get( 'currency_decimals', 2 );
			$dec_sep  = (string) Schema::get( 'currency_dec_sep', '.' );
			$thou_sep = (string) Schema::get( 'currency_thou_sep', "'" );
			$position = (string) Schema::get( 'currency_position', 'before' );
			$symbol   = self::symbol();
		}

		$num = number_format( $amount, $decimals, $dec_sep, $thou_sep );
		return $position === 'after' ? trim( $num . ' ' . $symbol ) : trim( $symbol . ' ' . $num );
	}

	/**
	 * Currency snapshot to persist alongside every new order so it can be
	 * displayed later with the exact currency/format the customer saw at
	 * checkout — even after the merchant swaps the global currency.
	 *
	 * @return array{code:string,symbol:string,position:string,decimals:int,dec_sep:string,thou_sep:string}
	 */
	public static function snapshot() : array {
		return [
			'code'     => self::code(),
			'symbol'   => self::symbol(),
			'position' => (string) Schema::get( 'currency_position', 'before' ),
			'decimals' => (int)    Schema::get( 'currency_decimals', 2 ),
			'dec_sep'  => (string) Schema::get( 'currency_dec_sep',  '.' ),
			'thou_sep' => (string) Schema::get( 'currency_thou_sep', "'" ),
		];
	}
}
