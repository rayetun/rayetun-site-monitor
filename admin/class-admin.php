<?php
/**
 * Admin controller: menu, dashboard, AJAX handlers, post/page column.
 *
 * @package RayetunSiteMonitor
 */

namespace RayetunSiteMonitor;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Class Admin
 */
class Admin {

	/** @var string[] Metrics tracked by the plugin. */
	private const METRICS = array( 'LCP', 'CLS', 'INP', 'FCP', 'TTFB' );

	/** Register hooks. */
	public function register() {
		add_action( 'admin_menu',            array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_rayetun_site_monitor_get_overview', array( $this, 'ajax_get_overview' ) );
		add_action( 'wp_ajax_rayetun_site_monitor_get_pages',    array( $this, 'ajax_get_pages' ) );
		add_action( 'wp_ajax_rayetun_site_monitor_clear_data',   array( $this, 'ajax_clear_data' ) );
		add_action( 'wp_ajax_rayetun_site_monitor_export_csv',   array( $this, 'ajax_export_csv' ) );
		add_action( 'wp_ajax_rayetun_site_monitor_fetch_psi',    array( $this, 'ajax_fetch_psi' ) );
		add_action( 'wp_ajax_rayetun_site_monitor_test_webhook', array( $this, 'ajax_test_webhook' ) );
		add_action( 'wp_dashboard_setup',               array( $this, 'register_dashboard_widget' ) );
		add_action( 'admin_init',                       array( $this, 'handle_settings_save' ) );

		// Post / Page list column.
		foreach ( array( 'posts', 'pages' ) as $screen ) {
			add_filter( "manage_{$screen}_columns", array( $this, 'add_vitals_column' ) );
		}
		add_action( 'manage_posts_custom_column', array( $this, 'render_vitals_column' ), 10, 2 );
		add_action( 'manage_pages_custom_column', array( $this, 'render_vitals_column' ), 10, 2 );
		add_action( 'admin_head', array( $this, 'dashboard_widget_styles' ) );
	}

	/** Register the admin menu and settings submenu. */
	public function add_menu() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><rect x="3" y="12" width="4" height="9" rx="1" fill="%23a7aaad"/><rect x="10" y="7" width="4" height="14" rx="1" fill="%236366f1"/><rect x="17" y="3" width="4" height="18" rx="1" fill="%23a7aaad"/></svg>';
		add_menu_page(
			__( 'Rayetun Site Monitor', 'rayetun-site-monitor' ),
			__( 'Site Monitor', 'rayetun-site-monitor' ),
			'manage_options',
			'rayetun-site-monitor',
			array( $this, 'render_dashboard' ),
			'data:image/svg+xml;base64,' . base64_encode( $svg ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			30
		);

		add_submenu_page(
			'rayetun-site-monitor',
			__( 'Site Monitor — Settings', 'rayetun-site-monitor' ),
			__( 'Settings', 'rayetun-site-monitor' ),
			'manage_options',
			'rayetun-site-monitor-settings',
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Enqueue admin assets — only on our dashboard page.
	 * All scripts are bundled locally; no external CDN is used.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		// Column styles — load on post and page list screens only.
		$screen = get_current_screen();
		if ( $screen && in_array( $screen->id, array( 'edit-post', 'edit-page' ), true ) ) {
			wp_register_style( 'rayetun-site-monitor-columns', false, array(), RAYETUN_SITE_MONITOR_VERSION );
			wp_enqueue_style( 'rayetun-site-monitor-columns' );
			wp_add_inline_style( 'rayetun-site-monitor-columns', $this->column_inline_css() );
		}

		// Load shared stylesheet on both the dashboard and the settings page.
		$cwv_our_hooks = array( 'toplevel_page_rayetun-site-monitor', 'site-monitor_page_rayetun-site-monitor-settings' );
		if ( in_array( $hook, $cwv_our_hooks, true ) ) {
			wp_enqueue_style(
				'rayetun-site-monitor-admin',
				RAYETUN_SITE_MONITOR_URL . 'admin/css/admin.css',
				array(),
				RAYETUN_SITE_MONITOR_VERSION . '.' . filemtime( RAYETUN_SITE_MONITOR_DIR . 'admin/css/admin.css' )
			);
		}

		if ( 'toplevel_page_rayetun-site-monitor' !== $hook ) { return; }

		// Bundled sparkline renderer — zero external dependencies.
		wp_enqueue_script(
			'rayetun-site-monitor-sparkline',
			RAYETUN_SITE_MONITOR_URL . 'admin/js/sparkline.js',
			array(),
			RAYETUN_SITE_MONITOR_VERSION,
			true
		);

		wp_enqueue_script(
			'rayetun-site-monitor-admin',
			RAYETUN_SITE_MONITOR_URL . 'admin/js/dashboard.js',
			array( 'jquery', 'rayetun-site-monitor-sparkline' ),
			RAYETUN_SITE_MONITOR_VERSION,
			true
		);

		wp_localize_script(
			'rayetun-site-monitor-admin',
			'rayetunSiteMonitorAdmin',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'rayetun_site_monitor_admin' ),
				'i18n'       => array(
					'noData'       => __( 'No data collected yet. Visit your site in a browser to start collecting metrics.', 'rayetun-site-monitor' ),
					'clearOk'      => __( 'All data cleared successfully.', 'rayetun-site-monitor' ),
					'confirmClear' => __( 'Delete all collected data? This cannot be undone.', 'rayetun-site-monitor' ),
					'exporting'    => __( 'Preparing CSV…', 'rayetun-site-monitor' ),
				),
				'exportNonce' => wp_create_nonce( 'rayetun_site_monitor_export_csv' ),
				'thresholds' => array(
					'LCP'  => array( 'good' => 2500,  'poor' => 4000  ),
					'CLS'  => array( 'good' => 0.1,   'poor' => 0.25  ),
					'INP'  => array( 'good' => 200,   'poor' => 500   ),
					'FCP'  => array( 'good' => 1800,  'poor' => 3000  ),
					'TTFB' => array( 'good' => 800,   'poor' => 1800  ),
				),
				'psiBase'    => 'https://pagespeed.web.dev/report?url=',
			)
		);
	}

