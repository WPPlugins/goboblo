<?php
/**
 * HTML for the venue's own boxes of the sports bar page (W9, BRIEF-WP-LYKTAN-1113):
 *
 * - "Good to know" (`goboblo/venue-info`, `[goboblo type="venue-info"]`): the opening hours, the
 *   address with a link to the map, and the phone number, from content/venue (`openingHours`,
 *   `address`, `phone`, `geo`). Only the fields the venue has are drawn; a venue without any of
 *   them gives nothing at all (Johan: "bara synts grejer som de verkligen har").
 * - The table button (`goboblo/book-button`, `[goboblo type="book-button"]`): "Book a table", or
 *   "Request a table" when the owner chose that in Goboblo (the booking box says the same). Only
 *   when the venue takes table bookings (`features.booking`) and is open. It opens the venue's
 *   booking box (the embed loader when it is on; otherwise a plain link to book.goboblo.com, with
 *   rel="nofollow": the booking box is noindex, seo-master M3, 2026-11-17).
 *
 * Called only through Goboblo_Render (the one renderer), so block, shortcode and Elementor widget
 * give the same HTML. Each box speaks one language (SPEC 3 §6b). The look (Lyktan's form) is the
 * designer's: fixed class names gb-venue* and gb-book inside the boxes' gb-ev wrapper.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Venue boxes HTML.
 */
class Goboblo_Render_Venue {

	/** Box counter, for unique ids on the page. */
	private static $count = 0;

	/**
	 * Forget the box counter (a new page; the tests).
	 */
	public static function reset() {
		self::$count = 0;
	}

	/**
	 * Cleans the arguments of the two boxes (block attributes, shortcode attributes or an
	 * Elementor widget's settings as attributes).
	 *
	 * @param array $a Raw arguments.
	 * @return array
	 */
	public static function args( array $a ) {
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
		$text = isset( $a['buttonText'] ) && is_scalar( $a['buttonText'] ) ? sanitize_text_field( (string) $a['buttonText'] ) : '';
		return array(
			'venue'        => isset( $a['venue'] ) && is_scalar( $a['venue'] ) ? trim( (string) $a['venue'] ) : '',
			'show_hours'   => $bool( 'showHours', true ),
			'show_address' => $bool( 'showAddress', true ),
			'show_phone'   => $bool( 'showPhone', true ),
			'show_map'     => $bool( 'showMap', true ),
			'level'        => isset( $a['level'] ) && 'h3' === $a['level'] ? 3 : 2,
			'button_text'  => mb_substr( $text, 0, 60, 'UTF-8' ),
		) + Goboblo_Render_Events::look_args( $a );
	}

	/*
	 * ── Good to know ───────────────────────────────────────────────────────────
	 */

	/**
	 * The parts of "Good to know" the venue has, in the box's order: address (with the map link),
	 * phone, opening hours. Empty when the venue has none of them (or they are switched off).
	 *
	 * @param array $venue Venue context (Goboblo_Events::venue(), with the box).
	 * @param array $args  Clean args.
	 * @return string[] Part names.
	 */
	public static function parts( array $venue, array $args ) {
		$out = array();
		if ( $args['show_address'] && '' !== $venue['address'] ) {
			$out[] = 'address';
		}
		if ( $args['show_map'] && '' !== self::map_url( $venue ) ) {
			$out[] = 'map';
		}
		if ( $args['show_phone'] && '' !== $venue['phone'] ) {
			$out[] = 'phone';
		}
		if ( $args['show_hours'] && $venue['hours'] ) {
			$out[] = 'hours';
		}
		return $out;
	}

