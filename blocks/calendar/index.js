/**
 * Editor for goboblo/calendar (WordPress v2): the calendar of matches and events, day by day.
 *
 * Four choices are in view (what it shows, how far ahead, only matches with tables to book, and the
 * colors); five less common ones wait under "More choices" (B-142: fewer knobs). The venue is a
 * choice only when the site has more than one. The preview is a real server render
 * (ServerSideRender), so what you see in the editor is what the guest sees.
 *
 * Also here: the old matches list (goboblo/matches). It no longer shows in the inserter; a saved one
 * becomes a calendar with its settings moved over as soon as the page is opened (the page still
 * shows it as a calendar before that, see Goboblo_Calendar::from_matches()).
 *
 * Written without JSX (WordPress 6.3 support).
 */
import { registerBlockType, createBlock } from '@wordpress/blocks';
import { createElement as el, Fragment, useEffect } from '@wordpress/element';
import { useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, TextControl, ToggleControl } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import ServerSideRender from '@wordpress/server-side-render';
import { __, _x } from '@wordpress/i18n';
import metadata from './block.json';
import {
	AccentControl,
	InspectorControls,
	LanguageControl,
	LookControl,
	RadiusControl,
	editorData,
	venueOptions,
} from '../shared';
import { MatchesNotConnected, gap } from '../matches-shared';
import './editor.css';

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps();
	const { venues, defaultVenue, settingsUrl } = editorData();

	if ( ! venues.length ) {
		return el( MatchesNotConnected, {
			blockProps,
			settingsUrl,
			label: __( 'Goboblo calendar', 'goboblo' ),
			icon: 'calendar-alt',
		} );
	}

	const set = ( key ) => ( v ) => setAttributes( { [ key ]: v } );
	const text = ( key, label, help, placeholder, type ) =>
		el( TextControl, {
			type: type || 'text',
			label,
			help,
			placeholder,
			value: attributes[ key ],
			onChange: ( v ) => setAttributes( { [ key ]: v || '' } ),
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
				{ title: __( 'Calendar', 'goboblo' ) },
				venues.length > 1
					? el(
							Fragment,
							null,
							el( SelectControl, {
								label: __( 'Venue', 'goboblo' ),
								value: attributes.venue,
								options: venueOptions( venues, defaultVenue, attributes.venue ),
								onChange: set( 'venue' ),
								__next40pxDefaultSize: true,
								__nextHasNoMarginBottom: true,
							} ),
							gap()
					  )
					: null,
				el( SelectControl, {
					label: _x( 'Show', 'calendar setting', 'goboblo' ),
					value: attributes.show,
					options: [
						{ value: 'all', label: __( 'Matches and events', 'goboblo' ) },
						{ value: 'matches', label: _x( 'Matches', 'calendar filter', 'goboblo' ) },
						{ value: 'events', label: _x( 'Events', 'calendar filter', 'goboblo' ) },
					],
					onChange: set( 'show' ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				gap(),
				el( SelectControl, {
					label: __( 'How far ahead', 'goboblo' ),
					value: attributes.weeks,
					options: [
						{ value: '1', label: __( '1 week', 'goboblo' ) },
						{ value: '2', label: __( '2 weeks', 'goboblo' ) },
						{ value: '4', label: __( '4 weeks', 'goboblo' ) },
					],
					onChange: set( 'weeks' ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				'events' !== attributes.show
					? el(
							Fragment,
							null,
							gap(),
							el( ToggleControl, {
								label: __( 'Only matches with tables to book', 'goboblo' ),
								checked: !! attributes.onlyBookable,
								onChange: set( 'onlyBookable' ),
								__nextHasNoMarginBottom: true,
							} )
					  )
					: null,
				gap(),
				el( LookControl, { attributes, setAttributes } )
			),
			el(
				PanelBody,
				{ title: __( 'More choices', 'goboblo' ), initialOpen: false },
				'events' !== attributes.show
					? el(
							Fragment,
							null,
							text(
								'league',
								__( 'Only these leagues', 'goboblo' ),
								__( 'Separate with commas, for example NFL, Premier League. Empty = every league.', 'goboblo' )
							),
							gap(),
							text( 'buttonText', __( 'Button text', 'goboblo' ), '', _x( 'Book a table for the match', 'matches box', 'goboblo' ) ),
							gap()
					  )
					: null,
				text( 'from', __( 'From date (optional)', 'goboblo' ), __( 'For example a tournament. Empty = today.', 'goboblo' ), '', 'date' ),
				gap(),
				text( 'to', __( 'To date (optional)', 'goboblo' ), __( 'Empty = How far ahead decides. At most 60 days.', 'goboblo' ), '', 'date' ),
				gap(),
				el( LanguageControl, { attributes, setAttributes } ),
				gap(),
				el( AccentControl, { attributes, setAttributes } ),
				gap(),
				el( RadiusControl, { attributes, setAttributes } )
			)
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

/**
 * The old matches list: its settings as the calendar's (the same as Goboblo_Calendar::from_matches()).
 *
 * @param {Object} a The old block's attributes.
 * @return {Object} The calendar's attributes.
 */
export function fromMatches( a ) {
	const days = Number( a.days ) > 0 ? Number( a.days ) : 7;
	const out = { show: 'matches', weeks: days <= 7 ? '1' : days <= 14 ? '2' : '4' };
	[ 'venue', 'league', 'onlyBookable', 'buttonText', 'from', 'to', 'look', 'accent', 'radius', 'lang', 'align', 'className' ].forEach(
		( k ) => {
			if ( a[ k ] !== undefined && a[ k ] !== '' ) {
				out[ k ] = a[ k ];
			}
		}
	);
	return out;
}

function OldMatches( { clientId, attributes } ) {
	const { replaceBlocks } = useDispatch( 'core/block-editor' );
	useEffect( () => {
		replaceBlocks( clientId, createBlock( metadata.name, fromMatches( attributes ) ) );
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps
	return el( 'div', useBlockProps() );
}

registerBlockType( 'goboblo/matches', {
	apiVersion: 3,
	title: __( 'Goboblo calendar', 'goboblo' ),
	category: 'goboblo',
	icon: 'calendar-alt',
	supports: { inserter: false, html: false },
	attributes: {
		venue: { type: 'string', default: '' },
		layout: { type: 'string', default: 'cards' },
		limit: { type: 'number', default: 5 },
		league: { type: 'string', default: '' },
		days: { type: 'number', default: 7 },
		from: { type: 'string', default: '' },
		to: { type: 'string', default: '' },
		showScreen: { type: 'boolean', default: true },
		showLeague: { type: 'boolean', default: true },
		onlyBookable: { type: 'boolean', default: false },
		buttonText: { type: 'string', default: '' },
		showEmpty: { type: 'boolean', default: false },
		look: { type: 'string', default: 'inherit' },
		accent: { type: 'string', default: '' },
		radius: { type: 'string', default: '' },
		lang: { type: 'string', default: '' },
		align: { type: 'string', default: '' },
	},
	edit: OldMatches,
	save: () => null,
} );
