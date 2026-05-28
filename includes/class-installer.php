<?php
/**
 * Handles plugin installation, upgrades, and removal.
 *
 * @package RayetunSiteMonitor
 */

namespace RayetunSiteMonitor;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Class Installer
 */
class Installer {

	/** Activation: create DB table and schedule cron jobs. */
	public static function install() {
		global $wpdb;

		$table_name      = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id               BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			page_url         VARCHAR(2048)        NOT NULL DEFAULT '',
			metric_name      VARCHAR(20)          NOT NULL DEFAULT '',
			metric_value     FLOAT                NOT NULL DEFAULT 0,
			rating           VARCHAR(20)          NOT NULL DEFAULT '',
			navigation_type  VARCHAR(20)          NOT NULL DEFAULT '',
			device_type      VARCHAR(10)          NOT NULL DEFAULT 'desktop',
			lcp_element      TEXT                 NOT NULL,
			recorded_at      DATETIME             NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY metric_name (metric_name),
			KEY recorded_at (recorded_at),
			KEY device_type (device_type)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'rayetun_site_monitor_version', RAYETUN_SITE_MONITOR_VERSION, false );

		if ( ! wp_next_scheduled( 'rayetun_site_monitor_cleanup_old_data' ) ) {
			wp_schedule_event( time(), 'daily', 'rayetun_site_monitor_cleanup_old_data' );
		}
		if ( ! wp_next_scheduled( 'rayetun_site_monitor_check_alerts' ) ) {
			wp_schedule_event( time(), 'daily', 'rayetun_site_monitor_check_alerts' );
		}
	}

	/**
	 * Runs on every boot. If the stored version is older than the current
	 * version, re-runs dbDelta() so new columns (e.g. device_type in 1.1.0)
	 * are added to existing installations without losing data.
	 */
	public static function maybe_upgrade() {
		$installed = get_option( 'rayetun_site_monitor_version', '0' );
		if ( version_compare( (string) $installed, RAYETUN_SITE_MONITOR_VERSION, '<' ) ) {
			self::install();
		}
	}

	/**
	 *
	 * DROP TABLE requires a schema change. The phpcs:ignore below suppresses the
	 * expected PHPCS warnings — this is intentional and correct for plugin cleanup.
	 */
	public static function uninstall() {
		global $wpdb;

		$table_name = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;

		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange

		delete_option( 'rayetun_site_monitor_version' );
		delete_option( 'rayetun_site_monitor_settings' );

		wp_clear_scheduled_hook( 'rayetun_site_monitor_cleanup_old_data' );
		wp_clear_scheduled_hook( 'rayetun_site_monitor_send_digest' );
		wp_clear_scheduled_hook( 'rayetun_site_monitor_check_alerts' );
	}
}
