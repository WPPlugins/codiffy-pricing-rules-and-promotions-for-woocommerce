/**
 * Codiffy Pricing Rules and Promotions - live "Your price", countdown, volume table pop-up and "You saved" in the block cart.
 */
( function () {
	'use strict';

	var cfg = window.codiffyDpd || {};

	/** "Your price": ask the store for the price of the chosen product and quantity. */
	function yourPrice( box ) {
		var form = box.parentNode.querySelector( 'form.cart' ) || document.querySelector( 'form.cart' );
		var value = box.querySelector( '.codiffy-dpd-your-price-value' );
		var timer = null;
		if ( ! form || ! value ) {
			return;
		}
		var update = function () {
			var qtyInput = form.querySelector( 'input[name="quantity"]' );
			var variation = form.querySelector( 'input[name="variation_id"]' );
			var product = variation && parseInt( variation.value, 10 ) ? variation.value : box.getAttribute( 'data-product' );
			var qty = qtyInput ? Math.max( 1, parseInt( qtyInput.value, 10 ) || 1 ) : 1;
			if ( variation && ! parseInt( variation.value, 10 ) ) {
				box.hidden = true;
				return;
			}
			window.fetch( cfg.priceUrl + ( cfg.priceUrl.indexOf( '?' ) > -1 ? '&' : '?' ) + 'product=' + encodeURIComponent( product ) + '&qty=' + qty, {
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': cfg.nonce },
			} ).then( function ( response ) {
				return response.ok ? response.json() : null;
			} ).then( function ( data ) {
				if ( data && data.html ) {
					value.innerHTML = data.html;
					box.hidden = false;
				}
			} ).catch( function () {} );
		};
		var later = function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( update, 300 );
		};
		form.addEventListener( 'input', later );
		form.addEventListener( 'change', later );
		if ( window.jQuery ) {
			window.jQuery( form ).on( 'found_variation reset_data', later ); // WooCommerce variation events are jQuery events.
		}
	}

	function countdown( box ) {
		var end = parseInt( box.getAttribute( 'data-end' ), 10 ) * 1000;
		var out = box.querySelector( '.codiffy-dpd-countdown-time' );
		var pad = function ( n ) {
			return ( n < 10 ? '0' : '' ) + n;
		};
		var tick = function () {
			var left = Math.max( 0, Math.floor( ( end - Date.now() ) / 1000 ) );
			out.textContent = pad( Math.floor( left / 3600 ) ) + ':' + pad( Math.floor( left % 3600 / 60 ) ) + ':' + pad( left % 60 );
			if ( left <= 0 ) {
				box.hidden = true;
				return;
			}
			window.setTimeout( tick, 1000 );
		};
		tick();
	}

	/** "You saved" under the totals of the block cart and checkout, from the Store API cart extension data. */
	function blockSaved() {
		if ( ! window.wp || ! window.wp.data || ! document.querySelector( '.wp-block-woocommerce-cart, .wp-block-woocommerce-checkout' ) ) {
			return;
		}
		var row = null;
		var last = null;
		window.wp.data.subscribe( function () {
			var store = window.wp.data.select( 'wc/store/cart' );
			var data = store && store.getCartData ? store.getCartData() : null;
			var ext = data && data.extensions && data.extensions[ 'codiffy-dpd' ];
			var text = ext && ext.saved ? ext.label + '|' + ext.saved : '';
			var anchor = document.querySelector( '.wc-block-components-totals-footer-item' );
			if ( text === last && ( ! text || ( row && document.body.contains( row ) ) ) ) {
				return;
			}
			last = text;
			if ( row ) {
				row.remove();
				row = null;
			}
			if ( ! text || ! anchor ) {
				last = null;
				return;
			}
			row = document.createElement( 'div' );
			row.className = 'codiffy-dpd-block-saved';
			var label = document.createElement( 'span' );
			var amount = document.createElement( 'span' );
			label.textContent = ext.label;
			amount.textContent = ext.saved;
			row.appendChild( label );
			row.appendChild( amount );
			anchor.parentNode.insertBefore( row, anchor.nextSibling );
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '.codiffy-dpd-your-price' ).forEach( yourPrice );
		document.querySelectorAll( '.codiffy-dpd-countdown' ).forEach( countdown );
		document.querySelectorAll( '.codiffy-dpd-open-table' ).forEach( function ( button ) {
			var dialog = button.parentNode.nextElementSibling;
			button.addEventListener( 'click', function () {
				if ( dialog && dialog.showModal ) {
					dialog.showModal();
				}
			} );
		} );
		blockSaved();
	} );
}() );
