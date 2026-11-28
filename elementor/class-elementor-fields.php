<?php
/**
 * The Elementor widgets' settings, read from the blocks' block.json (SPEC 3 §7.3), so
 * the widgets and the blocks can never drift apart:
 *
 * - names, types, choices (enum) and defaults come from build/<block>/block.json;
 * - here are only the words the owner reads (the blocks' own labels and help texts,
 *   already translated) and which panel group each setting sits in;
 * - a value set in Elementor becomes the block attribute of the same name and type,
 *   and goes through the very same cleaning as a block's attributes
 *   (WP_Block_Type::prepare_attributes_for_render()) before the shared renderer
 *   cleans it again. An invalid value is the block's default.
 *
 * A setting in block.json that has no words here still gets a control (named after
 * the attribute), so nothing is ever missing in Elementor; tests/unit/elementor.php
 * fails until it gets its words. Two attributes are left out on purpose (SKIP).
 *
 * No Elementor class is used in this file (it is tested without Elementor).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings of the Elementor widgets.
 */
class Goboblo_Elementor_Fields {

	/**
	 * Block attributes that are not settings in Elementor:
	 * - align: the width of a block in the block editor; in Elementor the section or
	 *   container around the widget sets it;
	 * - page: only for the page of one event (set by the plugin itself, never by hand).
	 */
	const SKIP = array( 'align', 'page' );

	/**
	 * Free text the owner types. Elementor stores "&" as "&amp;" for users without the
	 * unfiltered_html right (kses), as the classic editor does for shortcodes: decoded
	 * back to what the owner typed, as the shortcode does (Goboblo_Shortcodes::text_from_content()).
	 */
	const TEXTS = array( 'campaign', 'heading', 'intro', 'largePartyHeading', 'largePartyText', 'largePartyButton', 'league', 'buttonText' );

	/** Free text in a box of several lines. */
	const TEXTAREAS = array( 'intro', 'largePartyText' );

	/** The shortcode's names for the attributes written in capitals (SPEC 3 §7.2). */
	const SHORTCODE_NAMES = array(
		'largeParty'        => 'large_party',
		'largePartyHeading' => 'large_party_heading',
		'largePartyText'    => 'large_party_text',
		'largePartyButton'  => 'large_party_button',
		// W2: the match boxes.
		'showScreen'        => 'show_screen',
		'showLeague'        => 'show_league',
		'onlyBookable'      => 'only_bookable',
		'buttonText'        => 'button_text',
		'showEmpty'         => 'show_empty',
		// W9: the sports bar page's boxes.
		'showHours'         => 'show_hours',
		'showAddress'       => 'show_address',
		'showMap'           => 'show_map',
		'showPhone'         => 'show_phone',
	);

	/**
	 * Language names in their own language, as in Goboblo and the blocks (no flags).
	 */
	const LANG_NAMES = array(
		'sv' => 'Svenska',
		'en' => 'English',
		'no' => 'Norsk',
		'da' => 'Dansk',
		'de' => 'Deutsch',
	);

	/**
	 * block.json per block, read once per request.
	 *
	 * @var array
	 */
	private static $json = array();

	/**
	 * A block's block.json (the built one, the same file WordPress registers).
	 *
	 * @param string $block Block name without "goboblo/" (booking, events, event).
	 * @return array
	 */
	public static function block_json( $block ) {
		if ( ! isset( self::$json[ $block ] ) ) {
			$file = GOBOBLO_DIR . 'build/' . sanitize_key( $block ) . '/block.json';
			$data = is_readable( $file ) ? wp_json_file_decode( $file, array( 'associative' => true ) ) : null;
			self::$json[ $block ] = is_array( $data ) ? $data : array();
		}
		return self::$json[ $block ];
	}

	/**
	 * The block's attributes that are settings in Elementor (block.json order).
	 *
	 * @param string $block Block name.
	 * @return array name → schema (type, enum, default).
	 */
	public static function attributes( $block ) {
		$json = self::block_json( $block );
		$out  = array();
		foreach ( isset( $json['attributes'] ) && is_array( $json['attributes'] ) ? $json['attributes'] : array() as $name => $schema ) {
			if ( ! in_array( $name, self::SKIP, true ) && is_array( $schema ) ) {
				$out[ $name ] = $schema;
			}
		}
		return $out;
	}

