<?php
/**
 * Core plugin class.
 *
 * Singleton that initializes all plugin components.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Core class.
 *
 * Main plugin class that bootstraps all components.
 */
class WTSA_Core {

	/**
	 * Singleton instance.
	 *
	 * @var WTSA_Core|null
	 */
	private static $instance = null;

	/**
	 * Database instance.
	 *
	 * @var WTSA_Database|null
	 */
	private $database = null;

	/**
	 * Scanner instance.
	 *
	 * @var WTSA_Scanner|null
	 */
	private $scanner = null;

	/**
	 * Admin instance.
	 *
	 * @var WTSA_Admin|null
	 */
	private $admin = null;

	/**
	 * Integrations instance.
	 *
	 * @var WTSA_Integrations|null
	 */
	private $integrations = null;

	/**
	 * License instance (premium builds only; null in free).
	 *
	 * @var object|null
	 */
	private $license = null;

	/**
	 * Fixer manager instance.
	 *
	 * @var WTSA_Fixer_Manager|null
	 */
	private $fixer_manager = null;

	/**
	 * Updater instance (premium builds only; null in free).
	 *
	 * @var object|null
	 */
	private $updater = null;

	/**
	 * Logger instance.
	 *
	 * @var WTSA_Logger|null
	 */
	private $logger = null;

	/**
	 * Registered checkers.
	 *
	 * @var array
	 */
	private $checkers = array();

	/**
	 * Registered modules.
	 *
	 * @var array
	 */
	private $modules = array();

	/**
	 * Whether the plugin has been initialized.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Get singleton instance.
	 *
	 * @return WTSA_Core
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor (singleton pattern).
	 */
	private function __construct() {
		// Private constructor.
	}

	/**
	 * Prevent cloning (singleton pattern).
	 */
	private function __clone() {
		// Prevent cloning.
	}

	/**
	 * Prevent unserialization (singleton pattern).
	 *
	 * @throws Exception Always throws exception.
	 */
	public function __wakeup() {
		throw new Exception( 'Cannot unserialize singleton.' );
	}

	/**
	 * Initialize the plugin.
	 *
	 * @return void
	 */
	public function init() {
		if ( $this->initialized ) {
			return;
		}

		$this->initialized = true;

		// A visitor never runs a checker, a scan, a backup or a fixer class.
		// Frontend requests therefore skip the whole plugin and load only the
		// runtime hooks belonging to fixes that are actually switched on.
		if ( ! self::needs_full_load() ) {
			$this->init_frontend();
			return;
		}

		// Load required classes.
		$this->load_classes();

		// Initialize logger (opt-in debug logging).
		$this->logger = new WTSA_Logger();

		// Initialize integrations (detect plugins).
		$this->integrations = new WTSA_Integrations();
		$this->integrations->init();

		// Initialize database.
		$this->database = new WTSA_Database();

		// Check for database upgrades.
		$this->maybe_upgrade();

		

		// Keep the frontend runtime cache in sync with the fix options. The
		// options are only ever written from these full-load contexts.
		require_once WTSA_PLUGIN_DIR . 'includes/class-runtime.php';
		WTSA_Runtime::register_cache_invalidation();

		// Remember the last wp_mail() failure and success (email_send_failed).
		WTSA_Mail_Monitor::init();

		// 404 log (3.4): the daily prune runs from cron, on this path.
		WTSA_404_Monitor::init();

		// Load checkers.
		$this->load_checkers();

		

		// Initialize fixer manager (use singleton for consistency with Fix Registry).
		$this->fixer_manager = WTSA_Fixer_Manager::instance();

		// Initialize admin (if in admin area).
		if ( is_admin() ) {
			$this->admin = new WTSA_Admin();
			$this->admin->init();

			// Deactivation transparency - see on_deactivate().
			add_action( 'admin_notices', array( $this, 'maybe_show_reactivation_notice' ) );
			add_action( 'admin_footer-plugins.php', array( $this, 'print_deactivation_warning' ) );
		}

		

		// Add custom cron intervals.
		add_filter( 'cron_schedules', array( $this, 'add_cron_intervals' ) );

		// Register cron schedules.
		$this->register_cron_schedules();

		/**
		 * Fires after WTSA has been fully initialized.
		 *
		 * @param WTSA_Core $core The core instance.
		 */
		do_action( 'wtsa_init', $this );
	}

	/**
	 * Whether this request needs the full plugin (checkers, scanner, fixer
	 * classes, backups, admin UI) or just the frontend runtime hooks.
	 *
	 * Everything the plugin does beyond its runtime hooks is triggered from
	 * one of these contexts:
	 *
	 * - wp-admin ................ the whole UI and the fix/optimize screens
	 * - admin-ajax .............. scans and fix apply/revert run over AJAX
	 * - WP-Cron ................. scheduled scans and backup/log cleanup
	 * - WP-CLI .................. same code paths from the command line
	 *
	 * REST is listed for completeness. REST_REQUEST is not defined yet when
	 * this runs on `init`, but that is fine: the fixes that filter REST
	 * responses (restrict_rest_api, block_user_enumeration) live in fixer
	 * files that WTSA_Runtime loads on
	 * the lightweight path too, so REST behaviour is unchanged either way.
	 *
	 * Public because it is also the right gate for work that must never run
	 * from a visitor request - the optimizer's option-name migration asks it
	 * before touching options and .htaccess.
	 *
	 * @return bool True when the full plugin must be loaded.
	 */
	public static function needs_full_load() {
		$full = is_admin()
			|| wp_doing_ajax()
			|| wp_doing_cron()
			|| ( defined( 'WP_CLI' ) && WP_CLI )
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST );

