<?php
/**
 * Scan view.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Check for running scan.
$latest_scan = $database->get_latest_scan();
$is_running  = $latest_scan && 'running' === $latest_scan['status'];

// Check if being used as a partial (in combined view).
$is_partial = isset( $is_partial ) ? $is_partial : false;

// Use appropriate URLs depending on context.
$issues_url   = $is_partial ? admin_url( 'admin.php?page=wtsa-audit&tab=issues' ) : wtsa_admin_url( 'issues' );
$settings_url = admin_url( 'admin.php?page=wtsa-settings' );
?>

<?php if ( ! $is_partial ) : ?>
<div class="wrap tsa-wrap">
	<h1><?php esc_html_e( 'Run Scan', 'technical-site-auditor' ); ?></h1>
<?php endif; ?>

	<div class="tsa-scan-page">
		<div class="tsa-card tsa-card-scan-control">
			<div id="wtsa-scan-idle" <?php echo $is_running ? 'style="display:none;"' : ''; ?>>
				<h2><?php esc_html_e( 'Start a New Scan', 'technical-site-auditor' ); ?></h2>
				<p><?php esc_html_e( 'Scan your site for SEO issues, performance problems, security vulnerabilities, and more.', 'technical-site-auditor' ); ?></p>
				<p>
					<button type="button" id="wtsa-start-scan" class="button button-primary button-hero">
						<?php esc_html_e( 'Start Scan', 'technical-site-auditor' ); ?>
					</button>
				</p>
			</div>

			<?php
			// Calculate current progress for running scans.
			$current_progress = 0;
			$progress_detail  = __( 'Initializing...', 'technical-site-auditor' );
			$last_url         = '';
			$failed_count     = 0;
			if ( $is_running && $latest_scan ) {
				$scanned = (int) $latest_scan['scanned_urls'];
				$total   = (int) $latest_scan['total_urls'];
				if ( $total > 0 ) {
					$current_progress = round( ( $scanned / $total ) * 100 );
					$progress_detail  = sprintf( '%d / %d URLs', $scanned, $total );
				}
				// Get problem URL (the one that might be causing crashes).
				$last_url = get_transient( 'wtsa_problem_url_' . $latest_scan['id'] );
				// Get count of skipped/failed URLs.
				$failed_urls  = get_transient( 'wtsa_failed_urls_' . $latest_scan['id'] );
				$failed_count = is_array( $failed_urls ) ? count( $failed_urls ) : 0;
			}
			?>
			<div id="wtsa-scan-running" <?php echo ! $is_running ? 'style="display:none;"' : ''; ?> data-scan-id="<?php echo $is_running ? esc_attr( $latest_scan['id'] ) : ''; ?>">
				<h2><?php esc_html_e( 'Scan in Progress', 'technical-site-auditor' ); ?></h2>
				<div class="tsa-progress-wrapper">
					<div class="tsa-progress-bar">
						<div class="tsa-progress-fill" style="width: <?php echo esc_attr( $current_progress ); ?>%;"></div>
					</div>
					<div class="tsa-progress-text">
						<span id="wtsa-progress-percent"><?php echo esc_html( $current_progress ); ?>%</span>
						<span id="wtsa-progress-detail">
							<?php echo esc_html( $progress_detail ); ?>
						</span>
					</div>
				</div>
				<?php if ( $last_url ) : ?>
				<p class="description" style="margin-top: 10px; color: #d63638;">
					<strong><?php esc_html_e( 'Problem URL (causing crash):', 'technical-site-auditor' ); ?></strong><br>
					<code style="word-break: break-all;"><?php echo esc_html( $last_url ); ?></code><br>
					<em><?php esc_html_e( 'Add this URL pattern to "Exclude URLs" in Settings to skip it.', 'technical-site-auditor' ); ?></em>
				</p>
				<?php endif; ?>
				<?php if ( $failed_count > 0 ) : ?>
				<p class="description" style="margin-top: 5px;">
					<?php printf( esc_html__( '%d URL(s) skipped due to errors.', 'technical-site-auditor' ), $failed_count ); ?>
				</p>
				<?php endif; ?>
				<p>
					<button type="button" id="wtsa-cancel-scan" class="button">
						<?php esc_html_e( 'Cancel Scan', 'technical-site-auditor' ); ?>
					</button>
				</p>
			</div>

			<div id="wtsa-scan-complete" style="display:none;">
				<h2><?php esc_html_e( 'Scan Complete!', 'technical-site-auditor' ); ?></h2>
				<div class="tsa-scan-results">
					<p id="wtsa-results-summary"></p>
					<div class="tsa-issue-counts" id="wtsa-results-counts"></div>
				</div>

				<!-- Failed URLs section (populated by JavaScript) -->
				<div id="wtsa-failed-urls-section" style="display:none; margin-top: 20px; padding: 15px; background: #fff8e5; border-left: 4px solid #ffb900;">
					<h3 style="margin-top: 0; color: #826200;">
						<span class="dashicons dashicons-warning" style="color: #ffb900;"></span>
						<?php esc_html_e( 'URLs That Could Not Be Scanned', 'technical-site-auditor' ); ?>
					</h3>
					<p class="description"><?php esc_html_e( 'These URLs failed after 2 attempts. They may have server errors, timeouts, or incompatible content.', 'technical-site-auditor' ); ?></p>
					<ul id="wtsa-failed-urls-list" style="margin: 10px 0; padding-left: 20px;"></ul>
					<p class="description">
						<em><?php esc_html_e( 'Tip: You can add problematic URL patterns to "Exclude URLs" in Settings to skip them in future scans.', 'technical-site-auditor' ); ?></em>
					</p>
				</div>

				<p>
					<a href="<?php echo esc_url( $issues_url ); ?>" class="button button-primary">
						<?php esc_html_e( 'View Issues', 'technical-site-auditor' ); ?>
					</a>
					<button type="button" id="wtsa-new-scan" class="button">
						<?php esc_html_e( 'Run Another Scan', 'technical-site-auditor' ); ?>
					</button>
				</p>
			</div>
		</div>

		<!-- Scan Settings Preview -->
		<div class="tsa-card">
			<h2><?php esc_html_e( 'Scan Settings', 'technical-site-auditor' ); ?></h2>
			<?php
			$settings   = get_option( 'wtsa_settings', array() );
			$post_types = isset( $settings['scan_post_types'] ) ? $settings['scan_post_types'] : array( 'post', 'page' );
			?>
			<p>
				<strong><?php esc_html_e( 'Post types:', 'technical-site-auditor' ); ?></strong>
				<?php echo esc_html( implode( ', ', $post_types ) ); ?>
			</p>
			<p>
				<strong><?php esc_html_e( 'Active checkers:', 'technical-site-auditor' ); ?></strong>
				<?php echo esc_html( count( WTSA_Core::instance()->get_active_checkers() ) ); ?>
			</p>
			<p>
				<a href="<?php echo esc_url( $settings_url ); ?>">
					<?php esc_html_e( 'Change settings', 'technical-site-auditor' ); ?>
				</a>
			</p>
		</div>
	</div>
<?php if ( ! $is_partial ) : ?>
</div>
<?php endif; ?>
