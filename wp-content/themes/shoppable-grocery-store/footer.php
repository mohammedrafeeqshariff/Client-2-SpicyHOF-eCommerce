<?php
/**
 * Custom SpicyHOF Footer Template (Child Theme Override)
 *
 * @package Shoppable Grocery Store
 */

$theme_img_uri = get_stylesheet_directory_uri() . '/assets/images';
$custom_logo_id = get_theme_mod( 'custom_logo' );
$logo_url = $custom_logo_id ? wp_get_attachment_image_url( $custom_logo_id, 'full' ) : '';
$store_img_url = home_url( '/wp-content/uploads/2026/02/Store.jpeg' );
?>
	<footer id="colophon" class="site-footer spicyhof-footer">
		<!-- Decorative Botanical Leaves & Shopping Cart Watermark -->
		<img class="spicyhof-footer-leaf spicyhof-footer-leaf-tr" src="<?php echo esc_url( $theme_img_uri . '/spicyhof-leaf-3.png' ); ?>" alt="" aria-hidden="true" decoding="async" />
		<img class="spicyhof-footer-leaf spicyhof-footer-leaf-bl" src="<?php echo esc_url( $theme_img_uri . '/spicyhof-leaf-2.png' ); ?>" alt="" aria-hidden="true" decoding="async" />
		<img class="spicyhof-footer-leaf spicyhof-footer-leaf-accent" src="<?php echo esc_url( $theme_img_uri . '/spicyhof-leaf.png' ); ?>" alt="" aria-hidden="true" decoding="async" />

		<div class="spicyhof-footer-cart" aria-hidden="true">
			<svg viewBox="0 0 64 56" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M4 6H13L20.5 36.5C21.1 39 23.3 40.8 25.9 40.8H51.2C53.7 40.8 55.9 39.1 56.6 36.7L61 17H16" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>
				<path d="M23 23.5H56.5M25.5 31.5H54" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
				<path d="M31 17L32.5 40.5M42 17V40.5M51 17L49.5 40.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
				<circle cx="26.5" cy="49" r="4" stroke="currentColor" stroke-width="2.5"/>
				<circle cx="50.5" cy="49" r="4" stroke="currentColor" stroke-width="2.5"/>
			</svg>
		</div>

		<div class="spicyhof-footer-main">
			<div class="spicyhof-footer-container">
				<div class="spicyhof-footer-grid">
					<!-- Column 1: Brand, About & Social -->
					<div class="spicyhof-footer-col spicyhof-footer-brand-col">
						<div class="spicyhof-footer-brand-head">
							<?php if ( $logo_url ) : ?>
								<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="spicyhof-footer-logo-link" aria-label="<?php esc_attr_e( 'Spicyhof Home', 'shoppable-grocery-store' ); ?>">
									<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" class="spicyhof-footer-logo" loading="lazy" />
								</a>
							<?php endif; ?>
							<div class="spicyhof-footer-brand-titles">
								<h2 class="spicyhof-footer-brand-name">Spicyhof GmbH</h2>
								<div class="spicyhof-footer-brand-sub">
									<span>One Stop Store</span>
								</div>
							</div>
						</div>

						<p class="spicyhof-footer-about">
							Spicyhof GmbH is &ldquo;One Stop Store&rdquo; in Reinach (BL), Switzerland. The identity of the proverb explains one place availability for all. It&rsquo;s an Indian grocery shop segmented into Food and Non-Food items including related services with our well recognised Business Partners.
						</p>

						<div class="spicyhof-footer-socials">
							<a href="https://www.facebook.com/Spicyhof/" target="_blank" rel="noopener noreferrer" class="spicyhof-social-fb" aria-label="Facebook" title="Facebook">
								<svg viewBox="0 0 36 36" width="36" height="36" aria-hidden="true" focusable="false">
									<circle cx="18" cy="18" r="18" fill="#1877F2" />
									<path fill="#FFFFFF" d="M24.6 22.8l.8-5.2h-5v-3.4c0-1.4.7-2.8 2.9-2.8h2.3V7s-2.1-.4-4-.4c-4.1 0-6.8 2.5-6.8 7v4h-4.6v5.2h4.6V35.5c.9.1 1.9.2 2.8.2s1.9-.1 2.8-.2V22.8h4.2z" />
								</svg>
							</a>
							<a href="https://www.instagram.com/spicyhof_basel/" target="_blank" rel="noopener noreferrer" class="spicyhof-social-ig" aria-label="Instagram" title="Instagram">
								<svg viewBox="0 0 36 36" width="36" height="36" aria-hidden="true" focusable="false">
									<defs>
										<radialGradient id="spicyhof-ig-grad" cx="30%" cy="107%" r="150%">
											<stop offset="0%" stop-color="#fdf497" />
											<stop offset="5%" stop-color="#fdf497" />
											<stop offset="45%" stop-color="#fd5949" />
											<stop offset="60%" stop-color="#d6249f" />
											<stop offset="90%" stop-color="#285AEB" />
										</radialGradient>
									</defs>
									<rect width="36" height="36" rx="9" fill="url(#spicyhof-ig-grad)" />
									<rect x="7.5" y="7.5" width="21" height="21" rx="6" fill="none" stroke="#FFFFFF" stroke-width="2.3" />
									<circle cx="18" cy="18" r="5" fill="none" stroke="#FFFFFF" stroke-width="2.3" />
									<circle cx="24.2" cy="11.8" r="1.45" fill="#FFFFFF" />
								</svg>
							</a>
							<a href="#" class="spicyhof-social-yt" aria-label="YouTube" title="YouTube (Coming Soon)">
								<svg viewBox="0 0 36 36" width="36" height="36" aria-hidden="true" focusable="false">
									<path fill="#FF0000" d="M34.3 10.1a4.3 4.3 0 0 0-3-3C28.6 6.4 18 6.4 18 6.4s-10.6 0-13.3.7a4.3 4.3 0 0 0-3 3C1 12.8 1 18 1 18s0 5.2.7 7.9a4.3 4.3 0 0 0 3 3c2.7.7 13.3.7 13.3.7s10.6 0 13.3-.7a4.3 4.3 0 0 0 3-3c.7-2.7.7-7.9.7-7.9s0-5.2-.7-7.9z" />
									<path fill="#FFFFFF" d="M14.5 23L23.4 18l-8.9-5v10z" />
								</svg>
							</a>
							<a href="https://wa.me/41766118725" target="_blank" rel="noopener noreferrer" class="spicyhof-social-wa" aria-label="WhatsApp" title="WhatsApp +41 76 611 87 25">
								<svg viewBox="0 0 36 36" width="36" height="36" aria-hidden="true" focusable="false">
									<path fill="#25D366" d="M18 1.5C8.9 1.5 1.5 8.8 1.5 17.9c0 3 .8 5.9 2.3 8.4L1.4 34.6l8.6-2.2a16.4 16.4 0 0 0 8 2.1c9.1 0 16.5-7.4 16.5-16.5S27.1 1.5 18 1.5z" />
									<path fill="#FFFFFF" d="M26.6 22.8c-.4-.2-2.2-1.1-2.5-1.2-.3-.1-.6-.2-.8.2-.2.4-.9 1.2-1.1 1.4-.2.3-.4.3-.8.1-.4-.2-1.6-.6-3-1.9-1.1-1-1.9-2.2-2.1-2.6-.2-.4 0-.6.2-.8.2-.2.4-.4.6-.6.2-.2.3-.4.4-.6.1-.2.1-.5 0-.7-.1-.2-.8-2-1.1-2.7-.3-.7-.6-.6-.8-.6h-.7c-.2 0-.6.1-.9.4-.3.4-1.3 1.2-1.3 3s1.3 3.5 1.5 3.7c.2.3 2.5 3.9 6.2 5.4.9.4 1.5.6 2.1.8.9.3 1.7.2 2.3.1.7-.1 2.2-.9 2.5-1.7.3-.9.3-1.6.2-1.7-.1-.1-.3-.2-.7-.4z" />
								</svg>
							</a>
						</div>
					</div>

					<!-- Column 2: Quick Links -->
					<div class="spicyhof-footer-col spicyhof-footer-links-col">
						<div class="spicyhof-footer-pill-head">
							<span class="spicyhof-pill-icon" aria-hidden="true">
								<i class="fas fa-link"></i>
							</span>
							<h3>Quick Links</h3>
						</div>
						<div class="spicyhof-footer-menu-wrap">
							<?php
							if ( is_active_sidebar( 'footer-sidebar-2' ) ) {
								dynamic_sidebar( 'footer-sidebar-2' );
							}
							?>
						</div>
					</div>

					<!-- Column 3: Useful Information -->
					<div class="spicyhof-footer-col spicyhof-footer-info-col">
						<div class="spicyhof-footer-pill-head">
							<span class="spicyhof-pill-icon" aria-hidden="true">
								<i class="fas fa-info-circle"></i>
							</span>
							<h3>Useful Information</h3>
						</div>
						<div class="spicyhof-footer-menu-wrap">
							<?php
							if ( is_active_sidebar( 'footer-sidebar-3' ) ) {
								dynamic_sidebar( 'footer-sidebar-3' );
							}
							?>
						</div>
					</div>

					<!-- Column 4: Our Store -->
					<div class="spicyhof-footer-col spicyhof-footer-store-col">
						<div class="spicyhof-footer-pill-head">
							<span class="spicyhof-pill-icon" aria-hidden="true">
								<i class="fas fa-store"></i>
							</span>
							<h3>Our Store</h3>
						</div>
						<div class="spicyhof-footer-address">
							<span class="spicyhof-pin-icon" aria-hidden="true">
								<i class="fas fa-map-marker-alt"></i>
							</span>
							<p>Baselstrasse 159,<br />4153 Reinach, Switzerland</p>
						</div>
						<a href="<?php echo esc_url( home_url( '/store-locator/' ) ); ?>" class="spicyhof-footer-store-card" aria-label="Spicyhof Store Locator">
							<img src="<?php echo esc_url( $store_img_url ); ?>" alt="Spicyhof Store Reinach" decoding="async" />
						</a>
					</div>
				</div>
			</div>
		</div>

		<!-- Layered Smooth Wave Transition -->
		<div class="spicyhof-footer-wave" aria-hidden="true">
			<svg viewBox="0 0 1440 120" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
				<defs>
					<linearGradient id="spicyhofWaveRed" x1="0%" y1="0%" x2="100%" y2="0%">
						<stop offset="0%" stop-color="#b80c1c"/>
						<stop offset="50%" stop-color="#cf1426"/>
						<stop offset="100%" stop-color="#a80918"/>
					</linearGradient>
				</defs>
				<!-- Soft secondary pink wave rising behind -->
				<path d="M0,78 C240,26 420,18 660,52 C920,90 1210,82 1440,34 L1440,120 L0,120 Z" fill="#f7adb9" opacity="0.58"/>
				<!-- Primary deep crimson wave -->
				<path d="M0,96 C230,42 460,28 730,68 C990,106 1230,88 1440,48 L1440,120 L0,120 Z" fill="url(#spicyhofWaveRed)"/>
			</svg>
		</div>

		<!-- Bottom Copyright, Tagline & Payment Badges Bar -->
		<div class="spicyhof-footer-bottom">
			<div class="spicyhof-footer-bottom-inner">
				<div class="spicyhof-footer-copy">
					&copy; <?php echo esc_html( date( 'Y' ) ); ?> Spicyhof GmbH. All Rights Reserved.
				</div>

				<div class="spicyhof-footer-tagline">
					<span>Shop Smart &bull; Live Better</span>
				</div>

				<div class="spicyhof-footer-payments" aria-label="Accepted payment methods">
					<!-- VISA Badge -->
					<span class="spicyhof-pay-badge" title="Visa">
						<svg viewBox="0 0 54 28" xmlns="http://www.w3.org/2000/svg">
							<text x="27" y="19" text-anchor="middle" fill="#1434CB" font-family="Arial, sans-serif" font-weight="900" font-style="italic" font-size="14" letter-spacing="0.5">VISA</text>
						</svg>
					</span>
					<!-- Mastercard Badge -->
					<span class="spicyhof-pay-badge" title="Mastercard">
						<svg viewBox="0 0 54 28" xmlns="http://www.w3.org/2000/svg">
							<circle cx="21.5" cy="14" r="8.2" fill="#EB001B"/>
							<circle cx="32.5" cy="14" r="8.2" fill="#F79E1B" fill-opacity="0.9"/>
						</svg>
					</span>
					<!-- TWINT Badge -->
					<span class="spicyhof-pay-badge spicyhof-pay-twint" title="TWINT">
						<svg viewBox="0 0 76 28" xmlns="http://www.w3.org/2000/svg">
							<rect x="6" y="7" width="14" height="14" rx="3.5" fill="#111827"/>
							<path d="M9.5 14C9.5 11.8 11.2 10.5 13 10.5C14.8 10.5 16.5 11.8 16.5 14C16.5 16.2 14.8 17.5 13 17.5C11.2 17.5 9.5 16.2 9.5 14Z" stroke="#FFFFFF" stroke-width="1.6" fill="none"/>
							<text x="47" y="18" text-anchor="middle" fill="#111827" font-family="Arial, sans-serif" font-weight="800" font-size="11.5" letter-spacing="0.3">TWINT</text>
						</svg>
					</span>
					<!-- PayPal Badge -->
					<span class="spicyhof-pay-badge spicyhof-pay-paypal" title="PayPal">
						<svg viewBox="0 0 76 28" xmlns="http://www.w3.org/2000/svg">
							<path d="M12.5 8H17.2C19.6 8 20.9 9.2 20.4 11.5C19.9 14.1 18.1 15.3 15.6 15.3H14.1L13.2 20H10.2L12.5 8Z" fill="#003087"/>
							<path d="M15.2 10.5H19C20.9 10.5 22 11.5 21.6 13.5C21.2 15.7 19.6 16.7 17.5 16.7H16.2L15.4 20.8H12.9L15.2 10.5Z" fill="#0079C1" fill-opacity="0.9"/>
							<text x="48" y="17.8" text-anchor="middle" fill="#003087" font-family="Arial, sans-serif" font-weight="800" font-style="italic" font-size="11.5">Pay<tspan fill="#0079C1">Pal</tspan></text>
						</svg>
					</span>
				</div>
			</div>
		</div>
	</footer><!-- #colophon -->
</div><!-- #page -->

<?php wp_footer(); ?>

<div id="back-to-top">
	<a href="javascript:void(0)"><i class="fa fa-angle-up"></i></a>
</div>
<!-- #back-to-top -->

</body>
</html>
