<?php
/**
 * HTML for the calendar of matches and events (`goboblo/calendar`, `[goboblo type="calendar"]`,
 * the Elementor widget goboblo-calendar; WordPress v2). Called only through Goboblo_Render (the one
 * renderer), so block, shortcode, widget and the editor's preview give the same HTML. The data is
 * Goboblo_Calendar's, worked out once.
 *
 * - The server draws every day of the window: a strip of day buttons (real tabs: role="tablist",
 *   role="tab" with aria-selected and aria-controls, one tab stop) and one panel per day
 *   (role="tabpanel"), the open day shown and the others hidden. assets/goboblo-calendar.js
 *   switches days in the browser, with no request: click, the arrow keys, Home and End, the empty
 *   day's "See tomorrow", and the day in the address (#<panel id>, so a day can be shared).
 * - Without JavaScript the strip is not shown and every day stands as a list under its heading
 *   (assets/goboblo-calendar.css, @media (scripting: none)); the empty day's "See tomorrow" is a
 *   link to that day's heading.
 * - A row is one match or one date of an event, in the same form: the time, the name (the event's
 *   links to its own page), the league or kind and the facts, the status and a button that follows
 *   the status: filled for what can be booked, outlined for the waitlist, nothing when full or sold
 *   out. The buttons are the match and event boxes' own (the same links, words and data-* for the
 *   embed loader).
 * - An empty day says so ("No matches or events today."), names the next thing with its day and
 *   time, offers to go there, and offers the plain table booking.
 * - A page cached across midnight stays right: the script drops the days that are over and moves
 *   "Today" and "Tomorrow" (every such word carries its day and the words for it, data-gb-day).
 * - No JSON-LD (seo-master M1, 2026-11-17): Google wants event markup only on a page about one
 *   event, never per row of a list. An event's markup is on its own page (Goboblo_Seo).
 * - Links to book.goboblo.com have rel="nofollow" (the booking box is noindex; seo-master M3).
 * - A window with nothing in it draws nothing for guests (a note in the editor's preview), as the
 *   match boxes did; Goboblo down without a saved answer, or a closed venue: the plain "Book a table".
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Calendar HTML.
 */
class Goboblo_Render_Calendar {

	/** Box counter, for unique ids on the page. */
	private static $count = 0;

	/**
	 * Forget the box counter (a new page; the tests).
	 */
	public static function reset() {
		self::$count = 0;
		Goboblo_Calendar::reset();
	}

