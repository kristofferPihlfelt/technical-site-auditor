<?php
/**
 * Scan control: Run scan, inline progress, failed/cancelled state.
 *
 * Variables:
 * - $latest  Latest scan row (any status) or null.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tsa_running  = $latest && 'running' === $latest['status'];
$tsa_stopped  = $latest && in_array( $latest['status'], array( 'failed', 'cancelled' ), true );
$tsa_percent  = 0;
$tsa_detail   = __( 'Preparing the scan…', 'technical-site-auditor' );

if ( $tsa_running && (int) $latest['total_urls'] > 0 ) {
	$tsa_percent = (int) round( ( (int) $latest['scanned_urls'] / (int) $latest['total_urls'] ) * 100 );
	$tsa_detail  = sprintf(
		/* translators: 1: URLs processed, 2: URLs in the scan */
		__( '%1$d of %2$d URLs', 'technical-site-auditor' ),
		(int) $latest['scanned_urls'],
		(int) $latest['total_urls']
	);
}
?>
<div class="tsa-scan-panel" id="wtsa-scan-panel"
	data-state="<?php echo esc_attr( $tsa_running ? 'running' : ( $tsa_stopped ? 'stopped' : 'idle' ) ); ?>"
	data-scan-id="<?php echo esc_attr( $tsa_running ? (int) $latest['id'] : '' ); ?>">

	<div class="tsa-scan-state tsa-scan-state--running" <?php echo $tsa_running ? '' : 'hidden'; ?>>
		<div class="tsa-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( $tsa_percent ); ?>" aria-labelledby="wtsa-progress-label">
			<div class="tsa-progress__fill" data-progress="<?php echo esc_attr( $tsa_percent ); ?>"></div>
		</div>
		<p class="tsa-progress__text">
			<span id="wtsa-progress-label"><?php esc_html_e( 'Scan in progress', 'technical-site-auditor' ); ?></span>:
			<strong class="tsa-js-progress-percent"><?php echo esc_html( $tsa_percent ); ?>%</strong>
			<span class="tsa-js-progress-detail"><?php echo esc_html( $tsa_detail ); ?></span>
		</p>
		<p class="tsa-muted tsa-js-progress-url" hidden></p>
		<p><button type="button" class="button tsa-js-cancel-scan"><?php esc_html_e( 'Cancel scan', 'technical-site-auditor' ); ?></button></p>
	</div>

	<div class="tsa-scan-state tsa-scan-state--done" hidden>
		<div class="notice notice-success inline"><p class="tsa-js-scan-summary"></p></div>
		<p><a class="button button-primary" href="<?php echo esc_url( wtsa_admin_url( 'issues' ) ); ?>"><?php esc_html_e( 'Show the results', 'technical-site-auditor' ); ?></a></p>
	</div>

	<div class="tsa-scan-state tsa-scan-state--stopped" <?php echo $tsa_stopped ? '' : 'hidden'; ?>>
		<div class="notice notice-error inline">
			<p>
				<strong class="tsa-js-stopped-title">
					<?php
					if ( $tsa_stopped && 'cancelled' === $latest['status'] ) {
						esc_html_e( 'The last scan was cancelled.', 'technical-site-auditor' );
					} else {
						esc_html_e( 'The last scan failed.', 'technical-site-auditor' );
					}
					?>
				</strong>
				<span class="tsa-js-stopped-message">
					<?php
					if ( $tsa_stopped && ! empty( $latest['error_message'] ) ) {
						echo esc_html( $latest['error_message'] );
					} elseif ( $tsa_stopped && 'cancelled' !== $latest['status'] ) {
						esc_html_e( 'Turn on debug logging under Settings → Advanced and run it again to see why.', 'technical-site-auditor' );
					}
					?>
				</span>
			</p>
			<?php if ( $tsa_stopped ) : ?>
				<p class="tsa-muted">
					<?php esc_html_e( 'The results below are from the last scan that completed.', 'technical-site-auditor' ); ?>
				</p>
			<?php endif; ?>
			<p><button type="button" class="button button-primary tsa-js-start-scan"><?php esc_html_e( 'Run again', 'technical-site-auditor' ); ?></button></p>
		</div>
	</div>
</div>
