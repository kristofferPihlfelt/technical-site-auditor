<?php
/**
 * One issue row (Issues screen, "By page" view).
 *
 * Variables:
 * - $issue  Issue row (details decoded) plus 'ids' (all IDs the row stands for).
 * - $ctx    status (tab), scan (row), first_seen (id => info), site_wide (bool),
 *           ignored_checks (string[]).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tsa_ids       = ! empty( $issue['ids'] ) ? array_map( 'intval', (array) $issue['ids'] ) : array( (int) $issue['id'] );
$tsa_status    = $ctx['status'];
$tsa_type      = (string) $issue['issue_type'];
$tsa_details   = is_array( $issue['details'] ) ? $issue['details'] : array();
$tsa_site_wide = ! empty( $ctx['site_wide'] );
$tsa_collapsed = ! empty( $tsa_details['collapsed'] );
$tsa_fix_type  = WTSA_Admin::display_fix_type( $tsa_type, $issue['fix_type'] );
$tsa_action    = 'auto' === $tsa_fix_type ? WTSA_Admin::get_issue_fix_action( $tsa_type ) : '';
$tsa_guidance  = wtsa_get_fix_guidance( $tsa_type, $issue );
$tsa_kb        = class_exists( 'WTSA_Issue_Details' ) && WTSA_Issue_Details::has_details( $tsa_type ) ? WTSA_Issue_Details::get( $tsa_type ) : array();
$tsa_formatted = WTSA_Admin::format_details( $issue );
$tsa_uid       = 'wtsa-i-' . (int) $issue['id'] . '-' . substr( md5( $tsa_type ), 0, 6 );
$tsa_first     = isset( $ctx['first_seen'][ (int) $issue['id'] ] ) ? $ctx['first_seen'][ (int) $issue['id'] ] : null;
$tsa_edit      = WTSA_Admin::edit_link( isset( $issue['post_id'] ) ? (int) $issue['post_id'] : 0 );
$tsa_active    = in_array( $tsa_status, array( 'open', 'fix_active' ), true );
$tsa_everywhere = in_array( $tsa_type, (array) $ctx['ignored_checks'], true );

// Re-check: a page issue re-runs the page; a site-wide one re-runs its
// check. Template facts collapsed from many pages and end-of-scan findings
// need a full scan.
$tsa_recheck = '';
if ( 'ignored' !== $tsa_status && ! $tsa_collapsed && ! in_array( $tsa_type, WTSA_Scanner::finalize_issue_types(), true ) ) {
	$tsa_recheck = $tsa_site_wide ? 'site' : 'page';
}

// The claiming fix was switched on after the scan ran.
$tsa_fix_now = false;
if ( $tsa_active && empty( $issue['fix_active'] ) && '' !== $tsa_action ) {
	$tsa_fixer   = WTSA_Core::instance()->get_fixer_manager()->get_fixer( $tsa_action );
	$tsa_fix_now = $tsa_fixer && $tsa_fixer->is_active();
}
?>
<tr class="tsa-issue tsa-issue--<?php echo esc_attr( $issue['severity'] ); ?>"
	data-issue-ids="<?php echo esc_attr( wp_json_encode( $tsa_ids ) ); ?>"
	data-issue-type="<?php echo esc_attr( $tsa_type ); ?>"
	data-severity="<?php echo esc_attr( $issue['severity'] ); ?>"
	data-title="<?php echo esc_attr( $issue['title'] ); ?>"
	data-url="<?php echo esc_attr( $issue['url'] ); ?>"
	data-recheck="<?php echo esc_attr( $tsa_recheck ); ?>">
	<td class="tsa-col-severity" data-label="<?php esc_attr_e( 'Severity', 'technical-site-auditor' ); ?>">
		<span class="tsa-severity tsa-severity--<?php echo esc_attr( $issue['severity'] ); ?>"><?php echo esc_html( wtsa_get_severity_label( $issue['severity'] ) ); ?></span>
	</td>
	<td class="tsa-col-issue" data-label="<?php esc_attr_e( 'Issue', 'technical-site-auditor' ); ?>">
		<strong class="tsa-issue-title"><?php echo esc_html( $issue['title'] ); ?></strong>
		<?php if ( $tsa_first && $tsa_first['new'] ) : ?>
			<span class="tsa-badge tsa-badge--new"><?php esc_html_e( 'New', 'technical-site-auditor' ); ?></span>
		<?php endif; ?>
		<?php if ( ! empty( $issue['fix_active'] ) && 'fix_active' !== $tsa_status ) : ?>
			<span class="tsa-badge tsa-badge--warning"><?php esc_html_e( 'Fix active, still detected', 'technical-site-auditor' ); ?></span>
		<?php elseif ( $tsa_fix_now ) : ?>
			<span class="tsa-badge tsa-badge--info"><?php esc_html_e( 'Fix applied after this scan - re-check to confirm', 'technical-site-auditor' ); ?></span>
		<?php endif; ?>
		<?php if ( $tsa_everywhere ) : ?>
			<span class="tsa-badge"><?php esc_html_e( 'Ignored everywhere', 'technical-site-auditor' ); ?></span>
		<?php endif; ?>

		<?php if ( ! empty( $issue['description'] ) ) : ?>
			<p class="tsa-issue-desc"><?php echo esc_html( $issue['description'] ); ?></p>
		<?php endif; ?>

		<?php if ( '' !== $tsa_formatted ) : ?>
			<div class="tsa-issue-found"><?php echo wp_kses_post( $tsa_formatted ); ?></div>
		<?php endif; ?>

		<?php if ( 'fix_active' === $tsa_status && ! empty( $tsa_details['fix_action'] ) ) : ?>
			<p class="tsa-issue-note">
				<?php esc_html_e( 'The one-click fix for this is switched on, but the scan still found the problem. The fix may not cover how your site produces it - follow "How to fix", or re-check after clearing caches.', 'technical-site-auditor' ); ?>
			</p>
		<?php endif; ?>

		<div class="tsa-issue-buttons">
			<button type="button" class="button-link tsa-disclosure" aria-expanded="false" aria-controls="<?php echo esc_attr( $tsa_uid ); ?>-fix">
				<span class="dashicons dashicons-admin-tools" aria-hidden="true"></span>
				<?php esc_html_e( 'How to fix', 'technical-site-auditor' ); ?>
			</button>
			<?php if ( ! empty( $tsa_kb['why'] ) ) : ?>
				<button type="button" class="button-link tsa-disclosure" aria-expanded="false" aria-controls="<?php echo esc_attr( $tsa_uid ); ?>-why">
					<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
					<?php esc_html_e( 'Why this matters', 'technical-site-auditor' ); ?>
				</button>
			<?php endif; ?>
			<?php if ( $tsa_first && ! empty( $tsa_first['first'] ) ) : ?>
				<span class="tsa-muted tsa-first-seen">
					<?php
					printf(
						/* translators: %s: date */
						esc_html__( 'First seen %s', 'technical-site-auditor' ),
						esc_html( date_i18n( get_option( 'date_format' ), strtotime( $tsa_first['first'] ) ) )
					);
					?>
				</span>
			<?php endif; ?>
		</div>

		<div class="tsa-panel tsa-fix-guidance" id="<?php echo esc_attr( $tsa_uid ); ?>-fix" hidden>
			<?php if ( '' !== $tsa_guidance ) : ?>
				<p><?php echo wp_kses_post( $tsa_guidance ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'There are no step-by-step instructions for this check yet. The description above says what was found.', 'technical-site-auditor' ); ?></p>
			<?php endif; ?>
		</div>

		<?php if ( ! empty( $tsa_kb['why'] ) ) : ?>
			<div class="tsa-panel tsa-issue-details" id="<?php echo esc_attr( $tsa_uid ); ?>-why" hidden>
				<p><strong><?php esc_html_e( 'Why this matters:', 'technical-site-auditor' ); ?></strong> <?php echo esc_html( $tsa_kb['why'] ); ?></p>
				<?php if ( ! empty( $tsa_kb['impact'] ) ) : ?>
					<p><strong><?php esc_html_e( 'Impact:', 'technical-site-auditor' ); ?></strong> <?php echo esc_html( $tsa_kb['impact'] ); ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="tsa-row-status" role="status"></div>
	</td>
	<td class="tsa-col-fix" data-label="<?php esc_attr_e( 'Fix type', 'technical-site-auditor' ); ?>">
		<span class="tsa-fix-type tsa-fix-type--<?php echo esc_attr( $tsa_fix_type ); ?>"><?php echo esc_html( wtsa_get_fix_type_label( $tsa_fix_type ) ); ?></span>
	</td>
	<td class="tsa-col-actions" data-label="<?php esc_attr_e( 'Actions', 'technical-site-auditor' ); ?>">
		<div class="tsa-actions">
			<?php if ( $tsa_active ) : ?>
				<?php if ( '' !== $tsa_action && WTSA_Admin::can_apply_action( $tsa_action ) ) : ?>
					<button type="button" class="button button-primary button-small tsa-js-fix-issue" data-issue-type="<?php echo esc_attr( $tsa_type ); ?>" data-fix-label="<?php echo esc_attr( WTSA_Core::instance()->get_fixer_manager()->get_fixer( $tsa_action )->get_label() ); ?>" data-confirm="<?php echo esc_attr( WTSA_Admin::confirm_text_for( WTSA_Core::instance()->get_fixer_manager()->get_fixer( $tsa_action ), $tsa_type ) ); ?>"><?php esc_html_e( 'Fix', 'technical-site-auditor' ); ?></button>
				<?php endif; ?>
				<?php  ?>
				<?php  ?>
				<?php if ( '' === $tsa_action && 'auto' === $issue['fix_type'] && WTSA_Admin::pro_hint_once( $tsa_type ) ) : ?>
					<a class="tsa-muted tsa-licence-hint" href="<?php echo esc_url( wtsa_admin_url( 'pro' ) ); ?>"><?php esc_html_e( 'One-click fix available in Pro', 'technical-site-auditor' ); ?></a>
				<?php endif; ?>
				<?php  ?>
				<button type="button" class="button button-small tsa-js-state" data-change="resolve"><?php esc_html_e( 'Mark as resolved', 'technical-site-auditor' ); ?></button>
				<button type="button" class="button button-small tsa-js-state" data-change="ignore"><?php esc_html_e( 'Ignore', 'technical-site-auditor' ); ?></button>
				<button type="button" class="button-link tsa-js-ignore-check"><?php esc_html_e( 'Ignore this check everywhere', 'technical-site-auditor' ); ?></button>
			<?php elseif ( 'ignored' === $tsa_status ) : ?>
				<button type="button" class="button button-small tsa-js-state" data-change="restore"><?php esc_html_e( 'Restore', 'technical-site-auditor' ); ?></button>
				<?php if ( $tsa_everywhere ) : ?>
					<button type="button" class="button-link tsa-js-unignore-check"><?php esc_html_e( 'Stop ignoring this check everywhere', 'technical-site-auditor' ); ?></button>
				<?php endif; ?>
			<?php else : ?>
				<button type="button" class="button button-small tsa-js-state" data-change="reopen"><?php esc_html_e( 'Reopen', 'technical-site-auditor' ); ?></button>
			<?php endif; ?>
			<?php if ( '' !== $tsa_recheck ) : ?>
				<button type="button" class="button-link tsa-js-recheck"><?php echo 'site' === $tsa_recheck ? esc_html__( 'Re-check this', 'technical-site-auditor' ) : esc_html__( 'Re-check this URL', 'technical-site-auditor' ); ?></button>
			<?php endif; ?>
			<?php if ( '' !== $tsa_edit ) : ?>
				<a class="button-link" href="<?php echo esc_url( $tsa_edit ); ?>"><?php esc_html_e( 'Edit page', 'technical-site-auditor' ); ?></a>
			<?php endif; ?>
		</div>
	</td>
</tr>
