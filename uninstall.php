<?php
/**
 * Plugin uninstall handler.
 *
 * The root cause of the "critical error on deletion" was memory exhaustion.
 * wp_clear_scheduled_hook() called three times = three full cron array
 * deserialise → modify → serialise → DB-write cycles. On a 128 MB host with
 * Elementor already loaded, the third cycle exhausts available memory with an
 * E_ERROR that no try/catch or error handler can intercept.
 *
 * Fix: one $wpdb read → remove all three hooks in a single loop → one write.
 *
 * @package RayetunSiteMonitor
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Runs all uninstall cleanup inside a function so that every variable is
 * local-scoped and does not pollute the global namespace.
 * This satisfies WordPress.NamingConventions.PrefixAllGlobals.
 *
 * @return void
 */
function rayetun_site_monitor_run_uninstall() {
	global $wpdb;

	$suppress = $wpdb->suppress_errors( true );

	ob_start();

	try {

		// 1. Drop the vitals table.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'rayetun_site_monitor_vitals' ) );

		// 2. Remove plugin options.
		delete_option( 'rayetun_site_monitor_version' );
		delete_option( 'rayetun_site_monitor_settings' );

		// 3. Remove scheduled cron events in ONE read/modify/write cycle.
		//    Calling wp_clear_scheduled_hook() three times serialises and saves
		//    the full cron array three times — fatal on memory-constrained hosts.
		$our_hooks = array(
			'rayetun_site_monitor_cleanup_old_data',
			'rayetun_site_monitor_send_digest',
			'rayetun_site_monitor_check_alerts',
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$raw = $wpdb->get_var(
			$wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s LIMIT 1', $wpdb->options, 'cron' )
		);

		if ( ! empty( $raw ) ) {
			$cron     = maybe_unserialize( $raw );
			$modified = false;

			if ( is_array( $cron ) ) {
				foreach ( $cron as $timestamp => $events ) {
					foreach ( $our_hooks as $hook ) {
						if ( isset( $cron[ $timestamp ][ $hook ] ) ) {
							unset( $cron[ $timestamp ][ $hook ] );
							$modified = true;
						}
					}
					if ( isset( $cron[ $timestamp ] ) && empty( $cron[ $timestamp ] ) ) {
						unset( $cron[ $timestamp ] );
					}
				}
			}

			if ( $modified ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$wpdb->options,
					array( 'option_value' => maybe_serialize( $cron ) ),
					array( 'option_name' => 'cron' ),
					array( '%s' ),
					array( '%s' )
				);
			}
		}

	} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		// Cleanup failed silently — plugin deletion will still complete.
	}

	$wpdb->suppress_errors( $suppress );
	ob_end_clean();
}

rayetun_site_monitor_run_uninstall();
