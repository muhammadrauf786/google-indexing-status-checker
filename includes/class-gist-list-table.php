<?php
/**
 * Posts/Pages list table column and filter integration.
 *
 * @package GoogleIndexStatusTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GIST_List_Table
 *
 * Adds the Index Status column, per-row Check Now action, and
 * filter links to the WordPress Posts and Pages list screens.
 */
class GIST_List_Table {

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		$settings   = get_option( 'gist_settings', [] );
		$post_types = $settings['post_types'] ?? [ 'post', 'page' ];

		foreach ( $post_types as $pt ) {
			// Add column header.
			add_filter( "manage_{$pt}_posts_columns", [ self::class, 'add_status_column' ] );

			// Render column content.
			add_action( "manage_{$pt}_posts_custom_column", [ self::class, 'render_column' ], 10, 2 );

			// Make column sortable.
			add_filter( "manage_edit-{$pt}_sortable_columns", [ self::class, 'make_column_sortable' ] );

			// Add per-row action link.
			add_filter( "{$pt}_row_actions", [ self::class, 'add_row_action' ], 10, 2 );
		}

		// Handle sort query modification.
		add_action( 'pre_get_posts', [ self::class, 'handle_sort_query' ] );

		// Add filter links above the table.
		add_filter( 'views_edit-post', [ self::class, 'add_filter_links' ] );
		add_filter( 'views_edit-page', [ self::class, 'add_filter_links' ] );

		// Handle filter query.
		add_action( 'pre_get_posts', [ self::class, 'handle_filter_query' ] );

		// Add bulk action.
		add_filter( 'bulk_actions-edit-post', [ self::class, 'add_bulk_action' ] );
		add_filter( 'bulk_actions-edit-page', [ self::class, 'add_bulk_action' ] );
		add_filter( 'handle_bulk_actions-edit-post', [ self::class, 'handle_bulk_action' ], 10, 3 );
		add_filter( 'handle_bulk_actions-edit-page', [ self::class, 'handle_bulk_action' ], 10, 3 );