	/**
	 * Draws the calendar (inside Goboblo_I18n::draw(): every text in the box's language).
	 *
	 * @param string $key  Venue key.
	 * @param array  $args Clean args (Goboblo_Calendar::args()) + box + block.
	 * @return string
	 */
	public static function draw( $key, array $args ) {
		$data  = Goboblo_Calendar::build( $key, $args, isset( $args['box'] ) ? $args['box'] : null, Goboblo_Calendar::current_filter() );
		$venue = $data['venue'];
		$note = 'matches' === $args['show'] ? 'goboblo_no_matches' : 'goboblo_empty_calendar';
		if ( ! $data['ok'] || $venue['closed'] ) {
			if ( 'matches' !== $args['show'] ) {
				return Goboblo_Render_Events::fallback( $key, $args, 'calendar' );
			}
			// Only matches (the old matches list too): nothing, as the match boxes always did (W2); with
			// the empty text switched on, the empty days, but never for a closed venue (no bookings).
			if ( ! $args['show_empty'] || $venue['closed'] ) {
				return Goboblo_Render_Matches::previewing() ? Goboblo_Render::note_for_editors( $note ) : '';
			}
		}
		if ( 0 === $data['counts']['all'] && ! $args['show_empty'] ) {
			// Nothing in the whole window: nothing for guests (a section of the sports bar page is then
			// hidden), a note in the editor's preview. Only the old matches list with its empty text
			// switched on draws the empty days.
			return Goboblo_Render_Matches::previewing() ? Goboblo_Render::note_for_editors( $note ) : '';
		}
		Goboblo_Assets::enqueue_calendar();
		Goboblo_Calendar::drew( $key, $data['end'] );

		$id   = 'gb-cal-' . ( ++self::$count );
		$look = Goboblo_Render_Events::look( $args, $venue, 'calendar' );
		$html = Goboblo_Render_Events::open( $args, $look, $id );
		if ( $data['filters'] ) {
			$html .= self::filters( $data, $id );
		}
		$days  = array_keys( $data['days'] );
		$today = $venue['today'];
		$html .= '<div class="gb-cal" data-gb-cal="' . esc_attr( $id ) . '" data-gb-today="' . esc_attr( $today ) . '" data-gb-tz="' . esc_attr( $venue['timezone'] ) . '">'
			. '<div class="gb-cal__bar">'
			. '<button type="button" class="gb-cal__nav gb-cal__nav--prev" aria-controls="' . esc_attr( $id ) . '-days" aria-label="' . esc_attr__( 'Earlier days', 'goboblo' ) . '"><span aria-hidden="true">‹</span></button>'
			. '<div class="gb-cal__days" id="' . esc_attr( $id ) . '-days" role="tablist" aria-label="' . esc_attr__( 'Choose a day', 'goboblo' ) . '">';
		foreach ( $data['days'] as $date => $rows ) {
			$html .= self::tab( $id, $date, $rows, $venue, $date === $data['open'] );
		}
		$html .= '</div>'
			. '<button type="button" class="gb-cal__nav gb-cal__nav--next" aria-controls="' . esc_attr( $id ) . '-days" aria-label="' . esc_attr__( 'Later days', 'goboblo' ) . '"><span aria-hidden="true">›</span></button>';
		if ( '' === $args['to'] ) {
			/* translators: %d: weeks the calendar shows (1, 2 or 4). */
			$html .= '<p class="gb-cal__ahead">' . esc_html( sprintf( _n( '%d week ahead', '%d weeks ahead', $args['weeks'], 'goboblo' ), $args['weeks'] ) ) . '</p>';
		}
		$html .= '</div>';
		foreach ( $data['days'] as $date => $rows ) {
			$html .= self::panel( $key, $id, $date, $rows, $data, $args );
		}
		$html .= '</div>' . Goboblo_Render_Events::credit();
		return $html . '</div>';
	}

	/**
	 * The filter: All, Matches, Events, with how many of each the window has. Links back to the
	 * box, so it works without JavaScript (?gb_show=…).
	 *
	 * @param array  $data Goboblo_Calendar::build().
	 * @param string $id   Box id.
	 * @return string
	 */
	private static function filters( array $data, $id ) {
		$base  = remove_query_arg( Goboblo_Calendar::SHOW_VAR, Goboblo_Render_Events::base_url() );
		$chips = array(
			''        => array( __( 'All', 'goboblo' ), $data['counts']['all'] ),
			'matches' => array( _x( 'Matches', 'calendar filter', 'goboblo' ), $data['counts']['matches'] ),
			'events'  => array( _x( 'Events', 'calendar filter', 'goboblo' ), $data['counts']['events'] ),
		);
		$html  = '<nav class="gb-ev-filters gb-cal__filter" aria-label="' . esc_attr_x( 'Show', 'calendar filter', 'goboblo' ) . '"><ul class="gb-ev-chips">';
		foreach ( $chips as $value => $chip ) {
			$url = ( '' === $value ? $base : add_query_arg( Goboblo_Calendar::SHOW_VAR, $value, $base ) ) . '#' . $id;
			// The number day by day (date:rows), so that a page cached across midnight counts only the days left.
			$by = array();
			foreach ( $data['by'][ '' === $value ? 'all' : $value ] as $date => $n ) {
				$by[] = $date . ':' . (int) $n;
			}
			$html .= '<li><a class="gb-ev-chip" href="' . esc_url( $url ) . '" data-gb-show="' . esc_attr( '' === $value ? 'all' : $value ) . '"' . ( $data['filter'] === $value ? ' aria-current="page"' : '' ) . '>'
				. esc_html( $chip[0] ) . ' <span class="gb-ev-count" data-gb-by="' . esc_attr( implode( ',', $by ) ) . '">' . (int) $chip[1] . '</span></a></li>';
		}
		return $html . '</ul></nav>';
	}