	/**
	 * The widget's name in the panel (the block's title, translated).
	 *
	 * @param string $block Block name.
	 * @return string
	 */
	public static function title( $block ) {
		switch ( $block ) {
			case 'booking':
				return __( 'Goboblo booking', 'goboblo' );
			case 'events':
				return __( 'Goboblo events', 'goboblo' );
			case 'event':
				return __( 'Goboblo event', 'goboblo' );
			case 'calendar':
				return __( 'Goboblo calendar', 'goboblo' );
			case 'next-match':
				return __( 'Goboblo next match', 'goboblo' );
			case 'featured-match':
				return __( 'Goboblo featured match', 'goboblo' );
			case 'countdown':
				return __( 'Goboblo countdown', 'goboblo' );
			case 'venue-info':
				return __( 'Goboblo hours and address', 'goboblo' );
			case 'menu':
				return __( 'Goboblo menu', 'goboblo' );
			case 'book-button':
				return __( 'Goboblo book a table button', 'goboblo' );
		}
		return 'Goboblo';
	}

	/**
	 * The widget's icon in the panel (Elementor's own icon font, in every Elementor from
	 * 3.20): a calendar for the booking box, a grid of cards for the events, one card for one event.
	 *
	 * @param string $block Block name.
	 * @return string
	 */
	public static function icon( $block ) {
		$icons = array(
			'booking'        => 'eicon-calendar',
			'events'         => 'eicon-posts-grid',
			'event'          => 'eicon-image-box',
			// v2: a calendar for the calendar; W2: a clock for the next match and the countdown, a star for the featured one.
			'calendar'       => 'eicon-calendar',
			'next-match'     => 'eicon-clock-o',
			'featured-match' => 'eicon-star',
			'countdown'      => 'eicon-countdown',
			// W9: a pin for hours and address, a list of dishes for the menu, a button for the table button.
			'venue-info'     => 'eicon-map-pin',
			'menu'           => 'eicon-price-list',
			'book-button'    => 'eicon-button',
		);
		return isset( $icons[ $block ] ) ? $icons[ $block ] : 'eicon-calendar';
	}

	/**
	 * What to do first when no venue is connected: the sentence, and the way there. The
	 * blocks' own words (blocks/shared.js, NotConnected).
	 *
	 * @param string $block Block name.
	 * @return array sentence, settings address ('' = may not connect a venue).
	 */
	private static function connect_words( $block ) {
		$url = current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=goboblo' ) : '';
		if ( '' === $url ) {
			return array( __( 'Ask the person who runs this site to connect your Goboblo venue under Goboblo in the WordPress admin.', 'goboblo' ), '' );
		}
		if ( 'calendar' === $block || in_array( $block, Goboblo_Render_Matches::TYPES, true ) ) {
			return array( __( 'Connect your venue first, and your matches show up here.', 'goboblo' ), $url );
		}
		// W9: the blocks' own sentences (blocks/venue-info, menu, book-button).
		$w9 = array(
			'venue-info'  => __( 'Connect your venue first, and your opening hours and address show up here.', 'goboblo' ),
			'menu'        => __( 'Connect your venue first, and your menu shows up here.', 'goboblo' ),
			'book-button' => __( 'Connect your venue first, and your Book a table button shows up here.', 'goboblo' ),
		);
		if ( isset( $w9[ $block ] ) ) {
			return array( $w9[ $block ], $url );
		}
		return array(
			'booking' === $block
				? __( 'Connect your venue first, and your booking box shows up here.', 'goboblo' )
				: __( 'Connect your venue first, and your events show up here.', 'goboblo' ),
			$url,
		);
	}

	/**
	 * The note at the top of the widget's settings when no venue is connected (HTML,
	 * escaped): what to do, a link that opens the plugin's settings in a new tab, and
	 * that the editor must be loaded again to see the venue.
	 *
	 * @param string $block Block name.
	 * @return string
	 */
	public static function connect_notice( $block ) {
		list( $text, $url ) = self::connect_words( $block );
		$html = esc_html( $text );
		if ( '' !== $url ) {
			$html .= '<br><br><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener" style="text-decoration:underline"><strong>' . esc_html__( 'Connect your venue', 'goboblo' ) . '</strong></a><br><br>'
				. esc_html__( 'Reload this page when your venue is connected.', 'goboblo' );
		}
		return $html;
	}

