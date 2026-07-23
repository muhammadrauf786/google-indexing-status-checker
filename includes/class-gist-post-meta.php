<?php
/**
 * Post meta box for the post editor screen.
 *
 * @package GoogleIndexStatusTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GIST_Post_Meta
 *
 * Renders a meta box on the post editor showing the current index status
 * and providing a manual "Check Now" button.
 */
class GIST_Post_Meta {

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', [ self::class, 'add_meta_box' ] );
	}

	/**
	 * Register the meta box on all tracked post types.
	 */
	public static function add_meta_box(): void {
		$settings   = get_option( 'gist_settings', [] );
		$post_types = $settings['post_types'] ?? [ 'post', 'page' ];

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'gist_index_status',
				'<span class="dashicons dashicons-search" style="vertical-align:middle;margin-right:5px;"></span>' . __( 'Google Index Status', 'google-index-status-tracker' ),
				[ self::class, 'render_meta_box' ],
				$post_type,
				'side',
				'high'
			);
		}
	}

	/**
	 * Render the meta box content.
	 *
	 * @param  WP_Post $post Current post object.
	 */
	public static function render_meta_box( WP_Post $post ): void {
		$status         = get_post_meta( $post->ID, '_gist_status', true ) ?: 'pending';
		$coverage_state = get_post_meta( $post->ID, '_gist_coverage_state', true );
		$last_checked   = get_post_meta( $post->ID, '_gist_last_checked', true );
		$canonical_url  = get_post_meta( $post->ID, '_gist_canonical_url', true );
		$label          = GIST_Plugin::get_status_label( $status );
		$icon           = GIST_Plugin::get_status_icon( $status );
		$css_class      = GIST_Plugin::get_status_css_class( $status );
		$permalink      = get_permalink( $post->ID );
		?>
		<div class="gist-metabox" id="gist_metabox_<?php echo esc_attr( $post->ID ); ?>">

			<!-- Status Badge -->
			<div class="gist-metabox-status">
				<span class="gist-badge <?php echo esc_attr( $css_class ); ?>" id="gist_status_badge">
					<span class="gist-badge-icon" id="gist_status_icon"><?php echo esc_html( $icon ); ?></span>
					<span class="gist-badge-label" id="gist_status_label"><?php echo esc_html( $label ); ?></span>
				</span>
			</div>

			<!-- Details -->
			<div class="gist-metabox-details">
				<?php if ( ! empty( $coverage_state ) ) : ?>
					<div class="gist-detail-row">
						<span class="gist-detail-key"><?php esc_html_e( 'Coverage:', 'google-index-status-tracker' ); ?></span>
						<span class="gist-detail-value" id="gist_coverage_state"><?php echo esc_html( $coverage_state ); ?></span>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $canonical_url ) ) : ?>
					<div class="gist-detail-row">
						<span class="gist-detail-key"><?php esc_html_e( 'Canonical:', 'google-index-status-tracker' ); ?></span>
						<span class="gist-detail-value" id="gist_canonical_url">
							<a href="<?php echo esc_url( $canonical_url ); ?>" target="_blank" rel="noopener">
								<?php echo esc_html( wp_trim_words( $canonical_url, 5, '...' ) ); ?>
							</a>
						</span>
					</div>
				<?php endif; ?>

				<div class="gist-detail-row">
					<span class="gist-detail-key"><?php esc_html_e( 'Last Checked:', 'google-index-status-tracker' ); ?></span>
					<span class="gist-detail-value" id="gist_last_checked">
						<?php
						if ( ! empty( $last_checked ) ) {
							$time_ago = human_time_diff( strtotime( $last_checked ), current_time( 'timestamp' ) );
							echo esc_html( $last_checked . ' (' . $time_ago . ' ago)' );
						} else {
							esc_html_e( 'Never', 'google-index-status-tracker' );
						}
						?>
					</span>
				</div>

				<div class="gist-detail-row">
					<span class="gist-detail-key"><?php esc_html_e( 'URL:', 'google-index-status-tracker' ); ?></span>
					<span class="gist-detail-value">
						<a href="<?php echo esc_url( $permalink ); ?>" target="_blank" rel="noopener">
							<?php esc_html_e( 'View Page', 'google-index-status-tracker' ); ?> ↗
						</a>
					</span>
				</div>
			</div>

			<!-- Loading Spinner -->
			<div class="gist-metabox-loading" id="gist_metabox_loading" style="display:none;">
				<span class="spinner is-active"></span>
				<?php esc_html_e( 'Checking...', 'google-index-status-tracker' ); ?>
			</div>

			<!-- Error/Success Message -->
			<div class="gist-metabox-message" id="gist_metabox_message" style="display:none;"></div>

			<!-- Check Now Button -->
			<div class="gist-metabox-actions">
				<button type="button" class="button button-primary gist-check-now"
					id="gist_check_now_<?php echo esc_attr( $post->ID ); ?>"
					data-post-id="<?php echo esc_attr( $post->ID ); ?>"
					data-nonce="<?php echo esc_attr( wp_create_nonce( 'gist_ajax_nonce' ) ); ?>">
					<span class="dashicons dashicons-update"></span>
					<?php esc_html_e( 'Check Now', 'google-index-status-tracker' ); ?>
				</button>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=gist-settings' ) ); ?>" class="gist-settings-link">
					<?php esc_html_e( 'Settings', 'google-index-status-tracker' ); ?>
				</a>
			</div>
		</div>
		<?php
	}
}
