<?php
/**
 * HTML for the match boxes (SPEC 3 §7.1, W2): the next match (`goboblo/next-match`), a featured
 * match (`goboblo/featured-match`) and the countdown (`goboblo/countdown`), and the pieces of a
 * match that the calendar's rows use (Goboblo_Render_Calendar, WordPress v2: the matches list is
 * the calendar now). Called only through Goboblo_Render (the one
 * renderer), so block, shortcode, Elementor widget and the editor's preview give the
 * same HTML.
 *
 * - Server HTML: the teams, the kickoff in the venue's time zone (the API's local date
 *   and time), the league, the TV channel, the screens, the status and a button that
 *   follows the status. Google sees it all on the venue's own site.
 * - Book is a plain link to the match's booking address on book.goboblo.com (the API's
 *   bookUrl, with src=own_site), marked for the embed loader like the events' Book
 *   (data-goboblo-open, data-key, data-match, data-date, data-lang, data-src="own_site"),
 *   so the loader opens the booking box with the match chosen. Without JavaScript it is
 *   still a working link. rel="nofollow": the booking box is not the venue's page
 *   (it is noindex), so the venue's site gives it no weight (seo-master M3, 2026-11-17).
 * - No JSON-LD for a match, in any box (seo-master M1–M2, 2026-11-17): Google wants event
 *   markup only on a page about one event, and a match is not played at the venue. The
 *   API's structuredData stays in the clean match (Goboblo_Matches::clean_ld()) but is
 *   never printed. No page per match.
 * - The countdown: the kickoff time as text, and a clock that assets/goboblo-countdown.js
 *   shows and ticks. Read aloud once, at "Kickoff in 5 minutes" (aria-live), never every
 *   second. "On now" once the match has started.
 * - Nothing to show (Gameday off, the match page off, no matches, Goboblo down without a
 *   saved answer): nothing, or the box's empty text when the owner chose it. Never an
 *   error, and never a link that promises matches.
 * - Fixed class names gb-match-* inside the boxes' gb-ev wrapper, so the look, accent,
 *   radius and Elementor's classes are the events boxes' (assets/goboblo.css,
 *   assets/goboblo-matches.css).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Match boxes HTML.
 */
class Goboblo_Render_Matches {

	/** The box types (block names without "goboblo/"). */
	const TYPES = array( 'next-match', 'featured-match', 'countdown' );

	/** Box counter, for unique ids on the page. */
	private static $count = 0;

	/**
	 * Forget the box counter (a new page; the tests).
	 */
	public static function reset() {
		self::$count = 0;
		if ( class_exists( 'Goboblo_Render_Calendar' ) ) {
			Goboblo_Render_Calendar::reset();
		}
	}

	/*
	 * ── Arguments ──────────────────────────────────────────────────────────────
	 */

	/**
	 * Cleans a match box's arguments (block attributes, shortcode attributes or an
	 * Elementor widget's settings, already as attributes).
	 *
	 * @param array  $a    Raw arguments.
	 * @param string $type Box type.
	 * @return array
	 */
	public static function args( array $a, $type ) {
		$text  = function ( $k, $max ) use ( $a ) {
			$v = isset( $a[ $k ] ) && is_scalar( $a[ $k ] ) ? sanitize_text_field( (string) $a[ $k ] ) : '';
			return mb_substr( $v, 0, $max, 'UTF-8' );
		};
		$bool  = function ( $k, $default ) use ( $a ) {
			if ( ! isset( $a[ $k ] ) ) {
				return $default;
			}
			$v = $a[ $k ];
			if ( is_bool( $v ) ) {
				return $v;
			}
			return in_array( strtolower( trim( (string) $v ) ), array( '1', 'true', 'yes', 'on' ), true );
		};
		$match = isset( $a['match'] ) && is_scalar( $a['match'] ) ? strtolower( trim( (string) $a['match'] ) ) : 'auto';
		return array(
			'type'          => in_array( $type, self::TYPES, true ) ? $type : 'next-match',
			'venue'         => isset( $a['venue'] ) && is_scalar( $a['venue'] ) ? trim( (string) $a['venue'] ) : '',
			'league'        => $text( 'league', 200 ),
			'show_screen'   => $bool( 'showScreen', true ),
			'show_league'   => true,
			'button_text'   => $text( 'buttonText', 60 ),
			'show_empty'    => $bool( 'showEmpty', false ),
			'countdown'     => $bool( 'countdown', true ),
			'match'         => 'auto' === $match || Goboblo_Matches::is_id( $match ) ? $match : 'auto',
		) + Goboblo_Render_Events::look_args( $a );
	}

