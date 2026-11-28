<?php
/**
 * Elementor (SPEC 3 §7.3). Loaded by goboblo.php only once Elementor has loaded, and
 * only for Elementor 3.20 or newer (MIN_VERSION). Without Elementor none of this runs,
 * and the plugin's HTML is byte for byte what it was.
 *
 * - Widgets in the category "Goboblo", one per block (WIDGETS, the match blocks of W2
 *   included). Their settings are the blocks' attributes, read from block.json
 *   (class-elementor-fields.php), and render() calls the same renderer as the block
 *   and the shortcode with the same arguments, so the guest gets the same box. The
 *   editor's preview is that server render too.
 * - Event pages and SEO: Elementor keeps a page in post meta (_elementor_data), not in
 *   post_content, so the events boxes of an Elementor page are read from there
 *   (goboblo_page_boxes), Elementor pages are among the pages looked at
 *   (goboblo_box_pages), and the found events page is forgotten when Elementor saves.
 *   On an event page whose events page is built with Elementor, Elementor draws the
 *   event instead of the events page's layout (elementor/frontend/builder_content_data).
 * - CSS in <head> on Elementor pages with an events box, as for blocks.
 * - The editor's preview speaks the page's language, not the editor's (W6).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Elementor support.
 */
class Goboblo_Elementor {

	/** The oldest Elementor the widgets are made for (SPEC 3 §3). */
	const MIN_VERSION = '3.20.0';

	/**
	 * The look inside Elementor (assets/goboblo-elementor.css): with "Same as my site" the
	 * box takes the kit's global colours and fonts. Loaded only with an events widget.
	 */
	const KIT_STYLE_HANDLE = 'goboblo-elementor';

	/** The widgets' category in Elementor's panel. */
	const CATEGORY = 'goboblo';

	/** One widget per block: block → widget class (elementor/widgets/class-widget-<block>.php). */
	const WIDGETS = array(
		'booking'        => 'Goboblo_Elementor_Booking',
		'events'         => 'Goboblo_Elementor_Events',
		'event'          => 'Goboblo_Elementor_Event',
		// v2: the calendar of matches and events (and W2's matches list, drawn as the calendar, not in the panel).
		'calendar'       => 'Goboblo_Elementor_Calendar',
		'matches'        => 'Goboblo_Elementor_Matches',
		// W2: the match boxes.
		'next-match'     => 'Goboblo_Elementor_Next_Match',
		'featured-match' => 'Goboblo_Elementor_Featured_Match',
		'countdown'      => 'Goboblo_Elementor_Countdown',
		// W9: the sports bar page's boxes.
		'venue-info'     => 'Goboblo_Elementor_Venue_Info',
		'menu'           => 'Goboblo_Elementor_Menu',
		'book-button'    => 'Goboblo_Elementor_Book_Button',
	);

	/** Elementor's own widgets whose text may hold a [goboblo] shortcode: widget → setting. */
	const SHORTCODE_WIDGETS = array(
		'shortcode'   => 'shortcode',
		'text-editor' => 'editor',
	);

	/** Post meta where Elementor keeps a page, and the meta that says it is built with Elementor. */
	const DATA_META = '_elementor_data';
	const MODE_META = '_elementor_edit_mode';

	/**
	 * Did load() set everything up? (For the tests.)
	 *
	 * @var bool
	 */
	public static $loaded = false;

	/**
	 * How many widgets are drawing right now (render()).
	 *
	 * @var int
	 */
	private static $drawing = 0;

	/**
	 * Is this Elementor new enough?
	 *
	 * @param string $version Elementor's version ('' = unknown).
	 * @return bool
	 */
	public static function supported( $version ) {
		return is_string( $version ) && '' !== $version && version_compare( $version, self::MIN_VERSION, '>=' );
	}

