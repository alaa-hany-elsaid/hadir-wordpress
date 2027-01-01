/**
 * Hadir Chat: start Hadir's chat window with what the site knows.
 *
 * - phones: nothing at all when Hadir says the chat is off on phones;
 * - language: the page's (set before the SDK loaded, in hadirSettings);
 * - a logged-in user: name, email and the identifier hash the SERVER signed;
 * - context for the agent: the page, the referrer and UTM tags of this visit
 *   (the first page of the visit, kept in sessionStorage), and the product on
 *   a product page.
 */
( function () {
	'use strict';

	var config = window.hadirChatWidget;
	if ( ! config ) {
		return;
	}
	if ( ! config.showOnMobile && window.matchMedia && window.matchMedia( '(max-width: 767px)' ).matches ) {
		return;
	}

	var KEY = 'hadirChatVisit';

	function firstTouch() {
		var stored = null;
		try {
			stored = JSON.parse( window.sessionStorage.getItem( KEY ) || 'null' );
		} catch ( error ) {
			stored = null;
		}
		if ( stored ) {
			return stored;
		}
		var params = new URLSearchParams( window.location.search );
		var visit = { referrer: document.referrer || '', landing_url: window.location.href };
		[ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ].forEach( function ( name ) {
			if ( params.get( name ) ) {
				visit[ name ] = params.get( name ).slice( 0, 200 );
			}
		} );
		try {
			window.sessionStorage.setItem( KEY, JSON.stringify( visit ) );
		} catch ( error ) {
			// Private mode: the visit is read again on each page, nothing else changes.
		}
		return visit;
	}

	function attributes() {
		var visit = firstTouch();
		var context = config.context || {};
		var result = {
			page_url: window.location.href,
			page_title: context.page_title || document.title,
		};
		Object.keys( visit ).forEach( function ( key ) {
			result[ key ] = visit[ key ];
		} );
		[ 'product_id', 'product_name', 'product_url' ].forEach( function ( key ) {
			if ( context[ key ] ) {
				result[ key ] = context[ key ];
			}
		} );
		return result;
	}

	// Who the visitor is, asked after every page load (never in the page, so a cached page carries no one's
	// identity). Signed out, or someone else: the chat identity is reset first.
	var SIGNED = 'hadir_chat_identity';

	function remembered() {
		try {
			return window.localStorage.getItem( SIGNED ) || '';
		} catch ( error ) {
			return '';
		}
	}

	function remember( identifier ) {
		try {
			if ( identifier ) {
				window.localStorage.setItem( SIGNED, identifier );
			} else {
				window.localStorage.removeItem( SIGNED );
			}
		} catch ( error ) {
			// Private mode: the identity is asked again on each page anyway.
		}
	}

	function apply( hadir, user ) {
		var before = remembered();
		var now = user && user.identifier && user.identifier_hash ? user.identifier : '';
		if ( before && before !== now && typeof hadir.reset === 'function' ) {
			hadir.reset();
		}
		if ( now ) {
			hadir.setUser( now, {
				name: user.name,
				email: user.email,
				identifier_hash: user.identifier_hash,
			} );
		}
		remember( now );
	}

	function identify( hadir ) {
		if ( ! config.identityUrl || ! window.fetch ) {
			return;
		}
		window
			.fetch( config.identityUrl, { method: 'POST', credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( response ) {
				return response.ok ? response.json() : { user: null };
			} )
			.then( function ( answer ) {
				apply( hadir, answer && answer.user );
			} )
			.catch( function () {
				// Offline or blocked: the chat works as for a visitor.
			} );
	}

	window.hadirChatIdentity = { apply: apply };

	window.addEventListener( 'hadir:ready', function () {
		var hadir = window.$hadir;
		if ( ! hadir ) {
			return;
		}
		identify( hadir );
		hadir.setConversationCustomAttributes( attributes() );
	} );

	function start() {
		if ( window.hadirSDK && ! document.getElementById( 'hadir_live_chat_widget' ) ) {
			window.hadirSDK.run( { websiteToken: config.websiteToken, baseUrl: config.baseUrl } );
		}
	}

	if ( window.hadirSDK ) {
		start();
	} else {
		window.addEventListener( 'load', start );
	}
} )();
