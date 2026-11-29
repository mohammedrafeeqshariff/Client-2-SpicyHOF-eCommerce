<?php
namespace Pay4All\Form\Admin\Orders;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Custom post statuses used for orders.
 */
final class Statuses {

	public const NEW_ORDER = 'p4all_new';
	public const PROCESS   = 'p4all_processing';
	public const PICKUP    = 'p4all_pickup';
	public const SHIPPED   = 'p4all_shipped';
	public const DONE      = 'p4all_completed';
	public const CANCELLED = 'p4all_cancelled';

	public static function register() : void {
		add_action( 'init', [ self::class, 'do_register' ], 6 );
	}

	public static function do_register() : void {
		// label_count must receive literal strings (not runtime concatenation)
		// so the gettext extractor can pick them up. We keep the loop for the
		// other args and look up the per-status label_count from a static map.
		$counts = self::label_counts();
		foreach ( self::all() as $slug => $data ) {
			register_post_status( $slug, [
				'label'                     => $data['label'],
				'public'                    => false,
				'internal'                  => false,
				'protected'                 => true,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => $counts[ $slug ] ?? [],
			] );
		}
	}

	/**
	 * One {@see _n_noop()} entry per status. Each call uses literal strings so
	 * the i18n tooling can statically extract both singular and plural forms.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function label_counts() : array {
		/* translators: %s = order count */
		$new = _n_noop( 'New <span class="count">(%s)</span>', 'New <span class="count">(%s)</span>', 'pay4all-form' );
		/* translators: %s = order count */
		$process = _n_noop( 'Processing <span class="count">(%s)</span>', 'Processing <span class="count">(%s)</span>', 'pay4all-form' );
		/* translators: %s = order count */
		$pickup = _n_noop( 'Awaiting pickup <span class="count">(%s)</span>', 'Awaiting pickup <span class="count">(%s)</span>', 'pay4all-form' );
		/* translators: %s = order count */
		$shipped = _n_noop( 'Shipped <span class="count">(%s)</span>', 'Shipped <span class="count">(%s)</span>', 'pay4all-form' );
		/* translators: %s = order count */
		$done = _n_noop( 'Completed <span class="count">(%s)</span>', 'Completed <span class="count">(%s)</span>', 'pay4all-form' );
		/* translators: %s = order count */
		$cancelled = _n_noop( 'Cancelled <span class="count">(%s)</span>', 'Cancelled <span class="count">(%s)</span>', 'pay4all-form' );

		return [
			self::NEW_ORDER => $new,
			self::PROCESS   => $process,
			self::PICKUP    => $pickup,
			self::SHIPPED   => $shipped,
			self::DONE      => $done,
			self::CANCELLED => $cancelled,
		];
	}

	/**
	 * @return array<string,array{label:string,color:string,bg:string,text:string}>
	 */
	public static function all() : array {
		return [
			self::NEW_ORDER => [ 'label' => __( 'New', 'pay4all-form' ),             'color' => '#2271b1', 'bg' => '#e7f1fb', 'text' => '#1d5a91' ],
			self::PROCESS   => [ 'label' => __( 'Processing', 'pay4all-form' ),      'color' => '#dba617', 'bg' => '#fcf2d3', 'text' => '#8a5a00' ],
			self::PICKUP    => [ 'label' => __( 'Awaiting pickup', 'pay4all-form' ), 'color' => '#996800', 'bg' => '#fbf0d3', 'text' => '#7a5300' ],
			self::SHIPPED   => [ 'label' => __( 'Shipped', 'pay4all-form' ),         'color' => '#0a4b78', 'bg' => '#d5e3ef', 'text' => '#0a4b78' ],
			self::DONE      => [ 'label' => __( 'Completed', 'pay4all-form' ),       'color' => '#00a32a', 'bg' => '#d6f3df', 'text' => '#1f6f37' ],
			self::CANCELLED => [ 'label' => __( 'Cancelled', 'pay4all-form' ),       'color' => '#d63638', 'bg' => '#f9d8d9', 'text' => '#a8262a' ],
		];
	}

	public static function bg( string $status ) : string {
		$all = self::all();
		return $all[ $status ]['bg'] ?? '#f1f3f4';
	}

	public static function text( string $status ) : string {
		$all = self::all();
		return $all[ $status ]['text'] ?? '#5f6368';
	}

	/**
	 * Soft-palette colours for payment statuses (separate from order statuses
	 * because the keys don't overlap). Returns [bg, text] for any known key,
	 * falls back to neutral grey otherwise.
	 *
	 * @return array{bg:string,text:string}
	 */
	public static function payment_palette( string $status ) : array {
		$map = [
			'unpaid'             => [ 'bg' => '#f1f3f4', 'text' => '#5f6368' ],
			'pending'            => [ 'bg' => '#fcf2d3', 'text' => '#8a5a00' ],
			'paid'               => [ 'bg' => '#d6f3df', 'text' => '#1f6f37' ],
			'partially_refunded' => [ 'bg' => '#fff1d6', 'text' => '#8a5a00' ],
			'failed'             => [ 'bg' => '#f9d8d9', 'text' => '#a8262a' ],
			'refunded'           => [ 'bg' => '#e8eaed', 'text' => '#5f6368' ],
			'cancelled'          => [ 'bg' => '#f9d8d9', 'text' => '#a8262a' ],
		];
		return $map[ $status ] ?? [ 'bg' => '#f1f3f4', 'text' => '#5f6368' ];
	}

	public static function label( string $status ) : string {
		$all = self::all();
		return $all[ $status ]['label'] ?? $status;
	}

	public static function color( string $status ) : string {
		$all = self::all();
		return $all[ $status ]['color'] ?? '#665665';
	}

	/**
	 * @return string[]
	 */
	public static function payment_statuses() : array {
		return [
			'unpaid'             => __( 'Unpaid',              'pay4all-form' ),
			'pending'            => __( 'Pending',             'pay4all-form' ),
			'paid'               => __( 'Paid',                'pay4all-form' ),
			'partially_refunded' => __( 'Partially refunded',  'pay4all-form' ),
			'failed'             => __( 'Failed',              'pay4all-form' ),
			'refunded'           => __( 'Refunded',            'pay4all-form' ),
			'cancelled'          => __( 'Cancelled',           'pay4all-form' ),
		];
	}

	public static function payment_label( string $status ) : string {
		return self::payment_statuses()[ $status ] ?? $status;
	}
}
