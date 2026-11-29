<?php
namespace Pay4All\Form\Admin\Csv;

use Pay4All\Form\Admin\Menu;
use Pay4All\Form\Admin\Orders\ListTable;
use Pay4All\Form\Admin\Orders\Statuses;
use Pay4All\Form\Domain\Order;
use Pay4All\Form\Integrations\Pro;
use Pay4All\Form\PostTypes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * CSV / XLS export of orders. Filter form + admin-post.php download endpoint.
 *
 * Both formats are gated behind Pay4All Pro : the buttons on the export page
 * are visually disabled with a "PRO" pill when the licence is inactive, and
 * every entry point re-checks Pro::is_pay4all_pro_installed() before streaming a file so a
 * merchant who guesses the direct URL still hits a proper 403.
 */
final class Exporter {

	public const ACTION     = 'p4all_export_csv';
	public const ACTION_XLS = 'p4all_export_xls';

	public static function register() : void {
		add_action( 'admin_post_' . self::ACTION,     [ self::class, 'download' ] );
		add_action( 'admin_post_' . self::ACTION_XLS, [ self::class, 'download_xls' ] );
	}

	public static function render_page() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		$forms = get_posts( [
			'post_type'      => PostTypes::FORM,
			'post_status'    => [ 'publish', 'draft' ],
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		] );
		?>
		<div class="wrap p4all-settings">
			<h1><?php esc_html_e( 'Order export', 'pay4all-form' ); ?></h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( self::ACTION, '_p4all_csv_nonce' ); ?>

