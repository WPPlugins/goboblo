<?php
/**
 * The settings page "Goboblo" (own menu item). Looks like the sketch's "Connect
 * the site": a card with the Goboblo mark, "Connect your venue", a plum main
 * button and the row "No passwords stored · Works with your theme · Takes under
 * a minute". Until W5 the main button adds a pasted key, and "Connect with
 * Goboblo" is a quiet "One-click connect is coming" line.
 * Once connected: "Connected to <venue>", the venues and the blocks you can use.
 *
 * Every change goes through admin-post.php: each handler checks manage_options and the
 * form's nonce (check_admin_referer()) before it reads anything the form sent.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
class Goboblo_Admin {

	const SLUG = 'goboblo';

	/**
	 * What wp_kses() keeps of a pasted website code: the frame's and the link's address, where the
	 * key is (Goboblo_Connect::extract_key()). Everything else becomes plain text.
	 */
	const PASTE_HTML = array(
		'iframe' => array( 'src' => true ),
		'a'      => array( 'href' => true ),
	);

	/** Page hook suffix, set when the menu is added. */
	private static $hook = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GOBOBLO_FILE ), array( __CLASS__, 'action_links' ) );
		foreach ( array( 'add', 'remove', 'default', 'refresh', 'options', 'make_page' ) as $action ) {
			add_action( 'admin_post_goboblo_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	/**
	 * Adds the "Goboblo" menu item.
	 */
	public static function menu() {
		self::$hook = (string) add_menu_page(
			'Goboblo',
			'Goboblo',
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'page' ),
			'dashicons-calendar-alt'
		);
	}

	/**
	 * The page's small CSS file, only on this page.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function styles( $hook ) {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'goboblo-admin', GOBOBLO_URL . 'assets/admin.css', array(), GOBOBLO_VERSION );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'goboblo' ) . '</a>' );
		return $links;
	}

	/**
	 * Address of the settings page.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/*
	 * ── Actions (admin-post.php) ──────────────────────────────────────────────
	 */

	/**
	 * Stops anyone without manage_options (403). Every handler calls it first, then checks
	 * its form's nonce with check_admin_referer(), then reads the form.
	 */
	private static function require_manage() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change Goboblo settings.', 'goboblo' ), 403 );
		}
	}

	/**
	 * Back to the page with a message code.
	 *
	 * @param string $code Message code.
	 * @param string $key  Venue the message is about.
	 */
	private static function back( $code, $key = '' ) {
		$args = array( 'goboblo_msg' => $code );
		if ( '' !== $key ) {
			$args['goboblo_venue'] = $key;
		}
		wp_safe_redirect( self::page_url( $args ) );
		exit;
	}

	/**
	 * Add a venue from a pasted key or booking link.
	 */
	public static function handle_add() {
		self::require_manage();
		check_admin_referer( 'goboblo_add' );
		$raw = '';
		if ( isset( $_POST['goboblo_key'] ) && is_string( $_POST['goboblo_key'] ) ) {
			// The owner pastes the website code (a frame), the booking link or the key. wp_kses() keeps only
			// the frame's and the link's address of it (PASTE_HTML); Goboblo_Connect::extract_key() then takes
			// the 24-character key out, and nothing else is saved or shown.
			$raw = substr( wp_kses( wp_unslash( $_POST['goboblo_key'] ), self::PASTE_HTML ), 0, 4000 );
		}
		$result = Goboblo_Connect::add_venue( $raw );
		self::back( $result['code'], $result['venue'] ? $result['venue']['key'] : '' );
	}

	/**
	 * Remove a venue.
	 */
	public static function handle_remove() {
		self::require_manage();
		check_admin_referer( 'goboblo_remove' );
		$key = isset( $_POST['goboblo_venue'] ) ? Goboblo_Settings::sanitize_key( sanitize_text_field( wp_unslash( $_POST['goboblo_venue'] ) ) ) : '';
		self::back( Goboblo_Connect::remove_venue( $key ) );
	}

	/**
	 * Make a venue the default.
	 */
	public static function handle_default() {
		self::require_manage();
		check_admin_referer( 'goboblo_default' );
		$key = isset( $_POST['goboblo_venue'] ) ? Goboblo_Settings::sanitize_key( sanitize_text_field( wp_unslash( $_POST['goboblo_venue'] ) ) ) : '';
		self::back( Goboblo_Connect::set_default( $key ), $key );
	}

	/**
	 * Read a venue's name and language again from Goboblo.
	 */
	public static function handle_refresh() {
		self::require_manage();
		check_admin_referer( 'goboblo_refresh' );
		$key = isset( $_POST['goboblo_venue'] ) ? Goboblo_Settings::sanitize_key( sanitize_text_field( wp_unslash( $_POST['goboblo_venue'] ) ) ) : '';
		self::back( Goboblo_Connect::refresh_venue( $key ), $key );
	}

	/**
	 * Save the other settings.
	 */
	public static function handle_options() {
		self::require_manage();
		check_admin_referer( 'goboblo_options' );
		$settings           = Goboblo_Settings::get();
		$settings['credit'] = ! empty( $_POST['goboblo_credit'] );
		// The event fields are only on the form when there is a venue; keep them otherwise.
		if ( isset( $_POST['goboblo_event_fields'] ) ) {
			$settings['event_pages'] = ! empty( $_POST['goboblo_event_pages'] );
			$base                    = isset( $_POST['goboblo_event_base'] ) ? Goboblo_Settings::sanitize_event_base( sanitize_text_field( wp_unslash( $_POST['goboblo_event_base'] ) ) ) : '';
			// Empty = the usual word for the site's language, locked here.
			$settings['event_base'] = '' !== $base ? $base : Goboblo_Settings::default_event_base();
			$chosen                 = isset( $_POST['goboblo_events_page'] ) ? absint( $_POST['goboblo_events_page'] ) : 0;
			// Only a page with an events box can be the events page; anything else means
			// "find it by itself".
			$settings['events_page'] = in_array( $chosen, Goboblo_Events::pages_with_boxes(), true ) ? $chosen : 0;
		}
		Goboblo_Settings::save( $settings );
		Goboblo_Events::forget_page();
		if ( get_option( Goboblo_Seo::SIG_OPTION ) !== Goboblo_Seo::signature() ) {
			// The event pages' address changed: write the rules now, in this admin
			// request, never later in a guest's page view.
			Goboblo_Seo::flush_now();
		}
		self::back( 'saved' );
	}

	/**
	 * The ready pages "Make this page" offers (v2): page → array( title, what it has ), in the order they are
	 * shown, the first one with the filled button (pages_card()). What the default venue has decides the
	 * order (design-ux M1, 2026-11-17), from what the site has saved (wp-admin never waits for Goboblo):
	 * a venue with matches gets the sports bar page first, which has the booking in it too. Any other venue,
	 * and one whose offer is not known yet, gets "Book a table" first, then the menu.
	 *
	 * @return array[]
	 */
	public static function ready_pages() {
		$pages = array(
			'sports-bar' => array( __( 'Sports bar page', 'goboblo' ), __( 'Big photo, next match, the calendar, menu, hours and address.', 'goboblo' ) ),
			'calendar'   => array( __( 'Matches and events', 'goboblo' ), __( 'A calendar your guests can flip through, day by day.', 'goboblo' ) ),
			// The page's own title (the pattern's, page_content()): "Book a table" has no text without a context.
			'book'       => array( _x( 'Book a table', 'pattern title', 'goboblo' ), __( 'Your booking box on a page of its own.', 'goboblo' ) ),
			'menu'       => array( __( 'Menu', 'goboblo' ), __( 'The same menu as at the table, with prices.', 'goboblo' ) ),
		);
		$facts = Goboblo_Lyktan::facts( false );
		if ( $facts && $facts['matches'] ) {
			return $pages;
		}
		$restaurant = array();
		foreach ( array( 'book', 'menu', 'calendar', 'sports-bar' ) as $page ) {
			$restaurant[ $page ] = $pages[ $page ];
		}
		return $restaurant;
	}

	/**
	 * A ready page's title and content (block markup), in the site's language with American words for
	 * a venue in the USA (Goboblo_Lyktan::text_box(), as the sports bar page's own texts). Built from
	 * what the site has saved: wp-admin never waits for Goboblo.
	 *
	 * @param string $page sports-bar | calendar | book | menu.
	 * @return array|null array( title, content ), null for an unknown page.
	 */
	public static function page_content( $page ) {
		if ( ! isset( self::ready_pages()[ $page ] ) ) {
			return null;
		}
		return Goboblo_I18n::in_box(
			Goboblo_Lyktan::text_box(),
			function () use ( $page ) {
				$venue = Goboblo_Lyktan::default_venue();
				switch ( $page ) {
					case 'sports-bar':
						return array( $venue ? $venue['name'] : __( 'Sports bar page', 'goboblo' ), Goboblo_Lyktan::pattern_content() );
					case 'calendar':
						return array( __( 'Matches and events', 'goboblo' ), Goboblo_Patterns::block( 'goboblo/calendar' ) );
					case 'book':
						$pattern = include GOBOBLO_DIR . 'patterns/book-a-table.php';
						return array( _x( 'Book a table', 'pattern title', 'goboblo' ), is_array( $pattern ) && isset( $pattern['content'] ) ? $pattern['content'] : Goboblo_Patterns::block( 'goboblo/booking' ) );
				}
				return array( _x( 'The menu', 'sports bar page', 'goboblo' ), Goboblo_Lyktan::menu_pattern_content() );
			}
		);
	}

	/**
	 * "Make this page": a new draft page with the ready page's blocks, opened in the editor so the
	 * owner looks before publishing. Nothing is published and no other page is touched.
	 */
	public static function handle_make_page() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'goboblo' ), 403 );
		}
		check_admin_referer( 'goboblo_make_page' );
		$page = isset( $_POST['goboblo_page'] ) ? sanitize_key( wp_unslash( $_POST['goboblo_page'] ) ) : '';
		$id   = self::make_page( $page );
		if ( ! $id ) {
			self::back( 'page_failed' );
		}
		wp_safe_redirect( admin_url( 'post.php?post=' . (int) $id . '&action=edit' ) );
		exit;
	}

	/**
	 * Makes a ready page as a draft: its title and blocks (page_content()). The sports bar page gets the
	 * theme's own page choices so it starts with its photo at full width: in GeneratePress "No Sidebars"
	 * and "Full Width" (Fable's B7, the coordinator's yes 2026-11-15), in Kadence "Unboxed", "Fullwidth"
	 * and the content's vertical padding "Bottom Only" (design-ux B2, 2026-11-16). Only the page made
	 * here, and the owner can change them.
	 *
	 * @param string $page sports-bar | calendar | book | menu.
	 * @return int The new page's id, 0 when it could not be made.
	 */
	public static function make_page( $page ) {
		$made = self::page_content( $page );
		if ( null === $made ) {
			return 0;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $made[0],
				'post_content' => $made[1],
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		if ( 'sports-bar' === $page && 'generatepress' === get_template() ) {
			// GeneratePress shows a sidebar by default and the page would stand in about 740 px: the sports bar
			// page gets the theme's own page choices "No Sidebars" and "Full Width", which the owner can change.
			update_post_meta( (int) $id, '_generate-sidebar-layout-meta', 'no-sidebar' );
			update_post_meta( (int) $id, '_generate-full-width-content', 'true' );
		} elseif ( 'sports-bar' === $page && 'kadence' === get_template() ) {
			// Kadence puts the content in a box with space above it (a grey band and a white strip over the
			// photo): the theme's own page choices Content Style "Unboxed", Layout "Fullwidth" and Content
			// Vertical Padding "Bottom Only" (no space at the top). Kadence's own fields, read in the theme
			// (inc/components/layout/component.php); the owner can change them in the page's settings.
			update_post_meta( (int) $id, '_kad_post_content_style', 'unboxed' );
			update_post_meta( (int) $id, '_kad_post_layout', 'fullwidth' );
			update_post_meta( (int) $id, '_kad_post_vertical_padding', 'bottom' );
		}
		return (int) $id;
	}

	/*
	 * ── The page ──────────────────────────────────────────────────────────────
	 */

	/**
	 * Language names, in their own language (no flags).
	 *
	 * @param string $lang Language code or "auto".
	 * @return string
	 */
	public static function lang_name( $lang ) {
		$names = array(
			'sv' => 'Svenska',
			'en' => 'English',
			'no' => 'Norsk',
			'da' => 'Dansk',
			'de' => 'Deutsch',
		);
		return isset( $names[ $lang ] ) ? $names[ $lang ] : __( 'The guest\'s own language', 'goboblo' );
	}

	/**
	 * The message for a code from the address (unknown codes show nothing).
	 *
	 * @param string $code Code.
	 * @param string $name Venue name.
	 * @return array|null array( type, text ).
	 */
	private static function message( $code, $name ) {
		switch ( $code ) {
			case 'added':
				/* translators: %s: venue name. */
				return array( 'success', sprintf( __( 'Done. %s is connected.', 'goboblo' ), $name ) );
			case 'exists':
				/* translators: %s: venue name. */
				return array( 'info', sprintf( __( '%s is already connected.', 'goboblo' ), $name ) );
			case 'invalid_key':
				return array( 'error', __( 'That doesn\'t look like a venue key. A key is 24 letters and numbers. You can also paste your booking link.', 'goboblo' ) );
			case 'not_found':
				return array( 'error', __( 'Goboblo doesn\'t know that key. Check that you copied all of it.', 'goboblo' ) );
			case 'unavailable':
				return array( 'error', __( 'We couldn\'t reach Goboblo just now. Try again in a minute.', 'goboblo' ) );
			case 'too_many':
				/* translators: %d: most venues one site can have. */
				return array( 'error', sprintf( __( 'You can connect up to %d venues.', 'goboblo' ), Goboblo_Settings::MAX_VENUES ) );
			case 'removed':
				return array( 'success', __( 'The venue is removed from this site.', 'goboblo' ) );
			case 'default':
				/* translators: %s: venue name. */
				return array( 'success', sprintf( __( '%s is now the default venue.', 'goboblo' ), $name ) );
			case 'refreshed':
				/* translators: %s: venue name. */
				return array( 'success', sprintf( __( '%s is updated from Goboblo.', 'goboblo' ), $name ) );
			case 'saved':
				return array( 'success', __( 'Settings saved.', 'goboblo' ) );
			case 'page_failed':
				return array( 'error', __( 'The page could not be made. Try again.', 'goboblo' ) );
			case 'unknown':
				return array( 'error', __( 'That venue isn\'t connected to this site.', 'goboblo' ) );
			// W9: the sports bar page in Elementor's templates.
			case 'template_added':
				return array( 'success', __( 'Done. The sports bar page is in your Elementor templates. In Elementor, click the folder icon and choose My Templates.', 'goboblo' ) );
			case 'template_exists':
				return array( 'info', __( 'The sports bar page is already in your Elementor templates.', 'goboblo' ) );
			case 'template_no_elementor':
				return array( 'error', __( 'Elementor 3.20 or newer must be active to add the page to its templates.', 'goboblo' ) );
			case 'template_failed':
				return array( 'error', __( 'Elementor didn\'t save the template. Try again, or use the pattern in the block editor.', 'goboblo' ) );
		}
		return null;
	}

	/**
	 * Renders the settings page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'goboblo' ), 403 );
		}

		$settings = Goboblo_Settings::get();
		$venues   = $settings['venues'];

		// From the address only what the page shows: a message code from a fixed list, and a saved venue's
		// name or the question "Remove …?" (removing needs its form's nonce). Nothing is changed here.
		$code       = isset( $_GET['goboblo_msg'] ) ? sanitize_key( wp_unslash( $_GET['goboblo_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: a message code from a fixed list.
		$about_key  = isset( $_GET['goboblo_venue'] ) ? Goboblo_Settings::sanitize_key( sanitize_text_field( wp_unslash( $_GET['goboblo_venue'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: the saved venue a message is about.
		$remove_key = isset( $_GET['goboblo_confirm_remove'] ) ? Goboblo_Settings::sanitize_key( sanitize_text_field( wp_unslash( $_GET['goboblo_confirm_remove'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: asks "Remove …?", the form below has its own nonce.

		$about   = '' !== $about_key ? Goboblo_Settings::venue( $about_key ) : null;
		$message = self::message( $code, $about ? $about['name'] : '' );
		$failed  = in_array( $code, array( 'invalid_key', 'not_found', 'unavailable', 'too_many' ), true );
		$remove  = '' !== $remove_key ? Goboblo_Settings::venue( $remove_key ) : null;
		?>
		<div class="wrap goboblo-admin">
			<h1>Goboblo</h1>

			<?php if ( $message ) : ?>
				<div class="notice notice-<?php echo esc_attr( $message[0] ); ?>" role="<?php echo esc_attr( 'error' === $message[0] ? 'alert' : 'status' ); ?>">
					<p><?php echo esc_html( $message[1] ); ?></p>
				</div>
			<?php endif; ?>

			<?php
			if ( $remove ) {
				self::confirm_remove( $remove );
			}
			if ( empty( $venues ) ) {
				self::connect_card( $failed );
			} else {
				self::venues_card( $settings, $failed );
				self::pages_card();
				Goboblo_Lyktan::admin_card();
				self::blocks_card();
				self::options_card( $settings );
			}
			?>
		</div>
		<?php
	}

	/**
	 * The Goboblo mark at the top of a card.
	 */
	private static function brand() {
		?>
		<p class="goboblo-brand"><span class="goboblo-brand__mark" aria-hidden="true">g</span><span>Goboblo</span></p>
		<?php
	}

	/**
	 * The paste form: website code, booking link or just the key.
	 *
	 * @param bool $primary The plum main button (the main way in until W5).
	 */
	private static function paste_fields( $primary ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="goboblo-paste__form">
			<input type="hidden" name="action" value="goboblo_add" />
			<?php wp_nonce_field( 'goboblo_add' ); ?>
			<label for="goboblo-key"><?php esc_html_e( 'Paste your venue key', 'goboblo' ); ?></label>
			<div class="goboblo-paste__row">
				<input type="text" id="goboblo-key" name="goboblo_key" class="regular-text code" autocomplete="off" spellcheck="false" required aria-describedby="goboblo-key-help" />
				<button type="submit" class="<?php echo esc_attr( $primary ? 'button button-primary goboblo-button' : 'button button-secondary' ); ?>"><?php esc_html_e( 'Add venue', 'goboblo' ); ?></button>
			</div>
			<p class="description" id="goboblo-key-help"><?php echo esc_html( self::paste_help() ); ?></p>
		</form>
		<?php
	}

	/**
	 * The help under the key field. It names the question in Goboblo's settings, which says "reservation box"
	 * for a venue in the USA: then the American words (Goboblo_I18n::US), for an admin who reads English.
	 * Before a venue is added its country is not known, and the usual words stand.
	 *
	 * @return string
	 */
	private static function paste_help() {
		$help  = function () {
			return __( 'In Goboblo: Settings → "What do your booking box and widgets look like?" → Share. Press Copy next to "Website code" and paste it here. The booking link, or just the key (24 letters and numbers), works too. We check it with Goboblo before saving.', 'goboblo' );
		};
		$venue = Goboblo_Lyktan::default_venue();
		if ( $venue && 'US' === strtoupper( (string) $venue['country'] ) && 'en' === Goboblo_I18n::from_locale( determine_locale() ) ) {
			return Goboblo_I18n::in_box(
				array(
					'lang'   => 'en',
					'region' => 'US',
				),
				$help
			);
		}
		return $help();
	}

	/**
	 * The paste form behind a fold-out.
	 *
	 * @param string $summary Text on the fold-out.
	 * @param bool   $open    Open the fold-out.
	 */
	private static function paste_form( $summary, $open ) {
		?>
		<details class="goboblo-paste"<?php echo esc_attr( $open ? ' open' : '' ); ?>>
			<summary><?php echo esc_html( $summary ); ?></summary>
			<?php self::paste_fields( false ); ?>
		</details>
		<?php
	}

	/**
	 * Not connected yet: "Connect your venue".
	 *
	 * Until the connect page exists (W5), pasting the key is the main way in, with
	 * the plum button. "Connect with Goboblo" is only a quiet line saying it is on
	 * its way. With the filter `goboblo_connect_enabled` on, the sketch's layout
	 * applies: the plum "Connect with Goboblo" button, and "Paste a venue key
	 * instead" behind a fold-out.
	 *
	 * @param bool $failed The last try failed (keep the form open).
	 */
	private static function connect_card( $failed ) {
		$enabled = Goboblo_Connect::enabled();
		?>
		<div class="card goboblo-card">
			<?php self::brand(); ?>
			<h2><?php esc_html_e( 'Connect your venue', 'goboblo' ); ?></h2>
			<p><?php esc_html_e( 'Show your Goboblo booking box on this site. Guests book a table right on your page, and the booking goes straight into Goboblo.', 'goboblo' ); ?></p>
			<?php if ( $enabled ) : ?>
				<p class="goboblo-connect">
					<a class="button button-primary goboblo-button" href="<?php echo esc_url( Goboblo_Connect::connect_url() ); ?>"><?php esc_html_e( 'Connect with Goboblo', 'goboblo' ); ?></a>
				</p>
				<?php self::paste_form( __( 'Paste a venue key instead', 'goboblo' ), $failed ); ?>
			<?php else : ?>
				<?php self::paste_fields( true ); ?>
				<p class="goboblo-soon goboblo-coming"><?php esc_html_e( 'One-click connect is coming.', 'goboblo' ); ?></p>
			<?php endif; ?>
			<ul class="goboblo-facts">
				<li><?php esc_html_e( 'No passwords stored', 'goboblo' ); ?></li>
				<li><?php esc_html_e( 'Works with your theme', 'goboblo' ); ?></li>
				<li><?php esc_html_e( 'Takes under a minute', 'goboblo' ); ?></li>
			</ul>
		</div>
		<?php
	}

	/**
	 * Connected: "Connected to <venue>" and the venue list.
	 *
	 * @param array $settings Settings.
	 * @param bool  $failed   The last try failed (keep the form open).
	 */
	private static function venues_card( array $settings, $failed ) {
		$venues = $settings['venues'];
		?>
		<div class="card goboblo-card">
			<?php self::brand(); ?>
			<p class="goboblo-connected">
				<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
				<span>
				<?php
				if ( 1 === count( $venues ) ) {
					/* translators: %s: venue name. */
					echo wp_kses( sprintf( esc_html__( 'Connected to %s', 'goboblo' ), '<strong>' . esc_html( $venues[0]['name'] ) . '</strong>' ), array( 'strong' => array() ) );
				} else {
					/* translators: %d: number of venues. */
					echo esc_html( sprintf( _n( 'Connected to %d venue', 'Connected to %d venues', count( $venues ), 'goboblo' ), count( $venues ) ) );
				}
				?>
				</span>
			</p>

			<h2><?php esc_html_e( 'Your venues', 'goboblo' ); ?></h2>
			<ul class="goboblo-venues">
				<?php foreach ( $venues as $venue ) : ?>
					<?php $is_default = $venue['key'] === $settings['default_venue']; ?>
					<li class="goboblo-venue">
						<div class="goboblo-venue__info">
							<strong class="goboblo-venue__name"><?php echo esc_html( $venue['name'] ); ?></strong>
							<?php if ( $is_default && count( $venues ) > 1 ) : ?>
								<span class="goboblo-badge"><?php esc_html_e( 'Default', 'goboblo' ); ?></span>
							<?php endif; ?>
							<span class="goboblo-venue__meta">
								<?php
								/* translators: %s: language name, e.g. English. */
								echo esc_html( sprintf( __( 'Booking box language: %s', 'goboblo' ), self::lang_name( $venue['widget_lang'] ) ) );
								?>
								<span aria-hidden="true"> · </span>
								<?php esc_html_e( 'Key:', 'goboblo' ); ?> <code><?php echo esc_html( $venue['key'] ); ?></code>
							</span>
						</div>
						<div class="goboblo-venue__actions">
							<?php if ( ! $is_default ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="goboblo_default" />
									<input type="hidden" name="goboblo_venue" value="<?php echo esc_attr( $venue['key'] ); ?>" />
									<?php wp_nonce_field( 'goboblo_default' ); ?>
									<button type="submit" class="button button-small"><?php esc_html_e( 'Make default', 'goboblo' ); ?></button>
								</form>
							<?php endif; ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="goboblo_refresh" />
								<input type="hidden" name="goboblo_venue" value="<?php echo esc_attr( $venue['key'] ); ?>" />
								<?php wp_nonce_field( 'goboblo_refresh' ); ?>
								<button type="submit" class="button button-small"><?php esc_html_e( 'Update from Goboblo', 'goboblo' ); ?></button>
							</form>
							<a class="button button-small goboblo-remove" href="<?php echo esc_url( self::page_url( array( 'goboblo_confirm_remove' => $venue['key'] ) ) ); ?>"><?php esc_html_e( 'Remove', 'goboblo' ); ?></a>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="description"><?php esc_html_e( 'The booking box language is copied from your widget in Goboblo when you add the venue. If you change it in Goboblo later, click "Update from Goboblo". You can also pick a language on each block.', 'goboblo' ); ?></p>

			<?php self::paste_form( __( 'Add another venue', 'goboblo' ), $failed ); ?>
		</div>
		<?php
	}

	/**
	 * "Remove <venue>?" — asked on the page itself, no JavaScript needed.
	 *
	 * @param array $venue Venue.
	 */
	private static function confirm_remove( array $venue ) {
		?>
		<div class="notice notice-warning goboblo-confirm" role="alert">
			<p>
				<strong>
				<?php
				/* translators: %s: venue name. */
				echo esc_html( sprintf( __( 'Remove %s from this site?', 'goboblo' ), $venue['name'] ) );
				?>
				</strong>
				<?php esc_html_e( 'Booking boxes for this venue disappear from your pages. Nothing changes in Goboblo, and you can add the venue again.', 'goboblo' ); ?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="goboblo-confirm__form">
				<input type="hidden" name="action" value="goboblo_remove" />
				<input type="hidden" name="goboblo_venue" value="<?php echo esc_attr( $venue['key'] ); ?>" />
				<?php wp_nonce_field( 'goboblo_remove' ); ?>
				<button type="submit" class="button button-primary goboblo-button--danger"><?php esc_html_e( 'Yes, remove', 'goboblo' ); ?></button>
				<a class="button" href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Cancel', 'goboblo' ); ?></a>
			</form>
		</div>
		<?php
	}

	/**
	 * What the default venue has in Goboblo (from what the site has saved: wp-admin never waits for
	 * Goboblo), and "Make a page": four ready pages, each made as a draft with one button (v2).
	 */
	private static function pages_card() {
		$venue    = Goboblo_Lyktan::default_venue();
		$v        = $venue ? Goboblo_Events::venue( $venue['key'], true ) : null;
		$features = array(
			'booking'     => __( 'Table booking', 'goboblo' ),
			'matches'     => _x( 'Matches', 'calendar filter', 'goboblo' ),
			'experiences' => _x( 'Events', 'calendar filter', 'goboblo' ),
			'menu'        => __( 'Menu', 'goboblo' ),
		);
		// The first ready page is the one to make first: the filled button and the plum frame (ready_pages()).
		$ready = self::ready_pages();
		$main  = key( $ready );
		?>
		<div class="card goboblo-card goboblo-pages">
			<?php if ( $v && ! empty( $v['features']['known'] ) ) : ?>
				<p class="goboblo-has-label">
					<?php
					/* translators: %s: venue name. */
					echo esc_html( sprintf( __( '%s has in Goboblo:', 'goboblo' ), $v['name'] ) );
					?>
				</p>
				<ul class="goboblo-has">
					<?php foreach ( $features as $k => $label ) : ?>
						<?php $on = 'booking' === $k ? $v['booking'] : ! empty( $v['features'][ $k ] ); ?>
						<li class="<?php echo esc_attr( $on ? 'is-on' : 'is-off' ); ?>"><span class="screen-reader-text"><?php echo esc_html( $on ? __( 'Yes:', 'goboblo' ) : __( 'No:', 'goboblo' ) ); ?> </span><?php echo esc_html( $label ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Make a page', 'goboblo' ); ?></h2>
			<p><?php esc_html_e( 'Pick one. We make the page as a draft and open it, so you can look before you publish.', 'goboblo' ); ?></p>
			<ul class="goboblo-ready">
				<?php foreach ( $ready as $page => $words ) : ?>
					<li class="goboblo-ready__page goboblo-ready__page--<?php echo esc_attr( $page . ( $main === $page ? ' goboblo-ready__page--main' : '' ) ); ?>">
						<div>
							<h3><?php echo esc_html( $words[0] ); ?></h3>
							<p><?php echo esc_html( $words[1] ); ?></p>
						</div>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="goboblo_make_page" />
							<input type="hidden" name="goboblo_page" value="<?php echo esc_attr( $page ); ?>" />
							<?php wp_nonce_field( 'goboblo_make_page' ); ?>
							<?php
							/* translators: %s: the page's name, e.g. Sports bar page. Read by screen readers only. */
							$goboblo_label = sprintf( __( 'Make this page: %s', 'goboblo' ), $words[0] );
							?>
							<button type="submit" class="button <?php echo esc_attr( $main === $page ? 'button-primary' : 'button-secondary' ); ?>" aria-label="<?php echo esc_attr( $goboblo_label ); ?>"><?php esc_html_e( 'Make this page', 'goboblo' ); ?></button>
						</form>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><?php esc_html_e( 'Already have a page? Open it, click + and search for Goboblo.', 'goboblo' ); ?></p>
		</div>
		<?php
	}

	/**
	 * The blocks and their shortcodes, for the classic editor and page builders (folded away: most
	 * owners make a ready page or click + in the editor).
	 */
	private static function blocks_card() {
		?>
		<div class="card goboblo-card">
			<details class="goboblo-more">
			<summary><?php esc_html_e( 'Shortcodes, for the classic editor and page builders', 'goboblo' ); ?></summary>
			<ul class="goboblo-blocks">
				<li>
					<strong><?php esc_html_e( 'Goboblo booking', 'goboblo' ); ?></strong>
					<span><?php esc_html_e( 'Your booking box. In the editor, click + and search for Goboblo.', 'goboblo' ); ?></span>
					<span>
					<?php
					/* translators: %s: the shortcode. */
					echo wp_kses( sprintf( esc_html__( 'Classic editor or page builder: use the shortcode %s', 'goboblo' ), '<code>[goboblo]</code>' ), array( 'code' => array() ) );
					?>
					</span>
				</li>
				<li>
					<strong><?php esc_html_e( 'Goboblo events', 'goboblo' ); ?></strong>
					<span><?php esc_html_e( 'Your events page: dates, prices, what is left and a Book button. Everything comes from Experiences in Goboblo.', 'goboblo' ); ?></span>
					<span>
					<?php
					/* translators: %s: the shortcode. */
					echo wp_kses( sprintf( esc_html__( 'Shortcode: %s', 'goboblo' ), '<code>[goboblo type="events"]</code>' ), array( 'code' => array() ) );
					?>
					</span>
				</li>
				<li>
					<strong><?php esc_html_e( 'Goboblo event', 'goboblo' ); ?></strong>
					<span><?php esc_html_e( 'One event, anywhere on your site.', 'goboblo' ); ?></span>
					<span>
					<?php
					/* translators: %s: the shortcode. */
					echo wp_kses( sprintf( esc_html__( 'Shortcode: %s', 'goboblo' ), '<code>[goboblo type="event" event="…"]</code>' ), array( 'code' => array() ) );
					?>
					</span>
				</li>
				<li>
					<strong><?php esc_html_e( 'Goboblo calendar', 'goboblo' ); ?></strong>
					<span><?php esc_html_e( 'Your matches and events day by day. Guests tap a day and see what is on, with a button to book. Everything comes from Goboblo.', 'goboblo' ); ?></span>
					<span><?php esc_html_e( 'Also: Goboblo next match (with a countdown), Goboblo featured match and Goboblo countdown.', 'goboblo' ); ?></span>
					<span>
					<?php
					/* translators: %s: the shortcode. */
					echo wp_kses( sprintf( esc_html__( 'Shortcode: %s', 'goboblo' ), '<code>[goboblo type="calendar"]</code>' ), array( 'code' => array() ) );
					?>
					</span>
				</li>
				<li>
					<strong><?php esc_html_e( 'Goboblo menu', 'goboblo' ); ?></strong>
					<span><?php esc_html_e( 'Your menu with prices, the same menu as at the table. You change it in Goboblo, under Menu & QR.', 'goboblo' ); ?></span>
					<span><?php esc_html_e( 'Also: Goboblo hours and address, and Goboblo book a table button.', 'goboblo' ); ?></span>
					<span>
					<?php
					/* translators: %s: the shortcode. */
					echo wp_kses( sprintf( esc_html__( 'Shortcode: %s', 'goboblo' ), '<code>[goboblo type="menu"]</code>' ), array( 'code' => array() ) );
					?>
					</span>
				</li>
			</ul>
			</details>
		</div>
		<?php
	}

	/**
	 * Event pages: on/off, their address and which page is the events page.
	 *
	 * @param array $settings Settings.
	 */
	private static function event_fields( array $settings ) {
		$page   = Goboblo_Events::events_page();
		$base   = Goboblo_Settings::event_base();
		$sample = Goboblo_Events::event_url( 'trivia-night-3f9a2c' );
		?>
		<input type="hidden" name="goboblo_event_fields" value="1" />
		<h3><?php esc_html_e( 'A page for each event', 'goboblo' ); ?></h3>
		<p>
			<label>
				<input type="checkbox" name="goboblo_event_pages" value="1" <?php checked( ! empty( $settings['event_pages'] ) ); ?> />
				<?php esc_html_e( 'Give each event its own page, so guests can share it and Google can find it', 'goboblo' ); ?>
			</label>
		</p>
		<p>
			<label for="goboblo-event-base"><?php esc_html_e( 'Address', 'goboblo' ); ?></label><br />
			<code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code><input type="text" id="goboblo-event-base" name="goboblo_event_base" class="regular-text code goboblo-base" value="<?php echo esc_attr( $settings['event_base'] ); ?>" placeholder="<?php echo esc_attr( $base ); ?>" aria-describedby="goboblo-event-base-help" /><code>/…/</code>
		</p>
		<p class="description" id="goboblo-event-base-help">
			<?php
			/* translators: %s: example address of an event page. */
			echo esc_html( sprintf( __( 'Example: %s. Leave it empty for the usual word in your site\'s language.', 'goboblo' ), $sample ) );
			?>
		</p>
		<p>
			<label for="goboblo-events-page"><?php esc_html_e( 'Your events page', 'goboblo' ); ?></label><br />
			<select name="goboblo_events_page" id="goboblo-events-page">
				<option value="0"><?php esc_html_e( 'Find it by itself (the page with the events block)', 'goboblo' ); ?></option>
				<?php foreach ( Goboblo_Events::pages_with_boxes() as $pid ) : ?>
					<option value="<?php echo esc_attr( (string) $pid ); ?>" <?php selected( (int) $settings['events_page'], $pid ); ?>><?php echo esc_html( get_post_field( 'post_title', $pid ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php if ( ! empty( $page['invalid'] ) ) : ?>
			<p class="goboblo-warning" role="status">
				<?php esc_html_e( 'The page you chose has no Goboblo events block any more, so the plugin finds the events page by itself.', 'goboblo' ); ?>
			</p>
		<?php endif; ?>
		<p class="description">
			<?php
			if ( $page['id'] ) {
				/* translators: %s: page title. */
				echo esc_html( sprintf( __( 'Now: %s. Finished events send guests here.', 'goboblo' ), get_post_field( 'post_title', $page['id'] ) ) );
			} else {
				esc_html_e( 'No events page yet. Add the "Goboblo events" block to a page, and event pages start working.', 'goboblo' );
			}
			?>
		</p>
		<?php
	}

	/**
	 * Other settings.
	 *
	 * @param array $settings Settings.
	 */
	private static function options_card( array $settings ) {
		?>
		<div class="card goboblo-card">
			<h2><?php esc_html_e( 'Settings', 'goboblo' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="goboblo_options" />
				<?php wp_nonce_field( 'goboblo_options' ); ?>
				<p>
					<label>
						<input type="checkbox" name="goboblo_credit" value="1" <?php checked( ! empty( $settings['credit'] ) ); ?> />
						<?php esc_html_e( 'Show a small "Booking by Goboblo" line under the booking box', 'goboblo' ); ?>
					</label>
				</p>
				<?php self::event_fields( $settings ); ?>
				<p><button type="submit" class="button button-primary goboblo-button"><?php esc_html_e( 'Save', 'goboblo' ); ?></button></p>
			</form>
		</div>
		<?php
	}
}
