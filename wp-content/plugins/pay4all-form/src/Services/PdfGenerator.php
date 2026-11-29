<?php
namespace Pay4All\Form\Services;

use Pay4All\Form\Admin\Settings\Schema;
use Pay4All\Form\Domain\Order;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * PDF generation service — wraps Dompdf under a thin API so the rest of
 * the plugin never touches the vendor namespace directly. Two documents :
 *
 *   generate_invoice( int $order_id )       — full invoice with prices
 *   generate_delivery_note( int $order_id ) — same layout, no prices
 *
 * Both methods return an in-memory binary string (the raw PDF bytes) or
 * null when Dompdf isn't installed. Callers decide whether to stream it
 * to the browser or write it to a temp file for e-mail attachment.
 *
 * Dompdf installation :
 *   Manual : copy dompdf/dompdf's release into `plugins/pay4all-form/vendor/`
 *            so that `vendor/autoload.php` sits at that path.
 *   Composer (from the plugin directory) :
 *            composer require dompdf/dompdf --no-dev
 */
final class PdfGenerator {

	/**
	 * Check whether Dompdf is available. In this free plugin we NEVER ship
	 * the Dompdf library — it lives in the Pay4All Shop Pro plugin under
	 * `plugins/pay4all-pro/vendor/`. Pro is responsible for requiring its
	 * own `vendor/autoload.php` on init. We just probe for the class
	 * being defined ; if Pro is active + wired correctly, it's here.
	 *
	 * NOTE : does NOT enforce the Pro gate — callers wanting a full
	 * « invoice ready » check should use {@see is_pdf_available()} which
	 * combines this + the Pro-active check.
	 */
	public static function bootstrap() : bool {
		return class_exists( '\\Dompdf\\Dompdf' );
	}

	/**
	 * True when the merchant can actually generate a PDF right now :
	 * Pay4All Shop Pro must be installed AND Dompdf must be loadable.
	 * Free installs get a « Requires Pro » notice ; Pro installs without
	 * Dompdf get the « install the library » notice ; only when both are
	 * ready do we hand out PDFs.
	 */
	public static function is_pdf_available() : bool {
		if ( ! self::is_pro_active() ) { return false; }
		return self::bootstrap();
	}

	/**
	 * True when Pay4All Shop Pro is present + active. Wrapped so the rest
	 * of the plugin can gate features without importing the Integrations
	 * class everywhere.
	 */
	public static function is_pro_active() : bool {
		return class_exists( '\\Pay4All\\Form\\Integrations\\Pro' )
			&& \Pay4All\Form\Integrations\Pro::is_pay4all_pro_installed();
	}

	/**
	 * Localised « Requires Pro » notice returned to the admin UI when the
	 * merchant tries to use invoice / delivery-note generation on the free
	 * version. Kept as its own helper so the Mailer + the download meta
	 * box + a future settings-tab hint share the exact same wording.
	 */
	public static function requires_pro_notice() : string {
		return __( 'Generating invoice and delivery note PDFs requires Pay4All Shop Pro.', 'pay4all-form' );
	}

	/**
	 * Human-friendly reason returned when the merchant HAS Pro but Dompdf
	 * itself isn't installed. Rendered in the admin notice + the empty-
	 * response PDF placeholder.
	 */
	public static function missing_library_notice() : string {
		return __( 'PDF generation requires the Dompdf library. Install it via `composer require dompdf/dompdf` from the plugin directory, or copy Dompdf\'s `vendor/` folder into `plugins/pay4all-form/vendor/`.', 'pay4all-form' );
	}

	/**
	 * Render the invoice PDF for a given order. Returns raw bytes or null.
	 */
	public static function generate_invoice( int $order_id ) : ?string {
		return self::render( $order_id, 'invoice' );
	}

	/**
	 * Render the delivery note PDF (no prices). Returns raw bytes or null.
	 */
	public static function generate_delivery_note( int $order_id ) : ?string {
		return self::render( $order_id, 'delivery-note' );
	}

