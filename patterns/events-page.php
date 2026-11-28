<?php
/**
 * Pattern "Events page" (SPEC 3 §7.1, the events page Johan approved 2026-11-09): a heading, a
 * short text and the events box with a featured event, filters and the box for bigger
 * groups. A page made from it is found as the events page (Goboblo_Events::events_page()), so
 * every event gets its own page.
 *
 * The heading and the text are WordPress' own blocks: the owner clicks and types, and they take
 * the theme's heading and text styles (a heading drawn by the box was as big as the page's own
 * title, or bigger). No group around them: classic themes pad, indent or pull out groups, each in
 * its own way (Astra, GeneratePress, Kadence). The class gb-ev-wide (assets/goboblo.css) gives the
 * two the wide box's edges in block themes; in classic themes it does nothing.
 *
 * Pages only: the plugin finds the events page among the site's pages.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

$goboblo_heading = esc_html_x( 'What’s on', 'pattern: events heading', 'goboblo' );
$goboblo_text    = esc_html_x( 'See what’s coming up and book your spot.', 'pattern: events page text', 'goboblo' );

return array(
	'title'         => _x( 'Events page', 'pattern title', 'goboblo' ),
	'description'   => _x( 'All your events on one page: a featured event, filters and a box for bigger groups. It updates by itself.', 'pattern description', 'goboblo' ),
	'categories'    => array( Goboblo_Patterns::CATEGORY ),
	'keywords'      => array( _x( 'events', 'pattern keyword', 'goboblo' ), _x( 'tickets', 'pattern keyword', 'goboblo' ), _x( 'calendar', 'pattern keyword', 'goboblo' ) ),
	'postTypes'     => array( 'page' ),
	'viewportWidth' => 880,
	'content'       => "<!-- wp:heading {\"className\":\"gb-ev-wide\"} -->\n<h2 class=\"wp-block-heading gb-ev-wide\">" . $goboblo_heading . "</h2>\n<!-- /wp:heading -->\n\n"
		. "<!-- wp:paragraph {\"className\":\"gb-ev-wide\"} -->\n<p class=\"gb-ev-wide\">" . $goboblo_text . "</p>\n<!-- /wp:paragraph -->\n\n"
		. Goboblo_Patterns::block(
			'goboblo/events',
			array(
				'featured'   => 'auto',
				'filters'    => true,
				'largeParty' => true,
			)
		),
);
