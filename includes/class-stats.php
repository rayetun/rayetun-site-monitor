<?php
/**
 * Statistics engine: P75 calculations shared by the dashboard, column and widget.
 *
 * Two strategies:
 *  - exact()  — true 75th percentile via COUNT + ORDER BY/OFFSET (2 queries).
 *               Used for headline numbers where precision matters most.
 *  - p75_by() — histogram aggregation: the database returns one row per
 *               (group, value bucket) and PHP walks the cumulative counts.
 *               One query answers "P75 per day / per page / per device" for
 *               every group at once, accurate to within one bucket width
 *               (50 ms for LCP, 8 ms for INP, 0.005 for CLS).
 *
 * Every recorded_at value is written with current_time( 'mysql' ) — the site's
 * local time — so every cutoff here is built in local time as well.
 *
 * @package RayetunSiteMonitor
 */

namespace RayetunSiteMonitor;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Class Stats
 */
class Stats {

	/** @var string[] Tracked metrics, in display order. */
	public const METRICS = array( 'LCP', 'INP', 'CLS', 'FCP', 'TTFB' );

	/** @var array<string,float[]> Google thresholds: [ good, poor ]. */
	public const THRESHOLDS = array(
		'LCP'  => array( 2500, 4000 ),
		'INP'  => array( 200, 500 ),
		'CLS'  => array( 0.1, 0.25 ),
		'FCP'  => array( 1800, 3000 ),
		'TTFB' => array( 800, 1800 ),
	);

	/** @var array<string,float> Histogram bucket width per metric. */
	private const BUCKETS = array(
		'LCP'  => 50.0,
		'INP'  => 8.0,
		'CLS'  => 0.005,
		'FCP'  => 50.0,
		'TTFB' => 25.0,
	);

	/** @var array<string,float[]> Display histogram: [ bin width, max value (last bin is "max and above") ]. */
	public const DIST_BINS = array(
		'LCP'  => array( 250, 8000 ),
		'INP'  => array( 25, 1000 ),
		'CLS'  => array( 0.02, 0.5 ),
		'FCP'  => array( 200, 6000 ),
		'TTFB' => array( 100, 3000 ),
	);

	/** Open-ended upper bound for "until now" queries. */
	public const OPEN_END = '9999-12-31 23:59:59';

