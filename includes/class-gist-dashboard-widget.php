<?php
/**
 * WordPress dashboard overview widget.
 *
 * @package GoogleIndexStatusTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GIST_Dashboard_Widget
 *
 * Renders the Index Status Overview widget on the WordPress dashboard.
 */
class GIST_Dashboard_Widget {

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'wp_dashboard_setup', [ self::class, 'register_widget' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'maybe_enqueue_chartjs' ] );
	}

	/**
	 * Register the dashboard widget.
	 */
	public static function register_widget(): void {
		wp_add_dashboard_widget(
			'gist_dashboard_widget',
			'<span class="dashicons dashicons-search" style="color:#2271b1;vertical-align:middle;margin-right:6px;"></span>' . __( 'Index Status Overview', 'google-index-status-tracker' ),
			[ self::class, 'render_widget' ]
		);
	}

	/**
	 * Only load Chart.js on the dashboard page.
	 *
	 * @param  string $hook Current admin page hook.
	 */
	public static function maybe_enqueue_chartjs( string $hook ): void {
		if ( 'index.php' !== $hook ) {
			return;
		}

		wp_enqueue_script(
			'chartjs',
			'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js',
			[],
			'4.4.0',
			true
		);
	}

	/**
	 * Get the index status summary counts.
	 *
	 * @return array Counts by status.
	 */
	private static function get_summary(): array {
		global $wpdb;

		$settings   = get_option( 'gist_settings', [] );
		$post_types = $settings['post_types'] ?? [ 'post', 'page' ];
		$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );

		// Total published posts of tracked types.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ({$placeholders}) AND post_status = 'publish'",
				...$post_types
			)
		);

		// Status breakdown from post meta.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT pm.meta_value as status, COUNT(*) as cnt
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
				WHERE pm.meta_key = '_gist_status'
				AND p.post_type IN ({$placeholders})
				AND p.post_status = 'publish'
				GROUP BY pm.meta_value",
				...$post_types
			)
		);

		$counts = [
			'indexed'             => 0,
			'not_indexed'         => 0,
			'crawled_not_indexed' => 0,
			'discovered'          => 0,
			'error'               => 0,
		];

		foreach ( $rows as $row ) {
			if ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] = (int) $row->cnt;
			}
		}

		$checked = array_sum( array_values( $counts ) );
		$counts['pending'] = max( 0, $total - $checked );
		$counts['total']   = $total;

		return $counts;
	}

	/**
	 * Render the widget HTML.
	 */
	public static function render_widget(): void {
		$counts     = self::get_summary();
		$trend_data = get_option( 'gist_trend_data', [] );
		$api_count  = GIST_API::get_daily_api_count();
		$api_limit  = GIST_API::get_daily_api_limit();
		$api_pct    = $api_limit > 0 ? round( ( $api_count / $api_limit ) * 100 ) : 0;
		$total      = $counts['total'];
		$indexed_pct = $total > 0 ? round( ( $counts['indexed'] / $total ) * 100 ) : 0;
		?>
		<div class="gist-widget">

			<!-- Summary Cards -->
			<div class="gist-widget-cards">
				<div class="gist-widget-card gist-card-total">
					<div class="gist-card-value"><?php echo esc_html( number_format_i18n( $counts['total'] ) ); ?></div>
					<div class="gist-card-label"><?php esc_html_e( 'Total Posts', 'google-index-status-tracker' ); ?></div>
				</div>
				<div class="gist-widget-card gist-card-indexed">
					<div class="gist-card-value"><?php echo esc_html( number_format_i18n( $counts['indexed'] ) ); ?></div>
					<div class="gist-card-label">✅ <?php esc_html_e( 'Indexed', 'google-index-status-tracker' ); ?></div>
				</div>
				<div class="gist-widget-card gist-card-not-indexed">
					<div class="gist-card-value"><?php echo esc_html( number_format_i18n( $counts['not_indexed'] ) ); ?></div>
					<div class="gist-card-label">❌ <?php esc_html_e( 'Not Indexed', 'google-index-status-tracker' ); ?></div>
				</div>
				<div class="gist-widget-card gist-card-pending">
					<div class="gist-card-value"><?php echo esc_html( number_format_i18n( $counts['pending'] ) ); ?></div>
					<div class="gist-card-label">⏱️ <?php esc_html_e( 'Pending', 'google-index-status-tracker' ); ?></div>
				</div>
			</div>

			<!-- Charts Row -->
			<div class="gist-widget-charts">
				<!-- Donut Chart -->
				<div class="gist-chart-wrap gist-donut-wrap">
					<div class="gist-chart-title"><?php esc_html_e( 'Index Distribution', 'google-index-status-tracker' ); ?></div>
					<div class="gist-donut-container">
						<canvas id="gist_donut_chart" width="140" height="140"></canvas>
						<div class="gist-donut-center">
							<span class="gist-donut-pct"><?php echo esc_html( $indexed_pct ); ?>%</span>
							<span class="gist-donut-sub"><?php esc_html_e( 'Indexed', 'google-index-status-tracker' ); ?></span>
						</div>
					</div>
				</div>

				<!-- Line Chart (Trend) -->
				<div class="gist-chart-wrap gist-trend-wrap">
					<div class="gist-chart-title"><?php esc_html_e( 'Index Growth (30 Days)', 'google-index-status-tracker' ); ?></div>
					<?php if ( count( $trend_data ) > 1 ) : ?>
						<canvas id="gist_trend_chart" height="130"></canvas>
					<?php else : ?>
						<p class="gist-no-trend"><?php esc_html_e( 'Trend data will appear after the daily cron runs for at least 2 days.', 'google-index-status-tracker' ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<!-- Additional Stats -->
			<div class="gist-widget-stats">
				<?php if ( $counts['crawled_not_indexed'] > 0 ) : ?>
					<div class="gist-stat-row">
						<span>⚠️ <?php esc_html_e( 'Crawled Not Indexed:', 'google-index-status-tracker' ); ?></span>
						<strong><?php echo esc_html( number_format_i18n( $counts['crawled_not_indexed'] ) ); ?></strong>
					</div>
				<?php endif; ?>
				<?php if ( $counts['discovered'] > 0 ) : ?>
					<div class="gist-stat-row">
						<span>⏳ <?php esc_html_e( 'Discovered Not Indexed:', 'google-index-status-tracker' ); ?></span>
						<strong><?php echo esc_html( number_format_i18n( $counts['discovered'] ) ); ?></strong>
					</div>
				<?php endif; ?>
				<?php if ( $counts['error'] > 0 ) : ?>
					<div class="gist-stat-row gist-stat-error">
						<span>🔴 <?php esc_html_e( 'Errors:', 'google-index-status-tracker' ); ?></span>
						<strong><?php echo esc_html( number_format_i18n( $counts['error'] ) ); ?></strong>
					</div>
				<?php endif; ?>

				<!-- API Usage Bar -->
				<div class="gist-api-usage">
					<div class="gist-api-label">
						<span><?php esc_html_e( 'API Calls Today:', 'google-index-status-tracker' ); ?></span>
						<span><?php echo esc_html( $api_count . ' / ' . $api_limit ); ?></span>
					</div>
					<div class="gist-api-bar-bg">
						<div class="gist-api-bar-fill <?php echo $api_pct > 85 ? 'gist-api-warning' : ''; ?>"
							style="width:<?php echo esc_attr( $api_pct ); ?>%"></div>
					</div>
				</div>
			</div>

			<!-- Footer Links -->
			<div class="gist-widget-footer">
				<a href="<?php echo esc_url( admin_url( 'edit.php?gist_status=not_indexed' ) ); ?>">
					<?php esc_html_e( 'View Not Indexed', 'google-index-status-tracker' ); ?> →
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=gist-settings' ) ); ?>">
					<?php esc_html_e( 'Settings', 'google-index-status-tracker' ); ?>
				</a>
			</div>
		</div>

		<!-- Chart JS data -->
		<?php if ( $total > 0 ) : ?>
		<script>
		(function() {
			const gistDonutData = {
				labels: [
					<?php echo wp_json_encode( __( 'Indexed', 'google-index-status-tracker' ) ); ?>,
					<?php echo wp_json_encode( __( 'Not Indexed', 'google-index-status-tracker' ) ); ?>,
					<?php echo wp_json_encode( __( 'Crawled Not Indexed', 'google-index-status-tracker' ) ); ?>,
					<?php echo wp_json_encode( __( 'Discovered', 'google-index-status-tracker' ) ); ?>,
					<?php echo wp_json_encode( __( 'Error', 'google-index-status-tracker' ) ); ?>,
					<?php echo wp_json_encode( __( 'Pending', 'google-index-status-tracker' ) ); ?>,
				],
				data: [
					<?php echo esc_html( $counts['indexed'] ); ?>,
					<?php echo esc_html( $counts['not_indexed'] ); ?>,
					<?php echo esc_html( $counts['crawled_not_indexed'] ); ?>,
					<?php echo esc_html( $counts['discovered'] ); ?>,
					<?php echo esc_html( $counts['error'] ); ?>,
					<?php echo esc_html( $counts['pending'] ); ?>,
				],
				colors: ['#22c55e','#ef4444','#f59e0b','#8b5cf6','#ec4899','#94a3b8'],
			};

			<?php if ( count( $trend_data ) > 1 ) : ?>
			const gistTrendData = {
				labels: <?php echo wp_json_encode( array_column( $trend_data, 'date' ) ); ?>,
				data: <?php echo wp_json_encode( array_column( $trend_data, 'indexed' ) ); ?>,
			};
			<?php endif; ?>

			document.addEventListener('DOMContentLoaded', function() {
				// Donut Chart.
				const donutCanvas = document.getElementById('gist_donut_chart');
				if (donutCanvas && typeof Chart !== 'undefined') {
					new Chart(donutCanvas, {
						type: 'doughnut',
						data: {
							labels: gistDonutData.labels,
							datasets: [{
								data: gistDonutData.data,
								backgroundColor: gistDonutData.colors,
								borderWidth: 2,
								borderColor: '#fff',
								hoverOffset: 4,
							}],
						},
						options: {
							cutout: '70%',
							plugins: {
								legend: { display: false },
								tooltip: { enabled: true },
							},
							animation: { animateScale: true },
						},
					});
				}

				<?php if ( count( $trend_data ) > 1 ) : ?>
				// Trend Chart.
				const trendCanvas = document.getElementById('gist_trend_chart');
				if (trendCanvas && typeof Chart !== 'undefined') {
					new Chart(trendCanvas, {
						type: 'line',
						data: {
							labels: gistTrendData.labels,
							datasets: [{
								label: <?php echo wp_json_encode( __( 'Indexed', 'google-index-status-tracker' ) ); ?>,
								data: gistTrendData.data,
								borderColor: '#22c55e',
								backgroundColor: 'rgba(34,197,94,0.1)',
								borderWidth: 2,
								fill: true,
								tension: 0.4,
								pointRadius: 3,
							}],
						},
						options: {
							responsive: true,
							plugins: { legend: { display: false } },
							scales: {
								x: {
									ticks: { maxTicksLimit: 7, font: { size: 10 } },
									grid: { display: false },
								},
								y: {
									ticks: { font: { size: 10 } },
									beginAtZero: false,
								},
							},
						},
					});
				}
				<?php endif; ?>
			});
		})();
		</script>
		<?php endif; ?>
		<?php
	}
}
