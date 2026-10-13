<?php
/**
 * Product Deposit Frontend Class
 *
 * @package Deposet
 */

namespace Deposet\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * ProductDeposit class.
 */
class ProductDeposit {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'display_deposit_options' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Enqueue frontend scripts.
	 */
	public function enqueue_scripts() {
		if ( ! is_product() && ! is_checkout() ) {
			return;
		}

		wp_enqueue_style(
			'deposet-frontend',
			DEPOSET_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			DEPOSET_VERSION
		);

		wp_enqueue_script(
			'deposet-frontend',
			DEPOSET_PLUGIN_URL . 'assets/js/frontend.js',
			array( 'jquery' ),
			DEPOSET_VERSION,
			true
		);

		wp_localize_script(
			'deposet-frontend',
			'deposetData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'deposet-nonce' ),
			)
		);
	}

	/**
	 * Display deposit options on product page.
	 */
	public function display_deposit_options() {
		global $product;

		if ( ! $this->is_deposit_enabled( $product ) ) {
			return;
		}

		// Every plan available for this product becomes a selectable option
		// (e.g. a 3-month and a 6-month installment plan).
		$plans = \Deposet\Plans\PlanResolver::plans_for_product( $product );

		if ( empty( $plans ) ) {
			return;
		}

		$force_deposit     = \Deposet\Plans\PlanResolver::is_force_for_product( $product );
		$default_selection = \Deposet\Plans\PlanResolver::default_selection_for_product( $product );

		wc_get_template(
			'product-deposit-options.php',
			array(
				'product'           => $product,
				'plans'             => $plans,
				'force_deposit'     => $force_deposit,
				'default_selection' => $default_selection,
			),
			'deposet',
			DEPOSET_PLUGIN_DIR . 'templates/'
		);
	}

	/**
	 * Check if deposit is enabled for product.
	 *
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	private function is_deposit_enabled( $product ) {
		return \Deposet\Plans\PlanResolver::is_enabled_for_product( $product );
	}
}