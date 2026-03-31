<?php
/**
 * License view.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Handle free version where $license is null.
if ( ! isset( $license ) || null === $license ) {
	$license_data = array();
	$is_active    = false;
	$license_key  = '';
	$license_type = 'free';
	$expires      = '';
} else {
	$license_data = $license->get_license_data();
	$is_active    = 'active' === ( $license_data['status'] ?? '' );
	$license_key  = $license_data['key'] ?? '';
	$license_type = $license_data['type'] ?? 'free';
	$expires      = $license_data['expires'] ?? '';
}

// Check if being used as a partial (in combined view).
$is_partial = isset( $is_partial ) ? $is_partial : false;
?>

<?php if ( ! $is_partial ) : ?>
<div class="wrap tsa-wrap">
	<h1><?php esc_html_e( 'License', 'technical-site-auditor' ); ?></h1>
<?php endif; ?>

	<div class="tsa-license-page">
		<!-- Current Status -->
		<div class="tsa-card">
			<h2><?php esc_html_e( 'License Status', 'technical-site-auditor' ); ?></h2>

			<div class="tsa-license-status tsa-license-<?php echo $is_active ? 'active' : 'inactive'; ?>">
				<?php if ( $is_active ) : ?>
					<span class="dashicons dashicons-yes-alt"></span>
					<strong><?php esc_html_e( 'Active', 'technical-site-auditor' ); ?></strong>
					<span class="tsa-license-type"><?php echo esc_html( ucfirst( $license_type ) ); ?></span>
				<?php else : ?>
					<span class="dashicons dashicons-dismiss"></span>
					<strong><?php esc_html_e( 'Free Version', 'technical-site-auditor' ); ?></strong>
				<?php endif; ?>
			</div>

			<?php if ( $is_active && $expires ) : ?>
				<p class="tsa-license-expires">
					<?php
					printf(
						/* translators: %s: expiration date */
						esc_html__( 'Expires: %s', 'technical-site-auditor' ),
						esc_html( date_i18n( get_option( 'date_format' ), strtotime( $expires ) ) )
					);
					?>
				</p>
			<?php endif; ?>
		</div>

		<!-- Activate/Deactivate or Upgrade -->
		<div class="tsa-card">
			<?php if ( ! isset( $license ) || null === $license ) : ?>
				<!-- Free version - show upgrade prompt -->
				<h2><?php esc_html_e( 'Upgrade to Premium', 'technical-site-auditor' ); ?></h2>
				<p><?php esc_html_e( 'You are using the free version from WordPress.org. Upgrade to Premium to unlock all features:', 'technical-site-auditor' ); ?></p>
				<ul class="tsa-upgrade-benefits">
					<li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'One-click auto-fixes', 'technical-site-auditor' ); ?></li>
					<li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'WooCommerce checks (50+)', 'technical-site-auditor' ); ?></li>
					<li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Scheduled scans & email reports', 'technical-site-auditor' ); ?></li>
					<li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Full backup & restore', 'technical-site-auditor' ); ?></li>
					<li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Redirect Manager, Meta Manager, Breadcrumbs', 'technical-site-auditor' ); ?></li>
					<li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Priority support', 'technical-site-auditor' ); ?></li>
				</ul>
				<p style="margin-top: 20px;">
					<a href="https://pihlfelt.se/plugins/wp-technical-site-auditor/" target="_blank" rel="noopener" class="button button-primary button-hero">
						<?php esc_html_e( 'Get Premium Version', 'technical-site-auditor' ); ?>
					</a>
				</p>
				<p class="description" style="margin-top: 15px;">
					<?php esc_html_e( 'Already have a license? Download the premium plugin from your account and install it to replace this free version.', 'technical-site-auditor' ); ?>
				</p>
			<?php elseif ( $is_active ) : ?>
				<h2><?php esc_html_e( 'Deactivate License', 'technical-site-auditor' ); ?></h2>
				<p><?php esc_html_e( 'Deactivate this license to use it on another site.', 'technical-site-auditor' ); ?></p>
				<p>
					<code><?php echo esc_html( substr( $license_key, 0, 4 ) . '-****-****-' . substr( $license_key, -4 ) ); ?></code>
				</p>
				<p>
					<button type="button" id="wtsa-deactivate-license" class="button">
						<?php esc_html_e( 'Deactivate License', 'technical-site-auditor' ); ?>
					</button>
					<span id="wtsa-license-status"></span>
				</p>
			<?php else : ?>
				<h2><?php esc_html_e( 'Activate License', 'technical-site-auditor' ); ?></h2>
				<p><?php esc_html_e( 'Enter your license key to unlock premium features.', 'technical-site-auditor' ); ?></p>
				<form id="wtsa-license-form">
					<p>
						<input type="text" id="wtsa-license-key" name="license_key" value="" placeholder="XXXX-XXXX-XXXX-XXXX" class="regular-text" pattern="[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}">
					</p>
					<p>
						<button type="submit" id="wtsa-activate-license" class="button button-primary">
							<?php esc_html_e( 'Activate License', 'technical-site-auditor' ); ?>
						</button>
						<span id="wtsa-license-status"></span>
					</p>
				</form>
			<?php endif; ?>
		</div>

		<!-- Feature Comparison -->
		<div class="tsa-card">
			<h2><?php esc_html_e( 'Feature Comparison', 'technical-site-auditor' ); ?></h2>

			<table class="tsa-comparison-table widefat">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Feature', 'technical-site-auditor' ); ?></th>
						<th class="tsa-col-free"><?php esc_html_e( 'Free', 'technical-site-auditor' ); ?></th>
						<th class="tsa-col-premium"><?php esc_html_e( 'Premium', 'technical-site-auditor' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td><?php esc_html_e( 'Site-wide checks', 'technical-site-auditor' ); ?></td>
						<td class="tsa-col-free"><span class="dashicons dashicons-yes"></span></td>
						<td class="tsa-col-premium"><span class="dashicons dashicons-yes"></span></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'One-click auto-fixes', 'technical-site-auditor' ); ?></td>
						<td class="tsa-col-free"><span class="dashicons dashicons-no"></span></td>
						<td class="tsa-col-premium">70+</td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Backup & Restore', 'technical-site-auditor' ); ?></td>
						<td class="tsa-col-free"><span class="dashicons dashicons-yes"></span></td>
						<td class="tsa-col-premium"><span class="dashicons dashicons-yes"></span></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'WooCommerce checks', 'technical-site-auditor' ); ?></td>
						<td class="tsa-col-free"><span class="dashicons dashicons-no"></span></td>
						<td class="tsa-col-premium">50+ <?php esc_html_e( 'checks', 'technical-site-auditor' ); ?></td>
					</tr>
					<tr>
						<td>
							<?php esc_html_e( 'Scheduled scans', 'technical-site-auditor' ); ?>
							<br><small class="tsa-feature-note"><?php esc_html_e( 'Configure in Settings', 'technical-site-auditor' ); ?></small>
						</td>
						<td class="tsa-col-free"><span class="dashicons dashicons-no"></span></td>
						<td class="tsa-col-premium"><span class="dashicons dashicons-yes"></span></td>
					</tr>
					<tr>
						<td>
							<?php esc_html_e( 'Email reports', 'technical-site-auditor' ); ?>
							<br><small class="tsa-feature-note"><?php esc_html_e( 'Sent after scheduled scans', 'technical-site-auditor' ); ?></small>
						</td>
						<td class="tsa-col-free"><span class="dashicons dashicons-no"></span></td>
						<td class="tsa-col-premium"><span class="dashicons dashicons-yes"></span></td>
					</tr>
					<tr>
						<td>
							<?php esc_html_e( 'Redirect Manager', 'technical-site-auditor' ); ?>
							<br><small class="tsa-feature-note"><?php esc_html_e( 'Enable in Modules menu', 'technical-site-auditor' ); ?></small>
						</td>
						<td class="tsa-col-free"><span class="dashicons dashicons-no"></span></td>
						<td class="tsa-col-premium"><span class="dashicons dashicons-yes"></span></td>
					</tr>
					<tr>
						<td>
							<?php esc_html_e( 'Meta Manager', 'technical-site-auditor' ); ?>
							<br><small class="tsa-feature-note"><?php esc_html_e( 'Enable in Modules menu', 'technical-site-auditor' ); ?></small>
						</td>
						<td class="tsa-col-free"><span class="dashicons dashicons-no"></span></td>
						<td class="tsa-col-premium"><span class="dashicons dashicons-yes"></span></td>
					</tr>
					<tr>
						<td>
							<?php esc_html_e( 'Breadcrumbs', 'technical-site-auditor' ); ?>
							<br><small class="tsa-feature-note"><?php esc_html_e( 'Enable in Modules menu', 'technical-site-auditor' ); ?></small>
						</td>
						<td class="tsa-col-free"><span class="dashicons dashicons-no"></span></td>
						<td class="tsa-col-premium"><span class="dashicons dashicons-yes"></span></td>
					</tr>
					<tr>
						<td>
							<?php esc_html_e( 'Export to CSV', 'technical-site-auditor' ); ?>
							<br><small class="tsa-feature-note"><?php esc_html_e( 'Export issues from any scan', 'technical-site-auditor' ); ?></small>
						</td>
						<td class="tsa-col-free"><span class="dashicons dashicons-yes"></span></td>
						<td class="tsa-col-premium"><span class="dashicons dashicons-yes"></span></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Priority support', 'technical-site-auditor' ); ?></td>
						<td class="tsa-col-free"><span class="dashicons dashicons-no"></span></td>
						<td class="tsa-col-premium"><span class="dashicons dashicons-yes"></span></td>
					</tr>
				</tbody>
			</table>

			<?php if ( ! wtsa_is_premium() ) : ?>
				<p style="margin-top: 20px; text-align: center;">
					<a href="https://pihlfelt.se/plugins/wp-technical-site-auditor/pricing" target="_blank" rel="noopener" class="button button-primary button-hero">
						<?php esc_html_e( 'Upgrade to Premium', 'technical-site-auditor' ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>

		<!-- WooCommerce Premium Checks -->
		<div class="tsa-card">
			<h2>
				<span class="dashicons dashicons-cart" style="color: #7f54b3;"></span>
				<?php esc_html_e( 'WooCommerce Checks', 'technical-site-auditor' ); ?>
				<span class="tsa-premium-badge"><?php esc_html_e( 'Premium', 'technical-site-auditor' ); ?></span>
			</h2>
			<p><?php esc_html_e( 'With Premium, you get access to 50+ WooCommerce-specific checks:', 'technical-site-auditor' ); ?></p>

			<div class="tsa-woo-checks-grid">
				<div class="tsa-woo-check-category">
					<h4><?php esc_html_e( 'Product Issues', 'technical-site-auditor' ); ?></h4>
					<ul>
						<li><?php esc_html_e( 'Products without category', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Products without image', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Products without SKU', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Products with short titles', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Products without description', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Thin product content', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Duplicate SKUs', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Duplicate product titles', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Products without gallery', 'technical-site-auditor' ); ?></li>
					</ul>
				</div>
				<div class="tsa-woo-check-category">
					<h4><?php esc_html_e( 'Variation Issues', 'technical-site-auditor' ); ?></h4>
					<ul>
						<li><?php esc_html_e( 'Variations without price', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Variations without image', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Too many variations', 'technical-site-auditor' ); ?></li>
					</ul>
				</div>
				<div class="tsa-woo-check-category">
					<h4><?php esc_html_e( 'Shipping Issues', 'technical-site-auditor' ); ?></h4>
					<ul>
						<li><?php esc_html_e( 'Products without weight', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Products without dimensions', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'No shipping zones', 'technical-site-auditor' ); ?></li>
					</ul>
				</div>
				<div class="tsa-woo-check-category">
					<h4><?php esc_html_e( 'Configuration Issues', 'technical-site-auditor' ); ?></h4>
					<ul>
						<li><?php esc_html_e( 'Cart page missing', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Checkout page missing', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'My Account page missing', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Terms page not set', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Privacy page not set', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'No payment gateways', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Tax not configured', 'technical-site-auditor' ); ?></li>
					</ul>
				</div>
				<div class="tsa-woo-check-category">
					<h4><?php esc_html_e( 'Performance & UX', 'technical-site-auditor' ); ?></h4>
					<ul>
						<li><?php esc_html_e( 'Out of stock visibility', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Low stock notifications', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Reviews disabled', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'AJAX cart disabled', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Missing cross-sells', 'technical-site-auditor' ); ?></li>
						<li><?php esc_html_e( 'Missing upsells', 'technical-site-auditor' ); ?></li>
					</ul>
				</div>
			</div>
		</div>

		<!-- All Auto-Fixes -->
		<div class="tsa-card">
			<h2>
				<span class="dashicons dashicons-admin-tools" style="color: #00a32a;"></span>
				<?php esc_html_e( 'Available Auto-Fixes', 'technical-site-auditor' ); ?>
				<span class="tsa-premium-badge"><?php esc_html_e( 'Premium', 'technical-site-auditor' ); ?></span>
			</h2>
			<p><?php esc_html_e( 'Premium users get access to 70+ one-click optimizations:', 'technical-site-auditor' ); ?></p>

			<?php
			$fixer_manager = new WTSA_Fixer_Manager();
			$all_fixers    = $fixer_manager->get_all();

			// Group fixers.
			$security_fixers    = array();
			$performance_fixers = array();
			$database_fixers    = array();
			$other_fixers       = array();

			$security_slugs    = array( 'disable_xmlrpc', 'disable_file_editing', 'hide_versions', 'delete_readme', 'protect_debug_log', 'block_user_enum', 'mixed_content', 'add_security_headers', 'add_hsts', 'add_noopener', 'auto_updates' );
			$performance_slugs = array( 'disable_emoji', 'disable_oembed', 'disable_jquery_migrate', 'remove_query_strings', 'heartbeat', 'lazy_load_iframes', 'add_gzip', 'add_browser_caching', 'defer_scripts', 'font_display', 'add_preconnect', 'elementor_optimize', 'divi_optimize' );
			$database_slugs    = array( 'optimize_autoload', 'optimize_tables', 'clean_revisions', 'clean_transients', 'clean_trash', 'clean_spam', 'convert_myisam', 'clean_orphaned_meta' );

			foreach ( $all_fixers as $fixer ) {
				$slug = $fixer->get_action();
				$info = array(
					'name' => $fixer->get_name(),
					'desc' => $fixer->get_description(),
				);

				if ( in_array( $slug, $security_slugs, true ) ) {
					$security_fixers[] = $info;
				} elseif ( in_array( $slug, $performance_slugs, true ) ) {
					$performance_fixers[] = $info;
				} elseif ( in_array( $slug, $database_slugs, true ) ) {
					$database_fixers[] = $info;
				} else {
					$other_fixers[] = $info;
				}
			}
			?>

			<div class="tsa-fixers-grid">
				<?php if ( ! empty( $security_fixers ) ) : ?>
					<div class="tsa-fixer-category">
						<h4><span class="dashicons dashicons-shield"></span> <?php esc_html_e( 'Security', 'technical-site-auditor' ); ?> (<?php echo count( $security_fixers ); ?>)</h4>
						<ul>
							<?php foreach ( $security_fixers as $fixer ) : ?>
								<li title="<?php echo esc_attr( $fixer['desc'] ); ?>"><?php echo esc_html( $fixer['name'] ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $performance_fixers ) ) : ?>
					<div class="tsa-fixer-category">
						<h4><span class="dashicons dashicons-performance"></span> <?php esc_html_e( 'Performance', 'technical-site-auditor' ); ?> (<?php echo count( $performance_fixers ); ?>)</h4>
						<ul>
							<?php foreach ( $performance_fixers as $fixer ) : ?>
								<li title="<?php echo esc_attr( $fixer['desc'] ); ?>"><?php echo esc_html( $fixer['name'] ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $database_fixers ) ) : ?>
					<div class="tsa-fixer-category">
						<h4><span class="dashicons dashicons-database"></span> <?php esc_html_e( 'Database', 'technical-site-auditor' ); ?> (<?php echo count( $database_fixers ); ?>)</h4>
						<ul>
							<?php foreach ( $database_fixers as $fixer ) : ?>
								<li title="<?php echo esc_attr( $fixer['desc'] ); ?>"><?php echo esc_html( $fixer['name'] ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $other_fixers ) ) : ?>
					<div class="tsa-fixer-category">
						<h4><span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'Other', 'technical-site-auditor' ); ?> (<?php echo count( $other_fixers ); ?>)</h4>
						<ul>
							<?php foreach ( $other_fixers as $fixer ) : ?>
								<li title="<?php echo esc_attr( $fixer['desc'] ); ?>"><?php echo esc_html( $fixer['name'] ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>
			</div>

			<p style="margin-top: 15px;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-optimize' ) ); ?>" class="button button-primary">
					<?php esc_html_e( 'Go to Optimize Page', 'technical-site-auditor' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-fixes' ) ); ?>" class="button">
					<?php esc_html_e( 'Manage Active Fixes', 'technical-site-auditor' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-help&tab=fixers' ) ); ?>" class="button">
					<?php esc_html_e( 'View Documentation', 'technical-site-auditor' ); ?>
				</a>
			</p>
		</div>
	</div>
<?php if ( ! $is_partial ) : ?>
</div>
<?php endif; ?>

