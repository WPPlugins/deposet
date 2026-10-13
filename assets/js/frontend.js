/**
 * Deposet Frontend JavaScript
 *
 * @package Deposet
 */

(function($) {
	'use strict';

	/**
	 * Deposet Frontend Handler
	 */
	var DeposetFrontend = {
		
		/**
		 * Initialize
		 */
		init: function() {
			this.handleDepositSelection();
			this.handleVariationChange();
			this.updateCartTotals();
		},

		/**
		 * Handle deposit option selection
		 */
		handleDepositSelection: function() {
			var self = this;
			
			$('body').on('change', 'input[name="deposet_option"]', function() {
				var selectedOption = $(this).val();
				var $priceDisplay = $('.deposet-selected-price');

				// Update price display if exists. Any option other than "full"
				// is a deposit/plan, so show its due-today amount.
				if ($priceDisplay.length) {
					if (selectedOption === 'full') {
						$priceDisplay.html($(this).data('full-amount'));
					} else {
						$priceDisplay.html($(this).data('deposit-amount'));
					}
				}

				// Trigger custom event
				$(document.body).trigger('deposet_option_changed', [selectedOption]);
			});
		},

		/**
		 * Handle product variation changes
		 */
		handleVariationChange: function() {
			var self = this;
			
			$('form.variations_form').on('found_variation', function(event, variation) {
				// Update deposit amounts based on variation price
				var $depositOptions = $('.deposet-options');
				
				if ($depositOptions.length && variation.display_price) {
					self.updateDepositAmounts(variation.display_price);
				}
			});

			$('form.variations_form').on('reset_data', function() {
				// Reset deposit options to defaults
				$('.deposet-options').hide();
			});
		},

		/**
		 * Update deposit amounts
		 */
		updateDepositAmounts: function(price) {
			var self = this;

			// Recalculate every deposit option from its own type/amount. Payment
			// plans depend on per-row percentages that aren't available client-side,
			// so they are left untouched on variation change.
			$('.deposet-option-deposit').each(function() {
				var $option = $(this);
				var $radio = $option.find('input[type="radio"]');
				var depositType = $radio.data('type');

				if (depositType !== 'percentage' && depositType !== 'fixed') {
					return;
				}

				var depositAmount = parseFloat($radio.data('amount'));
				var depositValue;

				if (depositType === 'percentage') {
					depositValue = (price * depositAmount) / 100;
				} else {
					depositValue = Math.min(depositAmount, price);
				}

				var remaining = price - depositValue;

				$option.find('.deposet-deposit-amount').html(self.formatPrice(depositValue));
				$option.find('.deposet-remaining-amount').html(self.formatPrice(remaining));

				$radio.attr('data-deposit-amount', self.formatPrice(depositValue));
				$radio.attr('data-full-amount', self.formatPrice(price));
			});
		},

		/**
		 * Format price
		 */
		formatPrice: function(amount) {
			// Use WooCommerce price format if available
			if (typeof accounting !== 'undefined') {
				return accounting.formatMoney(amount, {
					symbol: woocommerce_params.currency_format_symbol,
					decimal: woocommerce_params.currency_format_decimal_sep,
					thousand: woocommerce_params.currency_format_thousand_sep,
					precision: woocommerce_params.currency_format_num_decimals,
					format: woocommerce_params.currency_format
				});
			}
			
			return amount.toFixed(2);
		},

		/**
		 * Update cart totals on AJAX events
		 */
		updateCartTotals: function() {
			$(document.body).on('updated_cart_totals updated_checkout', function() {
				// Cart totals have been updated
				console.log('Deposet: Cart totals updated');
			});
		}
	};

	/**
	 * Initialize on document ready
	 */
	$(document).ready(function() {
		DeposetFrontend.init();
	});

})(jQuery);