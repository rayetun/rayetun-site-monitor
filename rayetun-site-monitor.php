<?php
/**
 * Plugin Name:       Rayetun Site Monitor
 * Plugin URI:        https://wordpress.org/plugins/rayetun-site-monitor/
 * Description:       Monitors real-user Core Web Vitals (LCP, CLS, INP, FCP, TTFB) for every page — zero configuration required. View scores and trends inside your WordPress dashboard.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            Md Rayhan Uddin
 * Author URI:        https://rayetun.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rayetun-site-monitor
 *
 * @package RayetunSiteMonitor
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'RAYETUN_SITE_MONITOR_VERSION', '1.1.0' );
define( 'RAYETUN_SITE_MONITOR_FILE',    __FILE__ );
define( 'RAYETUN_SITE_MONITOR_DIR',     plugin_dir_path( __FILE__ ) );
define( 'RAYETUN_SITE_MONITOR_URL',     plugin_dir_url( __FILE__ ) );
define( 'RAYETUN_SITE_MONITOR_TABLE',   'rayetun_site_monitor_vitals' );

/**
 * PSR-4-style autoloader for RayetunSiteMonitor\ classes.
 *
 * @param string $class_name Fully-qualified class name.
 */
function rayetun_site_monitor_autoload( $class_name ) {
	$prefix = 'RayetunSiteMonitor\\';
	$len    = strlen( $prefix );

	if ( strncmp( $prefix, $class_name, $len ) !== 0 ) {
		return;
	}

	$file = RAYETUN_SITE_MONITOR_DIR . 'includes/class-'
		. strtolower( str_replace( array( '\\', '_' ), '-', substr( $class_name, $len ) ) )
		. '.php';

	if ( file_exists( $file ) ) {
		require $file;
	}
}
spl_autoload_register( 'rayetun_site_monitor_autoload' );

/**
 * Activation: create DB table, schedule cron.
 */
function rayetun_site_monitor_activate() {
	require_once RAYETUN_SITE_MONITOR_DIR . 'includes/class-installer.php';
	RayetunSiteMonitor\Installer::install();
}
register_activation_hook( RAYETUN_SITE_MONITOR_FILE, 'rayetun_site_monitor_activate' );

/**
 * Deactivation: remove cron.
 */
function rayetun_site_monitor_deactivate() {
	wp_clear_scheduled_hook( 'rayetun_site_monitor_cleanup_old_data' );
}
register_deactivation_hook( RAYETUN_SITE_MONITOR_FILE, 'rayetun_site_monitor_deactivate' );

/**
 * Boot the plugin after all plugins are loaded.
 * WordPress 4.6+ auto-loads translations — no load_plugin_textdomain() needed.
 */
function rayetun_site_monitor_init() {
	require_once RAYETUN_SITE_MONITOR_DIR . 'includes/class-plugin.php';
	RayetunSiteMonitor\Plugin::get_instance()->boot();
}
add_action( 'plugins_loaded', 'rayetun_site_monitor_init' );
