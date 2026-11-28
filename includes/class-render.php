<?php
/**
 * THE renderer (SPEC 3 §4): one function per box type, shared by the block, the
 * shortcode and (later) Elementor, so the box looks the same everywhere.
 *
 * The booking box is the same frame as the code the dashboard hands out
 * (apps/dashboard/src/features/setup/install/kod.ts `bokningsKod`, fed by the
 * widget designer's `shareUrl`):
 *
 *   https://book.goboblo.com/?key=K[&lang=L][&src=S][&campaign=C]
 *
 * - `lang` only when a language is locked (not "auto"),
 * - `src` only when the channel isn't "own_site" (a WordPress site always is),
 * - `campaign` only when non-empty: trimmed, then cut to 60 UTF-16 units,
 * - encoded exactly like the browser's URLSearchParams, in that order,
 * - and the frame keeps the template's loading="lazy", allow="payment" and its
 *   starting size (width 100 %, max 480 px, height 660 px, no border).
 *
 * For The Long Hall (key 5b757316fa149e525178cb80, language en) the frame's src is
 * byte for byte https://book.goboblo.com/?key=5b757316fa149e525178cb80&lang=en.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * HTML for every Goboblo box.
 */
class Goboblo_Render {

	/** The frame's style attribute, character for character as in the dashboard's code. */
	const FRAME_STYLE = 'width:100%;max-width:480px;height:660px;border:0;';

	/** JavaScript's String.prototype.trim() whitespace set (WhiteSpace + LineTerminator). */
	const JS_SPACE = '\x{0009}-\x{000D}\x{0020}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';

	/**
	 * The booking box's address. Pure function: same input, same bytes as the
	 * dashboard's `shareUrl`. Validation of the key happens before this is called.
	 *
	 * @param string $key      Venue key.
	 * @param string $lang     "auto" or a language from Goboblo_Settings::LANGS.
	 * @param string $src      Channel ("own_site" adds nothing).
	 * @param string $campaign Campaign name (optional).
	 * @return string
	 */
	public static function booking_url( $key, $lang = 'auto', $src = 'own_site', $campaign = '' ) {
		$pairs = array( array( 'key', (string) $key ) );

		$lang = (string) $lang;
		if ( 'auto' !== $lang && in_array( $lang, Goboblo_Settings::LANGS, true ) ) {
			$pairs[] = array( 'lang', $lang );
		}

		$src = Goboblo_Settings::sanitize_channel( $src );
		if ( 'own_site' !== $src ) {
			$pairs[] = array( 'src', $src );
		}

		$trimmed = self::js_trim( (string) $campaign );
		if ( '' !== $trimmed ) {
			$pairs[] = array( 'campaign', self::js_slice_utf16( $trimmed, Goboblo_Settings::CAMPAIGN_MAX ) );
		}

		$parts = array();
		foreach ( $pairs as $pair ) {
			$parts[] = self::form_encode( $pair[0] ) . '=' . self::form_encode( $pair[1] );
		}
		return GOBOBLO_BOOK_BASE . '/?' . implode( '&', $parts );
	}

	/**
	 * Encodes like URLSearchParams (application/x-www-form-urlencoded): letters,
	 * digits and * - . _ stay, space becomes +, everything else is %XX (UTF-8,
	 * upper-case hex). PHP's urlencode() does the same except that it also encodes *.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function form_encode( $value ) {
		return str_replace( '%2A', '*', urlencode( (string) $value ) );
	}

	/**
	 * JavaScript's trim(): removes the same whitespace from both ends.
	 *
	 * @param string $value UTF-8 text.
	 * @return string
	 */
	public static function js_trim( $value ) {
		$out = preg_replace( '/^[' . self::JS_SPACE . ']+|[' . self::JS_SPACE . ']+\z/u', '', (string) $value );
		return null === $out ? '' : $out;
	}

