<?php
/**
 * Core plugin singleton — wires all components together.
 *
 * @package GoogleIndexStatusTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GIST_Plugin
 *
 * Main plugin class that initializes all components and provides
 * shared helper methods for status labels, icons, and CSS classes.
 */
class GIST_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var GIST_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor — use get_instance().
	 */
	private function __construct() {}

	/**
	 * Boot all plugin components.
	 */
	public function run(): void {
		// Initialize components.
		GIST_Cron::init();
		GIST_Ajax::init();

		if ( is_admin() ) {
			GIST_Settings::init();
			GIST_Post_Meta::init();
			GIST_List_Table::init();
			GIST_Dashboard_Widget::init();

			// Enqueue admin assets.
			add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );

			// Plugin action links.
			add_filter( 'plugin_action_links_' . GIST_PLUGIN_BASENAME, [ $this, 'add_action_links' ] );

			// Maybe flush rewrite rules.
			add_action( 'admin_init', [ $this, 'maybe_flush_rewrite_rules' ] );

			// DB migration check on admin init.
			add_action( 'admin_init', [ $this, 'check_db_version' ] );
		}
	}

	/**
	 * Enqueue admin CSS and JavaScript.
	 *
	 * @param  string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( string $hook ): void {
		$allowed_hooks = [
			'post.php',
			'post-new.php',
			'edit.php',
			'edit-tags.php',
			'index.php',          // Dashboard.
			'toplevel_page_gist-settings',
		];

		// Also allow on any post-type edit screen.
		if ( ! in_array( $hook, $allowed_hooks, true ) && 0 !== strpos( $hook, 'edit-' ) ) {
			return;
		}

		wp_enqueue_style(
			'gist-admin',
			GIST_PLUGIN_URL . 'admin/css/gist-admin.css',
			[],
			GIST_VERSION
		);

		wp_enqueue_script(
			'gist-admin',
			GIST_PLUGIN_URL . 'admin/js/gist-admin.js',
			[ 'jquery' ],
			GIST_VERSION,
			true
		);

		// Pass data to JS.
		wp_localize_script(
			'gist-admin',
			'gistData',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'gist_ajax_nonce' ),
				'i18n'    => [
					'checking'         => __( 'Checking...', 'google-index-status-tracker' ),
					'checkNow'         => __( 'Check Now', 'google-index-status-tracker' ),
					'error'            => __( 'Error', 'google-index-status-tracker' ),
					'success'          => __( 'Success', 'google-index-status-tracker' ),
					'testing'          => __( 'Testing connection...', 'google-index-status-tracker' ),
					'connected'        => __( '✅ Connected', 'google-index-status-tracker' ),
					'connectionFailed' => __( '❌ Connection failed', 'google-index-status-tracker' ),
					'confirmReset'     => __( 'Are you sure? This will remove all stored index statuses.', 'google-index-status-tracker' ),
					'confirmClear'     => __( 'Clear all queue items?', 'google-index-status-tracker' ),
					'queuedMsg'        => __( 'Added to queue — will check soon.', 'google-index-status-tracker' ),
				],
				'statuses' => self::get_all_status_labels(),
			]
		);
	}

	/**
	 * Add Settings link to plugin actions on Plugins page.
	 *
	 * @param  array $links Existing action links.
	 * @return array Modified links.
	 */
	public function add_action_links( array $links ): array {
		$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=gist-settings' ) ) . '">' . __( 'Settings', 'google-index-status-tracker' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Flush rewrite rules if flagged by activation.
	 */
	public function maybe_flush_rewrite_rules(): void {
		if ( get_option( 'gist_flush_rewrite_rules' ) ) {
			flush_rewrite_rules();
			delete_option( 'gist_flush_rewrite_rules' );
		}
	}

	/**
	 * Check if a DB migration is needed (for future versions).
	 */
	public function check_db_version(): void {
		$installed = get_option( 'gist_db_version', '0' );
		if ( version_compare( $installed, GIST_Activator::DB_VERSION, '<' ) ) {
			GIST_Activator::activate();
		}
	}

	// ─── Static Helpers ────────────────────────────────────────────────────────

	/**
	 * Get human-readable label for a status code.
	 *
	 * @param  string $status Internal status code.
	 * @return string Translated label.
	 */
	public static function get_status_label( string $status ): string {
		$labels = self::get_all_status_labels();
		return $labels[ $status ] ?? __( 'Unknown', 'google-index-status-tracker' );
	}

	/**
	 * Get the emoji icon for a status code.
	 *
	 * @param  string $status Internal status code.
	 * @return string Emoji icon.
	 */
	public static function get_status_icon( string $status ): string {
		$icons = [
			'indexed'             => '✅',
			'not_indexed'         => '❌',
			'crawled_not_indexed' => '⚠️',
			'discovered'          => '⏳',
			'error'               => '🔴',
			'pending'             => '⏱️',
		];
		return isset( $icons[ $status ] ) ? $icons[ $status ] : '❓';
	}

	/**
	 * Get the CSS class for a status badge.
	 *
	 * @param  string $status Internal status code.
	 * @return string CSS class string.
	 */
	public static function get_status_css_class( string $status ): string {
		$classes = [
			'indexed'             => 'gist-badge-indexed',
			'not_indexed'         => 'gist-badge-not-indexed',
			'crawled_not_indexed' => 'gist-badge-crawled',
			'discovered'          => 'gist-badge-discovered',
			'error'               => 'gist-badge-error',
			'pending'             => 'gist-badge-pending',
		];
		return isset( $classes[ $status ] ) ? $classes[ $status ] : 'gist-badge-unknown';
	}

	/**
	 * Get all status labels as an associative array.
	 *
	 * @return array<string, string> Status => Label map.
	 */
	public static function get_all_status_labels(): array {
		return [
			'indexed'             => __( 'Indexed', 'google-index-status-tracker' ),
			'not_indexed'         => __( 'Not Indexed', 'google-index-status-tracker' ),
			'crawled_not_indexed' => __( 'Crawled Not Indexed', 'google-index-status-tracker' ),
			'discovered'          => __( 'Discovered Not Indexed', 'google-index-status-tracker' ),
			'error'               => __( 'Error', 'google-index-status-tracker' ),
			'pending'             => __( 'Pending Check', 'google-index-status-tracker' ),
		];
	}
}
