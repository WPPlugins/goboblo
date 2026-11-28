<?php
/**
 * Events from Goboblo's content API (SPEC 2 §5) and where they live on the site.
 *
 * - Reads `content/venue`, `content/events` and `content/events/:slugOrId` through
 *   Goboblo_Client::read() (cache, stale-while-revalidate, 24 h backup).
 * - Cleans every item before it reaches the renderer: wrong or missing fields are
 *   dropped, links only go to book.goboblo.com, and an item that can't be shown
 *   is left out. A bad item never breaks the page.
 * - No business logic: status, dates, prices, slugs and JSON-LD come ready from the
 *   API. The one thing done here is hiding dates that have already started when an
 *   answer is old (shown from the backup while Goboblo can't be reached): such a date
 *   is never offered for booking.
 * - The events page: the page with the events block, chosen in the settings or
 *   found by itself. Event pages (`/<event_base>/<slug>/`) exist for the venues the
 *   events page shows.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Event data and addresses.
 */
class Goboblo_Events {

	const UUID_RE      = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';
	const SLUG_RE      = '/^[a-z0-9]+(?:-[a-z0-9]+)*-[0-9a-f]{6}$/';
	const CATEGORIES   = array( 'sport', 'quiz', 'musik', 'mat', 'kurs', 'annat' );
	const STATUSES     = array( 'bookable', 'few_left', 'sold_out', 'waitlist', 'not_on_sale', 'drop_in', 'past' );
	/**
	 * How the guest pays for a place (the content API's `payment`, 2026-11-13), by the booking
	 * box's own rules: when booking, a deposit when booking (the rest on site), on site, or free.
	 * Missing (an older API) or anything else: null, and the boxes say what they said before.
	 */
	const PAYMENTS     = array( 'free', 'at_booking', 'deposit', 'on_site' );
	const PAGE_CACHE   = 'goboblo_evpage';
	const LIST_LIMIT   = 50;
	const QUERY_VAR    = 'goboblo_event';
	const CATEGORY_VAR = 'gb_category';
	/** The most events of a short list, which is not an events page (find_events_page(), W5). */
	const SHORT_LIST   = 6;