	/**
	 * What Elementor's editor shows in place of a box that has nothing to show yet (HTML,
	 * escaped; '' = draw the box): no venue is connected, or no event is picked. A plain
	 * card in its own colours, so it reads on any site. Only in the editor: the guest
	 * sees nothing, as before.
	 *
	 * @param string $block    Block name.
	 * @param array  $settings The widget's settings.
	 * @return string
	 */
	public static function placeholder( $block, array $settings ) {
		$url = '';
		if ( empty( Goboblo_Settings::get()['venues'] ) ) {
			$title              = self::title( $block );
			list( $text, $url ) = self::connect_words( $block );
		} elseif ( 'event' === $block && ( ! isset( $settings['event'] ) || '' === $settings['event'] ) ) {
			$title = __( 'Pick an event', 'goboblo' );
			$text  = __( 'Open the settings for this box and choose which event to show.', 'goboblo' );
		} else {
			return '';
		}
		$font = 'font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;';
		return '<div class="goboblo-el-empty" style="' . $font . 'box-sizing:border-box;padding:32px 24px;border:1px dashed #8a929b;border-radius:8px;background:#fff;color:#1f2124;text-align:center;line-height:1.5">'
			. '<i class="' . esc_attr( self::icon( $block ) ) . '" aria-hidden="true" style="display:block;margin:0 0 12px;font-size:36px;color:#1f2124"></i>'
			. '<p style="' . $font . 'margin:0 0 4px;font-size:18px;font-weight:600;color:#1f2124">' . esc_html( $title ) . '</p>'
			. '<p style="' . $font . 'margin:0 auto;max-width:44ch;font-size:15px;color:#1f2124">' . esc_html( $text ) . '</p>'
			. ( '' !== $url
				? '<p style="margin:16px 0 0"><a class="elementor-clickable" href="' . esc_url( $url ) . '" target="_blank" rel="noopener" style="' . $font . 'display:inline-flex;align-items:center;min-height:44px;padding:0 20px;border-radius:6px;background:#1f2124;color:#fff;font-size:15px;font-weight:600;text-decoration:none">' . esc_html__( 'Connect your venue', 'goboblo' ) . '</a></p>'
				: '' )
			. '</div>';
	}

	/**
	 * Search words in the panel: the block's keywords.
	 *
	 * @param string $block Block name.
	 * @return string[]
	 */
	public static function keywords( $block ) {
		$json = self::block_json( $block );
		return isset( $json['keywords'] ) && is_array( $json['keywords'] ) ? array_values( array_filter( $json['keywords'], 'is_string' ) ) : array();
	}

	/**
	 * The panel's groups, in the blocks' own order: tab (content | style), heading and
	 * the attributes in it.
	 *
	 * @param string $block Block name.
	 * @return array[]
	 */
	public static function groups( $block ) {
		$look = array(
			'id'     => 'look',
			'tab'    => 'style',
			'label'  => __( 'Look', 'goboblo' ),
			'fields' => array( 'look', 'accent', 'radius' ),
		);
		switch ( $block ) {
			case 'booking':
				return array(
					array(
						'id'     => 'booking',
						'tab'    => 'content',
						'label'  => __( 'Booking box', 'goboblo' ),
						'fields' => array( 'venue', 'lang', 'campaign' ),
					),
				);
			case 'events':
				return array(
					array(
						'id'     => 'events',
						'tab'    => 'content',
						'label'  => __( 'Events', 'goboblo' ),
						'fields' => array( 'venue', 'layout', 'featured', 'limit', 'filters', 'later', 'lang' ),
					),
					array(
						'id'     => 'heading',
						'tab'    => 'content',
						'label'  => __( 'Heading', 'goboblo' ),
						'fields' => array( 'heading', 'intro' ),
					),
					array(
						'id'     => 'large_party',
						'tab'    => 'content',
						'label'  => __( 'Larger groups', 'goboblo' ),
						'fields' => array( 'largeParty', 'largePartyHeading', 'largePartyText', 'largePartyButton' ),
					),
					$look,
				);
			case 'event':
				return array(
					array(
						'id'     => 'event',
						'tab'    => 'content',
						'label'  => __( 'Event', 'goboblo' ),
						'fields' => array( 'venue', 'event', 'lang' ),
					),
					$look,
				);
			// v2: the calendar, the block's four choices first, the rest under "More choices".
			case 'calendar':
				return array(
					array(
						'id'     => 'calendar',
						'tab'    => 'content',
						'label'  => __( 'Calendar', 'goboblo' ),
						'fields' => array( 'venue', 'show', 'weeks', 'onlyBookable' ),
					),
					array(
						'id'     => 'more',
						'tab'    => 'content',
						'label'  => __( 'More choices', 'goboblo' ),
						'fields' => array( 'league', 'buttonText', 'from', 'to', 'lang' ),
					),
					$look,
				);
			// W2: the match boxes, in their blocks' order.
			case 'next-match':
				return array(
					array(
						'id'     => 'next_match',
						'tab'    => 'content',
						'label'  => __( 'Next match', 'goboblo' ),
						'fields' => array( 'venue', 'league', 'countdown', 'showScreen', 'showEmpty', 'buttonText', 'lang' ),
					),
					$look,
				);
			case 'featured-match':
				return array(
					array(
						'id'     => 'featured_match',
						'tab'    => 'content',
						'label'  => __( 'Featured match', 'goboblo' ),
						'fields' => array( 'venue', 'match', 'countdown', 'showScreen', 'buttonText', 'lang' ),
					),
					$look,
				);
			case 'countdown':
				return array(
					array(
						'id'     => 'countdown',
						'tab'    => 'content',
						'label'  => __( 'Countdown', 'goboblo' ),
						'fields' => array( 'venue', 'match', 'lang' ),
					),
					$look,
				);
			// W9: the sports bar page's boxes, in their blocks' order.
			case 'venue-info':
				return array(
					array(
						'id'     => 'venue_info',
						'tab'    => 'content',
						'label'  => __( 'Hours and address', 'goboblo' ),
						'fields' => array( 'venue', 'showHours', 'showAddress', 'showMap', 'showPhone', 'level', 'lang' ),
					),
					$look,
				);
			case 'menu':
				return array(
					array(
						'id'     => 'menu',
						'tab'    => 'content',
						'label'  => __( 'Menu', 'goboblo' ),
						'fields' => array( 'venue', 'show', 'limit', 'level', 'lang' ),
					),
					$look,
				);
			case 'book-button':
				return array(
					array(
						'id'     => 'book_button',
						'tab'    => 'content',
						'label'  => __( 'Book a table button', 'goboblo' ),
						'fields' => array( 'venue', 'buttonText', 'lang' ),
					),
					$look,
				);
		}
		return array();
	}

