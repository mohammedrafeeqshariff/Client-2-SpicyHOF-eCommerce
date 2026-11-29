<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables, scoped to include site.

use Pay4All\Form\Services\Currency;
use Pay4All\Form\Admin\Orders\ListTable;
use Pay4All\Form\Admin\Orders\Statuses;

/** @var array<string,mixed> $ctx built by Services\PdfGenerator::build_context */
$doc         = (string) ( $ctx['doc'] ?? 'invoice' );
$show_prices = ! empty( $ctx['show_prices'] );
$order       = (array) ( $ctx['order'] ?? [] );
$merchant    = (array) ( $ctx['merchant'] ?? [] );
$window      = (array) ( $ctx['window'] ?? [] );
// PdfGenerator::build_context() resolves this to a base64 data: URI when
// the local file is readable (bypassing Dompdf's chroot + remote-fetch
// quirks), and falls back to the attachment URL when it isn't.
$logo_src    = (string) ( $ctx['logo_src'] ?? '' );
$logo_h_cm   = (float) ( $ctx['logo_height_cm'] ?? 1.2 );
$vat_on      = ! empty( $ctx['vat_enabled'] );
$vat_break   = (array) ( $ctx['vat_breakdown'] ?? [] );
// Envelope window side (« right » = Swiss standard : logo left, address
// right ; « left » = mirrored : address left, logo right). Drives the
// two-column header row order below.
$win_side    = (string) ( $window['side'] ?? 'right' );
if ( ! in_array( $win_side, [ 'right', 'left' ], true ) ) { $win_side = 'right'; }

$customer  = (array) ( $order['customer'] ?? [] );
$items     = (array) ( $order['items']    ?? [] );
$totals    = (array) ( $order['totals']   ?? [] );
$delivery  = (array) ( $order['delivery'] ?? [] );
$cur_ctx   = (array) ( $order['currency'] ?? [] );

$order_number = (string) ( $order['number'] ?? '' );
$order_date   = (string) ( $order['created'] ?? '' );
if ( $order_date !== '' ) {
	$ts = strtotime( $order_date );
	$order_date_fr = $ts ? gmdate( 'd.m.Y', $ts ) : $order_date;
} else {
	$order_date_fr = '';
}

$title = $doc === 'invoice'
	? __( 'Invoice', 'pay4all-form' )
	: __( 'Delivery note', 'pay4all-form' );

