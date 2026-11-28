/**
 * Goboblo booking box: lets the frame grow and shrink with its content.
 *
 * The booking box posts { type: "gbw:height", height } and
 * { type: "goboblo:height", height } to the page (both, always). We accept them
 * only from https://book.goboblo.com, and only resize the Goboblo frame whose
 * window sent the message (contentWindow === e.source). Nothing else on the page
 * is touched. Before the first message, and without JavaScript, the frame keeps
 * its starting height of 660 px.
 *
 * Loaded only on pages that show a Goboblo box.
 */
( function () {
	'use strict';

	var ORIGIN = 'https://book.goboblo.com';
	var TYPES = { 'gbw:height': true, 'goboblo:height': true };

	if ( window.gobobloFrameReady ) {
		return;
	}
	window.gobobloFrameReady = true;

	window.addEventListener( 'message', function ( e ) {
		if ( e.origin !== ORIGIN ) {
			return;
		}
		var data = e.data;
		if (
			! data ||
			typeof data !== 'object' ||
			! Object.prototype.hasOwnProperty.call( TYPES, data.type )
		) {
			return;
		}
		var height = Number( data.height );
		if ( ! ( height > 0 ) || ! isFinite( height ) ) {
			return;
		}
		var frames = document.querySelectorAll( 'iframe.goboblo-frame' );
		for ( var i = 0; i < frames.length; i++ ) {
			if ( frames[ i ].contentWindow === e.source ) {
				frames[ i ].style.height = Math.ceil( height ) + 'px';
			}
		}
	} );
} )();
