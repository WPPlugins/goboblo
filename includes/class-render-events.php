<?php
/**
 * HTML for the events boxes (SPEC 3 §7–§9): the events page block
 * (`goboblo/events`), one event (`goboblo/event`) and the page for one event.
 * Called only through Goboblo_Render (the one renderer), so block, shortcode, the
 * event page and the editor preview give the same HTML.
 *
 * - Everything is server HTML: titles, dates and times in the venue's local time,
 *   "Every Thursday", prices, the status and a button that follows the status.
 * - Book is a plain link to the date's own booking address on book.goboblo.com
 *   (the date is in the address). It carries data-goboblo-open="experiences",
 *   data-key, data-event, data-date and data-src so the embed loader can open it
 *   in place (SPEC 1 §5.2). Without JavaScript it is still a working link. Every link
 *   to book.goboblo.com has rel="nofollow": the booking box is noindex, not the venue's
 *   page (seo-master M3, 2026-11-17).
 * - The status, the dates and the JSON-LD come from the API as they are. An
 *   unknown status gets no label and no button.
 * - JSON-LD only on a page about one event (seo-master M1, 2026-11-17; Google: "Each
 *   event MUST have a unique URL (a leaf page) and markup on that URL"): the event's own
 *   page (Goboblo_Seo::head_jsonld()), or a block for one event when the plugin has no
 *   page for it. Never per row of a list.
 * - Every value is escaped where it is written. Descriptions keep their line breaks.
 * - Fixed class names gb-ev-* and the CSS variables --gb-* (assets/goboblo.css).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Events HTML.
 */
class Goboblo_Render_Events {

	/** Box counter, for unique ids on the page. */
	private static $count = 0;

	/** Events whose JSON-LD is already on the page (no duplicates). */
	private static $ld_done = array();

	/** How JSON-LD is encoded: nothing in it can end the script element (JSON_HEX_TAG, JSON_HEX_AMP). */
	const JSON_LD_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

	/**
	 * Forget what has been printed (a new page; also used by the tests).
	 */
	public static function reset() {
		self::$count   = 0;
		self::$ld_done = array();
	}

	/**
	 * Marks an event's JSON-LD as printed (the event page prints it in <head>).
	 *
	 * @param string $id Event id.
	 */
	public static function mark_ld( $id ) {
		self::$ld_done[ $id ] = true;
	}

	/*
	 * ── Arguments ──────────────────────────────────────────────────────────────
	 */

	/**
	 * Cleans the events box's arguments (block attributes or shortcode attributes).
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
		$layout   = isset( $a['layout'] ) && in_array( $a['layout'], array( 'posters', 'list' ), true ) ? $a['layout'] : 'posters';
		$featured = isset( $a['featured'] ) && is_scalar( $a['featured'] ) ? strtolower( trim( (string) $a['featured'] ) ) : 'auto';
		if ( 'auto' !== $featured && 'none' !== $featured && ! Goboblo_Events::is_ref( $featured ) ) {
			$featured = 'auto';
		}
		return array(
			'venue'              => isset( $a['venue'] ) && is_scalar( $a['venue'] ) ? trim( (string) $a['venue'] ) : '',
			'layout'             => $layout,
			'featured'           => $featured,
			'filters'            => $bool( 'filters', true ),
			// v2: only what comes after the calendar drawn above it on the page (the sports bar page's posters).
			'later'              => $bool( 'later', false ),
			'limit'              => self::whole( isset( $a['limit'] ) ? $a['limit'] : null, 1, Goboblo_Events::LIST_LIMIT, 12 ),
			'heading'            => $text( 'heading', 120 ),
			'intro'              => $text( 'intro', 400 ),
			'large_party'        => $bool( 'largeParty', false ),
			'large_party_title'  => $text( 'largePartyHeading', 120 ),
			'large_party_text'   => $text( 'largePartyText', 400 ),
			'large_party_button' => $text( 'largePartyButton', 60 ),
		) + self::look_args( $a );
	}

	/**
	 * A whole number from a block, shortcode or widget setting, kept between $min and $max.
	 * Not a number, or not a finite one, gives $default: a block's JSON and Elementor's number
	 * field can carry 1e400 (INF), and PHP 8.5 warns when INF or a float too big for an int is
	 * cast to an int (W2 tester, BÖR-2). The float is kept between $min and $max before it
	 * becomes an int, so the cast never warns. Ordinary values give what (int) and the clamp
	 * gave before ("3.7" → 3, "-2" → $min).
	 *
	 * @param mixed    $value   Raw value.
	 * @param int      $min     Smallest.
	 * @param int      $max     Largest.
	 * @param int|null $default For a value that isn't a finite number.
	 * @return int|null
	 */
	public static function whole( $value, $min, $max, $default ) {
		if ( null === $value || is_bool( $value ) || ! is_numeric( $value ) ) {
			return $default;
		}
		$f = (float) $value;
		if ( ! is_finite( $f ) ) {
			return $default;
		}
		return (int) max( $min, min( $max, $f ) );
	}

