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

	window.addEventListener( 'hadir:ready', function () {
		var hadir = window.$hadir;
		if ( ! hadir ) {
			return;
		}
		if ( config.user && config.user.identifier && config.user.identifier_hash ) {
			hadir.setUser( config.user.identifier, {
				name: config.user.name,
				email: config.user.email,
				phone_number: config.user.phone_number || undefined,
				identifier_hash: config.user.identifier_hash,
			} );
		}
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
