/**
 * Editor for goboblo/event (one event). Real server render in the preview.
 * Written without JSX (WordPress 6.3 support).
 */
import { registerBlockType } from '@wordpress/blocks';
import { createElement as el, Fragment } from '@wordpress/element';
import { useBlockProps } from '@wordpress/block-editor';
import { PanelBody, Placeholder, SelectControl, TextControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import {
	InspectorControls,
	LanguageControl,
	LookPanel,
	NotConnected,
	editorData,
	useEvents,
	venueOptions,
} from '../shared';
import './editor.css';

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps();
	const { venues, defaultVenue, settingsUrl } = editorData();
	const events = useEvents( attributes.venue );

	if ( ! venues.length ) {
		return el( NotConnected, {
			blockProps,
			settingsUrl,
			label: __( 'Goboblo event', 'goboblo' ),
			icon: 'tickets',
		} );
	}

	const options = [ { value: '', label: __( 'Pick an event', 'goboblo' ) } ].concat( events.list );
	if ( attributes.event && ! options.some( ( o ) => o.value === attributes.event ) ) {
		options.push( { value: attributes.event, label: attributes.event } );
	}
	const picker = el( SelectControl, {
		label: __( 'Event', 'goboblo' ),
		value: attributes.event,
		options,
		help: events.loading ? __( 'Loading your events…', 'goboblo' ) : '',
		onChange: ( event ) => setAttributes( { event } ),
		__next40pxDefaultSize: true,
		__nextHasNoMarginBottom: true,
	} );

	return el(
		Fragment,
		null,
		el(
			InspectorControls,
			null,
			el(
				PanelBody,
				{ title: __( 'Event', 'goboblo' ) },
				el( SelectControl, {
					label: __( 'Venue', 'goboblo' ),
					value: attributes.venue,
					options: venueOptions( venues, defaultVenue, attributes.venue ),
					onChange: ( venue ) => setAttributes( { venue, event: '' } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				el( 'div', { style: { height: 16 } } ),
				picker,
				el( 'div', { style: { height: 16 } } ),
				el( TextControl, {
					label: __( 'Or paste the event’s address', 'goboblo' ),
					help: __( 'The last part of the address, for example trivia-night-3f9a2c.', 'goboblo' ),
					value: attributes.event,
					onChange: ( v ) => {
						const m = /([a-z0-9]+(?:-[a-z0-9]+)*-[0-9a-f]{6})\/?\s*$/i.exec( v || '' );
						setAttributes( { event: m ? m[ 1 ].toLowerCase() : v } );
					},
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				el( 'div', { style: { height: 16 } } ),
				el( LanguageControl, { attributes, setAttributes } )
			),
			el( LookPanel, { attributes, setAttributes } )
		),
		attributes.event
			? el(
					'div',
					blockProps,
					el( ServerSideRender, {
						block: metadata.name,
						attributes: {
							venue: attributes.venue,
							event: attributes.event,
							look: attributes.look,
							accent: attributes.accent,
							radius: attributes.radius,
							lang: attributes.lang,
						},
					} )
			  )
			: el(
					'div',
					blockProps,
					el(
						Placeholder,
						{
							icon: 'tickets',
							label: __( 'Goboblo event', 'goboblo' ),
							instructions: __( 'Pick the event to show.', 'goboblo' ),
						},
						picker
					)
			  )
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => null,
} );