	/**
	 * JavaScript's slice(0, $max) on a UTF-16 string, done on UTF-8. Characters
	 * outside the BMP count as two units. If the cut splits one, JavaScript keeps a
	 * lone surrogate, which URLSearchParams writes as U+FFFD, so we do the same.
	 *
	 * @param string $value UTF-8 text.
	 * @param int    $max   Units to keep.
	 * @return string
	 */
	public static function js_slice_utf16( $value, $max ) {
		$max = max( 0, (int) $max );
		// Only the first $max characters can matter (each is at least one unit),
		// so a very long value costs no more than a short one.
		if ( ! preg_match( '/^.{0,' . $max . '}/us', (string) $value, $head ) || ! preg_match_all( '/./us', $head[0], $m ) ) {
			return '';
		}
		$out   = '';
		$units = 0;
		foreach ( $m[0] as $char ) {
			$width = 4 === strlen( $char ) ? 2 : 1;
			if ( $units + $width > $max ) {
				if ( 2 === $width && $units + 1 === $max ) {
					$out .= "\xEF\xBF\xBD";
				}
				break;
			}
			$out   .= $char;
			$units += $width;
		}
		return $out;
	}

	/**
	 * Works out which venue, language and campaign a box shows.
	 *
	 * - venue: the given key, or the default venue when empty. Only venues saved
	 *   in the settings are shown (they have been checked with Goboblo).
	 * - lang: '' = the venue's saved widget language in Goboblo (so the address is
	 *   the same as the dashboard's code), 'auto' = guest's browser, or a language.
	 *
	 * @param array $args Raw arguments.
	 * @return array|WP_Error array( key, lang, campaign, venue ) or an error code.
	 */
	public static function resolve_booking( array $args ) {
		$settings = Goboblo_Settings::get();
		if ( empty( $settings['venues'] ) ) {
			return new WP_Error( 'goboblo_no_venue' );
		}

		$raw = isset( $args['venue'] ) && is_scalar( $args['venue'] ) ? trim( (string) $args['venue'] ) : '';
		$key = '' === $raw ? $settings['default_venue'] : Goboblo_Settings::sanitize_key( $raw );
		if ( '' === $key ) {
			return new WP_Error( 'goboblo_unknown_venue' );
		}

		$venue = null;
		foreach ( $settings['venues'] as $saved ) {
			if ( $saved['key'] === $key ) {
				$venue = $saved;
				break;
			}
		}
		if ( null === $venue ) {
			return new WP_Error( 'goboblo_unknown_venue' );
		}

		$lang = Goboblo_Settings::sanitize_lang_choice( isset( $args['lang'] ) ? $args['lang'] : '' );
		if ( '' === $lang ) {
			$lang = $venue['widget_lang'];
		}

		return array(
			'key'      => $key,
			'lang'     => $lang,
			'campaign' => Goboblo_Settings::sanitize_campaign( isset( $args['campaign'] ) ? $args['campaign'] : '' ),
			'venue'    => $venue,
		);
	}

