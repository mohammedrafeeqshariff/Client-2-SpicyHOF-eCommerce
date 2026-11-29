<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from Mailer::send_admin_customer_signup(); variables are scoped to the rendering call, not true globals.
/** @var array $ctx */

// Fallback to synthetic customer.* when the template runs from the
// « Send test » button in Réglages › E-mails (send_test() populates
// customer.*, not signup_*). Real signups always fill signup_*.
$signup_email     = (string) ( $ctx['signup_email']     ?? ( $ctx['customer']['email']     ?? 'demo@example.com' ) );
$signup_firstname = (string) ( $ctx['signup_firstname'] ?? ( $ctx['customer']['firstname'] ?? '' ) );
$signup_lastname  = (string) ( $ctx['signup_lastname']  ?? ( $ctx['customer']['lastname']  ?? '' ) );
$signup_phone     = (string) ( $ctx['signup_phone']     ?? ( $ctx['customer']['phone']     ?? '' ) );
$signup_lang      = (string) ( $ctx['signup_lang']      ?? '' );
$signup_opt_in    = ! empty( $ctx['signup_opt_in'] );
$signup_source    = (string) ( $ctx['signup_source']    ?? '' );
$signup_date      = (string) ( $ctx['signup_date']      ?? '' );
$admin_url        = (string) ( $ctx['admin_customers_url'] ?? admin_url( 'admin.php?page=pay4all-form-customers' ) );
$btn_color        = (string) ( $ctx['primary_color']    ?? '#7F56D9' );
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
		<table style="border-collapse:collapse;margin-bottom:12px;">
			<tr>
				<td style="padding:4px 12px 4px 0;vertical-align:top;color:#555;"><strong><?php esc_html_e( 'E-mail', 'pay4all-form' ); ?></strong></td>
				<td style="padding:4px 0;vertical-align:top;"><?php echo esc_html( $signup_email ); ?></td>
			</tr>
			<?php if ( $signup_firstname !== '' ) : ?>
				<tr>
					<td style="padding:4px 12px 4px 0;vertical-align:top;color:#555;"><strong><?php esc_html_e( 'First name', 'pay4all-form' ); ?></strong></td>
					<td style="padding:4px 0;vertical-align:top;"><?php echo esc_html( $signup_firstname ); ?></td>
				</tr>
			<?php endif; ?>
			<?php if ( $signup_lastname !== '' ) : ?>
				<tr>
					<td style="padding:4px 12px 4px 0;vertical-align:top;color:#555;"><strong><?php esc_html_e( 'Last name', 'pay4all-form' ); ?></strong></td>
					<td style="padding:4px 0;vertical-align:top;"><?php echo esc_html( $signup_lastname ); ?></td>
				</tr>
			<?php endif; ?>
			<?php if ( $signup_phone !== '' ) : ?>
				<tr>
					<td style="padding:4px 12px 4px 0;vertical-align:top;color:#555;"><strong><?php esc_html_e( 'Phone', 'pay4all-form' ); ?></strong></td>
					<td style="padding:4px 0;vertical-align:top;"><?php echo esc_html( $signup_phone ); ?></td>
				</tr>
			<?php endif; ?>
			<?php if ( $signup_lang !== '' ) : ?>
				<tr>
					<td style="padding:4px 12px 4px 0;vertical-align:top;color:#555;"><strong><?php esc_html_e( 'Language', 'pay4all-form' ); ?></strong></td>
					<td style="padding:4px 0;vertical-align:top;"><?php echo esc_html( strtoupper( $signup_lang ) ); ?></td>
				</tr>
			<?php endif; ?>
			<tr>
				<td style="padding:4px 12px 4px 0;vertical-align:top;color:#555;"><strong><?php esc_html_e( 'Promotional e-mails', 'pay4all-form' ); ?></strong></td>
				<td style="padding:4px 0;vertical-align:top;">
					<?php echo $signup_opt_in
						? esc_html__( 'Opted in', 'pay4all-form' )
						: esc_html__( 'Not opted in', 'pay4all-form' ); ?>
				</td>
			</tr>
			<?php if ( $signup_date !== '' ) : ?>
				<tr>
					<td style="padding:4px 12px 4px 0;vertical-align:top;color:#555;"><strong><?php esc_html_e( 'Signed up on', 'pay4all-form' ); ?></strong></td>
					<td style="padding:4px 0;vertical-align:top;"><?php echo esc_html( $signup_date ); ?></td>
				</tr>
			<?php endif; ?>
		</table>

		<p style="margin-top:18px;">
			<a href="<?php echo esc_url( $admin_url ); ?>"
			   style="display:inline-block;background:<?php echo esc_attr( $btn_color ); ?>;color:#fff;padding:8px 14px;border-radius:4px;text-decoration:none;">
				<?php esc_html_e( 'View customers', 'pay4all-form' ); ?>
			</a>
		</p>

		<?php if ( ! empty( $ctx['email_outro'] ) ) : ?>
			<p style="white-space:pre-wrap;margin-top:18px;"><?php echo esc_html( (string) $ctx['email_outro'] ); ?></p>
		<?php endif; ?>
	</div>
	<div class="ftr">
		Pay4All Shop · <?php echo esc_html( (string) ( $ctx['site_name'] ?? '' ) ); ?><br>
		<a href="https://pay4all.net" target="_blank" rel="noopener" style="color:#888;text-decoration:underline;">
			<?php esc_html_e( 'The Swiss solution to sell online, simply.', 'pay4all-form' ); ?>
		</a>
	</div>
</div>
</body></html>
