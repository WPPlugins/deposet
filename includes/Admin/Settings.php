<?php
/**
 * Admin Settings Class
 *
 * @package Deposet
 */

namespace Deposet\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Settings class.
 */
class Settings {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		if ( strpos( $hook, 'deposet' ) === false ) {
			return;
		}

		wp_enqueue_style(
			'deposet-admin',
			DEPOSET_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			DEPOSET_VERSION
		);

		wp_enqueue_script(
			'deposet-admin',
			DEPOSET_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			DEPOSET_VERSION,
			true
		);

		// Add inline script for multiselect functionality
		wp_add_inline_script( 'deposet-admin', $this->get_multiselect_script() );
	}

	/**
	 * Get the JavaScript code for multiselect functionality.
	 *
	 * @return string JavaScript code.
	 */
	private function get_multiselect_script() {
		return "
		jQuery(document).ready(function($) {
			// Handle multiselect checkbox changes for all multiselect fields
			$('input[type=\"checkbox\"][name$=\"[]\"]').on('change', function() {
				var fieldName = $(this).attr('name');
				var fieldId = fieldName.replace('[]', '');
				var selectedCount = $('input[name=\"' + fieldName + '\"]:checked').length;
				$('#' + fieldId + '-selected-count').text(selectedCount);
			});
		});";
	}

	/**
	 * Register plugin settings.
	 */
	public function register_settings() {
		// General Settings Section.
		add_settings_section(
			'deposet_general_section',
			__( 'General Settings', 'deposet' ),
			array( $this, 'general_section_callback' ),
			'deposet-settings'
		);

		// Deposit Settings Section.
		add_settings_section(
			'deposet_deposit_section',
			__( 'Deposit Settings', 'deposet' ),
			array( $this, 'deposit_section_callback' ),
			'deposet-settings'
		);

		// Payment Settings Section.
		add_settings_section(
			'deposet_payment_section',
			__( 'Payment Settings', 'deposet' ),
			array( $this, 'payment_section_callback' ),
			'deposet-settings'
		);

		// Register fields.
		$this->register_general_fields();
		$this->register_deposit_fields();
		$this->register_payment_fields();
	}

	/**
	 * Register general fields.
	 */
	private function register_general_fields() {
		$fields = array(
			'deposet_enable'         => __( 'Enable Deposits', 'deposet' ),
			'deposet_force_deposit'  => __( 'Force Deposit', 'deposet' ),
			'deposet_require_login'  => __( 'Require Login', 'deposet' ),
		);

		foreach ( $fields as $id => $title ) {
			register_setting( 'deposet_settings', $id, array( $this, 'sanitize_checkbox' ) );
			add_settings_field(
				$id,
				$title,
				array( $this, 'checkbox_field' ),
				'deposet-settings',
				'deposet_general_section',
				array( 'id' => $id )
			);
		}

		// Disable for user roles.
		register_setting( 'deposet_settings', 'deposet_disable_roles', array( $this, 'sanitize_array' ) );
		add_settings_field(
			'deposet_disable_roles',
			__( 'Disable for User Roles', 'deposet' ),
			array( $this, 'multiselect_field' ),
			'deposet-settings',
			'deposet_general_section',
			array(
				'id'      => 'deposet_disable_roles',
				'options' => $this->get_user_roles(),
			)
		);

		// Enable on checkout page.
		register_setting( 'deposet_settings', 'deposet_checkout_enabled', array( $this, 'sanitize_checkbox' ) );
		add_settings_field(
			'deposet_checkout_enabled',
			__( 'Enable Deposits on Checkout Page', 'deposet' ),
			array( $this, 'checkbox_field' ),
			'deposet-settings',
			'deposet_general_section',
			array( 'id' => 'deposet_checkout_enabled' )
		);
	}

	/**
	 * Register deposit fields.
	 */
	private function register_deposit_fields() {
		// Deposit type.
		register_setting( 'deposet_settings', 'deposet_type', array( $this, 'sanitize_text' ) );
		add_settings_field(
			'deposet_type',
			__( 'Deposit Type', 'deposet' ),
			array( $this, 'select_field' ),
			'deposet-settings',
			'deposet_deposit_section',
			array(
				'id'      => 'deposet_type',
				'options' => array(
					'fixed'      => __( 'Fixed Amount', 'deposet' ),
					'percentage' => __( 'Percentage', 'deposet' ),
				),
			)
		);

		// Deposit amount.
		register_setting( 'deposet_settings', 'deposet_amount', array( $this, 'sanitize_number' ) );
		add_settings_field(
			'deposet_amount',
			__( 'Deposit Amount', 'deposet' ),
			array( $this, 'number_field' ),
			'deposet-settings',
			'deposet_deposit_section',
			array(
				'id'   => 'deposet_amount',
				'desc' => __( 'Enter fixed amount or percentage (0-100)', 'deposet' ),
			)
		);

		// Default selection.
		register_setting( 'deposet_settings', 'deposet_default_selection', array( $this, 'sanitize_text' ) );
		add_settings_field(
			'deposet_default_selection',
			__( 'Default Selection', 'deposet' ),
			array( $this, 'select_field' ),
			'deposet-settings',
			'deposet_deposit_section',
			array(
				'id'      => 'deposet_default_selection',
				'options' => array(
					'full'    => __( 'Full Payment', 'deposet' ),
					'deposit' => __( 'Deposit', 'deposet' ),
				),
			)
		);
	}

	/**
	 * Register payment fields.
	 */
	private function register_payment_fields() {
		// Reduce stock on.
		register_setting( 'deposet_settings', 'deposet_stock_reduce', array( $this, 'sanitize_text' ) );
		add_settings_field(
			'deposet_stock_reduce',
			__( 'Reduce Stock On', 'deposet' ),
			array( $this, 'select_field' ),
			'deposet-settings',
			'deposet_payment_section',
			array(
				'id'      => 'deposet_stock_reduce',
				'options' => array(
					'deposit'      => __( 'Deposit Payment', 'deposet' ),
					'full_payment' => __( 'Full Payment', 'deposet' ),
				),
			)
		);

		// Disable payment gateways.
		register_setting( 'deposet_settings', 'deposet_disabled_gateways', array( $this, 'sanitize_array' ) );
		add_settings_field(
			'deposet_disabled_gateways',
			__( 'Disable Specific Payment Gateways', 'deposet' ),
			array( $this, 'multiselect_field' ),
			'deposet-settings',
			'deposet_payment_section',
			array(
				'id'      => 'deposet_disabled_gateways',
				'options' => $this->get_payment_gateways(),
			)
		);
	}

	/**
	 * Section callbacks.
	 */
	public function general_section_callback() {
		echo '<p>' . esc_html__( 'Configure general deposit settings.', 'deposet' ) . '</p>';
	}

	public function deposit_section_callback() {
		echo '<p>' . esc_html__( 'Configure default deposit amounts and behavior.', 'deposet' ) . '</p>';
	}

	public function payment_section_callback() {
		echo '<p>' . esc_html__( 'Configure payment and order settings.', 'deposet' ) . '</p>';
	}

	/**
	 * Field callbacks.
	 */
	public function checkbox_field( $args ) {
		$value = get_option( $args['id'], 'no' );
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( $args['id'] ); ?>" value="yes" <?php checked( $value, 'yes' ); ?> />
			<?php echo isset( $args['desc'] ) ? esc_html( $args['desc'] ) : ''; ?>
		</label>
		<?php
	}

	public function select_field( $args ) {
		$value = get_option( $args['id'], '' );
		?>
		<select name="<?php echo esc_attr( $args['id'] ); ?>" id="<?php echo esc_attr( $args['id'] ); ?>">
			<?php foreach ( $args['options'] as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value, $key ); ?>>
					<?php echo esc_html( $label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php if ( isset( $args['desc'] ) ) : ?>
			<p class="description"><?php echo esc_html( $args['desc'] ); ?></p>
		<?php endif; ?>
		<?php
	}

	public function number_field( $args ) {
		$value = get_option( $args['id'], '' );
		?>
		<input type="number" name="<?php echo esc_attr( $args['id'] ); ?>" id="<?php echo esc_attr( $args['id'] ); ?>" value="<?php echo esc_attr( $value ); ?>" step="0.01" min="0" />
		<?php if ( isset( $args['desc'] ) ) : ?>
			<p class="description"><?php echo esc_html( $args['desc'] ); ?></p>
		<?php endif; ?>
		<?php
	}

	public function multiselect_field( $args ) {
		$value = get_option( $args['id'], array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		?>
		<div class="deposet-checkbox-group">
			<div class="deposet-checkbox-container">
				<?php foreach ( $args['options'] as $key => $label ) : ?>
					<label class="deposet-checkbox-item">
						<input type="checkbox" 
							   name="<?php echo esc_attr( $args['id'] ); ?>[]" 
							   value="<?php echo esc_attr( $key ); ?>" 
							   <?php checked( in_array( $key, $value, true ) ); ?> />
						<span class="deposet-checkbox-label"><?php echo esc_html( $label ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			<p class="description">
				<strong><?php esc_html_e( 'Selected:', 'deposet' ); ?></strong> 
				<span id="<?php echo esc_attr( $args['id'] ); ?>-selected-count"><?php echo count( $value ); ?></span> 
				<?php esc_html_e( 'items', 'deposet' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Settings page output.
	 */
	public function settings_page() {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			
			<?php settings_errors(); ?>
			
			<div class="notice notice-info is-dismissible">
				<p>
					<strong><?php esc_html_e( 'Important:', 'deposet' ); ?></strong>
					<?php esc_html_e( 'Deposit functionality is only compatible with WooCommerce Classic Cart and Classic Checkout pages. The block-based cart and checkout pages are not currently supported.', 'deposet' ); ?>
				</p>
			</div>
			
			<form method="post" action="options.php">
				<?php
				settings_fields( 'deposet_settings' );
				do_settings_sections( 'deposet-settings' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Get WordPress user roles.
	 *
	 * @return array
	 */
	private function get_user_roles() {
		global $wp_roles;
		return $wp_roles->get_names();
	}

	/**
	 * Get WooCommerce payment gateways.
	 *
	 * @return array
	 */
	private function get_payment_gateways() {
		$gateways = WC()->payment_gateways->payment_gateways();
		$options  = array();

		foreach ( $gateways as $id => $gateway ) {
			$options[ $id ] = $gateway->get_title();
		}

		return $options;
	}

	/**
	 * Sanitize checkbox values.
	 *
	 * @param mixed $value Value to sanitize.
	 * @return string
	 */
	public function sanitize_checkbox( $value ) {
		return 'yes' === $value ? 'yes' : 'no';
	}

	/**
	 * Sanitize text values.
	 *
	 * @param mixed $value Value to sanitize.
	 * @return string
	 */
	public function sanitize_text( $value ) {
		return sanitize_text_field( $value );
	}

	/**
	 * Sanitize number values.
	 *
	 * @param mixed $value Value to sanitize.
	 * @return float
	 */
	public function sanitize_number( $value ) {
		return floatval( $value );
	}

	/**
	 * Sanitize array values.
	 *
	 * @param mixed $value Value to sanitize.
	 * @return array
	 */
	public function sanitize_array( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		
		return array_map( 'sanitize_text_field', $value );
	}
}