	/**
	 * A word that depends on how far the day is from today: written for today ($t), tomorrow ($m)
	 * and any other day ($o), so the script can put the right one back on a page cached across
	 * midnight. '' for one of them = nothing (the element is hidden then).
	 *
	 * @param string $tag     Element.
	 * @param string $class   Class.
	 * @param string $date    The day the word is about.
	 * @param string $today   Today.
	 * @param string $t       For today.
	 * @param string $m       For tomorrow.
	 * @param string $o       For another day.
	 * @param string $more    More attributes (already escaped).
	 * @return string
	 */
	public static function rel( $tag, $class, $date, $today, $t, $m, $o, $more = '' ) {
		$diff = Goboblo_Calendar::diff( $today, $date );
		$text = 0 === $diff ? $t : ( 1 === $diff ? $m : $o );
		return '<' . $tag . ' class="' . esc_attr( $class ) . '"' . $more . ' data-gb-day="' . esc_attr( $date ) . '" data-gb-t="' . esc_attr( $t ) . '" data-gb-m="' . esc_attr( $m ) . '" data-gb-o="' . esc_attr( $o ) . '"'
			. ( '' === $text ? ' hidden' : '' ) . '>' . esc_html( $text ) . '</' . $tag . '>';
	}

	/**
	 * One day button: the weekday ("Today" for today), the date and a dot per thing (at most three).
	 * Read aloud as the full date and how much is on.
	 *
	 * @param string $id    Box id.
	 * @param string $date  The day.
	 * @param array  $rows  Its rows.
	 * @param array  $venue Venue context.
	 * @param bool   $open  The day shown first.
	 * @return string
	 */
	private static function tab( $id, $date, array $rows, array $venue, $open ) {
		$n    = count( $rows );
		$long = Goboblo_Format::date( $venue['locale'], $date, true, $venue['today'] );
		/* translators: %d: how many matches and events are on that day. */
		$on   = $n ? sprintf( _n( '%d thing on', '%d things on', $n, 'goboblo' ), $n ) : __( 'Nothing on', 'goboblo' );
		$wd   = Goboblo_Format::name( $venue['locale'], 0, Goboblo_Format::weekday_of( $date ) );
		return '<button type="button" role="tab" class="gb-cal__day' . ( $date === $venue['today'] ? ' is-today' : '' ) . ( $n ? ' has-ev' : '' ) . '"'
			. ' id="' . esc_attr( $id . '-' . $date ) . '-tab" aria-controls="' . esc_attr( $id . '-' . $date ) . '" aria-selected="' . ( $open ? 'true' : 'false' ) . '"' . ( $open ? '' : ' tabindex="-1"' )
			. ' data-gb-date="' . esc_attr( $date ) . '" data-gb-n="' . $n . '">'
			. '<span class="gb-ev-sr">' . esc_html( Goboblo_Format::ucfirst( $long ) . ': ' . $on ) . '</span>'
			. self::rel( 'span', 'gb-cal__wd', $date, $venue['today'], __( 'Today', 'goboblo' ), $wd, $wd, ' aria-hidden="true"' )
			. '<b class="gb-cal__n" aria-hidden="true">' . (int) substr( $date, 8, 2 ) . '</b>'
			. '<span class="gb-cal__dots" aria-hidden="true">' . str_repeat( '<i></i>', min( 3, $n ) ) . '</span>'
			. '</button>';
	}

