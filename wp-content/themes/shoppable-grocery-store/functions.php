<?php
/**
 * Theme functions and definitions
 *
 * @package Shoppable Grocery Store 1.0.0
 */

require get_stylesheet_directory() . '/inc/customizer/customizer.php';
require get_stylesheet_directory() . '/inc/customizer/loader.php';

if ( ! function_exists( 'shoppable_grocery_store_enqueue_styles' ) ) :
	/**
	 * @since Shoppable Grocery Store 1.0.0
	 */
	function shoppable_grocery_store_enqueue_styles() {
        require_once get_theme_file_path ( 'inc/wptt-webfont-loader.php');

		wp_enqueue_style( 'shoppable-grocery-store-style-parent', get_template_directory_uri() . '/style.css',
			array(
				'bootstrap',
				'slick',
				'slicknav',
				'slick-theme',
				'fontawesome',
				'hello-shoppable-blocks',
				'hello-shoppable-google-font'
				)
		);
//review check
	    wp_enqueue_style(
            'shoppable-grocery-store-google-fonts',
            wptt_get_webfont_url( "https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Jost:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap" ),
            false
        );

        $footer_css_path = get_stylesheet_directory() . '/assets/css/spicyhof-footer.css';
        $footer_css_ver  = file_exists( $footer_css_path ) ? filemtime( $footer_css_path ) : '1.0.0';
        wp_enqueue_style(
            'spicyhof-footer-style',
            get_stylesheet_directory_uri() . '/assets/css/spicyhof-footer.css',
            array( 'shoppable-grocery-store-style-parent' ),
            $footer_css_ver
        );


	}

endif;
add_action( 'wp_enqueue_scripts', 'shoppable_grocery_store_enqueue_styles', 10 );


//Stop WooCommerce redirect on activation
add_filter( 'woocommerce_enable_setup_wizard', '__return_false' );

/**
* Get pages by post id.
* 
* @since Shoppable Grocery Store 1.0.0
* @return array.
*/
function shoppable_grocery_store_get_pages(){
    $page_array = get_pages();
    $pages_list = array();
    foreach ( $page_array as $key => $value ){
        $page_id = absint( $value->ID );
        $pages_list[ $page_id ] = $value->post_title;
    }
    return $pages_list;
}

/**
* Get woocommerce product categories.
* 
* @since Shoppable Grocery Store 1.0.0
* @uses get_categories()
* @return array
*/
function shoppable_grocery_store_get_product_categories(){

    $categories = get_categories( 'taxonomy=product_cat' );

    if( empty($categories) || !is_array( $categories ) ){
        return array();
    }

    $data = array();
    foreach ( $categories as $key => $value) {
        $cat_ID = absint( $value->cat_ID );
        $data[$cat_ID] =  esc_html( $value->name );
    }
    return $data;

}



add_theme_support( "title-tag" );
add_theme_support( 'automatic-feed-links' );

if ( ! function_exists( 'hello_shoppable_my_account' ) ) {
	/**
	 * Render header account action linking guests directly to Login / Register page.
	 */
	function hello_shoppable_my_account() {
		$myaccount_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/my-account/' );
		$is_logged_in  = is_user_logged_in();
		$label         = $is_logged_in ? __( 'My Account', 'shoppable-grocery-store' ) : __( 'Login / Register', 'shoppable-grocery-store' );
		?>
		<div class="header-my-account">
			<div class="header-login">
				<a id="defaultlogin" href="<?php echo esc_url( $myaccount_url ); ?>" data-tooltip="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
					<span class="header-svg-icon">
						<svg version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px"
							 width="25px" height="25px" viewBox="0 0 25 25" enable-background="new 0 0 25 25" xml:space="preserve">
							<path fill="#313131" d="M23.762,23.039c-0.703-4.359-3.769-7.773-7.771-9.053c1.963-1.255,3.27-3.449,3.27-5.947
							c0-3.893-3.167-7.06-7.06-7.06s-7.06,3.167-7.06,7.06c0,2.58,1.395,4.834,3.466,6.066c-3.822,1.367-6.721,4.708-7.402,8.934
							l-0.158,0.982h22.874L23.762,23.039z M6.836,8.039c0-2.959,2.407-5.366,5.366-5.366s5.366,2.407,5.366,5.366
							s-2.407,5.366-5.366,5.366S6.836,10.998,6.836,8.039z M3.088,22.326c1.128-4.227,4.933-7.201,9.396-7.201s8.268,2.973,9.396,7.201
							H3.088z"/>
						</svg>
					</span>
					<span class="info-tooltip">
						<?php echo esc_html( $label ); ?>
					</span>
				</a>
			</div>
		</div>
		<?php
	}
}