<?php
/**
 * Documentation - Auto-Fixes Tab.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Group fixers by category.
$fixer_categories = array(
	'security'    => array(
		'name'   => __( 'Security', 'technical-site-auditor' ),
		'icon'   => 'shield',
		'fixers' => array(),
	),
	'performance' => array(
		'name'   => __( 'Performance', 'technical-site-auditor' ),
		'icon'   => 'performance',
		'fixers' => array(),
	),
	'database'    => array(
		'name'   => __( 'Database', 'technical-site-auditor' ),
		'icon'   => 'database',
		'fixers' => array(),
	),
	'seo'         => array(
		'name'   => __( 'SEO & Content', 'technical-site-auditor' ),
		'icon'   => 'search',
		'fixers' => array(),
	),
	'woocommerce' => array(
		'name'   => __( 'WooCommerce', 'technical-site-auditor' ),
		'icon'   => 'cart',
		'fixers' => array(),
	),
	'other'       => array(
		'name'   => __( 'Other', 'technical-site-auditor' ),
		'icon'   => 'admin-generic',
		'fixers' => array(),
	),
);

// Categorize fixers by their actual get_action() slugs.
$security_slugs = array(
	'disable_xmlrpc',
	'disable_file_editing',
	'hide_versions',
	'hide_php_version_header',
	'delete_readme',
	'protect_debug_log',
	'block_user_enum',
	'block_author_enumeration',
	'disable_application_passwords',
	'fix_mixed_content',
	'add_security_headers',
	'add_hsts_header',
	'add_noopener',
	'enable_auto_updates',
	'block_install_php',
	'disable_directory_listing',
	'restrict_rest_api',
	'disable_rest_users',
	'remove_generator',
);

$performance_slugs = array(
	'disable_emoji',
	'disable_oembed',
	'disable_jquery_migrate',
	'remove_query_strings',
	'optimize_heartbeat',
	'lazy_load_iframes',
	'add_gzip_compression',
	'add_browser_caching',
	'defer_render_blocking_js',
	'add_font_display_swap',
	'add_preconnect_hints',
	'elementor_optimize',
	'divi_optimize',
	'optimize_global_styles',
	'disable_dashicons_frontend',
	'conditional_block_css',
	'disable_feed_links',
	'disable_rsd_link',
	'disable_wlw_manifest',
	'disable_shortlink',
);

$database_slugs = array(
	'optimize_autoload',
	'optimize_tables',
	'clean_revisions',
	'clean_expired_transients',
	'clean_trash',
	'clean_spam_comments',
	'convert_myisam_to_innodb',
	'clean_orphaned_meta',
	'clean_orphaned_cron',
	'clean_auto_drafts',
);

$seo_slugs = array(
	'add_html_lang',
	'fix_redirect_chain',
	'noindex_empty_taxonomy',
	'noindex_attachments',
	'noindex_empty_product_cat',
	'add_canonical',
	'update_redirect_link',
	'fix_mixed_content_db',
);

// Note: Fixers not matching categories above (e.g., disable_comments, disable_pingbacks,
// clean_dashboard_widgets, simplify_admin_bar, etc.) automatically fall into "Other".

$woocommerce_slugs = array(
	'hide_out_of_stock',
	'enable_low_stock_notify',
	'enable_reviews',
	'enable_ajax_cart',
	'disable_marketplace_suggestions',
	'disable_cart_fragments_guests',
	'conditional_wc_assets',
	'disable_password_meter',
	'disable_marketing_hub',
	'clean_wc_transients',
);

foreach ( $all_fixers as $slug => $fixer ) {
	$info = array(
		'slug'        => $slug,
		'name'        => $fixer->get_name(),
		'description' => $fixer->get_description(),
	);

	if ( in_array( $slug, $security_slugs, true ) ) {
		$fixer_categories['security']['fixers'][] = $info;
	} elseif ( in_array( $slug, $performance_slugs, true ) ) {
		$fixer_categories['performance']['fixers'][] = $info;
	} elseif ( in_array( $slug, $database_slugs, true ) ) {
		$fixer_categories['database']['fixers'][] = $info;
	} elseif ( in_array( $slug, $seo_slugs, true ) ) {
		$fixer_categories['seo']['fixers'][] = $info;
	} elseif ( in_array( $slug, $woocommerce_slugs, true ) ) {
		$fixer_categories['woocommerce']['fixers'][] = $info;
	} else {
		$fixer_categories['other']['fixers'][] = $info;
	}
}
?>

<?php if ( ! wtsa_is_premium() ) : ?>
<div class="tsa-premium-upsell" style="display: flex; align-items: flex-start; gap: 20px; background: linear-gradient(135deg, #f8f4e8 0%, #fdf9f0 100%); border: 1px solid #e5c76b; border-left: 4px solid #e09b1c; padding: 20px; margin-bottom: 25px; border-radius: 4px;">
	<div style="flex-shrink: 0;">
		<span class="dashicons dashicons-lock" style="font-size: 40px; width: 40px; height: 40px; color: #e09b1c;"></span>
	</div>
	<div>
		<h3 style="margin: 0 0 10px 0; color: #8b6914;"><?php esc_html_e( 'Auto-Fixes Require Premium', 'technical-site-auditor' ); ?></h3>
		<p style="margin: 0 0 15px 0; color: #5c4a12;"><?php esc_html_e( 'The free version identifies issues but cannot auto-fix them. Upgrade to Premium to apply one-click fixes for security, performance, and database optimizations.', 'technical-site-auditor' ); ?></p>
		<a href="https://pihlfelt.se/plugins/wp-technical-site-auditor/" target="_blank" rel="noopener" class="button button-primary">
			<?php esc_html_e( 'Upgrade to Premium', 'technical-site-auditor' ); ?>
		</a>
	</div>
</div>
<?php endif; ?>

<div class="tsa-card" style="margin-bottom: 20px;">
	<p>
		<?php
		printf(
			/* translators: %d: total number of fixers */
			esc_html__( 'WP Technical Site Auditor includes %d auto-fixes that can be applied with a single click. These fixes are safe and can be reverted if needed. Always create a backup before applying fixes to production sites.', 'technical-site-auditor' ),
			absint( $total_fixers )
		);
		?>
	</p>
	<?php if ( wtsa_is_premium() ) : ?>
	<p>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-fixes' ) ); ?>" class="button button-primary">
			<?php esc_html_e( 'Go to Fixes Page', 'technical-site-auditor' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-backups' ) ); ?>" class="button">
			<?php esc_html_e( 'Create Backup First', 'technical-site-auditor' ); ?>
		</a>
	</p>
	<?php endif; ?>
</div>

<?php foreach ( $fixer_categories as $category_slug => $category ) : ?>
	<?php if ( empty( $category['fixers'] ) ) : ?>
		<?php continue; ?>
	<?php endif; ?>

	<div class="tsa-fixer-category">
		<h3>
			<span class="dashicons dashicons-<?php echo esc_attr( $category['icon'] ); ?>"></span>
			<?php echo esc_html( $category['name'] ); ?>
			<span class="tsa-badge" style="background: #2271b1; color: #fff; padding: 2px 8px; border-radius: 10px; font-size: 12px; margin-left: 10px;"><?php echo esc_html( count( $category['fixers'] ) ); ?></span>
		</h3>

		<div class="tsa-fixer-list">
			<?php foreach ( $category['fixers'] as $fixer ) : ?>
				<div class="tsa-fixer-item">
					<h4><?php echo esc_html( $fixer['name'] ); ?></h4>
					<p><?php echo esc_html( $fixer['description'] ); ?></p>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
<?php endforeach; ?>
