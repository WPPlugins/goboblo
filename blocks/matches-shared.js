/**
 * Shared editor parts for the match blocks (W2): the match list for the pickers (from the
 * plugin's own editor-only REST route), the language choice and the "not connected" box.
 * The venue list and the "Look" panel are the events blocks' own (../shared).
 *
 * Written without JSX on purpose (WordPress 6.3 support, see booking/index.js).
 */
import { createElement as el, useEffect, useState } from '@wordpress/element';
import { Button, Placeholder, SelectControl } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

/** Upcoming matches of a venue, for the pickers: [ { value: id, label } ]. */
export function useMatches( venue ) {
	const [ state, setState ] = useState( { loading: true, list: [] } );
	useEffect( () => {
		let live = true;
		setState( { loading: true, list: [] } );
		apiFetch( {
			path: '/goboblo/v1/matches?venue=' + encodeURIComponent( venue || '' ),
		} )
			.then( ( list ) => {
				if ( live ) {
					setState( { loading: false, list: Array.isArray( list ) ? list : [] } );
				}
			} )
			.catch( () => {
				if ( live ) {
					setState( { loading: false, list: [] } );
				}
			} );
		return () => {
			live = false;
		};
	}, [ venue ] );
	return state;
}

/** No venue connected yet: what to do first. */
export function MatchesNotConnected( { blockProps, settingsUrl, label, icon } ) {
	return el(
		'div',
		blockProps,
		el(
			Placeholder,
			{
				icon,
				label,
				className: 'goboblo-editor-placeholder',
				instructions: settingsUrl
					? __( 'Connect your venue first, and your matches show up here.', 'goboblo' )
					: __(
							'Ask the person who runs this site to connect your Goboblo venue under Goboblo in the WordPress admin.',
							'goboblo'
					  ),
			},
			settingsUrl
				? el( Button, { variant: 'primary', href: settingsUrl }, __( 'Connect your venue', 'goboblo' ) )
				: null
		)
	);
}

/** Language names in their own language, as in Goboblo (no flags). */
const LANG_NAMES = {
	sv: 'Svenska',
	en: 'English',
	no: 'Norsk',
	da: 'Dansk',
	de: 'Deutsch',
};

/** The box's language: the page's (automatic), or one of Goboblo's languages. */
export function MatchLanguageControl( { attributes, setAttributes } ) {
	return el( SelectControl, {
		label: __( 'Language', 'goboblo' ),
		value: attributes.lang || '',
		options: [ { value: '', label: __( 'Same as the page (automatic)', 'goboblo' ) } ].concat(
			Object.keys( LANG_NAMES ).map( ( k ) => ( { value: k, label: LANG_NAMES[ k ] } ) )
		),
		help: __( 'Buttons, dates and the booking box that Book opens use this language.', 'goboblo' ),
		onChange: ( lang ) => setAttributes( { lang } ),
		__next40pxDefaultSize: true,
		__nextHasNoMarginBottom: true,
	} );
}

/** The match picker of the featured match and the countdown: automatic, or one match. */
export function MatchPicker( { attributes, setAttributes, auto } ) {
	const matches = useMatches( attributes.venue );
	const options = [ { value: 'auto', label: auto } ].concat( matches.list );
	if ( attributes.match && ! options.some( ( o ) => o.value === attributes.match ) ) {
		options.push( { value: attributes.match, label: attributes.match } );
	}
	return el( SelectControl, {
		label: __( 'Match', 'goboblo' ),
		value: attributes.match || 'auto',
		options,
		help: matches.loading ? __( 'Loading your matches…', 'goboblo' ) : '',
		onChange: ( match ) => setAttributes( { match } ),
		__next40pxDefaultSize: true,
		__nextHasNoMarginBottom: true,
	} );
}

export const gap = () => el( 'div', { style: { height: 16 } } );
