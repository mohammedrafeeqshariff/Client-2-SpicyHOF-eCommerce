<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included from Admin\AddOns\Page::render_go_pro(). Variables are scoped to the render call.

use Pay4All\Form\Integrations\Pro;

// Route the SaaS landing-page link to the correct locale on pay4all.net.
// `determine_locale()` picks up the WPML/Polylang admin language when
// available, otherwise falls back to the WP core locale. Supported
// segments : fr / de / it / en, fr by default.
$p4a_admin_lang = strtolower( substr( determine_locale(), 0, 2 ) );
if ( ! in_array( $p4a_admin_lang, [ 'fr', 'de', 'it', 'en' ], true ) ) {
	$p4a_admin_lang = 'fr';
}
$saas_url = add_query_arg( 'lang', $p4a_admin_lang, 'https://pay4all.net/p/pay4all-shop-pro' );

// Card icons - Lucide-style SVGs (fill=none, stroke=currentColor). Kept as
// a keyed dict so each h2 can inline its icon with a single echo.
$p4a_icons = [
	'ticket'       => '<path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><path d="M13 5v2"/><path d="M13 17v2"/><path d="M13 11v2"/>',
	'hand-heart'   => '<path d="M11 14h2a2 2 0 1 0 0-4h-3c-.6 0-1.1.2-1.4.6L3 16"/><path d="m7 20 1.6-1.4c.3-.4.8-.6 1.4-.6h4c1.1 0 2.1-.4 2.8-1.2l4.6-4.4a2 2 0 0 0-2.75-2.91l-4.2 3.9"/><path d="m2 15 6 6"/><path d="M19.5 8.5c.7-.7 1.5-1.6 1.5-2.7A2.73 2.73 0 0 0 16 4a2.78 2.78 0 0 0-5 1.8c0 1.2.8 2 1.5 2.8L16 12Z"/>',
	'graduation'   => '<path d="M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z"/><path d="M22 10v6"/><path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5"/>',
	'repeat'       => '<path d="m17 2 4 4-4 4"/><path d="M3 11v-1a4 4 0 0 1 4-4h14"/><path d="m7 22-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/>',
	'gift'         => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5c1.7 0 3 1.5 4.5 5-1.5-.5-3-.5-4.5 0Z"/><path d="M16.5 8a2.5 2.5 0 0 0 0-5c-1.7 0-3 1.5-4.5 5 1.5-.5 3-.5 4.5 0Z"/>',
	'user'         => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="10" r="3"/><path d="M7 20.662V19a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v1.662"/>',
	'languages'    => '<path d="m5 8 6 6"/><path d="m4 14 6-6 2-3"/><path d="M2 5h12"/><path d="M7 2h1"/><path d="m22 22-5-10-5 10"/><path d="M14 18h6"/>',
	'layers'       => '<path d="M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0l8.57-3.908a1 1 0 0 0 0-1.832Z"/><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/>',
	'tags'         => '<path d="m15 5 6.3 6.3a2.4 2.4 0 0 1 0 3.4L17 19"/><path d="M9.586 5.586A2 2 0 0 0 8.172 5H3a1 1 0 0 0-1 1v5.172a2 2 0 0 0 .586 1.414L8.29 18.29a2.426 2.426 0 0 0 3.42 0l3.58-3.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="6.5" cy="9.5" r=".5" fill="currentColor"/>',
	'sliders'      => '<line x1="21" y1="4" x2="14" y2="4"/><line x1="10" y1="4" x2="3" y2="4"/><line x1="21" y1="12" x2="12" y2="12"/><line x1="8" y1="12" x2="3" y2="12"/><line x1="21" y1="20" x2="16" y2="20"/><line x1="12" y1="20" x2="3" y2="20"/><line x1="14" y1="2" x2="14" y2="6"/><line x1="8" y1="10" x2="8" y2="14"/><line x1="16" y1="18" x2="16" y2="22"/>',
	'cart'         => '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>',
	'arrows-ud'    => '<path d="m3 16 4 4 4-4"/><path d="M7 20V4"/><path d="m21 8-4-4-4 4"/><path d="M17 4v16"/>',
	'download'     => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
	'palette'      => '<circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/>',
	'file-text'    => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>',
];
// SVG allowlist for wp_kses. Kept narrow to the elements/attributes actually
// used by the Lucide-style icons above. Note : wp_kses lowercases attribute
// names, so `viewBox` becomes `viewbox` in the DOM - HTML5 parsing accepts
// both cases for embedded SVG.
$p4a_svg_kses = [
	'svg'      => [ 'width' => true, 'height' => true, 'viewbox' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'aria-hidden' => true ],
	'path'     => [ 'd' => true, 'fill' => true ],
	'circle'   => [ 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true ],
	'rect'     => [ 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true ],
	'line'     => [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ],
	'polyline' => [ 'points' => true ],
];
// Echo helper - writes to output directly (rather than returning a string)
// so call sites can be a bare `$p4a_svg( 'foo' )` and Plugin Check does not
// flag an `echo $variable` pattern.
//
// IMPORTANT : do NOT put a literal PHP closing sequence inside this comment
// - PHP exits from PHP mode as soon as it sees that sequence, EVEN INSIDE a
// `//` comment, which would leave the closure undefined at runtime.
$p4a_svg = static function ( string $key ) use ( $p4a_icons, $p4a_svg_kses ) : void {
	echo wp_kses(
		'<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $p4a_icons[ $key ] ?? '' ) . '</svg>',
		$p4a_svg_kses
	);
};
?>
<div class="wrap p4all-pro">
	<h1><?php esc_html_e( 'Upgrade to Pay4All Pro', 'pay4all-form' ); ?></h1>

	<?php if ( Pro::is_pay4all_pro_installed() ) : ?>
		<div class="notice notice-success" style="margin:16px 0;">
			<p>✅ <strong><?php esc_html_e( 'Pay4All Pro is active.', 'pay4all-form' ); ?></strong>
			   <?php esc_html_e( 'Premium features are unlocked.', 'pay4all-form' ); ?></p>
		</div>
	<?php endif; ?>

	<div class="p4all-card" style="max-width:1600px;margin-top:20px;">
		<p style="margin:0;display:flex;flex-wrap:wrap;gap:12px;align-items:center;">
			<a class="button button-primary button-hero" href="https://pay4all.net/downloads/pay4all-pro" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:8px;">
				<span class="dashicons dashicons-download" style="font-size:20px;width:20px;height:20px;line-height:1;color:#fff;"></span>
				<?php esc_html_e( 'Download Pay4All Pro', 'pay4all-form' ); ?>
			</a>
			<a class="button button-secondary button-hero" href="<?php echo esc_url( $saas_url ); ?>" target="_blank" rel="noopener">
				<?php esc_html_e( 'Learn more about Pay4All Pro', 'pay4all-form' ); ?> ↗
			</a>
		</p>
		<p style="margin-top:16px;color:#555;">
			<?php esc_html_e( 'Pay4All Shop works fully without Pay4All Pro. All core features (forms, products, orders, emails) remain free and available.', 'pay4all-form' ); ?>
		</p>
	</div>

	<div class="p4all-pro-grid" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;max-width:1200px;margin-top:20px;">
		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'ticket' ); ?><?php esc_html_e( 'Tickets and QR codes', 'pay4all-form' ); ?></h2>
			<p><?php esc_html_e( 'A "Ticket" product type that generates a QR code per seat. Sent in the confirmation e-mail, public validation page, scan screen for entry access control.', 'pay4all-form' ); ?></p>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'hand-heart' ); ?><?php esc_html_e( 'Collect donations', 'pay4all-form' ); ?></h2>
			<p><?php esc_html_e( 'A "Collect donations" product type. The donor picks from a preset amount list (drag-and-drop ordering, one default) or enters their own. No quantity, just amount buttons. Ideal for associations, solidarity projects and one-off campaigns.', 'pay4all-form' ); ?></p>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'graduation' ); ?><?php esc_html_e( 'Modular trainings', 'pay4all-form' ); ?></h2>
			<p><?php esc_html_e( 'A "Modular training" product type: build a course with ordered modules and per-date booking slots the customer picks from. Sequential-order enforcement, per-session seat counter, sign-up lead time. Dedicated admin page with occupancy gauge, participants accordion and CSV / XLS exports sorted chronologically.', 'pay4all-form' ); ?></p>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'repeat' ); ?><?php esc_html_e( 'Subscriptions', 'pay4all-form' ); ?></h2>
			<p><?php esc_html_e( 'A "Subscription" product type that sells recurring plans (day / week / month / quarter / semester / year), each with its own price and description. Handles free trials, cancellations and reactivations from the customer account. Requires Pay4All Stripe as the recurring-billing engine.', 'pay4all-form' ); ?></p>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'gift' ); ?><?php esc_html_e( 'Gift cards', 'pay4all-form' ); ?></h2>
			<p><?php esc_html_e( 'A "Gift card" product type: prepaid vouchers with preset or free amounts. Each purchased card gets a unique 6-character code, redeemable online as a promo code with automatic partial deduction. Buyer and recipient both receive a branded e-mail. Staff-facing QR scan page for in-store balance checks.', 'pay4all-form' ); ?></p>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'user' ); ?><?php esc_html_e( 'My account', 'pay4all-form' ); ?></h2>
			<p><?php esc_html_e( 'A passwordless « My account » area for your customers: 6-digit e-mail login code, editable profile and full orders history with one-click PDF invoice download. Customers who verified their age once via their account skip the KYC step on all future orders.', 'pay4all-form' ); ?></p>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'languages' ); ?><?php esc_html_e( 'Multilingual (FR / DE / IT / EN)', 'pay4all-form' ); ?></h2>
			<ul style="list-style:disc;padding-left:24px;">
				<li><?php esc_html_e( 'Forms, products, categories, brands and emails translated into French, German, Italian and English.', 'pay4all-form' ); ?></li>
				<li><?php esc_html_e( 'Compatible with WPML and Polylang: the language of the WordPress page automatically determines the form language.', 'pay4all-form' ); ?></li>
				<li><?php esc_html_e( 'Free choice of enabled languages from Settings › Language.', 'pay4all-form' ); ?></li>
			</ul>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'layers' ); ?><?php esc_html_e( 'Categories and quantity rules', 'pay4all-form' ); ?></h2>
			<p><?php esc_html_e( 'Group your products by category and set order rules: minimum, maximum, by multiple (case of 6), minimum + multiple, exact quantity. Ideal for wine, cheese or take-away food sales.', 'pay4all-form' ); ?></p>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'tags' ); ?><?php esc_html_e( 'Brands and sub-categories', 'pay4all-form' ); ?></h2>
			<p><?php esc_html_e( 'A second "Brands" taxonomy (grape varieties, estates, producers…) with the same quantity rules. Labels are multilingual (FR, DE, IT, EN) and display order is adjustable via drag-and-drop.', 'pay4all-form' ); ?></p>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'sliders' ); ?><?php esc_html_e( 'Product filters on the form', 'pay4all-form' ); ?></h2>
			<p><?php esc_html_e( 'Client-side filter bar: lists of categories with their sub-categories, brands and sort by price. Live counter display. 100% in-browser, no page reload.', 'pay4all-form' ); ?></p>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'cart' ); ?><?php esc_html_e( 'Abandoned cart recovery', 'pay4all-form' ); ?></h2>
			<p><?php esc_html_e( 'Automatic capture as soon as the customer enters their e-mail. Reminder e-mail sent after a configurable delay with a link that pre-fills the entire form. Dedicated admin page with filters and export.', 'pay4all-form' ); ?></p>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'arrows-ud' ); ?><?php esc_html_e( 'Import and export your products', 'pay4all-form' ); ?></h2>
			<ul style="list-style:disc;padding-left:24px;">
				<li><?php esc_html_e( 'Full catalogue export (CSV and XLS): prices, stock, categories, brands.', 'pay4all-form' ); ?></li>
				<li><?php esc_html_e( 'CSV import to create or update your products in bulk from Excel.', 'pay4all-form' ); ?></li>
				<li><?php esc_html_e( 'Ideal for a first catalogue import or to refresh prices at the end of a season.', 'pay4all-form' ); ?></li>
			</ul>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'download' ); ?><?php esc_html_e( 'Export your orders', 'pay4all-form' ); ?></h2>
			<ul style="list-style:disc;padding-left:24px;">
				<li><?php esc_html_e( 'Export your orders to CSV and XLS in one click from Pay4All Shop › Export.', 'pay4all-form' ); ?></li>
				<li><?php esc_html_e( 'Filters by period, form, order status and payment status.', 'pay4all-form' ); ?></li>
				<li><?php esc_html_e( 'Files ready for accounting (Excel, Numbers, LibreOffice).', 'pay4all-form' ); ?></li>
			</ul>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'palette' ); ?><?php esc_html_e( 'Customise colours', 'pay4all-form' ); ?></h2>
			<ul style="list-style:disc;padding-left:24px;">
				<li><?php esc_html_e( 'Free colour choice for the order form (background, text, buttons, alert).', 'pay4all-form' ); ?></li>
				<li><?php esc_html_e( 'Customisation of the abandoned cart and its reminder email.', 'pay4all-form' ); ?></li>
				<li><?php esc_html_e( 'Live preview: changes are visible on your shop immediately.', 'pay4all-form' ); ?></li>
			</ul>
		</div>

		<div class="p4all-card">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'file-text' ); ?><?php esc_html_e( 'Invoice and delivery note PDFs', 'pay4all-form' ); ?></h2>
			<ul style="list-style:disc;padding-left:24px;">
				<li><?php esc_html_e( 'Automatic PDF invoice generation for every order, attached to the confirmation e-mails (customer and administrator).', 'pay4all-form' ); ?></li>
				<li><?php esc_html_e( 'PDF delivery note (no prices) downloadable from the order detail page - handy for shipment preparation.', 'pay4all-form' ); ?></li>
				<li><?php esc_html_e( 'Logo, merchant address and address window position configurable from Settings › Invoice.', 'pay4all-form' ); ?></li>
				<li><?php esc_html_e( 'Layout ready for C5/C6 window envelopes - the customer address lines up exactly with the window.', 'pay4all-form' ); ?></li>
			</ul>
		</div>

		<div class="p4all-card p4all-cta-card" style="background:#fff8e5;border:1px solid #f5c86c;">
			<h2 style="margin-top:0;"><?php $p4a_svg( 'download' ); ?><?php esc_html_e( 'Upgrade to Pay4All Pro', 'pay4all-form' ); ?></h2>
			<p style="margin:0 0 16px;color:#3a2a00;">
				<?php esc_html_e( 'Pay4All Shop works fully without Pay4All Pro. All core features (forms, products, orders, emails) remain free and available.', 'pay4all-form' ); ?>
			</p>
			<p style="margin:0;display:flex;flex-direction:column;gap:12px;align-items:flex-start;">
				<a class="button button-primary button-hero" href="https://pay4all.net/downloads/pay4all-pro" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:8px;">
					<span class="dashicons dashicons-download" style="font-size:20px;width:20px;height:20px;line-height:1;color:#fff;"></span>
					<?php esc_html_e( 'Download Pay4All Pro', 'pay4all-form' ); ?>
				</a>
				<a href="<?php echo esc_url( $saas_url ); ?>" target="_blank" rel="noopener">
					<?php esc_html_e( 'Learn more about Pay4All Pro', 'pay4all-form' ); ?> ↗
				</a>
			</p>
		</div>
	</div>

	<style>
		/* Cards on the Go Pro page - 2 columns on desktop, drop to 1 column
		   under 900px for narrow admin views (side-collapsed sidebar, tablet
		   portrait, etc.). Uses CSS grid so cards in the same row match
		   heights automatically. */
		@media (max-width: 900px) {
			.p4all-pro .p4all-pro-grid { grid-template-columns: 1fr !important; }
		}
		/* Card headings render with a leading Lucide-style SVG icon. Flex
		   layout aligns the icon vertically with the title text, blue tint
		   matches the wp-admin primary accent. */
		.p4all-pro .p4all-pro-grid .p4all-card h2 {
			display: flex;
			align-items: center;
			gap: 10px;
		}
		.p4all-pro .p4all-pro-grid .p4all-card h2 svg {
			color: #2271b1;
			flex-shrink: 0;
		}
	</style>
</div>
