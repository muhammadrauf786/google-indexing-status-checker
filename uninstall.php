<?php
/**
 * Runs on plugin uninstall — removes all plugin data.
 *
 * @package GoogleIndexStatusTracker
 */

// Only run when called from WordPress uninstall mechanism.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// 1. Drop the queue table.
$table = $wpdb->prefix . 'gist_queue';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

// 2. Delete all _gist_* post meta.
$meta_keys = [
	'_gist_status',
	'_gist_coverage_state',
	'_gist_last_checked',
	'_gist_canonical_url',
	'_gist_raw_response',
];

foreach ( $meta_keys as $key ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->delete( $wpdb->postmeta, [ 'meta_key' => $key ], [ '%s' ] );
}

// 3. Remove plugin options.
$options = [
	'gist_settings',
	'gist_service_account',
	'gist_trend_data',
	'gist_daily_api_count',
	'gist_db_version',
];

foreach ( $options as $option ) {
	delete_option( $option );
}

// 4. Clear any remaining transients.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_gist_%' OR option_name LIKE '_transient_timeout_gist_%'"
);

// 5. Clear scheduled events.
$cron_hooks = [
	'gist_process_queue',
	'gist_auto_check',
	'gist_update_trend',
];

foreach ( $cron_hooks as $hook ) {
	$timestamp = wp_next_scheduled( $hook );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, $hook );
	}
	wp_clear_scheduled_hook( $hook );
}
