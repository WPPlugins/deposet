<?php
/**
 * Checkout Handler Class
 *
 * @package Deposet
 */

namespace Deposet\Frontend;

use Deposet\Helpers\Utilities;

defined( 'ABSPATH' ) || exit;

/**
 * CheckoutHandler class.
 */
class CheckoutHandler {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'add_order_item_meta' ), 10, 4 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'process_deposit_order' ), 10, 3 );
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'filter_payment_gateways' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'add_deposit_rows_to_order_details' ), 5 );
		add_filter( 'woocommerce_get_order_item_totals', array( $this, 'add_deposit_to_order_totals' ), 10, 3 );
		add_filter( 'woocommerce_order_formatted_line_subtotal', array( $this, 'modify_order_item_subtotal' ), 10, 3 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'modify_order_total_for_deposits' ), 10, 2 );
		add_action( 'woocommerce_thankyou', array( $this, 'modify_thankyou_order_summary' ), 5 );
		
		// Checkout page deposit functionality
		add_action( 'woocommerce_review_order_before_payment', array( $this, 'display_checkout_deposit_options' ), 10 );
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_checkout_deposit_meta' ), 10, 2 );
		add_filter( 'woocommerce_calculated_total', array( Utilities::class, 'capture_full_order_total' ), 1, 2 );
		add_filter( 'woocommerce_calculated_total', array( $this, 'apply_checkout_deposit_to_total' ), 100, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_scripts' ) );
	}

	/**
	 * Add deposit meta to order items.
	 *
	 * @param \WC_Order_Item_Product $item Order item.
	 * @param string                 $cart_item_key Cart item key.
	 * @param array                  $values Cart item values.
	 * @param \WC_Order              $order Order object.
	 */
	public function add_order_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( isset( $values['deposet']['enabled'] ) && $values['deposet']['enabled'] ) {
			$item->add_meta_data( '_deposet_enabled', 'yes', true );
			$item->add_meta_data( '_deposet_type', $values['deposet']['type'], true );
			$item->add_meta_data( '_deposet_amount', $values['deposet']['amount'], true );
			$item->add_meta_data( '_deposet_deposit_value', $values['deposet']['deposit_value'], true );
			$item->add_meta_data( '_deposet_remaining', $values['deposet']['remaining'], true );
			$item->add_meta_data( '_deposet_full_price', $values['deposet']['full_price'], true );

			// Payment-plan (installments) data.
			if ( ! empty( $values['deposet']['is_payment_plan'] ) ) {
				$item->add_meta_data( '_deposet_is_payment_plan', 'yes', true );
				$item->add_meta_data( '_deposet_installments', $values['deposet']['installments'], true );
				if ( ! empty( $values['deposet']['schedule_rows'] ) ) {
					$item->add_meta_data( '_deposet_plan_schedule', $values['deposet']['schedule_rows'], true );
				}
			}
		}
	}

	/**
	 * Modify order total for deposits.
	 *
	 * @param \WC_Order $order Order object.
	 * @param array     $data Order data.
	 */
	public function modify_order_total_for_deposits( $order, $data ) {
		if ( Utilities::order_uses_checkout_deposit( $order ) ) {
			$deposit_data = WC()->session->get( 'deposet_checkout_deposit_data' );

			if ( ! $deposit_data ) {
				return;
			}
		} elseif ( ! Utilities::order_has_product_deposit( $order ) ) {
			return;
		}

		// Whatever kind of deposit this is, the order total is the amount the
		// gateway is about to charge, so that is what gets recorded.
		$order->update_meta_data( '_deposet_deposit_amount', (float) $order->get_total() );
	}

	/**
	 * Modify thank you page order summary for deposit orders.
	 *
	 * @param int $order_id Order ID.
	 */
	public function modify_thankyou_order_summary( $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order || $order->get_meta( '_deposet_order' ) !== 'yes' ) {
			return;
		}

		$deposit_paid = $order->get_meta( '_deposet_deposit_paid' );
		$remaining = $order->get_meta( '_deposet_total_remaining' );

		if ( ! $deposit_paid || ! $remaining ) {
			return;
		}

		// Enqueue script and add inline JavaScript
		$this->enqueue_thankyou_script( $deposit_paid );
	}

	/**
	 * Enqueue script for thank you page modifications.
	 *
	 * @param float $deposit_paid Deposit amount paid.
	 */
	private function enqueue_thankyou_script( $deposit_paid ) {
		
		// Create inline script data
		$script_data = array(
			'depositAmount' => $deposit_paid,
			'currencySymbol' => get_woocommerce_currency_symbol(),
		);
		
		// Add inline script
		wp_add_inline_script( 'jquery', $this->deposit_price_set_in_total_overview( $script_data ) );
	}

	/**
	 * Get the JavaScript code for thank you page modifications.
	 *
	 * @param array $data Script data.
	 * @return string JavaScript code.
	 */
	private function deposit_price_set_in_total_overview( $data ) {
		$deposit_amount = esc_js( $data['depositAmount'] );
		$currency_symbol = esc_js( $data['currencySymbol'] );
		
		return "
		jQuery(document).ready(function($) {
			// Find the order overview section and modify the total
			var orderOverview = $('.woocommerce-order-overview');
			if (orderOverview.length) {
				var totalRow = orderOverview.find('li .woocommerce-Price-amount');
				if (totalRow.length) {
					var depositAmount = '{$deposit_amount}';
					var currencySymbol = '{$currency_symbol}';
					totalRow.html(depositAmount + currencySymbol);
				}
			}
		});";
	}

	/**
	 * Process deposit order.
	 *
	 * @param int       $order_id Order ID.
	 * @param array     $posted_data Posted data.
	 * @param \WC_Order $order Order object.
	 */
	public function process_deposit_order( $order_id, $posted_data, $order ) {
		try {
			$has_deposit = false;
			$total_remaining = 0;
			$total_deposit_paid = 0;
			$is_checkout_deposit = false;

			// Check if this is a checkout deposit order
			if ( $order->get_meta( '_deposet_checkout_deposit' ) === 'yes' ) {
				$is_checkout_deposit = true;
				$deposit_data = WC()->session->get( 'deposet_checkout_deposit_data' );
				
				if ( $deposit_data ) {
					$has_deposit = true;
					// The order total charged now is `due_today`; recording that keeps
					// the deposit sub-order and the "paid" figures in sync with the
					// money actually taken.
					$total_deposit_paid = isset( $deposit_data['due_today'] ) ? $deposit_data['due_today'] : $deposit_data['deposit_value'];
					$total_remaining = $deposit_data['remaining'];
					
					// Store checkout deposit data in order meta
					$order->update_meta_data( '_deposet_checkout_deposit_type', $deposit_data['type'] );
					$order->update_meta_data( '_deposet_checkout_deposit_amount', $deposit_data['amount'] );
					
					// Clear session data
					WC()->session->__unset( 'deposet_checkout_deposit_data' );
					WC()->session->__unset( 'deposet_checkout_option' );
				}
			} else {
				// Process product-based deposits.
				$deferred_products = 0;

				foreach ( $order->get_items() as $item ) {
					if ( $item->get_meta( '_deposet_enabled' ) === 'yes' ) {
						$has_deposit        = true;
						$deferred_products += (float) $item->get_meta( '_deposet_remaining' ) * $item->get_quantity();
					}
				}

				if ( $has_deposit ) {
					// The order total is what the gateway is charging right now, so
					// the balance left over is simply the rest of the real bill.
					$full_total         = Utilities::get_full_order_total( null, false );
					$total_deposit_paid = (float) $order->get_total();

					if ( $full_total > 0 && $full_total >= $total_deposit_paid ) {
						$total_remaining = $full_total - $total_deposit_paid;
					} else {
						// No captured total to work from: fall back to the products'
						// own remaining balances, as releases before 1.1.4 did.
						$total_remaining = $deferred_products;
					}

					$decimals        = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
					$total_remaining = max( 0, round( $total_remaining, $decimals ) );
				}
			}

			if ( $has_deposit ) {
				// Mark order as having deposit.
				$order->update_meta_data( '_deposet_order', 'yes' );
				$order->update_meta_data( '_deposet_total_remaining', $total_remaining );
				$order->update_meta_data( '_deposet_status', 'partial' );
				$order->update_meta_data( '_deposet_deposit_paid', $total_deposit_paid );
				
				if ( $is_checkout_deposit ) {
					$order->update_meta_data( '_deposet_is_checkout_deposit', 'yes' );
				}
				
				// Create payment schedule using PaymentSchedule class
				$payment_schedule = new \Deposet\Orders\PaymentSchedule();

				$plan_config = $this->get_order_payment_plan_config( $order );
				if ( $plan_config ) {
					$schedule = $payment_schedule->create_installment_schedule( $order, $total_deposit_paid, $total_remaining, $plan_config );
				} else {
					$schedule = $payment_schedule->create_payment_schedule( $order, $total_deposit_paid, $total_remaining );
				}

				// Create partial payment orders
				$this->create_partial_payment_orders( $order, $schedule );
				
				$order->save();

				// Add order note. This runs before the gateway takes any money, so it
				// records the schedule only - the payment is confirmed separately.
				$deposit_type_text = $is_checkout_deposit ? __( 'Checkout', 'deposet' ) : __( 'Product', 'deposet' );
				$order->add_order_note(
					sprintf(
						/* translators: 1: Deposit type, 2: Deposit amount, 3: Remaining amount */
						__( '%1$s deposit schedule created: %2$s due now, %3$s remaining. Awaiting payment confirmation from the payment gateway.', 'deposet' ),
						$deposit_type_text,
						wc_price( $total_deposit_paid ),
						wc_price( $total_remaining )
					)
				);
			}
		} catch ( Exception $e ) {
			$order->add_order_note( 
				sprintf( 
					/* translators: %s: error message */
					__( 'Deposet: Error processing deposit - %s', 'deposet' ), 
					$e->getMessage() 
				) 
			);
		}
	}

	/**
	 * Detect the payment-plan schedule rows from order items.
	 *
	 * @param \WC_Order $order Order object.
	 * @return array|null Schedule rows ({ percent, after, unit }) or null.
	 */
	private function get_order_payment_plan_config( $order ) {
		foreach ( $order->get_items() as $item ) {
			if ( 'yes' === $item->get_meta( '_deposet_is_payment_plan' ) ) {
				$rows = $item->get_meta( '_deposet_plan_schedule' );

				if ( is_array( $rows ) && count( $rows ) >= 2 ) {
					return $rows;
				}
			}
		}

		return null;
	}

	/**
	 * Create partial payment orders.
	 *
	 * @param \WC_Order $order Order object.
	 * @param array     $schedule Payment schedule.
	 */
	private function create_partial_payment_orders( $order, $schedule ) {
		try {
			$payment_schedule = new \Deposet\Orders\PaymentSchedule();
			
			foreach ( $schedule as $index => $payment_data ) {
				// Skip if not a valid payment data array
				if ( ! is_array( $payment_data ) || ! isset( $payment_data['type'] ) ) {
					continue;
				}
				
				// update payment name generation
				$payment_data['title'] = $this->generate_enhanced_payment_name( $order, $payment_data['type'], $payment_data );
				
				$partial_payment = $payment_schedule->create_partial_payment_order( $order, $payment_data );
				
				if ( $partial_payment ) {
					// Every partial payment starts unpaid. This runs on
					// woocommerce_checkout_order_processed, which fires *before* the
					// gateway's process_payment(), so no money has been taken yet.
					// The deposit is settled by PaymentSchedule::complete_deposit_sub_order()
					// once the payment is actually confirmed.
					$partial_payment->set_status( 'pending' );
					$partial_payment->save();
				}
			}
		} catch ( Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Deposet: Error creating partial payment orders - ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging guarded by WP_DEBUG.
			}
		}
	}

	/**
	 * Generate enhanced payment name.
	 *
	 * @param \WC_Order $order Order object.
	 * @param string    $payment_type Payment type.
	 * @param array     $payment_data Payment data.
	 * @return string
	 */
	private function generate_enhanced_payment_name( $order, $payment_type, $payment_data ) {
		$order_number = $order->get_order_number();
		
		// update payment name based on type
		if ( 'deposit' === $payment_type ) {
			/* translators: %s: order number */
			$name = sprintf( __( 'Deposit Payment for order %s', 'deposet' ), esc_html( $order_number ) );
		} elseif ( 'remaining' === $payment_type ) {
			/* translators: %s: order number */
			$name = sprintf( __( 'Remaining Payment for order %s', 'deposet' ), esc_html( $order_number ) );
		} elseif ( 0 === strpos( (string) $payment_type, 'installment' ) ) {
			$label = ! empty( $payment_data['title'] ) ? $payment_data['title'] : __( 'Installment Payment', 'deposet' );
			/* translators: 1: installment label, 2: order number */
			$name  = sprintf( __( '%1$s for order %2$s', 'deposet' ), $label, esc_html( $order_number ) );
		} else {
			/* translators: %s: order number */
			$name = sprintf( __( 'Partial Payment for order %s', 'deposet' ), esc_html( $order_number ) );
		}
		
		/**
		 * Filter the payment name for partial payments.
		 *
		 * @param string $name The payment name.
		 * @param \WC_Order $order Order object.
		 * @param string $payment_type Payment type.
		 * @param array $payment_data Payment data.
		 */
		return apply_filters( 'deposet_partial_payment_name', $name, $order, $payment_type, $payment_data );
	}

	/**
	 * Filter payment gateways based on settings.
	 *
	 * @param array $gateways Available payment gateways.
	 * @return array
	 */
	public function filter_payment_gateways( $gateways ) {
		if ( ! is_checkout() ) {
			return $gateways;
		}

		// Check if cart has deposit items.
		$has_deposit = false;
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( isset( $cart_item['deposet']['enabled'] ) && $cart_item['deposet']['enabled'] ) {
				$has_deposit = true;
				break;
			}
		}

		// Check if checkout deposit is selected. Runs inside the WooCommerce
		// checkout flow, which verifies its own nonce.
		if ( ! $has_deposit ) {
			$has_deposit = Utilities::checkout_deposit_selected();
		}

		if ( ! $has_deposit ) {
			return $gateways;
		}

		// Get disabled gateways.
		$disabled_gateways = get_option( 'deposet_disabled_gateways', array() );
		
		if ( empty( $disabled_gateways ) ) {
			return $gateways;
		}

		foreach ( $disabled_gateways as $gateway_id ) {
			if ( isset( $gateways[ $gateway_id ] ) ) {
				unset( $gateways[ $gateway_id ] );
			}
		}

		return $gateways;
	}

	/**
	 * Add deposit rows to order details table.
	 *
	 * @param \WC_Order $order Order object.
	 */
	public function add_deposit_rows_to_order_details( $order ) {
		if ( ! $order || $order->get_meta( '_deposet_order' ) !== 'yes' ) {
			return;
		}

		$deposit_paid = $order->get_meta( '_deposet_deposit_paid' );
		$remaining = $order->get_meta( '_deposet_total_remaining' );

		if ( ! $deposit_paid || ! $remaining ) {
			return;
		}

	}

	/**
	 * Add deposit information to order totals.
	 *
	 * @param array     $total_rows Order totals.
	 * @param \WC_Order $order Order object.
	 * @param string    $tax_display Tax display type.
	 * @return array
	 */
	public function add_deposit_to_order_totals( $total_rows, $order, $tax_display ) {
		if ( ! $order || $order->get_meta( '_deposet_order' ) !== 'yes' ) {
			return $total_rows;
		}

		$deposit_paid = $order->get_meta( '_deposet_deposit_paid' );
		$remaining = $order->get_meta( '_deposet_total_remaining' );

		if ( ! $deposit_paid || ! $remaining ) {
			return $total_rows;
		}

		// Insert deposit rows before the last row (Actions)
		$deposit_rows = array(
			'deposit_amount' => array(
				'label' => __( 'Deposit amount:', 'deposet' ),
				'value' => wc_price( $deposit_paid ),
			),
			'future_payment' => array(
				'label' => __( 'Future payment:', 'deposet' ),
				'value' => wc_price( $remaining ),
			),
		);

		// Insert before the last row
		$last_key = array_keys( $total_rows )[ count( $total_rows ) - 1 ];
		$last_row = $total_rows[ $last_key ];
		unset( $total_rows[ $last_key ] );

		$total_rows = array_merge( $total_rows, $deposit_rows, array( $last_key => $last_row ) );

		return $total_rows;
	}
	/**
	* Modify order item subtotal to show deposit info.
	*
	* @param string $subtotal Formatted subtotal.
	* @param \WC_Order_Item $item Order item.
	* @param \WC_Order $order Order object.
	* @return string
	*/
	public function modify_order_item_subtotal( $subtotal, $item, $order ) {
		if ( ! $order || $order->get_meta( '_deposet_order' ) !== 'yes' ) {
		return$subtotal;
		}
		
		
		// Check if this item has deposit enabled
		if ( $item->get_meta( '_deposet_enabled' ) !== 'yes' ) {
		return$subtotal;
		}
		
		
		$deposit_value = $item->get_meta( '_deposet_deposit_value' );
		if ( ! $deposit_value ) {
		return$subtotal;
		}
		
		
		// Add deposit info below the subtotal
		$subtotal.='<br><small style="color: #666; font-style: italic;">('.wc_price( $deposit_value ) .' '.esc_html__( 'Deposit', 'deposet' ) .')</small>';
		
		
		return$subtotal;
	}

	/**
	 * Display checkout deposit options on checkout page.
	 */
	public function display_checkout_deposit_options() {
		// Check if checkout deposits are enabled
		if ( ! \Deposet\Plans\PlanResolver::checkout_display_enabled() ) {
			return;
		}

		// Check if deposits are globally enabled
		if ( get_option( 'deposet_enable' ) !== 'yes' ) {
			return;
		}

		// Check if user can use deposits
		if ( ! Utilities::can_user_use_deposits( get_current_user_id() ) ) {
			return;
		}

		// Per-product deposits take precedence over the checkout-wide option.
		if ( Utilities::cart_has_product_deposit( WC()->cart ) ) {
			return;
		}

		// Pre-select whatever is actually in force, so a reload keeps the shopper's
		// own choice instead of snapping back to the store default.
		$default_selection = Utilities::get_selected_checkout_option();

		// Deposit figures + the amount actually charged today. The base (product
		// subtotal or full order total) follows the "Deposit Calculation Base"
		// setting.
		$deposit_data = Utilities::get_checkout_deposit_context( WC()->cart );

		if ( ! $deposit_data ) {
			return;
		}

		// Load template
		wc_get_template(
			'checkout-deposit-options.php',
			array(
				'deposit_data'      => $deposit_data,
				'default_selection' => $default_selection,
			),
			'deposet',
			DEPOSET_PLUGIN_DIR . 'templates/'
		);
	}

	/**
	 * Save checkout deposit meta to order.
	 *
	 * @param int   $order_id Order ID.
	 * @param array $posted_data Posted data.
	 */
	public function save_checkout_deposit_meta( $order_id, $posted_data ) {
		$order = wc_get_order( $order_id );

		if ( ! $order || ! Utilities::order_uses_checkout_deposit( $order ) ) {
			return;
		}

		// Mark order as having checkout deposit
		$order->update_meta_data( '_deposet_checkout_deposit', 'yes' );
		$order->save();
	}

	/**
	 * Apply checkout deposit to cart total.
	 *
	 * @param float    $total Cart total.
	 * @param \WC_Cart $cart Cart object.
	 * @return float
	 */
	public function apply_checkout_deposit_to_total( $total, $cart ) {
		Utilities::remember_pricing_eligibility();

		// Enabled, allowed for this shopper, no per-product deposits in the cart,
		// and the deposit option is the one in force. The selection falls back to
		// the store default, which is what the radio buttons render pre-selected.
		if ( ! Utilities::checkout_deposit_selected( $cart ) ) {
			return $total;
		}

		// `$total` is the authoritative full total at this point in the filter
		// chain. Re-capture it so the display paths, which read the captured copy,
		// work from exactly the figure the charge was derived from even if another
		// plugin altered the total after our early capture ran.
		Utilities::capture_full_order_total( $total, $cart );

		// Deposit figures for the current cart. `due_today` already accounts for
		// the chosen calculation base: in 'subtotal' mode shipping/tax/fees are
		// added in full on top of the deposit, in 'order_total' mode they are part
		// of the amount the deposit percentage was taken from.
		$deposit_data = Utilities::get_checkout_deposit_context( $cart, $total );

		if ( ! $deposit_data ) {
			return $total;
		}

		// Store deposit info in session for order processing and display.
		WC()->session->set( 'deposet_checkout_deposit_data', $deposit_data );

		// Charge exactly what the "Pay Deposit" option showed the shopper.
		return $deposit_data['due_today'];
	}

	/**
	 * Enqueue checkout scripts.
	 */
	public function enqueue_checkout_scripts() {
		if ( ! is_checkout() ) {
			return;
		}

		// Check if checkout deposits are enabled
		if ( ! \Deposet\Plans\PlanResolver::checkout_display_enabled() ) {
			return;
		}

		wp_enqueue_script(
			'deposet-checkout',
			DEPOSET_PLUGIN_URL . 'assets/js/checkout.js',
			array( 'jquery', 'wc-checkout' ),
			DEPOSET_VERSION,
			true
		);

		wp_localize_script(
			'deposet-checkout',
			'deposetCheckout',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'deposet-checkout-nonce' ),
			)
		);
	}
}