	/*
	 * ── The boxes ──────────────────────────────────────────────────────────────
	 */

	/**
	 * Draws a box (inside Goboblo_I18n::draw(): every text in the box's language).
	 *
	 * @param string $key  Venue key.
	 * @param array  $args Clean args (args()) + box (the language) + block.
	 * @param array  $one  For a chosen match: Goboblo_Matches::match() (featured-match, countdown).
	 * @return string
	 */
	public static function draw( $key, array $args, $one = null ) {
		if ( is_array( $one ) ) {
			$res   = $one;
			$items = $res['ok'] && ! $res['closed'] && $res['item'] ? array( $res['item'] ) : array();
		} else {
			// The single boxes look 60 days ahead for the next match.
			$res   = Goboblo_Matches::matches( $key, array( 'days' => Goboblo_Matches::MAX_DAYS ) );
			$items = $res['ok'] && ! $res['closed'] ? $res['items'] : array();
			if ( 'featured-match' === $args['type'] ) {
				$items = array_values(
					array_filter(
						$items,
						function ( $m ) {
							return $m['featured'];
						}
					)
				);
				$items = array_slice( $items, 0, 1 );
			} else {
				$items = array_slice( Goboblo_Matches::pick( $items, $args['league'] ), 0, 1 );
			}
		}
		$venue = Goboblo_Render_Events::context( Goboblo_Events::venue( $key ), $res, isset( $args['box'] ) ? $args['box'] : null );
		if ( ! $items ) {
			return self::nothing( $key, $args, $venue );
		}
		Goboblo_Assets::enqueue_matches();
		$id   = 'gb-match-' . ( ++self::$count );
		$look = Goboblo_Render_Events::look( $args, $venue, $args['type'] );
		if ( 'countdown' === $args['type'] ) {
			Goboblo_Assets::enqueue_countdown();
			$item  = $items[0];
			$html = Goboblo_Render_Events::open( $args, $look, $id )
				. '<p class="gb-ev-kicker gb-match__kicker">' . self::teams( $item ) . '</p>'
				. self::countdown( $item, $venue );
		} else {
			$item   = $items[0];
			$kicker = 'next-match' === $args['type'] ? __( 'Next match', 'goboblo' ) : _x( 'Featured', 'match', 'goboblo' );
			$clock  = '';
			if ( $args['countdown'] ) {
				Goboblo_Assets::enqueue_countdown();
				$clock = self::countdown( $item );
			}
			$html = Goboblo_Render_Events::open( $args, $look, $id )
				. '<article class="' . esc_attr( self::classes( $item ) . ' gb-match--' . ( 'next-match' === $args['type'] ? 'next' : 'featured' ) ) . '" aria-labelledby="' . esc_attr( $id ) . '-h">'
				. self::body( $item, $venue, $args, 2, $kicker, $clock, $id . '-h' )
				. '</article>';
		}
		$html .= Goboblo_Render_Events::credit();
		return $html . '</div>';
	}