				<div class="p4all-color-sections">
					<section class="p4all-color-section">
						<h2><?php esc_html_e( 'Filters', 'pay4all-form' ); ?></h2>
						<table class="form-table">
							<tr><th><label for="from"><?php esc_html_e( 'From', 'pay4all-form' ); ?></label></th>
								<td><input type="date" id="from" name="from"></td></tr>
							<tr><th><label for="to"><?php esc_html_e( 'To', 'pay4all-form' ); ?></label></th>
								<td><input type="date" id="to" name="to"></td></tr>
							<tr><th><label for="form_id"><?php esc_html_e( 'Form', 'pay4all-form' ); ?></label></th>
								<td>
									<select id="form_id" name="form_id">
										<option value=""><?php esc_html_e( 'All', 'pay4all-form' ); ?></option>
										<?php foreach ( $forms as $f ) : ?>
											<option value="<?php echo esc_attr( $f->ID ); ?>"><?php echo esc_html( $f->post_title ); ?></option>
										<?php endforeach; ?>
									</select>
								</td></tr>
							<tr><th><label for="status"><?php esc_html_e( 'Order status', 'pay4all-form' ); ?></label></th>
								<td>
									<select id="status" name="status">
										<option value=""><?php esc_html_e( 'All', 'pay4all-form' ); ?></option>
										<?php foreach ( Statuses::all() as $slug => $data ) : ?>
											<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $data['label'] ); ?></option>
										<?php endforeach; ?>
									</select>
								</td></tr>
							<tr><th><label for="payment"><?php esc_html_e( 'Payment status', 'pay4all-form' ); ?></label></th>
								<td>
									<select id="payment" name="payment">
										<option value=""><?php esc_html_e( 'All', 'pay4all-form' ); ?></option>
										<?php foreach ( Statuses::payment_statuses() as $slug => $label ) : ?>
											<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</td></tr>
						</table>
					</section>

					<section class="p4all-color-section">
						<h2><?php esc_html_e( 'Download', 'pay4all-form' ); ?></h2>
						<?php
						$pay4all_export_pro            = Pro::is_pay4all_pro_installed();
						$pay4all_export_disabled_style = $pay4all_export_pro ? '' : 'opacity:.55;cursor:not-allowed;';
						// Disabled state emitted via WP's `disabled()` helper + a
						// separate aria-disabled block so every fragment we output
						// is either whitelisted (disabled()) or literal HTML that
						// contains no dynamic value — WordPress.Security.EscapeOutput
						// sniff satisfied.
						?>
						<p class="description">
							<?php if ( $pay4all_export_pro ) : ?>
								<?php esc_html_e( 'Choose the export format. Both buttons apply the filters defined above.', 'pay4all-form' ); ?>
							<?php else : ?>
								<?php
								printf(
									/* translators: %s: link to the Pay4All Pro upsell page. */
									esc_html__( 'Order CSV and XLS export is reserved for %s.', 'pay4all-form' ),
									'<a href="' . esc_url( admin_url( 'admin.php?page=' . Menu::SLUG_GO_PRO ) ) . '">' . esc_html__( 'Pay4All Pro', 'pay4all-form' ) . '</a>'
								);
								?>
							<?php endif; ?>
						</p>
						<p style="margin:0;">
							<?php // Each submit button sets $_POST['action'] to its
							// own value — admin-post.php then dispatches to the
							// matching admin_post_ handler (CSV or XLS). Sharing
							// the same nonce keeps a single form field. ?>
							<button type="submit" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" class="button button-primary" <?php disabled( ! $pay4all_export_pro ); ?><?php if ( ! $pay4all_export_pro ) : ?> aria-disabled="true"<?php endif; ?> style="<?php echo esc_attr( $pay4all_export_disabled_style ); ?>"><?php esc_html_e( 'Download CSV', 'pay4all-form' ); ?></button>
							<?php if ( ! $pay4all_export_pro ) : ?><span class="p4all-pro-badge" style="display:inline-block;margin-left:6px;padding:2px 8px;background:#7531E3;color:#fff;border-radius:10px;font-size:11px;font-weight:600;vertical-align:middle;">PRO</span><?php endif; ?>
							<button type="submit" name="action" value="<?php echo esc_attr( self::ACTION_XLS ); ?>" class="button button-secondary" <?php disabled( ! $pay4all_export_pro ); ?><?php if ( ! $pay4all_export_pro ) : ?> aria-disabled="true"<?php endif; ?> style="margin-left:8px;<?php echo esc_attr( $pay4all_export_disabled_style ); ?>"><?php esc_html_e( 'Download XLS', 'pay4all-form' ); ?></button>
							<?php if ( ! $pay4all_export_pro ) : ?><span class="p4all-pro-badge" style="display:inline-block;margin-left:6px;padding:2px 8px;background:#7531E3;color:#fff;border-radius:10px;font-size:11px;font-weight:600;vertical-align:middle;">PRO</span><?php endif; ?>
						</p>
					</section>
				</div>
			</form>
		</div>
		<?php
	}

	public static function download() : void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) ); }
		check_admin_referer( self::ACTION, '_p4all_csv_nonce' );
		if ( ! Pro::is_pay4all_pro_installed() ) {
			wp_die( esc_html__( 'Order CSV export is reserved for Pay4All Pro.', 'pay4all-form' ), '', [ 'response' => 403 ] );
		}
		[ $headers, $rows ] = self::collect_dataset();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="pay4all-form-orders-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo "\xEF\xBB\xBF"; // BOM for Excel

		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, $headers );
		foreach ( $rows as $row ) {
			fputcsv( $out, self::csv_safe_row( $row ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream, no filesystem write.
		fclose( $out );
		exit;
	}

	/**
	 * Excel export — real XLSX (Open XML) delivered as .xlsx so Excel opens
	 * it without the "format et extension ne correspondent pas" warning.
	 * Filter form + query are identical to the CSV path; only the output
	 * format differs.
	 */
	public static function download_xls() : void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) ); }
		check_admin_referer( self::ACTION, '_p4all_csv_nonce' );
		if ( ! Pro::is_pay4all_pro_installed() ) {
			wp_die( esc_html__( 'Order XLS export is reserved for Pay4All Pro.', 'pay4all-form' ), '', [ 'response' => 403 ] );
		}
		[ $headers, $rows ] = self::collect_dataset();

		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="pay4all-form-orders-' . gmdate( 'Y-m-d' ) . '.xlsx"' );
		self::stream_xlsx( __( 'Orders', 'pay4all-form' ), $headers, $rows );
		exit;
	}

	/**
	 * Reads the filter form from $_POST, runs the query and returns the pair
	 * [ header row, data rows ]. Shared by the CSV + XLS downloads so any
	 * future column change stays in one place.
	 *
	 * @return array{0:array<string>,1:array<array<int|string,mixed>>}
	 */
	private static function collect_dataset() : array {
		// Nonce is verified by every public entry point BEFORE this helper
		// runs — see `download()` and `download_xls()` above, each of which
		// calls `check_admin_referer( self::ACTION, '_p4all_csv_nonce' )`.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by the two public download_* handlers upstream.
		$from    = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['from'] ) ) : '';
		$to      = isset( $_POST['to'] )   ? sanitize_text_field( wp_unslash( (string) $_POST['to'] ) ) : '';
		$form_id = isset( $_POST['form_id'] ) ? (int) $_POST['form_id'] : 0;
		$status  = isset( $_POST['status'] )  ? sanitize_key( wp_unslash( (string) $_POST['status'] ) ) : '';
		$payment = isset( $_POST['payment'] ) ? sanitize_key( wp_unslash( (string) $_POST['payment'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$args = [
			'post_type'      => PostTypes::ORDER,
			'post_status'    => $status !== '' ? $status : array_keys( Statuses::all() ),
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'ASC',
		];
		if ( $from !== '' ) { $args['date_query'][] = [ 'after' => $from, 'inclusive' => true ]; }
		if ( $to !== '' )   { $args['date_query'][] = [ 'before' => $to, 'inclusive' => true ]; }

		$meta = [];
		if ( $form_id > 0 ) { $meta[] = [ 'key' => Order::META_FORM_ID, 'value' => $form_id ]; }
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin export, runs on demand only.
		if ( $meta )       { $args['meta_query'] = $meta; }

		$orders = get_posts( $args );

		$headers = [
			'order_number', 'date',
			'firstname', 'lastname', 'email', 'phone',
			'address', 'zip', 'city', 'country',
			'products', 'subtotal', 'delivery_label', 'delivery_price', 'total', 'currency',
			'payment_method', 'payment_status', 'order_status', 'comment',
		];
		$rows = [];
		foreach ( $orders as $o ) {
			$c   = Order::customer( $o->ID );
			$it  = Order::items( $o->ID );
			$t   = Order::totals( $o->ID );
			$d   = Order::delivery( $o->ID );
			$p   = Order::payment( $o->ID );

			if ( $payment !== '' && ( $p['status'] ?? '' ) !== $payment ) { continue; }

			$products_str = implode( '; ', array_map( static function ( $i ) {
				return sprintf( '%s x%d', $i['title'] ?? '', (int) ( $i['qty'] ?? 0 ) );
			}, $it ) );

			$rows[] = [
				Order::number( $o->ID ),
				get_the_date( 'Y-m-d H:i', $o ),
				$c['firstname'] ?? '',
				$c['lastname']  ?? '',
				$c['email']     ?? '',
				$c['phone']     ?? '',
				$c['address']   ?? '',
				$c['zip']       ?? '',
				$c['city']      ?? '',
				$c['country']   ?? '',
				$products_str,
				$t['subtotal']  ?? 0,
				$d['label']     ?? '',
				$d['price']     ?? 0,
				$t['total']     ?? 0,
				// Currency stored as [ 'code' => 'CHF', … ] since 1.3.7;
				// keep the legacy string shape working for old orders.
				is_array( $t['currency'] ?? null ) ? (string) ( $t['currency']['code'] ?? '' ) : (string) ( $t['currency'] ?? '' ),
				ListTable::payment_method_label( (string) ( $p['method'] ?? '' ) ),
				Statuses::payment_label( (string) ( $p['status'] ?? '' ) ),
				Statuses::label( (string) $o->post_status ),
				$c['comment']   ?? '',
			];
		}
		return [ $headers, $rows ];
	}

	/**
	 * Streams a valid Open XML .xlsx workbook to stdout. Built from scratch
	 * with ZipArchive so we don't need PhpSpreadsheet (keeps the plugin
	 * dependency-free). All cells are inline strings — no shared strings
	 * table, no column-type inference — which keeps leading zeros in codes
	 * postaux, IBAN prefixes, phone numbers…
	 *
	 * The header row uses a bold + light-grey fill style so the sheet reads
	 * like a report as soon as it opens.
	 *
	 * @param array<string>                       $headers
	 * @param array<array<int|string,mixed>>      $rows
	 */
	/**
	 * Neutralise the leading character of any cell that would otherwise
	 * be evaluated as a formula by Excel / LibreOffice Calc (CWE-1236 —
	 * CSV formula injection). Applied ONLY to the CSV write path : the
	 * real .xlsx path already emits inline strings (`t="inlineStr"`),
	 * which spreadsheets never evaluate. Non-string values (int, float,
	 * bool) are safe by construction.
	 *
	 * @param  array<int|string,mixed> $row
	 * @return array<int|string,mixed>
	 */
	private static function csv_safe_row( array $row ) : array {
		$sniff = [ '=', '+', '-', '@', "\t", "\r" ];
		return array_map( static function ( $v ) use ( $sniff ) {
			if ( ! is_string( $v ) || $v === '' ) { return $v; }
			return in_array( $v[0], $sniff, true ) ? "'" . $v : $v;
		}, $row );
	}

	public static function stream_xlsx( string $sheet_name, array $headers, array $rows ) : void {
		if ( ! class_exists( '\\ZipArchive' ) ) {
			// Extremely rare on shared hosts — but if the zip extension is
			// disabled we degrade to CSV rather than serving a broken file.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://output stream, no WP_Filesystem equivalent.
			$out = fopen( 'php://output', 'w' );
			fputcsv( $out, $headers );
			foreach ( $rows as $r ) { fputcsv( $out, self::csv_safe_row( $r ) ); }
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream opened above.
			fclose( $out );
			return;
		}

		$sheet_name = $sheet_name !== '' ? $sheet_name : 'Sheet1';
		// Excel restricts sheet names to 31 chars and disallows a few
		// characters — trim/strip so we never emit an invalid workbook.
		$sheet_name = substr( preg_replace( '#[\?\*\[\]:]#', ' ', $sheet_name ), 0, 31 );

		// Assemble the sheet1.xml body (the heaviest chunk).
		$col_letter = static function ( int $n ) : string {
			// 1 => A, 26 => Z, 27 => AA, …
			$s = '';
			while ( $n > 0 ) {
				$m  = ( $n - 1 ) % 26;
				$s  = chr( 65 + $m ) . $s;
				$n  = (int) ( ( $n - $m - 1 ) / 26 );
			}
			return $s;
		};
		$esc = static function ( $v ) : string {
			return htmlspecialchars( (string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
		};

		$sheet_xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
		$sheet_xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
		$sheet_xml .= '<sheetData>';
		// Header row (style s="1" = bold + grey fill defined in styles.xml).
		$sheet_xml .= '<row r="1">';
		$col = 0;
		foreach ( $headers as $h ) {
			$col++;
			$ref = $col_letter( $col ) . '1';
			$sheet_xml .= '<c r="' . $ref . '" s="1" t="inlineStr"><is><t xml:space="preserve">' . $esc( $h ) . '</t></is></c>';
		}
		$sheet_xml .= '</row>';
		// Data rows.
		$r_idx = 1;
		foreach ( $rows as $row ) {
			$r_idx++;
			$sheet_xml .= '<row r="' . $r_idx . '">';
			$col = 0;
			foreach ( $row as $cell ) {
				$col++;
				$ref = $col_letter( $col ) . $r_idx;
				$sheet_xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . $esc( (string) $cell ) . '</t></is></c>';
			}
			$sheet_xml .= '</row>';
		}
		$sheet_xml .= '</sheetData></worksheet>';

		$parts = [
			'[Content_Types].xml' =>
				'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
				. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
				. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
				. '<Default Extension="xml" ContentType="application/xml"/>'
				. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
				. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
				. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
				. '</Types>',
			'_rels/.rels' =>
				'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
				. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
				. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
				. '</Relationships>',
			'xl/_rels/workbook.xml.rels' =>
				'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
				. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
				. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
				. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
				. '</Relationships>',
			'xl/workbook.xml' =>
				'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
				. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
				. '<sheets><sheet name="' . $esc( $sheet_name ) . '" sheetId="1" r:id="rId1"/></sheets>'
				. '</workbook>',
			'xl/styles.xml' =>
				'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
				. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
				. '<fonts count="2">'
					. '<font><sz val="11"/><color rgb="FF000000"/><name val="Calibri"/></font>'
					. '<font><b/><sz val="11"/><color rgb="FF000000"/><name val="Calibri"/></font>'
				. '</fonts>'
				. '<fills count="3">'
					. '<fill><patternFill patternType="none"/></fill>'
					. '<fill><patternFill patternType="gray125"/></fill>'
					. '<fill><patternFill patternType="solid"><fgColor rgb="FFF0F0F1"/><bgColor indexed="64"/></patternFill></fill>'
				. '</fills>'
				. '<borders count="1"><border/></borders>'
				. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
				. '<cellXfs count="2">'
					. '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
					. '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
				. '</cellXfs>'
				. '</styleSheet>',
			'xl/worksheets/sheet1.xml' => $sheet_xml,
		];

		// Write the zip to a temp file, then stream it out. ZipArchive
		// operates on a filesystem path — php://output isn't a seekable
		// stream so we can't hand it directly.
		$tmp = wp_tempnam( 'p4all-xlsx-' );
		if ( ! $tmp ) {
			return;
		}
		$zip = new \ZipArchive();
		if ( $zip->open( $tmp, \ZipArchive::OVERWRITE ) !== true ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temp file cleanup.
			@unlink( $tmp );
			return;
		}
		foreach ( $parts as $path => $content ) {
			$zip->addFromString( $path, $content );
		}
		$zip->close();
		// Stream the freshly-built XLSX bytes to the HTTP response body.
		// `WP_Filesystem` cannot write to the response, so `readfile()` is
		// the correct primitive here.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming to HTTP response body, not touching wp-content.
		readfile( $tmp );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temp file cleanup.
		@unlink( $tmp );
	}
}
