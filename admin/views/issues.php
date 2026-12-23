<?php
/**
 * Issues screen.
 *
 * Run scan + inline progress, completeness, the four status tabs
 * (Open | Fix active, still detected | Ignored | Resolved), filters, the
 * "By page" and "By check" views and the passed checks.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$filters  = WTSA_Admin::issue_filters();
$latest   = WTSA_Admin::get_latest_scan();
$scan     = WTSA_Admin::get_latest_completed_scan();
$checkers = WTSA_Core::instance()->get_checkers();
$statuses = WTSA_Admin::status_labels();
$ignored  = WTSA_Admin::get_ignored_checks();

if ( $scan ) {
	WTSA_Admin::apply_ignored_checks( (int) $scan['id'] );
}

$summary = $scan ? WTSA_Admin::get_issue_summary( (int) $scan['id'] ) : null;
$list    = $scan ? WTSA_Admin::get_issue_list( (int) $scan['id'], $filters ) : null;

$has_filters = '' !== $filters['severity'] || '' !== $filters['checker'] || '' !== $filters['fix_type'] || '' !== $filters['search'] || '' !== $filters['type'] || '' !== $filters['new'];

// The check named by ?type= (links from the Overview, the Fixes cards and
// "By check" groups). There is no form control for it: it is shown as a
// chip and in the heading, and the filter form does not carry it.
$tsa_defs       = function_exists( 'wtsa_get_issue_definition_map' ) ? wtsa_get_issue_definition_map() : array();
$tsa_type_title = '' !== $filters['type'] ? ( isset( $tsa_defs[ $filters['type'] ]['title'] ) ? $tsa_defs[ $filters['type'] ]['title'] : $filters['type'] ) : '';

// One chip per active filter; each link removes that filter only.
$tsa_chips = array();
if ( '' !== $filters['type'] ) {
	/* translators: %s: check title */
	$tsa_chips['type'] = sprintf( __( 'Check: %s', 'technical-site-auditor' ), $tsa_type_title );
}
if ( '' !== $filters['severity'] ) {
	/* translators: %s: severity label */
	$tsa_chips['severity'] = sprintf( __( 'Severity: %s', 'technical-site-auditor' ), wtsa_get_severity_label( $filters['severity'] ) );
}
if ( '' !== $filters['checker'] ) {
	/* translators: %s: check category */
	$tsa_chips['checker'] = sprintf( __( 'Category: %s', 'technical-site-auditor' ), isset( $checkers[ $filters['checker'] ] ) ? $checkers[ $filters['checker'] ]->get_name() : $filters['checker'] );
}
if ( '' !== $filters['fix_type'] ) {
	/* translators: %s: fix type label */
	$tsa_chips['fix_type'] = sprintf( __( 'Fix type: %s', 'technical-site-auditor' ), wtsa_get_fix_type_label( $filters['fix_type'] ) );
}
if ( '' !== $filters['search'] ) {
	/* translators: %s: search terms */
	$tsa_chips['search'] = sprintf( __( 'Search: %s', 'technical-site-auditor' ), $filters['search'] );
}
if ( '' !== $filters['new'] ) {
	$tsa_chips['new'] = __( 'New since last scan', 'technical-site-auditor' );
}

// "Clear filters": back to every issue of this tab, same view.
$tsa_clear_url = wtsa_admin_url( 'issues', WTSA_Admin::filter_args( array( 'status' => $filters['status'], 'view' => $filters['view'] ) ) );

// First-seen dates for every row on this page.
$first_seen = array();
if ( $list ) {
	$rows = $list['site_wide'];
	foreach ( $list['pages'] as $group ) {
		$rows = array_merge( $rows, $group['issues'] );
	}
	foreach ( $list['types'] as $group ) {
		$rows[] = $group['issue'];
	}
	$first_seen = WTSA_Admin::first_seen( $rows, $scan );
}

