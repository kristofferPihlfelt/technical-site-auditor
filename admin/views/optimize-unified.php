<?php
/**
 * Unified Optimize View.
 *
 * ONE simple view for ALL optimizations. No tabs, no confusion.
 *
 * Flow:
 * 1. User sees presets at top for quick application
 * 2. User sees all optimizations grouped by category
 * 3. User clicks to activate/deactivate
 * 4. User can reset everything with one button
 *
 * @package WTSA
 * @since 2.1.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Check premium.
$is_premium = wtsa_is_premium();

// Check if Unified Optimizer exists (premium only).
if ( ! class_exists( 'WTSA_Unified_Optimizer' ) ) {
	// Free version - show upgrade message.
	?>
	<div class="wrap tsa-optimize-unified">
		<h1>
			<span class="dashicons dashicons-performance"></span>
			<?php esc_html_e( 'Optimize Your Site', 'technical-site-auditor' ); ?>
		</h1>

		<div class="tsa-premium-notice" style="display: flex; align-items: center; gap: 15px; padding: 20px 25px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #fff; border-radius: 4px; margin: 20px 0;">
			<span class="dashicons dashicons-lock" style="font-size: 40px; width: 40px; height: 40px; opacity: 0.9;"></span>
			<div style="flex: 1;">
				<strong style="font-size: 16px;"><?php esc_html_e( 'Premium Feature', 'technical-site-auditor' ); ?></strong>
				<p style="margin: 8px 0 0; opacity: 0.95;"><?php esc_html_e( 'The Optimize page allows you to activate performance, security, and cleanup optimizations with one click. Upgrade to Premium to unlock these features.', 'technical-site-auditor' ); ?></p>
			</div>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-settings&tab=license' ) ); ?>" class="button" style="background: #fff; color: #764ba2; border: none; font-weight: 600;">
				<?php esc_html_e( 'Upgrade to Premium', 'technical-site-auditor' ); ?>
			</a>
		</div>

		<div class="tsa-card" style="background: #fff; border: 1px solid #c3c4c7; padding: 25px; border-radius: 4px;">
			<h2 style="margin-top: 0;"><?php esc_html_e( 'What You Get with Premium', 'technical-site-auditor' ); ?></h2>

			<div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-top: 20px;">
				<div>
					<h3 style="display: flex; align-items: center; gap: 8px; font-size: 14px; margin-bottom: 12px; color: #1d2327;">
						<span class="dashicons dashicons-admin-tools" style="color: #2271b1;"></span>
						<?php esc_html_e( 'One-Click Optimizations', 'technical-site-auditor' ); ?>
					</h3>
					<p style="color: #50575e; font-size: 13px; margin: 0 0 10px;">
						<?php esc_html_e( 'Apply 70+ performance, security, and cleanup optimizations with a single click. Includes:', 'technical-site-auditor' ); ?>
					</p>
					<ul style="list-style: disc; padding-left: 20px; margin: 0; color: #50575e; font-size: 13px;">
						<li><?php esc_html_e( 'Performance: Disable jQuery Migrate, Remove Query Strings, Defer JS, and more', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Security: Disable XML-RPC, Add Security Headers, Block Enumeration, and more', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Cleanup: Database optimization, Transient cleanup, Revision management', 'technical-site-auditor' ); ?></li>
					</ul>
				</div>
				<div>
					<h3 style="display: flex; align-items: center; gap: 8px; font-size: 14px; margin-bottom: 12px; color: #1d2327;">
						<span class="dashicons dashicons-admin-plugins" style="color: #2271b1;"></span>
						<?php esc_html_e( 'Premium Modules', 'technical-site-auditor' ); ?>
					</h3>
					<ul style="list-style: none; padding: 0; margin: 0; color: #50575e; font-size: 13px;">
						<li style="padding: 4px 0;"><span class="dashicons dashicons-yes" style="color: #00a32a; font-size: 16px;"></span> <?php esc_html_e( 'Redirect Manager - Create and manage 301/302 redirects', 'technical-site-auditor' ); ?></li>
						<li style="padding: 4px 0;"><span class="dashicons dashicons-yes" style="color: #00a32a; font-size: 16px;"></span> <?php esc_html_e( 'Meta Manager - Edit SEO titles and descriptions', 'technical-site-auditor' ); ?></li>
						<li style="padding: 4px 0;"><span class="dashicons dashicons-yes" style="color: #00a32a; font-size: 16px;"></span> <?php esc_html_e( 'Breadcrumbs - Add SEO-friendly breadcrumb navigation', 'technical-site-auditor' ); ?></li>
					</ul>
				</div>
			</div>

			<div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-top: 20px; padding-top: 20px; border-top: 1px solid #e0e0e0;">
				<div>
					<h3 style="display: flex; align-items: center; gap: 8px; font-size: 14px; margin-bottom: 12px; color: #1d2327;">
						<span class="dashicons dashicons-cart" style="color: #7f54b3;"></span>
						<?php esc_html_e( 'WooCommerce Support', 'technical-site-auditor' ); ?>
					</h3>
					<p style="color: #50575e; font-size: 13px; margin: 0;">
						<?php esc_html_e( '50+ WooCommerce-specific checks for products, variations, shipping, and store configuration issues.', 'technical-site-auditor' ); ?>
					</p>
				</div>
				<div>
					<h3 style="display: flex; align-items: center; gap: 8px; font-size: 14px; margin-bottom: 12px; color: #1d2327;">
						<span class="dashicons dashicons-clock" style="color: #2271b1;"></span>
						<?php esc_html_e( 'Automation', 'technical-site-auditor' ); ?>
					</h3>
					<p style="color: #50575e; font-size: 13px; margin: 0;">
						<?php esc_html_e( 'Scheduled scans with email reports. Automatic recurring audits of your site.', 'technical-site-auditor' ); ?>
					</p>
				</div>
			</div>

			<p style="margin: 25px 0 0; padding-top: 20px; border-top: 1px solid #e0e0e0;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-settings&tab=license' ) ); ?>" class="button button-primary">
					<?php esc_html_e( 'Upgrade to Premium', 'technical-site-auditor' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-audit' ) ); ?>" class="button" style="margin-left: 10px;">
					<?php esc_html_e( 'Run Free Audit', 'technical-site-auditor' ); ?>
				</a>
			</p>
		</div>
	</div>
	<?php
	return;
}

// Get unified optimizer (premium only from here).
$optimizer  = WTSA_Unified_Optimizer::instance();
$stats      = $optimizer->get_stats();
$categories = $optimizer->get_categories();
$grouped    = $optimizer->get_items_by_category();
$active     = $optimizer->get_active();
?>

<div class="wrap tsa-optimize-unified">
	<h1>
		<span class="dashicons dashicons-performance"></span>
		<?php esc_html_e( 'Optimize Your Site', 'technical-site-auditor' ); ?>
	</h1>

	<p class="tsa-page-intro">
		<?php esc_html_e( 'Activate optimizations to improve performance, security, and clean up WordPress bloat. Changes take effect immediately.', 'technical-site-auditor' ); ?>
	</p>

	<?php if ( ! $is_premium ) : ?>
		<div class="tsa-premium-notice">
			<span class="dashicons dashicons-lock"></span>
			<div>
				<strong><?php esc_html_e( 'Premium Required', 'technical-site-auditor' ); ?></strong>
				<p><?php esc_html_e( 'Upgrade to activate optimizations and auto-fix issues.', 'technical-site-auditor' ); ?></p>
			</div>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-settings&tab=license' ) ); ?>" class="button button-primary">
				<?php esc_html_e( 'Upgrade Now', 'technical-site-auditor' ); ?>
			</a>
		</div>
	<?php endif; ?>

	<!-- Stats Bar -->
	<div class="tsa-stats-bar">
		<div class="tsa-stat">
			<span class="tsa-stat-number tsa-stat-active"><?php echo esc_html( $stats['active'] ); ?></span>
			<span class="tsa-stat-label"><?php esc_html_e( 'Active', 'technical-site-auditor' ); ?></span>
		</div>
		<div class="tsa-stat">
			<span class="tsa-stat-number"><?php echo esc_html( $stats['available'] ); ?></span>
			<span class="tsa-stat-label"><?php esc_html_e( 'Available', 'technical-site-auditor' ); ?></span>
		</div>
		<div class="tsa-stat">
			<span class="tsa-stat-number"><?php echo esc_html( $stats['total'] ); ?></span>
			<span class="tsa-stat-label"><?php esc_html_e( 'Total', 'technical-site-auditor' ); ?></span>
		</div>
	</div>

	<!-- Presets Section -->
	<div class="tsa-presets-section">
		<h2><?php esc_html_e( 'Quick Presets', 'technical-site-auditor' ); ?></h2>
		<p class="tsa-section-desc"><?php esc_html_e( 'Apply a preset to quickly activate multiple optimizations at once.', 'technical-site-auditor' ); ?></p>

		<div class="tsa-presets-grid">
			<div class="tsa-preset-card" data-preset="minimal">
				<div class="tsa-preset-icon">
					<span class="dashicons dashicons-minus"></span>
				</div>
				<h3><?php esc_html_e( 'Minimal', 'technical-site-auditor' ); ?></h3>
				<p><?php esc_html_e( 'Safe cleanup. Removes bloat without affecting functionality.', 'technical-site-auditor' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'Disable emoji scripts', 'technical-site-auditor' ); ?></li>
					<li><?php esc_html_e( 'Remove RSD, WLW, shortlinks', 'technical-site-auditor' ); ?></li>
					<li><?php esc_html_e( 'Hide WordPress version', 'technical-site-auditor' ); ?></li>
				</ul>
				<button type="button" class="button tsa-apply-preset" data-preset="minimal" <?php disabled( ! $is_premium ); ?>>
					<?php esc_html_e( 'Apply Minimal', 'technical-site-auditor' ); ?>
				</button>
			</div>

			<div class="tsa-preset-card tsa-preset-recommended" data-preset="balanced">
				<div class="tsa-preset-badge"><?php esc_html_e( 'Recommended', 'technical-site-auditor' ); ?></div>
				<div class="tsa-preset-icon">
					<span class="dashicons dashicons-yes-alt"></span>
				</div>
				<h3><?php esc_html_e( 'Balanced', 'technical-site-auditor' ); ?></h3>
				<p><?php esc_html_e( 'Good balance of performance and security. Works for most sites.', 'technical-site-auditor' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'Everything in Minimal', 'technical-site-auditor' ); ?></li>
					<li><?php esc_html_e( 'Block user enumeration', 'technical-site-auditor' ); ?></li>
					<li><?php esc_html_e( 'Remove query strings', 'technical-site-auditor' ); ?></li>
				</ul>
				<button type="button" class="button button-primary tsa-apply-preset" data-preset="balanced" <?php disabled( ! $is_premium ); ?>>
					<?php esc_html_e( 'Apply Balanced', 'technical-site-auditor' ); ?>
				</button>
			</div>

			<div class="tsa-preset-card" data-preset="performance">
				<div class="tsa-preset-icon">
					<span class="dashicons dashicons-performance"></span>
				</div>
				<h3><?php esc_html_e( 'Performance', 'technical-site-auditor' ); ?></h3>
				<p><?php esc_html_e( 'Maximum optimization. May require testing on your site.', 'technical-site-auditor' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'Everything in Balanced', 'technical-site-auditor' ); ?></li>
					<li><?php esc_html_e( 'Disable jQuery Migrate', 'technical-site-auditor' ); ?></li>
					<li><?php esc_html_e( 'Optimize Heartbeat API', 'technical-site-auditor' ); ?></li>
				</ul>
				<button type="button" class="button tsa-apply-preset" data-preset="performance" <?php disabled( ! $is_premium ); ?>>
					<?php esc_html_e( 'Apply Performance', 'technical-site-auditor' ); ?>
				</button>
			</div>
		</div>

		<?php if ( $stats['active'] > 0 ) : ?>
			<div class="tsa-reset-section">
				<button type="button" class="button tsa-reset-all" <?php disabled( ! $is_premium ); ?>>
					<span class="dashicons dashicons-image-rotate"></span>
					<?php esc_html_e( 'Reset All Optimizations', 'technical-site-auditor' ); ?>
				</button>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-fixes' ) ); ?>" class="button">
					<span class="dashicons dashicons-backup"></span>
					<?php esc_html_e( 'View Fix History', 'technical-site-auditor' ); ?>
				</a>
				<span class="tsa-reset-note">
					<?php esc_html_e( 'Deactivates all reversible optimizations. Database cleanups cannot be undone.', 'technical-site-auditor' ); ?>
				</span>
			</div>
		<?php endif; ?>
	</div>

	<!-- All Optimizations -->
	<div class="tsa-optimizations-section">
		<h2><?php esc_html_e( 'All Optimizations', 'technical-site-auditor' ); ?></h2>

		<?php foreach ( $categories as $cat_slug => $cat_info ) :
			if ( ! isset( $grouped[ $cat_slug ] ) || empty( $grouped[ $cat_slug ] ) ) {
				continue;
			}
			$cat_items = $grouped[ $cat_slug ];

			// Count available items (those that meet requirements).
			$available_items = array();
			$unavailable_requirements = array();
			foreach ( $cat_items as $slug => $item ) {
				$requirement = $optimizer->check_requirements( $item );
				if ( true === $requirement ) {
					$available_items[ $slug ] = $item;
				} else {
					$unavailable_requirements[ $requirement ] = true;
				}
			}

			// Skip category entirely if no items are available AND user has premium.
			// For non-premium users, show the category with lock icons.
			if ( empty( $available_items ) && $is_premium ) {
				continue;
			}
			?>
			<div class="tsa-category" data-category="<?php echo esc_attr( $cat_slug ); ?>">
				<div class="tsa-category-header">
					<span class="dashicons dashicons-<?php echo esc_attr( $cat_info['icon'] ); ?>"></span>
					<div class="tsa-category-info">
						<h3><?php echo esc_html( $cat_info['name'] ); ?></h3>
						<p><?php echo esc_html( $cat_info['desc'] ); ?></p>
					</div>
					<?php if ( ! empty( $available_items ) ) : ?>
						<span class="tsa-category-count"><?php echo count( $available_items ); ?></span>
					<?php else : ?>
						<span class="tsa-category-requirements">
							<?php
							// Show what's required.
							$req_labels = array();
							foreach ( array_keys( $unavailable_requirements ) as $req ) {
								$req_labels[] = esc_html( $req );
							}
							echo esc_html( implode( ', ', array_slice( $req_labels, 0, 2 ) ) );
							if ( count( $req_labels ) > 2 ) {
								echo ' +' . absint( count( $req_labels ) - 2 );
							}
							?>
						</span>
					<?php endif; ?>
				</div>

				<div class="tsa-items-list">
					<?php if ( empty( $available_items ) ) : ?>
						<div class="tsa-category-unavailable-notice">
							<span class="dashicons dashicons-lock"></span>
							<div>
								<strong><?php esc_html_e( 'Requirements not met', 'technical-site-auditor' ); ?></strong>
								<p>
									<?php
									printf(
										/* translators: %s: list of requirements */
										esc_html__( 'These optimizations require: %s', 'technical-site-auditor' ),
										esc_html( implode( ', ', array_keys( $unavailable_requirements ) ) )
									);
									?>
								</p>
							</div>
						</div>
					<?php endif; ?>
					<?php foreach ( $available_items as $slug => $item ) :
						// Check if this optimization is active.
						$is_active       = $optimizer->is_active( $slug );
						$is_reversible   = ! empty( $item['revert'] );
						?>
						<div class="tsa-item <?php echo $is_active ? 'tsa-item-active' : ''; ?>" data-slug="<?php echo esc_attr( $slug ); ?>">
							<div class="tsa-item-status">
								<?php if ( $is_active ) : ?>
									<span class="dashicons dashicons-yes-alt"></span>
								<?php else : ?>
									<span class="dashicons dashicons-marker"></span>
								<?php endif; ?>
							</div>

							<div class="tsa-item-content">
								<h4 class="tsa-item-name">
									<?php echo esc_html( $item['name'] ); ?>
									<?php if ( ! $is_reversible ) : ?>
										<span class="tsa-item-warning" title="<?php esc_attr_e( 'This action cannot be undone', 'technical-site-auditor' ); ?>">
											<span class="dashicons dashicons-warning"></span>
										</span>
									<?php endif; ?>
								</h4>
								<p class="tsa-item-desc"><?php echo esc_html( $item['description'] ); ?></p>
							</div>

							<div class="tsa-item-action">
								<?php if ( ! $is_premium ) : ?>
									<span class="tsa-locked">
										<span class="dashicons dashicons-lock"></span>
									</span>
								<?php elseif ( $is_active ) : ?>
									<?php if ( $is_reversible ) : ?>
										<button type="button" class="button tsa-deactivate" data-slug="<?php echo esc_attr( $slug ); ?>">
											<?php esc_html_e( 'Deactivate', 'technical-site-auditor' ); ?>
										</button>
									<?php else : ?>
										<span class="tsa-applied"><?php esc_html_e( 'Applied', 'technical-site-auditor' ); ?></span>
									<?php endif; ?>
								<?php else : ?>
									<button type="button" class="button button-primary tsa-activate" data-slug="<?php echo esc_attr( $slug ); ?>">
										<?php esc_html_e( 'Activate', 'technical-site-auditor' ); ?>
									</button>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>

	<!-- Connection to Scanner -->
	<div class="tsa-scanner-link">
		<div class="tsa-scanner-link-content">
			<span class="dashicons dashicons-search"></span>
			<div>
				<h3><?php esc_html_e( 'Find More Issues', 'technical-site-auditor' ); ?></h3>
				<p><?php esc_html_e( 'Run a full site audit to discover all issues that can be fixed.', 'technical-site-auditor' ); ?></p>
			</div>
		</div>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-audit' ) ); ?>" class="button button-primary">
			<?php esc_html_e( 'Run Audit', 'technical-site-auditor' ); ?>
		</a>
	</div>
</div>
