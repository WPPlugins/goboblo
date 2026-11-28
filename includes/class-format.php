<?php
/**
 * Dates, times and amounts in the venue's own language and currency (SPEC 2 §3:
 * "Formatering gör mottagaren med venue.locale").
 *
 * The API already sends every time as a local date, time and weekday in the
 * venue's time zone, so nothing here works out a time zone: it only writes the
 * values in the venue's language. A Swedish restaurant gets Swedish dates
 * ("tors 12 nov", "19:30", "495 kr") even on an English WordPress site.
 *
 * - Day and month names: a small built-in table for the languages Goboblo runs
 *   in (en, sv, nb, da, de, fi), so a box speaks its language without intl and
 *   without WordPress' language pack. Other languages use IntlDateFormatter when
 *   the intl extension is there, otherwise English.
 * - Amounts: NumberFormatter when intl is there, otherwise a formatter that writes
 *   exactly what intl (ICU 74) writes for the boxes' locales (sv-SE, en-GB, en-US,
 *   nb-NO, da-DK, de-DE, de-AT) and the currencies SEK, NOK, DKK, EUR, USD, GBP.
 *   Whole amounts are written without decimals ("$45", not "$45.00").
 * - Today's date in the venue's time zone: wp_date().
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Formatting in the venue's locale.
 */
class Goboblo_Format {

	const NBSP = "\xC2\xA0";

	/**
	 * Use intl when it is there. Only the tests switch it off, to try the path that
	 * hosts without intl take.
	 *
	 * @var bool
	 */
	public static $use_intl = true;

	/**
	 * Amounts without intl, per locale: decimal mark, thousands separator, symbol
	 * before (true) or after the number, a space between symbol and number, and the
	 * symbols the locale uses (other currencies are written with their code, which
	 * always gets the space). Read from ICU 74 (php-wasm 8.5 and 7.4).
	 *
	 * @var array
	 */
	private static $money = array(
		'sv-SE' => array( ',', "\xC2\xA0", false, true, array( 'SEK' => 'kr', 'NOK' => 'Nkr', 'DKK' => 'Dkr', 'EUR' => '€', 'USD' => 'US$' ) ),
		'en-GB' => array( '.', ',', true, false, array( 'EUR' => '€', 'USD' => 'US$', 'GBP' => '£' ) ),
		'en-US' => array( '.', ',', true, false, array( 'EUR' => '€', 'USD' => '$', 'GBP' => '£' ) ),
		'nb-NO' => array( ',', "\xC2\xA0", false, true, array( 'NOK' => 'kr', 'EUR' => '€', 'GBP' => '£' ) ),
		'da-DK' => array( ',', '.', false, true, array( 'DKK' => 'kr.', 'EUR' => '€', 'USD' => 'US$', 'GBP' => '£' ) ),
		'de-DE' => array( ',', '.', false, true, array( 'EUR' => '€', 'USD' => '$', 'GBP' => '£' ) ),
		'de-AT' => array( ',', '.', true, true, array( 'EUR' => '€', 'USD' => '$', 'GBP' => '£' ) ),
	);

