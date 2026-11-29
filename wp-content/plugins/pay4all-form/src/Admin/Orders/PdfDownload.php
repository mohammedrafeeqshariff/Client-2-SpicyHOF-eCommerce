<?php
namespace Pay4All\Form\Admin\Orders;

use Pay4All\Form\Services\PdfGenerator;
use Pay4All\Form\Admin\Settings\Schema;
use Pay4All\Form\PostTypes;
use Pay4All\Form\Domain\Order;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Serves invoice + delivery-note PDFs to logged-in admins from an
 * `admin-post.php?action=p4all_pdf` endpoint. Requires the merchant to
 * have enabled the corresponding toggle in Réglages › Facture ; nonces
 * gate the URL so a leaked link can't be replayed by a third party.
 *
 * Also hooks the admin order detail screen to render the download
 * buttons alongside the existing order metabox.
 */
final class PdfDownload {

	public const ACTION = 'p4all_pdf';

	public static function register() : void {
		add_action( 'admin_post_' . self::ACTION, [ self::class, 'stream' ] );
		add_action( 'add_meta_boxes', [ self::class, 'add_meta_box' ] );
	}

	public static function add_meta_box() : void {
		if ( ! current_user_can( 'edit_posts' ) ) { return; }
		if ( ! self::any_document_enabled() ) { return; }
		add_meta_box(
			'p4all_order_pdf_downloads',
			__( 'PDF documents', 'pay4all-form' ),
			[ self::class, 'render_meta_box' ],
			PostTypes::ORDER,
			'side',
			'high'
		);
	}

	public static function render_meta_box( \WP_Post $post ) : void {
		$inv_on = ! empty( Schema::get( 'invoice_enabled', 0 ) );
		$dn_on  = ! empty( Schema::get( 'delivery_note_enabled', 0 ) );
		// 3-state UI :
		//   1. Pay4All Pro not installed → Pro upsell (feature only ships in Pro)
		//   2. Pro installed but Dompdf missing → « install the library »
		//   3. Pro + Dompdf → the actual download buttons
		if ( ! PdfGenerator::is_pro_active() ) {
			$pro_url = admin_url( 'admin.php?page=pay4all-form-go-pro' );
			echo '<p class="description" style="background:#f6f7f7;border:1px solid #dcdcde;border-left:4px solid #7531E3;padding:10px 12px;margin:0;">'
				. esc_html( PdfGenerator::requires_pro_notice() )
				. '</p>'
				. '<p style="margin:8px 0 0;">'
				. '<a class="button" href="' . esc_url( $pro_url ) . '">'
				. esc_html__( 'Upgrade to Pay4All Shop Pro', 'pay4all-form' )
				. '</a></p>';
			return;
		}
		if ( ! PdfGenerator::bootstrap() ) {
			echo '<p class="description" style="color:#b32d2e;">'
				. esc_html( PdfGenerator::missing_library_notice() )
				. '</p>';
			return;
		}
		echo '<p>';
		if ( $inv_on ) {
			$url = self::build_url( $post->ID, 'invoice' );
			echo '<a class="button button-primary" href="' . esc_url( $url ) . '" target="_blank" style="width:100%;text-align:center;margin-bottom:6px;">'
				. esc_html__( 'Download invoice', 'pay4all-form' )
				. '</a>';
		}
		if ( $dn_on ) {
			$url = self::build_url( $post->ID, 'delivery-note' );
			echo '<a class="button" href="' . esc_url( $url ) . '" target="_blank" style="width:100%;text-align:center;">'
				. esc_html__( 'Download delivery note', 'pay4all-form' )
				. '</a>';
		}
		echo '</p>';
	}

	/**
	 * Nonced download URL. Reused by the admin meta box AND by the
	 * public-facing e-mail attachment path (which just needs the same
	 * URL to reach the file, though attachments prefer a filesystem path).
	 */
	public static function build_url( int $order_id, string $doc ) : string {
		$url = admin_url( 'admin-post.php' );
		return add_query_arg( [
			'action'   => self::ACTION,
			'order'    => $order_id,
			'doc'      => $doc,
			'_wpnonce' => wp_create_nonce( self::ACTION . '_' . $order_id . '_' . $doc ),
		], $url );
	}

	public static function stream() : void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Unauthorized access.', 'pay4all-form' ), '', [ 'response' => 403 ] );
		}
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		$doc      = isset( $_GET['doc'] )   ? sanitize_key( wp_unslash( $_GET['doc'] ) ) : '';
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! in_array( $doc, [ 'invoice', 'delivery-note' ], true ) ) {
			wp_die( esc_html__( 'Document inconnu.', 'pay4all-form' ), '', [ 'response' => 400 ] );
		}
		if ( ! wp_verify_nonce( $nonce, self::ACTION . '_' . $order_id . '_' . $doc ) ) {
			wp_die( esc_html__( 'Download link expired.', 'pay4all-form' ), '', [ 'response' => 400 ] );
		}
		if ( ! PdfGenerator::is_pro_active() ) {
			wp_die( esc_html( PdfGenerator::requires_pro_notice() ), '', [ 'response' => 403 ] );
		}
		if ( $doc === 'invoice' && empty( Schema::get( 'invoice_enabled', 0 ) ) ) {
			wp_die( esc_html__( 'Invoice generation is not enabled.', 'pay4all-form' ), '', [ 'response' => 403 ] );
		}
		if ( $doc === 'delivery-note' && empty( Schema::get( 'delivery_note_enabled', 0 ) ) ) {
			wp_die( esc_html__( 'Delivery note generation is not enabled.', 'pay4all-form' ), '', [ 'response' => 403 ] );
		}
		if ( ! PdfGenerator::bootstrap() ) {
			wp_die( esc_html( PdfGenerator::missing_library_notice() ), '', [ 'response' => 500 ] );
		}
		$bytes = $doc === 'invoice'
			? PdfGenerator::generate_invoice( $order_id )
			: PdfGenerator::generate_delivery_note( $order_id );
		if ( ! is_string( $bytes ) || $bytes === '' ) {
			wp_die( esc_html__( 'Unable to generate the PDF.', 'pay4all-form' ), '', [ 'response' => 500 ] );
		}
		$number   = Order::number( $order_id );
		$prefix   = $doc === 'invoice' ? 'facture' : 'bon-livraison';
		$filename = $prefix . '-' . $number . '.pdf';
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF payload.
		echo $bytes;
		exit;
	}

	private static function any_document_enabled() : bool {
		return ! empty( Schema::get( 'invoice_enabled', 0 ) )
			|| ! empty( Schema::get( 'delivery_note_enabled', 0 ) );
	}
}