	/**
	 * The map link: Google Maps' search for the venue's name and address (the place's own card),
	 * or for its coordinates when there is no address. '' when the venue has neither. A plain
	 * link: nothing is loaded from Google on the page.
	 *
	 * @param array $venue Venue context.
	 * @return string
	 */
	public static function map_url( array $venue ) {
		if ( '' !== $venue['address'] ) {
			$q = trim( $venue['name'] . ' ' . preg_replace( '/\s*\n\s*/', ', ', $venue['address'] ) );
		} elseif ( is_array( $venue['geo'] ) ) {
			$q = rtrim( rtrim( sprintf( '%.6F', $venue['geo'][0] ), '0' ), '.' ) . ',' . rtrim( rtrim( sprintf( '%.6F', $venue['geo'][1] ), '0' ), '.' );
		} else {
			return '';
		}
		return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $q );
	}

	/**
	 * The phone number as a tel: address (digits and a leading +).
	 *
	 * @param string $phone Clean phone number.
	 * @return string
	 */
	public static function tel( $phone ) {
		$digits = preg_replace( '/[^0-9+]/', '', (string) $phone );
		return 'tel:' . ( '+' === substr( $digits, 0, 1 ) ? '+' . str_replace( '+', '', $digits ) : str_replace( '+', '', $digits ) );
	}

	/**
	 * The week's opening hours, one row per day in the order the venue's country reads a week
	 * (Sunday first in the USA, Monday first elsewhere): the day's times ("15:00–23:30", several
	 * joined), or "Closed" for a day without hours. The end "24:00" is written as midnight.
	 *
	 * @param array $venue Venue context (with the box: its locale).
	 * @return array[] [ { day: 0–6, name, times, today } ].
	 */
	public static function week( array $venue ) {
		$by = array();
		foreach ( $venue['hours'] as $h ) {
			foreach ( $h['days'] as $d ) {
				$by[ $d ][] = array( $h['start'], $h['end'] );
			}
		}
		$locale = $venue['locale'];
		$today  = '' !== $venue['today'] ? Goboblo_Format::weekday_of( $venue['today'] ) : -1;
		$order  = 'US' === strtoupper( (string) $venue['country'] ) ? array( 0, 1, 2, 3, 4, 5, 6 ) : array( 1, 2, 3, 4, 5, 6, 0 );
		$rows   = array();
		foreach ( $order as $d ) {
			$times = '';
			if ( ! empty( $by[ $d ] ) ) {
				usort(
					$by[ $d ],
					function ( $a, $b ) {
						return strcmp( $a[0], $b[0] );
					}
				);
				$parts = array();
				foreach ( $by[ $d ] as $r ) {
					$from    = Goboblo_Format::time( $locale, $r[0] );
					$to      = Goboblo_Format::time( $locale, '24:00' === $r[1] ? '00:00' : $r[1] );
					$parts[] = Goboblo_Format::twelve_hour( $locale ) ? $from . ' – ' . $to : $from . '–' . $to;
				}
				$times = implode( ', ', array_unique( $parts ) );
			}
			$rows[] = array(
				'day'   => $d,
				'name'  => Goboblo_Format::ucfirst( Goboblo_Format::name( $locale, 1, $d ) ),
				'times' => $times,
				'today' => $d === $today,
			);
		}
		return $rows;
	}

	/**
	 * "Good to know" (inside Goboblo_I18n::draw()).
	 *
	 * @param string $key  Venue key.
	 * @param array  $args Clean args + box.
	 * @return string
	 */
	public static function info( $key, array $args ) {
		$venue = Goboblo_Render_Events::context( Goboblo_Events::venue( $key ), array(), isset( $args['box'] ) ? $args['box'] : null );
		$parts = $venue['closed'] ? array() : self::parts( $venue, $args );
		if ( ! $parts ) {
			return Goboblo_Render_Matches::previewing() ? Goboblo_Render::note_for_editors( 'goboblo_no_venue_info' ) : '';
		}
		Goboblo_Assets::enqueue_events();
		$id   = 'gb-venue-' . ( ++self::$count );
		$look = Goboblo_Render_Events::look( $args, $venue, 'venue-info' );
		$h    = 'h' . $args['level'];
		$own  = Goboblo_Render_Events::own_lang( $venue );
		$html = Goboblo_Render_Events::open( $args, $look, $id ) . '<div class="gb-venue">';
		if ( in_array( 'address', $parts, true ) || in_array( 'map', $parts, true ) ) {
			$html .= '<div class="gb-venue__part gb-venue__where"><' . $h . ' class="gb-venue__label">' . esc_html__( 'Address', 'goboblo' ) . '</' . $h . '>';
			if ( in_array( 'address', $parts, true ) ) {
				$lines = array_map( 'esc_html', array_filter( array_map( 'trim', explode( "\n", $venue['address'] ) ), 'strlen' ) );
				$html .= '<p class="gb-venue__address"' . $own . '>' . implode( '<br>', $lines ) . '</p>';
			}
			if ( in_array( 'map', $parts, true ) ) {
				$html .= '<p class="gb-venue__map"><a class="gb-ev-btn gb-ev-btn--ghost" href="' . esc_url( self::map_url( $venue ) ) . '" target="_blank" rel="noopener noreferrer"><span>' . esc_html__( 'Directions', 'goboblo' ) . '</span>'
					. '<span class="gb-ev-sr"> ' . esc_html__( '(Google Maps, opens in a new tab)', 'goboblo' ) . '</span></a></p>';
			}
			$html .= '</div>';
		}
		if ( in_array( 'phone', $parts, true ) ) {
			$html .= '<div class="gb-venue__part gb-venue__call"><' . $h . ' class="gb-venue__label">' . esc_html__( 'Phone', 'goboblo' ) . '</' . $h . '>'
				. '<p class="gb-venue__phone"><a href="' . esc_attr( self::tel( $venue['phone'] ) ) . '">' . esc_html( $venue['phone'] ) . '</a></p></div>';
		}
		if ( in_array( 'hours', $parts, true ) ) {
			$html .= '<div class="gb-venue__part gb-venue__hours"><' . $h . ' class="gb-venue__label" id="' . esc_attr( $id ) . '-hours">' . esc_html__( 'Opening hours', 'goboblo' ) . '</' . $h . '>'
				. '<table class="gb-venue__table" aria-labelledby="' . esc_attr( $id ) . '-hours"><tbody>';
			foreach ( self::week( $venue ) as $row ) {
				$html .= '<tr class="gb-venue__day' . ( $row['today'] ? ' is-today' : '' ) . '"><th scope="row">' . esc_html( $row['name'] )
					. ( $row['today'] ? ' <span class="gb-venue__today">' . esc_html__( 'today', 'goboblo' ) . '</span>' : '' ) . '</th>'
					. '<td>' . esc_html( '' !== $row['times'] ? $row['times'] : __( 'Closed', 'goboblo' ) ) . '</td></tr>';
			}
			$html .= '</tbody></table></div>';
		}
		return $html . '</div></div>';
	}

	/*
	 * ── The table button ───────────────────────────────────────────────────────
	 */

	/**
	 * The table button (inside Goboblo_I18n::draw()): only when the venue takes table bookings and
	 * is open. The owner's own words win; otherwise the owner's word from Goboblo ("Book a table" /
	 * "Request a table").
	 *
	 * @param string $key  Venue key.
	 * @param array  $args Clean args + box.
	 * @return string
	 */
	public static function button( $key, array $args ) {
		$venue = Goboblo_Render_Events::context( Goboblo_Events::venue( $key ), array(), isset( $args['box'] ) ? $args['box'] : null );
		if ( ! $venue['booking'] || $venue['closed'] ) {
			return Goboblo_Render_Matches::previewing() ? Goboblo_Render::note_for_editors( 'goboblo_no_booking' ) : '';
		}
		Goboblo_Assets::enqueue_events();
		$lang  = empty( $venue['box'] ) ? '' : $venue['box']['lang'];
		$look  = Goboblo_Render_Events::look( $args, $venue, 'book-button' );
		$label = '' !== $args['button_text'] ? $args['button_text'] : Goboblo_Render_Events::table_text( $venue );
		return Goboblo_Render_Events::open( $args, $look, 'gb-book-' . ( ++self::$count ) )
			. '<p class="gb-book"><a class="gb-ev-btn gb-book__btn" href="' . esc_url( Goboblo_I18n::with_lang( $venue['book_url'], $lang ) ) . '" data-goboblo-open="booking" data-key="' . esc_attr( $key ) . '"'
			. ( '' !== $lang ? ' data-lang="' . esc_attr( $lang ) . '"' : '' ) . ' rel="nofollow"><span>' . esc_html( $label ) . '</span></a></p></div>';
	}
}
