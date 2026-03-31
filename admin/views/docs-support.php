<?php
/**
 * Documentation - Support Tab.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_premium = wtsa_is_premium();
?>

<div class="tsa-docs-grid">
	<!-- Support Ticket -->
	<div class="tsa-support-card">
		<h3>
			<span class="dashicons dashicons-tickets-alt"></span>
			<?php esc_html_e( 'Support Tickets', 'technical-site-auditor' ); ?>
			<?php if ( $is_premium ) : ?>
				<span class="tsa-premium-badge"><?php esc_html_e( 'Priority', 'technical-site-auditor' ); ?></span>
			<?php endif; ?>
		</h3>
		<?php if ( $is_premium ) : ?>
			<p><?php esc_html_e( 'As a premium user, you have access to priority support. Submit a ticket and get a response within 24 hours.', 'technical-site-auditor' ); ?></p>
			<p>
				<a href="https://pihlfelt.se/support/" target="_blank" class="button button-primary">
					<?php esc_html_e( 'Open Support Ticket', 'technical-site-auditor' ); ?>
				</a>
			</p>
		<?php else : ?>
			<p><?php esc_html_e( 'Free users can get community support through our WordPress.org forum. Premium users get priority ticket support.', 'technical-site-auditor' ); ?></p>
			<p>
				<a href="https://wordpress.org/support/plugin/technical-site-auditor/" target="_blank" class="button" style="margin-right: 10px;">
					<?php esc_html_e( 'Community Forum', 'technical-site-auditor' ); ?>
				</a>
				<a href="https://pihlfelt.se/plugins/wp-technical-site-auditor" target="_blank" class="button button-primary">
					<?php esc_html_e( 'Upgrade for Priority Support', 'technical-site-auditor' ); ?>
				</a>
			</p>
		<?php endif; ?>
	</div>

	<!-- Documentation -->
	<div class="tsa-support-card">
		<h3>
			<span class="dashicons dashicons-book"></span>
			<?php esc_html_e( 'Documentation', 'technical-site-auditor' ); ?>
		</h3>
		<p><?php esc_html_e( 'Read our comprehensive documentation to learn how to get the most out of Technical Site Auditor.', 'technical-site-auditor' ); ?></p>
		<ul>
			<li><a href="https://pihlfelt.se/dokumentation/wp-technical-site-auditor/getting-started/" target="_blank"><?php esc_html_e( 'Getting Started Guide', 'technical-site-auditor' ); ?></a></li>
			<li><a href="https://pihlfelt.se/dokumentation/wp-technical-site-auditor/running-scans/" target="_blank"><?php esc_html_e( 'Running Your First Scan', 'technical-site-auditor' ); ?></a></li>
			<li><a href="https://pihlfelt.se/dokumentation/wp-technical-site-auditor/understanding-issues/" target="_blank"><?php esc_html_e( 'Understanding Issues', 'technical-site-auditor' ); ?></a></li>
			<li><a href="https://pihlfelt.se/dokumentation/wp-technical-site-auditor/using-auto-fixes/" target="_blank"><?php esc_html_e( 'Using Auto-Fixes', 'technical-site-auditor' ); ?></a></li>
			<li><a href="https://pihlfelt.se/dokumentation/wp-technical-site-auditor/backup-restore/" target="_blank"><?php esc_html_e( 'Backup & Restore', 'technical-site-auditor' ); ?></a></li>
		</ul>
		<p>
			<a href="https://pihlfelt.se/dokumentation/wp-technical-site-auditor/" target="_blank"><?php esc_html_e( 'View all documentation', 'technical-site-auditor' ); ?> &rarr;</a>
		</p>
	</div>

	<!-- FAQ -->
	<div class="tsa-support-card">
		<h3>
			<span class="dashicons dashicons-editor-help"></span>
			<?php esc_html_e( 'Frequently Asked Questions', 'technical-site-auditor' ); ?>
		</h3>
		<details style="margin-bottom: 10px;">
			<summary style="cursor: pointer; font-weight: 500;"><?php esc_html_e( 'Is it safe to apply auto-fixes?', 'technical-site-auditor' ); ?></summary>
			<p style="margin-top: 10px; padding-left: 15px;"><?php esc_html_e( 'Yes, all auto-fixes are designed to be safe. However, we always recommend creating a backup before applying fixes, especially on production sites.', 'technical-site-auditor' ); ?></p>
		</details>
		<details style="margin-bottom: 10px;">
			<summary style="cursor: pointer; font-weight: 500;"><?php esc_html_e( 'How often should I run a scan?', 'technical-site-auditor' ); ?></summary>
			<p style="margin-top: 10px; padding-left: 15px;"><?php esc_html_e( 'We recommend running a scan weekly or after making significant changes to your site. Premium users can schedule automatic scans.', 'technical-site-auditor' ); ?></p>
		</details>
		<details style="margin-bottom: 10px;">
			<summary style="cursor: pointer; font-weight: 500;"><?php esc_html_e( 'Will this slow down my site?', 'technical-site-auditor' ); ?></summary>
			<p style="margin-top: 10px; padding-left: 15px;"><?php esc_html_e( 'No, the plugin only runs when you perform a scan or apply fixes. It does not add any overhead to your front-end.', 'technical-site-auditor' ); ?></p>
		</details>
		<details style="margin-bottom: 10px;">
			<summary style="cursor: pointer; font-weight: 500;"><?php esc_html_e( 'Does it work with my SEO plugin?', 'technical-site-auditor' ); ?></summary>
			<p style="margin-top: 10px; padding-left: 15px;"><?php esc_html_e( 'Yes! We integrate with Yoast SEO, Rank Math, AIOSEO, SEOPress, and The SEO Framework. The plugin will use data from your SEO plugin when available.', 'technical-site-auditor' ); ?></p>
		</details>
		<p style="margin-top: 15px;">
			<a href="https://pihlfelt.se/dokumentation/wp-technical-site-auditor/" target="_blank"><?php esc_html_e( 'View more FAQ', 'technical-site-auditor' ); ?> &rarr;</a>
		</p>
	</div>

	<!-- Contact -->
	<div class="tsa-support-card">
		<h3>
			<span class="dashicons dashicons-email-alt"></span>
			<?php esc_html_e( 'Contact Us', 'technical-site-auditor' ); ?>
		</h3>
		<p><?php esc_html_e( 'Have questions, feedback, or feature requests? We would love to hear from you!', 'technical-site-auditor' ); ?></p>
		<ul>
			<li>
				<strong><?php esc_html_e( 'Email:', 'technical-site-auditor' ); ?></strong>
				<a href="mailto:support@pihlfelt.se">support@pihlfelt.se</a>
			</li>
			<li>
				<strong><?php esc_html_e( 'Website:', 'technical-site-auditor' ); ?></strong>
				<a href="https://pihlfelt.se/plugins" target="_blank">pihlfelt.se/plugins</a>
			</li>
		</ul>
	</div>

	<!-- Feature Request -->
	<div class="tsa-support-card">
		<h3>
			<span class="dashicons dashicons-lightbulb"></span>
			<?php esc_html_e( 'Feature Requests', 'technical-site-auditor' ); ?>
		</h3>
		<p><?php esc_html_e( 'Have an idea for a new feature or check? We are always looking to improve the plugin based on user feedback.', 'technical-site-auditor' ); ?></p>
		<p>
			<a href="https://pihlfelt.se/feature-request/" target="_blank" class="button">
				<?php esc_html_e( 'Submit Feature Request', 'technical-site-auditor' ); ?>
			</a>
		</p>
	</div>

	<!-- Changelog -->
	<div class="tsa-support-card">
		<h3>
			<span class="dashicons dashicons-backup"></span>
			<?php esc_html_e( 'Changelog', 'technical-site-auditor' ); ?>
		</h3>
		<p><?php esc_html_e( 'Stay up to date with the latest improvements and bug fixes.', 'technical-site-auditor' ); ?></p>

		<div style="max-height: 200px; overflow-y: auto; padding-right: 10px;">
			<h4 style="margin-bottom: 5px;">v<?php echo esc_html( WTSA_VERSION ); ?> <small style="color: #666;">(<?php esc_html_e( 'Current', 'technical-site-auditor' ); ?>)</small></h4>
			<ul style="margin-top: 0; margin-left: 20px;">
				<li><?php esc_html_e( 'Added comprehensive backup system with chunked processing', 'technical-site-auditor' ); ?></li>
				<li><?php esc_html_e( 'Added Documentation & Support page', 'technical-site-auditor' ); ?></li>
				<li><?php esc_html_e( 'Expanded WooCommerce checker with 50+ checks', 'technical-site-auditor' ); ?></li>
				<li><?php esc_html_e( 'Added support for 50+ plugin integrations', 'technical-site-auditor' ); ?></li>
			</ul>

			<h4 style="margin-bottom: 5px;">v1.0.7</h4>
			<ul style="margin-top: 0; margin-left: 20px;">
				<li><?php esc_html_e( 'Added auto-fix system with 70+ fixers', 'technical-site-auditor' ); ?></li>
				<li><?php esc_html_e( 'Improved scan performance', 'technical-site-auditor' ); ?></li>
				<li><?php esc_html_e( 'Bug fixes and improvements', 'technical-site-auditor' ); ?></li>
			</ul>

			<h4 style="margin-bottom: 5px;">v1.0.0</h4>
			<ul style="margin-top: 0; margin-left: 20px;">
				<li><?php esc_html_e( 'Initial release', 'technical-site-auditor' ); ?></li>
			</ul>
		</div>
	</div>
</div>

<!-- System Info (Collapsible) -->
<div class="tsa-support-card" style="margin-top: 20px;">
	<h3>
		<span class="dashicons dashicons-info"></span>
		<?php esc_html_e( 'System Information', 'technical-site-auditor' ); ?>
	</h3>
	<p><?php esc_html_e( 'Include this information when contacting support:', 'technical-site-auditor' ); ?></p>

	<textarea readonly style="width: 100%; height: 200px; font-family: monospace; font-size: 12px;">
<?php
echo "=== Technical Site Auditor ===\n";
echo 'Plugin Version: ' . esc_html( WTSA_VERSION ) . "\n";
echo 'DB Version: ' . esc_html( WTSA_DB_VERSION ) . "\n";
echo 'License: ' . esc_html( wtsa_is_premium() ? 'Premium' : 'Free' ) . "\n\n";

echo "=== WordPress ===\n";
echo 'WordPress Version: ' . esc_html( get_bloginfo( 'version' ) ) . "\n";
echo 'Multisite: ' . esc_html( is_multisite() ? 'Yes' : 'No' ) . "\n";
echo 'Site URL: ' . esc_html( get_site_url() ) . "\n";
echo 'Home URL: ' . esc_html( get_home_url() ) . "\n\n";

echo "=== Server ===\n";
echo 'PHP Version: ' . esc_html( PHP_VERSION ) . "\n";
echo 'MySQL Version: ' . esc_html( $GLOBALS['wpdb']->db_version() ) . "\n";
echo 'Server Software: ' . esc_html( isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'Unknown' ) . "\n";
echo 'Memory Limit: ' . esc_html( ini_get( 'memory_limit' ) ) . "\n";
echo 'Max Execution Time: ' . esc_html( ini_get( 'max_execution_time' ) ) . "s\n\n";

echo "=== Active Theme ===\n";
$theme = wp_get_theme();
echo 'Theme: ' . esc_html( $theme->get( 'Name' ) ) . ' v' . esc_html( $theme->get( 'Version' ) ) . "\n";
if ( $theme->parent() ) {
	echo 'Parent Theme: ' . esc_html( $theme->parent()->get( 'Name' ) ) . "\n";
}
echo "\n";

echo "=== Detected Integrations ===\n";
$integrations = WTSA_Core::instance()->get_integrations();
if ( $integrations ) {
	$detected = $integrations->get_active_integrations();
	foreach ( $detected as $key => $value ) {
		if ( ! empty( $value ) ) {
			if ( true === $value ) {
				echo esc_html( ucfirst( $key ) ) . ": Yes\n";
			} else {
				echo esc_html( ucfirst( $key ) ) . ': ' . esc_html( $value ) . "\n";
			}
		}
	}
}
?>
	</textarea>

	<p style="margin-top: 10px;">
		<button type="button" class="button" onclick="this.previousElementSibling.previousElementSibling.select(); document.execCommand('copy'); this.textContent = '<?php echo esc_js( __( 'Copied!', 'technical-site-auditor' ) ); ?>'; setTimeout(() => this.textContent = '<?php echo esc_js( __( 'Copy to Clipboard', 'technical-site-auditor' ) ); ?>', 2000);">
			<?php esc_html_e( 'Copy to Clipboard', 'technical-site-auditor' ); ?>
		</button>
	</p>
</div>