	/**
	 * Hooks. Called once Elementor has loaded (goboblo.php).
	 */
	public static function load() {
		if ( self::$loaded || ! self::supported( defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '' ) ) {
			return;
		}
		self::$loaded = true;
		require_once __DIR__ . '/class-elementor-fields.php';

		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'widgets' ) );

		// Event pages and SEO.
		add_filter( 'goboblo_page_boxes', array( __CLASS__, 'page_boxes' ), 10, 2 );
		add_filter( 'goboblo_box_pages', array( __CLASS__, 'box_pages' ) );
		add_filter( 'elementor/frontend/builder_content_data', array( __CLASS__, 'event_page_data' ), 10, 2 );
		add_action( 'elementor/document/after_save', array( __CLASS__, 'forget' ) );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'meta_changed' ), 10, 3 );
		}

		// CSS in <head>, and the preview's language.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'early' ), 11 );
		add_action( 'init', array( __CLASS__, 'register_kit_style' ), 11 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'kit_style' ), 12 );
		add_filter( 'goboblo_preview_post', array( __CLASS__, 'preview_post' ) );

		// Classes for the look inside Elementor: on the boxes Elementor shows, and on <body> of an event's page.
		add_filter( 'goboblo_box_classes', array( __CLASS__, 'box_classes' ), 10, 3 );

		// W9: a section or container marked gb-if-content is drawn only when a Goboblo widget in it drew something.
		add_filter( 'elementor/frontend/section/should_render', array( 'Goboblo_Lyktan', 'elementor_should_render' ), 10, 2 );
		add_filter( 'elementor/frontend/container/should_render', array( 'Goboblo_Lyktan', 'elementor_should_render' ), 10, 2 );
		// …and such a page is printed without Elementor's element cache (3.24+), so the rule sees this request's widgets.
		add_filter( 'elementor/frontend/builder_content_data', array( 'Goboblo_Lyktan', 'elementor_no_cache' ), 5, 2 );
		// …and a heading or text written for what the venue offered is not drawn when that has changed (M1).
		add_filter( 'elementor/frontend/widget/should_render', array( 'Goboblo_Lyktan', 'elementor_widget_should_render' ), 10, 2 );
		// …and the reserve heading is drawn only when the big heading next to it is not (M2), decided before the section's widgets.
		add_action( 'elementor/frontend/before_render', array( 'Goboblo_Lyktan', 'elementor_before_render' ) );
		// …and the big heading is h2 where the theme's title stays the page's h1 (one h1 on the page).
		add_filter( 'elementor/widget/render_content', array( 'Goboblo_Lyktan', 'elementor_heading' ), 10, 2 );
		add_filter( 'body_class', array( __CLASS__, 'body_classes' ) );
	}

	/*
	 * ── The widgets ────────────────────────────────────────────────────────────
	 */

	/**
	 * The category "Goboblo".
	 *
	 * @param object $elements_manager Elementor's elements manager.
	 */
	public static function category( $elements_manager ) {
		$elements_manager->add_category(
			self::CATEGORY,
			array(
				'title' => 'Goboblo',
				'icon'  => 'eicon-calendar',
			)
		);
	}

	/**
	 * Registers one widget per block.
	 *
	 * @param object $widgets_manager Elementor's widgets manager.
	 */
	public static function widgets( $widgets_manager ) {
		require_once __DIR__ . '/class-widget.php';
		foreach ( self::WIDGETS as $block => $class ) {
			require_once __DIR__ . '/widgets/class-widget-' . $block . '.php';
			$widgets_manager->register( new $class() );
		}
	}

	/**
	 * A widget's HTML: the block's attributes (from the widget's settings, cleaned as a
	 * block's) to the shared renderer, the same call the block and the shortcode make.
	 * Like the shortcode, no block wrapper (WordPress adds "wp-block-goboblo-…" and the
	 * block's width class only to blocks).
	 *
	 * @param string $block    Block name.
	 * @param array  $settings The widget's settings.
	 * @return string HTML (escaped by the renderer).
	 */
	public static function render( $block, array $settings ) {
		$attrs = Goboblo_Elementor_Fields::to_attrs( $block, $settings );
		// While a widget draws, its boxes get Elementor's classes (box_classes()).
		++self::$drawing;
		try {
			switch ( $block ) {
				case 'booking':
					return Goboblo_Render::render_booking(
						array(
							'venue'    => isset( $attrs['venue'] ) ? $attrs['venue'] : '',
							'lang'     => isset( $attrs['lang'] ) ? $attrs['lang'] : '',
							'campaign' => isset( $attrs['campaign'] ) ? $attrs['campaign'] : '',
						)
					);
				case 'events':
					return Goboblo_Render::render_events( $attrs );
				case 'event':
					// Never the event page's own content: only the plugin sets that.
					$attrs['page'] = false;
					return Goboblo_Render::render_event( $attrs );
				case 'calendar':
					return Goboblo_Render::render_calendar( $attrs );
				case 'matches':
					// The old matches list (W2's widget, saved on a page): no block.json any more, so its
					// settings go as they are to the old list's mapping (Goboblo_Calendar::from_matches()).
					return Goboblo_Render::render_matches( $settings );
				case 'next-match':
					return Goboblo_Render::render_next_match( $attrs );
				case 'featured-match':
					return Goboblo_Render::render_featured_match( $attrs );
				case 'countdown':
					return Goboblo_Render::render_countdown( $attrs );
				case 'venue-info':
					return Goboblo_Render::render_venue_info( $attrs );
				case 'menu':
					return Goboblo_Render::render_menu( $attrs );
				case 'book-button':
					return Goboblo_Render::render_book_button( $attrs );
			}
		} finally {
			--self::$drawing;
		}
		return '';
	}

	/*
	 * ── Classes for the look inside Elementor (assets/goboblo-elementor.css) ───
	 */

	/**
	 * Elementor's "Disable Default Fonts" and "Disable Default Colors" (Settings): when on,
	 * Elementor leaves fonts or colours to the theme, and so does the box. Classes:
	 * gb-el-theme-fonts, gb-el-theme-colors. Elementor's own test (Kits Manager, 3.20 and 4.4).
	 *
	 * @return string[]
	 */
	public static function theme_classes() {
		$kits = class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->kits_manager ) ? \Elementor\Plugin::$instance->kits_manager : null;
		$out  = array();
		if ( is_object( $kits ) && method_exists( $kits, 'is_custom_typography_enabled' ) && ! $kits->is_custom_typography_enabled() ) {
			$out[] = 'gb-el-theme-fonts';
		}
		if ( is_object( $kits ) && method_exists( $kits, 'is_custom_colors_enabled' ) && ! $kits->is_custom_colors_enabled() ) {
			$out[] = 'gb-el-theme-colors';
		}
		return $out;
	}

	/**
	 * Is this the page of one event whose events page is built with Elementor?
	 *
	 * @return bool
	 */
	public static function on_event_page() {
		$state = Goboblo_Seo::current();
		return $state && ! empty( $state['host'] ) && self::built( (int) $state['host'] );
	}

	/**
	 * The classes of a box Elementor shows (goboblo_box_classes): a box drawn by a widget,
	 * and the box of an event's page whose events page is built with Elementor. Any other
	 * box (a block, a shortcode, an event page of a block page) gets nothing, so its HTML
	 * is what it was.
	 * - gb-ev--own-accent: the owner chose a button colour (it goes before the kit's);
	 * - gb-el-theme-fonts / gb-el-theme-colors: see theme_classes().
	 * The box carries them in Elementor's editor too, where Elementor draws the widget's
	 * wrapper itself (only render_content() comes from the server).
	 *
	 * @param mixed  $classes Extra classes.
	 * @param mixed  $args    The box's arguments.
	 * @param string $class   The box's own classes.
	 * @return mixed
	 */
	public static function box_classes( $classes, $args = array(), $class = '' ) {
		$page = (bool) preg_match( '/(?:^| )gb-ev--page(?: |$)/', (string) $class ) && self::on_event_page();
		if ( ( 0 === self::$drawing && ! $page ) || ! is_array( $classes ) ) {
			return $classes;
		}
		if ( is_array( $args ) && isset( $args['accent'] ) && is_string( $args['accent'] ) && '' !== $args['accent'] ) {
			$classes[] = 'gb-ev--own-accent';
		}
		return array_merge( $classes, self::theme_classes() );
	}

	/**
	 * The page of one event whose events page is built with Elementor: the same classes on
	 * <body> (gb-el-theme-fonts, gb-el-theme-colors).
	 *
	 * @param mixed $classes Body classes.
	 * @return mixed
	 */
	public static function body_classes( $classes ) {
		return is_array( $classes ) && self::on_event_page() ? array_merge( $classes, self::theme_classes() ) : $classes;
	}

	/**
	 * Is an editor (someone who may edit) in Elementor's editor or its preview? Then the
	 * settings list the upcoming events to pick from (read from Goboblo, cached).
	 *
	 * @return bool
	 */
	public static function in_editor() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, nothing is changed: is this Elementor's preview frame (for someone who can edit).
		return current_user_can( 'edit_posts' ) && ( is_admin() || isset( $_GET['elementor-preview'] ) );
	}

	/*
	 * ── Event pages and SEO ────────────────────────────────────────────────────
	 */

	/**
	 * Is the page built with Elementor? (Elementor's own test: its edit mode is set.)
	 *
	 * @param int $post_id Page id.
	 * @return bool
	 */
	public static function built( $post_id ) {
		return (bool) get_post_meta( (int) $post_id, self::MODE_META, true );
	}

	/**
	 * The page's elements as Elementor keeps them.
	 *
	 * @param int $post_id Page id.
	 * @return array
	 */
	public static function data( $post_id ) {
		$raw = get_post_meta( (int) $post_id, self::DATA_META, true );
		if ( is_string( $raw ) && '' !== $raw ) {
			$raw = json_decode( $raw, true );
		}
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Every widget in the elements, in the page's order (sections, columns, containers
	 * and inner sections are walked).
	 *
	 * @param array $elements Elements.
	 * @return array[] array( widget type, settings ).
	 */
	public static function widgets_in( array $elements ) {
		$out = array();
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( isset( $el['elType'], $el['widgetType'] ) && 'widget' === $el['elType'] && is_string( $el['widgetType'] ) ) {
				$out[] = array( $el['widgetType'], isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array() );
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$out = array_merge( $out, self::widgets_in( $el['elements'] ) );
			}
		}
		return $out;
	}

	/**
	 * The events boxes on an Elementor page (goboblo_page_boxes): our events widgets, and
	 * `[goboblo type="events" …]` in Elementor's shortcode and text widgets, in the page's
	 * order. Pages not built with Elementor are read as before (null).
	 *
	 * @param array|null $boxes Null, or what another filter found.
	 * @param WP_Post    $post  The page.
	 * @return array|null
	 */
	public static function page_boxes( $boxes, $post ) {
		if ( null !== $boxes || ! $post instanceof WP_Post || ! self::built( $post->ID ) ) {
			return $boxes;
		}
		$out = array();
		foreach ( self::widgets_in( self::data( $post->ID ) ) as $widget ) {
			list( $type, $settings ) = $widget;
			if ( 'goboblo-events' === $type ) {
				$out[] = Goboblo_Elementor_Fields::to_attrs( 'events', $settings );
			} elseif ( isset( self::SHORTCODE_WIDGETS[ $type ] ) && isset( $settings[ self::SHORTCODE_WIDGETS[ $type ] ] ) && is_string( $settings[ self::SHORTCODE_WIDGETS[ $type ] ] ) ) {
				$out = array_merge( $out, Goboblo_Events::events_shortcodes( $settings[ self::SHORTCODE_WIDGETS[ $type ] ] ) );
			}
		}
		return $out;
	}

	/**
	 * Elementor pages are among the pages that may hold an events box (goboblo_box_pages):
	 * published pages whose Elementor data mentions Goboblo, merged with the pages found in
	 * post_content, in menu order, at most 50. Each is then checked by boxes_on().
	 *
	 * @param mixed $ids Page ids found in post_content.
	 * @return mixed
	 */
	public static function box_pages( $ids ) {
		global $wpdb;
		$ids = array_map( 'intval', (array) $ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin page and the cached events_page() only.
		$more = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = 'page' AND p.post_status = 'publish' AND m.meta_value LIKE %s",
				self::DATA_META,
				'%' . $wpdb->esc_like( 'goboblo' ) . '%'
			)
		);
		$all = array_values( array_unique( array_merge( $ids, array_map( 'intval', (array) $more ) ) ) );
		if ( count( $all ) === count( $ids ) ) {
			return $ids;
		}
		// Menu order, then id: the order of the pages found in post_content.
		$order = array();
		foreach ( $all as $id ) {
			$post         = get_post( $id );
			$order[ $id ] = $post ? (int) $post->menu_order : 0;
		}
		usort(
			$all,
			function ( $a, $b ) use ( $order ) {
				return $order[ $a ] === $order[ $b ] ? $a - $b : $order[ $a ] - $order[ $b ];
			}
		);
		return array_slice( $all, 0, 50 );
	}

	/**
	 * On an event page the events page is the host, and its content becomes the event
	 * (Goboblo_Seo::the_content()). Elementor would draw the events page's own layout
	 * there instead: for the host, during an event page, it gets nothing to draw, so the
	 * page's content is the event.
	 *
	 * @param mixed $data    Elementor's elements.
	 * @param int   $post_id The document being drawn.
	 * @return mixed
	 */
	public static function event_page_data( $data, $post_id = 0 ) {
		$state = Goboblo_Seo::current();
		return $state && (int) $post_id === (int) $state['host'] ? array() : $data;
	}

	/**
	 * Forgets the found events page (Elementor saved a page).
	 */
	public static function forget() {
		Goboblo_Events::forget_page();
	}

	/**
	 * Elementor's data of a page changed (saved, imported, restored): the found events
	 * page is forgotten.
	 *
	 * @param mixed  $meta_ids  Meta ids.
	 * @param int    $object_id Post id.
	 * @param string $meta_key  Meta key.
	 */
	public static function meta_changed( $meta_ids, $object_id, $meta_key ) {
		if ( self::DATA_META === $meta_key || self::MODE_META === $meta_key ) {
			Goboblo_Events::forget_page();
		}
	}

	/*
	 * ── CSS and the preview ────────────────────────────────────────────────────
	 */

	/**
	 * An Elementor page: the events CSS in <head> (no jump while the page loads) when
	 * Elementor's data has an events box, as Goboblo_Assets::early() does for blocks and
	 * shortcodes. Runs after it (priority 11): what Elementor shows decides, not the
	 * page's post_content (Goboblo_Assets::early() read that, and it may be stale). A box
	 * drawn later anyway (a text widget in a sidebar) still adds the CSS itself. Elementor's
	 * own preview frame is left alone: Elementor loads every widget's CSS there, so a widget
	 * the owner drags in is laid out at once (Elementor 3.20 does it before this runs).
	 */
	public static function early() {
		if ( null !== Goboblo_Seo::current() || ! is_singular() || self::previewing() ) {
			return;
		}
		$post = get_post();
		if ( ! $post || ! self::built( $post->ID ) ) {
			return;
		}
		$events  = false;
		$matches = false;
		foreach ( self::widgets_in( self::data( $post->ID ) ) as $widget ) {
			list( $type, $settings ) = $widget;
			$text = isset( self::SHORTCODE_WIDGETS[ $type ], $settings[ self::SHORTCODE_WIDGETS[ $type ] ] ) && is_string( $settings[ self::SHORTCODE_WIDGETS[ $type ] ] ) ? $settings[ self::SHORTCODE_WIDGETS[ $type ] ] : '';
			if ( 'goboblo-events' === $type || 'goboblo-event' === $type || ( '' !== $text && preg_match( '/\[goboblo\s[^\]]*type\s*=\s*["\']?event/i', $text ) ) ) {
				$events = true;
			}
			// W9: hours and address, the menu and the table button use the events boxes' CSS.
			if ( in_array( $type, array( 'goboblo-venue-info', 'goboblo-menu', 'goboblo-book-button' ), true ) || ( '' !== $text && preg_match( Goboblo_Assets::VENUE_SHORTCODE_RE, $text ) ) ) {
				$events = true;
			}
			// W2: a match box (widget, or its shortcode in a text) brings the match CSS too.
			if ( in_array( 0 === strpos( $type, 'goboblo-' ) ? substr( $type, 8 ) : '', Goboblo_Render_Matches::TYPES, true ) || ( '' !== $text && preg_match( Goboblo_Assets::MATCH_SHORTCODE_RE, $text ) ) ) {
				$matches = true;
			}
			// v2: the calendar (and the old matches widget, drawn as the calendar) brings its CSS too.
			if ( in_array( $type, array( 'goboblo-calendar', 'goboblo-matches' ), true ) ) {
				$matches = true;
				wp_enqueue_style( Goboblo_Assets::CALENDAR_HANDLE );
			}
		}
		if ( $matches ) {
			Goboblo_Assets::enqueue_matches();
		}
		if ( $events ) {
			Goboblo_Assets::enqueue_events();
		}
		if ( $events || $matches ) {
			return;
		}
		wp_dequeue_style( Goboblo_Assets::STYLE_HANDLE );
		wp_dequeue_style( Goboblo_Assets::MATCHES_HANDLE );
		wp_dequeue_script( Goboblo_Assets::EMBED_HANDLE );
	}

	/**
	 * Registers the look inside Elementor (after the events CSS, which it follows).
	 */
	public static function register_kit_style() {
		wp_register_style( self::KIT_STYLE_HANDLE, GOBOBLO_URL . 'assets/goboblo-elementor.css', array( Goboblo_Assets::STYLE_HANDLE ), GOBOBLO_VERSION );
	}

	/**
	 * The look inside Elementor in <head>, next to the events CSS: on an Elementor page
	 * with an events box, and on the page of one event when the events page is built
	 * with Elementor. (A widget drawn later adds it itself: get_style_depends().)
	 */
	public static function kit_style() {
		if ( ! wp_style_is( Goboblo_Assets::STYLE_HANDLE, 'enqueued' ) || ! is_singular() ) {
			return;
		}
		$state = Goboblo_Seo::current();
		$id    = $state ? (int) $state['host'] : get_queried_object_id();
		if ( $id && self::built( $id ) ) {
			wp_enqueue_style( self::KIT_STYLE_HANDLE );
		}
	}

	/**
	 * Is this Elementor's preview frame (the page inside the editor)?
	 *
	 * @return bool
	 */
	public static function previewing() {
		$elementor = class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
		return $elementor && isset( $elementor->preview ) && is_object( $elementor->preview ) && method_exists( $elementor->preview, 'is_preview_mode' ) && $elementor->preview->is_preview_mode();
	}

	/**
	 * Elementor's editor draws a widget's preview in an admin AJAX request, where
	 * WordPress uses the editor's own language. The box should speak the page's, as for
	 * the guest (W6): the post being edited is the preview's page.
	 *
	 * @param mixed $post_id 0, or what another filter said.
	 * @return mixed
	 */
	public static function preview_post( $post_id ) {
		if ( ! wp_doing_ajax() || ! isset( $_REQUEST['_nonce'], $_REQUEST['action'], $_REQUEST['editor_post_id'] ) ) {
			return $post_id;
		}
		// Elementor's own AJAX request, with its own nonce (Elementor's ajax module: field _nonce, action
		// elementor_ajax), by someone who may edit that post.
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_nonce'] ) ), 'elementor_ajax' ) || 'elementor_ajax' !== sanitize_key( wp_unslash( $_REQUEST['action'] ) ) ) {
			return $post_id;
		}
		$editing = absint( wp_unslash( $_REQUEST['editor_post_id'] ) );
		return $editing > 0 && current_user_can( 'edit_post', $editing ) ? $editing : $post_id;
	}
}
