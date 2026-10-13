<?php
/**
 * Category Deposits Class
 *
 * @package Deposet
 */

namespace Deposet\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * CategoryDeposits class.
 */
class CategoryDeposits {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_post_deposet_save_category_rule', array( $this, 'save_category_rule' ) );
		add_action( 'admin_post_deposet_delete_category_rule', array( $this, 'delete_category_rule' ) );
	}

	/**
	 * Render page.
	 */
	public function render_page() {
		$rules = get_option( 'deposet_category_rules', array() );
		?>
		<div class="wrap deposet-settings-wrap">
			<div class="deposet-page-header">
				<div class="deposet-page-header__icon">
					<span class="dashicons dashicons-category"></span>
				</div>
				<div class="deposet-page-header__text">
					<h1><?php esc_html_e( 'Category Deposit Rules', 'deposet' ); ?></h1>
					<p class="deposet-page-header__subtitle">
						<?php esc_html_e( 'Set deposit rules for specific product categories. These rules apply when checkout deposit selection is disabled.', 'deposet' ); ?>
					</p>
				</div>
			</div>

			<hr class="wp-header-end" />

			<?php settings_errors(); ?>

			<div class="deposet-banner">
				<span class="dashicons dashicons-info-outline deposet-banner__icon"></span>
				<p>
					<strong><?php esc_html_e( 'Heads up:', 'deposet' ); ?></strong>
					<?php esc_html_e( 'Category deposits are now managed from the new Deposit Rules screen (choose “Specific categories” as the scope). This page is kept for backward compatibility.', 'deposet' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=deposet-plans' ) ); ?>"><?php esc_html_e( 'Go to Deposit Rules →', 'deposet' ); ?></a>
				</p>
			</div>

			<div class="deposet-layout">
			<div class="deposet-main">
			<div class="deposet-cards">
				<section class="deposet-card">
					<div class="deposet-card__header">
						<h2 class="deposet-card__title"><?php esc_html_e( 'Add New Rule', 'deposet' ); ?></h2>
						<div class="deposet-card__desc">
							<p><?php esc_html_e( 'Create a deposit rule and apply it to a product category.', 'deposet' ); ?></p>
						</div>
					</div>
					<div class="deposet-card__body">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'deposet_category_rule', 'deposet_nonce' ); ?>
							<input type="hidden" name="action" value="deposet_save_category_rule" />

							<table class="form-table" role="presentation">
								<tr>
									<th scope="row">
										<label for="category_id"><?php esc_html_e( 'Category', 'deposet' ); ?></label>
									</th>
									<td>
										<select name="category_id" id="category_id" required>
											<option value=""><?php esc_html_e( 'Select Category', 'deposet' ); ?></option>
											<?php
											$categories = get_terms(
												array(
													'taxonomy'   => 'product_cat',
													'hide_empty' => false,
												)
											);
											foreach ( $categories as $category ) {
												echo '<option value="' . esc_attr( $category->term_id ) . '">' . esc_html( $category->name ) . '</option>';
											}
											?>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="deposit_type"><?php esc_html_e( 'Deposit Type', 'deposet' ); ?></label>
									</th>
									<td>
										<select name="deposit_type" id="deposit_type" required>
											<option value="percentage"><?php esc_html_e( 'Percentage', 'deposet' ); ?></option>
											<option value="fixed"><?php esc_html_e( 'Fixed Amount', 'deposet' ); ?></option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="deposit_amount"><?php esc_html_e( 'Deposit Amount', 'deposet' ); ?></label>
									</th>
									<td>
										<input type="number" name="deposit_amount" id="deposit_amount" step="0.01" min="0" required />
										<p class="description"><?php esc_html_e( 'Enter percentage (0-100) or fixed amount.', 'deposet' ); ?></p>
									</td>
								</tr>
							</table>

							<div class="deposet-card__actions">
								<?php submit_button( __( 'Add Rule', 'deposet' ), 'primary deposet-save-btn', 'submit', false ); ?>
							</div>
						</form>
					</div>
				</section>

				<section class="deposet-card">
					<div class="deposet-card__header">
						<h2 class="deposet-card__title"><?php esc_html_e( 'Existing Rules', 'deposet' ); ?></h2>
					</div>
					<div class="deposet-card__body">
						<?php if ( empty( $rules ) ) : ?>
							<div class="deposet-empty-state">
								<span class="dashicons dashicons-portfolio"></span>
								<p><?php esc_html_e( 'No category rules found. Add your first rule above.', 'deposet' ); ?></p>
							</div>
						<?php else : ?>
							<table class="wp-list-table widefat striped deposet-rules-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Category', 'deposet' ); ?></th>
										<th><?php esc_html_e( 'Deposit Type', 'deposet' ); ?></th>
										<th><?php esc_html_e( 'Amount', 'deposet' ); ?></th>
										<th><?php esc_html_e( 'Actions', 'deposet' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $rules as $rule_id => $rule ) : ?>
										<?php
										// Check if all required array keys exist
										if ( ! isset( $rule['category_id'] ) || ! isset( $rule['deposit_type'] ) || ! isset( $rule['deposit_amount'] ) ) {
											continue;
										}

										$category = get_term( $rule['category_id'], 'product_cat' );
										if ( ! $category || is_wp_error( $category ) ) {
											continue;
										}
										?>
										<tr>
											<td><?php echo esc_html( $category->name ); ?></td>
											<td>
												<span class="deposet-pill deposet-pill--<?php echo esc_attr( $rule['deposit_type'] ); ?>">
													<?php echo esc_html( ucfirst( $rule['deposit_type'] ) ); ?>
												</span>
											</td>
											<td>
												<strong>
												<?php
												if ( 'percentage' === $rule['deposit_type'] ) {
													echo esc_html( $rule['deposit_amount'] ) . '%';
												} else {
													echo wp_kses_post( wc_price( $rule['deposit_amount'] ) );
												}
												?>
												</strong>
											</td>
											<td>
												<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
													<?php wp_nonce_field( 'deposet_delete_rule', 'deposet_nonce' ); ?>
													<input type="hidden" name="action" value="deposet_delete_category_rule" />
													<input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule_id ); ?>" />
													<button type="submit" class="button button-small deposet-delete-btn" onclick="return confirm('<?php esc_attr_e( 'Are you sure you want to delete this rule?', 'deposet' ); ?>')">
														<span class="dashicons dashicons-trash"></span>
														<?php esc_html_e( 'Delete', 'deposet' ); ?>
													</button>
												</form>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</div>
				</section>
			</div><!-- .deposet-cards -->
			</div><!-- .deposet-main -->

			<?php \Deposet\Helpers\Utilities::render_admin_sidebar(); ?>
			</div><!-- .deposet-layout -->
		</div>
		<?php
	}

	/**
	 * Save category rule.
	 */
	public function save_category_rule() {
		if ( ! isset( $_POST['deposet_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['deposet_nonce'] ) ), 'deposet_category_rule' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'deposet' ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'deposet' ) );
		}

		$category_id    = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		$deposit_type   = isset( $_POST['deposit_type'] ) ? sanitize_text_field( wp_unslash( $_POST['deposit_type'] ) ) : '';
		$deposit_amount = isset( $_POST['deposit_amount'] ) ? floatval( $_POST['deposit_amount'] ) : 0;

		if ( ! $category_id || ! in_array( $deposit_type, array( 'fixed', 'percentage' ), true ) || $deposit_amount <= 0 ) {
			wp_die( esc_html__( 'Invalid rule data.', 'deposet' ) );
		}

		$rules = get_option( 'deposet_category_rules', array() );
		
		$rule_id = 'rule_' . time() . '_' . $category_id;
		$rules[ $rule_id ] = array(
			'category_id'    => $category_id,
			'deposit_type'   => $deposit_type,
			'deposit_amount' => $deposit_amount,
		);

		update_option( 'deposet_category_rules', $rules );

		wp_safe_redirect( admin_url( 'admin.php?page=deposet-category-deposits&saved=1' ) );
		exit;
	}

	/**
	 * Delete category rule.
	 */
	public function delete_category_rule() {
		if ( ! isset( $_POST['deposet_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['deposet_nonce'] ) ), 'deposet_delete_rule' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'deposet' ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'deposet' ) );
		}

		$rule_id = isset( $_POST['rule_id'] ) ? sanitize_text_field( wp_unslash( $_POST['rule_id'] ) ) : '';
		
		if ( ! $rule_id ) {
			wp_die( esc_html__( 'Invalid rule ID.', 'deposet' ) );
		}

		$rules = get_option( 'deposet_category_rules', array() );
		
		if ( isset( $rules[ $rule_id ] ) ) {
			unset( $rules[ $rule_id ] );
			update_option( 'deposet_category_rules', $rules );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=deposet-category-deposits&deleted=1' ) );
		exit;
	}
}