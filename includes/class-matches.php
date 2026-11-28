<?php
/**
 * Matches from Goboblo's content API (SPEC 2 §4, C4): `content/matches` and
 * `content/matches/:id`.
 *
 * - Read through Goboblo_Client::read(), as the events: cached for as long as the API
 *   says (s-maxage 60 s), an expired answer shown at once inside its
 *   stale-while-revalidate window and refreshed in the background, and the last good
 *   answer kept for 24 h for when Goboblo can't be reached.
 * - Every match is checked field by field before it reaches the renderer (lesson
 *   1388): a match with a field of the wrong kind is left out, the rest are drawn. A
 *   bad match never breaks the page. Links only go to book.goboblo.com.
 * - No business logic: status, times, teams, the booking link and the JSON-LD come
 *   ready from the API. The one thing done here is for an OLD answer (the backup, shown
 *   while Goboblo can't be reached): a match that has kicked off is never offered for
 *   booking, an arrival time that has passed is never offered, and a match the API last
 *   saw before its usual end is left out.
 * - No venue with matches (Gameday off, the match page off, a closed venue): the API
 *   answers with an empty list, and so does this. Never an error.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Match data.
 */
class Goboblo_Matches {

	/** The API's statuses (SPEC 2 §4.2). Another word is a future status: no label, no button. */
	const STATUSES = array( 'bookable', 'full', 'full_waitlist', 'call_us', 'closed', 'live', 'past' );

	/** One list per venue and window, the most the API gives (SPEC 2 §2: limit 1–50). */
	const LIST_LIMIT = 50;

	/** The API's window: 7 days after `from` by default, at most 60 (SPEC 2 §4.3). */
	const DEFAULT_DAYS = 7;
	const MAX_DAYS     = 60;

	/**
	 * Minutes after kickoff when an OLD answer may no longer say a match is on: the API's
	 * own default hold time (lib/match-window, 150). Only used for a match the API last saw
	 * before that point; a fresh answer's `live` always wins.
	 */
	const USUAL_LENGTH = 150;

	const UTC_RE  = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/';
	const DATE_RE = '/^\d{4}-\d{2}-\d{2}$/';
	const TIME_RE = '/^([01]\d|2[0-3]):[0-5]\d$/';

	/**
	 * Is this a match id the API can look up?
	 *
	 * @param mixed $id Raw value.
	 * @return bool
	 */
	public static function is_id( $id ) {
		return is_string( $id ) && 1 === preg_match( Goboblo_Events::UUID_RE, $id );
	}

