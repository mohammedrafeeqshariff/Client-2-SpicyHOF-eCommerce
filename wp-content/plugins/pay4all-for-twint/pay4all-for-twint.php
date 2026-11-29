<?php
/**
 * Plugin Name: Pay4All for TWINT
 * Description: Add the TWINT payment gateway to Pay4All Shop for free. Using TWINT for WooCommerce requires a Pay4All account and an active subscription at pay4all.net.
 * Version:     1.5.2
 * Author:      Pay4All
 * Author URI:  https://pay4all.net/
 * Text Domain: pay4all-for-twint
 * Domain Path: /localization
 * Requires at least: 5.9
 * Requires PHP: 7.4
 * Tested up to: 7.1
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use Twnt4All\Bootstrap;

require_once __DIR__ . '/src/Bootstrap.php';

new Bootstrap();
