<?php
/**
 * Order Details Meta Box for Partial Payments
 *
 * @package Deposet
 */

namespace Deposet\Admin;

use Deposet\Helpers\PartialPaymentHelper;

defined( 'ABSPATH' ) || exit;

/**
 * OrderDetailsMetaBox class.
 */
class OrderDetailsMetaBox {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'woocommerce_admin_order_totals_after_total', array( $this, 'add_deposit_summary_to_order_totals' ), 10, 1 );
	}

	/**
	 * Add meta box to order edit page.
	 */
	public function add_meta_box() {
		add_meta_box(
			'deposet_partial_payments',
			__( 'Partial payment details', 'deposet' ),
			array( $this, 'render_meta_box' ),
			'shop_order',
			'normal',
			'default'
		);
	}

	/**
	 * Render meta box content.
	 *
	 * @param \WP_Post $post Post object.
	 */
	public function render_meta_box( $post ) {
		$order = wc_get_order( $post->ID );
		
		if ( ! $order ) {
			return;
		}

		// Check if this order has partial payments
		$partial_payments = $this->get_partial_payments( $order->get_id() );
		
		if ( empty( $partial_payments ) ) {
			echo '<p>' . esc_html__( 'No partial payments found for this order.', 'deposet' ) . '</p>';
			return;
		}

		?>
		<div class="deposet-partial-payments-table">
			<table class="widefat fixed striped">
				<thead>
					<tr>
						<th class="manage-column column-id" style="width: 15%;">
							<strong><?php esc_html_e( 'ID', 'deposet' ); ?></strong>
						</th>
						<th class="manage-column column-payment" style="width: 20%;">
							<strong><?php esc_html_e( 'Payment', 'deposet' ); ?></strong>
						</th>
						<th class="manage-column column-payment-method" style="width: 20%;">
							<strong><?php esc_html_e( 'Payment method', 'deposet' ); ?></strong>
						</th>
						<th class="manage-column column-amount" style="width: 15%;">
							<strong><?php esc_html_e( 'Amount', 'deposet' ); ?></strong>
						</th>
						<th class="manage-column column-status" style="width: 15%;">
							<strong><?php esc_html_e( 'Status', 'deposet' ); ?></strong>
						</th>
						<th class="manage-column column-actions" style="width: 15%;">
							<strong><?php esc_html_e( 'Actions', 'deposet' ); ?></strong>
						</th>
					</tr>
				</thead>
				<tbody>
					<?php
                     foreach ( $partial_payments as $payment ) : ?>
						<tr>
							<td class="column-id">
								<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $payment['order_id'] . '&action=edit' ) ); ?>" 
								   class="row-title">
									<?php echo esc_html( $payment['formatted_number'] ); ?>
								</a>
							</td>
							<td class="column-payment">
								<?php echo esc_html( ucfirst( $payment['payment_type'] ) ); ?>
							</td>
							<td class="column-payment-method">
								<?php echo esc_html( $payment['payment_method'] ?: '—' ); ?>
							</td>
							<td class="column-amount">
								<?php echo wp_kses_post( $payment['amount'] ); ?>
							</td>
							<td class="column-status">
								<mark class="order-status status-<?php echo esc_attr( $payment['status'] ); ?>">
									<span><?php echo esc_html( $payment['status_name'] ); ?></span>
								</mark>
							</td>
							<td class="column-actions">
								<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $payment['order_id'] . '&action=edit' ) ); ?>" 
								   class="button button-small">
									<?php esc_html_e( 'View', 'deposet' ); ?>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Get partial payments for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	private function get_partial_payments( $order_id ) {
		global $wpdb;

		// Direct query to list a parent order's child payment posts. Request-scoped
		// (rendered once per order screen), so caching is not warranted.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$partial_payments = $wpdb->get_results( $wpdb->prepare(
			"SELECT ID, post_date FROM {$wpdb->posts}
			WHERE post_type = 'deposet_payment'
			AND post_parent = %d
			ORDER BY post_date ASC",
			$order_id
		) );

		$payments_data = array();

		foreach ( $partial_payments as $payment ) {
			$order = wc_get_order( $payment->ID );
			
			if ( ! $order ) {
				continue;
			}

			$payment_type = $order->get_meta( '_deposet_payment_type', true );
			
			// Get payment method
			$payment_method = $order->get_payment_method_title();
			if ( empty( $payment_method ) ) {
				$payment_method = $order->get_payment_method();
			}
			
			$status = $order->get_status();
			$status_name = wc_get_order_status_name( $status );
			$amount = wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) );
			$formatted_number = PartialPaymentHelper::get_formatted_payment_number( $payment->ID );

			$payments_data[] = array(
				'order_id' => $payment->ID,
				'formatted_number' => $formatted_number,
				'payment_type' => $payment_type ?: 'deposit',
				'payment_method' => $payment_method,
				'amount' => $amount,
				'status' => $status,
				'status_name' => $status_name,
				'created_date' => $payment->post_date
			);
		}

		return $payments_data;
	}

	/**
	 * Add deposit summary to admin order totals.
	 *
	 * @param int $order_id Order ID.
	 */
	public function add_deposit_summary_to_order_totals( $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order || $order->get_meta( '_deposet_order' ) !== 'yes' ) {
			return;
		}

		if ( $order->is_paid() ) {
			return;
		}

		$deposit_paid = $order->get_meta( '_deposet_deposit_paid' );
		$remaining_amount = $order->get_meta( '_deposet_total_remaining' );

		// Show deposit summary based on payment status
		?> 
		<tr class="deposet-paid">
			<td class="label"><?php esc_html_e( 'Deposit:', 'deposet' ); ?></td>
			<td width="1%"></td>
			<td class="total balance"><?php echo wp_kses_post( wc_price( $deposit_paid, array( 'currency' => $order->get_currency() ) ) ); ?></td>
		</tr>
		<tr class="deposet-remaining">
			<td class="label"><?php esc_html_e( 'Remaining:', 'deposet' ); ?></td>
			<td width="1%"></td>
			<td class="total balance"><?php echo wp_kses_post( wc_price( $remaining_amount, array( 'currency' => $order->get_currency() ) ) ); ?></td>
		</tr> 
		<?php
	}
}
