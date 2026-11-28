<?php
/**
 * Language: one box = one language (SPEC 3 §6b, Johan's decision 2026-11-10).
 *
 * Every Goboblo box that shows content (events today; matches and Elementor later)
 * speaks ONE language: buttons, labels, "Every Saturday", dates, times, amounts,
 * the text read aloud and the plain "Book a table" link. Book opens the booking
 * box in the same language (`&lang=`, the widget's frozen parameter).
 *
 * The box's language, the first one Goboblo has wins:
 *   1. the block's or the shortcode's `lang`;
 *   2. the page's language (determine_locale(), so Polylang gives each page its own);
 *   3. the booking box's saved language (`widget_lang`, from the frozen /location);
 *   4. the venue's language (`lang` in content/venue);
 *   and English when none of them is a language Goboblo has.
 *
 * Goboblo has sv, en, no, da and de (the booking box's languages, apps/widget/src/i18n.ts).
 *
 * How the box speaks its language, also when it isn't the page's, and without PHP's intl:
 * - The texts are ordinary __() calls in the "goboblo" text domain (so the .pot,
 *   translate.wordpress.org and Plugin Check see them). The translations come from
 *   translate.wordpress.org: WordPress installs them as language packs in
 *   wp-content/languages/plugins/ for the languages the site has. The plugin ships
 *   none of its own. While a box is drawn, the filters gettext_goboblo /
 *   ngettext_goboblo / gettext_with_context_goboblo answer from that language pack's
 *   goboblo-<locale>.mo for the box's language, read with WordPress' MO class. A
 *   language whose pack isn't installed falls back to English. switch_to_locale() is
 *   not used: it would change WordPress' own texts in the middle of the page.
 * - Day and month names come from Goboblo_Format's own table, amounts from intl
 *   when it is there and from a formatter that writes the same thing otherwise.
 * - English is the source. A venue in the USA gets the American words the booking
 *   box uses there (B-066: "reservation" for "booking"), every other venue the
 *   English as written.
 *
 * Outside a box WordPress' own translation is used (the settings page in the admin
 * user's language, notes for editors); the filter only fills in from the same packs
 * where WordPress has none for a variant of the language (de_DE_formal → de_DE).
 *
 * The event address word (/events/) does not follow any of this: it is locked once.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * The box's language.
 */
class Goboblo_I18n {

	/** Goboblo's languages (= the booking box's, Goboblo_Settings::LANGS). */
	const LANGS = array( 'sv', 'en', 'no', 'da', 'de' );

	/** The language pack's locale per language (English is the source). */
	const FILES = array(
		'sv' => 'sv_SE',
		'no' => 'nb_NO',
		'da' => 'da_DK',
		'de' => 'de_DE',
	);