	/** @return string Full table name. */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;
	}

	/**
	 * Local-time MySQL datetime for a Unix timestamp, matching recorded_at.
	 *
	 * @param int|null $timestamp Unix timestamp; null = now.
	 * @return string
	 */
	public static function local( $timestamp = null ) {
		return (string) wp_date( 'Y-m-d H:i:s', null === $timestamp ? time() : (int) $timestamp );
	}

	/**
	 * Local-time datetime N days ago.
	 *
	 * @param int|float $days Days back.
	 * @return string
	 */
	public static function days_ago( $days ) {
		return self::local( time() - (int) round( $days * DAY_IN_SECONDS ) );
	}

	/**
	 * Rates a value against Google's thresholds.
	 *
	 * @param string $metric Metric key.
	 * @param float  $value  Value.
	 * @return string good|ni|poor
	 */
	public static function rating( $metric, $value ) {
		$t = self::THRESHOLDS[ $metric ] ?? array( 0, 0 );
		if ( $value <= $t[0] ) {
			return 'good';
		}
		return $value <= $t[1] ? 'ni' : 'poor';
	}

	/**
	 * Sanitizes a device filter value.
	 *
	 * @param mixed $raw Raw input.
	 * @return string all|mobile|tablet|desktop
	 */
	public static function device( $raw ) {
		$val = sanitize_key( (string) $raw );
		return in_array( $val, array( 'mobile', 'tablet', 'desktop' ), true ) ? $val : 'all';
	}

	/**
	 * Exact P75 + rating distribution for one metric.
	 *
	 * @param string $metric Metric key.
	 * @param string $from   Lower bound (inclusive, local time).
	 * @param string $to     Upper bound (exclusive, local time).
	 * @param string $device all|mobile|tablet|desktop.
	 * @param string $url    Optional exact page URL.
	 * @return array|null { p75, n, good, ni, poor }
	 */
	public static function exact( $metric, $from, $to = self::OPEN_END, $device = 'all', $url = '' ) {
		global $wpdb;
		$table = self::table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$dist = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n,
					SUM(CASE WHEN rating = 'good' THEN 1 ELSE 0 END) AS good,
					SUM(CASE WHEN rating = 'needs-improvement' THEN 1 ELSE 0 END) AS ni,
					SUM(CASE WHEN rating = 'poor' THEN 1 ELSE 0 END) AS poor
				FROM %i
				WHERE metric_name = %s AND recorded_at >= %s AND recorded_at < %s
					AND ( %s = 'all' OR device_type = %s )
					AND ( %s = '' OR page_url = %s )",
				$table, $metric, $from, $to, $device, $device, $url, $url
			)
		);

		$n = $dist ? (int) $dist->n : 0;
		if ( 0 === $n ) {
			return null;
		}

		$p75 = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT metric_value FROM %i
				WHERE metric_name = %s AND recorded_at >= %s AND recorded_at < %s
					AND ( %s = 'all' OR device_type = %s )
					AND ( %s = '' OR page_url = %s )
				ORDER BY metric_value ASC LIMIT 1 OFFSET %d",
				$table, $metric, $from, $to, $device, $device, $url, $url,
				max( 0, (int) ceil( $n * 0.75 ) - 1 )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array(
			'p75'  => $p75,
			'n'    => $n,
			'good' => (int) $dist->good,
			'ni'   => (int) $dist->ni,
			'poor' => (int) $dist->poor,
		);
	}

	/**
	 * Histogram-based P75 for every group in one query.
	 *
	 * @param string $metric Metric key.
	 * @param string $from   Lower bound (inclusive).
	 * @param string $to     Upper bound (exclusive).
	 * @param string $device all|mobile|tablet|desktop.
	 * @param string $group  ''|day|page_url|device_type.
	 * @return array<string,array{p75:float,n:int}> Keyed by group value ('' when ungrouped).
	 */
	public static function p75_by( $metric, $from, $to, $device, $group = '' ) {
		global $wpdb;
		$table = self::table();
		$width = self::BUCKETS[ $metric ] ?? 1.0;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( 'day' === $group ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT DATE(recorded_at) AS g, ROUND(metric_value / %f) AS b, COUNT(*) AS n
					FROM %i
					WHERE metric_name = %s AND recorded_at >= %s AND recorded_at < %s
						AND ( %s = 'all' OR device_type = %s )
					GROUP BY g, b",
					$width, $table, $metric, $from, $to, $device, $device
				)
			);
		} elseif ( 'page_url' === $group || 'device_type' === $group ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT %i AS g, ROUND(metric_value / %f) AS b, COUNT(*) AS n
					FROM %i
					WHERE metric_name = %s AND recorded_at >= %s AND recorded_at < %s
						AND ( %s = 'all' OR device_type = %s )
					GROUP BY g, b",
					$group, $width, $table, $metric, $from, $to, $device, $device
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT '' AS g, ROUND(metric_value / %f) AS b, COUNT(*) AS n
					FROM %i
					WHERE metric_name = %s AND recorded_at >= %s AND recorded_at < %s
						AND ( %s = 'all' OR device_type = %s )
					GROUP BY b",
					$width, $table, $metric, $from, $to, $device, $device
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$hist = array();
		foreach ( (array) $rows as $row ) {
			$g                        = (string) $row->g;
			$hist[ $g ][ (int) $row->b ] = ( $hist[ $g ][ (int) $row->b ] ?? 0 ) + (int) $row->n;
		}

		$out = array();
		foreach ( $hist as $g => $buckets ) {
			$out[ $g ] = array(
				'p75' => self::p75_from_histogram( $buckets, $width, 'CLS' === $metric ? 3 : 0 ),
				'n'   => array_sum( $buckets ),
			);
		}
		return $out;
	}

	/**
	 * 75th percentile from a histogram: walk buckets in order until the
	 * cumulative count reaches ceil(n * 0.75). Pure function (unit-tested).
	 *
	 * @param array<int,int> $buckets  Bucket index => count.
	 * @param float          $width    Bucket width.
	 * @param int            $decimals Rounding precision.
	 * @return float
	 */
	public static function p75_from_histogram( array $buckets, $width, $decimals = 0 ) {
		$total = array_sum( $buckets );
		if ( $total <= 0 ) {
			return 0.0;
		}
		ksort( $buckets );
		$target = (int) ceil( $total * 0.75 );
		$cum    = 0;
		foreach ( $buckets as $b => $count ) {
			$cum += $count;
			if ( $cum >= $target ) {
				return round( $b * $width, $decimals );
			}
		}
		return round( (float) array_key_last( $buckets ) * $width, $decimals );
	}

	/**
	 * Display histogram for one metric: counts per fixed-width bin, last bin
	 * open-ended. One grouped query.
	 *
	 * @param string $metric Metric key.
	 * @param string $from   Lower bound.
	 * @param string $to     Upper bound.
	 * @param string $device Device filter.
	 * @return array{width:float,bins:int[]}
	 */
	public static function distribution( $metric, $from, $to, $device ) {
		global $wpdb;
		list( $width, $max ) = self::DIST_BINS[ $metric ];
		$last = (int) ceil( $max / $width );

		// ROUND(v/w - 0.5) == FLOOR(v/w) for non-negative values, and works on MySQL and SQLite.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ROUND(metric_value / %f - 0.5) AS b, COUNT(*) AS n
				FROM %i
				WHERE metric_name = %s AND recorded_at >= %s AND recorded_at < %s
					AND ( %s = 'all' OR device_type = %s )
				GROUP BY b",
				$width, self::table(), $metric, $from, $to, $device, $device
			)
		);

		$bins = array_fill( 0, $last + 1, 0 );
		foreach ( (array) $rows as $row ) {
			$b           = max( 0, min( $last, (int) $row->b ) );
			$bins[ $b ] += (int) $row->n;
		}
		return array( 'width' => (float) $width, 'bins' => $bins );
	}

	/**
	 * Everything the Overview tab needs, in one payload.
	 *
	 * @param int    $days   Window length in days.
	 * @param string $device Device filter.
	 * @return array
	 */
	public static function overview( $days, $device ) {
		global $wpdb;
		$table     = self::table();
		$from      = self::days_ago( $days );
		$prev_from = self::days_ago( $days * 2 );
		$to        = self::OPEN_END;

		$summary = array();
		foreach ( self::METRICS as $metric ) {
			$cur = self::exact( $metric, $from, $to, $device );
			if ( ! $cur ) {
				continue;
			}
			$prev               = self::p75_by( $metric, $prev_from, $from, $device );
			$cur['prev']        = isset( $prev[''] ) ? $prev['']['p75'] : null;
			$cur['rating']      = self::rating( $metric, $cur['p75'] );
			$summary[ $metric ] = $cur;
		}

		if ( empty( $summary ) ) {
			return array( 'empty' => true );
		}

		// Daily P75 trend + device breakdown per metric.
		$trend      = array();
		$trend_prev = array();
		$devices    = array();
		$dist       = array();
		foreach ( self::METRICS as $metric ) {
			$days_map = self::p75_by( $metric, $from, $to, $device, 'day' );
			ksort( $days_map );
			$trend[ $metric ] = array();
			foreach ( $days_map as $day => $v ) {
				$trend[ $metric ][] = array( 'day' => $day, 'p75' => $v['p75'], 'n' => $v['n'] );
			}
			$devices[ $metric ] = self::p75_by( $metric, $from, $to, 'all', 'device_type' );

			$prev_map = self::p75_by( $metric, $prev_from, $from, $device, 'day' );
			ksort( $prev_map );
			$trend_prev[ $metric ] = array();
			foreach ( $prev_map as $day => $v ) {
				$trend_prev[ $metric ][] = array( 'day' => $day, 'p75' => $v['p75'], 'n' => $v['n'] );
			}

			$dist[ $metric ] = self::distribution( $metric, $from, $to, $device );
		}

		// Slowest pages by P75 LCP (at least 2 samples), with INP + CLS alongside.
		$lcp_by_url = self::p75_by( 'LCP', $from, $to, $device, 'page_url' );
		$lcp_by_url = array_filter(
			$lcp_by_url,
			static function ( $v ) {
				return $v['n'] >= 2;
			}
		);
		uasort(
			$lcp_by_url,
			static function ( $a, $b ) {
				return $b['p75'] <=> $a['p75'];
			}
		);
		$top        = array_slice( $lcp_by_url, 0, 10, true );
		$inp_by_url = empty( $top ) ? array() : self::p75_by( 'INP', $from, $to, $device, 'page_url' );
		$cls_by_url = empty( $top ) ? array() : self::p75_by( 'CLS', $from, $to, $device, 'page_url' );

		$slowest = array();
		foreach ( $top as $url => $lcp ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$element   = (string) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT lcp_element FROM %i
					WHERE page_url = %s AND metric_name = 'LCP' AND lcp_element <> '' AND recorded_at >= %s
					ORDER BY recorded_at DESC LIMIT 1",
					$table, $url, $from
				)
			);
			$slowest[] = array(
				'url'     => (string) $url,
				'lcp'     => $lcp['p75'],
				'inp'     => $inp_by_url[ $url ]['p75'] ?? null,
				'cls'     => $cls_by_url[ $url ]['p75'] ?? null,
				'samples' => $lcp['n'],
				'element' => $element,
			);
		}

		// Headline stats.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$meta = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT page_url) AS pages, MAX(recorded_at) AS last_seen,
					SUM(CASE WHEN metric_name = 'TTFB' THEN 1 ELSE 0 END) AS views
				FROM %i
				WHERE recorded_at >= %s AND ( %s = 'all' OR device_type = %s )",
				$table, $from, $device, $device
			)
		);

		// Core Web Vitals assessment: LCP, INP and CLS must all be "good" at P75.
		// INP may be missing on pages without interactions; assess what exists.
		$core   = array_intersect_key( $summary, array_flip( array( 'LCP', 'INP', 'CLS' ) ) );
		$passed = ! empty( $core );
		$good   = 0;
		$total  = 0;
		foreach ( $core as $row ) {
			$passed = $passed && 'good' === $row['rating'];
			$good  += $row['good'];
			$total += $row['n'];
		}

		return array(
			'empty'      => false,
			'summary'    => $summary,
			'trend'      => $trend,
			'trend_prev' => $trend_prev,
			'dist'       => $dist,
			'devices'    => $devices,
			'slowest'    => $slowest,
			'assessment' => array(
				'passed'     => $passed,
				'good_share' => $total ? round( $good / $total * 100 ) : 0,
			),
			'meta'       => array(
				'views'     => $meta ? (int) $meta->views : 0,
				'pages'     => $meta ? (int) $meta->pages : 0,
				'last_seen' => $meta && $meta->last_seen ? human_time_diff( (int) strtotime( $meta->last_seen ), (int) strtotime( self::local() ) ) : '',
				'days'      => (int) $days,
			),
		);
	}

	/**
	 * Per-page P75 for every metric (Pages tab). Five queries in total,
	 * regardless of how many URLs the site has.
	 *
	 * @param int    $days   Window length in days.
	 * @param string $device Device filter.
	 * @return array[]
	 */
	public static function pages( $days, $device ) {
		$from  = self::days_ago( $days );
		$pages = array();
		foreach ( self::METRICS as $metric ) {
			foreach ( self::p75_by( $metric, $from, self::OPEN_END, $device, 'page_url' ) as $url => $v ) {
				if ( ! isset( $pages[ $url ] ) ) {
					$pages[ $url ] = array( 'url' => (string) $url, 'samples' => 0, 'metrics' => array() );
				}
				$pages[ $url ]['metrics'][ $metric ] = array(
					'p75'    => $v['p75'],
					'n'      => $v['n'],
					'rating' => self::rating( $metric, $v['p75'] ),
				);
				$pages[ $url ]['samples'] = max( $pages[ $url ]['samples'], $v['n'] );
			}
		}

		$pages = array_values( $pages );
		usort(
			$pages,
			static function ( $a, $b ) {
				return ( $b['metrics']['LCP']['p75'] ?? 0 ) <=> ( $a['metrics']['LCP']['p75'] ?? 0 );
			}
		);
		return array_slice( $pages, 0, 500 );
	}
}
