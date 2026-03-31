<?php
/**
 * Plugin Uninstall
 *
 * Fired when the plugin is uninstalled (deleted).
 * Only deletes data if user has opted in via settings.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Check if user wants to delete data.
$settings = get_option( 'wtsa_settings', array() );

if ( empty( $settings['delete_data_on_uninstall'] ) ) {
	// User chose to keep data - exit without deleting anything.
	return;
}

// =========================================================================
// DELETE ALL PLUGIN DATA
// =========================================================================

global $wpdb;

// 1. Drop custom tables.
$tables = array(
	$wpdb->prefix . 'wtsa_scans',
	$wpdb->prefix . 'wtsa_issues',
	$wpdb->prefix . 'wtsa_backups',
	$wpdb->prefix . 'wtsa_full_backups',
	$wpdb->prefix . 'wtsa_applied_fixes',
	$wpdb->prefix . 'wtsa_redirects',
	$wpdb->prefix . 'wtsa_meta',
);

foreach ( $tables as $table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}

// 2. Delete all options.
$options = array(
	// Core options.
	'wtsa_version',
	'wtsa_db_version',
	'wtsa_settings',
	'wtsa_thresholds',
	'wtsa_active_checkers',
	'wtsa_modules',
	'wtsa_license',
	'wtsa_detected_plugins',
	'wtsa_schedule',
	'wtsa_dismiss_backup_warning',
	'wtsa_optimizations',

	// Cleanup / Bloat Removal optimization options.
	'wtsa_disable_emoji',
	'wtsa_disable_oembed',
	'wtsa_disable_rsd_link',
	'wtsa_disable_wlw_manifest',
	'wtsa_disable_shortlink',
	'wtsa_disable_feed_links',
	'wtsa_remove_generator',
	'wtsa_hide_welcome_panel',
	'wtsa_disable_comments',
	'wtsa_disable_comments_menu',
	'wtsa_clean_dashboard_widgets',
	'wtsa_disable_admin_footer',
	'wtsa_simplify_admin_bar',
	'wtsa_disable_update_nags',
	'wtsa_unregister_unused_widgets',

	// Performance optimization options.
	'wtsa_disable_jquery_migrate',
	'wtsa_remove_query_strings',
	'wtsa_optimize_heartbeat',
	'wtsa_disable_dashicons_frontend',
	'wtsa_lazy_load_iframes',
	'wtsa_optimize_global_styles',
	'wtsa_disable_heartbeat_frontend',
	'wtsa_add_browser_caching',
	'wtsa_add_gzip_compression',
	'wtsa_defer_render_blocking_js',
	'wtsa_conditional_block_css',
	'wtsa_elementor_optimize',
	'wtsa_divi_optimize',

	// Security optimization options.
	'wtsa_disable_xmlrpc',
	'wtsa_disable_file_editing',
	'wtsa_block_author_enumeration',
	'wtsa_disable_pingbacks',
	'wtsa_disable_application_passwords',
	'wtsa_security_headers_php',
	'wtsa_hide_php_version',
	'wtsa_restrict_rest_api',
	'wtsa_disable_rest_users',
	'wtsa_add_hsts_header',
	'wtsa_block_install_php',
	'wtsa_protect_debug_log',
	'wtsa_disable_directory_listing',
	'wtsa_delete_readme',
	'wtsa_enable_auto_updates',
	'wtsa_add_noopener',

	// Database optimization options.
	'wtsa_clean_transients',
	'wtsa_clean_revisions',
	'wtsa_clean_spam',
	'wtsa_clean_trash',
	'wtsa_optimize_tables',
	'wtsa_clean_orphaned_cron',
	'wtsa_clean_auto_drafts',
	'wtsa_limit_revisions',

	// Accessibility optimization options.
	'wtsa_add_html_lang',

	// WooCommerce optimization options.
	'wtsa_disable_cart_fragments',
	'wtsa_conditional_wc_assets',
	'wtsa_disable_password_meter',
	'wtsa_disable_wc_blocks',
	'wtsa_disable_marketing_hub',
	'wtsa_disable_marketplace_suggestions',

	// Legacy options (for backwards compatibility).
	'wtsa_xmlrpc_disabled',
	'wtsa_file_editing_disabled',
	'wtsa_versions_hidden',
	'wtsa_user_enum_blocked',
	'wtsa_heartbeat_optimized',
	'wtsa_jquery_migrate_disabled',
	'wtsa_scripts_deferred',
	'wtsa_font_display_swap',
	'wtsa_preconnect_added',
	'wtsa_elementor_optimized',
	'wtsa_divi_optimized',
	'wtsa_ensure_html_lang',
	'wtsa_emoji_disabled',
	'wtsa_oembed_disabled',
	'wtsa_auto_updates_enabled',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

// 3. Delete transients.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		'_transient_wtsa_%',
		'_transient_timeout_wtsa_%'
	)
);

// 4. Clear scheduled cron events.
$cron_hooks = array(
	'wtsa_cleanup_expired_backups',
	'wtsa_cleanup_logs',
	'wtsa_scheduled_scan',
);

foreach ( $cron_hooks as $hook ) {
	$timestamp = wp_next_scheduled( $hook );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, $hook );
	}
}

// 5. Delete log files (if any).
$upload_dir = wp_upload_dir();
$log_dir    = $upload_dir['basedir'] . '/tsa-logs';

if ( is_dir( $log_dir ) ) {
	// Delete all files in log directory.
	$files = glob( $log_dir . '/*' );
	if ( $files ) {
		foreach ( $files as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}
	// Remove directory.
	rmdir( $log_dir );
}

// 6. Delete backup files (if any).
$backup_dir = WP_CONTENT_DIR . '/tsa-backups';

if ( is_dir( $backup_dir ) ) {
	// Delete all files recursively.
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $backup_dir, RecursiveDirectoryIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ( $iterator as $file ) {
		if ( $file->isDir() ) {
			rmdir( $file->getPathname() );
		} else {
			wp_delete_file( $file->getPathname() );
		}
	}

	// Remove main directory.
	rmdir( $backup_dir );
}

// 7. Clear any object cache entries.
wp_cache_flush();