	/**
	 * American words for venues in the USA (B-066), as in the booking box's `us`
	 * overlay: only the texts that differ. English source → American.
	 */
	const US = array(
		'Booking opens %s'               => 'Reservations open %s',
		'Booking opens soon'             => 'Reservations open soon',
		'%s per booking'                 => '%s per reservation',
		'Deposit: %s per booking'        => 'Deposit: %s per reservation',
		'%s per booking deposit when you book' => '%s per reservation deposit when you book',
		'No booking needed'              => 'No reservation needed',
		'%d person per booking'          => '%d person per reservation',
		'%d people per booking'          => '%d people per reservation',
		'%1$d–%2$d people per booking'   => '%1$d–%2$d people per reservation',
		'Up to %d people per booking'    => 'Up to %d people per reservation',
		'At least %d people per booking' => 'At least %d people per reservation',
		'Add to your booking'            => 'Add to your reservation',
		'Booking by %s'                  => 'Reservations by %s',
		// W2: the match boxes, in the booking box's and the website's words for the USA
		// ("game", "game starts": BookingWidget.tsx us, B-083/B-091; Hemsidan's "Next game").
		// A text with a context is written "context|text" (design-ux W2 M2).
		'No table booking for this match' => 'No table reservations for this game',
		'Next match'                      => 'Next game',
		'match|Featured'                  => 'Featured game',
		'matches box|Book a table for the match' => 'Book a table for the game',
		// The owner chose "request" (features.bookingWording): the booking box's reqHdr words.
		'matches box|Request a table for the match' => 'Request a table for the game',
		'No matches coming up right now.' => 'No games coming up right now.',
		// v2: the calendar.
		'calendar filter|Matches'          => 'Games',
		'Matches and events'               => 'Games and events',
		'No matches today.'                => 'No games today.',
		'No matches tomorrow.'             => 'No games tomorrow.',
		'No matches on %s.'                => 'No games on %s.',
		'No matches or events today.'      => 'No games or events today.',
		'No matches or events tomorrow.'   => 'No games or events tomorrow.',
		'No matches or events on %s.'      => 'No games or events on %s.',
		'New kickoff time'                => 'New start time',
		'Kickoff in'                      => 'Game starts in',
		'Kickoff'                         => 'Game starts',
		'Kickoff in 5 minutes'            => 'Game starts in 5 minutes',
		// W9: the sports bar page's suggested texts and Elementor's section names (Goboblo_Lyktan::texts()).
		'sports bar page|Watch the match with us' => 'Watch the game with us',
		'sports bar page|Book a table for the match, so you have a seat when it starts.' => 'Book a table for the game, so you have a seat when it starts.',
		'sports bar page|Request a table for the match, and we get back to you.' => 'Request a table for the game, and we get back to you.',
		'sports bar page|See which matches we show and when they start.' => 'See which games we show and when they start.',
		'sports bar page|See you at the next match' => 'See you at the next game',
		// The editors' label over the reserve heading (Goboblo_Lyktan::editor_css()).
		'sports bar page|Shown when there are no matches' => 'Shown when there are no games',
		'sports bar page|Next match'        => 'Next game',
		'sports bar page|Photo tip: your place when it is full and the match is on. Landscape, at least 1600 pixels wide. Click the photo and choose Replace.' => 'Photo tip: your place when it is full and the game is on. Landscape, at least 1600 pixels wide. Click the photo and choose Replace.',
		// The settings page's help under the key field (Goboblo_Admin::paste_help()): Goboblo's own settings ask
		// "What do your reservation box and widgets look like?" for a venue in the USA (listStrings.ts us qWidget).
		'In Goboblo: Settings → "What do your booking box and widgets look like?" → Share. Press Copy next to "Website code" and paste it here. The booking link, or just the key (24 letters and numbers), works too. We check it with Goboblo before saving.' => 'In Goboblo: Settings → "What do your reservation box and widgets look like?" → Share. Press Copy next to "Website code" and paste it here. The booking link, or just the key (24 letters and numbers), works too. We check it with Goboblo before saving.',
	);

	/**
	 * The boxes being drawn: a stack of array( lang, region ). Empty outside a box.
	 *
	 * @var array
	 */
	private static $scope = array();

