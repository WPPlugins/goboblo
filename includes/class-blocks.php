<?php
/**
 * Blocks (SPEC 3 §7.1): goboblo/booking, goboblo/events and goboblo/event, the calendar of
 * matches and events goboblo/calendar (v2), the match blocks goboblo/next-match,
 * goboblo/featured-match and goboblo/countdown (W2), and the sports bar page's goboblo/venue-info,
 * goboblo/menu and goboblo/book-button (W9). The old matches list goboblo/matches is still known, so a
 * saved one draws the calendar (register_old_matches()).
 * Source in blocks/, built files in build/ (committed, so the plugin works without
 * a build step).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Block registration.
 */
class Goboblo_Blocks {

	const BLOCKS = array( 'booking', 'events', 'event', 'calendar', 'next-match', 'featured-match', 'countdown', 'venue-info', 'menu', 'book-button' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'block_categories_all', array( __CLASS__, 'category' ), 10, 1 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
	}

	/**
	 * Registers the blocks from build/, each drawn by render().
	 */
	public static function register() {
		foreach ( self::BLOCKS as $block ) {
			register_block_type( GOBOBLO_DIR . 'build/' . $block, array( 'render_callback' => array( __CLASS__, 'render' ) ) );
		}
		self::register_old_matches();
	}

	/**
	 * A block's HTML (its render_callback): the shared renderer's, the same as the shortcode's and the
	 * Elementor widget's. Every part is escaped where the renderer builds it; WordPress prints what this
	 * returns, as for any dynamic block.
	 *
	 * @param mixed  $attributes Block attributes.
	 * @param string $content    Inner content (none).
	 * @param mixed  $block      The block (WP_Block).
	 * @return string
	 */
	public static function render( $attributes, $content = '', $block = null ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$name       = is_object( $block ) && isset( $block->name ) && is_string( $block->name ) ? $block->name : '';
		if ( 'goboblo/booking' === $name ) {
			$extra = array( 'class' => 'goboblo goboblo-booking' );
			if ( isset( $attributes['align'] ) && in_array( $attributes['align'], array( 'left', 'center', 'right' ), true ) ) {
				// The box is at most 480 px wide; giving the block the same width lets the
				// theme's left/center/right rules place it.
				$extra['style'] = 'width:100%;max-width:480px;';
			}
			return Goboblo_Render::render_booking(
				array(
					'venue'              => isset( $attributes['venue'] ) ? $attributes['venue'] : '',
					'lang'               => isset( $attributes['lang'] ) ? $attributes['lang'] : '',
					'campaign'           => isset( $attributes['campaign'] ) ? $attributes['campaign'] : '',
					'wrapper_attributes' => get_block_wrapper_attributes( $extra ),
				)
			);
		}
		$type = 0 === strpos( $name, 'goboblo/' ) ? substr( $name, 8 ) : '';
		if ( ! in_array( $type, self::BLOCKS, true ) ) {
			return '';
		}
		$method = 'render_' . str_replace( '-', '_', $type );
		return (string) call_user_func( array( 'Goboblo_Render', $method ), array_merge( $attributes, array( 'block' => true ) ) );
	}

	/**
	 * The old matches list (W2's goboblo/matches; v2 replaced it with the calendar, B-142): not in the
	 * inserter, and a saved one draws the calendar with only matches and its settings moved over
	 * (Goboblo_Render::render_matches()). Its editor (in the calendar's editor script) turns it into a
	 * calendar block when the page is opened. The attributes are the old block's, so a saved value is
	 * read as it was written.
	 */
	public static function register_old_matches() {
		$s = array( 'type' => 'string' );
		$b = array( 'type' => 'boolean' );
		$n = array( 'type' => 'number' );
		register_block_type(
			'goboblo/matches',
			array(
				'api_version'     => 3,
				'title'           => 'Goboblo calendar',
				'category'        => 'goboblo',
				'supports'        => array(
					'inserter' => false,
					'html'     => false,
					'align'    => array( 'wide', 'full' ),
				),
				'attributes'      => array(
					'venue'        => $s + array( 'default' => '' ),
					'layout'       => $s + array( 'default' => 'cards' ),
					'limit'        => $n + array( 'default' => 5 ),
					'league'       => $s + array( 'default' => '' ),
					'days'         => $n + array( 'default' => 7 ),
					'from'         => $s + array( 'default' => '' ),
					'to'           => $s + array( 'default' => '' ),
					'showScreen'   => $b + array( 'default' => true ),
					'showLeague'   => $b + array( 'default' => true ),
					'onlyBookable' => $b + array( 'default' => false ),
					'buttonText'   => $s + array( 'default' => '' ),
					'showEmpty'    => $b + array( 'default' => false ),
					'look'         => $s + array( 'default' => 'inherit' ),
					'accent'       => $s + array( 'default' => '' ),
					'radius'       => $s + array( 'default' => '' ),
					'lang'         => $s + array( 'default' => '' ),
				),
				'render_callback' => function ( $attributes ) {
					return Goboblo_Render::render_matches( array_merge( is_array( $attributes ) ? $attributes : array(), array( 'block' => true ) ) );
				},
			)
		);
	}

