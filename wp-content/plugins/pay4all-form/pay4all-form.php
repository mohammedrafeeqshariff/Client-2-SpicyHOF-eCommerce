<?php
/**
 * Plugin Name:       Pay4All Shop
 * Description:       Create order forms with quantity rules, delivery options and order management. Compatible with Pay4All-TWINT, Pay4All-STRIPE and Pay4All-Age-Verification.
 * Version:           3.2.7
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            Pay4All
 * Author URI:        https://pay4all.net/
 * Text Domain:       pay4all-form
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'P4ALL_FORM_VERSION' ) ) {
	return;
}

define( 'P4ALL_FORM_VERSION', '3.2.6' );
define( 'P4ALL_FORM_FILE', __FILE__ );
define( 'P4ALL_FORM_PATH', plugin_dir_path( __FILE__ ) );
define( 'P4ALL_FORM_URL', plugin_dir_url( __FILE__ ) );
define( 'P4ALL_FORM_BASENAME', plugin_basename( __FILE__ ) );

spl_autoload_register( static function ( $class ) {
	$prefix = 'Pay4All\\Form\\';
	if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
		return;
	}
	$relative = substr( $class, strlen( $prefix ) );
	$file     = P4ALL_FORM_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
	if ( is_file( $file ) ) {
		require $file;
	}
} );

register_activation_hook( __FILE__, [ 'Pay4All\\Form\\Activator', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'Pay4All\\Form\\Deactivator', 'deactivate' ] );

add_action( 'plugins_loaded', static function () {
	\Pay4All\Form\Plugin::instance()->boot();
} );
