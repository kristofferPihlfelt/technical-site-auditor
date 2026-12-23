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

// 0. Remove every .htaccess section this plugin wrote - in the WordPress root
// and in every sub-directory recorded in wtsa_htaccess_sections, so it must run
// BEFORE the options below are deleted. Sections edited since the plugin wrote
// them are left in place (the manager refuses to delete someone else's edit).
// Only on a full data removal: with "keep data" the fix options stay, and
// removing the rules underneath them would make those options lie.
$wtsa_htaccess_manager_file = __DIR__ . '/includes/class-htaccess-manager.php';

if ( file_exists( $wtsa_htaccess_manager_file ) ) {
	require_once $wtsa_htaccess_manager_file;

	if ( class_exists( 'WTSA_Htaccess_Manager' ) ) {
		try {
			WTSA_Htaccess_Manager::instance()->remove_all_wtsa_rules();
		} catch ( Throwable $e ) {
			// Never let a file problem abort the rest of the uninstall.
			unset( $e );
		}
	}
}

// 1. Drop custom tables.
$tables = array(
	$wpdb->prefix . 'wtsa_scans',
	$wpdb->prefix . 'wtsa_issues',
	$wpdb->prefix . 'wtsa_backups',
	$wpdb->prefix . 'wtsa_backup_rows',
	$wpdb->prefix . 'wtsa_full_backups',
	$wpdb->prefix . 'wtsa_applied_fixes',
	$wpdb->prefix . 'wtsa_issue_history',
	$wpdb->prefix . 'wtsa_404_log',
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
	'wtsa_db_tables_missing',
	'wtsa_active_runtime_fixes',
	// Plugin hygiene monitor (premium alert) and deactivation transparency.
	'wtsa_hygiene_snapshot',
	'wtsa_hygiene_alert_state',
	'wtsa_deactivation_report',
	// 404 log (3.4): today's salt of the visitor hash. The per-visitor rate
	// limit (wtsa_404_rl_<hash>) is a transient, removed by the sweep below.
	'wtsa_404_salt',
	// Cursor for the serialization-aware mixed-content sweep.
	'wtsa_mixed_content_db_progress',
	// .htaccess section hashes and the backup index.
	'wtsa_htaccess_sections',
	'wtsa_htaccess_backups',
	'wtsa_settings',
	'wtsa_thresholds',
	'wtsa_active_checkers',
	'wtsa_modules',
	'wtsa_module_tables_version',
	'wtsa_license',
	'wtsa_detected_plugins',
	'wtsa_schedule',
	'wtsa_cron_anchors',
	'wtsa_network_summary',
	'wtsa_fix_verified',
	'wtsa_scheduled_scan_run',
	'wtsa_wp_latest_seen',
	'wtsa_optimizations',
	'wtsa_full_backups',
	'wtsa_optimizer_options_migrated',

	// Premium license/updater options.
	'technical-site-auditor_license_key',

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
	'wtsa_clean_dashboard_widgets',
	'wtsa_simplify_admin_bar',
	'wtsa_disable_update_nags',
	'wtsa_unregister_unused_widgets',

	// Performance optimization options.
	'wtsa_disable_jquery_migrate',
	'wtsa_remove_query_strings',
	'wtsa_disable_dashicons_frontend',
	'wtsa_lazy_load_iframes',
	'wtsa_add_browser_caching',
	'wtsa_add_gzip_compression',
	'wtsa_defer_render_blocking_js',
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


	// WooCommerce optimization options.
	'wtsa_conditional_wc_assets',
	'wtsa_disable_wc_blocks',
	'wtsa_disable_marketplace_suggestions',

	// WooCommerce performance fixer options.
	'wtsa_wc_conditional_assets',

	// Per-fix options that were missing before 3.3 (the catch-all below
	// covered them, but this list documents what the plugin writes).
	'wtsa_add_canonical',
	'wtsa_preconnect_hints',
	'wtsa_hide_versions',
	'wtsa_block_user_enum',
	'wtsa_block_user_enumeration',
	'wtsa_noindex_attachments',
	'wtsa_noindex_empty_product_cat',
	'wtsa_noindex_empty_taxonomy',

	// Redirects module (legacy option; the module itself uses its table).
	'wtsa_redirects',

	// Fixer-shared option names (also used by the Unified Optimizer).
	// (3.3 removed ten names nothing has ever written - wtsa_versions_hidden,
	// wtsa_user_enum_blocked, wtsa_scripts_deferred, ... - and the options of
	// the fixes removed in 3.3, which WTSA_Core::maybe_upgrade() deletes and
	// the wtsa_ sweep below would catch anyway.)
	'wtsa_defer_scripts',
	'wtsa_xmlrpc_disabled',
	'wtsa_file_editing_disabled',
	'wtsa_jquery_migrate_disabled',
	'wtsa_font_display_swap',

	// Toggle fixer options (3.2).
	'wtsa_disable_core_sitemap',
	'wtsa_csp_upgrade_insecure',
	'wtsa_defer_scripts_exclude',

	// Fixes added in 3.3 (wtsa_disable_update_nags and wtsa_disable_wc_blocks
	// keep their 3.2 names and are listed above).
	'wtsa_enable_webp_output',
	'wtsa_fix_html_lang',
	'wtsa_add_skip_link',
	'wtsa_disable_self_pingbacks',
	'wtsa_conditional_comment_reply',
	'wtsa_noindex_wc_pages',
	'wtsa_restore_speculative_loading',
	'wtsa_noindex_search_results',
	'wtsa_redirect_author_archive',
	'wtsa_add_title_tag_support',
	'wtsa_noindex_date_archives',
	'wtsa_add_sponsored_rel',
	'wtsa_affiliate_hosts',
	'wtsa_security_txt_contact',
	'wtsa_last_clean_wc_logs_run',
	'wtsa_preconnect_hosts',
	'wtsa_last_clean_wc_sessions_run',
	'wtsa_force_https_redirect',
	'wtsa_remove_deprecated_headers',
	'wtsa_hide_php_errors',
	'wtsa_set_default_role',
	'wtsa_fix_wp_config_permissions',
	'wtsa_clean_action_scheduler',
	'wtsa_add_sitemap_to_robots',
	// Policy of manage_ai_crawlers (3.3; token => allow|block). Its name
	// was used by a pre-3.2 test build too, listed further down.
	'wtsa_ai_crawler_policy',
	// Batching cursor of optimize_tables (3.3).
	'wtsa_optimize_tables_progress',
	// Settings of the HSTS and XML-RPC fixes (3.3).
	'wtsa_hsts_max_age',
	'wtsa_hsts_include_subdomains',
	'wtsa_xmlrpc_mode',

	// Checker persistence added in 3.3 (non-autoloaded options; the per-scan
	// link-graph chunks wtsa_lgc_<scan>_<random> are deleted by pattern in 2b).
	'wtsa_intlink_cache',
	'wtsa_extlink_cache',
	'wtsa_theme_hygiene_seen',
	'wtsa_last_wc_api_keys_seen',

	// Mail monitor (3.3): last wp_mail() failure/success and the last test
	// e-mail. The rate-limit lock wtsa_mail_test_lock and the MX/DKIM cache
	// wtsa_email_deliv1_<md5> are transients (transient sweep below).
	'wtsa_last_mail_error',
	'wtsa_last_mail_success',
	'wtsa_last_mail_test',

	// Admin UI state (3.3): ignored checks, plugin-hygiene change log.
	'wtsa_ignored_checks',
	'wtsa_hygiene_ui_changes',

	// Vulnerability alert (3.4): records already alerted for. The lookup
	// cache wtsa_vuln_<p|t>_<md5> and wtsa_vuln_unreachable are transients
	// (transient sweep below).
	'wtsa_hygiene_vuln_alerted',

	// Scheduled maintenance (3.3): settings, run log, pending summary.
	'wtsa_maintenance',
	'wtsa_maintenance_log',
	'wtsa_maintenance_summary',

	// Report branding and the user's own presets (3.4, Pro).
	'wtsa_report_branding',
	'wtsa_custom_presets',

	// Legacy / pre-release only: the speculative-loading fix was withdrawn
	// before the 3.2 release and shipped only in pre-release builds. Kept here
	// so those test installs are cleaned up too. (wtsa_ai_crawler_policy, the
	// other withdrawn name, is a real option again since 3.3 and listed above.
	// The llms.txt file itself is intentionally kept on uninstall - it is user
	// content.)
	'wtsa_speculative_loading',

	// Backup subsystem options.
	'wtsa_log_suffix',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

// 2a. Catch-all for every remaining wtsa_ option.
//
// The list above is kept for documentation, but a hand-maintained list of
// option names drifts: seven fix options added in 3.2 were missing from it, so
// a delete-and-reinstall came back with those fixes silently switched on. Every
// option this plugin writes is prefixed wtsa_ (the one exception is the license
// key listed above), and the user has explicitly asked for all plugin data to be
// removed, so sweeping the prefix is both complete and safe - no other plugin
// owns this namespace. Same reasoning as the transient sweep below.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wtsa_leftover_options = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( 'wtsa_' ) . '%'
	)
);

