<?php
/**
 * Central plugin bootstrap.
 *
 * @package RayetunSiteMonitor
 */

namespace RayetunSiteMonitor;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Class Plugin — singleton that boots all components.
 */
class Plugin {

	/** @var Plugin|null */
	private static $instance = null;

	/** @return Plugin */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Private constructor. Use get_instance(). */
	private function __construct() {}

	/**
	 * Boot all plugin components.
	 * Runs on the plugins_loaded hook.
	 */
	public function boot() {
		// Always-on: beacon collects metrics from visitors,
		// REST accepts that data, cron maintains the data store.
		// Settings is a static-method-only class — no instantiation needed.
		require_once RAYETUN_SITE_MONITOR_DIR . 'includes/class-settings.php';
		require_once RAYETUN_SITE_MONITOR_DIR . 'includes/class-beacon.php';
		require_once RAYETUN_SITE_MONITOR_DIR . 'includes/class-rest-api.php';
		require_once RAYETUN_SITE_MONITOR_DIR . 'includes/class-cron.php';

		// Run DB migrations for existing installations before anything else.
		require_once RAYETUN_SITE_MONITOR_DIR . 'includes/class-installer.php';
		Installer::maybe_upgrade();

		( new Beacon() )->register();
		( new Rest_API() )->register();
		( new Cron() )->register();

		// Admin-only components.
		if ( is_admin() ) {
			require_once RAYETUN_SITE_MONITOR_DIR . 'admin/class-admin.php';
			( new Admin() )->register();

			// Site Health integration — Tools > Site Health (WP 5.2+).
			require_once RAYETUN_SITE_MONITOR_DIR . 'includes/class-site-health.php';
			( new Site_Health() )->register();
		}
	}
}
