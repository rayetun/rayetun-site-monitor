/**
 * Rayetun Site Monitor — Dashboard Script v1.2
 *
 * Uses CWVSparkline (bundled, no CDN) for charts.
 * Uses .show()/.hide() to avoid WordPress admin [hidden] CSS conflicts.
 *
 * @package RayetunSiteMonitor
 */
/* global rayetunSiteMonitorAdmin, CWVSparkline */
( function ( $, cfg ) {
	'use strict';

	// ── Helpers ──────────────────────────────────────────────────────────────

	function fmt( metric, value ) {
		if ( metric === 'CLS' ) { return parseFloat( value ).toFixed( 3 ); }
		var ms = Math.round( value );
		return ms >= 1000 ? ( ms / 1000 ).toFixed( 2 ) + 's' : ms + 'ms';
	}

	function getRating( metric, value ) {
		var t = cfg.thresholds[ metric ];
		if ( ! t ) { return 'poor'; }
		if ( value <= t.good ) { return 'good'; }
		if ( value <= t.poor ) { return 'ni'; }
		return 'poor';
	}

	function ratingLabel( r ) {
		return { good: 'Good', ni: 'Needs work', poor: 'Poor' }[ r ] || r;
	}

	function notice( type, msg ) {
		$( '#cwv-notice' )
			.removeClass( 'notice-success notice-error' )
			.addClass( 'notice notice-' + ( type === 'success' ? 'success' : 'error' ) )
			.text( msg ).show();
		setTimeout( function () { $( '#cwv-notice' ).hide(); }, 5000 );
	}

	// ── State ────────────────────────────────────────────────────────────────

	var cwvDevice = 'all'; // current device filter

	function days() { return parseInt( $( '#cwv-range' ).val(), 10 ) || 30; }

	// ── Tab Switching ─────────────────────────────────────────────────────────

	$( '.cwv-tab' ).on( 'click', function () {
		var tab = $( this ).data( 'tab' );
		$( '.cwv-tab' ).removeClass( 'is-active' );
		$( this ).addClass( 'is-active' );
		$( '.cwv-tab-content' ).hide();
		$( '#cwv-tab-' + tab ).show();
		if ( tab === 'overview' ) { loadOverview(); }
		if ( tab === 'pages' )    { loadPages(); }
	} );

	// ── Overview ──────────────────────────────────────────────────────────────

	function loadOverview() {
		$( '#cwv-loading' ).show();
		$( '#cwv-cards, #cwv-empty' ).hide();

		$.post( cfg.ajaxUrl, { action: 'rayetun_site_monitor_get_overview', nonce: cfg.nonce, days: days(), device: cwvDevice } )
			.done( function ( res ) {
				$( '#cwv-loading' ).hide();
				if ( ! res.success || ! res.data.summary || ! res.data.summary.length ) {
					$( '#cwv-empty' ).show();
					return;
				}
				renderCards( res.data.summary, res.data.trend );
				renderSlowest( res.data.slowest );
				$( '#cwv-cards' ).show();
			} )
			.fail( function () {
				$( '#cwv-loading' ).hide();
				$( '#cwv-empty' ).show();
				notice( 'error', 'Request failed. Check your browser console.' );
			} );
	}

	function renderCards( summary, trend ) {
		var byMetric = {};
		var trendByM = {};
		summary.forEach( function ( r ) { byMetric[ r.metric_name ] = r; } );
		( trend || [] ).forEach( function ( r ) {
			if ( ! trendByM[ r.metric_name ] ) { trendByM[ r.metric_name ] = []; }
			trendByM[ r.metric_name ].push( r );
		} );

		$( '.cwv-card' ).each( function () {
			var $card  = $( this );
			var metric = $card.data( 'metric' );
			var row    = byMetric[ metric ];
			if ( ! row ) { return; }

			var avg   = parseFloat( row.metric_value );
			var r     = getRating( metric, avg );
			var total = ( +row.good_count ) + ( +row.ni_count ) + ( +row.poor_count );
			var gPct  = total ? Math.round( row.good_count / total * 100 ) : 0;
			var nPct  = total ? Math.round( row.ni_count   / total * 100 ) : 0;
			var pPct  = total ? 100 - gPct - nPct : 0;

			$card.find( '.cwv-metric-value' ).text( fmt( metric, avg ) ).removeClass( 'good ni poor' ).addClass( r );
			$card.find( '.cwv-rating-pill'  ).text( ratingLabel( r ) ).removeClass( 'good ni poor' ).addClass( r );

			$card.find( '.cwv-dist-good' ).css( 'width', gPct + '%' );
			$card.find( '.cwv-dist-ni'   ).css( 'width', nPct + '%' );
			$card.find( '.cwv-dist-poor' ).css( 'width', pPct + '%' );
			$card.find( '.cwv-pct-good'  ).text( gPct + '%' );
			$card.find( '.cwv-pct-ni'    ).text( nPct + '%' );
			$card.find( '.cwv-pct-poor'  ).text( pPct + '%' );
			$card.find( '.cwv-samples'   ).text( parseInt( row.sample_count ).toLocaleString() + ' samples' );

			drawSparkline( $card.find( '.cwv-sparkline' )[ 0 ], metric, trendByM[ metric ] || [] );
		} );
	}

	function drawSparkline( canvas, metric, rows ) {
		if ( ! canvas || ! rows.length || typeof CWVSparkline === 'undefined' ) { return; }
		var values = rows.map( function ( r ) { return parseFloat( r.avg_value ); } );
		var last   = values[ values.length - 1 ];
		var t      = cfg.thresholds[ metric ];
		var colour = last <= t.good ? '#10b981' : last <= t.poor ? '#f59e0b' : '#ef4444';
		CWVSparkline.draw( canvas, values, colour );
	}

	function renderSlowest( rows ) {
		var $tbody = $( '#cwv-slowest-body' ).empty();
		if ( ! rows || ! rows.length ) { $( '#cwv-slowest-panel' ).hide(); return; }
		$( '#cwv-slowest-panel' ).show();

		rows.forEach( function ( row ) {
			var avg    = parseFloat( row.avg_lcp );
			var r      = getRating( 'LCP', avg );
			var labels = { good: 'Good', ni: 'Needs work', poor: 'Poor' };
			var elem   = renderElementBadge( row.lcp_element || '' );
			var $tr    = $( '<tr>' ).attr( 'data-url', row.page_url ).append(
				$( '<td class="cwv-url-cell">' ).append(
					$( '<a>' ).attr( { href: row.page_url, target: '_blank', rel: 'noopener noreferrer' } ).text( row.page_url )
				),
				$( '<td>' ).text( fmt( 'LCP', avg ) ),
				$( '<td class="cwv-elem-cell">' ).html( elem ),
				$( '<td>' ).append( $( '<span class="cwv-score-chip ' + r + '">' ).text( labels[ r ] ) ),
				$( '<td>' ).text( parseInt( row.samples ).toLocaleString() ),
				$( '<td>' ).append(
					$( '<button class="button button-small cwv-psi-run">' )
						.text( 'PSI ↗' )
						.attr( 'title', 'Run PageSpeed Insights lab test' )
				)
			);
			$tbody.append( $tr );
		} );
	}

	/**
	 * Parses the lcp_element JSON string and returns a small HTML badge.
	 *
	 * @param {string} raw JSON from the DB (may be empty or malformed).
	 * @return {string} Safe HTML string.
	 */
	function renderElementBadge( raw ) {
		if ( ! raw ) { return '<span class="cwv-elem-na">—</span>'; }
		try {
			var el  = JSON.parse( raw );
			var tag = el.tag || '?';
			var tip = tag;
			if ( el.id )  { tip += '#' + el.id; }
			if ( el.cls ) { tip += '.' + el.cls.replace( /\s+/g, '.' ); }
			if ( el.src ) { tip += ' · ' + el.src; }
			var icon = 'img' === tag || 'video' === tag ? '🖼' : '📄';
			return '<span class="cwv-elem-badge" title="' + $( '<div>' ).text( tip ).html() + '">' +
				icon + ' <code>&lt;' + $( '<div>' ).text( tag ).html() + '&gt;</code></span>';
		} catch ( ex ) {
			return '<span class="cwv-elem-na">—</span>';
		}
	}

	// ── PSI Panel ─────────────────────────────────────────────────────────────

	$( '#cwv-slowest-body' ).on( 'click', '.cwv-psi-run', function () {
		var $btn   = $( this );
		var $row   = $btn.closest( 'tr' );
		var url    = $row.data( 'url' );
		var $panel = $row.next( '.cwv-psi-panel-row' );

		// Toggle if already open.
		if ( $panel.length ) { $panel.toggle(); return; }

		$btn.text( '⏳' ).prop( 'disabled', true );

		$.post( cfg.ajaxUrl, { action: 'rayetun_site_monitor_fetch_psi', nonce: cfg.nonce, page_url: url, strategy: 'mobile' } )
			.done( function ( res ) {
				if ( ! res.success ) {
					notice( 'error', res.data ? res.data.message : 'PSI fetch failed.' );
					$btn.text( 'PSI ↗' );
					return;
				}
				var html = buildPsiHtml( res.data, url );
				$row.after( '<tr class="cwv-psi-panel-row"><td colspan="6">' + html + '</td></tr>' );
				$btn.text( 'PSI ↑' );
			} )
			.fail( function () { notice( 'error', 'PSI request failed.' ); $btn.text( 'PSI ↗' ); } )
			.always( function () { $btn.prop( 'disabled', false ); } );
	} );

	function buildPsiHtml( d, url ) {
		var scoreClass = d.score >= 90 ? 'good' : d.score >= 50 ? 'ni' : 'poor';
		var labRows = Object.entries( d.lab ).map( function ( kv ) {
			return kv[1] ? '<tr><td><strong>' + kv[0] + '</strong></td><td>' + kv[1] + '</td></tr>' : '';
		} ).join( '' );
		var oppRows = ( d.opportunities || [] ).map( function ( o ) {
			var cls = o.score >= 0.9 ? 'good' : o.score >= 0.5 ? 'ni' : 'poor';
			return '<li class="cwv-opp-item cwv-opp-' + cls + '">' + o.title + ( o.display ? ' — <em>' + o.display + '</em>' : '' ) + '</li>';
		} ).join( '' );

		return '<div class="cwv-psi-panel">' +
			'<div class="cwv-psi-header">' +
				'<div class="cwv-psi-score cwv-psi-score-' + scoreClass + '">' + ( d.score !== null ? d.score : '—' ) + '</div>' +
				'<div class="cwv-psi-meta">' +
					'<strong>PageSpeed Insights — Mobile</strong>' +
					'<span class="cwv-psi-url">' + url.replace( /https?:\/\//, '' ).slice( 0, 60 ) + '</span>' +
					( d.field_lcp_p75 ? '<span class="cwv-psi-field">Field LCP P75: ' + Math.round( d.field_lcp_p75 / 100 ) / 10 + 's</span>' : '' ) +
				'</div>' +
				'<a href="https://pagespeed.web.dev/report?url=' + encodeURIComponent( url ) + '" target="_blank" rel="noopener noreferrer" class="button button-small">Open full report ↗</a>' +
			'</div>' +
			'<div class="cwv-psi-body">' +
				'<div class="cwv-psi-lab"><table class="cwv-psi-metrics">' + labRows + '</table></div>' +
				( oppRows ? '<div class="cwv-psi-opps"><p><strong>Opportunities</strong></p><ul class="cwv-opp-list">' + oppRows + '</ul></div>' : '' ) +
			'</div>' +
		'</div>';
	}

	// ── Pages Tab ─────────────────────────────────────────────────────────────

	function loadPages() {
		$( '#cwv-pages-loading' ).show();
		$( '#cwv-pages-data, #cwv-pages-empty' ).hide();

		$.post( cfg.ajaxUrl, { action: 'rayetun_site_monitor_get_pages', nonce: cfg.nonce, days: days(), device: cwvDevice } )
			.done( function ( res ) {
				$( '#cwv-pages-loading' ).hide();
				if ( ! res.success || ! res.data.pages || ! res.data.pages.length ) {
					$( '#cwv-pages-empty' ).show();
					return;
				}
				renderPages( res.data.pages );
				$( '#cwv-pages-data' ).show();
			} )
			.fail( function () {
				$( '#cwv-pages-loading' ).hide();
				$( '#cwv-pages-empty' ).show();
				notice( 'error', 'Failed to load page data.' );
			} );
	}

	function renderPages( pages ) {
		var $tbody  = $( '#cwv-pages-body' ).empty();
		var metrics = [ 'LCP', 'CLS', 'INP', 'FCP', 'TTFB' ];
		var labels  = { good: 'Good', ni: 'Fair', poor: 'Poor' };

		pages.forEach( function ( page ) {
			var $tr = $( '<tr>' );
			$tr.append( $( '<td class="cwv-url-cell">' ).append(
				$( '<a>' ).attr( { href: page.url, target: '_blank', rel: 'noopener noreferrer' } ).text( page.url )
			) );

			var maxSamples = 0;
			metrics.forEach( function ( m ) {
				var d = page.metrics[ m ];
				if ( ! d ) { $tr.append( $( '<td>' ).append( $( '<span class="cwv-score-chip na">' ).text( '—' ) ) ); return; }
				var r  = getRating( m, parseFloat( d.metric_value ) );
				if ( d.sample_count > maxSamples ) { maxSamples = d.sample_count; }
				$tr.append( $( '<td>' ).append( $( '<span class="cwv-score-chip ' + r + '">' ).text( fmt( m, d.metric_value ) ) ) );
			} );

			var s = page.metrics.LCP ? page.metrics.LCP.sample_count : maxSamples;
			$tr.append( $( '<td>' ).text( parseInt( s || 0 ).toLocaleString() ) );
			$tbody.append( $tr );
		} );
	}

	// ── Device Filter ─────────────────────────────────────────────────────────

	$( '.cwv-device-filter' ).on( 'click', '.cwv-device-btn', function () {
		$( '.cwv-device-btn' ).removeClass( 'is-active' );
		$( this ).addClass( 'is-active' );
		cwvDevice = $( this ).data( 'device' );
		$( '.cwv-tab.is-active' ).data( 'tab' ) === 'pages' ? loadPages() : loadOverview();
	} );

	// ── CSV Export ────────────────────────────────────────────────────────────

	$( '#cwv-export' ).on( 'click', function () {
		var params = $.param( {
			action:  'rayetun_site_monitor_export_csv',
			nonce:   cfg.exportNonce,
			days:    days(),
			device:  cwvDevice,
		} );
		window.location.href = cfg.ajaxUrl + '?' + params;
	} );

	// ── Controls ──────────────────────────────────────────────────────────────

	$( '#cwv-refresh' ).on( 'click', function () {
		$( '.cwv-tab.is-active' ).data( 'tab' ) === 'pages' ? loadPages() : loadOverview();
	} );

	$( '#cwv-range' ).on( 'change', function () {
		$( '.cwv-tab.is-active' ).data( 'tab' ) === 'pages' ? loadPages() : loadOverview();
	} );

	$( '#cwv-clear' ).on( 'click', function () {
		if ( ! window.confirm( cfg.i18n.confirmClear ) ) { return; } // eslint-disable-line no-alert
		$.post( cfg.ajaxUrl, { action: 'rayetun_site_monitor_clear_data', nonce: cfg.nonce } )
			.done( function ( res ) {
				if ( res.success ) { notice( 'success', cfg.i18n.clearOk ); loadOverview(); }
				else { notice( 'error', res.data ? res.data.message : 'Error.' ); }
			} );
	} );

	// Boot.
	$( function () { loadOverview(); } );

}( jQuery, rayetunSiteMonitorAdmin ) );
