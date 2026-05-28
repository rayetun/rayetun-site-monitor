<?php
/**
 * WP Site Health integration — adds Core Web Vitals checks to Tools > Site Health.
 *
 * @package RayetunSiteMonitor
 * @since   1.4.0
 */

namespace RayetunSiteMonitor;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Class Site_Health
 *
 * Hooks into the WordPress Site Health API (WP 5.2+) to surface
 * real-user P75 Core Web Vitals scores alongside native server checks.
 *
 * Tests registered:
 *   cwv_lcp   — Largest Contentful Paint P75 (last 7 days)
 *   cwv_cls   — Cumulative Layout Shift P75   (last 7 days)
 *   cwv_inp   — Interaction to Next Paint P75  (last 7 days)
 *   cwv_data  — Whether any data has been collected at all
 */
class Site_Health {

	/**
	 * Register WordPress hooks.
	 */
	public function register() {
		add_filter( 'site_status_tests', array( $this, 'add_tests' ) );
	}

	/**
	 * Adds our tests to the Site Health test suite.
	 *
	 * We use async (background) tests so they do not slow down the
	 * initial Site Health page load.
	 *
	 * @param array $tests Existing test definitions.
	 * @return array
	 */
	public function add_tests( $tests ) {
		// Data availability check — synchronous (fast DB count).
		$tests['direct']['cwv_data_available'] = array(
			'label' => __( 'Core Web Vitals — Data Collection', 'rayetun-site-monitor' ),
			'test'  => array( $this, 'test_data_available' ),
		);

		// Per-metric async tests (heavier P75 query).
		$tests['async']['cwv_lcp'] = array(
			'label'             => __( 'Core Web Vitals — LCP', 'rayetun-site-monitor' ),
			'test'              => rest_url( 'rayetun-site-monitor/v1/health/lcp' ),
			'has_rest'          => true,
			'async_direct_test' => array( $this, 'test_lcp' ),
		);
		$tests['async']['cwv_cls'] = array(
			'label'             => __( 'Core Web Vitals — CLS', 'rayetun-site-monitor' ),
			'test'              => rest_url( 'rayetun-site-monitor/v1/health/cls' ),
			'has_rest'          => true,
			'async_direct_test' => array( $this, 'test_cls' ),
		);
		$tests['async']['cwv_inp'] = array(
			'label'             => __( 'Core Web Vitals — INP', 'rayetun-site-monitor' ),
			'test'              => rest_url( 'rayetun-site-monitor/v1/health/inp' ),
			'has_rest'          => true,
			'async_direct_test' => array( $this, 'test_inp' ),
		);

		return $tests;
	}

	// ── Sync test: data availability ─────────────────────────────────────────

