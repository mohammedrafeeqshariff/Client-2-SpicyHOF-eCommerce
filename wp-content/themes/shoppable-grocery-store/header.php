<?php
/**
 * The header for our theme (Child theme override for top announcement bar only)
 *
 * @package Shoppable Grocery Store
 */

$leaf_img_uri = get_stylesheet_directory_uri() . '/assets/images';
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="profile" href="https://gmpg.org/xfn/11">

	<?php wp_head(); ?>
</head>

<body <?php body_class(); ?>>
<?php do_action( 'wp_body_open' ); ?>

<?php if( get_theme_mod( 'preloader', true )): ?>
	<div id="site-preloader">
		<div class="preloader-content">
			<?php
				$src = '';
				if( get_theme_mod( 'preloader_animation', 'animation_one' ) == 'animation_one' ){
					$src = get_template_directory_uri() . '/assets/images/preloader1.gif';
				}elseif( get_theme_mod( 'preloader_animation', 'animation_one' ) == 'animation_two' ){
					$src = get_template_directory_uri() . '/assets/images/preloader2.gif';
				}elseif( get_theme_mod( 'preloader_animation', 'animation_one' ) == 'animation_three' ){
					$src = get_template_directory_uri() . '/assets/images/preloader3.gif';
				}elseif( get_theme_mod( 'preloader_animation', 'animation_one' ) == 'animation_four' ){
					$src = get_template_directory_uri() . '/assets/images/preloader4.gif';
				}elseif( get_theme_mod( 'preloader_animation', 'animation_one' ) == 'animation_five' ){
					$src = get_template_directory_uri() . '/assets/images/preloader5.gif';
				}elseif( get_theme_mod( 'preloader_animation', 'animation_one' ) == 'animation_six' ){
					$src = get_template_directory_uri() . '/assets/images/preloader6.gif';
				}elseif( get_theme_mod( 'preloader_animation', 'animation_one' ) == 'animation_seven' ){
					$src = get_template_directory_uri() . '/assets/images/preloader7.gif';
				}elseif( get_theme_mod( 'preloader_animation', 'animation_one' ) == 'animation_eight' ){
					$src = get_template_directory_uri() . '/assets/images/preloader8.gif';
				}elseif( get_theme_mod( 'preloader_animation', 'animation_one' ) == 'animation_nine' ){
					$src = get_template_directory_uri() . '/assets/images/preloader9.gif';
				}elseif( get_theme_mod( 'preloader_animation', 'animation_one' ) == 'animation_ten' ){
					$src = get_template_directory_uri() . '/assets/images/preloader10.gif';
				}elseif( get_theme_mod( 'preloader_animation', 'animation_one' ) == 'animation_site_logo' ){
					$src = hello_shoppable_get_custom_logo_url();
				}elseif( get_theme_mod( 'preloader_animation', 'animation_one' ) == 'animation_custom' ){
					$src = hello_shoppable_preloader_custom_image();
				}

				echo apply_filters( 'hello_shoppable_preloader', '<img src="'. esc_url( $src ) .'" alt="">'); //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>
	</div>
<?php endif; ?>

<div id="page" class="site">
	<a class="skip-link screen-reader-text" href="#content"><?php esc_html_e( 'Skip to content', 'hello-shoppable' ); ?></a>

	<?php
	if( get_theme_mod( 'sticky_notification_bar', false ) ){
		$sticky_class = 'sticky';
	}else {
		$sticky_class = '';
	}

	if( get_theme_mod( 'enable_notification_bar', false ) ) {
		?>
		<div id="spicyhof-promo-bar" class="notification-bar mobile-sticky spicyhof-promo-bar <?php echo esc_html( $sticky_class ); ?>">
			<img class="spicyhof-promo-leaf spicyhof-promo-leaf-left" src="<?php echo esc_url( $leaf_img_uri . '/spicyhof-leaf-2.png' ); ?>" alt="" aria-hidden="true" decoding="async" />
			<img class="spicyhof-promo-leaf spicyhof-promo-leaf-right" src="<?php echo esc_url( $leaf_img_uri . '/spicyhof-leaf.png' ); ?>" alt="" aria-hidden="true" decoding="async" />

			<div class="container">
				<div class="notification-wrap spicyhof-promo-wrap">
					<span class="spicyhof-promo-megaphone" aria-hidden="true">
						<svg viewBox="0 0 36 32" fill="none" xmlns="http://www.w3.org/2000/svg">
							<path d="M27.5 4.2C28.3 3.7 29.3 4.3 29.3 5.2V22.8C29.3 23.7 28.3 24.3 27.5 23.8L13.5 17.2H8C6.6 17.2 5.5 16.1 5.5 14.7V13.3C5.5 11.9 6.6 10.8 8 10.8H13.5L27.5 4.2Z" fill="#DF1E32"/>
							<path d="M13.5 10.8L27.5 4.2C28.3 3.7 29.3 4.3 29.3 5.2V14H13.5V10.8Z" fill="#EF3B4D"/>
							<path d="M9.5 17.2L11.6 25.5C11.9 26.5 12.9 27 13.9 26.7C14.8 26.4 15.3 25.4 15 24.5L13.1 17.2H9.5Z" fill="#B80D1F"/>
							<path d="M31.8 10.2L34 8.5M32.2 14H35M31.8 17.8L34 19.5" stroke="#DF1E32" stroke-width="2" stroke-linecap="round"/>
						</svg>
					</span>

					<span class="spicyhof-promo-dear">Dear customers...</span>

					<span class="spicyhof-promo-sparkle" aria-hidden="true">&#10023;&#729;&#8901;</span>
					<!-- <span>Dear Customers, Exclusive New Products & Offers, Including Indian Cuisine with free delivery across Basel region on orders above 75CHF!</span> -->
					<span class="spicyhof-promo-offer">Get</span>
					<span class="spicyhof-promo-badge">Free Delivery</span>
					<!-- <span class="spicyhof-promo-offer">across Basel region</span> -->
					<span class="spicyhof-promo-offer">on orders above</span>
					<span class="spicyhof-promo-dear">75 CHF</span>

					<span class="spicyhof-promo-sparkle" aria-hidden="true">&#8901;&#729;&#10023;</span>

					<a href="<?php echo esc_url( home_url( '/shop/' ) ); ?>" class="spicyhof-promo-cta">
						Shop Now <span aria-hidden="true">&rarr;</span>
					</a>
				</div>
			</div>

		</div>
	<?php } ?>

	<?php
	// fixed header
	if ( get_theme_mod( 'fixed_header', false ) ) {
		get_template_part( 'template-parts/header/header', 'fixed' );
	}

	if( get_theme_mod( 'header_layout', 'header_one' ) == '' || get_theme_mod( 'header_layout', 'header_one' ) == 'header_one' ){
		get_template_part( 'template-parts/header/header', 'one' );
	}elseif( get_theme_mod( 'header_layout', 'header_one' ) == 'header_two' ){
		get_template_part( 'template-parts/header/header', 'two' );
	}elseif( get_theme_mod( 'header_layout', 'header_one' ) == 'header_three' ) {
		get_template_part( 'template-parts/header/header', 'three' );
	}elseif( get_theme_mod( 'header_layout', 'header_one' ) == 'header_four' ) {
		get_template_part( 'template-parts/header/header', 'four' );
	}
	?>
