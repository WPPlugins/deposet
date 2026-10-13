<?php
/**
 * Product Meta Class
 *
 * @package Deposet
 */

namespace Deposet\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * ProductMeta class.
 */
class ProductMeta {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_data_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'add_product_data_panel' ) );
	}

	/**
	 * Add product data tab.
	 *
	 * @param array $tabs Existing tabs.
	 * @return array
	 */
	public function add_product_data_tab( $tabs ) {
		$tabs['deposet'] = array(
			'label'    => __( 'Deposits', 'deposet' ),
			'target'   => 'deposet_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 80,
		);
		return $tabs;
	}

	/**
	 * Add product data panel.
	 *
	 * Deposits are now managed centrally from the Plans screen, so this panel is
	 * read-only: it shows which plan applies to the product and links to manage it.
	 */
	public function add_product_data_panel() {
		global $post;

		$product    = $post ? wc_get_product( $post->ID ) : false;
		$plans_url  = admin_url( 'admin.php?page=deposet-plans' );
		$create_url = add_query_arg(
			array(
				'action'  => 'new',
				'product' => $post ? $post->ID : 0,
			),
			$plans_url
		);
		$plan = $product ? \Deposet\Plans\PlanResolver::match_product_plan( $product ) : false;
		?>
		<div id="deposet_product_data" class="panel woocommerce_options_panel">
			<div class="options_group deposet-product-panel" style="padding:12px;">

				<?php if ( 'yes' !== get_option( 'deposet_enable' ) ) : ?>

					<p><?php esc_html_e( 'Deposits are currently disabled store-wide.', 'deposet' ); ?></p>
					<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=deposet-settings' ) ); ?>" class="button"><?php esc_html_e( 'Open Settings', 'deposet' ); ?></a></p>

				<?php elseif ( $plan ) : ?>

					<p><?php esc_html_e( 'The deposit for this product is managed by a Deposit Rule:', 'deposet' ); ?></p>
					<p style="font-size:14px;">
						<strong><?php echo esc_html( $plan['name'] ); ?></strong>
						&mdash;
						<?php
						if ( 'percentage' === $plan['type'] ) {
							echo esc_html( $plan['amount'] . '%' );
						} else {
							echo wp_kses_post( wc_price( $plan['amount'] ) );
						}
						?>
					</p>
					<p>
						<a href="<?php echo esc_url( add_query_arg( 'edit', rawurlencode( $plan['id'] ), $plans_url ) ); ?>" class="button button-primary"><?php esc_html_e( 'Edit this rule', 'deposet' ); ?></a>
						<a href="<?php echo esc_url( $create_url ); ?>" class="button"><?php esc_html_e( 'Create product-specific rule', 'deposet' ); ?></a>
					</p>
					<p class="description">
						<?php esc_html_e( 'To disable deposits for this product, exclude it inside the matching rule, or create a product-specific rule above.', 'deposet' ); ?>
					</p>

				<?php else : ?>

					<p><?php esc_html_e( 'No deposit rule currently applies to this product.', 'deposet' ); ?></p>
					<p>
						<a href="<?php echo esc_url( $create_url ); ?>" class="button button-primary"><?php esc_html_e( 'Create a rule for this product', 'deposet' ); ?></a>
						<a href="<?php echo esc_url( $plans_url ); ?>" class="button"><?php esc_html_e( 'View all rules', 'deposet' ); ?></a>
					</p>

				<?php endif; ?>

			</div>

			<?php do_action( 'deposet_product_data_panel', $post ? $post->ID : 0 ); ?>
		</div>
		<?php
	}

}