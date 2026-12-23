<?php
/**
 * Fixes page: Recommended | All fixes | Applied & history.
 *
 * Undo lives on the Applied & history tab, and only there.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tab         = WTSA_Admin::current_tab( array( 'recommended', 'all', 'applied' ), 'recommended' );
$scan        = WTSA_Admin::get_latest_completed_scan();
$cards       = WTSA_Admin::get_fix_cards();
$recommended = WTSA_Admin::get_recommended_cards();
$active_rows = WTSA_Admin::get_active_fix_rows();
$history     = WTSA_Admin::get_fix_history( 100 );
$categories  = WTSA_Admin::fix_categories();

// "Active now" lists everything that can be undone right now: switched-on
// fixes plus one-time cleanup runs that still have their undo record. The
// runs are appended here so the two tables cannot disagree.
$tsa_undoable_runs = 0;
foreach ( $history as $tsa_run ) {
	if ( empty( $tsa_run['one_time'] ) || empty( $tsa_run['undoable'] ) ) {
		continue;
	}
	++$tsa_undoable_runs;
	$active_rows[] = array(
		'slug'       => $tsa_run['action'],
		'name'       => $tsa_run['name'],
		'note'       => '',
		'applied_at' => isset( $tsa_run['applied_at'] ) ? $tsa_run['applied_at'] : '',
		'undo'       => 'record',
		'backup_id'  => (int) $tsa_run['id'],
		'one_time'   => true,
	);
}

// Fixes without a card (applied from the Issues page, e.g. title-tag support
// or a noindex fix) are switched on too: list their undo record here as well,
// once per fix (the history is newest first), unless a card row covers it.
foreach ( $history as $tsa_run ) {
	if ( ! empty( $tsa_run['one_time'] ) || empty( $tsa_run['undoable'] ) || isset( $active_rows[ $tsa_run['action'] ] ) ) {
		continue;
	}
	$active_rows[ $tsa_run['action'] ] = array(
		'slug'       => $tsa_run['action'],
		'name'       => $tsa_run['name'],
		'note'       => '',
		'applied_at' => isset( $tsa_run['applied_at'] ) ? $tsa_run['applied_at'] : '',
		'undo'       => 'record',
		'backup_id'  => (int) $tsa_run['id'],
	);
}

// Only the categories this build has cards for (the free build has no SEO or
// WooCommerce fixes, so neither appears in its filter or as a section).
$tsa_used   = array_unique( wp_list_pluck( $cards, 'category' ) );
$categories = array_intersect_key( $categories, array_flip( $tsa_used ) );

$tabs = array(
	'recommended' => array( __( 'Recommended', 'technical-site-auditor' ), 'star-filled', count( $recommended ) ),
	'all'         => array( __( 'All fixes', 'technical-site-auditor' ), 'admin-tools', count( $cards ) ),
	'applied'     => array( __( 'Applied & history', 'technical-site-auditor' ), 'backup', count( $active_rows ) ),
);
?>
<div class="wrap tsa-wrap tsa-page-fixes">
	<h1><?php esc_html_e( 'Fixes', 'technical-site-auditor' ); ?></h1>

	<?php WTSA_Admin::tab_bar( 'fixes', $tabs, $tab ); ?>

	<div class="tsa-notices" id="wtsa-notices" aria-live="polite"></div>

	<?php if ( 'recommended' === $tab ) : ?>

		<?php if ( ! $scan ) : ?>
			<div class="tsa-card tsa-empty">
				<p><?php esc_html_e( 'Recommendations come from your latest scan. Run a scan first.', 'technical-site-auditor' ); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url( wtsa_admin_url( 'issues' ) ); ?>"><?php esc_html_e( 'Go to Issues and run a scan', 'technical-site-auditor' ); ?></a></p>
			</div>
		<?php elseif ( empty( $recommended ) ) : ?>
			<div class="tsa-card tsa-empty">
				<p><?php esc_html_e( 'No one-click fix matches an open issue of the latest scan. The remaining issues have manual instructions under "How to fix" on the Issues page.', 'technical-site-auditor' ); ?></p>
			</div>
		<?php else : ?>
			<p class="tsa-intro">
				<?php
				printf(
					/* translators: %s: date of the scan */
					esc_html__( 'These fixes resolve issues your latest scan (%s) found. Each stores what it changes first, so you can undo it under Applied & history.', 'technical-site-auditor' ),
					esc_html( date_i18n( get_option( 'date_format' ), strtotime( $scan['completed_at'] ) ) )
				);
				?>
			</p>
			<div class="tsa-fix-grid">
				<?php
				foreach ( $recommended as $card ) {
					WTSA_Admin::partial( 'fix-card', array( 'card' => $card ) );
				}
				?>
			</div>
		<?php endif; ?>

	<?php elseif ( 'all' === $tab ) : ?>

		<?php  ?>

		<div class="tsa-fix-filters" role="search">
			<label for="wtsa-fix-search"><?php esc_html_e( 'Search fixes', 'technical-site-auditor' ); ?></label>
			<input type="search" id="wtsa-fix-search" class="tsa-js-fix-search" aria-controls="wtsa-fix-list">
			<label for="wtsa-fix-category"><?php esc_html_e( 'Category', 'technical-site-auditor' ); ?></label>
			<select id="wtsa-fix-category" class="tsa-js-fix-category" aria-controls="wtsa-fix-list">
				<option value=""><?php esc_html_e( 'All', 'technical-site-auditor' ); ?></option>
				<?php foreach ( $categories as $slug => $category ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $category[0] ); ?></option>
				<?php endforeach; ?>
			</select>
			<span class="tsa-muted tsa-js-fix-count" aria-live="polite"></span>
		</div>

		<div id="wtsa-fix-list">
			<?php foreach ( $categories as $slug => $category ) : ?>
				<?php
				$tsa_in_cat = array_filter(
					$cards,
					static function ( $card ) use ( $slug ) {
						return $card['category'] === $slug;
					}
				);

				if ( empty( $tsa_in_cat ) ) {
					continue;
				}
				?>
				<section class="tsa-fix-category" data-category="<?php echo esc_attr( $slug ); ?>">
					<h2><span class="dashicons dashicons-<?php echo esc_attr( $category[1] ); ?>" aria-hidden="true"></span> <?php echo esc_html( $category[0] ); ?> <span class="tsa-tab-count"><?php echo esc_html( count( $tsa_in_cat ) ); ?></span></h2>
					<div class="tsa-fix-grid">
						<?php
						foreach ( $tsa_in_cat as $card ) {
							WTSA_Admin::partial( 'fix-card', array( 'card' => $card ) );
						}
						?>
					</div>
				</section>
			<?php endforeach; ?>
			<p class="tsa-muted tsa-js-fix-none" hidden><?php esc_html_e( 'Nothing matches your search.', 'technical-site-auditor' ); ?></p>
		</div>

	<?php else : ?>


		<section class="tsa-card">
			<h2><?php esc_html_e( 'Active now', 'technical-site-auditor' ); ?></h2>
			<p class="tsa-muted"><?php esc_html_e( 'Fixes that are switched on, and cleanup runs that can still be undone. Undo restores what a fix changed, from the copy stored when it was applied. Undo records are kept for 30 days; database cleanup runs can only be undone within that time.', 'technical-site-auditor' ); ?>
				<?php  ?>
			</p>

			<?php if ( empty( $active_rows ) ) : ?>
				<p class="tsa-empty"><?php esc_html_e( 'Nothing is switched on and no run can be undone.', 'technical-site-auditor' ); ?></p>
			<?php else : ?>
				<?php
				$tsa_undoable = array_filter(
					$active_rows,
					static function ( $row ) {
						return '' !== $row['undo'];
					}
				);
				?>
				<?php if ( count( $tsa_undoable ) > 1 ) : ?>
					<p><button type="button" class="button tsa-js-undo-all"><?php esc_html_e( 'Undo all', 'technical-site-auditor' ); ?></button></p>
				<?php endif; ?>
				<table class="widefat striped tsa-table tsa-js-active-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Fix', 'technical-site-auditor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Applied', 'technical-site-auditor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Undo', 'technical-site-auditor' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $active_rows as $row ) : ?>
							<?php
							
							$tsa_switch = 'wtsa_cleanup_optimizations';
							?>
							<tr data-slug="<?php echo esc_attr( $row['slug'] ); ?>" data-name="<?php echo esc_attr( $row['name'] ); ?>">
								<td data-label="<?php esc_attr_e( 'Fix', 'technical-site-auditor' ); ?>">
									<strong><?php echo esc_html( $row['name'] ); ?></strong>
									<?php if ( ! empty( $row['one_time'] ) ) : ?>
										<span class="tsa-badge"><?php esc_html_e( 'Run', 'technical-site-auditor' ); ?></span>
									<?php endif; ?>
									<?php if ( '' !== $row['note'] ) : ?>
										<br><span class="tsa-muted"><?php echo esc_html( $row['note'] ); ?></span>
									<?php endif; ?>
								</td>
								<td data-label="<?php esc_attr_e( 'Applied', 'technical-site-auditor' ); ?>">
									<?php echo '' !== $row['applied_at'] ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row['applied_at'] ) ) ) : '&mdash;'; ?>
								</td>
								<td data-label="<?php esc_attr_e( 'Undo', 'technical-site-auditor' ); ?>">
									<?php if ( 'record' === $row['undo'] ) : ?>
										<button type="button" class="button tsa-js-undo" data-backup-id="<?php echo esc_attr( $row['backup_id'] ); ?>"><?php esc_html_e( 'Undo', 'technical-site-auditor' ); ?></button>
									<?php elseif ( 'switch' === $row['undo'] ) : ?>
										<button type="button" class="button tsa-js-undo" data-endpoint="<?php echo esc_attr( $tsa_switch ); ?>" data-slug="<?php echo esc_attr( $row['slug'] ); ?>"><?php esc_html_e( 'Undo', 'technical-site-auditor' ); ?></button>
									<?php else : ?>
										<span class="tsa-muted"><?php esc_html_e( 'Not reversible', 'technical-site-auditor' ); ?></span>
									<?php endif; ?>
									<div class="tsa-row-status" role="status"></div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>

		<section class="tsa-card">
			<h2><?php esc_html_e( 'History', 'technical-site-auditor' ); ?></h2>
			<p class="tsa-muted"><?php esc_html_e( 'Every fix and cleanup run, newest first. One-time cleanups appear as runs; each run is undone on its own.', 'technical-site-auditor' ); ?></p>

			<?php if ( empty( $history ) ) : ?>
				<p class="tsa-empty"><?php esc_html_e( 'No fix has been applied yet.', 'technical-site-auditor' ); ?></p>
			<?php else : ?>
				<table class="widefat striped tsa-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Fix', 'technical-site-auditor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Applied', 'technical-site-auditor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'technical-site-auditor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Undo', 'technical-site-auditor' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $history as $row ) : ?>
							<tr data-name="<?php echo esc_attr( $row['name'] ); ?>">
								<td data-label="<?php esc_attr_e( 'Fix', 'technical-site-auditor' ); ?>">
									<?php echo esc_html( $row['name'] ); ?>
									<?php if ( $row['one_time'] ) : ?>
										<span class="tsa-badge"><?php esc_html_e( 'Run', 'technical-site-auditor' ); ?></span>
									<?php endif; ?>
									<?php if ( (int) $row['affected_items'] > 1 ) : ?>
										<br><span class="tsa-muted">
											<?php
											printf(
												/* translators: %s: number of items */
												esc_html( _n( '%s item', '%s items', (int) $row['affected_items'], 'technical-site-auditor' ) ),
												esc_html( number_format_i18n( (int) $row['affected_items'] ) )
											);
											?>
										</span>
									<?php endif; ?>
								</td>
								<td data-label="<?php esc_attr_e( 'Applied', 'technical-site-auditor' ); ?>">
									<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row['applied_at'] ) ) ); ?>
								</td>
								<td data-label="<?php esc_attr_e( 'Status', 'technical-site-auditor' ); ?>" class="tsa-js-history-status">
									<?php if ( 'removed' === $row['status'] ) : ?>
										<?php esc_html_e( 'This fix was removed in 3.3; nothing is active', 'technical-site-auditor' ); ?>
									<?php elseif ( 'undone' === $row['status'] ) : ?>
										<?php
										printf(
											/* translators: %s: date */
											esc_html__( 'Undone %s', 'technical-site-auditor' ),
											! empty( $row['reverted_at'] ) ? esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row['reverted_at'] ) ) ) : ''
										);
										?>
									<?php elseif ( 'done' === $row['status'] ) : ?>
										<?php esc_html_e( 'Applied - this fix cannot be undone', 'technical-site-auditor' ); ?>
									<?php elseif ( 'expired' === $row['status'] ) : ?>
										<?php esc_html_e( 'Undo period ended', 'technical-site-auditor' ); ?>
									<?php elseif ( empty( $row['can_revert'] ) ) : ?>
										<?php esc_html_e( 'Applied - no undo copy (too large to back up)', 'technical-site-auditor' ); ?>
									<?php else : ?>
										<?php esc_html_e( 'Applied', 'technical-site-auditor' ); ?>
										<?php if ( ! empty( $row['expires_at'] ) ) : ?>
											<br><span class="tsa-muted">
												<?php
												printf(
													/* translators: %s: date */
													esc_html__( 'Undo possible until %s', 'technical-site-auditor' ),
													esc_html( wp_date( get_option( 'date_format' ), strtotime( $row['expires_at'] . ' UTC' ) ) )
												);
												?>
											</span>
										<?php endif; ?>
									<?php endif; ?>
								</td>
								<td data-label="<?php esc_attr_e( 'Undo', 'technical-site-auditor' ); ?>">
									<?php if ( $row['undoable'] ) : ?>
										<button type="button" class="button button-small tsa-js-undo" data-backup-id="<?php echo esc_attr( (int) $row['id'] ); ?>"><?php esc_html_e( 'Undo', 'technical-site-auditor' ); ?></button>
									<?php else : ?>
										<span class="tsa-muted">&mdash;</span>
									<?php endif; ?>
									<div class="tsa-row-status" role="status"></div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>

	<?php endif; ?>
</div>
