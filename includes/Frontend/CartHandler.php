<?php
/**
 * Cart Handler Class
 *
 * @package Deposet
 */

namespace Deposet\Frontend;

use Deposet\Helpers\Utilities;

defined( 'ABSPATH' ) || exit;

/**
 * CartHandler class.
 */
class CartHandler {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_data' ), 10, 2 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'get_cart_item_from_session' ), 10, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'calculate_deposit_totals' ), 99 );
		add_filter( 'woocommerce_cart_item_price', array( $this, 'display_cart_item_price' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_subtotal', array( $this, 'display_cart_item_subtotal_with_deposit' ), 10, 3 );
		// Per-item deposit breakdown. Works for both classic and block (Store API) carts.
		add_filter( 'woocommerce_get_item_data', array( $this, 'add_deposit_item_data' ), 10, 2 );
		add_action( 'woocommerce_cart_totals_after_order_total', array( $this, 'display_deposit_breakdown' ) );
		add_action( 'woocommerce_review_order_after_order_total', array( $this, 'display_deposit_breakdown' ) );
		add_filter( 'woocommerce_calculated_total', array( $this, 'recalculate_cart_total' ), 100, 2 );
	}

	/**
	 * Add deposit data to cart item.
	 *
	 * @param array $cart_item_data Cart item data.
	 * @param int   $product_id Product ID.
	 * @return array
	 */
	public function add_cart_item_data( $cart_item_data, $product_id ) {
		// The add-to-cart request is nonce protected by WooCommerce. This value
		// only selects a deposit option and is validated against the product's
		// allowed plans server-side before anything is applied.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by WooCommerce add-to-cart handling; value re-validated server-side.
		if ( ! isset( $_POST['deposet_option'] ) ) {
			return $cart_item_data;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- See note above.
		$option = sanitize_text_field( wp_unslash( $_POST['deposet_option'] ) );

		if ( '' === $option || 'full' === $option ) {
			return $cart_item_data;
		}

		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			return $cart_item_data;
		}

		// Resolve the specific option the shopper chose (a plan id, or the legacy
		// single "deposit"). Validation happens inside the resolver.
		$deposit_data = \Deposet\Plans\PlanResolver::deposit_data_for_selection( $product, $option );

		if ( $deposit_data ) {
			$cart_item_data['deposet'] = array(
				'enabled'       => true,
				'type'          => $deposit_data['type'],
				'amount'        => $deposit_data['amount'],
				'deposit_value' => $deposit_data['deposit_value'],
				'remaining'     => $deposit_data['remaining'],
				'full_price'    => $deposit_data['total'],
			);

			// Record the chosen plan so identical products with different plans
			// become distinct cart lines (WooCommerce hashes the cart item data).
			if ( 'deposit' !== $option ) {
				$cart_item_data['deposet']['plan_id'] = $option;
			}
			if ( ! empty( $deposit_data['plan_name'] ) ) {
				$cart_item_data['deposet']['plan_name'] = $deposit_data['plan_name'];
			}

			// Carry payment-plan (installments) data when present.
			if ( ! empty( $deposit_data['is_payment_plan'] ) ) {
				$cart_item_data['deposet']['is_payment_plan'] = true;
				$cart_item_data['deposet']['installments']    = $deposit_data['installments'];
				$cart_item_data['deposet']['schedule_rows']   = $deposit_data['schedule_rows'];
			}
		}

		return $cart_item_data;
	}

	/**
	 * Get cart item from session.
	 *
	 * @param array $cart_item Cart item.
	 * @param array $values Values.
	 * @return array
	 */
	public function get_cart_item_from_session( $cart_item, $values ) {
		// WooCommerce has already merged the stored values into $cart_item, so the
		// deposit has to be removed explicitly when it is no longer allowed.
		if ( ! Utilities::can_user_use_deposits( get_current_user_id() ) ) {
			unset( $cart_item['deposet'] );

			return $cart_item;
		}

		if ( isset( $values['deposet'] ) ) {
			$cart_item['deposet'] = $values['deposet'];
		}

		return $cart_item;
	}

	/**
	 * Drop deposits the current shopper is not allowed to use.
	 *
	 * Eligibility can change after an item was added: the shopper logs in or
	 * creates an account during checkout, or the merchant changes the settings.
	 * Totals are always recalculated before an order is created, so checking here
	 * keeps the amount charged and the deposit recorded on the order in step.
	 *
	 * @param \WC_Cart $cart Cart object.
	 */
	public function calculate_deposit_totals( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		if ( Utilities::can_user_use_deposits( get_current_user_id() ) ) {
			return;
		}

		foreach ( array_keys( $cart->cart_contents ) as $cart_item_key ) {
			unset( $cart->cart_contents[ $cart_item_key ]['deposet'] );
		}
	}

	/**
	 * Display cart item price with deposit info.
	 *
	 * @param string $price Price HTML.
	 * @param array  $cart_item Cart item.
	 * @param string $cart_item_key Cart item key.
	 * @return string
	 */
	public function display_cart_item_price( $price, $cart_item, $cart_item_key ) {
		if ( isset( $cart_item['deposet']['enabled'] ) && $cart_item['deposet']['enabled'] ) {
			$full_price = $cart_item['deposet']['full_price'];
			$deposit_html = '<span class="deposet-cart-price">';
			$deposit_html .= '<strong>' . wc_price( $full_price ) . '</strong>';
			$deposit_html .= '</span>';
			
			return $deposit_html;
		}

		return $price;
	}

	/**
	 * Add the per-item deposit breakdown as cart item data.
	 *
	 * This uses the `woocommerce_get_item_data` filter, which WooCommerce renders
	 * in the classic cart and also exposes through the Store API so it appears in
	 * the block-based Cart and Checkout as well.
	 *
	 * @param array $item_data Existing item data.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function add_deposit_item_data( $item_data, $cart_item ) {
		if ( empty( $cart_item['deposet']['enabled'] ) ) {
			return $item_data;
		}

		// Name the chosen option so different plans on the same product are clear.
		if ( ! empty( $cart_item['deposet']['plan_name'] ) ) {
			$item_data[] = array(
				'key'     => __( 'Payment option', 'deposet' ),
				'value'   => $cart_item['deposet']['plan_name'],
				'display' => $cart_item['deposet']['plan_name'],
			);
		}

		// These are stored per unit and captured when the item was added, so scale
		// them to the line the row sits on: by quantity, so the figures move when
		// the shopper changes it, and by the line's discount, so coupons reach them.
		$line_quantity  = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 1;
		$discount_ratio = Utilities::get_line_discount_ratio( $cart_item );
		$deposit_value  = (float) $cart_item['deposet']['deposit_value'] * $line_quantity * $discount_ratio;
		$remaining      = (float) $cart_item['deposet']['remaining'] * $line_quantity * $discount_ratio;

		if ( ! empty( $cart_item['deposet']['is_payment_plan'] ) ) {
			$installments = (int) $cart_item['deposet']['installments'];

			/* translators: %d: number of installments */
			$plan_label = sprintf( _n( '%d installment', '%d installments', $installments, 'deposet' ), $installments );

			$item_data[] = array(
				'key'     => __( 'Payment plan', 'deposet' ),
				'value'   => $plan_label,
				'display' => $plan_label,
			);

			$item_data[] = array(
				'key'     => __( 'Due today', 'deposet' ),
				'value'   => wp_strip_all_tags( wc_price( $deposit_value ) ),
				'display' => wc_price( $deposit_value ),
			);

			$item_data[] = array(
				'key'     => __( 'Remaining', 'deposet' ),
				'value'   => wp_strip_all_tags( wc_price( $remaining ) ),
				'display' => wc_price( $remaining ),
			);

			return $item_data;
		}

