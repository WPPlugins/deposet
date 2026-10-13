<?php
/**
 * Payment Schedule Handler Class
 *
 * @package Deposet
 */

namespace Deposet\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * PaymentSchedule class.
 */
class PaymentSchedule {

	/**
	 * Constructor.
	 */
	/**
	 * Ids of orders whose checkout request is still in flight.
	 *
	 * @var int[]
	 */
	private static $orders_in_checkout = array();

	public function __construct() {
		// Note which orders are mid-checkout, before any gateway runs.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'mark_order_in_checkout' ), 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'mark_order_in_checkout' ), 1 );

		// Handle order status changes for both parent and sub orders
		add_action( 'woocommerce_order_status_changed', array( $this, 'handle_order_status_change' ), 10, 3 );
		
		// Handle payment completion events
		add_action( 'woocommerce_payment_complete', array( $this, 'handle_payment_complete' ) );

		// Offline gateways (BACS, cheque, COD) never fire woocommerce_payment_complete,
		// so settle the deposit when the parent order is moved to a paid status.
		add_action( 'woocommerce_order_status_processing', array( $this, 'maybe_complete_deposit_sub_order' ), 1 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'maybe_complete_deposit_sub_order' ), 1 );
		
		// Handle order completion specifically
		add_action( 'woocommerce_order_status_completed', array( $this, 'handle_order_completed' ), 9 );
		
		// Handle processing status changes
		add_action( 'woocommerce_order_status_processing', array( $this, 'handle_order_processing' ) );
		
		// Convert processing orders to partially-paid if they have pending sub orders
		add_action( 'woocommerce_order_status_processing', array( $this, 'convert_processing_to_partially_paid' ), 5 );
		
		// Control stock reduction behavior for partial payments
		add_filter( 'woocommerce_payment_complete_reduce_order_stock', array( $this, 'handle_stock_reduction' ), 10, 2 );
		
		// Override payment complete order status for deposit orders
		add_filter( 'woocommerce_payment_complete_order_status', array( $this, 'handle_payment_complete_status' ), 1000, 2 );
		
		// Handle new order creation
		add_action( 'woocommerce_new_order', array( $this, 'handle_new_order_creation' ), 10, 1 );
		
