<?php
/**
 * Settings view.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings   = get_option( 'wtsa_settings', array() );
$thresholds = get_option( 'wtsa_thresholds', array() );
$active_checkers = get_option( 'wtsa_active_checkers', array() );
$schedule   = get_option( 'wtsa_schedule', array() );

// Get available post types.
$post_types = get_post_types( array( 'public' => true ), 'objects' );
unset( $post_types['attachment'] );

// Get available taxonomies.
$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );

// Get all checkers.
$checkers = WTSA_Core::instance()->get_checkers();

// Check if being used as a partial (in combined view).
$is_partial = isset( $is_partial ) ? $is_partial : false;

// Get server environment info for recommendations.
$server_max_execution_time = (int) ini_get( 'max_execution_time' );
$server_memory_limit       = ini_get( 'memory_limit' );
$server_memory_bytes       = wp_convert_hr_to_bytes( $server_memory_limit );

// Calculate recommended settings based on server capacity.
// Logic: More execution time = can handle larger batches
// Memory: More memory = can handle more concurrent processing
$recommended_batch_size = 5; // Default.
$recommended_timeout    = 10; // Default.

if ( 0 === $server_max_execution_time || $server_max_execution_time >= 120 ) {
	// Unlimited (0) or 120+ seconds - generous settings.
	$recommended_batch_size = 10;
	$recommended_timeout    = 15;
} elseif ( $server_max_execution_time >= 60 ) {
	$recommended_batch_size = 8;
	$recommended_timeout    = 12;
} elseif ( $server_max_execution_time >= 30 ) {
	$recommended_batch_size = 5;
	$recommended_timeout    = 10;
} else {
	// Very short execution time (shared hosting).
	$recommended_batch_size = 3;
	$recommended_timeout    = 8;
}

// Adjust for memory - if low memory, reduce batch size.
if ( $server_memory_bytes < 128 * 1024 * 1024 ) { // < 128 MB
	$recommended_batch_size = min( $recommended_batch_size, 3 );
} elseif ( $server_memory_bytes < 256 * 1024 * 1024 ) { // < 256 MB
	$recommended_batch_size = min( $recommended_batch_size, 5 );
}

// Server environment status.
$exec_time_status = 'good';
$exec_time_class  = 'tsa-status-good';
if ( 0 !== $server_max_execution_time && $server_max_execution_time < 30 ) {
	$exec_time_status = 'low';
	$exec_time_class  = 'tsa-status-warning';
} elseif ( 0 !== $server_max_execution_time && $server_max_execution_time < 60 ) {
	$exec_time_status = 'ok';
	$exec_time_class  = 'tsa-status-ok';
}

$memory_status = 'good';
$memory_class  = 'tsa-status-good';
if ( $server_memory_bytes < 128 * 1024 * 1024 ) {
	$memory_status = 'low';
	$memory_class  = 'tsa-status-warning';
} elseif ( $server_memory_bytes < 256 * 1024 * 1024 ) {
	$memory_status = 'ok';
	$memory_class  = 'tsa-status-ok';
}
?>

<?php if ( ! $is_partial ) : ?>
<div class="wrap tsa-wrap">
	<h1><?php esc_html_e( 'Settings', 'technical-site-auditor' ); ?></h1>
<?php endif; ?>

	<form id="wtsa-settings-form" class="tsa-settings-form">
		<div class="tsa-settings-grid">
			<!-- Server Environment -->
			<div class="tsa-card tsa-card-server-info">
				<h2><?php esc_html_e( 'Server Environment', 'technical-site-auditor' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Your server settings affect how fast the scanner can run. Adjust batch size and timeout based on these values.', 'technical-site-auditor' ); ?>
				</p>

				<table class="form-table tsa-server-info-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'PHP max_execution_time', 'technical-site-auditor' ); ?></th>
						<td>
							<span class="<?php echo esc_attr( $exec_time_class ); ?>">
								<?php
								if ( 0 === $server_max_execution_time ) {
									esc_html_e( 'Unlimited', 'technical-site-auditor' );
								} else {
									printf(
										/* translators: %d: number of seconds */
										esc_html__( '%d seconds', 'technical-site-auditor' ),
										$server_max_execution_time
									);
								}
								?>
							</span>
							<?php if ( 'low' === $exec_time_status ) : ?>
								<p class="description tsa-warning-text">
									<?php esc_html_e( 'Low execution time may cause timeouts. Consider increasing to 60+ seconds in php.ini or contact your host.', 'technical-site-auditor' ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'PHP memory_limit', 'technical-site-auditor' ); ?></th>
						<td>
							<span class="<?php echo esc_attr( $memory_class ); ?>">
								<?php echo esc_html( $server_memory_limit ); ?>
							</span>
							<?php if ( 'low' === $memory_status ) : ?>
								<p class="description tsa-warning-text">
									<?php esc_html_e( 'Low memory may cause issues with large pages. Consider increasing to 256M+ in php.ini or contact your host.', 'technical-site-auditor' ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'PHP Version', 'technical-site-auditor' ); ?></th>
						<td>
							<?php echo esc_html( phpversion() ); ?>
						</td>
					</tr>
				</table>

				<div class="tsa-recommendations">
					<h3><?php esc_html_e( 'Recommended Settings', 'technical-site-auditor' ); ?></h3>
					<p class="description">
						<?php esc_html_e( 'Based on your server configuration:', 'technical-site-auditor' ); ?>
					</p>
					<ul>
						<li>
							<strong><?php esc_html_e( 'Batch Size:', 'technical-site-auditor' ); ?></strong>
							<?php
							printf(
								/* translators: %d: recommended batch size */
								esc_html__( '%d URLs per request', 'technical-site-auditor' ),
								$recommended_batch_size
							);

							$current_batch = isset( $settings['batch_size'] ) ? (int) $settings['batch_size'] : 5;
							if ( $current_batch !== $recommended_batch_size ) :
								?>
								<button type="button" class="button button-small tsa-apply-recommendation" data-field="settings[batch_size]" data-value="<?php echo esc_attr( $recommended_batch_size ); ?>">
									<?php esc_html_e( 'Apply', 'technical-site-auditor' ); ?>
								</button>
							<?php else : ?>
								<span class="tsa-status-good">✓</span>
							<?php endif; ?>
						</li>
						<li>
							<strong><?php esc_html_e( 'Request Timeout:', 'technical-site-auditor' ); ?></strong>
							<?php
							printf(
								/* translators: %d: recommended timeout in seconds */
								esc_html__( '%d seconds', 'technical-site-auditor' ),
								$recommended_timeout
							);

							$current_timeout = isset( $settings['request_timeout'] ) ? (int) $settings['request_timeout'] : 10;
							if ( $current_timeout !== $recommended_timeout ) :
								?>
								<button type="button" class="button button-small tsa-apply-recommendation" data-field="settings[request_timeout]" data-value="<?php echo esc_attr( $recommended_timeout ); ?>">
									<?php esc_html_e( 'Apply', 'technical-site-auditor' ); ?>
								</button>
							<?php else : ?>
								<span class="tsa-status-good">✓</span>
							<?php endif; ?>
						</li>
					</ul>
					<?php if ( $current_batch !== $recommended_batch_size || $current_timeout !== $recommended_timeout ) : ?>
						<p>
							<button type="button" class="button tsa-apply-all-recommendations" data-batch="<?php echo esc_attr( $recommended_batch_size ); ?>" data-timeout="<?php echo esc_attr( $recommended_timeout ); ?>">
								<?php esc_html_e( 'Apply All Recommendations', 'technical-site-auditor' ); ?>
							</button>
						</p>
					<?php endif; ?>
				</div>
			</div>

			<!-- Scan Settings -->
			<div class="tsa-card">
				<h2><?php esc_html_e( 'Scan Settings', 'technical-site-auditor' ); ?></h2>

				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Post Types', 'technical-site-auditor' ); ?></th>
						<td>
							<?php
							$selected_types = isset( $settings['scan_post_types'] ) ? $settings['scan_post_types'] : array( 'post', 'page' );
							foreach ( $post_types as $type ) :
								?>
								<label>
									<input type="checkbox" name="settings[scan_post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, $selected_types, true ) ); ?>>
									<?php echo esc_html( $type->labels->name ); ?>
								</label><br>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Taxonomies', 'technical-site-auditor' ); ?></th>
						<td>
							<?php
							$selected_taxes = isset( $settings['scan_taxonomies'] ) ? $settings['scan_taxonomies'] : array( 'category', 'post_tag' );
							foreach ( $taxonomies as $tax ) :
								?>
								<label>
									<input type="checkbox" name="settings[scan_taxonomies][]" value="<?php echo esc_attr( $tax->name ); ?>" <?php checked( in_array( $tax->name, $selected_taxes, true ) ); ?>>
									<?php echo esc_html( $tax->labels->name ); ?>
								</label><br>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Batch Size', 'technical-site-auditor' ); ?></th>
						<td>
							<input type="number" name="settings[batch_size]" value="<?php echo esc_attr( $settings['batch_size'] ?? 5 ); ?>" min="1" max="20" class="small-text">
							<p class="description"><?php esc_html_e( 'URLs to process per request (1-20). Start with 5, increase if no timeouts.', 'technical-site-auditor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Request Timeout', 'technical-site-auditor' ); ?></th>
						<td>
							<input type="number" name="settings[request_timeout]" value="<?php echo esc_attr( $settings['request_timeout'] ?? 10 ); ?>" min="5" max="30" class="small-text">
							<p class="description"><?php esc_html_e( 'Seconds to wait for each URL (5-30). Lower is faster but may skip slow pages.', 'technical-site-auditor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Exclude URLs', 'technical-site-auditor' ); ?></th>
						<td>
							<?php
							$exclude_urls = isset( $settings['exclude_urls'] ) ? $settings['exclude_urls'] : array();
							$exclude_urls_text = is_array( $exclude_urls ) ? implode( "\n", $exclude_urls ) : '';
							?>
							<textarea name="settings[exclude_urls]" rows="5" class="large-text code" placeholder="*/private/*&#10;*/members/*&#10;https://example.com/landing-page/"><?php echo esc_textarea( $exclude_urls_text ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'URL patterns to exclude from scanning. One pattern per line.', 'technical-site-auditor' ); ?><br>
								<?php esc_html_e( 'Supports wildcards: * matches any characters. Example: */private/* excludes all URLs containing /private/.', 'technical-site-auditor' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<!-- Thresholds -->
			<div class="tsa-card">
				<h2><?php esc_html_e( 'Thresholds', 'technical-site-auditor' ); ?></h2>

				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Min Content Words', 'technical-site-auditor' ); ?></th>
						<td>
							<input type="number" name="thresholds[min_content_words]" value="<?php echo esc_attr( $thresholds['min_content_words'] ?? 300 ); ?>" min="0" class="small-text">
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Title Length', 'technical-site-auditor' ); ?></th>
						<td>
							<input type="number" name="thresholds[min_title_length]" value="<?php echo esc_attr( $thresholds['min_title_length'] ?? 30 ); ?>" min="0" class="small-text">
							-
							<input type="number" name="thresholds[max_title_length]" value="<?php echo esc_attr( $thresholds['max_title_length'] ?? 60 ); ?>" min="0" class="small-text">
							<p class="description"><?php esc_html_e( 'Min - Max characters', 'technical-site-auditor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Meta Description Length', 'technical-site-auditor' ); ?></th>
						<td>
							<input type="number" name="thresholds[min_meta_desc_length]" value="<?php echo esc_attr( $thresholds['min_meta_desc_length'] ?? 120 ); ?>" min="0" class="small-text">
							-
							<input type="number" name="thresholds[max_meta_desc_length]" value="<?php echo esc_attr( $thresholds['max_meta_desc_length'] ?? 160 ); ?>" min="0" class="small-text">
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Max Image Size (KB)', 'technical-site-auditor' ); ?></th>
						<td>
							<input type="number" name="thresholds[max_image_size_kb]" value="<?php echo esc_attr( $thresholds['max_image_size_kb'] ?? 200 ); ?>" min="0" class="small-text">
						</td>
					</tr>
				</table>
			</div>

			<!-- Active Checkers -->
			<div class="tsa-card">
				<h2><?php esc_html_e( 'Active Checkers', 'technical-site-auditor' ); ?></h2>

				<table class="form-table">
					<?php foreach ( $checkers as $slug => $checker ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $checker->get_name() ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="active_checkers[<?php echo esc_attr( $slug ); ?>]" value="1" <?php checked( ! empty( $active_checkers[ $slug ] ) ); ?>>
									<?php esc_html_e( 'Enabled', 'technical-site-auditor' ); ?>
								</label>
								<?php if ( $checker->requires_premium() && ! wtsa_is_premium() ) : ?>
									<span class="tsa-premium-badge"><?php esc_html_e( 'Premium', 'technical-site-auditor' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
			</div>

			<!-- Data Management -->
			<div class="tsa-card">
				<h2><?php esc_html_e( 'Data Management', 'technical-site-auditor' ); ?></h2>

				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'On Uninstall', 'technical-site-auditor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="settings[delete_data_on_uninstall]" value="1" <?php checked( ! empty( $settings['delete_data_on_uninstall'] ) ); ?>>
								<?php esc_html_e( 'Delete all plugin data when uninstalling', 'technical-site-auditor' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'If enabled, all scan history, issues, redirects, meta data, and settings will be permanently deleted when you delete this plugin. This does NOT happen when you simply deactivate the plugin.', 'technical-site-auditor' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<!-- Scheduled Scans (Premium) -->
			<div class="tsa-card<?php echo ! wtsa_is_premium() ? ' tsa-card-premium-locked' : ''; ?>">
				<h2>
					<?php esc_html_e( 'Scheduled Scans', 'technical-site-auditor' ); ?>
					<?php if ( ! wtsa_is_premium() ) : ?>
						<span class="tsa-premium-badge"><?php esc_html_e( 'Premium', 'technical-site-auditor' ); ?></span>
					<?php endif; ?>
				</h2>
				<p class="description">
					<?php esc_html_e( 'Automatically run scans on a schedule and receive email notifications.', 'technical-site-auditor' ); ?>
				</p>

				<?php if ( ! wtsa_is_premium() ) : ?>
					<div class="tsa-premium-overlay">
						<p>
							<?php
							printf(
								/* translators: %s: link to license page */
								esc_html__( '%s to enable scheduled scans.', 'technical-site-auditor' ),
								'<a href="' . esc_url( wtsa_admin_url( 'license' ) ) . '">' . esc_html__( 'Upgrade to Premium', 'technical-site-auditor' ) . '</a>'
							);
							?>
						</p>
					</div>
				<?php endif; ?>

				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable Scheduled Scans', 'technical-site-auditor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="schedule[enabled]" value="1"
									<?php checked( ! empty( $schedule['enabled'] ) ); ?>
									<?php disabled( ! wtsa_is_premium() ); ?>>
								<?php esc_html_e( 'Run scans automatically', 'technical-site-auditor' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Frequency', 'technical-site-auditor' ); ?></th>
						<td>
							<select name="schedule[frequency]" <?php disabled( ! wtsa_is_premium() ); ?>>
								<option value="daily" <?php selected( ( $schedule['frequency'] ?? 'weekly' ), 'daily' ); ?>>
									<?php esc_html_e( 'Daily', 'technical-site-auditor' ); ?>
								</option>
								<option value="weekly" <?php selected( ( $schedule['frequency'] ?? 'weekly' ), 'weekly' ); ?>>
									<?php esc_html_e( 'Weekly', 'technical-site-auditor' ); ?>
								</option>
								<option value="biweekly" <?php selected( ( $schedule['frequency'] ?? 'weekly' ), 'biweekly' ); ?>>
									<?php esc_html_e( 'Every 2 Weeks', 'technical-site-auditor' ); ?>
								</option>
								<option value="monthly" <?php selected( ( $schedule['frequency'] ?? 'weekly' ), 'monthly' ); ?>>
									<?php esc_html_e( 'Monthly', 'technical-site-auditor' ); ?>
								</option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Time', 'technical-site-auditor' ); ?></th>
						<td>
							<select name="schedule[hour]" <?php disabled( ! wtsa_is_premium() ); ?>>
								<?php
								$selected_hour = $schedule['hour'] ?? 3;
								for ( $h = 0; $h < 24; $h++ ) :
									$label = sprintf( '%02d:00', $h );
									if ( 0 === $h ) {
										$label .= ' (' . esc_html__( 'Midnight', 'technical-site-auditor' ) . ')';
									} elseif ( 12 === $h ) {
										$label .= ' (' . esc_html__( 'Noon', 'technical-site-auditor' ) . ')';
									}
									?>
									<option value="<?php echo esc_attr( $h ); ?>" <?php selected( $selected_hour, $h ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endfor; ?>
							</select>
							<p class="description">
								<?php
								printf(
									/* translators: %s: timezone name */
									esc_html__( 'Server timezone: %s', 'technical-site-auditor' ),
									esc_html( wp_timezone_string() )
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Email Notifications', 'technical-site-auditor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="schedule[notify]" value="1"
									<?php checked( ! empty( $schedule['notify'] ) ); ?>
									<?php disabled( ! wtsa_is_premium() ); ?>>
								<?php esc_html_e( 'Send email report after scan', 'technical-site-auditor' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Email Address', 'technical-site-auditor' ); ?></th>
						<td>
							<input type="email" name="schedule[email]"
								value="<?php echo esc_attr( $schedule['email'] ?? get_option( 'admin_email' ) ); ?>"
								class="regular-text"
								placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"
								<?php disabled( ! wtsa_is_premium() ); ?>>
							<p class="description">
								<?php esc_html_e( 'Leave empty to use admin email.', 'technical-site-auditor' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Only Notify on Issues', 'technical-site-auditor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="schedule[notify_only_issues]" value="1"
									<?php checked( ! empty( $schedule['notify_only_issues'] ) ); ?>
									<?php disabled( ! wtsa_is_premium() ); ?>>
								<?php esc_html_e( 'Only send email if new issues are found', 'technical-site-auditor' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<?php if ( wtsa_is_premium() && ! empty( $schedule['enabled'] ) ) : ?>
					<?php
					$next_scheduled = wp_next_scheduled( 'wtsa_scheduled_scan' );
					if ( $next_scheduled ) :
						?>
						<p class="tsa-next-scan-info">
							<span class="dashicons dashicons-clock"></span>
							<?php
							printf(
								/* translators: %s: date and time */
								esc_html__( 'Next scheduled scan: %s', 'technical-site-auditor' ),
								esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_scheduled ) )
							);
							?>
						</p>
					<?php endif; ?>
				<?php endif; ?>
			</div>

			<!-- Debug Logging -->
			<div class="tsa-card">
				<h2><?php esc_html_e( 'Debug Logging', 'technical-site-auditor' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Enable logging for troubleshooting. Logs are stored securely and automatically cleaned up.', 'technical-site-auditor' ); ?>
				</p>

				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable Debug Log', 'technical-site-auditor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="settings[debug_logging]" value="1" <?php checked( ! empty( $settings['debug_logging'] ) ); ?>>
								<?php esc_html_e( 'Log plugin activities for debugging', 'technical-site-auditor' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Log Retention', 'technical-site-auditor' ); ?></th>
						<td>
							<input type="number" name="settings[debug_log_days]" min="1" max="30" class="small-text"
								value="<?php echo esc_attr( isset( $settings['debug_log_days'] ) ? $settings['debug_log_days'] : 7 ); ?>">
							<?php esc_html_e( 'days', 'technical-site-auditor' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Max Log Size', 'technical-site-auditor' ); ?></th>
						<td>
							<input type="number" name="settings[debug_log_max_size]" min="1" max="50" class="small-text"
								value="<?php echo esc_attr( isset( $settings['debug_log_max_size'] ) ? $settings['debug_log_max_size'] : 5 ); ?>">
							<?php esc_html_e( 'MB', 'technical-site-auditor' ); ?>
						</td>
					</tr>
				</table>

				<?php
				$logger = WTSA_Core::instance()->get_logger();
				if ( $logger && $logger->is_enabled() ) :
				?>
				<h3><?php esc_html_e( 'Recent Log Entries', 'technical-site-auditor' ); ?></h3>
				<p>
					<?php
					printf(
						/* translators: %s: formatted file size */
						esc_html__( 'Log file size: %s', 'technical-site-auditor' ),
						esc_html( $logger->get_log_size_formatted() )
					);
					?>
				</p>
				<div class="tsa-log-viewer" style="max-height: 300px; overflow-y: auto; background: #f0f0f1; padding: 10px; font-family: monospace; font-size: 12px;">
					<pre style="margin: 0; white-space: pre-wrap;"><?php
						$entries = $logger->get_recent_entries( 50 );
						if ( empty( $entries ) ) {
							esc_html_e( 'No log entries yet.', 'technical-site-auditor' );
						} else {
							echo esc_html( implode( "\n", $entries ) );
						}
					?></pre>
				</div>
				<p style="margin-top: 10px;">
					<button type="button" class="button" id="wtsa-clear-log">
						<?php esc_html_e( 'Clear Log', 'technical-site-auditor' ); ?>
					</button>
					<a href="<?php echo esc_url( admin_url( 'admin-ajax.php?action=wtsa_download_log&nonce=' . wp_create_nonce( 'wtsa_download_log' ) ) ); ?>" class="button">
						<?php esc_html_e( 'Download Log', 'technical-site-auditor' ); ?>
					</a>
				</p>
				<?php endif; ?>
			</div>
		</div>

		<p class="submit">
			<button type="submit" class="button button-primary" id="wtsa-save-settings">
				<?php esc_html_e( 'Save Settings', 'technical-site-auditor' ); ?>
			</button>
			<span id="wtsa-settings-status"></span>
		</p>
	</form>
<?php if ( ! $is_partial ) : ?>
</div>
<?php endif; ?>
