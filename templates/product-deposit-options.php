<?php
/**
 * Product Deposit Options Template
 *
 * @package Deposet
 * @var WC_Product $product
 * @var array $deposit_data
 * @var bool $force_deposit
 * @var string $default_selection
 */

defined( 'ABSPATH' ) || exit;

?>

<div class="deposet-options">
	<h4><?php esc_html_e( 'Payment Options', 'deposet' ); ?></h4>
	
	<div class="deposet-option deposet-option-deposit">
		<input 
			type="radio" 
			id="deposet_option_deposit" 
			name="deposet_option" 
			value="deposit" 
			<?php checked( $default_selection, 'deposit' ); ?>
			<?php echo esc_attr( $force_deposit ? 'checked required' : '' ); ?>
			data-deposit-amount="<?php echo esc_attr( wc_price( $deposit_data['deposit_value'] ) ); ?>"
			data-full-amount="<?php echo esc_attr( wc_price( $deposit_data['total'] ) ); ?>"
			data-type="<?php echo esc_attr( $deposit_data['type'] ); ?>"
			data-amount="<?php echo esc_attr( $deposit_data['amount'] ); ?>"
		/>
		<label for="deposet_option_deposit">
			<strong><?php esc_html_e( 'Pay Deposit', 'deposet' ); ?></strong>
			<span class="deposet-option-details">
				<span class="deposet-deposit-amount">
					<?php
					echo wp_kses_post( wc_price( $deposit_data['deposit_value'] ) );
					if ( 'percentage' === $deposit_data['type'] ) {
						echo ' (' . esc_html( $deposit_data['amount'] ) . '%)';
					}
					?>
				</span>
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

	<?php if ( ! $force_deposit ) : ?>
		<div class="deposet-option deposet-option-full">
			<input 
				type="radio" 
				id="deposet_option_full" 
				name="deposet_option" 
				value="full" 
				<?php checked( $default_selection, 'full' ); ?>
			/>
			<label for="deposet_option_full">
				<strong><?php esc_html_e( 'Pay Full Amount', 'deposet' ); ?></strong>
				<span class="deposet-option-details">
					<span class="deposet-deposit-amount">
						<?php echo wp_kses_post( wc_price( $deposit_data['total'] ) ); ?>
					</span>
				</span>
			</label>
		</div>
	<?php endif; ?>
</div>