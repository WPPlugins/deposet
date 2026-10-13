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
			array( 'jquery', 'wp-i18n' ),
			DEPOSET_VERSION,
			true
		);

		// Register the JSON translations so the validation messages inside
		// admin.js are localised too.
		wp_set_script_translations(
			'deposet-admin',
			'deposet',
			DEPOSET_PLUGIN_DIR . 'languages'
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

		// Register fields. Deposit amounts/types are now managed in Plans.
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

		// Where to offer the store-wide default deposit.
		register_setting( 'deposet_settings', 'deposet_deposit_display', array( $this, 'sanitize_display_location' ) );
		add_settings_field(
			'deposet_deposit_display',
			__( 'Deposit Display Location', 'deposet' ),
			array( $this, 'display_location_field' ),
			'deposet-settings',
			'deposet_general_section',
			array( 'id' => 'deposet_deposit_display' )
		);
	}

	/**
	 * Render the deposit display-location selector.
	 *
	 * @param array $args Field args.
	 */
	public function display_location_field( $args ) {
		$value   = \Deposet\Plans\PlanResolver::get_display_location();
		$options = array(
			'both'     => __( 'Product page & Checkout page', 'deposet' ),
			'product'  => __( 'Product page only', 'deposet' ),
			'checkout' => __( 'Checkout page only', 'deposet' ),
		);
		?>
		<select name="<?php echo esc_attr( $args['id'] ); ?>" id="<?php echo esc_attr( $args['id'] ); ?>">
			<?php foreach ( $options as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value, $key ); ?>>
					<?php echo esc_html( $label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description">
			<?php esc_html_e( 'Choose where shoppers can opt into deposits. This applies to all plans, including product- and category-specific ones.', 'deposet' ); ?>
		</p>
		<?php
	}

	/**
	 * Sanitize the deposit display-location value.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public function sanitize_display_location( $value ) {
		return in_array( $value, array( 'product', 'checkout', 'both' ), true ) ? $value : 'both';
	}

	/**
	 * Register deposit calculation fields.
	 */
	private function register_deposit_fields() {
		register_setting( 'deposet_settings', 'deposet_deposit_base', array( $this, 'sanitize_deposit_base' ) );
		add_settings_field(
			'deposet_deposit_base',
			__( 'Deposit Calculation Base', 'deposet' ),
			array( $this, 'deposit_base_field' ),
			'deposet-settings',
			'deposet_deposit_section',
			array( 'id' => 'deposet_deposit_base' )
		);
	}

	/**
	 * Render the deposit calculation base selector.
	 *
	 * @param array $args Field args.
	 */
	public function deposit_base_field( $args ) {
		$value   = \Deposet\Helpers\Utilities::get_deposit_base_mode();
		$options = array(
			'subtotal'    => __( 'Product subtotal only - shipping, tax & fees charged in full upfront', 'deposet' ),
			'order_total' => __( 'Full order total - shipping, tax & fees included in the deposit', 'deposet' ),
		);
		?>
		<select name="<?php echo esc_attr( $args['id'] ); ?>" id="<?php echo esc_attr( $args['id'] ); ?>">
			<?php foreach ( $options as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value, $key ); ?>>
					<?php echo esc_html( $label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description">
			<?php esc_html_e( 'Which amount the checkout deposit percentage (or fixed amount) is calculated from.', 'deposet' ); ?>
		</p>
		<p class="description">
			<strong><?php esc_html_e( 'Example:', 'deposet' ); ?></strong>
			<?php
			printf(
				/* translators: 1: product subtotal, 2: shipping cost. */
				esc_html__( 'a cart with %1$s of products plus %2$s shipping, on a 50%% deposit.', 'deposet' ),
				wp_kses_post( wc_price( 100 ) ),
				wp_kses_post( wc_price( 100 ) )
			);
			?>
			<br />
			<?php
			printf(
				/* translators: %s: amount charged at checkout. */
				esc_html__( 'Product subtotal only: %s due now.', 'deposet' ),
				wp_kses_post( wc_price( 150 ) )
			);
			?>
			<br />
			<?php
			printf(
				/* translators: %s: amount charged at checkout. */
				esc_html__( 'Full order total: %s due now.', 'deposet' ),
				wp_kses_post( wc_price( 100 ) )
			);
			?>
		</p>
		<p class="description">
			<?php esc_html_e( 'Applies to the checkout-wide deposit option and to per-product deposit rules. Per-product rules still work out the deposit from the product price; on "Full order total" they defer the same share of shipping, tax and fees alongside it.', 'deposet' ); ?>
		</p>
		<?php
	}

	/**
	 * Sanitize the deposit calculation base value.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public function sanitize_deposit_base( $value ) {
		return in_array( $value, array( 'subtotal', 'order_total' ), true ) ? $value : 'subtotal';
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
		$plans_url = admin_url( 'admin.php?page=deposet-plans' );
		echo '<p>' . esc_html__( 'Deposit amounts, types, force-deposit and default selection are now managed per Deposit Rule.', 'deposet' ) . ' ';
		echo '<a href="' . esc_url( $plans_url ) . '">' . esc_html__( 'Manage Deposit Rules →', 'deposet' ) . '</a></p>';
		echo '<p>' . esc_html__( 'The setting below controls which amount those deposits are calculated from.', 'deposet' ) . '</p>';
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
		global $wp_settings_sections;
		?>
		<div class="wrap deposet-settings-wrap">
			<div class="deposet-page-header">
				<div class="deposet-page-header__icon">
					<span class="dashicons dashicons-money-alt"></span>
				</div>
				<div class="deposet-page-header__text">
					<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
					<p class="deposet-page-header__subtitle">
						<?php esc_html_e( 'Manage deposits, partial payments and checkout behavior for your store.', 'deposet' ); ?>
					</p>
				</div>
			</div>

			<hr class="wp-header-end" />

			<?php settings_errors(); ?>

			<div class="deposet-layout">
			<div class="deposet-main">
			<form method="post" action="options.php" class="deposet-settings-form">
				<?php settings_fields( 'deposet_settings' ); ?>

				<div class="deposet-cards">
					<?php
					if ( ! empty( $wp_settings_sections['deposet-settings'] ) ) {
						foreach ( $wp_settings_sections['deposet-settings'] as $section ) {
							echo '<section class="deposet-card">';
							echo '<div class="deposet-card__header">';

							if ( $section['title'] ) {
								echo '<h2 class="deposet-card__title">' . esc_html( $section['title'] ) . '</h2>';
							}

							if ( $section['callback'] ) {
								echo '<div class="deposet-card__desc">';
								call_user_func( $section['callback'], $section );
								echo '</div>';
							}

							echo '</div>';
							echo '<div class="deposet-card__body">';
							echo '<table class="form-table" role="presentation">';
							do_settings_fields( 'deposet-settings', $section['id'] );
							echo '</table>';
							echo '</div>';
							echo '</section>';
						}
					}
					?>
				</div>

				<div class="deposet-settings-footer">
					<?php submit_button( __( 'Save Changes', 'deposet' ), 'primary deposet-save-btn', 'submit', false ); ?>
				</div>
			</form>
			</div><!-- .deposet-main -->

			<?php \Deposet\Helpers\Utilities::render_admin_sidebar(); ?>
			</div><!-- .deposet-layout -->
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