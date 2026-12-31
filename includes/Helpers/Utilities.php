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
	 * Full cart total for the current request, captured before any deposit
	 * reduction is applied.
	 *
	 * @var float|null
	 */
	private static $full_order_total = null;

	/**
	 * Get product deposit data.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array|false
	 */
	public static function get_product_deposit_data( $product ) {
		return \Deposet\Plans\PlanResolver::for_product( $product );
	}

	/**
	 * Get category deposit rule for product.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array|false
	 */
	public static function get_category_deposit( $product ) {
		return \Deposet\Plans\PlanResolver::get_category_deposit( $product );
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
	 * Render the trust-building admin sidebar (company info, support, other products).
	 *
	 * Shared between the Settings and Category Deposits admin pages.
	 */
	public static function render_admin_sidebar() {
		$products = array(
			array(
				'name' => __( 'Apselo Plugins', 'deposet' ),
				'desc' => __( 'Explore our full suite of WooCommerce & WordPress tools.', 'deposet' ),
				'url'  => 'https://apselo.com/',
				'icon' => 'dashicons-admin-plugins',
			),
			array(
				'name' => __( 'Premium Add-ons', 'deposet' ),
				'desc' => __( 'Unlock advanced payment plans and automation.', 'deposet' ),
				'url'  => 'https://apselo.com',
				'icon' => 'dashicons-star-filled',
			),
		);

		$support_links = array(
			array(
				'label' => __( 'Documentation', 'deposet' ),
				'url'   => 'https://apselo.com/docs',
				'icon'  => 'dashicons-book',
			),
			array(
				'label' => __( 'Get Support', 'deposet' ),
				'url'   => 'https://apselo.com/support',
				'icon'  => 'dashicons-sos',
			),
			array(
				'label' => __( 'Request a Feature', 'deposet' ),
				'url'   => 'https://apselo.com/support',
				'icon'  => 'dashicons-lightbulb',
			),
			array(
				'label' => __( 'Rate Us ★★★★★', 'deposet' ),
				'url'   => 'https://wordpress.org/support/plugin/deposet/reviews/#new-post',
				'icon'  => 'dashicons-heart',
			),
		);
		?>
		<aside class="deposet-sidebar">
			<!-- Company / brand card -->
			<div class="deposet-side-card deposet-side-card--brand">
				<div class="deposet-side-brand">
					<span class="dashicons dashicons-money-alt"></span>
					<div>
						<strong>Deposet</strong>
						<span class="deposet-side-brand__by">
							<?php
							/* translators: %s: company name. */
							printf( esc_html__( 'by %s', 'deposet' ), 'Apselo' );
							?>
						</span>
					</div>
				</div>
				<p class="deposet-side-card__text">
					<?php esc_html_e( 'Deposet is built and maintained by Apselo - helping thousands of stores accept deposits and partial payments with confidence.', 'deposet' ); ?>
				</p>
				<a href="https://apselo.com" target="_blank" rel="noopener noreferrer" class="deposet-side-btn">
					<?php esc_html_e( 'Visit Apselo', 'deposet' ); ?>
					<span class="dashicons dashicons-external"></span>
				</a>
			</div>

			<!-- Support card -->
			<div class="deposet-side-card">
				<h3 class="deposet-side-card__title">
					<span class="dashicons dashicons-sos"></span>
					<?php esc_html_e( 'Help & Support', 'deposet' ); ?>
				</h3>
				<ul class="deposet-side-links">
					<?php foreach ( $support_links as $link ) : ?>
						<li>
							<a href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="noopener noreferrer">
								<span class="dashicons <?php echo esc_attr( $link['icon'] ); ?>"></span>
								<?php echo esc_html( $link['label'] ); ?>
								<span class="dashicons dashicons-arrow-right-alt2 deposet-side-links__arrow"></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>

			<!-- Other products card -->
			<div class="deposet-side-card">
				<h3 class="deposet-side-card__title">
					<span class="dashicons dashicons-products"></span>
					<?php esc_html_e( 'More from Apselo', 'deposet' ); ?>
				</h3>
				<div class="deposet-side-products">
					<?php foreach ( $products as $product ) : ?>
						<a href="<?php echo esc_url( $product['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="deposet-side-product">
							<span class="deposet-side-product__icon dashicons <?php echo esc_attr( $product['icon'] ); ?>"></span>
							<span class="deposet-side-product__body">
								<strong><?php echo esc_html( $product['name'] ); ?></strong>
								<span><?php echo esc_html( $product['desc'] ); ?></span>
							</span>
						</a>
					<?php endforeach; ?>
				</div>
			</div>

			<!-- Trust badge -->
			<div class="deposet-side-card deposet-side-card--trust">
				<span class="dashicons dashicons-shield-alt"></span>
				<p><?php esc_html_e( 'Secure, GDPR-friendly and built to WordPress coding standards.', 'deposet' ); ?></p>
			</div>
		</aside>
		<?php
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

	/**
	 * How much of a cart line survives its discounts, as a 0-1 factor.
	 *
	 * Per-product deposit figures are captured when the item is added to the cart
	 * and never revisited, so a coupon applied later would otherwise leave them
	 * untouched. Scaling by the line's own discount keeps them honest.
	 *
	 * @param array $cart_item Cart item.
	 * @return float
	 */
	public static function get_line_discount_ratio( $cart_item ) {
		$line_subtotal = isset( $cart_item['line_subtotal'] ) ? (float) $cart_item['line_subtotal'] : 0.0;
		$line_total    = isset( $cart_item['line_total'] ) ? (float) $cart_item['line_total'] : $line_subtotal;

		if ( $line_subtotal <= 0 ) {
			return 1.0;
		}

		return max( 0.0, min( 1.0, $line_total / $line_subtotal ) );
	}

	/**
	 * Product total the deposit is worked out from, after cart discounts.
	 *
	 * `WC_Cart::get_subtotal()` is the pre-discount figure, so using it makes a
	 * percentage deposit ignore coupons entirely. `get_cart_contents_total()` is
	 * the same sum after discounts and is identical when no coupon is applied.
	 *
	 * @param \WC_Cart $cart Cart object.
	 * @return float
	 */
	public static function get_cart_product_base( $cart ) {
		if ( $cart && method_exists( $cart, 'get_cart_contents_total' ) ) {
			return (float) $cart->get_cart_contents_total();
		}

		return $cart ? (float) $cart->get_subtotal() : 0.0;
	}

	/**
	 * Deposit calculation base mode.
	 *
	 * 'subtotal'    - legacy behaviour: the deposit applies to the product
	 *                 subtotal only, and shipping/tax/fees are charged in full
	 *                 together with the deposit.
	 * 'order_total' - the deposit applies to the whole billed amount (products
	 *                 plus shipping, tax and fees).
	 *
	 * @return string
	 */
	public static function get_deposit_base_mode() {
		$mode = get_option( 'deposet_deposit_base', 'subtotal' );

		return in_array( $mode, array( 'subtotal', 'order_total' ), true ) ? $mode : 'subtotal';
	}

	/**
	 * Capture the full order total before any deposit reduction.
	 *
	 * Hooked very early on `woocommerce_calculated_total` so we always know what
	 * the shopper would pay when choosing "Pay Full Amount", even after our own
	 * late filter has reduced the cart total down to the deposit.
	 *
	 * @param float    $total Cart total.
	 * @param \WC_Cart $cart Cart object.
	 * @return float Unmodified total.
	 */
	public static function capture_full_order_total( $total, $cart ) {
		self::$full_order_total = (float) $total;

		// Mirror it into the session purely as a cross-request fallback. Only do so
		// when a session already exists, so this never creates one for a visitor
		// who would not otherwise have had it. WooCommerce ignores writes that do
		// not change the stored value, so this adds no extra saves.
		if ( function_exists( 'WC' ) && WC()->session && method_exists( WC()->session, 'has_session' ) && WC()->session->has_session() ) {
			WC()->session->set( 'deposet_full_order_total', (float) $total );
		}

		return $total;
	}

	/**
	 * Get the full order total (what "Pay Full Amount" actually charges).
	 *
	 * @param \WC_Cart|null $cart Cart object.
	 * @param bool          $use_cart_fallback Whether to fall back to the cart total,
	 *                                         which may itself already be reduced to
	 *                                         the deposit.
	 * @return float
	 */
	public static function get_full_order_total( $cart = null, $use_cart_fallback = true ) {
		if ( null !== self::$full_order_total ) {
			return self::$full_order_total;
		}

		if ( function_exists( 'WC' ) && WC()->session ) {
			$stored = WC()->session->get( 'deposet_full_order_total' );

			if ( null !== $stored && '' !== $stored ) {
				return (float) $stored;
			}
		}

		if ( ! $use_cart_fallback ) {
			return 0.0;
		}

		if ( ! $cart && function_exists( 'WC' ) ) {
			$cart = WC()->cart;
		}

		return $cart ? (float) $cart->get_total( 'edit' ) : 0.0;
	}

	/**
	 * Build the checkout-wide deposit context for the current cart.
	 *
	 * Returns the deposit figures together with `due_today` (what the gateway
	 * will actually charge now) and `full_total` (the real order total), so the
	 * amounts shown to the shopper always match the amounts charged.
	 *
	 * @param \WC_Cart|null $cart Cart object.
	 * @param float|null    $full_total Authoritative full total, when the caller
	 *                                  already has it (e.g. inside the
	 *                                  `woocommerce_calculated_total` filter).
	 * @return array|false
	 */
	public static function get_checkout_deposit_context( $cart = null, $full_total = null ) {
		if ( ! $cart && function_exists( 'WC' ) ) {
			$cart = WC()->cart;
		}

		if ( ! $cart ) {
			return false;
		}

		if ( null === $full_total ) {
			$full_total = self::get_full_order_total( $cart );
		}

		return self::build_deposit_context( self::get_cart_product_base( $cart ), (float) $full_total );
	}

	/**
	 * Deposit context for an order, used where the cart is no longer available.
	 *
	 * Mirrors the pre-1.1.4 fallback, which read the product subtotal straight off
	 * the order, and adds the full order total needed by 'order_total' mode.
	 *
	 * @param \WC_Order $order Order object.
	 * @return array|false
	 */
	public static function get_order_deposit_context( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return false;
		}

		// Product total after cart discounts, to match the cart-side calculation.
		$subtotal = (float) $order->get_subtotal() - (float) $order->get_total_discount();

		// The order total has already been reduced to the deposit by the time this
		// runs, so prefer the total captured during the cart calculation and only
		// rebuild it from the order's own parts as a last resort.
		$full_total = self::get_full_order_total( null, false );

		if ( $full_total <= 0 ) {
			$full_total = $subtotal
				+ (float) $order->get_shipping_total()
				+ (float) $order->get_total_tax()
				+ (float) $order->get_total_fees();
		}

		return self::build_deposit_context( $subtotal, $full_total );
	}

	/**
	 * Shared deposit maths for the checkout-wide deposit option.
	 *
	 * @param float $subtotal Product subtotal, excluding tax.
	 * @param float $full_total Full amount payable when paying in full.
	 * @return array|false
	 */
	private static function build_deposit_context( $subtotal, $full_total ) {
		$mode = self::get_deposit_base_mode();
		$base = ( 'order_total' === $mode && $full_total > 0 ) ? $full_total : $subtotal;

		if ( $base <= 0 ) {
			return false;
		}

		$deposit_data = \Deposet\Plans\PlanResolver::for_checkout_total( $base );

		if ( ! $deposit_data ) {
			return false;
		}

		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;

		// Everything that is never deferred in 'subtotal' mode: shipping, tax and
		// fees, less any cart-level discounts.
		$extras = ( 'order_total' === $mode ) ? 0.0 : ( $full_total - $subtotal );

		$due_today = max( 0, round( $deposit_data['deposit_value'] + $extras, $decimals ) );
		$remaining = max( 0, round( $full_total - $due_today, $decimals ) );

		$deposit_data['base_mode']  = $mode;
		$deposit_data['full_total'] = round( $full_total, $decimals );
		$deposit_data['extras']     = round( $extras, $decimals );
		$deposit_data['due_today']  = $due_today;
		$deposit_data['remaining']  = $remaining;

		return $deposit_data;
	}

	/**
	 * Deposit breakdown for a cart that carries per-product deposits.
	 *
	 * In 'subtotal' mode only the products' own remaining balances are deferred,
	 * so shipping, tax and fees are all charged upfront - the pre-1.1.4
	 * behaviour. In 'order_total' mode the same proportion of the bill that is
	 * deferred on the products is also deferred on shipping, tax and fees, so a
	 * 50% deposit really does mean half of the total bill today.
	 *
	 * @param \WC_Cart|null $cart Cart object.
	 * @param float|null    $full_total Authoritative full total, when the caller
	 *                                  already has it.
	 * @return array|false
	 */
	public static function get_cart_deposit_breakdown( $cart = null, $full_total = null ) {
		if ( ! $cart && function_exists( 'WC' ) ) {
			$cart = WC()->cart;
		}

		if ( ! $cart ) {
			return false;
		}

		$has_deposit       = false;
		$deposit_products  = 0.0;
		$deferred_products = 0.0;
		$regular_amount    = 0.0;

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( ! empty( $cart_item['deposet']['enabled'] ) ) {
				$has_deposit        = true;
				$quantity           = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 1;
				$discount_ratio     = self::get_line_discount_ratio( $cart_item );
				$deposit_products  += (float) $cart_item['deposet']['deposit_value'] * $quantity * $discount_ratio;
				$deferred_products += (float) $cart_item['deposet']['remaining'] * $quantity * $discount_ratio;
			} elseif ( isset( $cart_item['line_total'] ) ) {
				$regular_amount += (float) $cart_item['line_total'];
			} elseif ( isset( $cart_item['line_subtotal'] ) ) {
				$regular_amount += (float) $cart_item['line_subtotal'];
			}
		}

		if ( ! $has_deposit ) {
			return false;
		}

		if ( null === $full_total ) {
			$full_total = self::get_full_order_total( $cart );
		}

		$full_total    = (float) $full_total;
		$cart_products = self::get_cart_product_base( $cart );

		return self::build_cart_breakdown( $full_total, $cart_products, $deposit_products, $deferred_products, $regular_amount );
	}

	/**
	 * Shared maths for the per-product deposit breakdown.
	 *
	 * @param float $full_total Full amount payable when paying in full.
	 * @param float $cart_products Product subtotal for the whole cart, excluding tax.
	 * @param float $deposit_products Sum of the products' deposit values.
	 * @param float $deferred_products Sum of the products' remaining balances.
	 * @param float $regular_amount Subtotal of items with no deposit.
	 * @return array
	 */
	private static function build_cart_breakdown( $full_total, $cart_products, $deposit_products, $deferred_products, $regular_amount ) {
		$mode     = self::get_deposit_base_mode();
		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;

		if ( 'order_total' === $mode && $cart_products > 0 ) {
			// Defer the same share of the whole bill that is deferred on the
			// products, so shipping, tax and fees are split in the same ratio.
			$deferred_total = $full_total * ( $deferred_products / $cart_products );
		} else {
			$deferred_total = $deferred_products;
		}

		$deferred_total = max( 0, round( min( $deferred_total, $full_total ), $decimals ) );
		$due_today      = max( 0, round( $full_total - $deferred_total, $decimals ) );

		return array(
			'has_deposit'       => true,
			'base_mode'         => $mode,
			'full_total'        => round( $full_total, $decimals ),
			'deposit_products'  => round( $deposit_products, $decimals ),
			'deferred_products' => round( $deferred_products, $decimals ),
			'regular_amount'    => round( $regular_amount, $decimals ),
			'deferred_total'    => $deferred_total,
			'due_today'         => $due_today,
		);
	}

	/**
	 * Which checkout-wide payment option is in force right now.
	 *
	 * Resolved from the submitted form, then the session, and finally the store's
	 * default selection. That last step matters: the radio buttons are rendered
	 * pre-selected from the store default, so without it the shopper would be
	 * shown "Pay Deposit" while the totals - and the order - were still built for
	 * the full amount.
	 *
	 * @return string 'deposit' or 'full'.
	 */
	public static function get_selected_checkout_option() {
		$option = '';

		// These reads happen inside the WooCommerce checkout flow, which verifies
		// its own nonce, and the value is validated against a whitelist below.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout nonce.
		if ( isset( $_POST['post_data'] ) ) {
			$post_data = array();
			parse_str( sanitize_text_field( wp_unslash( $_POST['post_data'] ) ), $post_data );
			$option = isset( $post_data['deposet_checkout_option'] ) ? sanitize_text_field( $post_data['deposet_checkout_option'] ) : '';
		} elseif ( isset( $_POST['deposet_checkout_option'] ) ) {
			$option = sanitize_text_field( wp_unslash( $_POST['deposet_checkout_option'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$from_request = in_array( $option, array( 'deposit', 'full' ), true );

		if ( $from_request && function_exists( 'WC' ) && WC()->session ) {
			// Remember an explicit choice so later AJAX refreshes agree with it.
			WC()->session->set( 'deposet_checkout_option', $option );

			return $option;
		}

		if ( function_exists( 'WC' ) && WC()->session ) {
			$stored = (string) WC()->session->get( 'deposet_checkout_option' );

			if ( in_array( $stored, array( 'deposit', 'full' ), true ) ) {
				return $stored;
			}
		}

		$default = (string) \Deposet\Plans\PlanResolver::store_default_selection();

		return in_array( $default, array( 'deposit', 'full' ), true ) ? $default : 'full';
	}

	/**
	 * Does the cart contain at least one per-product deposit?
	 *
	 * Per-product deposits take precedence: when any are present the
	 * checkout-wide option is neither offered nor applied.
	 *
	 * @param \WC_Cart|null $cart Cart object.
	 * @return bool
	 */
	public static function cart_has_product_deposit( $cart = null ) {
		if ( ! $cart && function_exists( 'WC' ) ) {
			$cart = WC()->cart;
		}

		if ( ! $cart ) {
			return false;
		}

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( ! empty( $cart_item['deposet']['enabled'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Does the order contain at least one per-product deposit?
	 *
	 * @param \WC_Order $order Order object.
	 * @return bool
	 */
	public static function order_has_product_deposit( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return false;
		}

		foreach ( $order->get_items() as $item ) {
			if ( 'yes' === $item->get_meta( '_deposet_enabled' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Is the checkout-wide deposit in force for the current cart?
	 *
	 * One predicate for every caller, so what the shopper sees selected, what the
	 * cart total charges and what the order records can never disagree.
	 *
	 * @param \WC_Cart|null $cart Cart object.
	 * @return bool
	 */
	public static function checkout_deposit_selected( $cart = null ) {
		if ( ! \Deposet\Plans\PlanResolver::checkout_display_enabled() ) {
			return false;
		}

		if ( 'yes' !== get_option( 'deposet_enable' ) ) {
			return false;
		}

		if ( ! self::can_user_use_deposits( get_current_user_id() ) ) {
			return false;
		}

		if ( self::cart_has_product_deposit( $cart ) ) {
			return false;
		}

		return 'deposit' === self::get_selected_checkout_option();
	}

	/**
	 * Whether the shopper was allowed deposits when the cart was last totalled
	 * in this request. Null until the cart has been totalled.
	 *
	 * @var bool|null
	 */
	private static $priced_with_deposits_allowed = null;

	/**
	 * Remember whether deposits were allowed when the cart was totalled.
	 */
	public static function remember_pricing_eligibility() {
		self::$priced_with_deposits_allowed = self::can_user_use_deposits( get_current_user_id() );
	}

	/**
	 * Is the checkout-wide deposit in force for an order being created?
	 *
	 * @param \WC_Order $order Order object.
	 * @return bool
	 */
	public static function order_uses_checkout_deposit( $order ) {
		if ( ! \Deposet\Plans\PlanResolver::checkout_display_enabled() ) {
			return false;
		}

		// Follow the eligibility the cart was priced with, so the order always
		// records what was charged. The block checkout logs a new customer in
		// after pricing the order, so asking again here could give another answer.
		$allowed = null !== self::$priced_with_deposits_allowed
			? self::$priced_with_deposits_allowed
			: self::can_user_use_deposits( get_current_user_id() );

		if ( ! $allowed ) {
			return false;
		}

		if ( self::order_has_product_deposit( $order ) ) {
			return false;
		}

		return 'deposit' === self::get_selected_checkout_option();
	}
}
