<?php
/**
 * Alert Thresholds: daily P75 check that emails admin when metrics degrade.
 *
 * @package RayetunSiteMonitor
 */

namespace RayetunSiteMonitor;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Class Alerts
 *
 * Runs once daily via WP-Cron. Compares each tracked page's P75 scores
 * against the user-configured thresholds and sends one consolidated email
 * listing every violation found.
 */
class Alerts {

	/** @var string[] Metrics to check. */
	private const METRICS = array( 'LCP', 'CLS', 'INP', 'FCP', 'TTFB' );

	/**
	 * Run the alert check. Called by Cron::check_alerts().
	 *
	 * @return bool True if an alert email was sent.
	 */
	public function check(): bool {
		if ( ! Settings::get( 'alerts_enabled' ) ) {
			return false;
		}

		$violations = $this->find_violations();

		if ( empty( $violations ) ) {
			return false;
		}

		$this->dispatch_webhook( $violations );
		return $this->send_alert( $violations );
	}

	/**
	 * Finds URLs whose P75 over the last 24 hours exceeds a configured threshold.
	 * One grouped query per metric (histogram P75, see Stats::p75_by()).
	 *
	 * @return array[] Array of violation records.
	 */
	private function find_violations(): array {
		$cutoff     = Stats::days_ago( 1 );
		$thresholds = Settings::alert_thresholds();
		$violations = array();

		foreach ( self::METRICS as $metric ) {
			$threshold = $thresholds[ $metric ] ?? null;
			if ( null === $threshold ) { continue; }

			foreach ( Stats::p75_by( $metric, $cutoff, Stats::OPEN_END, 'all', 'page_url' ) as $url => $row ) {
				if ( $row['p75'] > $threshold ) {
					$violations[] = array(
						'url'       => (string) $url,
						'metric'    => $metric,
						'value'     => (float) $row['p75'],
						'threshold' => $threshold,
					);
				}
			}
		}

		return $violations;
	}



	/**
	 * Formats a raw metric value for display.
	 *
	 * @param string $metric Metric key.
	 * @param float  $value  Raw value.
	 * @return string
	 */
	private function fmt( string $metric, float $value ): string {
		if ( 'CLS' === $metric ) { return number_format( $value, 3 ); }
		$ms = (int) round( $value );
		return $ms >= 1000 ? number_format( $ms / 1000, 2 ) . 's' : $ms . 'ms';
	}

	/**
	 * Content-type filter callback — used so remove_filter() can reference it by name.
	 *
	 * @return string
	 */
	public function html_content_type(): string {
		return 'text/html';
	}

	/**
	 * Fires a JSON POST to the configured webhook URL (if enabled).
	 * Uses non-blocking so it never delays the cron job.
	 * Payload is compatible with Slack Incoming Webhooks, Discord, Make, Zapier,
	 * and any HTTP endpoint that accepts application/json.
	 *
	 * @param array[] $violations List of violation records.
	 */
	private function dispatch_webhook( array $violations ): void {
		if ( ! Settings::get( 'webhook_enabled' ) ) {
			return;
		}

		$url = (string) Settings::get( 'webhook_url' );
		if ( empty( $url ) || ! wp_http_validate_url( $url ) ) {
			return;
		}

		$site     = get_bloginfo( 'name' );
		$dash_url = admin_url( 'admin.php?page=rayetun-site-monitor' );

		// Build a human-readable summary line for Slack/Discord text fallback.
		$lines = array();
		foreach ( $violations as $v ) {
			$lines[] = sprintf(
				'%s %s P75: %s (threshold: %s) — %s',
				$v['metric'],
				$this->fmt( $v['metric'], $v['value'] ),
				$this->fmt( $v['metric'], $v['threshold'] ),
				$v['url']
			);
		}

		$payload = array(
			// Slack-compatible top-level text field.
			'text'       => sprintf(
				'⚠️ *%s* — %d Site Monitor %s exceeded thresholds on *%s*',
				$site,
				count( $violations ),
				count( $violations ) > 1 ? 'metrics' : 'metric',
				$dash_url
			),
			// Structured data for generic/Zapier/Make webhooks.
			'source'     => 'rayetun-site-monitor',
			'site_name'  => $site,
			'site_url'   => get_site_url(),
			'dashboard'  => $dash_url,
			'checked_at' => gmdate( 'c' ),
			'violations' => $violations,
			'summary'    => implode( "\n", $lines ),
		);

		wp_remote_post(
			$url,
			array(
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'        => wp_json_encode( $payload ),
				'timeout'     => 10,
				'blocking'    => false, // fire-and-forget — never delays cron.
				'data_format' => 'body',
			)
		);
	}