	/**
	 * Checks whether the plugin has collected any data in the last 7 days.
	 *
	 * @return array Site Health result array.
	 */
	public function test_data_available() {
		global $wpdb;
		$table  = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) );

		$count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE recorded_at >= %s', $table, $cutoff )
		);

		if ( $count > 0 ) {
			return array(
				'label'       => sprintf(
					/* translators: number of metric readings */
					__( 'Core Web Vitals: %d readings collected in the last 7 days', 'rayetun-site-monitor' ),
					$count
				),
				'status'      => 'good',
				'badge'       => array( 'label' => __( 'Performance', 'rayetun-site-monitor' ), 'color' => 'green' ),
				'description' => '<p>' . esc_html__( 'Your site is actively collecting real-user Web Vitals data. Visit the Web Vitals dashboard to review your scores.', 'rayetun-site-monitor' ) . '</p>',
				'actions'     => sprintf(
					'<a href="%s">%s</a>',
					esc_url( admin_url( 'admin.php?page=rayetun-site-monitor' ) ),
					esc_html__( 'View Web Vitals Dashboard', 'rayetun-site-monitor' )
				),
				'test'        => 'cwv_data_available',
			);
		}

		return array(
			'label'       => __( 'Core Web Vitals: No data collected yet', 'rayetun-site-monitor' ),
			'status'      => 'recommended',
			'badge'       => array( 'label' => __( 'Performance', 'rayetun-site-monitor' ), 'color' => 'orange' ),
			'description' => '<p>' . esc_html__( 'The Rayetun Site Monitor plugin is active but has not collected any data yet. Visit some pages on your site in a browser to start collecting real-user metrics.', 'rayetun-site-monitor' ) . '</p>',
			'actions'     => sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
				esc_url( home_url( '/' ) ),
				esc_html__( 'Open your site to start collection', 'rayetun-site-monitor' )
			),
			'test' => 'cwv_data_available',
		);
	}

	// ── Async tests: per-metric P75 ───────────────────────────────────────────

	/** LCP async test. @return array */
	public function test_lcp() {
		return $this->build_metric_result( 'LCP', 2500, 4000, 'ms',
			__( 'Largest Contentful Paint measures how long it takes for the largest visible content element to load. A good LCP is ≤ 2.5 seconds.', 'rayetun-site-monitor' )
		);
	}

	/** CLS async test. @return array */
	public function test_cls() {
		return $this->build_metric_result( 'CLS', 0.1, 0.25, '',
			__( 'Cumulative Layout Shift measures unexpected visual movement during page load. A good CLS score is ≤ 0.1.', 'rayetun-site-monitor' )
		);
	}

	/** INP async test. @return array */
	public function test_inp() {
		return $this->build_metric_result( 'INP', 200, 500, 'ms',
			__( 'Interaction to Next Paint measures how quickly your site responds to user interactions. A good INP is ≤ 200ms.', 'rayetun-site-monitor' )
		);
	}

	// ── Internal helpers ──────────────────────────────────────────────────────

	/**
	 * Builds a Site Health result array for a single metric.
	 *
	 * @param string $metric      Metric key (LCP, CLS, INP).
	 * @param float  $good        "Good" threshold.
	 * @param float  $poor        "Poor" threshold.
	 * @param string $unit        Unit suffix ('ms' or '').
	 * @param string $description Explanation shown in the panel.
	 * @return array Site Health result array.
	 */
	private function build_metric_result( $metric, $good, $poor, $unit, $description ) {
		$test_id = 'cwv_' . strtolower( $metric );
		$p75     = $this->get_p75( $metric );

		if ( null === $p75 ) {
			return array(
				'label'       => sprintf(
					/* translators: metric name */
					__( 'Core Web Vitals — %s: No data yet', 'rayetun-site-monitor' ),
					$metric
				),
				'status'      => 'recommended',
				'badge'       => array( 'label' => __( 'Performance', 'rayetun-site-monitor' ), 'color' => 'blue' ),
				'description' => '<p>' . esc_html( $description ) . '</p><p>' . esc_html__( 'No data collected for this metric yet. Visit pages on your site to start collecting real-user measurements.', 'rayetun-site-monitor' ) . '</p>',
				'actions'     => '',
				'test'        => $test_id,
			);
		}

		// Format value.
		if ( 'ms' === $unit ) {
			$formatted = $p75 >= 1000
				? number_format( $p75 / 1000, 2 ) . 's'
				: round( $p75 ) . 'ms';
		} else {
			$formatted = number_format( $p75, 3 );
		}

		if ( $p75 <= $good ) {
			return array(
				'label'       => sprintf(
					/* translators: 1: metric name, 2: P75 value */
					__( 'Core Web Vitals — %1$s: %2$s (Good)', 'rayetun-site-monitor' ),
					$metric, $formatted
				),
				'status'      => 'good',
				'badge'       => array( 'label' => __( 'Performance', 'rayetun-site-monitor' ), 'color' => 'green' ),
				'description' => '<p>' . esc_html( $description ) . '</p><p>' .
					sprintf(
						/* translators: 1: metric, 2: value, 3: threshold */
						esc_html__( 'Your P75 %1$s is %2$s, which is within Google\'s "Good" threshold of ≤ %3$s.', 'rayetun-site-monitor' ),
						esc_html( $metric ), esc_html( $formatted ),
						esc_html( 'ms' === $unit ? ( $good >= 1000 ? number_format( $good / 1000, 1 ) . 's' : $good . 'ms' ) : $good )
					) . '</p>',
				'actions'     => '',
				'test'        => $test_id,
			);
		}

		if ( $p75 <= $poor ) {
			$status = 'recommended';
			$color  = 'orange';
			$label  = sprintf(
				/* translators: 1: metric name, 2: value */
				__( 'Core Web Vitals — %1$s: %2$s (Needs Improvement)', 'rayetun-site-monitor' ),
				$metric, $formatted
			);
		} else {
			$status = 'critical';
			$color  = 'red';
			$label  = sprintf(
				/* translators: 1: metric name, 2: value */
				__( 'Core Web Vitals — %1$s: %2$s (Poor)', 'rayetun-site-monitor' ),
				$metric, $formatted
			);
		}

		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array( 'label' => __( 'Performance', 'rayetun-site-monitor' ), 'color' => $color ),
			'description' => '<p>' . esc_html( $description ) . '</p>' .
				'<p>' . sprintf(
					/* translators: 1: metric name, 2: measured value */
					esc_html__( 'Your P75 %1$s is %2$s. This is based on real user measurements from the last 7 days.', 'rayetun-site-monitor' ),
					esc_html( $metric ), esc_html( $formatted )
				) . '</p>',
			'actions'     => sprintf(
				'<a href="%s">%s</a> &nbsp; <a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
				esc_url( admin_url( 'admin.php?page=rayetun-site-monitor' ) ),
				esc_html__( 'View Dashboard', 'rayetun-site-monitor' ),
				esc_url( 'https://web.dev/articles/' . strtolower( $metric ) . '/' ),
				esc_html__( 'Learn how to improve', 'rayetun-site-monitor' )
			),
			'test' => $test_id,
		);
	}

	/**
	 * Returns the site-wide P75 for a metric over the last 7 days.
	 *
	 * @param string $metric Metric key.
	 * @return float|null
	 */
	private function get_p75( $metric ) {
		global $wpdb;
		$table  = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) );

		$count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE metric_name = %s AND recorded_at >= %s', $table, $metric, $cutoff )
		);

		if ( 0 === $count ) { return null; }

		$offset = max( 0, (int) ceil( $count * 0.75 ) - 1 );

		return (float) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT metric_value FROM %i WHERE metric_name = %s AND recorded_at >= %s ORDER BY metric_value ASC LIMIT 1 OFFSET %d',
				$table, $metric, $cutoff, $offset
			)
		);
	}
}
