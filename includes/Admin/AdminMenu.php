<?php
/**
 * Admin Menu Handler Class
 *
 * @package Deposet
 */

namespace Deposet\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * AdminMenu class.
 */
class AdminMenu {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menus' ) );
	}

	/**
	 * Add all admin menus.
	 */
	public function add_admin_menus() {
		// Main Deposet menu
		add_menu_page(
			__( 'Deposet', 'deposet' ),
			__( 'Deposet', 'deposet' ),
			'manage_woocommerce',
			'deposet-settings',
			array( $this, 'settings_page' ),
			'dashicons-money-alt',
			56
		);

		// Settings submenu
		add_submenu_page(
			'deposet-settings',
			__( 'Settings', 'deposet' ),
			__( 'Settings', 'deposet' ),
			'manage_woocommerce',
			'deposet-settings',
			array( $this, 'settings_page' )
		);

		// Deposit Rules submenu (unified deposit management)
		add_submenu_page(
			'deposet-settings',
			__( 'Deposit Rules', 'deposet' ),
			__( 'Rules', 'deposet' ),
			'manage_woocommerce',
			'deposet-plans',
			array( $this, 'plans_page' )
		);

		// Partial Payments submenu
		add_submenu_page(
			'deposet-settings',
			__( 'Partial Payments', 'deposet' ),
			__( 'Partial Payments', 'deposet' ),
			'manage_woocommerce',
			'edit.php?post_type=deposet_payment'
		);

		// Email Settings submenu
		add_submenu_page(
			'deposet-settings',
			__( 'Email Settings', 'deposet' ),
			__( 'Email Settings', 'deposet' ),
			'manage_woocommerce',
			'deposet-email-settings',
			array( $this, 'redirect_to_email_settings' )
		);
	}

	/**
	 * Settings page callback.
	 */
	public function settings_page() {
		// Include the settings page template
		include_once DEPOSET_PLUGIN_DIR . 'includes/Admin/Settings.php';
		
		// Initialize settings page
		$settings = new Settings();
		$settings->settings_page();
	}

	/**
	 * Plans page callback.
	 */
	public function plans_page() {
		include_once DEPOSET_PLUGIN_DIR . 'includes/Admin/PlansAdmin.php';

		$plans = new PlansAdmin();
		$plans->render_page();
	}

	/**
	 * Category deposits page callback.
	 */
	public function category_deposits_page() {
		// Include the category deposits page template
		include_once DEPOSET_PLUGIN_DIR . 'includes/Admin/CategoryDeposits.php';
		
		// Initialize category deposits page
		$category_deposits = new CategoryDeposits();
		$category_deposits->render_page();
	}

	/**
	 * Payment plans page callback.
	 */
	public function payment_plans_page() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Payment Plans', 'deposet' ); ?></h1>
			<p><?php esc_html_e( 'Payment plans functionality is coming soon.', 'deposet' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Redirect to WooCommerce email settings.
	 */
	public function redirect_to_email_settings() {
		wp_safe_redirect( admin_url( 'admin.php?page=wc-settings&tab=email' ) );
		exit;
	}
}