	/**
	 * One day's panel: its heading, then its rows or the empty day.
	 *
	 * @param string $key   Venue key.
	 * @param string $id    Box id.
	 * @param string $date  The day.
	 * @param array  $rows  Its rows.
	 * @param array  $data  Goboblo_Calendar::build().
	 * @param array  $args  Args.
	 * @return string
	 */
	private static function panel( $key, $id, $date, array $rows, array $data, array $args ) {
		$venue = $data['venue'];
		$long  = Goboblo_Format::ucfirst( Goboblo_Format::date( $venue['locale'], $date, true, $venue['today'] ) );
		$html  = '<section role="tabpanel" class="gb-cal__panel" id="' . esc_attr( $id . '-' . $date ) . '" aria-labelledby="' . esc_attr( $id . '-' . $date ) . '-tab" tabindex="0" data-gb-date="' . esc_attr( $date ) . '"'
			. ( $date === $data['open'] ? '' : ' hidden' ) . '>'
			. '<h3 class="gb-cal__dayname">' . self::rel( 'b', 'gb-cal__rel', $date, $venue['today'], __( 'Today', 'goboblo' ), __( 'Tomorrow', 'goboblo' ), '' ) . ' <span>' . esc_html( $long ) . '</span></h3>';
		if ( $rows ) {
			$html .= '<ul class="gb-cal__rows">';
			foreach ( $rows as $r ) {
				$html .= 'match' === $r['kind'] ? self::match_row( $r['item'], $venue, $args ) : self::event_row( $r['item'], $r['d'], $venue );
			}
			$html .= '</ul>';
		} else {
			$html .= self::empty_day( $key, $id, $date, $data );
		}
		return $html . '</section>';
	}

	/**
	 * A match's row.
	 *
	 * @param array $item  Clean match.
	 * @param array $venue Venue context.
	 * @param array $args  Args (button_text).
	 * @return string
	 */
	private static function match_row( array $item, array $venue, array $args ) {
		// The screens one span per part ("3 screens", "Big screen", "With sound"), so a line breaks between
		// two facts and never inside one; the CSS puts the dots between them.
		$facts = Goboblo_Render_Matches::facts(
			$item,
			array(
				'show_league'   => true,
				'show_screen'   => true,
				'screens_apart' => true,
			)
		);
		$html  = '<li class="gb-cal__row gb-cal__row--match ' . esc_attr( Goboblo_Render_Matches::classes( $item ) ) . '" data-gb-kind="match">'
			. '<p class="gb-cal__time"><time datetime="' . esc_attr( $item['utc'] ) . '">' . esc_html( Goboblo_Format::time( $venue['locale'], $item['time'] ) ) . '</time></p>'
			. '<div class="gb-cal__what">'
			// The featured match says so in words, as "Next up" on an empty day (its frame alone said nothing).
			. ( $item['featured'] ? '<span class="gb-cal__feat-l">' . esc_html_x( 'Featured', 'match', 'goboblo' ) . '</span>' : '' )
			. '<h4 class="gb-cal__name gb-match__teams">' . Goboblo_Render_Matches::teams( $item ) . '</h4>';
		if ( $facts || $item['moved'] ) {
			$html .= '<p class="gb-cal__facts">';
			foreach ( $facts as $class => $texts ) {
				foreach ( (array) $texts as $text ) {
					$html .= '<span class="' . ( 'league' === $class ? 'gb-cal__kind ' : '' ) . 'gb-match__' . esc_attr( $class ) . '">' . esc_html( $text ) . '</span>';
				}
			}
			if ( $item['moved'] ) {
				$html .= '<span class="gb-match__moved">' . esc_html__( 'New kickoff time', 'goboblo' ) . '</span>';
			}
			$html .= '</p>';
		}
		$html .= '</div><div class="gb-cal__act">' . Goboblo_Render_Matches::status_html( $item, $venue )
			. Goboblo_Render_Matches::button( $item, $venue, $args, 'full_waitlist' === $item['status'] ? 'gb-ev-btn--ghost' : '' )
			. self::call( $item, $venue ) . '</div></li>';
		return $html;
	}

	/**
	 * "Call us" for a match whose table booking goes by phone (status call_us): a tel: link to the
	 * venue's number from Goboblo, outlined (it is not a booking). Nothing without a number.
	 *
	 * @param array $item  Clean match.
	 * @param array $venue Venue context.
	 * @return string
	 */
	private static function call( array $item, array $venue ) {
		if ( 'call_us' !== $item['status'] || empty( $venue['phone'] ) ) {
			return '';
		}
		return '<a class="gb-ev-btn gb-ev-btn--ghost gb-cal__call" href="' . esc_url( Goboblo_Render_Venue::tel( $venue['phone'] ) ) . '"><span>' . esc_html_x( 'Call us', 'calendar button', 'goboblo' ) . '</span>'
			. '<span class="gb-ev-sr"> ' . esc_html( $venue['phone'] ) . '</span></a>';
	}