		/**
		 * Filter whether the full plugin is loaded for this request.
		 *
		 * Escape hatch for integrations that need the checker/fixer classes
		 * outside of the admin, AJAX, cron and WP-CLI contexts.
		 *
		 * @since 3.2.0
		 *
		 * @param bool $full Whether to load every plugin class.
		 */
		return (bool) apply_filters( 'wtsa_needs_full_load', $full );
	}

	/**
	 * Initialize the lightweight frontend path.
	 *
	 * Loads the runtime hooks of active fixes and the premium module/optimizer
	 * layers that produce frontend output - and nothing else. No checker, no
	 * scanner, no database layer, no backup subsystem, no issue catalogue.
	 *
	 * @return void
	 */
	private function init_frontend() {
		require_once WTSA_PLUGIN_DIR . 'includes/class-runtime.php';

		WTSA_Runtime::register_cache_invalidation();
		WTSA_Runtime::boot();

		// A contact form or checkout posts to the front end, and that is
		// where most wp_mail() failures happen. The monitor is one small,
		// self-contained class that only writes when a message fails (or, at
		// most once a minute, succeeds), so it is loaded for POST requests only.
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			require_once WTSA_PLUGIN_DIR . 'includes/class-mail-monitor.php';
			WTSA_Mail_Monitor::init();
		}

		// 404 log (3.4, both builds): one small self-contained class with a
		// single late template_redirect callback that returns at once unless
		// the request is a 404. The Redirects module answers at priority 1
		// and exits; the log runs last (WTSA_404_Monitor::HOOK_PRIORITY).
		require_once WTSA_PLUGIN_DIR . 'includes/class-404-monitor.php';
		WTSA_404_Monitor::init();

		

		

		// Cron scheduling is a couple of autoloaded option reads and keeps the
		// events alive on installs that are rarely visited in wp-admin. The
		// callbacks only ever fire during cron, which takes the full path.
		add_filter( 'cron_schedules', array( $this, 'add_cron_intervals' ) );
		$this->register_cron_schedules();

		/** This action is documented in includes/class-core.php */
		do_action( 'wtsa_init', $this );
	}

	/**
	 * Load required classes.
	 *
	 * @return void
	 */
	private function load_classes() {
		$includes_dir = WTSA_PLUGIN_DIR . 'includes/';

		// Issue detail formatting and fix guidance (~90 KB of per-issue-type
		// copy). Only the Issues screen renders it, so it is deliberately kept
		// out of includes/functions.php and off the frontend path.
		require_once $includes_dir . 'issue-presentation.php';

		// Core classes.
		require_once $includes_dir . 'class-database.php';
		require_once $includes_dir . 'class-integrations.php';
		require_once $includes_dir . 'class-scanner.php';
		require_once $includes_dir . 'class-backup-manager.php';
		// class-backup-detector.php was removed in 3.3: its only users (the
		// backup-recommendation banner and "quick backup") went with the 3.3
		// admin UI, and the dead class wrote into the plugin folder.
		require_once $includes_dir . 'class-fixer-manager.php';
		require_once $includes_dir . 'class-fix-registry.php';
		require_once $includes_dir . 'class-logger.php';
		require_once $includes_dir . 'class-issue-details.php';
		require_once $includes_dir . 'class-issue-classifier.php';
		require_once $includes_dir . 'class-hygiene-monitor.php';
		// Known-vulnerability lookups for plugin_vulnerable / theme_vulnerable (3.4).
		require_once $includes_dir . 'class-vulnerability-source.php';
		// Records wp_mail() failures/successes and sends the test e-mail (3.3).
		require_once $includes_dir . 'class-mail-monitor.php';
		// 404 log (3.4): read by the 404 checker and the clean_404_log fix.
		require_once $includes_dir . 'class-404-monitor.php';

		

		// Fixer base class.
		require_once $includes_dir . 'fixers/class-fixer-base.php';

		// Htaccess manager (every .htaccess write goes through it). The old
		// fixers/class-fixer-htaccess.php stub was deleted in 3.3.
		require_once $includes_dir . 'class-htaccess-manager.php';

		// Admin class (loaded conditionally in init()).
		if ( is_admin() ) {
			require_once $includes_dir . 'class-admin.php';
		}

		// Checker base class.
		require_once $includes_dir . 'checkers/class-checker-base.php';
	}

	/**
	 * Load all checkers.
	 *
	 * @return void
	 */
	private function load_checkers() {
		$checkers_dir = WTSA_PLUGIN_DIR . 'includes/checkers/';

		// Define checker files to load.
		$checker_files = array(
			'content'       => 'class-checker-content.php',
			'meta'          => 'class-checker-meta.php',
			'robots'        => 'class-checker-robots.php',
			'links'         => 'class-checker-links.php',
			'images'        => 'class-checker-images.php',
			'schema'        => 'class-checker-schema.php',
			'security'      => 'class-checker-security.php',
			'database'      => 'class-checker-database.php',
			'performance'   => 'class-checker-performance.php',
			'server'        => 'class-checker-server.php',
			'assets'        => 'class-checker-assets.php',
			'urls'          => 'class-checker-urls.php',
			'pagebuilders'  => 'class-checker-pagebuilders.php',
			'redirects'     => 'class-checker-redirects.php',
			'woocommerce'   => 'class-checker-woocommerce.php',
			'system_health' => 'class-checker-system-health.php',
			'breadcrumbs'   => 'class-checker-breadcrumbs.php',
			'cleanup'       => 'class-checker-cleanup.php',
			'404_page'      => 'class-checker-404.php',
			'accessibility' => 'class-checker-accessibility.php',
			'external_links' => 'class-checker-external-links.php',
			'fonts'         => 'class-checker-fonts.php',
			'iframes'       => 'class-checker-iframes.php',
			'pagination'    => 'class-checker-pagination.php',
			'plugin_hygiene' => 'class-checker-plugin-hygiene.php',
			'ai_visibility' => 'class-checker-ai-visibility.php',
			// Free WooCommerce store-setup + security subset (3.3). Its
			// is_available() requires WooCommerce.
			'woocommerce_setup' => 'class-checker-woocommerce-setup.php',
		);

		$checker_classes = array(
			'content'       => 'WTSA_Checker_Content',
			'meta'          => 'WTSA_Checker_Meta',
			'robots'        => 'WTSA_Checker_Robots',
			'links'         => 'WTSA_Checker_Links',
			'images'        => 'WTSA_Checker_Images',
			'schema'        => 'WTSA_Checker_Schema',
			'security'      => 'WTSA_Checker_Security',
			'database'      => 'WTSA_Checker_Database',
			'performance'   => 'WTSA_Checker_Performance',
			'server'        => 'WTSA_Checker_Server',
			'assets'        => 'WTSA_Checker_Assets',
			'urls'          => 'WTSA_Checker_URLs',
			'pagebuilders'  => 'WTSA_Checker_PageBuilders',
			'redirects'     => 'WTSA_Checker_Redirects',
			'woocommerce'   => 'WTSA_Checker_WooCommerce',
			'system_health' => 'WTSA_Checker_System_Health',
			'breadcrumbs'   => 'WTSA_Checker_Breadcrumbs',
			'cleanup'       => 'WTSA_Checker_Cleanup',
			'404_page'      => 'WTSA_Checker_404',
			'accessibility' => 'WTSA_Checker_Accessibility',
			'external_links' => 'WTSA_Checker_External_Links',
			'fonts'         => 'WTSA_Checker_Fonts',
			'iframes'       => 'WTSA_Checker_Iframes',
			'pagination'    => 'WTSA_Checker_Pagination',
			'plugin_hygiene' => 'WTSA_Checker_Plugin_Hygiene',
			'ai_visibility' => 'WTSA_Checker_AI_Visibility',
			'woocommerce_setup' => 'WTSA_Checker_WooCommerce_Setup',
		);

		foreach ( $checker_files as $slug => $file ) {
			$file_path = $checkers_dir . $file;

			// Skip if file doesn't exist (being built incrementally, or a
			// premium-only checker file that the free build does not ship).
			if ( ! file_exists( $file_path ) ) {
				continue;
			}

			require_once $file_path;

			$class = $checker_classes[ $slug ];

			if ( class_exists( $class ) ) {
				$this->checkers[ $slug ] = new $class();
			}
		}

		/**
		 * Allow adding custom checkers.
		 *
		 * @param array $checkers Registered checkers.
		 */
		$this->checkers = apply_filters( 'wtsa_checkers', $this->checkers );
	}

	

	/**
	 * Check for and run database upgrades.
	 *
	 * @return void
	 */
	/**
	 * The checkers a new site starts with: all of them, on.
	 *
	 * Used by the activation hook and by maybe_upgrade() for sites that
	 * never ran it. A new checker must be added here AND to
	 * $new_checker_defaults in maybe_upgrade().
	 *
	 * @return array Map of checker slug => true.
	 */
	public static function default_checkers() {
		return array_fill_keys(
			array(
				'content',
				'meta',
				'robots',
				'links',
				'images',
				'redirects',
				'schema',
				'security',
				'database',
				'performance',
				'server',
				'assets',
				'urls',
				'pagebuilders',
				'woocommerce',
				'system_health',
				'breadcrumbs',
				'cleanup',
				'404_page',
				'accessibility',
				'external_links',
				'fonts',
				'iframes',
				'pagination',
				'plugin_hygiene',
				'ai_visibility',
				'woocommerce_setup',
			),
			true
		);
	}

	/**
	 * Default checker thresholds (the single list; activation and
	 * maybe_upgrade() both read it, and the settings page should too).
	 *
	 * Keys are read by the checkers through WTSA_Checker_Base::threshold().
	 * A checker may still pass its own fallback for a key that is not listed
	 * here, but every user-tunable value belongs in this list.
	 *
	 * @since 3.3.0
	 * @return array<string,int|float>
	 */
	public static function default_thresholds() {
		return array(
			// Content & meta.
			'min_content_words'                  => 300,
			'min_title_length'                   => 30,
			'max_title_length'                   => 60,
			'min_meta_desc_length'               => 120,
			'max_meta_desc_length'               => 160,
			'max_links'                          => 100,
			'min_faq_elements'                   => 3,
			'og_image_min_width'                 => 1200,
			'og_image_min_height'                => 630,
			// Images & assets.
			'max_alt_length'                     => 125,
			'max_image_size_kb'                  => 200,
			'max_css_files'                      => 25,
			'max_js_files'                       => 25,
			'max_render_blocking_css'            => 5,
			'max_inline_css_kb'                  => 100,
			'max_font_families'                  => 3,
			'max_global_styles_kb'               => 40,
			'max_dom_nodes'                      => 1500,
			// URLs, links, redirects.
			'max_redirect_chain'                 => 2,
			'max_url_length'                     => 75,
			'max_url_depth'                      => 4,
			'external_link_timeout'              => 5,
			'min_author_posts'                   => 3,
			// Server.
			'min_memory_mb'                      => 256,
			'min_execution_time'                 => 60,
			'max_plugins'                        => 30,
			// Database & cleanup.
			'max_autoload_mb'                    => 1,
			'max_revisions_per_post'             => 5,
			'max_total_revisions'                => 500,
			'max_transient_age_days'             => 7,
			'expired_transients_threshold'       => 500,
			'orphaned_meta_threshold'            => 500,
			'spam_threshold'                     => 100,
			'trash_threshold'                    => 50,
			'action_scheduler_threshold'         => 50000,
			// WooCommerce.
			'wc_transients_threshold'            => 1000,
			'wc_sessions_expired_threshold'      => 1000,
			'action_scheduler_failed_threshold'  => 10,
			'action_scheduler_overdue_threshold' => 100,
		);
	}

	private function maybe_upgrade() {
		$current_db_version = get_option( 'wtsa_db_version', '0' );

		if ( version_compare( $current_db_version, WTSA_DB_VERSION, '<' ) ) {
			// Migration to version 3: Rebuild backups table with correct schema.
			if ( version_compare( $current_db_version, '3', '<' ) ) {
				global $wpdb;
				// Drop old backups table with wrong schema.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tsa_backups" );
			}

			WTSA_Database::create_tables();
		}

		// A site that never ran the activation hook has no checker list at
		// all: a sub-site of a network where the plugin is network-activated,
		// or a site added to the network later. Without the list no check
		// runs and every scan ends at "100, Good" with nothing found.
		if ( false === get_option( 'wtsa_active_checkers' ) ) {
			update_option( 'wtsa_active_checkers', self::default_checkers() );
		}

		// Check plugin version for other upgrades.
		$current_version = get_option( 'wtsa_version', '0' );

		if ( version_compare( $current_version, WTSA_VERSION, '<' ) ) {
			// Enable checkers added in newer versions without overriding the
			// user's existing enable/disable choices. WordPress does NOT run
			// activation hooks on plugin updates, so this must happen here.
			$new_checker_defaults = array(
				'plugin_hygiene'    => true,
				'ai_visibility'     => true,
				'woocommerce_setup' => true,
			);

			$active_checkers = get_option( 'wtsa_active_checkers' );
			if ( is_array( $active_checkers ) ) {
				$merged = $active_checkers + $new_checker_defaults;
				if ( $merged !== $active_checkers ) {
					update_option( 'wtsa_active_checkers', $merged );
				}
			}

			// Fixes removed in 3.3 (docs/PLAN-3.3.md 3.2 / Appendix A4). Their
			// fixer code is gone, so the options switch nothing on any more -
			// but left behind they would still be listed in the deactivation
			// warning and would keep the premium optimizer loading on every
			// visitor request. Both builds run this (the optimizer's own
			// migration is premium-only).
			foreach ( self::removed_fix_options() as $removed_option ) {
				delete_option( $removed_option );
			}

			// Their undo records stay "active" with nothing behind them; close
			// them once here (the daily cleanup_expired() does the same).
			if ( class_exists( 'WTSA_Backup_Manager' ) ) {
				$backup_manager = new WTSA_Backup_Manager();
				$backup_manager->retire_removed_fix_records();
			}

			// Thresholds: add keys introduced by new checks without touching the
			// user's values, and move the two pre-3.3 asset-count defaults (10/15,
			// which fired on almost every store) to the new default of 25 unless
			// the user set something else.
			$thresholds = get_option( 'wtsa_thresholds' );
			if ( is_array( $thresholds ) ) {
				if ( version_compare( $current_version, '3.3.0', '<' ) ) {
					if ( isset( $thresholds['max_css_files'] ) && 10 === (int) $thresholds['max_css_files'] ) {
						$thresholds['max_css_files'] = 25;
					}
					if ( isset( $thresholds['max_js_files'] ) && 15 === (int) $thresholds['max_js_files'] ) {
						$thresholds['max_js_files'] = 25;
					}
				}
				$merged_thresholds = $thresholds + self::default_thresholds();
				if ( $merged_thresholds !== get_option( 'wtsa_thresholds' ) ) {
					update_option( 'wtsa_thresholds', $merged_thresholds );
				}
			}

			update_option( 'wtsa_version', WTSA_VERSION );
		}
	}

	/**
	 * Action slugs of fixes that were removed in 3.3 (docs/PLAN-3.3.md A4).
	 *
	 * Merged slugs (block_user_enum, remove_generator, ...) are not here: they
	 * are legacy actions of the fixer they were merged into and still resolve.
	 * Undo records of these actions point at code that no longer exists, so
	 * WTSA_Backup_Manager::retire_removed_fix_records() closes them and
	 * Applied & history labels them instead of offering an Undo.
	 *
	 * @since 3.3.0
	 *
	 * @return string[]
	 */
	public static function removed_fix_actions() {
		return array(
			'optimize_heartbeat',
			'disable_marketing_hub',
			'disable_password_meter',
			'add_html_lang',
			'optimize_global_styles',
			'conditional_block_css',
			'disable_cart_fragments_guests',
			'fix_mixed_content',
			'disable_heartbeat_frontend',
			'disable_comments_menu',
			'disable_admin_footer',
			'disable_dashicons_frontend',
		);
	}

	/**
	 * Options of fixes that were removed (3.3), including their legacy names.
	 *
	 * Deleted once by maybe_upgrade() and by uninstall.php.
	 *
	 * @since 3.3.0
	 *
	 * @return string[]
	 */
	public static function removed_fix_options() {
		return array(
			'wtsa_heartbeat_optimized',
			'wtsa_optimize_heartbeat',
			'wtsa_optimize_global_styles',
			'wtsa_ensure_html_lang',
			'wtsa_add_html_lang',
			'wtsa_conditional_block_css',
			'wtsa_wc_disable_cart_fragments_guests',
			'wtsa_disable_cart_fragments',
			'wtsa_wc_disable_password_meter',
			'wtsa_disable_password_meter',
			'wtsa_wc_disable_marketing_hub',
			'wtsa_disable_marketing_hub',
			'wtsa_disable_heartbeat_frontend',
			'wtsa_disable_comments_menu',
			'wtsa_disable_admin_footer',
			// Wave 2: the dashicons fixer was removed (the issue is guided).
			'wtsa_disable_dashicons_frontend',
		);
	}

	/**
	 * Whether the current user may change files that serve the whole server
	 * install: the root .htaccess (and the ones in wp-admin/, wp-content/,
	 * uploads/), wp-config.php, full backups/restores and database dumps.
	 *
	 * Single site: true - the capability checks of the calling screen and
	 * AJAX handler decide. Multisite: only a super admin, because those files
	 * are shared by every site in the network and a sub-site administrator
	 * must not be able to change them for everyone.
	 *
	 * @since 3.3.0
	 *
	 * @return bool
	 */
	public static function can_change_server_files() {
		$can = is_multisite() ? is_super_admin() : true;

		/**
		 * Filter whether the current user may change network-wide server files.
		 *
		 * @since 3.3.0
		 *
		 * @param bool $can Whether server files may be changed.
		 */
		return (bool) apply_filters( 'wtsa_can_change_server_files', $can );
	}

	/**
	 * Add custom cron intervals.
	 *
	 * @param array $schedules Existing cron schedules.
	 * @return array Modified schedules.
	 */
	public function add_cron_intervals( $schedules ) {
		// Biweekly (every 2 weeks).
		$schedules['wtsa_biweekly'] = array(
			'interval' => 14 * DAY_IN_SECONDS,
			'display'  => __( 'Every Two Weeks', 'technical-site-auditor' ),
		);

		// Monthly (30 days).
		$schedules['wtsa_monthly'] = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => __( 'Monthly', 'technical-site-auditor' ),
		);

		return $schedules;
	}

	/**
	 * Register cron schedules.
	 *
	 * @return void
	 */
	private function register_cron_schedules() {
		// Schedule backup cleanup if not already scheduled.
		if ( ! wp_next_scheduled( 'wtsa_cleanup_expired_backups' ) ) {
			wp_schedule_event( time(), 'daily', 'wtsa_cleanup_expired_backups' );
		}

		// Hook the cleanup function.
		add_action( 'wtsa_cleanup_expired_backups', array( $this, 'cleanup_expired_backups' ) );

		// Schedule log cleanup if not already scheduled.
		if ( ! wp_next_scheduled( 'wtsa_cleanup_logs' ) ) {
			wp_schedule_event( time(), 'daily', 'wtsa_cleanup_logs' );
		}

		// Hook the log cleanup function.
		add_action( 'wtsa_cleanup_logs', array( $this, 'cleanup_old_logs' ) );

		
	}

	/**
	 * Cleanup expired backups (cron callback).
	 *
	 * @return void
	 */
	public function cleanup_expired_backups() {
		// Load backup manager if needed.
		$backup_manager_file = WTSA_PLUGIN_DIR . 'includes/class-backup-manager.php';

		if ( file_exists( $backup_manager_file ) ) {
			require_once $backup_manager_file;

			if ( class_exists( 'WTSA_Backup_Manager' ) ) {
				$backup_manager = new WTSA_Backup_Manager();
				$backup_manager->cleanup_expired();
			}
		}

		

		// Remove any remaining stale full-backup records.
		if ( $this->database && method_exists( $this->database, 'cleanup_old_full_backups' ) ) {
			$this->database->cleanup_old_full_backups();
		}
	}

	/**
	 * Cleanup old log files (cron callback).
	 *
	 * @return void
	 */
	public function cleanup_old_logs() {
		if ( $this->logger ) {
			$this->logger->cleanup_old_logs();
		}
	}

	

	// =========================================================================
	// DEACTIVATION TRANSPARENCY
	// =========================================================================
	//
	// Most of what this plugin "fixes" is not written anywhere permanent. It is
	// a hook that a fixer file registers when its option is on: XML-RPC is
	// closed by an `xmlrpc_enabled` filter, the security headers are sent by a
	// `send_headers` callback, revisions are limited by a
	// `wp_revisions_to_keep` filter. Deactivate the plugin and every one of
	// those hooks is simply gone - XML-RPC answers again, the headers stop -
	// while the Fixes screen still lists them as fixed. That gap is what this
	// section closes.
	//
	// WHY THE NOTICE IS SHOWN BEFORE DEACTIVATION, NOT AFTER
	// ------------------------------------------------------
	// The obvious design - set a transient in register_deactivation_hook() and
	// render it from admin_notices - cannot work, and it is worth writing down
	// why so nobody re-implements it:
	//
	//   1. wp-admin/plugins.php calls deactivate_plugins(), which fires
	//      "deactivate_{$plugin}" (our hook). We are still loaded here.
	//   2. plugins.php then calls wp_redirect( 'plugins.php?deactivate=true' )
	//      and exit. No admin_notices hook ever runs in that request.
	//   3. On the redirected request the plugin is no longer in active_plugins,
	//      so WordPress does not load a single line of our code. There is
	//      nothing left to read the transient, and no callback to render it.
	//
	// The transient itself would survive perfectly well in the options table -
	// the reader is what disappears. So the information is delivered where the
	// user can still receive it: a confirmation on the plugins screen, printed
	// while the plugin is active, listing exactly what is about to stop.
	//
	// A short report is still written at deactivation. It is shown once if and
	// when the plugin is activated again, which is the only moment after a
	// deactivation that our code runs at all.

	/**
	 * Option holding the report written when the plugin is deactivated.
	 *
	 * Non-autoloaded; deleted as soon as it has been shown once.
	 *
	 * @var string
	 */
	const DEACTIVATION_REPORT_OPTION = 'wtsa_deactivation_report';

	/**
	 * Option-based fixes that stop applying the moment the plugin is inactive.
	 *
	 * Keyed by the option that switches the fix on. Everything here is a PHP
	 * hook registered at runtime - nothing in this list writes to a file, so
	 * nothing in this list survives deactivation.
	 *
	 * Derived from the fixer registry (3.3), so it cannot drift from the
	 * fixes that exist: every option of a registered fixer that
	 * WTSA_Runtime::fix_map() loads a hook for, plus the canonical option of
	 * the admin-only runtime fixes (get_optimizer_type() 'runtime' without a
	 * fix_map entry: welcome panel, update notices). The label is the
	 * fixer's own get_label().
	 *
	 * Not listed, by construction: .htaccess rules, wp-config.php edits and
	 * deleted files (real changes on disk that stay), the page-builder and
	 * WooCommerce settings fixes (they change the other plugin's settings,
	 * which persist) and one-time cleanups. The HSTS, security-header and
	 * PHP-version options ARE listed: they are only set when the fix chose
	 * PHP delivery, and that header stops with the plugin.
	 *
	 * @return array<string,string> Option name => human label.
	 */
	public static function option_fix_labels() {
		if ( ! class_exists( 'WTSA_Fixer_Manager' ) || ! class_exists( 'WTSA_Runtime' ) ) {
			return array();
		}

		$fix_map = WTSA_Runtime::fix_map();
		$labels  = array();

		foreach ( WTSA_Fixer_Manager::instance()->get_all() as $fixer ) {
			if ( $fixer->is_one_time_cleanup() ) {
				continue;
			}

			$canonical  = $fixer->get_option_name();
			$admin_hook = $canonical && ! isset( $fix_map[ $canonical ] ) && 'runtime' === $fixer->get_optimizer_type();

			foreach ( $fixer->get_state_option_names() as $option ) {
				if ( isset( $fix_map[ $option ] ) || ( $admin_hook && $option === $canonical ) ) {
					$labels[ $option ] = $fixer->get_label();
				}
			}
		}

		return $labels;
	}

	/**
	 * The option-based fixes that are applying right now.
	 *
	 * Reads the individual options rather than the wtsa_active_runtime_fixes
	 * cache: that cache only covers the frontend runtime map, while several of
	 * these fixes only ever act in wp-admin, and it is deleted during
	 * deactivation anyway.
	 *
	 * @return array<string,string> Option name => label, in label order.
	 */
	public static function get_applying_option_fixes() {
		$active = array();

		foreach ( self::option_fix_labels() as $option => $label ) {
			$value = get_option( $option, false );

			// A legacy option and its canonical successor share one label;
			// list the fix once.
			if ( ! empty( $value ) && 'no' !== $value && ! in_array( $label, $active, true ) ) {
				$active[ $option ] = $label;
			}
		}

		return $active;
	}

	/**
	 * Deactivation hook: record which option-based fixes just stopped applying.
	 *
	 * Runs inside the deactivation request, while the plugin is still loaded.
	 * The report is shown once if the plugin is activated again.
	 *
	 * @return void
	 */
	public static function on_deactivate() {
		$fixes = self::get_applying_option_fixes();

		if ( empty( $fixes ) ) {
			delete_option( self::DEACTIVATION_REPORT_OPTION );

			return;
		}

		update_option(
			self::DEACTIVATION_REPORT_OPTION,
			array(
				'time'  => time(),
				'fixes' => array_values( $fixes ),
			),
			false
		);
	}

	/**
	 * Show the deactivation report once, after the plugin has been activated
	 * again.
	 *
	 * @return void
	 */
	public function maybe_show_reactivation_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$report = get_option( self::DEACTIVATION_REPORT_OPTION, false );

		delete_option( self::DEACTIVATION_REPORT_OPTION );

		if ( ! is_array( $report ) || empty( $report['fixes'] ) || ! is_array( $report['fixes'] ) ) {
			return;
		}

		$when = ! empty( $report['time'] )
			? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $report['time'] )
			: '';

		$intro = '' !== $when
			? sprintf(
				/* translators: 1: number of fixes, 2: date and time of the deactivation */
				_n(
					'While Technical Site Auditor was deactivated (%2$s), %1$d fix stopped applying. It is applying again now.',
					'While Technical Site Auditor was deactivated (%2$s), %1$d fixes stopped applying. They are applying again now.',
					count( $report['fixes'] ),
					'technical-site-auditor'
				),
				count( $report['fixes'] ),
				$when
			)
			: sprintf(
				/* translators: %d: number of fixes */
				_n(
					'While Technical Site Auditor was deactivated, %d fix stopped applying. It is applying again now.',
					'While Technical Site Auditor was deactivated, %d fixes stopped applying. They are applying again now.',
					count( $report['fixes'] ),
					'technical-site-auditor'
				),
				count( $report['fixes'] )
			);
		?>
		<div class="notice notice-info is-dismissible">
			<p><?php echo esc_html( $intro ); ?></p>
			<p><?php echo esc_html( implode( ' - ', array_map( 'strval', $report['fixes'] ) ) ); ?></p>
			<p><?php esc_html_e( 'Changes written to files were never affected: .htaccess rules, wp-config.php edits and deleted files stayed in place the whole time.', 'technical-site-auditor' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Print the deactivation confirmation on the plugins screen.
	 *
	 * The plugins screen is the only place the user can still be reached
	 * before the plugin stops running - see the section comment above. The
	 * confirmation lists what is about to stop and what stays.
	 *
	 * @return void
	 */
	public function print_deactivation_warning() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$fixes = array_values( self::get_applying_option_fixes() );

		if ( empty( $fixes ) ) {
			// Nothing option-based is switched on, so nothing stops applying.
			return;
		}

		$total = count( $fixes );
		$shown = array_slice( $fixes, 0, 8 );

		$lines = array();

		$lines[] = sprintf(
			/* translators: %d: number of fixes */
			_n(
				'Deactivating Technical Site Auditor stops %d fix from being applied:',
				'Deactivating Technical Site Auditor stops %d fixes from being applied:',
				$total,
				'technical-site-auditor'
			),
			$total
		);
		$lines[] = '';

		foreach ( $shown as $label ) {
			$lines[] = '- ' . $label;
		}

		if ( $total > count( $shown ) ) {
			$lines[] = sprintf(
				/* translators: %d: number of further fixes */
				_n( '- and %d more', '- and %d more', $total - count( $shown ), 'technical-site-auditor' ),
				$total - count( $shown )
			);
		}

		$lines[] = '';
		$lines[] = __( 'These are PHP hooks, not stored changes. WordPress goes back to its default behaviour immediately, even though Fixes → Applied & history still lists them as active.', 'technical-site-auditor' );
		$lines[] = '';
		$lines[] = __( 'Changes written to files stay in place: .htaccess rules, wp-config.php edits and deleted files are not undone.', 'technical-site-auditor' );
		$lines[] = '';
		$lines[] = __( 'Deactivate anyway?', 'technical-site-auditor' );

		$data = array(
			'plugin'  => defined( 'WTSA_PLUGIN_BASENAME' ) ? WTSA_PLUGIN_BASENAME : '',
			'message' => implode( "\n", $lines ),
		);

		if ( '' === $data['plugin'] ) {
			return;
		}
		?>
		<script type="text/javascript">
		( function () {
			var wtsaDeactivation = <?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;

			var selector = 'tr[data-plugin="' + wtsaDeactivation.plugin.replace( /"/g, '\\"' ) + '"] .deactivate a';
			var links    = document.querySelectorAll( selector );

			Array.prototype.forEach.call( links, function ( link ) {
				link.addEventListener( 'click', function ( event ) {
					if ( ! window.confirm( wtsaDeactivation.message ) ) {
						event.preventDefault();
					}
				} );
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * Get all registered checkers.
	 *
	 * @return array Array of checker instances.
	 */
	public function get_checkers() {
		return $this->checkers;
	}

	/**
	 * Get active (enabled) checkers.
	 *
	 * @return array Array of active checker instances.
	 */
	public function get_active_checkers() {
		$active_settings = get_option( 'wtsa_active_checkers', array() );
		$active          = array();

		foreach ( $this->checkers as $slug => $checker ) {
			// Check if enabled in settings.
			if ( empty( $active_settings[ $slug ] ) ) {
				continue;
			}

			// Check if checker is available (e.g., WooCommerce checker needs WC).
			if ( method_exists( $checker, 'is_available' ) && ! $checker->is_available() ) {
				continue;
			}

			// Checkers that need premium infrastructure are not available here.
			if ( method_exists( $checker, 'requires_premium' ) && $checker->requires_premium() ) {
				continue;
			}
			

			$active[ $slug ] = $checker;
		}

		return $active;
	}

	/**
	 * Get a specific checker by slug.
	 *
	 * @param string $slug Checker slug.
	 * @return WTSA_Checker_Base|null Checker instance or null.
	 */
	public function get_checker( $slug ) {
		return isset( $this->checkers[ $slug ] ) ? $this->checkers[ $slug ] : null;
	}

	/**
	 * Get all registered modules.
	 *
	 * @return array Array of module instances.
	 */
	public function get_modules() {
		return $this->modules;
	}

	/**
	 * Get active (enabled) modules.
	 *
	 * @return array Array of active module instances.
	 */
	public function get_active_modules() {
		return $this->modules; // Only active modules are loaded.
	}

	/**
	 * Get a specific module by slug.
	 *
	 * @param string $slug Module slug.
	 * @return object|null Module instance or null.
	 */
	public function get_module( $slug ) {
		return isset( $this->modules[ $slug ] ) ? $this->modules[ $slug ] : null;
	}

	/**
	 * Get database instance.
	 *
	 * @return WTSA_Database Database instance.
	 */
	public function get_database() {
		return $this->database;
	}

	/**
	 * Get scanner instance.
	 *
	 * @return WTSA_Scanner Scanner instance.
	 */
	public function get_scanner() {
		if ( null === $this->scanner ) {
			$this->scanner = new WTSA_Scanner( $this->database );
		}

		return $this->scanner;
	}

	/**
	 * Get integrations instance.
	 *
	 * @return WTSA_Integrations Integrations instance.
	 */
	public function get_integrations() {
		return $this->integrations;
	}

	/**
	 * Get license instance.
	 *
	 * @return object|null License instance (null in the free build).
	 */
	public function get_license() {
		return $this->license;
	}

	/**
	 * Get admin instance.
	 *
	 * @return WTSA_Admin|null Admin instance or null if not in admin.
	 */
	public function get_admin() {
		return $this->admin;
	}

	/**
	 * Get fixer manager instance.
	 *
	 * @return WTSA_Fixer_Manager|null Fixer manager instance.
	 */
	public function get_fixer_manager() {
		return $this->fixer_manager;
	}

	/**
	 * Get updater instance.
	 *
	 * @return object|null Updater instance (null in the free build).
	 */
	public function get_updater() {
		return $this->updater;
	}

	/**
	 * Get logger instance.
	 *
	 * @return WTSA_Logger|null Logger instance.
	 */
	public function get_logger() {
		return $this->logger;
	}
}

// Deactivation transparency. Registered at file scope rather than from init()
// because deactivate_plugins() can be called by other code before `init` runs
// (a conflict handler on plugins_loaded, for example) and a deactivation hook
// that is not registered yet simply never fires. This file is required by the
// main plugin file on every request, so the callback is always in place.
if ( defined( 'WTSA_PLUGIN_FILE' ) ) {
	register_deactivation_hook( WTSA_PLUGIN_FILE, array( 'WTSA_Core', 'on_deactivate' ) );
}
