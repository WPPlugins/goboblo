<?php
/**
 * The venue's menu from Goboblo's content API (C6, 2026-11-13): `content/menu`, the same menu as
 * the QR menu at the table and the venue's Goboblo website (W9: "Menyn tas från goboblo").
 *
 * - Asked for only when content/venue says the venue has a menu (`features.menu === true`, C5).
 *   A missing field (an older API) means no menu: nothing is asked and nothing is drawn.
 * - Read through Goboblo_Client::read(), as the events and the matches: cached for as long as the
 *   API says, an expired answer shown at once inside its stale-while-revalidate window and
 *   refreshed in the background, and the last good answer kept for 24 h. An address the API
 *   doesn't have (an older API, a rollback: a 404 without the contract's `unknown_key`) counts as
 *   "can't reach": the backup is used when there is one, otherwise nothing is drawn.
 * - Every category and every dish is checked field by field against the contract
 *   (MenuCategorySchema, MenuItemSchema; lesson 1388/1392): a dish with a field of the wrong kind
 *   is left out, a category without a dish that can be drawn is left out, the rest is drawn.
 *   One bad dish never breaks the menu.
 * - No business logic: the prices come ready from the API (minor units and currency), the order is
 *   the owner's, a dish sold out today stays on the menu marked as sold out. The JSON-LD (a
 *   schema.org Menu) is the API's own, printed only when it has the shape the API sends.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menu data.
 */
class Goboblo_Menu {

	/** The API's kinds of category (MenuKindSchema). */
	const KINDS = array( 'mat', 'dryck' );

	/** The most categories and dishes per category that are drawn (a menu, not a database). */
	const MAX_CATEGORIES = 60;
	const MAX_ITEMS      = 200;

	/**
	 * The venue's menu.
	 *
	 * @param string $key Venue key.
	 * @return array ok (bool: there is a menu to draw), closed, locale, timezone, currency,
	 *               categories (clean), allergy (string), ld (array|null), source, asked (bool:
	 *               the API was asked, i.e. the venue says it has a menu).
	 */
	public static function menu( $key ) {
		$venue = Goboblo_Events::venue( $key );
		$out   = array(
			'ok'         => false,
			'closed'     => $venue['closed'],
			'locale'     => $venue['locale'],
			'timezone'   => $venue['timezone'],
			'currency'   => $venue['currency'],
			'categories' => array(),
			'allergy'    => '',
			'ld'         => null,
			'source'     => 'none',
			'asked'      => false,
		);
		if ( $venue['closed'] || empty( $venue['features']['menu'] ) ) {
			return $out;
		}
		$out['asked'] = true;
		$res          = Goboblo_Client::read( '/v1/public/content/menu', array( 'key' => $key ) );
		if ( ! $res['ok'] || ! is_array( $res['data'] ) ) {
			return $out;
		}
		$data = $res['data'];
		$env  = isset( $data['venue'] ) && is_array( $data['venue'] ) ? $data['venue'] : array();
		if ( isset( $env['closed'] ) && true === $env['closed'] ) {
			$out['closed'] = true;
			return $out;
		}
		if ( isset( $env['locale'] ) ) {
			$out['locale'] = Goboblo_Format::clean_locale( $env['locale'] );
		}
		if ( isset( $env['currency'] ) ) {
			$out['currency'] = Goboblo_Events::clean_currency( $env['currency'] );
		}
		$out['source'] = $res['source'];
		$cats          = isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : array();
		foreach ( array_slice( array_values( $cats ), 0, self::MAX_CATEGORIES ) as $raw ) {
			$cat = self::clean_category( $raw );
			if ( $cat ) {
				$out['categories'][] = $cat;
			}
		}
		if ( ! $out['categories'] ) {
			return $out;
		}
		$out['ok']      = true;
		$out['allergy'] = isset( $data['allergyInfo'] ) && is_string( $data['allergyInfo'] ) ? trim( $data['allergyInfo'] ) : '';
		$out['ld']      = self::clean_ld( isset( $data['structuredData'] ) ? $data['structuredData'] : null );
		return $out;
	}

	/**
	 * A text that is a string or null: the trimmed string ('' for null or missing), false when it
	 * is of the wrong kind.
	 *
	 * @param array  $a The object.
	 * @param string $k Field.
	 * @return string|false
	 */
	private static function text_or_null( array $a, $k ) {
		if ( ! array_key_exists( $k, $a ) || null === $a[ $k ] ) {
			return '';
		}
		return is_string( $a[ $k ] ) ? trim( $a[ $k ] ) : false;
	}

