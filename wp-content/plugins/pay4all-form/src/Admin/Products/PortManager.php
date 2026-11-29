<?php
namespace Pay4All\Form\Admin\Products;

use Pay4All\Form\Admin\Assets;
use Pay4All\Form\Admin\Csv\Exporter as CsvExporter;
use Pay4All\Form\Admin\Menu;
use Pay4All\Form\Domain\Product;
use Pay4All\Form\Integrations\Pro;
use Pay4All\Form\PostTypes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Products export (CSV + XLSX) and CSV import. Adds a single "Exporter /
 * Importer" button next to the H1 of the products list ; that button opens
 * the import page where the merchant finds both the export section (CSV +
 * XLS) and the import section. Consolidated at the merchant's request :
 * previously we surfaced three buttons here (Exporter CSV / Exporter XLS /
 * Importer), which felt busy for a screen the shopkeeper rarely uses.
 *
 * Export is gated behind Pay4All Pro : the buttons on the import page are
 * greyed out with a "PRO" pill when the licence is inactive, and every
 * server-side entry point re-checks Pro::is_pay4all_pro_installed() before streaming a
 * file so a merchant guessing the direct URL still hits a 403.
 */
final class PortManager {

	public const SLUG_IMPORT   = 'pay4all-form-products-import';
	public const ACTION_EXPORT_CSV = 'p4all_products_export_csv';
	public const ACTION_EXPORT_XLS = 'p4all_products_export_xls';
	public const ACTION_IMPORT     = 'p4all_products_import';

	public static function register() : void {
		add_action( 'admin_menu',                                       [ self::class, 'add_import_submenu' ] );
		add_action( 'admin_head-edit.php',                              [ self::class, 'inject_action_buttons' ] );
		add_action( 'admin_post_' . self::ACTION_EXPORT_CSV,            [ self::class, 'handle_export_csv' ] );
		add_action( 'admin_post_' . self::ACTION_EXPORT_XLS,            [ self::class, 'handle_export_xls' ] );
		add_action( 'admin_post_' . self::ACTION_IMPORT,                [ self::class, 'handle_import' ] );
	}

	public static function add_import_submenu() : void {
		// Orphan submenu (parent = null) — reachable via the "Exporter /
		// Importer" button injected on the products list, not by the sidebar.
		add_submenu_page(
			null,
			__( 'Export / Import products', 'pay4all-form' ),
			__( 'Export / Import products', 'pay4all-form' ),
			'manage_options',
			self::SLUG_IMPORT,
			[ self::class, 'render_import_page' ]
		);
	}

	/**
	 * Injects a single "Exporter / Importer" button next to the H1 of the
	 * products list. The button opens the import page where the merchant
	 * finds both the export section (CSV + XLS) and the import section.
	 * Consolidated into one entry point at the merchant's request : previously
	 * we surfaced three buttons here (Exporter CSV / Exporter XLS / Importer),
	 * which felt busy for a screen the shopkeeper rarely uses.
	 */
	public static function inject_action_buttons() : void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen ) { return; }
		if ( $screen->post_type !== PostTypes::PRODUCT || $screen->base !== 'edit' ) { return; }

		$import_url = admin_url( 'admin.php?page=' . self::SLUG_IMPORT );
		$label      = esc_html__( 'Export / Import', 'pay4all-form' );

		$js = "document.addEventListener('DOMContentLoaded', function () {"
			. "var h1 = document.querySelector('.wrap .wp-heading-inline');"
			. "if (!h1) { return; }"
			. "var a = document.createElement('a');"
			. "a.href = " . wp_json_encode( $import_url ) . ";"
			. "a.className = 'page-title-action';"
			. "a.textContent = " . wp_json_encode( $label ) . ";"
			. "h1.insertAdjacentElement('afterend', a);"
			. "});";
		wp_add_inline_script( Assets::HANDLE_JS, $js );
	}

	// ------------------------------------------------------------------ EXPORT

	public static function handle_export_csv() : void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'forbidden', '', [ 'response' => 403 ] ); }
		check_admin_referer( self::ACTION_EXPORT_CSV );
		if ( ! Pro::is_pay4all_pro_installed() ) {
			wp_die( esc_html__( 'Product CSV export is reserved for Pay4All Pro.', 'pay4all-form' ), '', [ 'response' => 403 ] );
		}
		[ $headers, $rows ] = self::collect_dataset();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="pay4all-products-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo "\xEF\xBB\xBF"; // BOM for Excel

		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, $headers );
		foreach ( $rows as $r ) { fputcsv( $out, $r ); }
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream.
		fclose( $out );
		exit;
	}

	public static function handle_export_xls() : void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'forbidden', '', [ 'response' => 403 ] ); }
		check_admin_referer( self::ACTION_EXPORT_XLS );
		if ( ! Pro::is_pay4all_pro_installed() ) {
			wp_die( esc_html__( 'Product XLS export is reserved for Pay4All Pro.', 'pay4all-form' ), '', [ 'response' => 403 ] );
		}
		[ $headers, $rows ] = self::collect_dataset();

		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="pay4all-products-' . gmdate( 'Y-m-d' ) . '.xlsx"' );
		CsvExporter::stream_xlsx( __( 'Products', 'pay4all-form' ), $headers, $rows );
		exit;
	}

