<?php
/**
 * HTML for the menu box (`goboblo/menu`, `[goboblo type="menu"]`, W9): the venue's own menu from
 * Goboblo (C6), in the form of the Goboblo website's Lyktan theme (LyktanMeny.astro): the
 * categories in the owner's order, each dish with its price in the venue's currency, the drinks
 * with the glass price next to the bottle's, a dish sold out today marked as such, the owner's
 * allergy note last, and the API's JSON-LD (a schema.org Menu).
 *
 * - Only when content/venue says the venue has a menu (`features.menu`) and the menu has dishes
 *   (Goboblo_Menu). Otherwise nothing at all: no heading, no empty box.
 * - `show`: the whole menu, only the food or only the drinks; `limit`: the first categories only.
 * - Called only through Goboblo_Render, so block, shortcode and Elementor widget give the same HTML.
 *   One box = one language (SPEC 3 §6b); the dishes are the owner's own texts, marked with the
 *   venue's language when it isn't the box's (WCAG 3.1.2).
 * - Fixed class names gb-menu* inside the boxes' gb-ev wrapper: the look is the designer's.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menu box HTML.
 */
class Goboblo_Render_Menu {

	/** What the box shows: everything, the food or the drinks. */
	const SHOWS = array( 'all', 'food', 'drinks' );

	/** Box counter, for unique ids on the page. */
	private static $count = 0;

	/**
	 * Forget the box counter (a new page; the tests).
	 */
	public static function reset() {
		self::$count = 0;
	}

	/**
	 * Cleans the menu box's arguments.
	 *
	 * @param array $a Raw arguments.
	 * @return array
	 */
	public static function args( array $a ) {
		return array(
			'venue' => isset( $a['venue'] ) && is_scalar( $a['venue'] ) ? trim( (string) $a['venue'] ) : '',
			'show'  => isset( $a['show'] ) && in_array( $a['show'], self::SHOWS, true ) ? $a['show'] : 'all',
			'limit' => Goboblo_Render_Events::whole( isset( $a['limit'] ) ? $a['limit'] : null, 0, Goboblo_Menu::MAX_CATEGORIES, 0 ),
			'level' => isset( $a['level'] ) && 'h3' === $a['level'] ? 3 : 2,
		) + Goboblo_Render_Events::look_args( $a );
	}

	/**
	 * The categories the box shows (the owner's order; `show` and `limit` applied).
	 *
	 * @param array $menu Goboblo_Menu::menu().
	 * @param array $args Clean args.
	 * @return array[]
	 */
	public static function pick( array $menu, array $args ) {
		$want = array(
			'food'   => 'mat',
			'drinks' => 'dryck',
		);
		$out  = array();
		foreach ( $menu['categories'] as $cat ) {
			if ( isset( $want[ $args['show'] ] ) && $want[ $args['show'] ] !== $cat['kind'] ) {
				continue;
			}
			$out[] = $cat;
		}
		return $args['limit'] > 0 ? array_slice( $out, 0, $args['limit'] ) : $out;
	}

