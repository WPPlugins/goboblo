<?php
/**
 * Runs when the plugin is deleted: removes the settings and the plugin's
 * transients (cache, backup and connect state), on every site in a network.
 *
 * Nothing changes in Goboblo, and booking boxes pasted as code are not touched.
 *
 * @package Goboblo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the plugin's data from the current site.
 */
function goboblo_uninstall_site() {
	global $wpdb;

	delete_option( 'goboblo_settings' );
	delete_option( 'goboblo_flush_rules' );
	delete_option( 'goboblo_rules_sig' );
	delete_option( 'goboblo_rules_asked' );
	wp_unschedule_hook( 'goboblo_refresh' );
	wp_unschedule_hook( 'goboblo_wording' );

	// Transients: goboblo_c_* (cache), goboblo_b_* (backup), goboblo_s_* (when fetched),
	// goboblo_n_* (a remembered 404), goboblo_state_* (connect), goboblo_evpage (events page),
	// goboblo_misses (lookup limit), goboblo_d_* (Goboblo couldn't be reached just now).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup on delete; there is no API to list transients.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_goboblo_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_goboblo_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	$goboblo_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $goboblo_site_ids as $goboblo_site_id ) {
		switch_to_blog( (int) $goboblo_site_id );
		goboblo_uninstall_site();
		restore_current_blog();
	}
} else {
	goboblo_uninstall_site();
}

// With a persistent object cache, transients live there instead and expire by
// themselves within 24 hours.
