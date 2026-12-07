<?php
/**
 * Delhivery API client and delivery time calculator.
 *
 * @package Delhivery_Delivery_Time_Checker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queries Delhivery Express APIs and computes estimated delivery timelines.
 */
class DDTC_API {

	/**
	 * Production base URL.
	 */
	const PROD_BASE_URL = 'https://track.delhivery.com';

	/**
	 * Staging base URL.
	 */
	const STAGING_BASE_URL = 'https://staging-express.delhivery.com';

	/**
	 * Request timeout in seconds.
	 */
	const REQUEST_TIMEOUT = 10;

	/**
	 * Get base URL for the configured environment.
	 *
	 * @param string $environment 'production' or 'staging'.
	 * @return string
	 */
	public static function get_base_url( $environment = 'production' ) {
		return ( 'staging' === $environment ) ? self::STAGING_BASE_URL : self::PROD_BASE_URL;
	}

	/**
	 * Clear all cached API lookups by bumping the cache generation counter.
	 */
	public static function clear_cache() {
		$ver = (int) get_option( 'ddtc_cache_version', 1 );
		update_option( 'ddtc_cache_version', $ver + 1, false );
	}

	/**
	 * Build a transient cache key scoped to the current cache generation.
	 *
	 * @param string $suffix Cache key suffix.
	 * @return string
	 */
	private static function get_cache_key( $suffix ) {
		$ver = (int) get_option( 'ddtc_cache_version', 1 );
		return 'ddtc_v' . $ver . '_' . md5( $suffix );
	}

