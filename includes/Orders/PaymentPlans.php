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
	 * Send payment reminders.
	 */
	public function send_payment_reminder() {
		// Get orders with pending remaining payments
		$orders = wc_get_orders( array(
			'status' => 'partially-paid',
			'limit' => 50,
			'meta_query' => array(
				array(
					'key' => '_deposet_order',
					'value' => 'yes',
					'compare' => '=',
				),
				array(
					'key' => '_deposet_remaining_paid',
					'value' => 'no',
					'compare' => '=',
				),
			),
		) );

		foreach ( $orders as $order ) {
			$remaining_amount = $order->get_meta( '_deposet_total_remaining', true );
			
			if ( $remaining_amount <= 0 ) {
				continue;
			}

			// Check if reminder should be sent
			$last_reminder = $order->get_meta( '_deposet_last_reminder', true );
			$reminder_interval = 7 * DAY_IN_SECONDS; // 7 days
			
			if ( ! $last_reminder || ( time() - $last_reminder ) > $reminder_interval ) {
				$this->send_reminder_email( $order );
				$order->update_meta_data( '_deposet_last_reminder', time() );
				$order->save();
			}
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