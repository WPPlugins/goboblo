<?php
/**
 * Reads public data from Goboblo's API (SPEC 3 §6).
 *
 * - wp_remote_get, 3 s timeout, User-Agent "Goboblo-WordPress/<version> (+<home_url>)".
 * - Cache: one transient per address. Lifetime from the answer's
 *   `Cache-Control: s-maxage` (otherwise max-age, otherwise 300 s).
 * - Backup: the last good answer is also kept for 24 h and used when the API
 *   can't be reached or answers with a server error.
 * - Pages read through read(): an expired answer that is still inside the
 *   answer's `stale-while-revalidate` window is shown at once, and a refresh is
 *   scheduled in the background (wp_schedule_single_event). The page never waits
 *   for the API when it doesn't have to. Older than that, the page asks the API
 *   (3 s at most) and falls back to the backup.
 * - A clear "no" (404) is remembered for as long as the API says (at least 30 s),
 *   and is never answered with old data.
 *
 * Only public addresses are called, and only after the site owner has added a
 * venue (nothing is sent before that).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * HTTP client for api.goboblo.com.
 */
class Goboblo_Client {

	const TIMEOUT       = 3;
	const DEFAULT_TTL   = 300;
	const MIN_TTL       = 30;
	const MAX_TTL       = 3600;
	const BACKUP_TTL    = DAY_IN_SECONDS;
	const DEFAULT_SWR   = 600;
	const CACHE_PREFIX  = 'goboblo_c_';
	const BACKUP_PREFIX = 'goboblo_b_';
	const STAMP_PREFIX  = 'goboblo_s_';
	const NO_PREFIX     = 'goboblo_n_';
	const REFRESH_HOOK  = 'goboblo_refresh';
	const DOWN_PREFIX   = 'goboblo_d_';
	const DOWN_TTL      = 30;

	/**
	 * Hooks: the background refresh.
	 */
	public static function init() {
		add_action( self::REFRESH_HOOK, array( __CLASS__, 'refresh' ), 10, 2 );
	}

	/**
	 * "Goboblo-WordPress/0.1.1 (+https://example.com)".
	 *
	 * @return string
	 */
	public static function user_agent() {
		return 'Goboblo-WordPress/' . GOBOBLO_VERSION . ' (+' . home_url() . ')';
	}

	/**
	 * Full address for a public API path.
	 *
	 * @param string $path  Path, e.g. "/v1/public/location".
	 * @param array  $query Query parameters.
	 * @return string
	 */
	public static function url( $path, array $query = array() ) {
		$url = GOBOBLO_API_BASE . $path;
		if ( ! empty( $query ) ) {
			$url .= '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
		}
		return $url;
	}

	/**
	 * GET a public API path and decode the JSON answer.
	 *
	 * Returns an array with:
	 * - ok     bool        true when there is data to use
	 * - status int         HTTP status (0 when the request failed)
	 * - data   array|null  decoded JSON
	 * - source string      "cache" | "live" | "backup" | "stale" | "none"
	 * - error  string      "" | "not_found" | "bad_request" | "unavailable"
	 * - body   array|null  the decoded body of a 404 (e.g. { error: "unknown_key" })
	 *
	 * @param string $path  Path.
	 * @param array  $query Query parameters.
	 * @param bool   $fresh Skip the cache (the backup is still used if the API is down).
	 * @return array
	 */
	public static function get( $path, array $query = array(), $fresh = false ) {
		$url  = self::url( $path, $query );
		$hash = md5( $url );

		if ( ! $fresh ) {
			$cached = get_transient( self::CACHE_PREFIX . $hash );
			if ( is_array( $cached ) ) {
				return self::result( true, 200, $cached, 'cache', '' );
			}
			$no = get_transient( self::NO_PREFIX . $hash );
			if ( is_array( $no ) ) {
				return self::result( false, 404, null, 'none', 'not_found', $no );
			}
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'user-agent'  => self::user_agent(),
				'headers'     => array( 'Accept' => 'application/json' ),
			)
		);

