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
}