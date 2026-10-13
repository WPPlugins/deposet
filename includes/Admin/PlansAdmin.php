<?php
/**
 * Plans Admin Page
 *
 * Unified deposit management: one place to create plans (type + rule + scope)
 * that target all products, categories, or specific products.
 *
 * @package Deposet
 */

namespace Deposet\Admin;

use Deposet\Plans\PlanRepository;
use Deposet\Helpers\Utilities;

defined( 'ABSPATH' ) || exit;

/**
 * PlansAdmin class.
 */
class PlansAdmin {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_post_deposet_save_plan', array( $this, 'save_plan' ) );
		add_action( 'admin_post_deposet_delete_plan', array( $this, 'delete_plan' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Enqueue WooCommerce enhanced-select (product/category search) on this page.
	 */
	public function enqueue_scripts() {
		if ( ! isset( $_GET['page'] ) || 'deposet-plans' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		wp_enqueue_style(
			'deposet-admin',
			DEPOSET_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			DEPOSET_VERSION
		);

		// WooCommerce-provided select2 widget + product search AJAX.
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );

		// Labels for the payment-plan row builder.
		wp_localize_script(
			'jquery-core',
			'deposetPlanData',
			array(
				'i18n' => array(
					'immediately' => __( 'Immediately', 'deposet' ),
					'after'       => __( 'After', 'deposet' ),
					'day'         => __( 'Day(s)', 'deposet' ),
					'week'        => __( 'Week(s)', 'deposet' ),
					'month'       => __( 'Month(s)', 'deposet' ),
					'duration'    => __( 'Total duration:', 'deposet' ),
					'remove'      => __( 'Remove', 'deposet' ),
				),
			)
		);

		// Attach to jquery (always loaded) so the conditional fields toggle reliably.
		wp_add_inline_script( 'jquery-core', $this->get_inline_script() );
		wp_add_inline_script( 'jquery-core', $this->get_plan_builder_script() );
	}

	/**
	 * Inline script for conditional field visibility + select2 init.
	 *
	 * @return string
	 */
	private function get_inline_script() {
		return "
		jQuery(function($){
			function refresh(){
				var type  = $('#deposet_plan_type').val();
				var scope = $('#deposet_plan_scope').val();
				$('.deposet-when-amount').toggle( type === 'fixed' || type === 'percentage' );
				$('.deposet-when-plan').toggle( type === 'payment_plan' );
				$('.deposet-when-all').toggle( scope === 'all' );
				$('.deposet-when-categories').toggle( scope === 'categories' );
				$('.deposet-when-products').toggle( scope === 'products' );

				// Percentage is capped at 100; fixed has no upper bound.
				var amt = $('#deposet_plan_amount');
				if ( type === 'percentage' ) {
					amt.attr('max', 100);
					$('.deposet-amount-hint').text('" . esc_js( __( 'Percentage (0–100).', 'deposet' ) ) . "');
				} else {
					amt.removeAttr('max');
					$('.deposet-amount-hint').text('" . esc_js( __( 'Fixed amount.', 'deposet' ) ) . "');
				}
			}
			$('#deposet_plan_type, #deposet_plan_scope').on('change', refresh);
			refresh();

			// Initialise WooCommerce enhanced selects if not auto-initialised.
			if ( $.fn.selectWoo ) {
				$('.wc-enhanced-select').filter(function(){ return ! $(this).data('select2'); }).selectWoo();
			}
		});";
	}

	/**
	 * JavaScript for the row-based payment-plan schedule builder.
	 *
	 * @return string
	 */
	private function get_plan_builder_script() {
		return <<<'JS'
(function(){
	function start(){
	var dataEl = document.getElementById('deposet-plan-rows-data');
	var body   = document.getElementById('deposet-rows-body');
	if (!dataEl || !body) { return; }

	var i18n  = (window.deposetPlanData && window.deposetPlanData.i18n) || {};
	var units = ['day','week','month'];

	var rows = [];
	try { rows = JSON.parse(dataEl.textContent) || []; } catch (e) { rows = []; }
	if (!rows.length) {
		rows = [ {percent:50, after:0, unit:''}, {percent:50, after:1, unit:'month'} ];
	}

	function unitLabel(u){ return i18n[u] || u; }

	function render(){
		body.innerHTML = '';
		rows.forEach(function(r, i){
			var tr = document.createElement('tr');

			var amt = document.createElement('td');
			amt.innerHTML = '<input type="number" step="0.01" min="0" max="100" class="small-text deposet-row-pct" name="schedule_percent[]" value="' + r.percent + '" /> %';
			tr.appendChild(amt);

			var iv = document.createElement('td');
			if (i === 0) {
				iv.innerHTML = '<div class="deposet-interval-wrap"><em>' + (i18n.immediately || 'Immediately') + '</em>' +
					'<input type="hidden" name="schedule_after[]" value="0" />' +
					'<input type="hidden" name="schedule_unit[]" value="" /></div>';
			} else {
				var opts = units.map(function(u){
					return '<option value="' + u + '"' + (r.unit === u ? ' selected' : '') + '>' + unitLabel(u) + '</option>';
				}).join('');
				iv.innerHTML = '<div class="deposet-interval-wrap">' +
					'<span class="deposet-after-label">' + (i18n.after || 'After') + '</span>' +
					'<input type="number" step="1" min="0" class="small-text deposet-row-after" name="schedule_after[]" value="' + r.after + '" />' +
					'<select class="deposet-row-unit" name="schedule_unit[]">' + opts + '</select></div>';
			}
			tr.appendChild(iv);

			var act = document.createElement('td');
			if (rows.length > 1) {
				var rm = document.createElement('button');
				rm.type = 'button';
				rm.className = 'button-link deposet-row-remove';
				rm.setAttribute('aria-label', i18n.remove || 'Remove');
				rm.innerHTML = '&times;';
				rm.addEventListener('click', function(){ rows.splice(i, 1); render(); });
				act.appendChild(rm);
			}
			tr.appendChild(act);

			body.appendChild(tr);
		});
		bind();
		updateTotals();
	}

	function bind(){
		var pct = body.querySelectorAll('.deposet-row-pct');
		Array.prototype.forEach.call(pct, function(el, i){
			el.addEventListener('input', function(){ rows[i].percent = parseFloat(el.value) || 0; updateTotals(); });
		});
		var aft = body.querySelectorAll('.deposet-row-after');
		Array.prototype.forEach.call(aft, function(el, k){
			el.addEventListener('input', function(){ rows[k + 1].after = parseInt(el.value, 10) || 0; updateTotals(); });
		});
		var un = body.querySelectorAll('.deposet-row-unit');
		Array.prototype.forEach.call(un, function(el, k){
			el.addEventListener('change', function(){ rows[k + 1].unit = el.value; updateTotals(); });
		});
	}

	function updateTotals(){
		var total = rows.reduce(function(s, r){ return s + (parseFloat(r.percent) || 0); }, 0);
		total = Math.round(total * 100) / 100;

		var totalEl = document.getElementById('deposet-rows-total');
		if (totalEl) { totalEl.textContent = total + '%'; totalEl.style.color = (Math.abs(total - 100) > 0.01) ? '#b91c1c' : '#047857'; }

		var warn = document.getElementById('deposet-rows-warn');
		if (warn) { warn.style.display = (Math.abs(total - 100) > 0.01) ? 'block' : 'none'; }

		var dur = {};
		rows.forEach(function(r, i){ if (i > 0 && r.after > 0) { dur[r.unit] = (dur[r.unit] || 0) + (parseInt(r.after, 10) || 0); } });
		var parts = [];
		units.forEach(function(u){ if (dur[u]) { parts.push(dur[u] + ' ' + unitLabel(u)); } });
		var durEl = document.getElementById('deposet-rows-duration');
		if (durEl) { durEl.textContent = parts.length ? ((i18n.duration || 'Total duration:') + ' ' + parts.join(', ')) : ''; }
	}

	var addBtn = document.getElementById('deposet-add-row');
	if (addBtn) {
		addBtn.addEventListener('click', function(){
			var last = rows[rows.length - 1] || { unit: 'month' };
			rows.push({ percent: 0, after: 1, unit: last.unit || 'month' });
			render();
		});
	}

	render();
	}

	if ( document.readyState !== 'loading' ) { start(); }
	else { document.addEventListener('DOMContentLoaded', start); }
})();
JS;
	}

	/**
	 * Render the Plans page.
	 */
	public function render_page() {
		$editing = isset( $_GET['edit'] ) ? sanitize_text_field( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action  = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$plan    = $editing ? PlanRepository::get( $editing ) : false;

		if ( ! $plan ) {
			$plan    = PlanRepository::defaults();
			$editing = '';
		}

		// List view by default; show the form only when adding or editing.
		$show_form = ( $editing || 'new' === $action );

		// Allow pre-filling a product-specific plan from the product edit screen.
		if ( 'new' === $action && isset( $_GET['product'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$prefill_product = absint( wp_unslash( $_GET['product'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $prefill_product ) {
				$plan['scope']    = 'products';
				$plan['products'] = array( $prefill_product );
			}
		}

		$plan_rows = \Deposet\Plans\PlanResolver::get_schedule_rows( $plan );

		$plans = PlanRepository::get_all();
		$add_url = admin_url( 'admin.php?page=deposet-plans&action=new' );
		?>
		<div class="wrap deposet-settings-wrap">
			<div class="deposet-page-header">
				<div class="deposet-page-header__icon">
					<span class="dashicons dashicons-money-alt"></span>
				</div>
				<div class="deposet-page-header__text">
					<h1><?php esc_html_e( 'Deposit Rules', 'deposet' ); ?></h1>
					<p class="deposet-page-header__subtitle">
						<?php esc_html_e( 'Manage all deposits from one place — set a type, a rule, and which products it applies to.', 'deposet' ); ?>
					</p>
				</div>
			</div>

			<hr class="wp-header-end" />

			<?php $this->render_notices(); ?>

			<div class="deposet-layout">
			<div class="deposet-main">
			<div class="deposet-cards">

				<?php if ( $show_form ) : ?>
				<section class="deposet-card">
					<div class="deposet-card__header">
						<h2 class="deposet-card__title">
							<?php echo $editing ? esc_html__( 'Edit Rule', 'deposet' ) : esc_html__( 'Add New Rule', 'deposet' ); ?>
						</h2>
						<div class="deposet-card__desc">
							<p><?php esc_html_e( 'Choose a deposit type, set the rule, then decide which products it applies to.', 'deposet' ); ?></p>
						</div>
					</div>
					<div class="deposet-card__body">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'deposet_save_plan', 'deposet_nonce' ); ?>
							<input type="hidden" name="action" value="deposet_save_plan" />
							<input type="hidden" name="plan_id" value="<?php echo esc_attr( $plan['id'] ); ?>" />

							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="deposet_plan_name"><?php esc_html_e( 'Rule Name', 'deposet' ); ?></label></th>
									<td>
										<input type="text" id="deposet_plan_name" name="name" class="regular-text" required
											value="<?php echo esc_attr( $plan['name'] ); ?>"
											placeholder="<?php esc_attr_e( 'e.g. 50% Deposit', 'deposet' ); ?>" />
									</td>
								</tr>

								<tr>
									<th scope="row"><label for="deposet_plan_type"><?php esc_html_e( 'Deposit Type', 'deposet' ); ?></label></th>
									<td>
										<select id="deposet_plan_type" name="type">
											<option value="percentage" <?php selected( $plan['type'], 'percentage' ); ?>><?php esc_html_e( 'Percentage', 'deposet' ); ?></option>
											<option value="fixed" <?php selected( $plan['type'], 'fixed' ); ?>><?php esc_html_e( 'Fixed Amount', 'deposet' ); ?></option>
											<option value="payment_plan" <?php selected( $plan['type'], 'payment_plan' ); ?>><?php esc_html_e( 'Payment Plan (installments)', 'deposet' ); ?></option>
										</select>
									</td>
								</tr>

								<tr class="deposet-when-amount">
									<th scope="row"><label for="deposet_plan_amount"><?php esc_html_e( 'Amount', 'deposet' ); ?></label></th>
									<td>
										<input type="number" id="deposet_plan_amount" name="amount" step="0.01" min="0"
											value="<?php echo esc_attr( $plan['amount'] ); ?>" />
										<p class="description deposet-amount-hint"><?php esc_html_e( 'Percentage (0–100) or a fixed amount.', 'deposet' ); ?></p>
									</td>
								</tr>

								<tr class="deposet-when-plan">
									<th scope="row"><?php esc_html_e( 'Payment plan schedule', 'deposet' ); ?></th>
									<td>
										<div class="deposet-plan-builder">
											<table class="deposet-plan-rows">
												<thead>
													<tr>
														<th><?php esc_html_e( 'Payment amount', 'deposet' ); ?></th>
														<th><?php esc_html_e( 'Interval', 'deposet' ); ?></th>
														<th></th>
													</tr>
												</thead>
												<tbody id="deposet-rows-body"></tbody>
											</table>
											<div class="deposet-plan-foot">
												<span class="deposet-plan-total"><?php esc_html_e( 'Total:', 'deposet' ); ?> <strong id="deposet-rows-total">0%</strong></span>
												<span id="deposet-rows-duration" class="deposet-plan-duration"></span>
												<button type="button" class="button deposet-add-row" id="deposet-add-row">
													<span class="dashicons dashicons-plus-alt2"></span>
													<?php esc_html_e( 'Add installment', 'deposet' ); ?>
												</button>
											</div>
											<p class="description deposet-rows-warn" id="deposet-rows-warn" style="display:none;color:#b91c1c;">
												<?php esc_html_e( 'The schedule must total exactly 100%.', 'deposet' ); ?>
											</p>
											<p class="description"><?php esc_html_e( 'The first installment is paid immediately at checkout; each following row is due after the chosen interval. Percentages must total 100%.', 'deposet' ); ?></p>
										</div>
										<script type="application/json" id="deposet-plan-rows-data"><?php echo wp_json_encode( $plan_rows ); ?></script>
									</td>
								</tr>

								<tr>
									<th scope="row"><?php esc_html_e( 'Force Deposit', 'deposet' ); ?></th>
									<td>
										<label>
											<input type="checkbox" name="force_deposit" value="1" <?php checked( ! empty( $plan['force_deposit'] ) ); ?> />
											<?php esc_html_e( 'Customers must pay the deposit (cannot choose full payment).', 'deposet' ); ?>
										</label>
									</td>
								</tr>

								<tr>
									<th scope="row"><label for="deposet_plan_default"><?php esc_html_e( 'Default Selection', 'deposet' ); ?></label></th>
									<td>
										<select id="deposet_plan_default" name="default_selection">
											<option value="deposit" <?php selected( $plan['default_selection'], 'deposit' ); ?>><?php esc_html_e( 'Deposit', 'deposet' ); ?></option>
											<option value="full" <?php selected( $plan['default_selection'], 'full' ); ?>><?php esc_html_e( 'Full Payment', 'deposet' ); ?></option>
										</select>
										<p class="description"><?php esc_html_e( 'Which option is pre-selected for the customer (they can still change it unless Force Deposit is on).', 'deposet' ); ?></p>
									</td>
								</tr>

								<tr>
									<th scope="row"><label for="deposet_plan_scope"><?php esc_html_e( 'Applies To', 'deposet' ); ?></label></th>
									<td>
										<select id="deposet_plan_scope" name="scope">
											<option value="all" <?php selected( $plan['scope'], 'all' ); ?>><?php esc_html_e( 'All products', 'deposet' ); ?></option>
											<option value="categories" <?php selected( $plan['scope'], 'categories' ); ?>><?php esc_html_e( 'Specific categories', 'deposet' ); ?></option>
											<option value="products" <?php selected( $plan['scope'], 'products' ); ?>><?php esc_html_e( 'Specific products', 'deposet' ); ?></option>
										</select>
									</td>
								</tr>

								<tr class="deposet-when-all">
									<th scope="row"><?php esc_html_e( 'Exclude Products', 'deposet' ); ?></th>
									<td>
										<?php $this->product_select( 'exclude_products', $plan['exclude_products'] ); ?>
										<p class="description"><?php esc_html_e( 'Optional. These products will be skipped.', 'deposet' ); ?></p>
									</td>
								</tr>

								<tr class="deposet-when-categories">
									<th scope="row"><?php esc_html_e( 'Categories', 'deposet' ); ?></th>
									<td><?php $this->category_select( 'categories', $plan['categories'] ); ?></td>
								</tr>

								<tr class="deposet-when-products">
									<th scope="row"><?php esc_html_e( 'Products', 'deposet' ); ?></th>
									<td><?php $this->product_select( 'products', $plan['products'] ); ?></td>
								</tr>

								<tr>
									<th scope="row"><label for="deposet_plan_priority"><?php esc_html_e( 'Priority', 'deposet' ); ?></label></th>
									<td>
										<input type="number" id="deposet_plan_priority" name="priority" step="1"
											value="<?php echo esc_attr( $plan['priority'] ); ?>" class="small-text" />
										<p class="description"><?php esc_html_e( 'Higher wins when two rules of the same scope match.', 'deposet' ); ?></p>
									</td>
								</tr>

								<tr>
									<th scope="row"><?php esc_html_e( 'Status', 'deposet' ); ?></th>
									<td>
										<label>
											<input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $plan['enabled'] ) ); ?> />
											<?php esc_html_e( 'Enabled', 'deposet' ); ?>
										</label>
									</td>
								</tr>
							</table>

							<div class="deposet-card__actions">
								<?php submit_button( $editing ? __( 'Update Rule', 'deposet' ) : __( 'Add Rule', 'deposet' ), 'primary deposet-save-btn', 'submit', false ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=deposet-plans' ) ); ?>" class="button"><?php esc_html_e( 'Cancel', 'deposet' ); ?></a>
							</div>
						</form>
					</div>
				</section>
				<?php else : ?>

				<div class="deposet-list-top">
					<a href="<?php echo esc_url( $add_url ); ?>" class="button button-primary deposet-add-new-btn">
						<span class="dashicons dashicons-plus-alt2"></span>
						<?php esc_html_e( 'Add New Rule', 'deposet' ); ?>
					</a>
				</div>

				<section class="deposet-card">
					<div class="deposet-card__header">
						<h2 class="deposet-card__title"><?php esc_html_e( 'Existing Rules', 'deposet' ); ?></h2>
					</div>
					<div class="deposet-card__body">
						<?php if ( empty( $plans ) ) : ?>
							<div class="deposet-empty-state">
								<span class="dashicons dashicons-money-alt"></span>
								<p><?php esc_html_e( 'No rules yet. Create your first rule above.', 'deposet' ); ?></p>
							</div>
						<?php else : ?>
							<table class="wp-list-table widefat striped deposet-rules-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Name', 'deposet' ); ?></th>
										<th><?php esc_html_e( 'Type', 'deposet' ); ?></th>
										<th><?php esc_html_e( 'Amount', 'deposet' ); ?></th>
										<th><?php esc_html_e( 'Applies To', 'deposet' ); ?></th>
										<th><?php esc_html_e( 'Priority', 'deposet' ); ?></th>
										<th><?php esc_html_e( 'Status', 'deposet' ); ?></th>
										<th><?php esc_html_e( 'Actions', 'deposet' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $plans as $row ) : ?>
										<tr>
											<td><strong><?php echo esc_html( $row['name'] ); ?></strong></td>
											<td>
												<span class="deposet-pill deposet-pill--<?php echo esc_attr( $row['type'] ); ?>">
													<?php
													$type_labels = array(
														'percentage'   => __( 'Percentage', 'deposet' ),
														'fixed'        => __( 'Fixed', 'deposet' ),
														'payment_plan' => __( 'Payment Plan', 'deposet' ),
													);
													echo esc_html( isset( $type_labels[ $row['type'] ] ) ? $type_labels[ $row['type'] ] : ucfirst( $row['type'] ) );
													?>
												</span>
											</td>
											<td>
												<strong>
												<?php
												if ( 'payment_plan' === $row['type'] ) {
													/* translators: %d: number of installments */
													echo esc_html( sprintf( _n( '%d installment', '%d installments', (int) $row['installments'], 'deposet' ), (int) $row['installments'] ) );
												} elseif ( 'percentage' === $row['type'] ) {
													echo esc_html( $row['amount'] ) . '%';
												} else {
													echo wp_kses_post( wc_price( $row['amount'] ) );
												}
												?>
												</strong>
											</td>
											<td><?php echo esc_html( $this->scope_summary( $row ) ); ?></td>
											<td><?php echo esc_html( $row['priority'] ); ?></td>
											<td>
												<?php if ( ! empty( $row['enabled'] ) ) : ?>
													<span class="deposet-pill deposet-pill--fixed"><?php esc_html_e( 'Enabled', 'deposet' ); ?></span>
												<?php else : ?>
													<span class="deposet-pill"><?php esc_html_e( 'Disabled', 'deposet' ); ?></span>
												<?php endif; ?>
											</td>
											<td>
												<div class="deposet-row-actions">
													<a class="button button-small deposet-edit-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=deposet-plans&edit=' . rawurlencode( $row['id'] ) ) ); ?>">
														<span class="dashicons dashicons-edit"></span>
														<?php esc_html_e( 'Edit', 'deposet' ); ?>
													</a>
													<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
														<?php wp_nonce_field( 'deposet_delete_plan', 'deposet_nonce' ); ?>
														<input type="hidden" name="action" value="deposet_delete_plan" />
														<input type="hidden" name="plan_id" value="<?php echo esc_attr( $row['id'] ); ?>" />
														<button type="submit" class="button button-small deposet-delete-btn" onclick="return confirm('<?php esc_attr_e( 'Delete this rule?', 'deposet' ); ?>')">
															<span class="dashicons dashicons-trash"></span>
															<?php esc_html_e( 'Delete', 'deposet' ); ?>
														</button>
													</form>
												</div>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</div>
				</section>
				<?php endif; ?>

			</div><!-- .deposet-cards -->
			</div><!-- .deposet-main -->

			<?php Utilities::render_admin_sidebar(); ?>
			</div><!-- .deposet-layout -->
		</div>
		<?php
	}

	/**
	 * Render success / error admin notices.
	 */
	private function render_notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Rule saved.', 'deposet' ) . '</p></div>';
		}

		if ( isset( $_GET['deleted'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Rule deleted.', 'deposet' ) . '</p></div>';
		}

		if ( isset( $_GET['error'] ) ) {
			$errors  = array(
				'name'       => __( 'Please enter a rule name.', 'deposet' ),
				'amount'     => __( 'Please enter a deposit amount greater than 0.', 'deposet' ),
				'percent'    => __( 'A percentage deposit must be between 0 and 100.', 'deposet' ),
				'plan_rows'  => __( 'A payment plan needs at least 2 installments.', 'deposet' ),
				'plan_total' => __( 'The payment plan schedule must total exactly 100%.', 'deposet' ),
			);
			$key     = sanitize_text_field( wp_unslash( $_GET['error'] ) );
			$message = isset( $errors[ $key ] ) ? $errors[ $key ] : __( 'Please check the form and try again.', 'deposet' );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Render a WooCommerce product-search multi-select.
	 *
	 * @param string $name     Field name.
	 * @param array  $selected Selected product IDs.
	 */
	private function product_select( $name, $selected ) {
		$selected = array_map( 'intval', (array) $selected );
		?>
		<select class="wc-product-search" multiple="multiple" style="width:100%; max-width:500px;"
			name="<?php echo esc_attr( $name ); ?>[]"
			data-placeholder="<?php esc_attr_e( 'Search for a product…', 'deposet' ); ?>"
			data-action="woocommerce_json_search_products_and_variations">
			<?php
			foreach ( $selected as $product_id ) {
				$product = wc_get_product( $product_id );
				if ( $product ) {
					echo '<option value="' . esc_attr( $product_id ) . '" selected="selected">' . esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ) . '</option>';
				}
			}
			?>
		</select>
		<?php
	}

	/**
	 * Render a category multi-select.
	 *
	 * @param string $name     Field name.
	 * @param array  $selected Selected term IDs.
	 */
	private function category_select( $name, $selected ) {
		$selected   = array_map( 'intval', (array) $selected );
		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		?>
		<select class="wc-enhanced-select" multiple="multiple" style="width:100%; max-width:500px;"
			name="<?php echo esc_attr( $name ); ?>[]"
			data-placeholder="<?php esc_attr_e( 'Select categories…', 'deposet' ); ?>">
			<?php
			if ( ! is_wp_error( $categories ) ) {
				foreach ( $categories as $category ) {
					echo '<option value="' . esc_attr( $category->term_id ) . '" ' . selected( in_array( $category->term_id, $selected, true ), true, false ) . '>' . esc_html( $category->name ) . '</option>';
				}
			}
			?>
		</select>
		<?php
	}

	/**
	 * Human-readable scope summary for the list table.
	 *
	 * @param array $plan Plan data.
	 * @return string
	 */
	private function scope_summary( $plan ) {
		switch ( $plan['scope'] ) {
			case 'products':
				/* translators: %d: number of products */
				return sprintf( _n( '%d product', '%d products', count( $plan['products'] ), 'deposet' ), count( $plan['products'] ) );

			case 'categories':
				/* translators: %d: number of categories */
				return sprintf( _n( '%d category', '%d categories', count( $plan['categories'] ), 'deposet' ), count( $plan['categories'] ) );

			case 'all':
			default:
				$excluded = count( $plan['exclude_products'] );
				if ( $excluded ) {
					/* translators: %d: number of excluded products */
					return sprintf( _n( 'All products (excl. %d)', 'All products (excl. %d)', $excluded, 'deposet' ), $excluded );
				}
				return __( 'All products', 'deposet' );
		}
	}

	/**
	 * Parse the posted payment-plan schedule rows into a clean array.
	 *
	 * @return array Array of { percent, after, unit }.
	 */
	private function parse_schedule_rows() {
		if ( ! isset( $_POST['schedule_percent'] ) || ! is_array( $_POST['schedule_percent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return array();
		}

		// Nonce is verified in save_plan() before this runs. Each value is also
		// cast/validated below (floatval, intval, whitelist).
		$percents = array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['schedule_percent'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$afters   = isset( $_POST['schedule_after'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['schedule_after'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$units    = isset( $_POST['schedule_unit'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['schedule_unit'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$rows = array();
		foreach ( array_values( $percents ) as $i => $percent ) {
			$rows[] = array(
				'percent' => round( floatval( $percent ), 2 ),
				'after'   => 0 === $i ? 0 : max( 0, intval( isset( $afters[ $i ] ) ? $afters[ $i ] : 0 ) ),
				'unit'    => 0 === $i ? '' : ( in_array( isset( $units[ $i ] ) ? $units[ $i ] : '', array( 'day', 'week', 'month' ), true ) ? sanitize_text_field( $units[ $i ] ) : 'month' ),
			);
		}

		return $rows;
	}

	/**
	 * Save (create/update) a plan.
	 */
	public function save_plan() {
		if ( ! isset( $_POST['deposet_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['deposet_nonce'] ) ), 'deposet_save_plan' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'deposet' ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'deposet' ) );
		}

		$type    = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : 'percentage';
		$scope   = isset( $_POST['scope'] ) ? sanitize_text_field( wp_unslash( $_POST['scope'] ) ) : 'all';
		$default = isset( $_POST['default_selection'] ) ? sanitize_text_field( wp_unslash( $_POST['default_selection'] ) ) : 'deposit';

		$schedule = $this->parse_schedule_rows();

		$plan = array(
			'id'               => isset( $_POST['plan_id'] ) ? sanitize_text_field( wp_unslash( $_POST['plan_id'] ) ) : '',
			'name'             => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'type'             => in_array( $type, array( 'fixed', 'percentage', 'payment_plan' ), true ) ? $type : 'percentage',
			'amount'           => isset( $_POST['amount'] ) ? floatval( wp_unslash( $_POST['amount'] ) ) : 0,
			'force_deposit'    => isset( $_POST['force_deposit'] ),
			'default_selection' => in_array( $default, array( 'deposit', 'full' ), true ) ? $default : 'deposit',
			'schedule'         => $schedule,
			'installments'     => count( $schedule ),
			'scope'            => in_array( $scope, array( 'all', 'categories', 'products' ), true ) ? $scope : 'all',
			'categories'       => isset( $_POST['categories'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['categories'] ) ) : array(),
			'products'         => isset( $_POST['products'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['products'] ) ) : array(),
			'exclude_products' => isset( $_POST['exclude_products'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['exclude_products'] ) ) : array(),
			'priority'         => isset( $_POST['priority'] ) ? intval( wp_unslash( $_POST['priority'] ) ) : 10,
			'enabled'          => isset( $_POST['enabled'] ),
		);

		// Where to send the user back to on a validation error (keeps them on the form).
		$back = $plan['id']
			? admin_url( 'admin.php?page=deposet-plans&edit=' . rawurlencode( $plan['id'] ) )
			: admin_url( 'admin.php?page=deposet-plans&action=new' );

		if ( '' === $plan['name'] ) {
			wp_safe_redirect( add_query_arg( 'error', 'name', $back ) );
			exit;
		}

		// Amount validation only applies to fixed/percentage plans.
		if ( in_array( $plan['type'], array( 'fixed', 'percentage' ), true ) ) {
			if ( $plan['amount'] <= 0 ) {
				wp_safe_redirect( add_query_arg( 'error', 'amount', $back ) );
				exit;
			}

			if ( 'percentage' === $plan['type'] && $plan['amount'] > 100 ) {
				wp_safe_redirect( add_query_arg( 'error', 'percent', $back ) );
				exit;
			}
		}

		// Payment-plan validation: at least 2 rows summing to 100%.
		if ( 'payment_plan' === $plan['type'] ) {
			if ( count( $schedule ) < 2 ) {
				wp_safe_redirect( add_query_arg( 'error', 'plan_rows', $back ) );
				exit;
			}

			$sum = array_sum( array_column( $schedule, 'percent' ) );
			if ( abs( $sum - 100 ) > 0.01 ) {
				wp_safe_redirect( add_query_arg( 'error', 'plan_total', $back ) );
				exit;
			}
		}

		PlanRepository::save( $plan );

		wp_safe_redirect( admin_url( 'admin.php?page=deposet-plans&saved=1' ) );
		exit;
	}

	/**
	 * Delete a plan.
	 */
	public function delete_plan() {
		if ( ! isset( $_POST['deposet_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['deposet_nonce'] ) ), 'deposet_delete_plan' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'deposet' ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'deposet' ) );
		}

		$plan_id = isset( $_POST['plan_id'] ) ? sanitize_text_field( wp_unslash( $_POST['plan_id'] ) ) : '';

		if ( $plan_id ) {
			PlanRepository::delete( $plan_id );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=deposet-plans&deleted=1' ) );
		exit;
	}
}
