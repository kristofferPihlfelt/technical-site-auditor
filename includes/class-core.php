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
	 * License instance.
	 *
	 * @var WTSA_License|null
	 */
	private $license = null;

	/**
	 * Fixer manager instance.
	 *
	 * @var WTSA_Fixer_Manager|null
	 */
	private $fixer_manager = null;

	/**
	 * Updater instance.
	 *
	 * @var WTSA_Updater|null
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

		

		// Load checkers.
		$this->load_checkers();

		// Load modules (premium only).
		if ( wtsa_is_premium() ) {
			$this->load_modules();
		}

		// Initialize fixer manager (use singleton for consistency with Fix Registry).
		$this->fixer_manager = WTSA_Fixer_Manager::instance();

		// Initialize admin (if in admin area).
		if ( is_admin() ) {
			$this->admin = new WTSA_Admin();
			$this->admin->init();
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
	 * Load required classes.
	 *
	 * @return void
	 */
	private function load_classes() {
		$includes_dir = WTSA_PLUGIN_DIR . 'includes/';

		// Core classes.
		require_once $includes_dir . 'class-database.php';
		require_once $includes_dir . 'class-integrations.php';
		require_once $includes_dir . 'class-scanner.php';
		require_once $includes_dir . 'class-backup-manager.php';
		require_once $includes_dir . 'class-backup-detector.php';
		require_once $includes_dir . 'class-fixer-manager.php';
		require_once $includes_dir . 'class-fix-registry.php';
		require_once $includes_dir . 'class-fix-state.php';
		require_once $includes_dir . 'class-logger.php';
		require_once $includes_dir . 'class-issue-details.php';
		require_once $includes_dir . 'class-issue-classifier.php';

		

		// Fixer base class.
		require_once $includes_dir . 'fixers/class-fixer-base.php';

		// Htaccess manager and fixer (for auto-fix via .htaccess).
		require_once $includes_dir . 'class-htaccess-manager.php';
		require_once $includes_dir . 'fixers/class-fixer-htaccess.php';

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
		);

		foreach ( $checker_files as $slug => $file ) {
			$file_path = $checkers_dir . $file;

			// Skip if file doesn't exist yet (being built incrementally).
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
	 * Load all modules (premium only).
	 *
	 * @return void
	 */
	private function load_modules() {
		$modules_dir = WTSA_PLUGIN_DIR . 'includes/modules/';

		$module_files = array(
			'redirects'   => 'class-module-redirects.php',
			'meta'        => 'class-module-meta.php',
			'breadcrumbs' => 'class-module-breadcrumbs.php',
		);

		$module_classes = array(
			'redirects'   => 'WTSA_Module_Redirects',
			'meta'        => 'WTSA_Module_Meta',
			'breadcrumbs' => 'WTSA_Module_Breadcrumbs',
		);

		$enabled_modules = get_option( 'wtsa_modules', array() );

		foreach ( $module_files as $slug => $file ) {
			$file_path = $modules_dir . $file;

			// Skip if file doesn't exist yet.
			if ( ! file_exists( $file_path ) ) {
				continue;
			}

			// Only load if module is enabled.
			if ( empty( $enabled_modules[ $slug ] ) ) {
				continue;
			}

			require_once $file_path;

			$class = $module_classes[ $slug ];

			if ( class_exists( $class ) ) {
				$module = new $class();

				// Check for conflicts before initializing.
				if ( method_exists( $module, 'has_conflict' ) && $module->has_conflict() ) {
					continue;
				}

				$this->modules[ $slug ] = $module;

				if ( method_exists( $module, 'init' ) ) {
					$module->init();
				}
			}
		}

		/**
		 * Allow adding custom modules.
		 *
		 * @param array $modules Registered modules.
		 */
		$this->modules = apply_filters( 'wtsa_modules', $this->modules );
	}

	/**
	 * Check for and run database upgrades.
	 *
	 * @return void
	 */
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

		// Check plugin version for other upgrades.
		$current_version = get_option( 'wtsa_version', '0' );

		if ( version_compare( $current_version, WTSA_VERSION, '<' ) ) {
			// Run any version-specific upgrades here.
			update_option( 'wtsa_version', WTSA_VERSION );
		}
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

		// Scheduled scan (premium only).
		if ( wtsa_is_premium() ) {
			add_action( 'wtsa_scheduled_scan', array( $this, 'run_scheduled_scan' ) );
		}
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

	/**
	 * Run scheduled scan (cron callback, premium only).
	 *
	 * @return void
	 */
	public function run_scheduled_scan() {
		if ( ! wtsa_is_premium() ) {
			return;
		}

		$scanner = $this->get_scanner();

		if ( $scanner ) {
			$scan_id = $scanner->start();

			// Process in batches until complete.
			$max_batches = 1000; // Safety limit.
			$batch_count = 0;

			while ( $batch_count < $max_batches ) {
				$progress = $scanner->process_batch( $scan_id );

				if ( 'completed' === $progress['status'] || 'failed' === $progress['status'] ) {
					break;
				}

				++$batch_count;
			}

			// Send notification if enabled.
			$schedule = get_option( 'wtsa_schedule', array() );

			if ( ! empty( $schedule['notify'] ) ) {
				// Check if we should only notify when issues are found.
				if ( ! empty( $schedule['notify_only_issues'] ) ) {
					$counts = $this->database->get_issue_counts( $scan_id );
					if ( $counts['total'] > 0 ) {
						$this->send_scan_notification( $scan_id );
					}
				} else {
					$this->send_scan_notification( $scan_id );
				}
			}
		}
	}

	/**
	 * Send scan completion notification email.
	 *
	 * @param int $scan_id Scan ID.
	 * @return void
	 */
	private function send_scan_notification( $scan_id ) {
		$schedule = get_option( 'wtsa_schedule', array() );
		$email    = ! empty( $schedule['email'] ) ? $schedule['email'] : get_option( 'admin_email' );

		$scan   = $this->database->get_scan( $scan_id );
		$counts = $this->database->get_issue_counts( $scan_id );

		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] Site Audit Complete', 'technical-site-auditor' ),
			get_bloginfo( 'name' )
		);

		$message = sprintf(
			/* translators: 1: total issues, 2: critical issues, 3: warnings, 4: notices */
			__( "Site audit completed.\n\nTotal issues found: %1\$d\n- Critical: %2\$d\n- Warnings: %3\$d\n- Notices: %4\$d\n\nView results: %5\$s", 'technical-site-auditor' ),
			$counts['total'],
			$counts['critical'],
			$counts['warning'],
			$counts['notice'],
			wtsa_admin_url( 'issues' )
		);

		wp_mail( $email, $subject, $message );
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

			// Check if premium required.
			if ( method_exists( $checker, 'requires_premium' ) && $checker->requires_premium() && ! wtsa_is_premium() ) {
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
	 * @return WTSA_License License instance.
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
	 * @return WTSA_Updater|null Updater instance.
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