	/**
	 * The words for one setting: label, help and placeholder ('' = none). The blocks'
	 * own texts (blocks/*\/index.js, blocks/shared.js), so they are translated already.
	 * An attribute without words here gets its own name as label (see the file header).
	 *
	 * @param string $block Block name.
	 * @param string $name  Attribute.
	 * @return array label, help, placeholder, known (bool).
	 */
	public static function words( $block, $name ) {
		$w = array(
			'venue'             => array( __( 'Venue', 'goboblo' ), '' ),
			'campaign'          => array( __( 'Campaign name (optional)', 'goboblo' ), __( "Give it a name and you'll see in Goboblo which page the booking came from.", 'goboblo' ) ),
			'layout'            => array( __( 'Layout', 'goboblo' ), '' ),
			'featured'          => array( __( 'Featured event', 'goboblo' ), '' ),
			'limit'             => array( __( 'How many events', 'goboblo' ), '' ),
			'filters'           => array( __( 'Buttons for each kind of event', 'goboblo' ), __( 'Only kinds that have events are shown.', 'goboblo' ) ),
			'later'             => array( __( 'Only what comes after the calendar', 'goboblo' ), __( 'For a box under a Goboblo calendar: leaves out the events the calendar already shows.', 'goboblo' ) ),
			'weeks'             => array( __( 'How far ahead', 'goboblo' ), '' ),
			'heading'           => array( __( 'Heading', 'goboblo' ), __( 'Optional. Leave empty if the page has its own heading.', 'goboblo' ) ),
			'intro'             => array( __( 'Short text under the heading', 'goboblo' ), '' ),
			'largeParty'        => array( __( 'Show a box for larger groups', 'goboblo' ), __( 'The button opens your table booking.', 'goboblo' ) ),
			'largePartyHeading' => array( __( 'Heading', 'goboblo' ), '', __( 'Planning something bigger?', 'goboblo' ) ),
			'largePartyText'    => array( __( 'Text', 'goboblo' ), '' ),
			'largePartyButton'  => array( __( 'Button text', 'goboblo' ), '', _x( 'Book a table', 'events box', 'goboblo' ) ),
			'look'              => array( __( 'Colors and fonts', 'goboblo' ), '' ),
			'accent'            => array( __( 'Button color', 'goboblo' ), __( 'Empty = the same color as the buttons on your site. With "Same as my Goboblo booking box": the color from there.', 'goboblo' ) ),
			'radius'            => array( __( 'Corner radius', 'goboblo' ), __( 'Empty = the radius from Goboblo.', 'goboblo' ) ),
			'event'             => array( __( 'Event', 'goboblo' ), '' ),
			// W2: the match boxes (the match blocks' own words, blocks/*-match*/index.js).
			'league'            => array( __( 'Only these leagues', 'goboblo' ), __( 'Separate with commas, for example NFL, Premier League. Empty = every league.', 'goboblo' ) ),
			'from'              => array( __( 'From date (optional)', 'goboblo' ), __( 'For example a tournament. Empty = today.', 'goboblo' ), 'YYYY-MM-DD' ),
			'to'                => array( __( 'To date (optional)', 'goboblo' ), __( 'Empty = How far ahead decides. At most 60 days.', 'goboblo' ), 'YYYY-MM-DD' ),
			'showScreen'        => array( __( 'Show screens and sound', 'goboblo' ), '' ),
			'onlyBookable'      => array( __( 'Only matches with tables to book', 'goboblo' ), '' ),
			'showEmpty'         => array( __( 'Say so when there are no matches', 'goboblo' ), __( 'Off: the box is hidden when there are no matches.', 'goboblo' ) ),
			'buttonText'        => array( __( 'Button text', 'goboblo' ), '', _x( 'Book a table for the match', 'matches box', 'goboblo' ) ),
			'countdown'         => array( __( 'Show a countdown to kickoff', 'goboblo' ), '' ),
			'match'             => array( __( 'Match', 'goboblo' ), '' ),
			// W9: the sports bar page's boxes (the blocks' own words, blocks/venue-info, menu, book-button).
			'showHours'         => array( __( 'Opening hours', 'goboblo' ), __( 'Only what you have filled in under Settings in Goboblo is shown.', 'goboblo' ) ),
			'showAddress'       => array( __( 'Address', 'goboblo' ), '' ),
			'showMap'           => array( __( 'Directions link (Google Maps)', 'goboblo' ), '' ),
			'showPhone'         => array( __( 'Phone number', 'goboblo' ), '' ),
			'level'             => array( __( 'Heading level', 'goboblo' ), '' ),
			'show'              => array( __( 'Show', 'goboblo' ), __( 'You change the dishes and prices in Goboblo, under Menu & QR.', 'goboblo' ) ),
		);
		if ( 'show' === $name && 'calendar' === $block ) {
			$w['show'] = array( _x( 'Show', 'calendar setting', 'goboblo' ), '' );
		}
		if ( 'limit' === $name && 'menu' === $block ) {
			$w['limit'] = array( __( 'How many menu sections', 'goboblo' ), __( 'Empty = all of them.', 'goboblo' ) );
		}
		if ( 'buttonText' === $name && 'book-button' === $block ) {
			$w['buttonText'] = array( __( 'Button text', 'goboblo' ), __( 'Empty = the same words as your booking box (Book a table, or Request a table).', 'goboblo' ), _x( 'Book a table', 'events box', 'goboblo' ) );
		}
		if ( 'lang' === $name ) {
			$w['lang'] = 'booking' === $block
				? array( __( 'Language', 'goboblo' ), __( 'The language the booking box opens in. The venue language is copied from Goboblo when the venue is added.', 'goboblo' ) )
				: array( __( 'Language', 'goboblo' ), __( 'Buttons, dates and the booking box that Book opens use this language. Your own event texts stay as you wrote them.', 'goboblo' ) );
			if ( 'calendar' === $block || in_array( $block, Goboblo_Render_Matches::TYPES, true ) ) {
				$w['lang'] = array( __( 'Language', 'goboblo' ), __( 'Buttons, dates and the booking box that Book opens use this language.', 'goboblo' ) );
			}
			$w9 = array(
				'venue-info'  => __( 'Day names, times and labels use this language.', 'goboblo' ),
				'menu'        => __( 'Labels and prices use this language. Your dishes stay as you wrote them.', 'goboblo' ),
				'book-button' => __( 'The button and the booking box it opens use this language.', 'goboblo' ),
			);
			if ( isset( $w9[ $block ] ) ) {
				$w['lang'] = array( __( 'Language', 'goboblo' ), $w9[ $block ] );
			}
		}
		if ( ! isset( $w[ $name ] ) ) {
			return array(
				'label'       => $name,
				'help'        => '',
				'placeholder' => '',
				'known'       => false,
			);
		}
		return array(
			'label'       => $w[ $name ][0],
			'help'        => $w[ $name ][1],
			'placeholder' => isset( $w[ $name ][2] ) ? $w[ $name ][2] : '',
			'known'       => true,
		);
	}

