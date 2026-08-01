<?php
/**
 * Enqueues the front-end JavaScript beacon that collects Site Monitor data.
 *
 * @package RayetunSiteMonitor
 */

namespace RayetunSiteMonitor;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Class Beacon
 *
 * Loads our self-contained beacon (no external CDN) on every front-end page.
 * Uses native PerformanceObserver — no third-party library required.
 */
class Beacon {

	/**
	 * Register WordPress hooks.
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_beacon' ) );
	}

	/**
	 * Enqueue the beacon reporter script.
	 *
	 * Loaded in the footer (non-blocking) — no render-blocking impact.
	 * No external CDN dependency; everything is bundled within the plugin.
	 */
	public function enqueue_beacon() {
		wp_enqueue_script(
			'rayetun-site-monitor-beacon',
			RAYETUN_SITE_MONITOR_URL . 'public/js/beacon.js',
			array(),
			RAYETUN_SITE_MONITOR_VERSION,
			true // in footer
		);

		wp_localize_script(
			'rayetun-site-monitor-beacon',
			'rayetunSiteMonitorConfig',
			array(
				'endpoint'     => esc_url_raw( rest_url( 'rayetun-site-monitor/v1/collect' ) ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'pageUrl'      => esc_url_raw( home_url( add_query_arg( array() ) ) ),
				'skipPatterns' => Settings::skip_url_patterns(),
			)
		);
	}
}
