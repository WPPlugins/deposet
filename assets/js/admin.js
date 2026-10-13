/**
 * Deposet Admin JavaScript
 *
 * @package Deposet
 */

(function($) {
	'use strict';

	// Fall back to the raw string when wp-i18n is unavailable.
	var __ = ( window.wp && window.wp.i18n && window.wp.i18n.__ ) ? window.wp.i18n.__ : function ( s ) { return s; };

	/**
	 * Deposet Admin Handler
	 */
	var DeposetAdmin = {
		
		/**
		 * Initialize
		 */
		init: function() {
			this.handleDepositTypeChange();
			this.handleProductMetaFields();
			this.handleCategoryRules();
		},

		/**
		 * Handle deposit type changes
		 */
		handleDepositTypeChange: function() {
			var self = this;
			
			$('body').on('change', '#_deposet_type', function() {
				var selectedType = $(this).val();
				var $amountField = $('#_deposet_amount').closest('.form-field');
				var $planField = $('#_deposet_payment_plan').closest('.form-field');
				var $installmentsField = $('#_deposet_installments').closest('.form-field');
				var $periodField = $('#_deposet_installment_period').closest('.form-field');
				
				// Show/hide relevant fields
				if (selectedType === 'plan') {
					$planField.show();
					$installmentsField.show();
					$periodField.show();
					$amountField.hide();
				} else if (selectedType === '' || selectedType === 'fixed' || selectedType === 'percentage') {
					$planField.hide();
					$installmentsField.hide();
					$periodField.hide();
					
					if (selectedType !== '') {
						$amountField.show();
					}
				}
			});
			
			// Trigger on page load
			$('#_deposet_type').trigger('change');
		},

		/**
		 * Handle product meta field interactions
		 */
		handleProductMetaFields: function() {
			// Toggle deposit enable/disable
			$('body').on('change', '#_deposet_enable', function() {
				var isEnabled = $(this).is(':checked');
				var $depositFields = $('#deposet_product_data').find('.form-field').not('.form-field:first');
				
				if (isEnabled) {
					$depositFields.removeClass('hidden');
				} else {
					$depositFields.addClass('hidden');
				}
			});
			
			// Validate deposit amount based on type
			$('body').on('blur', '#_deposet_amount', function() {
				var type = $('#_deposet_type').val();
				var amount = parseFloat($(this).val());
				
				if (type === 'percentage' && amount > 100) {
					alert( __( 'Percentage deposit cannot exceed 100%.', 'deposet' ) );
					$(this).val('100');
				}
				
				if (amount < 0) {
					alert( __( 'Deposit amount cannot be negative.', 'deposet' ) );
					$(this).val('0');
				}
			});
		},

		/**
		 * Handle category rules
		 */
		handleCategoryRules: function() {
			// Validate category rule form
			$('body').on('submit', 'form[action*="deposet_save_category_rule"]', function(e) {
				var categoryId = $('#category_id').val();
				var depositType = $('#deposit_type').val();
				var depositAmount = $('#deposit_amount').val();
				
				if (!categoryId) {
					alert( __( 'Please select a category.', 'deposet' ) );
					e.preventDefault();
					return false;
				}
				
				if (!depositAmount || parseFloat(depositAmount) <= 0) {
					alert( __( 'Please enter a valid deposit amount.', 'deposet' ) );
					e.preventDefault();
					return false;
				}
				
				if (depositType === 'percentage' && parseFloat(depositAmount) > 100) {
					alert( __( 'Percentage deposit cannot exceed 100%.', 'deposet' ) );
					e.preventDefault();
					return false;
				}
				
				return true;
			});
			
			// Handle deposit type change in category rules
			$('body').on('change', '#deposit_type', function() {
				var type = $(this).val();
				var $amountField = $('#deposit_amount');
				var $description = $amountField.next('.description');
				
				if (type === 'percentage') {
					$amountField.attr('max', '100');
					$description.text( __( 'Percentage (0–100).', 'deposet' ) );
				} else {
					$amountField.removeAttr('max');
					$description.text( __( 'Fixed amount.', 'deposet' ) );
				}
			});
		}
	};

	/**
	 * Initialize on document ready
	 */
	$(document).ready(function() {
		DeposetAdmin.init();
	});

})(jQuery);