<?php
/**
 * Checkout Deposit Options Template
 *
 * @package Deposet
 * @var array $deposit_data
 * @var string $default_selection
 */

defined( 'ABSPATH' ) || exit;

// `due_today` is what the place-order button will actually charge, and
// `full_total` is the real order total (products + shipping + tax + fees).
// Older overrides of this template may not receive them, so fall back safely.
$deposet_due_today  = isset( $deposit_data['due_today'] ) ? $deposit_data['due_today'] : $deposit_data['deposit_value'];
$deposet_full_total = isset( $deposit_data['full_total'] ) ? $deposit_data['full_total'] : $deposit_data['total'];
$deposet_extras     = isset( $deposit_data['extras'] ) ? $deposit_data['extras'] : 0;

?>

<div class="deposet-options">
	<h4><?php esc_html_e( 'Payment Options', 'deposet' ); ?></h4>
	
	<div class="deposet-option deposet-option-deposit">
		<input 
			type="radio" 
			id="deposet_checkout_option_deposit" 
			name="deposet_checkout_option" 
			value="deposit" 
			<?php checked( $default_selection, 'deposit' ); ?>
			data-deposit-amount="<?php echo esc_attr( wc_price( $deposet_due_today ) ); ?>"
			data-full-amount="<?php echo esc_attr( wc_price( $deposet_full_total ) ); ?>"
			data-type="<?php echo esc_attr( $deposit_data['type'] ); ?>"
			data-amount="<?php echo esc_attr( $deposit_data['amount'] ); ?>"
		/>
		<label for="deposet_checkout_option_deposit">
			<strong><?php esc_html_e( 'Pay Deposit', 'deposet' ); ?></strong>
			<span class="deposet-option-details">
				<span class="deposet-deposit-amount">
					<?php
					echo wp_kses_post( wc_price( $deposet_due_today ) );
					if ( 'percentage' === $deposit_data['type'] && $deposet_extras <= 0 ) {
						echo ' (' . esc_html( $deposit_data['amount'] ) . '%)';
					}
					?>
				</span>
				<?php if ( $deposet_extras > 0 ) : ?>
					<br>
					<span class="deposet-deposit-breakdown">
						<?php
						if ( 'percentage' === $deposit_data['type'] ) {
							printf(
								/* translators: 1: deposit amount, 2: deposit percentage, 3: shipping/tax/fees amount */
								esc_html__( 'Includes %1$s deposit (%2$s%%) + %3$s shipping, tax & fees', 'deposet' ),
								wp_kses_post( wc_price( $deposit_data['deposit_value'] ) ),
								esc_html( $deposit_data['amount'] ),
								wp_kses_post( wc_price( $deposet_extras ) )
							);
						} else {
							printf(
								/* translators: 1: deposit amount, 2: shipping/tax/fees amount */
								esc_html__( 'Includes %1$s deposit + %2$s shipping, tax & fees', 'deposet' ),
								wp_kses_post( wc_price( $deposit_data['deposit_value'] ) ),
								wp_kses_post( wc_price( $deposet_extras ) )
							);
						}
						?>
					</span>
				<?php endif; ?>
				<br>
				<span class="deposet-remaining-amount">
					<?php
					printf( 
						/* translators: %s: remaining balance amount */
						esc_html__( 'Remaining balance: %s', 'deposet' ),
						wp_kses_post( wc_price( $deposit_data['remaining'] ) )
					);
					?>
				</span>
			</span>
		</label>
	</div>

	<div class="deposet-option deposet-option-full">
		<input 
			type="radio" 
			id="deposet_checkout_option_full" 
			name="deposet_checkout_option" 
			value="full" 
			<?php checked( $default_selection, 'full' ); ?>
		/>
		<label for="deposet_checkout_option_full">
			<strong><?php esc_html_e( 'Pay Full Amount', 'deposet' ); ?></strong>
			<span class="deposet-option-details">
				<span class="deposet-deposit-amount">
					<?php echo wp_kses_post( wc_price( $deposet_full_total ) ); ?>
				</span>
			</span>
		</label>
	</div>
</div>
