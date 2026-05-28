<?php
/**
 * Email Digest: builds and sends the periodic Site Monitor summary email.
 *
 * @package RayetunSiteMonitor
 */

namespace RayetunSiteMonitor;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Class Email_Digest
 *
 * Sends a branded HTML email summarising site-wide P75 scores
 * with a trend arrow (vs. previous equivalent period).
 */
class Email_Digest {

	/** @var string[] Metrics included in the digest. */
	private const METRICS = array( 'LCP', 'CLS', 'INP', 'FCP', 'TTFB' );

	/**
	 * Send the digest if enabled. Called by Cron::send_digest().
	 *
	 * @return bool True if wp_mail() was called, false if digest is disabled.
	 */
	public function send(): bool {
		if ( ! Settings::get( 'digest_enabled' ) ) {
			return false;
		}

		$to      = Settings::digest_email();
		$freq    = Settings::get( 'digest_frequency' );
		$subject = sprintf(
			'weekly' === $freq
				/* translators: site name */
				? __( 'Weekly Web Vitals Report — %s', 'rayetun-site-monitor' )
				/* translators: site name */
				: __( 'Daily Web Vitals Report — %s', 'rayetun-site-monitor' ),
			get_bloginfo( 'name' )
		);

		$body = $this->build_html();

		add_filter( 'wp_mail_content_type', array( $this, 'set_html_content_type' ) );
		$sent = wp_mail( $to, $subject, $body );
		remove_filter( 'wp_mail_content_type', array( $this, 'set_html_content_type' ) );

		return $sent;
	}

	/** Content-type filter callback. */
	public function set_html_content_type(): string {
		return 'text/html';
	}