	/**
	 * Check serviceability and estimate delivery time between origin and destination pincodes.
	 *
	 * @param string               $destination_pin 6-digit destination pincode.
	 * @param string|null          $origin_pin      Optional 6-digit origin pincode override.
	 * @param string|null          $mode            Optional mode ('E' for Express, 'S' for Surface).
	 * @param array<string, mixed> $override_config Optional settings override for admin testing.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function check_delivery( $destination_pin, $origin_pin = null, $mode = null, $override_config = array() ) {
		$settings = wp_parse_args( $override_config, DDTC_Settings::get_all() );

		$dest = DDTC_Settings::sanitize_pincode( $destination_pin );
		if ( empty( $dest ) ) {
			return new WP_Error(
				'ddtc_invalid_pincode',
				__( 'Please enter a valid 6-digit Indian pincode.', 'delhivery-delivery-time-checker' )
			);
		}

		$origin = ! empty( $origin_pin ) ? DDTC_Settings::sanitize_pincode( $origin_pin ) : $settings['origin_pincode'];
		if ( empty( $origin ) ) {
			return new WP_Error(
				'ddtc_missing_origin',
				__( 'Origin pincode is not configured. Please set your dispatch pincode in Settings > Delhivery Delivery Time.', 'delhivery-delivery-time-checker' )
			);
		}

		$shipping_mode = ! empty( $mode ) ? strtoupper( $mode ) : $settings['shipping_mode'];
		if ( ! in_array( $shipping_mode, array( 'E', 'S' ), true ) ) {
			$shipping_mode = 'E';
		}

		if ( empty( $settings['api_token'] ) ) {
			return new WP_Error(
				'ddtc_missing_token',
				__( 'Delhivery API token is not configured. Please add your API token in Settings > Delhivery Delivery Time.', 'delhivery-delivery-time-checker' )
			);
		}

		$ttl_hours = (int) $settings['cache_ttl_hours'];
		$cache_key = self::get_cache_key(
			implode(
				'|',
				array(
					$settings['environment'],
					$origin,
					$dest,
					$shipping_mode,
					(int) $settings['package_weight_grams'],
					(int) $settings['use_expected_tat_api'],
					(int) $settings['use_invoice_zone_api'],
				)
			)
		);

		$api_data = false;
		if ( $ttl_hours > 0 ) {
			$api_data = get_transient( $cache_key );
		}

		if ( false === $api_data || ! is_array( $api_data ) ) {
			$api_data = self::fetch_delhivery_data( $origin, $dest, $shipping_mode, $settings );
			if ( is_wp_error( $api_data ) ) {
				return $api_data;
			}

			if ( $ttl_hours > 0 ) {
				set_transient( $cache_key, $api_data, $ttl_hours * HOUR_IN_SECONDS );
			}
		}

		return self::build_delivery_estimate( $api_data, $origin, $dest, $shipping_mode, $settings );
	}

	/**
	 * Fetch serviceability, optional expected TAT, and optional zone/charges from Delhivery API.
	 *
	 * @param string               $origin        Origin pincode.
	 * @param string               $dest          Destination pincode.
	 * @param string               $shipping_mode 'E' or 'S'.
	 * @param array<string, mixed> $settings      Plugin settings.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function fetch_delhivery_data( $origin, $dest, $shipping_mode, $settings ) {
		$serviceability = self::request_pincode_serviceability( $dest, $settings );
		if ( is_wp_error( $serviceability ) ) {
			return $serviceability;
		}

		$result = array(
			'serviceability' => $serviceability,
			'tat_api'        => null,
			'invoice_api'    => null,
			'origin_info'    => null,
		);

		if ( empty( $serviceability['serviceable'] ) ) {
			return $result;
		}

		// Layer 1: Optional Delhivery One Expected TAT API.
		if ( ! empty( $settings['use_expected_tat_api'] ) ) {
			$tat_response = self::request_expected_tat( $origin, $dest, $shipping_mode, $settings );
			if ( ! is_wp_error( $tat_response ) && ! empty( $tat_response['has_tat'] ) ) {
				$result['tat_api'] = $tat_response;
				if ( empty( $settings['show_shipping_estimate'] ) ) {
					return $result;
				}
			}
		}

		// Layer 2: Official Delhivery Invoice/Shipping Charge API (returns shipping zone A-E).
		if ( ! empty( $settings['use_invoice_zone_api'] ) ) {
			$invoice_response = self::request_invoice_charges( $origin, $dest, $shipping_mode, $settings );
			if ( ! is_wp_error( $invoice_response ) ) {
				$result['invoice_api'] = $invoice_response;
			}
		}

		// Fetch origin pincode metadata for fallback zone estimation if needed.
		if ( empty( $result['tat_api'] ) && empty( $result['invoice_api']['zone'] ) ) {
			$origin_serviceability = self::request_pincode_serviceability( $origin, $settings );
			if ( ! is_wp_error( $origin_serviceability ) ) {
				$result['origin_info'] = $origin_serviceability;
			}
		}

		return $result;
	}

	/**
	 * Query Delhivery Pin-code Serviceability API (/c/api/pin-codes/json/).
	 *
	 * @param string               $pincode  6-digit pincode.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function request_pincode_serviceability( $pincode, $settings ) {
		$url = add_query_arg(
			array(
				'filter_codes' => $pincode,
			),
			self::get_base_url( $settings['environment'] ) . '/c/api/pin-codes/json/'
		);

		$response = self::remote_get_json( $url, $settings['api_token'] );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['delivery_codes'] ) || ! is_array( $response['delivery_codes'] ) ) {
			return array(
				'serviceable' => false,
				'pin'         => $pincode,
				'remarks'     => '',
			);
		}

		$first       = $response['delivery_codes'][0];
		$postal_code = isset( $first['postal_code'] ) && is_array( $first['postal_code'] ) ? $first['postal_code'] : array();
		$remarks     = isset( $postal_code['remarks'] ) ? trim( (string) $postal_code['remarks'] ) : '';

		// Delhivery marks non-serviceable/embargoed pins either via empty delivery_codes or NSZ remarks.
		$is_nsz = ( false !== stripos( $remarks, 'NSZ' ) || false !== stripos( $remarks, 'Non-Serviceable' ) );

		$prepaid = isset( $postal_code['pre_paid'] ) ? strtoupper( (string) $postal_code['pre_paid'] ) : 'N';
		$cod_raw = isset( $postal_code['cod'] ) ? $postal_code['cod'] : ( isset( $postal_code['cash'] ) ? $postal_code['cash'] : 'N' );
		$cod     = strtoupper( (string) $cod_raw );
		$pickup  = isset( $postal_code['pickup'] ) ? strtoupper( (string) $postal_code['pickup'] ) : 'N';
		$is_oda  = isset( $postal_code['is_oda'] ) ? strtoupper( (string) $postal_code['is_oda'] ) : 'N';

		$serviceable = ! $is_nsz && ( 'Y' === $prepaid || 'Y' === $cod );

		return array(
			'serviceable'  => $serviceable,
			'pin'          => isset( $postal_code['pin'] ) ? (string) $postal_code['pin'] : $pincode,
			'district'     => isset( $postal_code['district'] ) ? (string) $postal_code['district'] : '',
			'state_code'   => isset( $postal_code['state_code'] ) ? strtoupper( (string) $postal_code['state_code'] ) : '',
			'country_code' => isset( $postal_code['country_code'] ) ? (string) $postal_code['country_code'] : 'IN',
			'prepaid'      => ( 'Y' === $prepaid ),
			'cod'          => ( 'Y' === $cod ),
			'pickup'       => ( 'Y' === $pickup ),
			'is_oda'       => ( 'Y' === $is_oda ),
			'sort_code'    => isset( $postal_code['sort_code'] ) ? (string) $postal_code['sort_code'] : '',
			'remarks'      => $remarks,
		);
	}

	/**
	 * Optionally query Delhivery Expected TAT endpoint (/api/dc/expected_tat).
	 *
	 * Supported on Delhivery One accounts where Expected TAT is provisioned.
	 *
	 * @param string               $origin        Origin pincode.
	 * @param string               $dest          Destination pincode.
	 * @param string               $shipping_mode 'E' or 'S'.
	 * @param array<string, mixed> $settings      Plugin settings.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function request_expected_tat( $origin, $dest, $shipping_mode, $settings ) {
		$pickup_dt = wp_date( 'Y-m-d H:i' );
		$url       = add_query_arg(
			array(
				'origin_pin'           => $origin,
				'destination_pin'      => $dest,
				'mot'                  => $shipping_mode,
				'pdt'                  => 'B2C',
				'expected_pickup_date' => $pickup_dt,
			),
			self::get_base_url( $settings['environment'] ) . '/api/dc/expected_tat'
		);

		$response = self::remote_get_json( $url, $settings['api_token'] );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$payload = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;

		$tat_days = null;
		foreach ( array( 'tat', 'expected_tat', 'transit_days' ) as $tat_key ) {
			if ( isset( $payload[ $tat_key ] ) && is_numeric( $payload[ $tat_key ] ) ) {
				$tat_days = (int) ceil( (float) $payload[ $tat_key ] );
				break;
			}
		}

		$edd_raw = '';
		foreach ( array( 'expected_delivery_date', 'estimated_date', 'edd' ) as $edd_key ) {
			if ( ! empty( $payload[ $edd_key ] ) && is_string( $payload[ $edd_key ] ) ) {
				$edd_raw = $payload[ $edd_key ];
				break;
			}
		}

		if ( null === $tat_days && ! empty( $edd_raw ) ) {
			try {
				$tz       = wp_timezone();
				$today    = new DateTimeImmutable( 'today', $tz );
				$edd_date = new DateTimeImmutable( $edd_raw, $tz );
				$diff     = (int) $today->diff( $edd_date )->format( '%r%a' );
				if ( $diff >= 0 ) {
					$tat_days = max( 1, $diff );
				}
			} catch ( Exception $e ) {
				$tat_days = null;
			}
		}

		if ( null === $tat_days ) {
			return array( 'has_tat' => false );
		}

		return array(
			'has_tat' => true,
			'tat'     => $tat_days,
			'edd'     => $edd_raw,
		);
	}

	/**
	 * Query Delhivery Invoice / Shipping Charge API (/api/kinko/v1/invoice/charges/.json).
	 *
	 * @param string               $origin        Origin pincode.
	 * @param string               $dest          Destination pincode.
	 * @param string               $shipping_mode 'E' or 'S'.
	 * @param array<string, mixed> $settings      Plugin settings.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function request_invoice_charges( $origin, $dest, $shipping_mode, $settings ) {
		$url = add_query_arg(
			array(
				'md'    => $shipping_mode,
				'cgm'   => max( 50, (int) $settings['package_weight_grams'] ),
				'o_pin' => $origin,
				'd_pin' => $dest,
				'ss'    => 'Delivered',
			),
			self::get_base_url( $settings['environment'] ) . '/api/kinko/v1/invoice/charges/.json'
		);

		$response = self::remote_get_json( $url, $settings['api_token'] );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$item = isset( $response[0] ) && is_array( $response[0] ) ? $response[0] : ( is_array( $response ) ? $response : array() );
		if ( empty( $item ) ) {
			return array();
		}

		$zone_raw = isset( $item['zone'] ) ? strtoupper( trim( (string) $item['zone'] ) ) : '';
		$zone     = '';
		if ( preg_match( '/^([A-E])/', $zone_raw, $matches ) ) {
			$zone = $matches[1];
		}

		return array(
			'zone'         => $zone,
			'zone_raw'     => $zone_raw,
			'total_amount' => isset( $item['total_amount'] ) ? (float) $item['total_amount'] : null,
			'gross_amount' => isset( $item['gross_amount'] ) ? (float) $item['gross_amount'] : null,
		);
	}

	/**
	 * Execute an authenticated HTTP GET request to Delhivery and decode JSON.
	 *
	 * @param string $url       Full request URL.
	 * @param string $api_token Delhivery API token.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function remote_get_json( $url, $api_token ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => self::REQUEST_TIMEOUT,
				'headers' => array(
					'Authorization' => 'Token ' . $api_token,
					'Accept'        => 'application/json',
					'Content-Type'  => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'ddtc_network_error',
				__( 'Unable to connect to Delhivery API right now. Please try again in a moment.', 'delhivery-delivery-time-checker' )
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );

		if ( 401 === $status_code || 403 === $status_code ) {
			return new WP_Error(
				'ddtc_auth_error',
				__( 'Delhivery API authentication failed. Please check your API token and environment (Production/Staging).', 'delhivery-delivery-time-checker' )
			);
		}

		if ( 429 === $status_code ) {
			return new WP_Error(
				'ddtc_rate_limit',
				__( 'Delhivery API rate limit reached. Please retry after a short pause.', 'delhivery-delivery-time-checker' )
			);
		}

		if ( $status_code < 200 || $status_code >= 300 ) {
			return new WP_Error(
				'ddtc_http_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Delhivery API returned unexpected status code (%d).', 'delhivery-delivery-time-checker' ),
					$status_code
				)
			);
		}

		$decoded = json_decode( $body, true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error(
				'ddtc_invalid_json',
				__( 'Received an invalid response from Delhivery API.', 'delhivery-delivery-time-checker' )
			);
		}

		return $decoded;
	}

	/**
	 * Build the customer-facing delivery estimate payload from API data and settings.
	 *
	 * @param array<string, mixed> $api_data      Cached or live API response bundle.
	 * @param string               $origin        Origin pincode.
	 * @param string               $dest          Destination pincode.
	 * @param string               $shipping_mode 'E' or 'S'.
	 * @param array<string, mixed> $settings      Plugin settings.
	 * @return array<string, mixed>
	 */
	private static function build_delivery_estimate( $api_data, $origin, $dest, $shipping_mode, $settings ) {
		$service = $api_data['serviceability'];

		if ( empty( $service['serviceable'] ) ) {
			return array(
				'serviceable'         => false,
				'origin_pincode'      => $origin,
				'destination_pincode' => $dest,
				'mode'                => ( 'S' === $shipping_mode ) ? 'Surface' : 'Express',
				'message'             => sprintf(
					/* translators: %s: destination pincode */
					__( 'Sorry, Delhivery delivery is currently not serviceable for pincode %s.', 'delhivery-delivery-time-checker' ),
					$dest
				),
			);
		}

		$mode_slug   = ( 'S' === $shipping_mode ) ? 'surface' : 'express';
		$mode_label  = ( 'S' === $shipping_mode ) ? __( 'Surface', 'delhivery-delivery-time-checker' ) : __( 'Express', 'delhivery-delivery-time-checker' );
		$zone        = null;
		$source      = 'delhivery_region_estimate';
		$transit_min = 0;
		$transit_max = 0;

		if ( ! empty( $api_data['tat_api']['has_tat'] ) && ! empty( $api_data['tat_api']['tat'] ) ) {
			$tat_days    = max( 1, (int) $api_data['tat_api']['tat'] );
			$transit_min = $tat_days;
			$transit_max = $tat_days + 1;
			$source      = 'delhivery_tat_api';
		} else {
			if ( ! empty( $api_data['invoice_api']['zone'] ) ) {
				$zone   = $api_data['invoice_api']['zone'];
				$source = 'delhivery_zone_estimate';
			} else {
				$zone   = self::infer_zone_from_serviceability( $origin, $dest, $service, $api_data['origin_info'] );
				$source = 'delhivery_region_estimate';
			}

			$zone_lower  = strtolower( $zone );
			$transit_min = (int) $settings[ "zone_{$zone_lower}_{$mode_slug}_min" ];
			$transit_max = (int) $settings[ "zone_{$zone_lower}_{$mode_slug}_max" ];
		}

		if ( ! empty( $service['is_oda'] ) ) {
			$oda_extra    = (int) $settings['oda_extra_days'];
			$transit_min += $oda_extra;
			$transit_max += $oda_extra;
		}

		$dispatch_days = (int) $settings['dispatch_buffer_days'];
		$current_hour  = (int) wp_date( 'G' );
		$cutoff_hour   = (int) $settings['cutoff_hour'];
		$cutoff_extra  = ( $current_hour >= $cutoff_hour ) ? 1 : 0;

		$total_min_days = max( 1, $transit_min + $dispatch_days + $cutoff_extra );
		$total_max_days = max( $total_min_days, $transit_max + $dispatch_days + $cutoff_extra );

		$exclude_sundays = ! empty( $settings['exclude_sundays'] );
		$min_date        = self::add_delivery_days( $total_min_days, $exclude_sundays );
		$max_date        = self::add_delivery_days( $total_max_days, $exclude_sundays );

		$location_parts = array_filter(
			array(
				$service['district'],
				$service['state_code'],
			)
		);
		$location_label = implode( ', ', $location_parts );

		$shipping_charge = null;
		if ( ! empty( $settings['show_shipping_estimate'] ) && isset( $api_data['invoice_api']['total_amount'] ) && null !== $api_data['invoice_api']['total_amount'] ) {
			$shipping_charge = round( (float) $api_data['invoice_api']['total_amount'], 2 );
		}

		return array(
			'serviceable'         => true,
			'origin_pincode'      => $origin,
			'destination_pincode' => $dest,
			'location'            => $location_label,
			'district'            => $service['district'],
			'state_code'          => $service['state_code'],
			'prepaid'             => (bool) $service['prepaid'],
			'cod'                 => (bool) $service['cod'],
			'is_oda'              => (bool) $service['is_oda'],
			'mode'                => $mode_label,
			'mode_code'           => $shipping_mode,
			'zone'                => $zone,
			'min_days'            => $total_min_days,
			'max_days'            => $total_max_days,
			'estimated_date_min'  => wp_date( 'D, j M Y', $min_date->getTimestamp() ),
			'estimated_date_max'  => wp_date( 'D, j M Y', $max_date->getTimestamp() ),
			'delivery_range_text' => ( $total_min_days === $total_max_days )
				? sprintf(
					/* translators: %d: number of days */
					_n( '%d day', '%d days', $total_min_days, 'delhivery-delivery-time-checker' ),
					$total_min_days
				)
				: sprintf(
					/* translators: 1: minimum days, 2: maximum days */
					__( '%1$d–%2$d days', 'delhivery-delivery-time-checker' ),
					$total_min_days,
					$total_max_days
				),
			'date_range_text'     => ( $min_date->format( 'Y-m-d' ) === $max_date->format( 'Y-m-d' ) )
				? wp_date( 'D, j M Y', $min_date->getTimestamp() )
				: sprintf(
					/* translators: 1: earliest date, 2: latest date */
					__( '%1$s – %2$s', 'delhivery-delivery-time-checker' ),
					wp_date( 'D, j M', $min_date->getTimestamp() ),
					wp_date( 'D, j M Y', $max_date->getTimestamp() )
				),
			'shipping_estimate'   => $shipping_charge,
			'source'              => $source,
		);
	}