/**
	 * @return array{0:array<string>,1:array<array<int|string,mixed>>}
	 */
	private static function collect_dataset() : array {
		$posts = get_posts( [
			'post_type'      => PostTypes::PRODUCT,
			'post_status'    => [ 'publish', 'draft', 'pending', 'private' ],
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		] );

		$headers = [
			'id', 'title', 'status', 'type',
			'price', 'regular_price', 'sale_price',
			'sku',
			'stock_managed', 'stock_qty',
			'min_qty', 'max_qty', 'qty_step',
			'short_desc',
		];
		$rows = [];
		foreach ( $posts as $p ) {
			$pid = (int) $p->ID;
			$rows[] = [
				$pid,
				get_the_title( $p ),
				(string) $p->post_status,
				Product::type( $pid ),
				number_format( (float) Product::price( $pid ),          2, '.', '' ),
				number_format( (float) Product::regular_price( $pid ),  2, '.', '' ),
				number_format( (float) Product::sale_price( $pid ),     2, '.', '' ),
				(string) get_post_meta( $pid, '_p4all_sku', true ),
				Product::manages_stock( $pid ) ? 1 : 0,
				Product::manages_stock( $pid ) ? Product::stock_qty( $pid ) : '',
				Product::min_qty( $pid ),
				Product::max_qty( $pid ),
				Product::qty_step( $pid ),
				wp_strip_all_tags( (string) Product::short_desc( $pid ) ),
			];
		}
		return [ $headers, $rows ];
	}

	// ------------------------------------------------------------------ IMPORT

	public static function render_import_page() : void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) ); }
		$flash = get_transient( 'p4all_products_import_flash_' . get_current_user_id() );
		if ( $flash ) { delete_transient( 'p4all_products_import_flash_' . get_current_user_id() ); }
		?>
		<div class="wrap p4all-settings">
			<h1><?php esc_html_e( 'Export / Import products', 'pay4all-form' ); ?></h1>

			<?php if ( is_array( $flash ) ) : ?>
				<div class="notice notice-<?php echo ! empty( $flash['ok'] ) ? 'success' : 'error'; ?> is-dismissible" style="margin:14px 0;">
					<p><?php echo esc_html( (string) $flash['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<?php
			$pay4all_products_pro          = Pro::is_pay4all_pro_installed();
			$pay4all_products_export_csv   = add_query_arg( [
				'action'   => self::ACTION_EXPORT_CSV,
				'_wpnonce' => wp_create_nonce( self::ACTION_EXPORT_CSV ),
			], admin_url( 'admin-post.php' ) );
			$pay4all_products_export_xls   = add_query_arg( [
				'action'   => self::ACTION_EXPORT_XLS,
				'_wpnonce' => wp_create_nonce( self::ACTION_EXPORT_XLS ),
			], admin_url( 'admin-post.php' ) );
			$pay4all_products_pro_url      = admin_url( 'admin.php?page=' . Menu::SLUG_GO_PRO );
			$pay4all_products_dis_style    = $pay4all_products_pro ? '' : 'opacity:.55;cursor:not-allowed;pointer-events:none;';
			// aria-disabled + onclick guard emitted via inline conditional
			// blocks below (literal HTML, no dynamic value inside) so the
			// WordPress.Security.EscapeOutput sniff stays happy. The visual
			// grey-out + pointer-events lock lives in $pay4all_products_dis_style
			// which is echoed through esc_attr().
			?>

			<div class="p4all-color-sections">
				<section class="p4all-color-section">
					<h2><?php esc_html_e( 'Export products', 'pay4all-form' ); ?></h2>
					<p class="description">
						<?php if ( $pay4all_products_pro ) : ?>
							<?php esc_html_e( 'Download the complete list of products (categories and brands included).', 'pay4all-form' ); ?>
						<?php else : ?>
							<?php
							printf(
								/* translators: %s: link to the Pay4All Pro upsell page. */
								esc_html__( 'Product CSV and XLS export is reserved for %s.', 'pay4all-form' ),
								'<a href="' . esc_url( $pay4all_products_pro_url ) . '">' . esc_html__( 'Pay4All Pro', 'pay4all-form' ) . '</a>'
							);
							?>
						<?php endif; ?>
					</p>
					<p style="margin:0;">
						<a href="<?php echo esc_url( $pay4all_products_pro ? $pay4all_products_export_csv : '#' ); ?>" class="button button-primary"<?php if ( ! $pay4all_products_pro ) : ?> aria-disabled="true" onclick="return false;"<?php endif; ?> style="<?php echo esc_attr( $pay4all_products_dis_style ); ?>">
							<?php esc_html_e( 'Export CSV', 'pay4all-form' ); ?>
						</a>
						<?php if ( ! $pay4all_products_pro ) : ?><span class="p4all-pro-badge" style="display:inline-block;margin-left:6px;padding:2px 8px;background:#7531E3;color:#fff;border-radius:10px;font-size:11px;font-weight:600;vertical-align:middle;">PRO</span><?php endif; ?>
						<a href="<?php echo esc_url( $pay4all_products_pro ? $pay4all_products_export_xls : '#' ); ?>" class="button button-secondary"<?php if ( ! $pay4all_products_pro ) : ?> aria-disabled="true" onclick="return false;"<?php endif; ?> style="margin-left:8px;<?php echo esc_attr( $pay4all_products_dis_style ); ?>">
							<?php esc_html_e( 'Export XLS', 'pay4all-form' ); ?>
						</a>
						<?php if ( ! $pay4all_products_pro ) : ?><span class="p4all-pro-badge" style="display:inline-block;margin-left:6px;padding:2px 8px;background:#7531E3;color:#fff;border-radius:10px;font-size:11px;font-weight:600;vertical-align:middle;">PRO</span><?php endif; ?>
					</p>
				</section>

				<section class="p4all-color-section">
					<h2>
						<?php esc_html_e( 'Choose a CSV file', 'pay4all-form' ); ?>
						<?php if ( ! $pay4all_products_pro ) : ?><span class="p4all-pro-badge" style="display:inline-block;margin-left:8px;padding:2px 8px;background:#7531E3;color:#fff;border-radius:10px;font-size:11px;font-weight:600;vertical-align:middle;">PRO</span><?php endif; ?>
					</h2>
					<p class="description">
						<?php if ( $pay4all_products_pro ) : ?>
							<?php esc_html_e( 'Expected file: UTF-8 encoded CSV, comma or semicolon separator, with the following header (identical to the one produced by « Export CSV »).', 'pay4all-form' ); ?>
						<?php else : ?>
							<?php
							printf(
								/* translators: %s: link to the Pay4All Pro upsell page. */
								esc_html__( 'Product CSV import is reserved for %s.', 'pay4all-form' ),
								'<a href="' . esc_url( $pay4all_products_pro_url ) . '">' . esc_html__( 'Pay4All Pro', 'pay4all-form' ) . '</a>'
							);
							?>
						<?php endif; ?>
					</p>
					<pre style="background:#f6f7f7;padding:8px 12px;border-radius:4px;overflow:auto;font-size:12px;">id,title,status,type,price,regular_price,sale_price,sku,stock_managed,stock_qty,min_qty,max_qty,qty_step,short_desc</pre>
					<ul style="list-style:disc;padding-left:20px;color:#555;font-size:13px;">
						<li><?php esc_html_e( 'One row = one product. Empty id column → new product created. Numeric id → existing product updated.', 'pay4all-form' ); ?></li>
						<li><?php esc_html_e( 'status : publish, draft, pending ou private. type : physical ou virtual.', 'pay4all-form' ); ?></li>
					</ul>

					<?php // Whole form dimmed + interaction-blocked when Pro is not
					// installed. The <fieldset disabled> disables every child
					// control (file input, checkbox, submit) natively and the
					// wrapper style greys the whole section out. Server-side
					// handle_import() also refuses if Pro is missing. ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="p4all-import-form" style="margin-top:16px;<?php echo esc_attr( $pay4all_products_dis_style ); ?>">
						<?php wp_nonce_field( self::ACTION_IMPORT, '_p4all_import_nonce' ); ?>
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_IMPORT ); ?>">

						<fieldset<?php echo $pay4all_products_pro ? '' : ' disabled aria-disabled="true"'; ?> style="border:0;margin:0;padding:0;">

						<label class="p4all-uploader" id="p4all-uploader">
							<input type="file" name="p4all_import_file" accept=".csv,text/csv" required class="p4all-uploader__input">
							<span class="p4all-uploader__icon" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" width="52" height="52" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
									<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
									<polyline points="17 8 12 3 7 8"/>
									<line x1="12" y1="3" x2="12" y2="15"/>
								</svg>
							</span>
							<span class="p4all-uploader__title"><?php esc_html_e( 'Click to choose a CSV file', 'pay4all-form' ); ?></span>
							<span class="p4all-uploader__hint"><?php esc_html_e( 'or drag and drop your file here', 'pay4all-form' ); ?></span>
							<span class="p4all-uploader__file" hidden></span>
							<span class="p4all-uploader__reset button-link" hidden><?php esc_html_e( 'Change file', 'pay4all-form' ); ?></span>
						</label>

						<p style="margin-top:14px;">
							<label>
								<input type="checkbox" name="delete_others" value="1">
								<?php esc_html_e( 'Delete products missing from the file (dangerous! Do not tick if the file contains only a subset of the catalog.)', 'pay4all-form' ); ?>
							</label>
						</p>
						<p>
							<button type="submit" class="button button-primary button-hero" id="p4all-import-submit" disabled><?php esc_html_e( 'Start import', 'pay4all-form' ); ?></button>
							<?php if ( ! $pay4all_products_pro ) : ?><span class="p4all-pro-badge" style="display:inline-block;margin-left:6px;padding:2px 8px;background:#7531E3;color:#fff;border-radius:10px;font-size:11px;font-weight:600;vertical-align:middle;">PRO</span><?php endif; ?>
							<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PostTypes::PRODUCT ) ); ?>" class="button"><?php esc_html_e( 'Back to list', 'pay4all-form' ); ?></a>
						</p>

						</fieldset>
					</form>

					<style>
						.p4all-uploader{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;padding:34px 20px;margin:16px 0 0;border:2px dashed #c3c4c7;border-radius:10px;background:#fbfbfc;cursor:pointer;transition:border-color .15s,background .15s,color .15s;color:#50575e;text-align:center;max-width:780px}
						.p4all-uploader:hover,.p4all-uploader.is-dragover{border-color:#2271b1;background:#eef4fb;color:#2271b1}
						.p4all-uploader__input{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;border:0}
						.p4all-uploader__icon svg{display:block}
						.p4all-uploader__title{font-size:16px;font-weight:600;line-height:1.3}
						.p4all-uploader__hint{font-size:13px;color:#777}
						.p4all-uploader__file{font-size:14px;font-weight:600;color:#1b8c4a;margin-top:8px;word-break:break-all;max-width:100%}
						.p4all-uploader__reset{margin-top:4px;font-size:12px;color:#2271b1;background:none;border:0;padding:0;cursor:pointer}
						.p4all-uploader.has-file{border-color:#1b8c4a;background:#f0fbf3;color:#1b8c4a}
						.p4all-uploader.has-file .p4all-uploader__title,
						.p4all-uploader.has-file .p4all-uploader__hint{display:none}
					</style>

					<script>
						(function(){
							var el = document.getElementById('p4all-uploader');
							if(!el) return;
							var input = el.querySelector('.p4all-uploader__input');
							var out = el.querySelector('.p4all-uploader__file');
							var reset = el.querySelector('.p4all-uploader__reset');
							var submit = document.getElementById('p4all-import-submit');
							function show(name){
								if(!name){
									out.hidden = true; out.textContent = '';
									reset.hidden = true;
									el.classList.remove('has-file');
									if(submit) submit.disabled = true;
									return;
								}
								out.hidden = false; out.textContent = name;
								reset.hidden = false;
								el.classList.add('has-file');
								if(submit) submit.disabled = false;
							}
							input.addEventListener('change', function(){
								show(this.files && this.files[0] ? this.files[0].name : '');
							});
							reset.addEventListener('click', function(e){
								e.preventDefault(); e.stopPropagation();
								input.value = '';
								show('');
							});
							['dragenter','dragover'].forEach(function(ev){
								el.addEventListener(ev, function(e){ e.preventDefault(); el.classList.add('is-dragover'); });
							});
							['dragleave','drop'].forEach(function(ev){
								el.addEventListener(ev, function(e){ e.preventDefault(); el.classList.remove('is-dragover'); });
							});
							el.addEventListener('drop', function(e){
								if(e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length){
									input.files = e.dataTransfer.files;
									show(e.dataTransfer.files[0].name);
								}
							});
						})();
					</script>
				</section>
			</div>
		</div>
		<?php
	}

	public static function handle_import() : void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) ); }
		check_admin_referer( self::ACTION_IMPORT, '_p4all_import_nonce' );
		if ( ! Pro::is_pay4all_pro_installed() ) {
			wp_die( esc_html__( 'Product CSV import is reserved for Pay4All Pro.', 'pay4all-form' ), '', [ 'response' => 403 ] );
		}

		$redirect = admin_url( 'admin.php?page=' . self::SLUG_IMPORT );
		$user_id  = get_current_user_id();

		// Only the temp-path string is read; validated by `is_uploaded_file()`
		// which is the WP-recommended way to authenticate an upload path.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is a PHP-generated server path validated via is_uploaded_file().
		if ( empty( $_FILES['p4all_import_file']['tmp_name'] ) || ! is_uploaded_file( sanitize_text_field( wp_unslash( (string) $_FILES['p4all_import_file']['tmp_name'] ) ) ) ) {
			set_transient( 'p4all_products_import_flash_' . $user_id, [ 'ok' => false, 'message' => __( 'No file received.', 'pay4all-form' ) ], 60 );
			wp_safe_redirect( $redirect );
			exit;
		}

		$path = sanitize_text_field( wp_unslash( (string) $_FILES['p4all_import_file']['tmp_name'] ) );
		$rows = self::parse_csv( $path );
		if ( empty( $rows ) ) {
			set_transient( 'p4all_products_import_flash_' . $user_id, [ 'ok' => false, 'message' => __( 'The file seems empty or is not a valid CSV.', 'pay4all-form' ) ], 60 );
			wp_safe_redirect( $redirect );
			exit;
		}

		$headers = array_map( 'trim', (array) array_shift( $rows ) );
		$idx     = array_flip( $headers );

		$keep_ids     = [];
		$created      = 0;
		$updated      = 0;
		$skipped      = 0;
		$errors       = [];
		$delete_flag  = ! empty( $_POST['delete_others'] );

		foreach ( $rows as $line_no => $row ) {
			$get = static function ( string $col ) use ( $row, $idx ) {
				return isset( $idx[ $col ], $row[ $idx[ $col ] ] ) ? trim( (string) $row[ $idx[ $col ] ] ) : '';
			};
			$title = $get( 'title' );
			if ( $title === '' ) {
				$errors[] = sprintf(
					/* translators: %d = line number in the imported CSV */
					__( 'Row %d skipped: empty title.', 'pay4all-form' ),
					$line_no + 2
				);
				$skipped++;
				continue;
			}
			$id     = (int) $get( 'id' );
			$status = sanitize_key( $get( 'status' ) );
			if ( ! in_array( $status, [ 'publish', 'draft', 'pending', 'private' ], true ) ) { $status = 'publish'; }

			$post_data = [
				'post_type'   => PostTypes::PRODUCT,
				'post_title'  => sanitize_text_field( $title ),
				'post_status' => $status,
			];
			if ( $id > 0 && get_post( $id ) ) {
				$post_data['ID'] = $id;
				wp_update_post( $post_data );
				$pid = $id;
				$updated++;
			} else {
				$pid = wp_insert_post( $post_data );
				if ( is_wp_error( $pid ) || ! $pid ) {
					$errors[] = sprintf(
						/* translators: %d = line number */
						__( 'Row %d: creation failed.', 'pay4all-form' ),
						$line_no + 2
					);
					$skipped++;
					continue;
				}
				$created++;
			}
			$keep_ids[] = (int) $pid;

			// Product meta.
			$type = sanitize_key( $get( 'type' ) );
			if ( ! in_array( $type, Product::TYPES, true ) ) { $type = Product::TYPE_PHYSICAL; }
			update_post_meta( (int) $pid, Product::META_TYPE, $type );

			$price   = self::to_float( $get( 'price' ) );
			$regular = self::to_float( $get( 'regular_price' ) );
			$sale    = self::to_float( $get( 'sale_price' ) );
			if ( $price > 0 )   { update_post_meta( (int) $pid, Product::META_PRICE, $price ); }
			if ( $regular > 0 ) { update_post_meta( (int) $pid, '_p4all_regular_price', $regular ); }
			if ( $sale > 0 )    { update_post_meta( (int) $pid, Product::META_SALE_PRICE, $sale ); }

			$sku = $get( 'sku' );
			update_post_meta( (int) $pid, '_p4all_sku', sanitize_text_field( $sku ) );

			$stock_managed = (int) $get( 'stock_managed' ) === 1 ? 1 : 0;
			update_post_meta( (int) $pid, Product::META_MANAGE_STOCK, $stock_managed );
			if ( $stock_managed ) {
				update_post_meta( (int) $pid, Product::META_STOCK_QTY, max( 0, (int) $get( 'stock_qty' ) ) );
			}

			$min = max( 0, (int) $get( 'min_qty' ) );
			$max = max( 0, (int) $get( 'max_qty' ) );
			$stp = max( 1, (int) $get( 'qty_step' ) );
			update_post_meta( (int) $pid, Product::META_MIN_QTY,  $min );
			update_post_meta( (int) $pid, Product::META_MAX_QTY,  $max );
			update_post_meta( (int) $pid, Product::META_QTY_STEP, $stp );

			$desc = $get( 'short_desc' );
			if ( $desc !== '' ) {
				update_post_meta( (int) $pid, Product::META_SHORT_DESC, wp_kses_post( $desc ) );
			}
		}

		$deleted = 0;
		if ( $delete_flag && ! empty( $keep_ids ) ) {
			$all = get_posts( [
				'post_type'      => PostTypes::PRODUCT,
				'post_status'    => [ 'publish', 'draft', 'pending', 'private' ],
				'posts_per_page' => -1,
				'fields'         => 'ids',
			] );
			foreach ( $all as $existing_pid ) {
				$existing_pid = (int) $existing_pid;
				if ( in_array( $existing_pid, $keep_ids, true ) ) { continue; }
				wp_trash_post( $existing_pid );
				$deleted++;
			}
		}

		$msg = sprintf(
			/* translators: 1: created 2: updated 3: skipped 4: deleted */
			__( 'Import complete: %1$d created, %2$d updated, %3$d skipped, %4$d deleted.', 'pay4all-form' ),
			$created, $updated, $skipped, $deleted
		);
		if ( ! empty( $errors ) ) {
			$msg .= ' — ' . implode( ' ', array_slice( $errors, 0, 5 ) );
		}
		set_transient( 'p4all_products_import_flash_' . $user_id, [ 'ok' => empty( $errors ), 'message' => $msg ], 60 );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Robust CSV parser : sniffs the delimiter (comma vs semicolon), skips
	 * BOM if any, keeps quoted fields with embedded commas intact.
	 *
	 * @return array<int,array<int,string>>
	 */
	private static function parse_csv( string $path ) : array {
		// Read the whole file in one shot — the source is an uploaded temp
		// file already validated by `is_uploaded_file()` upstream, and the
		// size cap enforced by PHP's `upload_max_filesize`. Using
		// `file_get_contents` on a validated path is safer than WP_Filesystem
		// here because WP_Filesystem's `direct` transport wraps the same
		// call while its remote transports (FTP/SSH) cannot reach a local
		// temp path anyway.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- validated temp-upload path, not remote.
		$raw = @file_get_contents( $path );
		if ( ! is_string( $raw ) || $raw === '' ) { return []; }
		// Strip UTF-8 BOM if any.
		if ( strncmp( $raw, "\xEF\xBB\xBF", 3 ) === 0 ) {
			$raw = substr( $raw, 3 );
		}
		// Detect delimiter from the first line (comma vs semicolon).
		$eol   = strpos( $raw, "\n" );
		$first = $eol === false ? $raw : substr( $raw, 0, $eol );
		$delim = ( substr_count( $first, ';' ) > substr_count( $first, ',' ) ) ? ';' : ',';

		$rows = [];
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			if ( trim( (string) $line ) === '' ) { continue; }
			$row = str_getcsv( (string) $line, $delim );
			$rows[] = array_map( static function ( $c ) { return (string) $c; }, $row );
		}
		return $rows;
	}

	private static function to_float( string $raw ) : float {
		$raw = str_replace( [ ' ', "'" ], '', $raw );
		$raw = str_replace( ',', '.', $raw );
		return (float) $raw;
	}

}
