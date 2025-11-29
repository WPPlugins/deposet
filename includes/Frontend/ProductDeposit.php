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

		$deposit_data = $this->get_deposit_data( $product );
		
		if ( ! $deposit_data ) {
			return;
		}

		$force_deposit = get_post_meta( $product->get_id(), '_deposet_force', true ) === 'yes' || get_option( 'deposet_force_deposit' ) === 'yes';
		$default_selection = get_option( 'deposet_default_selection', 'deposit' );

		wc_get_template(
			'product-deposit-options.php',
			array(
				'product'           => $product,
				'deposit_data'      => $deposit_data,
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
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return false;
		}

		// Check if deposits are globally enabled.
		if ( get_option( 'deposet_enable' ) !== 'yes' ) {
			return false;
		}

		// Check if user needs to be logged in.
		if ( get_option( 'deposet_require_login' ) === 'yes' && ! is_user_logged_in() ) {
			return false;
		}

		// Check user role restrictions.
		if ( is_user_logged_in() ) {
			$disabled_roles = get_option( 'deposet_disable_roles', array() );
			$user = wp_get_current_user();
			
			if ( ! empty( $disabled_roles ) && array_intersect( $disabled_roles, $user->roles ) ) {
				return false;
			}
		}

		// Check if product inherits global settings
		$inherit_global = get_post_meta( $product->get_id(), '_deposet_inherit', true );
		$global_enabled = get_option( 'deposet_enable', 'no' );
		
		// If no inherit setting exists, default to inherit if global deposits are enabled
		if ( empty( $inherit_global ) ) {
			$inherit_global = ( $global_enabled === 'yes' ) ? 'yes' : 'no';
		}
		
		if ( $inherit_global === 'yes' ) {
			// Use global settings - check category rules first, then global default
			if ( $this->has_category_deposit( $product ) ) {
				return true;
			}
			// Use global setting - if global is enabled, deposits should be available
			return ( $global_enabled === 'yes' );
		}

		// Product-specific settings (override mode)
		$product_enabled = get_post_meta( $product->get_id(), '_deposet_enable', true );
		
		// If product explicitly enables deposits, return true.
		if ( $product_enabled === 'yes' ) {
			return true;
		}
		
		// If product explicitly disables deposits, return false.
		if ( $product_enabled === 'no' ) {
			return false;
		}

		// If no product setting in override mode, check category rules as fallback
		if ( $this->has_category_deposit( $product ) ) {
			return true;
		}

		// If no specific settings found, check if global deposits are enabled
		return ( $global_enabled === 'yes' );
	}

	/**
	 * Check if product has category deposit rule.
	 *
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	private function has_category_deposit( $product ) {
		$category_ids = $product->get_category_ids();
		$rules        = get_option( 'deposet_category_rules', array() );

		if ( empty( $rules ) || empty( $category_ids ) ) {
			return false;
		}

		foreach ( $rules as $rule ) {
			if ( isset( $rule['category_id'] ) && in_array( $rule['category_id'], $category_ids, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get deposit data for product.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array|false
	 */
	private function get_deposit_data( $product ) {
		$product_id = $product->get_id();
		$price      = $product->get_price();

		if ( ! $price ) {
			return false;
		}

		// Check if product inherits global settings
		$inherit_global = get_post_meta( $product_id, '_deposet_inherit', true );
		$global_enabled = get_option( 'deposet_enable', 'no' );
		
		// If no inherit setting exists, default to inherit if global deposits are enabled
		if ( empty( $inherit_global ) ) {
			$inherit_global = ( $global_enabled === 'yes' ) ? 'yes' : 'no';
		}
		
		if ( $inherit_global === 'yes' ) {
			// Use global settings - check category first, then global
			$category_deposit = $this->get_category_deposit( $product );
			
			if ( $category_deposit ) {
				$deposit_type   = $category_deposit['type'];
				$deposit_amount = $category_deposit['amount'];
			} else {
				$deposit_type   = get_option( 'deposet_type', 'percentage' );
				$deposit_amount = get_option( 'deposet_amount', '50' );
			}
		} else {
			// Use product-specific settings override from global settings
			$deposit_type   = get_post_meta( $product_id, '_deposet_type', true );
			$deposit_amount = get_post_meta( $product_id, '_deposet_amount', true );

			// If no product settings in override mode, use category or global settings as fallback
			if ( empty( $deposit_type ) ) {
				$category_deposit = $this->get_category_deposit( $product );
				
				if ( $category_deposit ) {
					$deposit_type   = $category_deposit['type'];
					$deposit_amount = $category_deposit['amount'];
				} else {
					$deposit_type   = get_option( 'deposet_type', 'percentage' );
					$deposit_amount = get_option( 'deposet_amount', '50' );
				}
			}
		}

		if ( ! $deposit_amount ) {
			return false;
		}

		// Calculate deposit amount.
		if ( 'percentage' === $deposit_type ) {
			$deposit_value = ( $price * $deposit_amount ) / 100;
		} else {
			$deposit_value = min( $deposit_amount, $price );
		}

		$remaining = $price - $deposit_value;

		return array(
			'type'           => $deposit_type,
			'amount'         => $deposit_amount,
			'deposit_value'  => $deposit_value,
			'remaining'      => $remaining,
			'total'          => $price,
		);
	}

	/**
	 * Get category deposit rule.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array|false
	 */
	private function get_category_deposit( $product ) {
		$category_ids = $product->get_category_ids();
		$rules        = get_option( 'deposet_category_rules', array() );

		if ( empty( $rules ) || empty( $category_ids ) ) {
			return false;
		}

		foreach ( $rules as $rule ) {
			if ( isset( $rule['category_id'] ) && isset( $rule['deposit_type'] ) && isset( $rule['deposit_amount'] ) && in_array( $rule['category_id'], $category_ids, true ) ) {
				return array(
					'type'   => $rule['deposit_type'],
					'amount' => $rule['deposit_amount'],
				);
			}
		}

		return false;
	}
}