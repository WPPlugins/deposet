<?php
/**
 * Custom Order Type Handler Class
 *
 * @package Deposet
 */

namespace Deposet\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * CustomOrderType class.
 */
class CustomOrderType {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_order_type' ) );
		add_action( 'init', array( $this, 'register_order_status' ) );
		add_filter( 'wc_order_statuses', array( $this, 'add_order_status' ) );
		add_filter( 'woocommerce_valid_order_statuses_for_payment_complete', array( $this, 'add_valid_statuses' ), 10, 2 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'handle_status_change' ), 10, 3 );
		add_action( 'woocommerce_new_order', array( $this, 'prevent_password_protection' ), 10, 1 );
	}

	/**
	 * Register custom order type for partial payments.
	 */
	public function register_order_type() {
		wc_register_order_type(
			'deposet_payment',
			array(
				'labels' => array(
					'name'               => __( 'Partial Payments', 'deposet' ),
					'singular_name'      => __( 'Partial Payment', 'deposet' ),
					'edit_item'          => __( 'Edit Payment', 'deposet' ),
					'search_items'       => __( 'Search Payments', 'deposet' ),
					'parent'             => __( 'Order', 'deposet' ),
					'menu_name'          => __( 'Partial Payments', 'deposet' ),
				),
				'public'                    => false,
				'show_ui'                   => true,
				'capability_type'           => 'shop_order',
				'capabilities'              => array(
					'create_posts' => 'do_not_allow',
				),
				'map_meta_cap'              => true,
				'publicly_queryable'        => false,
				'exclude_from_search'       => true,
				'show_in_menu'              => 'woocommerce',
				'hierarchical'              => false,
				'show_in_nav_menus'         => false,
				'rewrite'                   => false,
				'query_var'                 => false,
				'supports'                  => array( 'title', 'comments', 'custom-fields' ),
				'has_archive'               => false,
				'add_order_meta_boxes'       => true,
				'exclude_from_order_count'   => true,
				'exclude_from_order_views'   => true,
				'exclude_from_order_webhooks' => true,
				'exclude_from_order_reports' => true,
				'exclude_from_order_sales_reports' => true,
				'default_status'             => 'publish',
				'class_name'                => 'Deposet\Orders\DeposetOrder',
			)
		);
	}

	/**
	 * Register custom order status.
	 */
	public function register_order_status() {
		register_post_status(
			'wc-partially-paid',
			array(
				'label'                     => _x( 'Partially Paid', 'Order status', 'deposet' ),
				'public'                    => true,
				'show_in_admin_all_list'     => true,
				'show_in_admin_status_list'  => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop( 'Partially Paid <span class="count">(%s)</span>', 'Partially Paid <span class="count">(%s)</span>', 'deposet' ),
			)
		);
	}

	/**
	 * Add custom order status to WooCommerce order statuses.
	 *
	 * @param array $order_statuses Order statuses.
	 * @return array
	 */
	public function add_order_status( $order_statuses ) {
		$new_statuses = array();
		
		foreach ( $order_statuses as $key => $value ) {
			$new_statuses[ $key ] = $value;
			if ( 'wc-pending' === $key ) {
				$new_statuses['wc-partially-paid'] = __( 'Partially Paid', 'deposet' );
			}
		}
		
		return $new_statuses;
	}

	/**
	 * Add partially-paid as valid status for payment complete.
	 *
	 * @param array     $statuses Valid statuses.
	 * @param \WC_Order $order Order object.
	 * @return array
	 */
	public function add_valid_statuses( $statuses, $order ) {
		if ( $order->get_type() !== 'deposet_payment' ) {
			$statuses[] = 'partially-paid';
		}
		return $statuses;
	}

	/**
	 * Handle order status check for partially-paid.
	 *
	 * @param bool      $has_status Has status.
	 * @param \WC_Order $order Order object.
	 * @param string    $status Status to check.
	 * @return bool
	 */
	public function handle_order_status( $has_status, $order, $status ) {
		if ( 'partially-paid' === $order->get_status() ) {
			if ( is_array( $status ) ) {
				if ( in_array( 'pending', $status, true ) ) {
					$has_status = true;
				}
			} else {
				if ( 'pending' === $status ) {
					$has_status = true;
				}
			}
		}
		return $has_status;
	}

	/**
	 * Handle order status change.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $old_status Old status.
	 * @param string    $new_status New status.
	 */
	public function handle_status_change( $order_id, $old_status, $new_status ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			return;
		}

		// Handle partially-paid status
		if ( 'partially-paid' === $new_status ) {
			$this->handle_partially_paid_status( $order );
		}

		// Handle payment completion
		if ( 'completed' === $new_status && 'partially-paid' === $old_status ) {
			$this->handle_payment_completion( $order );
		}
	}

	/**
	 * Handle partially paid status.
	 *
	 * @param \WC_Order $order Order object.
	 */
	private function handle_partially_paid_status( $order ) {
		// Reduce stock if configured to do so
		$stock_reduce_on = get_option( 'deposet_stock_reduce', 'deposit' );
		
		if ( 'deposit' === $stock_reduce_on ) {
			wc_maybe_reduce_stock_levels( $order->get_id() );
		}

		// Update coupon usage counts
		wc_update_coupon_usage_counts( $order->get_id() );
	}

	/**
	 * Handle payment completion.
	 *
	 * @param \WC_Order $order Order object.
	 */
	private function handle_payment_completion( $order ) {
		// Mark all partial payments as completed
		$schedule = $order->get_meta( '_deposet_payment_schedule', true );
		
		if ( is_array( $schedule ) ) {
			foreach ( $schedule as $payment ) {
				if ( isset( $payment['id'] ) ) {
					$partial_payment = wc_get_order( $payment['id'] );
					if ( $partial_payment ) {
						$partial_payment->set_status( 'completed' );
						$partial_payment->save();
					}
				}
			}
		}

		// Update deposit status
		$order->update_meta_data( '_deposet_deposit_status', 'yes' );
		$order->update_meta_data( '_deposet_second_payment_paid', 'yes' );
		$order->save();
	}

	/**
	 *  prevent password protection.
	 *
	 * @param int $order_id Order ID.
	 */
	public function prevent_password_protection( $order_id ) {
		$order = wc_get_order( $order_id );
		
		if ( ! $order || 'deposet_payment' !== $order->get_type() ) {
			return;
		}
 
		wp_update_post( array(
			'ID' => $order_id,
			'post_status' => 'publish',
			'post_password' => '',
		) );
	}
}
