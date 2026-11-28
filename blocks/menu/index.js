/**
 * Editor for goboblo/menu (the venue's menu from Goboblo; W9). Real server render in the
 * preview. Written without JSX (WordPress 6.3 support).
 */
import { registerBlockType } from '@wordpress/blocks';
import { createElement as el, Fragment } from '@wordpress/element';
import { useBlockProps } from '@wordpress/block-editor';
import { PanelBody, RangeControl, SelectControl } from '@wordpress/components';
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
			label: __( 'Goboblo menu', 'goboblo' ),
			icon: 'food',
			text: __( 'Connect your venue first, and your menu shows up here.', 'goboblo' ),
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
				{ title: __( 'Menu', 'goboblo' ) },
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
					label: __( 'Show', 'goboblo' ),
					value: attributes.show,
					options: [
						{ value: 'all', label: __( 'The whole menu', 'goboblo' ) },
						{ value: 'food', label: __( 'Food only', 'goboblo' ) },
						{ value: 'drinks', label: __( 'Drinks only', 'goboblo' ) },
					],
					help: __( 'You change the dishes and prices in Goboblo, under Menu & QR.', 'goboblo' ),
					onChange: ( show ) => setAttributes( { show } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				el( RangeControl, {
					label: __( 'How many menu sections', 'goboblo' ),
					help: __( 'Empty = all of them.', 'goboblo' ),
					value: attributes.limit > 0 ? attributes.limit : undefined,
					min: 1,
					max: 20,
					allowReset: true,
					onChange: ( v ) => setAttributes( { limit: v ? v : 0 } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				el( LevelControl, { attributes, setAttributes } ),
				gap(),
				el( VenueLanguageControl, { attributes, setAttributes, help: __( 'Labels and prices use this language. Your dishes stay as you wrote them.', 'goboblo' ) } )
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
