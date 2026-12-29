/**
 * Hadir Chat: a [hadir_chat_launcher] button opens the chat window.
 */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( event ) {
		var button = event.target && event.target.closest ? event.target.closest( '[data-hadir-chat-open]' ) : null;
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		if ( window.$hadir && typeof window.$hadir.toggle === 'function' ) {
			window.$hadir.toggle( 'open' );
		}
	} );
} )();
