<?php
/**
 * The calendar for matches and events (WordPress v2, RAPPORT-WP-V2-GENOMGANG §2–§3): one list per
 * day, worked out in ONE place, so the day buttons, their dots, the filter's numbers and the day
 * panels can never disagree.
 *
 * - The window: from today in the venue's time zone (or the owner's start date for a tournament),
 *   1, 2 or 4 weeks long (two by default), or up to the owner's end date (at most 60 days, the
 *   match API's own limit).
 * - The rows: every match in the window (Goboblo_Matches, with the owner's leagues and "only
 *   matches with tables to book") and every date of every event in the window (Goboblo_Events).
 *   A row is one thing on one day: a weekly quiz on Thursday and the Thursday after is two rows.
 *   Nothing is worked out that the API doesn't say: statuses, buttons and links are the API's.
 * - What is shown: all, only matches or only events (the owner's choice), and the guest's filter
 *   (?gb_show=matches|events) when the box shows both and both have rows.
 * - The open day: today when something is on today, otherwise the first day with something,
 *   otherwise the first day (Johan's choice 2026-11-15, samordnarens förval 1).
 * - The next thing after a day (the empty day's "Next up"), from the same rows.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Calendar data.
 */
class Goboblo_Calendar {

	/** What the box shows. */
	const SHOWS = array( 'all', 'matches', 'events' );

	/** How far ahead, in weeks. */
	const WEEKS = array( '1', '2', '4' );

	/** The guest's filter in the address (a link, so it works without JavaScript). */
	const SHOW_VAR = 'gb_show';

	/** The most days a window can have (the match API's window, Goboblo_Matches::MAX_DAYS). */
	const MAX_DAYS = 60;

	/**
	 * The window ends drawn on this page, per venue (venue key → last day + 1), so that an events
	 * box set to "later" (the sports bar page's posters) only shows what comes after the calendar.
	 *
	 * @var array
	 */
	private static $ends = array();

	/**
	 * Forget what was drawn (a new page; the tests).
	 */
	public static function reset() {
		self::$ends = array();
	}

	/**
	 * Remembers that a calendar for this venue shows days up to (not including) $end.
	 *
	 * @param string $key Venue key.
	 * @param string $end First day after the window (YYYY-MM-DD).
	 */
	public static function drew( $key, $end ) {
		if ( ! isset( self::$ends[ $key ] ) || $end > self::$ends[ $key ] ) {
			self::$ends[ $key ] = $end;
		}
	}

	/**
	 * The first day after the calendars drawn for a venue on this page ('' = none drawn).
	 *
	 * @param string $key Venue key.
	 * @return string
	 */
	public static function drawn_until( $key ) {
		return isset( self::$ends[ $key ] ) ? self::$ends[ $key ] : '';
	}

	/**
	 * Cleans the calendar's arguments (block attributes, shortcode attributes or an Elementor
	 * widget's settings, already as attributes).
	 *
	 * @param array $a Raw arguments.
	 * @return array
	 */
	public static function args( array $a ) {
		$text = function ( $k, $max ) use ( $a ) {
			$v = isset( $a[ $k ] ) && is_scalar( $a[ $k ] ) ? sanitize_text_field( (string) $a[ $k ] ) : '';
			return mb_substr( $v, 0, $max, 'UTF-8' );
		};
		$bool = function ( $k, $default ) use ( $a ) {
			if ( ! isset( $a[ $k ] ) ) {
				return $default;
			}
			$v = $a[ $k ];
			if ( is_bool( $v ) ) {
				return $v;
			}
			return in_array( strtolower( trim( (string) $v ) ), array( '1', 'true', 'yes', 'on' ), true );
		};
		$show  = isset( $a['show'] ) && is_scalar( $a['show'] ) ? strtolower( trim( (string) $a['show'] ) ) : 'all';
		$weeks = isset( $a['weeks'] ) && is_scalar( $a['weeks'] ) ? trim( (string) $a['weeks'] ) : '2';
		return array(
			'venue'         => isset( $a['venue'] ) && is_scalar( $a['venue'] ) ? trim( (string) $a['venue'] ) : '',
			'show'          => in_array( $show, self::SHOWS, true ) ? $show : 'all',
			'weeks'         => in_array( $weeks, self::WEEKS, true ) ? (int) $weeks : 2,
			'only_bookable' => $bool( 'onlyBookable', false ),
			'league'        => $text( 'league', 200 ),
			'button_text'   => $text( 'buttonText', 60 ),
			'from'          => Goboblo_Matches::clean_date( isset( $a['from'] ) ? $a['from'] : '' ),
			'to'            => Goboblo_Matches::clean_date( isset( $a['to'] ) ? $a['to'] : '' ),
			// Only the old matches block and its shortcode (pointed here): a box with nothing to
			// show draws nothing unless the owner had asked for the empty text.
			'show_empty'    => $bool( 'showEmpty', false ),
		) + Goboblo_Render_Events::look_args( $a );
	}