	/**
	 * Arguments shared by every box: look, accent, radius and the chosen language.
	 *
	 * @param array $a Raw arguments.
	 * @return array
	 */
	public static function look_args( array $a ) {
		$accent = isset( $a['accent'] ) && is_string( $a['accent'] ) ? strtolower( trim( $a['accent'] ) ) : '';
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $accent, $m ) ) {
			$accent = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		$radius = self::whole( isset( $a['radius'] ) ? $a['radius'] : null, 0, 40, null );
		return array(
			'look'   => isset( $a['look'] ) && 'goboblo' === $a['look'] ? 'goboblo' : 'inherit',
			'accent' => preg_match( '/^#[0-9a-f]{6}$/', $accent ) ? $accent : '',
			'radius' => $radius,
			// The box's language when the owner chose one ('' = the rule, SPEC 3 §6b).
			'lang'   => Goboblo_I18n::sanitize_choice( isset( $a['lang'] ) ? $a['lang'] : '' ),
		);
	}

	/*
	 * ── Small parts ────────────────────────────────────────────────────────────
	 */

	/**
	 * Category names.
	 *
	 * @param string $cat Category.
	 * @return string
	 */
	public static function category_name( $cat ) {
		$names = array(
			'sport' => __( 'Sport', 'goboblo' ),
			'quiz'  => __( 'Quiz', 'goboblo' ),
			'musik' => __( 'Music', 'goboblo' ),
			'mat'   => __( 'Food & drink', 'goboblo' ),
			'kurs'  => __( 'Classes', 'goboblo' ),
			'annat' => __( 'Other', 'goboblo' ),
		);
		return isset( $names[ $cat ] ) ? $names[ $cat ] : $names['annat'];
	}

	/**
	 * Visually hidden text (read by screen readers).
	 *
	 * @param string $text Plain text.
	 * @return string
	 */
	private static function sr( $text ) {
		return '<span class="gb-ev-sr">' . esc_html( $text ) . '</span>';
	}

	/**
	 * ` lang="…"` for the venue's own texts (titles, descriptions, names of prices
	 * and add-ons), which are shown as written: the venue's language, when it isn't
	 * the box's (WCAG 3.1.2). '' otherwise.
	 *
	 * @param array $venue Venue context (with the box).
	 * @return string
	 */
	public static function own_lang( array $venue ) {
		if ( empty( $venue['box'] ) ) {
			return '';
		}
		$lang = Goboblo_I18n::lang_attr( $venue['box']['venue_lang'], $venue['box']['lang'] );
		return '' !== $lang ? ' lang="' . esc_attr( $lang ) . '"' : '';
	}

	/**
	 * A venue's own text, escaped, in a span with its language when that differs.
	 *
	 * @param string $text  Plain text.
	 * @param array  $venue Venue context.
	 * @return string
	 */
	private static function own( $text, array $venue ) {
		$lang = self::own_lang( $venue );
		return '' !== $lang ? '<span' . $lang . '>' . esc_html( $text ) . '</span>' : esc_html( $text );
	}

	/**
	 * The box's language ('' without a box: links stay as they are).
	 *
	 * @param array $venue Venue context.
	 * @return string
	 */
	private static function box_lang( array $venue ) {
		return empty( $venue['box'] ) ? '' : $venue['box']['lang'];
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

	/**
	 * The words on a button to the table booking, in the box's language: "Book a table", or
	 * "Request a table" when the owner chose "request" for the guests in Goboblo (Settings →
	 * Booking; the booking box then says "Request a table" too). Only the table booking: an
	 * event's own Book (tickets and payment, button()) never changes.
	 *
	 * @param array $venue Venue context (Goboblo_Events::venue()) or a saved venue.
	 * @return string
	 */
	public static function table_text( array $venue ) {
		if ( isset( $venue['wording'] ) && 'request' === $venue['wording'] ) {
			return _x( 'Request a table', 'events box', 'goboblo' );
		}
		return _x( 'Book a table', 'events box', 'goboblo' );
	}

	/**
	 * ` data-lang="…"` for the embed loader (SPEC 1 §4), '' without a box.
	 *
	 * @param array $venue Venue context.
	 * @return string
	 */
	private static function data_lang( array $venue ) {
		$lang = self::box_lang( $venue );
		return '' !== $lang ? ' data-lang="' . esc_attr( $lang ) . '"' : '';
	}

	/**
	 * "Every Thursday" (weekday names in the venue's language).
	 *
	 * @param array $item   Item.
	 * @param array $venue  Venue context.
	 * @return string
	 */
	public static function recurrence( array $item, array $venue ) {
		if ( empty( $item['weekdays'] ) ) {
			return '';
		}
		$names = array();
		foreach ( $item['weekdays'] as $wd ) {
			$names[] = Goboblo_Format::name( $venue['locale'], 1, $wd );
		}
		/* translators: %s: day name(s) in the venue's language, e.g. "Thursday". */
		return sprintf( __( 'Every %s', 'goboblo' ), implode( ', ', $names ) );
	}

	/**
	 * A date with its time: "Thu, Nov 12 · 7:30 PM – 9:30 PM".
	 *
	 * @param array  $d     Clean date.
	 * @param array  $venue Venue context.
	 * @param bool   $long  Long names.
	 * @param string $sep   Between date and time (", " in text read aloud: some screen
	 *                      readers say "middle dot").
	 * @return string
	 */
	public static function when( array $d, array $venue, $long = false, $sep = ' · ' ) {
		$date = Goboblo_Format::date( $venue['locale'], $d['date'], $long, $venue['today'] );
		$time = Goboblo_Format::time_range( $venue['locale'], $d['time'], $d['date'], $d['ends_local'] );
		return '' !== $time ? $date . $sep . $time : $date;
	}

	/**
	 * The price line: "Free", "$45 per person", "From $20 per person".
	 *
	 * @param array $item  Item.
	 * @param array $venue Venue context.
	 * @return string '' for events without a price (calendar posts).
	 */
	public static function price( array $item, array $venue ) {
		if ( 'calendar' === $item['kind'] || ! $item['price'] ) {
			return '';
		}
		$p      = $item['price'];
		$prices = array( $p['from'] );
		foreach ( $p['tiers'] as $t ) {
			$prices[] = $t['minor'];
		}
		if ( 0 === max( $prices ) ) {
			return __( 'Free', 'goboblo' );
		}
		$amount = Goboblo_Format::money( $venue['locale'], $p['from'], $p['currency'] );
		/* translators: %s: amount. */
		$each = 'booking' === $p['unit'] ? sprintf( __( '%s per booking', 'goboblo' ), $amount ) : sprintf( __( '%s per person', 'goboblo' ), $amount );
		if ( count( array_unique( $prices ) ) > 1 ) {
			/* translators: %s: price, e.g. "$20 per person". */
			return sprintf( __( 'From %s', 'goboblo' ), $each );
		}
		return $each;
	}

	/**
	 * How the guest pays (the content API's `payment`, 2026-11-13), in the booking box's own
	 * words (apps/widget/src/EventDayCard.tsx payNow, onSite and deposit; ExperiencesView.tsx
	 * payOnSiteRest): "You pay when you book", "Paid on site", "$10 per person deposit when you
	 * book", and on the event's own panel "… · the rest is paid on site" (the same words as embed.js,
	 * apps/embed/src/i18n.ts). "free" adds nothing: the price line already says "Free", as before.
	 *
	 * '' (the box exactly as before) when the answer has no `payment` (an older API, or an item
	 * cleaned before 2026-11-13), for calendar posts and events without a price, for a deposit
	 * without its amount, and for "when you book" or "on site" when the price line says "Free"
	 * (the API never sends that; a free place is never paid for).
	 *
	 * @param array $item  Item.
	 * @param array $venue Venue context.
	 * @param bool  $panel The event's own panel: a deposit also says that the rest is paid on site.
	 * @return string
	 */
	public static function pay( array $item, array $venue, $panel = false ) {
		$pay = isset( $item['payment'] ) ? $item['payment'] : null;
		if ( null === $pay || 'free' === $pay || 'calendar' === $item['kind'] || ! $item['price'] ) {
			return '';
		}
		$p = $item['price'];
		if ( 'deposit' === $pay ) {
			if ( null === $item['deposit'] ) {
				return '';
			}
			$amount = Goboblo_Format::money( $venue['locale'], $item['deposit'], $p['currency'] );
			/* translators: %s: amount. The booking box's words for a deposit ("$10 per person deposit when you book"). */
			$line = 'booking' === $p['unit'] ? sprintf( __( '%s per booking deposit when you book', 'goboblo' ), $amount ) : sprintf( __( '%s per person deposit when you book', 'goboblo' ), $amount );
			/* translators: %s: the deposit line, e.g. "$10 per person deposit when you book". */
			return $panel ? sprintf( __( '%s · the rest is paid on site', 'goboblo' ), $line ) : $line;
		}
		$top = $p['from'];
		foreach ( $p['tiers'] as $t ) {
			$top = max( $top, $t['minor'] );
		}
		if ( 0 === $top ) {
			return '';
		}
		return 'on_site' === $pay ? __( 'Paid on site', 'goboblo' ) : __( 'You pay when you book', 'goboblo' );
	}

	/**
	 * The status label for a date (or the event's lead date).
	 *
	 * @param string $status Status from the API.
	 * @param int    $seats  Seats left (or null).
	 * @param array  $item   Item (sale start).
	 * @param array  $venue  Venue context.
	 * @return string '' for an unknown status.
	 */
	public static function status_text( $status, $seats, array $item, array $venue ) {
		switch ( $status ) {
			case 'bookable':
				return __( 'Seats available', 'goboblo' );
			case 'few_left':
				if ( is_int( $seats ) && $seats > 0 ) {
					/* translators: %d: seats left. The booking box's own words ("1 seat left", "3 seats left"). */
					return sprintf( _n( '%d seat left', '%d seats left', $seats, 'goboblo' ), $seats );
				}
				return __( 'Few seats left', 'goboblo' );
			case 'sold_out':
				return __( 'Sold out', 'goboblo' );
			case 'waitlist':
				return __( 'Full, waitlist open', 'goboblo' );
			case 'not_on_sale':
				$day = self::sale_day( $item, $venue );
				/* translators: %s: date the booking opens. */
				return '' !== $day ? sprintf( __( 'Booking opens %s', 'goboblo' ), $day ) : __( 'Booking opens soon', 'goboblo' );
			case 'drop_in':
				return __( 'Drop-in', 'goboblo' );
		}
		return '';
	}

	/**
	 * The day booking opens, in the venue's time zone and language.
	 *
	 * @param array $item  Item.
	 * @param array $venue Venue context.
	 * @return string
	 */
	private static function sale_day( array $item, array $venue ) {
		if ( '' === $item['sale_starts'] ) {
			return '';
		}
		$t = strtotime( $item['sale_starts'] );
		if ( false === $t ) {
			return '';
		}
		try {
			$date = wp_date( 'Y-m-d', $t, new DateTimeZone( $venue['timezone'] ) );
		} catch ( Exception $e ) {
			$date = gmdate( 'Y-m-d', $t );
		}
		return Goboblo_Format::date( $venue['locale'], $date, false, $venue['today'] );
	}

	/**
	 * The status label as HTML.
	 *
	 * @param string $status Status.
	 * @param int    $seats  Seats left.
	 * @param array  $item   Item.
	 * @param array  $venue  Venue context.
	 * @return string
	 */
	private static function status_html( $status, $seats, array $item, array $venue ) {
		$text = self::status_text( $status, $seats, $item, $venue );
		if ( '' === $text ) {
			return '';
		}
		return '<p class="gb-ev-status gb-ev-status--' . esc_attr( $status ) . '">' . esc_html( $text ) . '</p>';
	}

	/**
	 * The button that follows the status: Book (bookable, few left), Join the
	 * waitlist (waitlist), nothing otherwise. A plain link to the date's booking
	 * address, marked for the embed loader.
	 *
	 * @param array  $d     The date (status, link, occurrence).
	 * @param array  $item  Item.
	 * @param array  $venue Venue context.
	 * @param string $class Extra class.
	 * @return string
	 */
	public static function button( array $d, array $item, array $venue, $class = '' ) {
		if ( '' === $d['book_url'] ) {
			return '';
		}
		if ( in_array( $d['status'], array( 'bookable', 'few_left' ), true ) ) {
			$label = __( 'Book', 'goboblo' );
		} elseif ( 'waitlist' === $d['status'] ) {
			$label = __( 'Join the waitlist', 'goboblo' );
		} else {
			return '';
		}
		$data = ' data-goboblo-open="experiences" data-key="' . esc_attr( $venue['key'] ) . '"';
		if ( '' !== $d['occurrence'] ) {
			$data .= ' data-event="' . esc_attr( $d['occurrence'] ) . '"';
		}
		$data .= ' data-date="' . esc_attr( $d['date'] ) . '"' . self::data_lang( $venue ) . ' data-src="own_site"';
		// Book opens the booking box in the box's language (the link's lang; the embed
		// loader reads data-lang). data-src: the API's bookUrl carries src=own_site, and
		// the loader builds the frame from data-*, so the frame keeps the same channel.
		// Only here: "Book a table" (data-goboblo-open="booking") has no src in its
		// address and gets no data-src.
		return '<a class="gb-ev-btn' . ( '' !== $class ? ' ' . esc_attr( $class ) : '' ) . '" href="' . esc_url( Goboblo_I18n::with_lang( $d['book_url'], self::box_lang( $venue ) ) ) . '"' . $data . ' rel="nofollow"><span>' . esc_html( $label ) . '</span>'
			. '<span class="gb-ev-sr"> ' . self::own( $item['title'], $venue ) . esc_html( ', ' . self::when( $d, $venue, false, ', ' ) ) . '</span></a>';
	}

	/**
	 * The image (or the poster) with fixed size, so nothing jumps while it loads.
	 *
	 * @param array  $item  Item.
	 * @param string $ratio "4/3" or "16/9".
	 * @param bool   $lazy  Lazy load.
	 * @return string
	 */
	private static function image( array $item, $ratio = '4/3', $lazy = true ) {
		$src = '' !== $item['image'] ? $item['image'] : $item['poster'];
		if ( '' === $src ) {
			return '';
		}
		$w = 960;
		$h = '16/9' === $ratio ? 540 : 720;
		return '<img class="gb-ev-img' . ( '' === $item['image'] ? ' gb-ev-img--poster' : '' ) . '" src="' . esc_url( $src ) . '" alt="" width="' . $w . '" height="' . $h . '"'
			. ( $lazy ? ' loading="lazy"' : ' fetchpriority="high"' ) . ' decoding="async" />';
	}

	/**
	 * Description: escaped, blank lines become paragraphs, line breaks are kept.
	 *
	 * @param string $text Plain text.
	 * @return string
	 */
	public static function prose( $text ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$out  = '';
		foreach ( preg_split( '/\n\s*\n/', trim( $text ) ) as $para ) {
			if ( '' === trim( $para ) ) {
				continue;
			}
			$out .= '<p>' . implode( '<br />', array_map( 'esc_html', explode( "\n", trim( $para ) ) ) ) . '</p>';
		}
		return $out;
	}

	/**
	 * A short plain excerpt (for the featured event and meta descriptions).
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	public static function excerpt( $text, $max = 160 ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
		$max  = max( 2, (int) $max );
		if ( ! preg_match( '/^.{' . $max . '}./us', $text ) ) {
			return $text; // At most $max characters.
		}
		preg_match( '/^.{0,' . ( $max - 1 ) . '}/us', $text, $m );
		$cut = $m[0];
		$sp  = strrpos( $cut, ' ' );
		if ( false !== $sp && $sp > strlen( $cut ) / 2 ) {
			$cut = substr( $cut, 0, $sp );
		}
		return rtrim( $cut, ' ,.;:-' ) . '…';
	}

	/**
	 * The JSON-LD of an event, exactly as the API sent it, written so that nothing
	 * in it can end the script element (JSON_HEX_TAG: < and > as <, >).
	 * Printed once per event per page.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	public static function jsonld( array $item ) {
		$ld = self::jsonld_data( $item );
		return null === $ld ? '' : '<script type="application/ld+json">' . wp_json_encode( $ld, self::JSON_LD_FLAGS ) . '</script>';
	}

	/**
	 * The event's JSON-LD to print (Goboblo_Seo::head_jsonld() encodes it where it prints it), or
	 * null: none, already printed on this page, or not encodable. Counts as printed.
	 *
	 * @param array $item Item.
	 * @return array|null
	 */
	public static function jsonld_data( array $item ) {
		if ( ! $item['ld'] || isset( self::$ld_done[ $item['id'] ] ) || ! is_string( wp_json_encode( $item['ld'], self::JSON_LD_FLAGS ) ) ) {
			return null;
		}
		self::$ld_done[ $item['id'] ] = true;
		return $item['ld'];
	}

	/**
	 * Black or white ink for a custom accent (the better contrast).
	 *
	 * @param string $hex "#rrggbb".
	 * @return string
	 */
	public static function ink_for( $hex ) {
		$lum = function ( $c ) {
			$c = $c / 255;
			return $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		};
		$l = 0.2126 * $lum( hexdec( substr( $hex, 1, 2 ) ) ) + 0.7152 * $lum( hexdec( substr( $hex, 3, 2 ) ) ) + 0.0722 * $lum( hexdec( substr( $hex, 5, 2 ) ) );
		return ( $l + 0.05 ) / 0.05 >= 1.05 / ( $l + 0.05 ) ? '#000000' : '#ffffff';
	}

	/**
	 * The wrapper's class and style for the look (SPEC 3 §9).
	 *
	 * @param array  $args  Look args.
	 * @param array  $venue Venue context.
	 * @param string $kind  "events" | "event" | "page".
	 * @return array array( class, style ).
	 */
	public static function look( array $args, array $venue, $kind ) {
		$theme = is_array( $venue['theme'] ) ? $venue['theme'] : array();
		$vars  = array();
		$class = 'gb-ev gb-ev--' . $kind . ' gb-ev--' . $args['look'];
		if ( '' !== $args['accent'] ) {
			$vars['--gb-accent']     = $args['accent'];
			$vars['--gb-accent-ink'] = self::ink_for( $args['accent'] );
		} elseif ( ! empty( $theme['accent'] ) ) {
			$vars['--gb-accent']     = $theme['accent'];
			$vars['--gb-accent-ink'] = $theme['accent_ink'];
		}
		if ( isset( $vars['--gb-accent'] ) ) {
			$class .= ' gb-ev--accent';
		}
		$radius = null !== $args['radius'] ? $args['radius'] : ( isset( $theme['radius'] ) ? $theme['radius'] : null );
		if ( null !== $radius ) {
			$vars['--gb-radius'] = $radius . 'px';
		}
		if ( 'goboblo' === $args['look'] && ! empty( $theme['bg'] ) ) {
			foreach ( array( 'bg', 'text', 'surface', 'line', 'muted' ) as $k ) {
				if ( '' !== $theme[ $k ] ) {
					$vars[ '--gb-' . $k ] = $theme[ $k ];
				}
			}
			if ( '' !== $theme['font'] ) {
				$vars['--gb-font'] = $theme['font'];
			}
			if ( $theme['dark'] ) {
				$class .= ' gb-ev--dark';
			}
		}
		$style = '';
		foreach ( $vars as $k => $v ) {
			$style .= $k . ':' . $v . ';';
		}
		return array( $class, $style );
	}

	/**
	 * The wrapper's opening tag.
	 *
	 * @param array  $args  Args (wrapper = "block" inside a block render).
	 * @param array  $look  array( class, style ).
	 * @param string $id    Element id.
	 * @return string
	 */
	public static function open( array $args, array $look, $id ) {
		$attrs = array(
			'class' => $look[0],
			'id'    => $id,
		);
		/**
		 * Extra classes for a box's wrapper. None by default; a page builder marks the boxes
		 * it draws (elementor/class-elementor.php: the owner's own button colour, and the
		 * theme's fonts or colours when Elementor leaves them to the theme).
		 *
		 * @param string[] $classes Extra classes.
		 * @param array    $args    The box's arguments (look, accent, radius, lang, …).
		 * @param string   $class   The box's own classes ("gb-ev gb-ev--page …").
		 */
		$extra = apply_filters( 'goboblo_box_classes', array(), $args, $look[0] );
		$extra = is_array( $extra ) ? array_values( array_filter( array_map( 'sanitize_html_class', array_filter( $extra, 'is_string' ) ) ) ) : array();
		if ( $extra ) {
			$attrs['class'] .= ' ' . implode( ' ', $extra );
		}
		if ( '' !== $look[1] ) {
			$attrs['style'] = $look[1];
		}
		if ( ! empty( $args['box'] ) ) {
			// The box's language, when it isn't the page's (WCAG 3.1.2).
			$lang = Goboblo_I18n::lang_attr( $args['box']['lang'], $args['box']['page'], $args['box']['locale'] );
			if ( '' !== $lang ) {
				$attrs['lang'] = $lang;
			}
		}
		if ( ! empty( $args['block'] ) && function_exists( 'get_block_wrapper_attributes' ) && class_exists( 'WP_Block_Supports' ) && null !== WP_Block_Supports::$block_to_render ) {
			$wrap = get_block_wrapper_attributes( $attrs );
			// The block's default width ("wide") must reach the page as well as the editor.
			// WordPress 6.3 only adds the class for a saved value, and a block saves nothing
			// when the value is the default. Newer versions add it themselves.
			$block = WP_Block_Supports::$block_to_render;
			$type  = WP_Block_Type_Registry::get_instance()->get_registered( isset( $block['blockName'] ) ? $block['blockName'] : '' );
			$align = $type && isset( $type->attributes['align']['default'] ) ? $type->attributes['align']['default'] : '';
			if ( in_array( $align, array( 'wide', 'full' ), true ) && ! isset( $block['attrs']['align'] ) && false === strpos( $wrap, 'align' . $align ) ) {
				$attrs['class'] .= ' align' . $align;
				$wrap            = get_block_wrapper_attributes( $attrs );
			}
			return '<div ' . $wrap . '>';
		}
		$html = '<div';
		foreach ( $attrs as $k => $v ) {
			$html .= ' ' . $k . '="' . esc_attr( $v ) . '"';
		}
		return $html . '>';
	}

	/**
	 * The "Booking by Goboblo" line (only when switched on in the settings).
	 *
	 * @return string
	 */
	public static function credit() {
		if ( ! Goboblo_Render::show_credit() ) {
			return '';
		}
		$link = '<a href="' . esc_url( 'https://goboblo.com/?utm_source=wordpress&utm_medium=plugin' ) . '" rel="nofollow noopener">Goboblo</a>';
		/* translators: %s: the word "Goboblo" as a link. */
		return '<p class="gb-ev-credit">' . sprintf( esc_html_x( 'Booking by %s', 'events box', 'goboblo' ), $link ) . '</p>';
	}

	/**
	 * The plain "Book a table" link, shown when Goboblo can't be reached and nothing
	 * is cached, or when the venue is closed (SPEC 3 §6). Never an error.
	 *
	 * @param string $key   Venue key.
	 * @param array  $args  Args.
	 * @param string $kind  Box kind.
	 * @return string
	 */
	public static function fallback( $key, array $args, $kind ) {
		$saved = Goboblo_Settings::venue( $key );
		$url   = Goboblo_Events::table_url( $key, $saved ? $saved['slug'] : '' );
		if ( ! empty( $args['box'] ) ) {
			$url = Goboblo_I18n::with_lang( $url, $args['box']['lang'] );
		}
		$open = self::open(
			$args,
			array( 'gb-ev gb-ev--' . $kind . ' gb-ev--fallback', '' ),
			'gb-ev-' . ( ++self::$count )
		);
		return $open . '<p class="gb-ev-fallback"><a class="gb-ev-btn" href="' . esc_url( $url ) . '" rel="nofollow"><span>' . esc_html( self::table_text( $saved ? $saved : array() ) ) . '</span></a></p></div>';
	}

	/*
	 * ── Pieces of the events page ──────────────────────────────────────────────
	 */

	/**
	 * A card (posters layout, "more events").
	 *
	 * @param array $item  Item.
	 * @param array $venue Venue context.
	 * @param int   $h     Heading level.
	 * @param bool  $pages Link to the event page.
	 * @return string
	 */
	public static function card( array $item, array $venue, $h, $pages ) {
		$lead = $item['lead'];
		$rec  = self::recurrence( $item, $venue );
		$when = self::when( $lead, $venue );
		if ( '' !== $rec ) {
			/* translators: %s: date and time of the next time. */
			$when = sprintf( __( 'Next: %s', 'goboblo' ), $when );
		}
		$price = self::price( $item, $venue );
		$pay   = self::pay( $item, $venue );
		if ( '' !== $pay ) {
			// As the booking box's event card: "450 kr per person · Paid on site".
			$price .= ' · ' . $pay;
		}
		$title = esc_html( $item['title'] );
		if ( $pages ) {
			$title = '<a class="gb-ev-link" href="' . esc_url( Goboblo_Events::event_url( $item['slug'] ) ) . '">' . $title . '</a>';
		}
		$wd   = Goboblo_Format::name( $venue['locale'], 0, Goboblo_Format::weekday_of( $lead['date'] ) );
		$html = '<li class="gb-ev-card">'
			. '<div class="gb-ev-media">' . self::image( $item )
			. '<p class="gb-ev-badge" aria-hidden="true"><span>' . esc_html( $wd ) . '</span><b>' . (int) substr( $lead['date'], 8, 2 ) . '</b></p>'
			. ( '' !== $rec ? '<p class="gb-ev-tag">' . esc_html( $rec ) . '</p>' : '' )
			. '</div><div class="gb-ev-body">'
			. '<h' . $h . ' class="gb-ev-name"' . self::own_lang( $venue ) . '>' . $title . '</h' . $h . '>'
			. '<p class="gb-ev-when">' . esc_html( $when ) . '</p>'
			. ( '' !== $price ? '<p class="gb-ev-price">' . esc_html( $price ) . '</p>' : '' )
			. '<div class="gb-ev-foot">' . self::status_html( $item['status'], $lead['seats'], $item, $venue ) . self::button( self::lead_date( $item ), $item, $venue ) . '</div>'
			. '</div></li>';
		return $html;
	}

	/**
	 * The lead date with the item's status and link (what the button follows).
	 *
	 * @param array $item Item.
	 * @return array
	 */
	private static function lead_date( array $item ) {
		$d             = $item['lead'];
		$d['status']   = $item['status'];
		$d['book_url'] = '' !== $d['book_url'] ? $d['book_url'] : $item['book_url'];
		return $d;
	}

	/**
	 * A row (list layout).
	 *
	 * @param array $item  Item.
	 * @param array $d     The date the row is about.
	 * @param array $venue Venue context.
	 * @param int   $h     Heading level.
	 * @param bool  $pages Link to the event page.
	 * @return string
	 */
	private static function row( array $item, array $d, array $venue, $h, $pages ) {
		$title = esc_html( $item['title'] );
		if ( $pages ) {
			$title = '<a class="gb-ev-link" href="' . esc_url( Goboblo_Events::event_url( $item['slug'] ) ) . '">' . $title . '</a>';
		}
		$rec   = self::recurrence( $item, $venue );
		$price = self::price( $item, $venue );
		$line  = self::when( $d, $venue );
		$bits  = array_filter( array( $line, $rec, $price, self::pay( $item, $venue ) ) );
		$start = '<p class="gb-ev-row__date" aria-hidden="true"><span>' . esc_html( Goboblo_Format::name( $venue['locale'], 0, Goboblo_Format::weekday_of( $d['date'] ) ) ) . '</span><b>' . (int) substr( $d['date'], 8, 2 ) . '</b><span>' . esc_html( Goboblo_Format::name( $venue['locale'], 2, (int) substr( $d['date'], 5, 2 ) - 1 ) ) . '</span></p>';
		return '<li class="gb-ev-row">' . $start
			. '<div class="gb-ev-row__main"><h' . $h . ' class="gb-ev-name"' . self::own_lang( $venue ) . '>' . $title . '</h' . $h . '>'
			. '<p class="gb-ev-when">' . esc_html( implode( ' · ', $bits ) ) . '</p></div>'
			. '<div class="gb-ev-row__end">' . self::status_html( $d['status'], $d['seats'], $item, $venue ) . self::button( $d, $item, $venue ) . '</div></li>';
	}

	/**
	 * The featured event (top of the page).
	 *
	 * @param array $item  Item.
	 * @param array $venue Venue context.
	 * @param int   $h     Heading level.
	 * @param bool  $pages Link to the event page.
	 * @param string $id   Element id prefix.
	 * @return string
	 */
	private static function featured( array $item, array $venue, $h, $pages, $id ) {
		$lead  = $item['lead'];
		$url   = $pages ? Goboblo_Events::event_url( $item['slug'] ) : '';
		$title = '' !== $url ? '<a class="gb-ev-link" href="' . esc_url( $url ) . '">' . esc_html( $item['title'] ) . '</a>' : esc_html( $item['title'] );
		$facts = array_filter(
			array(
				self::price( $item, $venue ),
				self::pay( $item, $venue ),
				self::recurrence( $item, $venue ),
				self::party( $item ),
			)
		);
		$html  = '<article class="gb-ev-feat" aria-labelledby="' . esc_attr( $id ) . '-feat">'
			. '<div class="gb-ev-media">' . self::image( $item, '4/3', false ) . '</div>'
			. '<div class="gb-ev-feat__body">'
			. '<p class="gb-ev-kicker">' . esc_html__( 'Featured', 'goboblo' ) . ' · ' . esc_html( self::when( $lead, $venue ) ) . '</p>'
			. '<h' . $h . ' class="gb-ev-name" id="' . esc_attr( $id ) . '-feat"' . self::own_lang( $venue ) . '>' . $title . '</h' . $h . '>'
			. ( '' !== $item['description'] ? '<p class="gb-ev-desc"' . self::own_lang( $venue ) . '>' . esc_html( self::excerpt( $item['description'], 180 ) ) . '</p>' : '' );
		if ( $facts ) {
			$html .= '<ul class="gb-ev-facts">';
			foreach ( $facts as $f ) {
				$html .= '<li>' . esc_html( $f ) . '</li>';
			}
			$html .= '</ul>';
		}
		$html .= self::status_html( $item['status'], $lead['seats'], $item, $venue )
			. '<div class="gb-ev-actions">' . self::button( self::lead_date( $item ), $item, $venue )
			. ( '' !== $url ? '<a class="gb-ev-btn gb-ev-btn--ghost" href="' . esc_url( $url ) . '"><span>' . esc_html__( 'Details', 'goboblo' ) . '</span><span class="gb-ev-sr"> ' . self::own( $item['title'], $venue ) . '</span></a>' : '' )
			. '</div></div></article>';
		return $html;
	}

	/**
	 * "2–6 people per booking", "Up to 8 people per booking" …
	 *
	 * @param array $item Item.
	 * @return string
	 */
	public static function party( array $item ) {
		if ( ! $item['party'] ) {
			return '';
		}
		$min = $item['party']['min'];
		$max = $item['party']['max'];
		if ( null !== $max && $max === $min ) {
			/* translators: %d: people. */
			return sprintf( _n( '%d person per booking', '%d people per booking', $max, 'goboblo' ), $max );
		}
		if ( null !== $max && $min > 1 ) {
			/* translators: 1: fewest people, 2: most people. */
			return sprintf( __( '%1$d–%2$d people per booking', 'goboblo' ), $min, $max );
		}
		if ( null !== $max ) {
			/* translators: %d: most people. */
			return sprintf( __( 'Up to %d people per booking', 'goboblo' ), $max );
		}
		if ( $min > 1 ) {
			/* translators: %d: fewest people. */
			return sprintf( __( 'At least %d people per booking', 'goboblo' ), $min );
		}
		return '';
	}

	/**
	 * The category chips: links, so they work without JavaScript. Only categories
	 * that have events, and only when there are at least two.
	 *
	 * @param array  $items    All items.
	 * @param string $current  Selected category ('' = all).
	 * @param string $id       Box id (the links come back to the box).
	 * @return string
	 */
	private static function filters( array $items, $current, $id ) {
		$counts = array();
		foreach ( $items as $item ) {
			$counts[ $item['category'] ] = isset( $counts[ $item['category'] ] ) ? $counts[ $item['category'] ] + 1 : 1;
		}
		if ( count( $counts ) < 2 ) {
			return '';
		}
		$base = self::base_url();
		$html = '<nav class="gb-ev-filters" aria-label="' . esc_attr__( 'Event types', 'goboblo' ) . '"><ul class="gb-ev-chips">';
		$all  = array( '' => count( $items ) );
		foreach ( Goboblo_Events::CATEGORIES as $cat ) {
			if ( isset( $counts[ $cat ] ) ) {
				$all[ $cat ] = $counts[ $cat ];
			}
		}
		foreach ( $all as $cat => $n ) {
			$url   = ( '' === $cat ? $base : add_query_arg( Goboblo_Events::CATEGORY_VAR, $cat, $base ) ) . '#' . $id;
			$name  = '' === $cat ? __( 'All', 'goboblo' ) : self::category_name( $cat );
			$html .= '<li><a class="gb-ev-chip" href="' . esc_url( $url ) . '"' . ( $current === $cat ? ' aria-current="page"' : '' ) . '>' . esc_html( $name ) . ' <span class="gb-ev-count">' . (int) $n . '</span></a></li>';
		}
		return $html . '</ul></nav>';
	}

	/**
	 * The current page's address without the category (filter links, "see all").
	 *
	 * @return string
	 */
	public static function base_url() {
		$id = (int) get_queried_object_id();
		if ( $id > 0 && is_singular() ) {
			$url = get_permalink( $id );
		} else {
			// The address asked for, on the site's own scheme and host. (home_url() with
			// the request path would repeat the folder of a site in a subfolder.)
			$home   = wp_parse_url( home_url( '/' ) );
			$origin = ( isset( $home['scheme'] ) ? $home['scheme'] : 'http' ) . '://' . ( isset( $home['host'] ) ? $home['host'] : '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
			$uri    = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
			$url    = $origin . ( 0 === strpos( $uri, '/' ) ? $uri : '/' . $uri );
		}
		return remove_query_arg( Goboblo_Events::CATEGORY_VAR, (string) $url );
	}

	/**
	 * The category asked for in the address ('' = all).
	 *
	 * @return string
	 */
	public static function current_category() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, nothing is changed: the guest's filter link, checked against a fixed list.
		$cat = isset( $_GET[ Goboblo_Events::CATEGORY_VAR ] ) && is_string( $_GET[ Goboblo_Events::CATEGORY_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ Goboblo_Events::CATEGORY_VAR ] ) ) : '';
		return in_array( $cat, Goboblo_Events::CATEGORIES, true ) ? $cat : '';
	}

	/**
	 * Picks the featured event: auto = the next one you can book with an image,
	 * otherwise the next one you can book, otherwise the next one. Or a chosen one.
	 *
	 * @param array  $items Items.
	 * @param string $want  auto | none | slug or id.
	 * @return int|null Index in $items.
	 */
	public static function pick_featured( array $items, $want ) {
		if ( 'none' === $want || empty( $items ) ) {
			return null;
		}
		if ( 'auto' !== $want ) {
			$prefix = preg_match( '/-([0-9a-f]{6})$/', $want, $m ) ? $m[1] : substr( $want, 0, 6 );
			foreach ( $items as $i => $item ) {
				if ( $item['id'] === $want || $item['slug'] === $want ) {
					return $i;
				}
			}
			foreach ( $items as $i => $item ) {
				if ( 0 === strpos( $item['id'], $prefix ) ) {
					return $i;
				}
			}
			return null;
		}
		$open = array( 'bookable', 'few_left' );
		foreach ( $items as $i => $item ) {
			if ( in_array( $item['status'], $open, true ) && '' !== $item['image'] ) {
				return $i;
			}
		}
		foreach ( $items as $i => $item ) {
			if ( in_array( $item['status'], $open, true ) ) {
				return $i;
			}
		}
		return 0;
	}

	/*
	 * ── The boxes ──────────────────────────────────────────────────────────────
	 */

	/**
	 * Venue context with "today" (the venue's date) and the box's language.
	 *
	 * Dates, times and amounts are written in the box's language and form
	 * (Goboblo_I18n::box(): "sv-SE", "en-US" …), in the venue's time zone and
	 * currency. Without a box (the editor's event picker) in the venue's own locale.
	 *
	 * @param array      $venue Venue context from Goboblo_Events::venue().
	 * @param array      $list  The events answer (its time zone and currency win).
	 * @param array|null $box   The box's language (Goboblo_I18n::box()).
	 * @return array
	 */
	public static function context( array $venue, array $list, $box = null ) {
		if ( ! empty( $list['ok'] ) ) {
			$venue['locale']   = $list['locale'];
			$venue['timezone'] = $list['timezone'];
			$venue['currency'] = $list['currency'];
		}
		$venue['box'] = is_array( $box ) ? $box : null;
		if ( $venue['box'] ) {
			$venue['locale'] = $box['locale'];
		}
		$venue['today'] = Goboblo_Format::today( $venue['timezone'] );
		return $venue;
	}

	/**
	 * The events page block.
	 *
	 * @param string $key   Venue key.
	 * @param array  $args  Clean args (args()).
	 * @return string
	 */
	public static function events( $key, array $args ) {
		$list = Goboblo_Events::events( $key );
		if ( ! $list['ok'] || $list['closed'] ) {
			return self::fallback( $key, $args, 'events' );
		}
		$venue = self::context( Goboblo_Events::venue( $key ), $list, isset( $args['box'] ) ? $args['box'] : null );
		$pages = Goboblo_Events::has_pages( $key );
		$all   = $list['items'];
		$until = $args['later'] ? Goboblo_Calendar::drawn_until( $key ) : '';
		if ( '' !== $until ) {
			$all = array_values(
				array_filter(
					$all,
					function ( $item ) use ( $until ) {
						return $item['lead']['date'] >= $until;
					}
				)
			);
			if ( ! $all ) {
				// Everything is in the calendar above: nothing more to show (a marked section is hidden).
				return '';
			}
		}
		$cat   = $args['filters'] ? self::current_category() : '';
		$shown = '' === $cat ? $all : array_values(
			array_filter(
				$all,
				function ( $item ) use ( $cat ) {
					return $item['category'] === $cat;
				}
			)
		);
		$id    = 'gb-ev-' . ( ++self::$count );
		$look  = self::look( $args, $venue, 'events' );
		$hero  = '' !== $args['heading'] || '' !== $args['intro'];
		$h     = $hero ? 3 : 2;
		$html  = self::open( $args, array( $look[0] . ' gb-ev--' . $args['layout'], $look[1] ), $id );

		if ( $hero ) {
			/* translators: %s: venue name. */
			$html .= '<header class="gb-ev-hero"><p class="gb-ev-kicker">' . esc_html( sprintf( __( 'Events at %s', 'goboblo' ), $venue['name'] ) ) . '</p>'
				. ( '' !== $args['heading'] ? '<h2 class="gb-ev-title">' . esc_html( $args['heading'] ) . '</h2>' : '' )
				. ( '' !== $args['intro'] ? '<p class="gb-ev-intro">' . esc_html( $args['intro'] ) . '</p>' : '' )
				. '</header>';
		}
		if ( $args['filters'] ) {
			$html .= self::filters( $all, $cat, $id );
		}

		if ( empty( $shown ) ) {
			$html .= '<div class="gb-ev-empty">';
			if ( '' !== $cat && ! empty( $all ) ) {
				$html .= '<p>' . esc_html__( 'Nothing in this category right now.', 'goboblo' ) . '</p><p><a href="' . esc_url( self::base_url() . '#' . $id ) . '">' . esc_html__( 'See all events', 'goboblo' ) . '</a></p>';
			} else {
				$html .= '<p>' . esc_html__( 'No events coming up right now.', 'goboblo' ) . '</p>';
				if ( $venue['booking'] ) {
					$html .= '<p><a class="gb-ev-btn" href="' . esc_url( self::table_link( $venue ) ) . '" data-goboblo-open="booking" data-key="' . esc_attr( $key ) . '"' . self::data_lang( $venue ) . ' rel="nofollow"><span>' . esc_html( self::table_text( $venue ) ) . '</span></a></p>';
				}
			}
			$html .= '</div>';
		} else {
			$feat = '' === $cat ? self::pick_featured( $shown, $args['featured'] ) : null;
			if ( null !== $feat ) {
				$html .= self::featured( $shown[ $feat ], $venue, $h, $pages, $id );
				$rest  = $shown;
				unset( $rest[ $feat ] );
				$rest = array_values( $rest );
			} else {
				$rest = $shown;
			}
			$rest = array_slice( $rest, 0, $args['limit'] );
			if ( $rest ) {
				if ( 'list' === $args['layout'] ) {
					$html .= '<ul class="gb-ev-rows">';
					foreach ( $rest as $item ) {
						$html .= self::row( $item, self::lead_date( $item ), $venue, $h, $pages );
					}
					$html .= '</ul>';
				} else {
					$html .= '<ul class="gb-ev-grid">';
					foreach ( $rest as $item ) {
						$html .= self::card( $item, $venue, $h, $pages );
					}
					$html .= '</ul>';
				}
			}
		}

		if ( $args['large_party'] && $venue['booking'] ) {
			$title  = '' !== $args['large_party_title'] ? $args['large_party_title'] : __( 'Planning something bigger?', 'goboblo' );
			$button = '' !== $args['large_party_button'] ? $args['large_party_button'] : self::table_text( $venue );
			$html  .= '<aside class="gb-ev-hire" aria-labelledby="' . esc_attr( $id ) . '-hire"><div><h' . ( $h - ( $hero ? 1 : 0 ) ) . ' class="gb-ev-name" id="' . esc_attr( $id ) . '-hire">' . esc_html( $title ) . '</h' . ( $h - ( $hero ? 1 : 0 ) ) . '>'
				. ( '' !== $args['large_party_text'] ? '<p>' . esc_html( $args['large_party_text'] ) . '</p>' : '' )
				. '</div><a class="gb-ev-btn gb-ev-btn--ghost" href="' . esc_url( self::table_link( $venue ) ) . '" data-goboblo-open="booking" data-key="' . esc_attr( $key ) . '"' . self::data_lang( $venue ) . ' rel="nofollow"><span>' . esc_html( $button ) . '</span></a></aside>';
		}
		$html .= self::credit();
		return $html . '</div>';
	}

	/**
	 * One event: as a block on any page, or as the event's own page.
	 *
	 * @param string $key   Venue key.
	 * @param array  $res   The event answer (Goboblo_Events::event()).
	 * @param array  $args  Look args + mode ("block" | "page") + block flag.
	 * @return string
	 */
	public static function event( $key, array $res, array $args ) {
		$page  = isset( $args['mode'] ) && 'page' === $args['mode'];
		$item  = $res['item'];
		$venue = self::context( Goboblo_Events::venue( $key ), $res, isset( $args['box'] ) ? $args['box'] : null );
		$pages = Goboblo_Events::has_pages( $key );
		$id    = 'gb-ev-' . ( ++self::$count );
		$look  = self::look( $args, $venue, $page ? 'page' : 'event' );
		$h     = $page ? 2 : 3;
		$html  = self::open( $args, $look, $id );
		$back  = Goboblo_Events::events_page_url();

		if ( 'past' === $item['status'] || empty( $item['lead'] ) ) {
			$html .= '<div class="gb-ev-empty"><p>' . esc_html__( 'This event is over.', 'goboblo' ) . '</p><p>'
				. ( '' !== $back && $pages ? '<a href="' . esc_url( $back ) . '">' . esc_html__( 'See what’s on', 'goboblo' ) . '</a>' : ( $venue['booking'] ? '<a class="gb-ev-btn" href="' . esc_url( self::table_link( $venue ) ) . '"' . self::data_lang( $venue ) . ' rel="nofollow"><span>' . esc_html( self::table_text( $venue ) ) . '</span></a>' : '' ) )
				. '</p></div></div>';
			return $html;
		}

		$lead  = $item['lead'];
		$rec   = self::recurrence( $item, $venue );
		$price = self::price( $item, $venue );
		$time  = Goboblo_Format::time_range( $venue['locale'], $lead['time'], $lead['date'], $lead['ends_local'] );

		if ( $page && '' !== $back ) {
			$html .= '<p class="gb-ev-back"><a href="' . esc_url( $back ) . '"><span aria-hidden="true">← </span>' . esc_html__( 'All events', 'goboblo' ) . '</a></p>';
		}
		// Order: picture, title, facts, booking panel, description, place. On a phone
		// the dates and Book come right after the facts; on a wide screen the panel
		// sits in its own column (CSS grid), so the reading order is the same.
		$html .= '<div class="gb-ev-detail">';
		if ( $page && ! Goboblo_Seo::title_shown() ) {
			// The theme didn't show the event's name as the page title (it hides the
			// title, or prints it without the_title): the page's h1 is ours. While
			// WordPress buffers the page it carries a mark (Goboblo_Seo::finish_page()).
			$html .= '<h1 class="gb-ev-dtitle"' . Goboblo_Seo::h1_mark() . self::own_lang( $venue ) . '>' . esc_html( $item['title'] ) . '</h1>';
		}
		$img = self::image( $item, '16/9', false );
		if ( '' !== $img ) {
			$html .= '<div class="gb-ev-media gb-ev-media--wide">' . $img . '</div>';
		}
		if ( ! $page ) {
			$title = esc_html( $item['title'] );
			if ( $pages ) {
				$title = '<a class="gb-ev-link" href="' . esc_url( Goboblo_Events::event_url( $item['slug'] ) ) . '">' . $title . '</a>';
			}
			$html .= '<h2 class="gb-ev-dtitle"' . self::own_lang( $venue ) . '>' . $title . '</h2>';
		}
		$meta = array_filter(
			array(
				'' !== $rec ? $rec : Goboblo_Format::date( $venue['locale'], $lead['date'], true, $venue['today'] ),
				$time,
				$venue['name'],
				self::party( $item ),
			)
		);
		$html .= '<ul class="gb-ev-meta">';
		foreach ( $meta as $m ) {
			$html .= '<li>' . esc_html( $m ) . '</li>';
		}
		$html .= '</ul>' . self::panel( $item, $venue, $h, $id, $key );
		// What comes after the dates: the description, Book for the phone, and the place.
		// On a phone, Book stays in reach at the bottom of the screen while the guest reads
		// the description (bar()). It stands before the place, so it can only lie over the
		// description's text, never over "Directions" or anything else you can press.
		$rest = '';
		if ( '' !== $item['description'] ) {
			$rest .= '<div class="gb-ev-prose"' . self::own_lang( $venue ) . '>' . self::prose( $item['description'] ) . '</div>'
				. ( false !== strpos( $look[0], 'gb-ev--accent' ) ? self::bar( $item, $venue, $id ) : '' );
		}
		if ( $page && ( '' !== $venue['address'] || $venue['geo'] ) ) {
			$lines = array_filter( array_map( 'trim', explode( "\n", $venue['address'] ) ) );
			$q     = $venue['geo'] ? $venue['geo'][0] . ',' . $venue['geo'][1] : $venue['name'] . ', ' . implode( ', ', $lines );
			$rest .= '<section class="gb-ev-where" aria-labelledby="' . esc_attr( $id ) . '-where"><h' . $h . ' class="gb-ev-h" id="' . esc_attr( $id ) . '-where">' . esc_html__( 'Where', 'goboblo' ) . '</h' . $h . '>'
				. '<div class="gb-ev-where__box"><p><b>' . esc_html( $venue['name'] ) . '</b>' . ( $lines ? '<br />' . implode( '<br />', array_map( 'esc_html', $lines ) ) : '' ) . '</p>'
				. '<a class="gb-ev-btn gb-ev-btn--ghost" href="' . esc_url( 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $q ) ) . '"><span>' . esc_html__( 'Directions', 'goboblo' ) . '</span></a></div></section>';
		}
		if ( '' !== $rest ) {
			$html .= '<div class="gb-ev-rest">' . $rest . '</div>';
		}
		$html .= '</div>';

		if ( $page ) {
			$more = self::more( $key, $item, $venue, $id );
			$html .= $more;
		}
		// The event's JSON-LD belongs on its own page (Goboblo_Seo::head_jsonld(), in <head>). A block
		// for one event writes it only when the plugin has no page for the event (seo-master M1,
		// 2026-11-17: Google wants the markup on the one page about the event).
		if ( ! $page && ! $pages ) {
			$html .= self::jsonld( $item );
		}
		return $html . '</div>';
	}

	/**
	 * Book within reach on a phone: one button that stays at the bottom of the screen
	 * while the guest reads the description (CSS: sticky inside .gb-ev-rest, narrow
	 * boxes only). It stands right after the description: sticky only lifts it from
	 * there, so it lies over the description's text and never over the dates' own
	 * buttons or the place. One date: the date's own Book link. Several dates: a link
	 * up to "Pick a date". Nothing to book, or no description: nothing. A plain link,
	 * so it works without JavaScript. Drawn in the venue's accent color with its own
	 * ink (a known pair), so it is only there with an accent.
	 *
	 * @param array  $item  Item.
	 * @param array  $venue Venue context.
	 * @param string $id    Element id prefix.
	 * @return string
	 */
	private static function bar( array $item, array $venue, $id ) {
		if ( 'calendar' === $item['kind'] ) {
			return '';
		}
		if ( count( $item['dates'] ) > 1 ) {
			$open = false;
			foreach ( $item['dates'] as $d ) {
				$open = $open || '' !== self::button( $d, $item, $venue );
			}
			$btn = $open ? '<a class="gb-ev-btn gb-ev-btn--bar" href="#' . esc_attr( $id ) . '-dates"><span>' . esc_html__( 'Pick a date', 'goboblo' ) . '</span></a>' : '';
		} else {
			$btn = self::button( self::lead_date( $item ), $item, $venue, 'gb-ev-btn--bar' );
		}
		return '' !== $btn ? '<p class="gb-ev-bar">' . $btn . '</p>' : '';
	}

	/**
	 * The booking panel: price, every date with its status and Book, the terms.
	 *
	 * @param array  $item  Item.
	 * @param array  $venue Venue context.
	 * @param int    $h     Heading level.
	 * @param string $id    Element id prefix.
	 * @param string $key   Venue key.
	 * @return string
	 */
	private static function panel( array $item, array $venue, $h, $id, $key ) {
		$price = self::price( $item, $venue );
		$html  = '<aside class="gb-ev-panel" aria-labelledby="' . esc_attr( $id ) . '-dates">';
		if ( 'calendar' === $item['kind'] ) {
			$html .= '<p class="gb-ev-panel__price"><b>' . esc_html__( 'No booking needed', 'goboblo' ) . '</b></p>';
		} elseif ( '' !== $price ) {
			$html .= '<p class="gb-ev-panel__price"><b>' . esc_html( $price ) . '</b></p>';
			$pay   = self::pay( $item, $venue, true );
			if ( '' !== $pay ) {
				$html .= '<p class="gb-ev-price gb-ev-pay">' . esc_html( $pay ) . '</p>';
			}
			if ( count( $item['price']['tiers'] ) > 1 ) {
				$html .= '<ul class="gb-ev-list">';
				foreach ( $item['price']['tiers'] as $t ) {
					$html .= '<li><span' . self::own_lang( $venue ) . '>' . esc_html( $t['name'] ) . '</span><span>' . esc_html( 0 === $t['minor'] ? __( 'Free', 'goboblo' ) : Goboblo_Format::money( $venue['locale'], $t['minor'], $item['price']['currency'] ) ) . '</span></li>';
				}
				$html .= '</ul>';
			}
		}
		$html .= '<h' . $h . ' class="gb-ev-h" id="' . esc_attr( $id ) . '-dates">' . esc_html( count( $item['dates'] ) > 1 ? __( 'Pick a date', 'goboblo' ) : __( 'Date', 'goboblo' ) ) . '</h' . $h . '><ul class="gb-ev-dates">';
		foreach ( $item['dates'] as $d ) {
			$html .= '<li><p class="gb-ev-dates__when"><b>' . esc_html( Goboblo_Format::date( $venue['locale'], $d['date'], false, $venue['today'] ) ) . '</b>'
				. ( '' !== $d['time'] ? '<span>' . esc_html( Goboblo_Format::time_range( $venue['locale'], $d['time'], $d['date'], $d['ends_local'] ) ) . '</span>' : '' ) . '</p>'
				. ( 'calendar' === $item['kind'] ? '' : self::status_html( $d['status'], $d['seats'], $item, $venue ) )
				. self::button( $d, $item, $venue, 'gb-ev-btn--sm' ) . '</li>';
		}
		$html .= '</ul>';
		if ( 'calendar' === $item['kind'] && $venue['booking'] ) {
			$html .= '<p class="gb-ev-anyway">' . esc_html__( 'Want a table anyway?', 'goboblo' ) . '</p>'
				. '<p><a class="gb-ev-btn gb-ev-btn--ghost" href="' . esc_url( self::table_link( $venue ) ) . '" data-goboblo-open="booking" data-key="' . esc_attr( $key ) . '"' . self::data_lang( $venue ) . ' rel="nofollow"><span>' . esc_html( self::table_text( $venue ) ) . '</span></a></p>';
		}
		$terms = array();
		if ( 'experience' === $item['kind'] ) {
			$terms[] = self::party( $item );
			// With `payment` "deposit" the deposit already stands under the price (pay(), as embed.js).
			if ( null !== $item['deposit'] && $item['price'] && ! ( isset( $item['payment'] ) && 'deposit' === $item['payment'] ) ) {
				$amount  = Goboblo_Format::money( $venue['locale'], $item['deposit'], $item['price']['currency'] );
				/* translators: %s: amount. */
				$terms[] = 'booking' === $item['price']['unit'] ? sprintf( __( 'Deposit: %s per booking', 'goboblo' ), $amount ) : sprintf( __( 'Deposit: %s per person', 'goboblo' ), $amount );
			}
			if ( null !== $item['cancel'] ) {
				/* translators: %d: hours. */
				$terms[] = 0 === $item['cancel'] ? __( 'You can cancel until it starts.', 'goboblo' ) : sprintf( _n( 'You can cancel up to %d hour before.', 'You can cancel up to %d hours before.', $item['cancel'], 'goboblo' ), $item['cancel'] );
			}
		}
		$terms = array_filter( $terms );
		if ( $terms ) {
			$html .= '<ul class="gb-ev-terms">';
			foreach ( $terms as $t ) {
				$html .= '<li>' . esc_html( $t ) . '</li>';
			}
			$html .= '</ul>';
		}
		if ( $item['addons'] ) {
			$html .= '<h' . min( 6, $h + 1 ) . ' class="gb-ev-h">' . esc_html__( 'Add to your booking', 'goboblo' ) . '</h' . min( 6, $h + 1 ) . '><ul class="gb-ev-list">';
			foreach ( $item['addons'] as $a ) {
				$html .= '<li><span' . self::own_lang( $venue ) . '>' . esc_html( $a['name'] ) . '</span><span>' . esc_html( '+' . Goboblo_Format::money( $venue['locale'], $a['minor'], $item['price'] ? $item['price']['currency'] : $venue['currency'] ) ) . '</span></li>';
			}
			$html .= '</ul>';
		}
		return $html . self::credit() . '</aside>';
	}

	/**
	 * "More at <venue>": three other events.
	 *
	 * @param string $key   Venue key.
	 * @param array  $item  This event.
	 * @param array  $venue Venue context.
	 * @param string $id    Element id prefix.
	 * @return string
	 */
	private static function more( $key, array $item, array $venue, $id ) {
		$list = Goboblo_Events::events( $key );
		if ( ! $list['ok'] ) {
			return '';
		}
		$pages  = Goboblo_Events::has_pages( $key );
		$others = array();
		foreach ( $list['items'] as $other ) {
			if ( $other['id'] !== $item['id'] ) {
				$others[] = $other;
			}
			if ( count( $others ) >= 3 ) {
				break;
			}
		}
		if ( ! $others ) {
			return '';
		}
		/* translators: %s: venue name. */
		$html = '<section class="gb-ev-more" aria-labelledby="' . esc_attr( $id ) . '-more"><h2 class="gb-ev-h" id="' . esc_attr( $id ) . '-more">' . esc_html( sprintf( __( 'More at %s', 'goboblo' ), $venue['name'] ) ) . '</h2><ul class="gb-ev-grid">';
		foreach ( $others as $other ) {
			$html .= self::card( $other, $venue, 3, $pages );
		}
		return $html . '</ul></section>';
	}
}
