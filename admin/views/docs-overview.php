<?php
/**
 * Help → Getting started.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tsa_integration_total = 0;
foreach ( WTSA_Integrations::get_all_supported_integrations() as $tsa_category ) {
	$tsa_integration_total += isset( $tsa_category['plugins'] ) ? count( $tsa_category['plugins'] ) : 0;
}
?>
<div class="tsa-stat-cards">
	<div class="tsa-stat-card"><span class="tsa-stat-card__number"><?php echo esc_html( number_format_i18n( $tsa_counts['total'] ) ); ?></span> <span class="tsa-stat-card__label"><?php esc_html_e( 'Checks', 'technical-site-auditor' ); ?></span></div>
	<div class="tsa-stat-card"><span class="tsa-stat-card__number"><?php echo esc_html( number_format_i18n( $tsa_counts['checkers'] ) ); ?></span> <span class="tsa-stat-card__label"><?php esc_html_e( 'Check groups', 'technical-site-auditor' ); ?></span></div>
	<div class="tsa-stat-card"><span class="tsa-stat-card__number"><?php echo esc_html( number_format_i18n( $tsa_fix_total ) ); ?></span> <span class="tsa-stat-card__label"><?php esc_html_e( 'One-click fixes', 'technical-site-auditor' ); ?></span></div>
	<div class="tsa-stat-card"><span class="tsa-stat-card__number"><?php echo esc_html( number_format_i18n( $tsa_integration_total ) ); ?></span> <span class="tsa-stat-card__label"><?php esc_html_e( 'Recognised plugins', 'technical-site-auditor' ); ?></span></div>
</div>

<div class="tsa-grid">
	<section class="tsa-card">
		<h2><?php esc_html_e( 'How it works', 'technical-site-auditor' ); ?></h2>
		<ol>
			<li><?php esc_html_e( 'Issues → Run scan. The scanner fetches your pages the way a visitor sees them and runs every enabled check. A scan only reads; it changes nothing.', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Review the results on the Issues page, by page or by check. Every issue has "How to fix" with manual steps.', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Where a one-click fix exists, "Fix" applies it. Fixes store what they change first; undo them under Fixes → Applied & history.', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Mark issues you fixed yourself as resolved, or ignore what does not apply to your site. "Re-check" verifies one page without a full scan.', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'The six e-mail deliverability checks are listed under System Health on the Check reference tab, which has a search box. "Send test e-mail" is under Settings → Advanced.', 'technical-site-auditor' ); ?></li>
		</ol>
	</section>

	<?php  ?>

	<section class="tsa-card">
		<h2><?php esc_html_e( 'Terms used', 'technical-site-auditor' ); ?></h2>
		<dl class="tsa-terms">
			<dt><?php esc_html_e( 'Check', 'technical-site-auditor' ); ?></dt>
			<dd><?php esc_html_e( 'One rule the scanner tests, for example "page has no meta description".', 'technical-site-auditor' ); ?></dd>
			<dt><?php esc_html_e( 'Issue', 'technical-site-auditor' ); ?></dt>
			<dd><?php esc_html_e( 'A place where a check failed: one page, or the whole site.', 'technical-site-auditor' ); ?></dd>
			<dt><?php esc_html_e( 'Fix', 'technical-site-auditor' ); ?></dt>
			<dd><?php esc_html_e( 'A one-click change that resolves an issue, with undo.', 'technical-site-auditor' ); ?></dd>
			<dt><?php esc_html_e( 'How to fix', 'technical-site-auditor' ); ?></dt>
			<dd><?php esc_html_e( 'Manual instructions, shown for every issue.', 'technical-site-auditor' ); ?></dd>
			<dt><?php esc_html_e( 'Fix active, still detected', 'technical-site-auditor' ); ?></dt>
			<dd><?php esc_html_e( 'A fix for the issue is switched on, but the scan still found the problem - something else on the site produces it.', 'technical-site-auditor' ); ?></dd>
		</dl>
	</section>

	<section class="tsa-card">
		<h2><?php esc_html_e( 'Where things are', 'technical-site-auditor' ); ?></h2>
		<ul class="tsa-plain-list">
			<li><a href="<?php echo esc_url( wtsa_admin_url( 'issues' ) ); ?>"><?php esc_html_e( 'Issues: run a scan and review findings', 'technical-site-auditor' ); ?></a></li>
			<li><a href="<?php echo esc_url( wtsa_admin_url( 'fixes' ) ); ?>"><?php esc_html_e( 'Fixes: recommended fixes, all fixes, and undo', 'technical-site-auditor' ); ?></a></li>
			<?php  ?>
			<li><a href="<?php echo esc_url( wtsa_admin_url( 'settings' ) ); ?>"><?php esc_html_e( 'Settings: what to scan, checks and thresholds', 'technical-site-auditor' ); ?></a></li>
		</ul>
	</section>

	<section class="tsa-card">
		<h2><?php esc_html_e( 'Version', 'technical-site-auditor' ); ?></h2>
		<ul class="tsa-plain-list">
			<li>
				<?php
				/* translators: %s: version */
				printf( esc_html__( 'Plugin %s', 'technical-site-auditor' ), esc_html( WTSA_VERSION ) );
				?>
			</li>
			<li>
				<?php
				/* translators: %s: version */
				printf( esc_html__( 'Database schema %s', 'technical-site-auditor' ), esc_html( WTSA_DB_VERSION ) );
				?>
			</li>
			<li>
				<?php
				/* translators: 1: WordPress version, 2: PHP version */
				printf( esc_html__( 'WordPress %1$s, PHP %2$s', 'technical-site-auditor' ), esc_html( get_bloginfo( 'version' ) ), esc_html( PHP_VERSION ) );
				?>
			</li>
		</ul>
	</section>
</div>
