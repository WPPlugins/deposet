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
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_meta' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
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
	 */
	public function add_product_data_panel() {
		global $post;
		?>
		<div id="deposet_product_data" class="panel woocommerce_options_panel">
			<div class="options_group">
				<?php
				// Get current inherit setting or default based on global settings
				$current_inherit = get_post_meta( $post->ID, '_deposet_inherit', true );
				$global_enabled = get_option( 'deposet_enable', 'no' );
				
				// If no inherit setting exists, default to 'yes' if global deposits are enabled
				if ( empty( $current_inherit ) ) {
					$default_inherit = ( $global_enabled === 'yes' ) ? 'yes' : 'no';
				} else {
					$default_inherit = $current_inherit;
				}
				
				// Inherit store-wide settings checkbox
				woocommerce_wp_checkbox(
					array(
						'id'          => '_deposet_inherit',
						'label'       => __( 'Inherit store-wide Settings', 'deposet' ),
						'description' => __( 'Use global deposit settings.', 'deposet' ),
						'value'       => $default_inherit,
					)
				);
				?>

				<div id="deposet-override-fields" style="display: none;">
					<?php
					woocommerce_wp_checkbox(
						array(
							'id'          => '_deposet_enable',
							'label'       => __( 'Enable deposit', 'deposet' ),
							'description' => __( 'Allow customers to pay a deposit for this product.', 'deposet' ),
						)
					);

					woocommerce_wp_checkbox(
						array(
							'id'          => '_deposet_force',
							'label'       => __( 'Force deposit', 'deposet' ),
							'description' => __( 'Customers must pay deposit (cannot choose full payment).', 'deposet' ),
						)
					);

					woocommerce_wp_select(
						array(
							'id'          => '_deposet_type',
							'label'       => __( 'Deposit type', 'deposet' ),
							'options'     => array(
								'fixed'      => __( 'Fixed value', 'deposet' ),
								'percentage' => __( 'Percentage', 'deposet' ),
							),
							'desc_tip'    => true,
							'description' => __( 'Choose how the deposit is calculated.', 'deposet' ),
						)
					);

					woocommerce_wp_text_input(
						array(
							'id'          => '_deposet_amount',
							'label'       => __( 'Deposit Amount', 'deposet' ),
							'placeholder' => '',
							'type'        => 'number',
							'custom_attributes' => array(
								'step' => '0.01',
								'min'  => '0',
							),
							'desc_tip'    => true,
							'description' => __( 'Enter fixed amount or percentage (0-100).', 'deposet' ),
						)
					);
					?>
				</div>

			</div>

			<?php do_action( 'deposet_product_data_panel', $post->ID ); ?>
		</div>
		<?php
	}

	/**
	 * Enqueue admin scripts for product meta.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_scripts( $hook ) {
		// Only enqueue on product edit pages
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		global $post;
		if ( ! $post || 'product' !== $post->post_type ) {
			return;
		}

		// Add inline script for product meta functionality
		wp_add_inline_script( 'jquery', $this->get_product_meta_script() );
	}

	/**
	 * Get the JavaScript code for product meta functionality.
	 *
	 * @return string JavaScript code.
	 */
	private function get_product_meta_script() {
		return "
		jQuery(document).ready(function($) {
			function toggleOverrideFields() {
				var inheritChecked = $('#_deposet_inherit').is(':checked');
				if (inheritChecked) {
					$('#deposet-override-fields').hide();
				} else {
					$('#deposet-override-fields').show();
				}
			}

			// Initial toggle based on current value
			toggleOverrideFields();

			// Toggle on change
			$('#_deposet_inherit').on('change', toggleOverrideFields);
		});";
	}

	/**
	 * Save product meta.
	 *
	 * @param int $post_id Product ID.
	 */
	public function save_product_meta( $post_id ) {
		$fields = array(
			'_deposet_inherit',
			'_deposet_enable',
			'_deposet_force',
			'_deposet_type',
			'_deposet_amount',
		);

		foreach ( $fields as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				update_post_meta( $post_id, $field, sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) );
			} else {
				// Handle checkboxes.
				if ( in_array( $field, array( '_deposet_inherit', '_deposet_enable', '_deposet_force' ), true ) ) {
					update_post_meta( $post_id, $field, 'no' );
				}
			}
		}

		do_action( 'deposet_save_product_meta', $post_id );
	}

}