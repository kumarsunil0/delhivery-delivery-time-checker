<?php
/**
 * Uninstall cleanup for Delhivery Delivery Time Checker.
 *
 * @package Delhivery_Delivery_Time_Checker
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ddtc_settings' );
delete_option( 'ddtc_cache_version' );

global $wpdb;
// Clean up plugin transients from the options table when no external object cache is used.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_ddtc_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_ddtc_' ) . '%'
	)
);
