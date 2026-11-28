/**
 * Editor for goboblo/booking.
 *
 * The preview is a real server render (ServerSideRender), so what you see in the
 * editor is what the guest sees. Settings: venue, language, campaign name.
 *
 * Written without JSX on purpose: with JSX, @wordpress/scripts imports
 * react/jsx-runtime, and that script only exists from WordPress 6.6. The plugin
 * supports WordPress 6.3+.
 */
import { registerBlockType } from '@wordpress/blocks';
import { createElement as el, Fragment } from '@wordpress/element';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	Button,
	PanelBody,
	Placeholder,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __, sprintf } from '@wordpress/i18n';
import metadata from './block.json';
import './editor.css';

/** Language names in their own language (no flags), as in Goboblo. */
const LANG_NAMES = {
	sv: 'Svenska',
	en: 'English',
	no: 'Norsk',
	da: 'Dansk',
	de: 'Deutsch',
};

function editorData() {
	const d = window.gobobloEditor || {};
	return {
		venues: Array.isArray( d.venues ) ? d.venues : [],
		defaultVenue: d.defaultVenue || '',
		settingsUrl: d.settingsUrl || '',
	};
}

function langName( lang ) {
	return LANG_NAMES[ lang ] || __( "The guest's own language", 'goboblo' );
}

function NotConnected( { blockProps, settingsUrl } ) {
	return el(
		'div',
		blockProps,
		el(
			Placeholder,
			{
				icon: 'calendar-alt',
				label: __( 'Goboblo booking', 'goboblo' ),
				className: 'goboblo-editor-placeholder',
				instructions: settingsUrl
					? __(
							'Connect your venue first, and your booking box shows up here.',
							'goboblo'
					  )
					: __(
							'Ask the person who runs this site to connect your Goboblo venue under Goboblo in the WordPress admin.',
							'goboblo'
					  ),
			},
			settingsUrl
				? el(
						Button,
						{ variant: 'primary', href: settingsUrl },
						__( 'Connect your venue', 'goboblo' )
				  )
				: null
		)
	);
}

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps();
	const { venues, defaultVenue, settingsUrl } = editorData();

	if ( ! venues.length ) {
		return el( NotConnected, { blockProps, settingsUrl } );
	}

	const fallback =
		venues.find( ( v ) => v.key === defaultVenue ) || venues[ 0 ];
	const current =
		venues.find( ( v ) => v.key === ( attributes.venue || defaultVenue ) ) ||
		null;

	const venueOptions = [
		{
			value: '',
			/* translators: %s: venue name. */
			label: sprintf( __( 'Default venue (%s)', 'goboblo' ), fallback.name ),
		},
	].concat( venues.map( ( v ) => ( { value: v.key, label: v.name } ) ) );
	if (
		attributes.venue &&
		! venues.some( ( v ) => v.key === attributes.venue )
	) {
		// A venue that was removed from the site: keep it visible so the choice isn't hidden.
		venueOptions.push( {
			value: attributes.venue,
			/* translators: %s: venue key. */
			label: sprintf( __( 'Not connected (%s)', 'goboblo' ), attributes.venue ),
		} );
	}

	const langOptions = [
		{
			value: '',
			/* translators: %s: language name, e.g. English. */
			label: sprintf(
				__( 'Venue language (%s)', 'goboblo' ),
				langName( current ? current.widgetLang : 'auto' )
			),
		},
		{ value: 'auto', label: __( "The guest's own language", 'goboblo' ) },
	].concat(
		Object.keys( LANG_NAMES ).map( ( k ) => ( {
			value: k,
			label: LANG_NAMES[ k ],
		} ) )
	);

	return el(
		Fragment,
		null,
		el(
			InspectorControls,
			null,
			el(
				PanelBody,
				{ title: __( 'Booking box', 'goboblo' ) },
				el( SelectControl, {
					label: __( 'Venue', 'goboblo' ),
					value: attributes.venue,
					options: venueOptions,
					onChange: ( value ) => setAttributes( { venue: value } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				el( 'div', { style: { height: 16 } } ),
				el( SelectControl, {
					label: __( 'Language', 'goboblo' ),
					value: attributes.lang,
					options: langOptions,
					help: __(
						'The language the booking box opens in. The venue language is copied from Goboblo when the venue is added.',
						'goboblo'
					),
					onChange: ( value ) => setAttributes( { lang: value } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} ),
				el( 'div', { style: { height: 16 } } ),
				el( TextControl, {
					label: __( 'Campaign name (optional)', 'goboblo' ),
					value: attributes.campaign,
					maxLength: 60,
					help: __(
						"Give it a name and you'll see in Goboblo which page the booking came from.",
						'goboblo'
					),
					onChange: ( value ) => setAttributes( { campaign: value } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} )
			)
		),
		el(
			'div',
			blockProps,
			el( ServerSideRender, {
				block: metadata.name,
				attributes: {
					venue: attributes.venue,
					lang: attributes.lang,
					campaign: attributes.campaign,
				},
			} )
		)
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => null,
} );
