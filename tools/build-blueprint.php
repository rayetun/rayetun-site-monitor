<?php
/**
 * Builds .wordpress-org/blueprints/blueprint.json for the WordPress.org
 * "Live Preview" button.
 *
 *   php tools/build-blueprint.php            → WordPress.org release (default)
 *   php tools/build-blueprint.php --local=<zip-url> --out=<file>
 *                                            → same blueprint, plugin from a zip (local testing)
 *
 * The seed is embedded with php_strip_whitespace(). WordPress.org silently
 * drops a blueprint over 100 KB, so this script refuses to write one.
 *
 * @package RayetunSiteMonitor
 */

$opts = getopt( '', array( 'local::', 'out::' ) );
$root = dirname( __DIR__ );
$out  = $opts['out'] ?? $root . '/.wordpress-org/blueprints/blueprint.json';
$seed = php_strip_whitespace( __DIR__ . '/demo-setup/seed.php' );

$plugin = empty( $opts['local'] )
	? array( 'resource' => 'wordpress.org/plugins', 'slug' => 'rayetun-site-monitor' )
	: array( 'resource' => 'url', 'url' => $opts['local'] );

$blueprint = array(
	'$schema'           => 'https://playground.wordpress.net/blueprint-schema.json',
	'landingPage'       => '/wp-admin/admin.php?page=rayetun-site-monitor',
	'preferredVersions' => array( 'php' => '8.2', 'wp' => 'latest' ),
	'meta'              => array(
		'title'       => 'Rayetun Site Monitor demo',
		'description' => 'Real-user Core Web Vitals dashboard with 30 days of sample data.',
		'author'      => 'rayetun',
	),
	'steps'             => array(
		array( 'step' => 'login', 'username' => 'admin' ),
		array( 'step' => 'installPlugin', 'pluginData' => $plugin, 'options' => array( 'activate' => true ) ),
		array( 'step' => 'runPHP', 'code' => $seed ),
	),
);

$json = json_encode( $blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
if ( strlen( $json ) >= 102400 ) {
	fwrite( STDERR, 'Blueprint is ' . strlen( $json ) . " bytes; WordPress.org drops blueprints over 102400. Not written.\n" );
	exit( 1 );
}
if ( ! is_dir( dirname( $out ) ) ) {
	mkdir( dirname( $out ), 0777, true );
}
file_put_contents( $out, $json );
echo 'Wrote ' . $out . ' (' . strlen( $json ) . " bytes)\n";
