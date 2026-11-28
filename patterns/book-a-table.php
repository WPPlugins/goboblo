<?php
/**
 * Pattern "Book a table" (SPEC 3 §7.1): a heading, a short text and the booking box (W1's frame,
 * byte for byte the dashboard's code).
 *
 * The heading says more than "Book a table": a page made from this pattern is usually called
 * that, and the theme prints the page's title right above it.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

$goboblo_heading = esc_html_x( 'Book your table here', 'pattern: book a table heading', 'goboblo' );
$goboblo_text    = esc_html_x( 'Choose a day, a time and how many people are coming.', 'pattern: book a table text', 'goboblo' );

return array(
	'title'         => _x( 'Book a table', 'pattern title', 'goboblo' ),
	'description'   => _x( 'A heading, a short text and your booking box.', 'pattern description', 'goboblo' ),
	'categories'    => array( Goboblo_Patterns::CATEGORY ),
	'keywords'      => array( _x( 'booking', 'pattern keyword', 'goboblo' ), _x( 'reservation', 'pattern keyword', 'goboblo' ), _x( 'table', 'pattern keyword', 'goboblo' ) ),
	'viewportWidth' => 640,
	'content'       => "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . $goboblo_heading . "</h2>\n<!-- /wp:heading -->\n\n"
		. "<!-- wp:paragraph -->\n<p>" . $goboblo_text . "</p>\n<!-- /wp:paragraph -->\n\n"
		. Goboblo_Patterns::block( 'goboblo/booking' ),
);
