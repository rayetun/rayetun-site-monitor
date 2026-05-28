<?php
/**
 * Dashboard view — Premium light theme, tabs: Overview / Pages.
 *
 * @package RayetunSiteMonitor
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$cwv_metrics = array(
	'LCP'  => array( 'label' => 'Largest Contentful Paint', 'hint' => 'Loading Speed',    'good' => '≤ 2.5s',   'poor' => '> 4.0s',   'color' => '#6366f1', 'bg' => '#eef2ff' ),
	'CLS'  => array( 'label' => 'Cumulative Layout Shift',  'hint' => 'Visual Stability',  'good' => '≤ 0.1',    'poor' => '> 0.25',   'color' => '#0ea5e9', 'bg' => '#f0f9ff' ),
	'INP'  => array( 'label' => 'Interaction to Next Paint','hint' => 'Responsiveness',    'good' => '≤ 200ms',  'poor' => '> 500ms',  'color' => '#10b981', 'bg' => '#ecfdf5' ),
	'FCP'  => array( 'label' => 'First Contentful Paint',   'hint' => 'Perceived Speed',   'good' => '≤ 1.8s',   'poor' => '> 3.0s',   'color' => '#f59e0b', 'bg' => '#fffbeb' ),
	'TTFB' => array( 'label' => 'Time to First Byte',       'hint' => 'Server Response',   'good' => '≤ 800ms',  'poor' => '> 1.8s',   'color' => '#ec4899', 'bg' => '#fdf4ff' ),
);
?>
<div class="wrap cwv-wrap">

	<!-- Page Header -->
	<div class="cwv-page-header">
		<div class="cwv-page-header-left">
			<div>
				<h1 class="cwv-title"><?php esc_html_e( 'Rayetun Site Monitor', 'rayetun-site-monitor' ); ?></h1>
				<p class="cwv-subtitle"><?php esc_html_e( 'Real-user performance data · P75 · Google\'s official measurement method', 'rayetun-site-monitor' ); ?></p>
			</div>
		</div>
		<div class="cwv-page-header-right">
			<div class="cwv-toolbar">
				<div class="cwv-device-filter" role="group" aria-label="<?php esc_attr_e( 'Filter by device', 'rayetun-site-monitor' ); ?>">
					<button class="cwv-device-btn is-active" data-device="all"><?php esc_html_e( 'All Devices', 'rayetun-site-monitor' ); ?></button>
					<button class="cwv-device-btn" data-device="mobile">
						<svg viewBox="0 0 14 14" fill="none" width="12" height="12"><rect x="3" y="1" width="8" height="12" rx="1.5" stroke="currentColor" stroke-width="1.3"/><circle cx="7" cy="11" r=".8" fill="currentColor"/></svg>
						<?php esc_html_e( 'Mobile', 'rayetun-site-monitor' ); ?>
					</button>
					<button class="cwv-device-btn" data-device="desktop">
						<svg viewBox="0 0 14 14" fill="none" width="12" height="12"><rect x="1" y="2" width="12" height="8" rx="1" stroke="currentColor" stroke-width="1.3"/><path d="M5 12h4M7 10v2" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
						<?php esc_html_e( 'Desktop', 'rayetun-site-monitor' ); ?>
					</button>
				</div>
				<select id="cwv-range" class="cwv-select">
					<option value="7"><?php esc_html_e( 'Last 7 days', 'rayetun-site-monitor' ); ?></option>
					<option value="14"><?php esc_html_e( 'Last 14 days', 'rayetun-site-monitor' ); ?></option>
					<option value="30" selected><?php esc_html_e( 'Last 30 days', 'rayetun-site-monitor' ); ?></option>
				</select>
				<button id="cwv-refresh" class="button button-primary cwv-btn-refresh">
					<svg viewBox="0 0 16 16" fill="none"><path d="M13.5 8A5.5 5.5 0 112.5 5M2 2v3h3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
					<?php esc_html_e( 'Refresh', 'rayetun-site-monitor' ); ?>
				</button>
				<button id="cwv-export" class="button cwv-btn-export" title="<?php esc_attr_e( 'Export data to CSV', 'rayetun-site-monitor' ); ?>">
					<svg viewBox="0 0 16 16" fill="none"><path d="M8 2v8M5 7l3 3 3-3" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/><path d="M3 12h10" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
					<?php esc_html_e( 'Export CSV', 'rayetun-site-monitor' ); ?>
				</button>
				<button id="cwv-clear" class="button cwv-btn-clear" title="<?php esc_attr_e( 'Clear all data', 'rayetun-site-monitor' ); ?>">
					<svg viewBox="0 0 16 16" fill="none"><path d="M3 4h10M6 4V3h4v1M5 4l.5 9M11 4l-.5 9" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
					<?php esc_html_e( 'Clear Data', 'rayetun-site-monitor' ); ?>
				</button>
			</div>
		</div>
	</div>

	<!-- Notice -->
	<div id="cwv-notice" style="display:none;" class="notice cwv-notice-bar"></div>

	<!-- Tab Nav -->
	<div class="cwv-tab-nav">
		<button class="cwv-tab is-active" data-tab="overview">
			<svg viewBox="0 0 16 16" fill="none"><rect x="1" y="1" width="6" height="6" rx="1" fill="currentColor"/><rect x="9" y="1" width="6" height="6" rx="1" fill="currentColor" opacity=".5"/><rect x="1" y="9" width="6" height="6" rx="1" fill="currentColor" opacity=".5"/><rect x="9" y="9" width="6" height="6" rx="1" fill="currentColor" opacity=".3"/></svg>
			<?php esc_html_e( 'Overview', 'rayetun-site-monitor' ); ?>
		</button>
		<button class="cwv-tab" data-tab="pages">
			<svg viewBox="0 0 16 16" fill="none"><path d="M3 2h7l3 3v9a1 1 0 01-1 1H3a1 1 0 01-1-1V3a1 1 0 011-1z" stroke="currentColor" stroke-width="1.3"/><path d="M10 2v3h3" stroke="currentColor" stroke-width="1.3"/><path d="M5 8h6M5 11h4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
			<?php esc_html_e( 'Pages', 'rayetun-site-monitor' ); ?>
		</button>
	</div>

	<!-- ── OVERVIEW TAB ───────────────────────────────────────────── -->
	<div id="cwv-tab-overview" class="cwv-tab-content">

		<!-- Loading -->
		<div id="cwv-loading" class="cwv-state-box" style="display:none;">
			<div class="cwv-spinner-ring"></div>
			<p><?php esc_html_e( 'Fetching metrics…', 'rayetun-site-monitor' ); ?></p>
		</div>

		<!-- Empty -->
		<div id="cwv-empty" class="cwv-state-box cwv-empty-state" style="display:none;">
			<div class="cwv-empty-icon">
				<svg viewBox="0 0 64 64" fill="none"><circle cx="32" cy="32" r="30" stroke="#e0e7ff" stroke-width="2"/><path d="M32 32 L42 20" stroke="#6366f1" stroke-width="2" stroke-linecap="round"/><circle cx="32" cy="32" r="3.5" fill="#6366f1"/></svg>
			</div>
			<h3><?php esc_html_e( 'No data collected yet', 'rayetun-site-monitor' ); ?></h3>
			<p><?php esc_html_e( 'Visit a few pages on your site in a browser window. Metrics will appear here automatically.', 'rayetun-site-monitor' ); ?></p>
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary">
				<?php esc_html_e( 'Open your site →', 'rayetun-site-monitor' ); ?>
			</a>
		</div>

		<!-- Score Cards -->
		<div id="cwv-cards" style="display:none;">
			<div class="cwv-cards-grid">
				<?php foreach ( $cwv_metrics as $cwv_key => $m ) : ?>
				<div class="cwv-card" data-metric="<?php echo esc_attr( $cwv_key ); ?>"
				     style="--cwv-color:<?php echo esc_attr( $m['color'] ); ?>;--cwv-bg:<?php echo esc_attr( $m['bg'] ); ?>">
					<div class="cwv-card-stripe"></div>
					<div class="cwv-card-head">
						<div class="cwv-card-icon-wrap">
							<?php if ( 'LCP' === $cwv_key ) : ?><svg viewBox="0 0 20 20" fill="none"><rect x="2" y="5" width="16" height="12" rx="2" stroke="currentColor" stroke-width="1.5"/><path d="M7 9l3 2.5L13 9" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
							<?php elseif ( 'CLS' === $cwv_key ) : ?><svg viewBox="0 0 20 20" fill="none"><path d="M3 6h10M3 10h8M3 14h11" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><path d="M16 12l2 2-2 2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
							<?php elseif ( 'INP' === $cwv_key ) : ?><svg viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="7" stroke="currentColor" stroke-width="1.5"/><path d="M10 6.5v4l2.5 1.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
							<?php elseif ( 'FCP' === $cwv_key ) : ?><svg viewBox="0 0 20 20" fill="none"><path d="M10 3v2M10 15v2M3 10h2M15 10h2M5.05 5.05l1.41 1.41M13.54 13.54l1.41 1.41M5.05 14.95l1.41-1.41M13.54 6.46l1.41-1.41" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
							<?php else : ?><svg viewBox="0 0 20 20" fill="none"><path d="M3 10h14M10 3l5 7-5 7" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
							<?php endif; ?>
						</div>
						<div class="cwv-card-heading">
							<span class="cwv-metric-key"><?php echo esc_html( $cwv_key ); ?></span>
							<span class="cwv-metric-hint"><?php echo esc_html( $m['hint'] ); ?></span>
						</div>
						<div class="cwv-rating-pill">—</div>
					</div>

					<div class="cwv-card-body">
						<div class="cwv-metric-value">—</div>
						<div class="cwv-metric-label"><?php echo esc_html( $m['label'] ); ?></div>
					</div>

					<div class="cwv-card-dist">
						<div class="cwv-dist-bar">
							<div class="cwv-dist-good" style="width:0%"></div>
							<div class="cwv-dist-ni"   style="width:0%"></div>
							<div class="cwv-dist-poor" style="width:0%"></div>
						</div>
						<div class="cwv-dist-legend">
							<span class="good"><strong class="cwv-pct-good">0%</strong> <?php esc_html_e( 'Good', 'rayetun-site-monitor' ); ?></span>
							<span class="ni">  <strong class="cwv-pct-ni">0%</strong>   <?php esc_html_e( 'Fair', 'rayetun-site-monitor' ); ?></span>
							<span class="poor"><strong class="cwv-pct-poor">0%</strong> <?php esc_html_e( 'Poor', 'rayetun-site-monitor' ); ?></span>
						</div>
					</div>

					<div class="cwv-card-chart">
						<canvas class="cwv-sparkline" aria-hidden="true"></canvas>
					</div>

					<div class="cwv-card-foot">
						<span class="cwv-samples">— <?php esc_html_e( 'samples', 'rayetun-site-monitor' ); ?></span>
						<span class="cwv-thresholds">
							<span class="t-good"><?php echo esc_html( $m['good'] ); ?></span>
							<span class="t-poor"><?php echo esc_html( $m['poor'] ); ?></span>
						</span>
					</div>
				</div>
				<?php endforeach; ?>
			</div>

			<!-- Slowest Pages -->
			<div class="cwv-panel" id="cwv-slowest-panel">
				<div class="cwv-panel-header">
					<h2><?php esc_html_e( 'Slowest Pages by LCP', 'rayetun-site-monitor' ); ?></h2>
					<span class="cwv-panel-badge"><?php esc_html_e( 'Top 10', 'rayetun-site-monitor' ); ?></span>
				</div>
				<table class="cwv-table widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'URL', 'rayetun-site-monitor' ); ?></th>
							<th><?php esc_html_e( 'Avg LCP', 'rayetun-site-monitor' ); ?></th>
							<th><?php esc_html_e( 'LCP Element', 'rayetun-site-monitor' ); ?></th>
							<th><?php esc_html_e( 'Rating', 'rayetun-site-monitor' ); ?></th>
							<th><?php esc_html_e( 'Samples', 'rayetun-site-monitor' ); ?></th>
							<th><?php esc_html_e( 'Lab Test', 'rayetun-site-monitor' ); ?></th>
						</tr>
					</thead>
					<tbody id="cwv-slowest-body"></tbody>
				</table>
			</div>

			<!-- P75 Explainer -->
			<div class="cwv-info-bar">
				<svg viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6.5" stroke="#6366f1" stroke-width="1.2"/><path d="M8 7v4M8 5.5v.5" stroke="#6366f1" stroke-width="1.4" stroke-linecap="round"/></svg>
				<?php
				echo wp_kses(
					__( '<strong>P75 methodology:</strong> Scores show the 75th-percentile value — meaning 75% of your real visitors experienced that score or better. This matches Google Search Console and PageSpeed Insights.', 'rayetun-site-monitor' ),
					array( 'strong' => array() )
				);
				?>
			</div>
		</div>
	</div><!-- #cwv-tab-overview -->

	<!-- ── PAGES TAB ──────────────────────────────────────────────── -->
	<div id="cwv-tab-pages" class="cwv-tab-content" style="display:none;">

		<div id="cwv-pages-loading" class="cwv-state-box" style="display:none;">
			<div class="cwv-spinner-ring"></div>
			<p><?php esc_html_e( 'Loading page data…', 'rayetun-site-monitor' ); ?></p>
		</div>

		<div id="cwv-pages-empty" class="cwv-state-box cwv-empty-state" style="display:none;">
			<div class="cwv-empty-icon">
				<svg viewBox="0 0 64 64" fill="none"><path d="M12 8h30l10 10v38H12z" stroke="#e0e7ff" stroke-width="2"/><path d="M42 8v10h10" stroke="#6366f1" stroke-width="1.5"/><path d="M20 28h24M20 35h16" stroke="#6366f1" stroke-width="1.5" stroke-linecap="round"/></svg>
			</div>
			<h3><?php esc_html_e( 'No page data yet', 'rayetun-site-monitor' ); ?></h3>
			<p><?php esc_html_e( 'Visit some pages on your site to start collecting per-page metrics.', 'rayetun-site-monitor' ); ?></p>
		</div>

		<div id="cwv-pages-data" style="display:none;">
			<div class="cwv-panel">
				<div class="cwv-panel-header">
					<h2><?php esc_html_e( 'Per-Page P75 Scores', 'rayetun-site-monitor' ); ?></h2>
					<span class="cwv-panel-sub"><?php esc_html_e( 'Sorted by slowest LCP first', 'rayetun-site-monitor' ); ?></span>
				</div>
				<div class="cwv-table-scroll">
					<table class="cwv-table cwv-pages-table widefat">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Page URL', 'rayetun-site-monitor' ); ?></th>
								<?php foreach ( array_keys( $cwv_metrics ) as $cwv_mk ) : ?>
								<th><?php echo esc_html( $cwv_mk ); ?></th>
								<?php endforeach; ?>
								<th><?php esc_html_e( 'Samples', 'rayetun-site-monitor' ); ?></th>
							</tr>
						</thead>
						<tbody id="cwv-pages-body"></tbody>
					</table>
				</div>
			</div>
		</div>
	</div><!-- #cwv-tab-pages -->

</div><!-- .cwv-wrap -->
