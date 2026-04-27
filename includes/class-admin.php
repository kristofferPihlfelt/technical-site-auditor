<?php
/**
 * Admin class.
 *
 * Handles admin menu, views, assets, and AJAX.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Admin class.
 *
 * Manages the admin interface.
 */
class WTSA_Admin {

	/**
	 * Admin page hook suffix.
	 *
	 * @var string
	 */
	private $hook_suffix;

	/**
	 * Initialize admin.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// AJAX handlers - Core (free version).
		add_action( 'wp_ajax_wtsa_start_scan', array( $this, 'ajax_start_scan' ) );
		add_action( 'wp_ajax_wtsa_get_progress', array( $this, 'ajax_get_progress' ) );
		add_action( 'wp_ajax_wtsa_cancel_scan', array( $this, 'ajax_cancel_scan' ) );
		add_action( 'wp_ajax_wtsa_save_settings', array( $this, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_wtsa_mark_fixed', array( $this, 'ajax_mark_fixed' ) );
		add_action( 'wp_ajax_wtsa_mark_ignored', array( $this, 'ajax_mark_ignored' ) );
		add_action( 'wp_ajax_wtsa_bulk_ignore', array( $this, 'ajax_bulk_ignore' ) );
		add_action( 'wp_ajax_wtsa_bulk_fix', array( $this, 'ajax_bulk_fix' ) );
		add_action( 'wp_ajax_wtsa_mark_unignored', array( $this, 'ajax_mark_unignored' ) );
		add_action( 'wp_ajax_wtsa_bulk_unignore', array( $this, 'ajax_bulk_unignore' ) );
		add_action( 'wp_ajax_wtsa_mark_unfixed', array( $this, 'ajax_mark_unfixed' ) );
		add_action( 'wp_ajax_wtsa_bulk_unfixed', array( $this, 'ajax_bulk_unfixed' ) );
		add_action( 'wp_ajax_wtsa_export_issues', array( $this, 'ajax_export_issues' ) );
		add_action( 'wp_ajax_wtsa_cleanup_optimizations', array( $this, 'ajax_cleanup_optimizations' ) );

		// Debug log handlers (free version).
		add_action( 'wp_ajax_wtsa_clear_log', array( $this, 'ajax_clear_log' ) );
		add_action( 'wp_ajax_wtsa_download_log', array( $this, 'ajax_download_log' ) );

		
	}

	/**
	 * Add admin menu.
	 *
	 * Simplified menu structure:
	 * - Dashboard: Overview
	 * - Audit: Scan + Issues (tabs)
	 * - Optimize: Optimizations + Fixes + Modules (tabs)
	 * - Settings: Settings + License (tabs)
	 * - Backups: Full backups
	 * - Help: Documentation & Support
	 *
	 * @return void
	 */
	public function add_menu() {
		$this->hook_suffix = add_menu_page(
			__( 'Site Auditor', 'technical-site-auditor' ),
			__( 'Site Auditor', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-dashboard',
			array( $this, 'render_dashboard' ),
			'dashicons-search',
			80
		);

		// Dashboard.
		add_submenu_page(
			'wtsa-dashboard',
			__( 'Dashboard', 'technical-site-auditor' ),
			__( 'Dashboard', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-dashboard',
			array( $this, 'render_dashboard' )
		);

		// Audit (Scan + Issues).
		add_submenu_page(
			'wtsa-dashboard',
			__( 'Audit', 'technical-site-auditor' ),
			__( 'Audit', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-audit',
			array( $this, 'render_audit' )
		);

		// Optimize (Optimizations + Fixes + Modules).
		add_submenu_page(
			'wtsa-dashboard',
			__( 'Optimize', 'technical-site-auditor' ),
			__( 'Optimize', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-optimize',
			array( $this, 'render_optimize' )
		);

		// Settings (Settings + License).
		add_submenu_page(
			'wtsa-dashboard',
			__( 'Settings', 'technical-site-auditor' ),
			__( 'Settings', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-settings',
			array( $this, 'render_settings_combined' )
		);

		

		// Help (Documentation & Support).
		add_submenu_page(
			'wtsa-dashboard',
			__( 'Help', 'technical-site-auditor' ),
			__( 'Help', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-help',
			array( $this, 'render_help' )
		);

		// Hidden pages for backward compatibility (no menu entry).
		// Use empty string instead of null for PHP 8.1+ compatibility.
		add_submenu_page(
			'', // Hidden from menu.
			__( 'Run Scan', 'technical-site-auditor' ),
			__( 'Run Scan', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-scan',
			array( $this, 'render_scan' )
		);

		add_submenu_page(
			'',
			__( 'Issues', 'technical-site-auditor' ),
			__( 'Issues', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-issues',
			array( $this, 'render_issues' )
		);

		add_submenu_page(
			'',
			__( 'Fixes', 'technical-site-auditor' ),
			__( 'Fixes', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-fixes',
			array( $this, 'render_fixes' )
		);

		add_submenu_page(
			'',
			__( 'Optimizations', 'technical-site-auditor' ),
			__( 'Optimizations', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-optimizations',
			array( $this, 'render_optimizations' )
		);

		add_submenu_page(
			'',
			__( 'Modules', 'technical-site-auditor' ),
			__( 'Modules', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-modules',
			array( $this, 'render_modules' )
		);

		add_submenu_page(
			'',
			__( 'License', 'technical-site-auditor' ),
			__( 'License', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-license',
			array( $this, 'render_license' )
		);

		add_submenu_page(
			'',
			__( 'Documentation', 'technical-site-auditor' ),
			__( 'Docs', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-docs',
			array( $this, 'render_docs' )
		);
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		// Only load on our pages.
		if ( strpos( $hook, 'wtsa-' ) === false && $hook !== $this->hook_suffix ) {
			return;
		}

		// CSS.
		wp_enqueue_style(
			'wtsa-admin',
			WTSA_PLUGIN_URL . 'admin/css/wtsa-admin.css',
			array(),
			WTSA_VERSION
		);

		// JS.
		wp_enqueue_script(
			'wtsa-admin',
			WTSA_PLUGIN_URL . 'admin/js/wtsa-admin.js',
			array( 'jquery' ),
			WTSA_VERSION,
			true
		);

		// Localize script.
		wp_localize_script(
			'wtsa-admin',
			'wtsaAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'wtsa_admin_nonce' ),
				'isPremium' => wtsa_is_premium(),
				'strings'   => array(
					// General.
					'scanning'            => __( 'Scanning...', 'technical-site-auditor' ),
					'complete'            => __( 'Scan complete!', 'technical-site-auditor' ),
					'error'               => __( 'An error occurred.', 'technical-site-auditor' ),
					'confirm'             => __( 'Are you sure?', 'technical-site-auditor' ),
					'saving'              => __( 'Saving...', 'technical-site-auditor' ),
					'saved'               => __( 'Settings saved!', 'technical-site-auditor' ),
					'activating'          => __( 'Activating...', 'technical-site-auditor' ),
					'deactivating'        => __( 'Deactivating...', 'technical-site-auditor' ),
					'premiumRequired'     => __( 'Premium required', 'technical-site-auditor' ),
					'noIssues'            => __( 'No issues found.', 'technical-site-auditor' ),
					'requestFailed'       => __( 'Request failed.', 'technical-site-auditor' ),
					'requestFailedRetry'  => __( 'Request failed. Please try again.', 'technical-site-auditor' ),
					'processing'          => __( 'Processing...', 'technical-site-auditor' ),
					'errorOccurred'       => __( 'Error occurred.', 'technical-site-auditor' ),
					'enable'              => __( 'Enable', 'technical-site-auditor' ),
					'disable'             => __( 'Disable', 'technical-site-auditor' ),
					// Backups.
					'backupStarting'      => __( 'Starting backup...', 'technical-site-auditor' ),
					'backupProcessing'    => __( 'Processing backup...', 'technical-site-auditor' ),
					'backupComplete'      => __( 'Backup completed!', 'technical-site-auditor' ),
					'backupFailed'        => __( 'Backup failed.', 'technical-site-auditor' ),
					'restoreStarting'     => __( 'Starting restore...', 'technical-site-auditor' ),
					'restoreProcessing'   => __( 'Restoring...', 'technical-site-auditor' ),
					'restoreComplete'     => __( 'Restore completed!', 'technical-site-auditor' ),
					'restoreFailed'       => __( 'Restore failed.', 'technical-site-auditor' ),
					'confirmRestore'      => __( 'Are you sure you want to restore this backup? This will overwrite current data.', 'technical-site-auditor' ),
					'confirmDelete'       => __( 'Are you sure you want to delete this backup?', 'technical-site-auditor' ),
					// Optimizations.
					'optimizationEnabled' => __( 'Optimization enabled.', 'technical-site-auditor' ),
					'optimizationDisabled' => __( 'Optimization disabled.', 'technical-site-auditor' ),
					'presetApplied'       => __( 'Preset applied.', 'technical-site-auditor' ),
					'optimizationsReset'  => __( 'All optimizations reset.', 'technical-site-auditor' ),
					'applyPreset'         => __( 'Apply this preset? This will activate multiple optimizations.', 'technical-site-auditor' ),
					'applying'            => __( 'Applying...', 'technical-site-auditor' ),
					'resetAll'            => __( 'Reset ALL optimizations? This will deactivate everything that can be deactivated.', 'technical-site-auditor' ),
					'deactivate'          => __( 'Deactivate', 'technical-site-auditor' ),
					'deactivateOpt'       => __( 'Deactivate this optimization?', 'technical-site-auditor' ),
					'noOptimizations'     => __( 'No optimizations to deactivate.', 'technical-site-auditor' ),
					'deactivateAllConfirm' => __( 'Deactivate ALL active optimizations? This will undo:', 'technical-site-auditor' ),
					'deactivatingAll'     => __( 'Deactivating all...', 'technical-site-auditor' ),
					'deactivateAll'       => __( 'Deactivate All', 'technical-site-auditor' ),
					// Fixes/Undo.
					'hideDetails'         => __( 'Hide details', 'technical-site-auditor' ),
					'undoFix'             => __( 'Undo this fix? The original setting will be restored.', 'technical-site-auditor' ),
					'undoing'             => __( 'Undoing...', 'technical-site-auditor' ),
					'fixReverted'         => __( 'Fix reverted successfully.', 'technical-site-auditor' ),
					'failedRevert'        => __( 'Failed to revert fix.', 'technical-site-auditor' ),
					'undoAllFixes'        => __( 'Undo ALL applied fixes? This will revert:', 'technical-site-auditor' ),
					'areYouSure'          => __( 'Are you sure?', 'technical-site-auditor' ),
					'allFixesReverted'    => __( 'All fixes reverted successfully.', 'technical-site-auditor' ),
					'failedRevertFixes'   => __( 'Failed to revert fixes.', 'technical-site-auditor' ),
					'undo'                => __( 'Undo', 'technical-site-auditor' ),
					'undoAll'             => __( 'Undo All', 'technical-site-auditor' ),
					'undoingAll'          => __( 'Undoing all...', 'technical-site-auditor' ),
					'reverting'           => __( 'Reverting...', 'technical-site-auditor' ),
					// Redirects.
					'addRedirect'         => __( 'Add Redirect', 'technical-site-auditor' ),
					'editRedirect'        => __( 'Edit Redirect', 'technical-site-auditor' ),
					'saveRedirect'        => __( 'Save Redirect', 'technical-site-auditor' ),
					'errorSavingRedirect' => __( 'Error saving redirect.', 'technical-site-auditor' ),
					'deleteRedirect'      => __( 'Delete this redirect?', 'technical-site-auditor' ),
					'errorDeletingRedirect' => __( 'Error deleting redirect.', 'technical-site-auditor' ),
					'selectActionItems'   => __( 'Select an action and items.', 'technical-site-auditor' ),
					'deleteSelected'      => __( 'Delete selected redirects?', 'technical-site-auditor' ),
					'testing'             => __( 'Testing...', 'technical-site-auditor' ),
					'noRedirectFound'     => __( 'No redirect found', 'technical-site-auditor' ),
					'importing'           => __( 'Importing...', 'technical-site-auditor' ),
					'imported'            => __( 'Imported:', 'technical-site-auditor' ),
					'skipped'             => __( 'Skipped:', 'technical-site-auditor' ),
					'errors'              => __( 'Errors:', 'technical-site-auditor' ),
					'importFailed'        => __( 'Import failed.', 'technical-site-auditor' ),
					'import'              => __( 'Import', 'technical-site-auditor' ),
				),
			)
		);
	}

	/**
	 * Render dashboard page.
	 *
	 * @return void
	 */
	public function render_dashboard() {
		$this->render_view( 'dashboard' );
	}

	/**
	 * Render scan page.
	 *
	 * @return void
	 */
	public function render_scan() {
		$this->render_view( 'scan' );
	}

	/**
	 * Render issues page.
	 *
	 * @return void
	 */
	public function render_issues() {
		$this->render_view( 'issues' );
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public function render_settings() {
		$this->render_view( 'settings' );
	}

	/**
	 * Render modules page.
	 *
	 * @return void
	 */
	public function render_modules() {
		$this->render_view( 'modules' );
	}

	/**
	 * Render fixes page.
	 *
	 * @return void
	 */
	public function render_fixes() {
		$this->render_view( 'fixes' );
	}

	/**
	 * Render license page.
	 *
	 * @return void
	 */
	public function render_license() {
		$this->render_view( 'license' );
	}

	/**
	 * Render backups page.
	 *
	 * @return void
	 */
	public function render_backups() {
		$this->render_view( 'backups' );
	}

	/**
	 * Render documentation & support page.
	 *
	 * @return void
	 */
	public function render_docs() {
		$this->render_view( 'docs' );
	}

	/**
	 * Render optimizations page.
	 *
	 * @return void
	 */
	public function render_optimizations() {
		$this->render_view( 'optimizations' );
	}

	/**
	 * Render combined Audit page (Scan + Issues).
	 *
	 * @return void
	 */
	public function render_audit() {
		$this->render_view( 'audit' );
	}

	/**
	 * Render combined Optimize page (Optimizations + Fixes + Modules).
	 *
	 * @return void
	 */
	public function render_optimize() {
		$this->render_view( 'optimize' );
	}

	/**
	 * Render combined Settings page (Settings + License).
	 *
	 * @return void
	 */
	public function render_settings_combined() {
		$this->render_view( 'settings-combined' );
	}

	/**
	 * Render Help page (Documentation & Support).
	 *
	 * @return void
	 */
	public function render_help() {
		$this->render_view( 'help' );
	}

	/**
	 * Render a view file.
	 *
	 * @param string $view View name (without .php).
	 * @return void
	 */
	private function render_view( $view ) {
		$file = WTSA_PLUGIN_DIR . 'admin/views/' . $view . '.php';

		if ( file_exists( $file ) ) {
			// Make variables available to view.
			$database     = WTSA_Core::instance()->get_database();
			$integrations = WTSA_Core::instance()->get_integrations();
			$license      = WTSA_Core::instance()->get_license();

			include $file;
		} else {
			echo '<div class="wrap"><h1>' . esc_html( ucfirst( $view ) ) . '</h1>';
			echo '<p>' . esc_html__( 'View file not found.', 'technical-site-auditor' ) . '</p></div>';
		}
	}

	// =========================================================================
	// AJAX HANDLERS
	// =========================================================================

	/**
	 * Verify AJAX request.
	 *
	 * @return void Dies on failure.
	 */
	private function verify_ajax() {
		check_ajax_referer( 'wtsa_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'technical-site-auditor' ) ) );
		}
	}

	/**
	 * AJAX: Start a scan.
	 *
	 * @return void
	 */
	public function ajax_start_scan() {
		$this->verify_ajax();

		$scanner = WTSA_Core::instance()->get_scanner();
		$scan_id = $scanner->start();

		wp_send_json_success(
			array(
				'scan_id' => $scan_id,
				'message' => __( 'Scan started.', 'technical-site-auditor' ),
			)
		);
	}

	/**
	 * AJAX: Get scan progress and process batch.
	 *
	 * @return void
	 */
	public function ajax_get_progress() {
		$this->verify_ajax();

		$scan_id = isset( $_POST['scan_id'] ) ? absint( $_POST['scan_id'] ) : 0;

		if ( ! $scan_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid scan ID.', 'technical-site-auditor' ) ) );
		}

		try {
			$scanner  = WTSA_Core::instance()->get_scanner();
			$progress = $scanner->process_batch( $scan_id );

			wp_send_json_success( $progress );
		} catch ( Exception $e ) {
			// Return current progress on error so scan can continue.
			$database = WTSA_Core::instance()->get_database();
			$scan     = $database->get_scan( $scan_id );

			if ( $scan ) {
				$scanned = (int) $scan['scanned_urls'];
				$total   = (int) $scan['total_urls'];

				wp_send_json_success(
					array(
						'status'       => 'running',
						'scanned_urls' => $scanned,
						'total_urls'   => $total,
						'issues_found' => (int) $scan['issues_found'],
						'progress'     => $total > 0 ? round( ( $scanned / $total ) * 100 ) : 0,
						'error'        => $e->getMessage(),
					)
				);
			}

			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
	}

	/**
	 * AJAX: Cancel a scan.
	 *
	 * @return void
	 */
	public function ajax_cancel_scan() {
		$this->verify_ajax();

		$scan_id = isset( $_POST['scan_id'] ) ? absint( $_POST['scan_id'] ) : 0;

		if ( ! $scan_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid scan ID.', 'technical-site-auditor' ) ) );
		}

		$scanner = WTSA_Core::instance()->get_scanner();
		$result  = $scanner->cancel( $scan_id );

		if ( $result ) {
			wp_send_json_success( array( 'message' => __( 'Scan cancelled.', 'technical-site-auditor' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Could not cancel scan.', 'technical-site-auditor' ) ) );
		}
	}

	/**
	 * AJAX: Save settings.
	 *
	 * @return void
	 */
	public function ajax_save_settings() {
		$this->verify_ajax();

		$settings = isset( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		// Sanitize settings.
		$sanitized = array();

		// Post types.
		if ( isset( $settings['scan_post_types'] ) ) {
			$sanitized['scan_post_types'] = array_map( 'sanitize_key', (array) $settings['scan_post_types'] );
		}

		// Taxonomies.
		if ( isset( $settings['scan_taxonomies'] ) ) {
			$sanitized['scan_taxonomies'] = array_map( 'sanitize_key', (array) $settings['scan_taxonomies'] );
		}

		// Scan authors.
		if ( isset( $settings['scan_authors'] ) ) {
			$sanitized['scan_authors'] = (bool) $settings['scan_authors'];
		}

		// Batch size.
		if ( isset( $settings['batch_size'] ) ) {
			$sanitized['batch_size'] = absint( $settings['batch_size'] );
			$sanitized['batch_size'] = max( 5, min( 50, $sanitized['batch_size'] ) );
		}

		// Request timeout.
		if ( isset( $settings['request_timeout'] ) ) {
			$sanitized['request_timeout'] = absint( $settings['request_timeout'] );
			$sanitized['request_timeout'] = max( 5, min( 60, $sanitized['request_timeout'] ) );
		}

		// Exclude URLs.
		if ( isset( $settings['exclude_urls'] ) ) {
			$exclude_urls_raw = sanitize_textarea_field( $settings['exclude_urls'] );
			$exclude_urls     = array_filter( array_map( 'trim', explode( "\n", $exclude_urls_raw ) ) );
			$sanitized['exclude_urls'] = $exclude_urls;
		}

		// Delete data on uninstall.
		$sanitized['delete_data_on_uninstall'] = ! empty( $settings['delete_data_on_uninstall'] );

		// Debug logging settings.
		$sanitized['debug_logging'] = ! empty( $settings['debug_logging'] );

		if ( isset( $settings['debug_log_days'] ) ) {
			$sanitized['debug_log_days'] = absint( $settings['debug_log_days'] );
			$sanitized['debug_log_days'] = max( 1, min( 30, $sanitized['debug_log_days'] ) );
		}

		if ( isset( $settings['debug_log_max_size'] ) ) {
			$sanitized['debug_log_max_size'] = absint( $settings['debug_log_max_size'] );
			$sanitized['debug_log_max_size'] = max( 1, min( 50, $sanitized['debug_log_max_size'] ) );
		}

		// Merge with existing settings.
		$current   = get_option( 'wtsa_settings', array() );
		$sanitized = array_merge( $current, $sanitized );

		update_option( 'wtsa_settings', $sanitized );

		// Handle thresholds.
		if ( isset( $_POST['thresholds'] ) && is_array( $_POST['thresholds'] ) ) {
			$thresholds = wp_unslash( $_POST['thresholds'] );
			$current_thresholds = get_option( 'wtsa_thresholds', array() );

			foreach ( $thresholds as $key => $value ) {
				$key = sanitize_key( $key );
				$current_thresholds[ $key ] = absint( $value );
			}

			update_option( 'wtsa_thresholds', $current_thresholds );
		}

		// Handle active checkers.
		if ( isset( $_POST['active_checkers'] ) && is_array( $_POST['active_checkers'] ) ) {
			$checkers = wp_unslash( $_POST['active_checkers'] );
			$sanitized_checkers = array();

			foreach ( $checkers as $slug => $enabled ) {
				$slug = sanitize_key( $slug );
				$sanitized_checkers[ $slug ] = (bool) $enabled;
			}

			update_option( 'wtsa_active_checkers', $sanitized_checkers );
		}

		// Handle scheduled scans (premium only).
		if ( wtsa_is_premium() && isset( $_POST['schedule'] ) && is_array( $_POST['schedule'] ) ) {
			$schedule = wp_unslash( $_POST['schedule'] );
			$old_schedule = get_option( 'wtsa_schedule', array() );

			$sanitized_schedule = array(
				'enabled'            => ! empty( $schedule['enabled'] ),
				'frequency'          => isset( $schedule['frequency'] ) ? sanitize_key( $schedule['frequency'] ) : 'weekly',
				'hour'               => isset( $schedule['hour'] ) ? absint( $schedule['hour'] ) : 3,
				'notify'             => ! empty( $schedule['notify'] ),
				'email'              => isset( $schedule['email'] ) ? sanitize_email( $schedule['email'] ) : '',
				'notify_only_issues' => ! empty( $schedule['notify_only_issues'] ),
			);

			// Validate frequency.
			$valid_frequencies = array( 'daily', 'weekly', 'biweekly', 'monthly' );
			if ( ! in_array( $sanitized_schedule['frequency'], $valid_frequencies, true ) ) {
				$sanitized_schedule['frequency'] = 'weekly';
			}

			// Validate hour (0-23).
			$sanitized_schedule['hour'] = max( 0, min( 23, $sanitized_schedule['hour'] ) );

			update_option( 'wtsa_schedule', $sanitized_schedule );

			// Update cron schedule.
			$this->update_scan_schedule( $sanitized_schedule, $old_schedule );
		}

		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'technical-site-auditor' ) ) );
	}

	/**
	 * AJAX: Mark issue as fixed.
	 *
	 * @return void
	 */
	public function ajax_mark_fixed() {
		$this->verify_ajax();

		$issue_id = isset( $_POST['issue_id'] ) ? absint( $_POST['issue_id'] ) : 0;

		if ( ! $issue_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid issue ID.', 'technical-site-auditor' ) ) );
		}

		$database = WTSA_Core::instance()->get_database();
		$result   = $database->mark_fixed( $issue_id );

		if ( $result ) {
			wp_send_json_success( array( 'message' => __( 'Issue marked as fixed.', 'technical-site-auditor' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Could not update issue.', 'technical-site-auditor' ) ) );
		}
	}

	/**
	 * AJAX: Mark issue as ignored.
	 *
	 * @return void
	 */
	public function ajax_mark_ignored() {
		$this->verify_ajax();

		$issue_id = isset( $_POST['issue_id'] ) ? absint( $_POST['issue_id'] ) : 0;

		if ( ! $issue_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid issue ID.', 'technical-site-auditor' ) ) );
		}

		$database = WTSA_Core::instance()->get_database();
		$result   = $database->mark_ignored( $issue_id );

		if ( $result ) {
			wp_send_json_success( array( 'message' => __( 'Issue ignored.', 'technical-site-auditor' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Could not update issue.', 'technical-site-auditor' ) ) );
		}
	}

	/**
	 * AJAX: Mark single issue as unignored (restore).
	 *
	 * @return void
	 */
	public function ajax_mark_unignored() {
		$this->verify_ajax();

		$issue_id = isset( $_POST['issue_id'] ) ? absint( $_POST['issue_id'] ) : 0;

		if ( ! $issue_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid issue ID.', 'technical-site-auditor' ) ) );
		}

		$database = WTSA_Core::instance()->get_database();
		$result   = $database->mark_unignored( $issue_id );

		if ( $result ) {
			wp_send_json_success( array( 'message' => __( 'Issue restored.', 'technical-site-auditor' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Could not restore issue.', 'technical-site-auditor' ) ) );
		}
	}

	/**
	 * AJAX: Bulk restore ignored issues.
	 *
	 * @return void
	 */
	public function ajax_bulk_unignore() {
		$this->verify_ajax();

		$issue_ids = isset( $_POST['issue_ids'] ) ? array_map( 'absint', (array) $_POST['issue_ids'] ) : array();

		if ( empty( $issue_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No issues selected.', 'technical-site-auditor' ) ) );
		}

		$database = WTSA_Core::instance()->get_database();
		$count    = 0;

		foreach ( $issue_ids as $id ) {
			if ( $database->mark_unignored( $id ) ) {
				++$count;
			}
		}

		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d: number of issues */
				_n( '%d issue restored.', '%d issues restored.', $count, 'technical-site-auditor' ),
				$count
			),
			'count'   => $count,
		) );
	}

	/**
	 * AJAX: Bulk mark issues as fixed.
	 *
	 * @return void
	 */
	public function ajax_bulk_fix() {
		$this->verify_ajax();

		$issue_ids = isset( $_POST['issue_ids'] ) ? array_map( 'absint', (array) $_POST['issue_ids'] ) : array();

		if ( empty( $issue_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No issues selected.', 'technical-site-auditor' ) ) );
		}

		$database = WTSA_Core::instance()->get_database();
		$count    = $database->mark_fixed_bulk( $issue_ids );

		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d: number of issues */
				_n( '%d issue marked as fixed.', '%d issues marked as fixed.', $count, 'technical-site-auditor' ),
				$count
			),
			'count'   => $count,
		) );
	}

	/**
	 * AJAX: Bulk ignore issues.
	 *
	 * @return void
	 */
	public function ajax_bulk_ignore() {
		$this->verify_ajax();

		$issue_ids = isset( $_POST['issue_ids'] ) ? array_map( 'absint', (array) $_POST['issue_ids'] ) : array();

		if ( empty( $issue_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No issues selected.', 'technical-site-auditor' ) ) );
		}

		$database = WTSA_Core::instance()->get_database();
		$count    = $database->mark_ignored_bulk( $issue_ids );

		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d: number of issues */
				_n( '%d issue ignored.', '%d issues ignored.', $count, 'technical-site-auditor' ),
				$count
			),
			'count'   => $count,
		) );
	}

	/**
	 * AJAX: Mark single issue as unfixed (reopen).
	 *
	 * @return void
	 */
	public function ajax_mark_unfixed() {
		$this->verify_ajax();

		$issue_id = isset( $_POST['issue_id'] ) ? absint( $_POST['issue_id'] ) : 0;

		if ( ! $issue_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid issue ID.', 'technical-site-auditor' ) ) );
		}

		$database = WTSA_Core::instance()->get_database();
		$result   = $database->mark_unfixed( $issue_id );

		if ( $result ) {
			wp_send_json_success( array( 'message' => __( 'Issue reopened.', 'technical-site-auditor' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Could not reopen issue.', 'technical-site-auditor' ) ) );
		}
	}

	/**
	 * AJAX: Bulk reopen fixed issues.
	 *
	 * @return void
	 */
	public function ajax_bulk_unfixed() {
		$this->verify_ajax();

		$issue_ids = isset( $_POST['issue_ids'] ) ? array_map( 'absint', (array) $_POST['issue_ids'] ) : array();

		if ( empty( $issue_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No issues selected.', 'technical-site-auditor' ) ) );
		}

		$database = WTSA_Core::instance()->get_database();
		$count    = 0;

		foreach ( $issue_ids as $id ) {
			if ( $database->mark_unfixed( $id ) ) {
				++$count;
			}
		}

		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d: number of issues */
				_n( '%d issue reopened.', '%d issues reopened.', $count, 'technical-site-auditor' ),
				$count
			),
			'count'   => $count,
		) );
	}

	/**
	 * AJAX: Activate license.
	 *
	 * @return void
	 */
	public function ajax_activate_license() {
		$this->verify_ajax();

		$key = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';

		$license = WTSA_Core::instance()->get_license();
		$result  = $license->activate( $key );

		if ( $result['success'] ) {
			wp_send_json_success( $result );
		} else {
			wp_send_json_error( $result );
		}
	}

	/**
	 * AJAX: Deactivate license.
	 *
	 * @return void
	 */
	public function ajax_deactivate_license() {
		$this->verify_ajax();

		$license = WTSA_Core::instance()->get_license();
		$result  = $license->deactivate();

		if ( $result['success'] ) {
			wp_send_json_success( $result );
		} else {
			wp_send_json_error( $result );
		}
	}

	/**
	 * AJAX: Apply a fix.
	 *
	 * @return void
	 */
	public function ajax_apply_fix() {
		$this->verify_ajax();

		// Premium check.
		if ( ! wtsa_is_premium() ) {
			wp_send_json_error( __( 'Premium required for auto-fix.', 'technical-site-auditor' ) );
		}

		$fix_action = isset( $_POST['fix_action'] ) ? sanitize_key( $_POST['fix_action'] ) : '';

		if ( empty( $fix_action ) ) {
			wp_send_json_error( __( 'Invalid fix action.', 'technical-site-auditor' ) );
		}

		$manager = WTSA_Core::instance()->get_fixer_manager();

		if ( ! $manager ) {
			wp_send_json_error( __( 'Fixer manager not available.', 'technical-site-auditor' ) );
		}

		$result = $manager->apply_fix( $fix_action );

		if ( $result['success'] ) {
			wp_send_json_success( $result );
		} else {
			wp_send_json_error( $result['message'] );
		}
	}

	/**
	 * AJAX: Apply fix for a specific issue.
	 *
	 * Looks up the fixer for the issue type and applies it.
	 *
	 * @return void
	 */
	public function ajax_apply_fix_for_issue() {
		$this->verify_ajax();

		// Initialize logger.
		$logger = new WTSA_Logger();

		// Premium check.
		if ( ! wtsa_is_premium() ) {
			$logger->warning( 'Auto-fix attempted without premium license' );
			wp_send_json_error( array( 'message' => __( 'Premium required for auto-fix.', 'technical-site-auditor' ) ) );
		}

		$issue_id   = isset( $_POST['issue_id'] ) ? absint( $_POST['issue_id'] ) : 0;
		$issue_type = isset( $_POST['issue_type'] ) ? sanitize_key( $_POST['issue_type'] ) : '';

		if ( empty( $issue_type ) ) {
			$logger->error( 'Auto-fix attempted with empty issue type' );
			wp_send_json_error( array( 'message' => __( 'Invalid issue type.', 'technical-site-auditor' ) ) );
		}

		$manager = WTSA_Core::instance()->get_fixer_manager();

		if ( ! $manager ) {
			$logger->error( 'Fixer manager not available' );
			wp_send_json_error( array( 'message' => __( 'Fixer manager not available.', 'technical-site-auditor' ) ) );
		}

		// Find fixer for this issue type.
		$fixer = $manager->get_fixer_for_issue( $issue_type );

		if ( ! $fixer ) {
			$logger->warning( "No fixer found for issue type: {$issue_type}" );
			wp_send_json_error( array( 'message' => __( 'No auto-fix available for this issue type.', 'technical-site-auditor' ) ) );
		}

		$fixer_action = $fixer->get_action();
		$logger->info( "Auto-fix requested for issue: {$issue_type}", array( 'fixer' => $fixer_action, 'issue_id' => $issue_id ) );

		// Check if fixer can be applied.
		if ( ! $fixer->can_apply() ) {
			// Get specific reason from fixer.
			$status_info = $fixer->get_status_info();
			$reason      = ! empty( $status_info['reason'] )
				? $status_info['reason']
				: __( 'This fix cannot be applied. It may already be active or prerequisites are not met.', 'technical-site-auditor' );

			$logger->warning( "Auto-fix cannot be applied: {$fixer_action}", array( 'reason' => $reason ) );
			wp_send_json_error( array( 'message' => $reason ) );
		}

		// Apply the fix using the manager (which includes logging).
		$result = $manager->apply_fix( $fixer_action );

		if ( $result['success'] ) {
			// Also mark the issue as fixed in the database.
			if ( $issue_id ) {
				$database = WTSA_Core::instance()->get_database();
				if ( $database ) {
					$database->mark_fixed( $issue_id );
				}
			}

			$logger->info( "Auto-fix applied successfully: {$fixer_action}", array(
				'issue_type' => $issue_type,
				'issue_id'   => $issue_id,
				'backup_id'  => isset( $result['backup_id'] ) ? $result['backup_id'] : null,
			) );

			wp_send_json_success( array(
				'message'   => $result['message'],
				'backup_id' => isset( $result['backup_id'] ) ? $result['backup_id'] : null,
			) );
		} else {
			$logger->error( "Auto-fix failed: {$fixer_action}", array(
				'issue_type' => $issue_type,
				'message'    => $result['message'],
			) );
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}
	}

	/**
	 * AJAX: Revert a fix.
	 *
	 * @return void
	 */
	public function ajax_revert_fix() {
		$this->verify_ajax();

		// Premium check.
		if ( ! wtsa_is_premium() ) {
			wp_send_json_error( __( 'Premium required for undo.', 'technical-site-auditor' ) );
		}

		$backup_id = isset( $_POST['backup_id'] ) ? absint( $_POST['backup_id'] ) : 0;

		if ( ! $backup_id ) {
			wp_send_json_error( __( 'Invalid backup ID.', 'technical-site-auditor' ) );
		}

		$manager = WTSA_Core::instance()->get_fixer_manager();

		if ( ! $manager ) {
			wp_send_json_error( __( 'Fixer manager not available.', 'technical-site-auditor' ) );
		}

		$result = $manager->revert_fix( $backup_id );

		if ( $result['success'] ) {
			wp_send_json_success( $result );
		} else {
			wp_send_json_error( $result['message'] );
		}
	}

	/**
	 * AJAX: Revert ALL active fixes at once.
	 *
	 * @return void
	 */
	public function ajax_revert_all_fixes() {
		$this->verify_ajax();

		// Premium check.
		if ( ! wtsa_is_premium() ) {
			wp_send_json_error( __( 'Premium required for undo.', 'technical-site-auditor' ) );
		}

		$backup_ids = isset( $_POST['backup_ids'] ) ? array_map( 'absint', (array) $_POST['backup_ids'] ) : array();

		if ( empty( $backup_ids ) ) {
			wp_send_json_error( __( 'No fixes to revert.', 'technical-site-auditor' ) );
		}

		$manager = WTSA_Core::instance()->get_fixer_manager();

		if ( ! $manager ) {
			wp_send_json_error( __( 'Fixer manager not available.', 'technical-site-auditor' ) );
		}

		$success_count = 0;
		$fail_count    = 0;
		$errors        = array();

		foreach ( $backup_ids as $backup_id ) {
			$result = $manager->revert_fix( $backup_id );

			if ( $result['success'] ) {
				$success_count++;
			} else {
				$fail_count++;
				$errors[] = $result['message'];
			}
		}

		if ( $fail_count === 0 ) {
			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: %d: number of fixes reverted */
						_n(
							'Successfully reverted %d fix.',
							'Successfully reverted %d fixes.',
							$success_count,
							'technical-site-auditor'
						),
						$success_count
					),
				)
			);
		} elseif ( $success_count > 0 ) {
			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: 1: number of fixes reverted, 2: number of failures */
						__( 'Reverted %1$d fixes. %2$d failed: %3$s', 'technical-site-auditor' ),
						$success_count,
						$fail_count,
						implode( '; ', $errors )
					),
				)
			);
		} else {
			wp_send_json_error(
				sprintf(
					/* translators: %s: error messages */
					__( 'Failed to revert fixes: %s', 'technical-site-auditor' ),
					implode( '; ', $errors )
				)
			);
		}
	}

	/**
	 * AJAX: Toggle module.
	 *
	 * @return void
	 */
	public function ajax_toggle_module() {
		$this->verify_ajax();

		// Premium check.
		if ( ! wtsa_is_premium() ) {
			wp_send_json_error( __( 'Premium required for modules.', 'technical-site-auditor' ) );
		}

		$module_slug = isset( $_POST['module'] ) ? sanitize_key( $_POST['module'] ) : '';
		$enable      = isset( $_POST['enable'] ) ? (bool) $_POST['enable'] : false;

		if ( empty( $module_slug ) ) {
			wp_send_json_error( __( 'Invalid module.', 'technical-site-auditor' ) );
		}

		// Valid modules.
		$valid_modules = array( 'redirects', 'meta', 'breadcrumbs' );

		if ( ! in_array( $module_slug, $valid_modules, true ) ) {
			wp_send_json_error( __( 'Invalid module.', 'technical-site-auditor' ) );
		}

		// Get current modules.
		$modules = get_option( 'wtsa_modules', array() );

		// Update state.
		$modules[ $module_slug ] = $enable;

		// Save.
		update_option( 'wtsa_modules', $modules );

		// If enabling, activate the module (create tables etc).
		if ( $enable ) {
			$module_classes = array(
				'redirects'   => 'WTSA_Module_Redirects',
				'meta'        => 'WTSA_Module_Meta',
				'breadcrumbs' => 'WTSA_Module_Breadcrumbs',
			);

			$module_files = array(
				'redirects'   => 'class-module-redirects.php',
				'meta'        => 'class-module-meta.php',
				'breadcrumbs' => 'class-module-breadcrumbs.php',
			);

			$file  = WTSA_PLUGIN_DIR . 'includes/modules/' . $module_files[ $module_slug ];
			$class = $module_classes[ $module_slug ];

			if ( file_exists( $file ) ) {
				require_once $file;

				if ( class_exists( $class ) ) {
					$instance = new $class();
					if ( method_exists( $instance, 'activate' ) ) {
						$instance->activate();
					}
				}
			}
		}

		wp_send_json_success(
			array(
				'message' => $enable
					? __( 'Module enabled.', 'technical-site-auditor' )
					: __( 'Module disabled.', 'technical-site-auditor' ),
			)
		);
	}

	/**
	 * AJAX: Clear debug log.
	 *
	 * @return void
	 */
	public function ajax_clear_log() {
		// Verify nonce manually with better error message.
		if ( ! check_ajax_referer( 'wtsa_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Session expired. Please refresh the page and try again.', 'technical-site-auditor' ) ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'technical-site-auditor' ) ) );
		}

		$logger = WTSA_Core::instance()->get_logger();

		if ( ! $logger ) {
			wp_send_json_error( array( 'message' => __( 'Logger not available.', 'technical-site-auditor' ) ) );
		}

		$cleared = $logger->clear();

		if ( $cleared ) {
			wp_send_json_success(
				array(
					'message' => __( 'Log cleared.', 'technical-site-auditor' ),
				)
			);
		} else {
			wp_send_json_error( array( 'message' => __( 'Could not clear log file.', 'technical-site-auditor' ) ) );
		}
	}

	/**
	 * AJAX: Download debug log.
	 *
	 * @return void
	 */
	public function ajax_download_log() {
		// Verify nonce via GET parameter.
		if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( sanitize_key( $_GET['nonce'] ), 'wtsa_download_log' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'technical-site-auditor' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'technical-site-auditor' ) );
		}

		$logger = WTSA_Core::instance()->get_logger();

		if ( ! $logger ) {
			wp_die( esc_html__( 'Logger not available.', 'technical-site-auditor' ) );
		}

		$log_path = $logger->get_log_path();

		if ( ! file_exists( $log_path ) ) {
			wp_die( esc_html__( 'No log file exists.', 'technical-site-auditor' ) );
		}

		// Set headers for download.
		header( 'Content-Type: text/plain' );
		header( 'Content-Disposition: attachment; filename="wtsa-debug-' . gmdate( 'Y-m-d-His' ) . '.log"' );
		header( 'Content-Length: ' . filesize( $log_path ) );
		header( 'Cache-Control: no-cache, must-revalidate' );
		header( 'Pragma: no-cache' );

		// Output file.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $log_path );
		exit;
	}

	/**
	 * AJAX: Create quick backup.
	 *
	 * @return void
	 */
	public function ajax_create_quick_backup() {
		$this->verify_ajax();

		$detector = WTSA_Backup_Detector::instance();
		$result   = $detector->create_quick_backup();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$message = sprintf(
			/* translators: 1: number of files, 2: backup name */
			__( 'Quick backup created successfully! %1$d files backed up (%2$s).', 'technical-site-auditor' ),
			count( $result['files'] ),
			$result['name']
		);

		wp_send_json_success( array(
			'message' => $message,
			'backup'  => $result,
		) );
	}

	/**
	 * AJAX: Dismiss backup warning.
	 *
	 * @return void
	 */
	public function ajax_dismiss_backup_warning() {
		$this->verify_ajax();

		$detector = WTSA_Backup_Detector::instance();
		$detector->dismiss_warning();

		wp_send_json_success( array( 'message' => __( 'Warning dismissed for 24 hours.', 'technical-site-auditor' ) ) );
	}

	// =========================================================================
	// FULL BACKUP AJAX HANDLERS
	// =========================================================================

	/**
	 * AJAX: Create full backup.
	 *
	 * @return void
	 */
	public function ajax_create_backup() {
		$this->verify_ajax();

		$backup_type = isset( $_POST['backup_type'] ) ? sanitize_key( $_POST['backup_type'] ) : '';

		if ( empty( $backup_type ) ) {
			wp_send_json_error( array( 'message' => __( 'Please select a backup type.', 'technical-site-auditor' ) ) );
		}

		$full_backup = new WTSA_Full_Backup();
		$result      = $full_backup->create_backup( $backup_type );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: Get backup progress.
	 *
	 * @return void
	 */
	public function ajax_backup_progress() {
		$this->verify_ajax();

		$backup_id = isset( $_POST['backup_id'] ) ? absint( $_POST['backup_id'] ) : 0;

		if ( ! $backup_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid backup ID.', 'technical-site-auditor' ) ) );
		}

		$full_backup = new WTSA_Full_Backup();
		$status      = $full_backup->get_backup_status( $backup_id );

		if ( is_wp_error( $status ) ) {
			wp_send_json_error( array( 'message' => $status->get_error_message() ) );
		}

		wp_send_json_success( $status );
	}

	/**
	 * AJAX: Process backup chunk.
	 *
	 * @return void
	 */
	public function ajax_process_backup_chunk() {
		$this->verify_ajax();

		$backup_id = isset( $_POST['backup_id'] ) ? absint( $_POST['backup_id'] ) : 0;

		if ( ! $backup_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid backup ID.', 'technical-site-auditor' ) ) );
		}

		$full_backup = new WTSA_Full_Backup();
		$result      = $full_backup->process_chunk( $backup_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: Download backup file.
	 *
	 * @return void
	 */
	public function ajax_download_backup() {
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';

		if ( empty( $token ) || ! wp_verify_nonce( $nonce, 'wtsa_download_backup_' . $token ) ) {
			wp_die( esc_html__( 'Security check failed.', 'technical-site-auditor' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'technical-site-auditor' ) );
		}

		$full_backup = new WTSA_Full_Backup();
		$result      = $full_backup->serve_download( $token );

		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
	}

	/**
	 * AJAX: Delete backup.
	 *
	 * @return void
	 */
	public function ajax_delete_backup() {
		$this->verify_ajax();

		$backup_id = isset( $_POST['backup_id'] ) ? absint( $_POST['backup_id'] ) : 0;

		if ( ! $backup_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid backup ID.', 'technical-site-auditor' ) ) );
		}

		$full_backup = new WTSA_Full_Backup();
		$result      = $full_backup->delete_backup( $backup_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Backup deleted.', 'technical-site-auditor' ) ) );
	}

	/**
	 * AJAX: Start restore.
	 *
	 * @return void
	 */
	public function ajax_start_restore() {
		$this->verify_ajax();

		$backup_id = isset( $_POST['backup_id'] ) ? absint( $_POST['backup_id'] ) : 0;

		if ( ! $backup_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid backup ID.', 'technical-site-auditor' ) ) );
		}

		$restore = new WTSA_Backup_Restore();
		$result  = $restore->start_restore( $backup_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: Get restore progress.
	 *
	 * @return void
	 */
	public function ajax_restore_progress() {
		$this->verify_ajax();

		$backup_id = isset( $_POST['backup_id'] ) ? absint( $_POST['backup_id'] ) : 0;

		if ( ! $backup_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid backup ID.', 'technical-site-auditor' ) ) );
		}

		$restore = new WTSA_Backup_Restore();
		$status  = $restore->get_restore_status( $backup_id );

		if ( is_wp_error( $status ) ) {
			wp_send_json_error( array( 'message' => $status->get_error_message() ) );
		}

		wp_send_json_success( $status );
	}

	/**
	 * AJAX: Process restore chunk.
	 *
	 * @return void
	 */
	public function ajax_process_restore_chunk() {
		$this->verify_ajax();

		$backup_id = isset( $_POST['backup_id'] ) ? absint( $_POST['backup_id'] ) : 0;

		if ( ! $backup_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid backup ID.', 'technical-site-auditor' ) ) );
		}

		$restore = new WTSA_Backup_Restore();
		$result  = $restore->process_restore_chunk( $backup_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: Export issues as CSV.
	 *
	 * @return void
	 */
	public function ajax_export_issues() {
		// Verify nonce via GET parameter.
		if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( sanitize_key( $_GET['nonce'] ), 'wtsa_ajax' ) ) {
			wp_die( 'Security check failed.' );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Permission denied.' );
		}

		$scan_id = isset( $_GET['scan_id'] ) ? absint( $_GET['scan_id'] ) : 0;

		$database = WTSA_Core::instance()->get_database();

		// Get latest scan if not specified.
		if ( ! $scan_id ) {
			$latest_scan = $database->get_latest_completed_scan();
			if ( $latest_scan ) {
				$scan_id = $latest_scan['id'];
			}
		}

		if ( ! $scan_id ) {
			wp_die( 'No scan data available.' );
		}

		// Get all issues for this scan.
		$issues = $database->get_issues(
			array(
				'scan_id'  => $scan_id,
				'per_page' => 99999,
			)
		);

		// Create CSV output.
		$output = fopen( 'php://temp', 'r+' );

		// Header row.
		fputcsv(
			$output,
			array(
				'URL',
				'Issue Type',
				'Severity',
				'Description',
				'Current Value',
				'Suggested Value',
				'Checker',
				'Status',
				'Created At',
			)
		);

		// Data rows.
		foreach ( $issues['items'] as $issue ) {
			$details = maybe_unserialize( $issue['details'] );

			fputcsv(
				$output,
				array(
					$issue['url'],
					$issue['issue_type'],
					$issue['severity'],
					$issue['description'],
					isset( $details['current'] ) ? $details['current'] : '',
					isset( $details['suggestion'] ) ? $details['suggestion'] : '',
					$issue['checker'],
					$issue['status'],
					$issue['created_at'],
				)
			);
		}

		rewind( $output );
		$csv = stream_get_contents( $output );
		fclose( $output );

		// Send headers and output.
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="wtsa-issues-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV export is intentionally unescaped
		echo $csv;
		exit;
	}

	/**
	 * AJAX: Cleanup optimizations (for free version users who had premium).
	 *
	 * This allows free version users to reset/deactivate optimizations that were
	 * applied when they had premium installed.
	 *
	 * @return void
	 */
	public function ajax_cleanup_optimizations() {
		$this->verify_ajax();

		$slug = isset( $_POST['slug'] ) ? sanitize_key( $_POST['slug'] ) : '';
		$mode = isset( $_POST['mode'] ) ? sanitize_key( $_POST['mode'] ) : 'single';

		// Complete list of all optimization options (must match Unified Optimizer).
		$optimization_options = array(
			// Cleanup / Bloat Removal.
			'disable_emoji'              => 'wtsa_disable_emoji',
			'disable_oembed'             => 'wtsa_disable_oembed',
			'remove_rsd_link'            => 'wtsa_disable_rsd_link',
			'remove_wlw_manifest'        => 'wtsa_disable_wlw_manifest',
			'remove_shortlink'           => 'wtsa_disable_shortlink',
			'remove_feed_links'          => 'wtsa_disable_feed_links',
			'remove_wp_version'          => 'wtsa_remove_generator',
			'hide_welcome_panel'         => 'wtsa_hide_welcome_panel',
			'disable_comments'           => 'wtsa_disable_comments',
			'disable_comments_menu'      => 'wtsa_disable_comments_menu',
			'disable_dashboard_widgets'  => 'wtsa_clean_dashboard_widgets',
			'disable_admin_footer'       => 'wtsa_disable_admin_footer',
			'simplify_admin_bar'         => 'wtsa_simplify_admin_bar',
			'disable_update_nags'        => 'wtsa_disable_update_nags',
			'disable_unused_widgets'     => 'wtsa_unregister_unused_widgets',

			// Performance.
			'disable_jquery_migrate'     => 'wtsa_disable_jquery_migrate',
			'remove_query_strings'       => 'wtsa_remove_query_strings',
			'optimize_heartbeat'         => 'wtsa_optimize_heartbeat',
			'disable_dashicons_frontend' => 'wtsa_disable_dashicons_frontend',
			'lazy_load_iframes'          => 'wtsa_lazy_load_iframes',
			'optimize_global_styles'     => 'wtsa_optimize_global_styles',
			'disable_heartbeat_frontend' => 'wtsa_disable_heartbeat_frontend',
			'add_browser_caching'        => 'wtsa_add_browser_caching',
			'add_gzip_compression'       => 'wtsa_add_gzip_compression',
			'defer_render_blocking_js'   => 'wtsa_defer_render_blocking_js',
			'conditional_block_css'      => 'wtsa_conditional_block_css',
			'elementor_optimize'         => 'wtsa_elementor_optimize',
			'divi_optimize'              => 'wtsa_divi_optimize',

			// Security.
			'disable_xmlrpc'             => 'wtsa_disable_xmlrpc',
			'disable_file_editing'       => 'wtsa_disable_file_editing',
			'block_user_enumeration'     => 'wtsa_block_author_enumeration',
			'disable_pingbacks'          => 'wtsa_disable_pingbacks',
			'disable_application_passwords' => 'wtsa_disable_application_passwords',
			'add_security_headers'       => 'wtsa_security_headers_php',
			'hide_php_version'           => 'wtsa_hide_php_version',
			'restrict_rest_api'          => 'wtsa_restrict_rest_api',
			'disable_rest_users'         => 'wtsa_disable_rest_users',
			'add_hsts_header'            => 'wtsa_add_hsts_header',
			'block_install_php'          => 'wtsa_block_install_php',
			'protect_debug_log'          => 'wtsa_protect_debug_log',
			'disable_directory_listing'  => 'wtsa_disable_directory_listing',
			'delete_readme'              => 'wtsa_delete_readme',
			'enable_auto_updates'        => 'wtsa_enable_auto_updates',
			'add_noopener'               => 'wtsa_add_noopener',

			// Database.
			'clean_transients'           => 'wtsa_clean_transients',
			'clean_revisions'            => 'wtsa_clean_revisions',
			'clean_spam'                 => 'wtsa_clean_spam',
			'clean_trash'                => 'wtsa_clean_trash',
			'optimize_tables'            => 'wtsa_optimize_tables',
			'clean_orphaned_cron'        => 'wtsa_clean_orphaned_cron',
			'clean_auto_drafts'          => 'wtsa_clean_auto_drafts',
			'limit_revisions'            => 'wtsa_limit_revisions',

			// Accessibility.
			'add_html_lang'              => 'wtsa_add_html_lang',

			// WooCommerce.
			'disable_cart_fragments'     => 'wtsa_disable_cart_fragments',
			'conditional_wc_assets'      => 'wtsa_conditional_wc_assets',
			'disable_password_meter'     => 'wtsa_disable_password_meter',
			'disable_wc_blocks'          => 'wtsa_disable_wc_blocks',
			'disable_marketing_hub'      => 'wtsa_disable_marketing_hub',
			'disable_marketplace_suggestions' => 'wtsa_disable_marketplace_suggestions',
		);

		if ( 'all' === $mode ) {
			// Reset all optimizations.
			$count = 0;
			foreach ( $optimization_options as $option ) {
				if ( get_option( $option ) ) {
					delete_option( $option );
					$count++;
				}
			}

			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: %d: number of optimizations reset */
						__( 'Reset %d optimization(s).', 'technical-site-auditor' ),
						$count
					),
				)
			);
		} elseif ( ! empty( $slug ) && isset( $optimization_options[ $slug ] ) ) {
			// Reset single optimization.
			$option = $optimization_options[ $slug ];

			if ( get_option( $option ) ) {
				delete_option( $option );
				wp_send_json_success(
					array(
						'message' => __( 'Optimization deactivated.', 'technical-site-auditor' ),
					)
				);
			} else {
				wp_send_json_error(
					array(
						'message' => __( 'Optimization was not active.', 'technical-site-auditor' ),
					)
				);
			}
		} else {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid optimization.', 'technical-site-auditor' ),
				)
			);
		}
	}

	/**
	 * Update scan schedule cron job.
	 *
	 * @param array $new_schedule New schedule settings.
	 * @param array $old_schedule Previous schedule settings.
	 * @return void
	 */
	private function update_scan_schedule( $new_schedule, $old_schedule ) {
		// Clear existing schedule.
		wp_clear_scheduled_hook( 'wtsa_scheduled_scan' );

		// If not enabled, we're done.
		if ( empty( $new_schedule['enabled'] ) ) {
			return;
		}

		// Calculate next run time based on frequency and hour.
		$timezone   = wp_timezone();
		$now        = new DateTime( 'now', $timezone );
		$next_run   = new DateTime( 'today', $timezone );
		$next_run->setTime( (int) $new_schedule['hour'], 0 );

		// If the time has already passed today, schedule for tomorrow.
		if ( $next_run <= $now ) {
			$next_run->modify( '+1 day' );
		}

		// Adjust for frequency.
		$recurrence = 'daily';
		switch ( $new_schedule['frequency'] ) {
			case 'weekly':
				$recurrence = 'weekly';
				break;

			case 'biweekly':
				// WordPress doesn't have biweekly, we'll use a custom interval.
				$recurrence = 'wtsa_biweekly';
				break;

			case 'monthly':
				// WordPress doesn't have monthly, we'll use a custom interval.
				$recurrence = 'wtsa_monthly';
				break;

			default:
				$recurrence = 'daily';
				break;
		}

		// Schedule the event.
		$timestamp = $next_run->getTimestamp();
		wp_schedule_event( $timestamp, $recurrence, 'wtsa_scheduled_scan' );
	}

	

	/**
	 * Mark issues as fixed by issue types.
	 *
	 * @param array $issue_types Array of issue type slugs.
	 * @return int Number of issues marked as fixed.
	 */
	private function mark_issues_fixed_by_types( $issue_types ) {
		global $wpdb;

		if ( empty( $issue_types ) ) {
			return 0;
		}

		$issues_table = $wpdb->prefix . 'wtsa_issues';
		$placeholders = implode( ',', array_fill( 0, count( $issue_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$issues_table}
				SET is_fixed = 1, fixed_at = %s
				WHERE issue_type IN ($placeholders) AND is_fixed = 0 AND ignored = 0",
				array_merge(
					array( current_time( 'mysql' ) ),
					$issue_types
				)
			)
		);

		return $updated;
	}

	/**
	 * Reopen issues by issue types (when optimization is deactivated).
	 *
	 * @param array $issue_types Array of issue type slugs.
	 * @return int Number of issues reopened.
	 */
	private function reopen_issues_by_types( $issue_types ) {
		global $wpdb;

		if ( empty( $issue_types ) ) {
			return 0;
		}

		$issues_table = $wpdb->prefix . 'wtsa_issues';
		$placeholders = implode( ',', array_fill( 0, count( $issue_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$issues_table}
				SET is_fixed = 0, fixed_at = NULL
				WHERE issue_type IN ($placeholders) AND is_fixed = 1",
				$issue_types
			)
		);

		return $updated;
	}

}
