<?php
/**
 * Front-end files, registered here and only enqueued when a page shows a Goboblo
 * box: the booking box's height script, the events boxes' CSS (assets/goboblo.css,
 * no fonts) and, behind the filter `goboblo_embed_js`, Goboblo's embed loader.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Asset registration.
 */
class Goboblo_Assets {

	const FRAME_HANDLE     = 'goboblo-frame';
	const STYLE_HANDLE     = 'goboblo';
	const EMBED_HANDLE     = 'goboblo-embed';
	const MATCHES_HANDLE   = 'goboblo-matches';
	const COUNTDOWN_HANDLE = 'goboblo-countdown';
	const CALENDAR_HANDLE  = 'goboblo-calendar';

	/**
	 * The match blocks (W2) and the calendar (v2; goboblo/matches is the old matches list, drawn as the
	 * calendar), for finding them on a page before it is drawn.
	 */
	const MATCH_BLOCKS = array( 'goboblo/calendar', 'goboblo/matches', 'goboblo/next-match', 'goboblo/featured-match', 'goboblo/countdown' );

	/** The calendar's shortcode (or the old matches list's) in a text: [goboblo … type="calendar|matches"]. */
	const CALENDAR_SHORTCODE_RE = '/\[goboblo\s[^\]]*type\s*=\s*["\']?(?:calendar|matches)(?![a-z_-])/i';