	/**
	 * Sends the alert email with all violations.
	 *
	 * @param array[] $violations List of violation records.
	 * @return bool
	 */
	private function send_alert( array $violations ): bool {
		$to        = Settings::alert_email();
		$site_name = get_bloginfo( 'name' );
		$count     = count( $violations );

		$subject = sprintf(
			/* translators: 1: number of issues, 2: site name */
			_n(
				'⚠️ %1$d Site Monitor alert on %2$s',
				'⚠️ %1$d Site Monitor alerts on %2$s',
				$count,
				'rayetun-site-monitor'
			),
			$count,
			$site_name
		);

		$rows = '';
		foreach ( $violations as $v ) {
			$rows .= sprintf(
				'<tr>
					<td style="padding:10px 14px;border-bottom:1px solid #f3f4f6;font-size:12px;color:#374151;max-width:280px;word-break:break-all">
						<a href="%s" style="color:#4f46e5;text-decoration:none">%s</a>
					</td>
					<td style="padding:10px 14px;border-bottom:1px solid #f3f4f6;font-size:12px;font-weight:600;color:#111827">%s</td>
					<td style="padding:10px 14px;border-bottom:1px solid #f3f4f6;font-size:13px;font-weight:700;color:#dc2626;font-family:monospace">%s</td>
					<td style="padding:10px 14px;border-bottom:1px solid #f3f4f6;font-size:12px;color:#6b7280;font-family:monospace">%s</td>
				</tr>',
				esc_url( $v['url'] ),
				esc_html( $v['url'] ),
				esc_html( $v['metric'] ),
				esc_html( $this->fmt( $v['metric'], $v['value'] ) ),
				esc_html( $this->fmt( $v['metric'], $v['threshold'] ) )
			);
		}

		$dash_url  = esc_url( admin_url( 'admin.php?page=rayetun-site-monitor' ) );
		$settings_url = esc_url( admin_url( 'admin.php?page=rayetun-site-monitor-settings' ) );

		$body = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"></head><body style="margin:0;padding:0;background:#f9fafb;font-family:-apple-system,BlinkMacSystemFont,sans-serif">
<table width="100%" cellpadding="0" cellspacing="0" style="padding:32px 16px;background:#f9fafb">
<tr><td align="center">
<table width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%">
	<tr><td style="background:linear-gradient(135deg,#dc2626,#b91c1c);border-radius:10px 10px 0 0;padding:22px 28px">
		<h1 style="margin:0;font-size:18px;font-weight:700;color:#fff">⚠️ ' . esc_html__( 'Site Monitor Alert', 'rayetun-site-monitor' ) . '</h1>
		<p style="margin:4px 0 0;font-size:12px;color:rgba(255,255,255,.8)">' .
			esc_html( sprintf(
				/* translators: 1: count, 2: site name */
				_n( '%1$d metric exceeded your threshold on %2$s', '%1$d metrics exceeded your thresholds on %2$s', $count, 'rayetun-site-monitor' ),
				$count, $site_name
			) ) .
		'</p>
	</td></tr>
	<tr><td style="background:#fff;border:1px solid #e5e7eb;border-top:none;padding:24px 28px">
		<table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e5e7eb;border-radius:8px;overflow:hidden">
			<thead><tr style="background:#fef2f2">
				<th style="padding:9px 14px;text-align:left;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#dc2626;border-bottom:1px solid #fecaca">' . esc_html__( 'Page', 'rayetun-site-monitor' ) . '</th>
				<th style="padding:9px 14px;text-align:left;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#dc2626;border-bottom:1px solid #fecaca">' . esc_html__( 'Metric', 'rayetun-site-monitor' ) . '</th>
				<th style="padding:9px 14px;text-align:left;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#dc2626;border-bottom:1px solid #fecaca">' . esc_html__( 'P75 Value', 'rayetun-site-monitor' ) . '</th>
				<th style="padding:9px 14px;text-align:left;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#dc2626;border-bottom:1px solid #fecaca">' . esc_html__( 'Threshold', 'rayetun-site-monitor' ) . '</th>
			</tr></thead>
			<tbody>' . $rows . '</tbody>
		</table>
		<p style="text-align:center;margin:24px 0 0">
			<a href="' . $dash_url . '" style="display:inline-block;padding:11px 24px;background:#6366f1;color:#fff;font-size:13px;font-weight:600;text-decoration:none;border-radius:8px">' .
				esc_html__( 'View Dashboard →', 'rayetun-site-monitor' ) .
			'</a>
		</p>
	</td></tr>
	<tr><td style="padding:12px 28px;text-align:center">
		<p style="margin:0;font-size:11px;color:#9ca3af">
			<a href="' . $settings_url . '" style="color:#6366f1">' . esc_html__( 'Manage alert settings', 'rayetun-site-monitor' ) . '</a>
		</p>
	</td></tr>
</table>
</td></tr>
</table>
</body></html>';

		add_filter( 'wp_mail_content_type', array( $this, 'html_content_type' ) );
		$sent = wp_mail( $to, $subject, $body );
		remove_filter( 'wp_mail_content_type', array( $this, 'html_content_type' ) );

		return $sent;
	}
}
