/**
 * Hadir Chat: abandoned cart on the classic checkout.
 *
 * Nothing is sent until the shopper ticks the consent box. After that, once a
 * phone or an email is typed, the cart is reported (at most every few
 * seconds) through this site's own admin-ajax; the site, not the browser,
 * talks to Hadir.
 */
( function () {
	'use strict';

	var config = window.hadirChatCheckout;
	if ( ! config ) {
		return;
	}

	var timer = null;
	var last = '';

	function value( id ) {
		var field = document.getElementById( id );
		return field ? String( field.value || '' ).trim() : '';
	}

	function consented() {
		var box = document.getElementById( config.field );
		return !! ( box && box.checked );
	}

	function send() {
		if ( ! consented() ) {
			return;
		}
		var data = {
			phone: value( 'billing_phone' ),
			email: value( 'billing_email' ),
			first_name: value( 'billing_first_name' ),
			last_name: value( 'billing_last_name' ),
			country: value( 'billing_country' ),
		};
		if ( ! data.phone && ! data.email ) {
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

	function later() {
		window.clearTimeout( timer );
		timer = window.setTimeout( send, 2500 );
	}

	document.addEventListener( 'change', function ( event ) {
		var id = event.target && event.target.id;
		if ( id === config.field || /^billing_(phone|email|first_name|last_name|country)$/.test( id ) ) {
			later();
		}
	} );
	document.addEventListener( 'input', function ( event ) {
		var id = event.target && event.target.id;
		if ( id === 'billing_phone' || id === 'billing_email' ) {
			later();
		}
	} );
} )();
