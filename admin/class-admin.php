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

	/** @var array<string,array>|null Per-URL P75 for the posts column, built once per request. */
	private $column_cache = null;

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

		if ( 'site-monitor_page_rayetun-site-monitor-settings' === $hook ) {
			wp_enqueue_script(
				'rayetun-site-monitor-settings',
				RAYETUN_SITE_MONITOR_URL . 'admin/js/settings.js',
				array(),
				RAYETUN_SITE_MONITOR_VERSION,
				true
			);
			wp_localize_script(
				'rayetun-site-monitor-settings',
				'rayetunSiteMonitorSettings',
				array(
					'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
					'webhookNonce' => wp_create_nonce( 'rayetun_site_monitor_test_webhook' ),
					'i18n'         => array(
						'sending'       => __( 'Sending…', 'rayetun-site-monitor' ),
						'ok'            => __( 'Delivered', 'rayetun-site-monitor' ),
						'failed'        => __( 'Failed', 'rayetun-site-monitor' ),
						'requestFailed' => __( 'Request failed. Check the browser console.', 'rayetun-site-monitor' ),
					),
				)
			);
			return;
		}

		if ( 'toplevel_page_rayetun-site-monitor' !== $hook ) { return; }

		wp_enqueue_script(
			'rayetun-site-monitor-admin',
			RAYETUN_SITE_MONITOR_URL . 'admin/js/dashboard.js',
			array(),
			RAYETUN_SITE_MONITOR_VERSION . '.' . filemtime( RAYETUN_SITE_MONITOR_DIR . 'admin/js/dashboard.js' ),
			true
		);

		$thresholds = array();
		foreach ( Stats::THRESHOLDS as $metric => $t ) {
			$thresholds[ $metric ] = array( 'good' => $t[0], 'poor' => $t[1] );
		}

		wp_localize_script(
			'rayetun-site-monitor-admin',
			'rayetunSiteMonitorAdmin',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'rayetun_site_monitor_admin' ),
				'exportNonce' => wp_create_nonce( 'rayetun_site_monitor_export_csv' ),
				'thresholds'  => $thresholds,
				'i18n'        => array(
					'noData'        => __( 'No data yet', 'rayetun-site-monitor' ),
					'notEnough'     => __( 'Not enough data in this range yet.', 'rayetun-site-monitor' ),
					'noMatch'       => __( 'No pages match this filter.', 'rayetun-site-monitor' ),
					'waiting'       => __( 'Waiting for the first beacon', 'rayetun-site-monitor' ),
					'liveLabel'     => __( 'Real-user Core Web Vitals', 'rayetun-site-monitor' ),
					/* translators: %s: human-readable time difference, e.g. "5 mins". */
					'lastBeacon'    => __( 'Live · last beacon %s ago', 'rayetun-site-monitor' ),
					'passed'        => __( 'Passed', 'rayetun-site-monitor' ),
					'failed'        => __( 'Needs attention', 'rayetun-site-monitor' ),
					'passedNote'    => __( 'LCP, INP and CLS are all in the "good" range at the 75th percentile, the bar Google uses for Search.', 'rayetun-site-monitor' ),
					'failedNote'    => __( 'At least one Core Web Vital is outside the "good" range at the 75th percentile. Start with the pages listed below.', 'rayetun-site-monitor' ),
					'samples'       => __( 'samples', 'rayetun-site-monitor' ),
					'distTitle'     => __( 'Share of visits rated good / needs improvement / poor', 'rayetun-site-monitor' ),
					'vsPrev'        => __( 'vs previous period', 'rayetun-site-monitor' ),
					'noPrev'        => __( 'No previous period to compare', 'rayetun-site-monitor' ),
					/* translators: 1: metric name, 2: number of days. */
					'chartSub'      => __( 'Daily 75th percentile of %1$s over the last %2$d days', 'rayetun-site-monitor' ),
					/* translators: %d: number of pages. */
					'pagesSub'      => __( '%d pages with data in this range', 'rayetun-site-monitor' ),
					'trendTitle'    => __( 'P75 trend', 'rayetun-site-monitor' ),
					'compareOn'     => __( 'dashed line = previous period', 'rayetun-site-monitor' ),
					'compareNone'   => __( 'no data for the previous period yet', 'rayetun-site-monitor' ),
					'prevLabel'     => __( 'Previous:', 'rayetun-site-monitor' ),
					'distTitleChart' => __( 'Distribution', 'rayetun-site-monitor' ),
					/* translators: 1: metric name, 2: number of days. */
					'distSub'       => __( 'How every %1$s reading in the last %2$d days is spread, coloured by Google rating', 'rayetun-site-monitor' ),
					'viewsCol'      => __( 'Views', 'rayetun-site-monitor' ),
					'psiRun'        => __( 'Lab test', 'rayetun-site-monitor' ),
					'psiRunning'    => __( 'Running…', 'rayetun-site-monitor' ),
					'psiTitle'      => __( 'Run a Google PageSpeed Insights lab test for this page', 'rayetun-site-monitor' ),
					'psiLab'        => __( 'Lab metrics (mobile)', 'rayetun-site-monitor' ),
					'psiOpps'       => __( 'Top opportunities', 'rayetun-site-monitor' ),
					'psiNoOpps'     => __( 'No major opportunities found.', 'rayetun-site-monitor' ),
					'psiField'      => __( 'Google field LCP (P75):', 'rayetun-site-monitor' ),
					'requestFailed' => __( 'Request failed. Please try again.', 'rayetun-site-monitor' ),
					'clearOk'       => __( 'All data cleared.', 'rayetun-site-monitor' ),
					'confirmClear'  => __( 'Delete all collected data? This cannot be undone.', 'rayetun-site-monitor' ),
					'exporting'     => __( 'Preparing CSV…', 'rayetun-site-monitor' ),
					'ratings'       => array(
						'good' => __( 'Good', 'rayetun-site-monitor' ),
						'ni'   => __( 'Needs work', 'rayetun-site-monitor' ),
						'poor' => __( 'Poor', 'rayetun-site-monitor' ),
						'na'   => __( 'No data', 'rayetun-site-monitor' ),
					),
					'names'         => array(
						'LCP'  => __( 'Largest Contentful Paint', 'rayetun-site-monitor' ),
						'INP'  => __( 'Interaction to Next Paint', 'rayetun-site-monitor' ),
						'CLS'  => __( 'Cumulative Layout Shift', 'rayetun-site-monitor' ),
						'FCP'  => __( 'First Contentful Paint', 'rayetun-site-monitor' ),
						'TTFB' => __( 'Time to First Byte', 'rayetun-site-monitor' ),
					),
					'devices'       => array(
						'mobile'  => __( 'Mobile', 'rayetun-site-monitor' ),
						'tablet'  => __( 'Tablet', 'rayetun-site-monitor' ),
						'desktop' => __( 'Desktop', 'rayetun-site-monitor' ),
					),
				),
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
	 * Reads the shared days/device filters from a request array.
	 *
	 * @param array $src $_POST or $_GET (already nonce-verified by the caller).
	 * @return array{0:int,1:string}
	 */
	private function read_filters( array $src ) {
		$days = absint( $src['days'] ?? 30 );
		$days = in_array( $days, array( 1, 7, 14, 30 ), true ) ? $days : 30;
		$dev  = Stats::device( sanitize_text_field( wp_unslash( $src['device'] ?? 'all' ) ) );
		return array( $days, $dev );
	}

	// ── AJAX: Overview ────────────────────────────────────────────────────────

	/** Returns the full Overview payload (KPIs, trend, devices, slowest pages). */
	public function ajax_get_overview() {
		check_ajax_referer( 'rayetun_site_monitor_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rayetun-site-monitor' ) ), 403 );
		}
		list( $days, $device ) = $this->read_filters( $_POST );
		wp_send_json_success( Stats::overview( $days, $device ) );
	}

	// ── AJAX: Pages Tab ───────────────────────────────────────────────────────

	/** Returns per-page P75 data (5 grouped queries, no per-URL loop). */
	public function ajax_get_pages() {
		check_ajax_referer( 'rayetun_site_monitor_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'rayetun-site-monitor' ) ), 403 );
		}
		list( $days, $device ) = $this->read_filters( $_POST );
		wp_send_json_success( array( 'pages' => Stats::pages( $days, $device ) ) );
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
		list( $days, $device ) = $this->read_filters( $_GET );
		$cutoff  = Stats::days_ago( $days );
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
	 * Per-URL P75 for the posts/pages column. The first cell rendered on a
	 * screen runs one grouped query per metric (3 total); every other row
	 * reads from memory.
	 *
	 * @param string $metric    LCP|INP|CLS.
	 * @param string $permalink Post permalink.
	 * @return array|null { metric_value, sample_count }
	 */
	private function column_p75( $metric, $permalink ) {
		if ( null === $this->column_cache ) {
			$this->column_cache = array();
			$from               = Stats::days_ago( 30 );
			foreach ( array( 'LCP', 'INP', 'CLS' ) as $m ) {
				$this->column_cache[ $m ] = Stats::p75_by( $m, $from, Stats::OPEN_END, 'all', 'page_url' );
			}
		}
		$hit = $this->column_cache[ $metric ][ $permalink ] ?? null;
		return $hit ? array( 'metric_value' => $hit['p75'], 'sample_count' => $hit['n'] ) : null;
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
			$row = $this->column_p75( $metric, $permalink );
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
					. '<span class="cwv-mr-track"><span class="cwv-mr-fill cwv-fill-%s" style="width:%d%%"></span></span>'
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
		.cwv-mr-fill { display: block; height: 100%; border-radius: 3px; }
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
		.cwv-w-trend{ font-size:11px; margin-top:4px; color:#9ca3af; } .cwv-w-trend.better{ color:#059669; } .cwv-w-trend.worse{ color:#dc2626; }
		.cwv-w-side{ text-align:right; } .cwv-w-name{ font-weight:400; text-transform:none; }
		.cwv-w-bar-lcp{ background:#0891b2; } .cwv-w-bar-inp{ background:#0ea5e9; } .cwv-w-bar-cls{ background:#10b981; }
		.cwv-w-empty{ color:#9ca3af; font-size:13px; text-align:center; padding:20px 0; }
		.cwv-w-link{ color:#0e7490; font-weight:600; text-decoration:none; }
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
		$cutoff  = Stats::days_ago( 7 );
		$prev    = Stats::days_ago( 14 );
		$metrics = array(
			'LCP' => __( 'Largest Contentful Paint', 'rayetun-site-monitor' ),
			'INP' => __( 'Interaction to Next Paint', 'rayetun-site-monitor' ),
			'CLS' => __( 'Cumulative Layout Shift', 'rayetun-site-monitor' ),
		);
		$labels  = array(
			'good' => __( 'Good', 'rayetun-site-monitor' ),
			'ni'   => __( 'Needs work', 'rayetun-site-monitor' ),
			'poor' => __( 'Poor', 'rayetun-site-monitor' ),
			'na'   => __( 'No data', 'rayetun-site-monitor' ),
		);

		echo '<div class="cwv-widget">';
		$has_data = false;

		foreach ( $metrics as $key => $label ) {
			$cur  = Stats::exact( $key, $cutoff );
			$old  = Stats::exact( $key, $prev, $cutoff );
			$p75  = $cur ? $cur['p75'] : null;
			$r    = null === $p75 ? 'na' : Stats::rating( $key, $p75 );
			$has_data = $has_data || null !== $p75;

			if ( null === $p75 ) {
				$val = '—';
			} elseif ( 'CLS' === $key ) {
				$val = number_format( $p75, 3 );
			} else {
				$val = $p75 >= 1000 ? number_format( $p75 / 1000, 2 ) . 's' : (int) round( $p75 ) . 'ms';
			}

			$trend_cls = 'flat';
			$trend     = '—';
			if ( null !== $p75 && $old && $old['p75'] > 0 ) {
				$diff = ( $p75 - $old['p75'] ) / $old['p75'] * 100;
				if ( abs( $diff ) < 2 ) {
					$trend = __( '→ stable', 'rayetun-site-monitor' );
				} elseif ( $diff < 0 ) {
					$trend_cls = 'better';
					/* translators: %s: percentage improvement */
					$trend = sprintf( __( '↓ %s%% better', 'rayetun-site-monitor' ), number_format_i18n( abs( $diff ) ) );
				} else {
					$trend_cls = 'worse';
					/* translators: %s: percentage regression */
					$trend = sprintf( __( '↑ %s%% worse', 'rayetun-site-monitor' ), number_format_i18n( $diff ) );
				}
			}

			printf(
				'<div class="cwv-w-row"><div class="cwv-w-bar cwv-w-bar-%1$s"></div><div class="cwv-w-info"><div class="cwv-w-key">%2$s · <span class="cwv-w-name">%3$s</span></div><div class="cwv-w-val %4$s">%5$s</div></div><div class="cwv-w-side"><span class="cwv-w-badge %4$s">%6$s</span><div class="cwv-w-trend %7$s">%8$s</div></div></div>',
				esc_attr( strtolower( $key ) ),
				esc_html( $key ),
				esc_html( $label ),
				esc_attr( $r ),
				esc_html( $val ),
				esc_html( $labels[ $r ] ),
				esc_attr( $trend_cls ),
				esc_html( $trend )
			);
		}

		if ( ! $has_data ) {
			echo '<p class="cwv-w-empty">' . esc_html__( 'No data yet. Visit your site to start collecting metrics.', 'rayetun-site-monitor' ) . '</p>';
		}

		printf(
			'<div class="cwv-w-footer"><span>%s</span><a class="cwv-w-link" href="%s">%s →</a></div></div>',
			esc_html__( 'P75 · Last 7 days vs previous 7', 'rayetun-site-monitor' ),
			esc_url( admin_url( 'admin.php?page=rayetun-site-monitor' ) ),
			esc_html__( 'Full dashboard', 'rayetun-site-monitor' )
		);
	}
}
