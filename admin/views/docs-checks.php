<?php
/**
 * Help → Check reference, generated from the checker definitions.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p class="tsa-intro">
	<?php
	printf(
		/* translators: 1: number of checks, 2: number of check groups */
		esc_html__( '%1$d checks in %2$d groups. Each entry shows what the check looks for, its severity, and what a fix involves.', 'technical-site-auditor' ),
		(int) $tsa_counts['total'],
		(int) $tsa_counts['checkers']
	);
	?>
</p>

<div class="tsa-fix-filters" role="search">
	<label for="wtsa-check-search"><?php esc_html_e( 'Search checks', 'technical-site-auditor' ); ?></label>
	<input type="search" id="wtsa-check-search" class="tsa-js-ref-search" data-target="#wtsa-check-reference">
	<span class="tsa-muted tsa-js-ref-count" aria-live="polite"></span>
</div>

<div id="wtsa-check-reference">
	<?php foreach ( $all_checkers as $tsa_slug => $tsa_checker ) : ?>
		<?php
		try {
			$tsa_defs = (array) $tsa_checker->get_issue_definitions();
		} catch ( Throwable $e ) {
			$tsa_defs = array();
		}

		if ( empty( $tsa_defs ) ) {
			continue;
		}

		$tsa_available = ! method_exists( $tsa_checker, 'is_available' ) || $tsa_checker->is_available();
		$tsa_group_id  = 'wtsa-ref-' . sanitize_html_class( $tsa_slug );
		?>
		<section class="tsa-ref-group tsa-js-ref-group">
			<h2 class="tsa-ref-group__title">
				<button type="button" class="tsa-disclosure" aria-expanded="false" aria-controls="<?php echo esc_attr( $tsa_group_id ); ?>">
					<span class="dashicons dashicons-arrow-right-alt2 tsa-chevron" aria-hidden="true"></span>
					<?php echo esc_html( $tsa_checker->get_name() ); ?>
					<span class="tsa-tab-count"><?php echo esc_html( count( $tsa_defs ) ); ?></span>
					<?php if ( ! $tsa_available ) : ?>
						<span class="tsa-muted"><?php esc_html_e( '(runs when the plugin it checks is active)', 'technical-site-auditor' ); ?></span>
					<?php endif; ?>
				</button>
			</h2>
			<dl class="tsa-ref-list" id="<?php echo esc_attr( $tsa_group_id ); ?>" hidden>
				<?php foreach ( $tsa_defs as $tsa_type => $tsa_def ) : ?>
					<?php
					if ( ! is_array( $tsa_def ) || empty( $tsa_def['title'] ) ) {
						continue;
					}
					$tsa_sev = isset( $tsa_def['severity'] ) ? $tsa_def['severity'] : 'notice';
					$tsa_ft  = WTSA_Admin::display_fix_type( $tsa_type, isset( $tsa_def['fix_type'] ) ? $tsa_def['fix_type'] : 'guided' );
					?>
					<div class="tsa-ref-item tsa-js-ref-item" data-search="<?php echo esc_attr( strtolower( $tsa_def['title'] . ' ' . $tsa_type . ' ' . ( isset( $tsa_def['description'] ) ? $tsa_def['description'] : '' ) ) ); ?>">
						<dt>
							<?php echo esc_html( $tsa_def['title'] ); ?>
							<span class="tsa-severity tsa-severity--<?php echo esc_attr( $tsa_sev ); ?>"><?php echo esc_html( wtsa_get_severity_label( $tsa_sev ) ); ?></span>
							<span class="tsa-fix-type tsa-fix-type--<?php echo esc_attr( $tsa_ft ); ?>"><?php echo esc_html( wtsa_get_fix_type_label( $tsa_ft ) ); ?></span>
						</dt>
						<dd>
							<?php if ( ! empty( $tsa_def['description'] ) ) : ?>
								<p><?php echo esc_html( $tsa_def['description'] ); ?></p>
							<?php endif; ?>
							<?php if ( ! empty( $tsa_def['how_to_fix'] ) ) : ?>
								<p><strong><?php esc_html_e( 'How to fix:', 'technical-site-auditor' ); ?></strong> <?php echo esc_html( $tsa_def['how_to_fix'] ); ?></p>
							<?php endif; ?>
							<p class="tsa-muted"><code><?php echo esc_html( $tsa_type ); ?></code></p>
						</dd>
					</div>
				<?php endforeach; ?>
			</dl>
		</section>
	<?php endforeach; ?>
	<p class="tsa-muted tsa-js-ref-none" hidden><?php esc_html_e( 'Nothing matches your search.', 'technical-site-auditor' ); ?></p>
</div>
