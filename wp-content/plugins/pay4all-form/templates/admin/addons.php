<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included from Admin\AddOns\Page::render_addons(). Variables are scoped to the render call.

use Pay4All\Form\Admin\AddOns\Page as AddOnsPage;

/** @var bool $age_active    */
/** @var bool $twint_active  */
/** @var bool $stripe_active */
/** @var bool $mypos_active  */
/** @var bool $win_active    */

$lang = AddOnsPage::admin_lang();

$cards = [
	[
		'title'  => __( 'Pay4All for TWINT', 'pay4all-form' ),
		'desc'   => __( 'Automated TWINT payments on your forms and WooCommerce checkout.', 'pay4all-form' ),
		'active' => $twint_active,
		'search' => 'pay4all+for+twint',
		'more'   => add_query_arg( 'lang', $lang, 'https://pay4all.net/p/twint-woocommerce' ),
	],
	[
		'title'  => __( 'Pay4All Stripe', 'pay4all-form' ),
		'desc'   => __( 'Card payment via Stripe Checkout (Visa, Mastercard, Apple Pay, Google Pay, Link).', 'pay4all-form' ),
		'active' => $stripe_active,
		'search' => 'pay4all+stripe',
		'more'   => add_query_arg( 'lang', $lang, 'https://pay4all.net/p/stripe-form-order' ),
	],
	[
		'title'  => __( 'Pay4All for myPOS', 'pay4all-form' ),
		'desc'   => __( 'Card, TWINT, iDEAL, Satispay via myPOS Virtual - free, no license, no subscription.', 'pay4all-form' ),
		'active' => $mypos_active,
		'search' => 'pay4all+for+mypos',
		'more'   => add_query_arg( 'lang', $lang, 'https://pay4all.net/p/mypos-form-order' ),
	],
	[
		'title'  => __( 'Pay4All Age Verification', 'pay4all-form' ),
		'desc'   => __( 'Age verification via ID document and selfie with a cross-device QR flow.', 'pay4all-form' ),
		'active' => $age_active,
		'search' => 'pay4all+age+verification',
		'more'   => add_query_arg( 'lang', $lang, 'https://pay4all.net/p/shop-age-verification' ),
	],
	[
		'title'  => __( 'Pay4All WIN', 'pay4all-form' ),
		'desc'   => __( 'Multilingual online contests with QR codes and random winner draw.', 'pay4all-form' ),
		'active' => $win_active,
		'search' => 'pay4all+win',
		'more'   => add_query_arg( 'lang', $lang, 'https://pay4all.net/p/pay4all-win' ),
	],
];
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Pay4All add-ons', 'pay4all-form' ); ?></h1>

	<p style="max-width:780px;color:#555;">
		<?php esc_html_e( 'Each add-on is independent: install only the ones you need.', 'pay4all-form' ); ?>
	</p>

	<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:18px;max-width:1200px;">
		<?php foreach ( $cards as $card ) :
			$install_url = self_admin_url(
				'plugin-install.php?s=' . rawurlencode( (string) $card['search'] ) . '&tab=search&type=term'
			);
		?>
			<section style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:16px 18px;">
				<h2 style="margin-top:0;"><?php echo esc_html( (string) $card['title'] ); ?></h2>
				<p style="color:#555;"><?php echo esc_html( (string) $card['desc'] ); ?></p>
				<?php if ( ! empty( $card['active'] ) ) : ?>
					<p style="margin:14px 0 0;color:#007a2f;">
						<strong>&#10003; <?php esc_html_e( 'Active on this site.', 'pay4all-form' ); ?></strong>
					</p>
				<?php else : ?>
					<p style="margin:14px 0 0;">
						<a class="button button-primary" href="<?php echo esc_url( $install_url ); ?>">
							<?php esc_html_e( 'Install from WordPress', 'pay4all-form' ); ?>
						</a>
						<a class="button" href="<?php echo esc_url( (string) $card['more'] ); ?>"
						   target="_blank" rel="noopener noreferrer" style="margin-left:6px;">
							<?php esc_html_e( 'Learn more', 'pay4all-form' ); ?> &#8599;
						</a>
					</p>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>
</div>
