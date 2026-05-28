<?php
/**
 * Plugin settings: registration, sanitization, and typed getters.
 *
 * @package RayetunSiteMonitor
 */

namespace RayetunSiteMonitor;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Class Settings
 *
 * Single option key `rayetun_site_monitor_settings` stores all plugin configuration.
 * Provides typed getters and a single save method with full sanitization.
 */
class Settings {

	/** @var string Option key used to persist all settings. */
	public const OPTION_KEY = 'rayetun_site_monitor_settings';

	/**
	 * Default values for every setting.
	 * Defined as a method (not class const) to ensure PHP < 7.4 compatibility
	 * and to prevent issues with typed static properties.
	 *
	 * @return array<string,mixed>
	 */
	private static function defaults() {
		return array(
			'digest_enabled'   => false,
			'digest_frequency' => 'weekly',
			'digest_email'     => '',
			'alerts_enabled'   => false,
			'alert_email'      => '',
			'alert_lcp'        => 4000,
			'alert_cls'        => 0.25,
			'alert_inp'        => 500,
			'alert_fcp'        => 3000,
			'alert_ttfb'       => 1800,
			'webhook_enabled'  => false,
			'webhook_url'      => '',
			'psi_api_key'      => '',
		);
	}

	/**
	 * In-memory settings cache.
	 * Not typed — works across all PHP versions the plugin supports.
	 *
	 * @var array<string,mixed>
	 */
	private static $cache = array();

	/**
	 * Returns all settings merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all() {
		if ( empty( self::$cache ) ) {
			$stored      = get_option( self::OPTION_KEY, array() );
			self::$cache = array_merge(
				self::defaults(),
				is_array( $stored ) ? $stored : array()
			);
		}
		return self::$cache;
	}

	/**
	 * Returns a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback if key missing.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all      = self::all();
		$defaults = self::defaults();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		if ( null !== $default ) {
			return $default;
		}
		return isset( $defaults[ $key ] ) ? $defaults[ $key ] : null;
	}

	/**
	 * Returns the digest recipient email, falling back to the admin email.
	 *
	 * @return string
	 */
	public static function digest_email() {
		$e = (string) self::get( 'digest_email' );
		return is_email( $e ) ? $e : (string) get_option( 'admin_email' );
	}

	/**
	 * Returns the alert recipient email, falling back to the admin email.
	 *
	 * @return string
	 */
	public static function alert_email() {
		$e = (string) self::get( 'alert_email' );
		return is_email( $e ) ? $e : (string) get_option( 'admin_email' );
	}

	/**
	 * Sanitizes and persists settings. Busts the cache.
	 *
	 * @param array<string,mixed> $raw Raw POST input.
	 * @return bool True on success.
	 */
	public static function save( $raw ) {
		if ( ! is_array( $raw ) ) {
			return false;
		}
		$clean       = self::sanitize( $raw );
		self::$cache = array();
		return (bool) update_option( self::OPTION_KEY, $clean, false );
	}

	/**
	 * Sanitizes raw settings input.
	 *
	 * @param array<string,mixed> $raw Input.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $raw ) {
		$freq_raw = isset( $raw['digest_frequency'] ) ? $raw['digest_frequency'] : 'weekly';
		$freq     = in_array( $freq_raw, array( 'daily', 'weekly' ), true ) ? $freq_raw : 'weekly';

		return array(
			'digest_enabled'   => ! empty( $raw['digest_enabled'] ),
			'digest_frequency' => $freq,
			'digest_email'     => sanitize_email( isset( $raw['digest_email'] ) ? $raw['digest_email'] : '' ),
			'alerts_enabled'   => ! empty( $raw['alerts_enabled'] ),
			'alert_email'      => sanitize_email( isset( $raw['alert_email'] ) ? $raw['alert_email'] : '' ),
			'alert_lcp'        => max( 0.0, (float) ( isset( $raw['alert_lcp'] )  ? $raw['alert_lcp']  : 4000 ) ),
			'alert_cls'        => max( 0.0, (float) ( isset( $raw['alert_cls'] )  ? $raw['alert_cls']  : 0.25 ) ),
			'alert_inp'        => max( 0.0, (float) ( isset( $raw['alert_inp'] )  ? $raw['alert_inp']  : 500  ) ),
			'alert_fcp'        => max( 0.0, (float) ( isset( $raw['alert_fcp'] )  ? $raw['alert_fcp']  : 3000 ) ),
			'alert_ttfb'       => max( 0.0, (float) ( isset( $raw['alert_ttfb'] ) ? $raw['alert_ttfb'] : 1800 ) ),
			'webhook_enabled'  => ! empty( $raw['webhook_enabled'] ),
			'webhook_url'      => esc_url_raw( isset( $raw['webhook_url'] ) ? $raw['webhook_url'] : '' ),
			'psi_api_key'      => sanitize_text_field( isset( $raw['psi_api_key'] ) ? $raw['psi_api_key'] : '' ),
		);
	}

	/**
	 * Returns per-metric alert thresholds.
	 *
	 * @return array<string,float>
	 */
	public static function alert_thresholds() {
		return array(
			'LCP'  => (float) self::get( 'alert_lcp' ),
			'CLS'  => (float) self::get( 'alert_cls' ),
			'INP'  => (float) self::get( 'alert_inp' ),
			'FCP'  => (float) self::get( 'alert_fcp' ),
			'TTFB' => (float) self::get( 'alert_ttfb' ),
		);
	}
}
