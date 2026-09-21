/**
 * Deposet — WooCommerce Block Cart & Checkout integration.
 *
 * Renders the deposit option selector in the Checkout block and a deposit
 * breakdown in the Cart block, using the official Store API extension data
 * (`extensions.deposet`) and `extensionCartUpdate` to refresh totals.
 *
 * Uses global package exports (no build step required):
 *   - window.wc.blocksCheckout: ExperimentalOrderMeta, extensionCartUpdate
 *   - window.wp.element / wp.plugins / wp.i18n / wp.htmlEntities
 *
 * @package Deposet
 */
( function ( wp, wc ) {
	'use strict';

	if ( ! wp || ! wc || ! wc.blocksCheckout || ! wp.plugins || ! wp.element ) {
		return;
	}

	var registerPlugin = wp.plugins.registerPlugin;
	var ExperimentalOrderMeta = wc.blocksCheckout.ExperimentalOrderMeta;
	var extensionCartUpdate = wc.blocksCheckout.extensionCartUpdate;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = ( wp.i18n && wp.i18n.__ ) ? wp.i18n.__ : function ( s ) { return s; };
	var sprintf = ( wp.i18n && wp.i18n.sprintf ) ? wp.i18n.sprintf : function ( fmt ) {
		var argv = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		// `%%` is an escaped literal percent sign and must be collapsed, not left
		// as-is, or strings such as "(50%%)" render with a doubled sign.
		return String( fmt ).replace( /%%|%(\d+\$)?s/g, function ( match, position ) {
			if ( '%%' === match ) {
				return '%';
			}
			return position ? argv[ parseInt( position, 10 ) - 1 ] : argv[ i++ ];
		} );
	};
	var decode = ( wp.htmlEntities && wp.htmlEntities.decodeEntities ) ? wp.htmlEntities.decodeEntities : function ( s ) { return s; };

	if ( ! ExperimentalOrderMeta || ! extensionCartUpdate ) {
		return;
	}

	var NAMESPACE = 'deposet';

	function txt( value ) {
		return decode( value || '' );
	}

	/**
	 * A single radio option row.
	 */
	function Option( props ) {
		var checked = props.selected === props.id;

		return el(
			'label',
			{
				className: 'deposet-block__option' + ( checked ? ' is-selected' : '' ),
				key: props.id,
			},
			el( 'input', {
				type: 'radio',
				name: 'deposet_block_option',
				className: 'deposet-block__radio',
				value: props.id,
				checked: checked,
				onChange: function () {
					props.onChoose( props.id );
				},
			} ),
			el(
				'span',
				{ className: 'deposet-block__body' },
				el( 'span', { className: 'deposet-block__label' }, props.title ),
				el( 'span', { className: 'deposet-block__amount' }, props.amount ),
				props.note ? el( 'span', { className: 'deposet-block__note' }, props.note ) : null
			)
		);
	}

	/**
	 * Read-only "due today / future payment" breakdown.
	 */
	function Breakdown( props ) {
		return el(
			'div',
			{ className: 'deposet-block deposet-block--summary' },
			el(
				'div',
				{ className: 'deposet-block__row' },
				el( 'span', null, props.dueLabel ),
				el( 'strong', null, txt( props.due ) )
			),
			el(
				'div',
				{ className: 'deposet-block__row' },
				el( 'span', null, props.futureLabel ),
				el( 'strong', null, txt( props.future ) )
			)
		);
	}

	/**
	 * The deposit/full selector shown on the Checkout block.
	 */
	function Selector( props ) {
		var ext = props.ext;
		var selected = ext.selected_option || ext.default_selection || 'full';

		var choose = function ( value ) {
			if ( value === selected ) {
				return;
			}
			extensionCartUpdate( {
				namespace: NAMESPACE,
				data: { option: value },
			} );
		};

		// Show what the place-order button will actually charge. When shipping, tax
		// and fees sit outside the deposit base they are added on top, so the
		// headline figure is `due_today` rather than the bare deposit. `extras` is
		// the server's rounded figure for that add-on, so it is the reliable signal
		// here - comparing due_today against deposit_value would misfire on carts
		// whose deposit lands on a half cent.
		var hasExtras = Number( ext.extras ) > 0;
		var depositAmount = txt( ext.due_today_html ) || txt( ext.deposit_value_html );

		if ( 'percentage' === ext.type && ext.amount && ! hasExtras ) {
			depositAmount += ' (' + ext.amount + '%)';
		}

		/* translators: %s: remaining balance amount */
		var depositNote = sprintf( __( 'Remaining balance: %s', 'deposet' ), txt( ext.remaining_html ) );

		if ( hasExtras ) {
			var breakdown;

			if ( 'percentage' === ext.type && ext.amount ) {
				breakdown = sprintf(
					/* translators: 1: deposit amount, 2: deposit percentage. */
					__( 'Includes %1$s deposit (%2$s%%) plus shipping, tax & fees', 'deposet' ),
					txt( ext.deposit_value_html ),
					ext.amount
				);
			} else {
				breakdown = sprintf(
					/* translators: %s: deposit amount. */
					__( 'Includes %s deposit plus shipping, tax & fees', 'deposet' ),
					txt( ext.deposit_value_html )
				);
			}

			depositNote = breakdown + ' \u2014 ' + depositNote;
		}

		return el(
			'div',
			{ className: 'deposet-block deposet-block--checkout' },
			el( 'h3', { className: 'deposet-block__title' }, __( 'Payment Options', 'deposet' ) ),
			el( Option, {
				id: 'deposit',
				selected: selected,
				onChoose: choose,
				title: __( 'Pay Deposit', 'deposet' ),
				amount: depositAmount,
				note: depositNote,
			} ),
			el( Option, {
				id: 'full',
				selected: selected,
				onChoose: choose,
				title: __( 'Pay Full Amount', 'deposet' ),
				amount: txt( ext.total_html ),
			} )
		);
	}

	/**
	 * Slot fill body. Receives { extensions, cart, context } from ExperimentalOrderMeta.
	 */
	function DeposetMeta( props ) {
		var ext = props.extensions && props.extensions.deposet;

		if ( ! ext ) {
			return null;
		}

		var isCheckout = props.context === 'woocommerce/checkout';

		// Product-level deposits: show an informational breakdown only.
		if ( ext.has_product_deposit ) {
			return el( Breakdown, {
				due: ext.product_due_html,
				future: ext.product_future_html,
				dueLabel: __( 'Due Today', 'deposet' ),
				futureLabel: __( 'Future Payments', 'deposet' ),
			} );
		}

		if ( ! ext.available ) {
			return null;
		}

		// Checkout block: render the selector (the block total updates automatically).
		if ( isCheckout ) {
			return el( Selector, { ext: ext } );
		}

		// Cart block: informational note.
		return el(
			'div',
			{ className: 'deposet-block deposet-block--note' },
			el(
				'span',
				{ className: 'deposet-block__note' },
				sprintf(
					/* translators: %s: deposit amount due today. */
					__( 'A deposit option is available at checkout. Pay %s now and the rest later.', 'deposet' ),
					txt( ext.due_today_html ) || txt( ext.deposit_value_html )
				)
			)
		);
	}

	var render = function () {
		return el( ExperimentalOrderMeta, null, el( DeposetMeta, null ) );
	};

	registerPlugin( 'deposet-checkout-meta', { render: render, scope: 'woocommerce-checkout' } );
	registerPlugin( 'deposet-cart-meta', { render: render, scope: 'woocommerce-cart' } );
} )( window.wp, window.wc );
