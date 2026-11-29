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

		<table class="items">
			<thead><tr>
				<th><?php esc_html_e( 'Product', 'pay4all-form' ); ?></th>
				<th align="right"><?php esc_html_e( 'Qty', 'pay4all-form' ); ?></th>
				<th align="right"><?php esc_html_e( 'Price', 'pay4all-form' ); ?></th>
				<th align="right"><?php esc_html_e( 'Total', 'pay4all-form' ); ?></th>
			</tr></thead>
			<tbody><?php
				echo wp_kses( $ctx['items_html'], [
					'tr'     => [],
					'td'     => [ 'align' => [] ],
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
