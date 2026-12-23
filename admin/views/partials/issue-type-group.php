<?php
/**
 * One check group (Issues screen, "By check" view).
 *
 * Variables:
 * - $group    { issue, severity, occurrences, pages, ids, urls, site_wide }
 * - $ctx      status, scan, first_seen, ignored_checks.
 * - $checkers Registered checkers.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tsa_issue     = $group['issue'];
$tsa_type      = (string) $tsa_issue['issue_type'];
$tsa_status    = $ctx['status'];
$tsa_active    = in_array( $tsa_status, array( 'open', 'fix_active' ), true );
$tsa_fix_type  = WTSA_Admin::display_fix_type( $tsa_type, $tsa_issue['fix_type'] );
$tsa_action    = 'auto' === $tsa_fix_type ? WTSA_Admin::get_issue_fix_action( $tsa_type ) : '';
$tsa_guidance  = wtsa_get_fix_guidance( $tsa_type, $tsa_issue );
$tsa_kb        = class_exists( 'WTSA_Issue_Details' ) && WTSA_Issue_Details::has_details( $tsa_type ) ? WTSA_Issue_Details::get( $tsa_type ) : array();
$tsa_formatted = WTSA_Admin::format_details( $tsa_issue );
$tsa_checker   = isset( $checkers[ $tsa_issue['checker'] ] ) ? $checkers[ $tsa_issue['checker'] ]->get_name() : '';
$tsa_uid       = 'wtsa-t-' . substr( md5( $tsa_type . $tsa_status ), 0, 10 );
$tsa_everywhere = in_array( $tsa_type, (array) $ctx['ignored_checks'], true );
?>
<div class="tsa-group tsa-group--<?php echo esc_attr( $group['severity'] ); ?> tsa-type-group"
	data-issue-ids="<?php echo esc_attr( wp_json_encode( array_map( 'intval', $group['ids'] ) ) ); ?>"
	data-issue-type="<?php echo esc_attr( $tsa_type ); ?>"
	data-severity="<?php echo esc_attr( $group['severity'] ); ?>"
	data-title="<?php echo esc_attr( $tsa_issue['title'] ); ?>">
	<h3 class="tsa-group__header">
		<button type="button" class="tsa-group__toggle tsa-disclosure" aria-expanded="false" aria-controls="<?php echo esc_attr( $tsa_uid ); ?>">
			<span class="dashicons dashicons-arrow-right-alt2 tsa-chevron" aria-hidden="true"></span>
			<span class="tsa-severity tsa-severity--<?php echo esc_attr( $group['severity'] ); ?>"><?php echo esc_html( wtsa_get_severity_label( $group['severity'] ) ); ?></span>
			<span class="tsa-group__title"><?php echo esc_html( $tsa_issue['title'] ); ?></span>
			<span class="tsa-group__counts">
				<?php if ( $group['site_wide'] ) : ?>
					<span class="tsa-badge"><?php esc_html_e( 'Site-wide', 'technical-site-auditor' ); ?></span>
				<?php else : ?>
					<span class="tsa-badge">
						<?php
						printf(
							/* translators: %d: number of pages */
							esc_html( _n( '%d page', '%d pages', $group['pages'], 'technical-site-auditor' ) ),
							(int) $group['pages']
						);
						?>
					</span>
				<?php endif; ?>
				<span class="tsa-fix-type tsa-fix-type--<?php echo esc_attr( $tsa_fix_type ); ?>"><?php echo esc_html( wtsa_get_fix_type_label( $tsa_fix_type ) ); ?></span>
				<?php if ( '' !== $tsa_checker ) : ?>
					<span class="tsa-muted"><?php echo esc_html( $tsa_checker ); ?></span>
				<?php endif; ?>
			</span>
		</button>
	</h3>

	<div class="tsa-actions tsa-group__actions">
		<?php if ( $tsa_active ) : ?>
			<?php if ( '' !== $tsa_action && WTSA_Admin::can_apply_action( $tsa_action ) ) : ?>
				<button type="button" class="button button-primary button-small tsa-js-fix-issue" data-issue-type="<?php echo esc_attr( $tsa_type ); ?>" data-fix-label="<?php echo esc_attr( WTSA_Core::instance()->get_fixer_manager()->get_fixer( $tsa_action )->get_label() ); ?>" data-confirm="<?php echo esc_attr( WTSA_Admin::confirm_text_for( WTSA_Core::instance()->get_fixer_manager()->get_fixer( $tsa_action ), $tsa_type ) ); ?>"><?php esc_html_e( 'Fix', 'technical-site-auditor' ); ?></button>
			<?php endif; ?>
			<?php  ?>
			<?php if ( '' === $tsa_action && 'auto' === $tsa_issue['fix_type'] && in_array( $tsa_type, WTSA_Admin::pro_fix_issue_types(), true ) ) : ?>
				<a class="tsa-muted tsa-licence-hint" href="<?php echo esc_url( wtsa_admin_url( 'pro' ) ); ?>"><?php esc_html_e( 'One-click fix available in Pro', 'technical-site-auditor' ); ?></a>
			<?php endif; ?>
			<?php  ?>
			<button type="button" class="button button-small tsa-js-state" data-change="resolve"><?php esc_html_e( 'Mark all as resolved', 'technical-site-auditor' ); ?></button>
			<button type="button" class="button button-small tsa-js-state" data-change="ignore"><?php esc_html_e( 'Ignore all', 'technical-site-auditor' ); ?></button>
			<button type="button" class="button-link tsa-js-ignore-check"><?php esc_html_e( 'Ignore this check everywhere', 'technical-site-auditor' ); ?></button>
		<?php elseif ( 'ignored' === $tsa_status ) : ?>
			<button type="button" class="button button-small tsa-js-state" data-change="restore"><?php esc_html_e( 'Restore all', 'technical-site-auditor' ); ?></button>
			<?php if ( $tsa_everywhere ) : ?>
				<button type="button" class="button-link tsa-js-unignore-check"><?php esc_html_e( 'Stop ignoring this check everywhere', 'technical-site-auditor' ); ?></button>
			<?php endif; ?>
		<?php else : ?>
			<button type="button" class="button button-small tsa-js-state" data-change="reopen"><?php esc_html_e( 'Reopen all', 'technical-site-auditor' ); ?></button>
		<?php endif; ?>
	</div>
	<div class="tsa-row-status" role="status"></div>

	<div class="tsa-group__body" id="<?php echo esc_attr( $tsa_uid ); ?>" hidden>
		<?php if ( ! empty( $tsa_issue['description'] ) ) : ?>
			<p class="tsa-issue-desc"><?php echo esc_html( $tsa_issue['description'] ); ?></p>
		<?php endif; ?>

		<?php if ( '' !== $tsa_formatted ) : ?>
			<div class="tsa-issue-found">
				<p class="tsa-muted"><?php esc_html_e( 'Example from the first affected page:', 'technical-site-auditor' ); ?></p>
				<?php echo wp_kses_post( $tsa_formatted ); ?>
			</div>
		<?php endif; ?>

		<div class="tsa-panel tsa-fix-guidance">
			<h4><?php esc_html_e( 'How to fix', 'technical-site-auditor' ); ?></h4>
			<p><?php echo '' !== $tsa_guidance ? wp_kses_post( $tsa_guidance ) : esc_html__( 'There are no step-by-step instructions for this check yet. The description above says what was found.', 'technical-site-auditor' ); ?></p>
		</div>

		<?php if ( ! empty( $tsa_kb['why'] ) ) : ?>
			<div class="tsa-panel tsa-issue-details">
				<h4><?php esc_html_e( 'Why this matters', 'technical-site-auditor' ); ?></h4>
				<p><?php echo esc_html( $tsa_kb['why'] ); ?></p>
				<?php if ( ! empty( $tsa_kb['impact'] ) ) : ?>
					<p><strong><?php esc_html_e( 'Impact:', 'technical-site-auditor' ); ?></strong> <?php echo esc_html( $tsa_kb['impact'] ); ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! $group['site_wide'] ) : ?>
			<h4><?php esc_html_e( 'Affected pages', 'technical-site-auditor' ); ?></h4>
			<ul class="tsa-url-list">
				<?php foreach ( $group['urls'] as $tsa_url ) : ?>
					<?php $tsa_edit = WTSA_Admin::edit_link( (int) $tsa_url['post_id'] ); ?>
					<li>
						<a href="<?php echo esc_url( $tsa_url['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( WTSA_Admin::url_title( $tsa_url['url'] ) ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'technical-site-auditor' ); ?></span></a>
						<?php if ( '' !== $tsa_edit ) : ?>
							- <a href="<?php echo esc_url( $tsa_edit ); ?>"><?php esc_html_e( 'Edit page', 'technical-site-auditor' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
				<?php if ( $group['pages'] > count( $group['urls'] ) ) : ?>
					<li class="tsa-muted">
						<?php
						printf(
							/* translators: %d: number of additional pages */
							esc_html__( '… and %d more pages', 'technical-site-auditor' ),
							(int) ( $group['pages'] - count( $group['urls'] ) )
						);
						?>
					</li>
				<?php endif; ?>
			</ul>
		<?php endif; ?>
	</div>
</div>
