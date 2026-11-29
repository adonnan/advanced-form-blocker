<?php
/**
 * Uninstall routines for Advanced Form Blocker.
 *
 * Removes all plugin options and transients when the plugin is deleted
 * from the WordPress admin (single-site and multisite).
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Deletes all Advanced Form Blocker options and transients for the current site.
 *
 * @since 2.0.0
 *
 * @return void
 */
function advfb_uninstall_cleanup_site() {
	$options = array(
		// v2.0.0 options.
		'advfb_blocklist',
		'advfb_settings',
		'advfb_api_key',
		'advfb_stats',
		'advfb_block_log',
		'advfb_db_version',
		// Legacy v1.x options.
		'afb_api_key',
		'afb_enable_api',
		'afb_blocked_email_message',
		'afb_blocked_domain_message',
	);

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	delete_transient( 'advfb_blocklist_cache' );
	delete_transient( 'afb_parsed_blocklist_data' );
}

if ( is_multisite() ) {
	$advfb_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $advfb_site_ids as $advfb_site_id ) {
		switch_to_blog( (int) $advfb_site_id );
		advfb_uninstall_cleanup_site();
		restore_current_blog();
	}
} else {
	advfb_uninstall_cleanup_site();
}
