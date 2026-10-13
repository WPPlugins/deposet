<?php
/**
 * Product Deposit Options Template
 *
 * @package Deposet
 * @var WC_Product $product
 * @var array      $plans             List of deposit-data arrays, each with plan_id + plan_name.
 * @var bool       $force_deposit
 * @var string     $default_selection 'deposit' | 'full'
 */

defined( 'ABSPATH' ) || exit;

// The variables in this template ($product, $plans, $force_deposit,
// $default_selection and the locals below) are provided by wc_get_template()
// and live in the template scope, so the global-variable prefix rule does not
// apply here.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// Pre-select the first deposit option when deposit is the default (or forced),
// otherwise pre-select "Pay Full Amount".
$prefer_deposit = $force_deposit || 'deposit' === $default_selection;

?>

<div class="deposet-options">
	<h4><?php esc_html_e( 'Payment Options', 'deposet' ); ?></h4>

	<?php
	foreach ( $plans as $index => $plan ) :
		$is_plan      = ! empty( $plan['is_payment_plan'] );
		$option_value = ( '' !== $plan['plan_id'] ) ? $plan['plan_id'] : 'deposit';
		$is_checked   = $prefer_deposit && 0 === $index;

		if ( '' !== $plan['plan_name'] ) {
			$heading = $plan['plan_name'];
		} elseif ( $is_plan ) {
			/* translators: %d: number of installments */
			$heading = sprintf( __( 'Pay in %d installments', 'deposet' ), (int) $plan['installments'] );
		} else {
			$heading = __( 'Pay Deposit', 'deposet' );
		}
		?>
		<div class="deposet-option deposet-option-deposit">
			<input
				type="radio"
				id="deposet_option_<?php echo esc_attr( $index ); ?>"
				name="deposet_option"
				value="<?php echo esc_attr( $option_value ); ?>"
				<?php checked( $is_checked ); ?>
				<?php echo esc_attr( $force_deposit ? 'required' : '' ); ?>
				data-deposit-amount="<?php echo esc_attr( wc_price( $plan['deposit_value'] ) ); ?>"
				data-full-amount="<?php echo esc_attr( wc_price( $plan['total'] ) ); ?>"
				data-type="<?php echo esc_attr( $plan['type'] ); ?>"
				data-amount="<?php echo esc_attr( $plan['amount'] ); ?>"
			/>
			<label for="deposet_option_<?php echo esc_attr( $index ); ?>">
				<strong><?php echo esc_html( $heading ); ?></strong>
				<span class="deposet-option-details">
					<span class="deposet-deposit-amount">
						<?php
						echo wp_kses_post( wc_price( $plan['deposit_value'] ) );
						if ( $is_plan ) {
							echo ' ' . esc_html__( 'due today', 'deposet' );
						} elseif ( 'percentage' === $plan['type'] ) {
							echo ' (' . esc_html( $plan['amount'] ) . '%)';
						}
						?>
					</span>
					<br>
					<span class="deposet-remaining-amount">
						<?php
						if ( $is_plan ) {
							printf(
								/* translators: 1: number of remaining payments, 2: remaining total */
								esc_html__( 'Then %1$d payments totaling %2$s', 'deposet' ),
								(int) $plan['installments'] - 1,
								wp_kses_post( wc_price( $plan['remaining'] ) )
							);
						} else {
							printf(
								/* translators: %s: remaining balance amount */
								esc_html__( 'Remaining balance: %s', 'deposet' ),
								wp_kses_post( wc_price( $plan['remaining'] ) )
							);
						}
						?>
					</span>
				</span>
			</label>
		</div>
	<?php endforeach; ?>

	<?php if ( ! $force_deposit ) : ?>
		<div class="deposet-option deposet-option-full">
			<input
				type="radio"
				id="deposet_option_full"
				name="deposet_option"
				value="full"
				<?php checked( ! $prefer_deposit ); ?>
			/>
			<label for="deposet_option_full">
				<strong><?php esc_html_e( 'Pay Full Amount', 'deposet' ); ?></strong>
				<span class="deposet-option-details">
					<span class="deposet-deposit-amount">
						<?php echo wp_kses_post( wc_price( $plans[0]['total'] ) ); ?>
					</span>
				</span>
			</label>
		</div>
	<?php endif; ?>
</div>
