<?php
/**
 * Removes the plugin's data on uninstall, when the administrator asked for it.
 *
 * @package Verdictly
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Deletes the plugin's options and post meta on the current site, if the
 * "Delete all data on uninstall" setting is on.
 */
function verdictly_uninstall_site(): void {
	$settings = get_option( 'verdictly_settings', array() );

	if ( ! is_array( $settings ) || empty( $settings['advanced']['delete_data_on_uninstall'] ) ) {
		return;
	}

	delete_option( 'verdictly_settings' );
	delete_option( 'verdictly_scales' );
	delete_post_meta_by_key( '_verdictly_claims' );
	delete_post_meta_by_key( '_verdictly_post_options' );
}

if ( is_multisite() ) {
	$verdictly_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $verdictly_site_ids as $verdictly_site_id ) {
		switch_to_blog( (int) $verdictly_site_id );
		verdictly_uninstall_site();
		restore_current_blog();
	}
} else {
	verdictly_uninstall_site();
}
