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
		<h2><?php esc_html_e( 'Customer', 'pay4all-form' ); ?></h2>
		<?php
		// Full field list built by Mailer::customer_fields_for_email() -
		// iterates the actual form definition so merchant-added custom
		// fields (company, TVA, comment, delivery notes, checkboxes...)
		// always appear in the admin notification.
		$customer_fields_admin = isset( $ctx['customer_fields'] ) && is_array( $ctx['customer_fields'] )
			? $ctx['customer_fields']
			: [];
		if ( ! empty( $customer_fields_admin ) ) : ?>
			<table style="border-collapse:collapse;margin-bottom:12px;">
				<?php foreach ( $customer_fields_admin as $cf ) : ?>
					<tr>
						<td style="padding:4px 12px 4px 0;vertical-align:top;color:#555;"><strong><?php echo esc_html( (string) $cf['label'] ); ?></strong></td>
						<td style="padding:4px 0;vertical-align:top;"><?php echo nl2br( esc_html( (string) $cf['value'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</table>
		<?php else : ?>
			<p>
				<strong><?php echo esc_html( ( $ctx['customer']['firstname'] ?? '' ) . ' ' . ( $ctx['customer']['lastname'] ?? '' ) ); ?></strong><br>
				<?php echo esc_html( $ctx['customer']['email'] ?? '' ); ?><br>
				<?php echo esc_html( $ctx['customer']['phone'] ?? '' ); ?>
			</p>
			<p>
				<?php echo nl2br( esc_html( (string) ( $ctx['customer']['address'] ?? '' ) ) ); ?><br>
				<?php echo esc_html( ( $ctx['customer']['zip'] ?? '' ) . ' ' . ( $ctx['customer']['city'] ?? '' ) ); ?>
			</p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Order', 'pay4all-form' ); ?></h2>
		<table class="items">
			<thead><tr>
				<th><?php esc_html_e( 'Product', 'pay4all-form' ); ?></th>
				<th align="right"><?php esc_html_e( 'Qty', 'pay4all-form' ); ?></th>
				<th align="right"><?php esc_html_e( 'Price', 'pay4all-form' ); ?></th>
				<th align="right"><?php esc_html_e( 'Total', 'pay4all-form' ); ?></th>
			</tr></thead>
			<tbody><?php
				// Re-filter through wp_kses for Plugin Check; the underlying
				// HTML is built from already-escaped values in Mailer.
				echo wp_kses( $ctx['items_html'], [
					'tr'     => [],
					'td'     => [ 'align' => [] ],
					// Per-group variation-label lines injected for variable
					// products. <strong> is the « Group name : » prefix.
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

		<?php // Only render the delivery line when the form actually had a
		// delivery step (some forms - pure digital / free ticket / event
		// signup - offer nothing to ship). ?>
		<?php if ( trim( (string) ( $ctx['delivery_label'] ?? '' ) ) !== '' ) : ?>
			<p><strong><?php esc_html_e( 'Delivery method', 'pay4all-form' ); ?>:</strong> <?php echo esc_html( (string) $ctx['delivery_label'] ); ?></p>
		<?php endif; ?>
		<p><strong><?php esc_html_e( 'Payment method', 'pay4all-form' ); ?>:</strong> <?php echo esc_html( $ctx['payment_label'] ); ?></p>
		<p><strong><?php esc_html_e( 'Payment status', 'pay4all-form' ); ?>:</strong> <?php echo esc_html( $ctx['payment_status'] ); ?></p>

		<?php
		// Slot-booking pick — only rendered when the delivery mode required
		// date + time. Empty strings otherwise so pickup / legacy modes
		// keep the compact recap.
		$slot_date_admin = (string) ( $ctx['delivery_slot_date'] ?? '' );
		$slot_time_admin = (string) ( $ctx['delivery_slot_time'] ?? '' );
		if ( $slot_date_admin !== '' ) : ?>
			<p><strong><?php esc_html_e( 'Delivery date', 'pay4all-form' ); ?>:</strong> <?php echo esc_html( $slot_date_admin ); ?></p>
		<?php endif;
		if ( $slot_time_admin !== '' ) : ?>
			<p><strong><?php esc_html_e( 'Delivery time', 'pay4all-form' ); ?>:</strong> <?php echo esc_html( $slot_time_admin ); ?></p>
		<?php endif; ?>

		<?php
		// Companion-plugin flag : pay4all-age sets `kyc_required` via the
		// `p4all_form_email_context` filter when the order carries stored
		// KYC photos, so the merchant sees a visible reminder to check
		// them from the admin edit screen.
		?>
		<?php if ( ! empty( $ctx['kyc_required'] ) ) : ?>
			<p style="margin:12px 0;padding:12px 14px;background:#fff8e5;border-left:4px solid #dba617;border-radius:4px;">
				<strong><?php esc_html_e( 'Age verification:', 'pay4all-form' ); ?></strong>
				<?php esc_html_e( 'Please review the photos attached to the order.', 'pay4all-form' ); ?>
			</p>
		<?php endif; ?>

		<?php $btn_color = (string) ( $ctx['primary_color'] ?? '#7F56D9' ); ?>
		<p style="margin-top:18px;">
			<a href="<?php echo esc_url( (string) $ctx['admin_order_url'] ); ?>"
			   style="display:inline-block;background:<?php echo esc_attr( $btn_color ); ?>;color:#fff;padding:8px 14px;border-radius:4px;text-decoration:none;">
				<?php esc_html_e( 'View the order', 'pay4all-form' ); ?>
			</a>
		</p>

		<?php if ( ! empty( $ctx['email_outro'] ) ) : ?>
			<p style="white-space:pre-wrap;margin-top:18px;"><?php echo esc_html( (string) $ctx['email_outro'] ); ?></p>
		<?php endif; ?>
	</div>
	<div class="ftr">
		Pay4All Shop · <?php echo esc_html( $ctx['site_name'] ); ?><br>
		<a href="https://pay4all.net" target="_blank" rel="noopener" style="color:#888;text-decoration:underline;">
			<?php esc_html_e( 'The Swiss solution to sell online, simply.', 'pay4all-form' ); ?>
		</a>
	</div>
</div>
</body></html>
