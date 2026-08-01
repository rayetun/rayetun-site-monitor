<?php
/**
 * REST API endpoint that receives Web Vitals data from the front-end beacon.
 *
 * @package RayetunSiteMonitor
 */

namespace RayetunSiteMonitor;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Rest_API
 *
 * Registers a REST route, validates the incoming payload, and writes
 * a single metric reading to the custom DB table.
 */
class Rest_API {

	/**
	 * Allowed metric names — whitelist to prevent arbitrary data.
	 *
	 * @var string[]
	 */
	private const ALLOWED_METRICS = array( 'LCP', 'CLS', 'INP', 'FCP', 'TTFB' );

	/**
	 * Allowed rating values from the web-vitals library.
	 *
	 * @var string[]
	 */
	private const ALLOWED_RATINGS = array( 'good', 'needs-improvement', 'poor' );

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 *
	 * The /collect endpoint uses `__return_true` as the permission_callback
	 * because navigator.sendBeacon() cannot attach custom HTTP headers
	 * (e.g. X-WP-Nonce), making header-based authentication impossible.
	 *
	 * Authentication is instead performed inside handle_collect() by verifying
	 * a WordPress REST nonce ('wp_rest') passed in the POST body as `_wpnonce`.
	 * This is the WordPress-standard field name for body-based nonce passing,
	 * and works for both logged-in and logged-out visitors because WordPress
	 * generates valid nonces for unauthenticated users (user 0) as well.
	 *
	 * The nonce is cryptographically signed and tied to the visitor's session,
	 * so it cannot be forged by an external caller. It expires automatically,
	 * so no server-side rate limiting or transient storage is required —
	 * avoiding any options-table growth.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'rayetun-site-monitor/v1',
			'/collect',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_collect' ),
				'permission_callback' => '__return_true',
				'args'                => $this->get_endpoint_args(),
			)
		);
	}

	/**
	 * Handles the POST /collect request.
	 *
	 * Verifies the WordPress nonce from the POST body before writing to the DB.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle_collect( \WP_REST_Request $request ) {

		// ── Nonce verification ───────────────────────────────────────────────
		// `_wpnonce` is the WordPress-standard body field for passing a REST
		// nonce when headers cannot be set (sendBeacon() limitation).
		// sanitize_key() is used because WordPress nonces are alphanumeric
		// hash strings — it is the correct sanitizer for this value shape.
		$nonce = sanitize_key( (string) $request->get_param( '_wpnonce' ) );

		if ( empty( $nonce ) || false === wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error(
				'rayetun_site_monitor_forbidden',
				__( 'Invalid or missing nonce.', 'rayetun-site-monitor' ),
				array( 'status' => 403 )
			);
		}

		// ── Filter noise: bot user agents & user-configured URL patterns ─────
		// Silent 202 (accepted, no action) so beacons never retry a "skip".
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
			: '';
		if ( Settings::is_bot_ua( $ua ) ) {
			return new \WP_REST_Response( array( 'skipped' => 'bot' ), 202 );
		}
		if ( Settings::should_skip_url( (string) $request->get_param( 'page_url' ) ) ) {
			return new \WP_REST_Response( array( 'skipped' => 'url' ), 202 );
		}

		// ── Write to database ────────────────────────────────────────────────
		global $wpdb;

		// All params have already been sanitized via args schema.
		$metric_name     = $request->get_param( 'metric_name' );
		$metric_value    = $request->get_param( 'metric_value' );
		$rating          = $request->get_param( 'rating' );
		$page_url        = $request->get_param( 'page_url' );
		$navigation_type = $request->get_param( 'navigation_type' );
		$device_type     = $request->get_param( 'device_type' );
		$lcp_element     = $request->get_param( 'lcp_element' );

		$table_name = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$table_name,
			array(
				'page_url'        => $page_url,
				'metric_name'     => $metric_name,
				'metric_value'    => $metric_value,
				'rating'          => $rating,
				'navigation_type' => $navigation_type,
				'device_type'     => $device_type,
				'lcp_element'     => $lcp_element,
				'recorded_at'     => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%f', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new \WP_Error(
				'rayetun_site_monitor_db_error',
				__( 'Could not save metric.', 'rayetun-site-monitor' ),
				array( 'status' => 500 )
			);
		}

		return new \WP_REST_Response( array( 'success' => true ), 201 );
	}

	/**
	 * Defines sanitized argument schema for the endpoint.
	 *
	 * @return array[]
	 */
	private function get_endpoint_args() {
		return array(
			'_wpnonce'        => array(
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_key',
			),
			'metric_name'     => array(
				'required'          => true,
				'type'              => 'string',
				'enum'              => self::ALLOWED_METRICS,
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => function ( $value ) {
					return in_array( $value, self::ALLOWED_METRICS, true );
				},
			),
			'metric_value'    => array(
				'required'          => true,
				'type'              => 'number',
				'minimum'           => 0,
				'maximum'           => 999999,
				'sanitize_callback' => function ( $value ) {
					return floatval( $value );
				},
			),
			'rating'          => array(
				'required'          => true,
				'type'              => 'string',
				'enum'              => self::ALLOWED_RATINGS,
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => function ( $value ) {
					return in_array( $value, self::ALLOWED_RATINGS, true );
				},
			),
			'page_url'        => array(
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
				'validate_callback' => function ( $value ) {
					return ( strlen( $value ) <= 2048 );
				},
			),
			'navigation_type' => array(
				'required'          => false,
				'type'              => 'string',
				'default'           => 'navigate',
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => function ( $value ) {
					return in_array( $value, array( 'navigate', 'reload', 'back-forward', 'prerender' ), true );
				},
			),
			'device_type'     => array(
				'required'          => false,
				'type'              => 'string',
				'default'           => 'desktop',
				'enum'              => array( 'mobile', 'tablet', 'desktop' ),
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => function ( $value ) {
					return in_array( $value, array( 'mobile', 'tablet', 'desktop' ), true );
				},
			),
			'lcp_element'     => array(
				'required'          => false,
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => function ( $value ) {
					return strlen( (string) $value ) <= 600;
				},
			),
		);
	}
}