	/**
	 * The choices of a setting with a list (value → words), or null for a setting
	 * without one. Choices that block.json lists (enum) are exactly those, in that order.
	 *
	 * @param string $block       Block name.
	 * @param string $name        Attribute.
	 * @param array  $schema      Its schema.
	 * @param bool   $with_events Also the venues' upcoming events (only in the editor:
	 *                            they are read from Goboblo, cached).
	 * @return array|null
	 */
	public static function choices( $block, $name, array $schema, $with_events = false ) {
		if ( isset( $schema['enum'] ) && is_array( $schema['enum'] ) ) {
			$words = array(
				'posters'  => __( 'Posters', 'goboblo' ),
				'list'     => __( 'List', 'goboblo' ),
				'inherit'  => __( 'Same as my site', 'goboblo' ),
				'goboblo'  => __( 'Same as my Goboblo booking box', 'goboblo' ),
				// W9: the menu's choice, and the heading level of the menu and hours and address.
				'all'      => __( 'The whole menu', 'goboblo' ),
				'food'     => __( 'Food only', 'goboblo' ),
				'drinks'   => __( 'Drinks only', 'goboblo' ),
				'h2'       => __( 'H2: the box stands on its own', 'goboblo' ),
				'h3'       => __( 'H3: the box is under a heading of its own', 'goboblo' ),
			);
			if ( 'lang' === $name ) {
				$words = array( '' => __( 'Same as the page (automatic)', 'goboblo' ) ) + self::LANG_NAMES;
			}
			if ( 'calendar' === $block && 'show' === $name ) {
				$words = array(
					'all'     => __( 'Matches and events', 'goboblo' ),
					'matches' => _x( 'Matches', 'calendar filter', 'goboblo' ),
					'events'  => _x( 'Events', 'calendar filter', 'goboblo' ),
				);
			}
			if ( 'weeks' === $name ) {
				$words = array(
					'1' => __( '1 week', 'goboblo' ),
					'2' => __( '2 weeks', 'goboblo' ),
					'4' => __( '4 weeks', 'goboblo' ),
				);
			}
			$out = array();
			foreach ( $schema['enum'] as $value ) {
				if ( is_scalar( $value ) ) {
					$value         = (string) $value;
					$out[ $value ] = isset( $words[ $value ] ) ? $words[ $value ] : $value;
				}
			}
			return $out;
		}
		$settings = Goboblo_Settings::get();
		switch ( $name ) {
			case 'venue':
				$default = Goboblo_Settings::venue( $settings['default_venue'] );
				if ( ! $default && ! empty( $settings['venues'] ) ) {
					$default = $settings['venues'][0];
				}
				$out = array(
					/* translators: %s: venue name. */
					'' => $default ? sprintf( __( 'Default venue (%s)', 'goboblo' ), $default['name'] ) : '—',
				);
				foreach ( $settings['venues'] as $venue ) {
					$out[ $venue['key'] ] = $venue['name'];
				}
				return $out;
			case 'lang':
				// The booking box (no list in block.json): the venue's saved language, the
				// guest's own, or one of Goboblo's languages (Goboblo_Settings::LANGS).
				$default = Goboblo_Settings::venue( $settings['default_venue'] );
				$saved   = $default ? $default['widget_lang'] : 'auto';
				$own     = __( "The guest's own language", 'goboblo' );
				$out = array(
					/* translators: %s: language name, e.g. English. */
					''     => sprintf( __( 'Venue language (%s)', 'goboblo' ), isset( self::LANG_NAMES[ $saved ] ) ? self::LANG_NAMES[ $saved ] : $own ),
					'auto' => $own,
				);
				foreach ( Goboblo_Settings::LANGS as $lang ) {
					$out[ $lang ] = self::LANG_NAMES[ $lang ];
				}
				return $out;
			case 'featured':
				$out = array(
					'auto' => __( 'The next one you can book (automatic)', 'goboblo' ),
					'none' => __( 'None', 'goboblo' ),
				);
				return $with_events ? $out + self::events_choices() : $out;
			case 'event':
				$out = array( '' => __( 'Pick an event', 'goboblo' ) );
				return $with_events ? $out + self::events_choices() : $out;
			case 'match':
				// W2: automatic (the featured match, or the next match for the countdown), or one match.
				$out = array( 'auto' => 'countdown' === $block ? __( 'The next match (automatic)', 'goboblo' ) : __( 'The featured match (automatic)', 'goboblo' ) );
				return $with_events ? $out + self::match_choices() : $out;
		}
		return null;
	}

