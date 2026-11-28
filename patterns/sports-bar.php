<?php
/**
 * Pattern "Sports bar (Lyktan)" (W9, BRIEF-WP-LYKTAN-1113): a whole page in the form of Goboblo's
 * sports bar demo (demo.goboblo.com/lyktan): a big photo with the venue's name, a heading, a short
 * text and the table button; the next match with the countdown; what's on (the calendar of matches
 * and events, v2); the posters for what comes after it; the menu from Goboblo; hours, address and the map link; and the table button
 * once more. Every section with Goboblo data is hidden when there is nothing to show
 * (Goboblo_Lyktan::MARK). The content is built by Goboblo_Lyktan::pattern_content() (the same
 * sections as the Elementor template).
 *
 * The heading and the text are suggestions the owner writes over in the editor; the photos are our
 * defaults (no beer, no alcohol), changed with WordPress' own media picker. Pages only.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

return array(
	'title'           => _x( 'Sports bar (Lyktan)', 'pattern title', 'goboblo' ),
	'description'     => _x( 'A whole page for a sports bar: a big photo with your Book a table button, the next match with a countdown, a calendar of your matches and events, your menu, opening hours and address. A section with nothing to show stays hidden.', 'pattern description', 'goboblo' ),
	'categories'      => array( Goboblo_Patterns::CATEGORY ),
	'keywords'        => array( _x( 'sports bar', 'pattern keyword', 'goboblo' ), _x( 'matches', 'pattern keyword', 'goboblo' ), _x( 'menu', 'pattern keyword', 'goboblo' ), _x( 'front page', 'pattern keyword', 'goboblo' ) ),
	'postTypes'       => array( 'page' ),
	'viewportWidth'   => 1000,
	// The content (Goboblo_Lyktan::pattern_content()) is built only when it is needed: see Goboblo_Patterns::load().
	'filePath'        => GOBOBLO_DIR . 'patterns/content/sports-bar.php',
	'goboblo_content' => array( 'Goboblo_Lyktan', 'pattern_content' ),
	'goboblo_needs'   => Goboblo_Lyktan::BLOCKS,
);
