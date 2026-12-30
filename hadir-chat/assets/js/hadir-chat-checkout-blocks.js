/**
 * Hadir Chat: abandoned cart on the block checkout (Cart & Checkout blocks).
 *
 * The block checkout keeps what the shopper types in WooCommerce's own data
 * store wc/store/cart (address, email and phone). Once a phone or an email is
 * there, the cart is reported (at most every few seconds, and only when
 * something changed) through this site's own admin-ajax, exactly like the
 * classic checkout; the site, not the browser, talks to Hadir. No consent box
 * (owner, 2026-12-29): one line under the phone field says reminders may come
 * on WhatsApp.
 */
( function () {
	'use strict';

	var config = window.hadirChatCheckout;
	var wpData = window.wp && window.wp.data;
	if ( ! config || ! wpData || typeof wpData.subscribe !== 'function' ) {
		return;
	}

	var timer = null;
	var last = '';

	function text( v ) {
		return typeof v === 'string' ? v.trim() : '';
	}

	function store( name ) {
		try {
			return wpData.select( name ) || null;
		} catch ( e ) {
			return null;
		}
	}

	// The notice line under the phone field. The block checkout renders the
	// phone field late and again on every step, so it is added whenever the
	// field is there without it.
	function notice() {
		if ( ! config.notice ) {
			return;
		}
		[ 'billing-phone', 'shipping-phone' ].forEach( function ( id ) {
			var input = document.getElementById( id );
			var holder = input && input.closest( '.wc-block-components-text-input' );
			if ( ! holder || holder.querySelector( '.hadir-chat-cart-notice' ) ) {
				return;
			}
			// Inside the phone field's own box, so it stays under that field in
			// the two-column address grid.
			var line = document.createElement( 'span' );
			line.className = 'hadir-chat-cart-notice wc-block-components-checkout-step__description';
			line.style.display = 'block';
			line.style.marginTop = '4px';
			line.textContent = config.notice;
			holder.appendChild( line );
		} );
	}

	function contact() {
		var cart = store( 'wc/store/cart' );
		if ( ! cart || typeof cart.getCustomerData !== 'function' ) {
			return null;
		}
		var customer = cart.getCustomerData() || {};
		var billing = customer.billingAddress || {};
		var shipping = customer.shippingAddress || {};
		// The block checkout may show the phone on the shipping address only
		// (billing then mirrors it, or is hidden); the email is always billing.
		return {
			phone: text( billing.phone ) || text( shipping.phone ),
			email: text( billing.email ),
			first_name: text( billing.first_name ) || text( shipping.first_name ),
			last_name: text( billing.last_name ) || text( shipping.last_name ),
			country: text( billing.country ) || text( shipping.country ),
		};
	}

	function send() {
		var data = contact();
		if ( ! data || ( ! data.phone && ! data.email ) ) {
			return;
		}
		var fingerprint = JSON.stringify( data );
		if ( fingerprint === last ) {
			return;
		}
		last = fingerprint;

		var body = new URLSearchParams();
		body.append( 'action', 'hadir_chat_cart' );
		body.append( 'nonce', config.nonce );
		Object.keys( data ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		window.fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
		} ).catch( function () {
			last = '';
		} );
	}

	// The stores change on every keystroke and render: only a change in the
	// contact restarts the wait.
	var seen = '';
	wpData.subscribe( function () {
		notice();
		var data = contact();
		var now = JSON.stringify( data );
		if ( now === seen ) {
			return;
		}
		seen = now;
		window.clearTimeout( timer );
		timer = window.setTimeout( send, 2500 );
	} );
} )();
