<?php
/**
 * One fix card (Fixes page).
 *
 * Variables:
 * - $card  Card from WTSA_Admin::get_fix_cards().
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


$tsa_endpoint = 'wtsa_apply_fix';

$tsa_defs   = function_exists( 'wtsa_get_issue_definition_map' ) ? wtsa_get_issue_definition_map() : array();
$tsa_cats   = WTSA_Admin::fix_categories();
$tsa_search = strtolower( wp_strip_all_tags( $card['name'] . ' ' . $card['description'] . ' ' . $card['slug'] ) );
?>
<div class="tsa-fix-card<?php echo $card['active'] && ! $card['one_time'] ? ' is-active' : ''; ?>"
	data-slug="<?php echo esc_attr( $card['slug'] ); ?>"
	data-name="<?php echo esc_attr( $card['name'] ); ?>"
	data-category="<?php echo esc_attr( $card['category'] ); ?>"
	data-search="<?php echo esc_attr( $tsa_search ); ?>">
	<div class="tsa-fix-card__body">
		<h3 class="tsa-fix-card__title">
			<?php echo esc_html( $card['name'] ); ?>
			<?php if ( $card['one_time'] ) : ?>
				<span class="tsa-badge"><?php esc_html_e( 'One-time cleanup', 'technical-site-auditor' ); ?></span>
			<?php elseif ( ! $card['revertible'] ) : ?>
				<span class="tsa-badge tsa-badge--warning"><?php esc_html_e( 'Cannot be undone', 'technical-site-auditor' ); ?></span>
			<?php endif; ?>
		</h3>
		<p class="tsa-fix-card__desc"><?php echo esc_html( $card['description'] ); ?></p>

		<?php if ( ! empty( $card['open_types'] ) ) : ?>
			<p class="tsa-fix-card__issues">
				<?php
				printf(
					/* translators: %d: number of open issues */
					esc_html( _n( 'Fixes %d open issue:', 'Fixes %d open issues:', $card['open_issues'], 'technical-site-auditor' ) ),
					(int) $card['open_issues']
				);
				?>
				<?php foreach ( $card['open_types'] as $tsa_i => $tsa_type ) : ?>
					<a href="<?php echo esc_url( wtsa_admin_url( 'issues', array( 'type' => $tsa_type, 'view' => 'check' ) ) ); ?>"><?php echo esc_html( isset( $tsa_defs[ $tsa_type ]['title'] ) ? $tsa_defs[ $tsa_type ]['title'] : $tsa_type ); ?></a><?php echo $tsa_i < count( $card['open_types'] ) - 1 ? ', ' : ''; ?>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>

		<p class="tsa-fix-card__meta tsa-muted">
			<?php echo esc_html( isset( $tsa_cats[ $card['category'] ] ) ? $tsa_cats[ $card['category'] ][0] : $card['category'] ); ?>
			<?php if ( '' !== $card['requires'] ) : ?>
				&middot;
				<?php
				printf(
					/* translators: %s: plugin or theme name */
					esc_html__( 'Requires %s', 'technical-site-auditor' ),
					esc_html( WTSA_Admin::requirement_label( $card['requires'] ) )
				);
				?>
			<?php endif; ?>
			<?php if ( $card['last_run'] ) : ?>
				&middot;
				<?php
				printf(
					/* translators: %s: date and time */
					esc_html__( 'Last run %s', 'technical-site-auditor' ),
					esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $card['last_run'] ) )
				);
				?>
			<?php endif; ?>
		</p>
	</div>

	<div class="tsa-fix-card__action">
		<?php if ( ! $card['requirement_met'] ) : ?>
			<span class="tsa-muted">
				<?php
				printf(
					/* translators: %s: plugin or theme name */
					esc_html__( '%s is not active on this site.', 'technical-site-auditor' ),
					esc_html( WTSA_Admin::requirement_label( $card['requires'] ) )
				);
				?>
			</span>
		<?php elseif ( $card['active'] && ! $card['one_time'] ) : ?>
			<span class="tsa-status tsa-status--active"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Active', 'technical-site-auditor' ); ?></span>
			<?php if ( ! empty( $card['verified'] ) ) : ?>
				<span class="tsa-muted tsa-fix-card__verified">
					<?php
					printf(
						/* translators: %s: date */
						$card['verified']['ok'] ? esc_html__( 'Verified on the front end %s', 'technical-site-auditor' ) : esc_html__( 'Effect not seen on the front end %s', 'technical-site-auditor' ),
						esc_html( date_i18n( get_option( 'date_format' ), $card['verified']['time'] ) )
					);
					?>
				</span>
			<?php endif; ?>
			<a class="button-link" href="<?php echo esc_url( wtsa_admin_url( 'fixes', array( 'tab' => 'applied' ) ) ); ?>"><?php esc_html_e( 'Undo under Applied & history', 'technical-site-auditor' ); ?></a>
		<?php elseif ( $card['can_apply'] ) : ?>
			<button type="button" class="button button-primary tsa-js-apply-fix"
				data-endpoint="<?php echo esc_attr( $tsa_endpoint ); ?>"
				data-slug="<?php echo esc_attr( $card['slug'] ); ?>"
				data-name="<?php echo esc_attr( $card['name'] ); ?>"
				data-confirm="<?php echo esc_attr( isset( $card['confirm'] ) ? $card['confirm'] : '' ); ?>"
				data-one-time="<?php echo $card['one_time'] ? '1' : '0'; ?>"
				data-deletes="<?php echo ( $card['one_time'] && 0 === strpos( $card['slug'], 'clean_' ) ) ? '1' : '0'; ?>"
				data-run-undo="<?php echo ! empty( $card['run_undoable'] ) ? '1' : '0'; ?>">
				<?php
				if ( $card['one_time'] ) {
					echo $card['last_run'] ? esc_html__( 'Run again', 'technical-site-auditor' ) : esc_html__( 'Run', 'technical-site-auditor' );
				} else {
					esc_html_e( 'Apply', 'technical-site-auditor' );
				}
				?>
			</button>
		<?php else : ?>
			<?php  ?>
		<?php endif; ?>
		<div class="tsa-row-status" role="status"></div>
	</div>
</div>