	/**
	 * Infer Delhivery zone (A-E) when Invoice/TAT API is unavailable.
	 *
	 * - Zone A: Same pincode / 3-digit postal prefix / same district
	 * - Zone B: Same state or 2-digit postal region prefix
	 * - Zone C: Major metro hub states
	 * - Zone E: North-East, J&K, Ladakh, and Island territories
	 * - Zone D: Rest of India
	 *
	 * @param string                    $origin      Origin pincode.
	 * @param string                    $dest        Destination pincode.
	 * @param array<string, mixed>      $dest_info   Destination serviceability metadata.
	 * @param array<string, mixed>|null $origin_info Optional origin serviceability metadata.
	 * @return string Zone letter A-E.
	 */
	private static function infer_zone_from_serviceability( $origin, $dest, $dest_info, $origin_info = null ) {
		if ( $origin === $dest ) {
			return 'A';
		}

		$origin_state    = ! empty( $origin_info['state_code'] ) ? strtoupper( $origin_info['state_code'] ) : '';
		$origin_district = ! empty( $origin_info['district'] ) ? strtolower( $origin_info['district'] ) : '';

		$dest_state    = ! empty( $dest_info['state_code'] ) ? strtoupper( $dest_info['state_code'] ) : '';
		$dest_district = ! empty( $dest_info['district'] ) ? strtolower( $dest_info['district'] ) : '';

		// Same 3-digit postal sorting prefix or same district -> Local (Zone A).
		if ( substr( $origin, 0, 3 ) === substr( $dest, 0, 3 ) || ( ! empty( $origin_district ) && $origin_district === $dest_district ) ) {
			return 'A';
		}

		$special_states = array( 'JK', 'LA', 'AS', 'AR', 'MN', 'ML', 'MZ', 'NL', 'SK', 'TR', 'AN', 'LD' );
		if ( in_array( $dest_state, $special_states, true ) ) {
			return 'E';
		}

		if ( ! empty( $origin_state ) && $origin_state === $dest_state ) {
			return 'B';
		}
		if ( substr( $origin, 0, 2 ) === substr( $dest, 0, 2 ) ) {
			return 'B';
		}

		$metro_states = array( 'MH', 'KA', 'TN', 'TG', 'TS', 'WB', 'GJ', 'DL' );
		if ( in_array( $dest_state, $metro_states, true ) ) {
			return 'C';
		}

		return 'D';
	}

	/**
	 * Add delivery days from today, optionally skipping Sundays.
	 *
	 * @param int  $days            Number of transit/dispatch days.
	 * @param bool $exclude_sundays Whether to skip Sundays when counting days.
	 * @return DateTimeImmutable
	 */
	private static function add_delivery_days( $days, $exclude_sundays = true ) {
		$tz   = wp_timezone();
		$date = new DateTimeImmutable( 'now', $tz );

		$added = 0;
		$guard = 0;
		while ( $added < $days && $guard < 90 ) {
			$date = $date->modify( '+1 day' );
			++$guard;
			if ( $exclude_sundays && '0' === $date->format( 'w' ) ) {
				continue;
			}
			++$added;
		}

		return $date;
	}
}
