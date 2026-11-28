/**
 * Editor for goboblo/book-button (the table button; W9). Real server render in the preview.
 * Written without JSX (WordPress 6.3 support).
 */
import { registerBlockType } from '@wordpress/blocks';
import { createElement as el, Fragment } from '@wordpress/element';
import { useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, TextControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __, _x } from '@wordpress/i18n';
import metadata from './block.json';
import { InspectorControls, LookPanel, editorData, venueOptions } from '../shared';
import { VenueLanguageControl, VenueNotConnected, gap } from '../venue-shared';
import './editor.css';

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps();
	const { venues, defaultVenue, settingsUrl } = editorData();

	if ( ! venues.length ) {
		return el( VenueNotConnected, {
			blockProps,
			settingsUrl,
			label: __( 'Goboblo book a table button', 'goboblo' ),
			icon: 'calendar-alt',
			text: __( 'Connect your venue first, and your Book a table button shows up here.', 'goboblo' ),
		} );
	}

	return el(
		Fragment,
		null,
		el(
			InspectorControls,
			null,
			el(
				PanelBody,
				{ title: __( 'Book a table button', 'goboblo' ) },
				el( SelectControl, {
					label: __( 'Venue', 'goboblo' ),
					value: attributes.venue,
					options: venueOptions( venues, defaultVenue, attributes.venue ),
					onChange: ( venue ) => setAttributes( { venue } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				el( TextControl, {
					label: __( 'Button text', 'goboblo' ),
					help: __( 'Empty = the same words as your booking box (Book a table, or Request a table).', 'goboblo' ),
					placeholder: _x( 'Book a table', 'events box', 'goboblo' ),
					value: attributes.buttonText,
					onChange: ( buttonText ) => setAttributes( { buttonText } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				el( VenueLanguageControl, { attributes, setAttributes, help: __( 'The button and the booking box it opens use this language.', 'goboblo' ) } )
			),
			el( LookPanel, { attributes, setAttributes } )
		),
		el(
			'div',
			blockProps,
			el( ServerSideRender, {
				block: metadata.name,
				attributes,
			} )
		)
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => null,
} );
