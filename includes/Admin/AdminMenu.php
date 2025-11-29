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

		// Category Deposits submenu
		add_submenu_page(
			'deposet-settings',
			__( 'Category Deposits', 'deposet' ),
			__( 'Category Deposits', 'deposet' ),
			'manage_woocommerce',
			'deposet-category-deposits',
			array( $this, 'category_deposits_page' )
		);

		// Partial Payments submenu
		add_submenu_page(
			'deposet-settings',
			__( 'Partial Payments', 'deposet' ),
			__( 'Partial Payments', 'deposet' ),
			'manage_woocommerce',
			'edit.php?post_type=deposet_payment'
		);

		// Payment Plans submenu
		add_submenu_page(
			'deposet-settings',
			__( 'Payment Plans', 'deposet' ),
			__( 'Payment Plans', 'deposet' ),
			'manage_woocommerce',
			'deposet-payment-plans',
			array( $this, 'payment_plans_page' )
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
		wp_redirect( admin_url( 'admin.php?page=wc-settings&tab=email' ) );
		exit;
	}
}