	/**
	 * The menu box (inside Goboblo_I18n::draw()).
	 *
	 * @param string $key  Venue key.
	 * @param array  $args Clean args + box.
	 * @return string
	 */
	public static function menu( $key, array $args ) {
		$menu  = Goboblo_Menu::menu( $key );
		$cats  = $menu['ok'] ? self::pick( $menu, $args ) : array();
		$venue = Goboblo_Events::venue( $key );
		if ( ! $cats ) {
			return Goboblo_Render_Matches::previewing() ? Goboblo_Render::note_for_editors( 'goboblo_no_menu' ) : '';
		}
		$venue['locale']   = $menu['locale'];
		$venue['currency'] = $menu['currency'];
		$venue             = Goboblo_Render_Events::context( $venue, array(), isset( $args['box'] ) ? $args['box'] : null );
		Goboblo_Assets::enqueue_events();
		$id    = 'gb-menu-' . ( ++self::$count );
		$look  = Goboblo_Render_Events::look( $args, $venue, 'menu' );
		$own   = Goboblo_Render_Events::own_lang( $venue );
		$h     = 'h' . $args['level'];
		$html  = Goboblo_Render_Events::open( $args, $look, $id );
		if ( count( $cats ) > 1 ) {
			$html .= '<nav class="gb-menu__nav" aria-label="' . esc_attr__( 'Menu sections', 'goboblo' ) . '"><ul class="gb-menu__jump">';
			foreach ( $cats as $i => $cat ) {
				$html .= '<li><a href="#' . esc_attr( $id . '-' . ( $i + 1 ) ) . '"' . $own . '>' . esc_html( $cat['name'] ) . '</a></li>';
			}
			$html .= '</ul></nav>';
		}
		$html .= '<div class="gb-menu">';
		foreach ( $cats as $i => $cat ) {
			$cid   = $id . '-' . ( $i + 1 );
			$both  = 'dryck' === $cat['kind'] && self::two_prices( $cat );
			$html .= '<section class="gb-menu__group gb-menu__group--' . ( 'dryck' === $cat['kind'] ? 'drinks' : 'food' ) . '" id="' . esc_attr( $cid ) . '" aria-labelledby="' . esc_attr( $cid ) . '-h">'
				. '<' . $h . ' class="gb-menu__title" id="' . esc_attr( $cid ) . '-h"' . $own . '>' . esc_html( $cat['name'] ) . '</' . $h . '>'
				. ( '' !== $cat['desc'] ? '<p class="gb-menu__intro"' . $own . '>' . esc_html( $cat['desc'] ) . '</p>' : '' )
				. '<ul class="gb-menu__items">';
			foreach ( $cat['items'] as $item ) {
				$html .= self::item( $item, $venue, $both, $own );
			}
			$html .= '</ul></section>';
		}
		$html .= '</div>';
		if ( '' !== $menu['allergy'] ) {
			$html .= '<p class="gb-menu__allergy"' . $own . '>' . esc_html( $menu['allergy'] ) . '</p>';
		}
		// The JSON-LD describes the whole menu (the API's), once per venue and page: only when the
		// box shows the whole menu, so the structured data never lists dishes the page doesn't show.
		if ( $menu['ld'] && 'all' === $args['show'] && 0 === $args['limit'] ) {
			$html .= Goboblo_Render_Events::jsonld(
				array(
					'id' => 'menu:' . $key,
					'ld' => $menu['ld'],
				)
			);
		}
		return $html . '</div>';
	}

	/**
	 * Does any drink of the category have both a glass and a bottle price? Then each price says
	 * which it is ("glass", "bottle"); with one price the price stands alone.
	 *
	 * @param array $cat Clean category.
	 * @return bool
	 */
	private static function two_prices( array $cat ) {
		foreach ( $cat['items'] as $item ) {
			if ( $item['glass'] && $item['price'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One dish.
	 *
	 * @param array  $item  Clean dish.
	 * @param array  $venue Venue context (with the box: its locale).
	 * @param bool   $both  Label the drink prices (glass, bottle).
	 * @param string $own   ` lang="…"` for the owner's texts.
	 * @return string
	 */
	private static function item( array $item, array $venue, $both, $own ) {
		$prices = array();
		if ( $item['glass'] ) {
			$prices[] = '<span class="gb-menu__price gb-menu__price--glass">' . esc_html( Goboblo_Menu::money( $item['glass'], $venue['locale'] ) )
				. ( $both ? ' <small>' . esc_html_x( 'glass', 'menu: price of a glass', 'goboblo' ) . '</small>' : '' ) . '</span>';
		}
		if ( $item['price'] ) {
			$prices[] = '<span class="gb-menu__price">' . esc_html( Goboblo_Menu::money( $item['price'], $venue['locale'] ) )
				. ( $both && $item['glass'] ? ' <small>' . esc_html_x( 'bottle', 'menu: price of a bottle', 'goboblo' ) . '</small>' : '' ) . '</span>';
		}
		$tags = '';
		foreach ( $item['tags'] as $t ) {
			$tags .= '<span class="gb-menu__tag"' . $own . '>' . esc_html( $t ) . '</span>';
		}
		return '<li class="gb-menu__item' . ( $item['available'] ? '' : ' is-sold-out' ) . '">'
			. '<p class="gb-menu__row"><span class="gb-menu__name"' . $own . '>' . esc_html( $item['name'] ) . '</span>'
			. ( '' !== $tags ? ' <span class="gb-menu__tags">' . $tags . '</span>' : '' )
			. ( $item['available'] ? '' : ' <span class="gb-menu__sold">' . esc_html__( 'Sold out today', 'goboblo' ) . '</span>' )
			. ( $prices ? ' <span class="gb-menu__prices">' . implode( ' ', $prices ) . '</span>' : '' ) . '</p>'
			. ( '' !== $item['producer'] ? '<p class="gb-menu__producer"' . $own . '>' . esc_html( $item['producer'] ) . '</p>' : '' )
			. ( '' !== $item['desc'] ? '<p class="gb-menu__desc"' . $own . '>' . esc_html( $item['desc'] ) . '</p>' : '' )
			. '</li>';
	}
}
