/**
 * Rayetun Site Monitor — SaaS dashboard controller.
 *
 * Vanilla JS, no dependencies. Every value is written with textContent or
 * setAttribute — no HTML string concatenation of server data.
 *
 * Globals: rayetunSiteMonitorAdmin (wp_localize_script).
 *
 * @package RayetunSiteMonitor
 */
( function () {
	'use strict';

	var cfg = window.rayetunSiteMonitorAdmin;
	if ( ! cfg || ! document.getElementById( 'rsm-app' ) ) { return; }

	var T       = cfg.i18n;
	var SVGNS   = 'http://www.w3.org/2000/svg';
	var METRICS = [ 'LCP', 'INP', 'CLS', 'FCP', 'TTFB' ];
	var state   = { days: 30, device: 'all', tab: 'overview', chartMetric: 'LCP', chartMode: 'trend', compare: false, dark: false, data: null, pages: null, sort: { key: 'LCP', asc: false } };

	// ── Saved view (filters, tab, chart, sort, theme) — per browser ────────
	var VIEW_KEY  = 'rayetunSiteMonitorView';
	var VIEW_KEYS = [ 'days', 'device', 'tab', 'chartMetric', 'chartMode', 'compare', 'dark', 'sort' ];

	function loadView() {
		try {
			var v = JSON.parse( window.localStorage.getItem( VIEW_KEY ) || '{}' );
			VIEW_KEYS.forEach( function ( k ) { if ( undefined !== v[ k ] ) { state[ k ] = v[ k ]; } } );
		} catch ( e ) { /* storage blocked or corrupt: keep defaults */ }
		if ( [ 1, 7, 14, 30 ].indexOf( state.days ) < 0 ) { state.days = 30; }
		if ( [ 'all', 'mobile', 'desktop' ].indexOf( state.device ) < 0 ) { state.device = 'all'; }
		if ( [ 'overview', 'pages' ].indexOf( state.tab ) < 0 ) { state.tab = 'overview'; }
		if ( [ 'LCP', 'INP', 'CLS', 'FCP', 'TTFB' ].indexOf( state.chartMetric ) < 0 ) { state.chartMetric = 'LCP'; }
		if ( [ 'trend', 'dist' ].indexOf( state.chartMode ) < 0 ) { state.chartMode = 'trend'; }
		if ( ! state.sort || 'string' !== typeof state.sort.key ) { state.sort = { key: 'LCP', asc: false }; }
	}

	function saveView() {
		var v = {};
		VIEW_KEYS.forEach( function ( k ) { v[ k ] = state[ k ]; } );
		try { window.localStorage.setItem( VIEW_KEY, JSON.stringify( v ) ); } catch ( e ) { /* ignore */ }
	}

	function syncControls() {
		document.querySelectorAll( '.rsm-seg' ).forEach( function ( seg ) {
			var key = seg.getAttribute( 'data-filter' );
			seg.querySelectorAll( 'button' ).forEach( function ( b ) {
				b.classList.toggle( 'is-active', String( state[ key ] ) === b.getAttribute( 'data-value' ) );
			} );
		} );
		document.querySelectorAll( '#rsm-chart-mode button' ).forEach( function ( b ) {
			b.classList.toggle( 'is-active', b.getAttribute( 'data-mode' ) === state.chartMode );
		} );
		$( 'rsm-compare' ).checked = !! state.compare;
		$( 'rsm-compare-wrap' ).hidden = 'dist' === state.chartMode;
		applyTheme();
	}

	function applyTheme() {
		$( 'rsm-app' ).classList.toggle( 'is-dark', !! state.dark );
		document.body.classList.toggle( 'rsm-dark-body', !! state.dark );
		$( 'rsm-theme' ).setAttribute( 'aria-pressed', state.dark ? 'true' : 'false' );
	}

	// ── Helpers ─────────────────────────────────────────────────────────────

	function $( id ) { return document.getElementById( id ); }

	function h( tag, attrs, kids ) {
		var el = document.createElement( tag );
		if ( attrs ) {
			Object.keys( attrs ).forEach( function ( k ) {
				if ( 'text' === k ) { el.textContent = attrs[ k ]; }
				else if ( 'class' === k ) { el.className = attrs[ k ]; }
				else if ( null !== attrs[ k ] && undefined !== attrs[ k ] ) { el.setAttribute( k, attrs[ k ] ); }
			} );
		}
		( kids || [] ).forEach( function ( c ) {
			if ( null === c || undefined === c ) { return; }
			el.appendChild( 'string' === typeof c ? document.createTextNode( c ) : c );
		} );
		return el;
	}

	function s( tag, attrs ) {
		var el = document.createElementNS( SVGNS, tag );
		Object.keys( attrs || {} ).forEach( function ( k ) { el.setAttribute( k, attrs[ k ] ); } );
		return el;
	}

	function clear( el ) { while ( el.firstChild ) { el.removeChild( el.firstChild ); } return el; }

	function rating( metric, v ) {
		if ( null === v || undefined === v ) { return 'na'; }
		var t = cfg.thresholds[ metric ];
		return v <= t.good ? 'good' : ( v <= t.poor ? 'ni' : 'poor' );
	}

	function fmt( metric, v ) {
		if ( null === v || undefined === v || isNaN( v ) ) { return '—'; }
		if ( 'CLS' === metric ) { return Number( v ).toFixed( 2 ); }
		v = Number( v );
		return v >= 1000 ? ( v / 1000 ).toFixed( 2 ) + ' s' : Math.round( v ) + ' ms';
	}

	function num( n ) { return Number( n || 0 ).toLocaleString(); }

	function pill( metric, v, small ) {
		var r = rating( metric, v );
		return h( 'span', { 'class': 'rsm-pill ' + r + ( small ? ' rsm-pill-sm' : '' ), text: fmt( metric, v ) } );
	}

	function prettyUrl( url ) {
		try {
			var u = new URL( url );
			return { path: ( u.pathname + u.search ) || '/', host: u.host };
		} catch ( e ) {
			return { path: url, host: '' };
		}
	}

	function toast( msg, isError ) {
		var t = $( 'rsm-toast' );
		t.textContent = msg;
		t.className = 'rsm-toast' + ( isError ? ' is-error' : '' );
		t.hidden = false;
		clearTimeout( toast.timer );
		toast.timer = setTimeout( function () { t.hidden = true; }, 3200 );
	}

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data || {} ).forEach( function ( k ) { body.append( k, data[ k ] ); } );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) {
				if ( ! j || ! j.success ) {
					throw new Error( ( j && j.data && j.data.message ) || T.requestFailed );
				}
				return j.data;
			} );
	}

	// ── Loading ─────────────────────────────────────────────────────────────

	function show( which ) {
		$( 'rsm-loading' ).hidden       = 'loading' !== which;
		$( 'rsm-empty' ).hidden         = 'empty' !== which;
		$( 'rsm-view-overview' ).hidden = ! ( 'data' === which && 'overview' === state.tab );
		$( 'rsm-view-pages' ).hidden    = ! ( 'data' === which && 'pages' === state.tab );
	}

	function load() {
		var btn = $( 'rsm-refresh' );
		btn.classList.add( 'is-spinning' );
		if ( ! state.data ) { show( 'loading' ); }

		var filters = { days: state.days, device: state.device };
		var jobs    = [ post( 'rayetun_site_monitor_get_overview', filters ) ];
		if ( 'pages' === state.tab ) { jobs.push( post( 'rayetun_site_monitor_get_pages', filters ) ); }

		Promise.all( jobs ).then( function ( res ) {
			state.data  = res[0];
			state.pages = res[1] ? res[1].pages : null;
			if ( state.data.empty ) {
				show( 'empty' );
				$( 'rsm-last-seen' ).textContent = T.waiting;
				return;
			}
			show( 'data' );
			renderOverview();
			if ( state.pages ) { renderPages(); }
		} ).catch( function ( e ) {
			show( state.data && ! state.data.empty ? 'data' : 'empty' );
			toast( e.message, true );
		} ).then( function () {
			btn.classList.remove( 'is-spinning' );
		} );
	}

	// ── Overview ────────────────────────────────────────────────────────────

	function renderOverview() {
		var d = state.data;

		$( 'rsm-last-seen' ).textContent = d.meta.last_seen ? T.lastBeacon.replace( '%s', d.meta.last_seen ) : T.liveLabel;
		$( 'rsm-kpi-views' ).textContent = num( d.meta.views );
		$( 'rsm-kpi-pages' ).textContent = num( d.meta.pages );

		renderAssessment( d );
		renderDevices( d.devices.LCP || {} );
		renderMetricCards( d );
		renderChartChips();
		renderChart();
		renderSlowest( d.slowest );
	}

	function renderAssessment( d ) {
		var a     = d.assessment;
		var worst = 'good';
		var rank  = { good: 0, ni: 1, poor: 2 };
		var core  = clear( $( 'rsm-assess-core' ) );

		[ 'LCP', 'INP', 'CLS' ].forEach( function ( m ) {
			var row = d.summary[ m ];
			var r   = row ? row.rating : 'na';
			if ( row && rank[ r ] > rank[ worst ] ) { worst = r; }
			core.appendChild( h( 'span', { 'class': 'rsm-pill ' + r }, [ m + ' ' + ( row ? fmt( m, row.p75 ) : '—' ) ] ) );
		} );

		var box = $( 'rsm-assess' );
		box.className = 'rsm-card rsm-assess is-' + worst;
		$( 'rsm-verdict' ).textContent      = a.passed ? T.passed : T.failed;
		$( 'rsm-verdict-note' ).textContent = a.passed ? T.passedNote : T.failedNote;
		$( 'rsm-good-share' ).textContent   = a.good_share;
		$( 'rsm-g-fill' ).style.strokeDasharray = Math.max( 0.5, a.good_share ) + ' 100';
	}

	function renderDevices( map ) {
		var wrap = clear( $( 'rsm-kpi-devices' ) );
		var max  = 0;
		var keys = [ 'mobile', 'tablet', 'desktop' ].filter( function ( k ) { return map[ k ]; } );
		if ( ! keys.length ) {
			wrap.appendChild( h( 'p', { 'class': 'rsm-sub', text: T.noData } ) );
			return;
		}
		keys.forEach( function ( k ) { max = Math.max( max, map[ k ].p75 ); } );
		max = Math.max( max, cfg.thresholds.LCP.poor );
		keys.forEach( function ( k ) {
			var v    = map[ k ].p75;
			var fill = h( 'div', { 'class': 'rsm-dev-fill ' + rating( 'LCP', v ) } );
			fill.style.width = Math.max( 3, v / max * 100 ) + '%';
			wrap.appendChild( h( 'div', { 'class': 'rsm-dev' }, [
				h( 'span', { text: T.devices[ k ] || k } ),
				h( 'div', { 'class': 'rsm-dev-track' }, [ fill ] ),
				h( 'span', { 'class': 'rsm-dev-val', text: fmt( 'LCP', v ) } )
			] ) );
		} );
	}

	function renderMetricCards( d ) {
		var wrap = clear( $( 'rsm-metrics' ) );
		METRICS.forEach( function ( m ) {
			var row = d.summary[ m ];
			var card = h( 'button', { type: 'button', 'class': 'rsm-card rsm-metric' + ( m === state.chartMetric ? ' is-selected' : '' ), 'data-metric': m } );

			card.appendChild( h( 'div', { 'class': 'rsm-metric-top' }, [
				h( 'span', { 'class': 'rsm-metric-key', text: m } ),
				row ? h( 'span', { 'class': 'rsm-pill rsm-pill-sm ' + row.rating, text: T.ratings[ row.rating ] } ) : null
			] ) );
			card.appendChild( h( 'div', { 'class': 'rsm-metric-name', text: T.names[ m ] } ) );

			if ( ! row ) {
				card.appendChild( h( 'div', { 'class': 'rsm-metric-val', text: '—' } ) );
				card.appendChild( h( 'div', { 'class': 'rsm-delta flat', text: T.noData } ) );
				wrap.appendChild( card );
				return;
			}

			card.appendChild( h( 'div', { 'class': 'rsm-metric-val ' + row.rating, text: fmt( m, row.p75 ) } ) );
			card.appendChild( delta( row.p75, row.prev ) );

			var spark = s( 'svg', { 'class': 'rsm-spark', viewBox: '0 0 200 38', preserveAspectRatio: 'none', 'aria-hidden': 'true' } );
			drawSpark( spark, ( d.trend[ m ] || [] ).map( function ( p ) { return p.p75; } ), row.rating );
			card.appendChild( spark );

			var tot = row.n || 1;
			var bar = h( 'div', { 'class': 'rsm-dist', title: T.distTitle } );
			[ [ 'g', row.good ], [ 'n', row.ni ], [ 'p', row.poor ] ].forEach( function ( p ) {
				var seg = h( 'span', { 'class': p[0] } );
				seg.style.width = ( p[1] / tot * 100 ) + '%';
				bar.appendChild( seg );
			} );
			card.appendChild( bar );
			card.appendChild( h( 'div', { 'class': 'rsm-dist-leg' }, [
				h( 'span', { text: Math.round( row.good / tot * 100 ) + '% ' + T.ratings.good.toLowerCase() } ),
				h( 'span', { text: num( row.n ) + ' ' + T.samples } )
			] ) );

			wrap.appendChild( card );
		} );
	}

	function delta( cur, prev ) {
		if ( null === prev || undefined === prev || ! prev ) {
			return h( 'div', { 'class': 'rsm-delta flat', text: T.noPrev } );
		}
		var pct = ( cur - prev ) / prev * 100;
		var cls = Math.abs( pct ) < 2 ? 'flat' : ( pct < 0 ? 'better' : 'worse' );
		var arrow = 'flat' === cls ? '→' : ( pct < 0 ? '↓' : '↑' );
		return h( 'div', { 'class': 'rsm-delta ' + cls }, [
			arrow + ' ' + Math.abs( pct ).toFixed( 0 ) + '%',
			h( 'em', { text: T.vsPrev } )
		] );
	}

	function drawSpark( svg, values, r ) {
		if ( values.length < 2 ) { return; }
		var colours = { good: '#10b981', ni: '#f59e0b', poor: '#ef4444' };
		var min = Math.min.apply( null, values ), max = Math.max.apply( null, values ), rng = max - min || 1;
		var pts = values.map( function ( v, i ) {
			return ( i / ( values.length - 1 ) * 200 ).toFixed( 1 ) + ',' + ( 34 - ( v - min ) / rng * 30 ).toFixed( 1 );
		} );
		svg.appendChild( s( 'polyline', { points: pts.join( ' ' ), fill: 'none', stroke: colours[ r ] || '#0891b2', 'stroke-width': '2', 'stroke-linejoin': 'round', 'stroke-linecap': 'round', 'vector-effect': 'non-scaling-stroke' } ) );
	}

	// ── Trend chart ─────────────────────────────────────────────────────────

	function renderChartChips() {
		var wrap = clear( $( 'rsm-chart-metric' ) );
		METRICS.forEach( function ( m ) {
			wrap.appendChild( h( 'button', { type: 'button', 'class': m === state.chartMetric ? 'is-active' : '', 'data-metric': m, text: m } ) );
		} );
	}

	function renderChart() {
		if ( 'dist' === state.chartMode ) { renderDist(); return; }
		var m      = state.chartMetric;
		var points = ( state.data.trend[ m ] || [] );
		var prev   = state.compare ? ( state.data.trend_prev[ m ] || [] ) : [];
		var box    = clear( $( 'rsm-chart' ) );
		$( 'rsm-chart-title' ).textContent = T.trendTitle;
		$( 'rsm-chart-sub' ).textContent = T.chartSub.replace( '%1$s', T.names[ m ] ).replace( '%2$d', state.days ) +
			( state.compare ? ' · ' + ( prev.length > 1 ? T.compareOn : T.compareNone ) : '' );

		if ( points.length < 2 ) {
			box.appendChild( h( 'div', { 'class': 'rsm-chart-empty', text: T.notEnough } ) );
			return;
		}

		var W = box.clientWidth - 24 || 900, H = 266, L = 54, R = 12, Tp = 12, B = 26;
		var t     = cfg.thresholds[ m ];
		var vals  = points.concat( prev.length > 1 ? prev : [] ).map( function ( p ) { return p.p75; } );
		var top   = Math.max( Math.max.apply( null, vals ) * 1.15, t.poor * 1.1 );
		var x     = function ( i ) { return L + i / ( points.length - 1 ) * ( W - L - R ); };
		var y     = function ( v ) { return Tp + ( 1 - Math.min( v, top ) / top ) * ( H - Tp - B ); };

		var svg  = s( 'svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': T.chartSub.replace( '%1$s', T.names[ m ] ).replace( '%2$d', state.days ) } );
		var defs = s( 'defs' );
		var grad = s( 'linearGradient', { id: 'rsmArea', x1: '0', y1: '0', x2: '0', y2: '1' } );
		grad.appendChild( s( 'stop', { offset: '0', 'stop-color': '#22d3ee', 'stop-opacity': '.28' } ) );
		grad.appendChild( s( 'stop', { offset: '1', 'stop-color': '#22d3ee', 'stop-opacity': '0' } ) );
		defs.appendChild( grad );
		svg.appendChild( defs );

		// Rating bands.
		svg.appendChild( s( 'rect', { 'class': 'band-poor', x: L, y: Tp, width: W - L - R, height: Math.max( 0, y( t.poor ) - Tp ) } ) );
		svg.appendChild( s( 'rect', { 'class': 'band-ni', x: L, y: y( t.poor ), width: W - L - R, height: y( t.good ) - y( t.poor ) } ) );
		svg.appendChild( s( 'rect', { 'class': 'band-good', x: L, y: y( t.good ), width: W - L - R, height: H - B - y( t.good ) } ) );

		// Grid + y labels.
		for ( var g = 0; g <= 4; g++ ) {
			var gv = top / 4 * g, gy = y( gv );
			svg.appendChild( s( 'line', { 'class': 'grid', x1: L, x2: W - R, y1: gy, y2: gy } ) );
			var lbl = s( 'text', { 'class': 'ax', x: L - 8, y: gy + 3, 'text-anchor': 'end' } );
			lbl.textContent = fmt( m, gv ).replace( ' ', '' );
			svg.appendChild( lbl );
		}
		[ [ t.good, 'th th-good' ], [ t.poor, 'th th-poor' ] ].forEach( function ( th ) {
			svg.appendChild( s( 'line', { 'class': th[1], x1: L, x2: W - R, y1: y( th[0] ), y2: y( th[0] ) } ) );
		} );

		// X labels (max ~7).
		var step = Math.max( 1, Math.ceil( points.length / 7 ) );
		points.forEach( function ( p, i ) {
			if ( i % step && i !== points.length - 1 ) { return; }
			var tx = s( 'text', { 'class': 'ax', x: x( i ), y: H - 6, 'text-anchor': 'middle' } );
			tx.textContent = shortDay( p.day );
			svg.appendChild( tx );
		} );

		// Area + line.
		var line = points.map( function ( p, i ) { return ( i ? 'L' : 'M' ) + x( i ).toFixed( 1 ) + ' ' + y( p.p75 ).toFixed( 1 ); } ).join( ' ' );
		svg.appendChild( s( 'path', { 'class': 'area', d: line + ' L' + x( points.length - 1 ) + ' ' + ( H - B ) + ' L' + L + ' ' + ( H - B ) + ' Z' } ) );
		svg.appendChild( s( 'path', { 'class': 'line', d: line } ) );

		// Previous period, stretched onto the same x-axis (day 1 over day 1).
		if ( prev.length > 1 ) {
			var px = function ( i ) { return L + i / ( prev.length - 1 ) * ( W - L - R ); };
			svg.appendChild( s( 'path', { 'class': 'line-prev', d: prev.map( function ( p, i ) { return ( i ? 'L' : 'M' ) + px( i ).toFixed( 1 ) + ' ' + y( p.p75 ).toFixed( 1 ); } ).join( ' ' ) } ) );
		}

		// Hover.
		var hl  = s( 'line', { 'class': 'hover-line', y1: Tp, y2: H - B, x1: 0, x2: 0, visibility: 'hidden' } );
		var dot = s( 'circle', { 'class': 'dot', r: 5, cx: 0, cy: 0, visibility: 'hidden' } );
		svg.appendChild( hl );
		svg.appendChild( dot );
		box.appendChild( svg );

		var tip = h( 'div', { 'class': 'rsm-tip', hidden: 'hidden' } );
		box.appendChild( tip );

		svg.addEventListener( 'mousemove', function ( ev ) {
			var rect = svg.getBoundingClientRect();
			var px   = ( ev.clientX - rect.left ) / rect.width * W;
			var i    = Math.round( ( px - L ) / ( W - L - R ) * ( points.length - 1 ) );
			i = Math.max( 0, Math.min( points.length - 1, i ) );
			var p = points[ i ];
			hl.setAttribute( 'x1', x( i ) ); hl.setAttribute( 'x2', x( i ) );
			dot.setAttribute( 'cx', x( i ) ); dot.setAttribute( 'cy', y( p.p75 ) );
			clear( tip ).appendChild( h( 'b', { text: fmt( m, p.p75 ) } ) );
			tip.appendChild( h( 'span', { text: shortDay( p.day ) + ' · ' + num( p.n ) + ' ' + T.samples } ) );
			if ( prev.length > 1 ) {
				var pi = Math.round( i / Math.max( 1, points.length - 1 ) * ( prev.length - 1 ) );
				tip.appendChild( h( 'em', { text: T.prevLabel + ' ' + fmt( m, prev[ pi ].p75 ) } ) );
			}
			tip.style.left = ( x( i ) / W * rect.width + 12 ) + 'px';
			tip.style.top  = ( y( p.p75 ) / H * rect.height ) + 'px';
			tip.hidden = false;
			hl.setAttribute( 'visibility', 'visible' );
			dot.setAttribute( 'visibility', 'visible' );
		} );
		svg.addEventListener( 'mouseleave', function () { tip.hidden = true; hl.setAttribute( 'visibility', 'hidden' ); dot.setAttribute( 'visibility', 'hidden' ); } );
	}

	function renderDist() {
		var m    = state.chartMetric;
		var d    = state.data.dist[ m ];
		var row  = state.data.summary[ m ];
		var box  = clear( $( 'rsm-chart' ) );
		$( 'rsm-chart-title' ).textContent = T.distTitleChart;
		$( 'rsm-chart-sub' ).textContent = T.distSub.replace( '%1$s', T.names[ m ] ).replace( '%2$d', state.days );
		if ( ! d || ! row ) {
			box.appendChild( h( 'div', { 'class': 'rsm-chart-empty', text: T.notEnough } ) );
			return;
		}

		var W = box.clientWidth - 24 || 900, H = 266, L = 54, R = 12, Tp = 12, B = 26;
		var bins = d.bins, n = bins.length, maxC = Math.max.apply( null, bins ) || 1;
		var bw   = ( W - L - R ) / n;
		var y    = function ( c ) { return Tp + ( 1 - c / maxC ) * ( H - Tp - B ); };
		var total = bins.reduce( function ( a, b ) { return a + b; }, 0 ) || 1;
		var svg  = s( 'svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': $( 'rsm-chart-sub' ).textContent } );

		for ( var g = 0; g <= 4; g++ ) {
			var gc = maxC / 4 * g, gy = y( gc );
			svg.appendChild( s( 'line', { 'class': 'grid', x1: L, x2: W - R, y1: gy, y2: gy } ) );
			var lbl = s( 'text', { 'class': 'ax', x: L - 8, y: gy + 3, 'text-anchor': 'end' } );
			lbl.textContent = Math.round( gc / total * 100 ) + '%';
			svg.appendChild( lbl );
		}

		var bars = [];
		bins.forEach( function ( c, i ) {
			var lo = i * d.width;
			var r  = rating( m, lo + d.width / 2 );
			var rect = s( 'rect', { 'class': 'bar bar-' + r, x: ( L + i * bw + 1 ).toFixed( 1 ), width: Math.max( 1, bw - 2 ).toFixed( 1 ), y: y( c ).toFixed( 1 ), height: ( H - B - y( c ) ).toFixed( 1 ), rx: 2 } );
			svg.appendChild( rect );
			bars.push( rect );
		} );

		var step = Math.max( 1, Math.ceil( n / 8 ) );
		for ( var i = 0; i < n; i += step ) {
			var tx = s( 'text', { 'class': 'ax', x: L + i * bw, y: H - 6, 'text-anchor': 'start' } );
			tx.textContent = fmt( m, i * d.width ).replace( ' ', '' );
			svg.appendChild( tx );
		}

		// P75 marker.
		var px = L + Math.min( n, row.p75 / d.width ) * bw;
		svg.appendChild( s( 'line', { 'class': 'p75-line', x1: px, x2: px, y1: Tp, y2: H - B } ) );
		var pl = s( 'text', { 'class': 'p75-label', x: px + 6, y: Tp + 12 } );
		pl.textContent = 'P75 ' + fmt( m, row.p75 );
		svg.appendChild( pl );
		box.appendChild( svg );

		var tip = h( 'div', { 'class': 'rsm-tip', hidden: 'hidden' } );
		box.appendChild( tip );
		svg.addEventListener( 'mousemove', function ( ev ) {
			var rect = svg.getBoundingClientRect();
			var i    = Math.floor( ( ( ev.clientX - rect.left ) / rect.width * W - L ) / bw );
			if ( i < 0 || i >= n ) { tip.hidden = true; return; }
			var lo = fmt( m, i * d.width ), hi = i === n - 1 ? '+' : '–' + fmt( m, ( i + 1 ) * d.width );
			clear( tip ).appendChild( h( 'b', { text: Math.round( bins[ i ] / total * 100 ) + '% · ' + num( bins[ i ] ) } ) );
			tip.appendChild( h( 'span', { text: lo + ( '+' === hi ? '+' : ' ' + hi ) } ) );
			tip.style.left = ( ( L + ( i + 0.5 ) * bw ) / W * rect.width ) + 'px';
			tip.style.top  = ( y( bins[ i ] ) / H * rect.height ) + 'px';
			tip.hidden = false;
		} );
		svg.addEventListener( 'mouseleave', function () { tip.hidden = true; } );
	}

	function shortDay( ymd ) {
		var parts = String( ymd ).split( '-' );
		if ( 3 !== parts.length ) { return ymd; }
		var d = new Date( +parts[0], +parts[1] - 1, +parts[2] );
		return d.toLocaleDateString( undefined, { month: 'short', day: 'numeric' } );
	}

	// ── Slowest pages ───────────────────────────────────────────────────────

	function elementBadge( raw ) {
		if ( ! raw ) { return h( 'span', { 'class': 'rsm-muted', text: '—' } ); }
		try {
			var el  = JSON.parse( raw );
			var tag = el.tag || '?';
			var tip = tag + ( el.id ? '#' + el.id : '' ) + ( el.cls ? '.' + String( el.cls ).replace( /\s+/g, '.' ) : '' ) + ( el.src ? ' · ' + el.src : '' );
			var label = '<' + tag + '>' + ( el.src ? ' ' + String( el.src ).split( '/' ).pop().split( '?' )[0] : ( el.id ? ' #' + el.id : '' ) );
			return h( 'span', { 'class': 'rsm-elem', title: tip }, [ h( 'code', { text: label } ) ] );
		} catch ( e ) {
			return h( 'span', { 'class': 'rsm-muted', text: '—' } );
		}
	}

	function urlCell( url ) {
		var u = prettyUrl( url );
		return h( 'td', null, [ h( 'div', { 'class': 'rsm-url' }, [
			h( 'a', { href: url, target: '_blank', rel: 'noopener noreferrer', text: u.path, title: url } ),
			h( 'small', { text: u.host } )
		] ) ] );
	}

	function renderSlowest( rows ) {
		var body = clear( $( 'rsm-slowest' ) );
		if ( ! rows.length ) {
			body.appendChild( h( 'tr', { 'class': 'rsm-empty-row' }, [ h( 'td', { colspan: '7', text: T.notEnough } ) ] ) );
			return;
		}
		rows.forEach( function ( r ) {
			var tr = h( 'tr', null, [
				urlCell( r.url ),
				h( 'td', null, [ pill( 'LCP', r.lcp, true ) ] ),
				h( 'td', null, [ null === r.inp ? h( 'span', { 'class': 'rsm-muted', text: '—' } ) : pill( 'INP', r.inp, true ) ] ),
				h( 'td', null, [ null === r.cls ? h( 'span', { 'class': 'rsm-muted', text: '—' } ) : pill( 'CLS', r.cls, true ) ] ),
				h( 'td', null, [ elementBadge( r.element ) ] ),
				h( 'td', { 'class': 'num', text: num( r.samples ) } ),
				h( 'td', { 'class': 'num' }, [ h( 'button', { type: 'button', 'class': 'rsm-btn rsm-btn-ghost rsm-btn-xs', 'data-psi': r.url, title: T.psiTitle, text: T.psiRun } ) ] )
			] );
			body.appendChild( tr );
		} );
	}

	function runPsi( btn ) {
		var tr   = btn.closest( 'tr' );
		var next = tr.nextElementSibling;
		if ( next && next.classList.contains( 'rsm-psi-row' ) ) { next.parentNode.removeChild( next ); return; }

		var label = btn.textContent;
		btn.disabled = true;
		btn.textContent = T.psiRunning;
		post( 'rayetun_site_monitor_fetch_psi', { page_url: btn.getAttribute( 'data-psi' ), strategy: 'mobile' } )
			.then( function ( d ) { tr.parentNode.insertBefore( psiRow( d ), tr.nextSibling ); } )
			.catch( function ( e ) { toast( e.message, true ); } )
			.then( function () { btn.disabled = false; btn.textContent = label; } );
	}

	function psiRow( d ) {
		var sc   = null === d.score ? null : d.score;
		var cls  = null === sc ? 'na' : ( sc >= 90 ? 'good' : ( sc >= 50 ? 'ni' : 'poor' ) );
		var dl   = h( 'dl' );
		Object.keys( d.lab || {} ).forEach( function ( k ) {
			if ( ! d.lab[ k ] ) { return; }
			dl.appendChild( h( 'dt', { text: k } ) );
			dl.appendChild( h( 'dd', { text: d.lab[ k ] } ) );
		} );
		var ul = h( 'ul' );
		( d.opportunities || [] ).forEach( function ( o ) {
			ul.appendChild( h( 'li', { 'class': o.score < 0.5 ? 'poor' : '' }, [ o.title + ( o.display ? ' — ' + o.display : '' ) ] ) );
		} );
		if ( ! ul.firstChild ) { ul.appendChild( h( 'li', { text: T.psiNoOpps } ) ); }

		var grid = h( 'div', { 'class': 'rsm-psi' }, [
			h( 'div', null, [
				h( 'div', { 'class': 'rsm-psi-score ' + cls, text: null === sc ? '—' : String( sc ) } ),
				d.field_lcp_p75 ? h( 'p', { 'class': 'rsm-sub', text: T.psiField + ' ' + fmt( 'LCP', d.field_lcp_p75 ) } ) : null
			] ),
			h( 'div', null, [ h( 'h4', { text: T.psiLab } ), dl ] ),
			h( 'div', null, [ h( 'h4', { text: T.psiOpps } ), ul ] )
		] );
		return h( 'tr', { 'class': 'rsm-psi-row' }, [ h( 'td', { colspan: '7' }, [ grid ] ) ] );
	}

	// ── Pages tab ───────────────────────────────────────────────────────────

	function renderPages() {
		var q    = ( $( 'rsm-page-search' ).value || '' ).toLowerCase();
		var key  = state.sort.key;
		var dir  = state.sort.asc ? 1 : -1;
		var rows = ( state.pages || [] ).filter( function ( p ) { return ! q || p.url.toLowerCase().indexOf( q ) > -1; } );

		rows.sort( function ( a, b ) {
			var av, bv;
			if ( 'url' === key ) { return a.url.localeCompare( b.url ) * dir; }
			if ( 'samples' === key ) { av = a.samples; bv = b.samples; }
			else {
				av = a.metrics[ key ] ? a.metrics[ key ].p75 : -1;
				bv = b.metrics[ key ] ? b.metrics[ key ].p75 : -1;
			}
			return ( av - bv ) * dir;
		} );

		state.visiblePages = rows;
		$( 'rsm-pages-sub' ).textContent = T.pagesSub.replace( '%d', num( rows.length ) );
		var body = clear( $( 'rsm-pages' ) );
		if ( ! rows.length ) {
			body.appendChild( h( 'tr', { 'class': 'rsm-empty-row' }, [ h( 'td', { colspan: '7', text: T.noMatch } ) ] ) );
			return;
		}
		rows.forEach( function ( p ) {
			var tr = h( 'tr', null, [ urlCell( p.url ) ] );
			METRICS.forEach( function ( m ) {
				tr.appendChild( h( 'td', null, [ p.metrics[ m ] ? pill( m, p.metrics[ m ].p75, true ) : h( 'span', { 'class': 'rsm-muted', text: '—' } ) ] ) );
			} );
			tr.appendChild( h( 'td', { 'class': 'num', text: num( p.samples ) } ) );
			body.appendChild( tr );
		} );

		document.querySelectorAll( '#rsm-pages-table th[data-sort]' ).forEach( function ( th ) {
			th.classList.toggle( 'is-sorted', th.getAttribute( 'data-sort' ) === key );
			th.classList.toggle( 'is-asc', th.getAttribute( 'data-sort' ) === key && state.sort.asc );
		} );
	}

	function setTab( tab ) {
		state.tab = tab;
		saveView();
		document.querySelectorAll( '.rsm-tab' ).forEach( function ( b ) {
			var on = b.getAttribute( 'data-tab' ) === tab;
			b.classList.toggle( 'is-active', on );
			b.setAttribute( 'aria-selected', on ? 'true' : 'false' );
		} );
		if ( 'pages' === tab && ! state.pages ) { load(); return; }
		if ( state.data && ! state.data.empty ) { show( 'data' ); if ( 'pages' === tab ) { renderPages(); } }
	}

	function setTabUi( tab ) {
		document.querySelectorAll( '.rsm-tab' ).forEach( function ( b ) {
			var on = b.getAttribute( 'data-tab' ) === tab;
			b.classList.toggle( 'is-active', on );
			b.setAttribute( 'aria-selected', on ? 'true' : 'false' );
		} );
	}

	// ── Events ──────────────────────────────────────────────────────────────

	document.querySelectorAll( '.rsm-tab' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () { setTab( b.getAttribute( 'data-tab' ) ); } );
	} );

	document.querySelectorAll( '.rsm-seg' ).forEach( function ( seg ) {
		seg.addEventListener( 'click', function ( ev ) {
			var b = ev.target.closest( 'button' );
			if ( ! b ) { return; }
			seg.querySelectorAll( 'button' ).forEach( function ( x ) { x.classList.toggle( 'is-active', x === b ); } );
			var key = seg.getAttribute( 'data-filter' );
			state[ key ] = 'days' === key ? parseInt( b.getAttribute( 'data-value' ), 10 ) : b.getAttribute( 'data-value' );
			state.pages = null;
			saveView();
			load();
		} );
	} );

	$( 'rsm-refresh' ).addEventListener( 'click', function () { state.pages = null; load(); } );

	$( 'rsm-metrics' ).addEventListener( 'click', function ( ev ) {
		var c = ev.target.closest( '[data-metric]' );
		if ( ! c ) { return; }
		state.chartMetric = c.getAttribute( 'data-metric' );
		document.querySelectorAll( '.rsm-metric' ).forEach( function ( x ) { x.classList.toggle( 'is-selected', x === c ); } );
		renderChartChips();
		renderChart();
		saveView();
	} );

	$( 'rsm-chart-metric' ).addEventListener( 'click', function ( ev ) {
		var b = ev.target.closest( '[data-metric]' );
		if ( ! b ) { return; }
		state.chartMetric = b.getAttribute( 'data-metric' );
		document.querySelectorAll( '.rsm-metric' ).forEach( function ( x ) { x.classList.toggle( 'is-selected', x.getAttribute( 'data-metric' ) === state.chartMetric ); } );
		renderChartChips();
		renderChart();
		saveView();
	} );

	$( 'rsm-slowest' ).addEventListener( 'click', function ( ev ) {
		var b = ev.target.closest( '[data-psi]' );
		if ( b ) { runPsi( b ); }
	} );

	document.querySelector( '[data-goto="pages"]' ).addEventListener( 'click', function () { setTab( 'pages' ); } );
	$( 'rsm-page-search' ).addEventListener( 'input', renderPages );

	document.querySelectorAll( '#rsm-pages-table th[data-sort]' ).forEach( function ( th ) {
		th.addEventListener( 'click', function () {
			var key = th.getAttribute( 'data-sort' );
			state.sort = { key: key, asc: state.sort.key === key ? ! state.sort.asc : 'url' === key };
			renderPages();
			saveView();
		} );
	} );

	// Overflow menu.
	var menuBtn = $( 'rsm-menu-btn' ), menuPop = $( 'rsm-menu-pop' );
	menuBtn.addEventListener( 'click', function ( ev ) {
		ev.stopPropagation();
		menuPop.hidden = ! menuPop.hidden;
		menuBtn.setAttribute( 'aria-expanded', menuPop.hidden ? 'false' : 'true' );
	} );
	document.addEventListener( 'click', function ( ev ) {
		if ( ! menuPop.hidden && ! menuPop.contains( ev.target ) ) { menuPop.hidden = true; menuBtn.setAttribute( 'aria-expanded', 'false' ); }
	} );

	$( 'rsm-export' ).addEventListener( 'click', function () {
		var q = new URLSearchParams( { action: 'rayetun_site_monitor_export_csv', nonce: cfg.exportNonce, days: state.days, device: state.device } );
		toast( T.exporting );
		window.location.href = cfg.ajaxUrl + '?' + q.toString();
	} );

	$( 'rsm-clear' ).addEventListener( 'click', function () {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( T.confirmClear ) ) { return; }
		post( 'rayetun_site_monitor_clear_data' ).then( function () {
			toast( T.clearOk );
			state.data = null;
			state.pages = null;
			load();
		} ).catch( function ( e ) { toast( e.message, true ); } );
	} );

	var resizeTimer;
	window.addEventListener( 'resize', function () {
		clearTimeout( resizeTimer );
		resizeTimer = setTimeout( function () { if ( state.data && ! state.data.empty && 'overview' === state.tab ) { renderChart(); } }, 150 );
	} );

	$( 'rsm-chart-mode' ).addEventListener( 'click', function ( ev ) {
		var b = ev.target.closest( '[data-mode]' );
		if ( ! b ) { return; }
		state.chartMode = b.getAttribute( 'data-mode' );
		syncControls();
		renderChart();
		saveView();
	} );

	$( 'rsm-compare' ).addEventListener( 'change', function () {
		state.compare = this.checked;
		renderChart();
		saveView();
	} );

	$( 'rsm-theme' ).addEventListener( 'click', function () {
		state.dark = ! state.dark;
		applyTheme();
		saveView();
	} );

	$( 'rsm-export-view' ).addEventListener( 'click', function () {
		var rows = state.visiblePages || [];
		if ( ! rows.length ) { toast( T.noMatch, true ); return; }
		var esc  = function ( v ) { v = String( null === v || undefined === v ? '' : v ); return /[",\n]/.test( v ) ? '"' + v.replace( /"/g, '""' ) + '"' : v; };
		var head = [ 'URL' ].concat( METRICS.map( function ( m ) { return m + ' P75' + ( 'CLS' === m ? '' : ' (ms)' ); } ) ).concat( [ T.viewsCol ] );
		var out  = [ head.map( esc ).join( ',' ) ];
		rows.forEach( function ( p ) {
			out.push( [ p.url ].concat( METRICS.map( function ( m ) { return p.metrics[ m ] ? p.metrics[ m ].p75 : ''; } ) ).concat( [ p.samples ] ).map( esc ).join( ',' ) );
		} );
		var blob = new Blob( [ '\ufeff' + out.join( '\r\n' ) ], { type: 'text/csv;charset=utf-8' } );
		var a    = h( 'a', { href: URL.createObjectURL( blob ), download: 'site-monitor-pages-' + state.days + 'd-' + state.device + '.csv' } );
		document.body.appendChild( a );
		a.click();
		setTimeout( function () { URL.revokeObjectURL( a.href ); a.parentNode.removeChild( a ); }, 500 );
	} );

	loadView();
	syncControls();
	setTabUi( state.tab );
	load();
}() );
