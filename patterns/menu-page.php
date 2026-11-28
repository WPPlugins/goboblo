<?php
/**
 * Pattern "Menu page" (W9): the venue's menu from Goboblo (the same menu as the QR menu at the
 * table: dishes, drinks with the glass price, prices in the venue's currency, sold out marked, the
 * allergy note) and the table button. Nothing is shown without a menu in Goboblo, and the button only
 * when the venue takes table bookings. The page's own title is the heading.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

return array(
	'title'         => _x( 'Menu page', 'pattern title', 'goboblo' ),
	'description'   => _x( 'Your menu from Goboblo with dishes, drinks and prices, and a Book a table button. It updates by itself.', 'pattern description', 'goboblo' ),
	'categories'    => array( Goboblo_Patterns::CATEGORY ),
	'keywords'      => array( _x( 'menu', 'pattern keyword', 'goboblo' ), _x( 'food', 'pattern keyword', 'goboblo' ), _x( 'drinks', 'pattern keyword', 'goboblo' ) ),
	'postTypes'     => array( 'page' ),
	'viewportWidth' => 800,
	'content'       => Goboblo_Lyktan::menu_pattern_content(),
);
