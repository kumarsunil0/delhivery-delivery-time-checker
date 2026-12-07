<?php
/**
 * Frontend Shortcode, WooCommerce Product Integration, and Public AJAX Handler.
 *
 * @package Delhivery_Delivery_Time_Checker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the customer-facing delivery checker widget and handles AJAX lookups.
 */
class DDTC_Frontend {

	/**
	 * Track whether frontend assets have been registered.
	 *
	 * @var bool
	 */
	private static $assets_registered = false;

	/**
	 * Hook frontend actions and shortcode.
	 */
	public static function init() {
		add_shortcode( 'delhivery_delivery_checker', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );

		add_action( 'wp_ajax_ddtc_check_delivery', array( __CLASS__, 'ajax_check_delivery' ) );
		add_action( 'wp_ajax_nopriv_ddtc_check_delivery', array( __CLASS__, 'ajax_check_delivery' ) );

		add_action( 'init', array( __CLASS__, 'maybe_hook_woocommerce' ) );
	}

	/**
	 * Hook into WooCommerce single product page if WooCommerce is active and auto-embed is enabled.
	 */
	public static function maybe_hook_woocommerce() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		$settings = DDTC_Settings::get_all();
		if ( empty( $settings['woo_auto_embed'] ) ) {
			return;
		}