	/**
	 * An event's row: one of its dates.
	 *
	 * @param array $item  Clean event.
	 * @param array $d     The date.
	 * @param array $venue Venue context.
	 * @return string
	 */
	private static function event_row( array $item, array $d, array $venue ) {
		$title = esc_html( $item['title'] );
		if ( Goboblo_Events::has_pages( $venue['key'] ) ) {
			$title = '<a class="gb-ev-link" href="' . esc_url( Goboblo_Events::event_url( $item['slug'] ) ) . '">' . $title . '</a>';
		}
		$price = Goboblo_Render_Events::price( $item, $venue );
		$pay   = Goboblo_Render_Events::pay( $item, $venue );
		$facts = array_filter(
			array(
				Goboblo_Render_Events::category_name( $item['category'] ),
				'' !== $pay ? $price . ' · ' . $pay : $price,
				Goboblo_Render_Events::recurrence( $item, $venue ),
			)
		);
		$time  = '' !== $d['time'] ? Goboblo_Format::time( $venue['locale'], $d['time'] ) : '';
		$html  = '<li class="gb-cal__row gb-cal__row--event" data-gb-kind="event">'
			. '<p class="gb-cal__time">' . ( '' !== $time ? '<time datetime="' . esc_attr( '' !== $d['starts_at'] ? $d['starts_at'] : $d['date'] ) . '">' . esc_html( $time ) . '</time>' : '' ) . '</p>'
			. '<div class="gb-cal__what"><h4 class="gb-cal__name"' . Goboblo_Render_Events::own_lang( $venue ) . '>' . $title . '</h4>';
		if ( $facts ) {
			$html .= '<p class="gb-cal__facts">';
			$first = true;
			foreach ( $facts as $f ) {
				$html .= '<span' . ( $first ? ' class="gb-cal__kind"' : '' ) . '>' . esc_html( $f ) . '</span>';
				$first = false;
			}
			$html .= '</p>';
		}
		$status = 'calendar' === $item['kind'] && 'drop_in' !== $d['status'] ? '' : Goboblo_Render_Events::status_text( $d['status'], $d['seats'], $item, $venue );
		$html  .= '</div><div class="gb-cal__act">'
			. ( '' !== $status ? '<p class="gb-ev-status gb-ev-status--' . esc_attr( $d['status'] ) . '">' . esc_html( $status ) . '</p>' : '' )
			. Goboblo_Render_Events::button( $d, $item, $venue, 'waitlist' === $d['status'] ? 'gb-ev-btn--ghost' : '' )
			. '</div></li>';
		return $html;
	}

