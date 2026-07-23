<?php
/**
 * AJAX request handlers.
 *
 * @package GoogleIndexStatusTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GIST_Ajax
 *
 * Handles all wp_ajax_* callbacks for admin-side AJAX requests.
 */
class GIST_Ajax {

	/**
	 * Register AJAX action hooks.
	 */
	public static function init(): void {
		$actions = [
			'gist_check_url',
			'gist_test_connection',
			'gist_bulk_queue',
			'gist_get_status',
			'gist_clear_queue',
			'gist_reset_status',
		];

		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_' . $action, [ self::class, 'handle_' . $action ] );
		}
	}

	/**
	 * Verify nonce and capabilities for all AJAX requests.
	 *
	 * @param  string $nonce_action Nonce action name.
	 * @return void Dies on failure.
	 */
	private static function verify_request( string $nonce_action = 'gist_ajax_nonce' ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'google-index-status-tracker' ) ], 403 );
		}

		if ( ! check_ajax_referer( $nonce_action, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed. Please refresh the page.', 'google-index-status-tracker' ) ], 403 );
		}
	}

	/**
	 * Handle: Check a single URL immediately.
	 * Action: gist_check_url
	 */
	public static function handle_gist_check_url(): void {
		self::verify_request();

		$post_id = (int) ( $_POST['post_id'] ?? 0 );
		if ( ! $post_id || ! get_post( $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid post ID.', 'google-index-status-tracker' ) ] );
		}

		$url = get_permalink( $post_id );
		if ( ! $url ) {
			wp_send_json_error( [ 'message' => __( 'Could not get URL for this post.', 'google-index-status-tracker' ) ] );
		}

		$result = GIST_API::inspect_url( $url );

		if ( is_wp_error( $result ) ) {
			// Try adding to queue instead.
			GIST_Queue::force_add( $post_id, $url );
			wp_send_json_error( [
				'message' => $result->get_error_message(),
				'queued'  => true,
			] );
		}

		// Save to post meta.
		update_post_meta( $post_id, '_gist_status', sanitize_key( $result['status'] ) );
		update_post_meta( $post_id, '_gist_coverage_state', sanitize_text_field( $result['coverage_state'] ) );
		update_post_meta( $post_id, '_gist_last_checked', sanitize_text_field( $result['last_checked'] ) );
		update_post_meta( $post_id, '_gist_canonical_url', esc_url_raw( $result['canonical_url'] ) );

		wp_send_json_success( [
			'status'         => $result['status'],
			'status_label'   => GIST_Plugin::get_status_label( $result['status'] ),
			'status_icon'    => GIST_Plugin::get_status_icon( $result['status'] ),
			'coverage_state' => $result['coverage_state'],
			'canonical_url'  => $result['canonical_url'],
			'last_checked'   => $result['last_checked'],
		] );
	}

	/**
	 * Handle: Test the Google API connection.
	 * Action: gist_test_connection
	 */
	public static function handle_gist_test_connection(): void {
		self::verify_request();

		$result = GIST_API::test_connection();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
		}

		wp_send_json_success( [
			'message'     => __( 'Connection successful! Your credentials are valid.', 'google-index-status-tracker' ),
			'property'    => GIST_API::get_property_url(),
			'api_count'   => GIST_API::get_daily_api_count(),
			'api_limit'   => GIST_API::get_daily_api_limit(),
		] );
	}

	/**
	 * Handle: Add multiple posts to queue.
	 * Action: gist_bulk_queue
	 */
	public static function handle_gist_bulk_queue(): void {
		self::verify_request();

		$post_ids = array_map( 'intval', (array) ( $_POST['post_ids'] ?? [] ) );
		$post_ids = array_filter( $post_ids );

		if ( empty( $post_ids ) ) {
			wp_send_json_error( [ 'message' => __( 'No post IDs provided.', 'google-index-status-tracker' ) ] );
		}

		$queued = GIST_Queue::add_bulk( $post_ids );

		wp_send_json_success( [
			/* translators: %d: number of posts queued */
			'message' => sprintf( __( '%d posts added to the check queue.', 'google-index-status-tracker' ), $queued ),
			'queued'  => $queued,
		] );
	}

	/**
	 * Handle: Get current status for a post (for meta box refresh).
	 * Action: gist_get_status
	 */
	public static function handle_gist_get_status(): void {
		self::verify_request();

		$post_id = (int) ( $_POST['post_id'] ?? 0 );
		if ( ! $post_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid post ID.', 'google-index-status-tracker' ) ] );
		}

		$status         = get_post_meta( $post_id, '_gist_status', true );
		$coverage_state = get_post_meta( $post_id, '_gist_coverage_state', true );
		$last_checked   = get_post_meta( $post_id, '_gist_last_checked', true );
		$canonical_url  = get_post_meta( $post_id, '_gist_canonical_url', true );

		wp_send_json_success( [
			'status'         => $status ?: 'pending',
			'status_label'   => GIST_Plugin::get_status_label( $status ?: 'pending' ),
			'status_icon'    => GIST_Plugin::get_status_icon( $status ?: 'pending' ),
			'coverage_state' => $coverage_state,
			'last_checked'   => $last_checked,
			'canonical_url'  => $canonical_url,
		] );
	}

	/**
	 * Handle: Clear the queue.
	 * Action: gist_clear_queue
	 */
	public static function handle_gist_clear_queue(): void {
		self::verify_request();

		$status = sanitize_key( $_POST['queue_status'] ?? '' );
		$deleted = GIST_Queue::clear( $status ?: null );

		wp_send_json_success( [
			/* translators: %d: number of queue items deleted */
			'message' => sprintf( __( '%d queue items cleared.', 'google-index-status-tracker' ), $deleted ),
			'deleted' => $deleted,
		] );
	}

	/**
	 * Handle: Reset all post index statuses.
	 * Action: gist_reset_status
	 */
	public static function handle_gist_reset_status(): void {
		self::verify_request();

		global $wpdb;

		$meta_keys = [ '_gist_status', '_gist_coverage_state', '_gist_last_checked', '_gist_canonical_url' ];
		$deleted   = 0;

		foreach ( $meta_keys as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$deleted += (int) $wpdb->delete( $wpdb->postmeta, [ 'meta_key' => $key ], [ '%s' ] );
		}

		wp_send_json_success( [
			'message' => __( 'All index statuses have been reset.', 'google-index-status-tracker' ),
		] );
	}
}
