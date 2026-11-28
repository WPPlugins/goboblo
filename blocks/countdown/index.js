/**
 * Editor for goboblo/countdown (only the countdown to kickoff; W2).
 * Real server render in the preview. Written without JSX (WordPress 6.3 support).
 */
import { registerBlockType } from '@wordpress/blocks';
import { createElement as el, Fragment } from '@wordpress/element';
import { useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import { InspectorControls, LookPanel, editorData, venueOptions } from '../shared';
import { MatchLanguageControl, MatchPicker, MatchesNotConnected, gap } from '../matches-shared';
import './editor.css';

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps();
	const { venues, defaultVenue, settingsUrl } = editorData();

	if ( ! venues.length ) {
		return el( MatchesNotConnected, {
			blockProps,
			settingsUrl,
			label: __( 'Goboblo countdown', 'goboblo' ),
			icon: 'backup',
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
				{ title: __( 'Countdown', 'goboblo' ) },
				el( SelectControl, {
					label: __( 'Venue', 'goboblo' ),
					value: attributes.venue,
					options: venueOptions( venues, defaultVenue, attributes.venue ),
					onChange: ( venue ) => setAttributes( { venue, match: 'auto' } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				el( MatchPicker, { attributes, setAttributes, auto: __( 'The next match (automatic)', 'goboblo' ) } ),
				gap(),
				el( MatchLanguageControl, { attributes, setAttributes } )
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
