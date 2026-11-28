<?php
/**
 * Block patterns (SPEC 3 §7.1): ready pages in the category "Goboblo" of the block editor's
 * pattern picker. One file per pattern in patterns/, each returning the pattern's array for
 * register_block_pattern().
 *
 * A pattern uses only core blocks that WordPress 6.3 has and the plugin's own blocks, and no
 * colours, fonts or sizes of its own, so the page takes the site's look. It never names a venue:
 * the blocks then show the default venue, as a block added by hand does.
 *
 * W9 adds "Sports bar (Lyktan)" and "Menu page" (Goboblo_Lyktan builds their content). A pattern
 * is only registered when every Goboblo block in it exists, so a pattern for blocks that are not
 * there yet never reaches the picker.
 *
 * Patterns are a block editor thing: Elementor doesn't show them (see RAPPORT-W5.md).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pattern registration.
 */
class Goboblo_Patterns {

	/** The pattern category. */
	const CATEGORY = 'goboblo';

	/**
	 * The patterns, in the picker's order: file in patterns/ (without .php) = name after "goboblo/". v2: the
	 * whole pages first, the sports bar page leading, and the front page's section last (DUX-1112-WP-W5 B-3).
	 */
	const PATTERNS = array( 'sports-bar', 'events-page', 'book-a-table', 'menu-page', 'whats-on' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the category and the patterns.
	 */
	public static function register() {
		if ( ! function_exists( 'register_block_pattern' ) || ! function_exists( 'register_block_pattern_category' ) ) {
			return;
		}
		register_block_pattern_category(
			self::CATEGORY,
			array(
				'label'       => 'Goboblo',
				'description' => __( 'Ready pages and sections with your Goboblo events and booking box.', 'goboblo' ),
			)
		);
		foreach ( self::PATTERNS as $slug ) {
			$pattern = self::load( $slug );
			if ( $pattern ) {
				register_block_pattern( 'goboblo/' . $slug, $pattern );
			}
		}
	}

	/**
	 * A pattern's array from its file, or null when one of its Goboblo blocks is missing.
	 *
	 * A pattern whose content asks for the venue (W9's sports bar page) gives a file that prints it
	 * (`filePath`), the function that builds it (`goboblo_content`) and the Goboblo blocks it needs
	 * (`goboblo_needs`) instead of its content. WordPress 6.5+ includes that file only when the content
	 * is needed (the editor fetching the patterns), so no other request builds it (testare W9 B1). Before
	 * 6.5 the content is built here, by that function (nothing is printed, no output buffer).
	 *
	 * @param string $slug File name in patterns/ without .php.
	 * @return array|null
	 */
	public static function load( $slug ) {
		$file = GOBOBLO_DIR . 'patterns/' . $slug . '.php';
		if ( ! is_readable( $file ) ) {
			return null;
		}
		$pattern = require $file;
		if ( ! is_array( $pattern ) ) {
			return null;
		}
		$needs = isset( $pattern['goboblo_needs'] ) ? (array) $pattern['goboblo_needs'] : array();
		$build = isset( $pattern['goboblo_content'] ) && is_callable( $pattern['goboblo_content'] ) ? $pattern['goboblo_content'] : null;
		unset( $pattern['goboblo_needs'], $pattern['goboblo_content'] );
		if ( isset( $pattern['filePath'] ) && ( ! self::lazy() || ! is_readable( $pattern['filePath'] ) ) ) {
			$pattern['content'] = $build ? (string) call_user_func( $build ) : '';
			unset( $pattern['filePath'] );
		}
		if ( empty( $pattern['content'] ) && empty( $pattern['filePath'] ) ) {
			return null;
		}
		if ( isset( $pattern['content'] ) && preg_match_all( '#<!-- wp:(goboblo/[a-z0-9-]+)#', $pattern['content'], $m ) ) {
			$needs = array_merge( $needs, $m[1] );
		}
		$registry = WP_Block_Type_Registry::get_instance();
		foreach ( array_unique( $needs ) as $name ) {
			if ( ! $registry->is_registered( $name ) ) {
				return null;
			}
		}
		return $pattern;
	}

	/**
	 * Does WordPress build a pattern's content from its file only when it is needed (6.5+)?
	 *
	 * @return bool
	 */
	public static function lazy() {
		return version_compare( (string) get_bloginfo( 'version' ), '6.5', '>=' );
	}

	/**
	 * One of the plugin's blocks as block markup (a dynamic block: a comment with its settings,
	 * written the way the block editor writes it).
	 *
	 * @param string $name  Block name.
	 * @param array  $attrs Settings.
	 * @return string
	 */
	public static function block( $name, array $attrs = array() ) {
		return serialize_block(
			array(
				'blockName'    => $name,
				'attrs'        => $attrs,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	}
}
