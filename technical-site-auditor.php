<?php
/**
 * Plugin Name: Technical Site Auditor
 * Plugin URI:        https://pihlfelt.se/plugins/wp-technical-site-auditor
 * Description:       A comprehensive technical audit and optimization tool for WordPress. Identifies SEO issues, performance bottlenecks, database problems, and security risks.
 * Version: 3.0.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Kristoffer Pihlfelt
 * Author URI:        https://pihlfelt.se
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       technical-site-auditor
 * Domain Path:       /languages
 *
 * Build: free (2026-04-27 10:06:13)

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
define( 'WTSA_VERSION', '3.0.2' );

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
 * @var string
 */
define( 'WTSA_DB_VERSION', '3' );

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
		update_option(
			'wtsa_thresholds',
			array(
				'min_content_words'      => 300,
				'min_title_length'       => 30,
				'max_title_length'       => 60,
				'min_meta_desc_length'   => 120,
				'max_meta_desc_length'   => 160,
				'max_alt_length'         => 125,
				'max_image_size_kb'      => 200,
				'max_redirect_chain'     => 2,
				'max_url_length'         => 75,
				'max_url_depth'          => 4,
				'max_css_files'          => 10,
				'max_js_files'           => 15,
				'max_dom_nodes'          => 1500,
				'max_inline_css_kb'      => 100,
				'max_font_families'      => 3,
				'max_autoload_mb'        => 1,
				'max_revisions_per_post' => 5,
				'max_transient_age_days' => 7,
				'spam_threshold'         => 100,
				'trash_threshold'        => 50,
				'external_link_timeout'  => 5,
			)
		);
	}

	if ( false === get_option( 'wtsa_active_checkers' ) ) {
		update_option(
			'wtsa_active_checkers',
			array(
				'content'      => true,
				'meta'         => true,
				'robots'       => true,
				'links'        => true,
				'images'       => true,
				'redirects'    => true,
				'schema'       => true,
				'security'     => true,
				'database'     => true,
				'performance'  => true,
				'server'       => true,
				'assets'       => true,
				'urls'         => true,
				'pagebuilders' => true,
				'woocommerce'  => true,
			)
		);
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
	wp_clear_scheduled_hook( 'wtsa_cleanup_expired_backups' );
	wp_clear_scheduled_hook( 'wtsa_cleanup_logs' );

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
