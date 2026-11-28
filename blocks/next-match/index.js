/**
 * Editor for goboblo/next-match (the next match, big, with a countdown; W2).
 * Real server render in the preview. Written without JSX (WordPress 6.3 support).
 */
import { registerBlockType } from '@wordpress/blocks';
import { createElement as el, Fragment } from '@wordpress/element';
import { useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, TextControl, ToggleControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __, _x } from '@wordpress/i18n';
import metadata from './block.json';
import { InspectorControls, LookPanel, editorData, venueOptions } from '../shared';
import { MatchLanguageControl, MatchesNotConnected, gap } from '../matches-shared';
import './editor.css';

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps();
	const { venues, defaultVenue, settingsUrl } = editorData();

	if ( ! venues.length ) {
		return el( MatchesNotConnected, {
			blockProps,
			settingsUrl,
			label: __( 'Goboblo next match', 'goboblo' ),
			icon: 'clock',
		} );
	}

	const toggle = ( key, label, help ) =>
		el( ToggleControl, {
			label,
			help,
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
				{ title: __( 'Next match', 'goboblo' ) },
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
					label: __( 'Only these leagues', 'goboblo' ),
					help: __( 'Separate with commas, for example NFL, Premier League. Empty = every league.', 'goboblo' ),
					value: attributes.league,
					onChange: ( league ) => setAttributes( { league } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				toggle( 'countdown', __( 'Show a countdown to kickoff', 'goboblo' ) ),
				gap(),
				toggle( 'showScreen', __( 'Show screens and sound', 'goboblo' ) ),
				gap(),
				toggle( 'showEmpty', __( 'Say so when there are no matches', 'goboblo' ), __( 'Off: the box is hidden when there are no matches.', 'goboblo' ) ),
				gap(),
				el( TextControl, {
					label: __( 'Button text', 'goboblo' ),
					placeholder: _x( 'Book a table for the match', 'matches box', 'goboblo' ),
					value: attributes.buttonText,
					onChange: ( buttonText ) => setAttributes( { buttonText } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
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
