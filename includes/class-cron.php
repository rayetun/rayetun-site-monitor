<?php
/**
 * Cron jobs: data pruning, alert checks, email digest.
 *
 * @package RayetunSiteMonitor
 */

namespace RayetunSiteMonitor;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Class Cron
 *
 * Registers all WP-Cron hooks used by the plugin.
 * Actual business logic lives in Email_Digest and Alerts classes.
 */
class Cron {

	/** Days of data to retain. */
	private const RETENTION_DAYS = 30;

	/** Register hooks. */
	public function register() {
		add_filter( 'cron_schedules',                        array( $this, 'add_weekly_schedule' ) );
		add_action( 'rayetun_site_monitor_cleanup_old_data', array( $this, 'cleanup' ) );
		add_action( 'rayetun_site_monitor_send_digest',      array( $this, 'send_digest' ) );
		add_action( 'rayetun_site_monitor_check_alerts',     array( $this, 'check_alerts' ) );
	}

	/**
	 * Registers the 'weekly' cron interval — not available in WordPress core by default.
	 *
	 * @param array $schedules Existing cron schedules.
	 * @return array
	 */
	public function add_weekly_schedule( $schedules ) {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once Weekly', 'rayetun-site-monitor' ),
			);
		}
		return $schedules;
	}

	/**
	 * Deletes records older than RETENTION_DAYS.
	 */
	public function cleanup() {
		global $wpdb;
		$table  = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-' . self::RETENTION_DAYS . ' days' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE recorded_at < %s', $table, $cutoff )
		);
	}

	/** Fires the email digest via the Email_Digest class. */
	public function send_digest() {
		require_once RAYETUN_SITE_MONITOR_DIR . 'includes/class-email-digest.php';
		( new Email_Digest() )->send();
	}

	/** Fires the alert checker via the Alerts class. */
	public function check_alerts() {
		require_once RAYETUN_SITE_MONITOR_DIR . 'includes/class-alerts.php';
		( new Alerts() )->check();
	}
}