		$item_data[] = array(
			'key'     => __( 'Deposit amount', 'deposet' ),
			'value'   => wp_strip_all_tags( wc_price( $deposit_value ) ),
			'display' => wc_price( $deposit_value ),
		);

		$item_data[] = array(
			'key'     => __( 'Future payments', 'deposet' ),
			'value'   => wp_strip_all_tags( wc_price( $remaining ) ),
			'display' => wc_price( $remaining ),
		);

		return $item_data;
	}

	/**
	 * Display cart item subtotal with deposit info.
	 *
	 * @param string $subtotal Subtotal HTML.
	 * @param array  $cart_item Cart item.
	 * @param string $cart_item_key Cart item key.
	 * @return string
	 */
	public function display_cart_item_subtotal_with_deposit( $subtotal, $cart_item, $cart_item_key ) {
		if ( isset( $cart_item['deposet']['enabled'] ) && $cart_item['deposet']['enabled'] ) {
			$quantity = $cart_item['quantity'];
			$total_deposit = (float) $cart_item['deposet']['deposit_value'] * $quantity * Utilities::get_line_discount_ratio( $cart_item );
			
			$subtotal .= '<br><small class="deposet-subtotal-note">';
			$subtotal .= '(' . wc_price( $total_deposit ) . ' ' . esc_html__( 'payable in deposit', 'deposet' ) . ')';
			$subtotal .= '</small>';
		}

		return $subtotal;
	}

	/**
	 * Display deposit breakdown in cart/checkout.
	 */
	public function display_deposit_breakdown() {
		$has_deposit = false;
		$total_deposit = 0;
		$total_remaining = 0;
		$regular_amount = 0;
		$is_checkout_deposit = false;

		if ( is_checkout() ) {
			if ( Utilities::checkout_deposit_selected() ) {
				// Recalculated from the current cart rather than read back from the
				// session, so coupons and quantity changes are reflected as soon as
				// the totals are refreshed.
				$deposit_data = Utilities::get_checkout_deposit_context( WC()->cart );
				if ( $deposit_data ) {
					$has_deposit = true;
					$is_checkout_deposit = true;
					// `due_today` is the amount actually charged now (deposit plus any
					// shipping/tax/fees that are not deferred), so the "Due Today" row
					// matches the order total below it.
					$total_deposit = isset( $deposit_data['due_today'] ) ? $deposit_data['due_today'] : $deposit_data['deposit_value'];
					$total_remaining = $deposit_data['remaining'];
					$regular_amount = 0;
				}
			}
		}

		// If not checkout deposit, check for product deposits
		if ( ! $is_checkout_deposit ) {
			$breakdown = Utilities::get_cart_deposit_breakdown( WC()->cart );

			if ( $breakdown ) {
				$has_deposit = true;
				// `due_today` already covers the non-deposit items and whatever
				// share of shipping/tax/fees is charged upfront.
				$total_deposit   = $breakdown['due_today'];
				$total_remaining = $breakdown['deferred_total'];
				$regular_amount  = 0;
			}
		}

		if ( ! $has_deposit ) {
			return;
		}

		// Store deposit info in cart for checkout processing
		WC()->cart->deposit_info = array(
			'deposit_enabled' => true,
			'deposit_amount' => $total_deposit,
			'remaining_amount' => $total_remaining,
			'regular_amount' => $regular_amount,
			'deposit_breakdown' => array(
				'deposit' => $total_deposit,
				'remaining' => $total_remaining,
			),
			'payment_schedule' => array(
				'deposit' => array(
					'id' => '',
					'title' => __( 'Deposit', 'deposet' ),
					'type' => 'deposit',
					'total' => $total_deposit,
				),
				'remaining' => array(
					'id' => '',
					'title' => __( 'Remaining Balance', 'deposet' ),
					'type' => 'remaining',
					'total' => $total_remaining,
				),
			),
		);

		$to_pay_text = __( 'Due Today', 'deposet' );
		$future_payment_text = __( 'Future Payments', 'deposet' );
		?>
		<tr class="deposet-breakdown">
			<th><?php echo esc_html( $to_pay_text ); ?></th>
			<td data-title="<?php echo esc_attr( $to_pay_text ); ?>">
				<strong><?php echo wp_kses_post( wc_price( $total_deposit + $regular_amount ) ); ?></strong>
			</td>
		</tr>
		<tr class="deposet-breakdown">
			<th><?php echo esc_html( $future_payment_text ); ?></th>
			<td data-title="<?php echo esc_attr( $future_payment_text ); ?>">
				<strong><?php echo wp_kses_post( wc_price( $total_remaining ) ); ?></strong>
			</td>
		</tr>
		<?php
	}

	/**
	 * Recalculate cart total for deposits.
	 *
	 * @param float    $total Cart total.
	 * @param \WC_Cart $cart Cart object.
	 * @return float
	 */
	public function recalculate_cart_total( $total, $cart ) {
		// `$total` is the authoritative full total at this point in the filter
		// chain. Re-capture it so the display paths, which read the captured copy,
		// agree with the figure the charge was derived from.
		Utilities::capture_full_order_total( $total, $cart );

		$breakdown = Utilities::get_cart_deposit_breakdown( $cart, $total );

		if ( ! $breakdown ) {
			return $total;
		}

		// Store deposit info in session.
		WC()->session->set( 'deposet_cart_deposit_amount', $breakdown['deposit_products'] );
		WC()->session->set( 'deposet_cart_due_amount', $breakdown['deferred_total'] );
		WC()->session->set( 'deposet_cart_regular_amount', $breakdown['regular_amount'] );

		// Charge only the amount due today: the full total minus whatever is
		// deferred. How much is deferred depends on the calculation base setting.
		return $breakdown['due_today'];
	}
}