	/**
	 * The old matches list (goboblo/matches, [goboblo type="matches"], the Elementor widget
	 * goboblo-matches) as calendar arguments: the same venue, leagues, "only bookable", button
	 * text, dates, language and look; only matches; the old days ahead as weeks. The layout, the
	 * number of matches, the screens and league switches have no place in the calendar.
	 *
	 * @param array $a The old box's raw attributes.
	 * @return array Raw calendar attributes.
	 */
	public static function from_matches( array $a ) {
		$days  = Goboblo_Render_Events::whole( isset( $a['days'] ) ? $a['days'] : null, 1, Goboblo_Matches::MAX_DAYS, Goboblo_Matches::DEFAULT_DAYS );
		$out   = array(
			'show'  => 'matches',
			'weeks' => $days <= 7 ? '1' : ( $days <= 14 ? '2' : '4' ),
			// The old list was hidden without matches unless the owner asked for the empty text.
			'showEmpty' => isset( $a['showEmpty'] ) ? $a['showEmpty'] : false,
		);
		foreach ( array( 'venue', 'league', 'onlyBookable', 'buttonText', 'from', 'to', 'look', 'accent', 'radius', 'lang', 'block', 'align', 'className' ) as $k ) {
			if ( isset( $a[ $k ] ) ) {
				$out[ $k ] = $a[ $k ];
			}
		}
		return $out;
	}

