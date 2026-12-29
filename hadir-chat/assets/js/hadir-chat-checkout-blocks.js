/**
 * Hadir Chat: abandoned cart on the block checkout (Cart & Checkout blocks).
 *
 * The block checkout keeps what the shopper types in WooCommerce's own data
 * stores (wc/store/cart for the address, email and phone; wc/store/checkout
 * for the additional fields, where our consent box lives). Nothing is sent
 * until the consent box is ticked. After that, once a phone or an email is
 * there, the cart is reported (at most every few seconds, and only when
 * something changed) through this site's own admin-ajax, exactly like the
 * classic checkout; the site, not the browser, talks to Hadir.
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

	function consented() {
		var checkout = store( 'wc/store/checkout' );
		if ( ! checkout || typeof checkout.getAdditionalFields !== 'function' ) {
			return false;
		}
		var fields = checkout.getAdditionalFields() || {};
		return fields[ config.blockField ] === true;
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
		if ( ! consented() ) {
			return;
		}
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
		body.append( 'consent', '1' );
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
	// consent or the contact restarts the wait.
	var seen = '';
	wpData.subscribe( function () {
		var data = contact();
		var now = JSON.stringify( [ consented(), data ] );
		if ( now === seen ) {
			return;
		}
		seen = now;
		window.clearTimeout( timer );
		timer = window.setTimeout( send, 2500 );
	} );
} )();
