<?php
/**
 * Deposit Confirmation Email Template (Plain Text)
 *
 * @package Deposet
 * @var WC_Order $order
 * @var string $email_heading
 * @var string $email_text
 * @var string $payment_text
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

// This template invokes core WooCommerce email hooks (order details, meta,
// footer, etc.). Those hook names are owned by WooCommerce, so the plugin
// prefix rule does not apply.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

echo "= " . esc_html( $email_heading ) . " =\n\n";

echo esc_html( $email_text ) . "\n\n";

if ( $order->has_status( 'partially-paid' ) && ! empty( $payment_text ) ) {
	echo esc_html( $payment_text ) . "\n\n";
}

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

do_action( 'woocommerce_email_order_details', $order, false, true, $email );

echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

do_action( 'woocommerce_email_order_meta', $order, false, true, $email );

echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

do_action( 'woocommerce_email_customer_details', $order, false, true, $email );

if ( $additional_content ) {
	echo "\n" . esc_html( $additional_content ) . "\n";
}

echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

do_action( 'woocommerce_email_footer', $email );