		// Show admin notice after bulk action.
		add_action( 'admin_notices', [ self::class, 'show_bulk_notice' ] );
	}

	/**
	 * Add the Index Status column to the posts table.
	 *
	 * @param  array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public static function add_status_column( array $columns ): array {
		// Insert after the title column.
		$new_columns = [];
		foreach ( $columns as $key => $value ) {
			$new_columns[ $key ] = $value;
			if ( 'title' === $key ) {
				$new_columns['gist_index_status'] = __( 'Index Status', 'google-index-status-tracker' );
			}
		}
		return $new_columns;
	}

	/**
	 * Render content for the Index Status column.
	 *
	 * @param  string $column  Column key.
	 * @param  int    $post_id Post ID.
	 */
	public static function render_column( string $column, int $post_id ): void {
		if ( 'gist_index_status' !== $column ) {
			return;
		}

		$status    = get_post_meta( $post_id, '_gist_status', true ) ?: 'pending';
		$last_checked = get_post_meta( $post_id, '_gist_last_checked', true );
		$coverage  = get_post_meta( $post_id, '_gist_coverage_state', true );
		$icon      = GIST_Plugin::get_status_icon( $status );
		$label     = GIST_Plugin::get_status_label( $status );
		$css_class = GIST_Plugin::get_status_css_class( $status );

		$nonce = wp_create_nonce( 'gist_ajax_nonce' );
		?>
		<div class="gist-col-status" data-post-id="<?php echo esc_attr( $post_id ); ?>">
			<span class="gist-badge <?php echo esc_attr( $css_class ); ?>" title="<?php echo esc_attr( $coverage ); ?>">
				<?php echo esc_html( $icon . ' ' . $label ); ?>
			</span>
			<?php if ( ! empty( $last_checked ) ) : ?>
				<span class="gist-col-date"><?php echo esc_html( human_time_diff( strtotime( $last_checked ) ) . ' ago' ); ?></span>
			<?php endif; ?>
			<div class="gist-col-actions">
				<button type="button" class="button-link gist-check-now-inline"
					data-post-id="<?php echo esc_attr( $post_id ); ?>"
					data-nonce="<?php echo esc_attr( $nonce ); ?>">
					<span class="dashicons dashicons-update" aria-hidden="true"></span>
					<span class="gist-check-label"><?php esc_html_e( 'Check Now', 'google-index-status-tracker' ); ?></span>
					<span class="spinner" style="display:none;float:none;margin:0;"></span>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Make the Index Status column sortable.
	 *
	 * @param  array $sortable_columns Existing sortable columns.
	 * @return array Modified sortable columns.
	 */
	public static function make_column_sortable( array $sortable_columns ): array {
		$sortable_columns['gist_index_status'] = 'gist_index_status';
		return $sortable_columns;
	}

	/**
	 * Modify the WP_Query to sort by index status.
	 *
	 * @param  WP_Query $query Current query.
	 */
	public static function handle_sort_query( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( 'gist_index_status' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', '_gist_status' );
			$query->set( 'orderby', 'meta_value' );
		}
	}

	/**
	 * Add per-row "Check Now" quick action.
	 *
	 * @param  array   $actions Existing row actions.
	 * @param  WP_Post $post    Current post.
	 * @return array Modified row actions.
	 */
	public static function add_row_action( array $actions, WP_Post $post ): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $actions;
		}

		$nonce = wp_create_nonce( 'gist_ajax_nonce' );
		$actions['gist_check'] = sprintf(
			'<a href="#" class="gist-check-now-row" data-post-id="%d" data-nonce="%s">%s</a>',
			$post->ID,
			esc_attr( $nonce ),
			esc_html__( 'Check Index', 'google-index-status-tracker' )
		);

		return $actions;
	}

	/**
	 * Add filter links above the posts table.
	 *
	 * @param  array $views Current filter links.
	 * @return array Modified filter links.
	 */
	public static function add_filter_links( array $views ): array {
		global $typenow;

		$current    = sanitize_key( $_GET['gist_status'] ?? '' );
		$base_url   = admin_url( "edit.php?post_type={$typenow}" );

		$statuses = [
			'indexed'             => __( 'Indexed', 'google-index-status-tracker' ),
			'not_indexed'         => __( 'Not Indexed', 'google-index-status-tracker' ),
			'crawled_not_indexed' => __( 'Crawled Not Indexed', 'google-index-status-tracker' ),
			'discovered'          => __( 'Discovered', 'google-index-status-tracker' ),
			'error'               => __( 'Errors', 'google-index-status-tracker' ),
			'pending'             => __( 'Pending', 'google-index-status-tracker' ),
		];

		foreach ( $statuses as $status => $label ) {
			$count = self::get_status_count( $status, $typenow );
			if ( $count > 0 || $status === $current ) {
				$url         = add_query_arg( 'gist_status', $status, $base_url );
				$icon        = GIST_Plugin::get_status_icon( $status );
				$is_active   = $current === $status;
				$class       = $is_active ? 'current' : '';

				$views[ 'gist_' . $status ] = sprintf(
					'<a href="%s" class="%s">%s %s <span class="count">(%s)</span></a>',
					esc_url( $url ),
					esc_attr( $class ),
					esc_html( $icon ),
					esc_html( $label ),
					esc_html( number_format_i18n( $count ) )
				);
			}
		}

		return $views;
	}

	/**
	 * Modify the main WP_Query to filter by index status.
	 *
	 * @param  WP_Query $query Current query.
	 */
	public static function handle_filter_query( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$status = sanitize_key( $_GET['gist_status'] ?? '' );
		if ( empty( $status ) ) {
			return;
		}

		$allowed = [ 'indexed', 'not_indexed', 'crawled_not_indexed', 'discovered', 'error', 'pending' ];
		if ( ! in_array( $status, $allowed, true ) ) {
			return;
		}

		$meta_query = $query->get( 'meta_query' ) ?: [];

		if ( 'pending' === $status ) {
			// "Pending" = no _gist_status meta OR meta = 'pending'.
			$meta_query[] = [
				'relation' => 'OR',
				[
					'key'     => '_gist_status',
					'compare' => 'NOT EXISTS',
				],
				[
					'key'   => '_gist_status',
					'value' => 'pending',
				],
			];
		} else {
			$meta_query[] = [
				'key'   => '_gist_status',
				'value' => $status,
			];
		}

		$query->set( 'meta_query', $meta_query );
	}

	/**
	 * Add bulk action to the posts list screen.
	 *
	 * @param  array $actions Existing bulk actions.
	 * @return array Modified bulk actions.
	 */
	public static function add_bulk_action( array $actions ): array {
		$actions['gist_check_selected'] = __( '🔍 Check Index Status', 'google-index-status-tracker' );
		return $actions;
	}

	/**
	 * Handle the bulk Check Index Status action.
	 *
	 * @param  string $redirect_url Redirect URL.
	 * @param  string $action       Bulk action name.
	 * @param  int[]  $post_ids     Selected post IDs.
	 * @return string Redirect URL.
	 */
	public static function handle_bulk_action( string $redirect_url, string $action, array $post_ids ): string {
		if ( 'gist_check_selected' !== $action ) {
			return $redirect_url;
		}

		$queued = GIST_Queue::add_bulk( array_map( 'intval', $post_ids ) );

		return add_query_arg(
			[
				'gist_bulk_queued' => $queued,
				'gist_bulk_total'  => count( $post_ids ),
			],
			$redirect_url
		);
	}

	/**
	 * Show admin notice after bulk queue action.
	 */
	public static function show_bulk_notice(): void {
		if ( empty( $_GET['gist_bulk_queued'] ) ) {
			return;
		}

		$queued = (int) $_GET['gist_bulk_queued'];
		$total  = (int) ( $_GET['gist_bulk_total'] ?? $queued );

		echo '<div class="notice notice-success is-dismissible"><p>' .
			sprintf(
				/* translators: 1: queued count, 2: total selected */
				esc_html__( '%1$d of %2$d posts added to the index check queue.', 'google-index-status-tracker' ),
				esc_html( $queued ),
				esc_html( $total )
			) .
			'</p></div>';
	}

	/**
	 * Count posts with a specific index status.
	 *
	 * @param  string $status    Status value.
	 * @param  string $post_type Post type slug.
	 * @return int Count.
	 */
	private static function get_status_count( string $status, string $post_type ): int {
		global $wpdb;

		if ( 'pending' === $status ) {
			// Count published posts with no _gist_status meta.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(p.ID) FROM {$wpdb->posts} p
					LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_gist_status'
					WHERE p.post_type = %s AND p.post_status = 'publish'
					AND (pm.meta_value IS NULL OR pm.meta_value = 'pending')",
					$post_type
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(p.ID) FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
				WHERE p.post_type = %s AND p.post_status = 'publish'
				AND pm.meta_key = '_gist_status' AND pm.meta_value = %s",
				$post_type,
				$status
			)
		);
	}
}
