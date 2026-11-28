/**
 * Shared editor parts for the events blocks: the venue list, the events list
 * (from the plugin's own editor-only REST route) and the "Look" panel.
 *
 * Written without JSX on purpose (WordPress 6.3 support, see booking/index.js).
 */
import { createElement as el, useEffect, useState } from '@wordpress/element';
import { InspectorControls } from '@wordpress/block-editor';
import {
	BaseControl,
	Button,
	ColorPalette,
	PanelBody,
	Placeholder,
	RangeControl,
	SelectControl,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';

export function editorData() {
	const d = window.gobobloEditor || {};
	return {
		venues: Array.isArray( d.venues ) ? d.venues : [],
		defaultVenue: d.defaultVenue || '',
		settingsUrl: d.settingsUrl || '',
	};
}

/** The venue choice ("Default venue (name)" + every connected venue). */
export function venueOptions( venues, defaultVenue, current ) {
	const fallback =
		venues.find( ( v ) => v.key === defaultVenue ) || venues[ 0 ];
	const options = [
		{
			value: '',
			/* translators: %s: venue name. */
			label: sprintf( __( 'Default venue (%s)', 'goboblo' ), fallback ? fallback.name : '' ),
		},
	].concat( venues.map( ( v ) => ( { value: v.key, label: v.name } ) ) );
	if ( current && ! venues.some( ( v ) => v.key === current ) ) {
		options.push( {
			value: current,
			/* translators: %s: venue key. */
			label: sprintf( __( 'Not connected (%s)', 'goboblo' ), current ),
		} );
	}
	return options;
}

/** Upcoming events of a venue, for the pickers: [ { value: slug, label } ]. */
export function useEvents( venue ) {
	const [ state, setState ] = useState( { loading: true, list: [] } );
	useEffect( () => {
		let live = true;
		setState( { loading: true, list: [] } );
		apiFetch( {
			path: '/goboblo/v1/events?venue=' + encodeURIComponent( venue || '' ),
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

export function NotConnected( { blockProps, settingsUrl, label, icon } ) {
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
					? __( 'Connect your venue first, and your events show up here.', 'goboblo' )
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

/**
 * The box's language: the page's (automatic), or one of Goboblo's languages. The
 * box's buttons, dates and amounts, and the booking box that Book opens, follow it.
 */
export function LanguageControl( { attributes, setAttributes } ) {
	return el( SelectControl, {
		label: __( 'Language', 'goboblo' ),
		value: attributes.lang || '',
		options: [ { value: '', label: __( 'Same as the page (automatic)', 'goboblo' ) } ].concat(
			Object.keys( LANG_NAMES ).map( ( k ) => ( { value: k, label: LANG_NAMES[ k ] } ) )
		),
		help: __(
			'Buttons, dates and the booking box that Book opens use this language. Your own event texts stay as you wrote them.',
			'goboblo'
		),
		onChange: ( lang ) => setAttributes( { lang } ),
		__next40pxDefaultSize: true,
		__nextHasNoMarginBottom: true,
	} );
}

/** Colors and fonts: the site's look or Goboblo's. */
export function LookControl( { attributes, setAttributes } ) {
	return el( SelectControl, {
		label: __( 'Colors and fonts', 'goboblo' ),
		value: attributes.look,
		options: [
			{ value: 'inherit', label: __( 'Same as my site', 'goboblo' ) },
			{ value: 'goboblo', label: __( 'Same as my Goboblo booking box', 'goboblo' ) },
		],
		onChange: ( look ) => setAttributes( { look } ),
		__next40pxDefaultSize: true,
		__nextHasNoMarginBottom: true,
	} );
}

/** The button color: the site's own colors as ready-made choices (and any color with the picker). */
export function AccentControl( { attributes, setAttributes } ) {
	const colors = useSelect(
		( select ) => ( select( 'core/block-editor' ).getSettings() || {} ).colors || [],
		[]
	);
	return el(
		BaseControl,
		{
			id: 'goboblo-accent',
			label: __( 'Button color', 'goboblo' ),
			help: __( 'Empty = the color from Goboblo.', 'goboblo' ),
			__nextHasNoMarginBottom: true,
		},
		el( ColorPalette, {
			colors,
			value: attributes.accent || undefined,
			onChange: ( accent ) => setAttributes( { accent: accent || '' } ),
			clearable: true,
		} )
	);
}

/** The corner radius (empty = Goboblo's). */
export function RadiusControl( { attributes, setAttributes } ) {
	return el( RangeControl, {
		label: __( 'Corner radius', 'goboblo' ),
		value: attributes.radius === '' ? undefined : Number( attributes.radius ),
		min: 0,
		max: 40,
		allowReset: true,
		help: __( 'Empty = the radius from Goboblo.', 'goboblo' ),
		onChange: ( v ) =>
			setAttributes( { radius: v === undefined || v === null ? '' : String( v ) } ),
		__next40pxDefaultSize: true,
		__nextHasNoMarginBottom: true,
	} );
}

/** The "Look" panel: the site's look or Goboblo's, accent and corner radius. */
export function LookPanel( { attributes, setAttributes } ) {
	return el(
		PanelBody,
		{ title: __( 'Look', 'goboblo' ), initialOpen: false },
		el( LookControl, { attributes, setAttributes } ),
		el( 'div', { style: { height: 16 } } ),
		el( AccentControl, { attributes, setAttributes } ),
		el( 'div', { style: { height: 16 } } ),
		el( RadiusControl, { attributes, setAttributes } )
	);
}

export { InspectorControls };
