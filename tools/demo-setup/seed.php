<?php
/**
 * Live Preview demo seed for Rayetun Site Monitor.
 *
 * Runs inside WordPress Playground (blueprint runPHP step) right after the
 * plugin is installed from WordPress.org. It creates a small demo site
 * (a few pages and posts) and 30 days of realistic synthetic real-user
 * vitals for them, so the dashboard, the Posts/Pages column, the WP
 * Dashboard widget and Site Health all show data immediately.
 *
 * Idempotent: guarded by an option flag. Never shipped in the plugin zip
 * (/tools is in .distignore); tools/build-blueprint.php embeds it.
 *
 * @package RayetunSiteMonitor
 */

require_once '/wordpress/wp-load.php';

if ( get_option( 'rayetun_site_monitor_demo_seeded' ) ) {
	return;
}
if ( ! class_exists( 'RayetunSiteMonitor\\Installer' ) ) {
	return;
}

RayetunSiteMonitor\Installer::install();

update_option( 'blogname', 'Northwind Coffee Roasters' );
update_option( 'blogdescription', 'Small-batch coffee, roasted to order' );
update_option( 'permalink_structure', '/%postname%/' );
flush_rewrite_rules();

// ── Demo content ────────────────────────────────────────────────────────────
$rsm_demo_content = array(
	array( 'page', 'Shop', 'shop' ),
	array( 'page', 'Our Story', 'our-story' ),
	array( 'page', 'Wholesale', 'wholesale' ),
	array( 'page', 'Contact', 'contact' ),
	array( 'post', 'How We Source Single-Origin Beans', 'how-we-source-single-origin-beans' ),
	array( 'post', 'Pour-Over vs. French Press: A Field Guide', 'pour-over-vs-french-press' ),
	array( 'post', 'Five Things That Ruin a Good Espresso', 'five-things-that-ruin-espresso' ),
);
foreach ( $rsm_demo_content as $rsm_item ) {
	if ( ! get_page_by_path( $rsm_item[2], OBJECT, $rsm_item[0] ) ) {
		wp_insert_post(
			array(
				'post_type'    => $rsm_item[0],
				'post_title'   => $rsm_item[1],
				'post_name'    => $rsm_item[2],
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Demo content for the Rayetun Site Monitor live preview.</p><!-- /wp:paragraph -->',
			)
		);
	}
}
wp_delete_post( 1, true ); // "Hello world!".

// ── Page profiles: base P75-ish medians (ms / score) and traffic weight ───
$rsm_home  = home_url( '/' ); // Same scheme as get_permalink(), so the Posts/Pages column matches.
$rsm_pages = array(
	''                                    => array( 'w' => 30, 'lcp' => 1900, 'inp' => 120, 'cls' => 0.04, 'el' => array( 'tag' => 'img', 'cls' => 'wp-block-cover__image-background', 'src' => '/wp-content/uploads/hero-roastery.webp' ) ),
	'shop/'                               => array( 'w' => 22, 'lcp' => 6200, 'inp' => 420, 'cls' => 0.24, 'el' => array( 'tag' => 'img', 'cls' => 'attachment-woocommerce_thumbnail', 'src' => '/wp-content/uploads/ethiopia-yirgacheffe.jpg' ) ),
	'our-story/'                          => array( 'w' => 8,  'lcp' => 2100, 'inp' => 90,  'cls' => 0.02, 'el' => array( 'tag' => 'img', 'cls' => 'wp-image-42', 'src' => '/wp-content/uploads/founders.jpg' ) ),
	'wholesale/'                          => array( 'w' => 5,  'lcp' => 2700, 'inp' => 210, 'cls' => 0.08, 'el' => array( 'tag' => 'h1', 'cls' => 'wp-block-heading', 'id' => '' ) ),
	'contact/'                            => array( 'w' => 6,  'lcp' => 1500, 'inp' => 160, 'cls' => 0.01, 'el' => array( 'tag' => 'p', 'cls' => 'has-large-font-size' ) ),
	'how-we-source-single-origin-beans/'  => array( 'w' => 12, 'lcp' => 2300, 'inp' => 110, 'cls' => 0.06, 'el' => array( 'tag' => 'img', 'cls' => 'wp-post-image', 'src' => '/wp-content/uploads/farm-huila.jpg' ) ),
	'pour-over-vs-french-press/'          => array( 'w' => 10, 'lcp' => 3300, 'inp' => 140, 'cls' => 0.15, 'el' => array( 'tag' => 'img', 'cls' => 'wp-post-image', 'src' => '/wp-content/uploads/pour-over.jpg' ) ),
	'five-things-that-ruin-espresso/'     => array( 'w' => 7,  'lcp' => 2000, 'inp' => 100, 'cls' => 0.05, 'el' => array( 'tag' => 'img', 'cls' => 'wp-post-image', 'src' => '/wp-content/uploads/espresso-shot.jpg' ) ),
);

/**
 * Log-normal-ish sample around a median.
 *
 * @param float $median Median.
 * @param float $spread Shape (0.3–0.6 looks like real RUM).
 * @return float
 */
function rayetun_site_monitor_demo_sample( $median, $spread ) {
	$u1 = max( 1e-9, mt_rand() / mt_getrandmax() );
	$u2 = mt_rand() / mt_getrandmax();
	$z  = sqrt( -2 * log( $u1 ) ) * cos( 2 * M_PI * $u2 );
	return $median * exp( $z * $spread );
}