foreach ( (array) $wtsa_leftover_options as $wtsa_leftover_option ) {
	delete_option( $wtsa_leftover_option );
}

// 2b. Delete dynamically named options (per-scan failed URL lists, one-time
// cleanup timestamps and other wtsa_last_* bookkeeping, per-backup restore
// state, link-graph chunks wtsa_lgc_<scan>_<random>). The catch-all above
// already removes them; this stays as the explicit record of the patterns.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'wtsa_failed_urls_' ) . '%',
		$wpdb->esc_like( 'wtsa_last_' ) . '%',
		$wpdb->esc_like( 'wtsa_restore_state_' ) . '%',
		$wpdb->esc_like( 'wtsa_lgc_' ) . '%'
	)
);

// 3. Delete transients (including premium updater cache).
//
// The two wtsa_ wildcards below cover every transient the plugin sets - there
// is deliberately no per-prefix list here, because one would only drift out of
// date. Verified against the codebase (3.2): wtsa_link_graph_, wtsa_sitemap_sample_,
// wtsa_scan_failures_, wtsa_parked_, wtsa_imgfmt_, wtsa_email_dns2_, wtsa_extlink_,
// wtsa_intlink_, wtsa_hygiene_, wtsa_failed_urls_, wtsa_problem_url_,
// wtsa_backup_state_, wtsa_download_backup_, wtsa_ai_llms_txt_probe,
// wtsa_ai_crawler_policy_analysis, wtsa_wc_store_api_probe, wtsa_wc_rest_api_probe,
// wtsa_license_check, wtsa_uses_google_fonts. Added in 3.3: wtsa_scan_inflight_,
// wtsa_sitewide_state_, wtsa_checker_failures_, wtsa_meta_state_,
// wtsa_theme_hygiene_<md5>, wtsa_email_dns3_. Added in 3.4: wtsa_vuln_<p|t>_<md5>,
// wtsa_vuln_unreachable. All begin
// with "wtsa_", and none is a site transient, so the LIKE patterns below match
// all of them. (The 3.2 wtsa_intlink_/wtsa_extlink_ transients are no longer
// written; leftovers are matched too.)
// If a future transient is ever named without the wtsa_ prefix, it must be added here.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name = %s OR option_name = %s",
		'_transient_wtsa_%',
		'_transient_timeout_wtsa_%',
		'_transient_pihlfelt_update_technical-site-auditor',
		'_transient_timeout_pihlfelt_update_technical-site-auditor'
	)
);