	/**
	 * The guest's filter from the address: 'matches', 'events' or '' (all).
	 *
	 * @return string
	 */
	public static function current_filter() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, nothing is changed: the guest's filter link, checked against a fixed list.
		$v = isset( $_GET[ self::SHOW_VAR ] ) && is_string( $_GET[ self::SHOW_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::SHOW_VAR ] ) ) : '';
		return in_array( $v, array( 'matches', 'events' ), true ) ? $v : '';
	}

	/**
	 * The window: its days, in order.
	 *
	 * @param array  $args  Clean args (from, to, weeks).
	 * @param string $today Today in the venue's time zone.
	 * @return string[] Dates (YYYY-MM-DD).
	 */
	public static function days( array $args, $today ) {
		$start = '' !== $args['from'] && $args['from'] > $today ? $args['from'] : $today;
		$count = $args['weeks'] * 7;
		if ( '' !== $args['to'] ) {
			if ( $args['to'] < $start ) {
				$count = 1;
			} else {
				$count = 1;
				$d     = $start;
				while ( $d < $args['to'] && $count < self::MAX_DAYS ) {
					$d = Goboblo_Format::add_days( $d, 1 );
					++$count;
				}
			}
		}
		$out = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$out[] = Goboblo_Format::add_days( $start, $i );
		}
		return $out;
	}

	/**
	 * Everything the box draws, worked out once.
	 *
	 * @param string   $key  Venue key.
	 * @param array    $args Clean args (args()).
	 * @param array    $box  The box's language (Goboblo_I18n::box()), or null.
	 * @param string   $want The guest's filter ('' = all; only used when the box shows both).
	 * @return array ok, venue (context), days (date → rows), all (rows in order), counts
	 *               (all, matches, events), filter ('' | matches | events: what is shown now),
	 *               filters (bool: the filter is offered), open (date), end (first day after),
	 *               by (kind → date → rows, before the guest's filter: the filter's numbers
	 *               for a page cached across midnight).
	 */
	public static function build( $key, array $args, $box = null, $want = '' ) {
		$venue = Goboblo_Events::venue( $key );
		$tz    = $venue['timezone'];
		$days  = self::days( $args, Goboblo_Format::today( $tz ) );
		$first = $days[0];
		$end   = Goboblo_Format::add_days( $days[ count( $days ) - 1 ], 1 );

		$matches = array();
		$events  = array();
		$ok      = false;
		$res     = null;
		if ( 'events' !== $args['show'] ) {
			$window = array( 'days' => count( $days ) );
			if ( $first !== Goboblo_Format::today( $tz ) ) {
				$window = array(
					'from' => $first,
					'to'   => $days[ count( $days ) - 1 ],
				);
			}
			$res = Goboblo_Matches::matches( $key, $window );
			if ( $res['ok'] && ! $res['closed'] ) {
				$ok      = true;
				$matches = Goboblo_Matches::pick( $res['items'], $args['league'], $args['only_bookable'] );
			}
		}
		if ( 'matches' !== $args['show'] ) {
			$list = Goboblo_Events::events( $key );
			if ( $list['ok'] && ! $list['closed'] ) {
				$ok     = true;
				$events = $list['items'];
				$res    = null === $res || ! $res['ok'] ? $list : $res;
			}
		}
		$ctx = Goboblo_Render_Events::context( $venue, is_array( $res ) ? $res : array(), $box );

		// Every row in the window, each kind counted once.
		$rows = array();
		foreach ( $matches as $m ) {
			if ( $m['date'] >= $first && $m['date'] < $end ) {
				$rows[] = array(
					'kind' => 'match',
					'date' => $m['date'],
					'time' => $m['time'],
					'sort' => $m['date'] . 'T' . $m['time'] . 'A',
					'item' => $m,
					'd'    => null,
				);
			}
		}
		foreach ( $events as $e ) {
			foreach ( $e['dates'] as $d ) {
				if ( $d['date'] >= $first && $d['date'] < $end ) {
					$rows[] = array(
						'kind' => 'event',
						'date' => $d['date'],
						'time' => $d['time'],
						// A day's events without a clock time (drop-in) after those with one.
						'sort' => $d['date'] . 'T' . ( '' !== $d['time'] ? $d['time'] : '99:99' ) . 'B',
						'item' => $e,
						'd'    => $d,
					);
				}
			}
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return strcmp( $a['sort'], $b['sort'] );
			}
		);
		$counts = array(
			'all'     => count( $rows ),
			'matches' => 0,
			'events'  => 0,
		);
		// The same numbers day by day, so that a page cached across midnight can leave out the days
		// that are over (assets/goboblo-calendar.js).
		$by = array(
			'all'     => array(),
			'matches' => array(),
			'events'  => array(),
		);
		foreach ( $rows as $r ) {
			$kind = 'match' === $r['kind'] ? 'matches' : 'events';
			++$counts[ $kind ];
			foreach ( array( 'all', $kind ) as $k ) {
				$by[ $k ][ $r['date'] ] = isset( $by[ $k ][ $r['date'] ] ) ? $by[ $k ][ $r['date'] ] + 1 : 1;
			}
		}

		// The guest's filter: only when the box shows both kinds and both have rows.
		$filters = 'all' === $args['show'] && $counts['matches'] > 0 && $counts['events'] > 0;
		$filter  = $filters && in_array( $want, array( 'matches', 'events' ), true ) ? $want : '';
		if ( '' !== $filter ) {
			$kind = 'matches' === $filter ? 'match' : 'event';
			$rows = array_values(
				array_filter(
					$rows,
					function ( $r ) use ( $kind ) {
						return $r['kind'] === $kind;
					}
				)
			);
		}

		$per = array();
		foreach ( $days as $d ) {
			$per[ $d ] = array();
		}
		foreach ( $rows as $r ) {
			$per[ $r['date'] ][] = $r;
		}

		return array(
			'ok'      => $ok,
			'show'    => $args['show'],
			'venue'   => $ctx,
			'days'    => $per,
			'all'     => $rows,
			'counts'  => $counts,
			'by'      => $by,
			'filter'  => $filter,
			'filters' => $filters,
			'open'    => self::open_day( $per, $ctx['today'] ),
			'end'     => $end,
		);
	}

	/**
	 * The day the calendar opens on: today when something is on today, otherwise the first day
	 * with something, otherwise the first day.
	 *
	 * @param array  $per   Date → rows.
	 * @param string $today Today in the venue's time zone.
	 * @return string
	 */
	public static function open_day( array $per, $today ) {
		if ( ! empty( $per[ $today ] ) ) {
			return $today;
		}
		foreach ( $per as $date => $rows ) {
			if ( $rows ) {
				return $date;
			}
		}
		$dates = array_keys( $per );
		return $dates ? $dates[0] : $today;
	}

	/**
	 * The first row after a day ('Next up' on an empty day), or null.
	 *
	 * @param array  $rows All rows, in order.
	 * @param string $date The day.
	 * @return array|null
	 */
	public static function next_after( array $rows, $date ) {
		foreach ( $rows as $r ) {
			if ( $r['date'] > $date ) {
				return $r;
			}
		}
		return null;
	}

	/**
	 * Whole days from one date to another (negative when $to is before $from).
	 *
	 * @param string $from YYYY-MM-DD.
	 * @param string $to   YYYY-MM-DD.
	 * @return int
	 */
	public static function diff( $from, $to ) {
		$a = strtotime( $from . 'T12:00:00Z' );
		$b = strtotime( $to . 'T12:00:00Z' );
		return false === $a || false === $b ? 0 : (int) round( ( $b - $a ) / DAY_IN_SECONDS );
	}
}
