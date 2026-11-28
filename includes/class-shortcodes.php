<?php
/**
 * The shortcode (SPEC 3 §7.2), for the classic editor, page builders and widgets:
 *
 *   [goboblo type="booking" venue="KEY" lang="en" campaign="..."]
 *   [goboblo type="events" venue="KEY" layout="posters|list" featured="auto|none|SLUG"
 *            filters="yes" limit="12" heading="..." intro="..." later="no"
 *            large_party="no" large_party_heading="..." large_party_text="..." large_party_button="..."
 *            look="inherit|goboblo" accent="#c9a15b" radius="12" lang="sv|en|no|da|de"]
 *   [goboblo type="event" event="SLUG-OR-ID" venue="KEY" look="..." accent="..." radius="..." lang="..."]
 *   [goboblo type="calendar" venue="KEY" show="all|matches|events" weeks="1|2|4" only_bookable="no"
 *            league="NFL, Premier League" button_text="..." from="YYYY-MM-DD" to="YYYY-MM-DD"
 *            look="..." accent="..." radius="..." lang="..."]
 *   [goboblo type="matches" …]   the old matches list (W2): the calendar with only matches, its
 *            league, only_bookable, button_text, days (as weeks), from, to, show_empty and look kept
 *   [goboblo type="next-match" venue="KEY" league="..." countdown="yes" show_screen="yes" button_text="..." show_empty="no" …]
 *   [goboblo type="featured-match" venue="KEY" match="auto|MATCH-ID" countdown="yes" show_screen="yes" button_text="..." …]
 *   [goboblo type="countdown" venue="KEY" match="auto|MATCH-ID" …]
 *   [goboblo type="venue-info" venue="KEY" show_hours="yes" show_address="yes" show_map="yes" show_phone="yes" level="h2|h3" …]
 *   [goboblo type="menu" venue="KEY" show="all|food|drinks" limit="0" level="h2|h3" …]
 *   [goboblo type="book-button" venue="KEY" button_text="..." …]
 *
 * Same attributes as the blocks (written with _ instead of capitals). Without
 * `venue` the default venue is used. Without `type` it shows the booking box. An
 * unknown `type` shows nothing. Everything goes through the same renderer as the
 * blocks.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * [goboblo].
 */
class Goboblo_Shortcodes {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers [goboblo].
	 */
	public static function register() {
		add_shortcode( 'goboblo', array( __CLASS__, 'render' ) );
	}

