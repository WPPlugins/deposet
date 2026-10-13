<?php
/**
 * My Account Handler Class
 *
 * @package Deposet
 */

namespace Deposet\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * MyAccountHandler class.
 */
class MyAccountHandler {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'display_deposit_details' ) );
	}

	 

	/**
	 * Display deposit details on order page.
	 *
	 * @param \WC_Order $order Order object.
	 */
	public function display_deposit_details( $order ) {
		if ( $order->get_meta( '_deposet_order' ) !== 'yes' ) {
			return;
		}

		$schedule = $order->get_meta( '_deposet_payment_schedule', true );
		
		if ( ! is_array( $schedule ) ) {
			return;
		}

		?>
		<section class="woocommerce-order-deposit-details">
			<h2 class="woocommerce-order-deposit-details__title"><?php esc_html_e( 'Partial Payment Details', 'deposet' ); ?></h2>
			
			<table class="woocommerce-table woocommerce-table--payment-details shop_table payment_details">
				<thead>
					<tr>
						<th><?php esc_html_e( 'ID', 'deposet' ); ?></th>
						<th><?php esc_html_e( 'Payment', 'deposet' ); ?></th>
						<th><?php esc_html_e( 'Payment Method', 'deposet' ); ?></th>
						<th><?php esc_html_e( 'Amount', 'deposet' ); ?></th>
						<th><?php esc_html_e( 'Due Date', 'deposet' ); ?></th>
						<th><?php esc_html_e( 'Status', 'deposet' ); ?></th>
						<th><?php esc_html_e( 'Action', 'deposet' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $schedule as $payment_type => $payment ) : ?>
						<?php
						$payment_order = false;
						if ( isset( $payment['id'] ) && ! empty( $payment['id'] ) ) {
							$payment_order = wc_get_order( $payment['id'] );
						}
						
						if ( ! $payment_order ) {
							continue;
						}
						
						$payment_id = $payment_order->get_order_number();
						$status = wc_get_order_status_name( $payment_order->get_status() );
						$amount = $payment_order->get_total();
						$is_paid = 'completed' === $payment_order->get_status();
						
						// Get payment method
						$payment_method = $payment_order->get_payment_method_title();
						if ( empty( $payment_method ) ) {
							$payment_method = $payment_order->get_payment_method();
						}
						?>
						<tr>
							<td><?php echo esc_html( $payment_id ); ?></td>
							<td><?php echo esc_html( $payment['title'] ); ?></td>
							<td><?php echo esc_html( $payment_method ?: '—' ); ?></td>
							<td><?php echo wp_kses_post( wc_price( $amount, array( 'currency' => $payment_order->get_currency() ) ) ); ?></td>
							<td>
								<?php
								$due = isset( $payment['due_date'] ) ? $payment['due_date'] : '';
								echo $due ? esc_html( date_i18n( wc_date_format(), strtotime( $due ) ) ) : '&mdash;';
								?>
							</td>
							<td>
								<span class="deposet-status <?php echo esc_attr( $payment_order->get_status() ); ?>">
									<?php echo esc_html( $status ); ?>
								</span>
							</td>
							<td>
								<?php if ( ! $is_paid ) : ?>
									<a href="<?php echo esc_url( $payment_order->get_checkout_payment_url() ); ?>" class="button">
										<?php esc_html_e( 'Pay', 'deposet' ); ?>
									</a>
								<?php elseif ( $is_paid ) : ?>
									<span class="deposet-completed"><?php esc_html_e( 'Completed', 'deposet' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
		<?php
	}

}