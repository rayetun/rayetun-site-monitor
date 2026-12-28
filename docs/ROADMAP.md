# Rayetun Site Monitor — Roadmap

Positioning: **the self-hosted, privacy-first RUM dashboard for WordPress.** Data never leaves the site; no account, no API key, no SaaS. Competitors on WordPress.org either pull Google's CrUX/PSI data (only for sites with enough Chrome traffic, 28-day lag), send data to their own servers, or stop at basic cards and a worst-pages table. Paid RUM tools (DebugBear, RUMvision, SpeedCurve, CoreDash, Cloudflare Web Analytics) differentiate with **attribution** — LCP sub-parts, INP phase breakdown with the script responsible, CLS culprits — and with segmentation and alerting. That is where this plugin should grow.

Status key: ✅ shipped · 🚧 in progress · 🔜 next · 💡 later

---

## Shipped

| Version | Highlights |
|---|---|
| 1.0.0 | Real-user LCP/CLS/INP/FCP/TTFB, P75 dashboard, per-page table, LCP element, PSI lab test, CSV export, Posts/Pages column, WP dashboard widget, Site Health tests, weekly digest, threshold alerts + webhook |
| 1.0.1 | URL skip rules, bot filtering, test-webhook button |
| 1.1.0 🚧 | SaaS dashboard redesign (assessment gauge, delta vs previous period, P75 trend chart with rating bands, sortable/searchable pages, device split, 24h range), `Stats` engine (histogram P75, Pages tab N+1 removed), local-time window fix, settings JS moved to an enqueued file, i18n for all dashboard strings, WordPress.org **Live Preview** with seeded demo data, new screenshots. **Polish:** distribution histogram per metric, compare-to-previous-period overlay, saved views (browser storage), CSV export of the Pages table as shown, dark mode. **Tech debt cleared:** widget/Site Health/alerts/digest/cron all on `Stats` (one P75 implementation, site-local time everywhere), Posts column batched to 3 queries per screen, dead code removed, autoloader handles `Foo_Bar` classes, unit tests (`php tests/run.php`) |

---

## 1.2 — Attribution ("tell me *why*")  🔜

The biggest gap versus paid tools. Everything is collected in the browser with native APIs — no new dependency.

| # | Feature | Notes |
|---|---|---|
| A-1 | **LCP sub-parts**: TTFB → resource load delay → resource load duration → element render delay | From `navigation` + `resource` timing of the LCP element URL. Show a stacked bar per page: instantly tells whether to fix the server, preload the image, compress it, or unblock rendering. |
| A-2 | **INP phase breakdown**: input delay / processing / presentation delay + **interaction target selector** | Event Timing API (`interactionId`). |
| A-3 | **INP script attribution via Long Animation Frames (LoAF)** | `PerformanceObserver('long-animation-frame')` → `scripts[].sourceURL`, map URL → plugin/theme slug (`/wp-content/plugins/<slug>/`). "WooCommerce cart fragments caused 61% of slow interactions." Chromium-only; degrade silently. Killer feature for WordPress specifically. |
| A-4 | **CLS culprit element** | Largest shift source node from `layout-shift` entries. |
| A-5 | Schema: new nullable `attribution` JSON column (dbDelta) | Keep rows narrow; only on the worst event per view. |
| A-6 | Page drill-down drawer | Click a page → its own trend, device split, sub-part bars, top elements/scripts. |

## 1.3 — Signal quality & privacy  🔜

| # | Feature | Notes |
|---|---|---|
| R-1 | **Sampling rate** setting (1–100 %) | High-traffic sites; decided once per view in the browser. |
| R-2 | **Exclude logged-in users / roles** (default: exclude administrators) | Admin-bar pages skew data today. |
| R-3 | **Cache-safe beacon** | Page caches serve stale `wp_rest` nonces after 24 h → 403s. Switch to a signed, non-user nonce or a nonce-less endpoint with rate limiting + origin check. |
| R-4 | **URL normalisation** | Strip tracking params (`utm_*`, `fbclid`, `gclid`), unify trailing slash; optional template grouping (all `/product/*` = "Product page"). |
| R-5 | **Retention setting** (7 / 30 / 90 / 180 days) + daily roll-up table | Keep raw rows short; keep daily P75 per page/metric/device for long history and fast queries. |
| R-6 | Composite index `(metric_name, recorded_at, device_type)` | Query speed on large sites. |
| R-7 | Navigation type segment | Exclude/compare back-forward cache restores and prerender. |
| R-8 | **Connection type & browser segments** | Beacon sends `navigator.connection.effectiveType` + a coarse browser family; new nullable columns land in the same dbDelta migration as A-5 so the schema changes once. Dashboard gets two more segment filters. |

## 1.4 — Workflow & integrations  💡

| # | Feature | Notes |
|---|---|---|
| W-1 | **Deploy / change annotations** on the trend chart | Auto-log plugin/theme updates and activations (`upgrader_process_complete`, `activated_plugin`) + manual notes. "LCP got worse the day you updated Plugin X." |
| W-2 | Regression alerts (week-over-week P75 change), not only fixed thresholds | Plus alert cooldown / digest of alerts. |
| W-3 | Native Slack / Discord / Microsoft Teams formats + generic webhook | |
| W-4 | **CrUX comparison** (optional API key) | Show Google's 28-day field P75 next to your own; CrUX History API for 40-week trend. Documented external service. |
| W-5 | Scheduled PSI lab runs for the top N pages | Weekly, stored, charted. |
| W-6 | WP-CLI: `wp rayetun-site-monitor stats|export|purge` | |
| W-7 | REST read API for headless dashboards / Looker Studio | Application-password auth. |
| W-8 | Block editor sidebar panel: page's vitals while editing | Reuses the column data. |
| W-9 | Multisite network dashboard | |

## 1.5 — Dashboard polish (remainder)  💡

Most of the original 1.5 list shipped early in 1.1.0. What is left needs a decision first:

- **Country segment** — needs a GeoIP decision: a bundled database (size, licence, update cadence) vs. a CDN header (`CF-IPCountry`, only behind Cloudflare). Either way it touches the privacy section of the readme.
- **Read-only snapshot link** — needs a public, unauthenticated endpoint. Requires a security review first: signed expiring token, no PII in the payload, rate limiting, revocation.
- **Custom date ranges for compare** — 1.1.0 compares against the previous equal window. Arbitrary ranges only become useful once R-5 keeps more than 30 days.

---

## Possible Pro add-on (separate plugin, Freemius)

Keep the free plugin fully functional (WordPress.org guideline 5 — no trialware). Candidate Pro-only features: LoAF script attribution report (A-3), long retention + roll-ups beyond 90 days (R-5), scheduled PSI (W-5), multisite network view (W-9), white-label PDF reports for agencies, multiple alert channels with per-page rules.

---

## Technical debt

Cleared in 1.1.0. Keep this list honest as new debt appears:

- `Stats::p75_by()` is histogram-based (within one bucket of exact). Fine for dashboards and alerts; if a user ever reports a mismatch with CrUX, revisit bucket widths in `Stats::BUCKETS`.
- Unit tests run without WordPress (`php tests/run.php`). Add a WP integration suite (wp-env + PHPUnit) when the schema migration in 1.2 lands.
