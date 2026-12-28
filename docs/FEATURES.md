# Rayetun Site Monitor — Built Feature Reference

Maintenance reference for every shipped feature: what it does, where the code
lives, and what to watch when changing it. Keep this file in step with
`readme.txt` → `== Changelog ==`.

- **Slug:** `rayetun-site-monitor` · **Namespace:** `RayetunSiteMonitor` · **Prefix:** `rayetun_site_monitor_` (PHP/options/hooks), `rayetunSiteMonitor*` (JS globals), `rsm-` / `cwv-` (CSS)
- **Requires:** WordPress 6.2 (for `%i` in `$wpdb->prepare`), PHP 8.0
- **Data:** custom table `{prefix}rayetun_site_monitor_vitals`
- **No external services by default.** The only outbound call is the optional PageSpeed Insights lab test (admin-initiated) and the user-configured alert webhook.

---

## 1. Architecture

```
rayetun-site-monitor.php        bootstrap, constants, autoloader (Foo_Bar → includes/class-foo-bar.php), activation hook
includes/
  class-plugin.php              singleton; wires always-on + admin-only modules
  class-installer.php           dbDelta table, version option, maybe_upgrade(), uninstall()
  class-settings.php            option `rayetun_site_monitor_settings`, sanitizers, URL skip + bot UA helpers
  class-beacon.php              enqueues public/js/beacon.js on the front end + localized config
  class-rest-api.php            POST rayetun-site-monitor/v1/collect (beacon sink)
  class-stats.php               the ONLY P75 implementation: dashboard, column, widget, Site Health, alerts, digest, cron cutoff (1.1.0)
  class-cron.php                retention cleanup, weekly digest, daily alerts
  class-email-digest.php        weekly HTML digest
  class-alerts.php              daily threshold check → email + webhook
  class-site-health.php         Tools → Site Health tests
admin/
  class-admin.php               menu, asset enqueue, AJAX endpoints, posts column, WP dashboard widget, settings save
  views/dashboard.php           SaaS dashboard shell (rendered by JS)
  views/settings.php            settings form
  js/dashboard.js               dashboard controller (vanilla JS, no deps)
  js/settings.js                settings page behaviour (test webhook)
  css/admin.css                 dashboard (`rsm-`) + settings (`cwv-`) styles
public/js/beacon.js             front-end collector
tools/                          NOT shipped: Live Preview seed + blueprint builder, listing screenshot scripts
tests/run.php                   NOT shipped: dependency-free unit tests — `php tests/run.php`
docs/                           NOT shipped: this file + roadmap
.wordpress-org/                 SVN assets: banners, icon, screenshots, blueprints/
```

**Beacon config:** `Beacon::enqueue_beacon()` loads on every front-end page (footer, no dependencies) for all visitors, including logged-in users — there is no sampling or role exclusion yet (Roadmap R-2). The nonce is a `wp_rest` nonce.

**Data flow:** `beacon.js` (visitor browser) → `sendBeacon` URL-encoded POST with `_wpnonce` in the body (sendBeacon cannot set headers) → `Rest_API::collect()` validates nonce, filters bots/skip URLs, inserts one row per metric → `Stats` aggregates for the admin UI.

### Table schema

| column | type | notes |
|---|---|---|
| `id` | bigint PK | |
| `page_url` | varchar | full URL as seen by the visitor |
| `metric_name` | varchar | `LCP` `INP` `CLS` `FCP` `TTFB` |
| `metric_value` | float | ms, CLS unitless |
| `rating` | varchar | `good` / `needs-improvement` / `poor` (computed in the browser) |
| `navigation_type` | varchar | navigate / reload / back-forward / prerender |
| `device_type` | varchar | mobile / tablet / desktop (by viewport width) |
| `lcp_element` | text | JSON `{tag,id,cls,src?,alt?}` on LCP rows only |
| `recorded_at` | datetime | **site local time** (`current_time('mysql')`) |

> **Timezone rule:** `recorded_at` is local time. Every cutoff must be built with `Stats::days_ago()` / `Stats::local()` (which use `wp_date`). Never `gmdate()` against this column. (Fixed in 1.1.0 — earlier versions mixed the two and skewed windows by the UTC offset.)

---

## 2. Data collection (front end)

| Feature | Since | Where | Notes |
|---|---|---|---|
| LCP, CLS, INP, FCP, TTFB collection | 1.0.0 | `public/js/beacon.js` | Native `PerformanceObserver`, no web-vitals dependency. Final values flushed on `visibilitychange`/`pagehide`. |
| Device detection | 1.0.0 | `getDeviceType()` | Viewport width buckets. |
| LCP element attribution | 1.0.0 | `getElementInfo()` | tag/id/first 3 classes; for img/video the pathname of `src`. ≤600 chars JSON. |
| Bot filtering | 1.0.1 | `beacon.js` (`navigator.webdriver`) + `Settings::is_bot_ua()` (server) | Server returns `202 {skipped:'bot'}` so beacons never retry. |
| URL skip rules | 1.0.1 | Settings → *URL Filtering* (`skip_urls`) | Glob on path+query, `*` wildcard, max 50 lines × 200 chars. Checked in both browser (`skipPatterns`) and server. |