	/**
	 * A price (MenuPriceSchema): minor units above zero, a currency, the API's text. null when
	 * missing or null; false when of the wrong shape.
	 *
	 * @param mixed $p Raw.
	 * @return array|null|false array( minor, currency, formatted ).
	 */
	public static function clean_price( $p ) {
		if ( null === $p ) {
			return null;
		}
		if ( ! is_array( $p ) || ! isset( $p['minor'], $p['currency'] ) || ! is_int( $p['minor'] ) || $p['minor'] <= 0 || ! is_string( $p['currency'] ) || ! preg_match( '/^[A-Z]{3}$/', $p['currency'] ) ) {
			return false;
		}
		$formatted = isset( $p['formatted'] ) && is_string( $p['formatted'] ) ? trim( $p['formatted'] ) : '';
		return array(
			'minor'     => $p['minor'],
			'currency'  => $p['currency'],
			'formatted' => $formatted,
		);
	}

	/**
	 * One dish (MenuItemSchema), cleaned. null when it can't be drawn as the API meant it.
	 *
	 * @param mixed $i     Raw.
	 * @param bool  $drink In a drinks category (only there a glass price is kept).
	 * @return array|null
	 */
	public static function clean_item( $i, $drink = false ) {
		if ( ! is_array( $i ) || ! isset( $i['name'] ) || ! is_string( $i['name'] ) || '' === trim( $i['name'] ) ) {
			return null;
		}
		$desc     = self::text_or_null( $i, 'description' );
		$producer = self::text_or_null( $i, 'producer' );
		$price    = self::clean_price( array_key_exists( 'price', $i ) ? $i['price'] : null );
		$glass    = self::clean_price( array_key_exists( 'glassPrice', $i ) ? $i['glassPrice'] : null );
		if ( false === $desc || false === $producer || false === $price || false === $glass ) {
			return null;
		}
		if ( array_key_exists( 'available', $i ) && ! is_bool( $i['available'] ) ) {
			return null;
		}
		$tags = array();
		if ( array_key_exists( 'tags', $i ) ) {
			if ( ! is_array( $i['tags'] ) ) {
				return null;
			}
			foreach ( $i['tags'] as $t ) {
				if ( is_string( $t ) && '' !== trim( $t ) ) {
					$tags[] = trim( $t );
				}
			}
			$tags = array_slice( array_values( array_unique( $tags ) ), 0, 8 );
		}
		return array(
			'name'      => trim( $i['name'] ),
			'desc'      => $desc,
			'price'     => $price,
			// The glass price only in a drinks category (the contract's rule), and never alone
			// standing in for a missing price of the wrong kind.
			'glass'     => $drink ? $glass : null,
			'producer'  => $producer,
			'tags'      => $tags,
			'available' => ! array_key_exists( 'available', $i ) || true === $i['available'],
		);
	}

	/**
	 * One category (MenuCategorySchema), cleaned. null when it has no dish that can be drawn.
	 *
	 * @param mixed $c Raw.
	 * @return array|null name, desc, kind, items.
	 */
	public static function clean_category( $c ) {
		if ( ! is_array( $c ) || ! isset( $c['name'], $c['items'] ) || ! is_string( $c['name'] ) || '' === trim( $c['name'] ) || ! is_array( $c['items'] ) ) {
			return null;
		}
		$desc = self::text_or_null( $c, 'description' );
		if ( false === $desc ) {
			return null;
		}
		// A kind the plugin doesn't know (a future value) is drawn as food, as the API does for a
		// Menydags category; a kind of the wrong type leaves the category out.
		if ( array_key_exists( 'kind', $c ) && ! is_string( $c['kind'] ) ) {
			return null;
		}
		$kind  = isset( $c['kind'] ) && in_array( $c['kind'], self::KINDS, true ) ? $c['kind'] : 'mat';
		$items = array();
		foreach ( array_slice( array_values( $c['items'] ), 0, self::MAX_ITEMS ) as $raw ) {
			$item = self::clean_item( $raw, 'dryck' === $kind );
			if ( $item ) {
				$items[] = $item;
			}
		}
		if ( ! $items ) {
			return null;
		}
		return array(
			'name'  => trim( $c['name'] ),
			'desc'  => $desc,
			'kind'  => $kind,
			'items' => $items,
		);
	}

	/**
	 * The menu's JSON-LD, only when it is the API's schema.org Menu (the shape the API sends: a
	 * typed node of plain data, @type "Menu"). Otherwise null: no JSON-LD, the menu is still drawn.
	 *
	 * @param mixed $ld Raw structuredData.
	 * @return array|null
	 */
	public static function clean_ld( $ld ) {
		$ld = Goboblo_Matches::clean_ld( $ld );
		return is_array( $ld ) && isset( $ld['@type'] ) && 'Menu' === $ld['@type'] && ! isset( $ld['@graph'] ) ? $ld : null;
	}

	/**
	 * A price as the guest reads it, in the box's locale: the plugin's own formatter (the events'
	 * prices are written the same way), or the API's text when the formatter has none.
	 *
	 * @param array  $price  Clean price.
	 * @param string $locale The box's locale.
	 * @return string
	 */
	public static function money( array $price, $locale ) {
		$out = Goboblo_Format::money( $locale, $price['minor'], $price['currency'] );
		return is_string( $out ) && '' !== $out ? $out : $price['formatted'];
	}
}