		// Handle checkout order processing
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'handle_checkout_order_processed' ), 10, 1 );
		
	}

	/**
	 * Record that an order is being created by a checkout request right now.
	 *
	 * Fired before the gateway runs, by both the classic checkout and the Store
	 * API, so anything that happens to the order later in the same request is part
	 * of that checkout rather than a shop manager's own action.
	 *
	 * @param int|\WC_Order $order Order id (classic checkout) or object (Store API).
	 */
	public function mark_order_in_checkout( $order ) {
		$order = is_numeric( $order ) ? wc_get_order( $order ) : $order;

		if ( $order instanceof \WC_Order && ! in_array( $order->get_id(), self::$orders_in_checkout, true ) ) {
			self::$orders_in_checkout[] = $order->get_id();
		}
	}

	/**
	 * Create payment schedule for order.
	 *
	 * @param \WC_Order $order Order object.
	 * @param float     $deposit_amount Deposit amount.
	 * @param float     $remaining_amount Remaining amount.
	 * @return array Payment schedule.
	 */
	public function create_payment_schedule( $order, $deposit_amount, $remaining_amount ) {
		$schedule = array();

		// Enhanced schedule structure - use indexed array for better sequence logic
		$deposit_data = array(
			'id'    => '',
			'title' => __( 'Deposit', 'deposet' ),
			'type'  => 'deposit',
			'total' => $deposit_amount,
			'date'  => current_time( 'mysql' ),
			'status' => 'pending',
		);
		
		// Add deposit payment to indexed array
		$schedule[] = $deposit_data;

		// Add remaining payment
		if ( $remaining_amount > 0 ) {
			$remaining_data = array(
				'id'    => '',
				'title' => __( 'Remaining Balance', 'deposet' ),
				'type'  => 'remaining',
				'total' => $remaining_amount,
				'date'  => current_time( 'mysql' ),
				'status' => 'pending',
			);
			
			$schedule[] = $remaining_data;
		}

		/**
		 * Filter the payment schedule before saving.
		 *
		 * @param array $schedule Payment schedule.
		 * @param \WC_Order $order Order object.
		 * @param float $deposit_amount Deposit amount.
		 * @param float $remaining_amount Remaining amount.
		 */
		$schedule = apply_filters( 'deposet_payment_schedule', $schedule, $order, $deposit_amount, $remaining_amount );

		// Store schedule in order meta
		$order->update_meta_data( '_deposet_payment_schedule', $schedule );
		$order->update_meta_data( '_deposet_deposit_amount', $deposit_amount );
		$order->update_meta_data( '_deposet_remaining_amount', $remaining_amount );
		$order->update_meta_data( '_deposet_deposit_status', 'no' );
		$order->update_meta_data( '_deposet_remaining_status', 'no' );
		$order->save();

		/**
		 * Action fired when payment schedule is created.
		 *
		 * @param \WC_Order $order Order object.
		 * @param array $schedule Payment schedule.
		 */
		do_action( 'deposet_payment_schedule_created', $order, $schedule );

		return $schedule;
	}

	/**
	 * Create an installment payment schedule for an order.
	 *
	 * First entry (type "deposit") is due today; the remaining balance is split
	 * equally across the future installments, each with a calculated due date.
	 *
	 * @param \WC_Order $order            Order object.
	 * @param float     $deposit_amount   Amount due today (first installment).
	 * @param float     $remaining_amount Remaining balance to split.
	 * @param array     $config           { count, interval, interval_count }.
	 * @return array Payment schedule.
	 */
	public function create_installment_schedule( $order, $deposit_amount, $remaining_amount, $rows ) {
		$rows     = array_values( (array) $rows );
		$count    = count( $rows );
		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;

		$schedule = array();

		// First installment — due today (row 0).
		$schedule[] = array(
			'id'       => '',
			'index'    => 0,
			'title'    => sprintf(
				/* translators: %d: total installments */
				__( 'Installment 1 of %d', 'deposet' ),
				$count
			),
			'type'     => 'deposit',
			'total'    => $deposit_amount,
			'date'     => current_time( 'mysql' ),
			'due_date' => current_time( 'mysql' ),
			'status'   => 'pending',
		);

		// Future installments — split the remaining balance by each row's share.
		$future      = array_slice( $rows, 1 );
		$future_n    = count( $future );
		$rest_pct    = array_sum( array_column( $future, 'percent' ) );
		$rest_pct    = $rest_pct > 0 ? $rest_pct : 1;
		$allocated   = 0;
		$cursor      = current_time( 'timestamp' );
		$unit_map    = array(
			'day'   => 'days',
			'week'  => 'weeks',
			'month' => 'months',
		);

		foreach ( $future as $k => $row ) {
			$index = $k + 1;
			$units = max( 0, (int) $row['after'] );
			$word  = isset( $unit_map[ $row['unit'] ] ) ? $unit_map[ $row['unit'] ] : 'months';
			$cursor = strtotime( "+{$units} {$word}", $cursor );

			if ( $k === $future_n - 1 ) {
				$amount = round( $remaining_amount - $allocated, $decimals );
			} else {
				$amount     = round( $remaining_amount * ( (float) $row['percent'] / $rest_pct ), $decimals );
				$allocated += $amount;
			}

			$schedule[] = array(
				'id'       => '',
				'index'    => $index,
				'title'    => sprintf(
					/* translators: 1: installment number, 2: total installments */
					__( 'Installment %1$d of %2$d', 'deposet' ),
					$index + 1,
					$count
				),
				'type'     => 'installment-' . $index,
				'total'    => $amount,
				'date'     => current_time( 'mysql' ),
				'due_date' => gmdate( 'Y-m-d H:i:s', $cursor ),
				'status'   => 'pending',
			);
		}

		/**
		 * Filter the installment schedule before saving.
		 *
		 * @param array     $schedule         Schedule entries.
		 * @param \WC_Order $order            Order object.
		 * @param float     $deposit_amount   Amount due today.
		 * @param float     $remaining_amount Remaining balance.
		 * @param array     $rows             Schedule rows.
		 */
		$schedule = apply_filters( 'deposet_installment_schedule', $schedule, $order, $deposit_amount, $remaining_amount, $rows );

		$order->update_meta_data( '_deposet_payment_schedule', $schedule );
		$order->update_meta_data( '_deposet_deposit_amount', $deposit_amount );
		$order->update_meta_data( '_deposet_remaining_amount', $remaining_amount );
		$order->update_meta_data( '_deposet_deposit_status', 'no' );
		$order->update_meta_data( '_deposet_remaining_status', 'no' );
		$order->update_meta_data( '_deposet_is_installment_plan', 'yes' );
		$order->update_meta_data( '_deposet_installment_count', $count );
		$order->save();

		do_action( 'deposet_payment_schedule_created', $order, $schedule );

		return $schedule;
	}

	/**
	 * Create partial payment order.
	 *
	 * @param \WC_Order $parent_order Parent order.
	 * @param array     $payment_data Payment data.
	 * @return \DeposetOrder|false
	 */
	public function create_partial_payment_order( $parent_order, $payment_data ) {
		try {
			$partial_payment = new DeposetOrder();
			
			// Set basic order data
			$partial_payment->set_parent_id( $parent_order->get_id() );
			$partial_payment->set_customer_id( $parent_order->get_customer_id() );
			$partial_payment->set_currency( $parent_order->get_currency() );
			$partial_payment->set_prices_include_tax( $parent_order->get_prices_include_tax() );
			$partial_payment->set_customer_ip_address( $parent_order->get_customer_ip_address() );
			$partial_payment->set_customer_user_agent( $parent_order->get_customer_user_agent() );
			$partial_payment->set_created_via( 'checkout' );
			$partial_payment->set_cart_hash( $parent_order->get_cart_hash() );
			
			// Copy payment method from parent order
			$partial_payment->set_payment_method( $parent_order->get_payment_method() );
			$partial_payment->set_payment_method_title( $parent_order->get_payment_method_title() );

			// Set payment type
			$partial_payment->update_meta_data( '_deposet_payment_type', $payment_data['type'] );
			$partial_payment->update_meta_data( '_deposet_payment_amount', $payment_data['total'] );

			// Store the due date for installments (used by reminders / My Account).
			if ( ! empty( $payment_data['due_date'] ) ) {
				$partial_payment->update_meta_data( '_deposet_due_date', $payment_data['due_date'] );
			}

			// Set order total
			$partial_payment->set_total( $payment_data['total'] );

			// Create order item
			$item = new \WC_Order_Item_Product();
			$item->set_name( $payment_data['title'] );
			$item->set_quantity( 1 );
			$item->set_total( $payment_data['total'] );
			$item->set_subtotal( $payment_data['total'] );
			$partial_payment->add_item( $item );
			$partial_payment->calculate_totals();
			$partial_payment->set_status( 'pending' );
			
			// Update post status directly
			wp_update_post( array(
				'ID' => $partial_payment->get_id(),
				'post_status' => 'publish',
				'post_password' => '', 
			) );

			// Save order
			$order_id = $partial_payment->save();

			if ( $order_id ) {
				// Update payment schedule with order ID
				$this->update_payment_schedule_id( $parent_order, $payment_data['type'], $order_id );
				
				// Derive the parent status from the sub orders. Creating a partial
				// payment is not a payment, so the parent must not be forced to
				// partially-paid here - that also back-dates date_paid on an unpaid order.
				$this->update_parent_order_status_based_on_sub_orders( $parent_order );
				
				return $partial_payment;
			}

			return false;
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Update payment schedule with order ID.
	 *
	 * @param \WC_Order $order Order object.
	 * @param string    $payment_type Payment type.
	 * @param int       $order_id Order ID.
	 */
	private function update_payment_schedule_id( $order, $payment_type, $order_id ) {
		$schedule = $order->get_meta( '_deposet_payment_schedule', true );
		
		if ( is_array( $schedule ) ) {
			foreach ( $schedule as $index => $payment ) {
				if ( isset( $payment['type'] ) && $payment['type'] === $payment_type ) {
					$schedule[ $index ]['id'] = $order_id;
					break;
				}
			}
			
			$order->update_meta_data( '_deposet_payment_schedule', $schedule );
			$order->save();
			
			/**
			 * Action fired when payment schedule is updated with sub order ID.
			 *
			 * @param \WC_Order $order Parent order object.
			 * @param string $payment_type Payment type.
			 * @param int $order_id Sub order ID.
			 * @param array $schedule Updated payment schedule.
			 */
			do_action( 'deposet_payment_schedule_updated', $order, $payment_type, $order_id, $schedule );
		}
	}

	/**
	 * Handle order status change.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $old_status Old status.
	 * @param string    $new_status New status.
	 */
	public function handle_order_status_change( $order_id, $old_status, $new_status ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			return;
		}

		// Handle partial payment orders
		if ( 'deposet_payment' === $order->get_type() ) {
			$this->handle_partial_payment_status_change( $order, $old_status, $new_status );
			
			// Also handle automatic status update for sub orders
			$parent_order = wc_get_order( $order->get_parent_id() );
			if ( $parent_order && $parent_order->get_meta( '_deposet_order' ) === 'yes' ) {
				// Only update if parent order is saved to database
				if ( $parent_order->get_id() ) {
					$this->update_parent_order_status_based_on_sub_orders( $parent_order );
					$parent_order->save();
				}
			}
		} else {
			// Handle main order status changes
			$this->handle_main_order_status_change( $order, $old_status, $new_status );
		}
	}

	/**
	 * Handle partial payment status change.
	 *
	 * @param \DeposetOrder $order Order object.
	 * @param string        $old_status Old status.
	 * @param string        $new_status New status.
	 */
	private function handle_partial_payment_status_change( $order, $old_status, $new_status ) {
		$parent_order = wc_get_order( $order->get_parent_id() );
		
		if ( ! $parent_order ) {
			return;
		}

		$payment_type = $order->get_meta( '_deposet_payment_type', true );

		// Update parent order meta based on payment type
		if ( 'deposit' === $payment_type && 'completed' === $new_status ) {
			$parent_order->update_meta_data( '_deposet_deposit_status', 'yes' );
			$parent_order->update_meta_data( '_deposet_deposit_payment_time', current_time( 'timestamp' ) );
		} elseif ( 'remaining' === $payment_type && 'completed' === $new_status ) {
			$parent_order->update_meta_data( '_deposet_remaining_status', 'yes' );
		}

		$this->update_parent_order_status_based_on_sub_orders( $parent_order );
		
		$parent_order->save();
	}

	/**
	 * Update parent order status based on sub order statuses.
	 *
	 * @param \WC_Order $parent_order Parent order.
	 */
	private function update_parent_order_status_based_on_sub_orders( $parent_order ) {
		// Check if order has an ID (saved to database)
		if ( ! $parent_order->get_id() ) {
			return;
		}

		// Prevent recursive calls
		static $updating_orders = array();
		if ( in_array( $parent_order->get_id(), $updating_orders, true ) ) {
			return;
		}
		$updating_orders[] = $parent_order->get_id();

		try {
			// Get all sub orders for this parent
			$sub_orders = wc_get_orders( array(
				'parent' => $parent_order->get_id(),
				'type' => 'deposet_payment',
				'limit' => -1,
			) );

			if ( empty( $sub_orders ) ) {
				// No sub orders yet, set to pending
				if ( ! in_array( $parent_order->get_status(), array( 'pending', 'partially-paid', 'completed' ), true ) ) {
					$parent_order->set_status( 'pending' );
					$parent_order->add_order_note( __( 'No partial payments created yet. Order status set to Pending.', 'deposet' ) );
				}
				return;
			}

			$all_completed = true;
			$any_completed = false;

			foreach ( $sub_orders as $sub_order ) {
				$status = $sub_order->get_status();
				
				if ( 'completed' === $status ) {
					$any_completed = true;
				} else {
					$all_completed = false;
				}
			}

			// The sub orders found so far only tell part of the story while the
			// schedule is still being built, so check every scheduled payment too.
			if ( $all_completed && $this->has_unsettled_scheduled_payment( $parent_order ) ) {
				$all_completed = false;
			}

			// Determine parent order status based on sub order statuses
			if ( $all_completed ) {
				// All sub orders completed - use WooCommerce default behavior
				$current_status = $parent_order->get_status();
				
				// Only update if not already in a final state
				if ( ! in_array( $current_status, array( 'completed', 'processing' ), true ) ) {
					$default_status = $parent_order->needs_processing() ? 'processing' : 'completed';
					$parent_order->set_status( $default_status );
					
					$status_label = 'processing' === $default_status ? __( 'Processing', 'deposet' ) : __( 'Completed', 'deposet' );
					$parent_order->add_order_note( 
						sprintf( 
							/* translators: %s: Order status */
							__( 'All partial payments completed. Order status set to %s (WooCommerce default behavior).', 'deposet' ), 
							$status_label 
						) 
					);
					
					// Trigger final payment email
					do_action( 'deposet_final_payment_received', $parent_order->get_id(), $parent_order );
				}
			} elseif ( $any_completed ) {
				if ( 'partially-paid' !== $parent_order->get_status() ) {
					$parent_order->set_status( 'partially-paid' );
					$parent_order->add_order_note( __( 'Partial payments received. Order status set to Partially Paid.', 'deposet' ) );
				}
			} else {
				if ( ! in_array( $parent_order->get_status(), array( 'pending', 'partially-paid', 'completed' ), true ) ) {
					$parent_order->set_status( 'pending' );
					$parent_order->add_order_note( __( 'No partial payments received yet. Order status set to Pending.', 'deposet' ) );
				}
			}
		} catch ( Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Deposet: Error updating parent order status - ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging guarded by WP_DEBUG.
			}
		} finally {
			$updating_orders = array_diff( $updating_orders, array( $parent_order->get_id() ) );
		}
	}

	/**
	 * Whether any payment in the order's schedule is still unpaid.
	 *
	 * A scheduled payment counts as unpaid when its sub order has not been
	 * created yet, can no longer be found, or is not completed. This keeps an
	 * order with an outstanding balance from ever being treated as fully paid.
	 *
	 * @param \WC_Order $parent_order Parent order.
	 * @return bool
	 */
	private function has_unsettled_scheduled_payment( $parent_order ) {
		$schedule = $parent_order->get_meta( '_deposet_payment_schedule', true );

		if ( ! is_array( $schedule ) ) {
			return false;
		}

		foreach ( $schedule as $payment ) {
			if ( ! is_array( $payment ) || (float) ( $payment['total'] ?? 0 ) <= 0 ) {
				continue;
			}

			$sub_order = ! empty( $payment['id'] ) ? wc_get_order( $payment['id'] ) : false;

			if ( ! $sub_order || 'completed' !== $sub_order->get_status() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Handle main order status change.
	 *
	 * @param \WC_Order $order Order object.
	 * @param string    $old_status Old status.
	 * @param string    $new_status New status.
	 */
	private function handle_main_order_status_change( $order, $old_status, $new_status ) {
		// Only handle orders with deposits
		if ( $order->get_meta( '_deposet_order' ) !== 'yes' ) {
			return;
		}

		// Handle partially-paid status
		if ( 'partially-paid' === $new_status ) {
			$this->handle_partially_paid_status( $order );
		}

		// Handle completion
		if ( 'completed' === $new_status && 'partially-paid' === $old_status ) {
			$this->handle_order_completion( $order );
		}
	}

	/**
	 * Handle partially paid status.
	 *
	 * @param \WC_Order $order Order object.
	 */
	private function handle_partially_paid_status( $order ) {
		// Reduce stock if configured
		$stock_reduce_on = get_option( 'deposet_stock_reduce', 'deposit' );
		
		if ( 'deposit' === $stock_reduce_on ) {
			wc_maybe_reduce_stock_levels( $order->get_id() );
		}

		// Update coupon usage counts
		wc_update_coupon_usage_counts( $order->get_id() );
	}

	/**
	 * Handle order completion.
	 *
	 * @param \WC_Order $order Order object.
	 */
	private function handle_order_completion( $order ) {
		$schedule = $order->get_meta( '_deposet_payment_schedule', true );
		
		if ( is_array( $schedule ) ) {
			foreach ( $schedule as $payment ) {
				if ( isset( $payment['id'] ) ) {
					$partial_payment = wc_get_order( $payment['id'] );
					if ( $partial_payment ) {
						$partial_payment->set_status( 'completed' );
						$partial_payment->save();
					}
				}
			}
		}

		// Update deposit status
		$order->update_meta_data( '_deposet_deposit_status', 'yes' );
		$order->update_meta_data( '_deposet_remaining_paid', 'yes' );
		$order->save();
	}

	/**
	 * Handle payment complete.
	 *
	 * @param int $order_id Order ID.
	 */
	public function handle_payment_complete( $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			return;
		}

		// Handle partial payment orders
		if ( 'deposet_payment' === $order->get_type() ) {
			$this->handle_partial_payment_complete( $order );
			return;
		}

		// Parent deposit order was actually paid - settle its deposit sub order.
		if ( 'yes' === $order->get_meta( '_deposet_order' ) ) {
			$this->complete_deposit_sub_order( $order );
		}
	}

	/**
	 * Settle the deposit sub order when the parent order reaches a paid status.
	 *
	 * @param int $order_id Order ID.
	 */
	public function maybe_complete_deposit_sub_order( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order || 'deposet_payment' === $order->get_type() ) {
			return;
		}

		if ( 'yes' !== $order->get_meta( '_deposet_order' ) ) {
			return;
		}

		// A status change made during the order's own checkout request is not
		// evidence of payment. Gateways that collect later move the order straight
		// to Processing with nothing taken - Cash on Delivery does exactly this,
		// noting "Payment to be made upon delivery". Gateways that really did take
		// the money announce it separately through woocommerce_payment_complete,
		// which is handled above, so nothing is lost by stepping aside here.
		if ( in_array( $order->get_id(), self::$orders_in_checkout, true ) ) {
			return;
		}

		$this->complete_deposit_sub_order( $order );
	}

	/**
	 * Mark the deposit sub order of a parent deposit order as completed.
	 *
	 * Only called once the deposit has actually been paid - either by the gateway
	 * firing woocommerce_payment_complete, or by the shop manager moving the parent
	 * order to a paid status after confirming an offline transfer.
	 *
	 * @param \WC_Order $parent_order Parent order.
	 */
	private function complete_deposit_sub_order( $parent_order ) {
		$sub_orders = wc_get_orders( array(
			'parent' => $parent_order->get_id(),
			'type'   => 'deposet_payment',
			'limit'  => -1,
		) );

		foreach ( $sub_orders as $sub_order ) {
			if ( 'deposit' !== $sub_order->get_meta( '_deposet_payment_type' ) ) {
				continue;
			}

			if ( 'completed' === $sub_order->get_status() ) {
				continue;
			}

			$sub_order->set_status( 'completed' );
			$sub_order->save();

			$parent_order->add_order_note(
				sprintf(
					/* translators: %s: deposit amount */
					__( 'Deposit payment of %s confirmed. Deposit payment order marked as Completed.', 'deposet' ),
					wc_price( $sub_order->get_total(), array( 'currency' => $sub_order->get_currency() ) )
				)
			);
		}
	}

	/**
	 * Handle partial payment complete.
	 *
	 * @param \DeposetOrder $order Order object.
	 */
	private function handle_partial_payment_complete( $order ) {
		$parent_order = wc_get_order( $order->get_parent_id() );
		
		if ( ! $parent_order ) {
			return;
		}

		$payment_type = $order->get_meta( '_deposet_payment_type', true );

		// Add order note
		$parent_order->add_order_note(
			sprintf(
				/* translators: 1: Payment type, 2: Amount */
				__( '%1$s payment completed: %2$s', 'deposet' ),
				ucfirst( $payment_type ),
				wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) )
			)
		);
	}

	/**
	 * Handle order completed.
	 *
	 * @param int $order_id Order ID.
	 */
	public function handle_order_completed( $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order || 'deposet_payment' !== $order->get_type() ) {
			return;
		}

		$parent_order = wc_get_order( $order->get_parent_id() );
		
		if ( ! $parent_order ) {
			return;
		}

		$payment_type = $order->get_meta( '_deposet_payment_type', true );

		// Update parent order based on payment type
		if ( 'deposit' === $payment_type ) {
			$parent_order->update_meta_data( '_deposet_deposit_status', 'yes' );
		} elseif ( 'remaining' === $payment_type ) {
			$parent_order->update_meta_data( '_deposet_remaining_paid', 'yes' );
		}

		$parent_order->save();
	}

	/**
	 * Handle order processing.
	 *
	 * @param int $order_id Order ID.
	 */
	public function handle_order_processing( $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order || 'deposet_payment' !== $order->get_type() ) {
			return;
		}

		$order->set_status( 'pending' );
		$order->payment_complete();
		$order->save();
	}

	/**
	 * Handle stock reduction.
	 *
	 * @param bool      $reduce Reduce stock.
	 * @param int       $order_id Order ID.
	 * @return bool
	 */
	public function handle_stock_reduction( $reduce, $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			return $reduce;
		}

		// Don't reduce stock for partial payment orders
		if ( 'deposet_payment' === $order->get_type() ) {
			return false;
		}

		// Handle main orders with deposits
		if ( $order->get_meta( '_deposet_order' ) === 'yes' ) {
			$status = $order->get_status();
			$stock_reduce_on = get_option( 'deposet_stock_reduce', 'deposit' );
			
			$valid_statuses = array( 'partially-paid', 'on-hold' );
			if ( in_array( $status, $valid_statuses, true ) && 'full' === $stock_reduce_on ) {
				$reduce = false;
			} elseif ( 'processing' === $status && 'deposit' === $stock_reduce_on ) {
				$reduce = false;
			}
		}

		return $reduce;
	}

	/**
	 * Handle payment complete order status.
	 *
	 * @param string    $new_status New status.
	 * @param int       $order_id Order ID.
	 * @return string
	 */
	public function handle_payment_complete_status( $new_status, $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			return $new_status;
		}

		// Check if this is a deposit order
		$has_deposit = $order->get_meta( '_deposet_order' ) === 'yes';
		
		if ( $has_deposit ) {
			// Use sub order based approach instead of meta based
			$sub_orders = wc_get_orders( array(
				'parent' => $order->get_id(),
				'type' => 'deposet_payment',
				'limit' => -1,
			) );

			if ( ! empty( $sub_orders ) ) {
				$all_payments_complete = true;
				
				foreach ( $sub_orders as $sub_order ) {
					if ( 'completed' !== $sub_order->get_status() ) {
						$all_payments_complete = false;
						break;
					}
				}

				if ( $all_payments_complete && $this->has_unsettled_scheduled_payment( $order ) ) {
					$all_payments_complete = false;
				}

				if ( ! $all_payments_complete ) {
					// Not all payments complete, set to partially-paid
					$new_status = 'partially-paid';
				} else {
					// All payments complete use WooCommerce default behavior
					$order = wc_get_order( $order_id );
					if ( $order && $order->needs_processing() ) {
						$new_status = 'processing';
					} else {
						// Use WooCommerce default behavior
						$new_status = 'completed';
					}
				}
			} else {
				// No sub orders yet, set to partially-paid
				$new_status = 'partially-paid';
			}
		}

		return $new_status;
	}

	/**
	 * Handle new order creation.
	 *
	 * @param int $order_id Order ID.
	 */
	public function handle_new_order_creation( $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			return;
		}

		// Check if this is a deposit order
		if ( $order->get_meta( '_deposet_order' ) === 'yes' ) {
			if ( $order->get_id() ) {
				$this->update_parent_order_status_based_on_sub_orders( $order );
				$order->save();
			}
		}
	}

	/**
	 * Handle checkout order processed.
	 *
	 * @param int $order_id Order ID.
	 */
	public function handle_checkout_order_processed( $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			return;
		}

		// Check if this is a deposit order
		if ( $order->get_meta( '_deposet_order' ) === 'yes' ) {
			// Force status update based on sub orders
			$this->update_parent_order_status_based_on_sub_orders( $order );
			$order->save();
		}
	}

	/**
	 * Convert processing orders to partially-paid if they have deposits.
	 *
	 * @param int $order_id Order ID.
	 */
	public function convert_processing_to_partially_paid( $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			return;
		}

		// Check if this is a deposit order
		if ( $order->get_meta( '_deposet_order' ) === 'yes' ) {
			$sub_orders = wc_get_orders( array(
				'parent' => $order->get_id(),
				'type' => 'deposet_payment',
				'limit' => -1,
			) );

			if ( ! empty( $sub_orders ) ) {
				$has_pending = false;
				foreach ( $sub_orders as $sub_order ) {
					if ( 'completed' !== $sub_order->get_status() ) {
						$has_pending = true;
						break;
					}
				}

				if ( $has_pending ) {
					// Has pending payments, set to partially-paid
					$order->set_status( 'partially-paid' );
					$order->add_order_note( __( 'Order converted to Partially Paid due to pending partial payments.', 'deposet' ) );
					$order->save();
				}
			}
		}
	}

}
