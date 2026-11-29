<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from an admin render method. Variables are scoped to the rendering call, not true globals.

use Pay4All\Form\PostTypes;
use Pay4All\Form\Services\Currency;

/** @var array<string,int|float> $stats */
/** @var array<int,array{key:string,label:string,done:bool,url:string}> $todo */
/** @var int  $done_count */
/** @var int  $total_count */
/** @var bool $pro_active */
/** @var string $pro_url */
/** @var bool $stripe_active */
/** @var string $stripe_url */
/** @var bool $age_active */
/** @var string $age_url */
/** @var bool $win_active */
/** @var string $win_url */

$progress = $total_count > 0 ? (int) round( ( $done_count / $total_count ) * 100 ) : 0;
?>
<div class="wrap p4all-dashboard">
	<h1><?php esc_html_e( 'Dashboard', 'pay4all-form' ); ?></h1>

	<?php // Dashboard styles live in assets/admin/css/admin.css (enqueued by Admin\Assets on plugin screens). ?>

	<div class="p4all-dash-tiles">
		<a class="p4all-dash-tile is-flag" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PostTypes::ORDER ) ); ?>">
			<span class="p4all-dash-tile-label"><?php esc_html_e( 'Orders this month', 'pay4all-form' ); ?></span>
			<span class="p4all-dash-tile-num"><?php echo esc_html( (string) $stats['orders_month'] ); ?></span>
			<span class="p4all-dash-tile-sub"><?php echo esc_html( Currency::format( (float) $stats['revenue_month'] ) ); ?></span>
		</a>
		<a class="p4all-dash-tile" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PostTypes::ORDER ) ); ?>">
			<span class="p4all-dash-tile-label"><?php esc_html_e( 'Orders this year', 'pay4all-form' ); ?></span>
			<span class="p4all-dash-tile-num"><?php echo esc_html( (string) $stats['orders_year'] ); ?></span>
			<span class="p4all-dash-tile-sub"><?php echo esc_html( Currency::format( (float) $stats['revenue_year'] ) ); ?></span>
		</a>
		<a class="p4all-dash-tile" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PostTypes::ORDER ) ); ?>">
			<span class="p4all-dash-tile-label"><?php esc_html_e( 'Total orders', 'pay4all-form' ); ?></span>
			<span class="p4all-dash-tile-num"><?php echo esc_html( (string) $stats['orders_total'] ); ?></span>
			<span class="p4all-dash-tile-sub"><?php echo esc_html( Currency::format( (float) $stats['revenue_total'] ) ); ?></span>
		</a>
		<a class="p4all-dash-tile" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PostTypes::ORDER . '&post_status=' . \Pay4All\Form\Admin\Orders\Statuses::NEW_ORDER ) ); ?>">
			<span class="p4all-dash-tile-label"><?php esc_html_e( 'New to process', 'pay4all-form' ); ?></span>
			<span class="p4all-dash-tile-num"><?php echo esc_html( (string) $stats['orders_pending'] ); ?></span>
			<span class="p4all-dash-tile-sub"><?php esc_html_e( 'Status "New"', 'pay4all-form' ); ?></span>
		</a>
		<a class="p4all-dash-tile" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PostTypes::ORDER . '&post_status=' . \Pay4All\Form\Admin\Orders\Statuses::PROCESS ) ); ?>">
			<span class="p4all-dash-tile-label"><?php esc_html_e( 'Processing', 'pay4all-form' ); ?></span>
			<span class="p4all-dash-tile-num"><?php echo esc_html( (string) $stats['orders_processing'] ); ?></span>
			<span class="p4all-dash-tile-sub"><?php esc_html_e( 'Orders in progress', 'pay4all-form' ); ?></span>
		</a>
		<a class="p4all-dash-tile" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PostTypes::PRODUCT ) ); ?>">
			<span class="p4all-dash-tile-label"><?php esc_html_e( 'Active products', 'pay4all-form' ); ?></span>
			<span class="p4all-dash-tile-num"><?php echo esc_html( (string) $stats['products_count'] ); ?></span>
			<span class="p4all-dash-tile-sub"><?php esc_html_e( 'Published', 'pay4all-form' ); ?></span>
		</a>
		<a class="p4all-dash-tile" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PostTypes::FORM ) ); ?>">
			<span class="p4all-dash-tile-label"><?php esc_html_e( 'Published forms', 'pay4all-form' ); ?></span>
			<span class="p4all-dash-tile-num"><?php echo esc_html( (string) $stats['forms_count'] ); ?></span>
			<span class="p4all-dash-tile-sub"><?php esc_html_e( 'Ready to embed', 'pay4all-form' ); ?></span>
		</a>
	</div>

	<div class="p4all-dash-grid">
		<section class="p4all-color-section">
			<h2><?php esc_html_e( 'Getting started', 'pay4all-form' ); ?></h2>
			<p style="margin:0; font-size:13px; color:#555;">
				<?php
				/* translators: 1: done count, 2: total count */
				echo esc_html( sprintf( __( '%1$d / %2$d steps completed', 'pay4all-form' ), $done_count, $total_count ) );
				?>
			</p>
			<div class="p4all-progress">
				<div class="p4all-progress-bar" style="width:<?php echo (int) $progress; ?>%;"></div>
			</div>
			<ol class="p4all-checklist">
				<?php foreach ( $todo as $i => $t ) : ?>
					<li class="<?php echo ! empty( $t['done'] ) ? 'is-done' : ''; ?>">
						<span class="p4all-check">✓</span>
						<span class="p4all-checklist-num"><?php echo (int) ( $i + 1 ); ?>.</span>
						<a href="<?php echo esc_url( (string) $t['url'] ); ?>">
							<span class="label"><?php echo esc_html( (string) $t['label'] ); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>

		<div class="p4all-dash-integrations">
			<section class="p4all-color-section">
				<h2><?php esc_html_e( 'Automated TWINT', 'pay4all-form' ); ?></h2>
				<?php if ( $pro_active ) : ?>
					<p><span class="p4all-check-active" aria-hidden="true">✓</span> <?php esc_html_e( 'Pay4All Twint is active. The automated TWINT payment method is available.', 'pay4all-form' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Pay4All Shop works fully with manual payments. To automatically confirm TWINT payments, install Pay4All Twint.', 'pay4all-form' ); ?></p>
					<p><a class="button button-primary" href="<?php echo esc_url( $pro_url ); ?>"><?php esc_html_e( 'Discover Pay4All Twint', 'pay4all-form' ); ?></a></p>
				<?php endif; ?>
			</section>

			<section class="p4all-color-section">
				<h2><?php esc_html_e( 'Credit card payment', 'pay4all-form' ); ?></h2>
				<?php if ( $stripe_active ) : ?>
					<p><span class="p4all-check-active" aria-hidden="true">✓</span> <?php esc_html_e( 'Pay4All Stripe is active. Credit card payments are processed automatically via Stripe Checkout.', 'pay4all-form' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Add credit card payment (Visa, Mastercard, Amex, Apple Pay, Google Pay...) to your forms via Stripe Checkout.', 'pay4all-form' ); ?></p>
					<p><a class="button button-primary" href="<?php echo esc_url( $stripe_url ); ?>"><?php esc_html_e( 'Discover Pay4All Stripe', 'pay4all-form' ); ?></a></p>
				<?php endif; ?>
				<?php if ( $mypos_active ) : ?>
					<p><span class="p4all-check-active" aria-hidden="true">✓</span> <?php esc_html_e( 'Pay4All for myPOS is active. Credit card payments are processed automatically via the myPOS Checkout page.', 'pay4all-form' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Alternative to Stripe: accept credit card payments via myPOS with its own European merchant account.', 'pay4all-form' ); ?></p>
					<p><a class="button button-primary" href="<?php echo esc_url( $mypos_url ); ?>"><?php esc_html_e( 'Discover Pay4All for myPOS', 'pay4all-form' ); ?></a></p>
				<?php endif; ?>
			</section>

			<section class="p4all-color-section">
				<h2><?php esc_html_e( 'Age verification', 'pay4all-form' ); ?></h2>
				<?php if ( $age_active ) : ?>
					<p><span class="p4all-check-active" aria-hidden="true">✓</span> <?php esc_html_e( 'Pay4All Age is active. Identity verification (ID front/back + selfie) is available on age-restricted products.', 'pay4all-form' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Protect minors on age-restricted products (alcohol, tobacco, gambling). Pay4All Age handles ID photo + selfie via a cross-device QR flow encrypted with AES-256.', 'pay4all-form' ); ?></p>
					<p><a class="button button-primary" href="<?php echo esc_url( $age_url ); ?>"><?php esc_html_e( 'Discover Pay4All Age', 'pay4all-form' ); ?></a></p>
				<?php endif; ?>
			</section>

			<section class="p4all-color-section">
				<h2><?php esc_html_e( 'Contests', 'pay4all-form' ); ?></h2>
				<?php if ( $win_active ) : ?>
					<p><span class="p4all-check-active" aria-hidden="true">✓</span> <?php esc_html_e( 'Pay4All WIN is active. Create multilingual online contests with QR codes and random winner draw.', 'pay4all-form' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Pay4All WIN lets you create multilingual online contests with QR codes and random winner draw.', 'pay4all-form' ); ?></p>
					<p><a class="button button-primary" href="<?php echo esc_url( $win_url ); ?>"><?php esc_html_e( 'Discover Pay4All WIN', 'pay4all-form' ); ?></a></p>
				<?php endif; ?>
			</section>
		</div>
	</div>
</div>