	/**
	 * Names per language: short weekdays (0 = Sunday), long weekdays, short months, long months.
	 *
	 * @var array
	 */
	private static $names = array(
		'en' => array(
			array( 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ),
			array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ),
			array( 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' ),
			array( 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ),
		),
		'sv' => array(
			array( 'sön', 'mån', 'tis', 'ons', 'tors', 'fre', 'lör' ),
			array( 'söndag', 'måndag', 'tisdag', 'onsdag', 'torsdag', 'fredag', 'lördag' ),
			array( 'jan', 'feb', 'mars', 'apr', 'maj', 'juni', 'juli', 'aug', 'sep', 'okt', 'nov', 'dec' ),
			array( 'januari', 'februari', 'mars', 'april', 'maj', 'juni', 'juli', 'augusti', 'september', 'oktober', 'november', 'december' ),
		),
		'nb' => array(
			array( 'søn', 'man', 'tir', 'ons', 'tor', 'fre', 'lør' ),
			array( 'søndag', 'mandag', 'tirsdag', 'onsdag', 'torsdag', 'fredag', 'lørdag' ),
			array( 'jan', 'feb', 'mar', 'apr', 'mai', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'des' ),
			array( 'januar', 'februar', 'mars', 'april', 'mai', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'desember' ),
		),
		'da' => array(
			array( 'søn', 'man', 'tir', 'ons', 'tor', 'fre', 'lør' ),
			array( 'søndag', 'mandag', 'tirsdag', 'onsdag', 'torsdag', 'fredag', 'lørdag' ),
			array( 'jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec' ),
			array( 'januar', 'februar', 'marts', 'april', 'maj', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'december' ),
		),
		'de' => array(
			array( 'So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa' ),
			array( 'Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag' ),
			array( 'Jan', 'Feb', 'März', 'Apr', 'Mai', 'Juni', 'Juli', 'Aug', 'Sept', 'Okt', 'Nov', 'Dez' ),
			array( 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' ),
		),
		'fi' => array(
			array( 'su', 'ma', 'ti', 'ke', 'to', 'pe', 'la' ),
			array( 'sunnuntai', 'maanantai', 'tiistai', 'keskiviikko', 'torstai', 'perjantai', 'lauantai' ),
			array( '1.', '2.', '3.', '4.', '5.', '6.', '7.', '8.', '9.', '10.', '11.', '12.' ),
			array( '1.', '2.', '3.', '4.', '5.', '6.', '7.', '8.', '9.', '10.', '11.', '12.' ),
		),
	);

	/**
	 * Language of a locale for the tables: "sv-SE" → "sv", "nb-NO"/"no" → "nb".
	 *
	 * @param string $locale Locale ("en-US").
	 * @return string
	 */
	public static function lang( $locale ) {
		$lang = strtolower( substr( (string) $locale, 0, 2 ) );
		if ( 'no' === $lang || 'nn' === $lang ) {
			$lang = 'nb';
		}
		return $lang;
	}

	/**
	 * A clean locale ("en-US"); "en-US" when unknown.
	 *
	 * @param mixed $locale Raw locale.
	 * @return string
	 */
	public static function clean_locale( $locale ) {
		$locale = is_string( $locale ) ? str_replace( '_', '-', trim( $locale ) ) : '';
		return preg_match( '/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/', $locale ) ? $locale : 'en-US';
	}

	/**
	 * Does the locale write times with AM/PM?
	 *
	 * @param string $locale Locale.
	 * @return bool
	 */
	public static function twelve_hour( $locale ) {
		return in_array( strtolower( (string) $locale ), array( 'en-us', 'en-ca', 'en-au', 'en-nz', 'en-ph', 'en-in' ), true );
	}

	/**
	 * A name from the table, or from intl, or English.
	 *
	 * @param string $locale Locale.
	 * @param int    $set    0 short weekday, 1 long weekday, 2 short month, 3 long month.
	 * @param int    $index  Weekday 0–6 (0 = Sunday) or month 0–11.
	 * @return string
	 */
	public static function name( $locale, $set, $index ) {
		$lang = self::lang( $locale );
		if ( 'de-at' === strtolower( (string) $locale ) && 0 === (int) $index && $set >= 2 ) {
			return 2 === $set ? 'Jän' : 'Jänner'; // Austrian German, as the booking box writes it.
		}
		if ( isset( self::$names[ $lang ][ $set ][ $index ] ) ) {
			return self::$names[ $lang ][ $set ][ $index ];
		}
		if ( self::$use_intl && class_exists( 'IntlDateFormatter' ) ) {
			$patterns = array( 'EEE', 'EEEE', 'MMM', 'MMMM' );
			// 2023-01-01 was a Sunday; 2023-<month>-01 for months.
			$date = $set < 2 ? gmmktime( 12, 0, 0, 1, 1 + $index, 2023 ) : gmmktime( 12, 0, 0, 1 + $index, 1, 2023 );
			$fmt  = new IntlDateFormatter( str_replace( '-', '_', $locale ), IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', null, $patterns[ $set ] );
			$out  = $fmt->format( $date );
			if ( is_string( $out ) && '' !== $out ) {
				return $out;
			}
		}
		return self::$names['en'][ $set ][ $index ];
	}

	/**
	 * Splits "YYYY-MM-DD".
	 *
	 * @param string $date Date.
	 * @return array|null array( year, month 1–12, day ) or null.
	 */
	private static function parts( $date ) {
		if ( ! is_string( $date ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) ) {
			return null;
		}
		return array( (int) $m[1], (int) $m[2], (int) $m[3] );
	}

	/**
	 * Weekday 0–6 of a date (0 = Sunday).
	 *
	 * @param string $date "YYYY-MM-DD".
	 * @return int
	 */
	public static function weekday_of( $date ) {
		$p = self::parts( $date );
		return $p ? (int) gmdate( 'w', gmmktime( 12, 0, 0, $p[1], $p[2], $p[0] ) ) : 0;
	}

	/**
	 * A date: "Thu, Nov 12" (en-US), "Thu 12 Nov" (en-GB), "tors 12 nov" (sv),
	 * "Do 12. Nov" (de) … The year is added when it isn't this year.
	 *
	 * @param string $locale Locale.
	 * @param string $date   "YYYY-MM-DD".
	 * @param bool   $long   Long names ("Thursday, November 12").
	 * @param string $today  Today ("YYYY-MM-DD") in the venue's time zone, for the year.
	 * @return string
	 */
	public static function date( $locale, $date, $long = false, $today = '' ) {
		$p = self::parts( $date );
		if ( ! $p ) {
			return '';
		}
		$wd    = self::name( $locale, $long ? 1 : 0, self::weekday_of( $date ) );
		$mon   = self::name( $locale, $long ? 3 : 2, $p[1] - 1 );
		$day   = (string) $p[2];
		$year  = ( '' !== $today && substr( $today, 0, 4 ) !== substr( $date, 0, 4 ) ) ? (string) $p[0] : '';
		$lang  = self::lang( $locale );
		$is_us = in_array( strtolower( $locale ), array( 'en-us', 'en-ca', 'en-ph' ), true );
		if ( 'en' === $lang && $is_us ) {
			return $wd . ', ' . $mon . ' ' . $day . ( '' !== $year ? ', ' . $year : '' );
		}
		if ( 'de' === $lang ) {
			return $wd . ( $long ? ', ' : ' ' ) . $day . '. ' . $mon . ( '' !== $year ? ' ' . $year : '' );
		}
		if ( 'nb' === $lang || 'da' === $lang ) {
			return $wd . ' ' . $day . '. ' . $mon . ( '' !== $year ? ' ' . $year : '' );
		}
		if ( 'fi' === $lang ) {
			return $wd . ' ' . $day . '.' . $mon . ( '' !== $year ? $year : '' );
		}
		return $wd . ' ' . $day . ' ' . $mon . ( '' !== $year ? ' ' . $year : '' );
	}

	/**
	 * First letter upper case ("torsdag 12 november" → "Torsdag 12 november").
	 *
	 * @param string $text UTF-8 text.
	 * @return string
	 */
	public static function ucfirst( $text ) {
		if ( ! preg_match( '/^(.)(.*)$/us', (string) $text, $m ) ) {
			return (string) $text;
		}
		// mbstring is optional on some hosts (WordPress has no fallback for mb_strtoupper).
		return ( function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $m[1], 'UTF-8' ) : strtoupper( $m[1] ) ) . $m[2];
	}

	/**
	 * A time: "7:30 PM" (en-US), "19:30" (most), "19.30" (da, fi).
	 *
	 * @param string $locale Locale.
	 * @param string $time   "HH:MM".
	 * @return string
	 */
	public static function time( $locale, $time ) {
		if ( ! is_string( $time ) || ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $m ) ) {
			return '';
		}
		$h   = (int) $m[1];
		$min = $m[2];
		if ( self::twelve_hour( $locale ) ) {
			$suffix = $h >= 12 ? 'PM' : 'AM';
			$h12    = 0 === $h % 12 ? 12 : $h % 12;
			return $h12 . ( '00' === $min ? '' : ':' . $min ) . self::NBSP . $suffix;
		}
		$sep = in_array( self::lang( $locale ), array( 'da', 'fi' ), true ) ? '.' : ':';
		return sprintf( '%02d', $h ) . $sep . $min;
	}

