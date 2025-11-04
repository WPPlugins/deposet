<?php
/**
 * Emails Handler Class
 *
 * @package Deposet
 */

namespace Deposet\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Emails class.
 */
class Emails {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'woocommerce_email_classes', array( $this, 'register_emails' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'trigger_deposit_emails' ), 10, 4 );
	}

	/**
	 * Register custom emails.
	 *
	 * @param array $emails Existing emails.
	 * @return array
	 */
	public function register_emails( $emails ) {
		require_once DEPOSET_PLUGIN_DIR . 'includes/Emails/DepositConfirmation.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Emails/PaymentReminder.php';
		require_once DEPOSET_PLUGIN_DIR . 'includes/Emails/FinalPayment.php';

		$emails['Deposet_Deposit_Confirmation'] = new \Deposet\Emails\DepositConfirmation();
		$emails['Deposet_Payment_Reminder'] = new \Deposet\Emails\PaymentReminder();
		$emails['Deposet_Final_Payment'] = new \Deposet\Emails\FinalPayment();

		return $emails;
	}

	/**
	 * Trigger deposit emails.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $old_status Old status.
	 * @param string    $new_status New status.
	 * @param \WC_Order $order Order object.
	 */
	public function trigger_deposit_emails( $order_id, $old_status, $new_status, $order ) {
		if ( $order->get_meta( '_deposet_order' ) !== 'yes' ) {
			return;
		}

		// Send deposit confirmation email.
		if ( in_array( $new_status, array( 'processing', 'completed' ), true ) && 'pending' === $old_status ) {
			WC()->mailer()->get_emails()['Deposet_Deposit_Confirmation']->trigger( $order_id );
		}

		// Check if this is a balance payment order.
		if ( $order->get_meta( '_deposet_balance_payment' ) === 'yes' && 'completed' === $new_status ) {
			$parent_order_id = $order->get_meta( '_deposet_parent_order' );
			$parent_order = wc_get_order( $parent_order_id );

			if ( $parent_order ) {
				// Update parent order.
				$parent_order->update_meta_data( '_deposet_status', 'complete' );
				$parent_order->update_meta_data( '_deposet_total_remaining', 0 );
				$parent_order->save();

				// update parent order status to processing or completed use WooCommerce default behavior
				$parent_order = wc_get_order( $parent_order_id );
				if ( $parent_order && $parent_order->needs_processing() ) {
					$parent_order->update_status( 'processing' );
				} else {
					$parent_order->update_status( 'completed' );
				}

				// Send final payment email.
				WC()->mailer()->get_emails()['Deposet_Final_Payment']->trigger( $parent_order_id );

				// Update stock if needed.
				if ( get_option( 'deposet_stock_reduce' ) === 'full_payment' ) {
					wc_reduce_stock_levels( $parent_order_id );
				}
			}
		}
	}
}