	/**
	 * Loaded translation files: language → MO (or false when missing).
	 *
	 * @var array
	 */
	private static $mo = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'gettext_goboblo', array( __CLASS__, 'gettext' ), 10, 3 );
		add_filter( 'gettext_with_context_goboblo', array( __CLASS__, 'gettext_with_context' ), 10, 4 );
		add_filter( 'ngettext_goboblo', array( __CLASS__, 'ngettext' ), 10, 5 );
		add_filter( 'ngettext_with_context_goboblo', array( __CLASS__, 'ngettext_with_context' ), 10, 6 );
		add_action( 'init', array( __CLASS__, 'script_translations' ), 20 );
	}

	/*
	 * ── Which language ─────────────────────────────────────────────────────────
	 */

	/**
	 * A WordPress locale (or language code) as one of Goboblo's languages:
	 * sv_* → sv, en_* → en, nb_NO / nn_NO / no → no, da_* → da, de_* → de.
	 * '' when Goboblo doesn't have the language (fr_FR …).
	 *
	 * @param mixed $locale Locale ("sv_SE", "de_DE_formal", "en-US", "no").
	 * @return string
	 */
	public static function from_locale( $locale ) {
		$locale = is_string( $locale ) ? strtolower( trim( $locale ) ) : '';
		if ( ! preg_match( '/^([a-z]{2,3})(?:[_-]|$)/', $locale, $m ) ) {
			return '';
		}
		$code = $m[1];
		if ( 'nb' === $code || 'nn' === $code ) {
			$code = 'no';
		}
		return in_array( $code, self::LANGS, true ) ? $code : '';
	}

	/**
	 * A language chosen on a block or shortcode: one of Goboblo's languages, or ''
	 * (no choice: the rule decides).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_choice( $value ) {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		return in_array( $value, self::LANGS, true ) ? $value : '';
	}

	/**
	 * The page's language (a WordPress locale).
	 *
	 * determine_locale() on the site (Polylang's language for the page). In the
	 * editor's preview (a REST request, where WordPress uses the editor's own
	 * language) the page's: its Polylang language, otherwise the site's, so the
	 * preview shows what the guest sees. The same in a page builder's preview
	 * (Elementor's, an admin AJAX request): see the filter goboblo_preview_post.
	 *
	 * @return string
	 */
	public static function page_locale() {
		$rest = defined( 'REST_REQUEST' ) && REST_REQUEST;
		/**
		 * The post whose preview a page builder's editor is drawing right now, in a request
		 * that WordPress answers in the editor's own language (Elementor: admin AJAX;
		 * elementor/class-elementor.php answers). 0 (the default): not such a preview.
		 *
		 * @param int $post_id 0.
		 */
		$preview = $rest ? 0 : absint( apply_filters( 'goboblo_preview_post', 0 ) );
		if ( $rest || $preview > 0 ) {
			$post_id = $preview;
			if ( $rest ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, nothing is changed: the language of the post whose preview the block editor draws (its REST request is checked by WordPress).
				$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0;
			}
			if ( $post_id && function_exists( 'pll_get_post_language' ) ) {
				$locale = pll_get_post_language( $post_id, 'locale' );
				if ( is_string( $locale ) && '' !== $locale ) {
					return $locale;
				}
			}
			return get_locale();
		}
		return determine_locale();
	}

	/**
	 * The box's language and how it writes (SPEC 3 §6b).
	 *
	 * @param mixed  $choice The block's or shortcode's `lang` ('' = none).
	 * @param string $key    Venue key.
	 * @return array {
	 *     @type string $lang       sv | en | no | da | de.
	 *     @type string $locale     For dates, times and amounts: the booking box's
	 *                              localeFor(lang, venue country): "sv-SE", "en-US" …
	 *     @type string $region     The venue's country ("US"), '' when unknown.
	 *     @type string $page       The page's language (Goboblo code, '' = another one).
	 *     @type string $page_tag   The page's language as in <html lang> ("en-US").
	 *     @type string $venue_lang The language the venue writes its own texts in ('' = unknown).
	 *     @type string $by         Which step decided: lang | page | widget | venue | default.
	 * }
	 */
	public static function box( $choice, $key ) {
		$saved    = Goboblo_Settings::venue( (string) $key );
		$page_tag = str_replace( '_', '-', self::page_locale() );
		$page     = self::from_locale( $page_tag );
		// The venue (content/venue, cached; the saved settings when Goboblo can't be
		// reached): its language for step 4 and for marking its own texts, and its
		// country for the form of dates and amounts.
		$venue      = Goboblo_Events::venue( (string) $key );
		$venue_lang = $venue['lang'];
		$region     = $venue['country'];

		$lang = self::sanitize_choice( $choice );
		$by   = 'lang';
		if ( '' === $lang && '' !== $page ) {
			$lang = $page;
			$by   = 'page';
		}
		if ( '' === $lang && $saved && in_array( $saved['widget_lang'], self::LANGS, true ) ) {
			$lang = $saved['widget_lang'];
			$by   = 'widget';
		}
		if ( '' === $lang && in_array( $venue_lang, self::LANGS, true ) ) {
			$lang = $venue_lang;
			$by   = 'venue';
		}
		if ( '' === $lang ) {
			$lang = 'en';
			$by   = 'default';
		}
		return array(
			'lang'       => $lang,
			'locale'     => self::intl_locale( $lang, $region ),
			'region'     => $region,
			'page'       => $page,
			'page_tag'   => $page_tag,
			'venue_lang' => $venue_lang,
			'by'         => $by,
		);
	}

	/**
	 * The locale for dates, times and amounts: the language gives the words, the
	 * venue's country the form. Same as the booking box (apps/widget/src/i18n.ts
	 * localeFor): English in the USA "en-US" (7:30 PM, "Thu, Nov 12", "$45"), other
	 * English "en-GB"; German in Austria "de-AT" (Jänner), otherwise "de-DE".
	 *
	 * @param string $lang   Goboblo language.
	 * @param string $region Venue country.
	 * @return string
	 */
	public static function intl_locale( $lang, $region ) {
		$region = strtoupper( (string) $region );
		switch ( $lang ) {
			case 'sv':
				return 'sv-SE';
			case 'no':
				return 'nb-NO';
			case 'da':
				return 'da-DK';
			case 'de':
				return in_array( $region, array( 'AT', 'CH', 'LI', 'LU' ), true ) ? 'de-' . $region : 'de-DE';
		}
		return 'US' === $region ? 'en-US' : 'en-GB';
	}

	/**
	 * The `lang` attribute value for a box or a text, when it differs from the
	 * language around it ('' when it is the same, or unknown).
	 *
	 * @param string $lang  Language (Goboblo code, or another two-letter code).
	 * @param string $outer The language around it (Goboblo code, '' = another one).
	 * @param string $tag   The tag to write ("sv-SE"); the language code when empty.
	 * @return string
	 */
	public static function lang_attr( $lang, $outer, $tag = '' ) {
		$lang = strtolower( (string) $lang );
		if ( '' === $lang || $lang === $outer ) {
			return '';
		}
		return '' !== $tag ? $tag : $lang;
	}

	/*
	 * ── Drawing a box in its language ──────────────────────────────────────────
	 */

	/**
	 * Draws a box in its language: works out the language (box()) and runs
	 * $draw( $box ) with every text of the plugin in it. Every renderer of a box that
	 * shows Goboblo content calls this (events now; matches and Elementor later).
	 *
	 * @param mixed    $choice The block's or shortcode's `lang`.
	 * @param string   $key    Venue key.
	 * @param callable $draw   function( array $box ): string.
	 * @return mixed What $draw returns.
	 */
	public static function draw( $choice, $key, $draw ) {
		$box = self::box( $choice, $key );
		return self::in_box(
			$box,
			function () use ( $draw, $box ) {
				return call_user_func( $draw, $box );
			}
		);
	}

	/**
	 * Runs $draw with every text of the plugin in the box's language.
	 *
	 * @param array    $box  From box().
	 * @param callable $draw Draws the box.
	 * @return mixed What $draw returns.
	 */
	public static function in_box( array $box, $draw ) {
		self::$scope[] = array( $box['lang'], strtoupper( (string) $box['region'] ) );
		try {
			return call_user_func( $draw );
		} finally {
			array_pop( self::$scope );
		}
	}

	/**
	 * The language of the box being drawn ('' outside a box).
	 *
	 * @return string
	 */
	public static function current() {
		return self::$scope ? self::$scope[ count( self::$scope ) - 1 ][0] : '';
	}

	/**
	 * A booking address with the box's language (`lang`, the widget's frozen
	 * parameter, SPEC 1). An existing `lang` is replaced. Only for addresses on
	 * book.goboblo.com; anything else is returned as it is.
	 *
	 * @param string $url  Address.
	 * @param string $lang Goboblo language.
	 * @return string
	 */
	public static function with_lang( $url, $lang ) {
		$url = (string) $url;
		if ( '' === $url || ! in_array( $lang, self::LANGS, true ) || 0 !== strpos( $url, GOBOBLO_BOOK_BASE . '/' ) ) {
			return $url;
		}
		$hash = '';
		$at   = strpos( $url, '#' );
		if ( false !== $at ) {
			$hash = substr( $url, $at );
			$url  = substr( $url, 0, $at );
		}
		$q = strpos( $url, '?' );
		if ( false === $q ) {
			return $url . '?lang=' . $lang . $hash;
		}
		$query = substr( $url, $q + 1 );
		$parts = array();
		foreach ( '' === $query ? array() : explode( '&', $query ) as $pair ) {
			if ( 'lang' !== strtolower( (string) strtok( $pair, '=' ) ) ) {
				$parts[] = $pair;
			}
		}
		$parts[] = 'lang=' . $lang;
		return substr( $url, 0, $q ) . '?' . implode( '&', $parts ) . $hash;
	}

	/*
	 * ── The texts ──────────────────────────────────────────────────────────────
	 */

	/**
	 * The language pack's translations for a language (null for English and when the
	 * pack isn't installed): translate.wordpress.org's goboblo-<locale>.mo, where
	 * WordPress puts plugin language packs (wp-content/languages/plugins/).
	 *
	 * @param string $lang Goboblo language.
	 * @return MO|null
	 */
	private static function mo( $lang ) {
		if ( ! isset( self::FILES[ $lang ] ) ) {
			return null;
		}
		if ( ! array_key_exists( $lang, self::$mo ) ) {
			self::$mo[ $lang ] = false;
			if ( ! class_exists( 'MO' ) ) {
				require_once ABSPATH . WPINC . '/pomo/mo.php';
			}
			$file = WP_LANG_DIR . '/plugins/goboblo-' . self::FILES[ $lang ] . '.mo';
			$mo   = new MO();
			if ( is_readable( $file ) && $mo->import_from_file( $file ) ) {
				self::$mo[ $lang ] = $mo;
			}
		}
		return self::$mo[ $lang ] ? self::$mo[ $lang ] : null;
	}

	/**
	 * A text in a language.
	 *
	 * @param string      $lang    Goboblo language.
	 * @param string      $region  Venue country (American words for English in the USA).
	 * @param string      $text    English source.
	 * @param string|null $context Context.
	 * @return string
	 */
	public static function text( $lang, $region, $text, $context = null ) {
		if ( 'en' === $lang ) {
			if ( 'US' !== $region ) {
				return $text;
			}
			// A text with a context may have American words of its own ("context|text", so the
			// match boxes' "Featured" is not the events'); otherwise the plain entry, as before.
			if ( null !== $context && '' !== $context && isset( self::US[ $context . '|' . $text ] ) ) {
				return self::US[ $context . '|' . $text ];
			}
			return isset( self::US[ $text ] ) ? self::US[ $text ] : $text;
		}
		$mo = self::mo( $lang );
		return $mo ? $mo->translate( $text, $context ) : $text;
	}

	/**
	 * A text with a number in a language.
	 *
	 * @param string      $lang    Goboblo language.
	 * @param string      $region  Venue country.
	 * @param string      $single  English singular.
	 * @param string      $plural  English plural.
	 * @param int         $number  The number.
	 * @param string|null $context Context.
	 * @return string
	 */
	public static function text_n( $lang, $region, $single, $plural, $number, $context = null ) {
		if ( 'en' === $lang ) {
			return self::text( 'en', $region, 1 === (int) $number ? $single : $plural );
		}
		$mo = self::mo( $lang );
		return $mo ? $mo->translate_plural( $single, $plural, $number, $context ) : ( 1 === (int) $number ? $single : $plural );
	}

	/**
	 * The language for texts outside a box: the language in use (the admin user's in
	 * the admin), when the plugin has a translation for it. '' otherwise.
	 *
	 * @return string
	 */
	private static function outside_lang() {
		$lang = self::from_locale( determine_locale() );
		return isset( self::FILES[ $lang ] ) ? $lang : '';
	}

	/**
	 * gettext_goboblo.
	 *
	 * @param string $translation WordPress' translation.
	 * @param string $text        Source.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public static function gettext( $translation, $text, $domain = 'goboblo' ) {
		return self::filter( $translation, $text, null );
	}

	/**
	 * gettext_with_context_goboblo.
	 *
	 * @param string $translation WordPress' translation.
	 * @param string $text        Source.
	 * @param string $context     Context.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public static function gettext_with_context( $translation, $text, $context, $domain = 'goboblo' ) {
		return self::filter( $translation, $text, $context );
	}

	/**
	 * ngettext_goboblo.
	 *
	 * @param string $translation WordPress' translation.
	 * @param string $single      Singular.
	 * @param string $plural      Plural.
	 * @param int    $number      Number.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public static function ngettext( $translation, $single, $plural, $number, $domain = 'goboblo' ) {
		return self::filter_n( $translation, $single, $plural, $number, null );
	}

	/**
	 * ngettext_with_context_goboblo.
	 *
	 * @param string $translation WordPress' translation.
	 * @param string $single      Singular.
	 * @param string $plural      Plural.
	 * @param int    $number      Number.
	 * @param string $context     Context.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public static function ngettext_with_context( $translation, $single, $plural, $number, $context, $domain = 'goboblo' ) {
		return self::filter_n( $translation, $single, $plural, $number, $context );
	}

	/**
	 * In a box: the box's language, always. Outside: WordPress' translation, or the
	 * plugin's own when WordPress has none.
	 *
	 * @param string      $translation WordPress' translation.
	 * @param string      $text        Source.
	 * @param string|null $context     Context.
	 * @return string
	 */
	private static function filter( $translation, $text, $context ) {
		if ( self::$scope ) {
			$top = self::$scope[ count( self::$scope ) - 1 ];
			return self::text( $top[0], $top[1], $text, $context );
		}
		if ( $translation !== $text ) {
			return $translation;
		}
		$lang = self::outside_lang();
		return '' !== $lang ? self::text( $lang, '', $text, $context ) : $translation;
	}

	/**
	 * See filter(), with a number.
	 *
	 * @param string      $translation WordPress' translation.
	 * @param string      $single      Singular.
	 * @param string      $plural      Plural.
	 * @param int         $number      Number.
	 * @param string|null $context     Context.
	 * @return string
	 */
	private static function filter_n( $translation, $single, $plural, $number, $context ) {
		if ( self::$scope ) {
			$top = self::$scope[ count( self::$scope ) - 1 ];
			return self::text_n( $top[0], $top[1], $single, $plural, $number, $context );
		}
		if ( $translation !== ( 1 === (int) $number ? $single : $plural ) ) {
			return $translation;
		}
		$lang = self::outside_lang();
		return '' !== $lang ? self::text_n( $lang, '', $single, $plural, $number, $context ) : $translation;
	}

	/**
	 * The editor's texts (block editor scripts) in the admin user's language, from
	 * translate.wordpress.org's language pack (WordPress finds it: no path of our own).
	 */
	public static function script_translations() {
		foreach ( Goboblo_Blocks::BLOCKS as $block ) {
			$handle = generate_block_asset_handle( 'goboblo/' . $block, 'editorScript' );
			if ( wp_script_is( $handle, 'registered' ) ) {
				wp_set_script_translations( $handle, 'goboblo' );
			}
		}
	}
}
