<?php
/**
 * Help → Support (with system information).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="tsa-grid">
	<section class="tsa-card">
		<h2><?php esc_html_e( 'Get help', 'technical-site-auditor' ); ?></h2>
		<?php  ?>
		<?php  ?>
		<p><?php esc_html_e( 'Ask in the WordPress.org support forum. Include the system information below.', 'technical-site-auditor' ); ?></p>
		<p><a class="button button-primary" href="https://wordpress.org/support/plugin/technical-site-auditor/" target="_blank" rel="noopener"><?php esc_html_e( 'Support forum', 'technical-site-auditor' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'technical-site-auditor' ); ?></span></a></p>
		<?php  ?>
	</section>

	<section class="tsa-card">
		<h2><?php esc_html_e( 'Documentation', 'technical-site-auditor' ); ?></h2>
		<?php  ?>
		<?php  ?>
		<?php
		// The free build links its own reference tabs: the external articles
		// also describe the Pro version (wp.org guideline 11: the upgrade
		// page is the one place that does).
		?>
		<ul class="tsa-plain-list">
			<li><a href="<?php echo esc_url( wtsa_admin_url( 'help', array( 'tab' => 'start' ) ) ); ?>"><?php esc_html_e( 'Getting started', 'technical-site-auditor' ); ?></a></li>
			<li><a href="<?php echo esc_url( wtsa_admin_url( 'help', array( 'tab' => 'checks' ) ) ); ?>"><?php esc_html_e( 'Check reference: every check, why it matters and how to fix it', 'technical-site-auditor' ); ?></a></li>
			<li><a href="<?php echo esc_url( wtsa_admin_url( 'help', array( 'tab' => 'fixes' ) ) ); ?>"><?php esc_html_e( 'Fix reference: what each one-click fix changes and how undo works', 'technical-site-auditor' ); ?></a></li>
			<li><a href="<?php echo esc_url( wtsa_admin_url( 'help', array( 'tab' => 'integrations' ) ) ); ?>"><?php esc_html_e( 'Integrations', 'technical-site-auditor' ); ?></a></li>
		</ul>
		<?php  ?>
	</section>

	<section class="tsa-card">
		<h2><?php esc_html_e( 'Frequently asked', 'technical-site-auditor' ); ?></h2>
		<details>
			<summary><?php esc_html_e( 'Does a scan change my site?', 'technical-site-auditor' ); ?></summary>
			<p><?php esc_html_e( 'No. A scan only reads your pages and settings. Changes happen only when you apply a fix, and each fix can be undone under Fixes → Applied & history.', 'technical-site-auditor' ); ?></p>
		</details>
		<details>
			<summary><?php esc_html_e( 'Will this slow down my site?', 'technical-site-auditor' ); ?></summary>
			<p><?php esc_html_e( 'Scanning runs only when you start it (or on a schedule you set). For visitors the plugin loads nothing except the small hooks of fixes you switched on.', 'technical-site-auditor' ); ?></p>
		</details>
		<details>
			<summary><?php esc_html_e( 'Does it work with my SEO plugin?', 'technical-site-auditor' ); ?></summary>
			<p><?php esc_html_e( 'Yes. Yoast SEO, Rank Math, All in One SEO, SEOPress and The SEO Framework are recognised and their data is used where available.', 'technical-site-auditor' ); ?></p>
		</details>
		<details>
			<summary><?php esc_html_e( 'Why does an issue I fixed still show?', 'technical-site-auditor' ); ?></summary>
			<p><?php esc_html_e( 'Results are from the last scan. Use "Re-check this URL" on the issue, or run a new scan. Clear page caches first, or the old page may be served.', 'technical-site-auditor' ); ?></p>
		</details>
	</section>

	<section class="tsa-card">
		<h2><?php esc_html_e( 'Contact', 'technical-site-auditor' ); ?></h2>
		<p><?php esc_html_e( 'Questions, feedback and feature requests are welcome.', 'technical-site-auditor' ); ?></p>
		<ul class="tsa-plain-list">
			<li><a href="mailto:support@pihlfelt.se">support@pihlfelt.se</a></li>
			<?php  ?>
			<?php  ?>
			<li><a href="https://wordpress.org/support/plugin/technical-site-auditor/" target="_blank" rel="noopener"><?php esc_html_e( 'Support forum', 'technical-site-auditor' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'technical-site-auditor' ); ?></span></a></li>
			<?php  ?>
			<li><a href="https://wordpress.org/plugins/technical-site-auditor/#developers" target="_blank" rel="noopener"><?php esc_html_e( 'Changelog', 'technical-site-auditor' ); ?></a></li>
		</ul>
	</section>
</div>

<section class="tsa-card">
	<h2><label for="wtsa-system-info"><?php esc_html_e( 'System information', 'technical-site-auditor' ); ?></label></h2>
	<p class="tsa-muted"><?php esc_html_e( 'Include this when you contact support. It contains no passwords or keys.', 'technical-site-auditor' ); ?></p>
	<?php
	$tsa_lines   = array();
	$tsa_lines[] = '=== Technical Site Auditor ===';
	$tsa_lines[] = 'Plugin Version: ' . WTSA_VERSION;
	$tsa_lines[] = 'DB Version: ' . WTSA_DB_VERSION;
	
	$tsa_lines[] = 'Build: free';
	$tsa_lines[] = '';
	$tsa_lines[] = '=== WordPress ===';
	$tsa_lines[] = 'WordPress Version: ' . get_bloginfo( 'version' );
	$tsa_lines[] = 'Multisite: ' . ( is_multisite() ? 'Yes' : 'No' );
	$tsa_lines[] = 'Site URL: ' . get_site_url();
	$tsa_lines[] = 'Home URL: ' . get_home_url();
	$tsa_lines[] = '';
	$tsa_lines[] = '=== Server ===';
	$tsa_lines[] = 'PHP Version: ' . PHP_VERSION;
	$tsa_lines[] = 'MySQL Version: ' . $GLOBALS['wpdb']->db_version();
	$tsa_lines[] = 'Server Software: ' . ( isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'Unknown' );
	$tsa_lines[] = 'Memory Limit: ' . ini_get( 'memory_limit' );
	$tsa_lines[] = 'Max Execution Time: ' . ini_get( 'max_execution_time' ) . 's';
	$tsa_lines[] = '';
	$tsa_theme   = wp_get_theme();
	$tsa_lines[] = '=== Active Theme ===';
	$tsa_lines[] = 'Theme: ' . $tsa_theme->get( 'Name' ) . ' v' . $tsa_theme->get( 'Version' );
	if ( $tsa_theme->parent() ) {
		$tsa_lines[] = 'Parent Theme: ' . $tsa_theme->parent()->get( 'Name' );
	}
	$tsa_lines[] = '';
	$tsa_lines[] = '=== Detected Integrations ===';
	$tsa_int     = WTSA_Core::instance()->get_integrations();
	if ( $tsa_int ) {
		foreach ( $tsa_int->get_active_integrations() as $tsa_key => $tsa_value ) {
			if ( ! empty( $tsa_value ) ) {
				$tsa_lines[] = $tsa_key . ': ' . ( true === $tsa_value ? 'Yes' : $tsa_value );
			}
		}
	}
	?>
	<textarea id="wtsa-system-info" class="tsa-system-info large-text code" rows="12" readonly><?php echo esc_textarea( implode( "\n", $tsa_lines ) ); ?></textarea>
	<p><button type="button" class="button tsa-js-copy" data-target="wtsa-system-info"><?php esc_html_e( 'Copy to clipboard', 'technical-site-auditor' ); ?></button></p>
</section>
