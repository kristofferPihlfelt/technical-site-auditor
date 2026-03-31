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

			<div id="wtsa-scan-running" <?php echo ! $is_running ? 'style="display:none;"' : ''; ?> data-scan-id="<?php echo $is_running ? esc_attr( $latest_scan['id'] ) : ''; ?>">
				<h2><?php esc_html_e( 'Scan in Progress', 'technical-site-auditor' ); ?></h2>
				<div class="tsa-progress-wrapper">
					<div class="tsa-progress-bar">
						<div class="tsa-progress-fill" style="width: 0%;"></div>
					</div>
					<div class="tsa-progress-text">
						<span id="wtsa-progress-percent">0%</span>
						<span id="wtsa-progress-detail">
							<?php esc_html_e( 'Initializing...', 'technical-site-auditor' ); ?>
						</span>
					</div>
				</div>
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
