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
				
				// Update price display if exists
				if ($priceDisplay.length) {
					if (selectedOption === 'deposit') {
						var depositAmount = $(this).data('deposit-amount');
						$priceDisplay.html(depositAmount);
					} else {
						var fullAmount = $(this).data('full-amount');
						$priceDisplay.html(fullAmount);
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
			var $depositOption = $('.deposet-option-deposit');
			var depositType = $depositOption.data('type');
			var depositAmount = $depositOption.data('amount');
			var depositValue, remaining;
			
			if (depositType === 'percentage') {
				depositValue = (price * depositAmount) / 100;
			} else {
				depositValue = Math.min(depositAmount, price);
			}
			
			remaining = price - depositValue;
			
			// Update displayed values
			$depositOption.find('.deposet-deposit-amount').html(this.formatPrice(depositValue));
			$depositOption.find('.deposet-remaining-amount').html(this.formatPrice(remaining));
			
			// Update data attributes
			$depositOption.find('input[type="radio"]').data('deposit-amount', this.formatPrice(depositValue));
			$depositOption.find('input[type="radio"]').data('full-amount', this.formatPrice(price));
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