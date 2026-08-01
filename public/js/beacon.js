/**
 * Rayetun Site Monitor — Native Beacon
 *
 * Collects LCP, CLS, INP, FCP, and TTFB using the browser's built-in
 * PerformanceObserver API. No external library required.
 *
 * Compatible with all modern browsers. Silently does nothing in older
 * browsers that lack PerformanceObserver support.
 *
 * @package RayetunSiteMonitor
 * @since   1.2.0
 */

/* global rayetunSiteMonitorConfig */
( function () {
	'use strict';

	var config = window.rayetunSiteMonitorConfig;
	if ( ! config || ! config.endpoint || typeof PerformanceObserver === 'undefined' ) {
		return;
	}

	/* ── Skip automation / headless browsers early ─────────────────── */
	if ( navigator.webdriver === true ) {
		return;
	}

	/* ── Skip URLs matching user-configured patterns ────────────────── */
	if ( config.skipPatterns && config.skipPatterns.length ) {
		try {
			var loc       = new URL( config.pageUrl );
			var pathQuery = loc.pathname + loc.search;
			for ( var i = 0; i < config.skipPatterns.length; i++ ) {
				var pat = String( config.skipPatterns[ i ] );
				var re  = new RegExp(
					'^' + pat.replace( /[.+^${}()|[\]\\]/g, '\\$&' )
					        .replace( /\*/g, '.*' )
					        .replace( /\?/g, '.' ) + '$',
					'i'
				);
				if ( re.test( pathQuery ) ) {
					return;
				}
			}
		} catch ( ex ) { /* noop */ }
	}

	/* ── Thresholds (Google's official values) ────────────────────── */
	var THRESHOLDS = {
		LCP:  { good: 2500,  poor: 4000  },
		CLS:  { good: 0.1,   poor: 0.25  },
		INP:  { good: 200,   poor: 500   },
		FCP:  { good: 1800,  poor: 3000  },
		TTFB: { good: 800,   poor: 1800  },
	};

	function getRating( metric, value ) {
		var t = THRESHOLDS[ metric ];
		if ( value <= t.good ) { return 'good'; }
		if ( value <= t.poor ) { return 'needs-improvement'; }
		return 'poor';
	}

	function getNavType() {
		var nav = ( performance.getEntriesByType( 'navigation' ) || [] )[ 0 ];
		return ( nav && nav.type ) ? nav.type : 'navigate';
	}

	/**
	 * Detects device type from screen width.
	 * Uses screen.width (physical resolution) rather than window.innerWidth
	 * so a desktop user with a narrow browser still registers as 'desktop'.
	 *
	 * @return {'mobile'|'tablet'|'desktop'}
	 */
	function getDeviceType() {
		var w = ( window.screen && window.screen.width ) ? window.screen.width : 1024;
		if ( w < 768 )  { return 'mobile'; }
		if ( w < 1024 ) { return 'tablet'; }
		return 'desktop';
	}

	/**
	 * Extracts a compact descriptor from a DOM element for LCP attribution.
	 * Serialised to JSON and stored alongside the LCP metric reading.
	 *
	 * @param {Element|null} el The LCP candidate element.
	 * @return {string} JSON string, empty string on failure or missing element.
	 */
	function getElementInfo( el ) {
		if ( ! el ) { return ''; }
		try {
			var info = {
				tag: el.tagName ? el.tagName.toLowerCase() : '',
				id:  el.id  || '',
				cls: el.className
					? el.className.toString().trim().split( /\s+/ ).slice( 0, 3 ).join( ' ' )
					: '',
			};
			if ( 'img' === info.tag || 'video' === info.tag ) {
				var src = el.getAttribute( 'src' ) || el.getAttribute( 'poster' ) || '';
				// Truncate long URLs; store only the pathname.
				try { src = new URL( src, location.href ).pathname.slice( 0, 120 ); } catch ( ex ) { /* noop */ }
				info.src = src;
				info.alt = el.getAttribute( 'alt' ) || '';
			}
			var json = JSON.stringify( info );
			return json.length <= 600 ? json : '';
		} catch ( ex ) { return ''; }
	}

	/**
	 * Sends a metric to the REST endpoint using sendBeacon (URL-encoded)
	 * with a fetch() keepalive fallback.
	 *
	 * @param {string} name    Metric key (LCP, CLS, …).
	 * @param {number} value   Raw metric value.
	 * @param {string} [extra] Optional extra field string (e.g. lcp_element=…).
	 */
	function send( name, value, extra ) {
		var body = [
			'_wpnonce='        + encodeURIComponent( config.nonce ),
			'metric_name='     + encodeURIComponent( name ),
			'metric_value='    + encodeURIComponent( value ),
			'rating='          + encodeURIComponent( getRating( name, value ) ),
			'page_url='        + encodeURIComponent( config.pageUrl ),
			'navigation_type=' + encodeURIComponent( getNavType() ),
			'device_type='     + encodeURIComponent( getDeviceType() ),
		];
		if ( extra ) { body.push( extra ); }
		body = body.join( '&' );

		var blob = new Blob( [ body ], { type: 'application/x-www-form-urlencoded' } );

		if ( navigator.sendBeacon && navigator.sendBeacon( config.endpoint, blob ) ) {
			return;
		}

		// Fetch fallback (can send nonce header).
		if ( typeof fetch !== 'undefined' ) {
			fetch( config.endpoint, {
				method:      'POST',
				headers:     {
					'Content-Type': 'application/x-www-form-urlencoded',
					'X-WP-Nonce':   config.nonce,
				},
				body:        body,
				keepalive:   true,
				credentials: 'same-origin',
			} ).catch( function () { /* analytics loss is acceptable */ } );
		}
	}

	/* ── TTFB ─────────────────────────────────────────────────────── */
	try {
		var navEntry = ( performance.getEntriesByType( 'navigation' ) || [] )[ 0 ];
		if ( navEntry && navEntry.responseStart > 0 ) {
			send( 'TTFB', navEntry.responseStart );
		}
	} catch ( e ) { /* unsupported */ }

	/* ── FCP ──────────────────────────────────────────────────────── */
	try {
		new PerformanceObserver( function ( list ) {
			list.getEntries().forEach( function ( entry ) {
				if ( entry.name === 'first-contentful-paint' ) {
					send( 'FCP', entry.startTime );
				}
			} );
		} ).observe( { type: 'paint', buffered: true } );
	} catch ( e ) { /* unsupported */ }

	/* ── LCP ──────────────────────────────────────────────────────── */
	try {
		var lcpValue   = 0;
		var lcpElem    = ''; // serialised element info for attribution
		var lcpObs     = new PerformanceObserver( function ( list ) {
			var entries = list.getEntries();
			// Latest entry is largest so far.
			var last = entries[ entries.length - 1 ];
			if ( last ) {
				lcpValue = last.startTime;
				lcpElem  = getElementInfo( last.element );
			}
		} );
		lcpObs.observe( { type: 'largest-contentful-paint', buffered: true } );

		// Report LCP on page hide (most accurate finalisation point).
		[ 'visibilitychange', 'pagehide' ].forEach( function ( evt ) {
			var reported = false;
			document.addEventListener( evt, function () {
				if ( reported ) { return; }
				reported  = true;
				if ( lcpValue > 0 ) {
					var extra = lcpElem ? 'lcp_element=' + encodeURIComponent( lcpElem ) : '';
					send( 'LCP', lcpValue, extra );
				}
				try { lcpObs.disconnect(); } catch ( ex ) { /* noop */ }
			}, { once: true, capture: true } );
		} );
	} catch ( e ) { /* unsupported */ }

	/* ── CLS ──────────────────────────────────────────────────────── */
	try {
		var clsValue = 0;
		new PerformanceObserver( function ( list ) {
			list.getEntries().forEach( function ( entry ) {
				// Ignore shifts after user interaction (sessionValue logic).
				if ( ! entry.hadRecentInput ) {
					clsValue += entry.value;
				}
			} );
		} ).observe( { type: 'layout-shift', buffered: true } );

		[ 'visibilitychange', 'pagehide' ].forEach( function ( evt ) {
			var reported = false;
			document.addEventListener( evt, function () {
				if ( reported ) { return; }
				reported = true;
				send( 'CLS', clsValue );
			}, { once: true, capture: true } );
		} );
	} catch ( e ) { /* unsupported */ }

	/* ── INP ──────────────────────────────────────────────────────── */
	try {
		var inpValues = [];
		new PerformanceObserver( function ( list ) {
			list.getEntries().forEach( function ( entry ) {
				if ( entry.duration > 40 ) {
					inpValues.push( entry.duration );
				}
			} );
		} ).observe( { type: 'event', buffered: true, durationThreshold: 40 } );

		[ 'visibilitychange', 'pagehide' ].forEach( function ( evt ) {
			var reported = false;
			document.addEventListener( evt, function () {
				if ( reported || ! inpValues.length ) { return; }
				reported = true;
				// INP = 98th-percentile of all interaction durations.
				inpValues.sort( function ( a, b ) { return a - b; } );
				var idx = Math.min(
					Math.ceil( inpValues.length * 0.98 ) - 1,
					inpValues.length - 1
				);
				send( 'INP', inpValues[ idx ] );
			}, { once: true, capture: true } );
		} );
	} catch ( e ) { /* unsupported */ }

}() );