	/** Render the dashboard page shell. */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'rayetun-site-monitor' ) );
		}
		require_once RAYETUN_SITE_MONITOR_DIR . 'admin/views/dashboard.php';
	}

	// ── P75 Helper ────────────────────────────────────────────────────────────

	/**
	 * Returns the P75 value and distribution for a single metric.
	 *
	 * Uses explicit query branches for each filter combination so PHPCS can
	 * statically verify every placeholder — no dynamic SQL interpolation.
	 *
	 * @param string $metric  Metric name (LCP, CLS, …).
	 * @param string $cutoff  MySQL datetime lower bound.
	 * @param string $url     Optional URL filter.
	 * @param string $device  Optional device: 'mobile'|'tablet'|'desktop'|'all'|''.
	 * @return array|null
	 */
	private function get_p75( $metric, $cutoff, $url = '', $device = '' ) {
		global $wpdb;
		$table   = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;
		$has_url = '' !== (string) $url;
		$has_dev = '' !== (string) $device && 'all' !== (string) $device;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( $has_url && $has_dev ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE metric_name=%s AND recorded_at>=%s AND page_url=%s AND device_type=%s',
				$table, $metric, $cutoff, $url, $device
			) );
			if ( 0 === $count ) { return null; }
			$off  = max( 0, (int) ceil( $count * 0.75 ) - 1 );
			$p75  = (float) $wpdb->get_var( $wpdb->prepare(
				'SELECT metric_value FROM %i WHERE metric_name=%s AND recorded_at>=%s AND page_url=%s AND device_type=%s ORDER BY metric_value ASC LIMIT 1 OFFSET %d',
				$table, $metric, $cutoff, $url, $device, $off
			) );
			$dist = $wpdb->get_row( $wpdb->prepare(
				"SELECT SUM(rating='good') AS good_count, SUM(rating='needs-improvement') AS ni_count, SUM(rating='poor') AS poor_count FROM %i WHERE metric_name=%s AND recorded_at>=%s AND page_url=%s AND device_type=%s",
				$table, $metric, $cutoff, $url, $device
			) );

		} elseif ( $has_url ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE metric_name=%s AND recorded_at>=%s AND page_url=%s',
				$table, $metric, $cutoff, $url
			) );
			if ( 0 === $count ) { return null; }
			$off  = max( 0, (int) ceil( $count * 0.75 ) - 1 );
			$p75  = (float) $wpdb->get_var( $wpdb->prepare(
				'SELECT metric_value FROM %i WHERE metric_name=%s AND recorded_at>=%s AND page_url=%s ORDER BY metric_value ASC LIMIT 1 OFFSET %d',
				$table, $metric, $cutoff, $url, $off
			) );
			$dist = $wpdb->get_row( $wpdb->prepare(
				"SELECT SUM(rating='good') AS good_count, SUM(rating='needs-improvement') AS ni_count, SUM(rating='poor') AS poor_count FROM %i WHERE metric_name=%s AND recorded_at>=%s AND page_url=%s",
				$table, $metric, $cutoff, $url
			) );

		} elseif ( $has_dev ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE metric_name=%s AND recorded_at>=%s AND device_type=%s',
				$table, $metric, $cutoff, $device
			) );
			if ( 0 === $count ) { return null; }
			$off  = max( 0, (int) ceil( $count * 0.75 ) - 1 );
			$p75  = (float) $wpdb->get_var( $wpdb->prepare(
				'SELECT metric_value FROM %i WHERE metric_name=%s AND recorded_at>=%s AND device_type=%s ORDER BY metric_value ASC LIMIT 1 OFFSET %d',
				$table, $metric, $cutoff, $device, $off
			) );
			$dist = $wpdb->get_row( $wpdb->prepare(
				"SELECT SUM(rating='good') AS good_count, SUM(rating='needs-improvement') AS ni_count, SUM(rating='poor') AS poor_count FROM %i WHERE metric_name=%s AND recorded_at>=%s AND device_type=%s",
				$table, $metric, $cutoff, $device
			) );

		} else {
			$count = (int) $wpdb->get_var( $wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE metric_name=%s AND recorded_at>=%s',
				$table, $metric, $cutoff
			) );
			if ( 0 === $count ) { return null; }
			$off  = max( 0, (int) ceil( $count * 0.75 ) - 1 );
			$p75  = (float) $wpdb->get_var( $wpdb->prepare(
				'SELECT metric_value FROM %i WHERE metric_name=%s AND recorded_at>=%s ORDER BY metric_value ASC LIMIT 1 OFFSET %d',
				$table, $metric, $cutoff, $off
			) );
			$dist = $wpdb->get_row( $wpdb->prepare(
				"SELECT SUM(rating='good') AS good_count, SUM(rating='needs-improvement') AS ni_count, SUM(rating='poor') AS poor_count FROM %i WHERE metric_name=%s AND recorded_at>=%s",
				$table, $metric, $cutoff
			) );
		}

		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array(
			'metric_name'  => $metric,
			'metric_value' => $p75,
			'sample_count' => $count,
			'good_count'   => (int) ( $dist->good_count ?? 0 ),
			'ni_count'     => (int) ( $dist->ni_count   ?? 0 ),
			'poor_count'   => (int) ( $dist->poor_count ?? 0 ),
		);
	}

	// ── AJAX: Overview ────────────────────────────────────────────────────────

	/** Returns site-wide P75 scores + daily trend. */
	public function ajax_get_overview() {
		check_ajax_referer( 'rayetun_site_monitor_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rayetun-site-monitor' ) ), 403 );
		}

		global $wpdb;
		$table  = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;
		$days   = in_array( absint( $_POST['days'] ?? 30 ), array( 7, 14, 30 ), true ) ? absint( $_POST['days'] ) : 30;
		$device = $this->sanitize_device( sanitize_text_field( wp_unslash( $_POST['device'] ?? 'all' ) ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );
		$has_dev = '' !== $device && 'all' !== $device;

		$summary = array();
		foreach ( self::METRICS as $metric ) {
			$row = $this->get_p75( $metric, $cutoff, '', $device );
			if ( $row ) { $summary[] = $row; }
		}

		if ( empty( $summary ) ) {
			wp_send_json_success( array( 'summary' => array(), 'trend' => array(), 'slowest' => array() ) );
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $has_dev ) {
			$trend = $wpdb->get_results( $wpdb->prepare(
				"SELECT metric_name, DATE(recorded_at) AS day, AVG(metric_value) AS avg_value FROM %i WHERE recorded_at>=%s AND device_type=%s GROUP BY metric_name, DATE(recorded_at) ORDER BY metric_name, day ASC",
				$table, $cutoff, $device
			) );
			$slowest = $wpdb->get_results( $wpdb->prepare(
				"SELECT page_url, AVG(metric_value) AS avg_lcp, COUNT(*) AS samples, (SELECT lcp_element FROM %i t2 WHERE t2.page_url=t.page_url AND t2.metric_name='LCP' AND t2.recorded_at>=%s AND t2.device_type=%s AND t2.lcp_element!='' ORDER BY t2.recorded_at DESC LIMIT 1) AS lcp_element FROM %i t WHERE metric_name='LCP' AND recorded_at>=%s AND device_type=%s GROUP BY page_url HAVING samples>=2 ORDER BY avg_lcp DESC LIMIT 10",
				$table, $cutoff, $device, $table, $cutoff, $device
			) );
		} else {
			$trend = $wpdb->get_results( $wpdb->prepare(
				"SELECT metric_name, DATE(recorded_at) AS day, AVG(metric_value) AS avg_value FROM %i WHERE recorded_at>=%s GROUP BY metric_name, DATE(recorded_at) ORDER BY metric_name, day ASC",
				$table, $cutoff
			) );
			$slowest = $wpdb->get_results( $wpdb->prepare(
				"SELECT page_url, AVG(metric_value) AS avg_lcp, COUNT(*) AS samples, (SELECT lcp_element FROM %i t2 WHERE t2.page_url=t.page_url AND t2.metric_name='LCP' AND t2.recorded_at>=%s AND t2.lcp_element!='' ORDER BY t2.recorded_at DESC LIMIT 1) AS lcp_element FROM %i t WHERE metric_name='LCP' AND recorded_at>=%s GROUP BY page_url HAVING samples>=2 ORDER BY avg_lcp DESC LIMIT 10",
				$table, $cutoff, $table, $cutoff
			) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		wp_send_json_success( array( 'summary' => $summary, 'trend' => $trend, 'slowest' => $slowest ) );
	}

	// ── AJAX: Pages Tab ───────────────────────────────────────────────────────

	/** Returns per-page P75 data. */
	public function ajax_get_pages() {
		check_ajax_referer( 'rayetun_site_monitor_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rayetun-site-monitor' ) ), 403 );
		}

		global $wpdb;
		$table   = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;
		$days    = in_array( absint( $_POST['days'] ?? 30 ), array( 7, 14, 30 ), true ) ? absint( $_POST['days'] ) : 30;
		$device  = $this->sanitize_device( sanitize_text_field( wp_unslash( $_POST['device'] ?? 'all' ) ) );
		$cutoff  = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );
		$has_dev = '' !== $device && 'all' !== $device;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$urls = $has_dev
			? $wpdb->get_col( $wpdb->prepare(
				'SELECT DISTINCT page_url FROM %i WHERE recorded_at>=%s AND device_type=%s ORDER BY page_url ASC LIMIT 200',
				$table, $cutoff, $device
			) )
			: $wpdb->get_col( $wpdb->prepare(
				'SELECT DISTINCT page_url FROM %i WHERE recorded_at>=%s ORDER BY page_url ASC LIMIT 200',
				$table, $cutoff
			) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( empty( $urls ) ) {
			wp_send_json_success( array( 'pages' => array() ) );
			return;
		}

		$pages = array();
		foreach ( $urls as $url ) {
			$row = array( 'url' => $url, 'metrics' => array() );
			foreach ( self::METRICS as $metric ) {
				$row['metrics'][ $metric ] = $this->get_p75( $metric, $cutoff, $url, $device );
			}
			$pages[] = $row;
		}

		usort( $pages, function ( $a, $b ) {
			$a_lcp = $a['metrics']['LCP']['metric_value'] ?? 0;
			$b_lcp = $b['metrics']['LCP']['metric_value'] ?? 0;
			return $b_lcp <=> $a_lcp;
		} );

		wp_send_json_success( array( 'pages' => $pages ) );
	}

	// ── AJAX: CSV Export ─────────────────────────────────────────────────────

	/**
	 * Streams a CSV of raw vitals data for the selected date range and device.
	 * Triggered via wp_ajax_rayetun_site_monitor_export_csv (logged-in only).
	 */
	public function ajax_export_csv() {
		check_ajax_referer( 'rayetun_site_monitor_export_csv', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'rayetun-site-monitor' ), 403 );
		}

		global $wpdb;
		$table  = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;
		$days    = in_array( absint( $_GET['days'] ?? 30 ), array( 7, 14, 30 ), true ) ? absint( $_GET['days'] ) : 30;
		$device  = $this->sanitize_device( sanitize_text_field( wp_unslash( $_GET['device'] ?? 'all' ) ) );
		$cutoff  = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );
		$has_dev = '' !== $device && 'all' !== $device;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $has_dev
			? $wpdb->get_results( $wpdb->prepare(
				'SELECT page_url, metric_name, metric_value, rating, device_type, navigation_type, recorded_at FROM %i WHERE recorded_at>=%s AND device_type=%s ORDER BY recorded_at DESC LIMIT 50000',
				$table, $cutoff, $device
			), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare(
				'SELECT page_url, metric_name, metric_value, rating, device_type, navigation_type, recorded_at FROM %i WHERE recorded_at>=%s ORDER BY recorded_at DESC LIMIT 50000',
				$table, $cutoff
			), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$filename = 'cwv-export-' . gmdate( 'Y-m-d' ) . ( 'all' !== $device ? "-{$device}" : '' ) . ".csv";

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'URL', 'Metric', 'Value', 'Rating', 'Device', 'Navigation', 'Recorded At' ) );

		foreach ( (array) $rows as $row ) {
			fputcsv( $out, array(
				$row['page_url'],
				$row['metric_name'],
				$row['metric_value'],
				$row['rating'],
				$row['device_type'],
				$row['navigation_type'],
				$row['recorded_at'],
			) );
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Sanitizes a device filter value from user input.
	 *
	 * @param mixed $raw Raw input.
	 * @return string 'mobile'|'tablet'|'desktop'|'all'
	 */
	private function sanitize_device( $raw ): string {
		$val = sanitize_text_field( (string) $raw );
		return in_array( $val, array( 'mobile', 'tablet', 'desktop', 'all' ), true ) ? $val : 'all';
	}

	// ── AJAX: PageSpeed Insights ──────────────────────────────────────────────

	/**
	 * Fetches PageSpeed Insights lab data for a URL.
	 * Results are cached as a transient for 1 hour to avoid API rate limits.
	 */
	public function ajax_fetch_psi() {
		check_ajax_referer( 'rayetun_site_monitor_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rayetun-site-monitor' ) ), 403 );
		}

		$url      = isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ) ) : '';
		$strategy = ( isset( $_POST['strategy'] ) && 'desktop' === $_POST['strategy'] ) ? 'desktop' : 'mobile';

		if ( empty( $url ) ) {
			wp_send_json_error( array( 'message' => __( 'No URL provided.', 'rayetun-site-monitor' ) ) );
			return;
		}

		$cache_key = 'rayetun_site_monitor_psi_' . md5( $url . $strategy );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			wp_send_json_success( $cached );
			return;
		}

		$api_key = sanitize_text_field( (string) Settings::get( 'psi_api_key' ) );
		$args    = array(
			'url'      => $url,
			'strategy' => $strategy,
			'category' => 'performance',
		);
		if ( ! empty( $api_key ) ) {
			$args['key'] = $api_key;
		}
		$api_url = add_query_arg( $args, 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed' );

		$response = wp_remote_get( $api_url, array( 'timeout' => 30 ) );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => esc_html( $response->get_error_message() ) ) );
			return;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || ! is_array( $body ) ) {
			$msg = isset( $body['error']['message'] ) ? $body['error']['message'] : __( 'PSI API returned an unexpected response.', 'rayetun-site-monitor' );
			// Google's API error messages are already HTML-safe (they use &#039; etc).
			// Do NOT call esc_html() on them — that double-encodes and displays literally.

			// Improve the quota exceeded message to be actionable.
			if ( isset( $body['error']['code'] ) && 429 === (int) $body['error']['code'] ) {
				$msg = __( 'Google PageSpeed Insights API quota exceeded. Add an API key in Site Monitor → Settings to get 25,000 requests/day instead of the default 25/day limit.', 'rayetun-site-monitor' );
			}
			wp_send_json_error( array( 'message' => $msg ) );
			return;
		}

		$audits = $body['lighthouseResult']['audits'] ?? array();
		$perf   = $body['lighthouseResult']['categories']['performance'] ?? array();
		$field  = $body['loadingExperience']['metrics'] ?? array();

		$result = array(
			'score'         => isset( $perf['score'] ) ? (int) round( $perf['score'] * 100 ) : null,
			'strategy'      => $strategy,
			'url'           => $url,
			'lab'           => array(
				'LCP'  => isset( $audits['largest-contentful-paint']['displayValue']  ) ? $audits['largest-contentful-paint']['displayValue']  : null,
				'FCP'  => isset( $audits['first-contentful-paint']['displayValue']    ) ? $audits['first-contentful-paint']['displayValue']    : null,
				'CLS'  => isset( $audits['cumulative-layout-shift']['displayValue']   ) ? $audits['cumulative-layout-shift']['displayValue']   : null,
				'TBT'  => isset( $audits['total-blocking-time']['displayValue']       ) ? $audits['total-blocking-time']['displayValue']       : null,
				'SI'   => isset( $audits['speed-index']['displayValue']               ) ? $audits['speed-index']['displayValue']               : null,
				'TTFB' => isset( $audits['server-response-time']['displayValue']      ) ? $audits['server-response-time']['displayValue']      : null,
			),
			'field_lcp_p75' => isset( $field['LARGEST_CONTENTFUL_PAINT_MS']['percentile'] ) ? (int) $field['LARGEST_CONTENTFUL_PAINT_MS']['percentile'] : null,
			'opportunities' => $this->extract_psi_opportunities( $audits ),
		);

		set_transient( $cache_key, $result, HOUR_IN_SECONDS );
		wp_send_json_success( $result );
	}

	/**
	 * Extracts failed PSI opportunities from the audit results.
	 *
	 * @param array $audits Raw lighthouseResult.audits object.
	 * @return array[]
	 */
	private function extract_psi_opportunities( array $audits ): array {
		$keys = array(
			'render-blocking-resources',
			'unused-css-rules',
			'unused-javascript',
			'uses-optimized-images',
			'uses-webp-images',
			'uses-text-compression',
			'lcp-lazy-loaded',
			'efficient-animated-content',
		);
		$out = array();
		foreach ( $keys as $k ) {
			if ( ! isset( $audits[ $k ] ) ) { continue; }
			$a = $audits[ $k ];
			if ( isset( $a['score'] ) && null !== $a['score'] && (float) $a['score'] < 1.0 ) {
				$out[] = array(
					'title'   => isset( $a['title'] )        ? sanitize_text_field( $a['title'] )        : $k,
					'display' => isset( $a['displayValue'] ) ? sanitize_text_field( $a['displayValue'] ) : '',
					'score'   => (float) $a['score'],
				);
			}
		}
		return $out;
	}

	// ── AJAX: Clear ───────────────────────────────────────────────────────────

	/** Truncates the vitals table. */
	public function ajax_clear_data() {
		check_ajax_referer( 'rayetun_site_monitor_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rayetun-site-monitor' ) ), 403 );
		}

		global $wpdb;
		$table = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		wp_send_json_success( array( 'message' => __( 'Data cleared.', 'rayetun-site-monitor' ) ) );
	}

	// ── Post / Page List Column ───────────────────────────────────────────────

	/**
	 * Adds the Site Monitor column header.
	 *
	 * @param array $columns Existing column definitions.
	 * @return array
	 */
	public function add_vitals_column( $columns ) {
		$columns['rayetun_site_monitor_score'] = __( 'Web Vitals', 'rayetun-site-monitor' );
		return $columns;
	}

	/**
	 * Renders the enhanced Site Monitor column cell.
	 *
	 * Displays LCP + INP + CLS as three color-coded chips, sample count,
	 * and a PageSpeed Insights quick-link — matching the pattern used by
	 * Rank Math / Yoast SEO for inline actionable SEO scores.
	 *
	 * @param string $column_name Column slug.
	 * @param int    $post_id     Post/page ID.
	 */
	public function render_vitals_column( $column_name, $post_id ) {
		if ( 'rayetun_site_monitor_score' !== $column_name || ! current_user_can( 'manage_options' ) ) { return; }

		$permalink   = get_permalink( $post_id );
		$cutoff      = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
		$core        = array(
			'LCP' => array( 'good' => 2500, 'poor' => 4000 ),
			'INP' => array( 'good' => 200,  'poor' => 500  ),
			'CLS' => array( 'good' => 0.1,  'poor' => 0.25 ),
		);
		$metric_rows = array();
		$samples     = 0;
		$any         = false;
		$worst       = 'good';
		$rank        = array( 'good' => 0, 'ni' => 1, 'poor' => 2 );

		foreach ( $core as $metric => $t ) {
			$row = $this->get_p75( $metric, $cutoff, $permalink );
			if ( ! $row ) {
				$metric_rows[] = array( 'metric' => $metric, 'cls' => 'na', 'fmt' => '—', 'pct' => 0, 'tip' => '' );
				continue;
			}
			$any     = true;
			$val     = (float) $row['metric_value'];
			$samples = max( $samples, (int) $row['sample_count'] );

			if ( $val <= $t['good'] )     { $cls = 'good'; }
			elseif ( $val <= $t['poor'] ) { $cls = 'ni'; }
			else                          { $cls = 'poor'; }

			if ( ( $rank[ $cls ] ?? 0 ) > ( $rank[ $worst ] ?? 0 ) ) { $worst = $cls; }

			$fmt = 'CLS' === $metric
				? number_format( $val, 3 )
				: ( $val >= 1000 ? number_format( $val / 1000, 2 ) . 's' : round( $val ) . 'ms' );

			$metric_rows[] = array(
				'metric' => $metric,
				'cls'    => $cls,
				'fmt'    => $fmt,
				'pct'    => $this->col_bar_pct( $metric, $val ),
				/* translators: 1: metric 2: value 3: sample count */
				'tip'    => sprintf( __( '%1$s P75: %2$s · %3$d samples (30d)', 'rayetun-site-monitor' ), $metric, $fmt, $row['sample_count'] ),
			);
		}

		if ( ! $any ) {
			echo '<span class="cwv-col-none">' . esc_html__( 'No data yet', 'rayetun-site-monitor' ) . '</span>';
			return;
		}

		$psi_url = 'https://pagespeed.web.dev/report?url=' . rawurlencode( $permalink );
		$allowed = array(
			'div'  => array( 'class' => array(), 'title' => array() ),
			'span' => array( 'class' => array(), 'style' => array() ),
			'a'    => array( 'href' => array(), 'class' => array(), 'target' => array(), 'rel' => array(), 'title' => array() ),
			'svg'  => array( 'viewBox' => array(), 'fill' => array() ),
			'path' => array( 'd' => array(), 'stroke' => array(), 'stroke-width' => array(), 'stroke-linecap' => array() ),
		);

		$html = '<div class="cwv-col2 cwv-col2-' . esc_attr( $worst ) . '">';
		foreach ( $metric_rows as $r ) {
			/* translators: %s: metric name e.g. LCP, INP, CLS */
			$tip   = $r['tip'] ? $r['tip'] : sprintf( __( 'No %s data yet', 'rayetun-site-monitor' ), $r['metric'] );
			$html .= sprintf(
				'<div class="cwv-mr" title="%s">'
					. '<span class="cwv-mr-key">%s</span>'
					. '<span class="cwv-mr-track"><span class="cwv-fill-%s" style="width:%d%%"></span></span>'
					. '<span class="cwv-mr-val cwv-mr-%s">%s</span>'
				. '</div>',
				esc_attr( $tip ),
				esc_html( $r['metric'] ),
				esc_attr( $r['cls'] ), (int) $r['pct'],
				esc_attr( $r['cls'] ), esc_html( $r['fmt'] )
			);
		}
		$html .= sprintf(
			'<div class="cwv-mr-foot">'
				. '<span class="cwv-mr-samples">%s</span>'
				. '<a href="%s" target="_blank" rel="noopener noreferrer" class="cwv-mr-psi" title="%s">'
					. 'PSI<svg viewBox="0 0 10 10" fill="none"><path d="M2 8.5L8 2M8 2H4M8 2v4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>'
				. '</a>'
			. '</div>',
			/* translators: %d: number of data samples collected */
			esc_html( sprintf( _n( '%d sample', '%d samples', $samples, 'rayetun-site-monitor' ), $samples ) ),
			esc_url( $psi_url ),
			esc_attr__( 'Open in PageSpeed Insights', 'rayetun-site-monitor' )
		);
		$html .= '</div>';

		echo wp_kses( $html, $allowed );
	}

	/**
	 * Maps a raw metric value to a 1-100 bar fill percentage.
	 * The "poor" threshold maps to 80% so values just past it still show
	 * a nearly-full bar without pinning everything to 100%.
	 *
	 * @param string $metric Metric key.
	 * @param float  $value  Raw P75 value.
	 * @return int 1-100.
	 */
	private function col_bar_pct( string $metric, float $value ): int {
		$scales = array(
			'LCP' => 5000.0,  // 4000ms poor -> 80%; 5000ms = full bar
			'INP' => 625.0,   //  500ms poor -> 80%;  625ms = full bar
			'CLS' => 0.3125,  //  0.25 poor  -> 80%; 0.3125 = full bar
		);
		$scale = $scales[ $metric ] ?? 1.0;
		return min( 100, max( 1, (int) round( $value / $scale * 100 ) ) );
	}

	/**
	 * Returns the CSS string for the post/page list column.
	 * Consumed by wp_add_inline_style() in enqueue_assets().
	 *
	 * @return string
	 */
	private function column_inline_css() {
		return '
		/* ── Column container ────────────────────────────── */
		.column-rayetun_site_monitor_score { width: 215px; }
		.cwv-col2 {
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
			border-left: 3px solid transparent;
			padding-left: 7px;
		}
		.cwv-col2-good { border-left-color: #10b981; }
		.cwv-col2-ni   { border-left-color: #f59e0b; }
		.cwv-col2-poor { border-left-color: #ef4444; }

		/* ── Metric row (label | track | value) ─────────── */
		.cwv-mr {
			display: flex; align-items: center; gap: 5px;
			margin-bottom: 4px; cursor: default;
		}
		.cwv-mr-key {
			font-size: 9px; font-weight: 700; letter-spacing: .07em;
			text-transform: uppercase; color: #9ca3af;
			width: 24px; flex-shrink: 0; font-family: monospace;
		}
		.cwv-mr-track {
			flex: 1; height: 5px; min-width: 36px;
			background: #f3f4f6; border-radius: 3px; overflow: hidden;
		}
		/* Fill bar colours — separate class prefix so they never bleed onto value badges */
		.cwv-mr-fill { height: 100%; border-radius: 3px; }
		.cwv-fill-good { background: linear-gradient(90deg,#34d399,#10b981); }
		.cwv-fill-ni   { background: linear-gradient(90deg,#fbbf24,#f59e0b); }
		.cwv-fill-poor { background: linear-gradient(90deg,#f87171,#ef4444); }
		.cwv-fill-na   { background: #e5e7eb; }
		/* Value badges — intentional chip look: soft tinted background + matching text */
		.cwv-mr-val {
			font-size: 11px; font-weight: 700; text-align: center; flex-shrink: 0;
			font-family: "SFMono-Regular", Consolas, monospace;
			padding: 1px 5px; border-radius: 4px; min-width: 44px;
		}
		.cwv-mr-val.cwv-mr-good { background: #dcfce7; color: #15803d; }
		.cwv-mr-val.cwv-mr-ni   { background: #fef9c3; color: #854d0e; }
		.cwv-mr-val.cwv-mr-poor { background: #fee2e2; color: #991b1b; }
		.cwv-mr-val.cwv-mr-na   { color: #d1d5db; background: #f9fafb; }

		/* ── Footer (samples | PSI link) ────────────────── */
		.cwv-mr-foot {
			display: flex; align-items: center;
			justify-content: space-between;
			margin-top: 5px; padding-top: 4px;
			border-top: 1px solid #f3f4f6;
		}
		.cwv-mr-samples { font-size: 9px; color: #9ca3af; }
		.cwv-mr-psi {
			display: inline-flex; align-items: center; gap: 2px;
			font-size: 9px; font-weight: 700; letter-spacing: .05em;
			text-transform: uppercase; color: #4f46e5;
			text-decoration: none; padding: 1px 5px;
			border: 1px solid #c7d2fe; border-radius: 3px;
			background: #eef2ff;
		}
		.cwv-mr-psi svg { width: 8px; height: 8px; }
		.cwv-mr-psi:hover { background: #4f46e5; color: #fff; border-color: #4f46e5; }
		.cwv-col-none { font-size: 11px; color: #9ca3af; font-style: italic; }
		';
	}

	/**
	 * Outputs inline CSS for the WP Dashboard widget via admin_head.
	 * Scoped to the dashboard screen only.
	 */
	public function dashboard_widget_styles() {
		$screen = get_current_screen();
		if ( ! $screen || 'dashboard' !== $screen->id ) { return; }
		wp_register_style( 'rayetun-site-monitor-widget', false, array(), RAYETUN_SITE_MONITOR_VERSION );
		wp_enqueue_style( 'rayetun-site-monitor-widget' );
		wp_add_inline_style( 'rayetun-site-monitor-widget', '
		.cwv-widget { display:flex; flex-direction:column; gap:10px; }
		.cwv-w-row  { display:flex; align-items:center; gap:10px; padding:10px 12px; background:#f9fafb; border:1px solid #e5e7eb; border-radius:8px; }
		.cwv-w-bar  { width:4px; height:40px; border-radius:2px; flex-shrink:0; }
		.cwv-w-info { flex:1; min-width:0; }
		.cwv-w-key  { font-size:10px; font-weight:700; letter-spacing:.07em; text-transform:uppercase; color:#6b7280; }
		.cwv-w-val  { font-size:20px; font-weight:700; letter-spacing:-.02em; color:#111827; line-height:1.1; font-family:monospace; }
		.cwv-w-val.good{ color:#059669; } .cwv-w-val.ni{ color:#d97706; } .cwv-w-val.poor{ color:#dc2626; }
		.cwv-w-badge{ font-size:10px; font-weight:700; padding:2px 8px; border-radius:20px; text-transform:uppercase; }
		.cwv-w-badge.good{ background:#ecfdf5;color:#059669; } .cwv-w-badge.ni{ background:#fffbeb;color:#d97706; } .cwv-w-badge.poor{ background:#fef2f2;color:#dc2626; } .cwv-w-badge.na{ background:#f3f4f6;color:#9ca3af; }
		.cwv-w-trend{ font-size:11px; }
		.cwv-w-footer{ display:flex; align-items:center; justify-content:space-between; margin-top:4px; font-size:11px; color:#9ca3af; }
		' );
	}

	// ── Settings Page ─────────────────────────────────────────────────────────

	/** Renders the Settings page. */
	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'rayetun-site-monitor' ) );
		}
		require_once RAYETUN_SITE_MONITOR_DIR . 'includes/class-settings.php';
		require_once RAYETUN_SITE_MONITOR_DIR . 'admin/views/settings.php';
	}

	/**
	 * AJAX: send a test payload to the configured webhook URL and return
	 * the HTTP result inline so users can verify Slack/Discord integrations
	 * without waiting for a real alert to fire.
	 */
	public function ajax_test_webhook() {
		check_ajax_referer( 'rayetun_site_monitor_test_webhook', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rayetun-site-monitor' ) ), 403 );
		}

		$url = (string) Settings::get( 'webhook_url' );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			wp_send_json_error( array( 'message' => __( 'Save a valid webhook URL first, then try again.', 'rayetun-site-monitor' ) ) );
		}

		$site     = get_bloginfo( 'name' );
		$dash_url = admin_url( 'admin.php?page=rayetun-site-monitor' );

		$payload = array(
			'text'       => sprintf(
				/* translators: %s: site name */
				__( '✅ *%s* — Rayetun Site Monitor test alert. Your webhook is working.', 'rayetun-site-monitor' ),
				$site
			),
			'source'     => 'rayetun-site-monitor',
			'test'       => true,
			'site_name'  => $site,
			'site_url'   => get_site_url(),
			'dashboard'  => $dash_url,
			'checked_at' => gmdate( 'c' ),
			'summary'    => __( 'This is a manual test — no real threshold was exceeded.', 'rayetun-site-monitor' ),
			'violations' => array(
				array(
					'metric'    => 'LCP',
					'value'     => 4820,
					'threshold' => 4000,
					'url'       => get_site_url(),
				),
			),
		);

		$response = wp_remote_post(
			$url,
			array(
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'        => wp_json_encode( $payload ),
				'timeout'     => 10,
				'data_format' => 'body',
			)
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: %d: HTTP status code */
						__( 'Sent — received HTTP %d. Check your channel.', 'rayetun-site-monitor' ),
						$code
					),
				)
			);
		}
		wp_send_json_error(
			array(
				'message' => sprintf(
					/* translators: %d: HTTP status code */
					__( 'Webhook responded with HTTP %d.', 'rayetun-site-monitor' ),
					$code
				),
			)
		);
	}

	/**
	 * Handles the Settings form POST.
	 * Runs on admin_init so the redirect happens before any output.
	 */
	public function handle_settings_save() {
		if ( ! isset( $_POST['rayetun_site_monitor_settings_nonce'] ) ) { return; }
		if ( ! wp_verify_nonce( sanitize_key( $_POST['rayetun_site_monitor_settings_nonce'] ), 'rayetun_site_monitor_save_settings' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'rayetun-site-monitor' ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) { return; }

		require_once RAYETUN_SITE_MONITOR_DIR . 'includes/class-settings.php';
		Settings::save( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing — nonce verified above.

		// Reschedule digest cron based on new frequency.
		$this->reschedule_digest();

		wp_safe_redirect( add_query_arg( array( 'page' => 'rayetun-site-monitor-settings', 'saved' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Reschedules the digest cron event based on the saved frequency setting.
	 */
	private function reschedule_digest() {
		wp_clear_scheduled_hook( 'rayetun_site_monitor_send_digest' );
		if ( Settings::get( 'digest_enabled' ) ) {
			$freq = Settings::get( 'digest_frequency' );
			wp_schedule_event( time(), 'weekly' === $freq ? 'weekly' : 'daily', 'rayetun_site_monitor_send_digest' );
		}
	}

	// ── WP Dashboard Widget ───────────────────────────────────────────────────

	/** Registers the Core Site Monitor widget on the WP Dashboard home screen. */
	public function register_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		wp_add_dashboard_widget(
			'rayetun_site_monitor_widget',
			__( '📊 Core Web Vitals', 'rayetun-site-monitor' ),
			array( $this, 'render_dashboard_widget' )
		);
	}

	/**
	 * Renders the mini Core Web Vitals dashboard widget.
	 * Shows P75 for LCP, INP, CLS (the three Google ranking signals)
	 * with a trend vs. previous 7 days.
	 */
	public function render_dashboard_widget() {
		global $wpdb;
		$table   = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;
		$cutoff  = gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) );
		$prev    = gmdate( 'Y-m-d H:i:s', strtotime( '-14 days' ) );
		$metrics = array(
			'LCP' => array( 'label' => 'Largest Contentful Paint', 'good' => 2500, 'poor' => 4000, 'color' => '#6366f1' ),
			'INP' => array( 'label' => 'Interaction to Next Paint', 'good' => 200,  'poor' => 500,  'color' => '#0ea5e9' ),
			'CLS' => array( 'label' => 'Cumulative Layout Shift',  'good' => 0.1,  'poor' => 0.25, 'color' => '#10b981' ),
		);

		echo '<div class="cwv-widget">';

		$has_data = false;
		foreach ( $metrics as $key => $m ) {
			// Current P75.
			$count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE metric_name=%s AND recorded_at>=%s', $table, $key, $cutoff )
			);
			$p75 = null;
			if ( $count > 0 ) {
				$has_data = true;
				$offset   = max( 0, (int) ceil( $count * 0.75 ) - 1 );
				$p75      = (float) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->prepare( 'SELECT metric_value FROM %i WHERE metric_name=%s AND recorded_at>=%s ORDER BY metric_value ASC LIMIT 1 OFFSET %d', $table, $key, $cutoff, $offset )
				);
			}

			// Previous P75 for trend.
			$pcount = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE metric_name=%s AND recorded_at>=%s AND recorded_at<%s', $table, $key, $prev, $cutoff )
			);
			$prev_p75 = null;
			if ( $pcount > 0 ) {
				$poffset  = max( 0, (int) ceil( $pcount * 0.75 ) - 1 );
				$prev_p75 = (float) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->prepare( 'SELECT metric_value FROM %i WHERE metric_name=%s AND recorded_at>=%s AND recorded_at<%s ORDER BY metric_value ASC LIMIT 1 OFFSET %d', $table, $key, $prev, $cutoff, $poffset )
				);
			}

			// Rating.
			if ( null === $p75 )             { $r = 'na'; }
			elseif ( $p75 <= $m['good'] )    { $r = 'good'; }
			elseif ( $p75 <= $m['poor'] )    { $r = 'ni'; }
			else                             { $r = 'poor'; }

			$r_labels = array( 'good' => 'Good', 'ni' => 'Needs work', 'poor' => 'Poor', 'na' => 'No data' );

			// Value display.
			if ( null === $p75 ) {
				$val_str = '—';
			} elseif ( 'CLS' === $key ) {
				$val_str = number_format( $p75, 3 );
			} else {
				$ms = (int) round( $p75 );
				$val_str = $ms >= 1000 ? number_format( $ms / 1000, 2 ) . 's' : $ms . 'ms';
			}

			// Trend.
			$trend_html = '<span style="color:#9ca3af">—</span>';
			if ( null !== $p75 && null !== $prev_p75 && $prev_p75 > 0 ) {
				$diff = ( ( $p75 - $prev_p75 ) / $prev_p75 ) * 100;
				if ( abs( $diff ) < 2 ) {
					$trend_html = '<span style="color:#6b7280">→ stable</span>';
				} elseif ( $diff < 0 ) {
					$trend_html = sprintf( '<span style="color:#059669">↓ %.0f%% ↑</span>', abs( $diff ) );
				} else {
					$trend_html = sprintf( '<span style="color:#dc2626">↑ %.0f%% ↓</span>', $diff );
				}
			}

			printf(
				'<div class="cwv-w-row">
					<div class="cwv-w-bar" style="background:%s"></div>
					<div class="cwv-w-info">
						<div class="cwv-w-key">%s · <span style="font-weight:400;text-transform:none">%s</span></div>
						<div class="cwv-w-val %s">%s</div>
					</div>
					<div style="text-align:right">
						<div><span class="cwv-w-badge %s">%s</span></div>
						<div class="cwv-w-trend" style="margin-top:4px">%s</div>
					</div>
				</div>',
				esc_attr( $m['color'] ),
				esc_html( $key ),
				esc_html( $m['label'] ),
				esc_attr( $r ),
				esc_html( $val_str ),
				esc_attr( $r ),
				esc_html( $r_labels[ $r ] ),
				wp_kses( $trend_html, array( 'span' => array( 'style' => array() ) ) )
			);
		}

		if ( ! $has_data ) {
			echo '<p style="color:#9ca3af;font-size:13px;text-align:center;padding:20px 0">' . esc_html__( 'No data yet. Visit your site to start collecting metrics.', 'rayetun-site-monitor' ) . '</p>';
		}

		echo '<div class="cwv-w-footer"><span>' . esc_html__( 'P75 · Last 7 days', 'rayetun-site-monitor' ) . '</span>';
		printf(
			'<a href="%s" style="color:#6366f1;font-weight:600;text-decoration:none">%s →</a>',
			esc_url( admin_url( 'admin.php?page=rayetun-site-monitor' ) ),
			esc_html__( 'Full dashboard', 'rayetun-site-monitor' )
		);
		echo '</div></div>';
	}
}
