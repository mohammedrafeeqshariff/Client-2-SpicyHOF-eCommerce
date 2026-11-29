<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from Mailer::render_template_with_context(); variables are scoped to the rendering call, not true globals.
/** @var array $ctx */
?>
<!doctype html>
<html><head><meta charset="utf-8"><?php include __DIR__ . '/styles.php'; ?></head>
<body>
<div class="wrap">
	<div class="hdr"><h1><?php echo esc_html( (string) ( $ctx['email_heading'] ?? '' ) ); ?></h1></div>
	<div class="body">
		<?php if ( ! empty( $ctx['email_intro'] ) ) : ?>
			<p style="white-space:pre-wrap;"><?php echo esc_html( (string) $ctx['email_intro'] ); ?></p>
		<?php endif; ?>

		<?php
		// Recap of every form field the customer filled - lets them see
		// exactly what they submitted before payment, and helps their
		// mail client group the order thread by contact match.
		$customer_fields_client = isset( $ctx['customer_fields'] ) && is_array( $ctx['customer_fields'] )
			? $ctx['customer_fields']
			: [];
		if ( ! empty( $customer_fields_client ) ) : ?>
			<h2><?php esc_html_e( 'Your information', 'pay4all-form' ); ?></h2>
			<table style="border-collapse:collapse;margin-bottom:16px;">
				<?php foreach ( $customer_fields_client as $cf ) : ?>
					<tr>
						<td style="padding:4px 12px 4px 0;vertical-align:top;color:#555;"><strong><?php echo esc_html( (string) $cf['label'] ); ?></strong></td>
						<td style="padding:4px 0;vertical-align:top;"><?php echo nl2br( esc_html( (string) $cf['value'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</table>
		<?php endif; ?>

		<table class="items">
			<thead><tr>
				<th><?php esc_html_e( 'Product', 'pay4all-form' ); ?></th>
				<th align="right"><?php esc_html_e( 'Qty', 'pay4all-form' ); ?></th>
				<th align="right"><?php esc_html_e( 'Price', 'pay4all-form' ); ?></th>
				<th align="right"><?php esc_html_e( 'Total', 'pay4all-form' ); ?></th>
			</tr></thead>
			<tbody><?php
				// $ctx['items_html'] is built in Mailer::render_template_with_context
				// from values already passed through esc_html(). We re-filter
				// it through wp_kses with the (very small) tag whitelist used
				// in that build so Plugin Check sees an explicit escape.
				echo wp_kses( $ctx['items_html'], [
					'tr'     => [],
					'td'     => [ 'align' => [] ],
					// br + small allow the per-group variation-label lines
					// injected by Mailer::render_email_items() for variable
					// products with grouped variations. <strong> is the
					// « Group name : » prefix in front of each option.
					'br'     => [],
					'small'  => [],
					'strong' => [],
				] );
			?></tbody>
		</table>

		<table class="totals" style="width:100%;">
			<tr><td class="lbl"><?php esc_html_e( 'Subtotal', 'pay4all-form' ); ?></td><td align="right"><?php echo esc_html( $ctx['subtotal'] ); ?></td></tr>
			<?php if ( ! empty( $ctx['has_delivery_fee'] ) ) : ?>
				<tr><td class="lbl"><?php echo esc_html__( 'Delivery', 'pay4all-form' ) . ' (' . esc_html( $ctx['delivery_label'] ) . ')'; ?></td><td align="right"><?php echo esc_html( $ctx['delivery_price'] ); ?></td></tr>
			<?php endif; ?>
			<?php if ( ! empty( $ctx['has_promo'] ) ) :
				/* translators: %s = gift-card code (uppercase) */
				$p4all_gc_label_fmt    = esc_html__( 'Gift card [%s]', 'pay4all-form' );
				/* translators: %s = promo code (uppercase) */
				$p4all_promo_label_fmt = esc_html__( 'Promo code [%s]', 'pay4all-form' );
				?>
				<tr><td class="lbl" style="color:#0a7d3e;">
					<?php
					// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText, WordPress.Security.EscapeOutput.OutputNotEscaped -- both format strings come from esc_html__() above, the %s value is esc_html()'d.
					printf( ! empty( $ctx['promo_is_giftcard'] ) ? $p4all_gc_label_fmt : $p4all_promo_label_fmt, esc_html( (string) $ctx['promo_code'] ) );
					?>
				</td><td align="right" style="color:#0a7d3e;">- <?php echo esc_html( $ctx['promo_amount'] ); ?></td></tr>
			<?php endif; ?>
			<tr><td class="lbl grand"><?php esc_html_e( 'Total', 'pay4all-form' ); ?></td><td align="right" class="grand"><?php echo esc_html( $ctx['total'] ); ?></td></tr>
		</table>

		<?php // Only render the delivery box when the form actually offered
		// a delivery choice (skipped for pure digital / free ticket / event
		// signup forms where nothing has to be shipped). ?>
		<?php if ( trim( (string) ( $ctx['delivery_label'] ?? '' ) ) !== '' ) : ?>
			<div class="box">
				<strong><?php esc_html_e( 'Delivery method', 'pay4all-form' ); ?> :</strong>
				<?php echo esc_html( (string) $ctx['delivery_label'] ); ?>
				<?php if ( ! empty( $ctx['delivery_instr'] ) ) : ?>
					<p style="white-space:pre-wrap;margin:8px 0 0;"><?php echo esc_html( (string) $ctx['delivery_instr'] ); ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="box">
			<strong><?php esc_html_e( 'Payment method', 'pay4all-form' ); ?> :</strong>
			<?php echo esc_html( $ctx['payment_label'] ); ?>
			<?php if ( ! empty( $ctx['payment_instr'] ) ) : ?>
				<p style="white-space:pre-wrap;margin:8px 0 0;"><?php echo esc_html( $ctx['payment_instr'] ); ?></p>
			<?php endif; ?>
		</div>

		<?php
		// Slot-booking pick — only present when the delivery mode required
		// date + time (Réglages › Horaires de livraison + per-delivery
		// toggle). Both are empty strings otherwise so the box stays
		// hidden for pickup / legacy modes.
		$slot_date_email = (string) ( $ctx['delivery_slot_date'] ?? '' );
		$slot_time_email = (string) ( $ctx['delivery_slot_time'] ?? '' );
		if ( $slot_date_email !== '' || $slot_time_email !== '' ) : ?>
			<div class="box">
				<strong><?php esc_html_e( 'Scheduled delivery', 'pay4all-form' ); ?> :</strong>
				<?php if ( $slot_date_email !== '' ) : ?>
					<p style="margin:8px 0 0;"><strong><?php esc_html_e( 'Delivery date', 'pay4all-form' ); ?> :</strong> <?php echo esc_html( $slot_date_email ); ?></p>
				<?php endif; ?>
				<?php if ( $slot_time_email !== '' ) : ?>
					<p style="margin:4px 0 0;"><strong><?php esc_html_e( 'Delivery time', 'pay4all-form' ); ?> :</strong> <?php echo esc_html( $slot_time_email ); ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $ctx['delivery_instr'] ) ) : ?>
			<div class="box">
				<strong><?php esc_html_e( 'Delivery', 'pay4all-form' ); ?> :</strong>
				<p style="white-space:pre-wrap;margin:8px 0 0;"><?php echo esc_html( $ctx['delivery_instr'] ); ?></p>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $ctx['tickets'] ) ) : ?>
			<div class="box">
				<strong><?php esc_html_e( 'Your tickets', 'pay4all-form' ); ?></strong>
				<p style="margin:6px 0 12px;color:#665665;font-size:13px;">
					<?php esc_html_e( 'Show the QR code at the entrance. One QR code = one seat.', 'pay4all-form' ); ?>
				</p>
				<?php foreach ( $ctx['tickets'] as $t ) :
					// Ticket entries are enriched by the Pro plugin's
					// `p4all_form_email_context` filter; the template stays
					// namespace-agnostic so the free plugin builds cleanly
					// without Pay4All Pro installed.
					$title = (string) ( $t['title'] ?? $t['product_slug'] ?? '' );
					$desc  = (string) ( $t['desc']  ?? '' );
					$qr    = (string) ( $t['qr_url'] ?? '' );
					if ( $qr === '' ) { continue; } ?>
					<table style="width:100%;border:1px solid #eee;border-radius:6px;margin:0 0 12px;padding:14px;">
						<tr>
							<td align="center" style="padding-bottom:10px;">
								<strong><?php echo esc_html( $title ); ?></strong>
							</td>
						</tr>
						<?php if ( $desc !== '' ) : ?>
							<tr>
								<td align="center" style="padding:0 0 10px;color:#555;font-size:13px;">
									<?php echo wp_kses_post( $desc ); ?>
								</td>
							</tr>
						<?php endif; ?>
						<tr>
							<td align="center" style="padding:6px 0;">
								<img src="<?php echo esc_url( $qr ); ?>" width="220" height="220" alt="QR" style="display:block;margin:0 auto;">
							</td>
						</tr>
					</table>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $ctx['downloads'] ) ) : ?>
			<div class="box">
				<strong><?php esc_html_e( 'Downloads', 'pay4all-form' ); ?></strong>
				<p style="margin:6px 0 12px;color:#665665;font-size:13px;">
					<?php esc_html_e( 'Links valid for 60 days after your order.', 'pay4all-form' ); ?>
				</p>
				<ul style="margin:0;padding-left:18px;">
					<?php foreach ( $ctx['downloads'] as $d ) :
						$dl_url = add_query_arg( 'p4all_dl', (string) ( $d['token'] ?? '' ), home_url( '/' ) );
						$prod   = get_post( (int) ( $d['product_id'] ?? 0 ) ); ?>
						<li style="margin-bottom:6px;">
							<a href="<?php echo esc_url( $dl_url ); ?>"><?php echo esc_html( $prod ? get_the_title( $prod ) : esc_html__( 'Download', 'pay4all-form' ) ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $ctx['email_outro'] ) ) : ?>
			<p style="white-space:pre-wrap;margin-top:18px;"><?php echo esc_html( (string) $ctx['email_outro'] ); ?></p>
		<?php endif; ?>
		<p><?php echo esc_html( $ctx['merchant_name'] ); ?><br>
			<?php echo nl2br( esc_html( (string) $ctx['merchant_address'] ) ); ?><br>
			<?php echo esc_html( (string) $ctx['merchant_phone'] ); ?>
		</p>
	</div>
	<div class="ftr">
		<?php echo esc_html( $ctx['site_name'] ); ?><br>
		<a href="https://pay4all.net" target="_blank" rel="noopener" style="color:#888;text-decoration:underline;">
			<?php esc_html_e( 'The Swiss solution to sell online, simply.', 'pay4all-form' ); ?>
		</a>
	</div>
</div>
</body></html>
