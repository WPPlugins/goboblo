<?php
/**
 * Pattern "What's on" (SPEC 3 §7.1, for the front page): a heading and the next few events in a
 * short list, and a "Book a table" button (the events box's own button, so it opens the venue's
 * booking box and never links to an address that could be wrong).
 *
 * The heading is WordPress' own block (the theme's heading, and the owner clicks and types), and
 * the list is not wide, so both sit in the page's text column like the owner's other sections. No
 * group around them: classic themes pad or indent groups, each in its own way (Astra indents the
 * list, GeneratePress takes 60 px from it on a phone). No colours, fonts or sizes of its own.
 *
 * The short list (no filters, at most a few events) is a section of another page: when a
 * site also has an events page, that page is the events page (Goboblo_Events::events_page()).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

$goboblo_heading = esc_html_x( 'What’s on', 'pattern: events heading', 'goboblo' );

return array(
	'title'         => _x( "What's on (for your front page)", 'pattern title', 'goboblo' ),
	'description'   => _x( 'Your next events in a short list, with a button to book a table.', 'pattern description', 'goboblo' ),
	'categories'    => array( Goboblo_Patterns::CATEGORY ),
	'keywords'      => array( _x( 'events', 'pattern keyword', 'goboblo' ), _x( 'front page', 'pattern keyword', 'goboblo' ), _x( 'home', 'pattern keyword', 'goboblo' ) ),
	'viewportWidth' => 640,
	'content'       => "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . $goboblo_heading . "</h2>\n<!-- /wp:heading -->\n\n"
		. Goboblo_Patterns::block(
			'goboblo/events',
			array(
				'align'             => '',
				'layout'            => 'list',
				'featured'          => 'none',
				'filters'           => false,
				'limit'             => 3,
				'largeParty'        => true,
				'largePartyHeading' => _x( 'Want to book a table?', 'pattern: front page button heading', 'goboblo' ),
			)
		),
);
