<?php
namespace Pay4All\Form\Admin\Orders;

use Pay4All\Form\PostTypes;
use Pay4All\Form\Domain\Product;
use Pay4All\Form\Domain\Order;
use Pay4All\Form\Services\Mailer;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Admin-only "Regenerate download links" button on the order edit screen.
 *
 * When the merchant lands on an existing order whose customer bought
 * a virtual product but whose `_p4all_virtual_downloads` meta is empty
 * (typically because the order was created before this feature was in
 * place, or because the product's "Type" flag was still on physical at
 * the time of purchase), the merchant can click the button to :
 *   1. Walk the order's items,
 *   2. Find every product that has an uploaded file (Product::virtual_file),
 *   3. Regenerate a fresh 60-day download token for each,
 *   4. Persist the tokens under `_p4all_virtual_downloads`.
 *
 * The merchant can then resend the customer email or copy the new links
 * from the metabox on the same page.
 */
final class RegenerateDownloads {

	public const ACTION       = 'p4all_regen_downloads';
	private const NONCE_ACTION = 'p4all_regen_downloads_%d';

	public static function register() : void {
		add_action( 'admin_post_' . self::ACTION, [ self::class, 'handle' ] );
		add_action( 'add_meta_boxes',              [ self::class, 'add_meta_box' ] );
		add_action( 'admin_notices',               [ self::class, 'maybe_notice' ] );
	}

