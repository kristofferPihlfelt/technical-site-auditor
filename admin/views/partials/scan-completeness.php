<?php
/**
 * Scan completeness banner.
 *
 * Variables:
 * - $scan  Completed scan row.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $scan ) ) {
	return;
}

$tsa_c = WTSA_Admin::get_completeness( $scan );

if ( $tsa_c['complete'] ) {
	return;
}
?>
<div class="notice notice-warning inline tsa-completeness">
	<p><strong><?php esc_html_e( 'This scan is incomplete.', 'technical-site-auditor' ); ?></strong></p>
	<ul>
		<?php if ( $tsa_c['failed'] > 0 ) : ?>
			<li>
				<?php
				printf(
					/* translators: 1: URLs that failed, 2: URLs in the scan, 3: reasons */
					esc_html__( '%1$d of %2$d pages could not be fetched: %3$s. Results for those pages are missing.', 'technical-site-auditor' ),
					(int) $tsa_c['failed'],
					(int) $tsa_c['total'],
					esc_html( implode( ', ', $tsa_c['reasons'] ) )
				);
				?>
			</li>
		<?php endif; ?>
		<?php if ( $tsa_c['truncated'] ) : ?>
			<li>
				<?php
				printf(
					/* translators: %s: maximum number of URLs */
					esc_html__( 'Discovery is capped at %s URLs per scan, and this site has more. Pages beyond the cap were not checked.', 'technical-site-auditor' ),
					esc_html( number_format_i18n( $tsa_c['cap'] ) )
				);
				?>
			</li>
		<?php endif; ?>
		<?php if ( ! empty( $tsa_c['checkers'] ) ) : ?>
			<li>
				<?php
				printf(
					/* translators: %s: checker names */
					esc_html__( 'These checks failed and were skipped for this scan: %s.', 'technical-site-auditor' ),
					esc_html( implode( ', ', $tsa_c['checkers'] ) )
				);
				?>
			</li>
		<?php endif; ?>
		<?php if ( ! $tsa_c['finalize'] ) : ?>
			<li><?php esc_html_e( 'The end-of-scan pass (orphan pages, duplicate titles) did not finish.', 'technical-site-auditor' ); ?></li>
		<?php endif; ?>
	</ul>
	<?php if ( ! empty( $tsa_c['slow'] ) ) : ?>
		<p class="tsa-muted"><?php esc_html_e( 'Slow pages: raise the request timeout or lower the batch size under Settings → Scanning, or exclude the URLs there.', 'technical-site-auditor' ); ?></p>
	<?php endif; ?>
	<?php if ( ! empty( $tsa_c['http4'] ) ) : ?>
		<p class="tsa-muted"><?php esc_html_e( 'Pages that answer with a 4xx error (for example 404) are usually deleted or private pages that are still linked or listed. Fix or remove the link, or exclude the URL under Settings → Scanning.', 'technical-site-auditor' ); ?></p>
	<?php endif; ?>
</div>
