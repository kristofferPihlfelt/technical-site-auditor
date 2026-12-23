<?php
/**
 * Plugin Name: Technical Site Auditor
 * Plugin URI:        https://pihlfelt.se/plugins/wp-technical-site-auditor
 * Description:       A comprehensive technical audit and optimization tool for WordPress. Identifies SEO issues, performance bottlenecks, database problems, and security risks.
 * Version: 3.4.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Kristoffer Pihlfelt
 * Author URI:        https://pihlfelt.se
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       technical-site-auditor
 * Domain Path:       /languages
 *
 * Build: free (2026-12-10 13:46:39)

 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin version.
 *
 * @var string
 */
define( 'WTSA_VERSION', '3.4.0' );

/**
 * Plugin file path.
 *
 * @var string
 */
define( 'WTSA_PLUGIN_FILE', __FILE__ );

/**
 * Plugin directory path (with trailing slash).
 *
 * @var string
 */
define( 'WTSA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Plugin URL (with trailing slash).
 *
 * @var string
 */
define( 'WTSA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Plugin basename.
 *
 * @var string
 */
define( 'WTSA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Database schema version.
 *
 * 5 (3.3): wtsa_issues.fix_active - the issue is still detected although a
 * fix that claims it is active ("Fix active, still detected").
 * 6 (3.3): {prefix}wtsa_issue_history - first/last seen per URL + issue type.
 * 7 (3.4): {prefix}wtsa_404_log - 404 answers given to real visits
 * (WTSA_404_Monitor).
 *
 * @var string
 */
define( 'WTSA_DB_VERSION', '7' );

// Load helper functions.
require_once WTSA_PLUGIN_DIR . 'includes/functions.php';

// Load Core class.
require_once WTSA_PLUGIN_DIR . 'includes/class-core.php';

/**
 * Activation hook.
 *
 * Creates database tables and sets default options.
 *
 * @return void
 */
function wtsa_activate() {
	// Load database class.
	require_once WTSA_PLUGIN_DIR . 'includes/class-database.php';

	// Create tables.
	WTSA_Database::create_tables();

	// Set default options if not exist.
	if ( false === get_option( 'wtsa_settings' ) ) {
		update_option(
			'wtsa_settings',
			array(
				'scan_post_types' => array( 'post', 'page' ),
				'scan_taxonomies' => array( 'category', 'post_tag' ),
				'scan_authors'    => false,
				'exclude_urls'    => array(),
				'batch_size'      => 5, // URLs per request (adjustable in settings).
				'request_timeout' => 10, // 10 second timeout per URL.
				'user_agent'      => 'WTSA Bot/' . WTSA_VERSION,
			)
		);
	}

	if ( false === get_option( 'wtsa_thresholds' ) ) {
		update_option( 'wtsa_thresholds', WTSA_Core::default_thresholds() );
	} else {
		// Reactivation: fill in keys added since the thresholds were first stored.
		$stored = get_option( 'wtsa_thresholds' );
		if ( is_array( $stored ) ) {
			update_option( 'wtsa_thresholds', $stored + WTSA_Core::default_thresholds() );
		}
	}

	$default_checkers = WTSA_Core::default_checkers();

	$active_checkers = get_option( 'wtsa_active_checkers' );

	if ( false === $active_checkers ) {
		update_option( 'wtsa_active_checkers', $default_checkers );
	} elseif ( is_array( $active_checkers ) ) {
		// Enable newly added checkers on upgrade without overriding the
		// user's existing enable/disable choices.
		$merged = $active_checkers + $default_checkers;
		if ( $merged !== $active_checkers ) {
			update_option( 'wtsa_active_checkers', $merged );
		}
	}

	if ( false === get_option( 'wtsa_modules' ) ) {
		update_option(
			'wtsa_modules',
			array(
				'redirects'   => false,
				'meta'        => false,
				'breadcrumbs' => false,
			)
		);
	}

	if ( false === get_option( 'wtsa_license' ) ) {
		update_option(
			'wtsa_license',
			array(
				'key'        => '',
				'status'     => 'inactive',
				'type'       => 'free',
				'expires'    => '',
				'sites_used' => 0,
				'sites_max'  => 0,
			)
		);
	}

	// Store plugin version.
	update_option( 'wtsa_version', WTSA_VERSION );

	// Clear rewrite rules.
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'wtsa_activate' );

/**
 * Deactivation hook.
 *
 * Cleans up scheduled events.
 *
 * @return void
 */
function wtsa_deactivate() {
	// Clear scheduled events.
	wp_clear_scheduled_hook( 'wtsa_scheduled_scan' );
	// Scheduled with the scan ID as argument: every occurrence, any argument.
	wp_unschedule_hook( 'wtsa_scheduled_scan_continue' );
	wp_clear_scheduled_hook( 'wtsa_scheduled_maintenance' );
	wp_clear_scheduled_hook( 'wtsa_cleanup_expired_backups' );
	wp_clear_scheduled_hook( 'wtsa_cleanup_logs' );

	// Drop the frontend runtime cache. Fix options can change while the
	// plugin is inactive (an uninstall of another plugin, a database restore),
	// so it is rebuilt from scratch on the next activation.
	delete_option( 'wtsa_active_runtime_fixes' );

	// Clear rewrite rules.
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'wtsa_deactivate' );

/**
 * Load plugin textdomain for translations.
 *
 * Runs on init hook as required by WordPress 6.7+.
 *
 * @return void
 */
function wtsa_load_textdomain() {
	load_plugin_textdomain(
		'technical-site-auditor',
		false,
		dirname( WTSA_PLUGIN_BASENAME ) . '/languages'
	);
}
add_action( 'init', 'wtsa_load_textdomain' );

/**
 * Initialize the plugin.
 *
 * Runs on init hook to ensure translations are available.
 *
 * @return void
 */
function wtsa_init() {
	// Initialize core.
	WTSA_Core::instance()->init();
}
add_action( 'init', 'wtsa_init', 5 );