	/**
	 * Nothing to show: nothing at all, or the box's empty text when the owner chose it
	 * (the list and the next match). Never an error and never a link that promises matches:
	 * the empty text offers the venue's plain table booking, as the events box does. In the
	 * editor's preview, people who can edit get a short note instead of an empty space.
	 *
	 * @param string $key   Venue key.
	 * @param array  $args  Args.
	 * @param array  $venue Venue context.
	 * @return string
	 */
	private static function nothing( $key, array $args, array $venue ) {
		if ( ! $args['show_empty'] || 'next-match' !== $args['type'] ) {
			return self::previewing() ? Goboblo_Render::note_for_editors( 'goboblo_no_matches' ) : '';
		}
		Goboblo_Assets::enqueue_matches();
		$look = Goboblo_Render_Events::look( $args, $venue, $args['type'] );
		$html = Goboblo_Render_Events::open( $args, array( $look[0] . ' gb-ev--empty', $look[1] ), 'gb-match-' . ( ++self::$count ) )
			. '<div class="gb-ev-empty gb-match-empty"><p>' . esc_html__( 'No matches coming up right now.', 'goboblo' ) . '</p>';
		if ( $venue['booking'] ) {
			$html .= '<p><a class="gb-ev-btn" href="' . esc_url( self::table_link( $venue ) ) . '" data-goboblo-open="booking" data-key="' . esc_attr( $key ) . '"' . self::data_lang( $venue ) . ' rel="nofollow"><span>' . esc_html( Goboblo_Render_Events::table_text( $venue ) ) . '</span></a></p>';
		}
		return $html . '</div></div>';
	}

	/**
	 * Is this the editor's preview (the block editor's ServerSideRender, a REST request; or
	 * a page builder's preview, see the filter goboblo_preview_post)?
	 *
	 * @return bool
	 */
	public static function previewing() {
		return ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || absint( apply_filters( 'goboblo_preview_post', 0 ) ) > 0;
	}

	/*
	 * ── Pieces ─────────────────────────────────────────────────────────────────
	 */

	/**
	 * A match's classes: gb-match, its status, featured, live.
	 *
	 * @param array $item Clean match.
	 * @return string
	 */
	public static function classes( array $item ) {
		$c = 'gb-match gb-match--' . sanitize_html_class( $item['status'] );
		if ( $item['featured'] ) {
			$c .= ' gb-match--featured-flag';
		}
		if ( $item['moved'] ) {
			$c .= ' gb-match--moved';
		}
		return $c;
	}

	/**
	 * The match's body: heading (the teams), kickoff, the countdown (when given), the
	 * facts and the foot (status and button).
	 *
	 * @param array  $item   Clean match.
	 * @param array  $venue  Venue context.
	 * @param array  $args   Args.
	 * @param int    $h      Heading level.
	 * @param string $kicker Line above the heading ('' = none).
	 * @param string $clock  The countdown's HTML ('' = none).
	 * @param string $hid    The heading's id ('' = none).
	 * @return string
	 */
	private static function body( array $item, array $venue, array $args, $h, $kicker = '', $clock = '', $hid = '' ) {
		$html = '' !== $kicker ? '<p class="gb-ev-kicker gb-match__kicker">' . esc_html( $kicker ) . '</p>' : '';
		$html .= '<h' . $h . ' class="gb-match__teams"' . ( '' !== $hid ? ' id="' . esc_attr( $hid ) . '"' : '' ) . '>' . self::teams( $item ) . '</h' . $h . '>'
			. '<p class="gb-match__when"><time datetime="' . esc_attr( $item['utc'] ) . '">' . esc_html( self::when( $item, $venue ) ) . '</time>'
			. ( $item['moved'] ? ' <span class="gb-match__moved">' . esc_html__( 'New kickoff time', 'goboblo' ) . '</span>' : '' ) . '</p>'
			. $clock;
		$facts = self::facts( $item, $args );
		if ( $facts ) {
			$html .= '<ul class="gb-match__facts">';
			foreach ( $facts as $class => $text ) {
				$html .= '<li class="gb-match__' . esc_attr( $class ) . '">' . esc_html( $text ) . '</li>';
			}
			$html .= '</ul>';
		}
		$status = self::status_html( $item, $venue );
		$button = self::button( $item, $venue, $args );
		if ( '' !== $status || '' !== $button ) {
			$html .= '<div class="gb-match__foot">' . $status . $button . '</div>';
		}
		return $html;
	}

