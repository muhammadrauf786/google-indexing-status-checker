<?php
/**
 * WP Cron scheduler for background URL checks.
 *
 * @package GoogleIndexStatusTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GIST_Cron
 *
 * Registers custom cron intervals and processes the queue on each run.
 */
class GIST_Cron {

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		// Register custom cron intervals.
		add_filter( 'cron_schedules', [ self::class, 'add_cron_intervals' ] );

		// Register cron action handlers.
		add_action( 'gist_process_queue', [ self::class, 'process_queue' ] );
		add_action( 'gist_auto_check', [ self::class, 'run_auto_check' ] );
		add_action( 'gist_update_trend', [ self::class, 'update_trend_data' ] );

		// Schedule events if not already scheduled.
		add_action( 'init', [ self::class, 'maybe_schedule_events' ] );
	}

	/**
	 * Add custom WP Cron interval options.
	 *
	 * @param  array $schedules Existing schedules.
	 * @return array Modified schedules.
	 */
	public static function add_cron_intervals( array $schedules ): array {
		$schedules['gist_every_hour'] = [
			'interval' => HOUR_IN_SECONDS,
			'display'  => __( 'Every Hour (GIST)', 'google-index-status-tracker' ),
		];

		$schedules['gist_every_6_hours'] = [
			'interval' => 6 * HOUR_IN_SECONDS,
			'display'  => __( 'Every 6 Hours (GIST)', 'google-index-status-tracker' ),
		];

		$schedules['gist_weekly'] = [
			'interval' => WEEK_IN_SECONDS,
			'display'  => __( 'Weekly (GIST)', 'google-index-status-tracker' ),
		];

		return $schedules;
	}

	/**
	 * Schedule plugin cron events if they are not already scheduled.
	 */
	public static function maybe_schedule_events(): void {
		$settings = get_option( 'gist_settings', [] );

		// Queue processor — always active.
		if ( ! wp_next_scheduled( 'gist_process_queue' ) ) {
			wp_schedule_event( time(), 'gist_every_hour', 'gist_process_queue' );
		}

		// Auto-check — only if enabled in settings.
		$auto_check = (bool) ( $settings['auto_check'] ?? false );
		if ( $auto_check ) {
			if ( ! wp_next_scheduled( 'gist_auto_check' ) ) {
				$schedule = self::get_cron_schedule( $settings['cron_schedule'] ?? 'daily' );
				wp_schedule_event( time(), $schedule, 'gist_auto_check' );
			}
		} else {
			// If auto-check was disabled, unschedule it.
			$timestamp = wp_next_scheduled( 'gist_auto_check' );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, 'gist_auto_check' );
			}
		}

		// Trend data — always daily.
		if ( ! wp_next_scheduled( 'gist_update_trend' ) ) {
			wp_schedule_event( time(), 'daily', 'gist_update_trend' );
		}
	}

	/**
	 * Reschedule the auto-check event with a new interval.
	 * Called when cron settings change.
	 *
	 * @param  string $schedule_key Schedule key from settings.
	 */
	public static function reschedule_auto_check( string $schedule_key ): void {
		// Clear existing.
		wp_clear_scheduled_hook( 'gist_auto_check' );

		// Reschedule with new interval.
		$schedule = self::get_cron_schedule( $schedule_key );
		wp_schedule_event( time(), $schedule, 'gist_auto_check' );
	}

	/**
	 * Map settings key to WP Cron schedule name.
	 *
	 * @param  string $key Settings key.
	 * @return string WP Cron schedule name.
	 */
	private static function get_cron_schedule( string $key ): string {
		$map = [
			'hourly'  => 'gist_every_hour',
			'6hourly' => 'gist_every_6_hours',
			'weekly'  => 'gist_weekly',
		];
		return isset( $map[ $key ] ) ? $map[ $key ] : 'daily';
	}

	/**
	 * Process the next batch of pending queue items.
	 * This is the main cron callback for `gist_process_queue`.
	 */
	public static function process_queue(): void {
		// Check if API is paused.
		if ( get_transient( 'gist_api_paused' ) ) {
			return;
		}

		$settings   = get_option( 'gist_settings', [] );
		$batch_size = (int) ( $settings['batch_size'] ?? 10 );

		$items = GIST_Queue::get_pending_batch( $batch_size );

		foreach ( $items as $item ) {
			// Stop processing if API becomes paused mid-batch.
			if ( get_transient( 'gist_api_paused' ) ) {
				break;
			}

			GIST_Queue::process_item( $item );

			// Small delay between API calls to be polite.
			usleep( 200000 ); // 200ms.
		}
	}

	/**
	 * Auto-check cron: enqueue all published posts for background check.
	 * This is the callback for `gist_auto_check`.
	 */
	public static function run_auto_check(): void {
		GIST_Queue::enqueue_all_posts();
	}

	/**
	 * Update the dashboard trend data (stored in wp_options).
	 * This is the callback for `gist_update_trend`.
	 */
	public static function update_trend_data(): void {
		global $wpdb;

		// Count posts by status.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$indexed = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_gist_status' AND meta_value = 'indexed'" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);

		$trend = get_option( 'gist_trend_data', [] );

		// Keep only last 30 days.
		if ( count( $trend ) >= 30 ) {
			array_shift( $trend );
		}

		$trend[] = [
			'date'    => current_time( 'Y-m-d' ),
			'indexed' => (int) $indexed,
		];

		update_option( 'gist_trend_data', $trend, false );
	}

	/**
	 * Get all scheduled GIST cron events and their next run times.
	 *
	 * @return array Event info array.
	 */
	public static function get_schedule_info(): array {
		$hooks = [ 'gist_process_queue', 'gist_auto_check', 'gist_update_trend' ];
		$info  = [];

		foreach ( $hooks as $hook ) {
			$next = wp_next_scheduled( $hook );
			$info[ $hook ] = $next ? wp_date( 'Y-m-d H:i:s', $next ) : __( 'Not scheduled', 'google-index-status-tracker' );
		}

		return $info;
	}
}
