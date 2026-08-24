<?php
/**
 * Deposet Order Class
 *
 * @package Deposet
 */

namespace Deposet\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * DeposetOrder class extending WC_Order.
 */
class DeposetOrder extends \WC_Order {

	/**
	 * Get order type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'deposet_payment';
	}

	/**
	 * Get post status.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_status( $context = 'view' ) {
		$status = $this->get_prop( 'status', $context );
		
		if ( empty( $status ) ) {
			$status = 'wc-pending';
		}
		
		return $status;
	}

	/**
	 * Get post status.
	 *
	 * @return string
	 */
	public function get_post_status() {
		return 'publish';
	}

	/**
	 * Get created via.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_created_via( $context = 'view' ) {
		return 'admin';
	}

	/**
	 * Get customer ID.
	 *
	 * @param string $context Context.
	 * @return int
	 */
	public function get_customer_id( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_customer_id( $context );
		}
		return $this->get_prop( 'customer_id', $context );
	}

	/**
	 * Get user ID.
	 *
	 * @param string $context Context.
	 * @return int
	 */
	public function get_user_id( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_user_id( $context );
		}
		return $this->get_prop( 'customer_id', $context );
	}

	/**
	 * Get user.
	 *
	 * @return \WP_User|false
	 */
	public function get_user() {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_user();
		}
		return $this->get_user_id() ? get_user_by( 'id', $this->get_user_id() ) : false;
	}

	/**
	 * Get address property.
	 *
	 * @param string $prop Property name.
	 * @param string $address Address type.
	 * @param string $context Context.
	 * @return mixed
	 */
	public function get_address_prop( $prop, $address = 'billing', $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_address_prop( $prop, $address, $context );
		}
		
		$value = null;
		if ( array_key_exists( $prop, $this->data[ $address ] ) ) {
			$value = isset( $this->changes[ $address ][ $prop ] ) ? $this->changes[ $address ][ $prop ] : $this->data[ $address ][ $prop ];
			if ( 'view' === $context ) {
				// Mirrors WC_Abstract_Order::get_address_prop(); the hook prefix is
				// provided by get_hook_prefix() (a WooCommerce-prefixed value).
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Core WooCommerce order property filter pattern.
				$value = apply_filters( $this->get_hook_prefix() . $address . '_' . $prop, $value, $this );
			}
		}
		return $value;
	}

	/**
	 * Get billing first name.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_billing_first_name( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_billing_first_name( $context );
		}
		return $this->get_address_prop( 'first_name', 'billing', $context );
	}

	/**
	 * Get billing last name.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_billing_last_name( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_billing_last_name( $context );
		}
		return $this->get_address_prop( 'last_name', 'billing', $context );
	}

	/**
	 * Get billing company.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_billing_company( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_billing_company( $context );
		}
		return $this->get_address_prop( 'company', 'billing', $context );
	}

	/**
	 * Get billing address 1.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_billing_address_1( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_billing_address_1( $context );
		}
		return $this->get_address_prop( 'address_1', 'billing', $context );
	}

	/**
	 * Get billing address 2.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_billing_address_2( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_billing_address_2( $context );
		}
		return $this->get_address_prop( 'address_2', 'billing', $context );
	}

	/**
	 * Get billing city.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_billing_city( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_billing_city( $context );
		}
		return $this->get_address_prop( 'city', 'billing', $context );
	}

	/**
	 * Get billing state.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_billing_state( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_billing_state( $context );
		}
		return $this->get_address_prop( 'state', 'billing', $context );
	}

	/**
	 * Get billing postcode.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_billing_postcode( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_billing_postcode( $context );
		}
		return $this->get_address_prop( 'postcode', 'billing', $context );
	}

	/**
	 * Get billing country.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_billing_country( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_billing_country( $context );
		}
		return $this->get_address_prop( 'country', 'billing', $context );
	}

	/**
	 * Get billing email.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_billing_email( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_billing_email( $context );
		}
		return $this->get_address_prop( 'email', 'billing', $context );
	}

	/**
	 * Get billing phone.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_billing_phone( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_billing_phone( $context );
		}
		return $this->get_address_prop( 'phone', 'billing', $context );
	}

	/**
	 * Get shipping first name.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_shipping_first_name( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_shipping_first_name( $context );
		}
		return $this->get_address_prop( 'first_name', 'shipping', $context );
	}

	/**
	 * Get shipping last name.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_shipping_last_name( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_shipping_last_name( $context );
		}
		return $this->get_address_prop( 'last_name', 'shipping', $context );
	}

	/**
	 * Get shipping company.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_shipping_company( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_shipping_company( $context );
		}
		return $this->get_address_prop( 'company', 'shipping', $context );
	}

	/**
	 * Get shipping address 1.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_shipping_address_1( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_shipping_address_1( $context );
		}
		return $this->get_address_prop( 'address_1', 'shipping', $context );
	}

	/**
	 * Get shipping address 2.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_shipping_address_2( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_shipping_address_2( $context );
		}
		return $this->get_address_prop( 'address_2', 'shipping', $context );
	}

	/**
	 * Get shipping city.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_shipping_city( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_shipping_city( $context );
		}
		return $this->get_address_prop( 'city', 'shipping', $context );
	}

	/**
	 * Get shipping state.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_shipping_state( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_shipping_state( $context );
		}
		return $this->get_address_prop( 'state', 'shipping', $context );
	}

	/**
	 * Get shipping postcode.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_shipping_postcode( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_shipping_postcode( $context );
		}
		return $this->get_address_prop( 'postcode', 'shipping', $context );
	}

	/**
	 * Get shipping country.
	 *
	 * @param string $context Context.
	 * @return string
	 */
	public function get_shipping_country( $context = 'view' ) {
		$parent = wc_get_order( $this->get_parent_id() );
		if ( $parent ) {
			return $parent->get_shipping_country( $context );
		}
		return $this->get_address_prop( 'country', 'shipping', $context );
	}

	/**
	 * Get enhanced order number with sequence logic.
	 *
	 * @return string
	 */
	public function get_order_number() {
		$parent_id = $this->get_parent_id();
		$parent_order = wc_get_order( $parent_id );
		
		if ( ! $parent_order ) {
			return (string) $this->get_id();
		}
		
		$schedule = $parent_order->get_meta( '_deposet_payment_schedule' );
		$sub_order_id = $this->get_id();
		$sequence = 0;
		
		// Enhanced sequence logic based on payment schedule
		if ( is_array( $schedule ) && ! empty( $schedule ) ) {
			foreach ( $schedule as $index => $payment ) {
				if ( isset( $payment['id'] ) && $payment['id'] == $sub_order_id ) {
					$sequence = intval( $index ) + 1;
					break;
				}
			}
		}
		
		// Fallback to payment type based logic
		if ( $sequence === 0 ) {
			$payment_type = $this->get_meta( '_deposet_payment_type', true );
			$sequence = ( 'deposit' === $payment_type ) ? 1 : 2;
		}
		
		$order_number = $parent_id . '-' . $sequence;
		
		/**
		 * Filter the order number for partial payments.
		 *
		 * @param string $order_number The order number.
		 * @param DeposetOrder $order The order object.
		 */
		return apply_filters( 'deposet_order_number', $order_number, $this );
	}

	/**
	 * Get enhanced order title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		$parent_id = $this->get_parent_id();
		$parent_order = wc_get_order( $parent_id );
		
		if ( ! $parent_order ) {
			/* translators: %s: payment number */
			return sprintf( __( 'Payment #%s details', 'deposet' ), esc_html( $this->get_id() ) );
		}
		
		$order_number = esc_html( $this->get_order_number() );
		$customer_name = $parent_order->get_billing_first_name() . ' ' . $parent_order->get_billing_last_name();
		$customer_name = trim( $customer_name );
		
		if ( empty( $customer_name ) ) {
			$customer_name = $parent_order->get_billing_email();
		}
		
		/* translators: %s: payment number */
		$title = sprintf( __( 'Payment #%s details', 'deposet' ), $order_number );
		
		/**
		 * Filter the order title for partial payments.
		 *
		 * @param string $title The order title.
		 * @param DeposetOrder $order The order object.
		 * @param string $order_number The order number.
		 * @param string $customer_name The customer name.
		 */
		return apply_filters( 'deposet_order_title', $title, $this, $order_number, $customer_name );
	}

	/**
	 * Get payment name with enhanced logic.
	 *
	 * @return string
	 */
	public function get_payment_name() {
		$parent_id = $this->get_parent_id();
		$parent_order = wc_get_order( $parent_id );
		
		if ( ! $parent_order ) {
			return __( 'Partial Payment', 'deposet' );
		}
		
		$payment_type = $this->get_meta( '_deposet_payment_type', true );
		$order_number = esc_html( $this->get_order_number() );
		
		if ( 'deposit' === $payment_type ) {
			/* translators: %s: order number */
			$name = sprintf( __( 'Deposit Payment for order %s', 'deposet' ), $order_number );
		} elseif ( 'remaining' === $payment_type ) {
			/* translators: %s: order number */
			$name = sprintf( __( 'Remaining Payment for order %s', 'deposet' ), $order_number );
		} else {
			/* translators: %s: order number */
			$name = sprintf( __( 'Partial Payment for order %s', 'deposet' ), $order_number );
		}
		
		/**
		 * Filter the payment name for partial payments.
		 *
		 * @param string $name The payment name.
		 * @param DeposetOrder $order The order object.
		 * @param string $payment_type The payment type.
		 * @param string $order_number The order number.
		 */
		return apply_filters( 'deposet_payment_name', $name, $this, $payment_type, $order_number );
	}

}
