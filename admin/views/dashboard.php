<?php
/**
 * Dashboard view.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get latest scan.
$latest_scan = $database->get_latest_completed_scan();
$issue_counts = $latest_scan ? $database->get_issue_counts( $latest_scan['id'] ) : null;
?>

<div class="wrap tsa-wrap">
	<h1><?php esc_html_e( 'Site Auditor Dashboard', 'technical-site-auditor' ); ?></h1>

	<div class="tsa-dashboard">
		<?php if ( ! wtsa_is_premium() ) : ?>
			<div class="tsa-notice tsa-notice-info">
				<p>
					<?php
					printf(
						/* translators: %s: upgrade link */
						esc_html__( 'You are using the free version. %s to unlock auto-fix, scheduled scans, and more.', 'technical-site-auditor' ),
						'<a href="' . esc_url( wtsa_admin_url( 'license' ) ) . '">' . esc_html__( 'Upgrade to Premium', 'technical-site-auditor' ) . '</a>'
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<div class="tsa-dashboard-grid">
			<!-- Quick Actions -->
			<div class="tsa-card tsa-card-actions">
				<h2><?php esc_html_e( 'Quick Actions', 'technical-site-auditor' ); ?></h2>
				<p>
					<a href="<?php echo esc_url( wtsa_admin_url( 'scan' ) ); ?>" class="button button-primary button-hero">
						<?php esc_html_e( 'Run New Scan', 'technical-site-auditor' ); ?>
					</a>
				</p>
				<?php if ( $latest_scan ) : ?>
					<p>
						<a href="<?php echo esc_url( wtsa_admin_url( 'issues' ) ); ?>" class="button">
							<?php esc_html_e( 'View Issues', 'technical-site-auditor' ); ?>
						</a>
						<a href="<?php echo esc_url( wtsa_admin_url( 'settings' ) ); ?>" class="button">
							<?php esc_html_e( 'Settings', 'technical-site-auditor' ); ?>
						</a>
					</p>
				<?php endif; ?>
			</div>

			<!-- Latest Scan -->
			<div class="tsa-card tsa-card-scan">
				<h2><?php esc_html_e( 'Latest Scan', 'technical-site-auditor' ); ?></h2>
				<?php if ( $latest_scan ) : ?>
					<p class="tsa-scan-date">
						<?php
						printf(
							/* translators: %s: date */
							esc_html__( 'Completed: %s', 'technical-site-auditor' ),
							esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $latest_scan['completed_at'] ) ) )
						);
						?>
					</p>
					<p class="tsa-scan-stats">
						<?php
						printf(
							/* translators: 1: URLs scanned, 2: issues found */
							esc_html__( '%1$d URLs scanned, %2$d issues found', 'technical-site-auditor' ),
							(int) $latest_scan['scanned_urls'],
							(int) $latest_scan['issues_found']
						);
						?>
					</p>
				<?php else : ?>
					<p><?php esc_html_e( 'No scans yet. Run your first scan to get started.', 'technical-site-auditor' ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( $issue_counts ) : ?>
				<!-- Issue Summary -->
				<div class="tsa-card tsa-card-issues">
					<h2><?php esc_html_e( 'Issue Summary', 'technical-site-auditor' ); ?></h2>
					<div class="tsa-issue-counts">
						<div class="tsa-count tsa-count-critical">
							<span class="tsa-count-number"><?php echo esc_html( $issue_counts['critical'] ); ?></span>
							<span class="tsa-count-label"><?php esc_html_e( 'Critical', 'technical-site-auditor' ); ?></span>
						</div>
						<div class="tsa-count tsa-count-warning">
							<span class="tsa-count-number"><?php echo esc_html( $issue_counts['warning'] ); ?></span>
							<span class="tsa-count-label"><?php esc_html_e( 'Warnings', 'technical-site-auditor' ); ?></span>
						</div>
						<div class="tsa-count tsa-count-notice">
							<span class="tsa-count-number"><?php echo esc_html( $issue_counts['notice'] ); ?></span>
							<span class="tsa-count-label"><?php esc_html_e( 'Notices', 'technical-site-auditor' ); ?></span>
						</div>
					</div>
				</div>
			<?php endif; ?>

			<!-- Detected Plugins -->
			<div class="tsa-card tsa-card-plugins">
				<h2><?php esc_html_e( 'Detected Integrations', 'technical-site-auditor' ); ?></h2>
				<?php
				$detected        = $integrations->get_active_integrations();
				$all_integrations = WTSA_Integrations::get_all_supported_integrations();
				$has_any         = false;

				// Check if any plugins detected.
				foreach ( $detected as $value ) {
					if ( ! empty( $value ) ) {
						$has_any = true;
						break;
					}
				}

				if ( $has_any ) :
					?>
					<ul class="tsa-integrations-list">
						<?php
						foreach ( $detected as $category => $plugin ) :
							if ( empty( $plugin ) || ( 'woocommerce' === $category && true === $plugin ) ) {
								// Handle WooCommerce separately (it's a boolean).
								if ( 'woocommerce' === $category && true === $plugin ) {
									?>
									<li>
										<strong><?php esc_html_e( 'E-commerce:', 'technical-site-auditor' ); ?></strong>
										WooCommerce
									</li>
									<?php
								}
								continue;
							}
							$label = isset( $all_integrations[ $category ]['label'] )
								? $all_integrations[ $category ]['label']
								: ucfirst( $category );
							$plugin_name = WTSA_Integrations::get_plugin_name( $category, $plugin );
							?>
							<li>
								<strong><?php echo esc_html( $label ); ?>:</strong>
								<?php echo esc_html( $plugin_name ); ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p><?php esc_html_e( 'No integrations detected.', 'technical-site-auditor' ); ?></p>
				<?php endif; ?>
			</div>

			<!-- Help & Support -->
			<div class="tsa-card tsa-card-help">
				<h2><?php esc_html_e( 'Help & Support', 'technical-site-auditor' ); ?></h2>
				<ul class="tsa-help-links">
					<li>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-docs' ) ); ?>">
							<span class="dashicons dashicons-book"></span>
							<?php esc_html_e( 'Documentation', 'technical-site-auditor' ); ?>
						</a>
					</li>
					<li>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-docs&tab=support' ) ); ?>">
							<span class="dashicons dashicons-sos"></span>
							<?php esc_html_e( 'Get Support', 'technical-site-auditor' ); ?>
						</a>
					</li>
					<li>
						<a href="https://your-domain.com" target="_blank" rel="noopener">
							<span class="dashicons dashicons-admin-links"></span>
							<?php esc_html_e( 'Developer Website', 'technical-site-auditor' ); ?>
						</a>
					</li>
					<li>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-license' ) ); ?>">
							<span class="dashicons dashicons-admin-network"></span>
							<?php esc_html_e( 'License & Features', 'technical-site-auditor' ); ?>
						</a>
					</li>
				</ul>
				<p class="tsa-version-info">
					<?php
					printf(
						/* translators: %s: plugin version */
						esc_html__( 'Version %s', 'technical-site-auditor' ),
						esc_html( WTSA_VERSION )
					);
					?>
				</p>
			</div>
		</div>
	</div>
</div>