	/**
	 * The local time part of "2026-11-12T19:30:00-05:00" ("19:30"), or ''.
	 *
	 * @param mixed $iso ISO time with offset.
	 * @return string
	 */
	public static function clock_of( $iso ) {
		return is_string( $iso ) && preg_match( '/^\d{4}-\d{2}-\d{2}T(\d{2}:\d{2})/', $iso, $m ) ? $m[1] : '';
	}

	/**
	 * The local date part of an ISO time ("2026-11-12"), or ''.
	 *
	 * @param mixed $iso ISO time with offset.
	 * @return string
	 */
	public static function date_of( $iso ) {
		return is_string( $iso ) && preg_match( '/^(\d{4}-\d{2}-\d{2})T/', $iso, $m ) ? $m[1] : '';
	}

	/**
	 * Start and end time: "7:30 PM – 9:30 PM", "19:30–21:30". Only the start when the
	 * end is missing or on another day.
	 *
	 * @param string $locale    Locale.
	 * @param string $start     "HH:MM" or ''.
	 * @param string $date      Start date.
	 * @param mixed  $ends_at   endsAtLocal (ISO) or null.
	 * @return string
	 */
	public static function time_range( $locale, $start, $date, $ends_at ) {
		$from = self::time( $locale, $start );
		if ( '' === $from ) {
			return '';
		}
		$end = self::clock_of( $ends_at );
		if ( '' === $end || self::date_of( $ends_at ) !== $date ) {
			return $from;
		}
		$to = self::time( $locale, $end );
		return self::twelve_hour( $locale ) ? $from . ' – ' . $to : $from . '–' . $to;
	}