	/**
	 * Hooks: forget the found events page when pages change.
	 */
	public static function init() {
		foreach ( array( 'save_post_page', 'deleted_post', 'trashed_post', 'untrashed_post' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'forget_page' ) );
		}
		add_action( 'update_option_' . Goboblo_Settings::OPTION, array( __CLASS__, 'forget_page' ) );
	}

	/**
	 * Clears the cached events page.
	 */
	public static function forget_page() {
		delete_transient( self::PAGE_CACHE );
		self::$pages = array();
	}

	/**
	 * The events page per language, for this request (page_for()).
	 *
	 * @var array
	 */
	private static $pages = array();

	/*
	 * ── Reading ────────────────────────────────────────────────────────────────
	 */

	/**
	 * The venue (content/venue → item), cleaned, with the saved settings as backup.
	 *
	 * @param string $key        Venue key.
	 * @param bool   $saved_only Only what the site has saved, never a call (W9: wp-admin).
	 * @return array Context: key, name, slug, book_url, locale, timezone, currency,
	 *               address, geo, booking, wording, closed, theme (array|null), source;
	 *               W9: phone, hours (clean_hours()), features (clean_features()).
	 */
	public static function venue( $key, $saved_only = false ) {
		$saved = Goboblo_Settings::venue( $key );
		$ctx   = array(
			'key'      => $key,
			'name'     => $saved ? $saved['name'] : '',
			'slug'     => $saved ? $saved['slug'] : '',
			'locale'   => 'en-US',
			// The venue's own language (content/venue `lang`, the language it writes its
			// texts in) and country. '' when Goboblo can't be reached and nothing is saved.
			'lang'     => '',
			'country'  => $saved ? $saved['country'] : '',
			'timezone' => 'UTC',
			'currency' => 'USD',
			'address'  => '',
			'geo'      => null,
			'booking'  => true,
			// The buttons to the table booking: "book" or "request" (saved with the venue,
			// Goboblo_Settings::sanitize_wording()).
			'wording'  => $saved ? $saved['wording'] : 'book',
			'closed'   => false,
			'theme'    => null,
			'source'   => 'none',
			// W9 (the sports bar page): what "Good to know" and the rules for what is shown read.
			// Nothing when Goboblo can't be reached: a box that needs them then draws nothing.
			'phone'    => '',
			'hours'    => array(),
			'features' => self::clean_features( null ),
		);
		$res = $saved_only ? Goboblo_Client::saved( '/v1/public/content/venue', array( 'key' => $key ) ) : Goboblo_Client::read( '/v1/public/content/venue', array( 'key' => $key ) );
		$v   = $res['ok'] && isset( $res['data']['item'] ) && is_array( $res['data']['item'] ) ? $res['data']['item'] : null;
		if ( $v ) {
			$ctx['source'] = $res['source'];
			if ( isset( $v['name'] ) && is_string( $v['name'] ) && '' !== trim( $v['name'] ) ) {
				$ctx['name'] = $v['name'];
			}
			if ( isset( $v['slug'] ) ) {
				$ctx['slug'] = Goboblo_Settings::sanitize_venue_slug( $v['slug'] );
			}
			$ctx['locale']   = Goboblo_Format::clean_locale( isset( $v['locale'] ) ? $v['locale'] : '' );
			$ctx['lang']     = self::clean_lang( isset( $v['lang'] ) ? $v['lang'] : '', $ctx['locale'] );
			if ( isset( $v['country'] ) && is_string( $v['country'] ) && preg_match( '/^[A-Z]{2}$/', $v['country'] ) ) {
				$ctx['country'] = $v['country'];
			}
			$ctx['timezone'] = self::clean_tz( isset( $v['timezone'] ) ? $v['timezone'] : '' );
			$ctx['currency'] = self::clean_currency( isset( $v['currency'] ) ? $v['currency'] : '' );
			$ctx['address']  = isset( $v['address'] ) && is_string( $v['address'] ) ? trim( $v['address'] ) : '';
			if ( isset( $v['geo']['lat'], $v['geo']['lng'] ) && is_numeric( $v['geo']['lat'] ) && is_numeric( $v['geo']['lng'] ) ) {
				$ctx['geo'] = array( (float) $v['geo']['lat'], (float) $v['geo']['lng'] );
			}
			$ctx['booking'] = ! isset( $v['features']['booking'] ) || true === $v['features']['booking'];
			$ctx['closed']  = isset( $v['closed'] ) && true === $v['closed'];
			$ctx['theme']   = self::clean_theme( isset( $v['theme'] ) ? $v['theme'] : null );
			$ctx['phone']   = isset( $v['phone'] ) && is_string( $v['phone'] ) ? self::clean_phone( $v['phone'] ) : '';
			$ctx['hours']   = self::clean_hours( isset( $v['openingHours'] ) ? $v['openingHours'] : null );
			$ctx['features'] = self::clean_features( isset( $v['features'] ) ? $v['features'] : null );
		}
		if ( '' === $ctx['name'] ) {
			$ctx['name'] = $key;
		}
		$ctx['book_url'] = self::table_url( $key, $ctx['slug'] );
		return $ctx;
	}

	/**
	 * The plain "Book a table" address: book.goboblo.com/<slug>, or the booking box
	 * address with the venue's saved language when the slug isn't known.
	 *
	 * @param string $key  Venue key.
	 * @param string $slug Venue slug.
	 * @return string
	 */
	public static function table_url( $key, $slug = '' ) {
		if ( '' !== $slug ) {
			return GOBOBLO_BOOK_BASE . '/' . $slug;
		}
		$saved = Goboblo_Settings::venue( $key );
		return Goboblo_Render::booking_url( $key, $saved ? $saved['widget_lang'] : 'auto' );
	}

	/**
	 * The venue's events (up to 50, the API's order).
	 *
	 * @param string $key Venue key.
	 * @return array ok, closed, locale, timezone, currency, items, source.
	 */
	public static function events( $key ) {
		$res = Goboblo_Client::read(
			'/v1/public/content/events',
			array(
				'key'   => $key,
				'limit' => self::LIST_LIMIT,
			)
		);
		$out = self::envelope( $res );
		if ( ! $out['ok'] ) {
			return $out;
		}
		$items = isset( $res['data']['items'] ) && is_array( $res['data']['items'] ) ? $res['data']['items'] : array();
		foreach ( $items as $raw ) {
			$item = self::upcoming( self::clean_item( $raw ), $out['timezone'] );
			if ( $item && $item['listed'] ) {
				$out['items'][] = $item;
			}
		}
		return $out;
	}

	/**
	 * One event by slug or id.
	 *
	 * @param string $key Venue key.
	 * @param string $ref Slug or id (already checked with is_ref()).
	 * @return array ok, found, closed, locale, timezone, currency, item, source.
	 */
	public static function event( $key, $ref ) {
		$res = Goboblo_Client::read( '/v1/public/content/events/' . rawurlencode( $ref ), array( 'key' => $key ) );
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
			$item = self::clean_item( $res['data']['item'] );
			if ( $item ) {
				$out['found'] = true;
				$out['item']  = 'past' === $item['status'] ? $item : self::upcoming( $item, $out['timezone'] );
				if ( null === $out['item'] ) {
					// Every date has started while the answer was old: treat it as over.
					$item['status'] = 'past';
					$item['dates']  = array();
					$item['lead']   = null;
					$out['item']    = $item;
				}
			}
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
		return array(
			'ok'       => $ok,
			'closed'   => isset( $env['closed'] ) && true === $env['closed'],
			'name'     => isset( $env['name'] ) && is_string( $env['name'] ) ? $env['name'] : '',
			'locale'   => Goboblo_Format::clean_locale( isset( $env['locale'] ) ? $env['locale'] : '' ),
			'timezone' => self::clean_tz( isset( $env['timezone'] ) ? $env['timezone'] : '' ),
			'currency' => self::clean_currency( isset( $env['currency'] ) ? $env['currency'] : '' ),
			'items'    => array(),
			'source'   => is_array( $res ) ? $res['source'] : 'none',
		);
	}

	/*
	 * ── Cleaning ───────────────────────────────────────────────────────────────
	 */

	/**
	 * Is this a slug or an id that the API can look up?
	 *
	 * @param mixed $ref Raw value.
	 * @return bool
	 */
	public static function is_ref( $ref ) {
		return is_string( $ref ) && strlen( $ref ) <= 120 && ( preg_match( self::SLUG_RE, $ref ) || preg_match( self::UUID_RE, $ref ) );
	}

	/**
	 * A link the guest may follow: https on book.goboblo.com only.
	 *
	 * @param mixed $url Raw.
	 * @return string '' when not allowed.
	 */
	public static function book_link( $url ) {
		return is_string( $url ) && 0 === strpos( $url, GOBOBLO_BOOK_BASE . '/' ) && ! preg_match( '/[\s"<>\\\\]/', $url ) ? $url : '';
	}

	/**
	 * An image address: https, no spaces or quotes.
	 *
	 * @param mixed $url Raw.
	 * @return string
	 */
	public static function image_link( $url ) {
		return is_string( $url ) && preg_match( '#^https://[^\s"<>\\\\]+$#', $url ) ? $url : '';
	}

	/**
	 * A clean IANA time zone, or "UTC".
	 *
	 * @param mixed $tz Raw.
	 * @return string
	 */
	public static function clean_tz( $tz ) {
		return is_string( $tz ) && preg_match( '#^[A-Za-z]+(?:/[A-Za-z0-9_+-]+){0,2}$#', $tz ) && in_array( $tz, timezone_identifiers_list( DateTimeZone::ALL_WITH_BC ), true ) ? $tz : 'UTC';
	}

	/**
	 * The venue's language: content/venue's `lang` ("sv", "en", "no" …), otherwise the
	 * language of its locale ("nb-NO" → "no").
	 *
	 * @param mixed  $lang   Raw `lang`.
	 * @param string $locale Clean locale.
	 * @return string
	 */
	public static function clean_lang( $lang, $locale ) {
		$lang = is_string( $lang ) ? strtolower( trim( $lang ) ) : '';
		if ( ! preg_match( '/^[a-z]{2,3}$/', $lang ) ) {
			$lang = strtolower( substr( $locale, 0, 2 ) );
		}
		return 'nb' === $lang || 'nn' === $lang ? 'no' : $lang;
	}

	/**
	 * A clean currency code, or "USD".
	 *
	 * @param mixed $c Raw.
	 * @return string
	 */
	public static function clean_currency( $c ) {
		return is_string( $c ) && preg_match( '/^[A-Z]{3}$/', $c ) ? $c : 'USD';
	}

	/**
	 * The parts of the venue's look the boxes use. null when missing or wrong.
	 *
	 * @param mixed $t Raw theme.
	 * @return array|null
	 */
	public static function clean_theme( $t ) {
		if ( ! is_array( $t ) ) {
			return null;
		}
		$hex = function ( $k ) use ( $t ) {
			return isset( $t[ $k ] ) && is_string( $t[ $k ] ) && preg_match( '/^#[0-9a-f]{6}$/', $t[ $k ] ) ? $t[ $k ] : '';
		};
		$out = array(
			'accent'      => $hex( 'accent' ),
			'accent_ink'  => $hex( 'accentInk' ),
			'accent_text' => $hex( 'accentText' ),
			'bg'          => $hex( 'bg' ),
			'surface'     => $hex( 'surface' ),
			'line'        => $hex( 'line' ),
			'muted'       => $hex( 'muted' ),
			'text'        => $hex( 'text' ),
			'radius'      => isset( $t['radius'] ) && is_numeric( $t['radius'] ) ? max( 0, min( 40, (int) $t['radius'] ) ) : null,
			'font'        => '',
			'dark'        => isset( $t['dark'] ) && true === $t['dark'],
		);
		if ( isset( $t['font']['stack'] ) && is_string( $t['font']['stack'] ) && preg_match( '/^[A-Za-z0-9 ,"\'_-]{1,200}$/', $t['font']['stack'] ) ) {
			$out['font'] = $t['font']['stack'];
		}
		if ( '' === $out['accent'] || '' === $out['accent_ink'] ) {
			$out['accent']     = '';
			$out['accent_ink'] = '';
		}
		return $out;
	}

	/**
	 * The venue's phone number as the guest reads it: trimmed, at most 40 characters of digits,
	 * spaces and + ( ) - . / (anything else: no number, never a half one). '' when missing.
	 *
	 * @param mixed $phone Raw.
	 * @return string
	 */
	public static function clean_phone( $phone ) {
		$phone = is_string( $phone ) ? trim( preg_replace( '/\s+/u', ' ', $phone ) ) : '';
		return '' !== $phone && strlen( $phone ) <= 40 && preg_match( '/^\+?[0-9 ()\/.\-]+$/', $phone ) && preg_match( '/\d{3}/', preg_replace( '/\D/', '', $phone ) ) ? $phone : '';
	}

	/**
	 * The venue's opening hours (content/venue `openingHours`, the contract's OpeningHoursSchema),
	 * each entry checked on its own: weekdays 0–6 (0 = Sunday), start and end "HH:MM" (the end may
	 * be "24:00"). An entry of the wrong shape is left out; the rest stay. At most 21 entries.
	 *
	 * @param mixed $hours Raw.
	 * @return array[] [ { days: int[], start, end } ].
	 */
	public static function clean_hours( $hours ) {
		$out = array();
		if ( ! is_array( $hours ) ) {
			return $out;
		}
		$hhmm = '/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/';
		foreach ( array_slice( array_values( $hours ), 0, 21 ) as $h ) {
			if ( ! is_array( $h ) || ! isset( $h['daysOfWeek'], $h['start'], $h['end'] ) || ! is_array( $h['daysOfWeek'] ) || ! is_string( $h['start'] ) || ! is_string( $h['end'] ) ) {
				continue;
			}
			if ( ! preg_match( $hhmm, $h['start'] ) || ! preg_match( $hhmm, $h['end'] ) || '24:00' === $h['start'] ) {
				continue;
			}
			$days = array();
			foreach ( $h['daysOfWeek'] as $d ) {
				if ( ! is_int( $d ) || $d < 0 || $d > 6 ) {
					$days = array();
					break;
				}
				$days[] = $d;
			}
			if ( ! $days ) {
				continue;
			}
			$days = array_values( array_unique( $days ) );
			sort( $days );
			$out[] = array(
				'days'  => $days,
				'start' => $h['start'],
				'end'   => $h['end'],
			);
		}
		return $out;
	}

	/**
	 * What the venue offers (content/venue `features`). Only an exact `true` counts; a missing
	 * field (an older API) or anything else is false: the boxes then show nothing that depends on
	 * it. `booking` keeps the plugin's rule from before W9: missing = true (venue()).
	 *
	 * @param mixed $f Raw.
	 * @return array booking, matches, experiences, giftCards, loyalty, order, menu (bool each),
	 *               and known (the API sent the object at all).
	 */
	public static function clean_features( $f ) {
		$out = array( 'known' => is_array( $f ) );
		foreach ( array( 'booking', 'matches', 'experiences', 'giftCards', 'loyalty', 'order', 'menu' ) as $k ) {
			$out[ $k ] = is_array( $f ) && isset( $f[ $k ] ) && true === $f[ $k ];
		}
		return $out;
	}

	/**
	 * One date (or `next`), cleaned. null when it can't be used.
	 *
	 * @param mixed $d    Raw.
	 * @param bool  $next It's `next` (no status, seats or link).
	 * @return array|null
	 */
	private static function clean_date( $d, $next = false ) {
		if ( ! is_array( $d ) || ! isset( $d['local'] ) || ! is_array( $d['local'] ) ) {
			return null;
		}
		$l    = $d['local'];
		$date = isset( $l['date'] ) && is_string( $l['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $l['date'] ) ? $l['date'] : '';
		if ( '' === $date ) {
			return null;
		}
		$time = isset( $l['time'] ) && is_string( $l['time'] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $l['time'] ) ? $l['time'] : '';
		$iso  = function ( $k ) use ( $d ) {
			return isset( $d[ $k ] ) && is_string( $d[ $k ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/', $d[ $k ] ) ? $d[ $k ] : '';
		};
		$out = array(
			'occurrence' => isset( $d['occurrenceId'] ) && is_string( $d['occurrenceId'] ) && preg_match( self::UUID_RE, $d['occurrenceId'] ) ? $d['occurrenceId'] : '',
			'starts_at'  => $iso( 'startsAt' ),
			'ends_local' => $iso( 'endsAtLocal' ),
			'date'       => $date,
			'time'       => $time,
			'status'     => '',
			'seats'      => null,
			'book_url'   => '',
		);
		if ( ! $next ) {
			$out['status']   = isset( $d['status'] ) && is_string( $d['status'] ) ? $d['status'] : '';
			$out['seats']    = isset( $d['seatsLeft'] ) && is_int( $d['seatsLeft'] ) && $d['seatsLeft'] >= 0 ? $d['seatsLeft'] : null;
			$out['book_url'] = self::book_link( isset( $d['bookUrl'] ) ? $d['bookUrl'] : '' );
		}
		return $out;
	}

	/**
	 * One event, cleaned. null when it can't be shown (no id, slug or title).
	 *
	 * @param mixed $e Raw item.
	 * @return array|null
	 */
	public static function clean_item( $e ) {
		if ( ! is_array( $e ) ) {
			return null;
		}
		$id    = isset( $e['id'] ) && is_string( $e['id'] ) && preg_match( self::UUID_RE, $e['id'] ) ? $e['id'] : '';
		$slug  = isset( $e['slug'] ) && is_string( $e['slug'] ) && preg_match( self::SLUG_RE, $e['slug'] ) ? $e['slug'] : '';
		$title = isset( $e['title'] ) && is_string( $e['title'] ) ? trim( $e['title'] ) : '';
		if ( '' === $id || '' === $slug || '' === $title ) {
			return null;
		}
		$item = array(
			'id'          => $id,
			'slug'        => $slug,
			'kind'        => isset( $e['kind'] ) && 'calendar' === $e['kind'] ? 'calendar' : 'experience',
			'category'    => isset( $e['category'] ) && in_array( $e['category'], self::CATEGORIES, true ) ? $e['category'] : 'annat',
			'title'       => $title,
			'description' => isset( $e['description'] ) && is_string( $e['description'] ) ? trim( $e['description'] ) : '',
			'image'       => '',
			'image_w'     => 0,
			'poster'      => self::image_link( isset( $e['poster'] ) ? $e['poster'] : '' ),
			'weekdays'    => array(),
			'next'        => self::clean_date( isset( $e['next'] ) ? $e['next'] : null, true ),
			'dates'       => array(),
			'price'       => null,
			'addons'      => array(),
			'party'       => null,
			'deposit'     => isset( $e['depositMinor'] ) && is_int( $e['depositMinor'] ) && $e['depositMinor'] > 0 ? $e['depositMinor'] : null,
			'cancel'      => isset( $e['cancelHours'] ) && is_int( $e['cancelHours'] ) && $e['cancelHours'] >= 0 ? $e['cancelHours'] : null,
			'payment'     => isset( $e['payment'] ) && in_array( $e['payment'], self::PAYMENTS, true ) ? $e['payment'] : null,
			'status'      => isset( $e['status'] ) && is_string( $e['status'] ) ? $e['status'] : '',
			'sale_starts' => isset( $e['saleStartsAt'] ) && is_string( $e['saleStartsAt'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $e['saleStartsAt'] ) ? $e['saleStartsAt'] : '',
			'listed'      => ! isset( $e['listed'] ) || false !== $e['listed'],
			'book_url'    => self::book_link( isset( $e['bookUrl'] ) ? $e['bookUrl'] : '' ),
			'ld'          => isset( $e['structuredData'] ) && is_array( $e['structuredData'] ) && ! empty( $e['structuredData'] ) ? $e['structuredData'] : null,
			'lead'        => null,
		);
		if ( isset( $e['images'] ) && is_array( $e['images'] ) ) {
			foreach ( $e['images'] as $img ) {
				$url = self::image_link( isset( $img['url'] ) ? $img['url'] : '' );
				if ( '' !== $url ) {
					$item['image']   = $url;
					$item['image_w'] = isset( $img['w'] ) && is_int( $img['w'] ) && $img['w'] > 0 ? $img['w'] : 960;
					break;
				}
			}
		}
		if ( isset( $e['recurrence']['weekdays'] ) && is_array( $e['recurrence']['weekdays'] ) ) {
			foreach ( $e['recurrence']['weekdays'] as $wd ) {
				if ( is_int( $wd ) && $wd >= 0 && $wd <= 6 ) {
					$item['weekdays'][] = $wd;
				}
			}
			$item['weekdays'] = array_values( array_unique( $item['weekdays'] ) );
		}
		if ( isset( $e['dates'] ) && is_array( $e['dates'] ) ) {
			foreach ( array_slice( $e['dates'], 0, 8 ) as $raw ) {
				$d = self::clean_date( $raw );
				if ( $d ) {
					$item['dates'][] = $d;
				}
			}
		}
		if ( isset( $e['price'] ) && is_array( $e['price'] ) && isset( $e['price']['fromMinor'] ) && is_int( $e['price']['fromMinor'] ) && $e['price']['fromMinor'] >= 0 ) {
			$tiers = array();
			if ( isset( $e['price']['tiers'] ) && is_array( $e['price']['tiers'] ) ) {
				foreach ( $e['price']['tiers'] as $t ) {
					if ( isset( $t['name'], $t['priceMinor'] ) && is_string( $t['name'] ) && is_int( $t['priceMinor'] ) && $t['priceMinor'] >= 0 ) {
						$tiers[] = array(
							'name'  => $t['name'],
							'minor' => $t['priceMinor'],
						);
					}
				}
			}
			$item['price'] = array(
				'from'     => $e['price']['fromMinor'],
				'currency' => self::clean_currency( isset( $e['price']['currency'] ) ? $e['price']['currency'] : '' ),
				'unit'     => isset( $e['price']['unit'] ) && 'booking' === $e['price']['unit'] ? 'booking' : 'person',
				'tiers'    => $tiers,
			);
		}
		if ( isset( $e['addons'] ) && is_array( $e['addons'] ) ) {
			foreach ( $e['addons'] as $a ) {
				if ( isset( $a['name'], $a['priceMinor'] ) && is_string( $a['name'] ) && is_int( $a['priceMinor'] ) && $a['priceMinor'] >= 0 ) {
					$item['addons'][] = array(
						'name'  => $a['name'],
						'minor' => $a['priceMinor'],
					);
				}
			}
		}
		if ( isset( $e['party']['min'] ) && is_int( $e['party']['min'] ) && $e['party']['min'] > 0 ) {
			$max           = isset( $e['party']['max'] ) && is_int( $e['party']['max'] ) && $e['party']['max'] > 0 ? $e['party']['max'] : null;
			$item['party'] = array(
				'min' => $e['party']['min'],
				'max' => $max,
			);
		}
		return $item;
	}

	/**
	 * Picks the date to show first, and hides dates that have started (only happens
	 * with an old answer). Returns null when nothing is left.
	 *
	 * - Fresh answer: the lead is the API's `next`, and the status the API's.
	 * - Old answer whose `next` has started: the first date left that can be booked,
	 *   otherwise the first date left, with that date's own status from the API.
	 *
	 * @param array|null $item Clean item.
	 * @param string     $tz   The venue's time zone (for dates without a clock time).
	 * @param int|null   $now  Unix time (tests).
	 * @return array|null
	 */
	public static function upcoming( $item, $tz = 'UTC', $now = null ) {
		if ( ! is_array( $item ) || 'past' === $item['status'] ) {
			return null;
		}
		$now  = null === $now ? time() : (int) $now;
		$left = array();
		try {
			$today = wp_date( 'Y-m-d', $now, new DateTimeZone( self::clean_tz( $tz ) ) );
		} catch ( Exception $e ) {
			$today = gmdate( 'Y-m-d', $now );
		}
		foreach ( $item['dates'] as $d ) {
			if ( self::started( $d, $now, $today ) ) {
				continue;
			}
			$left[] = $d;
		}
		if ( empty( $left ) ) {
			return null;
		}
		$item['dates'] = $left;
		$lead          = null;
		if ( $item['next'] ) {
			foreach ( $left as $d ) {
				if ( $d['date'] === $item['next']['date'] && $d['time'] === $item['next']['time'] && $d['occurrence'] === $item['next']['occurrence'] ) {
					$lead = $d;
					break;
				}
			}
		}
		if ( null === $lead ) {
			foreach ( $left as $d ) {
				if ( in_array( $d['status'], array( 'bookable', 'few_left' ), true ) ) {
					$lead = $d;
					break;
				}
			}
			if ( null === $lead ) {
				$lead = $left[0];
			}
			$item['status']   = $lead['status'];
			$item['book_url'] = $lead['book_url'];
		}
		$item['lead'] = $lead;
		return $item;
	}

	/**
	 * Has a date started? Dates without a clock time count until the day is over.
	 *
	 * @param array  $d     Clean date.
	 * @param int    $now   Unix time.
	 * @param string $today Today in the venue's time zone.
	 * @return bool
	 */
	private static function started( array $d, $now, $today ) {
		if ( '' !== $d['starts_at'] ) {
			$t = strtotime( $d['starts_at'] );
			return false !== $t && $t <= $now;
		}
		return $d['date'] < $today;
	}

	/*
	 * ── Addresses ──────────────────────────────────────────────────────────────
	 */

	/**
	 * The event page's address, on the events page of a language: an event page has
	 * its events page's language (Polylang: the language code in the address the way
	 * Polylang writes it for that page, so the header, the menu and <html lang> are
	 * that language's). The word (/events/) is the locked one.
	 *
	 * @param string      $slug Event slug.
	 * @param string|null $lang Polylang language (null = the page being shown).
	 * @return string
	 */
	public static function event_url( $slug, $lang = null ) {
		$page = self::page_for( $lang );
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			$url = add_query_arg( self::QUERY_VAR, $slug, home_url( '/' ) );
		} else {
			$url = home_url( user_trailingslashit( Goboblo_Settings::event_base() . '/' . $slug ) );
		}
		return self::in_language( $url, $page['lang'] );
	}

	/**
	 * An address of this site in a Polylang language (its code added the way
	 * Polylang adds it: hidden for the default language when set so). As it is
	 * without Polylang.
	 *
	 * @param string $url  Address.
	 * @param string $lang Polylang language slug ('' = none).
	 * @return string
	 */
	private static function in_language( $url, $lang ) {
		if ( '' === $lang || ! function_exists( 'PLL' ) ) {
			return $url;
		}
		$pll = PLL();
		if ( ! is_object( $pll ) || empty( $pll->links_model ) || empty( $pll->model ) || ! method_exists( $pll->links_model, 'add_language_to_link' ) ) {
			return $url;
		}
		$language = $pll->model->get_language( $lang );
		return $language ? (string) $pll->links_model->add_language_to_link( $url, $language ) : $url;
	}

	/**
	 * Polylang's language of what is being shown ('' without Polylang). On an event
	 * page, its events page's language.
	 *
	 * @return string
	 */
	public static function lang_now() {
		$state = Goboblo_Seo::current();
		if ( $state && isset( $state['lang'] ) ) {
			return (string) $state['lang'];
		}
		if ( ! function_exists( 'pll_current_language' ) ) {
			return '';
		}
		$lang = pll_current_language();
		return is_string( $lang ) ? $lang : '';
	}

	/**
	 * A page's Polylang language ('' without Polylang).
	 *
	 * @param int $id Page id.
	 * @return string
	 */
	public static function page_lang( $id ) {
		if ( ! $id || ! function_exists( 'pll_get_post_language' ) ) {
			return '';
		}
		$lang = pll_get_post_language( (int) $id );
		return is_string( $lang ) ? $lang : '';
	}

	/**
	 * The events page for a language. With Polylang: the events page's translation
	 * in that language when it is published and has an events box, otherwise the
	 * events page itself. Without Polylang: the events page.
	 *
	 * @param string|null $lang Polylang language (null = the page being shown).
	 * @return array events_page() + 'lang' (the page's own language, '' without
	 *               Polylang) + 'own' (it is that language's page).
	 */
	public static function page_for( $lang = null ) {
		$lang = null === $lang ? self::lang_now() : (string) $lang;
		$memo = '' === $lang ? '-' : $lang;
		if ( isset( self::$pages[ $memo ] ) ) {
			return self::$pages[ $memo ];
		}
		$main         = self::events_page();
		$page         = $main;
		$page['lang'] = self::page_lang( $main['id'] );
		$page['own']  = '' === $lang || $lang === $page['lang'];
		if ( ! $page['own'] && $main['id'] && function_exists( 'pll_get_post' ) ) {
			$tr = (int) pll_get_post( $main['id'], $lang );
			if ( $tr && 'page' === get_post_type( $tr ) && 'publish' === get_post_status( $tr ) ) {
				$venues = self::boxes_on( $tr, Goboblo_Settings::get()['default_venue'] );
				if ( $venues ) {
					$page = array(
						'id'      => $tr,
						'venues'  => $venues,
						'chosen'  => $main['chosen'],
						'invalid' => false,
						'lang'    => $lang,
						'own'     => true,
					);
				}
			}
		}
		self::$pages[ $memo ] = $page;
		return $page;
	}

	/**
	 * Every events page with its own language: language → page (one page, key '',
	 * without Polylang). For the sitemap and the links between translations.
	 *
	 * @return array
	 */
	public static function all_pages() {
		$main = self::page_for( '' );
		if ( ! function_exists( 'pll_languages_list' ) || '' === $main['lang'] ) {
			return $main['id'] ? array( $main['lang'] => $main ) : array();
		}
		$out = array();
		foreach ( (array) pll_languages_list( array( 'fields' => 'slug' ) ) as $lang ) {
			$page = self::page_for( (string) $lang );
			if ( $page['id'] && $page['own'] && $page['lang'] === $lang ) {
				$out[ $lang ] = $page;
			}
		}
		return $out;
	}

	/**
	 * The events page and the venues it shows (cached until a page or the settings change).
	 *
	 * @return array array( 'id' => int, 'venues' => array( key => look args ) ). id 0 = none.
	 */
	public static function events_page() {
		$settings = Goboblo_Settings::get();
		$cached   = get_transient( self::PAGE_CACHE );
		if ( is_array( $cached ) && isset( $cached['id'], $cached['venues'], $cached['chosen'] ) && (int) $cached['chosen'] === (int) $settings['events_page'] ) {
			return $cached;
		}
		$id      = 0;
		$invalid = false;
		if ( $settings['events_page'] > 0 ) {
			$post = get_post( $settings['events_page'] );
			if ( $post && 'page' === $post->post_type && 'publish' === $post->post_status && ! empty( self::boxes_on( (int) $post->ID, $settings['default_venue'] ) ) ) {
				$id = (int) $post->ID;
			} else {
				// The chosen page isn't published or has no events box (any more): find
				// the page by itself, and let the settings page say so.
				$invalid = true;
			}
		}
		if ( 0 === $id ) {
			$id = self::find_events_page();
		}
		$found = array(
			'id'      => $id,
			'venues'  => $id ? self::boxes_on( $id, $settings['default_venue'] ) : array(),
			'chosen'  => (int) $settings['events_page'],
			'invalid' => $invalid,
		);
		set_transient( self::PAGE_CACHE, $found, 12 * HOUR_IN_SECONDS );
		return $found;
	}

	/**
	 * Published pages with an events block or `[goboblo type="events"]` (for the
	 * settings page's list), in menu order. At most 50.
	 *
	 * @return int[]
	 */
	public static function pages_with_boxes() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin page and the cached events_page() only.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY menu_order ASC, ID ASC LIMIT 50",
				'%' . $wpdb->esc_like( 'wp:goboblo/events' ) . '%',
				'%' . $wpdb->esc_like( '[goboblo' ) . '%'
			)
		);
		/**
		 * The pages to look at (ids, in menu order, at most 50). A page builder that keeps
		 * its pages outside post_content adds its own (elementor/class-elementor.php).
		 *
		 * @param int[] $ids Published pages whose content has an events block or shortcode.
		 */
		$ids     = apply_filters( 'goboblo_box_pages', (array) $ids );
		$default = Goboblo_Settings::get()['default_venue'];
		$out     = array();
		foreach ( (array) $ids as $id ) {
			if ( ! empty( self::boxes_on( (int) $id, $default ) ) ) {
				$out[] = (int) $id;
			}
		}
		return $out;
	}

	/**
	 * The first published page with an events block or `[goboblo type="events"]`.
	 *
	 * W5: a page whose events boxes are all short lists (no filters, at most
	 * SHORT_LIST events: the pattern "What's on" on a front page) is a section of the site,
	 * not its events page. The first page with a full box comes first, but only when it shows
	 * every venue of the short lists before it: an update never takes the event pages away from
	 * a venue that had them (before W5 the first page was the events page). Otherwise, and with
	 * short lists only, the first page, as before.
	 *
	 * @return int Page id, 0 when none.
	 */
	private static function find_events_page() {
		$pages = self::pages_with_boxes();
		if ( ! $pages ) {
			return 0;
		}
		if ( count( $pages ) > 1 ) {
			$default = Goboblo_Settings::get()['default_venue'];
			$passed  = array();
			foreach ( $pages as $id ) {
				if ( ! self::short_lists_only( $id, $default ) ) {
					return self::shows_venues_of( $id, $passed, $default ) ? $id : $pages[0];
				}
				$passed[] = $id;
			}
		}
		return $pages[0];
	}

	/**
	 * Does a page show every venue that the events boxes of some other pages show?
	 *
	 * @param int    $post_id The page.
	 * @param int[]  $others  The other pages.
	 * @param string $default Default venue key.
	 * @return bool
	 */
	private static function shows_venues_of( $post_id, array $others, $default ) {
		$shown = self::boxes_on( $post_id, $default );
		foreach ( $others as $other ) {
			if ( array_diff_key( self::boxes_on( $other, $default ), $shown ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Are all the events boxes of a page short lists: filters off, and at most
	 * SHORT_LIST events? Only boxes of connected venues count (as in boxes_on()).
	 *
	 * @param int    $post_id Page id.
	 * @param string $default Default venue key.
	 * @return bool
	 */
	private static function short_lists_only( $post_id, $default ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}
		$boxes = apply_filters( 'goboblo_page_boxes', null, $post );
		if ( ! is_array( $boxes ) ) {
			$boxes = array();
			$walk  = function ( $blocks ) use ( &$walk, &$boxes ) {
				foreach ( $blocks as $block ) {
					if ( 'goboblo/events' === $block['blockName'] ) {
						$boxes[] = is_array( $block['attrs'] ) ? $block['attrs'] : array();
					}
					if ( ! empty( $block['innerBlocks'] ) ) {
						$walk( $block['innerBlocks'] );
					}
				}
			};
			$walk( parse_blocks( $post->post_content ) );
			$boxes = array_merge( $boxes, self::events_shortcodes( $post->post_content ) );
		}
		$counted = 0;
		foreach ( $boxes as $attrs ) {
			if ( ! is_array( $attrs ) ) {
				continue;
			}
			$raw = isset( $attrs['venue'] ) && is_scalar( $attrs['venue'] ) ? trim( (string) $attrs['venue'] ) : '';
			$key = '' === $raw ? $default : Goboblo_Settings::sanitize_key( $raw );
			if ( '' === $key || null === Goboblo_Settings::venue( $key ) ) {
				continue;
			}
			$args = Goboblo_Render_Events::args( $attrs );
			if ( $args['filters'] || $args['limit'] > self::SHORT_LIST ) {
				return false;
			}
			++$counted;
		}
		return $counted > 0;
	}

	/**
	 * The id part of an event address: the 6 hex characters at the end of a slug, or
	 * the first 6 of a full id.
	 *
	 * @param string $ref Slug or id (lower case).
	 * @return string
	 */
	public static function id_part( $ref ) {
		if ( preg_match( self::UUID_RE, $ref ) ) {
			return substr( $ref, 0, 6 );
		}
		return preg_match( '/-([0-9a-f]{6})$/', $ref, $m ) ? $m[1] : '';
	}

	/**
	 * Is an event with this id part in the venue's cached list?
	 *
	 * @param string $key    Venue key.
	 * @param string $prefix Id part (6 hex).
	 * @return bool|null Null: the list can't be read because Goboblo is down (we don't know).
	 */
	public static function in_list( $key, $prefix ) {
		if ( '' === $prefix ) {
			return false;
		}
		$list = self::events( $key );
		if ( ! $list['ok'] ) {
			return Goboblo_Client::is_down( array( 'key' => $key ) ) ? null : false;
		}
		foreach ( $list['items'] as $item ) {
			if ( 0 === strpos( $item['id'], $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The events boxes on a page: venue key → the first box's look (look, accent, radius).
	 *
	 * @param int    $post_id Page id.
	 * @param string $default Default venue key.
	 * @return array
	 */
	public static function boxes_on( $post_id, $default ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}
		$found = array();
		$add   = function ( $attrs ) use ( &$found, $default ) {
			$raw = isset( $attrs['venue'] ) && is_scalar( $attrs['venue'] ) ? trim( (string) $attrs['venue'] ) : '';
			$key = '' === $raw ? $default : Goboblo_Settings::sanitize_key( $raw );
			if ( '' === $key || isset( $found[ $key ] ) || null === Goboblo_Settings::venue( $key ) ) {
				return;
			}
			$found[ $key ] = array(
				'look'   => isset( $attrs['look'] ) ? $attrs['look'] : '',
				'accent' => isset( $attrs['accent'] ) ? $attrs['accent'] : '',
				'radius' => isset( $attrs['radius'] ) ? $attrs['radius'] : '',
				// The event pages speak the language the box was given (SPEC 3 §6b).
				'lang'   => isset( $attrs['lang'] ) ? $attrs['lang'] : '',
			);
		};
		/**
		 * The events boxes of a page that a page builder keeps outside post_content
		 * (Elementor keeps its page in post meta; elementor/class-elementor.php answers).
		 * An array of box attributes (venue, look, accent, radius, lang), in the page's
		 * order, is used instead of the content. Null (the default): the content is read.
		 *
		 * @param array|null $boxes Null.
		 * @param WP_Post    $post  The page.
		 */
		$boxes = apply_filters( 'goboblo_page_boxes', null, $post );
		if ( is_array( $boxes ) ) {
			foreach ( $boxes as $attrs ) {
				if ( is_array( $attrs ) ) {
					$add( $attrs );
				}
			}
			return $found;
		}
		$walk = function ( $blocks ) use ( &$walk, $add ) {
			foreach ( $blocks as $block ) {
				if ( 'goboblo/events' === $block['blockName'] ) {
					$add( is_array( $block['attrs'] ) ? $block['attrs'] : array() );
				}
				if ( ! empty( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'] );
				}
			}
		};
		$walk( parse_blocks( $post->post_content ) );
		foreach ( self::events_shortcodes( $post->post_content ) as $atts ) {
			$add( $atts );
		}
		return $found;
	}

	/**
	 * The `[goboblo type="events" …]` shortcodes in a text: their attributes, in order.
	 * An escaped `[[goboblo …]]` doesn't count.
	 *
	 * @param string $content Text.
	 * @return array[]
	 */
	public static function events_shortcodes( $content ) {
		$content = (string) $content;
		$out     = array();
		if ( false !== strpos( $content, '[goboblo' ) && preg_match_all( '/' . get_shortcode_regex( array( 'goboblo' ) ) . '/', $content, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $sc ) {
				if ( '[' === $sc[1] ) {
					continue; // Escaped [[goboblo]].
				}
				$atts = shortcode_parse_atts( $sc[3] );
				$atts = is_array( $atts ) ? $atts : array();
				if ( isset( $atts['type'] ) && 'events' === strtolower( trim( $atts['type'] ) ) ) {
					$out[] = $atts;
				}
			}
		}
		return $out;
	}

	/**
	 * Do pages for single events exist for this venue? (Setting on, an events page
	 * exists, and it shows this venue.)
	 *
	 * @param string $key Venue key.
	 * @return bool
	 */
	public static function has_pages( $key ) {
		if ( ! Goboblo_Settings::get()['event_pages'] ) {
			return false;
		}
		$page = self::page_for();
		return $page['id'] > 0 && isset( $page['venues'][ $key ] );
	}

	/**
	 * The address of the events page (in the language being shown).
	 *
	 * @return string '' when there is none.
	 */
	public static function events_page_url() {
		$state = Goboblo_Seo::current();
		if ( $state && isset( $state['back'] ) ) {
			// Worked out before the event page is shown (it may be the front page, which
			// the event page then isn't, see Goboblo_Seo::front_page()).
			return (string) $state['back'];
		}
		$page = self::page_for();
		return $page['id'] ? (string) get_permalink( $page['id'] ) : '';
	}
}
