<?php
/**
 * Answely: remove all settings of the plugin when it is deleted (on multisite for every site).
 *
 * Documents sent by the content sync stay at Answely; switch the sync off
 * before deleting the plugin to remove them there (see the settings page).
 *
 * @package Answely
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the settings, the scheduled sync and the per-page exclusions of the current site.
 */
function answely_uninstall_site() {
	foreach ( array( 'answely', 'answely_sync', 'answely_sync_sperre', 'answely_customer', 'answely_push_token', 'answely_status', 'answely_setup' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'answely_customer_pair_proof' );
	delete_transient( 'answely_setup_redirect' );
	wp_clear_scheduled_hook( 'answely_sync_lauf' );
	delete_post_meta_by_key( '_answely_exclude' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $answely_site_id ) {
		switch_to_blog( $answely_site_id );
		answely_uninstall_site();
		restore_current_blog();
	}
} else {
	answely_uninstall_site();
}

// Users who hid the setup notice (user meta is shared by all sites of a network).
delete_metadata( 'user', 0, 'answely_setup_notice_off', '', true );
