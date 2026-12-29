/**
 * Hadir Chat: the phone → WhatsApp code → confirm form (login, registration,
 * reset, 2FA, checkout, profile). The code is checked by Hadir through this
 * site's server; this script only moves the two steps along.
 */
( function () {
	'use strict';

	var config = window.hadirChatOtp;
	if ( ! config ) {
		return;
	}

	function post( action, data ) {
		var body = new URLSearchParams();
		body.append( 'action', action );
		body.append( 'nonce', config.nonce );
		Object.keys( data ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return window.fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json().catch( function () {
					return { success: false, data: {} };
				} );
			} );
	}

	function phoneOf( box ) {
		var name = box.getAttribute( 'data-phone-field' );
		var field = name ? document.querySelector( '[name="' + name + '"]' ) : box.querySelector( '.hadir-chat-otp__phone' );
		return field ? String( field.value || '' ).trim() : '';
	}

	function say( box, text ) {
		var result = box.querySelector( '.hadir-chat-otp__result' );
		if ( result ) {
			result.textContent = text || '';
		}
	}

	function send( box ) {
		var button = box.querySelector( '.hadir-chat-otp__send' );
		button.disabled = true;
		say( box, config.sending );
		post( 'hadir_chat_otp_send', {
			purpose: box.getAttribute( 'data-purpose' ),
			phone: phoneOf( box ),
			profile: box.getAttribute( 'data-profile' ) || '',
		} ).then( function ( answer ) {
			var data = answer.data || {};
			say( box, data.message || ( answer.success ? '' : config.error ) );
			if ( answer.success ) {
				box.querySelector( '.hadir-chat-otp__step' ).hidden = false;
				box.querySelector( '.hadir-chat-otp__code' ).focus();
			}
			// Codes unavailable: the normal flow carries on (never a lockout).
			if ( data.fallback ) {
				box.setAttribute( 'data-fallback', '1' );
			}
			window.setTimeout( function () {
				button.disabled = false;
			}, ( data.retry_after || 30 ) * 1000 );
		} ).catch( function () {
			say( box, config.error );
			button.disabled = false;
		} );
	}

	function verify( box ) {
		var code = box.querySelector( '.hadir-chat-otp__code' ).value;
		post( 'hadir_chat_otp_verify', { code: code } ).then( function ( answer ) {
			var data = answer.data || {};
			if ( data.redirect ) {
				window.location.assign( data.redirect );
				return;
			}
			say( box, data.message || ( answer.success ? '' : config.error ) );
			if ( answer.success && data.verified ) {
				box.setAttribute( 'data-verified', '1' );
				box.querySelector( '.hadir-chat-otp__step' ).hidden = true;
			}
			if ( data.can_sign_in ) {
				box.querySelector( '.hadir-chat-otp__signin' ).hidden = false;
			}
		} ).catch( function () {
			say( box, config.error );
		} );
	}

	function signIn() {
		post( 'hadir_chat_checkout_signin', {} ).then( function ( answer ) {
			if ( answer.success ) {
				window.location.reload();
			}
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;
		var box = target && target.closest ? target.closest( '.hadir-chat-otp' ) : null;
		if ( ! box ) {
			return;
		}
		if ( target.classList.contains( 'hadir-chat-otp__send' ) ) {
			event.preventDefault();
			send( box );
		} else if ( target.classList.contains( 'hadir-chat-otp__verify' ) ) {
			event.preventDefault();
			verify( box );
		} else if ( target.classList.contains( 'hadir-chat-otp__signin' ) ) {
			event.preventDefault();
			signIn();
		}
	} );

	// 2FA: the code goes out as soon as the page opens.
	document.querySelectorAll( '.hadir-chat-otp[data-auto-send="1"]' ).forEach( send );

	// Checkout: the box only for the payment methods that ask for it.
	function checkoutBox() {
		var box = document.querySelector( '.hadir-chat-otp-checkout' );
		if ( ! box ) {
			return;
		}
		var modes = {};
		try {
			modes = JSON.parse( box.getAttribute( 'data-modes' ) || '{}' );
		} catch ( error ) {
			modes = {};
		}
		var chosen = document.querySelector( 'input[name="payment_method"]:checked' );
		var mode = chosen ? modes[ chosen.value ] : undefined;
		box.hidden = ! mode || mode === 'off';
		var required = box.querySelector( '.hadir-chat-otp-checkout__required' );
		if ( required ) {
			required.hidden = mode !== 'required';
		}
	}
	document.addEventListener( 'change', function ( event ) {
		if ( event.target && event.target.name === 'payment_method' ) {
			checkoutBox();
		}
	} );
	if ( window.jQuery ) {
		window.jQuery( document.body ).on( 'updated_checkout payment_method_selected', checkoutBox );
	}
	checkoutBox();
} )();