	/**
	 * An empty day: says so, names the next thing with its day and time and offers to go there, and
	 * offers the plain table booking.
	 *
	 * @param string $key  Venue key.
	 * @param string $id   Box id.
	 * @param string $date The day.
	 * @param array  $data Goboblo_Calendar::build().
	 * @return string
	 */
	private static function empty_day( $key, $id, $date, array $data ) {
		$venue = $data['venue'];
		$today = $venue['today'];
		$wd    = Goboblo_Format::name( $venue['locale'], 1, Goboblo_Format::weekday_of( $date ) );
		$shown = '' !== $data['filter'] ? $data['filter'] : self::shown( $data );
		if ( 'matches' === $shown ) {
			$t = __( 'No matches today.', 'goboblo' );
			$m = __( 'No matches tomorrow.', 'goboblo' );
			/* translators: %s: a weekday, e.g. Thursday. */
			$o = sprintf( __( 'No matches on %s.', 'goboblo' ), $wd );
		} elseif ( 'events' === $shown ) {
			$t = __( 'No events today.', 'goboblo' );
			$m = __( 'No events tomorrow.', 'goboblo' );
			/* translators: %s: a weekday, e.g. Thursday. */
			$o = sprintf( __( 'No events on %s.', 'goboblo' ), $wd );
		} else {
			$t = __( 'No matches or events today.', 'goboblo' );
			$m = __( 'No matches or events tomorrow.', 'goboblo' );
			/* translators: %s: a weekday, e.g. Thursday. */
			$o = sprintf( __( 'No matches or events on %s.', 'goboblo' ), $wd );
		}
		$html = '<div class="gb-ev-empty gb-cal__empty">' . self::rel( 'p', 'gb-cal__empty-t', $date, $today, $t, $m, $o );
		$next = Goboblo_Calendar::next_after( $data['all'], $date );
		$act  = '';
		if ( $next ) {
			$name  = 'match' === $next['kind'] ? ( '' === $next['item']['home'] ? $next['item']['title'] : $next['item']['home'] . ' – ' . $next['item']['away'] ) : $next['item']['title'];
			$time  = '' !== $next['time'] ? Goboblo_Format::time( $venue['locale'], $next['time'] ) : '';
			$diff  = Goboblo_Calendar::diff( $today, $next['date'] );
			$other = $diff < 7 ? Goboblo_Format::name( $venue['locale'], 1, Goboblo_Format::weekday_of( $next['date'] ) ) : Goboblo_Format::date( $venue['locale'], $next['date'], false, $today );
			$at    = function ( $day ) use ( $time ) {
				return '' !== $time ? $day . ' · ' . $time : $day;
			};
			$html .= '<p class="gb-cal__next"><span class="gb-cal__next-l">' . esc_html__( 'Next up', 'goboblo' ) . '</span> '
				. '<b' . ( 'event' === $next['kind'] ? Goboblo_Render_Events::own_lang( $venue ) : '' ) . '>' . esc_html( $name ) . '</b> '
				. self::rel(
					'span',
					'gb-cal__next-when',
					$next['date'],
					$today,
					$at( __( 'Today', 'goboblo' ) ),
					$at( __( 'Tomorrow', 'goboblo' ) ),
					$at( Goboblo_Format::date( $venue['locale'], $next['date'], false, $today ) )
				)
				. '</p>';
			/* translators: %s: a weekday or a date, e.g. Thursday. The button that shows that day. */
			$see  = sprintf( __( 'See %s', 'goboblo' ), $other );
			$act .= '<a class="gb-ev-btn gb-cal__goto" href="#' . esc_attr( $id . '-' . $next['date'] ) . '" data-gb-goto="' . esc_attr( $next['date'] ) . '">'
				. self::rel( 'span', 'gb-cal__goto-l', $next['date'], $today, __( 'See today', 'goboblo' ), __( 'See tomorrow', 'goboblo' ), $see ) . '</a>';
		}
		if ( $venue['booking'] ) {
			$act .= '<a class="gb-ev-btn gb-ev-btn--ghost" href="' . esc_url( Goboblo_I18n::with_lang( $venue['book_url'], empty( $venue['box'] ) ? '' : $venue['box']['lang'] ) ) . '" data-goboblo-open="booking" data-key="' . esc_attr( $key ) . '"'
				. ( empty( $venue['box'] ) ? '' : ' data-lang="' . esc_attr( $venue['box']['lang'] ) . '"' ) . ' rel="nofollow"><span>' . esc_html( Goboblo_Render_Events::table_text( $venue ) ) . '</span></a>';
		}
		if ( '' !== $act ) {
			$html .= '<p class="gb-cal__empty-a">' . $act . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * What the box shows when the guest hasn't filtered: the owner's choice, and for a box for both, what
	 * the window has (a box for both whose window has only events speaks of events).
	 *
	 * @param array $data Goboblo_Calendar::build().
	 * @return string
	 */
	private static function shown( array $data ) {
		if ( 'all' !== $data['show'] ) {
			return $data['show'];
		}
		if ( $data['counts']['matches'] > 0 && 0 === $data['counts']['events'] ) {
			return 'matches';
		}
		if ( $data['counts']['events'] > 0 && 0 === $data['counts']['matches'] ) {
			return 'events';
		}
		return 'all';
	}
}
