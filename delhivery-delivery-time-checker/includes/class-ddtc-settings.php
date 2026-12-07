<?php
/**
 * Plugin settings helper and defaults.
 *
 * @package Delhivery_Delivery_Time_Checker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages default values, retrieval, and sanitization for plugin settings.
 */
class DDTC_Settings {

	/**
	 * Return default plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults() {
		return array(
			'api_token'               => '',
			'environment'             => 'production',
			'origin_pincode'          => '',
			'shipping_mode'           => 'E',
			'package_weight_grams'    => 500,
			'use_expected_tat_api'    => 1,
			'use_invoice_zone_api'    => 1,
			'dispatch_buffer_days'    => 1,
			'cutoff_hour'             => 14,
			'exclude_sundays'         => 1,
			'oda_extra_days'          => 2,
			'cache_ttl_hours'         => 12,
			'show_origin_pincode'     => 0,
			'show_shipping_estimate'  => 0,
			'show_cod_status'         => 1,
			'show_prepaid_status'     => 1,
			'woo_auto_embed'          => 1,
			'woo_hook_position'       => 'woocommerce_after_add_to_cart_form',
			'widget_title'            => 'Check Delivery Time',
			'button_text'             => 'Check',
			'placeholder_text'        => 'Enter 6-digit delivery pincode',
			'zone_a_express_min'      => 1,
			'zone_a_express_max'      => 2,
			'zone_b_express_min'      => 2,
			'zone_b_express_max'      => 4,
			'zone_c_express_min'      => 3,
			'zone_c_express_max'      => 5,
			'zone_d_express_min'      => 4,
			'zone_d_express_max'      => 6,
			'zone_e_express_min'      => 6,
			'zone_e_express_max'      => 9,
			'zone_a_surface_min'      => 2,
			'zone_a_surface_max'      => 3,
			'zone_b_surface_min'      => 3,
			'zone_b_surface_max'      => 5,
			'zone_c_surface_min'      => 5,
			'zone_c_surface_max'      => 7,
			'zone_d_surface_min'      => 6,
			'zone_d_surface_max'      => 9,
			'zone_e_surface_min'      => 8,
			'zone_e_surface_max'      => 12,
		);
	}

	/**
	 * Fetch merged plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all() {
		$saved = get_option( DDTC_OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Fetch a single setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::get_all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Validate a 6-digit Indian pincode.
	 *
	 * @param string $pincode Raw pincode input.
	 * @return string Valid 6-digit pincode or empty string.
	 */
	public static function sanitize_pincode( $pincode ) {
		$digits = preg_replace( '/\D+/', '', (string) $pincode );
		if ( preg_match( '/^[1-9][0-9]{5}$/', $digits ) ) {
			return $digits;
		}

		return '';
	}

