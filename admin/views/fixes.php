<?php
/**
 * Fixes Admin View.
 *
 * Shows active optimizations from the SINGLE source of truth (individual options).
 * Also shows fix history from backup manager for reverting.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Check if Unified Optimizer exists (premium only).
$has_unified_optimizer = class_exists( 'WTSA_Unified_Optimizer' );

if ( $has_unified_optimizer ) {
	// Premium version - get active fixes from Unified Optimizer.
	$optimizer    = WTSA_Unified_Optimizer::instance();
	$active_slugs = $optimizer->get_active();
	$all_items    = $optimizer->get_all_items();

	// Build active fixes array from optimizer.
	$active = array();
	foreach ( $active_slugs as $slug ) {
		if ( isset( $all_items[ $slug ] ) ) {
			$item     = $all_items[ $slug ];
			$active[] = array(
				'id'              => $slug,
				'fix_action'      => $slug,
				'fix_description' => $item['name'],
				'fix_type'        => $item['type'],
				'applied_at'      => '',
				'applied_by'      => 0,
				'affected_items'  => 1,
				'can_revert'      => ! empty( $item['revert'] ),
			);
		}
	}
} else {
	// Free version - check for leftover options from premium.
	// Must match ajax_cleanup_optimizations in class-admin.php exactly.
	$optimization_options = array(
		// Cleanup / Bloat Removal.
		'disable_emoji'              => array( 'wtsa_disable_emoji', 'Disable Emoji Scripts', 'runtime' ),
		'disable_oembed'             => array( 'wtsa_disable_oembed', 'Disable oEmbed', 'runtime' ),
		'remove_rsd_link'            => array( 'wtsa_disable_rsd_link', 'Remove RSD Link', 'runtime' ),
		'remove_wlw_manifest'        => array( 'wtsa_disable_wlw_manifest', 'Remove WLW Manifest', 'runtime' ),
		'remove_shortlink'           => array( 'wtsa_disable_shortlink', 'Remove Shortlink', 'runtime' ),
		'remove_feed_links'          => array( 'wtsa_disable_feed_links', 'Remove Feed Links', 'runtime' ),
		'remove_wp_version'          => array( 'wtsa_remove_generator', 'Hide WordPress Version', 'runtime' ),
		'hide_welcome_panel'         => array( 'wtsa_hide_welcome_panel', 'Hide Welcome Panel', 'runtime' ),
		'disable_comments'           => array( 'wtsa_disable_comments', 'Disable Comments', 'runtime' ),
		'disable_comments_menu'      => array( 'wtsa_disable_comments_menu', 'Hide Comments Menu', 'runtime' ),
		'disable_dashboard_widgets'  => array( 'wtsa_clean_dashboard_widgets', 'Remove Dashboard Widgets', 'runtime' ),
		'disable_admin_footer'       => array( 'wtsa_disable_admin_footer', 'Remove Admin Footer Text', 'runtime' ),
		'simplify_admin_bar'         => array( 'wtsa_simplify_admin_bar', 'Simplify Admin Bar', 'runtime' ),
		'disable_update_nags'        => array( 'wtsa_disable_update_nags', 'Disable Update Nags', 'runtime' ),
		'disable_unused_widgets'     => array( 'wtsa_unregister_unused_widgets', 'Disable Unused Widgets', 'runtime' ),

		// Performance.
		'disable_jquery_migrate'     => array( 'wtsa_disable_jquery_migrate', 'Disable jQuery Migrate', 'runtime' ),
		'remove_query_strings'       => array( 'wtsa_remove_query_strings', 'Remove Query Strings', 'runtime' ),
		'optimize_heartbeat'         => array( 'wtsa_optimize_heartbeat', 'Optimize Heartbeat API', 'runtime' ),
		'disable_dashicons_frontend' => array( 'wtsa_disable_dashicons_frontend', 'Disable Dashicons on Frontend', 'runtime' ),
		'lazy_load_iframes'          => array( 'wtsa_lazy_load_iframes', 'Lazy Load Iframes', 'runtime' ),
		'optimize_global_styles'     => array( 'wtsa_optimize_global_styles', 'Optimize Global Styles', 'runtime' ),
		'disable_heartbeat_frontend' => array( 'wtsa_disable_heartbeat_frontend', 'Disable Heartbeat on Frontend', 'runtime' ),
		'add_browser_caching'        => array( 'wtsa_add_browser_caching', 'Add Browser Caching', 'permanent' ),
		'add_gzip_compression'       => array( 'wtsa_add_gzip_compression', 'Enable GZIP Compression', 'permanent' ),
		'defer_render_blocking_js'   => array( 'wtsa_defer_render_blocking_js', 'Defer Render-Blocking JS', 'runtime' ),
		'conditional_block_css'      => array( 'wtsa_conditional_block_css', 'Conditional Block CSS', 'runtime' ),
		'elementor_optimize'         => array( 'wtsa_elementor_optimize', 'Optimize Elementor', 'permanent' ),
		'divi_optimize'              => array( 'wtsa_divi_optimize', 'Optimize Divi', 'permanent' ),

		// Security.
		'disable_xmlrpc'             => array( 'wtsa_disable_xmlrpc', 'Disable XML-RPC', 'runtime' ),
		'disable_file_editing'       => array( 'wtsa_disable_file_editing', 'Disable File Editing', 'runtime' ),
		'block_user_enumeration'     => array( 'wtsa_block_author_enumeration', 'Block User Enumeration', 'runtime' ),
		'disable_pingbacks'          => array( 'wtsa_disable_pingbacks', 'Disable Pingbacks', 'runtime' ),
		'disable_application_passwords' => array( 'wtsa_disable_application_passwords', 'Disable Application Passwords', 'runtime' ),
		'add_security_headers'       => array( 'wtsa_security_headers_php', 'Add Security Headers', 'runtime' ),
		'hide_php_version'           => array( 'wtsa_hide_php_version', 'Hide PHP Version', 'runtime' ),
		'restrict_rest_api'          => array( 'wtsa_restrict_rest_api', 'Restrict REST API', 'runtime' ),
		'disable_rest_users'         => array( 'wtsa_disable_rest_users', 'Hide Users from REST API', 'runtime' ),
		'add_hsts_header'            => array( 'wtsa_add_hsts_header', 'Add HSTS Header', 'runtime' ),
		'block_install_php'          => array( 'wtsa_block_install_php', 'Block install.php', 'permanent' ),
		'protect_debug_log'          => array( 'wtsa_protect_debug_log', 'Protect Debug Log', 'permanent' ),
		'disable_directory_listing'  => array( 'wtsa_disable_directory_listing', 'Disable Directory Listing', 'permanent' ),
		'delete_readme'              => array( 'wtsa_delete_readme', 'Delete Readme Files', 'permanent' ),
		'enable_auto_updates'        => array( 'wtsa_enable_auto_updates', 'Enable Auto Updates', 'runtime' ),
		'add_noopener'               => array( 'wtsa_add_noopener', 'Add Noopener to External Links', 'runtime' ),

		// Database.
		'clean_transients'           => array( 'wtsa_clean_transients', 'Clean Transients', 'database' ),
		'clean_revisions'            => array( 'wtsa_clean_revisions', 'Clean Revisions', 'database' ),
		'clean_spam'                 => array( 'wtsa_clean_spam', 'Clean Spam Comments', 'database' ),
		'clean_trash'                => array( 'wtsa_clean_trash', 'Clean Trash', 'database' ),
		'optimize_tables'            => array( 'wtsa_optimize_tables', 'Optimize Tables', 'database' ),
		'clean_orphaned_cron'        => array( 'wtsa_clean_orphaned_cron', 'Clean Orphaned Cron', 'database' ),
		'clean_auto_drafts'          => array( 'wtsa_clean_auto_drafts', 'Clean Auto Drafts', 'database' ),
		'limit_revisions'            => array( 'wtsa_limit_revisions', 'Limit Post Revisions', 'runtime' ),

		// Accessibility.
		'add_html_lang'              => array( 'wtsa_add_html_lang', 'Add HTML Lang Attribute', 'runtime' ),

		// WooCommerce.
		'disable_cart_fragments'     => array( 'wtsa_disable_cart_fragments', 'Disable Cart Fragments', 'runtime' ),
		'conditional_wc_assets'      => array( 'wtsa_conditional_wc_assets', 'Conditional WC Assets', 'runtime' ),
		'disable_password_meter'     => array( 'wtsa_disable_password_meter', 'Disable Password Meter', 'runtime' ),
		'disable_wc_blocks'          => array( 'wtsa_disable_wc_blocks', 'Disable WC Blocks', 'runtime' ),
		'disable_marketing_hub'      => array( 'wtsa_disable_marketing_hub', 'Disable Marketing Hub', 'runtime' ),
		'disable_marketplace_suggestions' => array( 'wtsa_disable_marketplace_suggestions', 'Disable Marketplace Suggestions', 'runtime' ),
	);

	// Find active options.
	$active = array();
	foreach ( $optimization_options as $slug => $data ) {
		if ( get_option( $data[0] ) ) {
			$active[] = array(
				'id'              => $slug,
				'fix_action'      => $slug,
				'fix_description' => $data[1],
				'fix_type'        => $data[2],
				'applied_at'      => '',
				'applied_by'      => 0,
				'affected_items'  => 1,
				'can_revert'      => true,
			);
		}
	}
}

// Get history from backup manager (for actual undo capability with backup data).
$manager = class_exists( 'WTSA_Fixer_Manager' ) ? new WTSA_Fixer_Manager() : null;
$history = $manager ? $manager->get_history( 50 ) : array();

// Check if being used as a partial (in combined view).
$is_partial = isset( $is_partial ) ? $is_partial : false;
?>

<?php if ( ! $is_partial ) : ?>
<div class="wrap tsa-wrap">
	<h1><?php esc_html_e( 'Auto-Fix Manager', 'technical-site-auditor' ); ?></h1>
<?php endif; ?>

	<?php if ( ! wtsa_is_premium() ) : ?>
		<?php if ( ! empty( $active ) ) : ?>
			<div class="notice notice-warning">
				<p>
					<strong><?php esc_html_e( 'Active optimizations detected.', 'technical-site-auditor' ); ?></strong>
					<?php esc_html_e( 'You have optimizations that were applied with a Premium license. You can deactivate these below, but applying new optimizations requires Premium.', 'technical-site-auditor' ); ?>
				</p>
			</div>
		<?php else : ?>
			<div class="notice notice-info">
				<p>
					<?php esc_html_e( 'Applying new optimizations requires a Premium license.', 'technical-site-auditor' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-settings&tab=license' ) ); ?>">
						<?php esc_html_e( 'View License Options', 'technical-site-auditor' ); ?>
					</a>
				</p>
			</div>
		<?php endif; ?>
	<?php endif; ?>

	<!-- Active Optimizations Section -->
	<div class="tsa-card">
		<h2>
			<?php esc_html_e( 'Active Optimizations', 'technical-site-auditor' ); ?>
			<span class="tsa-badge"><?php echo count( $active ); ?></span>
			<?php
			// Count how many active fixes can be reverted.
			$revertable_count = 0;
			foreach ( $active as $fix ) {
				if ( ! empty( $fix['can_revert'] ) ) {
					$revertable_count++;
				}
			}
			if ( $revertable_count > 1 ) :
			?>
				<button type="button"
					class="button button-secondary tsa-revert-all"
					style="margin-left: auto;">
					<?php
					printf(
						/* translators: %d: number of optimizations */
						esc_html__( 'Deactivate All (%d)', 'technical-site-auditor' ),
						absint( $revertable_count )
					);
					?>
				</button>
			<?php endif; ?>
		</h2>

		<?php if ( empty( $active ) ) : ?>
			<p class="tsa-empty-state">
				<?php esc_html_e( 'No optimizations currently active.', 'technical-site-auditor' ); ?>
			</p>
		<?php else : ?>
			<table class="tsa-table widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Optimization', 'technical-site-auditor' ); ?></th>
						<th><?php esc_html_e( 'Type', 'technical-site-auditor' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'technical-site-auditor' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $active as $fix ) : ?>
						<tr>
							<td>
								<strong><?php echo esc_html( $fix['fix_description'] ); ?></strong>
							</td>
							<td>
								<span class="tsa-type-badge tsa-type-<?php echo esc_attr( $fix['fix_type'] ); ?>">
									<?php echo esc_html( ucfirst( $fix['fix_type'] ) ); ?>
								</span>
							</td>
							<td>
								<?php if ( $fix['can_revert'] ) : ?>
									<button type="button"
										class="button tsa-deactivate-opt"
										data-slug="<?php echo esc_attr( $fix['fix_action'] ); ?>"
										data-description="<?php echo esc_attr( $fix['fix_description'] ); ?>">
										<?php esc_html_e( 'Deactivate', 'technical-site-auditor' ); ?>
									</button>
								<?php else : ?>
									<span class="tsa-no-revert" title="<?php esc_attr_e( 'This action cannot be undone', 'technical-site-auditor' ); ?>"><?php esc_html_e( 'Applied', 'technical-site-auditor' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>

	<!-- Link to Optimize Page -->
	<div class="tsa-card">
		<h2><?php esc_html_e( 'Apply New Optimizations', 'technical-site-auditor' ); ?></h2>
		<p><?php esc_html_e( 'To apply new optimizations and fixes, go to the Optimize page where you can browse all available options by category.', 'technical-site-auditor' ); ?></p>
		<p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-optimize' ) ); ?>" class="button button-primary">
				<span class="dashicons dashicons-performance" style="vertical-align: middle; margin-right: 5px;"></span>
				<?php esc_html_e( 'Go to Optimize Page', 'technical-site-auditor' ); ?>
			</a>
		</p>
	</div>

	<!-- History Section -->
	<div class="tsa-card">
		<h2><?php esc_html_e( 'Fix History', 'technical-site-auditor' ); ?></h2>

		<?php if ( empty( $history ) ) : ?>
			<p class="tsa-empty-state">
				<?php esc_html_e( 'No fix history.', 'technical-site-auditor' ); ?>
			</p>
		<?php else : ?>
			<table class="tsa-table widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Fix', 'technical-site-auditor' ); ?></th>
						<th><?php esc_html_e( 'Applied', 'technical-site-auditor' ); ?></th>
						<th><?php esc_html_e( 'Status', 'technical-site-auditor' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $history as $fix ) :
						// Check actual active state from unified optimizer (source of truth).
						$actual_active = in_array( $fix['fix_action'], $active_slugs, true );
					?>
						<tr class="<?php echo $actual_active ? '' : 'tsa-reverted'; ?>">
							<td><?php echo esc_html( $fix['fix_description'] ); ?></td>
							<td>
								<?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $fix['applied_at'] ) ) ); ?>
							</td>
							<td>
								<?php if ( $actual_active ) : ?>
									<span class="tsa-status tsa-status-active">
										<?php esc_html_e( 'Active', 'technical-site-auditor' ); ?>
									</span>
								<?php else : ?>
									<span class="tsa-status tsa-status-reverted">
										<?php esc_html_e( 'Reverted', 'technical-site-auditor' ); ?>
									</span>
									<?php if ( ! empty( $fix['reverted_at'] ) ) : ?>
									<br>
									<small class="tsa-muted">
										<?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $fix['reverted_at'] ) ) ); ?>
									</small>
									<?php endif; ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
<?php if ( ! $is_partial ) : ?>
</div>
<?php endif; ?>
