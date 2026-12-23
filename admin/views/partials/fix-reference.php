<?php
/**
 * Fix reference list, grouped by WTSA_Fixer_Base::get_category().
 *
 * Variables:
 * - $fixers    WTSA_Fixer_Base[] to list.
 * - $mark_free Whether to mark the free one-click set.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tsa_labels = array(
	'security'    => __( 'Security', 'technical-site-auditor' ),
	'performance' => __( 'Performance', 'technical-site-auditor' ),
	'assets'      => __( 'Scripts, styles and fonts', 'technical-site-auditor' ),
	'database'    => __( 'Database', 'technical-site-auditor' ),
	'seo'         => __( 'SEO and AI visibility', 'technical-site-auditor' ),
	'content'     => __( 'Content', 'technical-site-auditor' ),
	'woocommerce' => __( 'WooCommerce', 'technical-site-auditor' ),
	'pagebuilder' => __( 'Page builders', 'technical-site-auditor' ),
	'other'       => __( 'Other', 'technical-site-auditor' ),
);

$tsa_grouped = array();
foreach ( $fixers as $tsa_fixer ) {
	$tsa_cat = $tsa_fixer->get_category();
	$tsa_cat = isset( $tsa_labels[ $tsa_cat ] ) ? $tsa_cat : 'other';

	$tsa_grouped[ $tsa_cat ][] = $tsa_fixer;
}

$tsa_defs = function_exists( 'wtsa_get_issue_definition_map' ) ? wtsa_get_issue_definition_map() : array();
$tsa_free = WTSA_Fixer_Manager::free_actions();
?>
<?php foreach ( $tsa_labels as $tsa_cat => $tsa_label ) : ?>
	<?php
	if ( empty( $tsa_grouped[ $tsa_cat ] ) ) {
		continue;
	}
	$tsa_group_id = 'wtsa-fixref-' . $tsa_cat;
	?>
	<section class="tsa-ref-group tsa-js-ref-group">
		<h2 class="tsa-ref-group__title">
			<button type="button" class="tsa-disclosure" aria-expanded="false" aria-controls="<?php echo esc_attr( $tsa_group_id ); ?>">
				<span class="dashicons dashicons-arrow-right-alt2 tsa-chevron" aria-hidden="true"></span>
				<?php echo esc_html( $tsa_label ); ?>
				<span class="tsa-tab-count"><?php echo esc_html( count( $tsa_grouped[ $tsa_cat ] ) ); ?></span>
			</button>
		</h2>
		<dl class="tsa-ref-list" id="<?php echo esc_attr( $tsa_group_id ); ?>" hidden>
			<?php foreach ( $tsa_grouped[ $tsa_cat ] as $tsa_fixer ) : ?>
				<?php
				$tsa_titles = array();
				foreach ( (array) $tsa_fixer->get_related_issues() as $tsa_type ) {
					if ( isset( $tsa_defs[ $tsa_type ]['title'] ) ) {
						$tsa_titles[] = $tsa_defs[ $tsa_type ]['title'];
					}
				}
				?>
				<div class="tsa-ref-item tsa-js-ref-item" data-search="<?php echo esc_attr( strtolower( $tsa_fixer->get_label() . ' ' . $tsa_fixer->get_action() . ' ' . $tsa_fixer->get_description() ) ); ?>">
					<dt>
						<?php echo esc_html( $tsa_fixer->get_label() ); ?>
						<?php  ?>
					</dt>
					<dd>
						<p><?php echo esc_html( $tsa_fixer->get_description() ); ?></p>
						<?php if ( ! empty( $tsa_titles ) ) : ?>
							<p><strong><?php esc_html_e( 'Resolves:', 'technical-site-auditor' ); ?></strong> <?php echo esc_html( implode( ', ', $tsa_titles ) ); ?></p>
						<?php endif; ?>
						<p class="tsa-muted">
							<?php
							if ( $tsa_fixer->is_one_time_cleanup() ) {
								esc_html_e( 'One-time cleanup: the deleted rows are backed up and each run can be undone for 30 days, unless a run is too large to back up.', 'technical-site-auditor' );
							} elseif ( ! $tsa_fixer->can_revert() ) {
								esc_html_e( 'Cannot be undone.', 'technical-site-auditor' );
							} elseif ( $tsa_fixer->has_file_state() ) {
								esc_html_e( 'Changes a file or the server configuration; undo restores it from the stored copy.', 'technical-site-auditor' );
							} else {
								esc_html_e( 'Undo switches it off and restores the previous setting.', 'technical-site-auditor' );
							}
							?>
							<code><?php echo esc_html( $tsa_fixer->get_action() ); ?></code>
						</p>
					</dd>
				</div>
			<?php endforeach; ?>
		</dl>
	</section>
<?php endforeach; ?>
