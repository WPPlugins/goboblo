<?php
/**
 * The sports bar page (W9, BRIEF-WP-LYKTAN-1113): the Goboblo website's Lyktan theme as a page the
 * owner adds herself, in the block editor (the pattern "Sports bar (Lyktan)") or in Elementor (a
 * template in Elementor's library, added with a button on the plugin's page). Johan: "De borde vara
 * ett tema i WordPress eller för sportbarer?", "bara synts grejer som de verkligen har".
 *
 * What lives here:
 *
 * 1. THE RULE FOR WHAT IS SHOWN. A section marked with the class `gb-if-content` (a group or cover in
 *    the block editor, a section or container in Elementor) is drawn only when one of the Goboblo
 *    boxes inside it drew something for the guest. A section without data draws nothing at all: no
 *    heading over an empty space. An events box counts only when the venue has events (its "No
 *    events right now" text is not content). The boxes decide themselves what they have: matches
 *    only with Gameday (the API's list is empty without it), the menu only with `features.menu`,
 *    the table buttons only with `features.booking`, hours and address only with the fields the
 *    venue has. A section whose boxes can't be told (no Goboblo box in it, or a box this rule never
 *    saw) is drawn as WordPress draws it: the rule only ever hides a section whose every box drew
 *    nothing.
 * 2. THE DEFAULT PHOTOS (no beer, no alcohol, Johan 2026-11-13), the same as the Goboblo website's
 *    Lyktan theme: football for Europe, American football for the USA. Shipped as webp in two sizes
 *    (assets/lyktan/); a photo of ours gets a srcset on the page. The owner changes a photo with
 *    WordPress' own media picker (Replace) or Elementor's. Each photo has a tip, shown only in the
 *    editor: what kind of photo fits, and in which format.
 * 3. THE COLOURS of "Goboblo colors": the venue's accent from Goboblo (content/venue `theme`), a loud
 *    colour tamed (Goboblo_Palette, the website's palett.ts), light or dark as the venue's theme. In
 *    the block editor a block style of the page's group ("Goboblo colors"; the theme's own style
 *    gives the site's colours), in Elementor the class gb-ly--goboblo on the sections.
 * 4. THE TEXTS: suggestions the owner writes over (Rubriken och texten är förslag som krögaren skriver
 *    om), in the site's language, with American words for a venue in the USA. Nothing made up about
 *    the venue: its name comes from Goboblo, everything else is the owner's own data. A text that
 *    speaks of what the venue offers (matches, booking) is hidden when that ends, but only while it is
 *    still one of our suggestions: the owner's own words always stay (testare W9 M2). The big photo
 *    always has a heading: a reserve heading ("Welcome") stands in when the big heading is hidden.
 *
 * wp-admin never waits for Goboblo for any of this (testare W9 B1): the texts and colours there use
 * what the site has saved. Goboblo is asked only where the editor fetches the patterns (REST
 * /wp/v2/block-patterns/patterns; on WordPress 6.5+ the pattern's content is only built there) and
 * when the owner presses the button for the Elementor template.
 *
 * Opt-in: nothing here creates a page or changes an option by itself. The pattern is a choice in the
 * pattern picker; the Elementor template is created only when the owner presses the button.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * The sports bar page.
 */
class Goboblo_Lyktan {

	/** A section with this class is drawn only when a Goboblo box in it drew something. */
	const MARK = 'gb-if-content';

	/** An empty paragraph with this class is a photo tip: only its placeholder, only in the editor. */
	const TIP = 'gb-image-tip';

	/** The page's own CSS (the designer's: assets/goboblo-lyktan.css). */
	const STYLE_HANDLE = 'goboblo-lyktan';

	/** The block style of the page's group: "Goboblo colors" (class is-style-gb-ly-goboblo). */
	const BLOCK_STYLE = 'gb-ly-goboblo';

	/** The colour mode's selector: the block style (block editor) or the class (Elementor). */
	const SCOPE = ':is(.is-style-gb-ly-goboblo,.gb-ly--goboblo)';

	/** The post meta that marks the Elementor template this plugin created. */
	const TEMPLATE_META = '_goboblo_template';

	/** The page's class as a whole word (the group gb-ly, in both block styles; not gb-ly-title or gb-ly--goboblo). */
	const PAGE_RE = '/(?<![\w-])gb-ly(?![\w-])/';

	/** The reserve heading's class: shown only when the big heading next to it is not. */
	const FALLBACK = 'gb-ly-fallback';

	/**
	 * Our suggested texts that can carry a condition (texts(), context "sports bar page"), in English.
	 * A text with a condition is hidden only while it is one of these, in any of our languages, with
	 * or without American words (is_suggestion()).
	 */
	const SUGGESTIONS = array(
		'Watch the match with us',
		'Welcome',
		'Request a table for the match, and we get back to you.',
		'Book a table for the match, so you have a seat when it starts.',
		'See which matches we show and when they start.',
		'Request a table, and we get back to you.',
		'Book a table, so we have a seat ready for you.',
		'See you at the next match',
		'See you soon',
	);

	/** The plugin's Goboblo blocks in the sports bar page (the pattern is registered only when all exist). */
	const BLOCKS = array( 'goboblo/book-button', 'goboblo/next-match', 'goboblo/calendar', 'goboblo/events', 'goboblo/menu', 'goboblo/venue-info' );

	/**
	 * The default photos per market: slot → array( file name, widths ). Europe (and every venue not
	 * in the USA): football; the USA: American football. The same photos as the Goboblo website's
	 * Lyktan theme (public/tema/lyktan/, hemsida-forfragan-1113), each checked by hand: no beer
	 * glasses, bottles or taps, no name on a sign, nobody who looks like staff.
	 */
	const IMAGES = array(
		'eu' => array(
			'hero'  => array( 'fotboll-soffa', array( 800, 1536 ) ),
			'place' => array( 'fotboll-bord', array( 800, 1200 ) ),
			'food'  => array( 'nachos', array( 800 ) ),
		),
		'us' => array(
			'hero'  => array( 'us-soffa', array( 800, 1536 ) ),
			'place' => array( 'us-bord', array( 800, 1200 ) ),
			'food'  => array( 'nachos', array( 800 ) ),
		),
	);

	/**
	 * The Goboblo boxes drawn on this page: WP_Block → drew something (bool). Read by the sections
	 * marked with MARK, which are drawn after their boxes.
	 *
	 * @var SplObjectStorage|null
	 */
	private static $drew = null;

	/**
	 * Elementor: widget id → drew something (bool).
	 *
	 * @var array
	 */
	private static $widgets = array();

	/**
	 * This request's palette CSS (one venue per site: the default venue).
	 *
	 * @var string|null
	 */
	private static $css = null;

	/**
	 * What the default venue offers right now (facts()), for this request.
	 *
	 * @var array|null|false False = not worked out yet.
	 */
	private static $facts = false;

	/**
	 * Does the shown page take over the theme's title (takes_title())? Page id → bool, for this request.
	 *
	 * @var array
	 */
	private static $takes = array();

	/**
	 * Our suggested texts in every language (suggestions()): plain text → true.
	 *
	 * @var array|null
	 */
	private static $suggested = null;

	/**
	 * Is the owner's button for the Elementor template at work (create_template())? Then Goboblo is asked.
	 *
	 * @var bool
	 */
	private static $asking = false;

	/**
	 * Elementor: reserve heading widget id → hidden (the big heading next to it is drawn).
	 *
	 * @var array
	 */
	private static $fallback = array();