	/**
	 * A clean "YYYY-MM-DD" that is a real date, or ''.
	 *
	 * @param mixed $date Raw value.
	 * @return string
	 */
	public static function clean_date( $date ) {
		$date = is_scalar( $date ) ? trim( (string) $date ) : '';
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return '';
		}
		return $date;
	}

	/**
	 * The query for the matches list: which days. Without a choice the API's own window
	 * (today in the venue's time zone and 7 days on), so the boxes of a page share one
	 * cached answer. `days` 1–60 moves the end; `from` and `to` (dates) win when given.
	 * The end is kept inside the API's rules (not before `from`, at most 60 days after),
	 * so the API never answers 400.
	 *
	 * @param string $key    Venue key.
	 * @param array  $window from, to, days (clean or raw).
	 * @param string $tz     The venue's time zone.
	 * @return array Query parameters.
	 */
	public static function query( $key, array $window, $tz ) {
		$q    = array(
			'key'   => $key,
			'limit' => self::LIST_LIMIT,
		);
		$from = self::clean_date( isset( $window['from'] ) ? $window['from'] : '' );
		$to   = self::clean_date( isset( $window['to'] ) ? $window['to'] : '' );
		$days = isset( $window['days'] ) && is_numeric( $window['days'] ) ? max( 1, min( self::MAX_DAYS, (int) $window['days'] ) ) : self::DEFAULT_DAYS;
		$base = '' !== $from ? $from : Goboblo_Format::today( $tz );
		if ( '' === $to && self::DEFAULT_DAYS !== $days ) {
			$to = Goboblo_Format::add_days( $base, $days );
		}
		if ( '' !== $to ) {
			$last = Goboblo_Format::add_days( $base, self::MAX_DAYS );
			$to   = $to < $base ? $base : ( $to > $last ? $last : $to );
		}
		if ( '' !== $from ) {
			$q['from'] = $from;
		}
		if ( '' !== $to ) {
			$q['to'] = $to;
		}
		return $q;
	}

	/**
	 * The venue's upcoming matches, in the API's order (kickoff).
	 *
	 * @param string   $key    Venue key.
	 * @param array    $window from, to, days (see query()).
	 * @param int|null $now    Unix time (tests).
	 * @return array ok, closed, locale, timezone, currency, items, source, generated.
	 */
	public static function matches( $key, array $window = array(), $now = null ) {
		$venue = Goboblo_Events::venue( $key );
		$res   = Goboblo_Client::read( '/v1/public/content/matches', self::query( $key, $window, $venue['timezone'] ) );
		$out   = self::envelope( $res );
		if ( ! $out['ok'] || $out['closed'] ) {
			return $out;
		}
		$now   = null === $now ? time() : (int) $now;
		$items = isset( $res['data']['items'] ) && is_array( $res['data']['items'] ) ? $res['data']['items'] : array();
		$seen  = array();
		foreach ( array_slice( $items, 0, self::LIST_LIMIT ) as $raw ) {
			$item = self::settle( self::clean_item( $raw ), $out['generated'], $now );
			if ( $item && ! isset( $seen[ $item['id'] ] ) ) {
				$seen[ $item['id'] ] = true;
				$out['items'][]      = $item;
			}
		}
		return $out;
	}

	/**
	 * One match by id (`content/matches/:id`).
	 *
	 * @param string   $key Venue key.
	 * @param string   $id  Match id (checked with is_id()).
	 * @param int|null $now Unix time (tests).
	 * @return array ok, found, closed, …, item (null when it isn't shown: unknown, over,
	 *               or the venue shows no matches).
	 */
	public static function match( $key, $id, $now = null ) {
		$res = Goboblo_Client::read( '/v1/public/content/matches/' . rawurlencode( $id ), array( 'key' => $key ) );
		if ( ! $res['ok'] && 'not_found' === $res['error'] ) {
			return array(
				'ok'    => true,
				'found' => false,
				'item'  => null,
			) + self::envelope( null );
		}
		$out          = self::envelope( $res );
		$out['found'] = false;
		$out['item']  = null;
		if ( $out['ok'] && isset( $res['data']['item'] ) && is_array( $res['data']['item'] ) ) {
			$out['found'] = true;
			$out['item']  = self::settle( self::clean_item( $res['data']['item'] ), $out['generated'], null === $now ? time() : (int) $now );
		}
		return $out;
	}

	/**
	 * The envelope's shared part.
	 *
	 * @param array|null $res Client result.
	 * @return array
	 */
	private static function envelope( $res ) {
		$ok  = is_array( $res ) && $res['ok'] && is_array( $res['data'] );
		$env = $ok && isset( $res['data']['venue'] ) && is_array( $res['data']['venue'] ) ? $res['data']['venue'] : array();
		$gen = $ok && isset( $res['data']['generatedAt'] ) && is_string( $res['data']['generatedAt'] ) && preg_match( self::UTC_RE, $res['data']['generatedAt'] ) ? strtotime( $res['data']['generatedAt'] ) : false;
		return array(
			'ok'        => $ok,
			'closed'    => isset( $env['closed'] ) && true === $env['closed'],
			'locale'    => Goboblo_Format::clean_locale( isset( $env['locale'] ) ? $env['locale'] : '' ),
			'timezone'  => Goboblo_Events::clean_tz( isset( $env['timezone'] ) ? $env['timezone'] : '' ),
			'currency'  => Goboblo_Events::clean_currency( isset( $env['currency'] ) ? $env['currency'] : '' ),
			'items'     => array(),
			'source'    => is_array( $res ) ? $res['source'] : 'none',
			// When the API wrote the answer (0 = unknown: then it counts as old).
			'generated' => false === $gen ? 0 : (int) $gen,
		);
	}

	/**
	 * A text field of the contract that is a string or null: the string ('' for null), or
	 * false when it is of the wrong kind.
	 *
	 * @param array  $m The match.
	 * @param string $k Field.
	 * @return string|false
	 */
	private static function text_or_null( array $m, $k ) {
		if ( ! array_key_exists( $k, $m ) || null === $m[ $k ] ) {
			return '';
		}
		return is_string( $m[ $k ] ) ? trim( $m[ $k ] ) : false;
	}

	/**
	 * A yes/no field: the value (false when missing), or null when it is of the wrong kind.
	 *
	 * @param array  $m The match (or a part of it).
	 * @param string $k Field.
	 * @return bool|null
	 */
	private static function flag( array $m, $k ) {
		if ( ! array_key_exists( $k, $m ) ) {
			return false;
		}
		return is_bool( $m[ $k ] ) ? $m[ $k ] : null;
	}

	/**
	 * One match, cleaned. null when it can't be drawn as the API meant it: the form check
	 * covers every field the renderer reads, at every level (lesson 1388). A field of the
	 * wrong kind leaves the match out; the rest of the list is drawn.
	 *
	 * @param mixed $m Raw item.
	 * @return array|null
	 */
	public static function clean_item( $m ) {
		if ( ! is_array( $m ) ) {
			return null;
		}
		$id    = isset( $m['id'] ) && self::is_id( $m['id'] ) ? $m['id'] : '';
		$title = isset( $m['title'] ) && is_string( $m['title'] ) ? trim( $m['title'] ) : '';
		$utc   = isset( $m['startsAt'] ) && is_string( $m['startsAt'] ) && preg_match( self::UTC_RE, $m['startsAt'] ) ? $m['startsAt'] : '';
		$at    = '' !== $utc ? strtotime( $utc ) : false;
		$local = isset( $m['local'] ) && is_array( $m['local'] ) ? $m['local'] : array();
		$date  = isset( $local['date'] ) ? self::clean_date( $local['date'] ) : '';
		$time  = isset( $local['time'] ) && is_string( $local['time'] ) && preg_match( self::TIME_RE, $local['time'] ) ? $local['time'] : '';
		if ( '' === $id || '' === $title || false === $at || '' === $date || '' === $time ) {
			return null;
		}
		$status = isset( $m['status'] ) && is_string( $m['status'] ) ? $m['status'] : '';
		if ( '' === $status || 'past' === $status ) {
			return null;
		}
		$home    = self::text_or_null( $m, 'home' );
		$away    = self::text_or_null( $m, 'away' );
		$league  = self::text_or_null( $m, 'league' );
		$channel = self::text_or_null( $m, 'channel' );
		$text    = self::text_or_null( $m, 'statusText' );
		if ( false === $home || false === $away || false === $league || false === $channel || false === $text || ( '' === $home ) !== ( '' === $away ) ) {
			return null;
		}
		$moved    = self::flag( $m, 'kickoffMoved' );
		$featured = self::flag( $m, 'featured' );
		$screens  = array(
			'count' => 0,
			'big'   => false,
			'sound' => false,
		);
		if ( array_key_exists( 'screens', $m ) ) {
			$s = $m['screens'];
			if ( ! is_array( $s ) || ! isset( $s['count'] ) || ! is_int( $s['count'] ) || $s['count'] < 0 ) {
				return null;
			}
			$screens = array(
				'count' => $s['count'],
				'big'   => self::flag( $s, 'bigScreen' ),
				'sound' => self::flag( $s, 'sound' ),
			);
		}
		if ( null === $moved || null === $featured || null === $screens['big'] || null === $screens['sound'] ) {
			return null;
		}
		$arrivals = array();
		if ( array_key_exists( 'arrivals', $m ) ) {
			if ( ! is_array( $m['arrivals'] ) ) {
				return null;
			}
			foreach ( $m['arrivals'] as $a ) {
				if ( is_int( $a ) && $a > 0 && $a <= 24 * 60 ) {
					$arrivals[] = $a;
				}
			}
			$arrivals = array_values( array_unique( $arrivals ) );
			sort( $arrivals );
		}
		if ( array_key_exists( 'bookUrl', $m ) && null !== $m['bookUrl'] && ! is_string( $m['bookUrl'] ) ) {
			return null;
		}
		$seats = isset( $m['seatsHint'] ) && in_array( $m['seatsHint'], array( 'many', 'few' ), true ) ? $m['seatsHint'] : '';
		return array(
			'id'          => $id,
			'title'       => $title,
			'home'        => $home,
			'away'        => $away,
			'league'      => $league,
			'channel'     => $channel,
			'starts_at'   => (int) $at,
			'utc'         => $utc,
			'date'        => $date,
			'time'        => $time,
			'moved'       => $moved,
			'featured'    => $featured,
			'screens'     => $screens,
			'status'      => $status,
			// Only call_us has the venue's own text; only bookable says how many tables are left.
			'status_text' => 'call_us' === $status ? $text : '',
			'seats'       => 'bookable' === $status ? $seats : '',
			'arrivals'    => $arrivals,
			'book_url'    => Goboblo_Events::book_link( isset( $m['bookUrl'] ) ? $m['bookUrl'] : '' ),
			'ld'          => self::clean_ld( isset( $m['structuredData'] ) ? $m['structuredData'] : null ),
		);
	}

	/**
	 * The match's JSON-LD, only when it has the shape the API sends (SPEC 2 §7): a
	 * schema.org node with a type, or a @graph of such nodes; nothing in it but text,
	 * numbers, yes/no and lists of them. Otherwise null (no JSON-LD for the match; the
	 * match itself is still drawn). Not printed (WordPress v2, seo-master M1–M2, 2026-11-17: no
	 * markup for a match until the API's form is a showing at the venue); kept as it is, one
	 * source: the API builds it.
	 *
	 * @param mixed $ld Raw structuredData.
	 * @return array|null
	 */
	public static function clean_ld( $ld ) {
		if ( ! is_array( $ld ) || ! isset( $ld['@context'] ) || 'https://schema.org' !== $ld['@context'] ) {
			return null;
		}
		$typed = function ( $node ) {
			if ( ! is_array( $node ) || ! isset( $node['@type'] ) ) {
				return false;
			}
			$t = $node['@type'];
			if ( is_string( $t ) ) {
				return '' !== $t;
			}
			return is_array( $t ) && $t && count( array_filter( $t, 'is_string' ) ) === count( $t );
		};
		if ( isset( $ld['@graph'] ) ) {
			if ( ! is_array( $ld['@graph'] ) || ! $ld['@graph'] || count( array_filter( $ld['@graph'], $typed ) ) !== count( $ld['@graph'] ) ) {
				return null;
			}
		} elseif ( ! $typed( $ld ) ) {
			return null;
		}
		return self::plain_data( $ld, 0 ) ? $ld : null;
	}

	/**
	 * Only text, numbers, yes/no, null and lists/maps of them, at most 12 levels deep.
	 *
	 * @param mixed $v     Value.
	 * @param int   $depth Depth.
	 * @return bool
	 */
	private static function plain_data( $v, $depth ) {
		if ( is_array( $v ) ) {
			if ( $depth > 12 ) {
				return false;
			}
			foreach ( $v as $k => $x ) {
				if ( ! is_string( $k ) && ! is_int( $k ) ) {
					return false;
				}
				if ( ! self::plain_data( $x, $depth + 1 ) ) {
					return false;
				}
			}
			return true;
		}
		return null === $v || is_string( $v ) || is_int( $v ) || is_float( $v ) || is_bool( $v );
	}

	/**
	 * For an old answer: what the API would say now, with nothing worked out that the
	 * answer doesn't hold. A fresh answer comes through as it is (the guards change
	 * nothing in the minute it is fresh).
	 *
	 * - Kicked off: `live` (never offered for booking: no arrival is left). A match the API
	 *   last saw before its usual end (kickoff + USUAL_LENGTH) and that is past that now is
	 *   left out, since nothing says it is still on.
	 * - Not yet kicked off: only the arrival times that haven't passed. `bookable` with none
	 *   left is `call_us`, as the API says for it (C4 matchStatus: no arrival left).
	 *
	 * @param array|null $item      Clean item.
	 * @param int        $generated When the API wrote the answer (Unix time, 0 = unknown).
	 * @param int        $now       Unix time.
	 * @return array|null
	 */
	public static function settle( $item, $generated, $now ) {
		if ( ! is_array( $item ) ) {
			return null;
		}
		$kick = $item['starts_at'];
		if ( $now >= $kick ) {
			$end = $kick + self::USUAL_LENGTH * 60;
			if ( $now >= $end && $generated < $end ) {
				return null;
			}
			$item['status']      = 'live';
			$item['status_text'] = '';
			$item['seats']       = '';
			$item['arrivals']    = array();
			return $item;
		}
		$left = array();
		foreach ( $item['arrivals'] as $a ) {
			if ( $kick - $a * 60 > $now ) {
				$left[] = $a;
			}
		}
		$item['arrivals'] = $left;
		if ( 'bookable' === $item['status'] && ! $left ) {
			$item['status'] = 'call_us';
			$item['seats']  = '';
		}
		return $item;
	}

	/**
	 * The owner's filters on a list: the leagues (comma list, any case; a match without a
	 * league is left out when leagues are chosen) and "only matches you can book".
	 *
	 * @param array  $items         Clean items.
	 * @param string $leagues       "NFL, Premier League" ('' = every league).
	 * @param bool   $only_bookable Only `bookable`.
	 * @return array
	 */
	public static function pick( array $items, $leagues = '', $only_bookable = false ) {
		$want = self::leagues( $leagues );
		$out  = array();
		foreach ( $items as $item ) {
			if ( $want && ! in_array( self::fold( $item['league'] ), $want, true ) ) {
				continue;
			}
			if ( $only_bookable && 'bookable' !== $item['status'] ) {
				continue;
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * The chosen leagues, folded for comparing.
	 *
	 * @param string $leagues Comma list.
	 * @return string[]
	 */
	public static function leagues( $leagues ) {
		$out = array();
		foreach ( explode( ',', (string) $leagues ) as $l ) {
			$l = self::fold( $l );
			if ( '' !== $l ) {
				$out[] = $l;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * A league name for comparing: trimmed, spaces made one, lower case.
	 *
	 * @param string $s Name.
	 * @return string
	 */
	private static function fold( $s ) {
		$s = trim( (string) preg_replace( '/\s+/u', ' ', (string) $s ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}
}