/**
 * Google rating string for a value.
 *
 * @param string $m Metric.
 * @param float  $v Value.
 * @return string
 */
function rayetun_site_monitor_demo_rating( $m, $v ) {
	$t = array( 'LCP' => array( 2500, 4000 ), 'INP' => array( 200, 500 ), 'CLS' => array( 0.1, 0.25 ), 'FCP' => array( 1800, 3000 ), 'TTFB' => array( 800, 1800 ) );
	if ( $v <= $t[ $m ][0] ) {
		return 'good';
	}
	return $v <= $t[ $m ][1] ? 'needs-improvement' : 'poor';
}

global $wpdb;
$rsm_table = $wpdb->prefix . 'rayetun_site_monitor_vitals';
$rsm_total = array_sum( wp_list_pluck( $rsm_pages, 'w' ) );
$rsm_rows  = array();
$rsm_now   = time();
mt_srand( 20261228 );

for ( $rsm_day = 29; $rsm_day >= 0; $rsm_day-- ) {
	$rsm_dow   = (int) wp_date( 'N', $rsm_now - $rsm_day * DAY_IN_SECONDS );
	$rsm_views = ( $rsm_dow >= 6 ? 34 : 46 ) + mt_rand( -6, 6 );
	// The site "shipped an image optimisation" 11 days ago: LCP improves after it.
	$rsm_boost = $rsm_day <= 11 ? 0.82 : 1.0;

	for ( $rsm_v = 0; $rsm_v < $rsm_views; $rsm_v++ ) {
		$rsm_pick = mt_rand( 1, $rsm_total );
		foreach ( $rsm_pages as $rsm_path => $rsm_p ) {
			$rsm_pick -= $rsm_p['w'];
			if ( $rsm_pick <= 0 ) {
				break;
			}
		}
		$rsm_r      = mt_rand( 1, 100 );
		$rsm_device = $rsm_r <= 62 ? 'mobile' : ( $rsm_r <= 68 ? 'tablet' : 'desktop' );
		$rsm_mult   = 'desktop' === $rsm_device ? 0.62 : ( 'tablet' === $rsm_device ? 0.85 : 1.0 );
		$rsm_nav    = mt_rand( 1, 100 ) <= 8 ? 'back-forward' : ( mt_rand( 1, 100 ) <= 5 ? 'reload' : 'navigate' );
		$rsm_when   = $rsm_now - $rsm_day * DAY_IN_SECONDS - mt_rand( 0, DAY_IN_SECONDS - 1 );
		if ( $rsm_when > $rsm_now ) {
			$rsm_when = $rsm_now - mt_rand( 60, 3600 );
		}
		$rsm_at  = wp_date( 'Y-m-d H:i:s', $rsm_when );
		$rsm_url = $rsm_home . $rsm_path;

		$rsm_ttfb = rayetun_site_monitor_demo_sample( 380 * $rsm_mult, 0.45 );
		$rsm_fcp  = $rsm_ttfb + rayetun_site_monitor_demo_sample( 900 * $rsm_mult * $rsm_boost, 0.35 );
		$rsm_lcp  = max( $rsm_fcp, rayetun_site_monitor_demo_sample( $rsm_p['lcp'] * 0.78 * $rsm_mult * $rsm_boost, 0.38 ) );
		$rsm_cls  = max( 0, rayetun_site_monitor_demo_sample( $rsm_p['cls'] * 0.7, 0.7 ) - 0.004 );
		$rsm_vals = array(
			'TTFB' => $rsm_ttfb,
			'FCP'  => $rsm_fcp,
			'LCP'  => $rsm_lcp,
			'CLS'  => $rsm_cls,
		);
		if ( mt_rand( 1, 100 ) <= 72 ) { // Only visits with an interaction report INP.
			$rsm_vals['INP'] = rayetun_site_monitor_demo_sample( $rsm_p['inp'] * 0.75 * ( 'desktop' === $rsm_device ? 0.55 : 1 ), 0.5 );
		}

		foreach ( $rsm_vals as $rsm_m => $rsm_val ) {
			$rsm_val    = 'CLS' === $rsm_m ? round( $rsm_val, 4 ) : round( $rsm_val, 1 );
			$rsm_rows[] = $wpdb->prepare(
				'(%s,%s,%f,%s,%s,%s,%s,%s)',
				$rsm_url,
				$rsm_m,
				$rsm_val,
				rayetun_site_monitor_demo_rating( $rsm_m, $rsm_val ),
				$rsm_nav,
				$rsm_device,
				'LCP' === $rsm_m ? wp_json_encode( $rsm_p['el'] ) : '',
				$rsm_at
			);
		}
	}
}

foreach ( array_chunk( $rsm_rows, 250 ) as $rsm_chunk ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- each row was prepared above.
	$wpdb->query( "INSERT INTO {$rsm_table} (page_url, metric_name, metric_value, rating, navigation_type, device_type, lcp_element, recorded_at) VALUES " . implode( ',', $rsm_chunk ) );
}

update_option( 'rayetun_site_monitor_demo_seeded', 1 );
wp_cache_flush();
