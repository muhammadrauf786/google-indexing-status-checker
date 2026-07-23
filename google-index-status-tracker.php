<?php
/**
 * Plugin Name:       Google Index Status Tracker
 * Plugin URI:        https://github.com/your-repo/google-index-status-tracker
 * Description:       WordPress dashboard ke andar har post aur page ka Google indexing status dikhata hai. Google Search Console URL Inspection API use karta hai.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Your Name
 * Author URI:        https://yoursite.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       google-index-status-tracker
 * Domain Path:       /languages
 *
 * @package GoogleIndexStatusTracker
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'GIST_VERSION', '1.0.0' );
define( 'GIST_PLUGIN_FILE', __FILE__ );
define( 'GIST_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'GIST_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'GIST_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'GIST_MIN_PHP', '7.4' );
define( 'GIST_MIN_WP', '6.0' );

/**
 * Check PHP and WordPress version compatibility.
 */
function gist_check_compatibility(): bool {
	if ( version_compare( PHP_VERSION, GIST_MIN_PHP, '<' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-error"><p>' .
					sprintf(
						/* translators: %s: Minimum PHP version */
						esc_html__( 'Google Index Status Tracker requires PHP %s or higher.', 'google-index-status-tracker' ),
						esc_html( GIST_MIN_PHP )
					) .
					'</p></div>';
			}
		);
		return false;
	}

	if ( version_compare( get_bloginfo( 'version' ), GIST_MIN_WP, '<' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-error"><p>' .
					sprintf(
						/* translators: %s: Minimum WordPress version */
						esc_html__( 'Google Index Status Tracker requires WordPress %s or higher.', 'google-index-status-tracker' ),
						esc_html( GIST_MIN_WP )
					) .
					'</p></div>';
			}
		);
		return false;
	}

	return true;
}

/**
 * Load all plugin class files.
 */
function gist_load_files(): void {
	$includes = [
		'includes/class-gist-jwt.php',
		'includes/class-gist-api.php',
		'includes/class-gist-queue.php',
		'includes/class-gist-cron.php',
		'includes/class-gist-settings.php',
		'includes/class-gist-post-meta.php',
		'includes/class-gist-list-table.php',
		'includes/class-gist-dashboard-widget.php',
		'includes/class-gist-ajax.php',
		'includes/class-gist-activator.php',
		'includes/class-gist-deactivator.php',
		'includes/class-gist-plugin.php',
	];

	foreach ( $includes as $file ) {
		$path = GIST_PLUGIN_PATH . $file;
		if ( file_exists( $path ) ) {
			require_once $path;
		}
	}
}

/**
 * Plugin activation hook.
 */
function gist_activate(): void {
	if ( version_compare( PHP_VERSION, GIST_MIN_PHP, '<' ) ) {
		wp_die(
			esc_html(
				sprintf(
					'Google Index Status Tracker requires PHP %s or higher. Your server is running PHP %s.',
					GIST_MIN_PHP,
					PHP_VERSION
				)
			),
			'Plugin Activation Error',
			array( 'back_link' => true )
		);
	}
	gist_load_files();
	GIST_Activator::activate();
}

/**
 * Plugin deactivation hook.
 */
function gist_deactivate(): void {
	gist_load_files();
	GIST_Deactivator::deactivate();
}

// Register activation/deactivation hooks.
register_activation_hook( __FILE__, 'gist_activate' );
register_deactivation_hook( __FILE__, 'gist_deactivate' );

/**
 * Bootstrap the plugin on plugins_loaded.
 */
function gist_init(): void {
	if ( ! gist_check_compatibility() ) {
		return;
	}

	gist_load_files();

	// Load text domain for translations.
	load_plugin_textdomain(
		'google-index-status-tracker',
		false,
		dirname( GIST_PLUGIN_BASENAME ) . '/languages'
	);

	// Run the plugin.
	GIST_Plugin::get_instance()->run();
}

add_action( 'plugins_loaded', 'gist_init' );
