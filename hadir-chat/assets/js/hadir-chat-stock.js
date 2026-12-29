/**
 * Hadir Chat: «Notify me when available» on a sold-out product.
 */
( function () {
	'use strict';

	var config = window.hadirChatStock;
	if ( ! config ) {
		return;
	}

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.classList || ! form.classList.contains( 'hadir-chat-stock' ) ) {
			return;
		}
		event.preventDefault();
		var result = form.querySelector( '.hadir-chat-stock__result' );
		var button = form.querySelector( 'button' );
		var body = new URLSearchParams();
		body.append( 'action', 'hadir_chat_stock' );
		body.append( 'nonce', config.nonce );
		body.append( 'product_id', form.getAttribute( 'data-product' ) || '' );
		body.append( 'phone', form.elements.phone ? form.elements.phone.value : '' );
		body.append( 'consent', form.elements.consent && form.elements.consent.checked ? '1' : '' );
		if ( button ) {
			button.disabled = true;
		}
		window.fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
		} )
			.then( function ( response ) {
				return response.ok ? response.json() : { success: false };
			} )
			.then( function ( answer ) {
				if ( result ) {
					result.textContent = answer && answer.success ? config.done : config.error;
				}
				if ( button && ! ( answer && answer.success ) ) {
					button.disabled = false;
				}
			} )
			.catch( function () {
				if ( result ) {
					result.textContent = config.error;
				}
				if ( button ) {
					button.disabled = false;
				}
			} );
	} );
} )();