	/**
	 * The teams ("Chiefs – Bills"), or the title when it has no teams.
	 *
	 * @param array $item Clean match.
	 * @return string HTML.
	 */
	public static function teams( array $item ) {
		if ( '' === $item['home'] ) {
			return '<span class="gb-match__title">' . esc_html( $item['title'] ) . '</span>';
		}
		return '<span class="gb-match__team">' . esc_html( $item['home'] ) . '</span> <span class="gb-match__vs">–</span> <span class="gb-match__team">' . esc_html( $item['away'] ) . '</span>';
	}

	/**
	 * The teams as plain text, for what is read aloud.
	 *
	 * @param array $item Clean match.
	 * @return string
	 */
	private static function teams_text( array $item ) {
		return '' === $item['home'] ? $item['title'] : $item['home'] . ' – ' . $item['away'];
	}

	/**
	 * The kickoff in the box's language, in the venue's time zone: "Sat, Nov 21 · 7:30 PM".
	 *
	 * @param array  $item  Clean match.
	 * @param array  $venue Venue context.
	 * @param string $sep   Between date and time.
	 * @return string
	 */
	public static function when( array $item, array $venue, $sep = ' · ' ) {
		return Goboblo_Render_Events::when(
			array(
				'date'       => $item['date'],
				'time'       => $item['time'],
				'ends_local' => '',
			),
			$venue,
			false,
			$sep
		);
	}

	/**
	 * The facts: league, TV channel, screens and sound (each one only when known).
	 *
	 * @param array $item Clean match.
	 * @param array $args Args (show_league, show_screen; screens_apart: the screens as a list of their
	 *                    parts, so the calendar draws one span per part and a line breaks between them).
	 * @return array class → text (the screens a list of texts with screens_apart).
	 */
	public static function facts( array $item, array $args ) {
		$out = array();
		if ( $args['show_league'] && '' !== $item['league'] ) {
			$out['league'] = $item['league'];
		}
		if ( '' !== $item['channel'] ) {
			/* translators: %s: TV channel, e.g. ESPN. */
			$out['channel'] = sprintf( __( 'TV: %s', 'goboblo' ), $item['channel'] );
		}
		if ( $args['show_screen'] && $item['screens']['count'] > 0 ) {
			$n     = $item['screens']['count'];
			/* translators: %d: how many screens show the match. */
			$bits = array( sprintf( _n( '%d screen', '%d screens', $n, 'goboblo' ), $n ) );
			if ( $item['screens']['big'] ) {
				$bits[] = __( 'Big screen', 'goboblo' );
			}
			if ( $item['screens']['sound'] ) {
				$bits[] = __( 'With sound', 'goboblo' );
			}
			$out['screens'] = empty( $args['screens_apart'] ) ? implode( ' · ', $bits ) : $bits;
		}
		return $out;
	}

	/**
	 * The status in words. '' for a status the plugin doesn't know (a future one).
	 *
	 * @param array $item Clean match.
	 * @return string
	 */
	public static function status_text( array $item ) {
		switch ( $item['status'] ) {
			case 'bookable':
				return 'few' === $item['seats'] ? __( 'Few tables left', 'goboblo' ) : __( 'Tables available', 'goboblo' );
			case 'full':
				return __( 'Fully booked', 'goboblo' );
			case 'full_waitlist':
				return __( 'Full, waitlist open', 'goboblo' );
			case 'call_us':
				return '' !== $item['status_text'] ? $item['status_text'] : __( 'Call us to book', 'goboblo' );
			case 'closed':
				return __( 'No table booking for this match', 'goboblo' );
			case 'live':
				return __( 'On now', 'goboblo' );
		}
		return '';
	}