	/**
	 * Flash notice printed on the order edit screen after a redirect from
	 * handle(). Reads the `p4all_regen_dl` query arg set by the handler
	 * and picks the matching translated message.
	 */
	public static function maybe_notice() : void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only flash flag from our own redirect, no state change.
		if ( empty( $_GET['p4all_regen_dl'] ) ) { return; }
		$flag = sanitize_key( wp_unslash( (string) $_GET['p4all_regen_dl'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->post_type !== PostTypes::ORDER ) { return; }

		switch ( $flag ) {
			case 'regenerated':
				echo '<div class="notice notice-success is-dismissible"><p>'
					. esc_html__( 'Download links regenerated and confirmation e-mail resent to the customer.', 'pay4all-form' )
					. '</p></div>';
				break;
			case 'regenerated_no_mail':
				echo '<div class="notice notice-warning is-dismissible"><p>'
					. esc_html__( 'Download links regenerated, but the confirmation e-mail could not be sent. Check the SMTP settings.', 'pay4all-form' )
					. '</p></div>';
				break;
			case 'none':
				echo '<div class="notice notice-warning is-dismissible"><p>'
					. esc_html__( 'This order has no downloadable products - nothing to regenerate.', 'pay4all-form' )
					. '</p></div>';
				break;
		}
	}

	public static function add_meta_box() : void {
		if ( ! current_user_can( 'edit_posts' ) ) { return; }
		add_meta_box(
			'p4all_order_regen_downloads',
			__( 'Download links', 'pay4all-form' ),
			[ self::class, 'render_meta_box' ],
			PostTypes::ORDER,
			'side',
			'default'
		);
	}

	public static function render_meta_box( \WP_Post $post ) : void {
		$items = Order::items( (int) $post->ID );
		$downloadable = [];
		if ( is_array( $items ) ) {
			foreach ( $items as $it ) {
				$pid = (int) ( $it['product_id'] ?? 0 );
				if ( $pid <= 0 ) { continue; }
				$file = Product::virtual_file( $pid );
				if ( $file === '' ) { continue; }
				$downloadable[] = [
					'pid'   => $pid,
					'title' => get_the_title( $pid ),
					'file'  => $file,
				];
			}
		}

		if ( empty( $downloadable ) ) {
			echo '<p class="description" style="margin:0;">'
				. esc_html__( 'This order has no downloadable products.', 'pay4all-form' )
				. '</p>';
			return;
		}

		$saved = get_post_meta( (int) $post->ID, '_p4all_virtual_downloads', true );
		$saved = is_array( $saved ) ? $saved : [];

		// List the current download URLs (if any) so the merchant can
		// quickly copy them to a manual e-mail without hitting Regenerate.
		if ( ! empty( $saved ) ) {
			echo '<ul style="margin:0 0 12px;padding-left:18px;">';
			foreach ( $saved as $d ) {
				$tk    = (string) ( $d['token'] ?? '' );
				$title = get_the_title( (int) ( $d['product_id'] ?? 0 ) );
				if ( $tk === '' ) { continue; }
				$url = add_query_arg( 'p4all_dl', $tk, home_url( '/' ) );
				echo '<li style="margin-bottom:6px;word-break:break-all;">'
					. '<strong>' . esc_html( $title ?: 'Download' ) . '</strong><br>'
					. '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">'
					. esc_html( $url ) . '</a>'
					. '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p class="description" style="margin:0 0 10px;">'
				. esc_html__( 'No download link on this order yet.', 'pay4all-form' )
				. '</p>';
		}

		$url = wp_nonce_url(
			admin_url( 'admin-post.php?action=' . self::ACTION . '&order=' . (int) $post->ID ),
			sprintf( self::NONCE_ACTION, (int) $post->ID )
		);
		// The label is intentionally long ("Regénérer les liens... renvoyer
		// le mail au client") which doesn't fit on one line in a standard
		// side-column metabox (~280 px wide). Force the button to fill
		// the metabox and wrap its text so the label reads properly and
		// the description below no longer collides with an overflowing
		// button.
		echo '<p style="margin:0;">'
			. '<a class="button button-primary" href="' . esc_url( $url ) . '" '
			. 'style="display:block;width:100%;box-sizing:border-box;text-align:center;white-space:normal;height:auto;line-height:1.4;padding:8px 12px;">'
			. esc_html__( 'Regenerate download links and resend the email to the customer', 'pay4all-form' )
			. '</a></p>'
			. '<p class="description" style="margin:12px 0 0;">'
			. esc_html__( 'Creates fresh 60-day tokens for every downloadable product in this order, overwrites any existing links, then sends the customer confirmation e-mail again with the new links.', 'pay4all-form' )
			. '</p>';
	}

	public static function handle() : void {
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		if ( $order_id <= 0 ) {
			wp_die( esc_html__( 'Invalid order.', 'pay4all-form' ) );
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, sprintf( self::NONCE_ACTION, $order_id ) ) ) {
			wp_die( esc_html__( 'Session expired. Reload the order and try again.', 'pay4all-form' ) );
		}
		if ( ! current_user_can( 'edit_post', $order_id ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this order.', 'pay4all-form' ) );
		}
		$post = get_post( $order_id );
		if ( ! $post || $post->post_type !== PostTypes::ORDER ) {
			wp_die( esc_html__( 'Invalid order.', 'pay4all-form' ) );
		}

		$items = Order::items( $order_id );
		$downloads = [];
		if ( is_array( $items ) ) {
			foreach ( $items as $it ) {
				$pid = (int) ( $it['product_id'] ?? 0 );
				if ( $pid <= 0 ) { continue; }
				$file = Product::virtual_file( $pid );
				if ( $file === '' ) { continue; }
				$downloads[] = [
					'product_id' => $pid,
					'filename'   => $file,
					'token'      => bin2hex( random_bytes( 20 ) ),
					'expires_at' => time() + ( 60 * DAY_IN_SECONDS ),
				];
			}
		}

		if ( ! empty( $downloads ) ) {
			update_post_meta( $order_id, '_p4all_virtual_downloads', $downloads );
			// Send the customer confirmation e-mail again so they receive
			// the new download links. The Mailer picks up the freshly
			// stored tokens via _p4all_virtual_downloads and renders them
			// in the same "Downloads" block as the original order mail.
			$sent = Mailer::send_customer_new_order( $order_id );
			$msg  = $sent ? 'regenerated' : 'regenerated_no_mail';
		} else {
			$msg = 'none';
		}

		wp_safe_redirect( add_query_arg(
			[ 'p4all_regen_dl' => $msg ],
			get_edit_post_link( $order_id, 'redirect' )
		) );
		exit;
	}
}
