<?php
/**
 * Issue Classifier.
 *
 * Classifies issues as site-wide or page-specific.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Issue_Classifier class.
 *
 * Determines if issues are site-wide or page-specific.
 */
class WTSA_Issue_Classifier {

	/**
	 * Site-wide issue types.
	 *
	 * These issues affect the entire site, not individual pages.
	 * They should only be shown once, not per-page.
	 *
	 * @var array
	 */
	private static $site_wide_issues = array(
		// Server issues.
		'php_version_outdated',
		'php_version_old',
		'php_version_eol',
		'php_version_exposed',
		'memory_limit_low',
		'max_execution_time_low',
		'max_execution_low',
		'upload_max_filesize_low',
		'post_max_size_low',
		'server_error',
		'opcache_disabled',
		'gzip_disabled',
		'http2_disabled',

		// WordPress core issues.
		'wordpress_outdated',
		'wordpress_update_available',
		'wordpress_version_exposed',
		'wp_debug_enabled',
		'wp_debug_display_enabled',
		'wp_cron_disabled',
		'wp_cron_on_request',
		'wp_cron_page_load',
		'heartbeat_default',
		'heartbeat_not_optimized',

		// Database issues.
		'myisam_tables',
		'tables_need_optimization',
		'tables_fragmented',
		'fragmented_tables',
		'autoload_too_large',
		'autoload_size_high',
		'large_autoload',
		'excessive_transients',
		'expired_transients',
		'excessive_revisions',
		'spam_comments',
		'excessive_spam',
		'trash_comments',
		'excessive_trash',
		'orphaned_postmeta',
		'orphaned_usermeta',
		'orphaned_termmeta',

		// Security issues (site-wide).
		'xmlrpc_enabled',
		'file_editing_enabled',
		'user_enumeration_enabled',
		'rest_api_user_enum',
		'debug_log_exposed',
		'debug_log_public',
		'readme_exposed',
		'readme_exists',
		'license_txt_exposed',
		'directory_listing_enabled',
		'directory_listing',
		'ssl_not_enforced',
		'ssl_error',
		'mixed_content_site',
		'mixed_content',
		'login_no_rate_limit',
		'author_enumeration',
		'application_passwords',
		'database_prefix_default',
		'admin_user_exists',
		'pingback_enabled',
		'install_php_accessible',
		'wp_json_exposed',

		// Security headers (site-wide).
		'hsts_missing',
		'no_hsts_header',
		'missing_hsts',
		'x_content_type_missing',
		'missing_x_content_type',
		'no_x_content_type_header',
		'x_frame_options_missing',
		'missing_x_frame_options',
		'no_x_frame_options_header',
		'clickjacking_vulnerable',
		'referrer_policy_missing',
		'missing_referrer_policy',
		'permissions_policy_missing',
		'missing_permissions_policy',
		'content_security_policy_missing',
		'missing_security_headers',
		'security_headers_missing',

		// SSL/HTTPS.
		'ssl_expiring_soon',
		'ssl_expiring',
		'ssl_certificate_expiring',
		'ssl_expired',
		'ssl_certificate_invalid',
		'https_redirect_missing',

		// Robots.txt issues.
		'robots_txt_missing',
		'robots_txt_blocks_important',
		'robots_txt_errors',

		// Sitemap issues.
		'sitemap_missing',
		'sitemap_not_in_robots',
		'sitemap_errors',

		// Performance (site-wide).
		'no_gzip',
		'gzip_not_enabled',
		'compression_missing',
		'no_compression',
		'no_browser_caching',
		'leverage_browser_caching',
		'missing_cache_headers',
		'no_expires_headers',
		'no_object_cache',
		'object_cache_missing',
		'too_many_plugins',
		'inactive_plugins',
		'duplicate_plugins',
		'duplicate_functionality',
		'jquery_migrate_loaded',
		'cron_overloaded',
		'missing_preconnect',
		'no_preconnect',
		'font_preconnect_missing',
		'preconnect_hints_missing',
		'emoji_scripts_loaded',
		'oembed_enabled',
		'query_strings_on_static',
		'iframe_not_lazy',
		'dashicons_frontend',
		'block_editor_css_frontend',
		'rsd_link_enabled',
		'wlw_manifest_enabled',
		'shortlink_enabled',
		'feed_links_enabled',
		'global_styles_inline',
		'revisions_unlimited',
		'autosave_frequent',

		// System health issues.
		'email_not_working',
		'no_smtp_configured',
		'loopback_failed',
		'rest_api_disabled',
		'php_modules_missing',
		'utf8mb4_not_supported',
		'no_default_theme',
		'wporg_not_reachable',
		'core_files_modified',
		'cron_overdue',
		'auto_updates_disabled',

		// Theme-level meta issues (site-wide).
		// These are set by the theme and affect all pages equally.
		'missing_viewport',
		'missing_favicon',
		'missing_og_tags',
		'missing_twitter_card',
		'missing_language',
		'missing_canonical',

		// Asset/render-blocking issues (site-wide).
		// These are typically caused by global theme/plugin scripts.
		'render_blocking_js',
		'render_blocking_css',
		'too_many_css_files',
		'too_many_js_files',
		'large_inline_css',
		'font_display_missing',

		// Elementor issues (site-wide).
		'elementor_assets_not_optimized',
		'elementor_asset_loading',
		'elementor_not_optimized',
		'elementor_fa_global',
		'elementor_font_awesome_global',
		'elementor_google_fonts_global',

		// Divi issues (site-wide).
		'divi_not_optimized',
		'divi_static_css_disabled',
		'divi_critical_css_disabled',
		'pagebuilder_not_used',
		'high_dom_complexity',

		// Redirect issues (site-wide).
		'redirect_loop',
		'redirect_chain',
		'redirect_to_404',
		'should_be_301',

		// 404 page issues (site-wide).
		'404_returns_200',
		'404_no_navigation',
		'404_no_search',

		// WooCommerce issues (site-wide).
		'product_no_category',
		'product_no_image',
		'product_no_sku',
		'variation_no_price',
		'missing_product_schema',

		// Theme/Plugin issues (site-wide).
		'theme_outdated',
		'plugins_outdated',
		'theme_not_found',
		'child_theme_missing',

		// Email issues.
		'email_not_configured',
		'admin_email_invalid',

		// REST API.
		'rest_api_exposed',
		'users_rest_exposed',

		// Login/Registration.
		'anyone_can_register',
		'weak_password_policy',

		// Multisite.
		'multisite_issues',
	);