**REST endpoint:** `POST /wp-json/rayetun-site-monitor/v1/collect` — public (`permission_callback` = nonce check), every arg has a schema sanitizer. Watch the page-cache caveat: a cached page can serve an expired nonce (>24 h); see Roadmap R-3.

---

## 3. Admin dashboard (Site Monitor menu) — redesigned in 1.1.0

Shell: `admin/views/dashboard.php`. All rendering: `admin/js/dashboard.js`. Data: two AJAX actions (nonce `rayetun_site_monitor_admin`, cap `manage_options`).

| UI block | Data source | Notes |
|---|---|---|
| Top bar: brand, live dot + "last beacon X ago", Overview/Pages tabs, device segment (All/Mobile/Desktop), range segment (24h/7d/14d/30d), **dark-mode toggle**, refresh, ⋯ menu (Export CSV, Settings, Clear data) | `overview.meta` | Range values are whitelisted server-side (`Admin::read_filters`: 1, 7, 14, 30). |
| **Core Web Vitals assessment** card: semicircle gauge of % good experiences, Passed/Needs attention verdict, LCP/INP/CLS pills | `overview.assessment`, `overview.summary` | "Passed" = LCP, INP and CLS all rated good at P75 (INP skipped if no interactions recorded). |
| KPI tiles: page views measured (= TTFB rows), pages tracked, LCP by device bars | `overview.meta`, `overview.devices.LCP` | |
| 5 metric cards: P75, rating pill, **delta vs previous equal period**, sparkline (daily P75), good/NI/poor distribution, sample count. Click selects the chart metric. | `overview.summary`, `overview.trend` | Previous period uses histogram P75. |
| **P75 trend chart** (SVG): daily P75, good/NI/poor bands, threshold lines, hover tooltip, metric chips | `overview.trend[metric]` | Hand-rolled SVG, no chart library. Redraws on resize. |
| **Compare previous period** toggle: dashed overlay of the previous equal window, stretched day-for-day onto the same x-axis; tooltip shows both values | `overview.trend_prev[metric]` | Only for Trend mode. Previous window = same length immediately before (needs ≥2 days of data there). |
| **Distribution** mode (Trend \| Distribution switch): histogram of every reading, bars coloured by Google rating, dashed P75 marker, % on the y-axis | `overview.dist[metric]` = `{width, bins[]}` | `Stats::distribution()`, bins from `Stats::DIST_BINS` (LCP 250 ms to 8 s, INP 25 ms to 1 s, CLS 0.02 to 0.5, FCP 200 ms to 6 s, TTFB 100 ms to 3 s); last bin is open-ended. |
| **Pages that need attention**: top 10 by P75 LCP (≥2 samples) with INP & CLS P75, LCP element badge, views, *Lab test* button | `overview.slowest` | Lab test → `rayetun_site_monitor_fetch_psi` (see §6). |
| **Pages tab**: all pages × 5 metrics P75 pills, URL filter, sortable columns | `rayetun_site_monitor_get_pages` | Capped at 500 URLs. 5 grouped queries total (was 2 × URLs × 5 before 1.1.0). |
| **Export view (CSV)** on the Pages tab: exactly the rows on screen (filter + sort), P75 per metric + views | client-side `Blob`, no request | UTF-8 BOM so Excel opens it correctly. Different from ⋯ → Export CSV, which dumps raw rows. |
| **Saved view**: range, device, tab, chart metric, chart mode, compare, sort, dark mode | `localStorage['rayetunSiteMonitorView']` | Per browser, never sent to the server. Values are re-validated on load; corrupt or blocked storage falls back to defaults. |
| Empty state, skeleton loader, toast notifications | — | |

### P75 engine (`includes/class-stats.php`)

- `Stats::exact()` — true P75: `COUNT` then `ORDER BY metric_value LIMIT 1 OFFSET ceil(n·0.75)−1`, plus rating distribution. Used for headline numbers.
- `Stats::p75_by()` — one query returns a histogram per group (`ROUND(value / bucket)`), PHP walks the cumulative counts. Buckets: LCP/FCP 50 ms, TTFB 25 ms, INP 8 ms, CLS 0.005. Used for daily trend, per page, per device, previous period.
- `Stats::overview()` / `Stats::pages()` — payload builders for the two AJAX endpoints.
- `Stats::p75_from_histogram()` — the pure bucket walk behind `p75_by()`; unit-tested.
- `Stats::distribution()` — fixed-width display histogram for the Distribution chart.
- **Rule:** never write a new P75 query. Use `exact()` for one number, `p75_by()` for many.
- SQL is portable to the Playground SQLite driver (no `CAST … UNSIGNED`, no `FLOOR`-dependent casts, no window functions).