	/**
	 * The status as HTML. The venue's own text (call_us) carries the venue's language when
	 * it isn't the box's (WCAG 3.1.2).
	 *
	 * @param array $item  Clean match.
	 * @param array $venue Venue context.
	 * @return string
	 */
	public static function status_html( array $item, array $venue ) {
		$text = self::status_text( $item );
		if ( '' === $text ) {
			return '';
		}
		$dot  = 'bookable' === $item['status'] && 'few' === $item['seats'] ? 'few_left' : $item['status'];
		$own  = 'call_us' === $item['status'] && '' !== $item['status_text'] ? Goboblo_Render_Events::own_lang( $venue ) : '';
		return '<p class="gb-ev-status gb-ev-status--' . esc_attr( $dot ) . ' gb-match__status"' . $own . '>' . esc_html( $text ) . '</p>';
	}

	/**
	 * The button that follows the status: book a table (bookable, or on now with an
	 * arrival time left), join the waitlist (full_waitlist), nothing otherwise. A plain
	 * link to the API's booking address, in the box's language, marked for the embed loader.
	 *
	 * @param array $item  Clean match.
	 * @param array $venue Venue context.
	 * @param array  $args  Args (button_text).
	 * @param string $class Extra class (the calendar: gb-ev-btn--ghost for the waitlist).
	 * @return string
	 */
	public static function button( array $item, array $venue, array $args, $class = '' ) {
		if ( '' === $item['book_url'] ) {
			return '';
		}
		if ( 'bookable' === $item['status'] || ( 'live' === $item['status'] && $item['arrivals'] ) ) {
			$label = '' !== $args['button_text'] ? $args['button_text'] : self::table_text( $venue );
		} elseif ( 'full_waitlist' === $item['status'] ) {
			$label = __( 'Join the waitlist', 'goboblo' );
		} else {
			return '';
		}
		// The booking box with the match chosen (SPEC 1 §4.1: type booking + data-match). data-src:
		// the API's bookUrl carries src=own_site, and the loader builds the frame from data-*, so the
		// frame keeps the same channel (as the events' Book, E2/W6b).
		$data = ' data-goboblo-open="booking" data-key="' . esc_attr( $venue['key'] ) . '" data-match="' . esc_attr( $item['id'] ) . '" data-date="' . esc_attr( $item['date'] ) . '"'
			. self::data_lang( $venue ) . ' data-src="own_site"';
		return '<a class="gb-ev-btn gb-match__book' . ( '' !== $class ? ' ' . esc_attr( $class ) : '' ) . '" href="' . esc_url( Goboblo_I18n::with_lang( $item['book_url'], self::box_lang( $venue ) ) ) . '"' . $data . ' rel="nofollow"><span>' . esc_html( $label ) . '</span>'
			. '<span class="gb-ev-sr"> ' . esc_html( self::teams_text( $item ) . ', ' . self::when( $item, $venue, ', ' ) ) . '</span></a>';
	}

	/**
	 * The words on a match's table button, in the box's language: "Book a table for the match",
	 * or "Request a table for the match" when the owner chose "request" for the guests in Goboblo
	 * (the booking box says "Request a table" then). American words for a venue in the USA ("for
	 * the game", Goboblo_I18n::US). The owner's own button text wins (button()).
	 *
	 * @param array $venue Venue context.
	 * @return string
	 */
	public static function table_text( array $venue ) {
		if ( isset( $venue['wording'] ) && 'request' === $venue['wording'] ) {
			return _x( 'Request a table for the match', 'matches box', 'goboblo' );
		}
		return _x( 'Book a table for the match', 'matches box', 'goboblo' );
	}

