<?php
/**
 * Settings page for Google Index Status Tracker.
 *
 * @package GoogleIndexStatusTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GIST_Settings
 *
 * Handles the plugin settings page under SEO → Google Index Status.
 */
class GIST_Settings {

	/**
	 * Option name for plugin settings.
	 */
	const OPTION_NAME = 'gist_settings';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', [ self::class, 'add_menu_page' ] );
		add_action( 'admin_init', [ self::class, 'register_settings' ] );
		add_action( 'admin_post_gist_save_settings', [ self::class, 'handle_settings_save' ] );
	}

	/**
	 * Add menu page to admin sidebar.
	 */
	public static function add_menu_page(): void {
		// Add as top-level menu if no SEO menu parent exists.
		add_menu_page(
			__( 'Google Index Status', 'google-index-status-tracker' ),
			__( 'Index Status', 'google-index-status-tracker' ),
			'manage_options',
			'gist-settings',
			[ self::class, 'render_page' ],
			'dashicons-search',
			80
		);
	}

	/**
	 * Register WordPress Settings API.
	 */
	public static function register_settings(): void {
		register_setting(
			'gist_settings_group',
			self::OPTION_NAME,
			[ 'sanitize_callback' => [ self::class, 'sanitize_settings' ] ]
		);
	}

	/**
	 * Handle the settings form save (including JSON file upload).
	 */
	public static function handle_settings_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'google-index-status-tracker' ) );
		}

		check_admin_referer( 'gist_settings_save', 'gist_nonce' );

		// Handle file upload.
		if ( ! empty( $_FILES['gist_service_account_json']['tmp_name'] ) ) {
			$file = $_FILES['gist_service_account_json'];

			if ( UPLOAD_ERR_OK !== $file['error'] ) {
				self::redirect_with_notice( 'error', __( 'File upload failed. Please try again.', 'google-index-status-tracker' ) );
				return;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$json_content = file_get_contents( $file['tmp_name'] );
			$decoded      = json_decode( $json_content, true );

			if ( null === $decoded ) {
				self::redirect_with_notice( 'error', __( 'Invalid JSON file. Please upload a valid Service Account JSON.', 'google-index-status-tracker' ) );
				return;
			}

			$validation = GIST_JWT::validate_service_account( $decoded );
			if ( is_wp_error( $validation ) ) {
				self::redirect_with_notice( 'error', $validation->get_error_message() );
				return;
			}

			// Store the JSON content (not the file).
			update_option( 'gist_service_account', $json_content );

			// Clear cached token.
			delete_transient( 'gist_token_' . md5( $decoded['client_email'] ?? '' ) );
		}

		// Save other settings.
		$settings = get_option( self::OPTION_NAME, [] );

		$settings['property_url']    = sanitize_text_field( $_POST['gist_property_url'] ?? '' );
		$settings['cron_schedule']   = sanitize_key( $_POST['gist_cron_schedule'] ?? 'daily' );
		$settings['auto_check']      = isset( $_POST['gist_auto_check'] );
		$settings['batch_size']      = min( 200, max( 1, (int) ( $_POST['gist_batch_size'] ?? 10 ) ) );
		$settings['cooldown_hours']  = min( 168, max( 1, (int) ( $_POST['gist_cooldown_hours'] ?? 24 ) ) );
		$settings['daily_api_limit'] = min( 2000, max( 100, (int) ( $_POST['gist_daily_api_limit'] ?? 1900 ) ) );
		$settings['post_types']      = array_map( 'sanitize_key', (array) ( $_POST['gist_post_types'] ?? [ 'post', 'page' ] ) );

		update_option( self::OPTION_NAME, $settings );

		// Reschedule cron if schedule changed.
		GIST_Cron::reschedule_auto_check( $settings['cron_schedule'] );

		self::redirect_with_notice( 'success', __( 'Settings saved successfully.', 'google-index-status-tracker' ) );
	}

	/**
	 * Sanitize settings array.
	 *
	 * @param  array $input Raw settings input.
	 * @return array Sanitized settings.
	 */
	public static function sanitize_settings( array $input ): array {
		return [
			'property_url'   => sanitize_text_field( $input['property_url'] ?? '' ),
			'cron_schedule'  => sanitize_key( $input['cron_schedule'] ?? 'daily' ),
			'auto_check'     => (bool) ( $input['auto_check'] ?? false ),
			'batch_size'     => min( 200, max( 1, (int) ( $input['batch_size'] ?? 10 ) ) ),
			'cooldown_hours' => min( 168, max( 1, (int) ( $input['cooldown_hours'] ?? 24 ) ) ),
			'daily_api_limit' => min( 2000, max( 100, (int) ( $input['daily_api_limit'] ?? 1900 ) ) ),
			'post_types'     => array_map( 'sanitize_key', (array) ( $input['post_types'] ?? [ 'post', 'page' ] ) ),
		];
	}

	/**
	 * Redirect back to settings page with a notice.
	 *
	 * @param  string $type    'success' or 'error'.
	 * @param  string $message Notice message.
	 */
	private static function redirect_with_notice( string $type, string $message ): void {
		set_transient( 'gist_settings_notice', [ 'type' => $type, 'message' => $message ], 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=gist-settings' ) );
		exit;
	}

	/**
	 * Get all registered public post types.
	 *
	 * @return array Post type objects.
	 */
	private static function get_post_types(): array {
		return get_post_types( [ 'public' => true ], 'objects' );
	}

	/**
	 * Render the full settings page.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings         = get_option( self::OPTION_NAME, [] );
		$service_account  = GIST_API::get_service_account();
		$has_credentials  = null !== $service_account;
		$has_property     = ! empty( $settings['property_url'] );
		$notice           = get_transient( 'gist_settings_notice' );
		$queue_counts     = GIST_Queue::get_counts();
		$api_count        = GIST_API::get_daily_api_count();
		$api_limit        = GIST_API::get_daily_api_limit();
		$cron_info        = GIST_Cron::get_schedule_info();
		$post_types       = self::get_post_types();
		$selected_types   = $settings['post_types'] ?? [ 'post', 'page' ];

		if ( $notice ) {
			delete_transient( 'gist_settings_notice' );
		}

		$active_tab = sanitize_key( $_GET['tab'] ?? 'general' );
		?>
		<div class="wrap gist-settings-wrap">
			<h1 class="gist-page-title">
				<span class="dashicons dashicons-search"></span>
				<?php esc_html_e( 'Google Index Status Tracker', 'google-index-status-tracker' ); ?>
			</h1>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible gist-notice">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<!-- Status Cards -->
			<div class="gist-status-cards">
				<div class="gist-status-card <?php echo $has_credentials ? 'is-connected' : 'is-disconnected'; ?>">
					<div class="gist-card-icon"><?php echo $has_credentials ? '🔑' : '⚠️'; ?></div>
					<div class="gist-card-info">
						<strong><?php esc_html_e( 'Service Account', 'google-index-status-tracker' ); ?></strong>
						<span>
							<?php if ( $has_credentials ) : ?>
								<?php echo esc_html( $service_account['client_email'] ?? '' ); ?>
							<?php else : ?>
								<?php esc_html_e( 'Not configured', 'google-index-status-tracker' ); ?>
							<?php endif; ?>
						</span>
					</div>
				</div>
				<div class="gist-status-card <?php echo $has_property ? 'is-connected' : 'is-disconnected'; ?>">
					<div class="gist-card-icon"><?php echo $has_property ? '🌐' : '⚠️'; ?></div>
					<div class="gist-card-info">
						<strong><?php esc_html_e( 'Search Console Property', 'google-index-status-tracker' ); ?></strong>
						<span><?php echo $has_property ? esc_html( $settings['property_url'] ) : esc_html__( 'Not configured', 'google-index-status-tracker' ); ?></span>
					</div>
				</div>
				<div class="gist-status-card">
					<div class="gist-card-icon">📊</div>
					<div class="gist-card-info">
						<strong><?php esc_html_e( 'Daily API Calls', 'google-index-status-tracker' ); ?></strong>
						<span><?php echo esc_html( $api_count . ' / ' . $api_limit ); ?></span>
					</div>
				</div>
				<div class="gist-status-card">
					<div class="gist-card-icon">⏱️</div>
					<div class="gist-card-info">
						<strong><?php esc_html_e( 'Queue (Pending)', 'google-index-status-tracker' ); ?></strong>
						<span><?php echo esc_html( $queue_counts['pending'] ); ?></span>
					</div>
				</div>
			</div>

			<!-- Tabs -->
			<nav class="nav-tab-wrapper gist-tabs">
				<a href="?page=gist-settings&tab=general" class="nav-tab <?php echo 'general' === $active_tab ? 'nav-tab-active' : ''; ?>">
					⚙️ <?php esc_html_e( 'General', 'google-index-status-tracker' ); ?>
				</a>
				<a href="?page=gist-settings&tab=schedule" class="nav-tab <?php echo 'schedule' === $active_tab ? 'nav-tab-active' : ''; ?>">
					🕐 <?php esc_html_e( 'Schedule', 'google-index-status-tracker' ); ?>
				</a>
				<a href="?page=gist-settings&tab=tools" class="nav-tab <?php echo 'tools' === $active_tab ? 'nav-tab-active' : ''; ?>">
					🔧 <?php esc_html_e( 'Tools', 'google-index-status-tracker' ); ?>
				</a>
			</nav>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="gist-settings-form">
				<input type="hidden" name="action" value="gist_save_settings">
				<?php wp_nonce_field( 'gist_settings_save', 'gist_nonce' ); ?>

				<?php if ( 'general' === $active_tab ) : ?>
					<!-- General Tab -->
					<div class="gist-tab-content">
						<div class="gist-settings-section">
							<h2><?php esc_html_e( 'Google Service Account', 'google-index-status-tracker' ); ?></h2>
							<p class="description">
								<?php esc_html_e( 'Upload your Google Service Account JSON key file. Go to Google Cloud Console → IAM & Admin → Service Accounts to create one.', 'google-index-status-tracker' ); ?>
							</p>
							<table class="form-table">
								<tr>
									<th><?php esc_html_e( 'Service Account JSON', 'google-index-status-tracker' ); ?></th>
									<td>
										<div class="gist-file-upload-wrap">
											<?php if ( $has_credentials ) : ?>
												<div class="gist-credential-info">
													<span class="gist-badge gist-badge-success">✅ <?php esc_html_e( 'Configured', 'google-index-status-tracker' ); ?></span>
													<span class="gist-email"><?php echo esc_html( $service_account['client_email'] ?? '' ); ?></span>
												</div>
												<p><?php esc_html_e( 'Upload a new file to replace existing credentials:', 'google-index-status-tracker' ); ?></p>
											<?php endif; ?>
											<label class="gist-file-label" for="gist_service_account_json">
												<span class="dashicons dashicons-upload"></span>
												<?php esc_html_e( 'Choose JSON File', 'google-index-status-tracker' ); ?>
											</label>
											<input type="file" id="gist_service_account_json" name="gist_service_account_json" accept=".json,application/json" class="gist-file-input">
											<span class="gist-file-name" id="gist_file_name"><?php esc_html_e( 'No file chosen', 'google-index-status-tracker' ); ?></span>
										</div>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Search Console Property', 'google-index-status-tracker' ); ?></th>
									<td>
										<input type="text" name="gist_property_url" id="gist_property_url"
											value="<?php echo esc_attr( $settings['property_url'] ?? '' ); ?>"
											placeholder="sc-domain:example.com"
											class="regular-text">
										<p class="description">
											<?php esc_html_e( 'Format: sc-domain:example.com (domain property) or https://example.com/ (URL prefix property).', 'google-index-status-tracker' ); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Post Types to Track', 'google-index-status-tracker' ); ?></th>
									<td>
										<?php foreach ( $post_types as $pt ) : ?>
											<label class="gist-checkbox-label">
												<input type="checkbox" name="gist_post_types[]"
													value="<?php echo esc_attr( $pt->name ); ?>"
													<?php checked( in_array( $pt->name, $selected_types, true ) ); ?>>
												<?php echo esc_html( $pt->labels->name . ' (' . $pt->name . ')' ); ?>
											</label><br>
										<?php endforeach; ?>
									</td>
								</tr>
							</table>

							<div class="gist-test-connection-wrap">
								<button type="button" id="gist_test_connection" class="button button-secondary">
									<span class="dashicons dashicons-plugins-checked"></span>
									<?php esc_html_e( 'Test Connection', 'google-index-status-tracker' ); ?>
								</button>
								<span class="gist-connection-result" id="gist_connection_result"></span>
							</div>
						</div>

						<div class="gist-settings-section">
							<h2><?php esc_html_e( 'API Quota Settings', 'google-index-status-tracker' ); ?></h2>
							<table class="form-table">
								<tr>
									<th><?php esc_html_e( 'Daily API Call Limit', 'google-index-status-tracker' ); ?></th>
									<td>
										<input type="number" name="gist_daily_api_limit"
											value="<?php echo esc_attr( $settings['daily_api_limit'] ?? 1900 ); ?>"
											min="100" max="2000" class="small-text">
										<p class="description"><?php esc_html_e( 'Max: 2000 (Google\'s limit). Recommended: 1900 (buffer).', 'google-index-status-tracker' ); ?></p>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Cooldown Period (Hours)', 'google-index-status-tracker' ); ?></th>
									<td>
										<input type="number" name="gist_cooldown_hours"
											value="<?php echo esc_attr( $settings['cooldown_hours'] ?? 24 ); ?>"
											min="1" max="168" class="small-text">
										<p class="description"><?php esc_html_e( 'Minimum hours before rechecking the same URL. Default: 24.', 'google-index-status-tracker' ); ?></p>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Batch Size', 'google-index-status-tracker' ); ?></th>
									<td>
										<input type="number" name="gist_batch_size"
											value="<?php echo esc_attr( $settings['batch_size'] ?? 10 ); ?>"
											min="1" max="200" class="small-text">
										<p class="description"><?php esc_html_e( 'URLs to check per cron run. Default: 10.', 'google-index-status-tracker' ); ?></p>
									</td>
								</tr>
							</table>
						</div>
					</div>

				<?php elseif ( 'schedule' === $active_tab ) : ?>
					<!-- Schedule Tab -->
					<div class="gist-tab-content">
						<div class="gist-settings-section">
							<h2><?php esc_html_e( 'Automatic Check Schedule', 'google-index-status-tracker' ); ?></h2>
							<table class="form-table">
								<tr>
									<th><?php esc_html_e( 'Auto Check', 'google-index-status-tracker' ); ?></th>
									<td>
										<label>
											<input type="checkbox" name="gist_auto_check" value="1"
												<?php checked( (bool) ( $settings['auto_check'] ?? false ) ); ?>>
											<?php esc_html_e( 'Enable automatic background checks', 'google-index-status-tracker' ); ?>
										</label>
										<p class="description"><?php esc_html_e( 'When enabled, all published posts will be automatically added to the check queue.', 'google-index-status-tracker' ); ?></p>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Check Frequency', 'google-index-status-tracker' ); ?></th>
									<td>
										<?php
										$schedules = [
											'hourly'  => __( 'Every Hour', 'google-index-status-tracker' ),
											'6hourly' => __( 'Every 6 Hours', 'google-index-status-tracker' ),
											'daily'   => __( 'Daily', 'google-index-status-tracker' ),
											'weekly'  => __( 'Weekly', 'google-index-status-tracker' ),
										];
										?>
										<select name="gist_cron_schedule">
											<?php foreach ( $schedules as $value => $label ) : ?>
												<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['cron_schedule'] ?? 'daily', $value ); ?>>
													<?php echo esc_html( $label ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
							</table>

							<div class="gist-settings-section">
								<h3><?php esc_html_e( 'Cron Event Status', 'google-index-status-tracker' ); ?></h3>
								<table class="widefat striped gist-cron-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Event', 'google-index-status-tracker' ); ?></th>
											<th><?php esc_html_e( 'Next Run', 'google-index-status-tracker' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $cron_info as $event => $next ) : ?>
											<tr>
												<td><code><?php echo esc_html( $event ); ?></code></td>
												<td><?php echo esc_html( $next ); ?></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
								<p class="description">
									<?php esc_html_e( 'Note: WP Cron fires on page visits. For high-traffic sites, set up a real cron job:', 'google-index-status-tracker' ); ?>
									<code>*/5 * * * * wget -q -O - <?php echo esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ); ?> &gt; /dev/null 2&gt;&amp;1</code>
								</p>
							</div>
						</div>
					</div>

				<?php elseif ( 'tools' === $active_tab ) : ?>
					<!-- Tools Tab -->
					<div class="gist-tab-content">
						<div class="gist-settings-section">
							<h2><?php esc_html_e( 'Queue Management', 'google-index-status-tracker' ); ?></h2>
							<table class="widefat striped gist-queue-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Status', 'google-index-status-tracker' ); ?></th>
										<th><?php esc_html_e( 'Count', 'google-index-status-tracker' ); ?></th>
										<th><?php esc_html_e( 'Action', 'google-index-status-tracker' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $queue_counts as $status => $count ) : ?>
										<tr>
											<td><?php echo esc_html( ucfirst( $status ) ); ?></td>
											<td><?php echo esc_html( $count ); ?></td>
											<td>
												<?php if ( $count > 0 && 'processing' !== $status ) : ?>
													<button type="button" class="button button-small gist-clear-queue"
														data-status="<?php echo esc_attr( $status ); ?>">
														<?php esc_html_e( 'Clear', 'google-index-status-tracker' ); ?>
													</button>
												<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							<p>
								<button type="button" class="button button-secondary gist-clear-queue" data-status="">
									🗑️ <?php esc_html_e( 'Clear All Queue', 'google-index-status-tracker' ); ?>
								</button>
							</p>
						</div>

						<div class="gist-settings-section gist-danger-zone">
							<h2><?php esc_html_e( 'Danger Zone', 'google-index-status-tracker' ); ?></h2>
							<p><?php esc_html_e( 'These actions cannot be undone.', 'google-index-status-tracker' ); ?></p>
							<button type="button" class="button button-secondary" id="gist_reset_all_statuses">
								🔄 <?php esc_html_e( 'Reset All Index Statuses', 'google-index-status-tracker' ); ?>
							</button>
							<p class="description"><?php esc_html_e( 'Removes all stored index status data from all posts. Posts will show "Pending" until re-checked.', 'google-index-status-tracker' ); ?></p>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( 'tools' !== $active_tab ) : ?>
					<p class="submit">
						<button type="submit" class="button button-primary button-large">
							<?php esc_html_e( 'Save Settings', 'google-index-status-tracker' ); ?>
						</button>
					</p>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}
}
