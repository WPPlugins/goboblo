<?php
/**
 * The base of every Goboblo widget in Elementor. A widget is a block (BLOCK) in
 * Elementor's panel: its settings are the block's attributes (class-elementor-fields.php)
 * and its HTML is the shared renderer's (Goboblo_Elementor::render()). A new box type
 * (W2: matches, next match, featured match, countdown) is a block, a small subclass of
 * this and a line in Goboblo_Elementor::WIDGETS and ::render().
 *
 * Loaded only when Elementor is active (Goboblo_Elementor::widgets()).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * A Goboblo widget.
 */
abstract class Goboblo_Elementor_Widget extends \Elementor\Widget_Base {

	/** The block this widget is (booking, events, event, matches, next-match, featured-match, countdown). */
	const BLOCK = '';

	/**
	 * Widget name: goboblo-<block>.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'goboblo-' . static::BLOCK;
	}

	/**
	 * Name in the panel: the block's title.
	 *
	 * @return string
	 */
	public function get_title() {
		return Goboblo_Elementor_Fields::title( static::BLOCK );
	}

	/**
	 * Icon in the panel (Elementor's own icon font): one per box, so they are told apart.
	 *
	 * @return string
	 */
	public function get_icon() {
		return Goboblo_Elementor_Fields::icon( static::BLOCK );
	}

	/**
	 * The category "Goboblo".
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( Goboblo_Elementor::CATEGORY );
	}

	/**
	 * Search words: the block's keywords.
	 *
	 * @return string[]
	 */
	public function get_keywords() {
		return Goboblo_Elementor_Fields::keywords( static::BLOCK );
	}

	/**
	 * The events boxes' CSS and their look inside Elementor (the kit's colours and fonts),
	 * only on pages with such a widget, and the match boxes' own CSS for a match widget.
	 * (The booking box needs none.)
	 *
	 * @return string[]
	 */
	public function get_style_depends() {
		if ( 'booking' === static::BLOCK ) {
			return array();
		}
		$out = array( Goboblo_Assets::STYLE_HANDLE, Goboblo_Elementor::KIT_STYLE_HANDLE );
		if ( 'calendar' === static::BLOCK ) {
			return array_merge( $out, array( Goboblo_Assets::MATCHES_HANDLE, Goboblo_Assets::CALENDAR_HANDLE ) );
		}
		return in_array( static::BLOCK, Goboblo_Render_Matches::TYPES, true ) ? array_merge( $out, array( Goboblo_Assets::MATCHES_HANDLE ) ) : $out;
	}

	/**
	 * The booking box's height script, only on pages with a booking widget. Goboblo's
	 * embed loader is not listed here: Elementor saves a page's list with the page, and
	 * the loader must follow the filter goboblo_embed_js as it is now. The renderer adds
	 * it while it draws a box, when the filter says so.
	 *
	 * @return string[]
	 */
	public function get_script_depends() {
		if ( 'booking' === static::BLOCK ) {
			return array( Goboblo_Assets::FRAME_HANDLE );
		}
		// The countdown's script for the boxes that can show one, and the calendar's day switch (the
		// renderer adds them too, when it draws one).
		if ( 'calendar' === static::BLOCK ) {
			return array( Goboblo_Assets::CALENDAR_HANDLE );
		}
		return in_array( static::BLOCK, array( 'next-match', 'featured-match', 'countdown' ), true ) ? array( Goboblo_Assets::COUNTDOWN_HANDLE ) : array();
	}

	/**
	 * The wrapper's attributes (Elementor's, plus ours). When Elementor leaves fonts or
	 * colours to the theme (Settings), the events widgets' wrapper says so too
	 * (gb-el-theme-fonts, gb-el-theme-colors). On the site only: in the editor Elementor
	 * draws the wrapper itself, and the box carries the classes (Goboblo_Elementor::box_classes()).
	 */
	protected function add_render_attributes() {
		parent::add_render_attributes();
		$classes = 'booking' === static::BLOCK ? array() : Goboblo_Elementor::theme_classes();
		if ( $classes ) {
			$this->add_render_attribute( '_wrapper', 'class', $classes );
		}
	}

	/**
	 * The box shows live data (dates, what's left), so Elementor never caches its HTML.
	 *
	 * @return bool
	 */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * The settings: the block's attributes, group by group (Content and Style tabs).
	 */
	protected function register_controls() {
		$tabs = array(
			'content' => \Elementor\Controls_Manager::TAB_CONTENT,
			'style'   => \Elementor\Controls_Manager::TAB_STYLE,
		);
		// No venue connected yet: the panel says what to do first, and there is no venue to pick.
		$connected = ! empty( Goboblo_Settings::get()['venues'] );
		foreach ( Goboblo_Elementor_Fields::sections( static::BLOCK, Goboblo_Elementor::in_editor() ) as $n => $section ) {
			$this->start_controls_section(
				'goboblo_' . $section['id'],
				array(
					'label' => $section['label'],
					'tab'   => $tabs[ $section['tab'] ],
				)
			);
			if ( ! $connected && 0 === $n ) {
				$this->add_control(
					'goboblo_connect',
					array(
						'type'            => 'raw_html',
						'raw'             => Goboblo_Elementor_Fields::connect_notice( static::BLOCK ),
						'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
					)
				);
			}
			foreach ( $section['controls'] as $name => $control ) {
				if ( ! $connected && 'venue' === $name ) {
					continue;
				}
				$this->add_control( $name, $control );
			}
			$this->end_controls_section();
		}
	}

	/**
	 * The box: the shared renderer's HTML, the same as the block's and the shortcode's.
	 */
	protected function render() {
		// In the editor: a friendly box that says what to do, instead of the short note.
		if ( Goboblo_Elementor::in_editor() ) {
			$empty = Goboblo_Elementor_Fields::placeholder( static::BLOCK, $this->get_settings_for_display() );
			if ( '' !== $empty ) {
				Goboblo_Render::print_box( $empty );
				return;
			}
		}
		$settings = $this->get_settings_for_display();
		$html     = Goboblo_Elementor::render( static::BLOCK, $settings );
		// W9: what the widget drew, for a section marked gb-if-content (Goboblo_Lyktan).
		Goboblo_Lyktan::record_widget( $this->get_id(), static::BLOCK, $settings, $html );
		// Every part is escaped where the HTML is built; Goboblo_Render::print_box() escapes it again as it prints.
		Goboblo_Render::print_box( $html );
	}

	/**
	 * What Elementor saves in post_content: the box as a shortcode (see
	 * Goboblo_Elementor_Fields::plain()).
	 */
	public function render_plain_content() {
		// A shortcode, plain text with its values as entities: no HTML is let through.
		echo wp_kses( Goboblo_Elementor_Fields::plain( static::BLOCK, Goboblo_Elementor_Fields::to_attrs( static::BLOCK, $this->get_settings_for_display() ) ), array() );
	}

	/**
	 * No JavaScript template: Elementor's editor asks the server for the preview, so it
	 * is the same HTML the guest gets.
	 */
	protected function content_template() {}
}