	/**
	 * Blocks: pre_render_block() decided that the reserve heading it just saw is drawn (no big heading next
	 * to it is shown, also when the owner took the big heading out). Read once by render_block() for that
	 * heading, which then skips the heading's own condition.
	 *
	 * @var bool
	 */
	private static $draw_fallback = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'render_block', array( __CLASS__, 'render_block' ), 10, 3 );
		add_filter( 'pre_render_block', array( __CLASS__, 'pre_render_block' ), 10, 3 );
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'early' ), 13 );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor' ) );
		add_action( 'admin_post_goboblo_elementor_template', array( __CLASS__, 'handle_template' ) );
		// M5: the page's own big heading replaces the theme's title in themes that let a plugin say so.
		add_filter( 'astra_the_title_enabled', array( __CLASS__, 'theme_title' ) );
		add_filter( 'generate_show_title', array( __CLASS__, 'theme_title' ) );
		add_filter( 'hello_elementor_page_title', array( __CLASS__, 'theme_title' ) );
		add_filter( 'kadence_post_layout', array( __CLASS__, 'kadence_layout' ) );
	}

	/**
	 * Registers the page's CSS and the block style "Goboblo colors" of the group.
	 */
	public static function register() {
		wp_register_style( self::STYLE_HANDLE, GOBOBLO_URL . 'assets/goboblo-lyktan.css', array(), GOBOBLO_VERSION );
		if ( function_exists( 'register_block_style' ) ) {
			register_block_style(
				'core/group',
				array(
					'name'  => self::BLOCK_STYLE,
					'label' => __( 'Goboblo colors', 'goboblo' ),
				)
			);
		}
	}

	/*
	 * ── 1. The rule for what is shown ──────────────────────────────────────────
	 */

	/**
	 * Every block on the page (render_block): records what each Goboblo box drew, hides a marked
	 * section whose boxes drew nothing, takes the photo tips out of the page, gives our photos a
	 * srcset, and brings the page's CSS when the sports bar page is on it.
	 *
	 * @param string        $content  The block's HTML.
	 * @param array         $block    The parsed block.
	 * @param WP_Block|null $instance The block (WordPress 5.9+).
	 * @return string
	 */
	public static function render_block( $content, $block, $instance = null ) {
		$name = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : '';
		if ( 0 === strpos( $name, 'goboblo/' ) ) {
			if ( $instance instanceof WP_Block ) {
				$store              = self::store();
				$store[ $instance ] = self::drew( $name, isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array(), (string) $content );
			}
			return $content;
		}
		if ( ( 'core/cover' === $name || 'core/image' === $name ) && false !== strpos( (string) $content, '/assets/lyktan/' ) ) {
			$content = self::srcset( (string) $content, 'core/cover' === $name ? '100vw' : '(min-width: 1000px) 44vw, 100vw' );
		}
		// M5: in a block theme, the theme's title of the page whose content starts with the sports bar page is
		// not drawn; the page's own big heading is the page's h1 instead (below). Other titles (lists, other posts) stay.
		if ( 'core/post-title' === $name && $instance instanceof WP_Block && isset( $instance->context['postId'] ) && (int) $instance->context['postId'] === (int) get_queried_object_id() && self::takes_title() ) {
			return '';
		}
		$class = isset( $block['attrs']['className'] ) && is_string( $block['attrs']['className'] ) ? ' ' . $block['attrs']['className'] . ' ' : '';
		if ( '  ' === $class || '' === $class ) {
			return $content;
		}
		// The reserve heading that pre_render_block() decided to draw: no big heading next to it is shown, so it
		// stands in whatever its own condition says (W8a, BÖR-2: the big photo always has a heading).
		$forced = false;
		if ( false !== strpos( $class, ' ' . self::FALLBACK . ' ' ) ) {
			$forced              = self::$draw_fallback;
			self::$draw_fallback = false;
		}
		// M1: a text written for what the venue offered when the page was made is not shown when that has changed,
		// as long as it is still our suggestion (M2: the owner's own words always stay).
		if ( ! $forced && false !== strpos( $class, ' gb-if-' ) && ! self::shows( $class, (string) $content ) ) {
			return '';
		}
		if ( 'core/heading' === $name && false !== strpos( $class, ' gb-ly-title ' ) && self::takes_title() ) {
			$content = (string) preg_replace( array( '#^(\s*)<h2\b#', '#</h2>(\s*)$#' ), array( '$1<h1', '</h1>$1' ), (string) $content );
		}
		if ( 'core/paragraph' === $name && false !== strpos( $class, ' ' . self::TIP . ' ' ) && '' === trim( wp_strip_all_tags( (string) $content ) ) ) {
			return '';
		}
		if ( false !== strpos( $class, ' ' . self::MARK . ' ' ) && $instance instanceof WP_Block && false === self::boxes_drew( $instance ) ) {
			return '';
		}
		if ( false !== strpos( $class, ' gb-ly ' ) ) {
			self::enqueue();
		}
		return $content;
	}

	/**
	 * pre_render_block: the reserve heading (FALLBACK) is not drawn when a big heading next to it (a
	 * heading gb-ly-title in the same block) is shown (shows()). When none is shown, also when the owner
	 * took the big heading out, the reserve heading is drawn whatever its own condition says (W8a, BÖR-2;
	 * render_block() reads the decision). Decided from the blocks themselves, so it is the same however
	 * often the page is drawn in one request.
	 *
	 * @param string|null   $pre    Another plugin's HTML, or null.
	 * @param array         $block  The parsed block.
	 * @param WP_Block|null $parent The block it is in (WordPress 5.9+).
	 * @return string|null
	 */
	public static function pre_render_block( $pre, $block, $parent = null ) {
		if ( ! isset( $block['attrs']['className'] ) || ! is_string( $block['attrs']['className'] ) || false === strpos( ' ' . $block['attrs']['className'] . ' ', ' ' . self::FALLBACK . ' ' ) ) {
			return $pre;
		}
		// A decision is only for the reserve heading it was made for.
		self::$draw_fallback = false;
		if ( null !== $pre || ! $parent instanceof WP_Block ) {
			return $pre;
		}
		if ( self::main_shown( isset( $parent->parsed_block['innerBlocks'] ) && is_array( $parent->parsed_block['innerBlocks'] ) ? $parent->parsed_block['innerBlocks'] : array() ) ) {
			return '';
		}
		self::$draw_fallback = true;
		return $pre;
	}

	/**
	 * Is one of these blocks (the blocks next to a reserve heading) a big heading, not a reserve heading,
	 * that is shown now (shows())?
	 *
	 * @param array $blocks Parsed blocks.
	 * @return bool
	 */
	private static function main_shown( array $blocks ) {
		foreach ( $blocks as $b ) {
			$class = isset( $b['attrs']['className'] ) && is_string( $b['attrs']['className'] ) ? ' ' . $b['attrs']['className'] . ' ' : '';
			if ( isset( $b['blockName'] ) && 'core/heading' === $b['blockName'] && false !== strpos( $class, ' gb-ly-title ' ) && false === strpos( $class, ' ' . self::FALLBACK . ' ' ) && self::shows( $class, isset( $b['innerHTML'] ) ? (string) $b['innerHTML'] : '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is a text with conditions shown now? Yes while its conditions hold (holds()), and always when it
	 * is no longer one of our suggestions (is_suggestion()): the owner wrote it, so it stays.
	 *
	 * @param string $classes The block's (widget's) classes.
	 * @param string $html    Its text or HTML.
	 * @return bool
	 */
	public static function shows( $classes, $html ) {
		return self::holds( $classes ) || ! self::is_suggestion( $html );
	}

	/**
	 * Is a text (or a block's HTML) one of our suggested texts, in any of our languages, with or without
	 * American words? Compared as plain text: tags, entities and runs of spaces don't count. An empty
	 * text counts as ours (there is nothing of the owner's to keep).
	 *
	 * @param string $html Text or HTML.
	 * @return bool
	 */
	public static function is_suggestion( $html ) {
		$text = self::plain( $html );
		return '' === $text || isset( self::suggestions()[ $text ] );
	}

	/**
	 * Our suggested texts (SUGGESTIONS) in every language and with American words, as plain text.
	 *
	 * @return array Text → true.
	 */
	public static function suggestions() {
		if ( null === self::$suggested ) {
			self::$suggested = array();
			foreach ( Goboblo_I18n::LANGS as $lang ) {
				foreach ( array( '', 'US' ) as $region ) {
					foreach ( self::SUGGESTIONS as $s ) {
						self::$suggested[ self::plain( Goboblo_I18n::text( $lang, $region, $s, 'sports bar page' ) ) ] = true;
					}
				}
			}
		}
		return self::$suggested;
	}

	/**
	 * A text as plain text: no tags, entities decoded, spaces (also no-break spaces) as one.
	 *
	 * @param mixed $html Text or HTML.
	 * @return string
	 */
	private static function plain( $html ) {
		$text = html_entity_decode( wp_strip_all_tags( is_string( $html ) ? $html : '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) );
	}

	/**
	 * The boxes drawn so far on this page.
	 *
	 * @return SplObjectStorage
	 */
	private static function store() {
		if ( null === self::$drew ) {
			self::$drew = new SplObjectStorage();
		}
		return self::$drew;
	}

	/**
	 * Forget what was drawn (the tests draw many pages in one request).
	 */
	public static function reset() {
		self::$drew      = null;
		self::$widgets   = array();
		self::$css       = null;
		self::$facts     = false;
		self::$takes     = array();
		self::$suggested = null;
		self::$fallback  = array();
		self::$draw_fallback = false;
	}

	/**
	 * Did a Goboblo box draw something for the guest? Its HTML is not empty; for an events box the
	 * venue also has events (the box's own "No events right now" and its plain "Book a table" link
	 * when Goboblo can't be reached are not content of the section).
	 *
	 * @param string $name    Block name.
	 * @param array  $attrs   Block attributes.
	 * @param string $content The box's HTML.
	 * @return bool
	 */
	public static function drew( $name, array $attrs, $content ) {
		if ( '' === trim( $content ) ) {
			return false;
		}
		if ( 'goboblo/events' === $name || 'events' === $name ) {
			return self::has_events( isset( $attrs['venue'] ) ? $attrs['venue'] : '' );
		}
		if ( in_array( $name, array( 'goboblo/calendar', 'calendar', 'goboblo/matches' ), true ) ) {
			// v2: the calendar is content only with a match or an event in it (its plain "Book a table"
			// when Goboblo can't be reached is not).
			return false !== strpos( $content, 'gb-cal__row' );
		}
		return true;
	}

	/**
	 * Does the venue have upcoming events to show?
	 *
	 * @param mixed $venue Venue key ('' = the default venue).
	 * @return bool
	 */
	public static function has_events( $venue ) {
		$v = Goboblo_Render::resolve_venue( $venue );
		if ( is_wp_error( $v ) ) {
			return false;
		}
		$list = Goboblo_Events::events( $v['key'] );
		return $list['ok'] && ! $list['closed'] && ! empty( $list['items'] );
	}

	/**
	 * Did a Goboblo box inside a block draw something? true: at least one did. false: there are
	 * Goboblo boxes inside and none of them drew anything. null: no Goboblo box inside, or one this
	 * rule never saw (then the section is drawn as WordPress draws it).
	 *
	 * @param WP_Block $instance The section.
	 * @return bool|null
	 */
	public static function boxes_drew( WP_Block $instance ) {
		$seen = array();
		self::walk( $instance, $seen );
		if ( ! $seen || in_array( null, $seen, true ) ) {
			return null;
		}
		return in_array( true, $seen, true );
	}

	/**
	 * Collects what the Goboblo boxes inside a block drew (true / false, null when never seen).
	 *
	 * @param WP_Block $instance A block.
	 * @param array    $seen     Filled.
	 */
	private static function walk( WP_Block $instance, array &$seen ) {
		if ( empty( $instance->inner_blocks ) ) {
			return;
		}
		foreach ( $instance->inner_blocks as $inner ) {
			if ( ! $inner instanceof WP_Block ) {
				continue;
			}
			if ( 0 === strpos( (string) $inner->name, 'goboblo/' ) ) {
				$store  = self::store();
				$seen[] = isset( $store[ $inner ] ) ? (bool) $store[ $inner ] : null;
				continue;
			}
			self::walk( $inner, $seen );
		}
	}

	/*
	 * ── Elementor (only loaded with Elementor, see Goboblo_Elementor::load()) ──
	 */

	/**
	 * A Goboblo widget drew (Goboblo_Elementor_Widget::render()): remember what, by its id.
	 *
	 * @param string $id       Elementor's element id.
	 * @param string $block    Block name without "goboblo/".
	 * @param array  $settings The widget's settings.
	 * @param string $html     What it drew.
	 */
	public static function record_widget( $id, $block, array $settings, $html ) {
		self::$widgets[ (string) $id ] = self::drew( $block, array( 'venue' => isset( $settings['venue'] ) && is_scalar( $settings['venue'] ) ? (string) $settings['venue'] : '' ), (string) $html );
	}

	/**
	 * elementor/frontend/{section,container}/should_render: a section or container with the class
	 * MARK is drawn only when a Goboblo widget inside it drew something. Never in Elementor's own
	 * editor or preview, where the owner must see every section.
	 *
	 * @param mixed  $should  Elementor's answer.
	 * @param object $element The section or container.
	 * @return mixed
	 */
	public static function elementor_should_render( $should, $element ) {
		if ( ! $should || ! is_object( $element ) || ! method_exists( $element, 'get_settings' ) || ( class_exists( 'Goboblo_Elementor' ) && ( Goboblo_Elementor::previewing() || Goboblo_Elementor::in_editor() ) ) ) {
			return $should;
		}
		$classes = $element->get_settings( 'css_classes' );
		if ( ! is_string( $classes ) || false === strpos( ' ' . $classes . ' ', ' ' . self::MARK . ' ' ) ) {
			return $should;
		}
		$seen = array();
		self::walk_elementor( $element, $seen );
		if ( ! $seen || in_array( null, $seen, true ) ) {
			return $should;
		}
		return in_array( true, $seen, true );
	}

	/**
	 * elementor/frontend/builder_content_data: Elementor 3.24+ keeps a page's HTML in its element cache,
	 * with the dynamic widgets (ours) as shortcodes drawn on each request. A section is then drawn once
	 * for every guest, before its widgets, and the rule can't see what they draw now. A page with a
	 * marked section is therefore printed without Elementor's element cache (its own option, for this
	 * request only), as Elementor 3.20–3.23 print every page. Other pages are not touched.
	 *
	 * @param mixed $data    Elementor's elements of the document being printed.
	 * @param int   $post_id The document.
	 * @return mixed
	 */
	public static function elementor_no_cache( $data, $post_id = 0 ) {
		if ( is_array( $data ) && self::marked( $data ) && false === has_filter( 'pre_option_elementor_element_cache_ttl', array( __CLASS__, 'cache_off' ) ) ) {
			add_filter( 'pre_option_elementor_element_cache_ttl', array( __CLASS__, 'cache_off' ) );
		}
		return $data;
	}

	/**
	 * Elementor's element cache, off (see elementor_no_cache()).
	 *
	 * @return string
	 */
	public static function cache_off() {
		return 'disable';
	}

	/**
	 * Is there a section, column or container with the class MARK among Elementor's elements?
	 *
	 * @param array $elements Elementor's elements.
	 * @return bool
	 */
	public static function marked( array $elements ) {
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			// A marked section, or a widget whose drawing depends on the venue or the page: a condition, the big heading.
			foreach ( array( 'css_classes', '_css_classes' ) as $k ) {
				if ( isset( $el['settings'][ $k ] ) && is_string( $el['settings'][ $k ] ) && preg_match( '/(?:^|\s)(?:gb-if-[a-z-]+|gb-ly-title)(?=\s|$)/', $el['settings'][ $k ] ) ) {
					return true;
				}
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) && self::marked( $el['elements'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Collects what the Goboblo widgets inside an Elementor element drew.
	 *
	 * @param object $element An element.
	 * @param array  $seen    Filled.
	 */
	private static function walk_elementor( $element, array &$seen ) {
		if ( ! method_exists( $element, 'get_children' ) ) {
			return;
		}
		foreach ( (array) $element->get_children() as $child ) {
			if ( ! is_object( $child ) || ! method_exists( $child, 'get_name' ) ) {
				continue;
			}
			if ( 0 === strpos( (string) $child->get_name(), 'goboblo-' ) ) {
				$id     = method_exists( $child, 'get_id' ) ? (string) $child->get_id() : '';
				$seen[] = isset( self::$widgets[ $id ] ) ? self::$widgets[ $id ] : null;
				continue;
			}
			self::walk_elementor( $child, $seen );
		}
	}

	/**
	 * elementor/frontend/before_render: before a section or container prints its widgets (Elementor
	 * asks should_render only after an element's content is printed), the reserve headings in it are
	 * decided (elementor_titles()). Never in Elementor's own editor or preview.
	 *
	 * @param object $element The element.
	 */
	public static function elementor_before_render( $element ) {
		if ( ! is_object( $element ) || ( method_exists( $element, 'get_type' ) && ! in_array( $element->get_type(), array( 'section', 'container' ), true ) ) || ( class_exists( 'Goboblo_Elementor' ) && ( Goboblo_Elementor::previewing() || Goboblo_Elementor::in_editor() ) ) ) {
			return;
		}
		self::elementor_titles( $element );
	}

	/**
	 * The big headings (widgets gb-ly-title) inside an Elementor section or container: a reserve
	 * heading among them (FALLBACK) is hidden when a big heading next to it is shown (shows()).
	 *
	 * @param object $element A section or container.
	 */
	private static function elementor_titles( $element ) {
		$titles = array();
		self::collect_titles( $element, $titles );
		$main = false;
		foreach ( $titles as $t ) {
			if ( false === strpos( $t[1], ' ' . self::FALLBACK . ' ' ) && self::shows( $t[1], $t[2] ) ) {
				$main = true;
			}
		}
		foreach ( $titles as $t ) {
			if ( false !== strpos( $t[1], ' ' . self::FALLBACK . ' ' ) ) {
				self::$fallback[ $t[0] ] = $main;
			}
		}
	}

	/**
	 * Collects the widgets gb-ly-title inside an Elementor element: id, classes (with spaces round), text.
	 *
	 * @param object $element An element.
	 * @param array  $out     Filled.
	 */
	private static function collect_titles( $element, array &$out ) {
		if ( ! method_exists( $element, 'get_children' ) ) {
			return;
		}
		foreach ( (array) $element->get_children() as $child ) {
			if ( ! is_object( $child ) ) {
				continue;
			}
			$classes = method_exists( $child, 'get_settings' ) ? $child->get_settings( '_css_classes' ) : '';
			if ( is_string( $classes ) && false !== strpos( ' ' . $classes . ' ', ' gb-ly-title ' ) && method_exists( $child, 'get_id' ) ) {
				$out[] = array( (string) $child->get_id(), ' ' . $classes . ' ', self::widget_text( $child ) );
				continue;
			}
			self::collect_titles( $child, $out );
		}
	}

	/**
	 * The text of Elementor's heading (title) or text widget (editor).
	 *
	 * @param object $widget The widget.
	 * @return string
	 */
	private static function widget_text( $widget ) {
		foreach ( array( 'title', 'editor' ) as $k ) {
			$v = $widget->get_settings( $k );
			if ( is_string( $v ) && '' !== $v ) {
				return $v;
			}
		}
		return '';
	}

	/*
	 * ── 1b. Texts that follow what the venue offers (M1), and the page's title (M5) ──
	 */

	/**
	 * What the default venue offers, from content/venue: matches (Gameday), table booking, and the
	 * owner's word for the guests (book / request). null when it can't be told (no venue, or Goboblo
	 * can't be reached and nothing is saved): then nothing is hidden for it.
	 *
	 * @param bool $ask May Goboblo be asked now (false: only what the site has saved, never a call).
	 * @return array|null matches, booking, request.
	 */
	public static function facts( $ask = true ) {
		$venue = self::default_venue();
		if ( ! $venue ) {
			return null;
		}
		$v = Goboblo_Events::venue( $venue['key'], ! $ask );
		if ( empty( $v['features']['known'] ) ) {
			return null;
		}
		return array(
			'matches' => ! empty( $v['features']['matches'] ),
			'booking' => $v['booking'] && ! $v['closed'],
			'request' => 'request' === $v['wording'],
		);
	}

	/**
	 * May the pattern's texts ask Goboblo what the venue offers? Only where the editor fetches the
	 * patterns (REST /wp/v2/block-patterns/patterns) and while the owner's button makes the Elementor
	 * template (create_template()). Any other wp-admin page, admin-ajax.php and the pages guests see
	 * use what the site has saved (B1: wp-admin never waits for Goboblo).
	 *
	 * @return bool
	 */
	public static function may_ask() {
		if ( self::$asking ) {
			return true;
		}
		$route = '/wp/v2/block-patterns/patterns';
		// Read only, to know which request this is (nothing is changed or shown): the REST route asked for.
		$asked = isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: is this the REST request in which the editor fetches the patterns.
		if ( 0 === strpos( $asked, $route ) ) {
			return true;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return '' !== $uri && false !== strpos( $uri, '/' . rest_get_url_prefix() . $route );
	}

	/**
	 * Does a block's (or a widget's) condition hold for what the venue offers right now? Classes:
	 * gb-if-matches, gb-if-no-matches, gb-if-booking, gb-if-no-booking, gb-if-book, gb-if-request.
	 * Every condition must hold. Nothing is hidden when it can't be told what the venue offers.
	 *
	 * @param string $classes The block's classes.
	 * @return bool
	 */
	public static function holds( $classes ) {
		if ( ! preg_match_all( '/(?:^|\s)gb-if-(no-)?(matches|booking|book|request)(?=\s|$)/', (string) $classes, $m, PREG_SET_ORDER ) ) {
			return true;
		}
		if ( false === self::$facts ) {
			// The pages guests see read the venue as their boxes do; wp-admin only what is saved (B1).
			self::$facts = self::facts( ! is_admin() || self::may_ask() );
		}
		$f = self::$facts;
		if ( null === $f ) {
			return true;
		}
		foreach ( $m as $x ) {
			$value = 'book' === $x[2] ? ! $f['request'] : $f[ $x[2] ];
			if ( ( '' !== $x[1] ) === $value ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Does the shown page take over the theme's title? Yes when it starts with the sports bar page (in
	 * the block editor the group gb-ly, in Elementor the section gb-ly-hero) and the theme lets a plugin
	 * leave its title out: a block theme (the template's Post Title block) or Astra, Kadence,
	 * GeneratePress or Hello Elementor (their own filters). Then the page's big heading is the page's
	 * h1. Any other theme keeps its title, and the big heading is h2.
	 *
	 * @return bool
	 */
	public static function takes_title() {
		$id = is_singular() ? (int) get_queried_object_id() : 0;
		if ( ! $id ) {
			return false;
		}
		if ( ! isset( self::$takes[ $id ] ) ) {
			$theme              = ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) || in_array( get_template(), array( 'astra', 'kadence', 'generatepress', 'hello-elementor' ), true );
			self::$takes[ $id ] = $theme && ( self::starts_with_page( (string) get_post_field( 'post_content', $id ) ) || self::elementor_starts_with_page( $id ) );
		}
		return self::$takes[ $id ];
	}

	/**
	 * Is a post an Elementor page whose first section is the sports bar page's big photo (gb-ly-hero)
	 * with its big heading shown?
	 *
	 * @param int $id Post id.
	 * @return bool
	 */
	public static function elementor_starts_with_page( $id ) {
		if ( 'builder' !== get_post_meta( $id, '_elementor_edit_mode', true ) ) {
			return false;
		}
		$data = get_post_meta( $id, '_elementor_data', true );
		if ( is_string( $data ) ) {
			if ( ! preg_match( '/(?<![\w-])gb-ly-hero(?![\w-])/', $data ) ) {
				return false;
			}
			$data = json_decode( $data, true );
		}
		foreach ( is_array( $data ) ? $data : array() as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$class = isset( $el['settings']['css_classes'] ) && is_string( $el['settings']['css_classes'] ) ? ' ' . $el['settings']['css_classes'] . ' ' : '';
			return false !== strpos( $class, ' gb-ly-hero ' ) && self::elementor_title_shown( isset( $el['elements'] ) && is_array( $el['elements'] ) ? $el['elements'] : array() );
		}
		return false;
	}

	/**
	 * Is one of the big headings (heading widgets gb-ly-title) among Elementor's elements (the first
	 * section's) shown now? A big heading is shown by shows(); a reserve heading is shown when no big
	 * heading in the section is (elementor_titles()), also when the owner took the big heading out (W8a, BÖR-2).
	 *
	 * @param array $elements Elementor's elements.
	 * @return bool
	 */
	private static function elementor_title_shown( array $elements ) {
		$reserve = false;
		$stack   = $elements;
		while ( $stack ) {
			$el = array_shift( $stack );
			if ( ! is_array( $el ) ) {
				continue;
			}
			$class = isset( $el['settings']['_css_classes'] ) && is_string( $el['settings']['_css_classes'] ) ? ' ' . $el['settings']['_css_classes'] . ' ' : '';
			if ( isset( $el['widgetType'] ) && 'heading' === $el['widgetType'] && false !== strpos( $class, ' gb-ly-title ' ) ) {
				if ( false !== strpos( $class, ' ' . self::FALLBACK . ' ' ) ) {
					$reserve = true;
				} elseif ( self::shows( $class, isset( $el['settings']['title'] ) && is_string( $el['settings']['title'] ) ? $el['settings']['title'] : '' ) ) {
					return true;
				}
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$stack = array_merge( $stack, $el['elements'] );
			}
		}
		return $reserve;
	}

	/**
	 * Is the sports bar page's big heading in Elementor the page's h1? Yes in Elementor's own page
	 * layouts (full width, canvas: no theme title) and when the page takes over the theme's title
	 * (takes_title()). Otherwise the theme's title is the h1, and the big heading is drawn as h2.
	 *
	 * @return bool
	 */
	public static function elementor_h1() {
		$id = is_singular() ? (int) get_queried_object_id() : 0;
		if ( $id && in_array( get_page_template_slug( $id ), array( 'elementor_header_footer', 'elementor_canvas' ), true ) ) {
			return true;
		}
		return self::takes_title();
	}

	/**
	 * elementor/widget/render_content: the big heading (a heading widget gb-ly-title, h1 in the
	 * template) is drawn as h2 where the theme's title stays the page's h1 (elementor_h1()). Never in
	 * Elementor's own editor or preview.
	 *
	 * @param mixed  $content The widget's HTML.
	 * @param object $widget  The widget.
	 * @return mixed
	 */
	public static function elementor_heading( $content, $widget ) {
		if ( ! is_string( $content ) || ! is_object( $widget ) || ! method_exists( $widget, 'get_name' ) || ! method_exists( $widget, 'get_settings' ) || 'heading' !== $widget->get_name() ) {
			return $content;
		}
		$classes = $widget->get_settings( '_css_classes' );
		if ( ! is_string( $classes ) || false === strpos( ' ' . $classes . ' ', ' gb-ly-title ' ) || ( class_exists( 'Goboblo_Elementor' ) && ( Goboblo_Elementor::previewing() || Goboblo_Elementor::in_editor() ) ) || self::elementor_h1() ) {
			return $content;
		}
		return (string) preg_replace( array( '#<h1\b#', '#</h1>#' ), array( '<h2', '</h2>' ), $content );
	}

	/**
	 * Does a post's content start with the sports bar page (its first block the group gb-ly)?
	 *
	 * @param string $content Post content.
	 * @return bool
	 */
	public static function starts_with_page( $content ) {
		if ( ! preg_match( self::PAGE_RE, $content ) ) {
			return false;
		}
		foreach ( parse_blocks( $content ) as $b ) {
			if ( null === $b['blockName'] ) {
				if ( '' === trim( (string) $b['innerHTML'] ) ) {
					continue;
				}
				return false;
			}
			$class = isset( $b['attrs']['className'] ) && is_string( $b['attrs']['className'] ) ? ' ' . $b['attrs']['className'] . ' ' : '';
			// …and its big heading is shown (holds()): otherwise the theme's title stays the page's h1.
			return 'core/group' === $b['blockName'] && false !== strpos( $class, ' gb-ly ' ) && self::big_heading_shown( $b );
		}
		return false;
	}

	/**
	 * Is one of the page's big headings there and shown now? A big heading (gb-ly-title) is shown by
	 * shows(); a reserve heading is shown when no big heading next to it is (pre_render_block()), also
	 * when the owner took the big heading out (W8a, BÖR-2).
	 *
	 * @param array $block A parsed block.
	 * @return bool
	 */
	private static function big_heading_shown( array $block ) {
		$inner = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ? $block['innerBlocks'] : array();
		if ( self::main_shown( $inner ) ) {
			return true;
		}
		foreach ( $inner as $b ) {
			$class = isset( $b['attrs']['className'] ) && is_string( $b['attrs']['className'] ) ? ' ' . $b['attrs']['className'] . ' ' : '';
			if ( isset( $b['blockName'] ) && 'core/heading' === $b['blockName'] && false !== strpos( $class, ' gb-ly-title ' ) && false !== strpos( $class, ' ' . self::FALLBACK . ' ' ) ) {
				return true;
			}
			if ( ! empty( $b['innerBlocks'] ) && self::big_heading_shown( $b ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * astra_the_title_enabled, generate_show_title: no theme title on the page that takes it over.
	 *
	 * @param mixed $show The theme's answer.
	 * @return mixed
	 */
	public static function theme_title( $show ) {
		return self::takes_title() ? false : $show;
	}

	/**
	 * kadence_post_layout: the title hidden on the page that takes it over.
	 *
	 * @param mixed $layout Kadence's layout of the page.
	 * @return mixed
	 */
	public static function kadence_layout( $layout ) {
		if ( is_array( $layout ) && self::takes_title() ) {
			$layout['title'] = 'hide';
		}
		return $layout;
	}

	/**
	 * elementor/frontend/widget/should_render: a widget with a condition class is drawn while the
	 * condition holds, or when its text is no longer our suggestion (shows(): the owner's own words
	 * stay). The reserve heading is not drawn when the big heading next to it is (elementor_titles()).
	 * Never in Elementor's own editor or preview.
	 *
	 * @param mixed  $should  Elementor's answer.
	 * @param object $element The widget.
	 * @return mixed
	 */
	public static function elementor_widget_should_render( $should, $element ) {
		if ( ! $should || ! is_object( $element ) || ! method_exists( $element, 'get_settings' ) || ( class_exists( 'Goboblo_Elementor' ) && ( Goboblo_Elementor::previewing() || Goboblo_Elementor::in_editor() ) ) ) {
			return $should;
		}
		$classes = $element->get_settings( '_css_classes' );
		if ( ! is_string( $classes ) ) {
			return $should;
		}
		$id = method_exists( $element, 'get_id' ) ? (string) $element->get_id() : '';
		if ( false !== strpos( ' ' . $classes . ' ', ' ' . self::FALLBACK . ' ' ) && isset( self::$fallback[ $id ] ) ) {
			// Decided with its section (elementor_titles()): hidden when a big heading next to it is drawn, and
			// otherwise drawn whatever its own condition says, also when the owner took the big heading out (W8a, BÖR-2).
			return self::$fallback[ $id ] ? false : $should;
		}
		return false !== strpos( $classes, 'gb-if-' ) ? self::shows( $classes, self::widget_text( $element ) ) : $should;
	}

	/*
	 * ── 2. The default photos ──────────────────────────────────────────────────
	 */

	/**
	 * The market of the default photos: "us" for a venue in the USA, "eu" for every other (and for a
	 * site without a venue yet).
	 *
	 * @return string
	 */
	public static function market() {
		$venue = self::default_venue();
		return $venue && 'US' === strtoupper( (string) $venue['country'] ) ? 'us' : 'eu';
	}

	/**
	 * The default venue as saved (no call to Goboblo), or null.
	 *
	 * @return array|null
	 */
	public static function default_venue() {
		$settings = Goboblo_Settings::get();
		$venue    = Goboblo_Settings::venue( $settings['default_venue'] );
		if ( ! $venue && ! empty( $settings['venues'] ) ) {
			$venue = $settings['venues'][0];
		}
		return $venue ? $venue : null;
	}

	/**
	 * The address of a default photo.
	 *
	 * @param string $slot   hero | place | food.
	 * @param string $size   "large" (the widest) or "small" (800).
	 * @param string $market us | eu ('' = market()).
	 * @return string
	 */
	public static function image_url( $slot, $size = 'large', $market = '' ) {
		$market = isset( self::IMAGES[ $market ] ) ? $market : self::market();
		$img    = self::IMAGES[ $market ][ $slot ];
		$width  = 'small' === $size ? $img[1][0] : $img[1][ count( $img[1] ) - 1 ];
		return GOBOBLO_URL . 'assets/lyktan/' . $img[0] . '-' . $width . '.webp';
	}

	/**
	 * Our photo in a cover's or an image's HTML gets a srcset (the sizes we ship) and sizes, so a
	 * phone loads the small one. Only an <img> whose address is one of our photos and that has no
	 * srcset of its own; anything else is left as it is.
	 *
	 * @param string $html  The block's HTML.
	 * @param string $sizes The sizes attribute.
	 * @return string
	 */
	public static function srcset( $html, $sizes ) {
		$widths = array();
		foreach ( self::IMAGES as $slots ) {
			foreach ( $slots as $img ) {
				$widths[ $img[0] ] = $img[1];
			}
		}
		return (string) preg_replace_callback(
			'#<img\b([^>]*?)\ssrc="([^"]*?/assets/lyktan/)([a-z-]+)-(\d+)\.webp"([^>]*)>#',
			function ( $m ) use ( $widths, $sizes ) {
				if ( ! isset( $widths[ $m[3] ] ) || false !== strpos( $m[1] . $m[5], 'srcset=' ) ) {
					return $m[0];
				}
				$set = array();
				foreach ( $widths[ $m[3] ] as $w ) {
					$set[] = $m[2] . $m[3] . '-' . $w . '.webp ' . $w . 'w';
				}
				return '<img' . $m[1] . ' src="' . $m[2] . $m[3] . '-' . $m[4] . '.webp" srcset="' . esc_attr( implode( ', ', $set ) ) . '" sizes="' . esc_attr( $sizes ) . '"' . $m[5] . '>';
			},
			$html,
			1
		);
	}

	/*
	 * ── 3. The colours ─────────────────────────────────────────────────────────
	 */

	/**
	 * The palette CSS for the default venue (Goboblo_Palette), inside the colour mode's scope.
	 *
	 * @return string
	 */
	public static function palette_css() {
		if ( null === self::$css ) {
			$venue  = self::default_venue();
			// wp-admin (the editor's canvas) uses the saved colours: it never waits for Goboblo (B1).
			$theme  = $venue ? Goboblo_Events::venue( $venue['key'], is_admin() )['theme'] : null;
			$colors = Goboblo_Palette::colors_for( $theme );
			self::$css = Goboblo_Palette::css( Goboblo_Palette::lyktan( $colors['ground'], $colors['accent'], $colors['dark'] ), self::SCOPE );
		}
		return self::$css;
	}

	/**
	 * The page's CSS and its palette, once.
	 */
	public static function enqueue() {
		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			self::register();
		}
		if ( wp_style_is( self::STYLE_HANDLE, 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( self::STYLE_HANDLE );
		wp_add_inline_style( self::STYLE_HANDLE, self::palette_css() );
		// Only in the editors (wp-admin, or Elementor's preview frame for someone who may edit): the label of the
		// reserve heading. The guest's page never gets it.
		if ( is_admin() || ( class_exists( 'Goboblo_Elementor' ) && Goboblo_Elementor::in_editor() ) ) {
			wp_add_inline_style( self::STYLE_HANDLE, self::editor_css() );
		}
	}

	/**
	 * The editors' own CSS: the label over the reserve heading ("Welcome"), which stands under the big
	 * heading in the editor although the guest only sees one of them. In the language of the page's
	 * suggested texts (text_box()), with the American word in the USA. Its form is in
	 * assets/goboblo-lyktan.css (the rules for .editor-styles-wrapper and .elementor-editor-active).
	 *
	 * @return string
	 */
	public static function editor_css() {
		$label = Goboblo_I18n::in_box(
			self::text_box(),
			function () {
				return _x( 'Shown when there are no matches', 'sports bar page', 'goboblo' );
			}
		);
		// A CSS string: letters, digits, spaces and plain punctuation only.
		$label = trim( (string) preg_replace( '/[^\p{L}\p{N} .,:\-]/u', '', (string) $label ) );
		return ':is(.editor-styles-wrapper,.elementor-editor-active) .gb-ly .' . self::FALLBACK . '::before{content:"' . $label . '"}';
	}

	/**
	 * The sports bar page found before the page is drawn, so its CSS goes into <head>: the page's
	 * content (block editor) or its Elementor data has the page's class.
	 */
	public static function early() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( ! $post ) {
			return;
		}
		$data = get_post_meta( $post->ID, '_elementor_data', true );
		// The class as a whole word: in the block style "Standard" (the site's colours) the group's class is only "gb-ly" (B2).
		if ( preg_match( self::PAGE_RE, $post->post_content ) || ( is_string( $data ) && preg_match( self::PAGE_RE, $data ) ) ) {
			self::enqueue();
		}
	}

	/**
	 * The block editor's canvas: the page's CSS and palette, so the page looks there as it does for
	 * the guest. Not on the public site.
	 */
	public static function editor() {
		if ( is_admin() ) {
			self::enqueue();
		}
	}

	/*
	 * ── 4. The texts, the pattern and the template ─────────────────────────────
	 */

	/**
	 * The language of the suggested texts: the site's (Settings → General), otherwise the default
	 * venue's booking box language, otherwise English.
	 *
	 * @return array lang, region.
	 */
	public static function text_box() {
		$venue = self::default_venue();
		$lang  = Goboblo_I18n::from_locale( get_locale() );
		if ( '' === $lang && $venue && in_array( $venue['widget_lang'], Goboblo_I18n::LANGS, true ) ) {
			$lang = $venue['widget_lang'];
		}
		return array(
			'lang'   => '' !== $lang ? $lang : 'en',
			'region' => $venue ? strtoupper( (string) $venue['country'] ) : '',
		);
	}

	/**
	 * What the suggested texts are written for: what the default venue offers when the pattern is put
	 * on a page (facts(); in the editor Goboblo is asked, elsewhere only a saved answer is used). Not
	 * known: no matches, booking as Goboblo's default, the saved word for the guests.
	 *
	 * @return array matches, booking, request.
	 */
	public static function offer() {
		$f = self::facts( self::may_ask() );
		if ( null !== $f ) {
			return $f;
		}
		$venue = self::default_venue();
		return array(
			'matches' => false,
			'booking' => true,
			'request' => $venue && 'request' === $venue['wording'],
		);
	}

	/**
	 * The page's texts, in the site's language (text_box()), with American words in the USA. The big
	 * heading, the short text and the last heading are chosen for what the venue offers (offer(),
	 * M1): no word about matches without Gameday, no call to book without table booking, "request a
	 * table" when the owner chose that. A text that says what the venue offers carries its condition
	 * (`*_if`, holds()), so it is not shown when that changes later; "Welcome" and "See you soon" need none.
	 *
	 * @return array
	 */
	public static function texts() {
		$o = self::offer();
		return Goboblo_I18n::in_box(
			self::text_box(),
			function () use ( $o ) {
				$venue = self::default_venue();
				$book  = $o['request'] ? 'gb-if-request' : 'gb-if-book';
				if ( $o['matches'] && $o['booking'] ) {
					$text    = $o['request'] ? _x( 'Request a table for the match, and we get back to you.', 'sports bar page', 'goboblo' ) : _x( 'Book a table for the match, so you have a seat when it starts.', 'sports bar page', 'goboblo' );
					$text_if = 'gb-if-matches gb-if-booking ' . $book;
				} elseif ( $o['matches'] ) {
					$text    = _x( 'See which matches we show and when they start.', 'sports bar page', 'goboblo' );
					$text_if = 'gb-if-matches';
				} elseif ( $o['booking'] ) {
					$text    = $o['request'] ? _x( 'Request a table, and we get back to you.', 'sports bar page', 'goboblo' ) : _x( 'Book a table, so we have a seat ready for you.', 'sports bar page', 'goboblo' );
					$text_if = 'gb-if-booking ' . $book;
				} else {
					$text    = '';
					$text_if = '';
				}
				return array(
					'name'       => $venue ? $venue['name'] : '',
					'heading'    => $o['matches'] ? _x( 'Watch the match with us', 'sports bar page', 'goboblo' ) : _x( 'Welcome', 'sports bar page', 'goboblo' ),
					'heading_if' => $o['matches'] ? 'gb-if-matches' : '',
					// M2: the reserve heading, for the big photo when the big heading above is hidden.
					'welcome'    => _x( 'Welcome', 'sports bar page', 'goboblo' ),
					'text'       => $text,
					'text_if'    => $text_if,
					'events'     => _x( 'What’s on', 'pattern: events heading', 'goboblo' ),
					// v2: the posters under the calendar, for what comes after it.
					'later'      => _x( 'Coming up later', 'sports bar page', 'goboblo' ),
					'menu'       => _x( 'The menu', 'sports bar page', 'goboblo' ),
					'find'       => _x( 'Find us', 'sports bar page', 'goboblo' ),
					'last'       => $o['matches'] ? _x( 'See you at the next match', 'sports bar page', 'goboblo' ) : _x( 'See you soon', 'sports bar page', 'goboblo' ),
					'last_if'    => $o['matches'] ? 'gb-if-matches' : '',
					'tip_hero'  => _x( 'Photo tip: your place when it is full and the match is on. Landscape, at least 1600 pixels wide. Click the photo and choose Replace.', 'sports bar page', 'goboblo' ),
					'tip_place' => _x( 'Photo tip: your entrance or your room, ideally in the evening. Landscape, at least 1600 pixels wide. Click the photo and choose Replace.', 'sports bar page', 'goboblo' ),
					'tip_food'  => _x( 'Photo tip: a close-up of your best-selling dish. Portrait, at least 800 pixels wide. Click the photo and choose Replace.', 'sports bar page', 'goboblo' ),
				);
			}
		);
	}

	/**
	 * A block's markup, as the block editor writes it.
	 *
	 * @param string $name  Block name.
	 * @param array  $attrs Attributes.
	 * @param string $html  Its HTML, with "\0" where the inner blocks go ('' for a block without HTML).
	 * @param array  $inner Inner blocks (markup strings).
	 * @return string
	 */
	private static function markup( $name, array $attrs, $html = '', array $inner = array() ) {
		$open = '<!-- wp:' . ( 0 === strpos( $name, 'core/' ) ? substr( $name, 5 ) : $name ) . ( $attrs ? ' ' . serialize_block_attributes( $attrs ) : '' );
		if ( '' === $html ) {
			return $open . ' /-->';
		}
		$close = '<!-- /wp:' . ( 0 === strpos( $name, 'core/' ) ? substr( $name, 5 ) : $name ) . ' -->';
		return $open . " -->\n" . str_replace( "\0", "\n" . implode( "\n\n", $inner ) . "\n", $html ) . "\n" . $close;
	}

	/**
	 * A heading (h2) with a class.
	 *
	 * @param string $text  Text.
	 * @param string $class Class.
	 * @return string
	 */
	private static function heading( $text, $class ) {
		return self::markup( 'core/heading', array( 'className' => $class ), '<h2 class="wp-block-heading ' . esc_attr( $class ) . '">' . esc_html( $text ) . '</h2>' );
	}

	/**
	 * A paragraph with a class.
	 *
	 * @param string $text  Text.
	 * @param string $class Class.
	 * @return string
	 */
	private static function paragraph( $text, $class ) {
		return self::markup( 'core/paragraph', array( 'className' => $class ), '<p class="' . esc_attr( $class ) . '">' . esc_html( $text ) . '</p>' );
	}

	/**
	 * A photo tip: an empty paragraph whose placeholder is the tip. Shown only in the editor (an empty
	 * paragraph shows its placeholder there), and taken out of the page (render_block()).
	 *
	 * @param string $tip Tip.
	 * @return string
	 */
	private static function tip( $tip ) {
		return self::markup(
			'core/paragraph',
			array(
				'placeholder' => $tip,
				'className'   => self::TIP,
			),
			'<p class="' . self::TIP . '"></p>'
		);
	}

	/**
	 * A cover with one of our photos, the veil (70 %: white text holds AA on a white photo) and inner blocks.
	 *
	 * @param string $url   Photo.
	 * @param string $class Classes.
	 * @param array  $inner Inner blocks.
	 * @return string
	 */
	private static function cover( $url, $class, array $inner ) {
		return self::markup(
			'core/cover',
			array(
				'url'       => $url,
				'dimRatio'  => 70,
				'align'     => 'full',
				'className' => $class,
				'layout'    => array( 'type' => 'constrained' ),
			),
			'<div class="wp-block-cover alignfull ' . esc_attr( $class ) . '"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-70 has-background-dim"></span><img class="wp-block-cover__image-background" alt="" src="' . esc_url( $url ) . '" data-object-fit="cover"/><div class="wp-block-cover__inner-container">' . "\0" . '</div></div>',
			$inner
		);
	}

	/**
	 * A section: a group with classes and inner blocks.
	 *
	 * @param string $class Classes.
	 * @param array  $inner Inner blocks.
	 * @param array  $more  More attributes.
	 * @return string
	 */
	private static function group( $class, array $inner, array $more = array() ) {
		$attrs = array_merge( array( 'className' => $class ), $more, array( 'layout' => array( 'type' => 'constrained' ) ) );
		$align = isset( $more['align'] ) ? ' align' . $more['align'] : '';
		return self::markup( 'core/group', $attrs, '<div class="wp-block-group' . $align . ' ' . esc_attr( $class ) . '">' . "\0" . '</div>', $inner );
	}

	/**
	 * The pattern "Sports bar (Lyktan)": the demo's sections in its order. Every section with
	 * Goboblo data is marked MARK, so it is hidden when there is nothing to show.
	 *
	 * @return string Block markup.
	 */
	public static function pattern_content() {
		$t    = self::texts();
		$box  = array( 'Goboblo_Patterns', 'block' );
		$hero = array( self::tip( $t['tip_hero'] ) );
		if ( '' !== $t['name'] ) {
			$hero[] = self::paragraph( $t['name'], 'gb-ly-kicker' );
		}
		$hero[] = self::heading( $t['heading'], trim( 'gb-ly-title ' . $t['heading_if'] ) );
		if ( '' !== $t['heading_if'] ) {
			// M2: the big photo always has a heading. Drawn only when the big heading above is not (pre_render_block()).
			$hero[] = self::heading( $t['welcome'], 'gb-ly-title ' . self::FALLBACK . ' gb-if-no-matches' );
		}
		if ( '' !== $t['text'] ) {
			$hero[] = self::paragraph( $t['text'], trim( 'gb-ly-lede ' . $t['text_if'] ) );
		}
		$hero[] = call_user_func( $box, 'goboblo/book-button' );
		$s      = ' ' . self::MARK;
		$page   = array(
			// 1. The big photo with the name, the heading, the text and the table button.
			self::cover( self::image_url( 'hero' ), 'gb-ly-hero gb-ly-s--foto', $hero ),
			// 2. The next match and the countdown.
			self::group( 'gb-ly-section gb-ly-next gb-ly-s--sida' . $s, array( call_user_func( $box, 'goboblo/next-match' ) ) ),
			// 3. What's on (v2): the calendar of matches and events, two weeks, day by day.
			self::group( 'gb-ly-section gb-ly-matches gb-ly-s--sida' . $s, array( self::heading( $t['events'], 'gb-ly-h' ), call_user_func( $box, 'goboblo/calendar' ) ) ),
			// 4. Coming up later: the posters, only for what comes after the calendar.
			self::group(
				'gb-ly-section gb-ly-events gb-ly-s--band' . $s,
				array(
					self::heading( $t['later'], 'gb-ly-h' ),
					call_user_func(
						$box,
						'goboblo/events',
						array(
							'featured'   => 'none',
							'filters'    => false,
							'limit'      => 3,
							'largeParty' => false,
							'later'      => true,
						)
					),
				)
			),
			// 4b. The menu (from Goboblo, only with features.menu).
			self::group(
				'gb-ly-section gb-ly-menu gb-ly-s--papper' . $s,
				array(
					self::markup( 'core/image', array( 'className' => 'gb-ly-photo' ), '<figure class="wp-block-image gb-ly-photo"><img src="' . esc_url( self::image_url( 'food' ) ) . '" alt=""/></figure>' ),
					self::tip( $t['tip_food'] ),
					self::heading( $t['menu'], 'gb-ly-h' ),
					call_user_func( $box, 'goboblo/menu', array( 'level' => 'h3' ) ),
				)
			),
			// 5. Good to know and find us: hours, address, phone, map link.
			self::cover( self::image_url( 'place' ), 'gb-ly-visit gb-ly-s--foto' . $s, array( self::tip( $t['tip_place'] ), self::heading( $t['find'], 'gb-ly-h' ), call_user_func( $box, 'goboblo/venue-info', array( 'level' => 'h3' ) ) ) ),
			// 6. Book a table once more.
			self::group( 'gb-ly-section gb-ly-last gb-ly-s--panel' . $s, array( self::heading( $t['last'], trim( 'gb-ly-h ' . $t['last_if'] ) ), call_user_func( $box, 'goboblo/book-button' ) ) ),
		);
		return self::group(
			'gb-ly is-style-' . self::BLOCK_STYLE,
			$page,
			array( 'align' => 'full' )
		);
	}

	/**
	 * The pattern "Menu page": the menu from Goboblo and the table button.
	 *
	 * @return string Block markup.
	 */
	public static function menu_pattern_content() {
		return Goboblo_Patterns::block( 'goboblo/menu' ) . "\n\n" . Goboblo_Patterns::block( 'goboblo/book-button' );
	}

	/**
	 * A short id for an element of the Elementor template (Elementor gives new ones when it saves).
	 *
	 * @param int $n Counter.
	 * @return string
	 */
	private static function eid( $n ) {
		return substr( md5( 'goboblo-lyktan-' . $n ), 0, 7 );
	}

	/**
	 * The sports bar page as Elementor elements: the same sections, texts and photos as the pattern,
	 * with Elementor's own heading, text and image widgets and the plugin's widgets. Sections (not
	 * containers): Elementor 3.20 to 4.4 draw them, with or without the container feature. Each
	 * section's name in Elementor's Navigator says what it is (and the photo tip, where there is a photo).
	 *
	 * @return array[] Elementor elements.
	 */
	public static function elementor_elements() {
		$t   = self::texts();
		$n   = 0;
		$w   = function ( $type, array $settings ) use ( &$n ) {
			return array(
				'id'         => self::eid( ++$n ),
				'elType'     => 'widget',
				'widgetType' => $type,
				'settings'   => $settings,
				'elements'   => array(),
			);
		};
		$sec = function ( $classes, $title, array $widgets, array $more = array() ) use ( &$n ) {
			return array(
				'id'       => self::eid( ++$n ),
				'elType'   => 'section',
				'settings' => array_merge(
					array(
						'css_classes' => 'gb-ly gb-ly--goboblo ' . $classes,
						'_title'      => $title,
					),
					$more
				),
				'elements' => array(
					array(
						'id'       => self::eid( ++$n ),
						'elType'   => 'column',
						'settings' => array( '_column_size' => 100 ),
						'elements' => $widgets,
					),
				),
			);
		};
		$photo = function ( $slot ) {
			return array(
				'background_background'         => 'classic',
				'background_image'              => array(
					'url' => self::image_url( $slot ),
					'id'  => '',
				),
				'background_image_mobile'       => array(
					'url' => self::image_url( $slot, 'small' ),
					'id'  => '',
				),
				'background_position'           => 'center center',
				'background_size'               => 'cover',
				'background_overlay_background' => 'classic',
				'background_overlay_color'      => '#000000',
				'background_overlay_opacity'    => array(
					'unit'  => 'px',
					'size'  => 0.7,
					'sizes' => array(),
				),
			);
		};
		$white = '#ffffff';
		$h2    = function ( $text, $class, $color = '', $size = 'h2' ) use ( $w ) {
			return $w( 'heading', array_filter( array( 'title' => $text, 'header_size' => $size, '_css_classes' => $class, 'title_color' => $color ) ) );
		};
		$hero  = array();
		if ( '' !== $t['name'] ) {
			$hero[] = $w( 'text-editor', array( 'editor' => '<p>' . esc_html( $t['name'] ) . '</p>', '_css_classes' => 'gb-ly-kicker', 'text_color' => $white ) );
		}
		// In a classic theme the template's page layout is Elementor's full width (no theme title), in a block theme the
		// theme's own layout whose title the page takes over (template_item()): either way the big heading is the page's h1.
		// Without that layout it is h1 only where the theme's title is left out, otherwise h2 (elementor_heading()).
		$hero[] = $h2( $t['heading'], trim( 'gb-ly-title ' . $t['heading_if'] ), $white, 'h1' );
		if ( '' !== $t['heading_if'] ) {
			// M2: the reserve heading, drawn only when the big heading above is not (elementor_titles()).
			$hero[] = $h2( $t['welcome'], 'gb-ly-title ' . self::FALLBACK . ' gb-if-no-matches', $white, 'h1' );
		}
		if ( '' !== $t['text'] ) {
			$hero[] = $w( 'text-editor', array( 'editor' => '<p>' . esc_html( $t['text'] ) . '</p>', '_css_classes' => trim( 'gb-ly-lede ' . $t['text_if'] ), 'text_color' => $white ) );
		}
		$hero[] = $w( 'goboblo-book-button', array() );
		$m      = self::MARK;
		return array(
			$sec( 'gb-ly-hero gb-ly-s--foto', _x( 'Big photo', 'sports bar page', 'goboblo' ) . ' — ' . $t['tip_hero'], $hero, array_merge( $photo( 'hero' ), array( 'height' => 'min-height', 'custom_height' => array( 'unit' => 'vh', 'size' => 70, 'sizes' => array() ) ) ) ),
			$sec( 'gb-ly-section gb-ly-next gb-ly-s--sida ' . $m, _x( 'Next match', 'sports bar page', 'goboblo' ), array( $w( 'goboblo-next-match', array() ) ) ),
			$sec( 'gb-ly-section gb-ly-matches gb-ly-s--sida ' . $m, $t['events'], array( $h2( $t['events'], 'gb-ly-h' ), $w( 'goboblo-calendar', array() ) ) ),
			$sec(
				'gb-ly-section gb-ly-events gb-ly-s--band ' . $m,
				$t['later'],
				array(
					$h2( $t['later'], 'gb-ly-h' ),
					$w(
						'goboblo-events',
						array(
							'featured'   => 'none',
							'filters'    => '',
							'limit'      => 3,
							'largeParty' => '',
							'later'      => 'yes',
						)
					),
				)
			),
			$sec(
				'gb-ly-section gb-ly-menu gb-ly-s--papper ' . $m,
				$t['menu'] . ' — ' . $t['tip_food'],
				array(
					$w(
						'image',
						array(
							'image'        => array(
								'url' => self::image_url( 'food' ),
								'id'  => '',
							),
							'_css_classes' => 'gb-ly-photo',
						)
					),
					$h2( $t['menu'], 'gb-ly-h' ),
					$w( 'goboblo-menu', array( 'level' => 'h3' ) ),
				)
			),
			$sec( 'gb-ly-visit gb-ly-s--foto ' . $m, $t['find'] . ' — ' . $t['tip_place'], array( $h2( $t['find'], 'gb-ly-h', $white ), $w( 'goboblo-venue-info', array( 'level' => 'h3' ) ) ), $photo( 'place' ) ),
			$sec( 'gb-ly-section gb-ly-last gb-ly-s--panel ' . $m, $t['last'], array( $h2( $t['last'], trim( 'gb-ly-h ' . $t['last_if'] ) ), $w( 'goboblo-book-button', array() ) ) ),
		);
	}

	/**
	 * The Elementor template this plugin created, when it is still there (not in the trash), or 0.
	 *
	 * @return int
	 */
	public static function template_id() {
		$ids = get_posts(
			array(
				'post_type'      => 'elementor_library',
				'post_status'    => array( 'publish', 'pending', 'draft', 'private' ),
				'meta_key'       => self::TEMPLATE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the admin page only, one query.
				'meta_value'     => 'sports-bar', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Can this site take the Elementor template (Elementor 3.20+ loaded, its library there)?
	 *
	 * @return bool
	 */
	public static function elementor_ready() {
		return class_exists( 'Goboblo_Elementor' ) && Goboblo_Elementor::$loaded && class_exists( '\Elementor\Plugin' )
			&& isset( \Elementor\Plugin::$instance->templates_manager ) && is_object( \Elementor\Plugin::$instance->templates_manager )
			&& method_exists( \Elementor\Plugin::$instance->templates_manager, 'get_source' );
	}

	/**
	 * Creates the Elementor template, through Elementor's own way of saving a template (the local
	 * library's save_item(), the same in 3.20 and 4.4): a page template named "Goboblo – Sports bar
	 * (Lyktan)" in Templates → Saved Templates, and in the editor's library under My Templates. Never
	 * a page. An existing one is kept (no second copy).
	 *
	 * @return array code (added | exists | no_elementor | failed), id.
	 */
	public static function create_template() {
		if ( ! self::elementor_ready() ) {
			return array(
				'code' => 'no_elementor',
				'id'   => 0,
			);
		}
		$have = self::template_id();
		if ( $have ) {
			return array(
				'code' => 'exists',
				'id'   => $have,
			);
		}
		$source = \Elementor\Plugin::$instance->templates_manager->get_source( 'local' );
		// The owner pressed the button: the texts may ask Goboblo what the venue offers (may_ask()).
		self::$asking = true;
		try {
			$elements = self::elementor_elements();
		} finally {
			self::$asking = false;
		}
		$id = is_object( $source ) && method_exists( $source, 'save_item' ) ? $source->save_item( self::template_item( $elements ) ) : 0;
		if ( is_wp_error( $id ) || ! $id ) {
			return array(
				'code' => 'failed',
				'id'   => 0,
			);
		}
		update_post_meta( (int) $id, self::TEMPLATE_META, 'sports-bar' );
		return array(
			'code' => 'added',
			'id'   => (int) $id,
		);
	}

	/**
	 * What create_template() hands to Elementor's save_item(): the name, the type and the elements, and
	 * in a classic theme Elementor's full width page layout (header and footer, no theme title; 3.20–4.4),
	 * so the page's big heading is its h1 (M5). A block theme (Twenty Twenty-Five and the like) has no
	 * header.php for that layout: WordPress would print its old fallback header with the site's name as
	 * a second h1, and no theme menu. There the template keeps the theme's own layout, whose title the
	 * page takes over (takes_title()), so the page has the theme's header and one h1 (W8a, BÖR-1).
	 *
	 * @param array $elements Elementor elements (elementor_elements()).
	 * @return array
	 */
	public static function template_item( array $elements ) {
		$item = array(
			'title'   => _x( 'Goboblo – Sports bar (Lyktan)', 'Elementor template name', 'goboblo' ),
			'type'    => 'page',
			'content' => $elements,
		);
		if ( ! ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ) {
			$item['page_settings'] = array( 'template' => 'elementor_header_footer' );
		}
		return $item;
	}

	/**
	 * admin-post.php?action=goboblo_elementor_template: the button on the plugin's page.
	 */
	public static function handle_template() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change Goboblo settings.', 'goboblo' ), 403 );
		}
		check_admin_referer( 'goboblo_elementor_template' );
		$res = self::create_template();
		wp_safe_redirect(
			Goboblo_Admin::page_url(
				array(
					'goboblo_msg'      => 'template_' . $res['code'],
					'goboblo_template' => $res['id'],
				)
			)
		);
		exit;
	}

	/**
	 * The card on the plugin's page for Elementor (v2: the block editor's ready pages are made with
	 * "Make this page", Goboblo_Admin::pages_card()): the sports bar page with one button in Elementor.
	 * Only when Elementor is there.
	 */
	public static function admin_card() {
		if ( ! self::elementor_ready() ) {
			return;
		}
		$id = self::template_id();
		?>
		<div class="card goboblo-card">
			<h2><?php esc_html_e( 'A ready page for your sports bar', 'goboblo' ); ?></h2>
			<p><?php esc_html_e( 'A big photo with your Book a table button, the next match with a countdown, a calendar of your matches and events, your menu, opening hours and address. A section with nothing to show stays hidden.', 'goboblo' ); ?></p>
			<?php if ( self::elementor_ready() ) : ?>
				<p><strong>Elementor:</strong>
					<?php if ( $id ) : ?>
						<?php esc_html_e( 'The page is in your Elementor templates. In Elementor, click the folder icon and choose My Templates.', 'goboblo' ); ?>
						<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $id . '&action=elementor' ) ); ?>"><?php esc_html_e( 'Open it in Elementor', 'goboblo' ); ?></a>
					<?php else : ?>
						<?php esc_html_e( 'add the page to your Elementor templates. Nothing changes on your site until you use it.', 'goboblo' ); ?>
					<?php endif; ?>
				</p>
				<?php if ( ! $id ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="goboblo_elementor_template" />
						<?php wp_nonce_field( 'goboblo_elementor_template' ); ?>
						<?php submit_button( __( 'Add to Elementor templates', 'goboblo' ), 'secondary', 'submit', false ); ?>
					</form>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}
}