		$hook = $settings['woo_hook_position'];
		add_action( $hook, array( __CLASS__, 'render_woocommerce_widget' ), 25 );
	}

	/**
	 * Register frontend CSS and JS assets.
	 */
	public static function register_assets() {
		if ( self::$assets_registered ) {
			return;
		}

		wp_register_style(
			'ddtc-frontend',
			DDTC_PLUGIN_URL . 'assets/css/ddtc-frontend.css',
			array(),
			DDTC_VERSION
		);

		wp_register_script(
			'ddtc-frontend',
			DDTC_PLUGIN_URL . 'assets/js/ddtc-frontend.js',
			array(),
			DDTC_VERSION,
			true
		);

		wp_localize_script(
			'ddtc-frontend',
			'ddtcFrontendConfig',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ddtc_public_nonce' ),
				'i18n'    => array(
					'invalidPin'   => __( 'Please enter a valid 6-digit pincode.', 'delhivery-delivery-time-checker' ),
					'checking'     => __( 'Checking delivery availability...', 'delhivery-delivery-time-checker' ),
					'networkError' => __( 'Unable to check delivery right now. Please try again.', 'delhivery-delivery-time-checker' ),
					'estimatedBy'  => __( 'Estimated delivery:', 'delhivery-delivery-time-checker' ),
					'shipsFrom'    => __( 'Dispatched from:', 'delhivery-delivery-time-checker' ),
					'codYes'       => __( 'COD Available', 'delhivery-delivery-time-checker' ),
					'codNo'        => __( 'COD Unavailable', 'delhivery-delivery-time-checker' ),
					'prepaidYes'   => __( 'Prepaid Available', 'delhivery-delivery-time-checker' ),
					'prepaidNo'    => __( 'Prepaid Unavailable', 'delhivery-delivery-time-checker' ),
					'odaNote'      => __( 'Extended delivery area (ODA)', 'delhivery-delivery-time-checker' ),
					'changePin'    => __( 'Change', 'delhivery-delivery-time-checker' ),
				),
			)
		);

		self::$assets_registered = true;
	}

	/**
	 * Render delivery checker on WooCommerce single product pages.
	 */
	public static function render_woocommerce_widget() {
		if ( function_exists( 'is_product' ) && ! is_product() ) {
			return;
		}

		echo self::render_widget(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Render `[delhivery_delivery_checker]` shortcode.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_shortcode( $atts = array() ) {
		$settings = DDTC_Settings::get_all();

		$atts = shortcode_atts(
			array(
				'origin'      => $settings['origin_pincode'],
				'mode'        => $settings['shipping_mode'],
				'title'       => $settings['widget_title'],
				'button_text' => $settings['button_text'],
				'placeholder' => $settings['placeholder_text'],
			),
			$atts,
			'delhivery_delivery_checker'
		);

		return self::render_widget( $atts );
	}

	/**
	 * Render the HTML markup for the delivery checker widget and enqueue assets.
	 *
	 * @param array<string, mixed> $args Optional widget overrides.
	 * @return string
	 */
	public static function render_widget( $args = array() ) {
		self::register_assets();
		wp_enqueue_style( 'ddtc-frontend' );
		wp_enqueue_script( 'ddtc-frontend' );

		$settings = DDTC_Settings::get_all();

		$origin = isset( $args['origin'] ) ? DDTC_Settings::sanitize_pincode( $args['origin'] ) : '';
		if ( empty( $origin ) ) {
			$origin = $settings['origin_pincode'];
		}

		$mode = isset( $args['mode'] ) ? strtoupper( sanitize_text_field( $args['mode'] ) ) : $settings['shipping_mode'];
		if ( ! in_array( $mode, array( 'E', 'S' ), true ) ) {
			$mode = $settings['shipping_mode'];
		}

		$title       = isset( $args['title'] ) ? sanitize_text_field( $args['title'] ) : $settings['widget_title'];
		$button_text = ! empty( $args['button_text'] ) ? sanitize_text_field( $args['button_text'] ) : $settings['button_text'];
		$placeholder = ! empty( $args['placeholder'] ) ? sanitize_text_field( $args['placeholder'] ) : $settings['placeholder_text'];
		$sig         = wp_hash( $origin . '|' . $mode );
		$input_id    = wp_unique_id( 'ddtc-pin-' );

		ob_start();
		?>
		<div class="ddtc-widget"
			data-origin="<?php echo esc_attr( $origin ); ?>"
			data-mode="<?php echo esc_attr( $mode ); ?>"
			data-sig="<?php echo esc_attr( $sig ); ?>"
			data-show-cod="<?php echo ! empty( $settings['show_cod_status'] ) ? '1' : '0'; ?>"
			data-show-prepaid="<?php echo ! empty( $settings['show_prepaid_status'] ) ? '1' : '0'; ?>">

			<?php if ( ! empty( $title ) ) : ?>
				<div class="ddtc-header">
					<span class="ddtc-icon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<rect x="1" y="3" width="15" height="13"></rect>
							<polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
							<circle cx="5.5" cy="18.5" r="2.5"></circle>
							<circle cx="18.5" cy="18.5" r="2.5"></circle>
						</svg>
					</span>
					<label class="ddtc-title" for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $title ); ?></label>
				</div>
			<?php endif; ?>

			<form class="ddtc-form" novalidate>
				<div class="ddtc-input-group">
					<input
						type="text"
						id="<?php echo esc_attr( $input_id ); ?>"
						class="ddtc-input"
						name="ddtc_pincode"
						inputmode="numeric"
						maxlength="6"
						autocomplete="postal-code"
						placeholder="<?php echo esc_attr( $placeholder ); ?>"
						aria-label="<?php echo esc_attr( $placeholder ); ?>"
					/>
					<button type="submit" class="ddtc-submit">
						<span class="ddtc-btn-label"><?php echo esc_html( $button_text ); ?></span>
						<span class="ddtc-spinner" aria-hidden="true"></span>
					</button>
				</div>
			</form>

			<div class="ddtc-meta-origin">
				<?php
				if ( ! empty( $settings['show_origin_pincode'] ) && ! empty( $origin ) ) {
					printf(
						/* translators: %s: origin pincode */
						esc_html__( 'Shipping from pincode %s via Delhivery', 'delhivery-delivery-time-checker' ),
						'<strong>' . esc_html( $origin ) . '</strong>'
					);
				} else {
					esc_html_e( 'Delivered via Delhivery Courier', 'delhivery-delivery-time-checker' );
				}
				?>
			</div>

			<div class="ddtc-result" aria-live="polite"></div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Public AJAX endpoint for checking pincode serviceability and delivery time.
	 */
	public static function ajax_check_delivery() {
		check_ajax_referer( 'ddtc_public_nonce', 'nonce' );

		if ( self::is_rate_limited() ) {
			wp_send_json_error(
				array(
					'message' => __( 'Too many requests. Please wait a few seconds and try again.', 'delhivery-delivery-time-checker' ),
				),
				429
			);
		}

		$pincode = isset( $_POST['pincode'] ) ? sanitize_text_field( wp_unslash( $_POST['pincode'] ) ) : '';
		$origin  = isset( $_POST['origin'] ) ? DDTC_Settings::sanitize_pincode( wp_unslash( $_POST['origin'] ) ) : '';
		$mode    = isset( $_POST['mode'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['mode'] ) ) ) : '';
		$sig     = isset( $_POST['sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sig'] ) ) : '';

		// Verify shortcode origin/mode signature so clients cannot tamper with dispatch origin.
		$settings = DDTC_Settings::get_all();
		if ( empty( $origin ) || empty( $mode ) || ! hash_equals( wp_hash( $origin . '|' . $mode ), $sig ) ) {
			$origin = $settings['origin_pincode'];
			$mode   = $settings['shipping_mode'];
		}

		$result = DDTC_API::check_delivery( $pincode, $origin, $mode );

		if ( is_wp_error( $result ) ) {
			$code   = $result->get_error_code();
			$status = ( 'ddtc_invalid_pincode' === $code ) ? 400 : 503;
			wp_send_json_error(
				array( 'message' => $result->get_error_message() ),
				$status
			);
		}

		wp_send_json_success( $result );
	}

	/**
	 * Simple IP-based rate limit (max 25 checks per 60 seconds per visitor IP).
	 *
	 * @return bool
	 */
	private static function is_rate_limited() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key = 'ddtc_rl_' . md5( $ip );
		$hits = (int) get_transient( $key );

		if ( $hits >= 25 ) {
			return true;
		}

		set_transient( $key, $hits + 1, MINUTE_IN_SECONDS );
		return false;
	}
}
