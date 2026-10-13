<?php
/**
 * Partial Payment Helper Functions
 *
 * @package Deposet
 */

namespace Deposet\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * PartialPaymentHelper class.
 */
class PartialPaymentHelper {

	/**
	 * Get sub payment sequence number for a parent order.
	 *
	 * @param int $parent_id Parent order ID.
	 * @param int $current_order_id Current order ID.
	 * @return int
	 */
	public static function get_sub_payment_sequence( $parent_id, $current_order_id ) {
		global $wpdb;

		// Get all partial payments for this parent order, ordered by creation date.
		// Direct query for child payment posts; request-scoped, no caching needed.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$partial_payments = $wpdb->get_results( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts}
			WHERE post_type = 'deposet_payment'
			AND post_parent = %d
			ORDER BY post_date ASC",
			$parent_id
		) );

		// Find the sequence number of current order
		$sequence = 1;
		foreach ( $partial_payments as $payment ) {
			if ( $payment->ID == $current_order_id ) {
				return $sequence;
			}
			$sequence++;
		}

		return 1; // Fallback
	}

	/**
	 * Get formatted partial payment number.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	public static function get_formatted_payment_number( $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order || 'deposet_payment' !== $order->get_type() ) {
			return '#' . $order_id;
		}

		$parent_id = $order->get_parent_id();
		if ( ! $parent_id ) {
			return '#' . $order_id;
		}

		$sequence = self::get_sub_payment_sequence( $parent_id, $order_id );
		return '#' . $parent_id . '-' . $sequence;
	}

	/**
	 * Get formatted parent order number with sequence.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	public static function get_formatted_parent_number( $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order || 'deposet_payment' !== $order->get_type() ) {
			return '#' . $order_id;
		}

		$parent_id = $order->get_parent_id();
		if ( ! $parent_id ) {
			return '—';
		}

		$parent_order = wc_get_order( $parent_id );
		if ( ! $parent_order ) {
			return '—';
		}

		$sequence = self::get_sub_payment_sequence( $parent_id, $order_id );
		return '#' . $parent_order->get_order_number() . '-' . $sequence;
	}

	/**
	 * Get all partial payments for a parent order with sequence numbers.
	 *
	 * @param int $parent_id Parent order ID.
	 * @return array
	 */
	public static function get_partial_payments_with_sequence( $parent_id ) {
		global $wpdb;

		// Direct query for a parent order's child payment posts; request-scoped.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$partial_payments = $wpdb->get_results( $wpdb->prepare(
			"SELECT ID, post_date FROM {$wpdb->posts}
			WHERE post_type = 'deposet_payment'
			AND post_parent = %d
			ORDER BY post_date ASC",
			$parent_id
		) );

		$payments_with_sequence = array();
		$sequence = 1;

		foreach ( $partial_payments as $payment ) {
			$payments_with_sequence[] = array(
				'order_id' => $payment->ID,
				'sequence' => $sequence,
				'formatted_number' => '#' . $payment->ID . '-' . $sequence,
				'created_date' => $payment->post_date
			);
			$sequence++;
		}

		return $payments_with_sequence;
	}
}