	/**
	 * An amount in the smallest unit ("4500" cents) in the venue's currency:
	 * "$45", "$45.50", "495 kr", "12 €".
	 *
	 * @param string $locale   Locale.
	 * @param int    $minor    Amount in the smallest unit.
	 * @param string $currency ISO 4217 ("USD").
	 * @return string
	 */
	public static function money( $locale, $minor, $currency ) {
		$minor    = (int) $minor;
		$currency = is_string( $currency ) && preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : 'USD';
		$whole    = 0 === $minor % 100;
		if ( self::$use_intl && class_exists( 'NumberFormatter' ) ) {
			$fmt = new NumberFormatter( str_replace( '-', '_', $locale ), NumberFormatter::CURRENCY );
			if ( $whole ) {
				$fmt->setAttribute( NumberFormatter::MIN_FRACTION_DIGITS, 0 );
				$fmt->setAttribute( NumberFormatter::MAX_FRACTION_DIGITS, 0 );
			}
			$out = $fmt->formatCurrency( $minor / 100, $currency );
			if ( is_string( $out ) && '' !== $out ) {
				return $out;
			}
		}
		return self::money_fallback( $locale, $minor, $currency );
	}

	/**
	 * The simple formatter used without intl.
	 *
	 * @param string $locale   Locale.
	 * @param int    $minor    Amount in the smallest unit.
	 * @param string $currency ISO 4217.
	 * @return string
	 */
	public static function money_fallback( $locale, $minor, $currency ) {
		$lang     = self::lang( $locale );
		$decimals = 0 === $minor % 100 ? 0 : 2;
		$value    = abs( $minor ) / 100;
		$sign     = $minor < 0 ? '-' : '';
		$rule     = self::money_rule( $locale );
		if ( $rule ) {
			list( $dec, $group, $before, $space, $symbols ) = $rule;
			$number = number_format( $value, $decimals, $dec, $group );
			$symbol = isset( $symbols[ $currency ] ) ? $symbols[ $currency ] : $currency;
			$gap    = $space || ! isset( $symbols[ $currency ] ) ? self::NBSP : '';
			return $sign . ( $before ? $symbol . $gap . $number : $number . $gap . $symbol );
		}
		if ( 'en' === $lang ) {
			$number = number_format( $value, $decimals, '.', ',' );
		} elseif ( 'de' === $lang || 'da' === $lang ) {
			$number = number_format( $value, $decimals, ',', '.' );
		} else {
			$number = number_format( $value, $decimals, ',', self::NBSP );
		}
		$symbols = array(
			'USD' => '$',
			'GBP' => '£',
			'EUR' => '€',
			'SEK' => 'kr',
			'NOK' => 'kr',
			'DKK' => 'kr.',
		);
		if ( 'en' === $lang && isset( $symbols[ $currency ] ) && in_array( $currency, array( 'USD', 'GBP', 'EUR' ), true ) ) {
			return $sign . $symbols[ $currency ] . $number;
		}
		if ( isset( $symbols[ $currency ] ) && ! ( 'USD' === $currency && 'en' !== $lang ) ) {
			return $sign . $number . self::NBSP . $symbols[ $currency ];
		}
		return $sign . $number . self::NBSP . $currency;
	}

	/**
	 * The rule for amounts without intl for a locale (see $money), null when there is
	 * none ("sv" → sv-SE, "no"/"nb" → nb-NO, "da" → da-DK, "de" → de-DE).
	 *
	 * @param string $locale Locale.
	 * @return array|null
	 */
	private static function money_rule( $locale ) {
		$locale = str_replace( '_', '-', (string) $locale );
		foreach ( array_keys( self::$money ) as $known ) {
			if ( 0 === strcasecmp( $known, $locale ) ) {
				return self::$money[ $known ];
			}
		}
		$by_lang = array(
			'sv' => 'sv-SE',
			'nb' => 'nb-NO',
			'da' => 'da-DK',
			'de' => 'de-DE',
		);
		$lang    = self::lang( $locale );
		return isset( $by_lang[ $lang ] ) && strlen( $locale ) <= 2 ? self::$money[ $by_lang[ $lang ] ] : null;
	}

	/**
	 * Today's date ("YYYY-MM-DD") in a time zone.
	 *
	 * @param string $timezone IANA time zone.
	 * @return string
	 */
	public static function today( $timezone ) {
		try {
			$tz = new DateTimeZone( is_string( $timezone ) && '' !== $timezone ? $timezone : 'UTC' );
		} catch ( Exception $e ) {
			$tz = new DateTimeZone( 'UTC' );
		}
		return wp_date( 'Y-m-d', null, $tz );
	}

	/**
	 * A date some days later ("YYYY-MM-DD").
	 *
	 * @param string $date "YYYY-MM-DD".
	 * @param int    $days Days.
	 * @return string
	 */
	public static function add_days( $date, $days ) {
		$p = self::parts( $date );
		return $p ? gmdate( 'Y-m-d', gmmktime( 12, 0, 0, $p[1], $p[2] + (int) $days, $p[0] ) ) : '';
	}
}
