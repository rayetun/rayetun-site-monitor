<?php
/**
 * Dashboard view — SaaS-style shell. All data is rendered client-side by
 * admin/js/dashboard.js from the rayetun_site_monitor_get_overview / _get_pages
 * AJAX endpoints.
 *
 * @package RayetunSiteMonitor
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

$rayetun_site_monitor_settings_url = admin_url( 'admin.php?page=rayetun-site-monitor-settings' );
?>
<div class="wrap rsm-app" id="rsm-app">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Rayetun Site Monitor', 'rayetun-site-monitor' ); ?></h1>

	<!-- ── App header ─────────────────────────────────────────── -->
	<header class="rsm-topbar">
		<div class="rsm-brand">
			<span class="rsm-logo" aria-hidden="true">
				<svg viewBox="0 0 236 236"><defs><linearGradient id="rsmLg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#22d3ee"/><stop offset=".5" stop-color="#0891b2"/><stop offset="1" stop-color="#1e3a8a"/></linearGradient></defs><rect x="30" y="30" width="176" height="176" rx="42" fill="url(#rsmLg)"/><path d="M 90 166.5 A 56 56 0 0 1 69.5 90" stroke="#f87171" stroke-width="14" fill="none" stroke-linecap="round"/><path d="M 69.5 90 A 56 56 0 0 1 166.5 90" stroke="#fbbf24" stroke-width="14" fill="none"/><path d="M 166.5 90 A 56 56 0 0 1 146 166.5" stroke="#34d399" stroke-width="14" fill="none" stroke-linecap="round"/><line x1="118" y1="118" x2="158.6" y2="107.1" stroke="#fff" stroke-width="9" stroke-linecap="round"/><circle cx="118" cy="118" r="11" fill="#fff"/><circle cx="118" cy="118" r="4.5" fill="#1e3a8a"/></svg>
			</span>
			<div>
				<div class="rsm-brand-name"><?php esc_html_e( 'Site Monitor', 'rayetun-site-monitor' ); ?></div>
				<div class="rsm-brand-sub">
					<span class="rsm-live-dot" aria-hidden="true"></span>
					<span id="rsm-last-seen"><?php esc_html_e( 'Real-user Core Web Vitals', 'rayetun-site-monitor' ); ?></span>
				</div>
			</div>
		</div>

		<nav class="rsm-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Dashboard sections', 'rayetun-site-monitor' ); ?>">
			<button type="button" class="rsm-tab is-active" role="tab" aria-selected="true" data-tab="overview"><?php esc_html_e( 'Overview', 'rayetun-site-monitor' ); ?></button>
			<button type="button" class="rsm-tab" role="tab" aria-selected="false" data-tab="pages"><?php esc_html_e( 'Pages', 'rayetun-site-monitor' ); ?></button>
		</nav>

		<div class="rsm-controls">
			<div class="rsm-seg" role="group" aria-label="<?php esc_attr_e( 'Device', 'rayetun-site-monitor' ); ?>" data-filter="device">
				<button type="button" class="is-active" data-value="all"><?php esc_html_e( 'All', 'rayetun-site-monitor' ); ?></button>
				<button type="button" data-value="mobile"><?php esc_html_e( 'Mobile', 'rayetun-site-monitor' ); ?></button>
				<button type="button" data-value="desktop"><?php esc_html_e( 'Desktop', 'rayetun-site-monitor' ); ?></button>
			</div>
			<div class="rsm-seg" role="group" aria-label="<?php esc_attr_e( 'Date range', 'rayetun-site-monitor' ); ?>" data-filter="days">
				<button type="button" data-value="1"><?php esc_html_e( '24h', 'rayetun-site-monitor' ); ?></button>
				<button type="button" data-value="7"><?php esc_html_e( '7d', 'rayetun-site-monitor' ); ?></button>
				<button type="button" data-value="14"><?php esc_html_e( '14d', 'rayetun-site-monitor' ); ?></button>
				<button type="button" class="is-active" data-value="30"><?php esc_html_e( '30d', 'rayetun-site-monitor' ); ?></button>
			</div>
			<button type="button" class="rsm-icon-btn" id="rsm-theme" aria-pressed="false" title="<?php esc_attr_e( 'Toggle dark mode', 'rayetun-site-monitor' ); ?>" aria-label="<?php esc_attr_e( 'Toggle dark mode', 'rayetun-site-monitor' ); ?>">
				<svg class="rsm-i-moon" viewBox="0 0 20 20" fill="none"><path d="M16.5 12.2A6.5 6.5 0 0 1 7.8 3.5a6.5 6.5 0 1 0 8.7 8.7Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
				<svg class="rsm-i-sun" viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="3.5" stroke="currentColor" stroke-width="1.8"/><path d="M10 1.8v2M10 16.2v2M1.8 10h2M16.2 10h2M4.2 4.2l1.4 1.4M14.4 14.4l1.4 1.4M4.2 15.8l1.4-1.4M14.4 5.6l1.4-1.4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
			</button>
			<button type="button" class="rsm-icon-btn" id="rsm-refresh" title="<?php esc_attr_e( 'Refresh', 'rayetun-site-monitor' ); ?>" aria-label="<?php esc_attr_e( 'Refresh', 'rayetun-site-monitor' ); ?>">
				<svg viewBox="0 0 20 20" fill="none"><path d="M16 10a6 6 0 1 1-1.76-4.24M16 4v3.5h-3.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
			</button>
			<div class="rsm-menu">
				<button type="button" class="rsm-icon-btn" id="rsm-menu-btn" aria-haspopup="true" aria-expanded="false" aria-label="<?php esc_attr_e( 'More actions', 'rayetun-site-monitor' ); ?>">
					<svg viewBox="0 0 20 20" fill="currentColor"><circle cx="4.5" cy="10" r="1.6"/><circle cx="10" cy="10" r="1.6"/><circle cx="15.5" cy="10" r="1.6"/></svg>
				</button>
				<div class="rsm-menu-pop" id="rsm-menu-pop" hidden>
					<button type="button" id="rsm-export"><?php esc_html_e( 'Export CSV', 'rayetun-site-monitor' ); ?></button>
					<a href="<?php echo esc_url( $rayetun_site_monitor_settings_url ); ?>"><?php esc_html_e( 'Settings', 'rayetun-site-monitor' ); ?></a>
					<hr>
					<button type="button" id="rsm-clear" class="is-danger"><?php esc_html_e( 'Clear all data', 'rayetun-site-monitor' ); ?></button>
				</div>
			</div>
		</div>
	</header>

	<div class="rsm-toast" id="rsm-toast" role="status" aria-live="polite" hidden></div>

	<!-- ── Loading / empty ────────────────────────────────────── -->
	<div class="rsm-state" id="rsm-loading">
		<div class="rsm-skel-grid">
			<div class="rsm-skel rsm-skel-hero"></div>
			<div class="rsm-skel"></div><div class="rsm-skel"></div><div class="rsm-skel"></div>
		</div>
	</div>

	<div class="rsm-state rsm-empty" id="rsm-empty" hidden>
		<div class="rsm-empty-art" aria-hidden="true">
			<svg viewBox="0 0 120 80" fill="none"><path d="M10 70 A50 50 0 0 1 110 70" stroke="#cffafe" stroke-width="10" stroke-linecap="round"/><path d="M10 70 A50 50 0 0 1 60 20" stroke="#22d3ee" stroke-width="10" stroke-linecap="round"/><circle cx="60" cy="70" r="7" fill="#0891b2"/></svg>
		</div>
		<h2><?php esc_html_e( 'Waiting for your first visitors', 'rayetun-site-monitor' ); ?></h2>
		<p><?php esc_html_e( 'Tracking is already running. Open any page of your site in a normal (logged-out) browser window and metrics appear here within seconds.', 'rayetun-site-monitor' ); ?></p>
		<a class="rsm-btn rsm-btn-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open your site', 'rayetun-site-monitor' ); ?></a>
	</div>

	<!-- ── Overview ───────────────────────────────────────────── -->
	<section class="rsm-panel-view" id="rsm-view-overview" hidden>

		<div class="rsm-row rsm-row-hero">
			<div class="rsm-card rsm-assess" id="rsm-assess">
				<div class="rsm-assess-gauge">
					<svg viewBox="0 0 200 120" aria-hidden="true">
						<path class="rsm-g-track" d="M20 110 A80 80 0 0 1 180 110"/>
						<path class="rsm-g-fill" id="rsm-g-fill" d="M20 110 A80 80 0 0 1 180 110" pathLength="100"/>
					</svg>
					<div class="rsm-assess-num"><span id="rsm-good-share">—</span><small>%</small></div>
					<div class="rsm-assess-cap"><?php esc_html_e( 'good experiences', 'rayetun-site-monitor' ); ?></div>
				</div>
				<div class="rsm-assess-body">
					<div class="rsm-eyebrow"><?php esc_html_e( 'Core Web Vitals assessment', 'rayetun-site-monitor' ); ?></div>
					<div class="rsm-assess-verdict" id="rsm-verdict">—</div>
					<p class="rsm-assess-note" id="rsm-verdict-note"></p>
					<div class="rsm-assess-core" id="rsm-assess-core"></div>
				</div>
			</div>

			<div class="rsm-kpis">
				<div class="rsm-card rsm-kpi">
					<div class="rsm-eyebrow"><?php esc_html_e( 'Page views measured', 'rayetun-site-monitor' ); ?></div>
					<div class="rsm-kpi-num" id="rsm-kpi-views">—</div>
				</div>
				<div class="rsm-card rsm-kpi">
					<div class="rsm-eyebrow"><?php esc_html_e( 'Pages tracked', 'rayetun-site-monitor' ); ?></div>
					<div class="rsm-kpi-num" id="rsm-kpi-pages">—</div>
				</div>
				<div class="rsm-card rsm-kpi rsm-kpi-devices">
					<div class="rsm-eyebrow"><?php esc_html_e( 'LCP by device (P75)', 'rayetun-site-monitor' ); ?></div>
					<div id="rsm-kpi-devices"></div>
				</div>
			</div>
		</div>

		<div class="rsm-metrics" id="rsm-metrics"></div>

		<div class="rsm-card rsm-chart-card">
			<div class="rsm-card-head">
				<div>
					<h2 class="rsm-h2" id="rsm-chart-title"><?php esc_html_e( 'P75 trend', 'rayetun-site-monitor' ); ?></h2>
					<p class="rsm-sub" id="rsm-chart-sub"></p>
				</div>
				<div class="rsm-chart-tools">
					<div class="rsm-chips" id="rsm-chart-mode" role="group" aria-label="<?php esc_attr_e( 'Chart type', 'rayetun-site-monitor' ); ?>">
						<button type="button" class="is-active" data-mode="trend"><?php esc_html_e( 'Trend', 'rayetun-site-monitor' ); ?></button>
						<button type="button" data-mode="dist"><?php esc_html_e( 'Distribution', 'rayetun-site-monitor' ); ?></button>
					</div>
					<label class="rsm-toggle" id="rsm-compare-wrap">
						<input type="checkbox" id="rsm-compare">
						<span class="rsm-toggle-ui" aria-hidden="true"></span>
						<?php esc_html_e( 'Compare previous period', 'rayetun-site-monitor' ); ?>
					</label>
					<div class="rsm-chips" id="rsm-chart-metric" role="group" aria-label="<?php esc_attr_e( 'Chart metric', 'rayetun-site-monitor' ); ?>"></div>
				</div>
			</div>
			<div class="rsm-chart" id="rsm-chart"></div>
		</div>

		<div class="rsm-card rsm-table-card">
			<div class="rsm-card-head">
				<div>
					<h2 class="rsm-h2"><?php esc_html_e( 'Pages that need attention', 'rayetun-site-monitor' ); ?></h2>
					<p class="rsm-sub"><?php esc_html_e( 'Slowest pages by P75 LCP, with the element that painted last.', 'rayetun-site-monitor' ); ?></p>
				</div>
				<button type="button" class="rsm-btn rsm-btn-ghost" data-goto="pages"><?php esc_html_e( 'All pages →', 'rayetun-site-monitor' ); ?></button>
			</div>
			<div class="rsm-table-wrap">
				<table class="rsm-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Page', 'rayetun-site-monitor' ); ?></th>
							<th>LCP</th>
							<th>INP</th>
							<th>CLS</th>
							<th><?php esc_html_e( 'LCP element', 'rayetun-site-monitor' ); ?></th>
							<th class="num"><?php esc_html_e( 'Views', 'rayetun-site-monitor' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody id="rsm-slowest"></tbody>
				</table>
			</div>
		</div>
	</section>

	<!-- ── Pages ──────────────────────────────────────────────── -->
	<section class="rsm-panel-view" id="rsm-view-pages" hidden>
		<div class="rsm-card rsm-table-card">
			<div class="rsm-card-head">
				<div>
					<h2 class="rsm-h2"><?php esc_html_e( 'All pages', 'rayetun-site-monitor' ); ?></h2>
					<p class="rsm-sub" id="rsm-pages-sub"></p>
				</div>
				<div class="rsm-head-actions">
				<button type="button" class="rsm-btn rsm-btn-ghost" id="rsm-export-view"><?php esc_html_e( 'Export view (CSV)', 'rayetun-site-monitor' ); ?></button>
				<label class="rsm-search">
					<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="9" cy="9" r="5.5" stroke="currentColor" stroke-width="1.8"/><path d="m13.5 13.5 3 3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
					<span class="screen-reader-text"><?php esc_html_e( 'Filter pages', 'rayetun-site-monitor' ); ?></span>
					<input type="search" id="rsm-page-search" placeholder="<?php esc_attr_e( 'Filter by URL…', 'rayetun-site-monitor' ); ?>">
				</label>
				</div>
			</div>
			<div class="rsm-table-wrap">
				<table class="rsm-table rsm-sortable" id="rsm-pages-table">
					<thead>
						<tr>
							<th data-sort="url"><?php esc_html_e( 'Page', 'rayetun-site-monitor' ); ?></th>
							<th data-sort="LCP" class="is-sorted">LCP</th>
							<th data-sort="INP">INP</th>
							<th data-sort="CLS">CLS</th>
							<th data-sort="FCP">FCP</th>
							<th data-sort="TTFB">TTFB</th>
							<th data-sort="samples" class="num"><?php esc_html_e( 'Views', 'rayetun-site-monitor' ); ?></th>
						</tr>
					</thead>
					<tbody id="rsm-pages"></tbody>
				</table>
			</div>
		</div>
	</section>

	<p class="rsm-footnote">
		<?php esc_html_e( 'P75 = the value 75% of visits are faster than — the same percentile Google uses for Search. Data stays in your database; nothing is sent to third parties.', 'rayetun-site-monitor' ); ?>
	</p>
</div>
