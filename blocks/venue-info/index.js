/**
 * Editor for goboblo/venue-info (opening hours, address with the map link, phone; W9).
 * Real server render in the preview. Written without JSX (WordPress 6.3 support).
 */
import { registerBlockType } from '@wordpress/blocks';
import { createElement as el, Fragment } from '@wordpress/element';
import { useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, ToggleControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import { InspectorControls, LookPanel, editorData, venueOptions } from '../shared';
import { LevelControl, VenueLanguageControl, VenueNotConnected, gap } from '../venue-shared';
import './editor.css';

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps();
	const { venues, defaultVenue, settingsUrl } = editorData();

	if ( ! venues.length ) {
		return el( VenueNotConnected, {
			blockProps,
			settingsUrl,
			label: __( 'Goboblo hours and address', 'goboblo' ),
			icon: 'location',
			text: __( 'Connect your venue first, and your opening hours and address show up here.', 'goboblo' ),
		} );
	}

	const toggle = ( key, label ) =>
		el( ToggleControl, {
			label,
			checked: !! attributes[ key ],
			onChange: ( v ) => setAttributes( { [ key ]: v } ),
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
				{ title: __( 'Hours and address', 'goboblo' ) },
				el( SelectControl, {
					label: __( 'Venue', 'goboblo' ),
					value: attributes.venue,
					options: venueOptions( venues, defaultVenue, attributes.venue ),
					help: __( 'Only what you have filled in under Settings in Goboblo is shown.', 'goboblo' ),
					onChange: ( venue ) => setAttributes( { venue } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				toggle( 'showHours', __( 'Opening hours', 'goboblo' ) ),
				gap(),
				toggle( 'showAddress', __( 'Address', 'goboblo' ) ),
				gap(),
				toggle( 'showMap', __( 'Directions link (Google Maps)', 'goboblo' ) ),
				gap(),
				toggle( 'showPhone', __( 'Phone number', 'goboblo' ) ),
				gap(),
				el( LevelControl, { attributes, setAttributes } ),
				gap(),
				el( VenueLanguageControl, { attributes, setAttributes, help: __( 'Day names, times and labels use this language.', 'goboblo' ) } )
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
