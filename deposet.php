<?php
/**
 * Plugin Name: Deposits & Partial Payments for WooCommerce - Deposet
 * Description: Enable deposits and partial payments for WooCommerce products with flexible payment plans.
 * Version: 1.1.5
 * Author: apselo
 * Author URI: https://apselo.com
 * Text Domain: deposet
 * Domain Path: /languages
 * Requires at least: 5.4
 * Requires PHP: 7.4 
 * Requires Plugins: woocommerce
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

namespace Deposet;

defined( 'ABSPATH' ) || exit;

// Define plugin constants.
define( 'DEPOSET_VERSION', '1.1.5' );
define( 'DEPOSET_PLUGIN_FILE', __FILE__ );
define( 'DEPOSET_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'DEPOSET_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'DEPOSET_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Composer autoloader.
if ( file_exists( DEPOSET_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once DEPOSET_PLUGIN_DIR . 'vendor/autoload.php';
}

/**
 * Main Deposet Plugin Class
 */
final class DeposetPlugin {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin
	 */
	private static $instance = null;

	/**
	 * Get plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Translations must be registered on `init` (never earlier) so WordPress
		// 6.7+ does not fall back to just-in-time loading. Priority 0 keeps it
		// ahead of everything else this plugin hooks onto `init`.
		add_action( 'init', array( $this, 'load_textdomain' ), 0 );
		add_action( 'plugins_loaded', array( $this, 'check_dependencies' ) );
		register_activation_hook( DEPOSET_PLUGIN_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( DEPOSET_PLUGIN_FILE, array( $this, 'deactivate' ) );
	}

	/**
	 * Load the plugin text domain.
	 *
	 * Without this, translations shipped inside the plugin's own `/languages`
	 * folder — which is where Loco Translate's "Author" location writes them —
	 * are never registered, so only files under wp-content/languages/plugins/
	 * would ever load.
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'deposet',
			false,
			dirname( DEPOSET_PLUGIN_BASENAME ) . '/languages'
		);
	}

	/**
	 * Check if WooCommerce is active.
	 */
	public function check_dependencies() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}

		$this->init();
	}

	/**
	 * Initialize plugin.
	 */
	private function init() {
		// Check if deposits are enabled
		if ( ! $this->is_deposits_enabled() ) {
			return;
		}

		// Load classes.
		$this->load_classes();

		// Initialize modules.
		$this->init_admin();
		$this->init_frontend();
		$this->init_orders();
		
		// Initialize emails after WooCommerce is loaded
		add_action( 'woocommerce_init', array( $this, 'init_emails' ) );

		// Add action links.
		add_filter( 'plugin_action_links_' . DEPOSET_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );

		do_action( 'deposet_init' );
	}

	/**
	 * Check if deposits are enabled.
	 *
	 * @return bool
	 */
	private function is_deposits_enabled() {
		// Check if deposits are enabled in settings
		$enabled = get_option( 'deposet_enable', 'yes' );
		
		// This allows users to enable deposits from admin
		if ( is_admin() ) {
			return true;
		}
		
		// For frontend, check if deposits are enabled
		return 'yes' === $enabled;
	}

	/**
	 * Load plugin classes.
	 */
	private function load_classes() {
		require_once DEPOSET_PLUGIN_DIR . 'includes/Plans/PlanRepository.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Plans/PlanResolver.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Install/Migration.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Admin/PlansAdmin.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Helpers/Utilities.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Helpers/PartialPaymentHelper.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Admin/AdminMenu.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Admin/Settings.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Admin/CategoryDeposits.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Admin/ProductMeta.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Admin/PartialPaymentsListTable.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Admin/OrderDetailsMetaBox.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Frontend/ProductDeposit.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Frontend/CartHandler.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Frontend/CheckoutHandler.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Frontend/BlockSupport.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Frontend/MyAccountHandler.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Frontend/Emails.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Orders/CustomOrderType.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Orders/DeposetOrder.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Orders/PaymentSchedule.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Orders/PartialPaymentHandler.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Orders/RefundHandler.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Orders/PaymentPlans.php';
	}

	/**
	 * Load email classes after WooCommerce is loaded.
	 */
	private function load_email_classes() {
		require_once DEPOSET_PLUGIN_DIR . 'includes/Emails/DepositConfirmation.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Emails/PaymentReminder.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Emails/FinalPayment.php';
	}

	/**
	 * Initialize admin classes.
	 */
	private function init_admin() {
		if ( is_admin() ) {
			new Admin\AdminMenu();
			new Admin\Settings();
			new \Deposet\Install\Migration();
			new Admin\PlansAdmin();
			new Admin\CategoryDeposits();
			new Admin\ProductMeta();
			new Admin\PartialPaymentsListTable();
			new Admin\OrderDetailsMetaBox();
		}
	}

	/**
	 * Initialize frontend classes.
	 */
	private function init_frontend() {
		// Only initialize frontend if deposits are enabled
		if ( ! $this->is_deposits_enabled() ) {
			return;
		}

		if ( ! is_admin() ) {
			new Frontend\ProductDeposit();
			new Frontend\CartHandler();
			$checkout_handler = new Frontend\CheckoutHandler();
			new Frontend\MyAccountHandler();

			// Block (Store API) cart & checkout support, re-using the checkout handler.
			new Frontend\BlockSupport( $checkout_handler );
		}
		new Frontend\Emails();
	}

	/**
	 * Initialize email classes after WooCommerce is loaded.
	 */
	public function init_emails() {
		// Only initialize emails if deposits are enabled
		if ( ! $this->is_deposits_enabled() ) {
			return;
		}

		// Check if WooCommerce email classes are available
		if ( ! class_exists( 'WC_Email' ) ) {
			return;
		}

		// Load email classes.
		$this->load_email_classes();

		// Initialize the WooCommerce mailer so our email classes — registered via
		// the `woocommerce_email_classes` filter in Frontend\Emails — are
		// instantiated exactly once and their trigger hooks registered (including
		// during cron, when payment reminders are sent).
		//
		// NOTE: we must NOT `new` the email classes here as well. Each email's
		// constructor self-registers its trigger action, so a second set of
		// instances would attach a second listener and send duplicate emails.
		if ( function_exists( 'WC' ) && WC() ) {
			WC()->mailer();
		}
	}

	/**
	 * Initialize order classes.
	 */
	private function init_orders() {
		// Only initialize orders if deposits are enabled
		if ( ! $this->is_deposits_enabled() ) {
			return;
		}

		new Orders\CustomOrderType();
		new Orders\PaymentSchedule();
		new Orders\PartialPaymentHandler();
		new Orders\RefundHandler();
		new Orders\PaymentPlans();
	}

	/**
	 * Plugin activation.
	 */
	public function activate() {
		// Set default options.
		$this->set_default_options();

		// Flush rewrite rules.
		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation.
	 */
	public function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Set default plugin options.
	 */
	private function set_default_options() {
		$defaults = array(
			'deposet_enable'                => 'yes',
			'deposet_force_deposit'         => 'no',
			'deposet_require_login'         => 'no',
			'deposet_disable_roles'         => array(),
			'deposet_checkout_enabled'      => 'yes',
			'deposet_type'                  => 'percentage',
			'deposet_amount'                => '50',
			'deposet_default_selection'     => 'deposit',
			'deposet_stock_reduce'          => 'deposit',
			'deposet_deposit_base'          => 'subtotal',
			'deposet_disabled_gateways'     => array(),
		);

		foreach ( $defaults as $key => $value ) {
			if ( get_option( $key ) === false ) {
				add_option( $key, $value );
			}
		}
	}

	/**
	 * WooCommerce missing notice.
	 */
	public function woocommerce_missing_notice() {
		?>
		<div class="notice notice-error">
			<p><?php esc_html_e( 'Deposet requires WooCommerce to be installed and active.', 'deposet' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Add plugin action links.
	 *
	 * @param array $links Plugin action links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$settings_link = '<a href="' . admin_url( 'admin.php?page=deposet-settings' ) . '">' . __( 'Settings', 'deposet' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
}

/**
 * Initialize plugin.
 */
function deposet() {
	return DeposetPlugin::instance();
}

// Start the plugin.
deposet();