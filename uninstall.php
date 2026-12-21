<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Settings and the schedule are removed. Imported events and their images
 * stay in the database, so deleting the plugin never takes content offline
 * by surprise.
 *
 * @package WeTicket_Events
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wtev_settings' );
delete_option( 'wtev_status' );
delete_transient( 'wtev_sync_lock' );
wp_clear_scheduled_hook( 'wtev_sync_events' );
