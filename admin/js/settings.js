/**
 * Rayetun Site Monitor — Settings page behaviour (test webhook button).
 *
 * Globals: rayetunSiteMonitorSettings (wp_localize_script).
 *
 * @package RayetunSiteMonitor
 */
( function () {
	'use strict';

	var cfg = window.rayetunSiteMonitorSettings;
	var btn = document.getElementById( 'cwv-test-webhook-btn' );
	if ( ! cfg || ! btn ) { return; }

	var out = document.getElementById( 'cwv-test-webhook-result' );

	function say( msg, state ) {
		out.textContent = msg;
		out.className = 'cwv-test-result' + ( state ? ' is-' + state : '' );
	}

	btn.addEventListener( 'click', function () {
		btn.disabled = true;
		say( cfg.i18n.sending, '' );

		var body = new URLSearchParams();
		body.append( 'action', 'rayetun_site_monitor_test_webhook' );
		body.append( 'nonce', cfg.webhookNonce );

		fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) {
				var ok  = !! ( j && j.success );
				var msg = ( j && j.data && j.data.message ) ? j.data.message : ( ok ? cfg.i18n.ok : cfg.i18n.failed );
				say( ( ok ? '✓ ' : '⚠ ' ) + msg, ok ? 'ok' : 'err' );
			} )
			.catch( function () { say( cfg.i18n.requestFailed, 'err' ); } )
			.then( function () { btn.disabled = false; } );
	} );
}() );
