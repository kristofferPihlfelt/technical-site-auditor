<?php
/**
 * Documentation - Modules Tab.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_premium = wtsa_is_premium();
?>

<?php if ( ! $is_premium ) : ?>
<div class="tsa-premium-upsell" style="display: flex; align-items: flex-start; gap: 20px; background: linear-gradient(135deg, #f8f4e8 0%, #fdf9f0 100%); border: 1px solid #e5c76b; border-left: 4px solid #e09b1c; padding: 20px; margin-bottom: 25px; border-radius: 4px;">
	<div style="flex-shrink: 0;">
		<span class="dashicons dashicons-lock" style="font-size: 40px; width: 40px; height: 40px; color: #e09b1c;"></span>
	</div>
	<div>
		<h3 style="margin: 0 0 10px 0; color: #8b6914;"><?php esc_html_e( 'Modules Require Premium', 'technical-site-auditor' ); ?></h3>
		<p style="margin: 0 0 15px 0; color: #5c4a12;"><?php esc_html_e( 'Modules are premium features that extend the plugin with Redirect Manager, Meta Manager, and Breadcrumbs. Upgrade to Premium to enable these powerful tools.', 'technical-site-auditor' ); ?></p>
		<a href="https://pihlfelt.se/plugins/wp-technical-site-auditor/" target="_blank" rel="noopener" class="button button-primary">
			<?php esc_html_e( 'Upgrade to Premium', 'technical-site-auditor' ); ?>
		</a>
	</div>
</div>
<?php endif; ?>

<div class="tsa-card" style="margin-bottom: 20px;">
	<p>
		<?php esc_html_e( 'Modules are optional premium features that extend WP Technical Site Auditor with additional functionality. Enable modules from Settings > Modules.', 'technical-site-auditor' ); ?>
	</p>
	<?php if ( $is_premium ) : ?>
		<p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-settings&tab=modules' ) ); ?>" class="button button-primary">
				<?php esc_html_e( 'Manage Modules', 'technical-site-auditor' ); ?>
			</a>
		</p>
	<?php endif; ?>
</div>

<div class="tsa-docs-grid">

	<!-- Redirect Manager -->
	<div class="tsa-docs-card" id="module-redirects">
		<h3>
			<span class="dashicons dashicons-randomize"></span>
			<?php esc_html_e( 'Redirect Manager', 'technical-site-auditor' ); ?>
		</h3>
		<p><?php esc_html_e( 'Create and manage 301/302/307 redirects directly in WordPress.', 'technical-site-auditor' ); ?></p>

		<h4><?php esc_html_e( 'Features', 'technical-site-auditor' ); ?></h4>
		<ul style="list-style: disc; padding-left: 20px;">
			<li><?php esc_html_e( '301 (Permanent), 302 (Temporary), 307 redirects', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Exact match, prefix match, or regex patterns', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Hit tracking - see how often each redirect is used', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Import/Export via CSV', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Test tool to verify redirects work', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Loop detection prevents infinite redirect chains', 'technical-site-auditor' ); ?></li>
		</ul>

		<h4><?php esc_html_e( 'How to Use', 'technical-site-auditor' ); ?></h4>
		<ol style="padding-left: 20px;">
			<li><?php esc_html_e( 'Enable the module in Settings > Modules', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Go to Site Auditor > Redirects', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Click "Add New" to create a redirect', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Enter source URL (from) and target URL (to)', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Choose redirect type and match type', 'technical-site-auditor' ); ?></li>
		</ol>

		<h4><?php esc_html_e( 'Conflicts', 'technical-site-auditor' ); ?></h4>
		<p class="description">
			<?php esc_html_e( 'Cannot be used with: Redirection, Safe Redirect Manager, 301 Redirects', 'technical-site-auditor' ); ?>
		</p>
	</div>

	<!-- Meta Manager -->
	<div class="tsa-docs-card" id="module-meta">
		<h3>
			<span class="dashicons dashicons-edit-page"></span>
			<?php esc_html_e( 'Meta Manager', 'technical-site-auditor' ); ?>
		</h3>
		<p><?php esc_html_e( 'Manage SEO meta tags without a full SEO plugin.', 'technical-site-auditor' ); ?></p>

		<h4><?php esc_html_e( 'Features', 'technical-site-auditor' ); ?></h4>
		<ul style="list-style: disc; padding-left: 20px;">
			<li><?php esc_html_e( 'Custom title tags per page/post', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Meta descriptions', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Open Graph (Facebook) meta tags', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Twitter Card meta tags', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Robots meta (noindex, nofollow)', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Canonical URL override', 'technical-site-auditor' ); ?></li>
		</ul>

		<h4><?php esc_html_e( 'How to Use', 'technical-site-auditor' ); ?></h4>
		<ol style="padding-left: 20px;">
			<li><?php esc_html_e( 'Enable the module in Settings > Modules', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Edit any post or page', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Find the "SEO Meta" meta box below the editor', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Fill in the desired meta tags', 'technical-site-auditor' ); ?></li>
		</ol>

		<h4><?php esc_html_e( 'Conflicts', 'technical-site-auditor' ); ?></h4>
		<p class="description">
			<?php esc_html_e( 'Cannot be used with: Yoast SEO, Rank Math, All in One SEO, SEOPress', 'technical-site-auditor' ); ?>
		</p>
	</div>

	<!-- Breadcrumbs -->
	<div class="tsa-docs-card" id="module-breadcrumbs">
		<h3>
			<span class="dashicons dashicons-arrow-right-alt"></span>
			<?php esc_html_e( 'Breadcrumbs', 'technical-site-auditor' ); ?>
		</h3>
		<p><?php esc_html_e( 'Add breadcrumb navigation with Schema.org markup for better SEO.', 'technical-site-auditor' ); ?></p>

		<h4><?php esc_html_e( 'Features', 'technical-site-auditor' ); ?></h4>
		<ul style="list-style: disc; padding-left: 20px;">
			<li><?php esc_html_e( 'Automatic hierarchy detection', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Schema.org BreadcrumbList JSON-LD markup', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'WooCommerce support (Shop > Category > Product)', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Shortcode, Gutenberg block, and PHP function', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Customizable separator', 'technical-site-auditor' ); ?></li>
		</ul>

		<h4><?php esc_html_e( 'How to Use', 'technical-site-auditor' ); ?></h4>

		<p><strong><?php esc_html_e( 'Option 1: Shortcode', 'technical-site-auditor' ); ?></strong></p>
		<pre style="background: #f0f0f1; padding: 10px; overflow-x: auto;">[wtsa_breadcrumbs separator=" &raquo; "]</pre>

		<p><strong><?php esc_html_e( 'Option 2: Gutenberg Block', 'technical-site-auditor' ); ?></strong></p>
		<p class="description"><?php esc_html_e( 'Search for "WTSA Breadcrumbs" in the block inserter.', 'technical-site-auditor' ); ?></p>

		<p><strong><?php esc_html_e( 'Option 3: PHP in Theme', 'technical-site-auditor' ); ?></strong></p>
		<pre style="background: #f0f0f1; padding: 10px; overflow-x: auto; font-size: 12px;">&lt;?php
$breadcrumbs = WTSA_Core::instance()->get_module('breadcrumbs');
if ( $breadcrumbs && $breadcrumbs->is_enabled() ) {
    echo $breadcrumbs->render();
}
?&gt;</pre>

		<h4><?php esc_html_e( 'Supported Page Types', 'technical-site-auditor' ); ?></h4>
		<ul style="list-style: disc; padding-left: 20px;">
			<li><?php esc_html_e( 'Posts with categories', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Pages with parent hierarchy', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'WooCommerce products and categories', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Category, tag, and custom taxonomy archives', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Date archives (year, month, day)', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Author archives', 'technical-site-auditor' ); ?></li>
			<li><?php esc_html_e( 'Search results', 'technical-site-auditor' ); ?></li>
		</ul>
	</div>

</div>
