<?php
/**
 * Plugin Deactivator — runs on plugin deactivation.
 *
 * @package GoogleIndexStatusTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GIST_Deactivator
 */
class GIST_Deactivator {

	/**
	 * Run all deactivation tasks.
	 */
	public static function deactivate(): void {
		self::clear_cron_events();
	}

	/**
	 * Remove all scheduled WP Cron events added by this plugin.
	 */
	private static function clear_cron_events(): void {
		$hooks = [
			'gist_process_queue',
			'gist_auto_check',
			'gist_update_trend',
		];

		foreach ( $hooks as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}
