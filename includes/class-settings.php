<?php
/**
 * The saved settings (option `goboblo_settings`) and the cleaning of every value
 * that goes in: venue keys, languages and campaign names.
 *
 * Only public venue keys are stored. No passwords, no tokens (SPEC 3 §2).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings and input cleaning.
 */
class Goboblo_Settings {

	const OPTION = 'goboblo_settings';

	/** Most venues one site can hold. */
	const MAX_VENUES = 20;

	/**
	 * Languages the booking box can be locked to. Same list as the dashboard's
	 * widget designer (pages/WidgetDesigner.tsx `LANGS`, minus "auto").
	 */
	const LANGS = array( 'sv', 'en', 'no', 'da', 'de' );

	/**
	 * Channels the dashboard can put in `src` (WidgetDesigner.tsx `Channel`).
	 * A WordPress site is always "own_site", which adds nothing to the address.
	 */
	const CHANNELS = array( 'own_site', 'instagram', 'facebook', 'qr', 'link_in_bio' );

	/** Longest campaign name, in UTF-16 units like the dashboard's `.slice(0, 60)`. */
	const CAMPAIGN_MAX = 60;

	/** Option that asks for one flush of the rewrite rules (set when the event address changes). */
	const FLUSH_OPTION = 'goboblo_flush_rules';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the option so every write goes through the cleaner.
	 */
	public static function register() {
		register_setting(
			'goboblo',
			self::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'venues'        => array(),
			'default_venue' => '',
			// "Booking by Goboblo" under the box: off unless the owner switches it on
			// (wordpress.org guideline 10: credit links must be opt-in).
			'credit'        => false,
			// One page per event at /<event_base>/<slug>/ (SPEC 3 §8).
			'event_pages'   => true,
			// '' = the default for the site's language ("events", "evenemang" on Swedish sites).
			'event_base'    => '',
			// The events page (the page with the events block). 0 = find it by itself.
			'events_page'   => 0,
		);
	}