		$status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		if ( 200 === $status ) {
			$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( is_array( $data ) ) {
				$header = wp_remote_retrieve_header( $response, 'cache-control' );
				$ttl    = self::ttl_from( $header );
				set_transient( self::CACHE_PREFIX . $hash, $data, $ttl );
				set_transient( self::BACKUP_PREFIX . $hash, $data, self::BACKUP_TTL );
				set_transient(
					self::STAMP_PREFIX . $hash,
					array(
						'at'  => time(),
						'ttl' => $ttl,
						'swr' => self::swr_from( $header ),
					),
					self::BACKUP_TTL
				);
				delete_transient( self::NO_PREFIX . $hash );
				delete_transient( self::down_key( $query ) );
				return self::result( true, 200, $data, 'live', '' );
			}
			$status = 0; // A 200 without JSON counts as "can't reach".
		}

		$body404 = array();
		if ( 404 === $status ) {
			$body404 = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$body404 = is_array( $body404 ) ? $body404 : array();
			// For the content API a 404 is a clear "no" only with the contract's own
			// answer (unknown_event, unknown_key). Any other 404 (NestJS "Cannot GET", an
			// API without /content after a rollback) counts as "can't reach": the backup
			// is used and kept.
			if ( 0 !== strpos( $path, '/v1/public/content/' ) || self::is_clear_no( $body404 ) ) {
				// A clear "no" from the API: never answer it with old data, and forget the old data.
				delete_transient( self::CACHE_PREFIX . $hash );
				delete_transient( self::BACKUP_PREFIX . $hash );
				delete_transient( self::STAMP_PREFIX . $hash );
				set_transient( self::NO_PREFIX . $hash, $body404, self::ttl_from( wp_remote_retrieve_header( $response, 'cache-control' ) ) );
				return self::result( false, 404, null, 'none', 'not_found', $body404 );
			}
		}
		if ( $status >= 400 && $status < 500 && 429 !== $status && 404 !== $status ) {
			return self::result( false, $status, null, 'none', 'bad_request' );
		}

