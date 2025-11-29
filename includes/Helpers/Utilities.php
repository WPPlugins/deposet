<?php
/**
 * Utilities Helper Class
 *
 * @package Deposet
 */

namespace Deposet\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Utilities class.
 */
class Utilities {

	/**
	 * Get product deposit data.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array|false
	 */
	public static function get_product_deposit_data( $product ) {
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return false;
		}

		$product_id = $product->get_id();
		$price = $product->get_price();

		if ( ! $price ) {
			return false;
		}

		// Check if deposits are globally enabled first
		if ( get_option( 'deposet_enable' ) !== 'yes' ) {
			return false;
		}

		// Check if product inherits global settings
		$inherit_global = get_post_meta( $product_id, '_deposet_inherit', true );
		$global_enabled = get_option( 'deposet_enable', 'no' );
		
		// If no inherit setting exists, default to inherit if global deposits are enabled
		if ( empty( $inherit_global ) ) {
			$inherit_global = ( $global_enabled === 'yes' ) ? 'yes' : 'no';
		}
		
		if ( $inherit_global === 'yes' ) {
			// Use global settings - check category first, then global
			$category_deposit = self::get_category_deposit( $product );
			
			if ( $category_deposit ) {
				$deposit_type = $category_deposit['type'];
				$deposit_amount = $category_deposit['amount'];
			} else {
				$deposit_type = get_option( 'deposet_type', 'percentage' );
				$deposit_amount = get_option( 'deposet_amount', '50' );
			}
		} else {
			// Use product-specific settings override from global settings
			$deposit_type = get_post_meta( $product_id, '_deposet_type', true );
			$deposit_amount = get_post_meta( $product_id, '_deposet_amount', true );

			// If no product settings in override mode, use category or global settings as fallback
			if ( empty( $deposit_type ) ) {
				$category_deposit = self::get_category_deposit( $product );
				
				if ( $category_deposit ) {
					$deposit_type = $category_deposit['type'];
					$deposit_amount = $category_deposit['amount'];
				} else {
					$deposit_type = get_option( 'deposet_type', 'percentage' );
					$deposit_amount = get_option( 'deposet_amount', '50' );
				}
			}
		}

		if ( ! $deposit_amount ) {
			return false;
		}

		// Calculate deposit amount.
		if ( 'percentage' === $deposit_type ) {
			$deposit_value = ( $price * $deposit_amount ) / 100;
		} else {
			$deposit_value = min( floatval( $deposit_amount ), $price );
		}

		$remaining = $price - $deposit_value;

		return array(
			'type'          => $deposit_type,
			'amount'        => $deposit_amount,
			'deposit_value' => $deposit_value,
			'remaining'     => $remaining,
			'total'         => $price,
		);
	}

	/**
	 * Get category deposit rule for product.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array|false
	 */
	public static function get_category_deposit( $product ) {
		$category_ids = $product->get_category_ids();
		$rules = get_option( 'deposet_category_rules', array() );

		if ( empty( $rules ) || empty( $category_ids ) ) {
			return false;
		}

		foreach ( $rules as $rule ) {
			if ( isset( $rule['category_id'] ) && isset( $rule['deposit_type'] ) && isset( $rule['deposit_amount'] ) && in_array( $rule['category_id'], $category_ids, true ) ) {
				return array(
					'type'   => $rule['deposit_type'],
					'amount' => $rule['deposit_amount'],
				);
			}
		}

		return false;
	}

	/**
	 * Check if user can use deposits.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function can_user_use_deposits( $user_id = 0 ) {
		// Check if deposits are enabled.
		if ( get_option( 'deposet_enable' ) !== 'yes' ) {
			return false;
		}

		// Check login requirement.
		if ( get_option( 'deposet_require_login' ) === 'yes' && ! is_user_logged_in() ) {
			return false;
		}

		// Check user role restrictions.
		if ( $user_id && is_user_logged_in() ) {
			$user = get_userdata( $user_id );
			$disabled_roles = get_option( 'deposet_disable_roles', array() );
			
			if ( ! empty( $disabled_roles ) && $user && array_intersect( $disabled_roles, $user->roles ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Format deposit amount for display.
	 *
	 * @param float  $amount Amount.
	 * @param string $type Type (fixed or percentage).
	 * @return string
	 */
	public static function format_deposit_amount( $amount, $type ) {
		if ( 'percentage' === $type ) {
			return $amount . '%';
		}

		return wc_price( $amount );
	}

	/**
	 * Calculate cart deposit total.
	 *
	 * @param array $cart_contents Cart contents.
	 * @return array
	 */
	public static function calculate_cart_deposit_total( $cart_contents ) {
		$total_deposit = 0;
		$total_remaining = 0;
		$has_deposit = false;

		foreach ( $cart_contents as $cart_item ) {
			if ( isset( $cart_item['deposet']['enabled'] ) && $cart_item['deposet']['enabled'] ) {
				$has_deposit = true;
				$quantity = $cart_item['quantity'];
				$total_deposit += $cart_item['deposet']['deposit_value'] * $quantity;
				$total_remaining += $cart_item['deposet']['remaining'] * $quantity;
			}
		}

		return array(
			'has_deposit'     => $has_deposit,
			'total_deposit'   => $total_deposit,
			'total_remaining' => $total_remaining,
		);
	}

	/**
	 * Get deposit status label.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function get_deposit_status_label( $status ) {
		$labels = array(
			'partial'  => __( 'Partially Paid', 'deposet' ),
			'complete' => __( 'Fully Paid', 'deposet' ),
			'pending'  => __( 'Pending', 'deposet' ),
			'refunded' => __( 'Refunded', 'deposet' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Log debug message.
	 *
	 * @param string $message Message.
	 * @param string $level Log level.
	 */
	public static function log( $message, $level = 'info' ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			$logger = wc_get_logger();
			$logger->log( $level, $message, array( 'source' => 'deposet' ) );
		}
	}

	/**
	 * Sanitize deposit settings.
	 *
	 * @param array $settings Settings array.
	 * @return array
	 */
	public static function sanitize_settings( $settings ) {
		$sanitized = array();

		foreach ( $settings as $key => $value ) {
			if ( is_array( $value ) ) {
				$sanitized[ $key ] = array_map( 'sanitize_text_field', $value );
			} else {
				$sanitized[ $key ] = sanitize_text_field( $value );
			}
		}

		return $sanitized;
	}

	/**
	 * Get payment gateway title.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string
	 */
	public static function get_gateway_title( $gateway_id ) {
		$gateways = WC()->payment_gateways->payment_gateways();
		
		if ( isset( $gateways[ $gateway_id ] ) ) {
			return $gateways[ $gateway_id ]->get_title();
		}

		return $gateway_id;
	}

	/**
	 * Calculate checkout deposit based on total amount.
	 *
	 * @param float  $total Total amount.
	 * @param string $type Deposit type (fixed or percentage).
	 * @param float  $amount Deposit amount.
	 * @return array|false
	 */
	public static function calculate_checkout_deposit( $total, $type, $amount ) {
		if ( $total <= 0 || ! $amount ) {
			return false;
		}

		// Calculate deposit amount.
		if ( 'percentage' === $type ) {
			$deposit_value = ( $total * $amount ) / 100;
		} else {
			$deposit_value = min( floatval( $amount ), $total );
		}

		$remaining = $total - $deposit_value;

		return array(
			'type'          => $type,
			'amount'        => $amount,
			'deposit_value' => $deposit_value,
			'remaining'     => $remaining,
			'total'         => $total,
		);
	}
}