<?php
/**
 * Issues view.
 *
 * Displays issues with site-wide issues first, then page-specific.
 * Supports grouping by URL or by Issue Type.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get latest completed scan.
$latest_scan = $database->get_latest_completed_scan();

// Filters.
$current_checker  = isset( $_GET['checker'] ) ? sanitize_key( $_GET['checker'] ) : '';
$current_severity = isset( $_GET['severity'] ) ? sanitize_key( $_GET['severity'] ) : '';
$current_page     = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
$search           = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$view_mode        = isset( $_GET['view'] ) ? sanitize_key( $_GET['view'] ) : 'url'; // 'url' or 'type'.
$show_status      = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : ''; // '', 'ignored', 'fixed'.

// Get issues data.
$issue_counts      = array( 'critical' => 0, 'warning' => 0, 'notice' => 0, 'total' => 0 );
$site_wide_issues  = array();
$page_groups       = array();
$type_groups       = array();
$total             = 0;
$total_pages       = 1;

// Backup recommendation.
$backup_detector    = WTSA_Backup_Detector::instance();
$backup_info        = $backup_detector->get_recommendation();
$backup_dismissed   = $backup_detector->is_warning_dismissed();

// Get active fixes that can be undone.
$backup_manager     = new WTSA_Backup_Manager();
$active_fixes       = $backup_manager->get_active_fixes( array( 'per_page' => 20 ) );
$revertable_fixes   = array_filter( $active_fixes, function( $fix ) {
	return ! empty( $fix['can_revert'] );
} );

// Get dismissed counts.
$dismissed_counts = array( 'ignored' => 0, 'fixed' => 0 );
if ( $latest_scan ) {
	$dismissed_counts = $database->get_dismissed_counts( $latest_scan['id'] );
}

if ( $latest_scan ) {
	$query_args = array(
		'scan_id'  => $latest_scan['id'],
		'checker'  => $current_checker,
		'severity' => $current_severity,
		'search'   => $search,
	);

	// Add status filter.
	if ( 'ignored' === $show_status ) {
		$query_args['ignored'] = 1;
		$query_args['is_fixed'] = '';
	} elseif ( 'fixed' === $show_status ) {
		$query_args['is_fixed'] = 1;
		$query_args['ignored'] = '';
	}

	// Always get site-wide issues for the "By Page" view.
	if ( 'url' === $view_mode ) {
		$site_wide_issues = $database->get_site_wide_issues( $latest_scan['id'], $query_args );

		$page_data   = $database->get_page_specific_issues( array_merge( $query_args, array(
			'page'     => $current_page,
			'per_page' => 20,
		) ) );
		$page_groups = isset( $page_data['items'] ) ? $page_data['items'] : array();
		$total       = isset( $page_data['total'] ) ? $page_data['total'] : 0;
		$total_pages = isset( $page_data['pages'] ) ? $page_data['pages'] : 1;
	} else {
		// "By Issue Type" view.
		$type_data   = $database->get_issues_by_type( array_merge( $query_args, array(
			'page'     => $current_page,
			'per_page' => 20,
		) ) );
		$type_groups = isset( $type_data['items'] ) ? $type_data['items'] : array();
		$total       = isset( $type_data['total'] ) ? $type_data['total'] : 0;
		$total_pages = isset( $type_data['pages'] ) ? $type_data['pages'] : 1;
	}

	$issue_counts = $database->get_issue_counts( $latest_scan['id'] );
}

// Get all checkers for filter.
$checkers = WTSA_Core::instance()->get_checkers();

// Build URLs for view toggle.
$base_url      = wtsa_admin_url( 'issues' );
$url_view_url  = add_query_arg( array( 'view' => 'url', 'paged' => 1 ), $base_url );
$type_view_url = add_query_arg( array( 'view' => 'type', 'paged' => 1 ), $base_url );

// Preserve filters.
if ( $current_checker ) {
	$url_view_url  = add_query_arg( 'checker', $current_checker, $url_view_url );
	$type_view_url = add_query_arg( 'checker', $current_checker, $type_view_url );
}
if ( $current_severity ) {
	$url_view_url  = add_query_arg( 'severity', $current_severity, $url_view_url );
	$type_view_url = add_query_arg( 'severity', $current_severity, $type_view_url );
}
if ( $search ) {
	$url_view_url  = add_query_arg( 's', $search, $url_view_url );
	$type_view_url = add_query_arg( 's', $search, $type_view_url );
}

// Check if being used as a partial (in combined view).
$is_partial = isset( $is_partial ) ? $is_partial : false;

// Use appropriate base URL depending on context.
$issues_base_url = $is_partial ? admin_url( 'admin.php?page=wtsa-audit&tab=issues' ) : wtsa_admin_url( 'issues' );
$scan_url        = $is_partial ? admin_url( 'admin.php?page=wtsa-audit&tab=scan' ) : wtsa_admin_url( 'scan' );
?>

<?php if ( ! $is_partial ) : ?>
<div class="wrap tsa-wrap">
	<h1><?php esc_html_e( 'Issues', 'technical-site-auditor' ); ?></h1>
<?php endif; ?>

	<?php if ( ! $latest_scan ) : ?>
		<div class="tsa-notice tsa-notice-warning">
			<p>
				<?php esc_html_e( 'No scan data available.', 'technical-site-auditor' ); ?>
				<a href="<?php echo esc_url( wtsa_admin_url( 'scan' ) ); ?>"><?php esc_html_e( 'Run a scan', 'technical-site-auditor' ); ?></a>
			</p>
		</div>
	<?php else : ?>

		<?php // Backup Warning (only show if not dismissed and there are auto-fix issues). ?>
		<?php if ( ! $backup_dismissed && wtsa_is_premium() ) : ?>
			<div class="tsa-backup-warning" id="wtsa-backup-warning">
				<div class="tsa-backup-warning-content">
					<span class="dashicons dashicons-backup"></span>
					<div class="tsa-backup-warning-text">
						<strong><?php echo esc_html( $backup_info['title'] ); ?></strong>
						<p><?php echo wp_kses_post( $backup_info['message'] ); ?></p>
					</div>
					<div class="tsa-backup-warning-actions">
						<?php if ( ! empty( $backup_info['is_internal_action'] ) ) : ?>
							<button type="button" class="button button-primary" id="wtsa-create-quick-backup">
								<?php echo esc_html( $backup_info['action'] ); ?>
							</button>
							<?php if ( isset( $backup_info['secondary_action'] ) ) : ?>
								<a href="<?php echo esc_url( $backup_info['secondary_url'] ); ?>" class="button" target="_blank">
									<?php echo esc_html( $backup_info['secondary_action'] ); ?>
								</a>
							<?php endif; ?>
						<?php else : ?>
							<a href="<?php echo esc_url( $backup_info['url'] ); ?>" class="button button-primary" target="_blank">
								<?php echo esc_html( $backup_info['action'] ); ?>
							</a>
							<?php if ( isset( $backup_info['secondary_action'] ) ) : ?>
								<button type="button" class="button" id="wtsa-create-quick-backup">
									<?php echo esc_html( $backup_info['secondary_action'] ); ?>
								</button>
							<?php endif; ?>
						<?php endif; ?>
						<button type="button" class="button-link tsa-dismiss-backup-warning">
							<?php esc_html_e( 'Dismiss for 24h', 'technical-site-auditor' ); ?>
						</button>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<?php // Active Fixes Section - Show fixes that can be undone. ?>
		<?php if ( ! empty( $revertable_fixes ) && wtsa_is_premium() ) : ?>
			<div class="tsa-active-fixes-section">
				<div class="tsa-active-fixes-header">
					<span class="dashicons dashicons-backup"></span>
					<div class="tsa-active-fixes-info">
						<strong>
							<?php
							printf(
								/* translators: %d: number of fixes */
								esc_html( _n(
									'%d Applied Fix (can be undone)',
									'%d Applied Fixes (can be undone)',
									count( $revertable_fixes ),
									'technical-site-auditor'
								) ),
								absint( count( $revertable_fixes ) )
							);
							?>
						</strong>
						<p class="tsa-active-fixes-desc"><?php esc_html_e( 'These auto-fixes were recently applied and can be reverted.', 'technical-site-auditor' ); ?></p>
					</div>
					<div class="tsa-active-fixes-actions">
						<?php if ( count( $revertable_fixes ) > 1 ) : ?>
							<button type="button" class="button tsa-undo-all-fixes">
								<span class="dashicons dashicons-undo"></span>
								<?php esc_html_e( 'Undo All', 'technical-site-auditor' ); ?>
							</button>
						<?php endif; ?>
						<button type="button" class="button-link tsa-toggle-fixes-list">
							<span class="dashicons dashicons-arrow-down-alt2"></span>
							<?php esc_html_e( 'Show details', 'technical-site-auditor' ); ?>
						</button>
					</div>
				</div>
				<div class="tsa-active-fixes-list" style="display: none;">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Fix', 'technical-site-auditor' ); ?></th>
								<th><?php esc_html_e( 'Applied', 'technical-site-auditor' ); ?></th>
								<th><?php esc_html_e( 'Action', 'technical-site-auditor' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $revertable_fixes as $fix ) : ?>
								<tr data-backup-id="<?php echo esc_attr( $fix['id'] ); ?>">
									<td>
										<strong><?php echo esc_html( $fix['fix_description'] ); ?></strong>
										<?php if ( ! empty( $fix['affected_items'] ) && $fix['affected_items'] > 1 ) : ?>
											<span class="tsa-fix-count">(<?php echo esc_html( $fix['affected_items'] ); ?> <?php esc_html_e( 'items', 'technical-site-auditor' ); ?>)</span>
										<?php endif; ?>
									</td>
									<td>
										<?php
										printf(
											/* translators: %s: time ago */
											esc_html__( '%s ago', 'technical-site-auditor' ),
											esc_html( human_time_diff( strtotime( $fix['applied_at'] ) ) )
										);
										?>
									</td>
									<td>
										<button type="button" class="button button-small tsa-undo-fix" data-backup-id="<?php echo esc_attr( $fix['id'] ); ?>">
											<span class="dashicons dashicons-undo"></span>
											<?php esc_html_e( 'Undo', 'technical-site-auditor' ); ?>
										</button>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif; ?>

		<!-- Summary Cards -->
		<div class="tsa-issue-summary">
			<div class="tsa-count tsa-count-critical <?php echo 'critical' === $current_severity ? 'active' : ''; ?>">
				<a href="<?php echo esc_url( add_query_arg( array( 'severity' => 'critical', 'view' => $view_mode ), $base_url ) ); ?>">
					<span class="tsa-count-number"><?php echo esc_html( $issue_counts['critical'] ); ?></span>
					<span class="tsa-count-label"><?php esc_html_e( 'Critical', 'technical-site-auditor' ); ?></span>
				</a>
			</div>
			<div class="tsa-count tsa-count-warning <?php echo 'warning' === $current_severity ? 'active' : ''; ?>">
				<a href="<?php echo esc_url( add_query_arg( array( 'severity' => 'warning', 'view' => $view_mode ), $base_url ) ); ?>">
					<span class="tsa-count-number"><?php echo esc_html( $issue_counts['warning'] ); ?></span>
					<span class="tsa-count-label"><?php esc_html_e( 'Warnings', 'technical-site-auditor' ); ?></span>
				</a>
			</div>
			<div class="tsa-count tsa-count-notice <?php echo 'notice' === $current_severity ? 'active' : ''; ?>">
				<a href="<?php echo esc_url( add_query_arg( array( 'severity' => 'notice', 'view' => $view_mode ), $base_url ) ); ?>">
					<span class="tsa-count-number"><?php echo esc_html( $issue_counts['notice'] ); ?></span>
					<span class="tsa-count-label"><?php esc_html_e( 'Notices', 'technical-site-auditor' ); ?></span>
				</a>
			</div>
			<?php if ( $current_severity || $current_checker || $search ) : ?>
				<div class="tsa-count tsa-count-clear">
					<a href="<?php echo esc_url( add_query_arg( 'view', $view_mode, $base_url ) ); ?>">
						<?php esc_html_e( 'Clear filter', 'technical-site-auditor' ); ?>
					</a>
				</div>
			<?php endif; ?>
		</div>

		<!-- Status Tabs (Open / Ignored / Fixed) -->
		<?php
		$status_base_url    = add_query_arg( array( 'view' => $view_mode, 'paged' => 1 ), $base_url );
		$open_url           = remove_query_arg( 'status', $status_base_url );
		$ignored_url        = add_query_arg( 'status', 'ignored', $status_base_url );
		$fixed_url          = add_query_arg( 'status', 'fixed', $status_base_url );
		?>
		<div class="tsa-status-tabs">
			<a href="<?php echo esc_url( $open_url ); ?>" class="tsa-status-tab <?php echo '' === $show_status ? 'active' : ''; ?>">
				<span class="dashicons dashicons-warning"></span>
				<?php esc_html_e( 'Open Issues', 'technical-site-auditor' ); ?>
				<span class="tsa-tab-count"><?php echo esc_html( $issue_counts['total'] ); ?></span>
			</a>
			<a href="<?php echo esc_url( $ignored_url ); ?>" class="tsa-status-tab <?php echo 'ignored' === $show_status ? 'active' : ''; ?>">
				<span class="dashicons dashicons-hidden"></span>
				<?php esc_html_e( 'Ignored', 'technical-site-auditor' ); ?>
				<span class="tsa-tab-count"><?php echo esc_html( $dismissed_counts['ignored'] ); ?></span>
			</a>
			<a href="<?php echo esc_url( $fixed_url ); ?>" class="tsa-status-tab <?php echo 'fixed' === $show_status ? 'active' : ''; ?>">
				<span class="dashicons dashicons-yes-alt"></span>
				<?php esc_html_e( 'Manually Fixed', 'technical-site-auditor' ); ?>
				<span class="tsa-tab-count"><?php echo esc_html( $dismissed_counts['fixed'] ); ?></span>
			</a>
		</div>

		<!-- View Toggle & Filters -->
		<div class="tsa-filters-row">
			<div class="tsa-view-toggle">
				<span class="tsa-view-label"><?php esc_html_e( 'Group by:', 'technical-site-auditor' ); ?></span>
				<a href="<?php echo esc_url( $url_view_url ); ?>" class="button <?php echo 'url' === $view_mode ? 'button-primary' : ''; ?>">
					<span class="dashicons dashicons-admin-page"></span>
					<?php esc_html_e( 'Page', 'technical-site-auditor' ); ?>
				</a>
				<a href="<?php echo esc_url( $type_view_url ); ?>" class="button <?php echo 'type' === $view_mode ? 'button-primary' : ''; ?>">
					<span class="dashicons dashicons-category"></span>
					<?php esc_html_e( 'Issue Type', 'technical-site-auditor' ); ?>
				</a>
			</div>

			<div class="tsa-filters">
				<form method="get" action="">
					<input type="hidden" name="page" value="wtsa-issues">
					<input type="hidden" name="view" value="<?php echo esc_attr( $view_mode ); ?>">

					<select name="checker">
						<option value=""><?php esc_html_e( 'All Checkers', 'technical-site-auditor' ); ?></option>
						<?php foreach ( $checkers as $slug => $checker ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $current_checker, $slug ); ?>>
								<?php echo esc_html( $checker->get_name() ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search...', 'technical-site-auditor' ); ?>">

					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'technical-site-auditor' ); ?></button>
				</form>
			</div>

			<div class="tsa-export-actions">
				<a href="<?php echo esc_url( admin_url( 'admin-ajax.php?action=wtsa_export_issues&scan_id=' . $latest_scan['id'] . '&nonce=' . wp_create_nonce( 'wtsa_ajax' ) ) ); ?>" class="button">
					<span class="dashicons dashicons-download"></span>
					<?php esc_html_e( 'Export CSV', 'technical-site-auditor' ); ?>
				</a>
			</div>
		</div>

		<?php if ( 'url' === $view_mode ) : ?>
			<!-- ========================================== -->
			<!-- VIEW: GROUP BY PAGE (with Site-Wide first) -->
			<!-- ========================================== -->

			<?php if ( empty( $site_wide_issues ) && empty( $page_groups ) ) : ?>
				<div class="tsa-notice tsa-notice-success">
					<p><?php esc_html_e( 'No issues found matching your filters.', 'technical-site-auditor' ); ?></p>
				</div>
			<?php else : ?>

				<?php // Site-Wide Issues Section. ?>
				<?php if ( ! empty( $site_wide_issues ) ) : ?>
					<div class="tsa-section tsa-section-sitewide">
						<h2 class="tsa-section-title">
							<span class="dashicons dashicons-admin-site-alt3"></span>
							<?php esc_html_e( 'Site-Wide Issues', 'technical-site-auditor' ); ?>
							<span class="tsa-section-count"><?php echo count( $site_wide_issues ); ?></span>
						</h2>
						<p class="tsa-section-desc"><?php esc_html_e( 'These issues affect your entire site and only need to be fixed once.', 'technical-site-auditor' ); ?></p>

						<div class="tsa-sitewide-issues">
							<table class="tsa-issues-table tsa-sitewide-table">
								<tbody>
									<?php foreach ( $site_wide_issues as $issue ) : ?>
										<?php
										$issue_details   = WTSA_Issue_Details::get( $issue['issue_type'] );
										$has_kb_details  = WTSA_Issue_Details::has_details( $issue['issue_type'] );
										$raw_details     = ! empty( $issue['details'] ) ? $issue['details'] : array();
										$fix_guidance    = wtsa_get_fix_guidance( $issue['issue_type'], $issue['fix_type'] );
										$all_ids         = ! empty( $issue['all_ids'] ) ? $issue['all_ids'] : array( $issue['id'] );
										$all_ids_json    = wp_json_encode( array_map( 'intval', $all_ids ) );
										?>
										<tr class="tsa-issue tsa-issue-<?php echo esc_attr( $issue['severity'] ); ?> tsa-issue-sitewide" data-issue-ids="<?php echo esc_attr( $all_ids_json ); ?>">
											<td class="tsa-col-severity">
												<span class="tsa-severity tsa-severity-<?php echo esc_attr( $issue['severity'] ); ?>">
													<?php echo esc_html( wtsa_get_severity_label( $issue['severity'] ) ); ?>
												</span>
											</td>
											<td class="tsa-col-issue">
												<strong><?php echo esc_html( $issue['title'] ); ?></strong>
												<?php if ( ! empty( $issue['description'] ) ) : ?>
													<p class="tsa-issue-desc"><?php echo esc_html( $issue['description'] ); ?></p>
												<?php endif; ?>

												<?php
												$formatted_details = wtsa_format_issue_details( $issue['issue_type'], $raw_details );
												if ( ! empty( $formatted_details ) ) :
												?>
													<div class="tsa-issue-found">
														<?php echo wp_kses_post( $formatted_details ); ?>
													</div>
												<?php endif; ?>

												<?php
												// Show "How to fix" for non-auto fixes OR for auto-fixes in free version (since they can't auto-fix).
												$show_fix_btn     = ( ! empty( $fix_guidance ) && ( 'auto' !== $issue['fix_type'] || ! wtsa_is_premium() ) );
												$show_details_btn = $has_kb_details;
												if ( $show_fix_btn || $show_details_btn ) :
												?>
												<div class="tsa-issue-buttons">
													<?php if ( $show_fix_btn ) : ?>
														<button type="button" class="tsa-toggle-btn tsa-toggle-fix-btn">
															<span class="dashicons dashicons-admin-tools"></span>
															<?php esc_html_e( 'How to fix', 'technical-site-auditor' ); ?>
														</button>
													<?php endif; ?>
													<?php if ( $show_details_btn ) : ?>
														<button type="button" class="tsa-toggle-btn tsa-toggle-details-btn">
															<span class="dashicons dashicons-info-outline"></span>
															<?php esc_html_e( 'Why this matters', 'technical-site-auditor' ); ?>
														</button>
													<?php endif; ?>
												</div>
												<?php endif; ?>

												<?php if ( $show_fix_btn ) : ?>
													<div class="tsa-fix-guidance" style="display: none;">
														<p><?php echo wp_kses_post( $fix_guidance ); ?></p>
													</div>
												<?php endif; ?>

												<?php if ( $show_details_btn ) : ?>
													<div class="tsa-issue-details" style="display: none;">
														<div class="tsa-detail-section">
															<strong><?php esc_html_e( 'Why this matters:', 'technical-site-auditor' ); ?></strong>
															<p><?php echo esc_html( $issue_details['why'] ); ?></p>
														</div>
														<div class="tsa-detail-section">
															<strong><?php esc_html_e( 'Impact:', 'technical-site-auditor' ); ?></strong>
															<p><?php echo esc_html( $issue_details['impact'] ); ?></p>
														</div>
													</div>
												<?php endif; ?>
											</td>
											<td class="tsa-col-fix">
												<span class="tsa-fix-type tsa-fix-type-<?php echo esc_attr( $issue['fix_type'] ); ?>">
													<?php echo esc_html( wtsa_get_fix_type_label( $issue['fix_type'] ) ); ?>
												</span>
											</td>
											<td class="tsa-col-actions">
												<?php if ( 'auto' === $issue['fix_type'] && wtsa_is_premium() ) : ?>
													<button type="button" class="button button-primary button-small tsa-apply-fix" data-issue-id="<?php echo esc_attr( $issue['id'] ); ?>" data-issue-type="<?php echo esc_attr( $issue['issue_type'] ); ?>">
														<?php esc_html_e( 'Auto-Fix', 'technical-site-auditor' ); ?>
													</button>
												<?php elseif ( 'auto' === $issue['fix_type'] ) : ?>
													<span class="tsa-premium-badge"><?php esc_html_e( 'Premium', 'technical-site-auditor' ); ?></span>
												<?php endif; ?>
												<?php if ( 'ignored' === $show_status ) : ?>
												<button type="button" class="button button-small tsa-restore-sitewide">
													<?php esc_html_e( 'Restore', 'technical-site-auditor' ); ?>
												</button>
											<?php elseif ( 'fixed' === $show_status ) : ?>
												<button type="button" class="button button-small tsa-reopen-sitewide">
													<?php esc_html_e( 'Reopen', 'technical-site-auditor' ); ?>
												</button>
											<?php else : ?>
												<button type="button" class="button button-small tsa-mark-fixed-sitewide">
													<?php esc_html_e( 'Fixed', 'technical-site-auditor' ); ?>
												</button>
												<button type="button" class="button button-small tsa-mark-ignored-sitewide">
													<?php esc_html_e( 'Ignore', 'technical-site-auditor' ); ?>
												</button>
											<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
				<?php endif; ?>

				<?php // Page-Specific Issues Section. ?>
				<?php if ( ! empty( $page_groups ) ) : ?>
					<div class="tsa-section tsa-section-pages">
						<h2 class="tsa-section-title">
							<span class="dashicons dashicons-admin-page"></span>
							<?php esc_html_e( 'Page-Specific Issues', 'technical-site-auditor' ); ?>
							<span class="tsa-section-count"><?php echo esc_html( $total ); ?></span>
						</h2>
						<p class="tsa-section-desc"><?php esc_html_e( 'These issues are specific to individual pages.', 'technical-site-auditor' ); ?></p>

						<div class="tsa-issues-grouped">
							<?php foreach ( $page_groups as $group ) : ?>
								<?php
								$max_severity = 'notice';
								if ( $group['critical_count'] > 0 ) {
									$max_severity = 'critical';
								} elseif ( $group['warning_count'] > 0 ) {
									$max_severity = 'warning';
								}
								$url_path = wp_parse_url( $group['url'], PHP_URL_PATH ) ?: '/';
								?>
								<div class="tsa-url-group tsa-url-group-<?php echo esc_attr( $max_severity ); ?>">
									<div class="tsa-url-header" data-toggle="wtsa-url-issues">
										<div class="tsa-url-toggle">
											<span class="dashicons dashicons-arrow-right-alt2"></span>
										</div>
										<div class="tsa-url-info">
											<strong class="tsa-url-title"><?php echo esc_html( $group['title'] ?: $url_path ); ?></strong>
											<a href="<?php echo esc_url( $group['url'] ); ?>" target="_blank" rel="noopener" class="tsa-url-link">
												<?php echo esc_html( $url_path ); ?>
												<span class="dashicons dashicons-external"></span>
											</a>
										</div>
										<div class="tsa-url-counts">
											<?php if ( $group['critical_count'] > 0 ) : ?>
												<span class="tsa-count-badge tsa-count-badge-critical"><?php echo esc_html( $group['critical_count'] ); ?></span>
											<?php endif; ?>
											<?php if ( $group['warning_count'] > 0 ) : ?>
												<span class="tsa-count-badge tsa-count-badge-warning"><?php echo esc_html( $group['warning_count'] ); ?></span>
											<?php endif; ?>
											<?php if ( $group['notice_count'] > 0 ) : ?>
												<span class="tsa-count-badge tsa-count-badge-notice"><?php echo esc_html( $group['notice_count'] ); ?></span>
											<?php endif; ?>
										</div>
									</div>

									<div class="tsa-url-issues" style="display: none;">
										<table class="tsa-issues-table">
											<tbody>
												<?php foreach ( $group['issues'] as $issue ) : ?>
													<?php
													$issue_details   = WTSA_Issue_Details::get( $issue['issue_type'] );
													$has_kb_details  = WTSA_Issue_Details::has_details( $issue['issue_type'] );
													$raw_details     = ! empty( $issue['details'] ) ? $issue['details'] : array();
													$fix_guidance    = wtsa_get_fix_guidance( $issue['issue_type'], $issue['fix_type'] );
													?>
													<tr class="tsa-issue tsa-issue-<?php echo esc_attr( $issue['severity'] ); ?>" data-issue-id="<?php echo esc_attr( $issue['id'] ); ?>">
														<td class="tsa-col-severity">
															<span class="tsa-severity tsa-severity-<?php echo esc_attr( $issue['severity'] ); ?>">
																<?php echo esc_html( wtsa_get_severity_label( $issue['severity'] ) ); ?>
															</span>
														</td>
														<td class="tsa-col-issue">
															<strong><?php echo esc_html( $issue['title'] ); ?></strong>
															<?php if ( ! empty( $issue['description'] ) ) : ?>
																<p class="tsa-issue-desc"><?php echo esc_html( $issue['description'] ); ?></p>
															<?php endif; ?>

															<?php
															$formatted_details = wtsa_format_issue_details( $issue['issue_type'], $raw_details );
															if ( ! empty( $formatted_details ) ) :
															?>
																<div class="tsa-issue-found">
																	<?php echo wp_kses_post( $formatted_details ); ?>
																</div>
															<?php endif; ?>

															<?php
															// Show "How to fix" for non-auto fixes OR for auto-fixes in free version (since they can't auto-fix).
												$show_fix_btn     = ( ! empty( $fix_guidance ) && ( 'auto' !== $issue['fix_type'] || ! wtsa_is_premium() ) );
															$show_details_btn = $has_kb_details;
															if ( $show_fix_btn || $show_details_btn ) :
															?>
															<div class="tsa-issue-buttons">
																<?php if ( $show_fix_btn ) : ?>
																	<button type="button" class="tsa-toggle-btn tsa-toggle-fix-btn">
																		<span class="dashicons dashicons-admin-tools"></span>
																		<?php esc_html_e( 'How to fix', 'technical-site-auditor' ); ?>
																	</button>
																<?php endif; ?>
																<?php if ( $show_details_btn ) : ?>
																	<button type="button" class="tsa-toggle-btn tsa-toggle-details-btn">
																		<span class="dashicons dashicons-info-outline"></span>
																		<?php esc_html_e( 'Why this matters', 'technical-site-auditor' ); ?>
																	</button>
																<?php endif; ?>
															</div>
															<?php endif; ?>

															<?php if ( $show_fix_btn ) : ?>
																<div class="tsa-fix-guidance" style="display: none;">
																	<p><?php echo wp_kses_post( $fix_guidance ); ?></p>
																</div>
															<?php endif; ?>

															<?php if ( $show_details_btn ) : ?>
																<div class="tsa-issue-details" style="display: none;">
																	<div class="tsa-detail-section">
																		<strong><?php esc_html_e( 'Why this matters:', 'technical-site-auditor' ); ?></strong>
																		<p><?php echo esc_html( $issue_details['why'] ); ?></p>
																	</div>
																	<div class="tsa-detail-section">
																		<strong><?php esc_html_e( 'Impact:', 'technical-site-auditor' ); ?></strong>
																		<p><?php echo esc_html( $issue_details['impact'] ); ?></p>
																	</div>
																</div>
															<?php endif; ?>
														</td>
														<td class="tsa-col-fix">
															<span class="tsa-fix-type tsa-fix-type-<?php echo esc_attr( $issue['fix_type'] ); ?>">
																<?php echo esc_html( wtsa_get_fix_type_label( $issue['fix_type'] ) ); ?>
															</span>
														</td>
														<td class="tsa-col-actions">
															<?php if ( 'auto' === $issue['fix_type'] && wtsa_is_premium() ) : ?>
																<button type="button" class="button button-small tsa-apply-fix" data-issue-id="<?php echo esc_attr( $issue['id'] ); ?>" data-issue-type="<?php echo esc_attr( $issue['issue_type'] ); ?>">
																	<?php esc_html_e( 'Auto-Fix', 'technical-site-auditor' ); ?>
																</button>
															<?php elseif ( 'auto' === $issue['fix_type'] ) : ?>
																<span class="tsa-premium-badge"><?php esc_html_e( 'Premium', 'technical-site-auditor' ); ?></span>
															<?php endif; ?>
															<?php if ( 'ignored' === $show_status ) : ?>
																<button type="button" class="button button-small tsa-restore" data-issue-id="<?php echo esc_attr( $issue['id'] ); ?>">
																	<?php esc_html_e( 'Restore', 'technical-site-auditor' ); ?>
																</button>
															<?php elseif ( 'fixed' === $show_status ) : ?>
																<button type="button" class="button button-small tsa-reopen" data-issue-id="<?php echo esc_attr( $issue['id'] ); ?>">
																	<?php esc_html_e( 'Reopen', 'technical-site-auditor' ); ?>
																</button>
															<?php else : ?>
																<button type="button" class="button button-small tsa-mark-fixed" data-issue-id="<?php echo esc_attr( $issue['id'] ); ?>">
																	<?php esc_html_e( 'Fixed', 'technical-site-auditor' ); ?>
																</button>
																<button type="button" class="button button-small tsa-mark-ignored" data-issue-id="<?php echo esc_attr( $issue['id'] ); ?>">
																	<?php esc_html_e( 'Ignore', 'technical-site-auditor' ); ?>
																</button>
															<?php endif; ?>
														</td>
													</tr>
												<?php endforeach; ?>
											</tbody>
										</table>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endif; ?>

				<!-- Pagination (for page-specific issues) -->
				<?php if ( $total_pages > 1 ) : ?>
					<div class="tsa-pagination">
						<?php
						echo wp_kses_post( paginate_links( array(
							'base'      => add_query_arg( 'paged', '%#%' ),
							'format'    => '',
							'current'   => $current_page,
							'total'     => $total_pages,
							'prev_text' => '&laquo;',
							'next_text' => '&raquo;',
						) ) );
						?>
					</div>
				<?php endif; ?>

			<?php endif; ?>

		<?php else : ?>
			<!-- ================================ -->
			<!-- VIEW: GROUP BY ISSUE TYPE       -->
			<!-- ================================ -->

			<?php if ( empty( $type_groups ) ) : ?>
				<div class="tsa-notice tsa-notice-success">
					<p><?php esc_html_e( 'No issues found matching your filters.', 'technical-site-auditor' ); ?></p>
				</div>
			<?php else : ?>
				<p class="tsa-results-info">
					<?php
					printf(
						/* translators: %d: number of issue types */
						esc_html( _n( '%d unique issue type', '%d unique issue types', $total, 'technical-site-auditor' ) ),
						esc_html( $total )
					);
					?>
				</p>

				<div class="tsa-issues-by-type">
					<?php foreach ( $type_groups as $group ) : ?>
						<?php
						$issue_ids_json  = wp_json_encode( $group['issue_ids'] );
						$checker_obj     = isset( $checkers[ $group['checker'] ] ) ? $checkers[ $group['checker'] ] : null;
						$checker_name    = $checker_obj ? $checker_obj->get_name() : ucfirst( $group['checker'] );
						$issue_details   = WTSA_Issue_Details::get( $group['issue_type'] );
						$fix_guidance    = wtsa_get_fix_guidance( $group['issue_type'], $group['fix_type'] );
						$formatted_details = wtsa_format_issue_details( $group['issue_type'], $group['details'] );
						$is_site_wide    = WTSA_Issue_Classifier::is_site_wide( $group['issue_type'] );
						?>
						<div class="tsa-type-group tsa-type-group-<?php echo esc_attr( $group['severity'] ); ?>" data-issue-ids="<?php echo esc_attr( $issue_ids_json ); ?>">
							<div class="tsa-type-header">
								<div class="tsa-type-toggle">
									<span class="dashicons dashicons-arrow-right-alt2"></span>
								</div>
								<div class="tsa-type-info">
									<span class="tsa-severity tsa-severity-<?php echo esc_attr( $group['severity'] ); ?>">
										<?php echo esc_html( wtsa_get_severity_label( $group['severity'] ) ); ?>
									</span>
									<strong class="tsa-type-title"><?php echo esc_html( $group['title'] ); ?></strong>
									<?php if ( $is_site_wide ) : ?>
										<span class="tsa-sitewide-badge" title="<?php esc_attr_e( 'This issue affects the entire site', 'technical-site-auditor' ); ?>">
											<span class="dashicons dashicons-admin-site-alt3"></span>
											<?php esc_html_e( 'Site-wide', 'technical-site-auditor' ); ?>
										</span>
									<?php endif; ?>
									<span class="tsa-type-checker"><?php echo esc_html( $checker_name ); ?></span>
								</div>
								<div class="tsa-type-counts">
									<span class="tsa-affected-count">
										<span class="dashicons dashicons-admin-page"></span>
										<?php
										printf(
											/* translators: %d: number of pages */
											esc_html( _n( '%d page', '%d pages', $group['unique_urls'], 'technical-site-auditor' ) ),
											esc_html( $group['unique_urls'] )
										);
										?>
									</span>
									<span class="tsa-fix-type tsa-fix-type-<?php echo esc_attr( $group['fix_type'] ); ?>">
										<?php echo esc_html( wtsa_get_fix_type_label( $group['fix_type'] ) ); ?>
									</span>
								</div>
								<div class="tsa-type-actions">
									<?php if ( 'ignored' === $show_status ) : ?>
										<button type="button" class="button button-small tsa-bulk-restore">
											<?php esc_html_e( 'Restore All', 'technical-site-auditor' ); ?>
										</button>
									<?php elseif ( 'fixed' === $show_status ) : ?>
										<button type="button" class="button button-small tsa-bulk-reopen">
											<?php esc_html_e( 'Reopen All', 'technical-site-auditor' ); ?>
										</button>
									<?php else : ?>
										<?php if ( 'auto' === $group['fix_type'] && wtsa_is_premium() ) : ?>
											<button type="button" class="button button-primary button-small tsa-bulk-fix" data-issue-type="<?php echo esc_attr( $group['issue_type'] ); ?>">
												<span class="dashicons dashicons-yes"></span>
												<?php esc_html_e( 'Auto-Fix All', 'technical-site-auditor' ); ?>
											</button>
										<?php endif; ?>
										<button type="button" class="button button-small tsa-bulk-mark-fixed">
											<?php esc_html_e( 'Mark All Fixed', 'technical-site-auditor' ); ?>
										</button>
										<button type="button" class="button button-small tsa-bulk-ignore">
											<?php esc_html_e( 'Ignore All', 'technical-site-auditor' ); ?>
										</button>
									<?php endif; ?>
								</div>
							</div>

							<div class="tsa-type-details" style="display: none;">
								<?php if ( ! empty( $formatted_details ) ) : ?>
									<div class="tsa-issue-found">
										<?php echo wp_kses_post( $formatted_details ); ?>
									</div>
								<?php endif; ?>

								<?php if ( ! empty( $fix_guidance ) ) : ?>
									<div class="tsa-fix-guidance-inline">
										<strong><span class="dashicons dashicons-admin-tools"></span> <?php esc_html_e( 'How to fix:', 'technical-site-auditor' ); ?></strong>
										<p><?php echo wp_kses_post( $fix_guidance ); ?></p>
									</div>
								<?php endif; ?>

								<?php if ( ! empty( $issue_details['why'] ) ) : ?>
									<div class="tsa-kb-inline">
										<strong><span class="dashicons dashicons-info-outline"></span> <?php esc_html_e( 'Why this matters:', 'technical-site-auditor' ); ?></strong>
										<p><?php echo esc_html( $issue_details['why'] ); ?></p>
									</div>
								<?php endif; ?>

								<div class="tsa-affected-urls">
									<strong><?php esc_html_e( 'Affected pages:', 'technical-site-auditor' ); ?></strong>
									<ul class="tsa-url-list">
										<?php foreach ( $group['affected_urls'] as $affected ) : ?>
											<?php $url_path = wp_parse_url( $affected['url'], PHP_URL_PATH ) ?: '/'; ?>
											<li>
												<a href="<?php echo esc_url( $affected['url'] ); ?>" target="_blank" rel="noopener">
													<?php echo esc_html( $url_path ); ?>
													<span class="dashicons dashicons-external"></span>
												</a>
											</li>
										<?php endforeach; ?>
										<?php if ( $group['unique_urls'] > 10 ) : ?>
											<li class="tsa-more-urls">
												<?php
												printf(
													/* translators: %d: number of additional pages */
													esc_html__( '... and %d more pages', 'technical-site-auditor' ),
													absint( $group['unique_urls'] - 10 )
												);
												?>
											</li>
										<?php endif; ?>
									</ul>
								</div>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<!-- Pagination -->
				<?php if ( $total_pages > 1 ) : ?>
					<div class="tsa-pagination">
						<?php
						echo wp_kses_post( paginate_links( array(
							'base'      => add_query_arg( 'paged', '%#%' ),
							'format'    => '',
							'current'   => $current_page,
							'total'     => $total_pages,
							'prev_text' => '&laquo;',
							'next_text' => '&raquo;',
						) ) );
						?>
					</div>
				<?php endif; ?>

			<?php endif; ?>

		<?php endif; ?>

		<?php
		// Calculate passed checks - issue types with no problems found.
		$all_issue_types = array();
		$found_issue_types = array();

		// Get ACTIVE checkers only (enabled in settings).
		$active_checkers = WTSA_Core::instance()->get_active_checkers();

		// Get all possible issue types from active checkers.
		foreach ( $active_checkers as $slug => $checker ) {
			// Skip checkers that aren't available (e.g., WooCommerce not installed).
			if ( method_exists( $checker, 'is_available' ) && ! $checker->is_available() ) {
				continue;
			}

			// Skip premium-only checkers for free users.
			if ( method_exists( $checker, 'requires_premium' ) && $checker->requires_premium() && ! wtsa_is_premium() ) {
				continue;
			}

			$definitions = $checker->get_issue_definitions();
			foreach ( $definitions as $type => $def ) {
				$all_issue_types[ $type ] = array(
					'title'    => $def['title'],
					'checker'  => $checker->get_name(),
					'severity' => $def['severity'] ?? 'notice',
				);
			}
		}

		// Get found issue types from current scan.
		if ( $latest_scan ) {
			$all_issues = $database->get_all_issue_types( $latest_scan['id'] );
			foreach ( $all_issues as $issue ) {
				$found_issue_types[ $issue['issue_type'] ] = true;
			}
		}

		// Calculate passed checks.
		$passed_checks = array();
		foreach ( $all_issue_types as $type => $info ) {
			if ( ! isset( $found_issue_types[ $type ] ) ) {
				$passed_checks[ $type ] = $info;
			}
		}

		// Group passed checks by checker.
		$passed_by_checker = array();
		foreach ( $passed_checks as $type => $info ) {
			$checker_name = $info['checker'];
			if ( ! isset( $passed_by_checker[ $checker_name ] ) ) {
				$passed_by_checker[ $checker_name ] = array();
			}
			$passed_by_checker[ $checker_name ][] = array(
				'type'  => $type,
				'title' => $info['title'],
			);
		}
		ksort( $passed_by_checker );
		?>

		<?php if ( $latest_scan && ! empty( $passed_checks ) ) : ?>
			<!-- Passed Checks Section -->
			<div class="tsa-section tsa-section-passed">
				<h2 class="tsa-section-title tsa-passed-toggle" style="cursor: pointer;">
					<span class="dashicons dashicons-yes-alt"></span>
					<?php esc_html_e( 'Passed Checks', 'technical-site-auditor' ); ?>
					<span class="tsa-section-count tsa-count-passed"><?php echo count( $passed_checks ); ?></span>
					<span class="dashicons dashicons-arrow-down-alt2 tsa-toggle-icon"></span>
				</h2>
				<p class="tsa-section-desc"><?php esc_html_e( 'These checks found no issues.', 'technical-site-auditor' ); ?></p>

				<div class="tsa-passed-checks" style="display: none;">
					<?php foreach ( $passed_by_checker as $checker_name => $checks ) : ?>
						<div class="tsa-passed-group">
							<h4><?php echo esc_html( $checker_name ); ?></h4>
							<ul class="tsa-passed-list">
								<?php foreach ( $checks as $check ) : ?>
									<li>
										<span class="dashicons dashicons-yes"></span>
										<?php echo esc_html( $check['title'] ); ?>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>

	<?php endif; ?>

<?php if ( ! $is_partial ) : ?>
</div>
<?php endif; ?>