	/**
	 * The countdown to kickoff. The server writes the kickoff (and, for the countdown box,
	 * the time as text) and a clock that stays hidden until assets/goboblo-countdown.js
	 * shows and ticks it, so a cached page never shows a clock that stands still. "On now"
	 * once the match has started. The only text read aloud is "Kickoff in 5 minutes",
	 * once (the empty aria-live line, filled by the script).
	 *
	 * @param array      $item  Clean match.
	 * @param array|null $venue Venue context: also the kickoff as text (the countdown box).
	 *                          null = without (the match card has it already).
	 * @param int|null   $now   Unix time (tests).
	 * @return string
	 */
	public static function countdown( array $item, $venue = null, $now = null ) {
		$now   = null === $now ? time() : (int) $now;
		$live  = 'live' === $item['status'] || $now >= $item['starts_at'];
		$words = array(
			/* translators: a unit of the countdown to kickoff ("2 days"). */
			'd' => array( _n( 'day', 'days', 1, 'goboblo' ), _n( 'day', 'days', 2, 'goboblo' ) ),
			/* translators: a unit of the countdown to kickoff ("5 hours"). */
			'h' => array( _n( 'hour', 'hours', 1, 'goboblo' ), _n( 'hour', 'hours', 2, 'goboblo' ) ),
			/* translators: a unit of the countdown to kickoff ("10 minutes"). */
			'm' => array( _n( 'minute', 'minutes', 1, 'goboblo' ), _n( 'minute', 'minutes', 2, 'goboblo' ) ),
			/* translators: a unit of the countdown to kickoff ("30 seconds"). */
			's' => array( _n( 'second', 'seconds', 1, 'goboblo' ), _n( 'second', 'seconds', 2, 'goboblo' ) ),
		);
		// The numbers are left to the script: the HTML never depends on the second it was drawn
		// (block = shortcode = widget byte for byte, and a cached page shows no clock that stands still).
		$clock = '';
		foreach ( $words as $unit => $w ) {
			$clock .= '<span class="gb-match-countdown__part gb-match-countdown__part--' . $unit . '"><b class="gb-match-countdown__num" data-gb-n="' . $unit . '"></b> '
				. '<span class="gb-match-countdown__unit" data-gb-u="' . $unit . '" data-gb-one="' . esc_attr( $w[0] ) . '" data-gb-many="' . esc_attr( $w[1] ) . '">' . esc_html( $w[1] ) . '</span></span> ';
		}
		$html = '<div class="gb-match-countdown' . ( $live ? ' is-live' : '' ) . '" data-gb-kickoff="' . esc_attr( $item['utc'] ) . '">'
			. '<p class="gb-match-countdown__label" data-gb-in="' . esc_attr__( 'Kickoff in', 'goboblo' ) . '"' . ( $live ? ' hidden' : '' ) . '>' . esc_html__( 'Kickoff', 'goboblo' ) . '</p>';
		if ( is_array( $venue ) ) {
			$html .= '<p class="gb-match-countdown__at"><time datetime="' . esc_attr( $item['utc'] ) . '">' . esc_html( self::when( $item, $venue ) ) . '</time></p>';
		}
		$html .= '<p class="gb-match-countdown__clock" hidden>' . rtrim( $clock ) . '</p>'
			. '<p class="gb-match-countdown__live"' . ( $live ? '' : ' hidden' ) . '>' . esc_html__( 'On now', 'goboblo' ) . '</p>'
			. '<p class="gb-ev-sr gb-match-countdown__say" aria-live="polite" aria-atomic="true" data-gb-soon="' . esc_attr__( 'Kickoff in 5 minutes', 'goboblo' ) . '"></p>'
			. '</div>';
		return $html;
	}

	/**
	 * The box's language ('' without a box).
	 *
	 * @param array $venue Venue context.
	 * @return string
	 */
	private static function box_lang( array $venue ) {
		return empty( $venue['box'] ) ? '' : $venue['box']['lang'];
	}

	/**
	 * ` data-lang="…"` for the embed loader, '' without a box.
	 *
	 * @param array $venue Venue context.
	 * @return string
	 */
	private static function data_lang( array $venue ) {
		$lang = self::box_lang( $venue );
		return '' !== $lang ? ' data-lang="' . esc_attr( $lang ) . '"' : '';
	}

	/**
	 * The plain "Book a table" address, in the box's language.
	 *
	 * @param array $venue Venue context.
	 * @return string
	 */
	private static function table_link( array $venue ) {
		return Goboblo_I18n::with_lang( $venue['book_url'], self::box_lang( $venue ) );
	}
}
