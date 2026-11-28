<?php
/**
 * The events in WordPress' own sitemap (wp-sitemap-goboblo-1.xml): upcoming,
 * listed events that have their own page. Loaded only when WordPress builds its
 * sitemaps (the parent class exists then).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sitemap provider "goboblo".
 */
class Goboblo_Sitemap_Provider extends WP_Sitemaps_Provider {

	/**
	 * Name and type.
	 */
	public function __construct() {
		$this->name        = 'goboblo';
		$this->object_type = 'goboblo';
	}

	/**
	 * The addresses (all on page 1; a venue lists at most 50 events).
	 *
	 * @param int    $page_num       Page.
	 * @param string $object_subtype Not used.
	 * @return array
	 */
	public function get_url_list( $page_num, $object_subtype = '' ) {
		if ( function_exists( 'pll_default_language' ) ) {
			// Polylang also answers /<code>/wp-sitemap-goboblo-1.xml. This sitemap holds
			// every language's addresses already, so only the default language's answers.
			$lang = get_query_var( 'lang' );
			if ( is_string( $lang ) && '' !== $lang && pll_default_language() !== $lang ) {
				return array();
			}
		}
		return 1 === (int) $page_num ? Goboblo_Seo::sitemap_entries() : array();
	}

	/**
	 * One page when there are events, none otherwise (then it isn't in the index).
	 *
	 * @param string $object_subtype Not used.
	 * @return int
	 */
	public function get_max_num_pages( $object_subtype = '' ) {
		return empty( Goboblo_Seo::sitemap_entries() ) ? 0 : 1;
	}
}