	/**
	 * Check if an issue type is site-wide.
	 *
	 * @param string $issue_type Issue type slug.
	 * @return bool
	 */
	public static function is_site_wide( $issue_type ) {
		return in_array( $issue_type, self::$site_wide_issues, true );
	}

	/**
	 * Get all site-wide issue types.
	 *
	 * @return array
	 */
	public static function get_site_wide_types() {
		return self::$site_wide_issues;
	}

	/**
	 * Filter issues into site-wide and page-specific.
	 *
	 * @param array $issues List of issues.
	 * @return array {
	 *     @type array $site_wide      Site-wide issues (deduplicated).
	 *     @type array $page_specific  Page-specific issues.
	 * }
	 */
	public static function classify( $issues ) {
		$site_wide     = array();
		$page_specific = array();
		$seen_types    = array();

		foreach ( $issues as $issue ) {
			$type = isset( $issue['issue_type'] ) ? $issue['issue_type'] : '';

			if ( self::is_site_wide( $type ) ) {
				// Only keep first occurrence of each site-wide issue type.
				if ( ! isset( $seen_types[ $type ] ) ) {
					$site_wide[]         = $issue;
					$seen_types[ $type ] = true;
				}
			} else {
				$page_specific[] = $issue;
			}
		}

		return array(
			'site_wide'     => $site_wide,
			'page_specific' => $page_specific,
		);
	}

	/**
	 * Add site-wide type to issues array.
	 *
	 * Adds an 'is_site_wide' key to each issue.
	 *
	 * @param array $issues List of issues.
	 * @return array
	 */
	public static function add_classification( $issues ) {
		foreach ( $issues as &$issue ) {
			$type = isset( $issue['issue_type'] ) ? $issue['issue_type'] : '';
			$issue['is_site_wide'] = self::is_site_wide( $type );
		}

		return $issues;
	}

	/**
	 * Get checkers that typically produce site-wide issues.
	 *
	 * @return array
	 */
	public static function get_site_wide_checkers() {
		return array(
			'database',
			'server',
			'security',
			'performance',
			'redirects',
			'pagebuilders',
			'woocommerce',
			'404_page',
			'system_health',
		);
	}
}