$ctx = array(
	'status'         => $filters['status'],
	'scan'           => $scan,
	'first_seen'     => $first_seen,
	'ignored_checks' => $ignored,
	'site_wide'      => false,
);
?>
<div class="wrap tsa-wrap tsa-page-issues" data-status="<?php echo esc_attr( $filters['status'] ); ?>">
	<h1 class="wp-heading-inline">
		<?php if ( '' !== $tsa_type_title ) : ?>
			<?php
			/* translators: %s: check title */
			printf( esc_html__( 'Issues: %s', 'technical-site-auditor' ), esc_html( $tsa_type_title ) );
			?>
		<?php else : ?>
			<?php esc_html_e( 'Issues', 'technical-site-auditor' ); ?>
		<?php endif; ?>
	</h1>
	<button type="button" class="page-title-action tsa-js-start-scan"><?php esc_html_e( 'Run scan', 'technical-site-auditor' ); ?></button>
	<?php if ( $scan ) : ?>
		<a class="page-title-action" href="<?php echo esc_url( WTSA_Admin::export_url( (int) $scan['id'], $filters ) ); ?>"><?php esc_html_e( 'Export CSV', 'technical-site-auditor' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">

	<div class="tsa-notices" id="wtsa-notices" aria-live="polite"></div>

	<?php WTSA_Admin::partial( 'scan-panel', array( 'latest' => $latest ) ); ?>

	<?php if ( ! $scan ) : ?>
		<?php if ( ! $latest || 'running' !== $latest['status'] ) : ?>
			<div class="tsa-card tsa-empty">
				<h2><?php esc_html_e( 'No scan yet', 'technical-site-auditor' ); ?></h2>
				<?php $tsa_counts = WTSA_Admin::count_checks(); ?>
				<p>
					<?php
					printf(
						/* translators: 1: number of checks, 2: number of check groups */
						esc_html__( 'A scan fetches your pages and runs %1$d checks in %2$d groups: SEO, performance, security, accessibility, content and more. It only reads your site; nothing is changed.', 'technical-site-auditor' ),
						(int) $tsa_counts['total'],
						(int) $tsa_counts['checkers']
					);
					?>
				</p>
				<p><button type="button" class="button button-primary button-hero tsa-js-start-scan"><?php esc_html_e( 'Run scan', 'technical-site-auditor' ); ?></button></p>
			</div>
		<?php endif; ?>
	<?php else : ?>

		<p class="tsa-scan-meta">
			<?php
			$tsa_c = WTSA_Admin::get_completeness( $scan );
			printf(
				/* translators: 1: date and time, 2: pages scanned */
				esc_html__( 'Latest completed scan: %1$s - %2$d pages scanned.', 'technical-site-auditor' ),
				esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $scan['completed_at'] ) ) ),
				(int) $tsa_c['pages']
			);
			?>
		</p>

		<?php WTSA_Admin::partial( 'scan-completeness', array( 'scan' => $scan ) ); ?>

		<?php
		// Status tabs.
		// With "New since the last scan" ticked the tabs count new issues too.
		$tsa_tabs       = array();
		$tsa_new_counts = '' !== $filters['new'] ? WTSA_Admin::count_new_by_status( (int) $scan['id'] ) : array();
		foreach ( $statuses as $slug => $label ) {
			$tsa_tabs[ $slug ] = array( $label, isset( $tsa_new_counts[ $slug ] ) ? $tsa_new_counts[ $slug ] : $summary[ $slug ]['total'] );
		}
		?>
		<nav class="tsa-status-tabs" aria-label="<?php esc_attr_e( 'Issue status', 'technical-site-auditor' ); ?>">
			<?php foreach ( $tsa_tabs as $slug => $tab ) : ?>
				<a href="<?php echo esc_url( wtsa_admin_url( 'issues', WTSA_Admin::filter_args( array( 'status' => $slug, 'view' => $filters['view'] ) ) ) ); ?>"
					class="tsa-status-tab<?php echo $slug === $filters['status'] ? ' is-active' : ''; ?>"
					data-status="<?php echo esc_attr( $slug ); ?>"
					<?php echo $slug === $filters['status'] ? 'aria-current="page"' : ''; ?>>
					<?php echo esc_html( $tab[0] ); ?>
					<span class="tsa-tab-count"><?php echo esc_html( number_format_i18n( $tab[1] ) ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>

		<div class="tsa-issue-summary" role="group" aria-label="<?php esc_attr_e( 'Filter by severity', 'technical-site-auditor' ); ?>">
			<?php foreach ( WTSA_Admin::severities() as $sev ) : ?>
				<?php $tsa_selected = $sev === $filters['severity']; ?>
				<a class="tsa-count tsa-count--<?php echo esc_attr( $sev ); ?><?php echo $tsa_selected ? ' is-active' : ''; ?>"
					href="<?php echo esc_url( wtsa_admin_url( 'issues', WTSA_Admin::filter_args( $filters, array( 'severity' => $tsa_selected ? '' : $sev, 'type' => '', 'paged' => 1 ) ) ) ); ?>"
					<?php echo $tsa_selected ? 'aria-current="true"' : ''; ?>>
					<span class="tsa-count__number tsa-js-count-<?php echo esc_attr( $sev ); ?>"><?php echo esc_html( number_format_i18n( $list['severity'][ $sev ] ) ); ?></span>
					<span class="tsa-count__label"><?php echo esc_html( wtsa_get_severity_label( $sev ) ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>

		<form method="get" class="tsa-filters" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="wtsa-issues">
			<input type="hidden" name="status" value="<?php echo esc_attr( $filters['status'] ); ?>">

			<label for="wtsa-filter-severity"><?php esc_html_e( 'Severity', 'technical-site-auditor' ); ?></label>
			<select id="wtsa-filter-severity" name="severity">
				<option value=""><?php esc_html_e( 'All', 'technical-site-auditor' ); ?></option>
				<?php foreach ( WTSA_Admin::severities() as $sev ) : ?>
					<option value="<?php echo esc_attr( $sev ); ?>" <?php selected( $filters['severity'], $sev ); ?>><?php echo esc_html( wtsa_get_severity_label( $sev ) ); ?></option>
				<?php endforeach; ?>
			</select>

			<label for="wtsa-filter-checker"><?php esc_html_e( 'Category', 'technical-site-auditor' ); ?></label>
			<select id="wtsa-filter-checker" name="checker">
				<option value=""><?php esc_html_e( 'All', 'technical-site-auditor' ); ?></option>
				<?php foreach ( $checkers as $slug => $checker ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $filters['checker'], $slug ); ?>><?php echo esc_html( $checker->get_name() ); ?></option>
				<?php endforeach; ?>
			</select>

			<label for="wtsa-filter-fixtype"><?php esc_html_e( 'Fix type', 'technical-site-auditor' ); ?></label>
			<select id="wtsa-filter-fixtype" name="fix_type">
				<option value=""><?php esc_html_e( 'All', 'technical-site-auditor' ); ?></option>
				<?php foreach ( array( 'auto', 'guided', 'dev', 'server' ) as $tsa_ft ) : ?>
					<option value="<?php echo esc_attr( $tsa_ft ); ?>" <?php selected( $filters['fix_type'], $tsa_ft ); ?>><?php echo esc_html( wtsa_get_fix_type_label( $tsa_ft ) ); ?></option>
				<?php endforeach; ?>
			</select>

			<label for="wtsa-filter-search"><?php esc_html_e( 'Search', 'technical-site-auditor' ); ?></label>
			<input type="search" id="wtsa-filter-search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'URL or issue', 'technical-site-auditor' ); ?>">

			<label><input type="checkbox" name="new" value="1" <?php checked( '' !== $filters['new'] ); ?>> <?php esc_html_e( 'New since the last scan', 'technical-site-auditor' ); ?></label>

			<fieldset class="tsa-view-toggle">
				<legend><?php esc_html_e( 'View', 'technical-site-auditor' ); ?></legend>
				<?php // Switching the view keeps the applied filters, the check chip included. ?>
				<label><input type="radio" name="view" value="page" data-href="<?php echo esc_url( wtsa_admin_url( 'issues', WTSA_Admin::filter_args( $filters, array( 'view' => 'page', 'paged' => 1 ) ) ) ); ?>" <?php checked( 'page', $filters['view'] ); ?>> <?php esc_html_e( 'By page', 'technical-site-auditor' ); ?></label>
				<label><input type="radio" name="view" value="check" data-href="<?php echo esc_url( wtsa_admin_url( 'issues', WTSA_Admin::filter_args( $filters, array( 'view' => 'check', 'paged' => 1 ) ) ) ); ?>" <?php checked( 'check', $filters['view'] ); ?>> <?php esc_html_e( 'By check', 'technical-site-auditor' ); ?></label>
			</fieldset>

			<button type="submit" class="button"><?php esc_html_e( 'Apply', 'technical-site-auditor' ); ?></button>
			<?php if ( $has_filters ) : ?>
				<a class="button-link" href="<?php echo esc_url( $tsa_clear_url ); ?>"><?php esc_html_e( 'Clear filters', 'technical-site-auditor' ); ?></a>
			<?php endif; ?>
		</form>

		<?php if ( ! empty( $tsa_chips ) ) : ?>
			<ul class="tsa-filter-chips" aria-label="<?php esc_attr_e( 'Active filters', 'technical-site-auditor' ); ?>">
				<?php foreach ( $tsa_chips as $tsa_key => $tsa_label ) : ?>
					<li class="tsa-filter-chip">
						<span class="tsa-filter-chip__label"><?php echo esc_html( $tsa_label ); ?></span>
						<a class="tsa-filter-chip__remove" href="<?php echo esc_url( wtsa_admin_url( 'issues', WTSA_Admin::filter_args( $filters, array( $tsa_key => '', 'paged' => 1 ) ) ) ); ?>">
							<span aria-hidden="true">&times;</span>
							<span class="screen-reader-text">
								<?php
								/* translators: %s: filter, such as "Severity: Critical" */
								printf( esc_html__( 'Remove filter %s', 'technical-site-auditor' ), esc_html( $tsa_label ) );
								?>
							</span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( 'ignored' === $filters['status'] && ! empty( $ignored ) ) : ?>
			<div class="tsa-card tsa-ignored-checks">
				<h2><?php esc_html_e( 'Checks ignored everywhere', 'technical-site-auditor' ); ?></h2>
				<p class="tsa-muted"><?php esc_html_e( 'These checks are hidden on every page, in this scan and in future ones.', 'technical-site-auditor' ); ?></p>
				<ul class="tsa-plain-list">
					<?php
					$tsa_defs = function_exists( 'wtsa_get_issue_definition_map' ) ? wtsa_get_issue_definition_map() : array();
					foreach ( $ignored as $tsa_type ) :
						$tsa_title = isset( $tsa_defs[ $tsa_type ]['title'] ) ? $tsa_defs[ $tsa_type ]['title'] : $tsa_type;
						?>
						<li data-issue-type="<?php echo esc_attr( $tsa_type ); ?>" data-title="<?php echo esc_attr( $tsa_title ); ?>">
							<?php echo esc_html( $tsa_title ); ?>
							<button type="button" class="button button-small tsa-js-unignore-check"><?php esc_html_e( 'Stop ignoring', 'technical-site-auditor' ); ?></button>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<?php if ( 'page' === $filters['view'] ) : ?>

			<?php if ( empty( $list['site_wide'] ) && empty( $list['pages'] ) ) : ?>
				<div class="tsa-card tsa-empty tsa-js-list-empty"><p><?php echo $has_filters ? esc_html__( 'No issues match these filters.', 'technical-site-auditor' ) : esc_html__( 'No issues in this list.', 'technical-site-auditor' ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! empty( $list['site_wide'] ) ) : ?>
				<section class="tsa-section tsa-section--sitewide" aria-labelledby="wtsa-sitewide-heading">
					<h2 id="wtsa-sitewide-heading" class="tsa-section__title">
						<?php esc_html_e( 'Site-wide issues', 'technical-site-auditor' ); ?>
						<span class="tsa-tab-count"><?php echo esc_html( count( $list['site_wide'] ) ); ?></span>
					</h2>
					<p class="tsa-muted"><?php esc_html_e( 'These affect the whole site (settings, server, templates) and only need fixing once.', 'technical-site-auditor' ); ?></p>
					<table class="tsa-issues-table">
						<thead class="screen-reader-text">
							<tr>
								<th scope="col"><?php esc_html_e( 'Severity', 'technical-site-auditor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Issue', 'technical-site-auditor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Fix type', 'technical-site-auditor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Actions', 'technical-site-auditor' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php
							foreach ( $list['site_wide'] as $issue ) {
								WTSA_Admin::partial( 'issue-row', array( 'issue' => $issue, 'ctx' => array_merge( $ctx, array( 'site_wide' => true ) ) ) );
							}
							?>
						</tbody>
					</table>
				</section>
			<?php endif; ?>

			<?php if ( ! empty( $list['pages'] ) ) : ?>
				<section class="tsa-section tsa-section--pages" aria-labelledby="wtsa-pages-heading">
					<h2 id="wtsa-pages-heading" class="tsa-section__title">
						<?php esc_html_e( 'Issues per page', 'technical-site-auditor' ); ?>
						<span class="tsa-tab-count">
							<?php
							printf(
								/* translators: %d: number of URLs that have issues */
								esc_html( _n( '%d URL', '%d URLs', $list['total'], 'technical-site-auditor' ) ),
								(int) $list['total']
							);
							?>
						</span>
					</h2>

					<?php foreach ( $list['pages'] as $tsa_i => $group ) : ?>
						<?php $tsa_gid = 'wtsa-page-' . esc_attr( $group['url_hash'] ); ?>
						<div class="tsa-group tsa-group--<?php echo esc_attr( $group['severity'] ); ?>">
							<h3 class="tsa-group__header">
								<button type="button" class="tsa-group__toggle tsa-disclosure" aria-expanded="false" aria-controls="<?php echo esc_attr( $tsa_gid ); ?>">
									<span class="dashicons dashicons-arrow-right-alt2 tsa-chevron" aria-hidden="true"></span>
									<span class="tsa-group__title"><?php echo esc_html( $group['title'] ? $group['title'] : $group['url'] ); ?></span>
									<span class="tsa-group__counts">
										<?php foreach ( WTSA_Admin::severities() as $sev ) : ?>
											<?php if ( $group['counts'][ $sev ] > 0 ) : ?>
												<span class="tsa-count-badge tsa-count-badge--<?php echo esc_attr( $sev ); ?>">
													<?php
													/* translators: 1: number, 2: severity label */
													printf( esc_html__( '%1$d %2$s', 'technical-site-auditor' ), (int) $group['counts'][ $sev ], esc_html( wtsa_get_severity_label( $sev ) ) );
													?>
												</span>
											<?php endif; ?>
										<?php endforeach; ?>
									</span>
								</button>
							</h3>
							<p class="tsa-group__url">
								<a href="<?php echo esc_url( $group['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $group['url'] ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'technical-site-auditor' ); ?></span></a>
							</p>
							<div class="tsa-group__body" id="<?php echo esc_attr( $tsa_gid ); ?>" hidden>
								<table class="tsa-issues-table">
									<thead class="screen-reader-text">
										<tr>
											<th scope="col"><?php esc_html_e( 'Severity', 'technical-site-auditor' ); ?></th>
											<th scope="col"><?php esc_html_e( 'Issue', 'technical-site-auditor' ); ?></th>
											<th scope="col"><?php esc_html_e( 'Fix type', 'technical-site-auditor' ); ?></th>
											<th scope="col"><?php esc_html_e( 'Actions', 'technical-site-auditor' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php
										foreach ( $group['issues'] as $issue ) {
											WTSA_Admin::partial( 'issue-row', array( 'issue' => $issue, 'ctx' => $ctx ) );
										}
										?>
									</tbody>
								</table>
							</div>
						</div>
					<?php endforeach; ?>
				</section>
			<?php endif; ?>

		<?php else : ?>

			<?php if ( empty( $list['types'] ) ) : ?>
				<div class="tsa-card tsa-empty tsa-js-list-empty"><p><?php echo $has_filters ? esc_html__( 'No issues match these filters.', 'technical-site-auditor' ) : esc_html__( 'No issues in this list.', 'technical-site-auditor' ); ?></p></div>
			<?php else : ?>
				<p class="tsa-muted">
					<?php
					if ( $has_filters ) {
						printf(
							/* translators: %d: number of checks */
							esc_html( _n( '%d check with findings matches these filters', '%d checks with findings match these filters', $list['total'], 'technical-site-auditor' ) ),
							(int) $list['total']
						);
					} else {
						printf(
							/* translators: %d: number of checks */
							esc_html( _n( '%d check with findings', '%d checks with findings', $list['total'], 'technical-site-auditor' ) ),
							(int) $list['total']
						);
					}
					?>
				</p>
				<?php
				foreach ( $list['types'] as $group ) {
					WTSA_Admin::partial(
						'issue-type-group',
						array(
							'group'    => $group,
							'ctx'      => $ctx,
							'checkers' => $checkers,
						)
					);
				}
				?>
			<?php endif; ?>

		<?php endif; ?>

		<?php if ( $list['pages_total'] > 1 ) : ?>
			<nav class="tsa-pagination" aria-label="<?php esc_attr_e( 'Pages of results', 'technical-site-auditor' ); ?>">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'      => add_query_arg( 'paged', '%#%', wtsa_admin_url( 'issues', WTSA_Admin::filter_args( $filters, array( 'paged' => 1 ) ) ) ),
							'format'    => '',
							'current'   => (int) $filters['paged'],
							'total'     => (int) $list['pages_total'],
							'prev_text' => '&laquo;',
							'next_text' => '&raquo;',
						)
					)
				);
				?>
			</nav>
		<?php endif; ?>

		<?php if ( 'open' === $filters['status'] && ! $has_filters && 1 === (int) $filters['paged'] ) : ?>
			<?php $passed = WTSA_Admin::get_passed_checks( $scan ); ?>
			<?php if ( ! empty( $passed ) ) : ?>
				<?php $tsa_passed_count = array_sum( array_map( 'count', $passed ) ); ?>
				<section class="tsa-section tsa-section--passed">
					<h2 class="tsa-section__title">
						<button type="button" class="tsa-disclosure tsa-section__toggle" aria-expanded="false" aria-controls="wtsa-passed">
							<span class="dashicons dashicons-arrow-right-alt2 tsa-chevron" aria-hidden="true"></span>
							<?php esc_html_e( 'Passed checks', 'technical-site-auditor' ); ?>
							<span class="tsa-tab-count"><?php echo esc_html( number_format_i18n( $tsa_passed_count ) ); ?></span>
						</button>
					</h2>
					<div id="wtsa-passed" class="tsa-passed" hidden>
						<p class="tsa-muted"><?php esc_html_e( 'Checks this scan ran that found nothing. Checks that were switched off, or skipped after an error, are not listed.', 'technical-site-auditor' ); ?></p>
						<?php foreach ( $passed as $tsa_checker => $tsa_titles ) : ?>
							<div class="tsa-passed__group">
								<h3><?php echo esc_html( $tsa_checker ); ?></h3>
								<ul>
									<?php foreach ( $tsa_titles as $tsa_title ) : ?>
										<li><?php echo esc_html( $tsa_title ); ?></li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>
		<?php endif; ?>

	<?php endif; ?>

	<input type="hidden" id="wtsa-scan-id" value="<?php echo esc_attr( $scan ? (int) $scan['id'] : 0 ); ?>">
</div>