// 3b. Delete per-user meta.
delete_metadata( 'user', 0, 'wtsa_backup_warning_dismissed', '', true );
delete_metadata( 'user', 0, 'wtsa_review_dismissed', '', true );

// 4. Clear scheduled cron events.
$cron_hooks = array(
	'wtsa_cleanup_expired_backups',
	'wtsa_cleanup_logs',
	'wtsa_scheduled_scan',
	'wtsa_scheduled_maintenance',
);

// wp_clear_scheduled_hook() removes every scheduled occurrence of the hook
// (this plugin schedules them without arguments), not just the next one that
// wp_next_scheduled() would find.
foreach ( $cron_hooks as $hook ) {
	wp_clear_scheduled_hook( $hook );
}

// The continuation of a scheduled scan carries the scan ID as argument.
wp_unschedule_hook( 'wtsa_scheduled_scan_continue' );

// 5. Delete log files (if any).
$upload_dir = wp_upload_dir();
$log_dir    = $upload_dir['basedir'] . '/tsa-logs';

if ( is_dir( $log_dir ) ) {
	// Delete all files in log directory, including the .htaccess the
	// logger writes there (glob('*') skips dot-files).
	$files = scandir( $log_dir );
	if ( $files ) {
		foreach ( $files as $file ) {
			if ( '.' !== $file && '..' !== $file && is_file( $log_dir . '/' . $file ) ) {
				wp_delete_file( $log_dir . '/' . $file );
			}
		}
	}
	// Remove directory.
	rmdir( $log_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the plugin's own log directory, emptied with wp_delete_file() above; WordPress has no rmdir helper outside WP_Filesystem, which needs credentials at uninstall.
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
			rmdir( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the plugin's own (emptied) backup sub-directories, see the log directory above.
		} else {
			wp_delete_file( $file->getPathname() );
		}
	}

	// Remove main directory.
	rmdir( $backup_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the plugin's own (emptied) backup directory, see the log directory above.
}

// 6c. Multisite: the steps above cleaned the site the uninstall runs on (the
// main site). Deleting the plugin removes it from the whole network, so every
// other site loses its tables, options, transients and cron events too -
// otherwise they stay behind with no plugin left that could remove them.
if ( is_multisite() ) {
	$wtsa_current_blog = get_current_blog_id();
	$wtsa_main_prefix  = $wpdb->prefix;
	$wtsa_site_ids     = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( (array) $wtsa_site_ids as $wtsa_site_id ) {
		if ( (int) $wtsa_site_id === (int) $wtsa_current_blog ) {
			continue;
		}

		switch_to_blog( (int) $wtsa_site_id );

		foreach ( $tables as $table ) {
			// $tables was built with the main site's prefix; same names here.
			$wtsa_site_table = $wpdb->prefix . substr( $table, strlen( $wtsa_main_prefix ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS `{$wtsa_site_table}`" );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wtsa_site_options = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( 'wtsa_' ) . '%'
			)
		);

		foreach ( (array) $wtsa_site_options as $wtsa_site_option ) {
			delete_option( $wtsa_site_option );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				'_transient_wtsa_%',
				'_transient_timeout_wtsa_%'
			)
		);

		foreach ( $cron_hooks as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}

		wp_unschedule_hook( 'wtsa_scheduled_scan_continue' );

		restore_current_blog();
	}
}

// 7. Clear any object cache entries.
wp_cache_flush();
