/**
 * «Log in with WhatsApp» block, editor side (server-rendered on the page).
 */
( function ( blocks, element, blockEditor, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'hadir-chat/whatsapp-login', {
		apiVersion: 2,
		title: __( 'Log in with WhatsApp', 'hadir-chat' ),
		icon: 'smartphone',
		category: 'widgets',
		edit: function () {
			return el( 'div', blockEditor.useBlockProps(),
				el( 'p', null, __( 'Log in with WhatsApp', 'hadir-chat' ) ),
				el( 'p', null, __( 'Shown to visitors who are not logged in, while WhatsApp login is on in Hadir.', 'hadir-chat' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n );
