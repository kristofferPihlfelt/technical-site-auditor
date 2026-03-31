<?php
/**
 * Documentation Overview Tab.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<!-- Stats Cards -->
<div class="tsa-stat-cards">
	<div class="tsa-stat-card">
		<span class="tsa-stat-number"><?php echo esc_html( count( $all_checkers ) ); ?></span>
		<span class="tsa-stat-label"><?php esc_html_e( 'Checkers', 'technical-site-auditor' ); ?></span>
	</div>
	<div class="tsa-stat-card">
		<span class="tsa-stat-number"><?php echo esc_html( $total_issue_types ); ?>+</span>
		<span class="tsa-stat-label"><?php esc_html_e( 'Issue Types', 'technical-site-auditor' ); ?></span>
	</div>
	<div class="tsa-stat-card">
		<span class="tsa-stat-number"><?php echo esc_html( $total_fixers ); ?></span>
		<span class="tsa-stat-label"><?php esc_html_e( 'Auto-Fixes', 'technical-site-auditor' ); ?></span>
	</div>
	<div class="tsa-stat-card">
		<span class="tsa-stat-number">50+</span>
		<span class="tsa-stat-label"><?php esc_html_e( 'Integrations', 'technical-site-auditor' ); ?></span>
	</div>
</div>

<div class="tsa-docs-grid">
	<!-- What is WTSA -->
	<div class="tsa-docs-card">
		<h3><span class="dashicons dashicons-search"></span> <?php esc_html_e( 'What is WP Technical Site Auditor?', 'technical-site-auditor' ); ?></h3>
		<p><?php esc_html_e( 'WP Technical Site Auditor is a comprehensive technical audit and optimization tool for WordPress. It scans your website for:', 'technical-site-auditor' ); ?></p>
		<ul style="list-style: disc; padding-left: 20px; margin-top: 10px;">
			<li><?php esc_html_e( 'SEO issues and opportunities', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Performance bottlenecks', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Security vulnerabilities', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Database optimization needs', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Accessibility problems', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Content structure issues', 'technical-site-auditor' ); ?></li>
		</ul>
	</div>

	<!-- How it Works -->
	<div class="tsa-docs-card">
		<h3><span class="dashicons dashicons-admin-tools"></span> <?php esc_html_e( 'How It Works', 'technical-site-auditor' ); ?></h3>
		<ul>
			<li><strong>1.</strong> <?php esc_html_e( 'Run a scan from the "Run Scan" page', 'technical-site-auditor' ); ?></li>
			<li><strong>2.</strong> <?php esc_html_e( 'The plugin crawls your site and checks each URL', 'technical-site-auditor' ); ?></li>
			<li><strong>3.</strong> <?php esc_html_e( 'Review found issues on the "Issues" page', 'technical-site-auditor' ); ?></li>
			<li><strong>4.</strong> <?php esc_html_e( 'Apply auto-fixes from the "Fixes" page', 'technical-site-auditor' ); ?></li>
			<li><strong>5.</strong> <?php esc_html_e( 'Mark issues as fixed or ignored', 'technical-site-auditor' ); ?></li>
		</ul>
	</div>

	<!-- Check Categories -->
	<div class="tsa-docs-card">
		<h3><span class="dashicons dashicons-category"></span> <?php esc_html_e( 'Check Categories', 'technical-site-auditor' ); ?></h3>
		<ul>
			<li><span class="dashicons dashicons-shield" style="color: #d63638;"></span> <?php esc_html_e( 'Security', 'technical-site-auditor' ); ?></li>
			<li><span class="dashicons dashicons-performance" style="color: #00a32a;"></span> <?php esc_html_e( 'Performance', 'technical-site-auditor' ); ?></li>
			<li><span class="dashicons dashicons-search" style="color: #2271b1;"></span> <?php esc_html_e( 'SEO & Meta', 'technical-site-auditor' ); ?></li>
			<li><span class="dashicons dashicons-database" style="color: #996800;"></span> <?php esc_html_e( 'Database', 'technical-site-auditor' ); ?></li>
			<li><span class="dashicons dashicons-format-image" style="color: #9b59b6;"></span> <?php esc_html_e( 'Images & Assets', 'technical-site-auditor' ); ?></li>
			<li><span class="dashicons dashicons-admin-links" style="color: #3498db;"></span> <?php esc_html_e( 'Links', 'technical-site-auditor' ); ?></li>
			<li><span class="dashicons dashicons-universal-access" style="color: #1abc9c;"></span> <?php esc_html_e( 'Accessibility', 'technical-site-auditor' ); ?></li>
			<li><span class="dashicons dashicons-products" style="color: #e67e22;"></span> <?php esc_html_e( 'WooCommerce (Premium)', 'technical-site-auditor' ); ?></li>
		</ul>
	</div>

	<!-- Quick Actions -->
	<div class="tsa-docs-card">
		<h3><span class="dashicons dashicons-admin-settings"></span> <?php esc_html_e( 'Quick Actions', 'technical-site-auditor' ); ?></h3>
		<ul>
			<li>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-scan' ) ); ?>">
					<?php esc_html_e( 'Run a New Scan', 'technical-site-auditor' ); ?>
				</a>
			</li>
			<li>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-issues' ) ); ?>">
					<?php esc_html_e( 'View All Issues', 'technical-site-auditor' ); ?>
				</a>
			</li>
			<li>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-fixes' ) ); ?>">
					<?php esc_html_e( 'Apply Auto-Fixes', 'technical-site-auditor' ); ?>
				</a>
			</li>
			<li>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-backups' ) ); ?>">
					<?php esc_html_e( 'Create a Backup', 'technical-site-auditor' ); ?>
				</a>
			</li>
			<li>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-settings' ) ); ?>">
					<?php esc_html_e( 'Configure Settings', 'technical-site-auditor' ); ?>
				</a>
			</li>
		</ul>
	</div>

	<!-- Premium Features -->
	<div class="tsa-docs-card">
		<h3><span class="dashicons dashicons-star-filled" style="color: #f0b849;"></span> <?php esc_html_e( 'Premium Features', 'technical-site-auditor' ); ?></h3>
		<ul>
			<li><?php esc_html_e( 'WooCommerce auditing (50+ checks)', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'WooCommerce auto-fixes (10 fixes)', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Scheduled automatic scans', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Priority support', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Email reports', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Redirect Manager module', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Meta Manager module', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Breadcrumbs module', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Full Site Backups', 'technical-site-auditor' ); ?></li>
		</ul>
		<?php if ( ! wtsa_is_premium() ) : ?>
			<p style="margin-top: 15px;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-license' ) ); ?>" class="button button-primary">
					<?php esc_html_e( 'Upgrade to Premium', 'technical-site-auditor' ); ?>
				</a>
			</p>
		<?php endif; ?>
	</div>

	<!-- Version Info -->
	<div class="tsa-docs-card">
		<h3><span class="dashicons dashicons-info"></span> <?php esc_html_e( 'Version Information', 'technical-site-auditor' ); ?></h3>
		<ul>
			<li>
				<strong><?php esc_html_e( 'Plugin Version:', 'technical-site-auditor' ); ?></strong>
				<?php echo esc_html( WTSA_VERSION ); ?>
			</li>
			<li>
				<strong><?php esc_html_e( 'Database Version:', 'technical-site-auditor' ); ?></strong>
				<?php echo esc_html( WTSA_DB_VERSION ); ?>
			</li>
			<li>
				<strong><?php esc_html_e( 'PHP Version:', 'technical-site-auditor' ); ?></strong>
				<?php echo esc_html( PHP_VERSION ); ?>
			</li>
			<li>
				<strong><?php esc_html_e( 'WordPress Version:', 'technical-site-auditor' ); ?></strong>
				<?php echo esc_html( get_bloginfo( 'version' ) ); ?>
			</li>
			<li>
				<strong><?php esc_html_e( 'License:', 'technical-site-auditor' ); ?></strong>
				<?php echo wtsa_is_premium() ? esc_html__( 'Premium', 'technical-site-auditor' ) : esc_html__( 'Free', 'technical-site-auditor' ); ?>
			</li>
		</ul>
	</div>
</div>