	/** A match box's or the calendar's shortcode in a text: [goboblo … type="calendar|matches|next-match|featured-match|countdown"]. */
	const MATCH_SHORTCODE_RE = '/\[goboblo\s[^\]]*type\s*=\s*["\']?(?:calendar|matches|next-match|featured-match|countdown)(?![a-z_-])/i';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'register_events' ) );
		add_action( 'init', array( __CLASS__, 'register_matches' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'early' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor' ) );
	}

	/**
	 * Registers the height script (deferred, in the footer).
	 */
	public static function register() {
		wp_register_script(
			self::FRAME_HANDLE,
			GOBOBLO_URL . 'assets/goboblo-frame.js',
			array(),
			GOBOBLO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Called by the renderer when a booking box is on the page.
	 */
	public static function enqueue_frame() {
		if ( ! wp_script_is( self::FRAME_HANDLE, 'registered' ) ) {
			self::register();
		}
		wp_enqueue_script( self::FRAME_HANDLE );
	}

	/**
	 * Registers the events boxes' CSS and the embed loader.
	 */
	public static function register_events() {
		wp_register_style( self::STYLE_HANDLE, GOBOBLO_URL . 'assets/goboblo.css', array(), GOBOBLO_VERSION );
		// book.goboblo.com/embed/v1.js (SPEC 1): makes Book open in place. Not live yet,
		// so it only loads when the filter `goboblo_embed_js` says so. Book works
		// as a plain link without it.
		wp_register_script(
			self::EMBED_HANDLE,
			GOBOBLO_BOOK_BASE . '/embed/v1.js',
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the loader's address is fixed (SPEC 1 §2); a ?ver would make a new address.
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);
	}

	/**
	 * Called by the renderer when an events box is on the page: the CSS (in <head>
	 * when found early, see early()), and the embed loader when switched on.
	 */
	public static function enqueue_events() {
		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			self::register_events();
		}
		wp_enqueue_style( self::STYLE_HANDLE );
		if ( apply_filters( 'goboblo_embed_js', false ) ) {
			wp_enqueue_script( self::EMBED_HANDLE );
		}
	}

	/**
	 * The match boxes (W2): their small CSS on top of the events boxes' (the same box,
	 * look and buttons), and the countdown's script (deferred, in the footer).
	 */
	public static function register_matches() {
		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			self::register_events();
		}
		wp_register_style( self::MATCHES_HANDLE, GOBOBLO_URL . 'assets/goboblo-matches.css', array( self::STYLE_HANDLE ), GOBOBLO_VERSION );
		wp_register_script(
			self::COUNTDOWN_HANDLE,
			GOBOBLO_URL . 'assets/goboblo-countdown.js',
			array(),
			GOBOBLO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		// The calendar (v2): its small CSS on top of the match boxes' (the strip, the panels, the list
		// without JavaScript), and the day switch (deferred, in the footer; no request when a day changes).
		wp_register_style( self::CALENDAR_HANDLE, GOBOBLO_URL . 'assets/goboblo-calendar.css', array( self::MATCHES_HANDLE ), GOBOBLO_VERSION );
		wp_register_script(
			self::CALENDAR_HANDLE,
			GOBOBLO_URL . 'assets/goboblo-calendar.js',
			array(),
			GOBOBLO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Called by the renderer when a calendar is drawn: the match boxes' CSS (enqueue_matches()), the
	 * calendar's own CSS and its day switch.
	 */
	public static function enqueue_calendar() {
		self::enqueue_matches();
		if ( ! wp_style_is( self::CALENDAR_HANDLE, 'registered' ) ) {
			self::register_matches();
		}
		wp_enqueue_style( self::CALENDAR_HANDLE );
		wp_enqueue_script( self::CALENDAR_HANDLE );
	}

	/**
	 * Called by the renderer when a match box is drawn: the events boxes' CSS and the
	 * embed loader (enqueue_events()), plus the match CSS.
	 */
	public static function enqueue_matches() {
		self::enqueue_events();
		if ( ! wp_style_is( self::MATCHES_HANDLE, 'registered' ) ) {
			self::register_matches();
		}
		wp_enqueue_style( self::MATCHES_HANDLE );
	}

	/**
	 * Called by the renderer when a countdown is drawn.
	 */
	public static function enqueue_countdown() {
		if ( ! wp_script_is( self::COUNTDOWN_HANDLE, 'registered' ) ) {
			self::register_matches();
		}
		wp_enqueue_script( self::COUNTDOWN_HANDLE );
	}

	/**
	 * Does a post show a match box (a match block, or a match shortcode in its content)?
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function has_match_box( $post ) {
		foreach ( self::MATCH_BLOCKS as $block ) {
			if ( has_block( $block, $post ) ) {
				return true;
			}
		}
		return false !== strpos( $post->post_content, '[goboblo' ) && 1 === preg_match( self::MATCH_SHORTCODE_RE, $post->post_content );
	}

	/** W9's blocks (the sports bar page's own boxes), for finding them on a page before it is drawn. */
	const VENUE_BLOCKS = array( 'goboblo/venue-info', 'goboblo/menu', 'goboblo/book-button' );

	/** A W9 box's shortcode in a text: [goboblo … type="venue-info|menu|book-button"]. */
	const VENUE_SHORTCODE_RE = '/\[goboblo\s[^\]]*type\s*=\s*["\']?(?:venue-info|menu|book-button)(?![a-z_-])/i';

	/**
	 * Does a post show one of W9's boxes (hours and address, the menu, the table button)?
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function has_venue_box( $post ) {
		foreach ( self::VENUE_BLOCKS as $block ) {
			if ( has_block( $block, $post ) ) {
				return true;
			}
		}
		return false !== strpos( $post->post_content, '[goboblo' ) && 1 === preg_match( self::VENUE_SHORTCODE_RE, $post->post_content );
	}

	/**
	 * The block editor: the events boxes' CSS goes into the editor's canvas, so the
	 * preview looks like the page the guest sees. (The preview is a server render,
	 * and its own enqueue never reaches the canvas.) Not on the public site.
	 */
	public static function editor() {
		if ( ! is_admin() ) {
			return;
		}
		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			self::register_events();
		}
		wp_enqueue_style( self::STYLE_HANDLE );
	}

	/**
	 * Finds an events box before the page is drawn, so the CSS goes into <head>
	 * (no jump while the page loads): the event page, or the page's own content
	 * with an events block or shortcode. The same for the match boxes (W2), which also
	 * get their own CSS.
	 */
	public static function early() {
		$has = null !== Goboblo_Seo::current();
		if ( ! $has && is_singular() ) {
			$post = get_post();
			if ( $post ) {
				$c   = $post->post_content;
				$has = has_block( 'goboblo/events', $post ) || has_block( 'goboblo/event', $post )
					|| ( false !== strpos( $c, '[goboblo' ) && preg_match( '/\[goboblo\s[^\]]*type\s*=\s*["\']?event/i', $c ) )
					|| self::has_venue_box( $post );
				if ( self::has_match_box( $post ) ) {
					self::enqueue_matches();
				}
				if ( has_block( 'goboblo/calendar', $post ) || has_block( 'goboblo/matches', $post ) || ( false !== strpos( $c, '[goboblo' ) && preg_match( self::CALENDAR_SHORTCODE_RE, $c ) ) ) {
					// Only the CSS in <head>: the day switch comes when a calendar is drawn (one with nothing
					// to show draws nothing and needs no script).
					wp_enqueue_style( self::CALENDAR_HANDLE );
				}
			}
		}
		if ( $has ) {
			self::enqueue_events();
		}
	}
}
