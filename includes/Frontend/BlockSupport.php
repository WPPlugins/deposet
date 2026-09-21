<?php
/**
 * Block Cart & Checkout Support
 *
 * Adds WooCommerce Block (Store API) cart and checkout support for deposits,
 * mirroring the behaviour of the classic cart/checkout handlers.
 *
 * @package Deposet
 */

namespace Deposet\Frontend;

use Deposet\Helpers\Utilities;

defined( 'ABSPATH' ) || exit;

/**
 * BlockSupport class.
 */
class BlockSupport {

	/**
	 * Store API namespace used for the cart extension data and update callback.
	 */
	const NAMESPACE = 'deposet';

	/**
	 * Reference to the classic checkout handler (re-used for order processing).
	 *
	 * @var CheckoutHandler|null
	 */
	private $checkout_handler;

	/**
	 * Constructor.
	 *
	 * @param CheckoutHandler|null $checkout_handler Existing checkout handler instance.
	 */
	public function __construct( $checkout_handler = null ) {
		$this->checkout_handler = $checkout_handler;

		add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_block_assets' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'process_block_order' ), 20 );
	}

	/**
	 * Register Store API cart extension data and update callback.
	 */
	public function register_store_api() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'cart',
				'namespace'       => self::NAMESPACE,
				'data_callback'   => array( $this, 'get_cart_extension_data' ),
				'schema_callback' => array( $this, 'get_cart_extension_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);

		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback(
				array(
					'namespace' => self::NAMESPACE,
					'callback'  => array( $this, 'handle_store_api_update' ),
				)
			);
		}
	}

	/**
	 * Build the deposit data exposed to the cart/checkout blocks.
	 *
	 * @return array
	 */
	public function get_cart_extension_data() {
		$data = array(
			'available'           => false,
			'has_product_deposit' => false,
			'type'                => '',
			'amount'              => '',
			'deposit_value'       => 0,
			'due_today'           => 0,
			'extras'              => 0,
			'remaining'           => 0,
			'total'               => 0,
			'selected_option'     => '',
			'default_selection'   => (string) \Deposet\Plans\PlanResolver::store_default_selection(),
			'deposit_value_html'  => '',
			'due_today_html'      => '',
			'remaining_html'      => '',
			'total_html'          => '',
			'product_due_html'    => '',
			'product_future_html' => '',
		);

		// Respect the global deposit toggle. (Product-level deposit breakdowns are
		// always shown below; only the checkout-wide store default is gated by the
		// display-location setting, further down.)
		if ( 'yes' !== get_option( 'deposet_enable' ) ) {
			return $data;
		}

		if ( ! Utilities::can_user_use_deposits( get_current_user_id() ) ) {
			return $data;
		}

		if ( ! WC()->cart ) {
			return $data;
		}

		// Product-based deposits take priority over the checkout-wide deposit.
		// `due_today` is the amount the place-order button will charge, so it
		// already includes non-deposit items and the upfront share of
		// shipping/tax/fees.
		$breakdown = Utilities::get_cart_deposit_breakdown( WC()->cart );

		if ( $breakdown ) {
			$data['has_product_deposit'] = true;
			$data['product_due_html']    = wp_strip_all_tags( wc_price( $breakdown['due_today'] ) );
			$data['product_future_html'] = wp_strip_all_tags( wc_price( $breakdown['deferred_total'] ) );
			return $data;
		}

		// Checkout-wide deposit option — only when the merchant surfaces the store
		// default at checkout.
		if ( ! \Deposet\Plans\PlanResolver::checkout_display_enabled() ) {
			return $data;
		}

		// Deposit figures for the current cart, including `due_today` (what is
		// charged now) and `full_total` (the real order total).
		$deposit_data = Utilities::get_checkout_deposit_context( WC()->cart );

		if ( ! $deposit_data ) {
			return $data;
		}

		$due_today  = isset( $deposit_data['due_today'] ) ? (float) $deposit_data['due_today'] : (float) $deposit_data['deposit_value'];
		$full_total = isset( $deposit_data['full_total'] ) ? (float) $deposit_data['full_total'] : (float) $deposit_data['total'];

		$data['available']          = true;
		$data['type']               = (string) $deposit_data['type'];
		$data['amount']             = (string) $deposit_data['amount'];
		$data['deposit_value']      = (float) $deposit_data['deposit_value'];
		$data['due_today']          = $due_today;
		$data['extras']             = isset( $deposit_data['extras'] ) ? (float) $deposit_data['extras'] : 0.0;
		$data['remaining']          = (float) $deposit_data['remaining'];
		$data['total']              = $full_total;
		$data['deposit_value_html'] = wp_strip_all_tags( wc_price( $deposit_data['deposit_value'] ) );
		$data['due_today_html']     = wp_strip_all_tags( wc_price( $due_today ) );
		$data['remaining_html']     = wp_strip_all_tags( wc_price( $deposit_data['remaining'] ) );
		$data['total_html']         = wp_strip_all_tags( wc_price( $full_total ) );

		// Same resolver the totals use, so the highlighted option always matches
		// the amount the block is showing.
		$data['selected_option'] = Utilities::get_selected_checkout_option();

		return $data;
	}

	/**
	 * Schema for the cart extension data.
	 *
	 * @return array
	 */
	public function get_cart_extension_schema() {
		$string  = array( 'type' => array( 'string' ), 'readonly' => true );
		$boolean = array( 'type' => array( 'boolean' ), 'readonly' => true );
		$number  = array( 'type' => array( 'number' ), 'readonly' => true );

		return array(
			'available'           => array( 'description' => __( 'Whether a checkout deposit option is available.', 'deposet' ) ) + $boolean,
			'has_product_deposit' => array( 'description' => __( 'Whether the cart contains product-level deposits.', 'deposet' ) ) + $boolean,
			'type'                => array( 'description' => __( 'Deposit type.', 'deposet' ) ) + $string,
			'amount'              => array( 'description' => __( 'Configured deposit amount.', 'deposet' ) ) + $string,
			'deposit_value'       => array( 'description' => __( 'Calculated deposit value.', 'deposet' ) ) + $number,
			'due_today'           => array( 'description' => __( 'Amount charged today when paying a deposit.', 'deposet' ) ) + $number,
			'extras'              => array( 'description' => __( 'Shipping, tax and fees charged upfront on top of the deposit.', 'deposet' ) ) + $number,
			'remaining'           => array( 'description' => __( 'Remaining balance.', 'deposet' ) ) + $number,
			'total'               => array( 'description' => __( 'Full order total.', 'deposet' ) ) + $number,
			'selected_option'     => array( 'description' => __( 'Currently selected payment option.', 'deposet' ) ) + $string,
			'default_selection'   => array( 'description' => __( 'Default payment option.', 'deposet' ) ) + $string,
			'deposit_value_html'  => array( 'description' => __( 'Formatted deposit value.', 'deposet' ) ) + $string,
			'due_today_html'      => array( 'description' => __( 'Formatted amount charged today.', 'deposet' ) ) + $string,
			'remaining_html'      => array( 'description' => __( 'Formatted remaining balance.', 'deposet' ) ) + $string,
			'total_html'          => array( 'description' => __( 'Formatted full total.', 'deposet' ) ) + $string,
			'product_due_html'    => array( 'description' => __( 'Formatted amount due today for product deposits.', 'deposet' ) ) + $string,
			'product_future_html' => array( 'description' => __( 'Formatted future payment for product deposits.', 'deposet' ) ) + $string,
		);
	}

	/**
	 * Handle the Store API update callback when the shopper changes the option.
	 *
	 * @param array $data Posted data ({ option: 'deposit'|'full' }).
	 */
	public function handle_store_api_update( $data ) {
		if ( ! isset( $data['option'] ) || ! WC()->session ) {
			return;
		}

		$option = sanitize_text_field( $data['option'] );

		if ( ! in_array( $option, array( 'full', 'deposit' ), true ) ) {
			return;
		}

		WC()->session->set( 'deposet_checkout_option', $option );

		// Recalculate totals so the deposit is reflected immediately.
		if ( WC()->cart ) {
			WC()->cart->calculate_totals();
		}
	}

	/**
	 * Process a block (Store API) checkout order for deposits.
	 *
	 * The classic `woocommerce_checkout_order_processed` hook does not fire for
	 * Store API orders, so we replicate the relevant steps here.
	 *
	 * @param \WC_Order $order Order object.
	 */
	public function process_block_order( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		if ( Utilities::order_uses_checkout_deposit( $order ) ) {
			// Ensure the deposit data is available for the processing routine.
			if ( WC()->session && ! WC()->session->get( 'deposet_checkout_deposit_data' ) ) {
				// Derived from the order, not the cart: this runs late in the Store
				// API request and must not depend on the cart still being intact.
				$deposit_data = Utilities::get_order_deposit_context( $order );

				if ( $deposit_data ) {
					WC()->session->set( 'deposet_checkout_deposit_data', $deposit_data );
				}
			}

			$order->update_meta_data( '_deposet_checkout_deposit', 'yes' );
			$order->save();
		}

		if ( $this->checkout_handler instanceof CheckoutHandler ) {
			$this->checkout_handler->process_deposit_order( $order->get_id(), array(), $order );
		}
	}

	/**
	 * Enqueue the block integration script on cart/checkout pages.
	 */
	public function enqueue_block_assets() {
		if ( ! function_exists( 'is_checkout' ) ) {
			return;
		}

		if ( ! is_checkout() && ! is_cart() ) {
			return;
		}

		if ( 'yes' !== get_option( 'deposet_enable' ) ) {
			return;
		}

		// Ensure deposit styles are present on both the cart and checkout blocks.
		wp_enqueue_style(
			'deposet-frontend',
			DEPOSET_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			DEPOSET_VERSION
		);

		wp_enqueue_script(
			'deposet-blocks',
			DEPOSET_PLUGIN_URL . 'assets/js/blocks-checkout.js',
			array(
				'wp-element',
				'wp-plugins',
				'wp-i18n',
				'wp-html-entities',
				'wc-blocks-checkout',
			),
			DEPOSET_VERSION,
			true
		);

		// Register the JSON translations for the block script. Without this the
		// strings inside blocks-checkout.js stay in English on the Cart and
		// Checkout blocks even when the .po/.mo files are fully translated.
		// The plugin's own /languages folder is checked first (Loco Translate's
		// "Author" location); WordPress falls back to wp-content/languages/plugins/.
		wp_set_script_translations(
			'deposet-blocks',
			'deposet',
			DEPOSET_PLUGIN_DIR . 'languages'
		);

		wp_localize_script(
			'deposet-blocks',
			'deposetBlocks',
			array(
				'checkoutEnabled' => \Deposet\Plans\PlanResolver::checkout_display_enabled(),
			)
		);
	}
}
