<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from an email render method. Variable is scoped to the rendering call, not a true global.
/** @var array $ctx */
// Fallback tuned to Pay4All's brand purple so header banners + total lines
// pop with our identity when the merchant hasn't overridden it in Réglages
// › Couleur (which forwards `primary_color` to the mailer).
$primary = $ctx['primary_color'] ?? '#7F56D9';
?>
<style>
	body{font:14px/1.5 system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#222;background:#f5f5f5;margin:0;padding:0}
	.wrap{max-width:640px;margin:24px auto;background:#fff;border:1px solid #e2e2e2;border-radius:6px;overflow:hidden}
	.hdr{padding:18px 24px;background:<?php echo esc_attr( $primary ); ?>;color:#fff}
	.hdr h1{margin:0;font-size:18px}
	.body{padding:24px}
	.body h2{margin-top:0;font-size:16px}
	table.items{width:100%;border-collapse:collapse;margin:12px 0}
	table.items th,table.items td{padding:6px 8px;border-bottom:1px solid #eee;text-align:left;font-weight:400}
	table.items th{font-weight:600;background:#fafafa}
	.totals td{padding:6px 8px}
	.totals .lbl{text-align:right;color:#665665}
	.totals .grand{font-size:16px;font-weight:700;color:<?php echo esc_attr( $primary ); ?>}
	.box{background:#fafafa;border:1px solid #eee;padding:12px;border-radius:4px;margin-top:14px}
	.ftr{padding:14px 24px;color:#888;font-size:12px;text-align:center;background:#fafafa;border-top:1px solid #eee}
</style>
