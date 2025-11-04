<?php
/**
 * Deposit Confirmation Email Template
 *
 * @package Deposet
 * @var WC_Order $order
 * @var string $email_heading
 * @var string $email_text
 * @var string $payment_text
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<p><?php echo wp_kses_post( wpautop( wptexturize( $email_text ) ) ); ?></p>

<?php if ( $order->has_status( 'partially-paid' ) && ! empty( $payment_text ) ) : ?>
	<p><?php echo wp_kses_post( wpautop( wptexturize( $payment_text ) ) ); ?></p>
<?php endif; ?>

<?php
do_action( 'woocommerce_email_order_details', $order, false, false, $email );
do_action( 'woocommerce_email_order_meta', $order, false, false, $email );
do_action( 'woocommerce_email_customer_details', $order, false, false, $email );

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );