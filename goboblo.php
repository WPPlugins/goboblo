<?php
/**
 * Plugin Name:       Goboblo
 * Description:       Put your Goboblo booking box, your events and your matches on your WordPress site with blocks or shortcodes.
 * Version:           0.1.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Goboblo
 * Author URI:        https://goboblo.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       goboblo
 * Domain Path:       /languages
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

define( 'GOBOBLO_VERSION', '0.1.1' );
define( 'GOBOBLO_FILE', __FILE__ );
define( 'GOBOBLO_DIR', plugin_dir_path( __FILE__ ) );
define( 'GOBOBLO_URL', plugin_dir_url( __FILE__ ) );

/*
 * Goboblo's addresses. Fixed on purpose (B-068): the booking box must load from
 * exactly the same host as the code restaurants already paste on their sites.
 */
define( 'GOBOBLO_BOOK_BASE', 'https://book.goboblo.com' );
define( 'GOBOBLO_API_BASE', 'https://api.goboblo.com' );

require_once GOBOBLO_DIR . 'includes/class-settings.php';
require_once GOBOBLO_DIR . 'includes/class-i18n.php';
require_once GOBOBLO_DIR . 'includes/class-client.php';
require_once GOBOBLO_DIR . 'includes/class-connect.php';
require_once GOBOBLO_DIR . 'includes/class-assets.php';
require_once GOBOBLO_DIR . 'includes/class-format.php';
require_once GOBOBLO_DIR . 'includes/class-events.php';
require_once GOBOBLO_DIR . 'includes/class-render.php';
require_once GOBOBLO_DIR . 'includes/class-render-events.php';
require_once GOBOBLO_DIR . 'includes/class-matches.php';
require_once GOBOBLO_DIR . 'includes/class-render-matches.php';
require_once GOBOBLO_DIR . 'includes/class-calendar.php';
require_once GOBOBLO_DIR . 'includes/class-render-calendar.php';
require_once GOBOBLO_DIR . 'includes/class-menu.php';
require_once GOBOBLO_DIR . 'includes/class-render-venue.php';
require_once GOBOBLO_DIR . 'includes/class-render-menu.php';
require_once GOBOBLO_DIR . 'includes/class-seo.php';
require_once GOBOBLO_DIR . 'includes/class-shortcodes.php';
require_once GOBOBLO_DIR . 'includes/class-blocks.php';
require_once GOBOBLO_DIR . 'includes/class-patterns.php';
require_once GOBOBLO_DIR . 'includes/class-palette.php';
require_once GOBOBLO_DIR . 'includes/class-lyktan.php';
require_once GOBOBLO_DIR . 'includes/class-admin.php';

Goboblo_Settings::init();
Goboblo_I18n::init();
Goboblo_Client::init();
Goboblo_Assets::init();
Goboblo_Events::init();
Goboblo_Seo::init();
Goboblo_Shortcodes::init();
Goboblo_Blocks::init();
Goboblo_Patterns::init();
Goboblo_Lyktan::init();
Goboblo_Connect::init();

/**
 * Elementor widgets (SPEC 3 §7.3). Everything for Elementor lives in elementor/ and is
 * loaded only once Elementor itself has loaded: without Elementor none of it runs.
 */
function goboblo_elementor() {
	require_once GOBOBLO_DIR . 'elementor/class-elementor.php';
	Goboblo_Elementor::load();
}
if ( did_action( 'elementor/loaded' ) ) {
	goboblo_elementor();
} else {
	add_action( 'elementor/loaded', 'goboblo_elementor' );
}

// Event pages: add the address rule and flush once on activation; remove it on deactivation.
register_activation_hook( __FILE__, array( 'Goboblo_Seo', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Goboblo_Seo', 'deactivate' ) );
// The daily check of the owner's word for the guests ("Request a table"): scheduled on
// activation (and on the first admin page load after an update), removed on deactivation.
register_activation_hook( __FILE__, array( 'Goboblo_Connect', 'schedule_wording' ) );
register_deactivation_hook( __FILE__, array( 'Goboblo_Connect', 'unschedule_wording' ) );

if ( is_admin() ) {
	Goboblo_Admin::init();
}