	/**
	 * The booking box: the frame plus (if switched on) a small "Booking by Goboblo"
	 * line. Enqueues the height script.
	 *
	 * @param array $args {
	 *     @type string $venue              Venue key ('' = default venue).
	 *     @type string $lang               '' | 'auto' | sv | en | no | da | de.
	 *     @type string $campaign           Campaign name (optional).
	 *     @type string $wrapper_attributes Already escaped attributes for the outer
	 *                                      div (from get_block_wrapper_attributes()).
	 * }
	 * @return string HTML.
	 */
	public static function render_booking( array $args = array() ) {
		$resolved = self::resolve_booking( $args );
		if ( is_wp_error( $resolved ) ) {
			return self::note_for_editors( $resolved->get_error_code() );
		}

		$url = self::booking_url( $resolved['key'], $resolved['lang'], 'own_site', $resolved['campaign'] );
		$src = self::frame_src( $url );
		if ( '' === $src ) {
			return '';
		}

		Goboblo_Assets::enqueue_frame();

		$wrapper = isset( $args['wrapper_attributes'] ) && '' !== $args['wrapper_attributes']
			? (string) $args['wrapper_attributes']
			: 'class="goboblo goboblo-booking"';

		// The frame's title and the "Booking by" line speak the language the frame opens in
		// (W6, rättning 1): the address's `lang`, otherwise the booking box's saved language.
		// English when neither is known, as before. The address itself is never touched.
		$texts = Goboblo_I18n::in_box(
			array(
				'lang'   => self::frame_lang( $resolved ),
				'region' => '', // The English is W1's own, as written, for every venue.
			),
			function () {
				return array(
					/* translators: the booking frame's title (read by screen readers). */
					'title'  => esc_attr_x( 'Book a table', 'booking box frame', 'goboblo' ),
					/* translators: %s: the word "Goboblo" as a link. */
					'credit' => esc_html_x( 'Booking by %s', 'booking box frame', 'goboblo' ),
				);
			}
		);

		$html  = '<div ' . $wrapper . '>';
		$html .= '<iframe src="' . $src . '" title="' . $texts['title'] . '" loading="lazy" allow="payment" style="' . self::FRAME_STYLE . '" class="goboblo-frame"></iframe>';
		if ( self::show_credit() ) {
			$link  = '<a href="' . esc_url( 'https://goboblo.com/?utm_source=wordpress&utm_medium=plugin' ) . '" target="_blank" rel="nofollow noopener" style="color:inherit">Goboblo</a>';
			$html .= '<p class="goboblo-credit" style="margin:6px 0 0;max-width:480px;font-size:12px;line-height:1.4;text-align:center">'
				. sprintf( $texts['credit'], $link )
				. '</p>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * The language the booking frame opens in: the `lang` in its address, otherwise the
	 * booking box's saved language (widget_lang from Goboblo). English when the frame
	 * follows the guest's browser and nothing is saved.
	 *
	 * @param array $resolved From resolve_booking().
	 * @return string sv | en | no | da | de.
	 */
	public static function frame_lang( array $resolved ) {
		if ( in_array( $resolved['lang'], Goboblo_Settings::LANGS, true ) ) {
			return $resolved['lang'];
		}
		$saved = isset( $resolved['venue']['widget_lang'] ) ? $resolved['venue']['widget_lang'] : '';
		return in_array( $saved, Goboblo_Settings::LANGS, true ) ? $saved : 'en';
	}

	/**
	 * The frame's src attribute: escaped with esc_url() (https only), written with
	 * &amp; like the dashboard's code. Returns '' if escaping would change the
	 * address in any way, so a different address can never reach the page.
	 *
	 * @param string $url Address from booking_url().
	 * @return string
	 */
	public static function frame_src( $url ) {
		$escaped = str_replace( '&#038;', '&amp;', esc_url( $url, array( 'https' ) ) );
		if ( 0 !== strpos( $url, GOBOBLO_BOOK_BASE . '/?' ) || html_entity_decode( $escaped, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) !== $url ) {
			return '';
		}
		return $escaped;
	}

	/**
	 * Show the "Booking by Goboblo" line? Setting in the admin, plus the filter
	 * `goboblo_show_credit`.
	 *
	 * @return bool
	 */
	public static function show_credit() {
		$settings = Goboblo_Settings::get();
		return (bool) apply_filters( 'goboblo_show_credit', ! empty( $settings['credit'] ) );
	}

	/**
	 * Which connected venue a box shows: the given key, or the default venue.
	 *
	 * @param mixed $raw Venue key from the block or shortcode ('' = default).
	 * @return array|WP_Error The saved venue, or an error code.
	 */
	public static function resolve_venue( $raw ) {
		$settings = Goboblo_Settings::get();
		if ( empty( $settings['venues'] ) ) {
			return new WP_Error( 'goboblo_no_venue' );
		}
		$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		$key = '' === $raw ? $settings['default_venue'] : Goboblo_Settings::sanitize_key( $raw );
		$venue = '' !== $key ? Goboblo_Settings::venue( $key ) : null;
		return null === $venue ? new WP_Error( 'goboblo_unknown_venue' ) : $venue;
	}

	/**
	 * The events box (`goboblo/events`, `[goboblo type="events"]`).
	 *
	 * @param array $args Block or shortcode attributes; `block` = true inside a block render.
	 * @return string HTML.
	 */
	public static function render_events( array $args = array() ) {
		$clean          = Goboblo_Render_Events::args( $args );
		$clean['block'] = ! empty( $args['block'] );
		$venue          = self::resolve_venue( $clean['venue'] );
		if ( is_wp_error( $venue ) ) {
			return self::note_for_editors( $venue->get_error_code() );
		}
		Goboblo_Assets::enqueue_events();
		// One box = one language (SPEC 3 §6b).
		return Goboblo_I18n::draw(
			$clean['lang'],
			$venue['key'],
			function ( $box ) use ( $venue, $clean ) {
				$clean['box'] = $box;
				return Goboblo_Render_Events::events( $venue['key'], $clean );
			}
		);
	}

	/**
	 * One event (`goboblo/event`, `[goboblo type="event" event="…"]`), or the event
	 * page's content (`page` = true, only on an event page).
	 *
	 * @param array $args venue, event, look, accent, radius; `block`; `page`.
	 * @return string HTML.
	 */
	public static function render_event( array $args = array() ) {
		$look          = Goboblo_Render_Events::look_args( $args );
		$look['block'] = ! empty( $args['block'] );
		$state         = Goboblo_Seo::current();
		if ( ! empty( $args['page'] ) && $state ) {
			Goboblo_Assets::enqueue_events();
			// The event page: the look and the language of the events page's box.
			$look = array_merge( $look, $state['look'] );
			return Goboblo_I18n::draw(
				$look['lang'],
				$state['key'],
				function ( $box ) use ( $look, $state ) {
					$look['box'] = $box;
					if ( 'show' === $state['action'] ) {
						$look['mode'] = 'page';
						return Goboblo_Render_Events::event( $state['key'], $state['res'], $look );
					}
					return Goboblo_Render_Events::fallback( $state['key'], $look, 'page' );
				}
			);
		}
		$venue = self::resolve_venue( isset( $args['venue'] ) ? $args['venue'] : '' );
		if ( is_wp_error( $venue ) ) {
			return self::note_for_editors( $venue->get_error_code() );
		}
		$ref = isset( $args['event'] ) && is_scalar( $args['event'] ) ? strtolower( trim( (string) $args['event'] ) ) : '';
		if ( ! Goboblo_Events::is_ref( $ref ) ) {
			return self::note_for_editors( 'goboblo_no_event' );
		}
		Goboblo_Assets::enqueue_events();
		$res = Goboblo_Events::event( $venue['key'], $ref );
		if ( $res['ok'] && ! $res['closed'] && ! $res['found'] ) {
			return self::note_for_editors( 'goboblo_unknown_event' );
		}
		// One box = one language (SPEC 3 §6b).
		return Goboblo_I18n::draw(
			$look['lang'],
			$venue['key'],
			function ( $box ) use ( $venue, $res, $look ) {
				$look['box'] = $box;
				if ( ! $res['ok'] || $res['closed'] ) {
					return Goboblo_Render_Events::fallback( $venue['key'], $look, 'event' );
				}
				$look['mode'] = 'block';
				return Goboblo_Render_Events::event( $venue['key'], $res, $look );
			}
		);
	}

	/**
	 * The calendar of matches and events (`goboblo/calendar`, `[goboblo type="calendar"]`, WordPress
	 * v2): a strip of days and one panel per day, the day switched in the browser.
	 *
	 * @param array $args Block or shortcode attributes; `block` = true inside a block render.
	 * @return string HTML.
	 */
	public static function render_calendar( array $args = array() ) {
		$clean          = Goboblo_Calendar::args( $args );
		$clean['block'] = ! empty( $args['block'] );
		$venue          = self::resolve_venue( $clean['venue'] );
		if ( is_wp_error( $venue ) ) {
			return self::note_for_editors( $venue->get_error_code() );
		}
		// One box = one language (SPEC 3 §6b).
		return Goboblo_I18n::draw(
			$clean['lang'],
			$venue['key'],
			function ( $box ) use ( $venue, $clean ) {
				$clean['box'] = $box;
				return Goboblo_Render_Calendar::draw( $venue['key'], $clean );
			}
		);
	}

	/**
	 * The old matches list (`goboblo/matches`, `[goboblo type="matches"]`, the Elementor widget
	 * goboblo-matches): the calendar with only matches, its settings moved over
	 * (Goboblo_Calendar::from_matches()). Saved pages keep a working box (v2, B-142).
	 *
	 * @param array $args The old box's attributes; `block` = true inside a block render.
	 * @return string HTML.
	 */
	public static function render_matches( array $args = array() ) {
		return self::render_calendar( Goboblo_Calendar::from_matches( $args ) );
	}

	/**
	 * The next match, big, with a countdown (`goboblo/next-match`, `[goboblo type="next-match"]`).
	 *
	 * @param array $args Attributes.
	 * @return string HTML.
	 */
	public static function render_next_match( array $args = array() ) {
		return self::match_box( 'next-match', $args );
	}

	/**
	 * A featured match: the one marked featured in Goboblo, or a chosen one
	 * (`goboblo/featured-match`, `[goboblo type="featured-match" match="…"]`).
	 *
	 * @param array $args Attributes.
	 * @return string HTML.
	 */
	public static function render_featured_match( array $args = array() ) {
		return self::match_box( 'featured-match', $args );
	}

	/**
	 * Only the countdown to the next or a chosen match (`goboblo/countdown`,
	 * `[goboblo type="countdown"]`).
	 *
	 * @param array $args Attributes.
	 * @return string HTML.
	 */
	public static function render_countdown( array $args = array() ) {
		return self::match_box( 'countdown', $args );
	}

	/**
	 * A match box: the venue, a chosen match (when there is one), then the box in its
	 * language (SPEC 3 §6b: one box = one language).
	 *
	 * @param string $type Box type (Goboblo_Render_Matches::TYPES).
	 * @param array  $args Attributes.
	 * @return string HTML.
	 */
	private static function match_box( $type, array $args ) {
		$clean          = Goboblo_Render_Matches::args( $args, $type );
		$clean['block'] = ! empty( $args['block'] );
		$venue          = self::resolve_venue( $clean['venue'] );
		if ( is_wp_error( $venue ) ) {
			return self::note_for_editors( $venue->get_error_code() );
		}
		$one = null;
		if ( in_array( $type, array( 'featured-match', 'countdown' ), true ) && 'auto' !== $clean['match'] ) {
			$one = Goboblo_Matches::match( $venue['key'], $clean['match'] );
			if ( $one['ok'] && ! $one['closed'] && ! $one['found'] ) {
				return self::note_for_editors( 'goboblo_unknown_match' );
			}
		}
		return Goboblo_I18n::draw(
			$clean['lang'],
			$venue['key'],
			function ( $box ) use ( $venue, $clean, $one ) {
				$clean['box'] = $box;
				return Goboblo_Render_Matches::draw( $venue['key'], $clean, $one );
			}
		);
	}

	/**
	 * "Good to know": opening hours, address with the map link, phone (`goboblo/venue-info`,
	 * `[goboblo type="venue-info"]`, W9). Only the fields the venue has.
	 *
	 * @param array $args Attributes; `block` = true inside a block render.
	 * @return string HTML.
	 */
	public static function render_venue_info( array $args = array() ) {
		return self::venue_box( 'info', Goboblo_Render_Venue::args( $args ), $args );
	}

	/**
	 * The table button (`goboblo/book-button`, `[goboblo type="book-button"]`, W9): only when the
	 * venue takes table bookings.
	 *
	 * @param array $args Attributes; `block` = true inside a block render.
	 * @return string HTML.
	 */
	public static function render_book_button( array $args = array() ) {
		return self::venue_box( 'button', Goboblo_Render_Venue::args( $args ), $args );
	}

	/**
	 * The venue's menu from Goboblo (`goboblo/menu`, `[goboblo type="menu"]`, W9): only when the
	 * venue has a menu.
	 *
	 * @param array $args Attributes; `block` = true inside a block render.
	 * @return string HTML.
	 */
	public static function render_menu( array $args = array() ) {
		return self::venue_box( 'menu', Goboblo_Render_Menu::args( $args ), $args );
	}

	/**
	 * One of W9's boxes: the venue, then the box in its language (SPEC 3 §6b).
	 *
	 * @param string $what  info | button | menu.
	 * @param array  $clean Clean args.
	 * @param array  $raw   Raw args (`block`).
	 * @return string HTML.
	 */
	private static function venue_box( $what, array $clean, array $raw ) {
		$clean['block'] = ! empty( $raw['block'] );
		$venue          = self::resolve_venue( $clean['venue'] );
		if ( is_wp_error( $venue ) ) {
			return self::note_for_editors( $venue->get_error_code() );
		}
		return Goboblo_I18n::draw(
			$clean['lang'],
			$venue['key'],
			function ( $box ) use ( $venue, $clean, $what ) {
				$clean['box'] = $box;
				if ( 'menu' === $what ) {
					return Goboblo_Render_Menu::menu( $venue['key'], $clean );
				}
				return 'button' === $what ? Goboblo_Render_Venue::button( $venue['key'], $clean ) : Goboblo_Render_Venue::info( $venue['key'], $clean );
			}
		);
	}

	/**
	 * Guests never see an error. People who can edit the site get a short note
	 * about what to fix.
	 *
	 * @param string $code Error code.
	 * @return string
	 */
	public static function note_for_editors( $code ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		if ( 'goboblo_no_venue' === $code ) {
			$text = __( 'Goboblo: connect your venue under Goboblo in the WordPress admin, and your booking box shows up here.', 'goboblo' );
		} elseif ( 'goboblo_no_event' === $code ) {
			$text = __( 'Goboblo: pick an event in the block settings.', 'goboblo' );
		} elseif ( 'goboblo_unknown_event' === $code ) {
			$text = __( 'Goboblo: this event is not in Goboblo any more. Pick another event in the block settings.', 'goboblo' );
		} elseif ( 'goboblo_unknown_match' === $code ) {
			$text = __( 'Goboblo: this match is not in Goboblo any more. Pick another match in the block settings.', 'goboblo' );
		} elseif ( 'goboblo_empty_calendar' === $code ) {
			$text = __( 'Goboblo: nothing to show in these weeks. Guests see nothing here until there are matches or events in Goboblo.', 'goboblo' );
		} elseif ( 'goboblo_no_matches' === $code ) {
			$text = __( 'Goboblo: no matches to show right now. Guests see nothing here until there are matches on your match page in Goboblo.', 'goboblo' );
		} elseif ( 'goboblo_no_menu' === $code ) {
			$text = __( 'Goboblo: no menu to show. Guests see nothing here until your menu in Goboblo (Menu & QR) has dishes.', 'goboblo' );
		} elseif ( 'goboblo_no_venue_info' === $code ) {
			$text = __( 'Goboblo: no opening hours, address or phone number to show. Guests see nothing here until you add them in Goboblo.', 'goboblo' );
		} elseif ( 'goboblo_no_booking' === $code ) {
			$text = __( 'Goboblo: table booking is off for this venue, so guests see no button here.', 'goboblo' );
		} else {
			$text = __( 'Goboblo: this venue is not connected to the site. Add it under Goboblo in the WordPress admin.', 'goboblo' );
		}
		return '<p class="goboblo-note" style="padding:12px 16px;border:1px dashed currentColor;font-size:14px">'
			. esc_html( $text ) . ' <em>' . esc_html__( 'Only people who can edit the site see this note.', 'goboblo' ) . '</em></p>';
	}

	/**
	 * The HTML a box is made of, for wp_kses(): its elements and their attributes, and nothing
	 * else (no script, no style element, no form, no event handler). Used where the plugin prints
	 * a box itself (print_box()); blocks and shortcodes return their HTML to WordPress.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		static $allowed = null;
		if ( null !== $allowed ) {
			return $allowed;
		}
		$common = array_fill_keys(
			array( 'class', 'id', 'style', 'role', 'lang', 'dir', 'title', 'hidden', 'tabindex', 'data-*', 'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-controls', 'aria-selected', 'aria-current', 'aria-hidden', 'aria-live', 'aria-atomic', 'aria-expanded', 'aria-pressed' ),
			true
		);
		$own     = array(
			'a'      => array( 'href', 'target', 'rel' ),
			'img'    => array( 'src', 'srcset', 'sizes', 'alt', 'width', 'height', 'loading', 'decoding', 'fetchpriority' ),
			'iframe' => array( 'src', 'loading', 'allow', 'width', 'height' ),
			'time'   => array( 'datetime' ),
			'button' => array( 'type', 'disabled' ),
			'th'     => array( 'scope', 'colspan', 'rowspan' ),
			'td'     => array( 'colspan', 'rowspan' ),
		);
		$allowed = array();
		foreach ( array( 'div', 'span', 'p', 'a', 'b', 'strong', 'em', 'i', 'small', 'br', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'section', 'article', 'aside', 'nav', 'header', 'footer', 'figure', 'figcaption', 'time', 'button', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'img', 'iframe', 's', 'del', 'ins' ) as $tag ) {
			$allowed[ $tag ] = $common + ( isset( $own[ $tag ] ) ? array_fill_keys( $own[ $tag ], true ) : array() );
		}
		return $allowed;
	}

	/**
	 * Prints a box's HTML where a page builder wants it printed (Elementor's widgets), escaped as it
	 * is printed: the HTML through wp_kses() with the box's elements (allowed_html()), and a box's
	 * JSON-LD (the menu's, an event's) encoded again with wp_json_encode() and the flags that keep
	 * "<", ">" and "&" out of it.
	 *
	 * @param string $html A box's HTML, from one of the render_*() functions.
	 */
	public static function print_box( $html ) {
		// wp_kses() reads a style attribute as it is written: a font name in quotes (&quot;) would be cut at
		// the ";" of its entity. The box's own styles are written for it first (kses_style()).
		$html  = preg_replace_callback( '/\sstyle="([^"]*)"/', array( __CLASS__, 'kses_style' ), (string) $html );
		$parts = preg_split( '#<script type="application/ld\+json">(.*?)</script>#s', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( (array) $parts as $i => $part ) {
			if ( 0 === $i % 2 ) {
				echo wp_kses( $part, self::allowed_html() );
			} elseif ( null !== json_decode( $part ) ) {
				echo '<script type="application/ld+json">' . wp_json_encode( json_decode( $part ), Goboblo_Render_Events::JSON_LD_FLAGS ) . '</script>';
			}
		}
	}

	/**
	 * A box's style attribute as wp_kses() keeps it whole: the font stack of the box's look
	 * (--gb-font) without quotes around a font name ("DM Sans" → DM Sans, the same font), a name
	 * that can't stand without them left out. Everything else as it was.
	 *
	 * @param array $m preg match: the attribute and its value.
	 * @return string
	 */
	public static function kses_style( $m ) {
		$out = array();
		foreach ( explode( ';', html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) ) as $decl ) {
			if ( 0 === strpos( $decl, '--gb-font:' ) ) {
				$fonts = array();
				foreach ( explode( ',', substr( $decl, 10 ) ) as $font ) {
					$font = trim( trim( $font ), '"\'' );
					if ( preg_match( '/^-?[A-Za-z_][A-Za-z0-9_-]*(?: -?[A-Za-z_][A-Za-z0-9_-]*)*$/', $font ) ) {
						$fonts[] = $font;
					}
				}
				$decl = $fonts ? '--gb-font:' . implode( ', ', $fonts ) : '';
			}
			if ( '' !== $decl ) {
				$out[] = $decl;
			}
		}
		$css = implode( ';', $out );
		return ' style="' . esc_attr( ';' === substr( $m[1], -1 ) && '' !== $css ? $css . ';' : $css ) . '"';
	}
}
