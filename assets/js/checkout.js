/**
 * Deposet Checkout JavaScript
 *
 * @package Deposet
 */

(function($) {
	'use strict';

	/**
	 * Deposet Checkout Handler
	 */
	var DeposetCheckout = {
		
		/**
		 * Initialize
		 */
		init: function() {
			this.handleCheckoutDepositSelection();
		},

		/**
		 * Handle checkout deposit option selection
		 */
		handleCheckoutDepositSelection: function() {
			var self = this;
			
			$('body').on('change', 'input[name="deposet_checkout_option"]', function() {
				var selectedOption = $(this).val();
				
				// Update checkout totals via AJAX
				$('body').trigger('update_checkout');
				
				// Trigger custom event
				$(document.body).trigger('deposet_checkout_option_changed', [selectedOption]);
			});

			// Handle checkout update
			$('body').on('updated_checkout', function() {
				// Checkout totals have been updated
				console.log('Deposet: Checkout totals updated');
			});
		}
	};

	/**
	 * Initialize on document ready
	 */
	$(document).ready(function() {
		DeposetCheckout.init();
	});

})(jQuery);