	/**
	 * Renders [goboblo].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		$atts = is_array( $atts ) ? $atts : array();
		$type = isset( $atts['type'] ) ? strtolower( trim( (string) $atts['type'] ) ) : 'booking';

		if ( 'events' === $type ) {
			$a = shortcode_atts(
				array(
					'type'                => 'events',
					'venue'               => '',
					'layout'              => 'posters',
					'featured'            => 'auto',
					'filters'             => 'yes',
					'later'               => 'no',
					'limit'               => '12',
					'heading'             => '',
					'intro'               => '',
					'large_party'         => 'no',
					'large_party_heading' => '',
					'large_party_text'    => '',
					'large_party_button'  => '',
					'look'                => 'inherit',
					'accent'              => '',
					'radius'              => '',
					'lang'                => '',
				),
				$atts,
				'goboblo'
			);
			return Goboblo_Render::render_events(
				array(
					'venue'             => $a['venue'],
					'layout'            => strtolower( trim( $a['layout'] ) ),
					'featured'          => $a['featured'],
					'filters'           => $a['filters'],
					'later'             => $a['later'],
					'limit'             => $a['limit'],
					'heading'           => self::text_from_content( $a['heading'] ),
					'intro'             => self::text_from_content( $a['intro'] ),
					'largeParty'        => $a['large_party'],
					'largePartyHeading' => self::text_from_content( $a['large_party_heading'] ),
					'largePartyText'    => self::text_from_content( $a['large_party_text'] ),
					'largePartyButton'  => self::text_from_content( $a['large_party_button'] ),
					'look'              => $a['look'],
					'accent'            => $a['accent'],
					'radius'            => $a['radius'],
					'lang'              => $a['lang'],
				)
			);
		}

		if ( 'calendar' === $type ) {
			return self::render_calendar( $atts );
		}

		if ( 'matches' === $type || in_array( $type, Goboblo_Render_Matches::TYPES, true ) ) {
			return self::render_match_box( $type, $atts );
		}

		if ( in_array( $type, array( 'venue-info', 'menu', 'book-button' ), true ) ) {
			return self::render_venue_box( $type, $atts );
		}

		if ( 'event' === $type ) {
			$a = shortcode_atts(
				array(
					'type'   => 'event',
					'venue'  => '',
					'event'  => '',
					'look'   => 'inherit',
					'accent' => '',
					'radius' => '',
					'lang'   => '',
				),
				$atts,
				'goboblo'
			);
			unset( $a['type'] );
			return Goboblo_Render::render_event( $a );
		}

		$atts = shortcode_atts(
			array(
				'type'     => 'booking',
				'venue'    => '',
				'lang'     => '',
				'campaign' => '',
			),
			$atts,
			'goboblo'
		);

		if ( 'booking' !== $type ) {
			// Unknown (or not yet built) type: nothing, never an error on the page.
			return '';
		}

		return Goboblo_Render::render_booking(
			array(
				'venue'    => $atts['venue'],
				'lang'     => $atts['lang'],
				'campaign' => self::text_from_content( $atts['campaign'] ),
			)
		);
	}

	/**
	 * The calendar (v2): [goboblo type="calendar" …]. The block's attributes, written with _ instead of
	 * capitals (only_bookable, button_text).
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	private static function render_calendar( array $atts ) {
		$a = shortcode_atts(
			array(
				'type'          => 'calendar',
				'venue'         => '',
				'show'          => 'all',
				'weeks'         => '2',
				'only_bookable' => 'no',
				'league'        => '',
				'button_text'   => '',
				'from'          => '',
				'to'            => '',
				'look'          => 'inherit',
				'accent'        => '',
				'radius'        => '',
				'lang'          => '',
			),
			$atts,
			'goboblo'
		);
		return Goboblo_Render::render_calendar(
			array(
				'venue'        => $a['venue'],
				'show'         => strtolower( trim( $a['show'] ) ),
				'weeks'        => trim( $a['weeks'] ),
				'onlyBookable' => $a['only_bookable'],
				'league'       => self::text_from_content( $a['league'] ),
				'buttonText'   => self::text_from_content( $a['button_text'] ),
				'from'         => $a['from'],
				'to'           => $a['to'],
				'look'         => $a['look'],
				'accent'       => $a['accent'],
				'radius'       => $a['radius'],
				'lang'         => $a['lang'],
			)
		);
	}

	/**
	 * The match boxes (W2): [goboblo type="matches|next-match|featured-match|countdown" …]; "matches" is
	 * the old matches list, drawn as the calendar (Goboblo_Render::render_matches()).
	 * The block's attributes, written with _ instead of capitals (show_screen,
	 * show_league, only_bookable, button_text, show_empty).
	 *
	 * @param string $type Box type.
	 * @param array  $atts Shortcode attributes.
	 * @return string
	 */
	private static function render_match_box( $type, array $atts ) {
		$a = shortcode_atts(
			array(
				'type'          => $type,
				'venue'         => '',
				'layout'        => 'cards',
				'limit'         => '5',
				'league'        => '',
				'days'          => (string) Goboblo_Matches::DEFAULT_DAYS,
				'from'          => '',
				'to'            => '',
				'show_screen'   => 'yes',
				'show_league'   => 'yes',
				'only_bookable' => 'no',
				'button_text'   => '',
				'show_empty'    => 'no',
				'countdown'     => 'yes',
				'match'         => 'auto',
				'look'          => 'inherit',
				'accent'        => '',
				'radius'        => '',
				'lang'          => '',
			),
			$atts,
			'goboblo'
		);
		$args = array(
			'venue'        => $a['venue'],
			'layout'       => strtolower( trim( $a['layout'] ) ),
			'limit'        => $a['limit'],
			'league'       => self::text_from_content( $a['league'] ),
			'days'         => $a['days'],
			'from'         => $a['from'],
			'to'           => $a['to'],
			'showScreen'   => $a['show_screen'],
			'showLeague'   => $a['show_league'],
			'onlyBookable' => $a['only_bookable'],
			'buttonText'   => self::text_from_content( $a['button_text'] ),
			'showEmpty'    => $a['show_empty'],
			'countdown'    => $a['countdown'],
			'match'        => $a['match'],
			'look'         => $a['look'],
			'accent'       => $a['accent'],
			'radius'       => $a['radius'],
			'lang'         => $a['lang'],
		);
		switch ( $type ) {
			case 'next-match':
				return Goboblo_Render::render_next_match( $args );
			case 'featured-match':
				return Goboblo_Render::render_featured_match( $args );
			case 'countdown':
				return Goboblo_Render::render_countdown( $args );
		}
		return Goboblo_Render::render_matches( $args );
	}

	/**
	 * The sports bar page's boxes (W9): [goboblo type="venue-info|menu|book-button" …]. The
	 * block's attributes, written with _ instead of capitals (show_hours, show_address, show_map,
	 * show_phone, button_text).
	 *
	 * @param string $type Box type.
	 * @param array  $atts Shortcode attributes.
	 * @return string
	 */
	private static function render_venue_box( $type, array $atts ) {
		$a = shortcode_atts(
			array(
				'type'         => $type,
				'venue'        => '',
				'show_hours'   => 'yes',
				'show_address' => 'yes',
				'show_map'     => 'yes',
				'show_phone'   => 'yes',
				'show'         => 'all',
				'limit'        => '0',
				'level'        => 'h2',
				'button_text'  => '',
				'look'         => 'inherit',
				'accent'       => '',
				'radius'       => '',
				'lang'         => '',
			),
			$atts,
			'goboblo'
		);
		$args = array(
			'venue'       => $a['venue'],
			'showHours'   => $a['show_hours'],
			'showAddress' => $a['show_address'],
			'showMap'     => $a['show_map'],
			'showPhone'   => $a['show_phone'],
			'show'        => strtolower( trim( $a['show'] ) ),
			'limit'       => $a['limit'],
			'level'       => strtolower( trim( $a['level'] ) ),
			'buttonText'  => self::text_from_content( $a['button_text'] ),
			'look'        => $a['look'],
			'accent'      => $a['accent'],
			'radius'      => $a['radius'],
			'lang'        => $a['lang'],
		);
		if ( 'menu' === $type ) {
			return Goboblo_Render::render_menu( $args );
		}
		return 'book-button' === $type ? Goboblo_Render::render_book_button( $args ) : Goboblo_Render::render_venue_info( $args );
	}

	/**
	 * A shortcode attribute is HTML text: the classic editor saves "&" as "&amp;",
	 * and WordPress may write "&#038;". Decode it back to what the owner typed, so
	 * `campaign="Fish &amp; Chips"` gives the same address as "Fish & Chips" in the
	 * dashboard.
	 *
	 * @param mixed $value Attribute value.
	 * @return string
	 */
	public static function text_from_content( $value ) {
		return is_scalar( $value ) ? html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
	}
}