	/**
	 * The connected venues' upcoming matches (60 days): id → "Teams — kickoff" (with the
	 * venue's name first when there are several venues). The same list as the blocks'
	 * picker (Goboblo_Blocks::match_choices()). Empty when Goboblo can't be reached.
	 *
	 * @return array
	 */
	public static function match_choices() {
		$venues = Goboblo_Settings::get()['venues'];
		$out    = array();
		foreach ( $venues as $venue ) {
			foreach ( Goboblo_Blocks::match_choices( $venue['key'] ) as $choice ) {
				$out[ $choice['value'] ] = ( count( $venues ) > 1 ? $venue['name'] . ' — ' : '' ) . $choice['label'];
			}
		}
		return $out;
	}

	/**
	 * The connected venues' upcoming events: slug → "Title — when" (with the venue's
	 * name first when there are several venues). The same list as the blocks' picker
	 * (Goboblo_Blocks::rest_events()). Empty when Goboblo can't be reached.
	 *
	 * @return array
	 */
	public static function events_choices() {
		$venues = Goboblo_Settings::get()['venues'];
		$out    = array();
		foreach ( $venues as $venue ) {
			$list = Goboblo_Events::events( $venue['key'] );
			if ( ! $list['ok'] ) {
				continue;
			}
			$ctx = Goboblo_Render_Events::context( Goboblo_Events::venue( $venue['key'] ), $list );
			foreach ( $list['items'] as $item ) {
				$out[ $item['slug'] ] = ( count( $venues ) > 1 ? $venue['name'] . ' — ' : '' ) . $item['title'] . ' — ' . Goboblo_Render_Events::when( $item['lead'], $ctx );
			}
		}
		return $out;
	}

