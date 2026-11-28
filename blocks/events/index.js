/**
 * Editor for goboblo/events (the events page).
 *
 * The preview is a real server render (ServerSideRender), so what you see in the
 * editor is what the guest sees. Written without JSX (WordPress 6.3 support).
 */
import { registerBlockType } from '@wordpress/blocks';
import { createElement as el, Fragment } from '@wordpress/element';
import { useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __, _x } from '@wordpress/i18n';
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

const gap = () => el( 'div', { style: { height: 16 } } );

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps();
	const { venues, defaultVenue, settingsUrl } = editorData();
	const events = useEvents( attributes.venue );

	if ( ! venues.length ) {
		return el( NotConnected, {
			blockProps,
			settingsUrl,
			label: __( 'Goboblo events', 'goboblo' ),
			icon: 'tickets-alt',
		} );
	}

	const featuredOptions = [
		{ value: 'auto', label: __( 'The next one you can book (automatic)', 'goboblo' ) },
		{ value: 'none', label: __( 'None', 'goboblo' ) },
	].concat( events.list );
	if (
		attributes.featured &&
		! featuredOptions.some( ( o ) => o.value === attributes.featured )
	) {
		featuredOptions.push( { value: attributes.featured, label: attributes.featured } );
	}

	const text = ( key, label, help, placeholder ) =>
		el( TextControl, {
			label,
			help,
			placeholder,
			value: attributes[ key ],
			onChange: ( v ) => setAttributes( { [ key ]: v } ),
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
				{ title: __( 'Events', 'goboblo' ) },
				el( SelectControl, {
					label: __( 'Venue', 'goboblo' ),
					value: attributes.venue,
					options: venueOptions( venues, defaultVenue, attributes.venue ),
					onChange: ( venue ) => setAttributes( { venue } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				el( SelectControl, {
					label: __( 'Layout', 'goboblo' ),
					value: attributes.layout,
					options: [
						{ value: 'posters', label: __( 'Posters', 'goboblo' ) },
						{ value: 'list', label: __( 'List', 'goboblo' ) },
					],
					onChange: ( layout ) => setAttributes( { layout } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				el( SelectControl, {
					label: __( 'Featured event', 'goboblo' ),
					value: attributes.featured,
					options: featuredOptions,
					help: events.loading ? __( 'Loading your events…', 'goboblo' ) : '',
					onChange: ( featured ) => setAttributes( { featured } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				el( RangeControl, {
					label: __( 'How many events', 'goboblo' ),
					value: attributes.limit,
					min: 1,
					max: 50,
					onChange: ( limit ) => setAttributes( { limit: limit || 12 } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				el( ToggleControl, {
					label: __( 'Buttons for each kind of event', 'goboblo' ),
					help: __( 'Only kinds that have events are shown.', 'goboblo' ),
					checked: !! attributes.filters,
					onChange: ( filters ) => setAttributes( { filters } ),
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				el( LanguageControl, { attributes, setAttributes } )
			),
			el(
				PanelBody,
				{ title: __( 'Heading', 'goboblo' ), initialOpen: false },
				text( 'heading', __( 'Heading', 'goboblo' ), __( 'Optional. Leave empty if the page has its own heading.', 'goboblo' ) ),
				gap(),
				el( TextareaControl, {
					label: __( 'Short text under the heading', 'goboblo' ),
					value: attributes.intro,
					onChange: ( intro ) => setAttributes( { intro } ),
					__nextHasNoMarginBottom: true,
				} )
			),
			el(
				PanelBody,
				{ title: __( 'Larger groups', 'goboblo' ), initialOpen: false },
				el( ToggleControl, {
					label: __( 'Show a box for larger groups', 'goboblo' ),
					help: __( 'The button opens your table booking.', 'goboblo' ),
					checked: !! attributes.largeParty,
					onChange: ( largeParty ) => setAttributes( { largeParty } ),
					__nextHasNoMarginBottom: true,
				} ),
				attributes.largeParty ? gap() : null,
				attributes.largeParty
					? text( 'largePartyHeading', __( 'Heading', 'goboblo' ), '', __( 'Planning something bigger?', 'goboblo' ) )
					: null,
				attributes.largeParty ? gap() : null,
				attributes.largeParty
					? el( TextareaControl, {
							label: __( 'Text', 'goboblo' ),
							value: attributes.largePartyText,
							onChange: ( largePartyText ) => setAttributes( { largePartyText } ),
							__nextHasNoMarginBottom: true,
					  } )
					: null,
				attributes.largeParty ? gap() : null,
				attributes.largeParty
					? text( 'largePartyButton', __( 'Button text', 'goboblo' ), '', _x( 'Book a table', 'events box', 'goboblo' ) )
					: null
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
