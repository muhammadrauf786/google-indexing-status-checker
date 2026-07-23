<?php
/**
 * Plugin Activator — runs on plugin activation.
 *
 * @package GoogleIndexStatusTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GIST_Activator
 */
class GIST_Activator {

	/**
	 * Current DB schema version.
	 */
	const DB_VERSION = '1.0';

	/**
	 * Run all activation tasks.
	 */
	public static function activate(): void {
		self::create_queue_table();
		self::set_default_options();
		self::maybe_flush_rewrite_rules();

		// Store DB version for future migrations.
		update_option( 'gist_db_version', self::DB_VERSION );
	}

	/**
	 * Create the queue table for bulk URL checks.
	 */
	private static function create_queue_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'gist_queue';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table_name (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  post_url varchar(2048) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'pending',
  priority tinyint(3) unsigned NOT NULL DEFAULT 5,
  error_msg text NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  processed_at datetime NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY status (status),
  KEY priority (priority)
) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Set plugin default options if they do not already exist.
	 */
	private static function set_default_options(): void {
		$defaults = [
			'cron_schedule'    => 'daily',
			'auto_check'       => false,
			'property_url'     => '',
			'batch_size'       => 10,
			'cooldown_hours'   => 24,
			'daily_api_limit'  => 1900,
			'post_types'       => [ 'post', 'page' ],
		];

		if ( false === get_option( 'gist_settings' ) ) {
			add_option( 'gist_settings', $defaults );
		}

		// Initialize daily API counter transient.
		if ( false === get_transient( 'gist_daily_api_count' ) ) {
			set_transient( 'gist_daily_api_count', 0, DAY_IN_SECONDS );
		}
	}

	/**
	 * Flush rewrite rules on next request.
	 */
	private static function maybe_flush_rewrite_rules(): void {
		update_option( 'gist_flush_rewrite_rules', true );
	}
}
