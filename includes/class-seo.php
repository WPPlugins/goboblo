<?php
/**
 * One page per event, head tags, JSON-LD and sitemaps (SPEC 3 §8).
 *
 * Address: /<event_base>/<slug>/ ("events", "evenemang" on Swedish sites; a
 * setting). With plain permalinks: /?goboblo_event=<slug>.
 *
 * How a request is answered:
 * - The slug is looked up with the API (cached) for the venues the events page
 *   shows. Upcoming → the events page is loaded as the page (the theme's own page
 *   template, header and footer), and its content is the event. Renamed (old slug,
 *   or the id) → 301 to the current slug. Over (a one-off that has passed, or a
 *   series with no dates left) → 301 to the events page. Unknown → WordPress' own
 *   404 (unless a real page lives at that address, which then wins).
 * - Goboblo can't be reached and nothing is cached → the events page with a plain
 *   "Book a table" link, status 503 + Retry-After, so search engines come back.
 * - Head: title, description, canonical and Open Graph for the event itself.
 *   When AIOSEO, Yoast or Rank Math print their tags we only change the values
 *   through their filters; when none does (none active, or not set up yet), we
 *   write them. Exactly one canonical either way. Unlisted events get noindex.
 * - JSON-LD: the API's structuredData, as it is, once per page.
 * - Sitemap: upcoming, listed events, in WordPress' own sitemap and in AIOSEO's,
 *   Yoast's and Rank Math's page sitemaps.
 * - Rewrite rules are flushed on activation and when the address setting changes,
 *   never on a page view.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Event pages and SEO.
 */
class Goboblo_Seo {

	/**
	 * What this request is about (null when it isn't an event page).
	 *
	 * @var array|null
	 */
	private static $state = null;

	/**
	 * The SEO plugin that printed its head tags on this page ('' = none).
	 *
	 * @var string
	 */
	private static $printed = '';

	/**
	 * A block theme's post-title block has rendered the event's name as an h1.
	 *
	 * @var bool
	 */
	private static $title_block_h1 = false;

	/**
	 * A classic theme read the event's name (the_title for the events page) in the page's
	 * body before the content was drawn: its page heading. Used where WordPress has no
	 * template enhancement output buffer (before 6.9, or a site that turned it off).
	 *
	 * @var bool
	 */
	private static $title_read = false;

	/**
	 * WordPress' template enhancement output buffer (6.9+) has started for this event page
	 * in a classic theme: the page's h1 is settled when the whole page is there
	 * (finish_page()).
	 *
	 * @var bool
	 */
	private static $enhancing = false;

	/**
	 * The mark on the box's own h1 while the page is buffered by WordPress ('' = none yet):
	 * a new random value per request, taken out again by finish_page().
	 *
	 * @var string
	 */
	private static $mark = '';

	/**
	 * The next the_title call is for the events page in a page list (menu fallback).
	 *
	 * @var bool
	 */
	private static $in_page_list = false;

	/**
	 * A menu item for the events page is getting its label (menu_item()), only for
	 * the length of that one the_title call.
	 *
	 * @var bool
	 */
	private static $in_menu = false;

	/**
	 * WordPress is setting up a menu item (between pre_wp_setup_nav_menu_item and
	 * wp_setup_nav_menu_item): the page title it reads for the item's label is not the
	 * theme's heading (title_shown()).
	 *
	 * @var bool
	 */
	private static $in_menu_setup = false;

	/**
	 * WordPress has just asked for "Continue reading %s" in get_the_content(): the next page title
	 * read is its more link's (the_title_attribute()), not the theme's heading (title_shown()).
	 *
	 * @var bool
	 */
	private static $more_link = false;

	/** Option: the signature of the rules last written (see signature()). */
	const SIG_OPTION = 'goboblo_rules_sig';

	/** Option: the signature for which a flush was asked because our rule was missing. */
	const ASKED_OPTION = 'goboblo_rules_asked';

