<?php
namespace Pay4All\Form\Admin\Promos;

use Pay4All\Form\Admin\Menu;
use Pay4All\Form\Domain\PromoCode;
use Pay4All\Form\Domain\PromoUsage;
use Pay4All\Form\Services\Currency;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Full-history page for one promo code. Registered as an orphan
 * submenu (parent = null) so it's reachable by direct URL from the
 * « Usages » column on the promo list + the « View full history »
 * button on the promo edit screen, without cluttering the Pay4All
 * SHOP sidebar with a per-code entry.
 */
final class UsagesPage {

	public const SLUG = 'pay4all-form-promo-usages';

	public static function register() : void {
		add_action( 'admin_menu', [ self::class, 'add_submenu' ], 30 );
	}

	public static function add_submenu() : void {
		add_submenu_page(
			// null parent = orphan page, accessible only by direct URL.
			// Merchant lands here by clicking « Usages » in the promo
			// list, not by browsing the sidebar.
			'',
			__( 'Promo code usages', 'pay4all-form' ),
			__( 'Promo code usages', 'pay4all-form' ),
			'manage_options',
			self::SLUG,
			[ self::class, 'render' ]
		);
	}

	public static function render() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query var, only drives display.
		$promo_id = isset( $_GET['promo_id'] ) ? (int) $_GET['promo_id'] : 0;
		$post     = $promo_id > 0 ? get_post( $promo_id ) : null;
		if ( ! $post || $post->post_type !== \Pay4All\Form\PostTypes::PROMO ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Promo code usages', 'pay4all-form' ) . '</h1>';
			echo '<p>' . esc_html__( 'Unknown promo code.', 'pay4all-form' ) . '</p></div>';
			return;
		}

		$code   = PromoCode::code( $promo_id );
		$rows   = PromoUsage::list_for_promo( $promo_id, 500, 0 );
		$total  = PromoUsage::count_for_promo( $promo_id );
		$sum    = PromoUsage::total_discount_for_promo( $promo_id );
		$edit_url = get_edit_post_link( $promo_id );
		?>
		<div class="wrap">
			<h1>
				<?php
				printf(
					/* translators: 1: promo internal label, 2: promo code (uppercase) */
					esc_html__( 'Usages: %1$s (%2$s)', 'pay4all-form' ),
					esc_html( get_the_title( $post ) ),
					esc_html( $code )
				);
				?>
			</h1>

			<p style="margin:8px 0 20px;">
				<?php if ( $edit_url ) : ?>
					<a href="<?php echo esc_url( $edit_url ); ?>" class="button">
						<?php esc_html_e( 'Edit the code', 'pay4all-form' ); ?>
					</a>
				<?php endif; ?>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . \Pay4All\Form\PostTypes::PROMO ) ); ?>" class="button">
					<?php esc_html_e( 'Back to all promo codes', 'pay4all-form' ); ?>
				</a>
			</p>

			<p>
				<?php
				printf(
					esc_html(
						/* translators: 1: total usage count, 2: sum of discount granted */
						_n(
							'%1$d usage, %2$s granted in total.',
							'%1$d usages, %2$s granted in total.',
							(int) $total,
							'pay4all-form'
						)
					),
					(int) $total,
					esc_html( Currency::format( (float) $sum ) )
				);
				?>
			</p>

			<?php if ( empty( $rows ) ) : ?>
				<p><em><?php esc_html_e( 'No usage recorded yet.', 'pay4all-form' ); ?></em></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:1000px;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Date', 'pay4all-form' ); ?></th>
							<th><?php esc_html_e( 'Order', 'pay4all-form' ); ?></th>
							<th><?php esc_html_e( 'Email', 'pay4all-form' ); ?></th>
							<th><?php esc_html_e( 'Discount', 'pay4all-form' ); ?></th>
							<th><?php esc_html_e( 'Order total', 'pay4all-form' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) :
							$order_id     = (int) $row['order_id'];
							$order_number = get_post_meta( $order_id, \Pay4All\Form\Domain\Order::META_NUMBER, true );
							$order_edit   = $order_id > 0 ? get_edit_post_link( $order_id ) : '';
							?>
							<tr>
								<td><?php echo esc_html( self::format_datetime( (string) $row['created_at'] ) ); ?></td>
								<td>
									<?php if ( $order_edit ) : ?>
										<a href="<?php echo esc_url( $order_edit ); ?>"><?php echo esc_html( $order_number ?: ( '#' . $order_id ) ); ?></a>
									<?php else : ?>
										<span style="color:#a00;"><?php esc_html_e( 'Deleted', 'pay4all-form' ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( (string) $row['email'] ); ?></td>
								<td><?php echo esc_html( Currency::format( (float) $row['discount_amount'] ) ); ?></td>
								<td><?php echo esc_html( Currency::format( (float) $row['order_total'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function format_datetime( string $utc ) : string {
		if ( $utc === '' ) { return ''; }
		$ts = strtotime( $utc . ' UTC' );
		if ( $ts === false ) { return $utc; }
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts );
	}
}
