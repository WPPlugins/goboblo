/**
 * Shared editor parts for W9's blocks (hours and address, the menu, the table button): the
 * "not connected" box with the block's own words, the language choice and the heading level.
 * The venue list and the "Look" panel are the events blocks' own (../shared).
 *
 * Written without JSX on purpose (WordPress 6.3 support, see booking/index.js).
 */
import { createElement as el } from '@wordpress/element';
import { Button, Placeholder, SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/** No venue connected yet: what to do first (the block's own sentence). */
export function VenueNotConnected( { blockProps, settingsUrl, label, icon, text } ) {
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
					? text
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
export function VenueLanguageControl( { attributes, setAttributes, help } ) {
	return el( SelectControl, {
		label: __( 'Language', 'goboblo' ),
		value: attributes.lang || '',
		options: [ { value: '', label: __( 'Same as the page (automatic)', 'goboblo' ) } ].concat(
			Object.keys( LANG_NAMES ).map( ( k ) => ( { value: k, label: LANG_NAMES[ k ] } ) )
		),
		help,
		onChange: ( lang ) => setAttributes( { lang } ),
		__next40pxDefaultSize: true,
		__nextHasNoMarginBottom: true,
	} );
}

/** The level of the box's headings: on its own (H2) or under a heading of its own (H3). */
export function LevelControl( { attributes, setAttributes } ) {
	return el( SelectControl, {
		label: __( 'Heading level', 'goboblo' ),
		value: attributes.level || 'h2',
		options: [
			{ value: 'h2', label: __( 'H2: the box stands on its own', 'goboblo' ) },
			{ value: 'h3', label: __( 'H3: the box is under a heading of its own', 'goboblo' ) },
		],
		onChange: ( level ) => setAttributes( { level } ),
		__next40pxDefaultSize: true,
		__nextHasNoMarginBottom: true,
	} );
}

export const gap = () => el( 'div', { style: { height: 16 } } );