	/**
	 * Current settings, always complete and clean.
	 *
	 * @return array
	 */
	public static function get() {
		$raw = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Saves settings (cleaned again by the registered callback).
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	public static function save( array $settings ) {
		update_option( self::OPTION, self::sanitize( $settings ), false );
	}

	/**
	 * Cleans a whole settings array. Unknown fields are dropped.
	 *
	 * @param mixed $value Raw value.
	 * @return array
	 */
	public static function sanitize( $value ) {
		$value = is_array( $value ) ? $value : array();
		$out   = self::defaults();

		$seen = array();
		if ( isset( $value['venues'] ) && is_array( $value['venues'] ) ) {
			foreach ( $value['venues'] as $venue ) {
				$clean = self::sanitize_venue( $venue );
				if ( null === $clean || isset( $seen[ $clean['key'] ] ) ) {
					continue;
				}
				$seen[ $clean['key'] ] = true;
				$out['venues'][]       = $clean;
				if ( count( $out['venues'] ) >= self::MAX_VENUES ) {
					break;
				}
			}
		}

		$default = isset( $value['default_venue'] ) ? self::sanitize_key( $value['default_venue'] ) : '';
		if ( '' !== $default && isset( $seen[ $default ] ) ) {
			$out['default_venue'] = $default;
		} elseif ( ! empty( $out['venues'] ) ) {
			$out['default_venue'] = $out['venues'][0]['key'];
		}

		if ( array_key_exists( 'credit', $value ) ) {
			$out['credit'] = (bool) $value['credit'];
		}
		if ( array_key_exists( 'event_pages', $value ) ) {
			$out['event_pages'] = (bool) $value['event_pages'];
		}
		if ( isset( $value['event_base'] ) ) {
			$out['event_base'] = self::sanitize_event_base( $value['event_base'] );
		}
		if ( isset( $value['events_page'] ) ) {
			$out['events_page'] = absint( $value['events_page'] );
		}

		return $out;
	}

	/**
	 * Cleans one saved venue. Returns null when the key is not a valid key.
	 *
	 * @param mixed $venue Raw venue.
	 * @return array|null
	 */
	public static function sanitize_venue( $venue ) {
		if ( ! is_array( $venue ) ) {
			return null;
		}
		$key = isset( $venue['key'] ) ? self::sanitize_key( $venue['key'] ) : '';
		if ( '' === $key ) {
			return null;
		}
		$name = isset( $venue['name'] ) ? sanitize_text_field( (string) $venue['name'] ) : '';
		$name = mb_substr( $name, 0, 200, 'UTF-8' );
		$country = isset( $venue['country'] ) ? strtoupper( (string) $venue['country'] ) : '';
		return array(
			'key'         => $key,
			'name'        => $name,
			'widget_lang' => self::sanitize_saved_lang( isset( $venue['widget_lang'] ) ? $venue['widget_lang'] : '' ),
			'country'     => preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '',
			'checked_at'  => isset( $venue['checked_at'] ) ? absint( $venue['checked_at'] ) : 0,
			// The venue's short address on book.goboblo.com (content/venue `slug`), for the
			// plain "Book a table" link when Goboblo can't be reached. '' = not known.
			'slug'        => self::sanitize_venue_slug( isset( $venue['slug'] ) ? $venue['slug'] : '' ),
			// What the buttons to the table booking say (the owner's choice in Goboblo,
			// Settings → Booking: `bookingWording` in /location). A venue saved before this
			// field existed reads as "book", the words it has always had.
			'wording'     => self::sanitize_wording( isset( $venue['wording'] ) ? $venue['wording'] : '' ),
		);
	}

	/**
	 * The venue's word for its table booking, as chosen in Goboblo (features.bookingWording):
	 * "request" (the owner accepts each booking by hand: the buttons say "Request a table",
	 * like the booking box), or "book" (the default). A missing or unknown value is "book".
	 *
	 * @param mixed $value Raw value.
	 * @return string "book" | "request".
	 */
	public static function sanitize_wording( $value ) {
		return 'request' === $value ? 'request' : 'book';
	}

	/**
	 * The venue's short address on book.goboblo.com: lowercase letters, digits and
	 * dashes (the platform's PUBLIC_SLUG_RE shape). Anything else gives ''.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_venue_slug( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		return preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/', $value ) ? $value : '';
	}

	/**
	 * The first part of the event pages' address (`/events/<slug>/`): one lowercase
	 * path segment. '' = the default for the site's language.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_event_base( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value, " /" ) : '';
		$value = sanitize_title( $value );
		return preg_match( '/^[a-z0-9][a-z0-9-]{0,39}$/', $value ) ? $value : '';
	}

	/**
	 * The event pages' address part in use: the saved (locked) one, otherwise the
	 * default for the site's own language.
	 *
	 * Never the language of the current request: WPML, Polylang or a language change
	 * in the settings switch `get_locale()` per request, but the address must stay the
	 * one the rewrite rule was stored with (and the one links, canonical and sitemap use).
	 *
	 * @return string
	 */
	public static function event_base() {
		$saved = self::get()['event_base'];
		return '' !== $saved ? $saved : self::default_event_base();
	}

	/**
	 * "evenemang" when the site's default language (Settings → General, the WPLANG
	 * option) is Swedish, "events" otherwise.
	 *
	 * @return string
	 */
	public static function default_event_base() {
		return 0 === strpos( (string) get_option( 'WPLANG' ), 'sv' ) ? 'evenemang' : 'events';
	}

	/**
	 * Locks the address word once: saves the default when nothing is saved yet
	 * (activation, or the first load after an update from a version without it).
	 *
	 * @return string The word in use.
	 */
	public static function lock_event_base() {
		$settings = self::get();
		if ( '' === $settings['event_base'] ) {
			$settings['event_base'] = self::default_event_base();
			self::save( $settings );
		}
		return $settings['event_base'];
	}

	/**
	 * A public venue key: 24 lowercase hex characters (what Goboblo hands out).
	 * Anything else gives ''.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_key( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$key = strtolower( trim( (string) $value ) );
		return preg_match( '/^[a-f0-9]{24}$/', $key ) ? $key : '';
	}

	/**
	 * The venue's saved widget language from Goboblo (`widget_config.lang`):
	 * one of LANGS or "auto". Same rule as the widget designer.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_saved_lang( $value ) {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		return in_array( $value, self::LANGS, true ) ? $value : 'auto';
	}

	/**
	 * A language chosen on a block or shortcode:
	 * ''     = same as the venue's widget in Goboblo (the default),
	 * 'auto' = the guest's browser language (no `lang` in the address),
	 * or one of LANGS. Anything else gives ''.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_lang_choice( $value ) {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( 'auto' === $value || in_array( $value, self::LANGS, true ) ) {
			return $value;
		}
		return '';
	}

	/**
	 * A booking channel. Anything unknown is "own_site" (adds nothing to the address).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_channel( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		return in_array( $value, self::CHANNELS, true ) ? $value : 'own_site';
	}

	/**
	 * A campaign name from a block or shortcode, cleaned the way the dashboard's
	 * campaign field does it: a one-line text field drops line breaks (CR, LF) and
	 * keeps everything else, tabs included. Trimming and the 60 limit happen in the
	 * address builder, exactly like the dashboard (`campaign.trim().slice(0, 60)`).
	 * Invalid UTF-8 gives '' (a browser can't produce it). The value is always
	 * percent-encoded in the address and escaped in HTML, so it can never break out.
	 *
	 * Shortcodes decode HTML entities first (see Goboblo_Shortcodes), because the
	 * classic editor saves "&" as "&amp;".
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_campaign( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = wp_check_invalid_utf8( (string) $value );
		return str_replace( array( "\r", "\n" ), '', $value );
	}

	/**
	 * Finds a saved venue by key.
	 *
	 * @param string $key Venue key.
	 * @return array|null
	 */
	public static function venue( $key ) {
		foreach ( self::get()['venues'] as $venue ) {
			if ( $venue['key'] === $key ) {
				return $venue;
			}
		}
		return null;
	}
}
