<?php
/**
 * Overview page.
 *
 * Every number comes from the same helpers the Issues and Fixes screens use
 * (WTSA_Admin::get_issue_summary(), get_completeness(), get_fix_cards()).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$latest  = WTSA_Admin::get_latest_scan();
$scan    = WTSA_Admin::get_latest_completed_scan();
$summary = $scan ? WTSA_Admin::get_issue_summary( (int) $scan['id'] ) : null;
$health  = $scan ? WTSA_Health_Score::compute( (int) $scan['id'] ) : null;
$top     = $scan ? WTSA_Admin::get_top_issue_types( (int) $scan['id'], 5 ) : array();
$fixes   = $scan ? WTSA_Admin::get_recommended_cards() : array();
$hygiene = WTSA_Admin::get_hygiene_changes();
$stopped = $latest && in_array( $latest['status'], array( 'failed', 'cancelled' ), true ) && ( ! $scan || (int) $latest['id'] > (int) $scan['id'] );
$running = $latest && 'running' === $latest['status'];
?>
<div class="wrap tsa-wrap tsa-page-overview">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Overview', 'technical-site-auditor' ); ?></h1>
	<a class="page-title-action" href="<?php echo esc_url( wtsa_admin_url( 'issues' ) ); ?>"><?php echo $running ? esc_html__( 'Show scan progress', 'technical-site-auditor' ) : esc_html__( 'Run scan', 'technical-site-auditor' ); ?></a>
	<hr class="wp-header-end">

	<?php if ( $stopped ) : ?>
		<div class="notice notice-error inline">
			<p>
				<strong><?php echo 'cancelled' === $latest['status'] ? esc_html__( 'The last scan was cancelled.', 'technical-site-auditor' ) : esc_html__( 'The last scan failed.', 'technical-site-auditor' ); ?></strong>
				<?php echo ! empty( $latest['error_message'] ) ? esc_html( $latest['error_message'] ) : ''; ?>
				<a href="<?php echo esc_url( wtsa_admin_url( 'issues' ) ); ?>"><?php esc_html_e( 'Run again', 'technical-site-auditor' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<?php  ?>
	<?php
	// One quiet request for a review, on this page only, once the plugin has
	// been used for a while (three completed scans, the first at least a week
	// ago). "Do not show again" is stored per user and is final. wp.org
	// guideline 11: limited in scope, used sparingly, dismissible.
	$tsa_review_user = get_current_user_id();

	if ( isset( $_GET['wtsa_review'], $_GET['_wpnonce'] ) && 'dismiss' === $_GET['wtsa_review'] && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'wtsa_review_dismiss' ) ) {
		update_user_meta( $tsa_review_user, 'wtsa_review_dismissed', time() );
	}

	if ( $scan && ! $running && ! get_user_meta( $tsa_review_user, 'wtsa_review_dismissed', true ) && WTSA_Admin::review_request_is_due() ) :
		?>
		<div class="notice notice-info inline tsa-review-request">
			<p>
				<?php esc_html_e( 'You have run a few scans with Technical Site Auditor now. If it has been useful, a review on WordPress.org helps other site owners find it - and if something is missing or wrong, the support forum is the place to say so.', 'technical-site-auditor' ); ?>
			</p>
			<p>
				<a class="button button-secondary" href="https://wordpress.org/support/plugin/technical-site-auditor/reviews/#new-post" target="_blank" rel="noopener"><?php esc_html_e( 'Write a review', 'technical-site-auditor' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'technical-site-auditor' ); ?></span></a>
				<a class="button-link" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'wtsa_review', 'dismiss', wtsa_admin_url( 'dashboard' ) ), 'wtsa_review_dismiss' ) ); ?>"><?php esc_html_e( 'Do not show this again', 'technical-site-auditor' ); ?></a>
			</p>
		</div>
	<?php endif; ?>
	<?php  ?>

	<?php if ( ! $scan ) : ?>
		<div class="tsa-card tsa-empty">
			<h2><?php esc_html_e( 'Welcome to Technical Site Auditor', 'technical-site-auditor' ); ?></h2>
			<?php $tsa_counts = WTSA_Admin::count_checks(); ?>
			<p>
				<?php
				printf(
					/* translators: 1: number of checks, 2: number of check groups */
					esc_html__( 'Run your first scan: it fetches your pages and runs %1$d checks in %2$d groups. Nothing on your site is changed by a scan.', 'technical-site-auditor' ),
					(int) $tsa_counts['total'],
					(int) $tsa_counts['checkers']
				);
				?>
			</p>
			<p><a class="button button-primary button-hero" href="<?php echo esc_url( wtsa_admin_url( 'issues' ) ); ?>"><?php echo $running ? esc_html__( 'Show scan progress', 'technical-site-auditor' ) : esc_html__( 'Run scan', 'technical-site-auditor' ); ?></a></p>
		</div>
	<?php else : ?>
		<?php $tsa_c = WTSA_Admin::get_completeness( $scan ); ?>

		<div class="tsa-grid">
			<section class="tsa-card tsa-health tsa-health--<?php echo esc_attr( $health ? $health['grade'] : 'good' ); ?>">
				<h2><?php esc_html_e( 'Site health', 'technical-site-auditor' ); ?></h2>
				<?php
				$tsa_weights = WTSA_Health_Score::weights();
				$tsa_formula = sprintf(
					/* translators: 1: points for a critical check, 2: points for a warning, 3: points for a notice, 4: curve constant, 5: this scan's penalty */
					__( 'Every failing check costs points by severity - critical %1$s, warning %2$s, notice %3$s - multiplied by 1 + log10(pages affected) / 2, at most 2. The points add up to a penalty P, and score = 100 × e^(-P / %4$s). Ten critical checks give about 50; each further problem costs a little less than the one before, so fixing anything always raises the score. Penalty in this scan: %5$s.', 'technical-site-auditor' ),
					number_format_i18n( isset( $tsa_weights['critical'] ) ? (float) $tsa_weights['critical'] : 0 ),
					number_format_i18n( isset( $tsa_weights['warning'] ) ? (float) $tsa_weights['warning'] : 0 ),
					number_format_i18n( isset( $tsa_weights['notice'] ) ? (float) $tsa_weights['notice'] : 0 ),
					number_format_i18n( WTSA_Health_Score::curve_constant() ),
					number_format_i18n( $health && isset( $health['penalty'] ) ? (int) $health['penalty'] : 0 )
				);
				?>
				<p class="tsa-health__score" title="<?php echo esc_attr( $tsa_formula ); ?>">
					<span class="tsa-health__number"><?php echo esc_html( $health ? $health['score'] : '–' ); ?></span>
					<span class="tsa-health__of">/ 100</span>
					<span class="tsa-health__label"><?php echo esc_html( $health ? $health['label'] : '' ); ?></span>
				</p>
				<p class="tsa-muted">
					<?php
					printf(
						/* translators: %d: number of failing checks */
						esc_html( _n( 'Based on %d failing check in the latest scan, weighted by severity and by how many pages it affects. Ignored and resolved issues do not count.', 'Based on %d failing checks in the latest scan, weighted by severity and by how many pages they affect. Ignored and resolved issues do not count.', $health ? (int) $health['types'] : 0, 'technical-site-auditor' ) ),
						$health ? (int) $health['types'] : 0
					);
					?>
				</p>
				<details class="tsa-health__how">
					<summary><?php esc_html_e( 'How is the score calculated?', 'technical-site-auditor' ); ?></summary>
					<p class="tsa-muted"><?php echo esc_html( $tsa_formula ); ?></p>
				</details>
				<?php
				/**
				 * Fires inside the Overview health card (Pro: score trend).
				 *
				 * @since 3.3.0
				 *
				 * @param array      $scan   Latest completed scan.
				 * @param array|null $health WTSA_Health_Score::compute() result.
				 */
				do_action( 'wtsa_overview_health', $scan, $health );
				?>
			</section>

			<section class="tsa-card">
				<h2><?php esc_html_e( 'Latest scan', 'technical-site-auditor' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %s: date and time */
						esc_html__( 'Completed %s', 'technical-site-auditor' ),
						esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $scan['completed_at'] ) ) )
					);
					?>
				</p>
				<p>
					<?php
					printf(
						/* translators: 1: pages scanned, 2: URLs in the scan */
						esc_html__( '%1$d of %2$d URLs scanned.', 'technical-site-auditor' ),
						(int) $tsa_c['pages'],
						(int) $tsa_c['total']
					);
					?>
				</p>
				<?php if ( $tsa_c['complete'] ) : ?>
					<p class="tsa-status tsa-status--active"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Complete - every page was read.', 'technical-site-auditor' ); ?></p>
				<?php else : ?>
					<?php WTSA_Admin::partial( 'scan-completeness', array( 'scan' => $scan ) ); ?>
				<?php endif; ?>
				<?php  ?>
			</section>

			<section class="tsa-card">
				<h2><?php esc_html_e( 'Issues found', 'technical-site-auditor' ); ?></h2>
				<div class="tsa-issue-summary">
					<?php foreach ( WTSA_Admin::severities() as $sev ) : ?>
						<a class="tsa-count tsa-count--<?php echo esc_attr( $sev ); ?>" href="<?php echo esc_url( wtsa_admin_url( 'issues', array( 'severity' => $sev ) ) ); ?>">
							<span class="tsa-count__number"><?php echo esc_html( number_format_i18n( $summary['open'][ $sev ] ) ); ?></span>
							<span class="tsa-count__label"><?php echo esc_html( wtsa_get_severity_label( $sev ) ); ?></span>
						</a>
					<?php endforeach; ?>
				</div>
				<p class="tsa-muted">
					<?php
					printf(
						/* translators: 1: open, 2: fix active still detected, 3: ignored, 4: resolved */
						esc_html__( 'Open %1$d · Fix active, still detected %2$d · Ignored %3$d · Resolved %4$d', 'technical-site-auditor' ),
						(int) $summary['open']['total'],
						(int) $summary['fix_active']['total'],
						(int) $summary['ignored']['total'],
						(int) $summary['resolved']['total']
					);
					?>
				</p>
			</section>

			<section class="tsa-card">
				<h2><?php esc_html_e( 'Top issues', 'technical-site-auditor' ); ?></h2>
				<?php if ( empty( $top ) ) : ?>
					<p><?php esc_html_e( 'No open issues. Well done.', 'technical-site-auditor' ); ?></p>
				<?php else : ?>
					<ol class="tsa-top-issues">
						<?php foreach ( $top as $tsa_row ) : ?>
							<li>
								<span class="tsa-severity tsa-severity--<?php echo esc_attr( $tsa_row['severity'] ); ?>"><?php echo esc_html( wtsa_get_severity_label( $tsa_row['severity'] ) ); ?></span>
								<a href="<?php echo esc_url( wtsa_admin_url( 'issues', array( 'type' => $tsa_row['issue_type'], 'view' => 'check' ) ) ); ?>"><?php echo esc_html( $tsa_row['title'] ); ?></a>
								<span class="tsa-muted">
									<?php
									printf(
										/* translators: %d: number of pages */
										esc_html( _n( '%d page', '%d pages', $tsa_row['pages'], 'technical-site-auditor' ) ),
										(int) $tsa_row['pages']
									);
									?>
								</span>
							</li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
			</section>

			<section class="tsa-card">
				<?php  ?>
				<?php  ?>
				<h2><?php esc_html_e( 'Quick wins', 'technical-site-auditor' ); ?></h2>
				<?php  ?>
				<?php if ( empty( $fixes ) ) : ?>
					<p><?php esc_html_e( 'No one-click fix matches an open issue. "How to fix" on the Issues page explains the manual steps.', 'technical-site-auditor' ); ?></p>
				<?php else : ?>
					<p>
						<?php
						printf(
							/* translators: %d: number of fixes */
							esc_html( _n( '%d one-click fix resolves open issues from the latest scan:', '%d one-click fixes resolve open issues from the latest scan:', count( $fixes ), 'technical-site-auditor' ) ),
							count( $fixes )
						);
						?>
					</p>
					<ul class="tsa-plain-list">
						<?php foreach ( array_slice( $fixes, 0, 5 ) as $tsa_card ) : ?>
							<li><?php echo esc_html( $tsa_card['name'] ); ?></li>
						<?php endforeach; ?>
					</ul>
					<p><a class="button" href="<?php echo esc_url( wtsa_admin_url( 'fixes' ) ); ?>"><?php esc_html_e( 'Review recommended fixes', 'technical-site-auditor' ); ?></a></p>
				<?php endif; ?>
			</section>

			<section class="tsa-card">
				<h2><?php esc_html_e( 'Plugin changes since the last scan', 'technical-site-auditor' ); ?></h2>
				<?php if ( empty( $hygiene['updated'] ) ) : ?>
					<p class="tsa-muted"><?php esc_html_e( 'The Plugin Hygiene check has not run yet.', 'technical-site-auditor' ); ?></p>
				<?php elseif ( empty( $hygiene['changes'] ) ) : ?>
					<p><?php esc_html_e( 'No plugin changed status since the scan before.', 'technical-site-auditor' ); ?></p>
				<?php else : ?>
					<ul class="tsa-plain-list tsa-hygiene">
						<?php foreach ( $hygiene['changes'] as $tsa_change ) : ?>
							<li class="tsa-hygiene--<?php echo esc_attr( $tsa_change['kind'] ); ?>">
								<strong><?php echo esc_html( $tsa_change['name'] ); ?></strong>
								<?php
								switch ( $tsa_change['kind'] ) {
									case 'closed':
										esc_html_e( 'was closed on WordPress.org.', 'technical-site-auditor' );
										break;
									case 'removed':
										esc_html_e( 'is no longer in the WordPress.org directory.', 'technical-site-auditor' );
										break;
									case 'abandoned':
										esc_html_e( 'has had no update in over two years.', 'technical-site-auditor' );
										break;
									case 'installed':
										esc_html_e( 'was installed.', 'technical-site-auditor' );
										break;
									case 'uninstalled':
										esc_html_e( 'was removed from the site.', 'technical-site-auditor' );
										break;
									default:
										printf(
											/* translators: 1: previous status, 2: new status */
											esc_html__( 'changed from "%1$s" to "%2$s".', 'technical-site-auditor' ),
											esc_html( WTSA_Admin::hygiene_verdict_label( $tsa_change['from'] ) ),
											esc_html( WTSA_Admin::hygiene_verdict_label( $tsa_change['to'] ) )
										);
										break;
								}
								?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<p class="tsa-muted">
					<?php if ( ! empty( $hygiene['updated'] ) ) : ?>
						<?php
						printf(
							/* translators: %s: date and time */
							esc_html__( 'Checked %s.', 'technical-site-auditor' ),
							esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $hygiene['updated'] ) )
						);
						?>
					<?php endif; ?>
					<?php  ?>
				</p>
			</section>

			<section class="tsa-card">
				<h2><?php esc_html_e( 'Detected integrations', 'technical-site-auditor' ); ?></h2>
				<?php
				$tsa_detected = $integrations ? $integrations->get_active_integrations() : array();
				$tsa_all      = WTSA_Integrations::get_all_supported_integrations();
				$tsa_items    = array();

				foreach ( (array) $tsa_detected as $tsa_category => $tsa_plugin ) {
					if ( empty( $tsa_plugin ) ) {
						continue;
					}

					$tsa_label = isset( $tsa_all[ $tsa_category ]['label'] ) ? $tsa_all[ $tsa_category ]['label'] : $tsa_category;
					$tsa_name  = true === $tsa_plugin ? $tsa_label : WTSA_Integrations::get_plugin_name( $tsa_category, $tsa_plugin );

					$tsa_items[] = array( $tsa_label, $tsa_name );
				}
				?>
				<?php if ( empty( $tsa_items ) ) : ?>
					<p><?php esc_html_e( 'No integrations detected.', 'technical-site-auditor' ); ?></p>
				<?php else : ?>
					<ul class="tsa-plain-list">
						<?php foreach ( $tsa_items as $tsa_item ) : ?>
							<li><strong><?php echo esc_html( $tsa_item[0] ); ?>:</strong> <?php echo esc_html( $tsa_item[1] ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<p><a href="<?php echo esc_url( wtsa_admin_url( 'help', array( 'tab' => 'integrations' ) ) ); ?>"><?php esc_html_e( 'What integrations change', 'technical-site-auditor' ); ?></a></p>
			</section>
		</div>
	<?php endif; ?>

	<p class="tsa-muted tsa-footer-links">
		<a href="<?php echo esc_url( wtsa_admin_url( 'help' ) ); ?>"><?php esc_html_e( 'Help', 'technical-site-auditor' ); ?></a>
		&middot;
		<a href="<?php echo esc_url( wtsa_admin_url( 'help', array( 'tab' => 'support' ) ) ); ?>"><?php esc_html_e( 'Support', 'technical-site-auditor' ); ?></a>
		&middot;
		<?php
		printf(
			/* translators: %s: plugin version */
			esc_html__( 'Version %s', 'technical-site-auditor' ),
			esc_html( WTSA_VERSION )
		);
		?>
	</p>
</div>