	/**
	 * Fetches P75 for all metrics over the last 7 days and prior 7-day period.
	 *
	 * @return array{ current: array, previous: array }
	 */
	private function get_data(): array {
		global $wpdb;
		$table = $wpdb->prefix . RAYETUN_SITE_MONITOR_TABLE;

		$now      = gmdate( 'Y-m-d H:i:s' );
		$week_ago = gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) );
		$two_ago  = gmdate( 'Y-m-d H:i:s', strtotime( '-14 days' ) );

		$current  = array();
		$previous = array();

		foreach ( self::METRICS as $metric ) {
			$current[ $metric ]  = $this->p75( $table, $metric, $week_ago, $now );
			$previous[ $metric ] = $this->p75( $table, $metric, $two_ago, $week_ago );
		}

		return array( 'current' => $current, 'previous' => $previous );
	}

	/**
	 * Calculates P75 for a metric within a time window.
	 *
	 * @param string $table  Full table name.
	 * @param string $metric Metric key.
	 * @param string $from   Window start (MySQL datetime).
	 * @param string $to     Window end (MySQL datetime).
	 * @return float|null
	 */
	private function p75( string $table, string $metric, string $from, string $to ): ?float {
		global $wpdb;

		$count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE metric_name = %s AND recorded_at >= %s AND recorded_at < %s',
				$table, $metric, $from, $to
			)
		);

		if ( 0 === $count ) { return null; }

		$offset = max( 0, (int) ceil( $count * 0.75 ) - 1 );

		return (float) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT metric_value FROM %i WHERE metric_name = %s AND recorded_at >= %s AND recorded_at < %s ORDER BY metric_value ASC LIMIT 1 OFFSET %d',
				$table, $metric, $from, $to, $offset
			)
		);
	}

	/**
	 * Returns a formatted value string for a metric.
	 *
	 * @param string     $metric Metric key.
	 * @param float|null $value  Raw value.
	 * @return string
	 */
	private function fmt( string $metric, ?float $value ): string {
		if ( null === $value ) { return '—'; }
		if ( 'CLS' === $metric ) { return number_format( $value, 3 ); }
		$ms = (int) round( $value );
		return $ms >= 1000 ? number_format( $ms / 1000, 2 ) . 's' : $ms . 'ms';
	}

	/**
	 * Returns Good / Needs Work / Poor based on Google thresholds.
	 *
	 * @param string     $metric Metric key.
	 * @param float|null $value  P75 value.
	 * @return string  'good' | 'ni' | 'poor' | 'na'
	 */
	private function rating( string $metric, ?float $value ): string {
		if ( null === $value ) { return 'na'; }
		$t = array(
			'LCP'  => array( 'good' => 2500,  'poor' => 4000  ),
			'CLS'  => array( 'good' => 0.1,   'poor' => 0.25  ),
			'INP'  => array( 'good' => 200,   'poor' => 500   ),
			'FCP'  => array( 'good' => 1800,  'poor' => 3000  ),
			'TTFB' => array( 'good' => 800,   'poor' => 1800  ),
		)[ $metric ] ?? null;

		if ( ! $t ) { return 'na'; }
		if ( $value <= $t['good'] ) { return 'good'; }
		if ( $value <= $t['poor'] ) { return 'ni'; }
		return 'poor';
	}

	/**
	 * Returns a trend arrow + colour for current vs previous value.
	 *
	 * Lower is better for timing metrics; lower CLS is also better.
	 *
	 * @param float|null $current  Current P75.
	 * @param float|null $previous Previous P75.
	 * @return string HTML snippet.
	 */
	private function trend( ?float $current, ?float $previous ): string {
		if ( null === $current || null === $previous || 0.0 === $previous ) {
			return '<span style="color:#9ca3af">—</span>';
		}
		$diff_pct = ( ( $current - $previous ) / $previous ) * 100;
		if ( abs( $diff_pct ) < 2 ) {
			return '<span style="color:#6b7280">→ stable</span>';
		}
		// For all CWV metrics, lower = better.
		if ( $diff_pct < 0 ) {
			return sprintf( '<span style="color:#059669">↓ %.0f%% better</span>', abs( $diff_pct ) );
		}
		return sprintf( '<span style="color:#dc2626">↑ %.0f%% worse</span>', $diff_pct );
	}

	/**
	 * Builds the full HTML email body.
	 *
	 * @return string
	 */
	private function build_html(): string {
		$data      = $this->get_data();
		$current   = $data['current'];
		$previous  = $data['previous'];
		$site_name = esc_html( get_bloginfo( 'name' ) );
		$site_url  = esc_url( home_url( '/' ) );
		$dash_url  = admin_url( 'admin.php?page=rayetun-site-monitor' ); // escaped with esc_url() at point of output
		$date_from = date_i18n( get_option( 'date_format' ), strtotime( '-7 days' ) );
		$date_to   = date_i18n( get_option( 'date_format' ) );

		$rating_styles = array(
			'good' => 'background:#ecfdf5;color:#059669;border:1px solid #a7f3d0',
			'ni'   => 'background:#fffbeb;color:#d97706;border:1px solid #fde68a',
			'poor' => 'background:#fef2f2;color:#dc2626;border:1px solid #fecaca',
			'na'   => 'background:#f3f4f6;color:#9ca3af;border:1px solid #e5e7eb',
		);
		$rating_labels = array( 'good' => 'Good', 'ni' => 'Needs Work', 'poor' => 'Poor', 'na' => 'No Data' );

		$metric_rows = '';
		foreach ( self::METRICS as $metric ) {
			$val     = $current[ $metric ];
			$prev    = $previous[ $metric ];
			$r       = $this->rating( $metric, $val );
			$r_style = $rating_styles[ $r ];
			$r_label = $rating_labels[ $r ];

			$metric_rows .= sprintf(
				'<tr>
					<td style="%s">%s</td>
					<td style="%s">%s</td>
					<td style="%s"><span style="%s">%s</span></td>
					<td style="%s">%s</td>
				</tr>',
				// phpcs:ignore WordPress.Security.EscapeOutput — all values are esc_attr/esc_html below.
				esc_attr( 'padding:12px 16px;border-bottom:1px solid #f3f4f6;font-size:13px;font-weight:600;color:#111827' ),
				esc_html( $metric ),
				esc_attr( 'padding:12px 16px;border-bottom:1px solid #f3f4f6;font-size:22px;font-weight:700;color:#111827;font-family:monospace' ),
				esc_html( $this->fmt( $metric, $val ) ),
				esc_attr( 'padding:12px 16px;border-bottom:1px solid #f3f4f6' ),
				esc_attr( 'display:inline-block;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;text-transform:uppercase;' . $r_style ),
				esc_html( $r_label ),
				esc_attr( 'padding:12px 16px;border-bottom:1px solid #f3f4f6;font-size:12px' ),
				wp_kses( $this->trend( $val, $prev ), array( 'span' => array( 'style' => array() ) ) )
			);
		}

		// Define the HTML tags permitted in our pre-escaped email rows.
		$cwv_email_kses = array(
			'tr'   => array(),
			'td'   => array( 'style' => array() ),
			'span' => array( 'style' => array() ),
		);

		ob_start();
		?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo esc_html( $site_name ); ?> — Web Vitals Report</title></head>
<body style="margin:0;padding:0;background:#f9fafb;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f9fafb;padding:32px 16px">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%">

	<!-- Header -->
	<tr><td style="background:linear-gradient(135deg,#6366f1,#0ea5e9);border-radius:12px 12px 0 0;padding:28px 32px">
		<table width="100%" cellpadding="0" cellspacing="0">
		<tr>
			<td>
				<p style="margin:0 0 4px;font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.7)">
					<?php echo esc_html( $site_name ); ?>
				</p>
				<h1 style="margin:0;font-size:22px;font-weight:700;color:#fff">
					<?php esc_html_e( 'Weekly Web Vitals Report', 'rayetun-site-monitor' ); ?>
				</h1>
				<p style="margin:6px 0 0;font-size:12px;color:rgba(255,255,255,.7)">
					<?php
					echo esc_html( sprintf(
						/* translators: 1: start date, 2: end date */
						__( '%1$s – %2$s · P75 Real-User Data', 'rayetun-site-monitor' ),
						$date_from,
						$date_to
					) );
					?>
				</p>
			</td>
			<td align="right">
				<div style="width:48px;height:48px;background:rgba(255,255,255,.15);border-radius:50%;display:flex;align-items:center;justify-content:center">
					<span style="font-size:24px">📊</span>
				</div>
			</td>
		</tr>
		</table>
	</td></tr>

	<!-- Body -->
	<tr><td style="background:#fff;padding:0;border-left:1px solid #e5e7eb;border-right:1px solid #e5e7eb">
		<table width="100%" cellpadding="0" cellspacing="0">

			<!-- Intro -->
			<tr><td style="padding:24px 32px 8px">
				<p style="margin:0;font-size:14px;color:#374151;line-height:1.6">
					<?php
					echo esc_html( sprintf(
						/* translators: site url */
						__( "Here's your weekly Core Web Vitals summary for %s. Scores use Google's P75 method — 75%% of real users experienced this performance or better.", 'rayetun-site-monitor' ),
						home_url( '/' )
					) );
					?>
				</p>
			</td></tr>

			<!-- Metrics Table -->
			<tr><td style="padding:16px 32px 24px">
				<table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e5e7eb;border-radius:8px;overflow:hidden">
					<thead>
						<tr style="background:#f9fafb">
							<th style="padding:10px 16px;text-align:left;font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#6b7280;border-bottom:1px solid #e5e7eb"><?php esc_html_e( 'Metric', 'rayetun-site-monitor' ); ?></th>
							<th style="padding:10px 16px;text-align:left;font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#6b7280;border-bottom:1px solid #e5e7eb"><?php esc_html_e( 'P75 Value', 'rayetun-site-monitor' ); ?></th>
							<th style="padding:10px 16px;text-align:left;font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#6b7280;border-bottom:1px solid #e5e7eb"><?php esc_html_e( 'Rating', 'rayetun-site-monitor' ); ?></th>
							<th style="padding:10px 16px;text-align:left;font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#6b7280;border-bottom:1px solid #e5e7eb"><?php esc_html_e( 'vs Last Week', 'rayetun-site-monitor' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php echo wp_kses( $metric_rows, $cwv_email_kses ); ?>
					</tbody>
				</table>
			</td></tr>

			<!-- CTA -->
			<tr><td style="padding:0 32px 32px;text-align:center">
				<a href="<?php echo esc_url( $dash_url ); ?>"
				   style="display:inline-block;padding:12px 28px;background:linear-gradient(135deg,#6366f1,#4f46e5);color:#fff;font-size:14px;font-weight:600;text-decoration:none;border-radius:8px;box-shadow:0 2px 8px rgba(99,102,241,.3)">
					<?php esc_html_e( 'View Full Dashboard →', 'rayetun-site-monitor' ); ?>
				</a>
			</td></tr>

		</table>
	</td></tr>

	<!-- Footer -->
	<tr><td style="background:#f9fafb;border:1px solid #e5e7eb;border-top:none;border-radius:0 0 12px 12px;padding:16px 32px;text-align:center">
		<p style="margin:0;font-size:11px;color:#9ca3af">
			<?php
			echo wp_kses(
				sprintf(
					/* translators: 1: site name, 2: settings URL */
					__( 'Sent by Rayetun Site Monitor on %1$s · <a href="%2$s" style="color:#6366f1">Manage email settings</a>', 'rayetun-site-monitor' ),
					esc_html( $site_name ),
					esc_url( admin_url( 'admin.php?page=rayetun-site-monitor-settings' ) )
				),
				array( 'a' => array( 'href' => array(), 'style' => array() ) )
			);
			?>
		</p>
	</td></tr>

</table>
</td></tr>
</table>
</body>
</html>
		<?php
		return ob_get_clean();
	}
}
