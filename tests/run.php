<?php
/**
 * Dependency-free unit tests for the plugin's pure functions.
 *
 *   php tests/run.php
 *
 * No WordPress or database needed: the few WP functions the code under test
 * touches are stubbed below. Not shipped (/tests is export-ignored).
 *
 * @package RayetunSiteMonitor
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'RAYETUN_SITE_MONITOR_TABLE', 'rayetun_site_monitor_vitals' );

function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function get_option( $k, $d = false ) { return $d; }

require __DIR__ . '/../includes/class-stats.php';
require __DIR__ . '/../includes/class-settings.php';

use RayetunSiteMonitor\Stats;
use RayetunSiteMonitor\Settings;

$fails = 0;
$count = 0;
function check( $name, $actual, $expected ) {
	global $fails, $count;
	$count++;
	if ( $actual === $expected ) {
		echo "  ok   {$name}\n";
		return;
	}
	$fails++;
	echo "  FAIL {$name}: expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . "\n";
}

echo "Stats::p75_from_histogram\n";
// 4 samples in buckets 1..4 (width 50): ceil(4*.75)=3rd sample -> bucket 3 -> 150.
check( 'four equal buckets', Stats::p75_from_histogram( array( 1 => 1, 2 => 1, 3 => 1, 4 => 1 ), 50.0 ), 150.0 );
check( 'unsorted input', Stats::p75_from_histogram( array( 4 => 1, 1 => 1, 3 => 1, 2 => 1 ), 50.0 ), 150.0 );
check( 'single bucket', Stats::p75_from_histogram( array( 7 => 10 ), 8.0 ), 56.0 );
check( 'skewed mass', Stats::p75_from_histogram( array( 10 => 70, 80 => 30 ), 50.0 ), 4000.0 );
check( 'exactly 75% boundary', Stats::p75_from_histogram( array( 10 => 75, 80 => 25 ), 50.0 ), 500.0 );
check( 'CLS rounding', Stats::p75_from_histogram( array( 21 => 3, 40 => 1 ), 0.005, 3 ), 0.105 );
check( 'empty histogram', Stats::p75_from_histogram( array(), 50.0 ), 0.0 );

// Histogram P75 must stay within one bucket of the exact P75.
mt_srand( 42 );
$vals = array();
for ( $i = 0; $i < 5000; $i++ ) { $vals[] = exp( 7.6 + ( mt_rand() / mt_getrandmax() - 0.5 ) * 1.6 ); }
sort( $vals );
$exact = $vals[ (int) ceil( count( $vals ) * 0.75 ) - 1 ];
$hist  = array();
foreach ( $vals as $v ) { $b = (int) round( $v / 50 ); $hist[ $b ] = ( $hist[ $b ] ?? 0 ) + 1; }
check( 'within one bucket of exact P75', abs( Stats::p75_from_histogram( $hist, 50.0 ) - $exact ) <= 50.0, true );

echo "Stats::rating / device\n";
check( 'LCP good at threshold', Stats::rating( 'LCP', 2500 ), 'good' );
check( 'LCP ni', Stats::rating( 'LCP', 2501 ), 'ni' );
check( 'LCP poor', Stats::rating( 'LCP', 4001 ), 'poor' );
check( 'CLS good', Stats::rating( 'CLS', 0.1 ), 'good' );
check( 'INP poor', Stats::rating( 'INP', 600 ), 'poor' );
check( 'device whitelist', Stats::device( 'mobile' ), 'mobile' );
check( 'device fallback', Stats::device( "desktop'; DROP" ), 'all' );

echo "Settings::url_matches_patterns\n";
$p = array( '/checkout/*', '/cart', '*?preview=true', '/p?ge/' );
check( 'wildcard path', Settings::url_matches_patterns( 'https://x.test/checkout/step-2/', $p ), true );
check( 'exact path', Settings::url_matches_patterns( 'https://x.test/cart', $p ), true );
check( 'exact path is anchored', Settings::url_matches_patterns( 'https://x.test/cart/items', $p ), false );
check( 'query match', Settings::url_matches_patterns( 'https://x.test/blog/?preview=true', $p ), true );
check( 'single-char wildcard', Settings::url_matches_patterns( 'https://x.test/page/', $p ), true );
check( 'case-insensitive', Settings::url_matches_patterns( 'https://x.test/CHECKOUT/a', $p ), true );
check( 'no match', Settings::url_matches_patterns( 'https://x.test/shop/', $p ), false );
check( 'no patterns', Settings::url_matches_patterns( 'https://x.test/cart', array() ), false );
check( 'regex chars are literal', Settings::url_matches_patterns( 'https://x.test/a.b', array( '/a.b' ) ) && ! Settings::url_matches_patterns( 'https://x.test/axb', array( '/a.b' ) ), true );

echo "Settings::is_bot_ua\n";
check( 'Googlebot', Settings::is_bot_ua( 'Mozilla/5.0 (compatible; Googlebot/2.1)' ), true );
check( 'Lighthouse', Settings::is_bot_ua( 'Mozilla/5.0 Chrome-Lighthouse' ), true );
check( 'HeadlessChrome', Settings::is_bot_ua( 'Mozilla/5.0 HeadlessChrome/120.0' ), true );
check( 'real Chrome', Settings::is_bot_ua( 'Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 Chrome/131.0 Safari/537.36' ), false );
check( 'empty UA', Settings::is_bot_ua( '' ), false );

echo "\n{$count} checks, {$fails} failed\n";
exit( $fails ? 1 : 0 );