// Compose the customer address block. Merchant fields are stored under
// « firstname », « lastname », etc. Falls back gracefully when a field is
// missing so the PDF still renders on legacy orders.
$cust_name  = trim( (string) ( $customer['firstname'] ?? '' ) . ' ' . (string) ( $customer['lastname'] ?? '' ) );
if ( $cust_name === '' ) { $cust_name = (string) ( $customer['name'] ?? '' ); }
$cust_company = (string) ( $customer['company'] ?? '' );
$cust_addr    = (string) ( $customer['address'] ?? '' );
$cust_zip     = '';
foreach ( [ 'npa', 'zip', 'postal' ] as $k ) {
	if ( isset( $customer[ $k ] ) && (string) $customer[ $k ] !== '' ) { $cust_zip = (string) $customer[ $k ]; break; }
}
foreach ( $customer as $k => $v ) {
	if ( $cust_zip === '' && stripos( (string) $k, 'npa' ) === 0 ) { $cust_zip = (string) $v; break; }
}
$cust_city    = (string) ( $customer['city']    ?? '' );
$cust_country = (string) ( $customer['country'] ?? '' );
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title><?php echo esc_html( $title . ' ' . $order_number ); ?></title>
<style>
	/* Zero @page margins so the .window-address absolute position (below)
	   measures from the physical page corner (0,0). All other content
	   sits inside .page-wrap which carries the visible page padding. */
	@page { margin: 0; }
	body  { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1d2327; margin: 0; }
	.page-wrap { padding: 20mm 15mm 15mm 15mm; }
	h1    { font-size: 18pt; margin: 0 0 4mm; }
	table { width: 100%; border-collapse: collapse; }
	.header { width: 100%; }
	.header td { vertical-align: top; padding: 0; border: 0; }
	.merchant  { font-size: 9pt; line-height: 1.35; }
	.merchant-name { font-weight: 700; font-size: 11pt; }
	.meta { margin: 5mm 0 6mm; font-size: 10pt; }
	.meta td { padding: 1mm 0; border: 0; }
	/* x_mm/y_mm are measured from the physical page corner and land on
	   the top-left of the first text line (no padding), so the merchant
	   values match the exact ruler position on their envelope. */
	.window-address {
		position: absolute;
		left: <?php echo (int) ( $window['x_mm']      ?? 110 ); ?>mm;
		top:  <?php echo (int) ( $window['y_mm']      ?? 50 ); ?>mm;
		width:  <?php echo (int) ( $window['width_mm']  ?? 90 ); ?>mm;
		height: <?php echo (int) ( $window['height_mm'] ?? 45 ); ?>mm;
		padding: 0;
		font-size: 10pt;
		line-height: 1.35;
		overflow: hidden;
	}
	.items { margin-top: 8mm; }
	.items th, .items td { border-bottom: 1px solid #dcdcde; padding: 2mm 3mm; text-align: left; font-size: 9pt; }
	.items th { background: #f6f7f7; font-weight: 700; }
	.items td.num, .items th.num { text-align: right; white-space: nowrap; }
	.items .variation { font-size: 8pt; color: #50575e; padding-left: 4mm; }
	.totals { margin-top: 3mm; margin-left: 55%; width: 45%; font-size: 10pt; }
	.totals td { border: 0; padding: 1mm 3mm; }
	.totals td.label { text-align: left; }
	.totals td.num { text-align: right; white-space: nowrap; }
	.totals tr.grand td { border-top: 1px solid #1d2327; font-weight: 700; font-size: 12pt; padding-top: 2mm; }
	.totals tr.vat td { color: #50575e; font-style: italic; font-size: 9pt; }
	.footer { position: fixed; bottom: 8mm; left: 15mm; right: 15mm; text-align: center; font-size: 8pt; color: #8c8f94; }
</style>
</head>
<body>

<?php // Customer address block positioned for the C5 envelope window.
// Stays OUTSIDE .page-wrap so its absolute coordinates map to the
// physical page corner (see the @page/.page-wrap CSS block above). ?>
<div class="window-address">
	<?php if ( $cust_company !== '' ) : ?>
		<div><?php echo esc_html( $cust_company ); ?></div>
	<?php endif; ?>
	<div><?php echo esc_html( $cust_name ); ?></div>
	<?php if ( $cust_addr !== '' ) : ?>
		<div><?php echo esc_html( $cust_addr ); ?></div>
	<?php endif; ?>
	<?php if ( $cust_zip !== '' || $cust_city !== '' ) : ?>
		<div><?php echo esc_html( trim( $cust_zip . ' ' . $cust_city ) ); ?></div>
	<?php endif; ?>
	<?php if ( $cust_country !== '' ) : ?>
		<div><?php echo esc_html( $cust_country ); ?></div>
	<?php endif; ?>
</div>

<div class="page-wrap">
<?php // Header row : two columns. One holds the logo + merchant block, the
// other is intentionally blank so the absolute-positioned .window-address
// (above, outside .page-wrap) doesn't collide with anything. Columns swap
// based on $win_side so the empty column always faces the envelope window. ?>
<table class="header">
	<tr>
		<?php if ( $win_side === 'left' ) : ?>
			<td style="width: 45%;">
				<?php /* blank column - envelope window sits here (absolute-positioned above). */ ?>
			</td>
		<?php endif; ?>
		<td style="width: 55%;<?php echo $win_side === 'left' ? ' text-align: right;' : ''; ?>">
			<?php if ( $logo_src !== '' ) : ?>
				<img class="logo" src="<?php echo esc_attr( $logo_src ); ?>" alt="" style="height: <?php echo esc_attr( number_format( $logo_h_cm, 2, '.', '' ) ); ?>cm; width: auto;">
			<?php endif; ?>
			<div class="merchant" style="margin-top: 3mm;">
				<?php if ( ! empty( $merchant['name'] ) ) : ?>
					<div class="merchant-name"><?php echo esc_html( $merchant['name'] ); ?></div>
				<?php endif; ?>
				<?php if ( ! empty( $merchant['address'] ) ) : ?>
					<div style="white-space: pre-line;"><?php echo esc_html( $merchant['address'] ); ?></div>
				<?php endif; ?>
				<?php if ( ! empty( $merchant['email'] ) ) : ?>
					<div style="margin-top: 1mm;"><?php echo esc_html( $merchant['email'] ); ?></div>
				<?php endif; ?>
				<?php if ( ! empty( $merchant['phone'] ) ) : ?>
					<div><?php echo esc_html( $merchant['phone'] ); ?></div>
				<?php endif; ?>
			</div>
		</td>
		<?php if ( $win_side === 'right' ) : ?>
			<td style="width: 45%;">
				<?php /* blank column - envelope window sits here (absolute-positioned above). */ ?>
			</td>
		<?php endif; ?>
	</tr>
</table>

<h1 style="margin-top: 45mm;"><?php echo esc_html( $title ); ?></h1>

<table class="meta">
	<tr>
		<td>
			<strong>
				<?php echo $doc === 'invoice'
					? esc_html__( 'Invoice #', 'pay4all-form' )
					: esc_html__( 'Delivery note #', 'pay4all-form' ); ?>
			</strong> <?php echo esc_html( $order_number ); ?>
		</td>
	</tr>
	<tr>
		<td>
			<strong><?php esc_html_e( 'Date', 'pay4all-form' ); ?> :</strong> <?php echo esc_html( $order_date_fr ); ?>
		</td>
	</tr>
</table>

<table class="items">
	<thead>
		<tr>
			<th style="width: 12%;"><?php esc_html_e( 'Qty', 'pay4all-form' ); ?></th>
			<th><?php esc_html_e( 'Description', 'pay4all-form' ); ?></th>
			<?php if ( $show_prices ) : ?>
				<th class="num" style="width: 20%;"><?php esc_html_e( 'Unit price', 'pay4all-form' ); ?></th>
				<th class="num" style="width: 18%;"><?php esc_html_e( 'Total', 'pay4all-form' ); ?></th>
			<?php endif; ?>
		</tr>
	</thead>
	<tbody>
	<?php foreach ( $items as $it ) :
		// Item snapshot keys : Totals::items() stores `unit_price` +
		// `line_total`. Legacy `unit` / `total` / `price` short keys
		// kept as fallback for pre-2.7 orders.
		$qty     = (int)   ( $it['qty']        ?? 0 );
		$unit    = (float) ( $it['unit_price'] ?? ( $it['unit']  ?? ( $it['price'] ?? 0 ) ) );
		$line    = (float) ( $it['line_total'] ?? ( $it['total'] ?? ( $unit * $qty + (float) ( $it['line_fixed_fee'] ?? 0 ) ) ) );
		$name    = (string) ( $it['title'] ?? '' );
		$vars    = isset( $it['variations'] ) && is_array( $it['variations'] ) ? $it['variations'] : [];
		$addons  = isset( $it['addons'] )     && is_array( $it['addons'] )     ? $it['addons']     : [];
		?>
		<tr>
			<td class="num"><?php echo esc_html( $qty ); ?></td>
			<td>
				<?php echo esc_html( $name ); ?>
				<?php foreach ( $vars as $v ) :
					$g_title = (string) ( $v['group_label'] ?? ( $v['group_title'] ?? '' ) );
					$v_lbl   = (string) ( $v['variation_label'] ?? '' );
					if ( $v_lbl === '' ) { continue; } ?>
					<div class="variation">
						<?php echo esc_html( $g_title !== '' ? ( $g_title . ' : ' . $v_lbl ) : $v_lbl ); ?>
					</div>
				<?php endforeach; ?>
				<?php foreach ( $addons as $a ) :
					$g_title = (string) ( $a['group_label'] ?? ( $a['group_title'] ?? '' ) );
					$a_lbl   = (string) ( $a['title'] ?? '' );
					if ( $a_lbl === '' ) { continue; }
					$a_msg   = (string) ( $a['message'] ?? '' );
					$a_price = (float)  ( $a['price']   ?? 0 );
					$sfx = ( $show_prices && $a_price > 0 ) ? ' (+' . Currency::format_amount( $a_price, $cur_ctx ) . ')' : ''; ?>
					<div class="variation">
						<?php echo esc_html( $g_title !== '' ? ( $g_title . ' : ' . $a_lbl . $sfx ) : ( $a_lbl . $sfx ) ); ?>
						<?php if ( $a_msg !== '' ) : ?>
							<div style="padding-left: 3mm;">« <?php echo esc_html( $a_msg ); ?> »</div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
				<?php
				// Training : list every picked (module - date) below the
				// product title so the invoice / delivery note carries the
				// full booking detail. Labels resolved from Product::training_modules,
				// picking the first non-empty language variant (invoices
				// are language-agnostic and the customer already saw the
				// localised label in their order-confirmation e-mail).
				$picked_training = isset( $it['training_picks'] ) && is_array( $it['training_picks'] ) ? $it['training_picks'] : [];
				if ( ! empty( $picked_training ) ) {
					$pdf_pid  = (int) ( $it['product_id'] ?? 0 );
					$date_fmt = (string) get_option( 'date_format', 'Y-m-d' );
					$labels_by = [];
					if ( $pdf_pid > 0 && class_exists( '\\Pay4All\\Form\\Domain\\Product' ) ) {
						foreach ( \Pay4All\Form\Domain\Product::training_modules( $pdf_pid ) as $mod ) {
							$mid   = (string) $mod['id'];
							$label = '';
							foreach ( $mod['labels'] as $l ) { if ( trim( (string) $l ) !== '' ) { $label = (string) $l; break; } }
							$labels_by[ $mid ] = $label;
						}
					}
					$counter = 0;
					foreach ( $picked_training as $pt ) {
						$mid  = (string) ( $pt['module_id']    ?? '' );
						$date = (string) ( $pt['session_date'] ?? '' );
						if ( $mid === '' || $date === '' ) { continue; }
						$counter++;
						$label = (string) ( $labels_by[ $mid ] ?? '' );
						if ( $label === '' ) {
							/* translators: %d = module ordinal */
							$label = sprintf( __( 'Module %d', 'pay4all-form' ), $counter );
						}
						$ts    = strtotime( $date );
						$d_lbl = $ts ? (string) wp_date( $date_fmt, $ts ) : $date;
						echo '<div class="variation">' . esc_html( $label . ' : ' . $d_lbl ) . '</div>';
					}
				}
				?>
			</td>
			<?php if ( $show_prices ) : ?>
				<td class="num"><?php echo esc_html( Currency::format_amount( $unit, $cur_ctx ) ); ?></td>
				<td class="num"><?php echo esc_html( Currency::format_amount( $line, $cur_ctx ) ); ?></td>
			<?php endif; ?>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<?php if ( $show_prices ) :
	$sub  = (float) ( $totals['subtotal'] ?? 0 );
	$del  = (float) ( $totals['delivery'] ?? ( $delivery['price'] ?? 0 ) );
	$grand = (float) ( $totals['total'] ?? ( $sub + $del ) );
	?>
	<table class="totals">
		<tr>
			<td class="label"><?php esc_html_e( 'Subtotal', 'pay4all-form' ); ?></td>
			<td class="num"><?php echo esc_html( Currency::format_amount( $sub, $cur_ctx ) ); ?></td>
		</tr>
		<?php if ( $del > 0 ) : ?>
			<tr>
				<td class="label"><?php esc_html_e( 'Delivery', 'pay4all-form' ); ?></td>
				<td class="num"><?php echo esc_html( Currency::format_amount( $del, $cur_ctx ) ); ?></td>
			</tr>
		<?php endif; ?>
		<?php if ( $vat_on ) : foreach ( $vat_break as $rate => $amount ) : ?>
			<tr class="vat">
				<td class="label"><?php /* translators: %s = VAT rate */ echo esc_html( sprintf( __( 'incl. VAT %s%%', 'pay4all-form' ), $rate ) ); ?></td>
				<td class="num"><?php echo esc_html( Currency::format_amount( (float) $amount, $cur_ctx ) ); ?></td>
			</tr>
		<?php endforeach; endif; ?>
		<tr class="grand">
			<td class="label"><?php esc_html_e( 'Total', 'pay4all-form' ); ?></td>
			<td class="num"><?php echo esc_html( Currency::format_amount( $grand, $cur_ctx ) ); ?></td>
		</tr>
	</table>

	<?php // Payment method + status reminder for the invoice ; skipped on
	// the delivery note. Uses ListTable::payment_method_label() and
	// Statuses::payment_label() so the merchant slug (« on_delivery »,
	// « bank_transfer », …) resolves to a localised label. The render()
	// method already switched to the customer's own locale, so these
	// helpers return the label in the customer's browsing language.
	$pay_method = (string) ( $order['payment']['method'] ?? '' );
	$pay_status = (string) ( $order['payment']['status'] ?? '' );
	if ( $pay_method !== '' || $pay_status !== '' ) : ?>
		<?php if ( $pay_method !== '' ) : ?>
			<p style="margin-top: 8mm; font-size: 9pt;">
				<strong><?php esc_html_e( 'Payment method', 'pay4all-form' ); ?> :</strong>
				<?php echo esc_html( ListTable::payment_method_label( $pay_method ) ); ?>
			</p>
		<?php endif; ?>
		<?php if ( $pay_status !== '' ) : ?>
			<p style="margin-top: 2mm; font-size: 9pt;">
				<strong><?php esc_html_e( 'Payment status', 'pay4all-form' ); ?> :</strong>
				<?php echo esc_html( Statuses::payment_label( $pay_status ) ); ?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
<?php endif; ?>

<div class="footer">
	<?php echo esc_html( sprintf( '%s • %s', $merchant['name'] ?? '', $order_number ) ); ?>
</div>

</div><?php // /.page-wrap ?>
</body>
</html>