	/**
	 * Sanitize settings array submitted from the admin form.
	 *
	 * @param mixed $input Raw submitted settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $input ) {
		$defaults = self::get_defaults();
		$existing = self::get_all();
		if ( ! is_array( $input ) ) {
			return $existing;
		}

		$clean = array();

		$raw_token = isset( $input['api_token'] ) ? trim( sanitize_text_field( wp_unslash( $input['api_token'] ) ) ) : '';
		// Strip accidental "Token " prefix if the user pasted the full header value.
		$raw_token          = preg_replace( '/^Token\s+/i', '', $raw_token );
		$clean['api_token'] = $raw_token;

		$env                  = isset( $input['environment'] ) ? sanitize_key( wp_unslash( $input['environment'] ) ) : 'production';
		$clean['environment'] = in_array( $env, array( 'production', 'staging' ), true ) ? $env : 'production';

		$origin                  = isset( $input['origin_pincode'] ) ? self::sanitize_pincode( wp_unslash( $input['origin_pincode'] ) ) : '';
		$clean['origin_pincode'] = $origin;

		$mode                   = isset( $input['shipping_mode'] ) ? strtoupper( sanitize_text_field( wp_unslash( $input['shipping_mode'] ) ) ) : 'E';
		$clean['shipping_mode'] = in_array( $mode, array( 'E', 'S' ), true ) ? $mode : 'E';

		$weight                        = isset( $input['package_weight_grams'] ) ? absint( $input['package_weight_grams'] ) : $defaults['package_weight_grams'];
		$clean['package_weight_grams'] = max( 50, min( 50000, $weight ) );

		$checkboxes = array(
			'use_expected_tat_api',
			'use_invoice_zone_api',
			'exclude_sundays',
			'show_origin_pincode',
			'show_shipping_estimate',
			'show_cod_status',
			'show_prepaid_status',
			'woo_auto_embed',
		);
		foreach ( $checkboxes as $checkbox ) {
			$clean[ $checkbox ] = ! empty( $input[ $checkbox ] ) ? 1 : 0;
		}

		$clean['dispatch_buffer_days'] = min( 14, absint( isset( $input['dispatch_buffer_days'] ) ? $input['dispatch_buffer_days'] : $defaults['dispatch_buffer_days'] ) );
		$clean['cutoff_hour']          = min( 23, absint( isset( $input['cutoff_hour'] ) ? $input['cutoff_hour'] : $defaults['cutoff_hour'] ) );
		$clean['oda_extra_days']       = min( 10, absint( isset( $input['oda_extra_days'] ) ? $input['oda_extra_days'] : $defaults['oda_extra_days'] ) );
		$clean['cache_ttl_hours']      = min( 168, absint( isset( $input['cache_ttl_hours'] ) ? $input['cache_ttl_hours'] : $defaults['cache_ttl_hours'] ) );

		$allowed_hooks = array(
			'woocommerce_before_add_to_cart_form',
			'woocommerce_after_add_to_cart_form',
			'woocommerce_product_meta_start',
			'woocommerce_single_product_summary',
		);
		$hook          = isset( $input['woo_hook_position'] ) ? sanitize_key( wp_unslash( $input['woo_hook_position'] ) ) : $defaults['woo_hook_position'];
		$clean['woo_hook_position'] = in_array( $hook, $allowed_hooks, true ) ? $hook : $defaults['woo_hook_position'];

		$clean['widget_title']     = isset( $input['widget_title'] ) ? sanitize_text_field( wp_unslash( $input['widget_title'] ) ) : $defaults['widget_title'];
		$clean['button_text']      = isset( $input['button_text'] ) ? sanitize_text_field( wp_unslash( $input['button_text'] ) ) : $defaults['button_text'];
		$clean['placeholder_text'] = isset( $input['placeholder_text'] ) ? sanitize_text_field( wp_unslash( $input['placeholder_text'] ) ) : $defaults['placeholder_text'];

		if ( empty( $clean['button_text'] ) ) {
			$clean['button_text'] = $defaults['button_text'];
		}
		if ( empty( $clean['placeholder_text'] ) ) {
			$clean['placeholder_text'] = $defaults['placeholder_text'];
		}

		foreach ( array( 'a', 'b', 'c', 'd', 'e' ) as $zone ) {
			foreach ( array( 'express', 'surface' ) as $mode_slug ) {
				$min_key = "zone_{$zone}_{$mode_slug}_min";
				$max_key = "zone_{$zone}_{$mode_slug}_max";

				$min_val = isset( $input[ $min_key ] ) ? max( 1, min( 30, absint( $input[ $min_key ] ) ) ) : $defaults[ $min_key ];
				$max_val = isset( $input[ $max_key ] ) ? max( 1, min( 30, absint( $input[ $max_key ] ) ) ) : $defaults[ $max_key ];
				if ( $max_val < $min_val ) {
					$max_val = $min_val;
				}

				$clean[ $min_key ] = $min_val;
				$clean[ $max_key ] = $max_val;
			}
		}

		// Invalidate cached pincode lookups whenever settings change.
		DDTC_API::clear_cache();

		return $clean;
	}
}