	/**
	 * The widget's settings, group by group: the controls Elementor draws. Control types
	 * are Elementor's own names (Controls_Manager::SELECT is "select" …), so this file
	 * needs no Elementor class. A control writes no CSS of its own (no "selectors"):
	 * every value goes through the renderer, which only writes --gb-* variables.
	 *
	 * @param string $block       Block name.
	 * @param bool   $with_events Also the events lists (the editor).
	 * @return array[] id, tab, label, controls (name → Elementor control args).
	 */
	public static function sections( $block, $with_events = false ) {
		$attrs  = self::attributes( $block );
		$groups = self::groups( $block );
		$placed = array();
		foreach ( $groups as $group ) {
			$placed = array_merge( $placed, $group['fields'] );
		}
		// Anything block.json has that no group lists: in the first group, so it is never missing.
		$extra = array_diff( array_keys( $attrs ), $placed );
		if ( $extra && $groups ) {
			$groups[0]['fields'] = array_merge( $groups[0]['fields'], $extra );
		}
		$out = array();
		foreach ( $groups as $group ) {
			$controls = array();
			foreach ( $group['fields'] as $name ) {
				if ( isset( $attrs[ $name ] ) ) {
					$controls[ $name ] = self::control( $block, $name, $attrs[ $name ], $with_events );
				}
			}
			if ( $controls ) {
				$out[] = array(
					'id'       => $group['id'],
					'tab'      => $group['tab'],
					'label'    => $group['label'],
					'controls' => $controls,
				);
			}
		}
		return $out;
	}

	/**
	 * One control, from the attribute's schema.
	 *
	 * @param string $block       Block name.
	 * @param string $name        Attribute.
	 * @param array  $schema      Schema from block.json.
	 * @param bool   $with_events Events lists.
	 * @return array Elementor control args.
	 */
	public static function control( $block, $name, array $schema, $with_events = false ) {
		$type    = isset( $schema['type'] ) && is_string( $schema['type'] ) ? $schema['type'] : 'string';
		$default = array_key_exists( 'default', $schema ) ? $schema['default'] : null;
		$words   = self::words( $block, $name );
		$choices = 'string' === $type ? self::choices( $block, $name, $schema, $with_events ) : null;
		$c       = array( 'label' => $words['label'] );
		if ( 'boolean' === $type ) {
			$c['type']         = 'switcher';
			$c['return_value'] = 'yes';
			$c['default']      = $default ? 'yes' : '';
		} elseif ( 'number' === $type || 'integer' === $type ) {
			$c['type']    = 'number';
			$c['default'] = $default;
			if ( 'limit' === $name ) {
				$c['min'] = 1;
				$c['max'] = Goboblo_Events::LIST_LIMIT;
			}
			if ( 'limit' === $name && 'menu' === $block ) {
				// The menu's sections: 0 (empty) = all of them.
				$c['min'] = 0;
				$c['max'] = Goboblo_Menu::MAX_CATEGORIES;
			}
		} elseif ( null !== $choices ) {
			$c['type']    = 'select';
			// The list under its label, the panel's whole width: the choice is read in full.
			$c['label_block'] = true;
			$c['options'] = $choices;
			$c['default'] = null === $default ? '' : (string) $default;
		} elseif ( 'accent' === $name ) {
			// A colour as #rrggbb: no transparency, no global or dynamic colour (they would
			// reach the renderer as CSS, which it refuses, so they would look broken).
			$c['type']    = 'color';
			$c['alpha']   = false;
			$c['global']  = array( 'active' => false );
			$c['dynamic'] = array( 'active' => false );
			// A colour of the owner's own marks the box itself with gb-ev--own-accent (the
			// renderer's goboblo_box_classes, Goboblo_Elementor::box_classes()), in the widget
			// and on the event's page, so the kit's accent steps aside for it
			// (assets/goboblo-elementor.css). The box is drawn again when the colour changes.
			$c['render_type'] = 'template';
			$c['default'] = null === $default ? '' : (string) $default;
		} elseif ( 'radius' === $name ) {
			$c['type']    = 'number';
			$c['min']     = 0;
			$c['max']     = 40;
			$c['step']    = 1;
			$c['default'] = null === $default ? '' : (string) $default;
		} else {
			$c['type']    = in_array( $name, self::TEXTAREAS, true ) ? 'textarea' : 'text';
			$c['default'] = null === $default ? '' : (string) $default;
		}
		if ( '' !== $words['help'] ) {
			$c['description'] = $words['help'];
		}
		if ( '' !== $words['placeholder'] ) {
			$c['placeholder'] = $words['placeholder'];
		}
		// The larger-groups texts only matter when the box is on (as in the block's panel).
		if ( 0 === strpos( $name, 'largeParty' ) && 'largeParty' !== $name ) {
			$c['condition'] = array( 'largeParty' => 'yes' );
		}
		return $c;
	}

