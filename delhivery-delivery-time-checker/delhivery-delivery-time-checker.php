<?php
/**
 * Plugin Name:       Delhivery Delivery Time Checker
 * Plugin URI:        https://github.com/kumarsunil0/delhivery-delivery-time-checker
 * Description:       Check pincode serviceability, COD/Prepaid availability, and estimated delivery time from your configured origin pincode to customer pincodes using the Delhivery Courier API.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            kumarsunil0
 * Author URI:        https://github.com/kumarsunil0/delhivery-delivery-time-checker
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       delhivery-delivery-time-checker
 *
 * @package Delhivery_Delivery_Time_Checker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DDTC_VERSION', '1.0.0' );
define( 'DDTC_PLUGIN_FILE', __FILE__ );
define( 'DDTC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'DDTC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'DDTC_OPTION_KEY', 'ddtc_settings' );
define( 'DDTC_GITHUB_URL', 'https://github.com/kumarsunil0/delhivery-delivery-time-checker' );

require_once DDTC_PLUGIN_DIR . 'includes/class-ddtc-settings.php';
require_once DDTC_PLUGIN_DIR . 'includes/class-ddtc-api.php';
require_once DDTC_PLUGIN_DIR . 'includes/class-ddtc-admin.php';
require_once DDTC_PLUGIN_DIR . 'includes/class-ddtc-frontend.php';

/**
 * Initialize default plugin options on activation.
 */
function ddtc_activate_plugin() {
	$existing = get_option( DDTC_OPTION_KEY, null );
	if ( null === $existing || ! is_array( $existing ) ) {
		add_option( DDTC_OPTION_KEY, DDTC_Settings::get_defaults() );
	}
}
register_activation_hook( __FILE__, 'ddtc_activate_plugin' );

/**
 * Bootstrap plugin components after WordPress plugins are loaded.
 */
function ddtc_init_plugin() {
	if ( is_admin() ) {
		DDTC_Admin::init();
	}
	DDTC_Frontend::init();
}
add_action( 'plugins_loaded', 'ddtc_init_plugin' );
