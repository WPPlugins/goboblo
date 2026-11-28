<?php
/**
 * Connecting the site to Goboblo (SPEC 3 §5).
 *
 * W1: paste a venue key (or the booking link). The key is checked against the API
 * before it is saved, and the venue's name is read from there.
 *
 * "Connect with Goboblo" is shown but switched off until the connect page exists
 * in the dashboard (W5). It is controlled by the filter `goboblo_connect_enabled`
 * (default false).
 *
 * TODO(W5): the return step — check `state` against the transient, confirm each
 * returned key with the API and save (SPEC 3 §5 steps 3–4).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connect flow and adding venues.
 */
class Goboblo_Connect {

	const CONNECT_URL  = 'https://app.goboblo.com/connect/wordpress';
	const STATE_PREFIX = 'goboblo_state_';

	/** The daily check of the owner's word for the guests (WP-Cron). */
	const WORDING_HOOK = 'goboblo_wording';

	/**
	 * Hooks: the daily check, and its schedule on the first admin page load (a site that got
	 * this version as an update, without re-activation).
	 */
	public static function init() {
		add_action( self::WORDING_HOOK, array( __CLASS__, 'refresh_wordings' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule_wording' ) );
	}

	/**
	 * Schedules the daily check once (activation, and the first admin page load).
	 */
	public static function schedule_wording() {
		if ( false === wp_next_scheduled( self::WORDING_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'daily', self::WORDING_HOOK );
		}
	}

	/**
	 * Removes the daily check (deactivation).
	 */
	public static function unschedule_wording() {
		wp_clear_scheduled_hook( self::WORDING_HOOK );
	}

	/**
	 * The daily check: the owner's word for the guests ("book" or "request", chosen in
	 * Goboblo under Settings → Booking) for every saved venue, so the table buttons follow a
	 * change without anyone clicking "Update from Goboblo".
	 *
	 * - Read from /location (`bookingWording`) with the plugin's client and cache.
	 * - Only the word is saved. Name, language, slug, country and everything else stay as
	 *   saved, so the booking block's address (The Long Hall's) can't change.
	 * - No answer, an error, an answer kept from before (the backup, Goboblo down) or an
	 *   answer without the field: the saved word stays.
	 * - Nothing is written when no word changed.
	 *
	 * @return array Venue key → "changed" | "same" | "kept".
	 */
	public static function refresh_wordings() {
		$out   = array();
		$words = array();
		foreach ( Goboblo_Settings::get()['venues'] as $venue ) {
			$word = self::wording_from_goboblo( $venue['key'] );
			if ( '' === $word ) {
				$out[ $venue['key'] ] = 'kept';
				continue;
			}
			$out[ $venue['key'] ]   = $word === $venue['wording'] ? 'same' : 'changed';
			$words[ $venue['key'] ] = $word;
		}
		if ( ! in_array( 'changed', $out, true ) ) {
			return $out;
		}
		// Read again just before writing (the calls above take a moment), and change only the word.
		$settings = Goboblo_Settings::get();
		foreach ( $settings['venues'] as $i => $venue ) {
			if ( isset( $words[ $venue['key'] ] ) ) {
				$settings['venues'][ $i ]['wording'] = $words[ $venue['key'] ];
			}
		}
		Goboblo_Settings::save( $settings );
		return $out;
	}

	/**
	 * The owner's word from Goboblo's /location answer ('' when there is no usable answer).
	 *
	 * @param string $key Venue key.
	 * @return string "book" | "request" | ''.
	 */
	private static function wording_from_goboblo( $key ) {
		$res = Goboblo_Client::get( '/v1/public/location', array( 'key' => $key ) );
		if ( ! $res['ok'] || ! in_array( $res['source'], array( 'live', 'cache' ), true ) || ! is_array( $res['data'] ) || ! array_key_exists( 'bookingWording', $res['data'] ) ) {
			return '';
		}
		return Goboblo_Settings::sanitize_wording( $res['data']['bookingWording'] );
	}

	/**
	 * Is "Connect with Goboblo" switched on? Off until the connect page exists (W5).
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) apply_filters( 'goboblo_connect_enabled', false );
	}

	/**
	 * Address for "Connect with Goboblo" (SPEC 3 §5 step 1), with a one-time state
	 * kept for 10 minutes. Only used when the button is switched on.
	 *
	 * @return string
	 */
	public static function connect_url() {
		$state = wp_generate_password( 32, false, false );
		set_transient( self::STATE_PREFIX . $state, get_current_user_id(), 10 * MINUTE_IN_SECONDS );
		return add_query_arg(
			array(
				'site'   => rawurlencode( home_url() ),
				'return' => rawurlencode( admin_url( 'admin.php?page=goboblo' ) ),
				'state'  => rawurlencode( $state ),
			),
			self::CONNECT_URL
		);
	}

	/**
	 * Finds the venue key in what the owner pasted: the key itself, or a booking
	 * link / embed code that contains `key=<key>`. Returns '' when there is none.
	 *
	 * @param mixed $raw Pasted text.
	 * @return string
	 */
	public static function extract_key( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$raw = trim( (string) $raw );
		$key = Goboblo_Settings::sanitize_key( $raw );
		if ( '' !== $key ) {
			return $key;
		}
		if ( preg_match( '/[?&;]key=([a-f0-9]{24})(?![a-f0-9])/i', $raw, $m ) ) {
			return strtolower( $m[1] );
		}
		return '';
	}

	/**
	 * Checks a pasted key with Goboblo and saves the venue.
	 *
	 * @param mixed $raw Pasted text.
	 * @return array array( 'code' => string, 'venue' => array|null ). Codes:
	 *               added, exists, invalid_key, not_found, unavailable, too_many.
	 */
	public static function add_venue( $raw ) {
		$key = self::extract_key( $raw );
		if ( '' === $key ) {
			return array(
				'code'  => 'invalid_key',
				'venue' => null,
			);
		}

		$settings = Goboblo_Settings::get();
		foreach ( $settings['venues'] as $venue ) {
			if ( $venue['key'] === $key ) {
				return array(
					'code'  => 'exists',
					'venue' => $venue,
				);
			}
		}
		if ( count( $settings['venues'] ) >= Goboblo_Settings::MAX_VENUES ) {
			return array(
				'code'  => 'too_many',
				'venue' => null,
			);
		}

		$check = Goboblo_Client::confirm_venue( $key, true );
		if ( ! $check['ok'] ) {
			return array(
				'code'  => $check['error'],
				'venue' => null,
			);
		}

		$settings['venues'][] = $check['venue'];
		if ( '' === $settings['default_venue'] ) {
			$settings['default_venue'] = $key;
		}
		Goboblo_Settings::save( $settings );

		return array(
			'code'  => 'added',
			'venue' => $check['venue'],
		);
	}

	/**
	 * Reads a saved venue's name and language again from Goboblo.
	 *
	 * @param string $key Venue key.
	 * @return string Code: refreshed, not_found, unavailable, unknown.
	 */
	public static function refresh_venue( $key ) {
		$key      = Goboblo_Settings::sanitize_key( $key );
		$settings = Goboblo_Settings::get();
		foreach ( $settings['venues'] as $i => $venue ) {
			if ( $venue['key'] !== $key ) {
				continue;
			}
			$check = Goboblo_Client::confirm_venue( $key, true );
			if ( ! $check['ok'] ) {
				return $check['error'];
			}
			$settings['venues'][ $i ] = $check['venue'];
			Goboblo_Settings::save( $settings );
			return 'refreshed';
		}
		return 'unknown';
	}

	/**
	 * Removes a saved venue. Only saved venues are shown on the site, so its booking
	 * boxes disappear from the pages; the admin page asks before removing.
	 *
	 * @param string $key Venue key.
	 * @return string Code: removed, unknown.
	 */
	public static function remove_venue( $key ) {
		$key      = Goboblo_Settings::sanitize_key( $key );
		$settings = Goboblo_Settings::get();
		$before   = count( $settings['venues'] );
		$settings['venues'] = array_values(
			array_filter(
				$settings['venues'],
				function ( $venue ) use ( $key ) {
					return $venue['key'] !== $key;
				}
			)
		);
		if ( count( $settings['venues'] ) === $before ) {
			return 'unknown';
		}
		if ( $settings['default_venue'] === $key ) {
			$settings['default_venue'] = '';
		}
		Goboblo_Settings::save( $settings );
		return 'removed';
	}

	/**
	 * Makes a saved venue the default (used when a block or shortcode names none).
	 *
	 * @param string $key Venue key.
	 * @return string Code: default, unknown.
	 */
	public static function set_default( $key ) {
		$key      = Goboblo_Settings::sanitize_key( $key );
		$settings = Goboblo_Settings::get();
		foreach ( $settings['venues'] as $venue ) {
			if ( $venue['key'] === $key ) {
				$settings['default_venue'] = $key;
				Goboblo_Settings::save( $settings );
				return 'default';
			}
		}
		return 'unknown';
	}
}