	/** Transient: lookups of event addresses that weren't in any cached list. */
	const MISS_BUDGET = 'goboblo_misses';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'rules' ), 20 );
		add_action( 'init', array( __CLASS__, 'check_rules' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'request', array( __CLASS__, 'request' ) );
		add_action( 'template_redirect', array( __CLASS__, 'template_redirect' ), 1 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'redirect_canonical' ), 10, 1 );
		// Polylang: its own canonical redirect would add the language code to our
		// address (and send it to a page it doesn't know), and its hreflang links would
		// call the events page and its translations alternates of this event page.
		add_filter( 'pll_check_canonical_url', array( __CLASS__, 'redirect_canonical' ), 10, 1 );
		add_filter( 'pll_rel_hreflang_attributes', array( __CLASS__, 'hreflang' ) );
		add_filter( 'pll_translation_url', array( __CLASS__, 'translation_url' ), 10, 2 );
		// The events page as the site's front page: an event page isn't the front page.
		add_filter( 'option_page_on_front', array( __CLASS__, 'front_page' ), 999 );
		add_filter( 'page_link', array( __CLASS__, 'host_link' ), 999, 2 );

		// The events page as host.
		add_filter( 'the_content', array( __CLASS__, 'the_content' ), 8 );
		add_filter( 'page_css_class', array( __CLASS__, 'page_list_item' ), 999, 2 );
		add_filter( 'wp_list_pages', array( __CLASS__, 'page_list_end' ), PHP_INT_MIN );
		add_filter( 'pre_wp_setup_nav_menu_item', array( __CLASS__, 'menu_item_start' ), PHP_INT_MAX );
		add_filter( 'wp_setup_nav_menu_item', array( __CLASS__, 'menu_item' ), 1 );
		// The page's h1 (title_shown()): WordPress 6.9+ hands the whole page to finish_page() through
		// its own template enhancement output buffer. Before the template, at priority 10: WordPress
		// starts that buffer at 1000 when a filter is there.
		add_action( 'wp_before_include_template', array( __CLASS__, 'use_page_buffer' ), 10 );
		add_action( 'wp_template_enhancement_output_buffer_started', array( __CLASS__, 'page_buffer_started' ) );
		add_filter( 'render_block_core/post-title', array( __CLASS__, 'post_title_block' ), 10, 1 );
		add_filter( 'the_title', array( __CLASS__, 'the_title' ), 10, 2 );
		add_filter( 'document_title_parts', array( __CLASS__, 'document_title' ) );
		add_filter( 'has_post_thumbnail', array( __CLASS__, 'no_thumbnail' ), 10, 2 );
		add_filter( 'post_thumbnail_html', array( __CLASS__, 'no_thumbnail_html' ), 10, 2 );
		add_filter( 'comments_open', array( __CLASS__, 'closed' ), 10, 2 );
		add_filter( 'pings_open', array( __CLASS__, 'closed' ), 10, 2 );
		add_filter( 'comments_array', array( __CLASS__, 'no_comments' ), 10, 2 );
		add_filter( 'get_comments_number', array( __CLASS__, 'no_comment_count' ), 10, 2 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'get_canonical_url', array( __CLASS__, 'canonical' ), 20, 2 );
		add_filter( 'get_shortlink', array( __CLASS__, 'shortlink' ), 20 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 20 );
		add_action( 'wp', array( __CLASS__, 'tidy_head' ) );
		// Our own description and Open Graph tags come last in <head>, and only when no
		// SEO plugin printed its tags (an SEO plugin can be active but not set up yet:
		// Rank Math prints nothing before its setup).
		add_action( 'wp_head', array( __CLASS__, 'head' ), 99 );
		add_filter( 'aioseo_meta_views', array( __CLASS__, 'printed_aioseo' ), 999 );
		add_action( 'wpseo_head', array( __CLASS__, 'printed_yoast' ), 1 );
		add_action( 'rank_math/head', array( __CLASS__, 'printed_rankmath' ), 1 );
		add_action( 'wp_head', array( __CLASS__, 'head_jsonld' ), 20 );

		// SEO plugins.
		add_filter( 'aioseo_title', array( __CLASS__, 'seo_title' ), 20 );
		add_filter( 'aioseo_description', array( __CLASS__, 'seo_description' ), 20 );
		add_filter( 'aioseo_canonical_url', array( __CLASS__, 'seo_canonical' ), 20 );
		add_filter( 'aioseo_facebook_tags', array( __CLASS__, 'aioseo_facebook' ), 20 );
		add_filter( 'aioseo_twitter_tags', array( __CLASS__, 'aioseo_twitter' ), 20 );
		add_filter( 'aioseo_robots_meta', array( __CLASS__, 'aioseo_robots' ), 20 );
		add_filter( 'wpseo_title', array( __CLASS__, 'seo_title' ), 20 );
		add_filter( 'wpseo_metadesc', array( __CLASS__, 'seo_description' ), 20 );
		add_filter( 'wpseo_canonical', array( __CLASS__, 'seo_canonical' ), 20 );
		add_filter( 'wpseo_opengraph_title', array( __CLASS__, 'seo_title' ), 20 );
		add_filter( 'wpseo_opengraph_desc', array( __CLASS__, 'seo_description' ), 20 );
		add_filter( 'wpseo_opengraph_url', array( __CLASS__, 'seo_canonical' ), 20 );
		add_filter( 'wpseo_twitter_title', array( __CLASS__, 'seo_title' ), 20 );
		add_filter( 'wpseo_twitter_description', array( __CLASS__, 'seo_description' ), 20 );
		add_filter( 'wpseo_add_opengraph_images', array( __CLASS__, 'yoast_images' ), 20 );
		add_filter( 'wpseo_robots_array', array( __CLASS__, 'yoast_robots' ), 20 );
		add_filter( 'rank_math/frontend/title', array( __CLASS__, 'seo_title' ), 20 );
		add_filter( 'rank_math/frontend/description', array( __CLASS__, 'seo_description' ), 20 );
		add_filter( 'rank_math/frontend/canonical', array( __CLASS__, 'seo_canonical' ), 20 );
		add_filter( 'rank_math/frontend/robots', array( __CLASS__, 'rankmath_robots' ), 20 );
		add_filter( 'rank_math/opengraph/facebook/og_title', array( __CLASS__, 'seo_title' ), 20 );
		add_filter( 'rank_math/opengraph/facebook/og_description', array( __CLASS__, 'seo_description' ), 20 );
		add_filter( 'rank_math/opengraph/url', array( __CLASS__, 'seo_canonical' ), 20 );
		add_filter( 'rank_math/opengraph/facebook/image', array( __CLASS__, 'seo_image' ), 20 );
		add_filter( 'rank_math/opengraph/twitter/twitter_title', array( __CLASS__, 'seo_title' ), 20 );
		add_filter( 'rank_math/opengraph/twitter/twitter_description', array( __CLASS__, 'seo_description' ), 20 );

		// Sitemaps.
		add_action( 'wp_sitemaps_init', array( __CLASS__, 'core_sitemap' ) );
		add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'one_sitemap' ), 20, 2 );
		add_filter( 'aioseo_sitemap_posts', array( __CLASS__, 'aioseo_sitemap' ), 20, 2 );
		add_filter( 'wpseo_sitemap_page_content', array( __CLASS__, 'xml_urls' ), 20 );
		add_filter( 'rank_math/sitemap/page_content', array( __CLASS__, 'xml_urls' ), 20 );
	}

	/*
	 * ── Rewrite rules ──────────────────────────────────────────────────────────
	 */

	/**
	 * The query variable.
	 *
	 * @param array $vars Public query vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = Goboblo_Events::QUERY_VAR;
		return $vars;
	}

	/**
	 * The rule's pattern: /<event_base>/<slug-or-id>/ only (other addresses under
	 * the same first part, like child pages, are left alone). Upper case is let in
	 * and answered with a 301 to the lower-case slug.
	 *
	 * @return string
	 */
	public static function rule_regex() {
		return '^' . preg_quote( Goboblo_Settings::event_base(), '#' ) . '/([A-Za-z0-9]+(?:-[A-Za-z0-9]+)*-[0-9A-Fa-f]{6}|[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{12})/?$';
	}

	/**
	 * The language codes a multilingual plugin may put before our address word
	 * (Polylang's "language in the address": /en/events/<slug>/). Polylang's list,
	 * WPML's active languages (not tested: WPML is a paid plugin), and the filter
	 * `goboblo_language_prefixes`.
	 *
	 * @return string[]
	 */
	public static function language_prefixes() {
		$codes = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$list  = pll_languages_list( array( 'fields' => 'slug' ) );
			$codes = is_array( $list ) ? $list : array();
		}
		$wpml = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
		if ( is_array( $wpml ) ) {
			$codes = array_merge( $codes, array_keys( $wpml ) );
		}
		$codes = apply_filters( 'goboblo_language_prefixes', $codes );
		$clean = array();
		foreach ( is_array( $codes ) ? $codes : array() as $code ) {
			if ( is_string( $code ) && preg_match( '/^[A-Za-z0-9_-]{1,20}$/', $code ) ) {
				$clean[] = $code;
			}
		}
		return array_values( array_unique( $clean ) );
	}

	/**
	 * The address as request() recognises it by itself: our rule's pattern, with a
	 * language code before the word allowed (/en/events/<slug>/).
	 *
	 * @return string
	 */
	public static function path_regex() {
		$langs = array_map(
			function ( $code ) {
				return preg_quote( $code, '#' );
			},
			self::language_prefixes()
		);
		$lang  = $langs ? '(?:(?:' . implode( '|', $langs ) . ')/)?' : '';
		return '^' . $lang . substr( self::rule_regex(), 1 );
	}

	/**
	 * Is our rule among these rules? Looked for by its value, so a plugin that
	 * rewrites the pattern (adds a language prefix) doesn't make it look missing.
	 *
	 * @param mixed $rules Stored rewrite rules.
	 * @return bool
	 */
	public static function rule_stored( $rules ) {
		foreach ( is_array( $rules ) ? $rules : array() as $query ) {
			if ( is_string( $query ) && 0 === strpos( $query, 'index.php?' . Goboblo_Events::QUERY_VAR . '=' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Adds the rule (when event pages are on).
	 */
	public static function rules() {
		if ( ! Goboblo_Settings::get()['event_pages'] ) {
			return;
		}
		add_rewrite_rule( self::rule_regex(), 'index.php?' . Goboblo_Events::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/**
	 * What the stored rules must match: on/off, the address word and the version.
	 *
	 * @return string
	 */
	public static function signature() {
		return (string) wp_json_encode( array( (bool) Goboblo_Settings::get()['event_pages'], Goboblo_Settings::event_base(), GOBOBLO_VERSION ) );
	}

	/**
	 * Writes the rules now: our old rule out, the current one in, flush, and remember
	 * the signature. Only called from activation, the settings page and admin or
	 * cron requests, never in a guest's page view.
	 */
	public static function flush_now() {
		global $wp_rewrite;
		if ( $wp_rewrite instanceof WP_Rewrite ) {
			foreach ( $wp_rewrite->extra_rules_top as $regex => $query ) {
				if ( is_string( $query ) && 0 === strpos( $query, 'index.php?' . Goboblo_Events::QUERY_VAR . '=' ) ) {
					unset( $wp_rewrite->extra_rules_top[ $regex ] );
				}
			}
		}
		self::rules();
		flush_rewrite_rules( false );
		update_option( self::SIG_OPTION, self::signature(), true );
		delete_option( Goboblo_Settings::FLUSH_OPTION );
	}

	/**
	 * Activation: lock the address word, add the rule and flush once.
	 */
	public static function activate() {
		Goboblo_Settings::lock_event_base();
		self::flush_now();
	}

	/**
	 * Deactivation: flush without our rule.
	 */
	public static function deactivate() {
		global $wp_rewrite;
		delete_option( Goboblo_Settings::FLUSH_OPTION );
		delete_option( self::SIG_OPTION );
		delete_option( self::ASKED_OPTION );
		if ( $wp_rewrite instanceof WP_Rewrite ) {
			foreach ( $wp_rewrite->extra_rules_top as $regex => $query ) {
				if ( is_string( $query ) && 0 === strpos( $query, 'index.php?' . Goboblo_Events::QUERY_VAR . '=' ) ) {
					unset( $wp_rewrite->extra_rules_top[ $regex ] );
				}
			}
		}
		flush_rewrite_rules( false );
	}

	/**
	 * On every load (init, after the rules are added):
	 * - the address word is locked once (an update from a version that didn't save it);
	 * - when the stored rules don't match (another word, switched on/off, a new version),
	 *   a flush is asked for once;
	 * - when our rule is missing from the stored rules (looked for by its value), a flush
	 *   is asked for at most once per signature: if another plugin keeps removing it,
	 *   that's no reason to flush on every admin request;
	 * - the flush itself only runs in an admin request by someone who manages the site,
	 *   or in WP-Cron. Until then request() recognises the address by itself, so the
	 *   event pages answer in the meantime.
	 */
	public static function check_rules() {
		Goboblo_Settings::lock_event_base();
		$flag = (bool) get_option( Goboblo_Settings::FLUSH_OPTION );
		if ( ! $flag ) {
			$sig   = self::signature();
			$stale = get_option( self::SIG_OPTION ) !== $sig;
			if ( ! $stale && Goboblo_Settings::get()['event_pages'] && '' !== (string) get_option( 'permalink_structure' ) && get_option( self::ASKED_OPTION ) !== $sig ) {
				$stored = get_option( 'rewrite_rules' );
				$stale  = is_array( $stored ) && ! empty( $stored ) && ! self::rule_stored( $stored );
				if ( $stale ) {
					update_option( self::ASKED_OPTION, $sig, false );
				}
			}
			if ( $stale ) {
				update_option( Goboblo_Settings::FLUSH_OPTION, 1 );
				$flag = true;
			}
		}
		if ( $flag && ( wp_doing_cron() || ( is_admin() && current_user_can( 'manage_options' ) ) ) ) {
			self::flush_now();
		}
	}

	/**
	 * Is a flush waiting (the stored rules may lack ours)?
	 *
	 * @return bool
	 */
	public static function flush_waiting() {
		return (bool) get_option( Goboblo_Settings::FLUSH_OPTION );
	}

	/*
	 * ── The request ────────────────────────────────────────────────────────────
	 */

	/**
	 * The state of this request (null when it isn't an event page).
	 *
	 * @return array|null
	 */
	public static function current() {
		return self::$state;
	}

	/**
	 * Resets the state (tests).
	 */
	public static function reset() {
		self::$state          = null;
		self::$printed        = '';
		self::$title_block_h1 = false;
		self::$title_read     = false;
		self::$enhancing      = false;
		self::$mark           = '';
		remove_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'finish_page' ) );
		self::$in_page_list   = false;
		self::$in_menu        = false;
		self::$in_menu_setup  = false;
		self::$more_link      = false;
		remove_filter( 'wp_should_output_buffer_template_for_enhancement', '__return_true', 20 );
		remove_filter( 'gettext_default', array( __CLASS__, 'more_link_text' ) );
	}

	/**
	 * Sets the state directly (tests of the page render).
	 *
	 * @param array|null $state State from resolve().
	 */
	public static function set_state( $state ) {
		self::$state = $state;
	}

	/**
	 * AIOSEO is printing its head tags.
	 *
	 * @param mixed $views AIOSEO's views.
	 * @return mixed
	 */
	public static function printed_aioseo( $views ) {
		if ( ! empty( $views ) ) {
			self::$printed = 'aioseo';
		}
		return $views;
	}

	/**
	 * Yoast is printing its head tags.
	 */
	public static function printed_yoast() {
		self::$printed = 'yoast';
	}

	/**
	 * Rank Math is printing its head tags.
	 */
	public static function printed_rankmath() {
		self::$printed = 'rankmath';
	}

	/**
	 * Resolves /<event_base>/<slug>/ before WordPress queries anything.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function request( $vars ) {
		if ( ! is_array( $vars ) ) {
			return $vars;
		}
		$qv      = Goboblo_Events::QUERY_VAR;
		$wp      = isset( $GLOBALS['wp'] ) && $GLOBALS['wp'] instanceof WP ? $GLOBALS['wp'] : null;
		$path    = $wp ? trim( (string) $wp->request, '/' ) : '';
		$matched = $wp && isset( $wp->matched_query ) ? (string) $wp->matched_query : '';
		$pretty  = '' !== (string) get_option( 'permalink_structure' );
		$by_path = false;
		$asked   = null;

		if ( ! empty( $vars[ $qv ] ) && is_string( $vars[ $qv ] ) ) {
			// The query variable only counts from our rule (known by its value, whatever
			// its pattern looks like), or on the bare home address (plain permalinks:
			// /?goboblo_event=<slug>). Elsewhere it is ignored.
			$others = $vars;
			unset( $others[ $qv ], $others['lang'] ); // Polylang's ?lang= with plain permalinks.
			if ( preg_match( '#^' . preg_quote( $qv, '#' ) . '=[^&]*$#', $matched ) || ( '' === $path && array() === array_filter( $others ) ) ) {
				$asked = trim( $vars[ $qv ], '/' );
			} else {
				unset( $vars[ $qv ] );
			}
		}
		if ( null === $asked ) {
			// Our rule isn't stored yet (an update without re-activation, or a flush
			// waiting for an admin request), or a multilingual plugin put its language
			// code before the word (/en/events/<slug>/): recognise the address ourselves.
			if ( ! $pretty || ! Goboblo_Settings::get()['event_pages'] || ! preg_match( '#' . self::path_regex() . '#', $path, $m ) ) {
				return $vars;
			}
			$asked   = $m[1];
			$by_path = true;
		}

		$ref  = strtolower( $asked );
		$plan = self::resolve( $ref, $asked );
		if ( 'missing' === $plan['action'] ) {
			if ( $by_path ) {
				// Not one of ours: WordPress answers as it already decided. But when nothing
				// matched (a multilingual plugin's own rules, /en/events/<made up>/), WordPress
				// would show the home page with 200 on an address of ours: a 404 instead.
				$rest = $vars;
				unset( $rest['lang'] );
				return array() === array_filter( $rest ) ? array( 'error' => '404' ) : $vars;
			}
			$page = Goboblo_Settings::event_base() . '/' . $ref;
			if ( Goboblo_Events::is_ref( $ref ) && $pretty && get_page_by_path( $page ) ) {
				return array( 'pagename' => $page ); // A real page at that address wins.
			}
			return array( 'error' => '404' );
		}
		self::$state = $plan;
		return array(
			'page_id' => $plan['host'],
			$qv       => $ref,
		);
	}

	/**
	 * One lookup of an address that isn't in any cached list (unlisted, finished,
	 * or made up). At most `goboblo_event_lookups_per_minute` (8) per site and
	 * minute, so made-up addresses can't use up the site's share of Goboblo's API.
	 * Over the limit the address is a 404 without asking Goboblo.
	 *
	 * @return bool A lookup may be made.
	 */
	public static function take_lookup() {
		$max = (int) apply_filters( 'goboblo_event_lookups_per_minute', 8 );
		$now = time();
		$b   = get_transient( self::MISS_BUDGET );
		if ( ! is_array( $b ) || ! isset( $b['start'], $b['n'] ) || $now - (int) $b['start'] >= MINUTE_IN_SECONDS ) {
			$b = array(
				'start' => $now,
				'n'     => 0,
			);
		}
		if ( (int) $b['n'] >= $max ) {
			return false;
		}
		++$b['n'];
		// Kept until the minute that started at 'start' is over.
		set_transient( self::MISS_BUDGET, $b, max( 1, (int) $b['start'] + MINUTE_IN_SECONDS - $now ) );
		return true;
	}

	/**
	 * What to do with a slug. Pure apart from the (cached) API lookups.
	 *
	 * @param string      $ref   Slug or id from the address, lower case.
	 * @param string|null $asked The address part exactly as asked (upper case → 301).
	 * @return array action: show | moved | gone | down | missing; plus host, key, res, item, target, look.
	 */
	public static function resolve( $ref, $asked = null ) {
		$asked = null === $asked ? $ref : (string) $asked;
		$none = array(
			'action' => 'missing',
			'ref'    => $ref,
		);
		if ( ! Goboblo_Settings::get()['event_pages'] || ! Goboblo_Events::is_ref( $ref ) ) {
			return $none;
		}
		// The events page of the language in the address (Polylang), or the events page.
		$page = Goboblo_Events::page_for();
		if ( ! $page['id'] || empty( $page['venues'] ) ) {
			return $none;
		}
		// Its address now, before the event page is shown: when it is the front page,
		// the event page isn't (front_page()), and its permalink would change.
		$back = (string) get_permalink( $page['id'] );

		// First the cached lists: an address whose id part is in a list is known, and
		// its venue is asked first. Anything else is a "miss" with a per-site limit.
		// A list that can't be read because Goboblo is down says nothing: that venue
		// is "down" (503), and it doesn't use the limit. Its event is then read from the
		// backup or answered "can't reach" at once, without a call (the client
		// remembers "down" for a short while).
		$prefix = Goboblo_Events::id_part( $ref );
		$known  = array();
		$unread = array();
		foreach ( array_keys( $page['venues'] ) as $key ) {
			$in = Goboblo_Events::in_list( $key, $prefix );
			if ( true === $in ) {
				$known[] = $key;
			} elseif ( null === $in ) {
				$unread[] = $key;
			}
		}
		$order = array_values( array_unique( array_merge( $known, array_keys( $page['venues'] ) ) ) );

		$down = null;
		foreach ( $order as $key ) {
			$look = $page['venues'][ $key ];
			$path = '/v1/public/content/events/' . rawurlencode( $ref );
			if ( ! in_array( $key, $known, true ) && ! in_array( $key, $unread, true ) && ! Goboblo_Client::answered_locally( $path, array( 'key' => $key ) ) && ! self::take_lookup() ) {
				continue; // Over the limit: no call, the address counts as unknown.
			}
			$res = Goboblo_Events::event( $key, $ref );
			if ( ! $res['ok'] ) {
				$down = null === $down ? $key : $down;
				continue;
			}
			if ( $res['closed'] || ! $res['found'] ) {
				continue;
			}
			$item = $res['item'];
			$plan = array(
				'action' => 'show',
				'ref'    => $ref,
				'host'   => $page['id'],
				'key'    => $key,
				'res'    => $res,
				'item'   => $item,
				'look'   => Goboblo_Render_Events::look_args( $look ),
				'target' => '',
				'lang'   => $page['lang'],
				'back'   => $back,
			);
			if ( 'past' === $item['status'] ) {
				$plan['action'] = 'gone';
				$plan['target'] = $back;
			} elseif ( $item['slug'] !== $asked ) {
				$plan['action'] = 'moved';
				$plan['target'] = Goboblo_Events::event_url( $item['slug'], $page['lang'] );
			}
			return $plan;
		}
		if ( null !== $down ) {
			return array(
				'action' => 'down',
				'ref'    => $ref,
				'host'   => $page['id'],
				'key'    => $down,
				'res'    => null,
				'item'   => null,
				'look'   => Goboblo_Render_Events::look_args( $page['venues'][ $down ] ),
				'target' => '',
				'lang'   => $page['lang'],
				'back'   => $back,
			);
		}
		return $none;
	}

	/**
	 * 301 for renamed and finished events; 503 when Goboblo can't be reached.
	 */
	public static function template_redirect() {
		if ( ! self::$state ) {
			return;
		}
		if ( in_array( self::$state['action'], array( 'moved', 'gone' ), true ) && '' !== self::$state['target'] ) {
			wp_safe_redirect( self::$state['target'], 301, 'Goboblo' );
			exit;
		}
		if ( self::showing() ) {
			// Only on an event page: see more_link_text().
			add_filter( 'gettext_default', array( __CLASS__, 'more_link_text' ), 10, 2 );
		}
		if ( 'down' === self::$state['action'] ) {
			status_header( 503 );
			header( 'Retry-After: 300' );
			nocache_headers();
		}
	}

	/**
	 * WordPress would send /events/<slug>/ to the events page's own address.
	 *
	 * @param mixed $url Redirect target.
	 * @return mixed
	 */
	public static function redirect_canonical( $url ) {
		return self::$state ? false : $url;
	}

	/**
	 * Is this post the events page shown as an event page?
	 *
	 * @param mixed $post_id Post id.
	 * @return bool
	 */
	private static function is_host( $post_id ) {
		return self::$state && (int) $post_id === (int) self::$state['host'];
	}

	/**
	 * Is this request showing an event (not a redirect)?
	 *
	 * @return bool
	 */
	private static function showing() {
		return self::$state && 'show' === self::$state['action'];
	}

	/*
	 * ── The events page as host ────────────────────────────────────────────────
	 */

	/**
	 * The page's content becomes the event (as a wide block, so the theme's content
	 * filters treat it like any block and the booking panel gets its own column).
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function the_content( $content ) {
		if ( ! self::$state || ! self::is_host( get_the_ID() ) ) {
			return $content;
		}
		return '<!-- wp:goboblo/event {"page":true,"align":"wide"} /-->';
	}

	/**
	 * The events page's title becomes the event's title wherever the theme shows it:
	 * in the loop (most themes), and also outside it (Kadence prints its title in an
	 * "entry hero" before the loop). Page lists (the menu fallback) and menu items
	 * keep "Events".
	 *
	 * @param string $title Title.
	 * @param int    $id    Post id.
	 * @return string
	 */
	public static function the_title( $title, $id = 0 ) {
		if ( ! self::showing() || ! self::is_host( $id ) ) {
			return $title;
		}
		if ( self::$in_page_list ) {
			return $title; // The events page's item in a page list keeps "Events".
		}
		if ( self::$in_menu ) {
			return $title; // A menu item for the events page keeps "Events".
		}
		if ( self::$more_link ) {
			// get_the_content()'s more link (the_title_attribute()), right before the content: not a heading.
			self::$more_link = false;
		} elseif ( ! self::$in_menu_setup && did_action( 'wp_head' ) && ! doing_action( 'wp_head' ) ) {
			// Read in the page's body (not by an SEO plugin in <head>, not for a menu item's label): the
			// theme's heading. See title_shown().
			self::$title_read = true;
		}
		return esc_html( self::$state['item']['title'] );
	}

	/**
	 * The page list is printed.
	 *
	 * @param mixed $output List HTML.
	 * @return mixed
	 */
	public static function page_list_end( $output ) {
		self::$in_page_list = false;
		return $output;
	}

	/**
	 * A page list (wp_list_pages, the menu fallback) is about to print a page's item:
	 * while it is the events page's item, its title stays "Events" (a theme's walker
	 * may read it more than once). The next item, or the end of the list, ends it.
	 *
	 * @param array   $classes CSS classes.
	 * @param WP_Post $page    Page.
	 * @return array
	 */
	public static function page_list_item( $classes, $page = null ) {
		self::$in_page_list = self::showing() && $page instanceof WP_Post && self::is_host( $page->ID );
		return $classes;
	}

	/**
	 * A menu item for the events page without its own label: WordPress gave it the
	 * page's title through the_title (so the event's name). Its label is read again
	 * with "Events" kept. No flag outlives this one call.
	 *
	 * @param mixed $item Menu item (from wp_setup_nav_menu_item()).
	 * @return mixed
	 */
	public static function menu_item( $item ) {
		self::$in_menu_setup = false;
		if ( ! self::showing() || ! is_object( $item ) || ! isset( $item->type, $item->object_id ) || 'post_type' !== $item->type || ! self::is_host( $item->object_id ) ) {
			return $item;
		}
		if ( isset( $item->post_title ) && '' !== (string) $item->post_title ) {
			return $item; // Its own label.
		}
		$page = get_post( (int) $item->object_id );
		if ( $page instanceof WP_Post ) {
			self::$in_menu = true;
			$item->title   = apply_filters( 'the_title', $page->post_title, $page->ID ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress' own filter, as wp_setup_nav_menu_item() applies it.
			self::$in_menu = false;
		}
		return $item;
	}

	/**
	 * gettext_default: get_the_content() asks for "Continue reading %s" and then reads the page's title
	 * for its more link (the_title_attribute()), every time the_content() is called. On an event page
	 * that read is marked, so it never counts as the theme's heading (the_title()).
	 *
	 * @param mixed  $translation The translation.
	 * @param string $text        The text.
	 * @return mixed
	 */
	public static function more_link_text( $translation, $text = '' ) {
		if ( 'Continue reading %s' === $text && self::showing() ) {
			self::$more_link = true;
		}
		return $translation;
	}

	/**
	 * WordPress starts setting up a menu item (wp_setup_nav_menu_item() reads the page's title for its
	 * label): until menu_item() at the end, a title read is not the theme's heading. Nothing changes
	 * when another filter already answered (the setup is skipped then).
	 *
	 * @param mixed $pre Null, or the item another filter set up.
	 * @return mixed
	 */
	public static function menu_item_start( $pre ) {
		if ( null === $pre && self::showing() ) {
			self::$in_menu_setup = true;
		}
		return $pre;
	}

	/**
	 * Polylang's hreflang links on an event page point at the events page and its
	 * translations. They become the same event on those translations' event pages
	 * (the events pages in other languages that show this venue). An event with a
	 * page in one language only gets none. Polylang builds them from the same
	 * translation addresses as its switcher, so translation_url() may already have
	 * made them the event's own address: both are looked up.
	 *
	 * @param mixed $hreflangs Language code → URL.
	 * @return mixed
	 */
	public static function hreflang( $hreflangs ) {
		if ( ! self::$state ) {
			return $hreflangs;
		}
		if ( ! self::showing() || ! is_array( $hreflangs ) ) {
			return array();
		}
		$by_url = array();
		foreach ( Goboblo_Events::all_pages() as $lang => $page ) {
			if ( isset( $page['venues'][ self::$state['key'] ] ) ) {
				$by_url[ (string) get_permalink( $page['id'] ) ] = (string) $lang;
				$by_url[ (string) Goboblo_Events::event_url( self::$state['item']['slug'], $lang ) ] = (string) $lang;
			}
		}
		$out = array();
		foreach ( $hreflangs as $code => $url ) {
			if ( is_string( $url ) && isset( $by_url[ $url ] ) ) {
				$out[ $code ] = Goboblo_Events::event_url( self::$state['item']['slug'], $by_url[ $url ] );
			}
		}
		return count( array_diff_key( $out, array( 'x-default' => 1 ) ) ) > 1 ? $out : array();
	}

	/**
	 * Polylang's language switcher on an event page: the same event in the other
	 * language, the address hreflang gives. (Polylang itself knows the events page
	 * only, so the switcher would lead to the list.) A language whose events page
	 * doesn't show this venue keeps Polylang's own address.
	 *
	 * @param mixed $url  The translation's address (null when there is none).
	 * @param mixed $lang Language code.
	 * @return mixed
	 */
	public static function translation_url( $url, $lang ) {
		if ( ! self::$state || ! self::showing() || ! is_string( $lang ) ) {
			return $url;
		}
		$pages = Goboblo_Events::all_pages();
		if ( ! isset( $pages[ $lang ]['venues'][ self::$state['key'] ] ) ) {
			return $url;
		}
		return Goboblo_Events::event_url( self::$state['item']['slug'], $lang );
	}

	/**
	 * The events page is the site's front page: while one of its events is shown, it
	 * isn't the front page. (is_front_page() would make themes treat every event as
	 * the front page; Twenty Twenty-One then prints the site name as a second h1.)
	 *
	 * @param mixed $page_id The front page's id.
	 * @return mixed
	 */
	public static function front_page( $page_id ) {
		return self::$state && (int) $page_id === (int) self::$state['host'] ? 0 : $page_id;
	}

	/**
	 * …and meanwhile the events page keeps its own address (the front page's) in menus
	 * and links.
	 *
	 * @param string $link    Permalink.
	 * @param int    $post_id Page id.
	 * @return string
	 */
	public static function host_link( $link, $post_id ) {
		return self::$state && ! empty( self::$state['back'] ) && (int) $post_id === (int) self::$state['host'] ? self::$state['back'] : $link;
	}

	/**
	 * Classic themes on WordPress 6.9+: the page's h1 is settled when the whole page is there.
	 * WordPress' own template enhancement output buffer gives finish_page() the page; the plugin
	 * opens no output buffer of its own. Hooked before the template is included, so WordPress
	 * starts its buffer (wp_start_template_enhancement_output_buffer(), at priority 1000) because
	 * the filter is there. Elementor 4 switches that buffer off on every page from WordPress 6.9
	 * (wp_should_output_buffer_template_for_enhancement at priority 1): an event page in a classic
	 * theme asks for it again at priority 20, so the page is buffered by WordPress as event pages
	 * were before 0.1.1 by the plugin. A site that turns it off later than that gets the rule
	 * without it (title_shown()).
	 *
	 * @param mixed $any_theme Also in a block theme (tests); WordPress passes the template's path.
	 */
	public static function use_page_buffer( $any_theme = false ) {
		if ( self::showing() && ( true === $any_theme || ! wp_is_block_theme() ) && function_exists( 'wp_start_template_enhancement_output_buffer' ) ) {
			add_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'finish_page' ) );
			add_filter( 'wp_should_output_buffer_template_for_enhancement', '__return_true', 20 );
		}
	}

	/**
	 * WordPress has started its template enhancement output buffer: when it is ours to use
	 * (use_page_buffer()), the box marks its own h1 and finish_page() decides.
	 */
	public static function page_buffer_started() {
		if ( self::showing() && false !== has_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'finish_page' ) ) ) {
			self::$enhancing = true;
		}
	}

	/**
	 * The mark on the box's own h1 while WordPress buffers the page (an attribute that
	 * finish_page() takes out again), '' otherwise.
	 *
	 * @return string
	 */
	public static function h1_mark() {
		if ( ! self::$enhancing ) {
			return '';
		}
		if ( '' === self::$mark ) {
			self::$mark = wp_generate_password( 20, false );
		}
		return ' data-goboblo-h1="' . esc_attr( self::$mark ) . '"';
	}

	/**
	 * wp_template_enhancement_output_buffer (WordPress 6.9+): the whole page of an event in a
	 * classic theme. The box wrote its own h1 with a mark (h1_mark()). When the page already
	 * has an h1 with the event's name before the box (the theme's heading), the box's h1 goes;
	 * otherwise it stays and only the mark goes. Exactly one h1 with the event's name either
	 * way. Only the plugin's own marked h1 is touched, found by its random mark, never by a
	 * pattern; nothing is printed here.
	 *
	 * @param mixed $html The page.
	 * @return mixed
	 */
	public static function finish_page( $html ) {
		if ( ! is_string( $html ) || '' === self::$mark ) {
			return $html;
		}
		$attr = ' data-goboblo-h1="' . self::$mark . '"';
		$at   = strpos( $html, $attr );
		while ( false !== $at ) {
			$open  = strrpos( substr( $html, 0, $at ), '<h1' );
			$close = strpos( $html, '</h1>', $at );
			if ( false !== $open && false !== $close && self::has_event_h1( substr( $html, 0, $open ) ) ) {
				$html = substr( $html, 0, $open ) . substr( $html, $close + 5 );
				$at   = $open;
			} else {
				$html = substr( $html, 0, $at ) . substr( $html, $at + strlen( $attr ) );
			}
			$at = strpos( $html, $attr, $at );
		}
		return $html;
	}

	/**
	 * Block themes: the template is built before anything is printed, so the post-title
	 * block itself tells us whether it rendered the event's name as an h1.
	 *
	 * @param string $html Block HTML.
	 * @return string
	 */
	public static function post_title_block( $html ) {
		if ( self::showing() && is_string( $html ) && self::has_event_h1( $html ) ) {
			self::$title_block_h1 = true;
		}
		return $html;
	}

	/**
	 * Does the HTML have an h1 whose text is the event's name?
	 *
	 * @param string $html HTML.
	 * @return bool
	 */
	public static function has_event_h1( $html ) {
		if ( ! self::showing() || ! preg_match_all( '#<h1\b[^>]*>(.*?)</h1>#is', (string) $html, $m ) ) {
			return false;
		}
		$want = trim( self::$state['item']['title'] );
		foreach ( $m[1] as $inner ) {
			$text = trim( html_entity_decode( wp_strip_all_tags( $inner ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			if ( $text === $want || $text === trim( html_entity_decode( wptexturize( esc_html( $want ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Has the page already shown the event's name as an h1 when the content is drawn? When
	 * not (a theme that hides the title, or shows it another way), the event box writes the
	 * h1 itself. Exactly one h1 with the event's name in the normal case:
	 * - a block theme: the post-title block rendered it as an h1 (the template is built
	 *   before anything is printed);
	 * - a classic theme on WordPress 6.9+: the box writes its h1 with a mark and
	 *   finish_page() keeps it only when the page has no such h1 before the box;
	 * - a classic theme on WordPress 6.3–6.8 (or 6.9+ with WordPress' template buffer
	 *   turned off): the theme read the event's name in the page's body before the content
	 *   (its page heading, the_title()), not for a menu item and not for get_the_content()'s
	 *   more link. A theme that reads it without an h1 (an h2 heading) gets no h1 from the
	 *   box: the simpler rule where the whole page can't be seen.
	 *
	 * @return bool
	 */
	public static function title_shown() {
		if ( self::$title_block_h1 ) {
			return true;
		}
		if ( self::$enhancing ) {
			return false;
		}
		// A block theme builds the whole template, the content included, before wp_head(): no title read
		// counts there, only the post-title block above.
		return self::$title_read;
	}

	/**
	 * The <title>.
	 *
	 * @param array $parts Title parts.
	 * @return array
	 */
	public static function document_title( $parts ) {
		if ( self::showing() ) {
			$parts['title'] = self::$state['item']['title'];
		}
		return $parts;
	}

	/**
	 * No featured image of the events page on an event page.
	 *
	 * @param bool  $has  Has thumbnail.
	 * @param mixed $post Post.
	 * @return bool
	 */
	public static function no_thumbnail( $has, $post = null ) {
		$id = $post instanceof WP_Post ? $post->ID : ( is_numeric( $post ) ? (int) $post : get_the_ID() );
		return self::is_host( $id ) ? false : $has;
	}

	/**
	 * See no_thumbnail().
	 *
	 * @param string $html    HTML.
	 * @param int    $post_id Post id.
	 * @return string
	 */
	public static function no_thumbnail_html( $html, $post_id ) {
		return self::is_host( $post_id ) ? '' : $html;
	}

	/**
	 * No comments of the events page on an event page.
	 *
	 * @param bool $open    Open.
	 * @param int  $post_id Post id.
	 * @return bool
	 */
	public static function closed( $open, $post_id ) {
		return self::is_host( $post_id ) ? false : $open;
	}

	/**
	 * See closed().
	 *
	 * @param array $comments Comments.
	 * @param int   $post_id  Post id.
	 * @return array
	 */
	public static function no_comments( $comments, $post_id ) {
		return self::is_host( $post_id ) ? array() : $comments;
	}

	/**
	 * See closed().
	 *
	 * @param int $count   Count.
	 * @param int $post_id Post id.
	 * @return int
	 */
	public static function no_comment_count( $count, $post_id ) {
		return self::is_host( $post_id ) ? 0 : $count;
	}

	/**
	 * A body class for themes and custom CSS.
	 *
	 * @param array $classes Classes.
	 * @return array
	 */
	public static function body_class( $classes ) {
		if ( self::$state ) {
			$classes[] = 'goboblo-event-page';
		}
		return $classes;
	}

	/**
	 * The event page's own address (canonical, og:url).
	 *
	 * @return string
	 */
	public static function url() {
		return self::showing() ? Goboblo_Events::event_url( self::$state['item']['slug'], self::$state['lang'] ) : '';
	}

	/**
	 * WordPress' canonical (without an SEO plugin).
	 *
	 * @param string $url  URL.
	 * @param mixed  $post Post.
	 * @return string
	 */
	public static function canonical( $url, $post = null ) {
		if ( self::$state && $post instanceof WP_Post && self::is_host( $post->ID ) ) {
			return self::showing() ? self::url() : '';
		}
		return $url;
	}

	/**
	 * No ?page_id= shortlink for the event page.
	 *
	 * @param string $link Shortlink.
	 * @return string
	 */
	public static function shortlink( $link ) {
		return self::$state ? '' : $link;
	}

	/**
	 * noindex for unlisted events and while Goboblo can't be reached.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		if ( self::noindex() ) {
			$robots['noindex'] = true;
			unset( $robots['index'], $robots['max-image-preview'] );
		}
		return $robots;
	}

	/**
	 * Should the page be kept out of search results?
	 *
	 * @return bool
	 */
	public static function noindex() {
		if ( ! self::$state ) {
			return false;
		}
		return 'down' === self::$state['action'] || ( self::showing() && ! self::$state['item']['listed'] );
	}

	/**
	 * Removes head links that point at the events page itself (REST, oEmbed).
	 */
	public static function tidy_head() {
		if ( ! self::$state ) {
			return;
		}
		remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'template_redirect', 'rest_output_link_header', 11 );
	}

	/**
	 * Which SEO plugin is active ('' = none). Whether it actually printed its head
	 * tags on this page is known once wp_head has run (self::$printed).
	 *
	 * @return string
	 */
	public static function seo_plugin() {
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			return 'aioseo';
		}
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}
		return '';
	}

	/**
	 * The event's description for search results and sharing: its own text,
	 * otherwise "<date> at <venue>." (real data only).
	 *
	 * @return string
	 */
	public static function description() {
		if ( ! self::showing() ) {
			return '';
		}
		$item = self::$state['item'];
		if ( '' !== $item['description'] ) {
			return Goboblo_Render_Events::excerpt( $item['description'], 155 );
		}
		// In the language of the page's box.
		$state = self::$state;
		return Goboblo_I18n::draw(
			isset( $state['look']['lang'] ) ? $state['look']['lang'] : '',
			$state['key'],
			function ( $box ) use ( $state, $item ) {
				$venue = Goboblo_Render_Events::context( Goboblo_Events::venue( $state['key'] ), $state['res'], $box );
				$rec   = Goboblo_Render_Events::recurrence( $item, $venue );
				$when  = '' !== $rec ? $rec : Goboblo_Render_Events::when( $item['lead'], $venue );
				/* translators: 1: date or "Every Thursday", 2: venue name. */
				return sprintf( __( '%1$s at %2$s.', 'goboblo' ), $when, $venue['name'] );
			}
		);
	}

	/**
	 * A photo to share (the poster is SVG, which sharing sites don't show).
	 *
	 * @return string
	 */
	public static function image() {
		return self::showing() ? self::$state['item']['image'] : '';
	}

	/**
	 * Head tags when no SEO plugin printed any: description, Open Graph, Twitter card.
	 */
	public static function head() {
		if ( ! self::showing() || '' !== self::$printed ) {
			return;
		}
		$title = self::$state['item']['title'];
		$desc  = self::description();
		$img   = self::image();
		echo "\n<meta name=\"description\" content=\"" . esc_attr( $desc ) . "\" />\n";
		echo '<meta property="og:type" content="website" />' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
		echo '<meta property="og:description" content="' . esc_attr( $desc ) . '" />' . "\n";
		echo '<meta property="og:url" content="' . esc_url( self::url() ) . '" />' . "\n";
		echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . "\n";
		if ( '' !== $img ) {
			echo '<meta property="og:image" content="' . esc_url( $img ) . '" />' . "\n";
		}
		echo '<meta name="twitter:card" content="' . esc_attr( '' !== $img ? 'summary_large_image' : 'summary' ) . '" />' . "\n";
	}

	/**
	 * The event's JSON-LD in <head> (and not again in the content): the API's structuredData,
	 * encoded where it is printed (JSON_HEX_TAG and JSON_HEX_AMP: no "<", ">" or "&" in it).
	 */
	public static function head_jsonld() {
		if ( ! self::showing() ) {
			return;
		}
		$ld = Goboblo_Render_Events::jsonld_data( self::$state['item'] );
		if ( null !== $ld ) {
			echo '<script type="application/ld+json">' . wp_json_encode( $ld, Goboblo_Render_Events::JSON_LD_FLAGS ) . '</script>';
		}
	}

	/*
	 * ── SEO plugin filters ─────────────────────────────────────────────────────
	 */

	/**
	 * Title for AIOSEO, Yoast and Rank Math (page title and sharing title).
	 *
	 * @param mixed $title Title.
	 * @return mixed
	 */
	public static function seo_title( $title ) {
		if ( ! self::showing() ) {
			return $title;
		}
		$event = self::$state['item']['title'];
		if ( ! in_array( current_filter(), array( 'wpseo_title', 'aioseo_title', 'rank_math/frontend/title' ), true ) ) {
			return $event; // Sharing titles: just the event.
		}
		return self::page_title_from( is_string( $title ) ? $title : '', $event );
	}

	/**
	 * The SEO plugin's finished page title with the events page's title swapped for
	 * the event's, so the owner's title template (separator, site name, extras) is
	 * kept: "Events | Lantern — Live sport" → "Trivia Night | Lantern — Live sport".
	 * Fallback when the events page's title isn't in it: "<event> – <site>".
	 *
	 * @param string $title Plugin's title for the events page.
	 * @param string $event Event title.
	 * @return string
	 */
	public static function page_title_from( $title, $event ) {
		$host = self::$state ? (string) get_post_field( 'post_title', (int) self::$state['host'], 'raw' ) : '';
		$host = trim( $host );
		if ( '' !== $title && false !== strpos( $title, $event ) ) {
			return $title; // The plugin already used our title (it read the_title).
		}
		if ( '' !== $host && '' !== $title ) {
			foreach ( array( $host, esc_html( $host ), wptexturize( $host ) ) as $needle ) {
				$at = strpos( $title, $needle );
				if ( false !== $at ) {
					return substr_replace( $title, $event, $at, strlen( $needle ) );
				}
			}
		}
		$site = get_bloginfo( 'name' );
		return $event . ( '' !== $site ? ' – ' . $site : '' );
	}

	/**
	 * Description for the SEO plugins.
	 *
	 * @param mixed $desc Description.
	 * @return mixed
	 */
	public static function seo_description( $desc ) {
		return self::showing() ? self::description() : $desc;
	}

	/**
	 * Canonical / og:url for the SEO plugins.
	 *
	 * @param mixed $url URL.
	 * @return mixed
	 */
	public static function seo_canonical( $url ) {
		if ( self::$state && 'down' === self::$state['action'] ) {
			return ''; // The 503 page has no canonical, with or without an SEO plugin.
		}
		return self::showing() ? self::url() : $url;
	}

	/**
	 * Sharing image for Rank Math.
	 *
	 * @param mixed $url Image URL.
	 * @return mixed
	 */
	public static function seo_image( $url ) {
		return self::showing() && '' !== self::image() ? self::image() : $url;
	}

	/**
	 * AIOSEO Open Graph tags.
	 *
	 * @param array $meta Tags.
	 * @return array
	 */
	public static function aioseo_facebook( $meta ) {
		if ( ! self::showing() || ! is_array( $meta ) ) {
			return $meta;
		}
		$meta['og:type']        = 'website';
		$meta['og:title']       = self::$state['item']['title'];
		$meta['og:description'] = self::description();
		$meta['og:url']         = self::url();
		unset( $meta['og:image'], $meta['og:image:secure_url'], $meta['og:image:width'], $meta['og:image:height'] );
		foreach ( array_keys( $meta ) as $k ) {
			if ( 0 === strpos( $k, 'article:' ) ) {
				unset( $meta[ $k ] );
			}
		}
		if ( '' !== self::image() ) {
			$meta['og:image'] = self::image();
		}
		return $meta;
	}

	/**
	 * AIOSEO Twitter tags.
	 *
	 * @param array $meta Tags.
	 * @return array
	 */
	public static function aioseo_twitter( $meta ) {
		if ( ! self::showing() || ! is_array( $meta ) ) {
			return $meta;
		}
		$meta['twitter:title']       = self::$state['item']['title'];
		$meta['twitter:description'] = self::description();
		unset( $meta['twitter:image'] );
		if ( '' !== self::image() ) {
			$meta['twitter:image'] = self::image();
			$meta['twitter:card']  = 'summary_large_image';
		}
		return $meta;
	}

	/**
	 * AIOSEO robots.
	 *
	 * @param array $attrs Attributes.
	 * @return array
	 */
	public static function aioseo_robots( $attrs ) {
		if ( self::noindex() && is_array( $attrs ) ) {
			$attrs['noindex'] = 'noindex';
			unset( $attrs['index'] );
		}
		return $attrs;
	}

	/**
	 * Yoast: the event's photo first.
	 *
	 * @param object $container Yoast's image container.
	 * @return object
	 */
	public static function yoast_images( $container ) {
		if ( self::showing() && '' !== self::image() && is_object( $container ) && method_exists( $container, 'add_image_by_url' ) ) {
			$container->add_image_by_url( self::image() );
		}
		return $container;
	}

	/**
	 * Yoast robots.
	 *
	 * @param array $robots Robots.
	 * @return array
	 */
	public static function yoast_robots( $robots ) {
		if ( self::noindex() && is_array( $robots ) ) {
			$robots['index'] = 'noindex';
		}
		return $robots;
	}

	/**
	 * Rank Math robots.
	 *
	 * @param array $robots Robots.
	 * @return array
	 */
	public static function rankmath_robots( $robots ) {
		if ( self::noindex() && is_array( $robots ) ) {
			$robots['index'] = 'noindex';
		}
		return $robots;
	}

	/*
	 * ── Sitemaps ───────────────────────────────────────────────────────────────
	 */

	/**
	 * Upcoming, listed events with their own page: array( array( 'loc' => url ) ).
	 *
	 * @return array
	 */
	public static function sitemap_entries() {
		if ( ! Goboblo_Settings::get()['event_pages'] ) {
			return array();
		}
		// Every events page with its own language (Polylang: the events page and its
		// translations), each with its own addresses. Listed once.
		$out  = array();
		$seen = array();
		foreach ( Goboblo_Events::all_pages() as $lang => $page ) {
			foreach ( array_keys( $page['venues'] ) as $key ) {
				$list = Goboblo_Events::events( $key );
				if ( ! $list['ok'] || $list['closed'] ) {
					continue;
				}
				foreach ( $list['items'] as $item ) {
					$loc = Goboblo_Events::event_url( $item['slug'], (string) $lang );
					if ( ! $item['listed'] || isset( $seen[ $loc ] ) ) {
						continue;
					}
					$seen[ $loc ] = true;
					$out[]        = array( 'loc' => $loc );
				}
			}
		}
		return $out;
	}

	/**
	 * WordPress' own sitemap: wp-sitemap-goboblo-1.xml.
	 *
	 * @param WP_Sitemaps $server Sitemaps server.
	 */
	public static function core_sitemap( $server ) {
		require_once GOBOBLO_DIR . 'includes/class-sitemap-provider.php';
		$server->registry->add_provider( 'goboblo', new Goboblo_Sitemap_Provider() );
	}

	/**
	 * Polylang lists every sitemap once per language. Ours already holds every
	 * language's addresses, so it stays one sitemap (KAN-14).
	 *
	 * @param mixed  $provider Provider (Polylang's wrapper around ours).
	 * @param string $name     Provider name.
	 * @return mixed
	 */
	public static function one_sitemap( $provider, $name = '' ) {
		if ( 'goboblo' === $name && class_exists( 'Goboblo_Sitemap_Provider' ) && ! $provider instanceof Goboblo_Sitemap_Provider ) {
			return new Goboblo_Sitemap_Provider();
		}
		return $provider;
	}

	/**
	 * AIOSEO: the events go into the page sitemap. (AIOSEO's "additional pages"
	 * filter only runs when that option is switched on, so it isn't used.)
	 *
	 * @param array  $entries   Entries.
	 * @param string $post_type Post type.
	 * @return array
	 */
	public static function aioseo_sitemap( $entries, $post_type = '' ) {
		if ( 'page' !== $post_type || ! is_array( $entries ) ) {
			return $entries;
		}
		$have = array();
		foreach ( $entries as $e ) {
			if ( isset( $e['loc'] ) ) {
				$have[ $e['loc'] ] = true;
			}
		}
		foreach ( self::sitemap_entries() as $e ) {
			if ( ! isset( $have[ $e['loc'] ] ) ) {
				$entries[] = array(
					'loc'        => $e['loc'],
					'lastmod'    => '',
					'changefreq' => 'daily',
					'priority'   => 0.6,
				);
			}
		}
		return $entries;
	}

	/**
	 * Yoast and Rank Math: <url> entries added to the page sitemap.
	 *
	 * @param string $xml Extra XML.
	 * @return string
	 */
	public static function xml_urls( $xml ) {
		foreach ( self::sitemap_entries() as $e ) {
			$xml .= "\t<url>\n\t\t<loc>" . esc_url( $e['loc'] ) . "</loc>\n\t</url>\n";
		}
		return $xml;
	}
}