	/**
	 * The widget's settings as the block's attributes: the same names and types, and
	 * the same cleaning as a block's (prepare_attributes_for_render(): an invalid value,
	 * a wrong type or a choice outside the list becomes the default; a missing one the
	 * default). Settings that aren't attributes (Elementor's own) are left out.
	 *
	 * @param string $block    Block name.
	 * @param array  $settings Elementor settings.
	 * @return array Block attributes.
	 */
	public static function to_attrs( $block, array $settings ) {
		$attrs = array();
		foreach ( self::attributes( $block ) as $name => $schema ) {
			if ( ! array_key_exists( $name, $settings ) || null === $settings[ $name ] ) {
				continue;
			}
			$type  = isset( $schema['type'] ) && is_string( $schema['type'] ) ? $schema['type'] : 'string';
			$value = $settings[ $name ];
			if ( 'boolean' === $type ) {
				$attrs[ $name ] = is_bool( $value ) ? $value : 'yes' === $value;
			} elseif ( 'number' === $type || 'integer' === $type ) {
				if ( '' === $value ) {
					continue;
				}
				$attrs[ $name ] = is_numeric( $value ) ? 0 + $value : $value;
			} elseif ( is_scalar( $value ) && ! is_bool( $value ) ) {
				$value          = (string) $value;
				$attrs[ $name ] = in_array( $name, self::TEXTS, true ) ? html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : $value;
			} else {
				$attrs[ $name ] = $value; // Not a string: refused below, so the default.
			}
		}
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'goboblo/' . $block );
		if ( $type ) {
			return $type->prepare_attributes_for_render( $attrs );
		}
		// Not registered (never on a working site): the defaults for what is missing.
		$json = self::block_json( $block );
		foreach ( isset( $json['attributes'] ) && is_array( $json['attributes'] ) ? $json['attributes'] : array() as $name => $schema ) {
			if ( ! array_key_exists( $name, $attrs ) && isset( $schema['default'] ) ) {
				$attrs[ $name ] = $schema['default'];
			}
		}
		return $attrs;
	}

	/**
	 * What Elementor saves as the page's plain content (post_content) for a widget:
	 * the same box as a shortcode, as Elementor advises for widgets that show a
	 * shortcode's content. Search, excerpts and SEO plugins read it, and the page keeps
	 * its box if Elementor is switched off. Never the box's HTML (that would be stale
	 * event data in the database).
	 *
	 * Values are written so the shortcode reads back exactly what was set: the free
	 * texts with & < > " ' [ ] as entities (the shortcode decodes them), the other
	 * values only when they are plain words (anything else is invalid for the
	 * renderer anyway, so leaving it out gives the same box).
	 *
	 * @param string $block Block name.
	 * @param array  $attrs Block attributes (to_attrs()).
	 * @return string
	 */
	public static function plain( $block, array $attrs ) {
		$out = '[goboblo type="' . sanitize_key( $block ) . '"';
		foreach ( self::attributes( $block ) as $name => $schema ) {
			if ( ! array_key_exists( $name, $attrs ) ) {
				continue;
			}
			$value = $attrs[ $name ];
			if ( is_bool( $value ) ) {
				$value = $value ? 'yes' : 'no';
			} elseif ( ! is_scalar( $value ) ) {
				continue;
			}
			$value = (string) $value;
			if ( '' === $value ) {
				continue;
			}
			if ( in_array( $name, self::TEXTS, true ) ) {
				$value = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), htmlspecialchars( $value, ENT_QUOTES, 'UTF-8', true ) );
			} elseif ( ! preg_match( '/^[A-Za-z0-9#._-]+$/', $value ) ) {
				continue;
			}
			$out .= ' ' . ( isset( self::SHORTCODE_NAMES[ $name ] ) ? self::SHORTCODE_NAMES[ $name ] : $name ) . '="' . $value . '"';
		}
		return $out . ']';
	}
}
