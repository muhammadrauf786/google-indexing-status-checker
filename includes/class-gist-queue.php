<?php
/**
 * Bulk URL check queue manager.
 *
 * @package GoogleIndexStatusTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GIST_Queue
 *
 * Manages the custom DB table queue for bulk URL inspection.
 */
class GIST_Queue {

	/**
	 * Get the queue table name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'gist_queue';
	}

	/**
	 * Add a URL to the queue. Skips duplicates already pending/processing.
	 *
	 * @param  int    $post_id  Post ID.
	 * @param  string $url      URL to check.
	 * @param  int    $priority Priority (lower = higher priority).
	 * @return bool True if added, false if already queued.
	 */
	public static function add( int $post_id, string $url, int $priority = 5 ): bool {
		global $wpdb;

		// Check 24-hour cooldown unless forced.
		$last_checked = get_post_meta( $post_id, '_gist_last_checked', true );
		if ( ! empty( $last_checked ) ) {
			$settings       = get_option( 'gist_settings', [] );
			$cooldown_hours = (int) ( $settings['cooldown_hours'] ?? 24 );
			$checked_time   = strtotime( $last_checked );

			if ( $checked_time && ( time() - $checked_time ) < ( $cooldown_hours * HOUR_IN_SECONDS ) ) {
				return false; // Still within cooldown.
			}
		}

		// Check if already in queue (pending or processing).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}gist_queue WHERE post_id = %d AND status IN ('pending','processing') LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$post_id
			)
		);

		if ( $existing ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			self::table(),
			[
				'post_id'    => $post_id,
				'post_url'   => $url,
				'status'     => 'pending',
				'priority'   => $priority,
				'created_at' => current_time( 'mysql' ),
			],
			[ '%d', '%s', '%s', '%d', '%s' ]
		);

		return (bool) $wpdb->insert_id;
	}

	/**
	 * Add multiple posts to the queue.
	 *
	 * @param  int[] $post_ids Array of post IDs.
	 * @return int Number of posts successfully queued.
	 */
	public static function add_bulk( array $post_ids ): int {
		$count = 0;
		foreach ( $post_ids as $post_id ) {
			$url = get_permalink( $post_id );
			if ( $url && self::add( (int) $post_id, $url ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Add all published posts/pages to the queue (for auto-check cron).
	 *
	 * @return int Number of posts queued.
	 */
	public static function enqueue_all_posts(): int {
		$settings   = get_option( 'gist_settings', [] );
		$post_types = $settings['post_types'] ?? [ 'post', 'page' ];

		$posts = get_posts( [
			'post_type'      => $post_types,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		] );

		return self::add_bulk( $posts );
	}

	/**
	 * Get the next batch of pending queue items.
	 *
	 * @param  int $batch_size Number of items to retrieve.
	 * @return array Array of queue row objects.
	 */
	public static function get_pending_batch( int $batch_size = 10 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}gist_queue WHERE status = 'pending' ORDER BY priority ASC, created_at ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$batch_size
			)
		);
	}

	/**
	 * Mark a queue item as processing.
	 *
	 * @param  int $id Queue row ID.
	 */
	public static function mark_processing( int $id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			self::table(),
			[ 'status' => 'processing' ],
			[ 'id' => $id ],
			[ '%s' ],
			[ '%d' ]
		);
	}

	/**
	 * Mark a queue item as done.
	 *
	 * @param  int $id Queue row ID.
	 */
	public static function mark_done( int $id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			self::table(),
			[
				'status'       => 'done',
				'processed_at' => current_time( 'mysql' ),
			],
			[ 'id' => $id ],
			[ '%s', '%s' ],
			[ '%d' ]
		);
	}

	/**
	 * Mark a queue item as failed.
	 *
	 * @param  int    $id      Queue row ID.
	 * @param  string $message Error message.
	 */
	public static function mark_failed( int $id, string $message = '' ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			self::table(),
			[
				'status'       => 'failed',
				'error_msg'    => $message,
				'processed_at' => current_time( 'mysql' ),
			],
			[ 'id' => $id ],
			[ '%s', '%s', '%s' ],
			[ '%d' ]
		);
	}

	/**
	 * Get queue counts by status.
	 *
	 * @return array Associative array of status => count.
	 */
	public static function get_counts(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			"SELECT status, COUNT(*) as cnt FROM {$wpdb->prefix}gist_queue GROUP BY status" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.NoCaching
		);

		$counts = [ 'pending' => 0, 'processing' => 0, 'done' => 0, 'failed' => 0 ];
		foreach ( $rows as $row ) {
			$counts[ $row->status ] = (int) $row->cnt;
		}

		return $counts;
	}

	/**
	 * Clear all queue entries (optionally by status).
	 *
	 * @param  string|null $status Optional status to clear ('pending', 'done', 'failed').
	 * @return int Number of rows deleted.
	 */
	public static function clear( ?string $status = null ): int {
		global $wpdb;

		if ( null !== $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return (int) $wpdb->delete(
				self::table(),
				[ 'status' => $status ],
				[ '%s' ]
			);
		}

		// Clear all.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
		return (int) $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}gist_queue" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Force-add a single post to the front of the queue (high priority, streamline cooldown).
	 *
	 * @param  int    $post_id Post ID.
	 * @param  string $url     URL.
	 * @return bool True if added.
	 */
	public static function force_add( int $post_id, string $url ): bool {
		global $wpdb;

		// Remove any existing pending entry for this post.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete(
			self::table(),
			[ 'post_id' => $post_id, 'status' => 'pending' ],
			[ '%d', '%s' ]
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			self::table(),
			[
				'post_id'    => $post_id,
				'post_url'   => $url,
				'status'     => 'pending',
				'priority'   => 1, // Highest priority.
				'created_at' => current_time( 'mysql' ),
			],
			[ '%d', '%s', '%s', '%d', '%s' ]
		);

		return (bool) $wpdb->insert_id;
	}

	/**
	 * Process a single queue item and save results to post meta.
	 *
	 * @param  object $item Queue row object.
	 * @return bool True on success, false on failure.
	 */
	public static function process_item( object $item ): bool {
		self::mark_processing( (int) $item->id );

		$result = GIST_API::inspect_url( $item->post_url );

		if ( is_wp_error( $result ) ) {
			// If API is paused, reset item to pending so it retries later.
			if ( 'gist_api_paused' === $result->get_error_code() || 'gist_daily_limit' === $result->get_error_code() ) {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					self::table(),
					[ 'status' => 'pending' ],
					[ 'id' => $item->id ],
					[ '%s' ],
					[ '%d' ]
				);
				return false;
			}

			self::mark_failed( (int) $item->id, $result->get_error_message() );

			// Still save error status to post meta.
			update_post_meta( $item->post_id, '_gist_status', 'error' );
			update_post_meta( $item->post_id, '_gist_last_checked', current_time( 'mysql' ) );
			update_post_meta( $item->post_id, '_gist_coverage_state', $result->get_error_message() );

			return false;
		}

		// Save results to post meta.
		update_post_meta( $item->post_id, '_gist_status', sanitize_key( $result['status'] ) );
		update_post_meta( $item->post_id, '_gist_coverage_state', sanitize_text_field( $result['coverage_state'] ) );
		update_post_meta( $item->post_id, '_gist_last_checked', sanitize_text_field( $result['last_checked'] ) );
		update_post_meta( $item->post_id, '_gist_canonical_url', esc_url_raw( $result['canonical_url'] ) );

		self::mark_done( (int) $item->id );

		return true;
	}
}
