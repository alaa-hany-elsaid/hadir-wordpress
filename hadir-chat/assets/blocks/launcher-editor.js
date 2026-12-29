/**
 * Hadir Chat launcher block, editor side (no build step: plain wp.* globals).
 * The page shows the server-rendered button (Hadir_Chat_Launcher::render).
 */
( function ( blocks, element, components, blockEditor, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'hadir-chat/launcher', {
		apiVersion: 2,
		title: __( 'Hadir Chat launcher', 'hadir-chat' ),
		icon: 'format-chat',
		category: 'widgets',
		attributes: { label: { type: 'string', default: '' } },
		edit: function ( props ) {
			var blockProps = blockEditor.useBlockProps();
			return el(
				'div',
				blockProps,
				el( blockEditor.InspectorControls, null,
					el( components.PanelBody, { title: __( 'Hadir Chat launcher', 'hadir-chat' ) },
						el( components.TextControl, {
							label: __( 'Button text', 'hadir-chat' ),
							value: props.attributes.label,
							onChange: function ( value ) {
								props.setAttributes( { label: value } );
							},
						} )
					)
				),
				el( 'button', { type: 'button', className: 'wp-element-button', disabled: true },
					props.attributes.label || __( 'Chat with us', 'hadir-chat' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.components, window.wp.blockEditor, window.wp.i18n );
