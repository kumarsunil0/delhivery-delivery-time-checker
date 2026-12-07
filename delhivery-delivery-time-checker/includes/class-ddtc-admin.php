<?php
/**
 * WordPress Admin Settings Page and API Test Tool.
 *
 * @package Delhivery_Delivery_Time_Checker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers plugin settings, admin menu, and diagnostic AJAX tools.
 */
class DDTC_Admin {

	/**
	 * Settings page slug.
	 */
	const PAGE_SLUG = 'ddtc-settings';

	/**
	 * Hook into WordPress admin actions.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_render_setup_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DDTC_PLUGIN_FILE ), array( __CLASS__, 'add_plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'add_plugin_row_meta' ), 10, 2 );

		add_action( 'wp_ajax_ddtc_admin_test_pincode', array( __CLASS__, 'ajax_test_pincode' ) );
		add_action( 'wp_ajax_ddtc_admin_clear_cache', array( __CLASS__, 'ajax_clear_cache' ) );
	}

	/**
	 * Add Settings and GitHub links on the Plugins list screen.
	 *
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public static function add_plugin_action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) ),
			esc_html__( 'Settings', 'delhivery-delivery-time-checker' )
		);
		$github_link   = sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( DDTC_GITHUB_URL ),
			esc_html__( 'GitHub', 'delhivery-delivery-time-checker' )
		);
		array_unshift( $links, $settings_link, $github_link );
		return $links;
	}

	/**
	 * Add documentation and issue tracker links in the Plugins list meta row.
	 *
	 * @param array<int, string> $links Existing row meta links.
	 * @param string             $file  Plugin basename.
	 * @return array<int, string>
	 */
	public static function add_plugin_row_meta( $links, $file ) {
		if ( plugin_basename( DDTC_PLUGIN_FILE ) !== $file ) {
			return $links;
		}

		$links[] = sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( DDTC_GITHUB_URL . '#readme' ),
			esc_html__( 'Documentation', 'delhivery-delivery-time-checker' )
		);
		$links[] = sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( DDTC_GITHUB_URL . '/issues' ),
			esc_html__( 'Support / Issues', 'delhivery-delivery-time-checker' )
		);

		return $links;
	}

	/**
	 * Remind administrators to configure API token and origin pincode after activation.
	 */
	public static function maybe_render_setup_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'settings_page_' . self::PAGE_SLUG === $screen->id ) {
			return;
		}

		$settings = DDTC_Settings::get_all();
		if ( ! empty( $settings['api_token'] ) && ! empty( $settings['origin_pincode'] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'Delhivery Delivery Time Checker needs your Delhivery API token and Origin Pincode to start checking deliveries.', 'delhivery-delivery-time-checker' ),
			esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) ),
			esc_html__( 'Configure Settings', 'delhivery-delivery-time-checker' )
		);
	}

	/**
	 * Register submenu page under Settings.
	 */
	public static function add_menu_page() {
		add_options_page(
			__( 'Delhivery Delivery Time Checker', 'delhivery-delivery-time-checker' ),
			__( 'Delhivery Delivery Time', 'delhivery-delivery-time-checker' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Enqueue admin CSS and JS on the plugin settings page only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'ddtc-admin',
			DDTC_PLUGIN_URL . 'assets/css/ddtc-admin.css',
			array(),
			DDTC_VERSION
		);

		wp_enqueue_script(
			'ddtc-admin',
			DDTC_PLUGIN_URL . 'assets/js/ddtc-admin.js',
			array(),
			DDTC_VERSION,
			true
		);

		wp_localize_script(
			'ddtc-admin',
			'ddtcAdminConfig',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ddtc_admin_nonce' ),
				'i18n'    => array(
					'invalidPin' => __( 'Please enter a valid 6-digit destination pincode.', 'delhivery-delivery-time-checker' ),
					'testing'    => __( 'Querying Delhivery API...', 'delhivery-delivery-time-checker' ),
					'clearing'   => __( 'Clearing cache...', 'delhivery-delivery-time-checker' ),
					'error'      => __( 'Request failed. Please check your connection and try again.', 'delhivery-delivery-time-checker' ),
				),
			)
		);
	}

	/**
	 * Register plugin settings with WordPress Settings API.
	 */
	public static function register_settings() {
		register_setting(
			'ddtc_settings_group',
			DDTC_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'DDTC_Settings', 'sanitize_settings' ),
				'default'           => DDTC_Settings::get_defaults(),
			)
		);

		add_settings_section(
			'ddtc_section_api',
			__( 'Delhivery API Configuration', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_api_section_intro' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'api_token',
			__( 'Delhivery API Token', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_text_field' ),
			self::PAGE_SLUG,
			'ddtc_section_api',
			array(
				'key'         => 'api_token',
				'type'        => 'password',
				'placeholder' => __( 'Paste your Delhivery One API token', 'delhivery-delivery-time-checker' ),
				'description' => __( 'Found in Delhivery One > Settings > API Setup. Stored securely in WordPress options.', 'delhivery-delivery-time-checker' ),
			)
		);

		add_settings_field(
			'environment',
			__( 'API Environment', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_select_field' ),
			self::PAGE_SLUG,
			'ddtc_section_api',
			array(
				'key'         => 'environment',
				'options'     => array(
					'production' => __( 'Production (track.delhivery.com)', 'delhivery-delivery-time-checker' ),
					'staging'    => __( 'Staging / Test (staging-express.delhivery.com)', 'delhivery-delivery-time-checker' ),
				),
				'description' => __( 'Use Production for your live Delhivery token.', 'delhivery-delivery-time-checker' ),
			)
		);

		add_settings_field(
			'origin_pincode',
			__( 'Origin / Pickup Pincode', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_text_field' ),
			self::PAGE_SLUG,
			'ddtc_section_api',
			array(
				'key'         => 'origin_pincode',
				'type'        => 'text',
				'maxlength'   => 6,
				'placeholder' => 'e.g. 110001',
				'description' => __( 'Your 6-digit dispatch/warehouse pincode. You can change this anytime here or per shortcode.', 'delhivery-delivery-time-checker' ),
			)
		);

		add_settings_field(
			'shipping_mode',
			__( 'Default Shipping Mode', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_select_field' ),
			self::PAGE_SLUG,
			'ddtc_section_api',
			array(
				'key'         => 'shipping_mode',
				'options'     => array(
					'E' => __( 'Express (Air / Priority)', 'delhivery-delivery-time-checker' ),
					'S' => __( 'Surface (Road)', 'delhivery-delivery-time-checker' ),
				),
				'description' => __( 'Transport mode used when estimating transit times and Delhivery zones.', 'delhivery-delivery-time-checker' ),
			)
		);

		add_settings_field(
			'package_weight_grams',
			__( 'Reference Weight (grams)', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'ddtc_section_api',
			array(
				'key'         => 'package_weight_grams',
				'min'         => 50,
				'max'         => 50000,
				'step'        => 50,
				'description' => __( 'Used when querying Delhivery Invoice/Zone API (default: 500 g).', 'delhivery-delivery-time-checker' ),
			)
		);

		add_settings_field(
			'api_lookup_options',
			__( 'TAT & Zone Lookup Sources', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_tat_sources_field' ),
			self::PAGE_SLUG,
			'ddtc_section_api'
		);

		add_settings_section(
			'ddtc_section_delivery',
			__( 'Delivery Schedule & Zone Transit Days', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_delivery_section_intro' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'dispatch_buffer_days',
			__( 'Dispatch Handling Time (Days)', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'ddtc_section_delivery',
			array(
				'key'         => 'dispatch_buffer_days',
				'min'         => 0,
				'max'         => 14,
				'description' => __( 'Days needed to pack and hand over to Delhivery (e.g., 1 day).', 'delhivery-delivery-time-checker' ),
			)
		);

		add_settings_field(
			'cutoff_hour',
			__( 'Same-Day Dispatch Cutoff Hour (0–23)', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'ddtc_section_delivery',
			array(
				'key'         => 'cutoff_hour',
				'min'         => 0,
				'max'         => 23,
				'description' => __( 'Orders checked after this local hour add +1 dispatch day (e.g., 14 = 2:00 PM).', 'delhivery-delivery-time-checker' ),
			)
		);

		add_settings_field(
			'oda_extra_days',
			__( 'Extra Days for ODA Pincodes', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'ddtc_section_delivery',
			array(
				'key'         => 'oda_extra_days',
				'min'         => 0,
				'max'         => 10,
				'description' => __( 'Added automatically when Delhivery marks a pincode as Out of Delivery Area (is_oda = Y).', 'delhivery-delivery-time-checker' ),
			)
		);

		add_settings_field(
			'exclude_sundays',
			__( 'Sundays & Caching', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_schedule_flags_field' ),
			self::PAGE_SLUG,
			'ddtc_section_delivery'
		);

		add_settings_field(
			'zone_matrix',
			__( 'Zone-Based Transit Days (Fallback / Zone API)', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_zone_matrix_field' ),
			self::PAGE_SLUG,
			'ddtc_section_delivery'
		);

		add_settings_section(
			'ddtc_section_display',
			__( 'Frontend Widget & WooCommerce Display', 'delhivery-delivery-time-checker' ),
			null,
			self::PAGE_SLUG
		);

		add_settings_field(
			'widget_title',
			__( 'Widget Heading', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_text_field' ),
			self::PAGE_SLUG,
			'ddtc_section_display',
			array( 'key' => 'widget_title' )
		);

		add_settings_field(
			'placeholder_text',
			__( 'Input Placeholder', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_text_field' ),
			self::PAGE_SLUG,
			'ddtc_section_display',
			array( 'key' => 'placeholder_text' )
		);

		add_settings_field(
			'button_text',
			__( 'Check Button Label', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_text_field' ),
			self::PAGE_SLUG,
			'ddtc_section_display',
			array( 'key' => 'button_text' )
		);

		add_settings_field(
			'display_options',
			__( 'Visible Information', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_display_flags_field' ),
			self::PAGE_SLUG,
			'ddtc_section_display'
		);

		add_settings_field(
			'woo_hook_position',
			__( 'WooCommerce Product Page Position', 'delhivery-delivery-time-checker' ),
			array( __CLASS__, 'render_select_field' ),
			self::PAGE_SLUG,
			'ddtc_section_display',
			array(
				'key'         => 'woo_hook_position',
				'options'     => array(
					'woocommerce_before_add_to_cart_form' => __( 'Before Add to Cart Form', 'delhivery-delivery-time-checker' ),
					'woocommerce_after_add_to_cart_form'  => __( 'After Add to Cart Form (Recommended)', 'delhivery-delivery-time-checker' ),
					'woocommerce_product_meta_start'      => __( 'Before Product Meta (SKU/Category)', 'delhivery-delivery-time-checker' ),
					'woocommerce_single_product_summary'  => __( 'Product Summary Bottom', 'delhivery-delivery-time-checker' ),
				),
				'description' => __( 'Only applies when WooCommerce is active and auto-embed is enabled.', 'delhivery-delivery-time-checker' ),
			)
		);
	}

	/**
	 * Render intro text for API section.
	 */
	public static function render_api_section_intro() {
		echo '<p>' . esc_html__( 'Connect your Delhivery Express account to validate pincode serviceability, COD/Prepaid availability, shipping zones, and estimated delivery timelines.', 'delhivery-delivery-time-checker' ) . '</p>';
	}

	/**
	 * Render intro text for Delivery Schedule section.
	 */
	public static function render_delivery_section_intro() {
		echo '<p>' . esc_html__( 'When Delhivery Expected TAT is unavailable for an account, the plugin uses Delhivery Shipping Zone (A–E) or state/district proximity from your origin pincode alongside these transit ranges.', 'delhivery-delivery-time-checker' ) . '</p>';
	}

	/**
	 * Render a standard text or password field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 */
	public static function render_text_field( $args ) {
		$settings    = DDTC_Settings::get_all();
		$key         = $args['key'];
		$type        = isset( $args['type'] ) ? $args['type'] : 'text';
		$value       = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
		$placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';
		$maxlength   = isset( $args['maxlength'] ) ? (int) $args['maxlength'] : 0;

		printf(
			'<input type="%1$s" id="ddtc_%2$s" name="%3$s[%2$s]" value="%4$s" class="regular-text" placeholder="%5$s"%6$s />',
			esc_attr( $type ),
			esc_attr( $key ),
			esc_attr( DDTC_OPTION_KEY ),
			esc_attr( $value ),
			esc_attr( $placeholder ),
			$maxlength > 0 ? ' maxlength="' . esc_attr( $maxlength ) . '"' : ''
		);

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	/**
	 * Render a numeric input field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 */
	public static function render_number_field( $args ) {
		$settings = DDTC_Settings::get_all();
		$key      = $args['key'];
		$value    = isset( $settings[ $key ] ) ? (int) $settings[ $key ] : 0;
		$min      = isset( $args['min'] ) ? (int) $args['min'] : 0;
		$max      = isset( $args['max'] ) ? (int) $args['max'] : 99999;
		$step     = isset( $args['step'] ) ? (int) $args['step'] : 1;

		printf(
			'<input type="number" id="ddtc_%1$s" name="%2$s[%1$s]" value="%3$d" min="%4$d" max="%5$d" step="%6$d" class="small-text" />',
			esc_attr( $key ),
			esc_attr( DDTC_OPTION_KEY ),
			$value,
			$min,
			$max,
			$step
		);

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	/**
	 * Render a select dropdown field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 */
	public static function render_select_field( $args ) {
		$settings = DDTC_Settings::get_all();
		$key      = $args['key'];
		$current  = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';

		printf( '<select id="ddtc_%1$s" name="%2$s[%1$s]">', esc_attr( $key ), esc_attr( DDTC_OPTION_KEY ) );
		foreach ( $args['options'] as $val => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $val ),
				selected( $current, $val, false ),
				esc_html( $label )
			);
		}
		echo '</select>';

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	/**
	 * Render checkboxes for TAT and Invoice Zone API lookups.
	 */
	public static function render_tat_sources_field() {
		$settings = DDTC_Settings::get_all();
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[use_expected_tat_api]" value="1" <?php checked( ! empty( $settings['use_expected_tat_api'] ) ); ?> />
			<?php esc_html_e( 'Try Delhivery Expected TAT API (/api/dc/expected_tat) if enabled on your account', 'delhivery-delivery-time-checker' ); ?>
		</label><br />
		<label>
			<input type="checkbox" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[use_invoice_zone_api]" value="1" <?php checked( ! empty( $settings['use_invoice_zone_api'] ) ); ?> />
			<?php esc_html_e( 'Use Delhivery Shipping/Invoice API (/api/kinko/v1/invoice/charges/.json) to detect official lane Zone (A–E)', 'delhivery-delivery-time-checker' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Delhivery Pincode Serviceability API (/c/api/pin-codes/json/) is always queried first to verify active delivery, COD/Prepaid, and ODA status.', 'delhivery-delivery-time-checker' ); ?></p>
		<?php
	}

	/**
	 * Render checkboxes for Sundays exclusion and cache TTL.
	 */
	public static function render_schedule_flags_field() {
		$settings = DDTC_Settings::get_all();
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[exclude_sundays]" value="1" <?php checked( ! empty( $settings['exclude_sundays'] ) ); ?> />
			<?php esc_html_e( 'Exclude Sundays when calculating estimated delivery dates', 'delhivery-delivery-time-checker' ); ?>
		</label>
		<p class="ddtc-inline-field">
			<label for="ddtc_cache_ttl_hours"><?php esc_html_e( 'Cache API results for (hours):', 'delhivery-delivery-time-checker' ); ?></label>
			<input type="number" id="ddtc_cache_ttl_hours" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[cache_ttl_hours]" value="<?php echo esc_attr( (int) $settings['cache_ttl_hours'] ); ?>" min="0" max="168" class="small-text" />
			<span class="description"><?php esc_html_e( '(Recommended: 12 hours to avoid Delhivery 40 req/min rate limits; set 0 to disable)', 'delhivery-delivery-time-checker' ); ?></span>
		</p>
		<?php
	}

	/**
	 * Render zone-wise transit min/max table.
	 */
	public static function render_zone_matrix_field() {
		$settings = DDTC_Settings::get_all();
		$zones    = array(
			'a' => __( 'Zone A — Local / Same District', 'delhivery-delivery-time-checker' ),
			'b' => __( 'Zone B — Within State / Regional', 'delhivery-delivery-time-checker' ),
			'c' => __( 'Zone C — Metro Hubs', 'delhivery-delivery-time-checker' ),
			'd' => __( 'Zone D — Rest of India', 'delhivery-delivery-time-checker' ),
			'e' => __( 'Zone E — Special Zones (North-East, J&K, Ladakh, Islands)', 'delhivery-delivery-time-checker' ),
		);
		?>
		<table class="widefat striped ddtc-zone-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Delhivery Zone', 'delhivery-delivery-time-checker' ); ?></th>
					<th><?php esc_html_e( 'Express Min (Days)', 'delhivery-delivery-time-checker' ); ?></th>
					<th><?php esc_html_e( 'Express Max (Days)', 'delhivery-delivery-time-checker' ); ?></th>
					<th><?php esc_html_e( 'Surface Min (Days)', 'delhivery-delivery-time-checker' ); ?></th>
					<th><?php esc_html_e( 'Surface Max (Days)', 'delhivery-delivery-time-checker' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $zones as $code => $label ) : ?>
					<tr>
						<td><?php echo esc_html( $label ); ?></td>
						<td><input type="number" min="1" max="30" class="small-text" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[zone_<?php echo esc_attr( $code ); ?>_express_min]" value="<?php echo esc_attr( (int) $settings[ "zone_{$code}_express_min" ] ); ?>" /></td>
						<td><input type="number" min="1" max="30" class="small-text" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[zone_<?php echo esc_attr( $code ); ?>_express_max]" value="<?php echo esc_attr( (int) $settings[ "zone_{$code}_express_max" ] ); ?>" /></td>
						<td><input type="number" min="1" max="30" class="small-text" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[zone_<?php echo esc_attr( $code ); ?>_surface_min]" value="<?php echo esc_attr( (int) $settings[ "zone_{$code}_surface_min" ] ); ?>" /></td>
						<td><input type="number" min="1" max="30" class="small-text" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[zone_<?php echo esc_attr( $code ); ?>_surface_max]" value="<?php echo esc_attr( (int) $settings[ "zone_{$code}_surface_max" ] ); ?>" /></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render frontend display option checkboxes.
	 */
	public static function render_display_flags_field() {
		$settings = DDTC_Settings::get_all();
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[show_origin_pincode]" value="1" <?php checked( ! empty( $settings['show_origin_pincode'] ) ); ?> />
			<?php esc_html_e( 'Display origin pincode publicly in the frontend widget', 'delhivery-delivery-time-checker' ); ?>
		</label><br />
		<label>
			<input type="checkbox" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[show_cod_status]" value="1" <?php checked( ! empty( $settings['show_cod_status'] ) ); ?> />
			<?php esc_html_e( 'Show Cash on Delivery (COD) availability badge', 'delhivery-delivery-time-checker' ); ?>
		</label><br />
		<label>
			<input type="checkbox" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[show_prepaid_status]" value="1" <?php checked( ! empty( $settings['show_prepaid_status'] ) ); ?> />
			<?php esc_html_e( 'Show Prepaid delivery availability badge', 'delhivery-delivery-time-checker' ); ?>
		</label><br />
		<label>
			<input type="checkbox" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[show_shipping_estimate]" value="1" <?php checked( ! empty( $settings['show_shipping_estimate'] ) ); ?> />
			<?php esc_html_e( 'Show approximate Delhivery freight estimate (INR) from Invoice API', 'delhivery-delivery-time-checker' ); ?>
		</label><br />
		<label>
			<input type="checkbox" name="<?php echo esc_attr( DDTC_OPTION_KEY ); ?>[woo_auto_embed]" value="1" <?php checked( ! empty( $settings['woo_auto_embed'] ) ); ?> />
			<?php esc_html_e( 'Automatically display delivery checker on WooCommerce single product pages', 'delhivery-delivery-time-checker' ); ?>
		</label>
		<?php
	}

	/**
	 * Render the full settings page with shortcode info and live API test widget.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = DDTC_Settings::get_all();
		?>
		<div class="wrap ddtc-admin-wrap">
			<h1><?php esc_html_e( 'Delhivery Delivery Time Checker', 'delhivery-delivery-time-checker' ); ?></h1>

			<div class="ddtc-admin-grid">
				<div class="ddtc-admin-main">
					<form method="post" action="options.php">
						<?php
						settings_fields( 'ddtc_settings_group' );
						do_settings_sections( self::PAGE_SLUG );
						submit_button( __( 'Save Settings', 'delhivery-delivery-time-checker' ) );
						?>
					</form>
				</div>

				<div class="ddtc-admin-sidebar">
					<div class="ddtc-card">
						<h2><?php esc_html_e( 'Test Delivery Time Lookup', 'delhivery-delivery-time-checker' ); ?></h2>
						<p>
							<?php
							if ( ! empty( $settings['origin_pincode'] ) ) {
								printf(
									/* translators: %s: origin pincode */
									esc_html__( 'Test live Delhivery API lookup from origin pincode %s to any destination pincode.', 'delhivery-delivery-time-checker' ),
									'<strong>' . esc_html( $settings['origin_pincode'] ) . '</strong>'
								);
							} else {
								esc_html_e( 'Set your Origin / Pickup Pincode and API Token first, then test any destination pincode here.', 'delhivery-delivery-time-checker' );
							}
							?>
						</p>
						<div class="ddtc-test-form">
							<input type="text" id="ddtc-test-pin" maxlength="6" pattern="[0-9]*" inputmode="numeric" placeholder="e.g. 110001" class="regular-text" />
							<button type="button" id="ddtc-test-btn" class="button button-primary"><?php esc_html_e( 'Test Pincode', 'delhivery-delivery-time-checker' ); ?></button>
						</div>
						<div id="ddtc-test-result" class="ddtc-test-result" aria-live="polite"></div>
					</div>

					<div class="ddtc-card">
						<h2><?php esc_html_e( 'Shortcode Usage', 'delhivery-delivery-time-checker' ); ?></h2>
						<p><?php esc_html_e( 'Embed the delivery time checker on any page, post, or widget using:', 'delhivery-delivery-time-checker' ); ?></p>
						<code>[delhivery_delivery_checker]</code>
						<p class="ddtc-mt"><?php esc_html_e( 'Optional attributes (override origin or mode):', 'delhivery-delivery-time-checker' ); ?></p>
						<code>[delhivery_delivery_checker origin="110001" mode="E" title="Check Delivery Date"]</code>
					</div>

					<div class="ddtc-card">
						<h2><?php esc_html_e( 'Cache Management', 'delhivery-delivery-time-checker' ); ?></h2>
						<p><?php esc_html_e( 'Clear cached pincode responses if you updated your Delhivery account settings or want fresh API calls.', 'delhivery-delivery-time-checker' ); ?></p>
						<button type="button" id="ddtc-clear-cache-btn" class="button button-secondary"><?php esc_html_e( 'Clear Pincode Cache', 'delhivery-delivery-time-checker' ); ?></button>
						<span id="ddtc-cache-status" class="ddtc-cache-status"></span>
					</div>

					<div class="ddtc-card">
						<h2><?php esc_html_e( 'Plugin Source & Updates', 'delhivery-delivery-time-checker' ); ?></h2>
						<p><?php esc_html_e( 'Documentation, new releases, and issue tracking are hosted on GitHub:', 'delhivery-delivery-time-checker' ); ?></p>
						<p>
							<a href="<?php echo esc_url( DDTC_GITHUB_URL ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary"><?php esc_html_e( 'View on GitHub', 'delhivery-delivery-time-checker' ); ?></a>
							<a href="<?php echo esc_url( DDTC_GITHUB_URL . '/releases' ); ?>" target="_blank" rel="noopener noreferrer" class="button button-link"><?php esc_html_e( 'Releases', 'delhivery-delivery-time-checker' ); ?></a>
							<a href="<?php echo esc_url( DDTC_GITHUB_URL . '/issues' ); ?>" target="_blank" rel="noopener noreferrer" class="button button-link"><?php esc_html_e( 'Report Issue', 'delhivery-delivery-time-checker' ); ?></a>
						</p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX handler for testing a pincode lookup from the admin screen.
	 */
	public static function ajax_test_pincode() {
		check_ajax_referer( 'ddtc_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'delhivery-delivery-time-checker' ) ), 403 );
		}

		$pincode = isset( $_POST['pincode'] ) ? sanitize_text_field( wp_unslash( $_POST['pincode'] ) ) : '';

		// Bypass transient cache on manual admin test so admins always see live behavior.
		$result = DDTC_API::check_delivery(
			$pincode,
			null,
			null,
			array( 'cache_ttl_hours' => 0 )
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX handler to clear cached pincode results.
	 */
	public static function ajax_clear_cache() {
		check_ajax_referer( 'ddtc_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'delhivery-delivery-time-checker' ) ), 403 );
		}

		DDTC_API::clear_cache();
		wp_send_json_success( array( 'message' => __( 'Cache cleared.', 'delhivery-delivery-time-checker' ) ) );
	}
}