	/**
	 * The "Goboblo" block category.
	 *
	 * @param array $categories Categories.
	 * @return array
	 */
	public static function category( $categories ) {
		foreach ( $categories as $category ) {
			if ( isset( $category['slug'] ) && 'goboblo' === $category['slug'] ) {
				return $categories;
			}
		}
		$categories[] = array(
			'slug'  => 'goboblo',
			'title' => 'Goboblo',
			'icon'  => null,
		);
		return $categories;
	}

	/**
	 * Gives the editor the saved venues (public keys and names only), so the
	 * blocks can offer them in a list.
	 */
	public static function editor_data() {
		$settings = Goboblo_Settings::get();
		$venues   = array();
		foreach ( $settings['venues'] as $venue ) {
			$venues[] = array(
				'key'        => $venue['key'],
				'name'       => $venue['name'],
				'widgetLang' => $venue['widget_lang'],
			);
		}
		$data = array(
			'venues'       => $venues,
			'defaultVenue' => $settings['default_venue'],
			'settingsUrl'  => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=goboblo' ) : '',
		);
		$script = 'window.gobobloEditor = ' . wp_json_encode( $data ) . ';';
		// Once, before the first block script; the blocks read it when they draw.
		foreach ( self::BLOCKS as $block ) {
			$handle = generate_block_asset_handle( 'goboblo/' . $block, 'editorScript' );
			if ( wp_script_is( $handle, 'registered' ) ) {
				wp_add_inline_script( $handle, $script, 'before' );
				break;
			}
		}
	}

	/**
	 * Editor-only route: the upcoming events of a connected venue, for the block
	 * pickers. Same public data as the events page; only for people who can edit.
	 */
	public static function rest() {
		register_rest_route(
			'goboblo/v1',
			'/events',
			array(
				'methods'             => 'GET',
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'venue' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => array( __CLASS__, 'rest_events' ),
			)
		);
		register_rest_route(
			'goboblo/v1',
			'/matches',
			array(
				'methods'             => 'GET',
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'venue' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => array( __CLASS__, 'rest_matches' ),
			)
		);
	}

	/**
	 * GET /goboblo/v1/matches?venue=KEY → [ { value: id, label: "Teams — kickoff" } ]: the
	 * venue's matches of the next 60 days, for the featured match's and the countdown's
	 * pickers. Same public data as the match boxes; only for people who can edit.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public static function rest_matches( $request ) {
		$venue = Goboblo_Render::resolve_venue( $request->get_param( 'venue' ) );
		if ( is_wp_error( $venue ) ) {
			return array();
		}
		return self::match_choices( $venue['key'] );
	}

	/**
	 * A venue's upcoming matches as choices: id → "Teams — kickoff" (the venue's own
	 * language and time zone). Empty when Goboblo can't be reached or shows no matches.
	 *
	 * @param string $key Venue key.
	 * @return array[] [ { value, label } ].
	 */
	public static function match_choices( $key ) {
		$list = Goboblo_Matches::matches( $key, array( 'days' => Goboblo_Matches::MAX_DAYS ) );
		if ( ! $list['ok'] || $list['closed'] ) {
			return array();
		}
		$ctx = Goboblo_Render_Events::context( Goboblo_Events::venue( $key ), $list );
		$out = array();
		foreach ( $list['items'] as $item ) {
			$out[] = array(
				'value' => $item['id'],
				'label' => ( '' === $item['home'] ? $item['title'] : $item['home'] . ' – ' . $item['away'] ) . ' — ' . Goboblo_Render_Matches::when( $item, $ctx ),
			);
		}
		return $out;
	}

	/**
	 * GET /goboblo/v1/events?venue=KEY → [ { value: slug, label: "Title — date" } ].
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public static function rest_events( $request ) {
		$venue = Goboblo_Render::resolve_venue( $request->get_param( 'venue' ) );
		if ( is_wp_error( $venue ) ) {
			return array();
		}
		$list = Goboblo_Events::events( $venue['key'] );
		if ( ! $list['ok'] ) {
			return array();
		}
		$ctx = Goboblo_Render_Events::context( Goboblo_Events::venue( $venue['key'] ), $list );
		$out = array();
		foreach ( $list['items'] as $item ) {
			$out[] = array(
				'value' => $item['slug'],
				'label' => $item['title'] . ' — ' . Goboblo_Render_Events::when( $item['lead'], $ctx ),
			);
		}
		return $out;
	}
}
