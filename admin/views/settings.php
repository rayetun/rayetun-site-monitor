<?php
/**
 * Settings page view.
 *
 * @package RayetunSiteMonitor
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$cwv_s        = \RayetunSiteMonitor\Settings::all();
$cwv_saved    = isset( $_GET['saved'] ) && '1' === $_GET['saved']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$cwv_adm_mail = get_option( 'admin_email' ); // escaped with esc_attr() at point of output below
?>
<div class="wrap cwv-settings-wrap">

	<div class="cwv-settings-header">
		<h1 class="cwv-settings-title">
			<?php esc_html_e( 'Rayetun Site Monitor — Settings', 'rayetun-site-monitor' ); ?>
		</h1>
		<p class="cwv-settings-sub"><?php esc_html_e( 'Configure email digests, performance alerts, and notification preferences.', 'rayetun-site-monitor' ); ?></p>
	</div>

	<?php if ( $cwv_saved ) : ?>
	<div class="notice notice-success is-dismissible cwv-saved-notice">
		<p><strong><?php esc_html_e( '✓ Settings saved successfully.', 'rayetun-site-monitor' ); ?></strong></p>
	</div>
	<?php endif; ?>

	<form method="post" action="">
		<?php wp_nonce_field( 'rayetun_site_monitor_save_settings', 'rayetun_site_monitor_settings_nonce' ); ?>

		<div class="cwv-settings-grid">

			<!-- ── Email Digest ─────────────────────────────────────── -->
			<div class="cwv-settings-card">
				<div class="cwv-card-header">
					<div class="cwv-card-icon" style="background:#eef2ff;color:#6366f1">
						<svg viewBox="0 0 20 20" fill="none"><path d="M2 4h16v12H2z" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M2 4l8 7 8-7" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
					</div>
					<div>
						<h2><?php esc_html_e( 'Email Digest', 'rayetun-site-monitor' ); ?></h2>
						<p><?php esc_html_e( 'Receive a scheduled summary of your site-wide P75 scores with trend arrows.', 'rayetun-site-monitor' ); ?></p>
					</div>
					<label class="cwv-toggle" title="<?php esc_attr_e( 'Enable email digest', 'rayetun-site-monitor' ); ?>">
						<input type="checkbox" name="digest_enabled" value="1" <?php checked( $cwv_s['digest_enabled'] ); ?>>
						<span class="cwv-toggle-slider"></span>
					</label>
				</div>

				<div class="cwv-card-body">
					<div class="cwv-field-row">
						<label for="cwv_digest_email"><?php esc_html_e( 'Send to', 'rayetun-site-monitor' ); ?></label>
						<input type="email" id="cwv_digest_email" name="digest_email"
							value="<?php echo esc_attr( $cwv_s['digest_email'] ); ?>"
							placeholder="<?php echo esc_attr( $cwv_adm_mail ); ?>"
							class="regular-text cwv-input">
						<p class="description"><?php esc_html_e( 'Leave blank to use the admin email address.', 'rayetun-site-monitor' ); ?></p>
					</div>

					<div class="cwv-field-row">
						<label><?php esc_html_e( 'Frequency', 'rayetun-site-monitor' ); ?></label>
						<div class="cwv-radio-group">
							<label class="cwv-radio">
								<input type="radio" name="digest_frequency" value="weekly"
									<?php checked( $cwv_s['digest_frequency'], 'weekly' ); ?>>
								<span>
									<strong><?php esc_html_e( 'Weekly', 'rayetun-site-monitor' ); ?></strong>
									<em><?php esc_html_e( 'Every Monday', 'rayetun-site-monitor' ); ?></em>
								</span>
							</label>
							<label class="cwv-radio">
								<input type="radio" name="digest_frequency" value="daily"
									<?php checked( $cwv_s['digest_frequency'], 'daily' ); ?>>
								<span>
									<strong><?php esc_html_e( 'Daily', 'rayetun-site-monitor' ); ?></strong>
									<em><?php esc_html_e( 'Every morning', 'rayetun-site-monitor' ); ?></em>
								</span>
							</label>
						</div>
					</div>
				</div>
			</div>

			<!-- ── Alert Thresholds ─────────────────────────────────── -->
			<div class="cwv-settings-card">
				<div class="cwv-card-header">
					<div class="cwv-card-icon" style="background:#fef2f2;color:#dc2626">
						<svg viewBox="0 0 20 20" fill="none"><path d="M10 3L2 17h16L10 3z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M10 9v3M10 14v1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
					</div>
					<div>
						<h2><?php esc_html_e( 'Performance Alerts', 'rayetun-site-monitor' ); ?></h2>
						<p><?php esc_html_e( 'Get an email when any page\'s P75 score exceeds these thresholds. Checked daily.', 'rayetun-site-monitor' ); ?></p>
					</div>
					<label class="cwv-toggle" title="<?php esc_attr_e( 'Enable performance alerts', 'rayetun-site-monitor' ); ?>">
						<input type="checkbox" name="alerts_enabled" value="1" <?php checked( $cwv_s['alerts_enabled'] ); ?>>
						<span class="cwv-toggle-slider"></span>
					</label>
				</div>

				<div class="cwv-card-body">
					<div class="cwv-field-row">
						<label for="cwv_alert_email"><?php esc_html_e( 'Alert email', 'rayetun-site-monitor' ); ?></label>
						<input type="email" id="cwv_alert_email" name="alert_email"
							value="<?php echo esc_attr( $cwv_s['alert_email'] ); ?>"
							placeholder="<?php echo esc_attr( $cwv_adm_mail ); ?>"
							class="regular-text cwv-input">
					</div>

					<div class="cwv-thresholds-table">
						<p class="cwv-thresholds-label"><?php esc_html_e( 'Alert when P75 exceeds:', 'rayetun-site-monitor' ); ?></p>
						<?php
						$cwv_threshold_fields = array(
							'alert_lcp'  => array( 'label' => 'LCP',  'unit' => 'ms',    'default' => 4000,  'help' => __( 'Google "Poor" = 4000ms', 'rayetun-site-monitor' ) ),
							'alert_cls'  => array( 'label' => 'CLS',  'unit' => '',      'default' => 0.25,  'help' => __( 'Google "Poor" = 0.25', 'rayetun-site-monitor' ) ),
							'alert_inp'  => array( 'label' => 'INP',  'unit' => 'ms',    'default' => 500,   'help' => __( 'Google "Poor" = 500ms', 'rayetun-site-monitor' ) ),
							'alert_fcp'  => array( 'label' => 'FCP',  'unit' => 'ms',    'default' => 3000,  'help' => __( 'Google "Poor" = 3000ms', 'rayetun-site-monitor' ) ),
							'alert_ttfb' => array( 'label' => 'TTFB', 'unit' => 'ms',    'default' => 1800,  'help' => __( 'Google "Poor" = 1800ms', 'rayetun-site-monitor' ) ),
						);
						foreach ( $cwv_threshold_fields as $cwv_field_key => $cwv_field ) :
						?>
						<div class="cwv-threshold-row">
							<span class="cwv-threshold-metric"><?php echo esc_html( $cwv_field['label'] ); ?></span>
							<div class="cwv-threshold-input-wrap">
								<input type="number" name="<?php echo esc_attr( $cwv_field_key ); ?>"
									value="<?php echo esc_attr( $cwv_s[ $cwv_field_key ] ); ?>"
									min="0" step="<?php echo 'CLS' === $cwv_field['label'] ? '0.01' : '100'; ?>"
									class="small-text cwv-input">
								<?php if ( $cwv_field['unit'] ) : ?>
								<span class="cwv-unit"><?php echo esc_html( $cwv_field['unit'] ); ?></span>
								<?php endif; ?>
							</div>
							<span class="cwv-threshold-help"><?php echo esc_html( $cwv_field['help'] ); ?></span>
						</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

		</div><!-- .cwv-settings-grid -->

		<!-- ── URL Filtering ─────────────────────────────────────────────── -->
		<div class="cwv-settings-card" style="margin-top:20px">
			<div class="cwv-card-header">
				<div class="cwv-card-icon" style="background:#eef2ff;color:#4f46e5">
					<svg viewBox="0 0 20 20" fill="none"><path d="M4 5h12M4 10h12M4 15h12" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><path d="M2 5l1.5 1.5M2 10l1.5 1.5M2 15l1.5 1.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
				</div>
				<div>
					<h2><?php esc_html_e( 'URL Filtering', 'rayetun-site-monitor' ); ?></h2>
					<p><?php esc_html_e( 'Keep noisy pages (previews, checkouts, staging paths) out of your P75. Bots and headless browsers are already filtered automatically.', 'rayetun-site-monitor' ); ?></p>
				</div>
			</div>
			<div class="cwv-card-body">
				<div class="cwv-field-row">
					<label for="cwv_skip_urls"><?php esc_html_e( 'Skip URL patterns', 'rayetun-site-monitor' ); ?></label>
					<textarea id="cwv_skip_urls" name="skip_urls" rows="5" class="large-text code cwv-input"
						placeholder="/checkout/*&#10;/?preview=*&#10;/thank-you"><?php echo esc_textarea( (string) $cwv_s['skip_urls'] ); ?></textarea>
					<p class="description">
						<?php
						echo wp_kses(
							__( 'One pattern per line. Matched against the URL path + query (e.g. <code>/checkout/*</code>, <code>*preview*</code>). Wildcards: <code>*</code> = any characters, <code>?</code> = one character. Enforced in the beacon (saves a request) and again on the server.', 'rayetun-site-monitor' ),
							array( 'code' => array() )
						);
						?>
					</p>
				</div>
			</div>
		</div>

		<!-- ── PageSpeed Insights Integration ──────────────────────────────── -->
		<div class="cwv-settings-card" style="margin-top:20px">
			<div class="cwv-card-header">
				<div class="cwv-card-icon" style="background:#fff7ed;color:#ea580c">
					<svg viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="7" stroke="currentColor" stroke-width="1.4"/><path d="M10 6.5v3.5l2.5 1.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
				</div>
				<div>
					<h2><?php esc_html_e( 'PageSpeed Insights Integration', 'rayetun-site-monitor' ); ?></h2>
					<p><?php esc_html_e( 'Run PSI lab tests from inside the dashboard to compare real-user data against Google\'s lab measurements.', 'rayetun-site-monitor' ); ?></p>
				</div>
			</div>
			<div class="cwv-card-body">
				<div class="cwv-field-row">
					<label for="rsm_psi_api_key"><?php esc_html_e( 'API Key', 'rayetun-site-monitor' ); ?></label>
					<input type="text" id="rsm_psi_api_key" name="psi_api_key"
						value="<?php echo esc_attr( $cwv_s['psi_api_key'] ); ?>"
						placeholder="AIza…"
						class="regular-text cwv-input">
					<p class="description">
						<?php
						echo wp_kses(
							sprintf(
								/* translators: URL to Google API console */
								__( 'Optional but recommended. Get a free key from the <a href="%s" target="_blank" rel="noopener noreferrer">Google Cloud Console</a>. Without a key the API is still accessible but subject to rate limits.', 'rayetun-site-monitor' ),
								'https://developers.google.com/speed/docs/insights/v5/get-started'
							),
							array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) )
						);
						?>
					</p>
				</div>
			</div>
		</div>

		<!-- ── Webhook Notifications ──────────────────────────────────────── -->
		<div class="cwv-settings-card cwv-settings-webhook">
			<div class="cwv-card-header">
				<div class="cwv-card-icon" style="background:#f0fdf4;color:#16a34a">
					<svg viewBox="0 0 20 20" fill="none"><path d="M3 10a7 7 0 1114 0 7 7 0 01-14 0z" stroke="currentColor" stroke-width="1.4"/><path d="M10 7v3l2 2" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><path d="M16 16l2 2" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
				</div>
				<div>
					<h2><?php esc_html_e( 'Webhook Notifications', 'rayetun-site-monitor' ); ?></h2>
					<p><?php esc_html_e( 'Send alerts to Slack, Discord, Make, Zapier, or any HTTP endpoint that accepts a JSON POST.', 'rayetun-site-monitor' ); ?></p>
				</div>
				<label class="cwv-toggle" title="<?php esc_attr_e( 'Enable webhook notifications', 'rayetun-site-monitor' ); ?>">
					<input type="checkbox" name="webhook_enabled" value="1" <?php checked( $cwv_s['webhook_enabled'] ); ?>>
					<span class="cwv-toggle-slider"></span>
				</label>
			</div>

			<div class="cwv-card-body">
				<div class="cwv-field-row">
					<label for="cwv_webhook_url"><?php esc_html_e( 'Webhook URL', 'rayetun-site-monitor' ); ?></label>
					<input type="url" id="cwv_webhook_url" name="webhook_url"
						value="<?php echo esc_attr( $cwv_s['webhook_url'] ); ?>"
						placeholder="https://hooks.slack.com/services/…"
						class="regular-text cwv-input">
					<p class="description">
						<?php
						echo wp_kses(
							__( 'Fired whenever performance alerts are triggered. Works out of the box with <strong>Slack Incoming Webhooks</strong>. For Discord, use a Webhook URL with <code>/slack</code> appended.', 'rayetun-site-monitor' ),
							array( 'strong' => array(), 'code' => array() )
						);
						?>
					</p>
				</div>

				<div class="cwv-field-row">
					<button type="button" id="cwv-test-webhook-btn" class="button">
						<?php esc_html_e( 'Send test payload', 'rayetun-site-monitor' ); ?>
					</button>
					<span id="cwv-test-webhook-result" style="margin-left:12px;font-size:13px"></span>
					<p class="description"><?php esc_html_e( 'Fires a test alert to the URL you have saved. Verify that it appears in Slack/Discord/etc. before relying on real alerts.', 'rayetun-site-monitor' ); ?></p>
				</div>

				<div class="cwv-webhook-payload-preview">
					<p class="cwv-thresholds-label"><?php esc_html_e( 'Payload preview', 'rayetun-site-monitor' ); ?></p>
					<pre class="cwv-code-preview">{
  "source": "rayetun-site-monitor",
  "site_name": "<?php echo esc_html( get_bloginfo( 'name' ) ); ?>",
  "violations": [{ "metric": "LCP", "value": 4820, "threshold": 4000, "url": "https://…" }]
}</pre>
				</div>
			</div>
		</div>
		<script>
		( function () {
			var btn = document.getElementById( 'cwv-test-webhook-btn' );
			if ( ! btn ) { return; }
			var out = document.getElementById( 'cwv-test-webhook-result' );
			btn.addEventListener( 'click', function () {
				btn.disabled = true;
				out.textContent = <?php echo wp_json_encode( __( 'Sending…', 'rayetun-site-monitor' ) ); ?>;
				out.style.color = '#6b7280';
				var body = new URLSearchParams();
				body.append( 'action', 'rayetun_site_monitor_test_webhook' );
				body.append( 'nonce', <?php echo wp_json_encode( wp_create_nonce( 'rayetun_site_monitor_test_webhook' ) ); ?> );
				fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: body.toString()
				} ).then( function ( r ) { return r.json(); } )
				.then( function ( j ) {
					var msg = ( j && j.data && j.data.message ) ? j.data.message : ( j && j.success ? 'OK' : 'Failed' );
					out.textContent = ( j && j.success ? '✓ ' : '⚠ ' ) + msg;
					out.style.color = ( j && j.success ) ? '#16a34a' : '#dc2626';
				} )
				.catch( function () {
					out.textContent = <?php echo wp_json_encode( __( '⚠ Request failed. Check the browser console.', 'rayetun-site-monitor' ) ); ?>;
					out.style.color = '#dc2626';
				} )
				.finally( function () { btn.disabled = false; } );
			} );
		}() );
		</script>

		<div class="cwv-settings-footer">
			<?php submit_button( __( 'Save Settings', 'rayetun-site-monitor' ), 'primary cwv-save-btn', 'submit', false ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=rayetun-site-monitor' ) ); ?>" class="button cwv-back-btn">
				← <?php esc_html_e( 'Back to Dashboard', 'rayetun-site-monitor' ); ?>
			</a>
		</div>

	</form>

</div><!-- .cwv-settings-wrap -->
