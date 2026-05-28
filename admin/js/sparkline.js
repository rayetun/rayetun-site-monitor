/**
 * Rayetun Site Monitor — Minimal Canvas Sparkline
 *
 * Draws a lightweight line chart directly on a <canvas> element.
 * Zero dependencies — replaces Chart.js for our simple use case.
 *
 * Usage:
 *   CWVSparkline.draw( canvas, values, colour );
 *
 * @package RayetunSiteMonitor
 * @since   1.2.0
 */
var CWVSparkline = ( function () {
	'use strict';

	/**
	 * Draws a line sparkline on the given canvas.
	 *
	 * @param {HTMLCanvasElement} canvas  Target element.
	 * @param {number[]}          values  Data points (y-values).
	 * @param {string}            colour  Stroke colour (#hex or rgba).
	 */
	function draw( canvas, values, colour ) {
		if ( ! canvas || ! values || values.length < 2 ) { return; }

		var ctx    = canvas.getContext( '2d' );
		var W      = canvas.offsetWidth  || 200;
		var H      = canvas.offsetHeight || 44;

		// Retina / HiDPI support.
		var dpr = window.devicePixelRatio || 1;
		canvas.width  = W * dpr;
		canvas.height = H * dpr;
		ctx.scale( dpr, dpr );

		var pad  = 4;
		var minV = Math.min.apply( null, values );
		var maxV = Math.max.apply( null, values );
		var rng  = maxV - minV || 1;

		/**
		 * Maps a data value to canvas Y coordinate.
		 *
		 * @param {number} v Data value.
		 * @return {number}
		 */
		function y( v ) {
			return pad + ( 1 - ( v - minV ) / rng ) * ( H - pad * 2 );
		}

		/**
		 * Maps an index to canvas X coordinate.
		 *
		 * @param {number} i Index.
		 * @return {number}
		 */
		function x( i ) {
			return pad + ( i / ( values.length - 1 ) ) * ( W - pad * 2 );
		}

		ctx.clearRect( 0, 0, W, H );

		// Fill area.
		ctx.beginPath();
		ctx.moveTo( x( 0 ), y( values[ 0 ] ) );
		for ( var i = 1; i < values.length; i++ ) {
			var x0 = x( i - 1 ), y0 = y( values[ i - 1 ] );
			var x1 = x( i ),     y1 = y( values[ i ] );
			var cpx = ( x0 + x1 ) / 2;
			ctx.bezierCurveTo( cpx, y0, cpx, y1, x1, y1 );
		}
		ctx.lineTo( x( values.length - 1 ), H );
		ctx.lineTo( x( 0 ), H );
		ctx.closePath();
		ctx.fillStyle = colour.replace( /[\d.]+\)$/, '0.12)' )
			.replace( /^#([0-9a-f]{6})$/i, function ( m, hex ) {
				var r = parseInt( hex.slice( 0, 2 ), 16 );
				var g = parseInt( hex.slice( 2, 4 ), 16 );
				var b = parseInt( hex.slice( 4, 6 ), 16 );
				return 'rgba(' + r + ',' + g + ',' + b + ',0.12)';
			} );
		ctx.fill();

		// Stroke line.
		ctx.beginPath();
		ctx.moveTo( x( 0 ), y( values[ 0 ] ) );
		for ( var j = 1; j < values.length; j++ ) {
			var ax = x( j - 1 ), ay = y( values[ j - 1 ] );
			var bx = x( j ),     by = y( values[ j ] );
			var cpx2 = ( ax + bx ) / 2;
			ctx.bezierCurveTo( cpx2, ay, cpx2, by, bx, by );
		}
		ctx.strokeStyle = colour;
		ctx.lineWidth   = 2;
		ctx.lineJoin    = 'round';
		ctx.stroke();
	}

	return { draw: draw };
}() );