		// Network error, timeout, 429, 5xx (or the content API's unclear 404): Goboblo
		// can't be reached. Remembered for a short while, so page views don't each wait
		// for a timeout (read()). Then the backup if there is one.
		set_transient( self::down_key( $query ), time(), self::DOWN_TTL );
		$kept = get_transient( self::BACKUP_PREFIX . $hash );
		if ( is_array( $kept ) ) {
			return self::result( true, $status, $kept, 'backup', '' );
		}
		return self::result( false, $status, null, 'none', 'unavailable', $body404 ? $body404 : null );
	}

	/**
	 * The content API's own 404 answers (contract.ts UnknownKeySchema,
	 * UnknownEventSchema, UnknownMatchSchema): the only 404s that mean "this doesn't exist".
	 *
	 * @param mixed $body Decoded 404 body.
	 * @return bool
	 */
	public static function is_clear_no( $body ) {
		return is_array( $body ) && isset( $body['error'] ) && in_array( $body['error'], array( 'unknown_event', 'unknown_key', 'unknown_match' ), true );
	}

	/**
	 * Can read() answer this address without asking Goboblo (fresh cache, a
	 * remembered 404, or an expired answer inside its stale-while-revalidate window)?
	 *
	 * @param string $path  Path.
	 * @param array  $query Query parameters.
	 * @return bool
	 */
	public static function answered_locally( $path, array $query = array() ) {
		$hash = md5( self::url( $path, $query ) );
		if ( is_array( get_transient( self::CACHE_PREFIX . $hash ) ) || is_array( get_transient( self::NO_PREFIX . $hash ) ) ) {
			return true;
		}
		$stamp = get_transient( self::STAMP_PREFIX . $hash );
		return is_array( get_transient( self::BACKUP_PREFIX . $hash ) ) && is_array( $stamp ) && isset( $stamp['at'], $stamp['ttl'], $stamp['swr'] )
			&& time() - (int) $stamp['at'] <= (int) $stamp['ttl'] + (int) $stamp['swr'];
	}

	/**
	 * Only what the site has saved, never a call to Goboblo: the cached answer, a remembered 404,
	 * or the backup (however old, within its day). For wp-admin, which must not wait for Goboblo
	 * (W9 B1: the sports bar page's texts and colours there).
	 *
	 * @param string $path  Path.
	 * @param array  $query Query parameters.
	 * @return array Same shape as get() (source cache | backup | none).
	 */
	public static function saved( $path, array $query = array() ) {
		$hash   = md5( self::url( $path, $query ) );
		$cached = get_transient( self::CACHE_PREFIX . $hash );
		if ( is_array( $cached ) ) {
			return self::result( true, 200, $cached, 'cache', '' );
		}
		$no = get_transient( self::NO_PREFIX . $hash );
		if ( is_array( $no ) ) {
			return self::result( false, 404, null, 'none', 'not_found', $no );
		}
		$kept = get_transient( self::BACKUP_PREFIX . $hash );
		return is_array( $kept ) ? self::result( true, 0, $kept, 'backup', '' ) : self::result( false, 0, null, 'none', 'unavailable' );
	}

	/**
	 * For pages: like get(), but an expired answer inside its stale-while-revalidate
	 * window is returned at once (source "stale") and refreshed in the background.
	 *
	 * @param string $path  Path (must be under /v1/public/content/).
	 * @param array  $query Query parameters.
	 * @return array Same shape as get().
	 */
	public static function read( $path, array $query = array() ) {
		$hash   = md5( self::url( $path, $query ) );
		$cached = get_transient( self::CACHE_PREFIX . $hash );
		if ( is_array( $cached ) ) {
			return self::result( true, 200, $cached, 'cache', '' );
		}
		$no = get_transient( self::NO_PREFIX . $hash );
		if ( is_array( $no ) ) {
			return self::result( false, 404, null, 'none', 'not_found', $no );
		}
		$kept  = get_transient( self::BACKUP_PREFIX . $hash );
		$stamp = get_transient( self::STAMP_PREFIX . $hash );
		if ( is_array( $kept ) && is_array( $stamp ) && isset( $stamp['at'], $stamp['ttl'], $stamp['swr'] )
			&& time() - (int) $stamp['at'] <= (int) $stamp['ttl'] + (int) $stamp['swr'] ) {
			self::schedule_refresh( $path, $query );
			return self::result( true, 200, $kept, 'stale', '' );
		}
		if ( self::is_down( $query ) ) {
			// Goboblo couldn't be reached a moment ago: answer at once, without a call.
			return is_array( $kept ) ? self::result( true, 0, $kept, 'backup', '' ) : self::result( false, 0, null, 'none', 'unavailable' );
		}
		return self::get( $path, $query, true );
	}

	/**
	 * Was Goboblo unreachable for this venue in the last DOWN_TTL seconds? Only page
	 * reads (read()) look at this; the settings page and the background refresh
	 * always ask.
	 *
	 * @param array $query Query parameters (the venue key decides).
	 * @return bool
	 */
	public static function is_down( array $query = array() ) {
		return false !== get_transient( self::down_key( $query ) );
	}

	/**
	 * The transient that remembers "can't reach" for a venue (one per venue key: one
	 * venue timing out doesn't hold back the others).
	 *
	 * @param array $query Query parameters.
	 * @return string
	 */
	public static function down_key( array $query = array() ) {
		return self::DOWN_PREFIX . md5( isset( $query['key'] ) && is_scalar( $query['key'] ) ? (string) $query['key'] : '' );
	}

	/**
	 * Schedules one background refresh of an address (WordPress skips a duplicate
	 * that is already waiting).
	 *
	 * @param string $path  Path.
	 * @param array  $query Query parameters.
	 * @return void
	 */
	public static function schedule_refresh( $path, array $query ) {
		$args = array( (string) $path, $query );
		if ( false === wp_next_scheduled( self::REFRESH_HOOK, $args ) ) {
			wp_schedule_single_event( time(), self::REFRESH_HOOK, $args );
		}
	}

	/**
	 * The content addresses the plugin reads (SPEC 2): the venue, the events (and one event), the
	 * matches (and one match) and, since W9, the menu (C6). Only these are refreshed in the
	 * background.
	 */
	const CONTENT_PATHS = array( 'venue', 'events', 'matches', 'menu' );

	/**
	 * Is this one of the content addresses the plugin reads (CONTENT_PATHS, with an id or a slug
	 * after events/ and matches/)?
	 *
	 * @param mixed $path Path.
	 * @return bool
	 */
	public static function is_content_path( $path ) {
		return is_string( $path ) && 1 === preg_match( '#^/v1/public/content/(?:venue|menu|(?:events|matches)(?:/[a-z0-9-]{1,120})?)$#', $path );
	}

	/**
	 * The background refresh (WP-Cron). Only the public content addresses (CONTENT_PATHS).
	 *
	 * @param mixed $path  Path.
	 * @param mixed $query Query parameters.
	 * @return void
	 */
	public static function refresh( $path, $query = array() ) {
		if ( ! self::is_content_path( $path ) || ! is_array( $query ) ) {
			return;
		}
		self::get( $path, $query, true );
	}

	/**
	 * Cache lifetime from a Cache-Control header (s-maxage, then max-age).
	 *
	 * @param mixed $header Header value (string or array of strings).
	 * @return int Seconds.
	 */
	public static function ttl_from( $header ) {
		if ( is_array( $header ) ) {
			$header = implode( ',', $header );
		}
		$header = (string) $header;
		$ttl    = self::DEFAULT_TTL;
		if ( preg_match( '/(?:^|[,\s])s-maxage\s*=\s*(\d+)/i', $header, $m ) ) {
			$ttl = (int) $m[1];
		} elseif ( preg_match( '/(?:^|[,\s])max-age\s*=\s*(\d+)/i', $header, $m ) ) {
			$ttl = (int) $m[1];
		}
		return max( self::MIN_TTL, min( self::MAX_TTL, $ttl ) );
	}

	/**
	 * How long an expired answer may still be shown while it is refreshed
	 * (Cache-Control stale-while-revalidate, at most 24 h; 600 s when missing).
	 *
	 * @param mixed $header Header value.
	 * @return int Seconds.
	 */
	public static function swr_from( $header ) {
		if ( is_array( $header ) ) {
			$header = implode( ',', $header );
		}
		if ( preg_match( '/(?:^|[,\s])stale-while-revalidate\s*=\s*(\d+)/i', (string) $header, $m ) ) {
			return max( 0, min( DAY_IN_SECONDS, (int) $m[1] ) );
		}
		return self::DEFAULT_SWR;
	}

	/**
	 * Confirms a venue key and reads the venue's name, short address and saved
	 * widget language.
	 *
	 * - The key is checked with `GET /v1/public/content/venue?key=` (SPEC 2). It also
	 *   gives the venue's short address (slug) for the plain "Book a table" link.
	 * - The booking box language still comes from the frozen `GET /v1/public/location`
	 *   (`widgetConfig.lang`): content/venue's `lang` is the venue's language, not the
	 *   language saved on the widget, and the booking block must keep giving the exact
	 *   address of the dashboard's code (The Long Hall: `&lang=en`).
	 * - The same answer has the owner's word for the guests (`bookingWording`: "book" or
	 *   "request"), saved with the venue so the table buttons say what the booking box says.
	 * - Only the content API's own `unknown_key` stops here. Anything else from
	 *   content/venue (an older API without /content, 5xx, a timeout) falls back to
	 *   /location alone, as in W1. The short address can't be read then, so the one
	 *   saved before is kept (empty for a venue added now). Nothing breaks.
	 *
	 * Returns array( 'ok' => bool, 'error' => string, 'venue' => array|null ).
	 *
	 * @param string $key   Clean venue key.
	 * @param bool   $fresh Skip the cache.
	 * @return array
	 */
	public static function confirm_venue( $key, $fresh = false ) {
		$key = Goboblo_Settings::sanitize_key( $key );
		if ( '' === $key ) {
			return self::confirm_result( 'invalid_key', null );
		}

		$name    = '';
		$slug    = '';
		$country = '';
		$content = self::get( '/v1/public/content/venue', array( 'key' => $key ), $fresh );
		$item    = $content['ok'] && isset( $content['data']['item'] ) && is_array( $content['data']['item'] ) ? $content['data']['item'] : null;
		if ( null !== $item ) {
			$name    = isset( $item['name'] ) && is_string( $item['name'] ) ? $item['name'] : '';
			$slug    = isset( $item['slug'] ) && is_string( $item['slug'] ) ? $item['slug'] : '';
			$country = isset( $item['country'] ) && is_string( $item['country'] ) ? $item['country'] : '';
		} elseif ( 'not_found' === $content['error'] && self::is_unknown_key( $content['body'] ) ) {
			return self::confirm_result( 'not_found', null );
		}
		// Otherwise (an older API without /content, a server error, a timeout, or an
		// answer without the venue): carry on with /location as in W1. The short address
		// can't be read now, so the one saved before is kept (KAN-10).
		if ( null === $item ) {
			$saved = Goboblo_Settings::venue( $key );
			$slug  = is_array( $saved ) && isset( $saved['slug'] ) && is_string( $saved['slug'] ) ? $saved['slug'] : '';
		}

		$res = self::get( '/v1/public/location', array( 'key' => $key ), $fresh );
		if ( ! $res['ok'] ) {
			return self::confirm_result( 'not_found' === $res['error'] ? 'not_found' : 'unavailable', null );
		}

		$data   = $res['data'];
		$config = isset( $data['widgetConfig'] ) && is_array( $data['widgetConfig'] ) ? $data['widgetConfig'] : array();
		if ( '' === trim( $name ) ) {
			$name = isset( $data['name'] ) && is_string( $data['name'] ) ? $data['name'] : '';
		}
		if ( '' === $country ) {
			$country = isset( $data['country'] ) && is_string( $data['country'] ) ? $data['country'] : '';
		}
		$venue = Goboblo_Settings::sanitize_venue(
			array(
				'key'         => $key,
				'name'        => '' !== trim( $name ) ? $name : $key,
				'widget_lang' => isset( $config['lang'] ) ? $config['lang'] : 'auto',
				'country'     => $country,
				'checked_at'  => time(),
				'slug'        => $slug,
				// The owner's word for the guests: "request" or "book" (Goboblo's
				// features.bookingWording, in /location since 2026-09-09). Missing = "book".
				'wording'     => isset( $data['bookingWording'] ) ? $data['bookingWording'] : 'book',
			)
		);

		return self::confirm_result( null !== $venue ? '' : 'unavailable', $venue );
	}

	/**
	 * Is a 404 body the content API's "unknown key" answer (not an older API that
	 * lacks the address)?
	 *
	 * @param mixed $body Decoded 404 body.
	 * @return bool
	 */
	public static function is_unknown_key( $body ) {
		return is_array( $body ) && isset( $body['error'] ) && 'unknown_key' === $body['error'];
	}

	/**
	 * Result of confirm_venue().
	 *
	 * @param string     $error Error code ('' = ok).
	 * @param array|null $venue Venue.
	 * @return array
	 */
	private static function confirm_result( $error, $venue ) {
		return array(
			'ok'    => '' === $error && null !== $venue,
			'error' => $error,
			'venue' => $venue,
		);
	}

	/**
	 * Result shape.
	 *
	 * @param bool       $ok     Usable data.
	 * @param int        $status HTTP status.
	 * @param array|null $data   Data.
	 * @param string     $source Where the data came from.
	 * @param string     $error  Error code.
	 * @param array|null $body   Decoded body of a 404.
	 * @return array
	 */
	private static function result( $ok, $status, $data, $source, $error, $body = null ) {
		return array(
			'ok'     => $ok,
			'status' => $status,
			'data'   => $data,
			'source' => $source,
			'error'  => $error,
			'body'   => $body,
		);
	}
}
