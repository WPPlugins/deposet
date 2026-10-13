<?php
/**
 * Payment Plans Handler Class
 *
 * @package Deposet
 */

namespace Deposet\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * PaymentPlans class.
 */
class PaymentPlans {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'schedule_payment_reminders' ) );
		add_action( 'deposet_send_payment_reminder', array( $this, 'send_payment_reminder' ) );
	}

	/**
	 * Schedule payment reminders.
	 */
	public function schedule_payment_reminders() {
		if ( ! wp_next_scheduled( 'deposet_send_payment_reminder' ) ) {
			wp_schedule_event( time(), 'daily', 'deposet_send_payment_reminder' );
		}
	}

	/**
	 * Send payment reminders (cron).
	 */
	public function send_payment_reminder() {
		$this->remind_remaining_balance();
		$this->remind_due_installments();
	}

	/**
	 * Remind customers about a single remaining balance (non-installment deposits).
	 */
	private function remind_remaining_balance() {
		$orders = wc_get_orders(
			array(
				'status'     => 'partially-paid',
				'limit'      => 50,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_deposet_order',
						'value'   => 'yes',
						'compare' => '=',
					),
					array(
						'key'     => '_deposet_remaining_paid',
						'value'   => 'no',
						'compare' => '=',
					),
				),
			)
		);

		foreach ( $orders as $order ) {
			// Installment orders are reminded per-installment instead.
			if ( 'yes' === $order->get_meta( '_deposet_is_installment_plan' ) ) {
				continue;
			}

			$remaining_amount = $order->get_meta( '_deposet_total_remaining', true );

			if ( $remaining_amount <= 0 ) {
				continue;
			}

			$last_reminder     = (int) $order->get_meta( '_deposet_last_reminder', true );
			$reminder_interval = 7 * DAY_IN_SECONDS;

			if ( ! $last_reminder || ( time() - $last_reminder ) > $reminder_interval ) {
				$this->send_reminder_email( $order );
				$order->update_meta_data( '_deposet_last_reminder', time() );
				$order->save();
			}
		}
	}

	/**
	 * Remind customers about installment payments that are due soon or overdue.
	 */
	private function remind_due_installments() {
		$children = wc_get_orders(
			array(
				'type'     => 'deposet_payment',
				'limit'    => 200,
				'meta_key' => '_deposet_due_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);

		if ( empty( $children ) ) {
			return;
		}

		$due_soon_window  = 3 * DAY_IN_SECONDS;
		$throttle         = 3 * DAY_IN_SECONDS;

		foreach ( $children as $child ) {
			// Skip already-paid installments.
			if ( 'completed' === $child->get_status() ) {
				continue;
			}

			$due_raw = $child->get_meta( '_deposet_due_date' );
			$due_ts  = $due_raw ? strtotime( $due_raw ) : 0;

			if ( ! $due_ts ) {
				continue;
			}

			// Only remind once the installment is within the window (or overdue).
			if ( ( $due_ts - time() ) > $due_soon_window ) {
				continue;
			}

			// Throttle repeated reminders.
			$last_reminder = (int) $child->get_meta( '_deposet_last_reminder' );
			if ( $last_reminder && ( time() - $last_reminder ) < $throttle ) {
				continue;
			}

			// Make the installment amount available to the reminder email.
			$child->update_meta_data( '_deposet_total_remaining', $child->get_total() );
			$child->update_meta_data( '_deposet_last_reminder', time() );
			$child->save();

			do_action( 'deposet_send_payment_reminder_email', $child->get_id() );
		}
	}

	/**
	 * Send reminder email.
	 *
	 * @param \WC_Order $order Order object.
	 */
	private function send_reminder_email( $order ) {
		do_action( 'deposet_send_payment_reminder_email', $order->get_id() );
	}

	/**
	 * Get payment schedule for order.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public static function get_order_payment_schedule( $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			return array();
		}

		return $order->get_meta( '_deposet_payment_schedule', true );
	}

	/**
	 * Update payment status.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $payment_type Payment type (deposit/remaining).
	 * @param string $status Status.
	 * @return bool
	 */
	public static function update_payment_status( $order_id, $payment_type, $status ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			return false;
		}

		$meta_key = 'deposit' === $payment_type ? '_deposet_deposit_paid' : '_deposet_remaining_paid';
		$order->update_meta_data( $meta_key, $status );
		
		return $order->save();
	}
}