	private static function render( int $order_id, string $doc ) : ?string {
		if ( ! self::bootstrap() ) { return null; }
		if ( get_post_type( $order_id ) !== \Pay4All\Form\PostTypes::ORDER ) { return null; }
		// Aggregate the domain accessors into a single snapshot the PDF
		// template can iterate — mirrors the shape Tax::breakdown_from_order_data
		// expects so both can share the exact same structure.
		$order = [
			'number'    => Order::number( $order_id ),
			'created'   => (string) get_the_date( 'Y-m-d H:i:s', $order_id ),
			'customer'  => Order::customer( $order_id ),
			'items'     => Order::items( $order_id ),
			'totals'    => Order::totals( $order_id ),
			'delivery'  => Order::delivery( $order_id ),
			'payment'   => Order::payment( $order_id ),
			'currency'  => Order::currency_context( $order_id ),
		];

		// Switch the WP locale to the customer's own language (frozen on
		// the order at checkout under `_p4all_lang`) so every __()
		// / esc_html_e() / payment_method_label() call inside the template
		// resolves in that language. Falls back to the current locale
		// when the meta is missing (very old orders). Restored on the
		// way out — a merchant regenerating the PDF from the admin
		// screen shouldn't drag the customer locale into their session.
		$order_lang = strtolower( (string) get_post_meta( $order_id, '_p4all_lang', true ) );
		$locale_map = [ 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US' ];
		$switched   = false;
		if ( isset( $locale_map[ $order_lang ] ) && function_exists( 'switch_to_locale' ) ) {
			$switched = switch_to_locale( $locale_map[ $order_lang ] );
		}

		// The two documents share the same layout skeleton but the
		// « delivery-note » template omits every price column ; the
		// $show_prices flag is checked inside both partials so we can
		// keep a single unified HTML file.
		$ctx = self::build_context( $order_id, $order, $doc );
		ob_start();
		include P4ALL_FORM_PATH . 'templates/pdf/invoice.php';
		$html = (string) ob_get_clean();

		if ( $switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}

		$dompdf = new \Dompdf\Dompdf( [
			'isRemoteEnabled'    => true,
			'isHtml5ParserEnabled' => true,
			'defaultFont'        => 'DejaVu Sans',
		] );
		$dompdf->loadHtml( $html, 'UTF-8' );
		$dompdf->setPaper( 'A4', 'portrait' );
		$dompdf->render();
		$out = $dompdf->output();
		return is_string( $out ) ? $out : null;
	}

	/**
	 * Persist a PDF to a plugin-owned uploads subfolder and return the
	 * absolute path. Used for e-mail attachments (wp_mail expects file
	 * paths, not raw bytes). Cleanup is opportunistic — files are
	 * overwritten on regeneration, and orphaned files can be pruned by
	 * a future cron.
	 */
	public static function write_to_temp( string $bytes, string $filename ) : ?string {
		$upload  = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) { return null; }
		$dir     = trailingslashit( $upload['basedir'] ) . 'p4all-invoices';
		if ( ! is_dir( $dir ) ) { wp_mkdir_p( $dir ); }
		// Drop an index.html + .htaccess so the folder can't be listed
		// via HTTP nor its contents guessed. wp_upload_dir is web-served
		// so a URL to /uploads/p4all-invoices/foo.pdf would otherwise be
		// downloadable by anyone who knows the filename.
		$idx = $dir . '/index.html';
		if ( ! is_file( $idx ) ) { @file_put_contents( $idx, '' ); }
		$ht  = $dir . '/.htaccess';
		if ( ! is_file( $ht ) ) { @file_put_contents( $ht, "Options -Indexes\nDeny from all\n" ); }
		$name = sanitize_file_name( $filename );
		if ( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) !== 'pdf' ) {
			$name .= '.pdf';
		}
		$path = $dir . '/' . $name;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- wp_upload_dir is used to locate a safe path; binary write is intentional.
		$ok   = @file_put_contents( $path, $bytes );
		return $ok !== false ? $path : null;
	}

	/**
	 * Assemble everything the PDF template needs : merchant identity,
	 * settings, order snapshot (customer, items, totals, delivery info),
	 * VAT breakdown, envelope-window coordinates. Kept as a plain array so
	 * a merchant can filter it via `p4all_form_pdf_context` before rendering.
	 *
	 * @return array<string,mixed>
	 */
	private static function build_context( int $order_id, array $order, string $doc ) : array {
		$logo_id  = (int) Schema::get( 'invoice_logo_id', 0 );
		$logo_url = $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'full' ) : '';
		$logo_path = $logo_id ? (string) get_attached_file( $logo_id ) : '';
		// Dompdf's chroot blocks arbitrary local files and its remote fetcher
		// often trips on SSL / auth-walled uploads dirs, both of which produce
		// the « broken image » placeholder. Reading the file ourselves and
		// embedding it as a base64 data: URI sidesteps both mechanisms.
		$logo_src = '';
		if ( $logo_path !== '' && is_file( $logo_path ) && is_readable( $logo_path ) ) {
			$bytes = @file_get_contents( $logo_path );
			if ( is_string( $bytes ) && $bytes !== '' ) {
				$mime = function_exists( 'mime_content_type' ) ? (string) @mime_content_type( $logo_path ) : '';
				if ( $mime === '' ) {
					$ext  = strtolower( pathinfo( $logo_path, PATHINFO_EXTENSION ) );
					$mime = [ 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml' ][ $ext ] ?? 'image/png';
				}
				$logo_src = 'data:' . $mime . ';base64,' . base64_encode( $bytes );
			}
		}
		if ( $logo_src === '' ) { $logo_src = $logo_url; }
		$ctx = [
			'doc'         => $doc,             // 'invoice' | 'delivery-note'
			'show_prices' => ( $doc === 'invoice' ),
			'order_id'    => $order_id,
			'order'       => $order,
			'merchant'    => [
				'name'    => (string) Schema::get( 'merchant_name',    '' ),
				'address' => (string) Schema::get( 'merchant_address', '' ),
				'email'   => (string) Schema::get( 'notify_email',     '' ),
				'phone'   => (string) Schema::get( 'merchant_phone',   '' ),
			],
			'logo_url'    => $logo_url,
			'logo_path'   => $logo_path,
			'logo_src'    => $logo_src,
			'logo_height_cm' => (float) Schema::get( 'invoice_logo_height_cm', 1.2 ),
			'window'      => [
				'x_mm'      => (int) Schema::get( 'invoice_window_x_mm',      120 ),
				'y_mm'      => (int) Schema::get( 'invoice_window_y_mm',      50 ),
				'width_mm'  => (int) Schema::get( 'invoice_window_width_mm',  75 ),
				'height_mm' => (int) Schema::get( 'invoice_window_height_mm', 45 ),
				'side'      => in_array( (string) Schema::get( 'invoice_window_side', 'right' ), [ 'right', 'left' ], true )
					? (string) Schema::get( 'invoice_window_side', 'right' )
					: 'right',
			],
			'vat_enabled' => Tax::is_enabled(),
			'vat_breakdown' => Tax::is_enabled() ? Tax::breakdown_from_order_data( $order ) : [],
		];
		return (array) apply_filters( 'p4all_form_pdf_context', $ctx, $order_id, $doc );
	}
}
