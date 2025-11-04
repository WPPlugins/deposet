<?php
/**
 * Partial Payment Handler Class
 *
 * @package Deposet
 */

namespace Deposet\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * PartialPaymentHandler class.
 */
class PartialPaymentHandler {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'woocommerce_order_status_changed', array( $this, 'handle_stock_reduction' ), 10, 4 );
		add_action( 'woocommerce_payment_complete', array( $this, 'handle_payment_complete' ) );
		add_filter( 'woocommerce_order_item_display_meta_key', array( $this, 'format_meta_key' ), 10, 3 );
		add_filter( 'woocommerce_order_item_display_meta_value', array( $this, 'format_meta_value' ), 10, 3 );
	}

	/**
	 * Handle stock reduction based on settings.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $old_status Old status.
	 * @param string    $new_status New status.
	 * @param \WC_Order $order Order object.
	 */
	public function handle_stock_reduction( $order_id, $old_status, $new_status, $order ) {
		if ( $order->get_meta( '_deposet_order' ) !== 'yes' ) {
			return;
		}

		$stock_reduce_on = get_option( 'deposet_stock_reduce', 'deposit' );

		// Reduce stock on deposit payment.
		if ( 'deposit' === $stock_reduce_on && in_array( $new_status, array( 'processing', 'completed' ), true ) && 'pending' === $old_status ) {
			if ( ! $order->get_meta( '_deposet_stock_reduced' ) ) {
				wc_reduce_stock_levels( $order_id );
				$order->update_meta_data( '_deposet_stock_reduced', 'yes' );
				$order->save();
			}
		}
	}

	/**
	 * Handle payment complete.
	 *
	 * @param int $order_id Order ID.
	 */
	public function handle_payment_complete( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order || $order->get_meta( '_deposet_order' ) !== 'yes' ) {
			return;
		}

		// Add payment completion note.
		$order->add_order_note(
			__( 'Deposit payment completed successfully.', 'deposet' )
		);

		do_action( 'deposet_payment_complete', $order );
	}

	/**
	 * Format meta keys for display.
	 *
	 * @param string                 $display_key Display key.
	 * @param \WC_Meta_Data          $meta Meta data.
	 * @param \WC_Order_Item_Product $item Order item.
	 * @return string
	 */
	public function format_meta_key( $display_key, $meta, $item ) {
		$key = $meta->key;

		$labels = array(
			'_deposet_enabled'       => __( 'Deposit Enabled', 'deposet' ),
			'_deposet_type'          => __( 'Deposit Type', 'deposet' ),
			'_deposet_amount'        => __( 'Deposit Amount', 'deposet' ),
			'_deposet_deposit_value' => __( 'Deposit Value', 'deposet' ),
			'_deposet_remaining'     => __( 'Remaining Balance', 'deposet' ),
			'_deposet_full_price'    => __( 'Full Price', 'deposet' ),
		);

		return isset( $labels[ $key ] ) ? $labels[ $key ] : $display_key;
	}

	/**
	 * Format meta values for display.
	 *
	 * @param string                 $display_value Display value.
	 * @param \WC_Meta_Data          $meta Meta data.
	 * @param \WC_Order_Item_Product $item Order item.
	 * @return string
	 */
	public function format_meta_value( $display_value, $meta, $item ) {
		$key = $meta->key;

		// Format currency values.
		if ( in_array( $key, array( '_deposet_deposit_value', '_deposet_remaining', '_deposet_full_price' ), true ) ) {
			return wc_price( $meta->value );
		}

		// Format type.
		if ( '_deposet_type' === $key ) {
			return 'percentage' === $meta->value ? __( 'Percentage', 'deposet' ) : __( 'Fixed Amount', 'deposet' );
		}

		// Format enabled.
		if ( '_deposet_enabled' === $key ) {
			return 'yes' === $meta->value ? __( 'Yes', 'deposet' ) : __( 'No', 'deposet' );
		}

		return $display_value;
	}
}