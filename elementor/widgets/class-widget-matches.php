<?php
/**
 * Elementor widget: the old matches list (W2's goboblo-matches; v2 replaced it with the calendar,
 * B-142). Not in the panel any more. A saved one keeps its name, so the page keeps a working box: the
 * calendar's settings (the same names as before for the venue, the leagues, "only bookable", the
 * button text, the dates, the language and the look) and the calendar with only matches.
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * The old matches list, drawn as the calendar.
 */
class Goboblo_Elementor_Matches extends Goboblo_Elementor_Widget {

	const BLOCK = 'calendar';

	/**
	 * The old widget's name, as saved in the pages.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'goboblo-matches';
	}

	/**
	 * Not offered in the panel: the calendar is.
	 *
	 * @return bool
	 */
	public function show_in_panel() {
		return false;
	}

	/**
	 * The calendar with only matches (what the old list showed).
	 */
	protected function render() {
		$settings = array_merge( $this->get_settings_for_display(), array( 'show' => 'matches' ) );
		if ( Goboblo_Elementor::in_editor() ) {
			$empty = Goboblo_Elementor_Fields::placeholder( static::BLOCK, $settings );
			if ( '' !== $empty ) {
				Goboblo_Render::print_box( $empty );
				return;
			}
		}
		$html     = Goboblo_Elementor::render( static::BLOCK, $settings );
		Goboblo_Lyktan::record_widget( $this->get_id(), static::BLOCK, $settings, $html );
		Goboblo_Render::print_box( $html );
	}

	/**
	 * The plain content: the calendar's shortcode with only matches (what the box shows).
	 */
	public function render_plain_content() {
		// A shortcode, plain text with its values as entities: no HTML is let through.
		echo wp_kses( Goboblo_Elementor_Fields::plain( static::BLOCK, Goboblo_Elementor_Fields::to_attrs( static::BLOCK, array_merge( $this->get_settings_for_display(), array( 'show' => 'matches' ) ) ) ), array() );
	}
}
