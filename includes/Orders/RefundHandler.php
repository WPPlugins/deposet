<?php
/**
 * Refund Handler Class
 *
 * @package Deposet
 */

namespace Deposet\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * RefundHandler class.
 */
class RefundHandler {

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Handle refund events for both parent and partial payment orders
		add_action( 'woocommerce_order_refunded', array( $this, 'handle_order_refunded' ), 10, 2 );
		add_action( 'woocommerce_refund_created', array( $this, 'handle_refund_created' ), 10, 2 );
		add_filter( 'woocommerce_order_fully_refunded_status', array( $this, 'handle_fully_refunded_status' ), 10, 3 );
		
		// Handle admin AJAX refund requests
		add_action( 'wp_ajax_deposet_refund_partial_payment', array( $this, 'handle_refund_ajax' ) );
		add_filter( 'post_row_actions', array( $this, 'add_refund_action' ), 10, 2 );
	}

	/**
	 * Handle order refunded event.
	 *
	 * @param int $order_id Order ID.
	 * @param int $refund_id Refund ID.
	 */
	public function handle_order_refunded( $order_id, $refund_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Handle parent deposit orders
		if ( $order->get_meta( '_deposet_order' ) === 'yes' ) {
			$this->handle_deposit_refund( $order_id, $refund_id );
		}

		// Handle partial payment orders
		if ( $order->get_type() === 'deposet_payment' ) {
			$this->update_parent_order_status_after_refund( $order );
		}
	}

	/**
	 * Handle refund created event.
	 *
	 * @param int $refund_id Refund ID.
	 * @param array $args Refund arguments.
	 */
	public function handle_refund_created( $refund_id, $args ) {
		$order_id = $args['order_id'] ?? 0;
		if ( ! $order_id ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Check if this is a partial payment order
		if ( $order->get_type() === 'deposet_payment' ) {
			$this->update_parent_order_status_after_refund( $order );
		}
	}

	/**
	 * Handle refund for deposit orders.
	 *
	 * @param int $order_id Order ID.
	 * @param int $refund_id Refund ID.
	 */
	private function handle_deposit_refund( $order_id, $refund_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order || $order->get_meta( '_deposet_order' ) !== 'yes' ) {
			return;
		}

		$refund = wc_get_order( $refund_id );
		$refund_amount = abs( $refund->get_total() );

		$deposit_paid = $order->get_meta( '_deposet_deposit_paid' );
		$remaining = $order->get_meta( '_deposet_total_remaining' );

		// Ensure numeric values for calculations
		$deposit_paid = is_numeric( $deposit_paid ) ? floatval( $deposit_paid ) : 0;
		$refund_amount = is_numeric( $refund_amount ) ? floatval( $refund_amount ) : 0;

		// Calculate new values after refund.
		$new_deposit_paid = max( 0, $deposit_paid - $refund_amount );
		
		// Update order meta.
		$order->update_meta_data( '_deposet_deposit_paid', $new_deposit_paid );
		$order->save();

		// Add order note.
		$order->add_order_note(
			sprintf(
				/* translators: 1: Refund amount, 2: New deposit paid amount */
				__( 'Deposit refund of %1$s processed. New deposit paid: %2$s', 'deposet' ),
				wc_price( $refund_amount ),
				wc_price( $new_deposit_paid )
			)
		);

		// Refund all sub orders if parent order is fully refunded
		$this->refund_sub_orders_from_parent( $order, $refund_amount );

		do_action( 'deposet_refund_processed', $order, $refund );
	}

	/**
	 * Refund sub orders when parent order is refunded.
	 *
	 * @param \WC_Order $parent_order Parent order object.
	 * @param float $refund_amount Refund amount from parent order.
	 */
	private function refund_sub_orders_from_parent( $parent_order, $refund_amount ) {
		// Get payment schedule
		$schedule = $parent_order->get_meta( '_deposet_payment_schedule' );
		if ( ! is_array( $schedule ) ) {
			return;
		}

		$total_refunded = 0;
		$refunded_sub_orders = array();

		// Calculate total refunded amount from parent order
		$parent_refunds = $parent_order->get_refunds();
		foreach ( $parent_refunds as $refund ) {
			$total_refunded += $refund->get_amount();
		}

		// Get total order amount
		$total_order_amount = $parent_order->get_total();

		// If parent order is fully refunded, refund all sub orders
		if ( $total_refunded >= $total_order_amount ) {
			foreach ( $schedule as $payment ) {
				if ( isset( $payment['id'] ) && $payment['id'] ) {
					$sub_order = wc_get_order( $payment['id'] );
				if ( $sub_order && ! $sub_order->has_status( 'refunded' ) ) {
					// Create refund for sub order
					$sub_refund = wc_create_refund( array(
						'order_id' => $sub_order->get_id(),
						'amount'   => $sub_order->get_total(),
						/* translators: %d: parent order ID */
						'reason'   => sprintf( __( 'Parent order #%d refunded', 'deposet' ), esc_html( $parent_order->get_id() ) ),
					) );

						if ( ! is_wp_error( $sub_refund ) ) {
							$refunded_sub_orders[] = $sub_order->get_id();
						}
					}
				}
			}

			// Add note to parent order
			if ( ! empty( $refunded_sub_orders ) ) {
				$parent_order->add_order_note(
					sprintf(
						/* translators: %s: Sub order IDs */
						__( 'All sub orders have been automatically refunded: %s', 'deposet' ),
						implode( ', ', $refunded_sub_orders )
					)
				);
			}
		} else {
			$this->refund_sub_orders_proportionally( $parent_order, $schedule, $refund_amount );
		}
	}

	/**
	 * Refund sub orders proportionally based on parent refund amount.
	 *
	 * @param \WC_Order $parent_order Parent order object.
	 * @param array $schedule Payment schedule.
	 * @param float $refund_amount Refund amount.
	 */
	private function refund_sub_orders_proportionally( $parent_order, $schedule, $refund_amount ) {
		$total_sub_amount = 0;
		$sub_orders = array();

		// Calculate total amount of all sub orders
		foreach ( $schedule as $payment ) {
			if ( isset( $payment['id'] ) && $payment['id'] ) {
				$sub_order = wc_get_order( $payment['id'] );
				if ( $sub_order && ! $sub_order->has_status( 'refunded' ) ) {
					$sub_orders[] = $sub_order;
					$total_sub_amount += $sub_order->get_total();
				}
			}
		}

		if ( $total_sub_amount <= 0 ) {
			return;
		}

		// Calculate refund ratio
		$refund_ratio = min( 1, $refund_amount / $total_sub_amount );

		$refunded_sub_orders = array();

		// Refund sub orders proportionally
		foreach ( $sub_orders as $sub_order ) {
			$sub_refund_amount = $sub_order->get_total() * $refund_ratio;
			
			if ( $sub_refund_amount > 0 ) {
				$sub_refund = wc_create_refund( array(
					'order_id' => $sub_order->get_id(),
					'amount'   => $sub_refund_amount,
					/* translators: %d: parent order ID */
					'reason'   => sprintf( __( 'Proportional refund from parent order #%d', 'deposet' ), esc_html( $parent_order->get_id() ) ),
				) );

				if ( ! is_wp_error( $sub_refund ) ) {
					$refunded_sub_orders[] = $sub_order->get_id();
				}
			}
		}

		// Add note to parent order
		if ( ! empty( $refunded_sub_orders ) ) {
			$parent_order->add_order_note(
				sprintf(
					/* translators: 1: Refund amount, 2: Sub order IDs */
					__( 'Sub orders refunded proportionally (%1$s): %2$s', 'deposet' ),
					wc_price( $refund_amount ),
					implode( ', ', $refunded_sub_orders )
				)
			);
		}
	}

	/**
	 * Update parent order status after refund.
	 *
	 * @param \WC_Order $partial_order Partial payment order.
	 */
	private function update_parent_order_status_after_refund( $partial_order ) {
		$parent_id = $partial_order->get_parent_id();
		if ( ! $parent_id ) {
			return;
		}

		$parent_order = wc_get_order( $parent_id );
		if ( ! $parent_order ) {
			return;
		}

		// Get payment schedule
		$schedule = $parent_order->get_meta( '_deposet_payment_schedule' );
		if ( ! is_array( $schedule ) ) {
			return;
		}

		// Check refund status of all partial payments
		$all_refunded = true;
		$any_refunded = false;

		foreach ( $schedule as $payment ) {
			if ( isset( $payment['id'] ) && $payment['id'] ) {
				$sub_order = wc_get_order( $payment['id'] );
				if ( $sub_order ) {
					if ( $sub_order->has_status( 'refunded' ) ) {
						$any_refunded = true;
					} else {
						$all_refunded = false;
					}
				}
			}
		}

		// Update parent order status based on refund status
		if ( $all_refunded ) {
			$parent_order->set_status( 'refunded' );
			$parent_order->add_order_note( __( 'All partial payments have been refunded.', 'deposet' ) );
		} elseif ( $any_refunded ) {
			$parent_order->set_status( 'partially-refunded' );
			$parent_order->add_order_note( __( 'Partial payment refunded. Order status updated.', 'deposet' ) );
		}

		$parent_order->save();
	}

	/**
	 * Add refund action to row actions.
	 *
	 * @param array $actions Existing actions.
	 * @param WP_Post $post Post object.
	 * @return array
	 */
	public function add_refund_action( $actions, $post ) {
		if ( 'deposet_payment' !== $post->post_type ) {
			return $actions;
		}

		$order = wc_get_order( $post->ID );
		if ( ! $order ) {
			return $actions;
		}

		// Only show refund action for completed/processing orders
		if ( $order->has_status( array( 'completed', 'processing' ) ) ) {
			$refund_url = wp_nonce_url(
				add_query_arg( array(
					'action' => 'deposet_refund',
					'order_id' => $post->ID,
				), admin_url( 'admin-ajax.php' ) ),
				'deposet_refund_' . $post->ID
			);

			$actions['refund'] = sprintf(
				'<a href="%s" class="deposet-refund-link" data-order-id="%d">%s</a>',
				esc_url( $refund_url ),
				$post->ID,
				__( 'Refund', 'deposet' )
			);
		}

		return $actions;
	}

	/**
	 * Handle refund AJAX request.
	 */
	public function handle_refund_ajax() {
		// Verify nonce
		$order_id = intval( $_POST['order_id'] ?? 0 );
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'deposet_refund_' . $order_id ) ) {
			wp_die( esc_html__( 'Security check failed.', 'deposet' ) );
		}

		// Check permissions
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You do not have permission to refund orders.', 'deposet' ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( esc_html__( 'Order not found.', 'deposet' ) );
		}

		// Check if order can be refunded
		if ( ! $order->can_refund() ) {
			wp_send_json_error( esc_html__( 'This order cannot be refunded.', 'deposet' ) );
		}

		// Create refund
		$refund_amount = $order->get_total();
		$refund_reason = __( 'Refunded from admin panel', 'deposet' );

		$refund = wc_create_refund( array(
			'order_id' => $order_id,
			'amount'   => $refund_amount,
			'reason'   => $refund_reason,
		) );

		if ( is_wp_error( $refund ) ) {
			wp_send_json_error( esc_html( $refund->get_error_message() ) );
		}

		// Update parent order status
		$this->update_parent_order_status_after_refund( $order );

		wp_send_json_success( array(
			'message' => esc_html__( 'Refund processed successfully.', 'deposet' ),
			'redirect' => admin_url( 'edit.php?post_type=deposet_payment' ),
		) );
	}

	/**
	 * Handle fully refunded status for deposit orders.
	 *
	 * @param string $status Refunded status.
	 * @param int    $order_id Order ID.
	 * @param mixed  $order Order object or order ID.
	 * @return string
	 */
	public function handle_fully_refunded_status( $status, $order_id, $order ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order || ! is_object( $order ) ) {
			return $status;
		}

		if ( $order->get_meta( '_deposet_order' ) === 'yes' ) {
			$order->update_meta_data( '_deposet_status', 'refunded' );
			$order->update_meta_data( '_deposet_deposit_paid', 0 );
			$order->save();
		}

		return $status;
	}
}