/**
 * Goboblo calendar (WordPress v2): switches the day in the browser. The server has drawn every day
 * of the window (Goboblo_Render_Calendar), so nothing is fetched when a day changes.
 *
 * - The day buttons are tabs (WAI-ARIA tabs, automatic activation): a click, or the arrow keys,
 *   Home and End when a day has focus, shows that day's panel. One tab stop: the chosen day.
 * - The empty day's "See tomorrow" (a link to that day's panel) shows that day and moves focus to it.
 * - The chosen day is kept in the address (#<panel id>, with history.replaceState: no new history
 *   entry, no jump), so a day can be shared; a page opened with such an address shows that day.
 * - The arrows beside the strip scroll it by its width; each is disabled at its end.
 * - A page cached across midnight: the days that are over leave the strip (and can't be chosen),
 *   every word that depends on the day ("Today", "Tomorrow", "See tomorrow", the empty day's
 *   sentence) is set again from its data-gb-day and its three words (data-gb-t, data-gb-m,
 *   data-gb-o), and the filter's numbers count only the days left (data-gb-by).
 * - Without JavaScript the strip is not shown and every day stands as a list (the CSS).
 */
( function () {
	'use strict';

	/** Today (YYYY-MM-DD) in a time zone, from the browser's clock. '' when it can't be told. */
	function todayIn( tz ) {
		try {
			var parts = new Intl.DateTimeFormat( 'en-US', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit' } ).formatToParts( new Date() );
			var p = {};
			for ( var i = 0; i < parts.length; i++ ) {
				p[ parts[ i ].type ] = parts[ i ].value;
			}
			return p.year && p.month && p.day ? p.year + '-' + p.month + '-' + p.day : '';
		} catch ( e ) {
			return '';
		}
	}

	/** Whole days from one date to another. */
	function diff( from, to ) {
		return Math.round( ( Date.parse( to + 'T12:00:00Z' ) - Date.parse( from + 'T12:00:00Z' ) ) / 864e5 );
	}

	function setup( cal ) {
		var id = cal.getAttribute( 'data-gb-cal' );
		var strip = cal.querySelector( '.gb-cal__days' );
		if ( ! id || ! strip || cal.getAttribute( 'data-gb-ready' ) ) {
			return;
		}
		cal.setAttribute( 'data-gb-ready', '1' );
		var prev = cal.querySelector( '.gb-cal__nav--prev' );
		var next = cal.querySelector( '.gb-cal__nav--next' );

		function tabs() {
			var all = strip.querySelectorAll( '[role="tab"]' );
			var out = [];
			for ( var i = 0; i < all.length; i++ ) {
				if ( ! all[ i ].hidden ) {
					out.push( all[ i ] );
				}
			}
			return out;
		}
		function panelOf( tab ) {
			return document.getElementById( tab.getAttribute( 'aria-controls' ) );
		}
		function tabFor( date ) {
			var list = tabs();
			for ( var i = 0; i < list.length; i++ ) {
				if ( list[ i ].getAttribute( 'data-gb-date' ) === date ) {
					return list[ i ];
				}
			}
			return null;
		}

		/** Keeps a tab in view inside the strip, without scrolling the page. */
		function reveal( tab ) {
			var left = tab.offsetLeft - strip.offsetLeft;
			if ( left < strip.scrollLeft ) {
				strip.scrollLeft = left;
			} else if ( left + tab.offsetWidth > strip.scrollLeft + strip.clientWidth ) {
				strip.scrollLeft = left + tab.offsetWidth - strip.clientWidth;
			}
		}

		function arrows() {
			if ( prev ) {
				prev.disabled = strip.scrollLeft <= 1;
			}
			if ( next ) {
				next.disabled = strip.scrollLeft + strip.clientWidth >= strip.scrollWidth - 1;
			}
		}

		/**
		 * Shows a day. focus: move focus to the tab; keep: write the day in the address.
		 */
		function choose( tab, focus, keep ) {
			if ( ! tab ) {
				return;
			}
			var list = tabs();
			for ( var i = 0; i < list.length; i++ ) {
				var on = list[ i ] === tab;
				list[ i ].setAttribute( 'aria-selected', on ? 'true' : 'false' );
				if ( on ) {
					list[ i ].removeAttribute( 'tabindex' );
				} else {
					list[ i ].setAttribute( 'tabindex', '-1' );
				}
				var panel = panelOf( list[ i ] );
				if ( panel ) {
					panel.hidden = ! on;
				}
			}
			reveal( tab );
			arrows();
			if ( focus ) {
				tab.focus();
			}
			if ( keep && window.history && history.replaceState ) {
				try {
					history.replaceState( history.state, '', '#' + tab.getAttribute( 'aria-controls' ) );
				} catch ( e ) {}
			}
		}

		/** The day for an address (#gb-cal-1-2026-11-19), or null. */
		function fromHash() {
			var h = window.location.hash ? decodeURIComponent( window.location.hash.slice( 1 ) ) : '';
			if ( 0 !== h.indexOf( id + '-' ) ) {
				return null;
			}
			return tabFor( h.slice( id.length + 1 ) );
		}

		/** A page cached across midnight: drop the days that are over and set the day words again. */
		function catchUp() {
			var server = cal.getAttribute( 'data-gb-today' );
			var today = todayIn( cal.getAttribute( 'data-gb-tz' ) || 'UTC' );
			if ( ! today || ! server || today <= server ) {
				return;
			}
			var all = strip.querySelectorAll( '[role="tab"]' );
			for ( var i = 0; i < all.length; i++ ) {
				var date = all[ i ].getAttribute( 'data-gb-date' );
				if ( date < today ) {
					all[ i ].hidden = true;
					all[ i ].setAttribute( 'aria-selected', 'false' );
					all[ i ].setAttribute( 'tabindex', '-1' );
					var panel = panelOf( all[ i ] );
					if ( panel ) {
						panel.hidden = true;
						panel.setAttribute( 'data-gb-over', '1' );
					}
				}
				all[ i ].classList.toggle( 'is-today', date === today );
			}
			var words = cal.querySelectorAll( '[data-gb-day]' );
			for ( var j = 0; j < words.length; j++ ) {
				var d = diff( today, words[ j ].getAttribute( 'data-gb-day' ) );
				var text = words[ j ].getAttribute( 0 === d ? 'data-gb-t' : 1 === d ? 'data-gb-m' : 'data-gb-o' ) || '';
				words[ j ].textContent = text;
				words[ j ].hidden = '' === text;
			}
			cal.setAttribute( 'data-gb-today', today );
			// The filter's numbers ("All 20"): only the days left (each number has its days, date:rows).
			var box = document.getElementById( id );
			var counts = box ? box.querySelectorAll( '.gb-cal__filter [data-gb-by]' ) : [];
			for ( var c = 0; c < counts.length; c++ ) {
				var by = counts[ c ].getAttribute( 'data-gb-by' ).split( ',' );
				var left = 0;
				for ( var b = 0; b < by.length; b++ ) {
					var at = by[ b ].indexOf( ':' );
					if ( at > 0 && by[ b ].slice( 0, at ) >= today ) {
						left += parseInt( by[ b ].slice( at + 1 ), 10 ) || 0;
					}
				}
				counts[ c ].textContent = String( left );
			}
			var chosen = strip.querySelector( '[role="tab"][aria-selected="true"]:not([hidden])' );
			if ( ! chosen ) {
				var list = tabs();
				var pick = tabFor( today );
				if ( ! pick || '0' === pick.getAttribute( 'data-gb-n' ) ) {
					pick = null;
					for ( var k = 0; k < list.length; k++ ) {
						if ( '0' !== list[ k ].getAttribute( 'data-gb-n' ) ) {
							pick = list[ k ];
							break;
						}
					}
				}
				choose( pick || list[ 0 ], false, false );
			}
		}

		catchUp();
		var start = fromHash();
		if ( start ) {
			choose( start, false, false );
			cal.scrollIntoView( { block: 'start' } );
		} else {
			var sel = strip.querySelector( '[role="tab"][aria-selected="true"]' );
			if ( sel ) {
				reveal( sel );
			}
			arrows();
		}

		strip.addEventListener( 'click', function ( e ) {
			var tab = e.target.closest ? e.target.closest( '[role="tab"]' ) : null;
			// A day that is over (hidden after midnight) is never chosen: it has no panel to show.
			if ( tab && strip.contains( tab ) && ! tab.hidden ) {
				choose( tab, false, true );
			}
		} );
		strip.addEventListener( 'keydown', function ( e ) {
			var list = tabs();
			var at = list.indexOf( document.activeElement );
			if ( at < 0 ) {
				return;
			}
			var to = -1;
			if ( 'ArrowRight' === e.key || 'Right' === e.key ) {
				to = ( at + 1 ) % list.length;
			} else if ( 'ArrowLeft' === e.key || 'Left' === e.key ) {
				to = ( at - 1 + list.length ) % list.length;
			} else if ( 'Home' === e.key ) {
				to = 0;
			} else if ( 'End' === e.key ) {
				to = list.length - 1;
			}
			if ( to >= 0 ) {
				e.preventDefault();
				choose( list[ to ], true, true );
			}
		} );
		strip.addEventListener( 'scroll', arrows, { passive: true } );
		cal.addEventListener( 'click', function ( e ) {
			var go = e.target.closest ? e.target.closest( '[data-gb-goto]' ) : null;
			if ( go && cal.contains( go ) ) {
				var tab = tabFor( go.getAttribute( 'data-gb-goto' ) );
				if ( tab ) {
					e.preventDefault();
					choose( tab, true, true );
				}
				return;
			}
			var nav = e.target.closest ? e.target.closest( '.gb-cal__nav' ) : null;
			if ( nav && cal.contains( nav ) ) {
				var by = ( nav === next ? 1 : -1 ) * Math.max( 1, strip.clientWidth - 48 );
				strip.scrollLeft = strip.scrollLeft + by;
				arrows();
			}
		} );
		window.addEventListener( 'hashchange', function () {
			var tab = fromHash();
			if ( tab ) {
				choose( tab, false, false );
			}
		} );
		if ( window.ResizeObserver ) {
			new window.ResizeObserver( arrows ).observe( strip );
		}
	}

	function init() {
		var all = document.querySelectorAll( '[data-gb-cal]' );
		for ( var i = 0; i < all.length; i++ ) {
			setup( all[ i ] );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
