/**
 * Goboblo countdown (W2): makes the kickoff countdowns the server drew tick.
 *
 * - Each box has data-gb-kickoff="<UTC time>" (goboblo/next-match, goboblo/featured-match,
 *   goboblo/countdown). The server writes the kickoff as text and a hidden clock; this
 *   script shows the clock and counts down days, hours, minutes and seconds.
 * - prefers-reduced-motion: a still view, without seconds (it changes once a minute).
 * - Read aloud only once: when the time left passes 5 minutes, the empty aria-live line
 *   gets "Kickoff in 5 minutes" (data-gb-soon). Never every second (WEBBPLATTFORM-PLAN §7).
 *   Once per kickoff and page: with several boxes for the same match (next match, countdown,
 *   featured match), only the first box's line is filled (W2 tester, BÖR-1).
 * - At kickoff: "On now", and the clock is hidden.
 * - Without this script the box still shows the kickoff time.
 */
( function () {
	'use strict';

	var SOON = 5 * 60 * 1000;
	var boxes = [];
	// The kickoffs already read aloud on this page (kickoff time → true).
	var said = {};

	function still() {
		try {
			return !! ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
		} catch ( e ) {
			return false;
		}
	}

	function setup( el ) {
		if ( el.getAttribute( 'data-gb-ticking' ) ) {
			return null;
		}
		var at = Date.parse( el.getAttribute( 'data-gb-kickoff' ) || '' );
		if ( isNaN( at ) ) {
			return null;
		}
		el.setAttribute( 'data-gb-ticking', '1' );
		return {
			el: el,
			at: at,
			label: el.querySelector( '.gb-match-countdown__label' ),
			clock: el.querySelector( '.gb-match-countdown__clock' ),
			live: el.querySelector( '.gb-match-countdown__live' ),
			say: el.querySelector( '[aria-live]' ),
			last: null,
			done: false,
		};
	}

	function put( box, unit, n, hide ) {
		var num = box.el.querySelector( '[data-gb-n="' + unit + '"]' );
		var word = box.el.querySelector( '[data-gb-u="' + unit + '"]' );
		if ( num && num.textContent !== String( n ) ) {
			num.textContent = String( n );
		}
		if ( word ) {
			var w = word.getAttribute( 1 === n ? 'data-gb-one' : 'data-gb-many' ) || '';
			if ( word.textContent !== w ) {
				word.textContent = w;
			}
		}
		if ( num && num.parentNode ) {
			num.parentNode.hidden = !! hide;
		}
	}

	function draw( box, now, quiet ) {
		var left = box.at - now;
		if ( left <= 0 ) {
			if ( ! box.done ) {
				box.done = true;
				if ( box.clock ) {
					box.clock.hidden = true;
				}
				if ( box.label ) {
					box.label.hidden = true;
				}
				if ( box.live ) {
					box.live.hidden = false;
				}
				box.el.className += ' is-live';
			}
			return;
		}
		if ( box.label && box.label.getAttribute( 'data-gb-in' ) && box.label.textContent !== box.label.getAttribute( 'data-gb-in' ) ) {
			box.label.textContent = box.label.getAttribute( 'data-gb-in' );
		}
		if ( box.clock && box.clock.hidden ) {
			box.clock.hidden = false;
		}
		// Once, as the time left passes 5 minutes (not on load, not every second).
		if ( box.say && null !== box.last && box.last > SOON && left <= SOON && ! said[ box.at ] ) {
			said[ box.at ] = true;
			box.say.textContent = box.say.getAttribute( 'data-gb-soon' ) || '';
		}
		box.last = left;
		var s = Math.floor( left / 1000 );
		put( box, 'd', Math.floor( s / 86400 ), false );
		put( box, 'h', Math.floor( ( s % 86400 ) / 3600 ), false );
		put( box, 'm', Math.floor( ( s % 3600 ) / 60 ), false );
		put( box, 's', quiet ? 0 : s % 60, quiet );
	}

	function tick() {
		var now = Date.now();
		var quiet = still();
		for ( var i = 0; i < boxes.length; i++ ) {
			draw( boxes[ i ], now, quiet );
		}
	}

	function start() {
		var found = document.querySelectorAll( '[data-gb-kickoff]' );
		for ( var i = 0; i < found.length; i++ ) {
			var box = setup( found[ i ] );
			if ( box ) {
				boxes.push( box );
			}
		}
		if ( boxes.length ) {
			tick();
			window.setInterval( tick, 1000 );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