---

## 4. Other admin surfaces

| Feature | Where | Notes |
|---|---|---|
| Posts/Pages list **Web Vitals column** | `Admin::render_vitals_column()` | LCP/INP/CLS P75 (30 days) for the post's permalink, bar + chip, sample count, PSI link. Styles via `wp_add_inline_style` (registered handle). Exact match on permalink — query strings/trailing-slash variants are counted separately. **Batched:** the first cell runs 3 grouped queries (`Admin::column_p75()`), every other row reads from memory. |
| **WP Dashboard widget** | `Admin::render_dashboard_widget()` | LCP/INP/CLS P75 last 7 days vs prior 7 days via `Stats::exact()`. All labels translatable; no inline style attributes. |
| **Site Health tests** | `includes/class-site-health.php` | "data available" + one test per Core Web Vital, P75 last 7 days. |
| **CSV export** | `Admin::ajax_export_csv()` | GET with separate nonce `rayetun_site_monitor_export_csv`; honours range + device; max 50 000 rows. |
| **Clear all data** | `Admin::ajax_clear_data()` | `TRUNCATE` via `%i`. Confirm dialog in JS. |

---

## 5. Settings (`Site Monitor → Settings`)

Option `rayetun_site_monitor_settings` (array), saved on `admin_init` with nonce `rayetun_site_monitor_save_settings`; all fields pass `Settings::sanitize()`.

| Setting | Effect |
|---|---|
| Digest on/off, frequency, recipient | `Cron` event → `Email_Digest::send()`; rescheduled on save |
| Alerts on/off, recipient, per-metric thresholds | Daily `Alerts::check()` — P75 per URL over 24 h vs thresholds |
| Webhook on/off + URL + **Send test payload** button | Slack-compatible JSON; test via `rayetun_site_monitor_test_webhook` (nonce + cap). JS lives in `admin/js/settings.js` (1.1.0; was inline in 1.0.1). |
| PSI API key (optional) | Raises PageSpeed Insights quota |
| URL skip rules | See §2 |

Retention is fixed at **30 days** (`Cron::RETENTION_DAYS`) — see Roadmap R-5.

---

## 6. External services

| Service | When | Data sent |
|---|---|---|
| Google PageSpeed Insights API | Only when an admin clicks *Lab test* | The page URL (+ API key if set). Result cached 1 h in a transient. |
| User's webhook | Daily alert with violations, or the test button | Site name/URL, violating URLs + P75 values |

Both are documented in `readme.txt → == External Services ==`. Any new outbound call **must** be added there before release.

---

## 7. WordPress.org listing assets

| Asset | Path | Notes |
|---|---|---|
| Banners | `.wordpress-org/banner-1544x500.png`, `banner-772x250.png` | PNG only — SVG banners are ignored by WP.org. The 1544 PNG has a manual text-spacing fix: **never regenerate it over the top**. |
| Icon | `icon.svg` + `icon-256x256.png` | |
| Screenshots | `screenshot-N.png` | Filenames must have no spaces. Count/order must match `== Screenshots ==` captions. |
| **Live Preview** | `.wordpress-org/blueprints/blueprint.json` | Built by `php tools/build-blueprint.php` from `tools/demo-setup/seed.php`. Installs the plugin **from WordPress.org** (released version), logs in, seeds a "Northwind Coffee Roasters" demo + 30 days of synthetic vitals, lands on the dashboard. Must stay < 100 KB. After the first deploy a committer must switch the preview to *public* in the plugin's Advanced view. |

Deploy: GitHub Actions — `release: published` → `10up/action-wordpress-plugin-deploy`; pushes to `main` touching `.wordpress-org/**` → asset-only update (refuses when code is ahead of SVN trunk, so asset changes that accompany code ship with the release). `.distignore` is git-ignored, so the deploy action falls back to `git archive`; the committed **`.gitattributes` `export-ignore`** rules are what keep `tools/`, `docs/`, `design/`, `.github/` and `.wordpress-org/` out of SVN trunk. Add any new dev-only folder there.

---

## 8. Release checklist

1. Bump `Version:` header **and** `RAYETUN_SITE_MONITOR_VERSION` in `rayetun-site-monitor.php`; `Stable tag` in `readme.txt`.
2. Changelog + Upgrade Notice in `readme.txt`; update this file.
3. `php tests/run.php`; `php -l` every PHP file; `node -c` every JS file; Plugin Check plugin on a test site.
4. No inline `<script>`/`<style>` in views; every AJAX handler = nonce + `manage_options`; escape late; `prepare()` with `%i`.
5. If the seed or blueprint changed: `php tools/build-blueprint.php` and test the preview (see `tools/`).
6. Commit, push `main`, draft GitHub release `vX.Y.Z` → publish → Actions deploys to SVN.
