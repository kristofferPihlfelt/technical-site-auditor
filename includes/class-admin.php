<?php
/**
 * Admin class.
 *
 * Handles the admin menu, views, assets and AJAX.
 *
 * Information architecture (3.3, docs/PLAN-3.3.md section 7.1):
 *
 *   Overview  wtsa-dashboard   health, scan status, top issues, fixes, plugin hygiene
 *   Issues    wtsa-issues      run scan + progress, Open | Fix active | Ignored | Resolved
 *   Fixes     wtsa-fixes       Recommended | All fixes | Applied & history (undo lives here)
 *   Tools     wtsa-tools       Pro: Redirects | Meta | Breadcrumbs | Backups
 *   Settings  wtsa-settings    Scanning | Checks & thresholds | Notifications (Pro) | Advanced
 *   Help      wtsa-help        Getting started | Check reference | Fix reference | Integrations | Support
 *   Licence   wtsa-pro         last entry: "Upgrade to Pro" in the free build (the one page that
 *                              describes Pro), "Licence" (key, status) in the Pro build
 *
 * The old pages (wtsa-scan, wtsa-audit, wtsa-optimize, wtsa-modules,
 * wtsa-license, wtsa-docs, wtsa-backups, wtsa-redirects) and the old
 * Settings → License tab are redirected by redirect_legacy_pages() so
 * bookmarks and e-mail links keep working.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-health-score.php';

/**
 * WTSA_Admin class.
 *
 * Manages the admin interface.
 */
class WTSA_Admin {

	/**
	 * Option: issue types the user ignores everywhere (all URLs, all scans).
	 *
	 * @var string
	 */
	const IGNORED_CHECKS_OPTION = 'wtsa_ignored_checks';

	/**
	 * Option: plugin hygiene changes recorded at the last snapshot.
	 *
	 * The wtsa_hygiene_ prefix keeps it out of WTSA_Runtime's active-fix scan.
	 *
	 * @var string
	 */
	const HYGIENE_CHANGES_OPTION = 'wtsa_hygiene_ui_changes';

	/**
	 * Issues per page group / type group on the Issues screen.
	 *
	 * @var int
	 */
	const GROUPS_PER_PAGE = 20;

	/**
	 * Admin page hook suffix.
	 *
	 * @var string
	 */
	private $hook_suffix;

	/**
	 * True while a module's own admin page is rendered inside Tools.
	 *
	 * admin/views/module-redirects.php reads it to drop its own wrap/h1 and
	 * to point its filter form at the Tools tab.
	 *
	 * @var bool
	 */
	public static $embedding_tool = false;

	/**
	 * Initialize admin.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_menu', array( $this, 'adjust_menu' ), 99 );
		add_action( 'admin_init', array( $this, 'redirect_legacy_pages' ), 1 );
		// A slug that no longer has a registered page is refused by
		// wp-admin/menu.php (403) BEFORE admin_init runs; this hook fires
		// just before that wp_die(), so old bookmarks still redirect.
		add_action( 'admin_page_access_denied', array( $this, 'redirect_legacy_pages' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_missing_tables_notice' ) );

		// A finished scan gets the "ignore this check everywhere" choices
		// applied to its rows, and the plugin hygiene diff is kept for the
		// Overview panel.
		add_action( 'wtsa_scan_finalized', array( $this, 'on_scan_finalized' ), 10, 1 );
		add_action( 'wtsa_hygiene_snapshot_recorded', array( __CLASS__, 'record_hygiene_changes' ), 10, 3 );

		// AJAX handlers - both builds.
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
		add_action( 'wp_ajax_wtsa_ignore_check', array( $this, 'ajax_ignore_check' ) );
		add_action( 'wp_ajax_wtsa_unignore_check', array( $this, 'ajax_unignore_check' ) );
		add_action( 'wp_ajax_wtsa_recheck_url', array( $this, 'ajax_recheck_url' ) );
		add_action( 'wp_ajax_wtsa_export_issues', array( $this, 'ajax_export_issues' ) );
		add_action( 'wp_ajax_wtsa_cleanup_optimizations', array( $this, 'ajax_cleanup_optimizations' ) );

		// One-click fixes and undo. The free build restricts these to
		// WTSA_Fixer_Manager::free_actions(); undo is never licence-gated.
		add_action( 'wp_ajax_wtsa_apply_fix', array( $this, 'ajax_apply_fix' ) );
		add_action( 'wp_ajax_wtsa_apply_fix_for_issue', array( $this, 'ajax_apply_fix_for_issue' ) );
		add_action( 'wp_ajax_wtsa_revert_fix', array( $this, 'ajax_revert_fix' ) );
		add_action( 'wp_ajax_wtsa_revert_all_fixes', array( $this, 'ajax_revert_all_fixes' ) );

		// Debug log handlers.
		add_action( 'wp_ajax_wtsa_clear_log', array( $this, 'ajax_clear_log' ) );
		add_action( 'wp_ajax_wtsa_download_log', array( $this, 'ajax_download_log' ) );

		// Settings - Advanced - Send test e-mail (both builds).
		add_action( 'wp_ajax_wtsa_send_test_email', array( $this, 'ajax_send_test_email' ) );

		
	}

	/**
	 * Warn when plugin tables could not be created.
	 *
	 * Without wtsa_backup_rows the database cleanups cannot store the rows they
	 * delete, so they silently degrade to permanent deletions. The user must
	 * know that before running one, not after.
	 *
	 * @return void
	 */
	public function maybe_show_missing_tables_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$missing = get_option( 'wtsa_db_tables_missing' );

		if ( empty( $missing ) || ! is_array( $missing ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>%s</strong> %s</p><p><code>%s</code></p></div>',
			esc_html__( 'Technical Site Auditor:', 'technical-site-auditor' ),
			esc_html__( 'Some database tables could not be created, usually because the database user lacks CREATE permission. Scans and undo for database cleanups will not work correctly until this is resolved - please contact your host.', 'technical-site-auditor' ),
			esc_html( implode( ', ', array_map( 'strval', $missing ) ) )
		);
	}

	// =========================================================================
	// MENU
	// =========================================================================

	/**
	 * Add admin menu (see the class header for the structure).
	 *
	 * @return void
	 */
	public function add_menu() {
		$this->hook_suffix = add_menu_page(
			__( 'Site Auditor', 'technical-site-auditor' ),
			__( 'Site Auditor', 'technical-site-auditor' ),
			'manage_options',
			'wtsa-dashboard',
			array( $this, 'render_overview' ),
			'dashicons-search',
			80
		);

		$pages = array(
			'wtsa-dashboard' => array( __( 'Overview', 'technical-site-auditor' ), 'render_overview' ),
			'wtsa-issues'    => array( __( 'Issues', 'technical-site-auditor' ), 'render_issues' ),
			'wtsa-fixes'     => array( __( 'Fixes', 'technical-site-auditor' ), 'render_fixes' ),
		);

		

		$pages['wtsa-settings'] = array( __( 'Settings', 'technical-site-auditor' ), 'render_settings' );
		$pages['wtsa-help']     = array( __( 'Help', 'technical-site-auditor' ), 'render_help' );

		// Last entry, same slug in both builds (admin/views/pro.php).
		
		$pages['wtsa-pro'] = array( __( 'Upgrade to Pro', 'technical-site-auditor' ), 'render_pro' );

		foreach ( $pages as $slug => $page ) {
			add_submenu_page(
				'wtsa-dashboard',
				$page[0],
				$page[0],
				'manage_options',
				$slug,
				array( $this, $page[1] )
			);
		}
	}

	/**
	 * Late menu adjustments.
	 *
	 * The Redirects module registers its own "Redirects" submenu (priority
	 * 20, from includes/modules/). Its manager is shown under Tools now, so
	 * the separate entry is taken out of the menu; the page itself stays
	 * registered and redirect_legacy_pages() sends it to Tools → Redirects.
	 *
	 * @return void
	 */
	public function adjust_menu() {
		remove_submenu_page( 'wtsa-dashboard', 'wtsa-redirects' );
	}

	/**
	 * Redirect removed page slugs to their new home.
	 *
	 * Runs on admin_init (slugs that are still registered, e.g. old tabs)
	 * and on admin_page_access_denied (slugs without a registered page,
	 * which wp-admin/menu.php refuses before admin_init fires). Query arguments are carried over except
	 * the ones that only meant something on the old page.
	 *
	 * @return void
	 */
	public function redirect_legacy_pages() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		if ( ! isset( $_GET['page'] ) || wp_doing_ajax() ) {
			return;
		}

		global $pagenow;

		if ( 'admin.php' !== $pagenow ) {
			return;
		}

		$page = sanitize_key( wp_unslash( $_GET['page'] ) );
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$target = self::legacy_target( $page, $tab );

		if ( null === $target ) {
			return;
		}

		$args = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		foreach ( wp_unslash( $_GET ) as $key => $value ) {
			$key = sanitize_key( $key );

			if ( in_array( $key, array( 'page', 'tab' ), true ) || ! is_scalar( $value ) ) {
				continue;
			}

			$args[ $key ] = sanitize_text_field( (string) $value );
		}

		$args = array_merge( $args, $target[1] );

		wp_safe_redirect( wtsa_admin_url( $target[0], $args ) );
		exit;
	}

	/**
	 * Where a removed page slug (or an old tab) lives now.
	 *
	 * @param string $page Page slug.
	 * @param string $tab  Tab argument.
	 * @return array|null array( new page without the wtsa- prefix, extra args ), or null.
	 */
	public static function legacy_target( $page, $tab = '' ) {
		$help_tabs = array(
			'overview' => 'start',
			'checks'   => 'checks',
			'fixers'   => 'fixes',
			'support'  => 'support',
		);

		switch ( $page ) {
			case 'wtsa-scan':
			case 'wtsa-audit':
				return array( 'issues', array() );

			case 'wtsa-optimize':
				return array( 'fixes', array( 'tab' => 'all' ) );

			case 'wtsa-license':
				return array( 'pro', array() );

			case 'wtsa-docs':
				return array( 'help', array( 'tab' => isset( $help_tabs[ $tab ] ) ? $help_tabs[ $tab ] : 'start' ) );

			case 'wtsa-settings':
				if ( 'settings' === $tab || 'general' === $tab ) {
					return array( 'settings', array( 'tab' => 'scanning' ) );
				}
				if ( 'license' === $tab ) {
					return array( 'pro', array() );
				}
				
				return null;

			case 'wtsa-help':
				if ( 'overview' === $tab || 'fixers' === $tab ) {
					return array( 'help', array( 'tab' => $help_tabs[ $tab ] ) );
				}
				
				return null;

			
		}

		// Pro-only page slugs (an old bookmark after a downgrade) land on the
		// Overview instead of "you are not allowed to access this page".
		if ( in_array( $page, array( 'wtsa-modules', 'wtsa-backups', 'wtsa-redirects', 'wtsa-tools' ), true ) ) {
			return array( 'dashboard', array() );
		}

		return null;
	}

	// =========================================================================
	// ASSETS
	// =========================================================================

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

		wp_enqueue_style(
			'wtsa-admin',
			WTSA_PLUGIN_URL . 'admin/css/wtsa-admin.css',
			array(),
			WTSA_VERSION
		);

		wp_enqueue_script(
			'wtsa-admin',
			WTSA_PLUGIN_URL . 'admin/js/wtsa-admin.js',
			array( 'jquery', 'wp-a11y' ),
			WTSA_VERSION,
			true
		);

		wp_localize_script(
			'wtsa-admin',
			'wtsaAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'wtsa_admin_nonce' ),
				
				'urls'      => array(
					'issues'  => wtsa_admin_url( 'issues' ),
					'applied' => wtsa_admin_url( 'fixes', array( 'tab' => 'applied' ) ),
				),
				'strings'   => self::js_strings(),
			)
		);
	}

	/**
	 * Every string the admin JavaScript shows.
	 *
	 * Placeholders use sprintf syntax and are filled by the script's own
	 * sprintf() helper (%s, %d, %1$s ...).
	 *
	 * @return array<string,string>
	 */
	private static function js_strings() {
		$strings = array(
			// General.
			'error'                => __( 'An error occurred.', 'technical-site-auditor' ),
			'requestFailed'        => __( 'Request failed. Please try again.', 'technical-site-auditor' ),
			'processing'           => __( 'Processing…', 'technical-site-auditor' ),
			'saving'               => __( 'Saving…', 'technical-site-auditor' ),
			'saved'                => __( 'Settings saved.', 'technical-site-auditor' ),
			'saveSettings'         => __( 'Save settings', 'technical-site-auditor' ),
			'confirm'              => __( 'Confirm', 'technical-site-auditor' ),
			'cancel'               => __( 'Cancel', 'technical-site-auditor' ),
			'dismiss'              => __( 'Dismiss this notice.', 'technical-site-auditor' ),
			'areYouSure'           => __( 'Are you sure?', 'technical-site-auditor' ),
			'copied'               => __( 'Copied!', 'technical-site-auditor' ),
			'copyToClipboard'      => __( 'Copy to clipboard', 'technical-site-auditor' ),
			'applied'              => __( 'Applied', 'technical-site-auditor' ),
			/* translators: %1$d: value 1, %2$d: value 2 (filled in by the script) */
			'showing'              => __( 'Showing %1$d of %2$d.', 'technical-site-auditor' ),
			// Scan.
			'scanning'             => __( 'Starting scan…', 'technical-site-auditor' ),
			/* translators: %d: number of URLs queued for the scan */
			'queued'               => __( '0 of %d URLs - starting…', 'technical-site-auditor' ),
			/* translators: 1: URLs processed, 2: URLs in the scan */
			'progressDetail'       => __( '%1$d of %2$d URLs', 'technical-site-auditor' ),
			/* translators: %d: number of URLs that could not be fetched so far */
			'progressFailed'       => __( '%d could not be fetched so far', 'technical-site-auditor' ),
			'siteWideChecks'       => __( 'Checking site-wide settings first (DNS records, plugin directory, sitemap, server headers). On a large site this can take a minute before the page count starts moving.', 'technical-site-auditor' ),
			'lastStarted'          => __( 'Last started URL:', 'technical-site-auditor' ),
			'recovered'            => __( 'Recovered - continuing scan…', 'technical-site-auditor' ),
			'waitingForServer'     => __( 'Waiting for the server…', 'technical-site-auditor' ),
			'processingSlowPage'   => __( 'Processing a slow page; it will be skipped if needed…', 'technical-site-auditor' ),
			'serverBusy'           => __( 'Server busy, waiting 10 seconds…', 'technical-site-auditor' ),
			'sessionExpired'       => __( 'Your session has expired. Please reload the page and try again.', 'technical-site-auditor' ),
			'scanPollFailed'       => __( 'Could not reach the server after several attempts. The scan may still be running - reload the page to check its status.', 'technical-site-auditor' ),
			'cancelScanConfirm'    => __( 'Cancel the running scan? Results found so far are kept, but the scan will be incomplete.', 'technical-site-auditor' ),
			'cancelScan'           => __( 'Cancel scan', 'technical-site-auditor' ),
			'cancelFailed'         => __( 'Could not cancel the scan. It is still running.', 'technical-site-auditor' ),
			'scanComplete'         => __( 'Scan complete.', 'technical-site-auditor' ),
			/* translators: 1: pages scanned, 2: issues found */
			'scanSummary'          => __( '%1$d pages scanned, %2$d issues found.', 'technical-site-auditor' ),
			/* translators: %d: number of URLs that could not be fetched */
			'scanSummaryFailed'    => __( '%d URLs could not be fetched - see the notice on the Issues page.', 'technical-site-auditor' ),
			'scanFailed'           => __( 'The scan failed.', 'technical-site-auditor' ),
			'scanCancelled'        => __( 'The scan was cancelled.', 'technical-site-auditor' ),
			// Issues.
			/* translators: %d: number (filled in by the script) */
			'markResolvedConfirm'  => __( 'Mark %d issue(s) as resolved? Use this after you fixed the problem yourself. The next scan shows it again if it is still there.', 'technical-site-auditor' ),
			/* translators: %d: number (filled in by the script) */
			'ignoreConfirm'        => __( 'Ignore %d issue(s)? Ignored issues stay ignored in later scans for the same page.', 'technical-site-auditor' ),
			/* translators: %s: name or value (filled in by the script) */
			'ignoreCheckConfirm'   => __( 'Ignore the check "%s" everywhere? It is hidden on every page, now and in future scans, until you restore it from the Ignored tab.', 'technical-site-auditor' ),
			/* translators: %d: number (filled in by the script) */
			'restoreConfirm'       => __( 'Restore %d issue(s) to the open list?', 'technical-site-auditor' ),
			/* translators: %d: number (filled in by the script) */
			'reopenConfirm'        => __( 'Reopen %d issue(s)?', 'technical-site-auditor' ),
			'noIssuesLeft'         => __( 'No issues left in this list.', 'technical-site-auditor' ),
			'rechecking'           => __( 'Re-checking…', 'technical-site-auditor' ),
			'recheckResolved'      => __( 'No longer detected - marked as resolved.', 'technical-site-auditor' ),
			'recheckStill'         => __( 'Still detected.', 'technical-site-auditor' ),
			/* translators: %d: number of new issues */
			'recheckAdded'         => __( 'The re-check also found %d issue(s) that were not in the list. Reload the list to see them.', 'technical-site-auditor' ),
			'reloadList'           => __( 'Reload the list', 'technical-site-auditor' ),
			'fixAppliedRecheck'    => __( 'Fix applied. Re-check (or run a new scan) to confirm the issue is gone.', 'technical-site-auditor' ),
			'fixApplied'           => __( 'Fix applied', 'technical-site-auditor' ),
			// Fixes.
			'fix'                  => __( 'Fix', 'technical-site-auditor' ),
			'fixing'               => __( 'Applying…', 'technical-site-auditor' ),
			/* translators: %s: name or value (filled in by the script) */
			'applyFixConfirm'      => __( 'Apply "%s"? A backup of what it changes is stored first, and you can undo it under Fixes → Applied & history for 30 days.', 'technical-site-auditor' ),
			/* translators: %s: name or value (filled in by the script) */
			'applyRunConfirm'      => __( 'Run "%s"? It deletes data. The deleted rows are backed up and can be restored under Fixes → Applied & history for 30 days, unless the run is too large to back up - you are told if that happens.', 'technical-site-auditor' ),
			/* translators: %s: name or value (filled in by the script) */
			'applyChangeRunConfirm' => __( 'Run "%s"? It changes stored data. A copy of what it changes is kept first, and you can undo the run under Fixes → Applied & history for 30 days.', 'technical-site-auditor' ),
			/* translators: %s: name or value (filled in by the script) */
			'applyNoUndoRunConfirm' => __( 'Run "%s"? This run cannot be undone.', 'technical-site-auditor' ),
			'activeManage'         => __( 'Active - undo under Applied & history', 'technical-site-auditor' ),
			'undo'                 => __( 'Undo', 'technical-site-auditor' ),
			'undoing'              => __( 'Undoing…', 'technical-site-auditor' ),
			/* translators: %s: name or value (filled in by the script) */
			'undoConfirm'          => __( 'Undo "%s"? The state from before the fix is restored.', 'technical-site-auditor' ),
			'undoAllConfirm'       => __( 'Undo all of these?', 'technical-site-auditor' ),
			/* translators: 1: number undone, 2: number that failed */
			'undoAllDone'          => __( 'Undone: %1$d. Could not undo: %2$d.', 'technical-site-auditor' ),
			'undone'               => __( 'Undone', 'technical-site-auditor' ),
			// Settings and log.
			'clearLogConfirm'      => __( 'Delete every entry in the debug log?', 'technical-site-auditor' ),
			'logCleared'           => __( 'Log cleared.', 'technical-site-auditor' ),
			// Send test e-mail (Settings - Advanced).
			'mailTestSending'      => __( 'Sending…', 'technical-site-auditor' ),
			'mailTestSend'         => __( 'Send test e-mail', 'technical-site-auditor' ),
			'mailTestInvalid'      => __( 'Enter a valid e-mail address.', 'technical-site-auditor' ),
			'mailTestWpMail'       => __( 'wp_mail() returned', 'technical-site-auditor' ),
			'mailTestTrue'         => __( 'true (accepted for delivery)', 'technical-site-auditor' ),
			'mailTestFalse'        => __( 'false (not sent)', 'technical-site-auditor' ),
			'mailTestTo'           => __( 'Sent to', 'technical-site-auditor' ),
			'mailTestFrom'         => __( 'From', 'technical-site-auditor' ),
			'mailTestMailer'       => __( 'Mailer', 'technical-site-auditor' ),
			'mailTestError'        => __( 'Error', 'technical-site-auditor' ),
			'mailTestUnknown'      => __( 'unknown', 'technical-site-auditor' ),
			'mailTestCheckInbox'   => __( 'Check your inbox and spam folder. "Accepted" only means the mail server took the message; it does not prove delivery.', 'technical-site-auditor' ),
		);

		

		return $strings;
	}

	// =========================================================================
	// PAGES
	// =========================================================================

	/**
	 * Render the Overview page.
	 *
	 * @return void
	 */
	public function render_overview() {
		$this->render_view( 'dashboard' );
	}

	/**
	 * Render the Issues page.
	 *
	 * @return void
	 */
	public function render_issues() {
		$this->render_view( 'issues' );
	}

	/**
	 * Render the Fixes page.
	 *
	 * @return void
	 */
	public function render_fixes() {
		$this->render_view( 'fixes' );
	}

	

	/**
	 * Render the Settings page (tabs).
	 *
	 * @return void
	 */
	public function render_settings() {
		$this->render_view( 'settings-combined' );
	}

	/**
	 * Render the last menu page: "Upgrade to Pro" (free) / "Licence" (Pro).
	 *
	 * @return void
	 */
	public function render_pro() {
		$this->render_view( 'pro' );
	}

	/**
	 * Render the Help page.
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

		if ( ! file_exists( $file ) ) {
			echo '<div class="wrap"><p>' . esc_html__( 'View file not found.', 'technical-site-auditor' ) . '</p></div>';
			return;
		}

		// Variables available to every view.
		$database     = WTSA_Core::instance()->get_database();
		$integrations = WTSA_Core::instance()->get_integrations();
		$license      = WTSA_Core::instance()->get_license();

		include $file;
	}

	/**
	 * Include a partial with its own variables.
	 *
	 * @param string $name Partial name (admin/views/partials/{name}.php).
	 * @param array  $vars Variables for the partial.
	 * @return void
	 */
	public static function partial( $name, $vars = array() ) {
		$file = WTSA_PLUGIN_DIR . 'admin/views/partials/' . $name . '.php';

		if ( ! file_exists( $file ) ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- partial template variables.
		extract( $vars, EXTR_SKIP );

		include $file;
	}

	/**
	 * Render a partial into a string (AJAX row updates).
	 *
	 * @param string $name Partial name.
	 * @param array  $vars Variables.
	 * @return string
	 */
	public static function render_partial( $name, $vars = array() ) {
		ob_start();
		self::partial( $name, $vars );

		return (string) ob_get_clean();
	}

	/**
	 * The tab requested in the URL, constrained to a list.
	 *
	 * @param string[] $valid   Valid tab slugs.
	 * @param string   $default Default tab.
	 * @return string
	 */
	public static function current_tab( $valid, $default ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : $default;

		return in_array( $tab, $valid, true ) ? $tab : $default;
	}

	/**
	 * Print a tab bar.
	 *
	 * @param string $page    Page slug without the wtsa- prefix.
	 * @param array  $tabs    Slug => array( label, dashicon, count|null ).
	 * @param string $current Current tab.
	 * @param array  $args    Extra query args for every tab link.
	 * @return void
	 */
	public static function tab_bar( $page, $tabs, $current, $args = array() ) {
		echo '<nav class="nav-tab-wrapper tsa-nav-tabs" aria-label="' . esc_attr__( 'Secondary menu', 'technical-site-auditor' ) . '">';

		foreach ( $tabs as $slug => $tab ) {
			$url    = wtsa_admin_url( $page, array_merge( $args, array( 'tab' => $slug ) ) );
			$active = $slug === $current;

			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s><span class="dashicons dashicons-%4$s" aria-hidden="true"></span> %5$s%6$s</a>',
				esc_url( $url ),
				$active ? ' nav-tab-active' : '',
				$active ? ' aria-current="page"' : '',
				esc_attr( isset( $tab[1] ) ? $tab[1] : 'admin-generic' ),
				esc_html( $tab[0] ),
				( isset( $tab[2] ) && null !== $tab[2] ) ? ' <span class="tsa-tab-count">' . esc_html( number_format_i18n( (int) $tab[2] ) ) . '</span>' : ''
			);
		}

		echo '</nav>';
	}

	// =========================================================================
	// VIEW DATA (one source for every number the screens show)
	// =========================================================================

	/**
	 * Whether the current user may create, restore and download backups.
	 *
	 * Backups and restores touch network-wide files and every sub-site's
	 * tables on multisite, so only a super admin may run them there.
	 *
	 * @return bool
	 */
	public static function can_manage_backups() {
		return current_user_can( 'manage_options' ) && ( ! is_multisite() || is_super_admin() );
	}

	/**
	 * Severity slugs in display order.
	 *
	 * @return string[]
	 */
	public static function severities() {
		return array( 'critical', 'warning', 'notice' );
	}

	/**
	 * Issue status tabs: slug => label.
	 *
	 * @return array<string,string>
	 */
	public static function status_labels() {
		return array(
			'open'       => __( 'Open', 'technical-site-auditor' ),
			'fix_active' => __( 'Fix active, still detected', 'technical-site-auditor' ),
			'ignored'    => __( 'Ignored', 'technical-site-auditor' ),
			'resolved'   => __( 'Resolved', 'technical-site-auditor' ),
		);
	}

	/**
	 * Counts per status and severity for one scan.
	 *
	 * The single source for the Overview, the Issues tabs and the severity
	 * cards. "detected" = open + fix_active: everything the scan still found
	 * and the user has neither ignored nor resolved.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array {
	 *     @type array $open       severity => count, plus 'total'.
	 *     @type array $fix_active severity => count, plus 'total'.
	 *     @type array $ignored    severity => count, plus 'total'.
	 *     @type array $resolved   severity => count, plus 'total'.
	 *     @type array $detected   severity => count, plus 'total'.
	 * }
	 */
	public static function get_issue_summary( $scan_id ) {
		global $wpdb;

		static $cache = array();

		$scan_id = (int) $scan_id;

		if ( isset( $cache[ $scan_id ] ) ) {
			return $cache[ $scan_id ];
		}

		$empty   = array( 'critical' => 0, 'warning' => 0, 'notice' => 0, 'total' => 0 );
		$summary = array(
			'open'       => $empty,
			'fix_active' => $empty,
			'ignored'    => $empty,
			'resolved'   => $empty,
			'detected'   => $empty,
		);

		if ( $scan_id <= 0 ) {
			return $summary;
		}

		$table = $wpdb->prefix . 'wtsa_issues';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT severity, is_fixed, ignored, fix_active, COUNT(*) AS n FROM {$table} WHERE scan_id = %d GROUP BY severity, is_fixed, ignored, fix_active",
				$scan_id
			),
			ARRAY_A
		);

		foreach ( (array) $rows as $row ) {
			$status   = self::row_status( $row );
			$severity = in_array( $row['severity'], self::severities(), true ) ? $row['severity'] : 'notice';
			$count    = (int) $row['n'];

			$summary[ $status ][ $severity ] += $count;
			$summary[ $status ]['total']     += $count;

			if ( 'open' === $status || 'fix_active' === $status ) {
				$summary['detected'][ $severity ] += $count;
				$summary['detected']['total']     += $count;
			}
		}

		$cache[ $scan_id ] = $summary;

		return $summary;
	}

	/**
	 * Status of one issue row.
	 *
	 * @param array $row Row with is_fixed, ignored, fix_active.
	 * @return string open|fix_active|ignored|resolved
	 */
	public static function row_status( $row ) {
		if ( ! empty( $row['ignored'] ) ) {
			return 'ignored';
		}

		if ( ! empty( $row['is_fixed'] ) ) {
			return 'resolved';
		}

		return ! empty( $row['fix_active'] ) ? 'fix_active' : 'open';
	}

	/**
	 * The latest scan, whatever its status.
	 *
	 * @return array|null
	 */
	public static function get_latest_scan() {
		$database = WTSA_Core::instance()->get_database();

		return $database ? $database->get_latest_scan() : null;
	}

	/**
	 * The latest completed scan.
	 *
	 * @return array|null
	 */
	public static function get_latest_completed_scan() {
		static $scan = false;

		if ( false === $scan ) {
			$database = WTSA_Core::instance()->get_database();
			$scan     = $database ? $database->get_latest_completed_scan() : null;
		}

		return $scan;
	}

	/**
	 * How much of the site a finished scan really saw.
	 *
	 * Reads the completeness record the scanner persists in scans.settings
	 * (failed_count, failed_by_reason, urls_truncated, finalize_completed,
	 * checker_failures).
	 *
	 * @param array $scan Scan row.
	 * @return array {
	 *     @type int    $total     URLs in the scan.
	 *     @type int    $failed    URLs without page data.
	 *     @type int    $pages     Pages that produced page data.
	 *     @type array  $reasons   Human-readable "label count" parts.
	 *     @type bool   $truncated Discovery hit the URL cap.
	 *     @type int    $cap       The URL cap.
	 *     @type bool   $finalize  The end-of-scan pass completed.
	 *     @type array  $checkers  Names of checkers that failed and were skipped.
	 *     @type bool   $slow      Some URLs timed out, answered 5xx or crashed.
	 *     @type bool   $http4     Some URLs answered with a 4xx status.
	 *     @type bool   $complete  Nothing is missing.
	 * }
	 */
	public static function get_completeness( $scan ) {
		$settings = ( is_array( $scan ) && isset( $scan['settings'] ) && is_array( $scan['settings'] ) ) ? $scan['settings'] : array();
		$total    = is_array( $scan ) ? (int) $scan['total_urls'] : 0;
		$failed   = isset( $settings['failed_count'] ) ? (int) $settings['failed_count'] : 0;
		$by       = ( isset( $settings['failed_by_reason'] ) && is_array( $settings['failed_by_reason'] ) ) ? $settings['failed_by_reason'] : array();

		$groups = array(
			'request' => 0,
			'http5'   => 0,
			'http4'   => 0,
			'parse'   => 0,
			'crash'   => 0,
			'other'   => 0,
		);

		foreach ( $by as $key => $count ) {
			$key   = (string) $key;
			$count = (int) $count;

			if ( 'request_failed' === $key ) {
				$groups['request'] += $count;
			} elseif ( preg_match( '/^http_5\d\d$/', $key ) ) {
				$groups['http5'] += $count;
			} elseif ( preg_match( '/^http_\d+$/', $key ) ) {
				$groups['http4'] += $count;
			} elseif ( 'not_parsed' === $key ) {
				$groups['parse'] += $count;
			} elseif ( 'skipped_after_repeated_failures' === $key ) {
				$groups['crash'] += $count;
			} else {
				$groups['other'] += $count;
			}
		}

		$labels = array(
			/* translators: %d: number of URLs */
			'request' => __( 'timeouts or connection errors %d', 'technical-site-auditor' ),
			/* translators: %d: number of URLs */
			'http5'   => __( 'HTTP 5xx %d', 'technical-site-auditor' ),
			/* translators: %d: number of URLs */
			'http4'   => __( 'HTTP 4xx %d', 'technical-site-auditor' ),
			/* translators: %d: number of URLs */
			'parse'   => __( 'not readable %d', 'technical-site-auditor' ),
			/* translators: %d: number of URLs */
			'crash'   => __( 'skipped after repeated crashes %d', 'technical-site-auditor' ),
			/* translators: %d: number of URLs */
			'other'   => __( 'other errors %d', 'technical-site-auditor' ),
		);

		$reasons = array();

		foreach ( $groups as $group => $count ) {
			if ( $count > 0 ) {
				$reasons[] = sprintf( $labels[ $group ], $count );
			}
		}

		$checkers = array();
		$all      = WTSA_Core::instance()->get_checkers();

		if ( isset( $settings['checker_failures'] ) && is_array( $settings['checker_failures'] ) ) {
			foreach ( $settings['checker_failures'] as $slug => $failure ) {
				if ( is_array( $failure ) && ! empty( $failure['retired'] ) ) {
					$checkers[ $slug ] = isset( $all[ $slug ] ) ? $all[ $slug ]->get_name() : (string) $slug;
				}
			}
		}

		$truncated = ! empty( $settings['urls_truncated'] );
		$finalize  = ! isset( $settings['finalize_completed'] ) || ! empty( $settings['finalize_completed'] );

		return array(
			'total'     => $total,
			'failed'    => $failed,
			'pages'     => max( 0, $total - $failed ),
			'reasons'   => $reasons,
			'truncated' => $truncated,
			'cap'       => (int) apply_filters( 'wtsa_max_discovered_urls', 5000 ),
			'finalize'  => $finalize,
			'checkers'  => $checkers,
			// Failures that a longer timeout or a smaller batch can cure.
			'slow'      => ( $groups['request'] + $groups['http5'] + $groups['crash'] ) > 0,
			'http4'     => $groups['http4'] > 0,
			'complete'  => 0 === $failed && ! $truncated && $finalize && empty( $checkers ),
		);
	}

	/**
	 * Checks (issue definitions) in this build.
	 *
	 * @return array {
	 *     @type int $total       All definitions.
	 *     @type int $checkers    Checkers with at least one definition.
	 *     @type int   $woocommerce Definitions of the WooCommerce checkers.
	 *     @type array $by_checker  Checker slug => number of definitions.
	 *     @type int   $auto        Definitions with a one-click fix (fix_type auto).
	 *     @type int   $auto_free   Of those, the ones a free-set fixer claims.
	 * }
	 */
	public static function count_checks() {
		static $counts = null;

		if ( null !== $counts ) {
			return $counts;
		}

		$counts = array(
			'total'       => 0,
			'checkers'    => 0,
			'woocommerce' => 0,
			'by_checker'  => array(),
			'auto'        => 0,
			'auto_free'   => 0,
		);

		$free_actions = WTSA_Fixer_Manager::free_actions();
		$registry     = class_exists( 'WTSA_Fix_Registry' ) ? WTSA_Fix_Registry::instance() : null;

		foreach ( WTSA_Core::instance()->get_checkers() as $slug => $checker ) {
			try {
				$definitions = (array) $checker->get_issue_definitions();
			} catch ( Throwable $e ) {
				continue;
			}

			if ( empty( $definitions ) ) {
				continue;
			}

			++$counts['checkers'];
			$counts['total']                        += count( $definitions );
			$counts['by_checker'][ (string) $slug ] = count( $definitions );

			if ( 0 === strpos( (string) $slug, 'woocommerce' ) ) {
				$counts['woocommerce'] += count( $definitions );
			}

			foreach ( $definitions as $type => $definition ) {
				if ( ! isset( $definition['fix_type'] ) || 'auto' !== $definition['fix_type'] ) {
					continue;
				}

				++$counts['auto'];

				$action = $registry ? $registry->get_fixer_slug_for_issue( $type ) : null;

				if ( $action && in_array( $action, $free_actions, true ) ) {
					++$counts['auto_free'];
				}
			}
		}

		return $counts;
	}

	/**
	 * Top open issue types of a scan.
	 *
	 * @param int $scan_id Scan ID.
	 * @param int $limit   How many.
	 * @return array[] { issue_type, title, severity, occurrences, pages }
	 */
	public static function get_top_issue_types( $scan_id, $limit = 5 ) {
		global $wpdb;

		$table = $wpdb->prefix . 'wtsa_issues';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT issue_type, MAX(title) AS title, COUNT(*) AS occurrences, COUNT(DISTINCT url_hash) AS pages,
					MAX(CASE severity WHEN 'critical' THEN 3 WHEN 'warning' THEN 2 ELSE 1 END) AS sev
				FROM {$table}
				WHERE scan_id = %d AND is_fixed = 0 AND ignored = 0
				GROUP BY issue_type
				ORDER BY sev DESC, occurrences DESC
				LIMIT %d",
				(int) $scan_id,
				(int) $limit
			),
			ARRAY_A
		);

		$map  = array( 3 => 'critical', 2 => 'warning', 1 => 'notice' );
		$rows = is_array( $rows ) ? $rows : array();

		foreach ( $rows as &$row ) {
			$row['severity']    = $map[ (int) $row['sev'] ];
			$row['occurrences'] = (int) $row['occurrences'];
			$row['pages']       = (int) $row['pages'];
		}
		unset( $row );

		return $rows;
	}

	/**
	 * Open (still detected) issue types of a scan with their counts.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array<string,int> issue_type => occurrences.
	 */
	public static function get_open_issue_types( $scan_id ) {
		global $wpdb;

		static $cache = array();

		$scan_id = (int) $scan_id;

		if ( isset( $cache[ $scan_id ] ) ) {
			return $cache[ $scan_id ];
		}

		$table = $wpdb->prefix . 'wtsa_issues';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT issue_type, COUNT(*) AS n FROM {$table} WHERE scan_id = %d AND is_fixed = 0 AND ignored = 0 GROUP BY issue_type",
				$scan_id
			),
			ARRAY_A
		);

		$types = array();

		foreach ( (array) $rows as $row ) {
			$types[ $row['issue_type'] ] = (int) $row['n'];
		}

		$cache[ $scan_id ] = $types;

		return $types;
	}

	/**
	 * Fix-type label as this build shows it.
	 *
	 * 'auto' means a one-click fix exists. When this build cannot offer it
	 * (the free build without that fixer) the issue is a manual one here.
	 *
	 * @param string $issue_type Issue type.
	 * @param string $fix_type   Stored fix type.
	 * @return string auto|guided|dev|server
	 */
	public static function display_fix_type( $issue_type, $fix_type ) {
		if ( 'auto' !== $fix_type ) {
			return in_array( $fix_type, array( 'guided', 'dev', 'server' ), true ) ? $fix_type : 'guided';
		}

		// No fixer for it in this build (the free build only has the free
		// one-click set): there is nothing to click, so it is manual here.
		if ( '' === self::get_issue_fix_action( $issue_type ) ) {
			return 'guided';
		}

		return 'auto';
	}

	/**
	 * Whether the Overview may ask for a review: three completed scans, the
	 * first of them at least a week ago.
	 *
	 * @return bool
	 */
	public static function review_request_is_due() {
		global $wpdb;

		$table = $wpdb->prefix . 'wtsa_scans';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row( "SELECT COUNT(*) AS n, MIN(started_at) AS first_scan FROM {$table} WHERE status = 'completed'", ARRAY_A );

		if ( ! is_array( $row ) || (int) $row['n'] < 3 || empty( $row['first_scan'] ) ) {
			return false;
		}

		// started_at is site time (wtsa_current_time()).
		$first = strtotime( get_gmt_from_date( $row['first_scan'] ) . ' UTC' );

		return $first && ( time() - $first ) >= WEEK_IN_SECONDS;
	}

	/**
	 * Whether to print the Pro line for this issue type on this page load:
	 * once per type, so a page listing the same check on many URLs carries
	 * one line for it, not one per row (wp.org guideline 11: sparingly).
	 *
	 * The free build does not ship the Pro fixers, so it cannot ask the
	 * registry. The Issues page uses this list for one line next to such an
	 * issue ("One-click fix available in Pro", linking to the plugin's own
	 * upgrade page); the manual instructions are shown as for every issue.
	 * Generated by `php build/tools/catalogue.php --upgrade-list`; the
	 * catalogue gate (upgrade_issue_list_matches_registry) fails the build
	 * when it differs from what the Pro fixers claim.
	 *
	 * @param string $issue_type Issue type.
	 * @return bool
	 */
	public static function pro_hint_once( $issue_type ) {
		static $shown = array();

		if ( isset( $shown[ $issue_type ] ) || ! in_array( $issue_type, self::pro_fix_issue_types(), true ) ) {
			return false;
		}

		$shown[ $issue_type ] = true;

		return true;
	}

	/**
	 * Issue types whose one-click fix is part of the Pro version (see the
	 * comment on pro_hint_once() above for how the list is used).
	 *
	 * @return string[]
	 */
	public static function pro_fix_issue_types() {
		// UPGRADE_ISSUES_START
		return array(
			'affiliate_links_unsponsored',
			'ai_crawler_policy',
			'ajax_cart_disabled',
			'attachment_indexed',
			'attachment_pages_enabled',
			'author_archive_duplicate',
			'blog_public_discouraged',
			'date_archives_indexable',
			'duplicate_sitemaps',
			'empty_category_indexed',
			'link_via_redirect',
			'llms_txt_missing',
			'low_stock_no_notification',
			'missing_canonical',
			'missing_title_tag_support',
			'out_of_stock_visible',
			'plain_permalinks',
			'redirect_chain',
			'redirect_to_404',
			'reviews_disabled',
			'robots_txt_no_sitemap',
			'search_results_indexable',
			'should_be_301',
			'wc_blocks_everywhere',
			'wc_empty_category_indexed',
			'wc_logs_bloat',
			'wc_marketplace_suggestions',
			'wc_pages_indexable',
			'wc_sessions_expired',
			'wc_tax_display_mismatch',
			'wc_transients_bloat',
		);
		// UPGRADE_ISSUES_END
	}

	/**
	 * The fixer action that resolves an issue type in this build.
	 *
	 * The free build only knows the free one-click set; Pro knows every
	 * registered fixer (whether the licence lets it be applied is a
	 * separate question - see can_apply_action()).
	 *
	 * @param string $issue_type Issue type.
	 * @return string Action slug, or '' when there is no one-click fix.
	 */
	public static function get_issue_fix_action( $issue_type ) {
		static $cache = array();

		if ( isset( $cache[ $issue_type ] ) ) {
			return $cache[ $issue_type ];
		}

		$action  = '';
		$manager = WTSA_Core::instance()->get_fixer_manager();
		$fixer   = $manager ? $manager->get_fixer_for_issue( $issue_type ) : null;

		if ( $fixer ) {
			$action = $fixer->get_action();

			if ( ! in_array( $action, WTSA_Fixer_Manager::free_actions(), true ) ) {
				$action = '';
			}
		}

		$cache[ $issue_type ] = $action;

		return $action;
	}

	/**
	 * Whether this site may apply a fix action now.
	 *
	 * Free build: the free one-click set. Pro: everything with an active
	 * licence, and the free set without one. Undo is never gated.
	 *
	 * @param string $action Fixer action slug.
	 * @return bool
	 */
	public static function can_apply_action( $action ) {
		if ( in_array( $action, WTSA_Fixer_Manager::free_actions(), true ) ) {
			return true;
		}

		
		return false;
	}

	/**
	 * The free one-click fixers registered in this build.
	 *
	 * @return WTSA_Fixer_Base[] Action => fixer.
	 */
	public static function get_free_fixers() {
		$manager = WTSA_Core::instance()->get_fixer_manager();
		$fixers  = array();

		if ( ! $manager ) {
			return $fixers;
		}

		foreach ( WTSA_Fixer_Manager::free_actions() as $action ) {
			$fixer = $manager->get_fixer( $action );

			if ( $fixer && $fixer->get_action() === $action ) {
				$fixers[ $action ] = $fixer;
			}
		}

		return $fixers;
	}

	/**
	 * Category labels for fix cards.
	 *
	 * @return array<string,array{0:string,1:string}> slug => array( label, dashicon ).
	 */
	public static function fix_categories() {
		return array(
			'cleanup'     => array( __( 'Cleanup', 'technical-site-auditor' ), 'trash' ),
			'performance' => array( __( 'Performance', 'technical-site-auditor' ), 'performance' ),
			'security'    => array( __( 'Security', 'technical-site-auditor' ), 'shield' ),
			'database'    => array( __( 'Database', 'technical-site-auditor' ), 'database' ),
			'seo'         => array( __( 'SEO & AI visibility', 'technical-site-auditor' ), 'search' ),
			'woocommerce' => array( __( 'WooCommerce', 'technical-site-auditor' ), 'cart' ),
		);
	}

	/**
	 * Requirement slug => readable name.
	 *
	 * @param string $requires Requirement slug.
	 * @return string
	 */
	public static function requirement_label( $requires ) {
		$labels = array(
			'woocommerce' => 'WooCommerce',
			'elementor'   => 'Elementor',
			'divi'        => 'Divi',
		);

		return isset( $labels[ $requires ] ) ? $labels[ $requires ] : (string) $requires;
	}

	/**
	 * Whether a requirement is met on this site.
	 *
	 * @param string $requires Requirement slug.
	 * @return bool
	 */
	public static function requirement_met( $requires ) {
		switch ( $requires ) {
			case 'woocommerce':
				return class_exists( 'WooCommerce' );
			case 'elementor':
				return defined( 'ELEMENTOR_VERSION' );
			case 'divi':
				return defined( 'ET_BUILDER_VERSION' );
		}

		return true;
	}

	/**
	 * Every fix card this build shows on the Fixes page.
	 *
	 * Pro: the Unified Optimizer's items (derived from the fixer registry).
	 * Free: the free one-click set. Each card carries the open issue count
	 * of the latest completed scan, which drives "Recommended".
	 *
	 * @return array[] Slug => card.
	 */
	public static function get_fix_cards() {
		static $cards = null;

		if ( null !== $cards ) {
			return $cards;
		}

		$cards  = array();
		$scan   = self::get_latest_completed_scan();
		$open   = $scan ? self::get_open_issue_types( (int) $scan['id'] ) : array();
		$active = self::get_active_backup_records();

		
		foreach ( self::get_free_fixers() as $slug => $fixer ) {
			$cards[ $slug ] = array(
				'slug'        => $slug,
				'name'        => $fixer->get_label(),
				'description' => $fixer->get_optimizer_description(),
				'category'    => $fixer->get_optimizer_category(),
				'issues'      => (array) $fixer->get_related_issues(),
				'active'      => (bool) $fixer->is_active(),
				'one_time'    => $fixer->is_one_time_cleanup(),
				'revertible'  => $fixer->is_optimizer_revertible(),
				'requires'    => (string) $fixer->get_optimizer_requires(),
			);
		}

		foreach ( $cards as $slug => &$card ) {
			$card['open_issues']     = 0;
			$card['open_types']      = array();
			$card['requirement_met'] = self::requirement_met( $card['requires'] );
			$card['can_apply']       = self::can_apply_action( $slug );
			$card['verified']        = $card['active'] && ! $card['one_time'] ? WTSA_Fixer_Manager::get_verification( $slug ) : null;
			$card['last_run']        = $card['one_time'] ? (int) get_option( 'wtsa_last_' . $slug . '_run' ) : 0;
			$card['backup_id']       = isset( $active[ $slug ] ) ? (int) $active[ $slug ]['id'] : 0;
			$tsa_card_fixer          = WTSA_Core::instance()->get_fixer_manager()->get_fixer( $slug );
			$card['confirm']         = self::confirm_text_for( $tsa_card_fixer );
			// 'revertible' is about switching a fix off; a one-time run is undone from its record.
			$card['run_undoable']    = $card['one_time'] && $tsa_card_fixer && $tsa_card_fixer->can_revert();

			foreach ( $card['issues'] as $type ) {
				if ( isset( $open[ $type ] ) ) {
					$card['open_issues']       += $open[ $type ];
					$card['open_types'][]       = $type;
				}
			}

			if ( ! isset( self::fix_categories()[ $card['category'] ] ) ) {
				$card['category'] = 'cleanup';
			}
		}
		unset( $card );

		return $cards;
	}

	/**
	 * Fixes recommended for this site: they claim an issue the latest scan
	 * still found, they are not active, and their requirements are met.
	 *
	 * @return array[] Cards, most open issues first.
	 */
	public static function get_recommended_cards() {
		$recommended = array();

		foreach ( self::get_fix_cards() as $slug => $card ) {
			if ( $card['open_issues'] > 0 && ( ! $card['active'] || $card['one_time'] ) && $card['requirement_met'] ) {
				$recommended[ $slug ] = $card;
			}
		}

		uasort(
			$recommended,
			static function ( $a, $b ) {
				return $b['open_issues'] <=> $a['open_issues'];
			}
		);

		return $recommended;
	}

	/**
	 * Active undo records, newest per canonical action.
	 *
	 * @return array<string,array> Action => backup row.
	 */
	public static function get_active_backup_records() {
		static $records = null;

		if ( null !== $records ) {
			return $records;
		}

		$records = array();

		if ( ! class_exists( 'WTSA_Backup_Manager' ) ) {
			return $records;
		}

		$backup  = new WTSA_Backup_Manager();
		$manager = WTSA_Core::instance()->get_fixer_manager();

		foreach ( $backup->get_active_fixes( array( 'per_page' => 500 ) ) as $row ) {
			$action = $manager ? $manager->resolve_action( $row['fix_action'] ) : $row['fix_action'];

			if ( ! isset( $records[ $action ] ) ) {
				$records[ $action ] = $row;
			}
		}

		return $records;
	}

	/**
	 * Fixes that are switched on right now, for Fixes → Applied & history.
	 *
	 * Every row says how it is undone: through its undo record
	 * (backup_id, wtsa_revert_fix) or - for a fix without a record - by
	 * switching it off (Pro: the optimizer; free: the leftover cleanup).
	 *
	 * @return array[] { slug, name, applied_at, backup_id, undo ('record'|'switch'|''), note }
	 */
	public static function get_active_fix_rows() {
		$rows    = array();
		$records = self::get_active_backup_records();

		
		$free    = self::get_free_fixers();
		$manager = WTSA_Core::instance()->get_fixer_manager();

		foreach ( $free as $slug => $fixer ) {
			if ( ! $fixer->is_active() ) {
				continue;
			}

			$record = isset( $records[ $slug ] ) ? $records[ $slug ] : null;

			$revertible = $fixer->is_optimizer_revertible();

			$rows[ $slug ] = array(
				'slug'       => $slug,
				'name'       => $fixer->get_label(),
				'applied_at' => $record ? $record['applied_at'] : '',
				'backup_id'  => ( $record && ! empty( $record['can_revert'] ) ) ? (int) $record['id'] : 0,
				'undo'       => $revertible ? ( ( $record && ! empty( $record['can_revert'] ) ) ? 'record' : 'switch' ) : '',
				'note'       => $revertible ? '' : __( 'This fix cannot be undone automatically.', 'technical-site-auditor' ),
			);
		}

		// Switched on earlier (by the Pro version) and outside the free set:
		// still listed, so they can be turned off honestly.
		if ( $manager ) {
			foreach ( $manager->get_optimization_options() as $slug => $data ) {
				if ( isset( $rows[ $slug ] ) || isset( $free[ $slug ] ) ) {
					continue;
				}

				$on = false;

				foreach ( $data['options'] as $option ) {
					if ( get_option( $option ) ) {
						$on = true;
						break;
					}
				}

				if ( ! $on ) {
					continue;
				}

				$rows[ $slug ] = array(
					'slug'       => $slug,
					'name'       => $data['name'],
					'applied_at' => isset( $records[ $slug ] ) ? $records[ $slug ]['applied_at'] : '',
					'backup_id'  => 0,
					'undo'       => 'switch',
					'note'       => __( 'Switched on by an earlier version of the plugin.', 'technical-site-auditor' ),
				);
			}
		}

		return $rows;
	}

	/**
	 * Undo history (every record, newest first) for Applied & history.
	 *
	 * @param int $limit Rows.
	 * @return array[] Backup rows plus: name, one_time, undoable, expired, status.
	 */
	public static function get_fix_history( $limit = 100 ) {
		if ( ! class_exists( 'WTSA_Backup_Manager' ) ) {
			return array();
		}

		$backup  = new WTSA_Backup_Manager();
		$manager = WTSA_Core::instance()->get_fixer_manager();
		// expires_at is written with gmdate() (UTC), so it is compared with time().
		$now  = time();
		$rows = array();

		foreach ( $backup->get_history( $limit ) as $row ) {
			$fixer   = $manager ? $manager->get_fixer( $row['fix_action'] ) : null;
			$action  = $fixer ? $fixer->get_action() : $row['fix_action'];
			$expires = ! empty( $row['expires_at'] ) ? strtotime( $row['expires_at'] . ' UTC' ) : 0;

			// A cleanup run can only be undone while its backed-up rows exist:
			// they expire after ROW_RETENTION_DAYS (and the run's record is
			// deleted then), long before the record's own 90-day expires_at.
			if ( $fixer && $fixer->is_one_time_cleanup() && ! empty( $row['applied_at'] ) ) {
				$run_end = strtotime( get_gmt_from_date( $row['applied_at'] ) . ' UTC' ) + WTSA_Backup_Manager::ROW_RETENTION_DAYS * DAY_IN_SECONDS;

				if ( ! $expires || $run_end < $expires ) {
					$expires           = $run_end;
					$row['expires_at'] = gmdate( 'Y-m-d H:i:s', $run_end );
				}
			}

			$expired = $expires > 0 && $expires < $now;

			$removed  = null === $fixer && in_array( (string) $row['fix_action'], WTSA_Core::removed_fix_actions(), true );
			$undoable = ! empty( $row['is_active'] ) && ! empty( $row['can_revert'] ) && ! $expired && null !== $fixer;

			$undoable = $undoable && in_array( $action, WTSA_Fixer_Manager::free_actions(), true );

			if ( $removed ) {
				// The fix was removed in 3.3: whether or not its record was
				// closed yet, nothing is switched on and nothing can be undone.
				$status = 'removed';
			} elseif ( empty( $row['is_active'] ) ) {
				// A closed record without an undo copy is a run that was never
				// undoable (sessions, logs, table optimisation): "done", not "undone".
				// A record closed without ever being reverted is a cleanup
				// whose 30-day undo window ran out (3.4 keeps the row).
				if ( empty( $row['can_revert'] ) && $fixer && ! $fixer->can_revert() ) {
					$status = 'done';
				} elseif ( empty( $row['reverted_at'] ) || '0000-00-00 00:00:00' === $row['reverted_at'] ) {
					$status = 'expired';
				} else {
					$status = 'undone';
				}
			} elseif ( $expired ) {
				$status = 'expired';
			} else {
				$status = 'active';
			}

			$row['action']   = $action;
			// The fixer's label names the row; fix_description holds the
			// (possibly shortened) card text of the time the fix was applied
			// and is only the fallback for a fixer that no longer exists.
			$row['name']     = $fixer ? $fixer->get_label() : ( ! empty( $row['fix_description'] ) ? $row['fix_description'] : $action );
			$row['one_time'] = $fixer ? $fixer->is_one_time_cleanup() : false;
			$row['undoable'] = $undoable;
			$row['expired']  = $expired;
			$row['status']   = $status;

			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * Issue types the user ignores everywhere.
	 *
	 * @return string[]
	 */
	public static function get_ignored_checks() {
		$types = get_option( self::IGNORED_CHECKS_OPTION, array() );

		return is_array( $types ) ? array_values( array_unique( array_map( 'sanitize_key', $types ) ) ) : array();
	}

	/**
	 * Mark every row of the ignored-everywhere types in a scan as ignored.
	 *
	 * Idempotent; runs when a scan finishes and when the Issues screen loads,
	 * so pages that appear in later scans are covered too.
	 *
	 * @param int $scan_id Scan ID.
	 * @return int Rows changed.
	 */
	public static function apply_ignored_checks( $scan_id ) {
		global $wpdb;

		$types = self::get_ignored_checks();

		if ( empty( $types ) || (int) $scan_id <= 0 ) {
			return 0;
		}

		$table        = $wpdb->prefix . 'wtsa_issues';
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET ignored = 1 WHERE scan_id = %d AND ignored = 0 AND issue_type IN ({$placeholders})",
				array_merge( array( (int) $scan_id ), $types )
			)
		);

		return (int) $changed;
	}

	/**
	 * Hook: a scan's end-of-scan pass finished.
	 *
	 * @param int $scan_id Scan ID.
	 * @return void
	 */
	public function on_scan_finalized( $scan_id ) {
		self::apply_ignored_checks( (int) $scan_id );
	}

	/**
	 * Hook: the plugin hygiene snapshot was written.
	 *
	 * Keeps what changed since the previous snapshot for the Overview panel
	 * (both builds; only the e-mail alert is Pro). Besides the transitions
	 * WTSA_Hygiene_Monitor::diff_snapshots() treats as alert-worthy, newly
	 * installed and removed plugins and improvements are listed too.
	 *
	 * @param array $transitions Alert-worthy transitions.
	 * @param array $new         New snapshot plugin map.
	 * @param array $old         Previous plugin map.
	 * @return void
	 */
	public static function record_hygiene_changes( $transitions, $new, $old ) {
		$snapshot = class_exists( 'WTSA_Hygiene_Monitor' ) ? WTSA_Hygiene_Monitor::get_snapshot() : array();

		update_option(
			self::HYGIENE_CHANGES_OPTION,
			array(
				'updated' => isset( $snapshot['updated'] ) ? (int) $snapshot['updated'] : time(),
				'plugins' => is_array( $new ) ? $new : array(),
				'changes' => self::diff_hygiene( is_array( $old ) ? $old : array(), is_array( $new ) ? $new : array(), (array) $transitions ),
			),
			false
		);
	}

	/**
	 * Plugin hygiene changes for the Overview panel.
	 *
	 * A snapshot written where this class was not loaded (a scheduled scan
	 * in WP-Cron) is diffed here against the copy kept at the last record.
	 *
	 * @return array { updated: int, changes: array[] }
	 */
	public static function get_hygiene_changes() {
		if ( ! class_exists( 'WTSA_Hygiene_Monitor' ) ) {
			return array(
				'updated' => 0,
				'changes' => array(),
			);
		}

		$snapshot = WTSA_Hygiene_Monitor::get_snapshot();
		$stored   = get_option( self::HYGIENE_CHANGES_OPTION, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$updated  = isset( $snapshot['updated'] ) ? (int) $snapshot['updated'] : 0;

		if ( $updated > 0 && ( ! isset( $stored['updated'] ) || (int) $stored['updated'] < $updated ) ) {
			$old = isset( $stored['plugins'] ) && is_array( $stored['plugins'] ) ? $stored['plugins'] : array();
			$new = isset( $snapshot['plugins'] ) && is_array( $snapshot['plugins'] ) ? $snapshot['plugins'] : array();

			$stored = array(
				'updated' => $updated,
				'plugins' => $new,
				'changes' => empty( $old ) ? array() : self::diff_hygiene( $old, $new, WTSA_Hygiene_Monitor::diff_snapshots( $old, $new ) ),
			);

			update_option( self::HYGIENE_CHANGES_OPTION, $stored, false );
		}

		return array(
			'updated' => isset( $stored['updated'] ) ? (int) $stored['updated'] : 0,
			'changes' => isset( $stored['changes'] ) && is_array( $stored['changes'] ) ? $stored['changes'] : array(),
		);
	}

	/**
	 * Diff two hygiene plugin maps for display.
	 *
	 * @param array $old         Previous map.
	 * @param array $new         New map.
	 * @param array $transitions Alert-worthy transitions (diff_snapshots()).
	 * @return array[] { name, kind (closed|removed|abandoned|installed|uninstalled|changed), from, to }
	 */
	private static function diff_hygiene( $old, $new, $transitions ) {
		$changes = array();
		$flagged = array();

		foreach ( $transitions as $transition ) {
			if ( ! is_array( $transition ) || empty( $transition['plugin'] ) ) {
				continue;
			}

			$flagged[ $transition['plugin'] ] = true;
			$changes[]                        = array(
				'name' => isset( $transition['name'] ) ? (string) $transition['name'] : (string) $transition['plugin'],
				'kind' => (string) $transition['type'],
				'from' => isset( $transition['from'] ) ? (string) $transition['from'] : '',
				'to'   => isset( $transition['to'] ) ? (string) $transition['to'] : '',
			);
		}

		if ( empty( $old ) ) {
			return $changes;
		}

		foreach ( $new as $file => $entry ) {
			if ( isset( $flagged[ $file ] ) || ! is_array( $entry ) ) {
				continue;
			}

			$name = isset( $entry['name'] ) ? (string) $entry['name'] : (string) $file;

			if ( ! isset( $old[ $file ] ) ) {
				$changes[] = array(
					'name' => $name,
					'kind' => 'installed',
					'from' => '',
					'to'   => isset( $entry['verdict'] ) ? (string) $entry['verdict'] : '',
				);
				continue;
			}

			$before = isset( $old[ $file ]['verdict'] ) ? (string) $old[ $file ]['verdict'] : 'unknown';
			$after  = isset( $entry['verdict'] ) ? (string) $entry['verdict'] : 'unknown';

			if ( $before !== $after && 'unknown' !== $before && 'unknown' !== $after ) {
				$changes[] = array(
					'name' => $name,
					'kind' => 'changed',
					'from' => $before,
					'to'   => $after,
				);
			}
		}

		foreach ( $old as $file => $entry ) {
			if ( ! isset( $new[ $file ] ) && is_array( $entry ) ) {
				$changes[] = array(
					'name' => isset( $entry['name'] ) ? (string) $entry['name'] : (string) $file,
					'kind' => 'uninstalled',
					'from' => '',
					'to'   => '',
				);
			}
		}

		return $changes;
	}

	/**
	 * Human label of a plugin hygiene verdict.
	 *
	 * @param string $verdict Verdict slug.
	 * @return string
	 */
	public static function hygiene_verdict_label( $verdict ) {
		$labels = array(
			'ok'               => __( 'OK', 'technical-site-auditor' ),
			'closed'           => __( 'closed on WordPress.org', 'technical-site-auditor' ),
			'abandoned'        => __( 'no update in over two years', 'technical-site-auditor' ),
			'untested'         => __( 'not tested with your WordPress version', 'technical-site-auditor' ),
			'update_overdue'   => __( 'update available but not installed', 'technical-site-auditor' ),
			'requirements'     => __( 'requirements not met', 'technical-site-auditor' ),
			'not_in_directory' => __( 'not in the WordPress.org directory', 'technical-site-auditor' ),
			'unknown'          => __( 'unknown', 'technical-site-auditor' ),
		);

		return isset( $labels[ $verdict ] ) ? $labels[ $verdict ] : (string) $verdict;
	}

	/**
	 * Format an issue's details for display.
	 *
	 * Works with both signatures of wtsa_format_issue_details() - the 3.2
	 * ( $issue_type, $details ) one and the 3.3 ( $issue ) one.
	 *
	 * @param array $issue Issue row (details decoded).
	 * @return string HTML (safe for wp_kses_post()).
	 */
	public static function format_details( $issue ) {
		static $takes_row = null;

		if ( ! function_exists( 'wtsa_format_issue_details' ) ) {
			return '';
		}

		if ( null === $takes_row ) {
			try {
				$reflection = new ReflectionFunction( 'wtsa_format_issue_details' );
				$params     = $reflection->getParameters();
				$takes_row  = 1 === $reflection->getNumberOfRequiredParameters() && isset( $params[0] ) && 'issue' === $params[0]->getName();
			} catch ( Throwable $e ) {
				$takes_row = false;
			}
		}

		$details = isset( $issue['details'] ) && is_array( $issue['details'] ) ? $issue['details'] : array();

		return (string) ( $takes_row
			? wtsa_format_issue_details( $issue )
			: wtsa_format_issue_details( $issue['issue_type'], $details ) );
	}

	/**
	 * Edit link for the post an issue belongs to.
	 *
	 * @param int $post_id Post ID.
	 * @return string URL, or '' when there is none or the user cannot edit it.
	 */
	public static function edit_link( $post_id ) {
		$post_id = (int) $post_id;

		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
			return '';
		}

		return admin_url( 'post.php?post=' . $post_id . '&action=edit' );
	}

	// =========================================================================
	// ISSUE LIST QUERIES
	//
	// The Issues screen needs filters the generic WTSA_Database queries do not
	// have (the fix_active tab, the fix-type filter as this build shows it,
	// an exact issue type), so the grouping queries live here. They follow
	// the same site-wide rules as WTSA_Database::get_site_wide_issues().
	// =========================================================================

	/**
	 * Issue list filters from the request.
	 *
	 * @param array|null $source Source array (defaults to $_GET).
	 * @return array status, severity, checker, fix_type, search, type, view, paged, new.
	 */
	public static function issue_filters( $source = null ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$source = is_array( $source ) ? $source : wp_unslash( $_GET );

		$get = static function ( $key ) use ( $source ) {
			return isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? (string) $source[ $key ] : '';
		};

		$status   = sanitize_key( $get( 'status' ) );
		$severity = sanitize_key( $get( 'severity' ) );
		$fix_type = sanitize_key( $get( 'fix_type' ) );
		$view     = sanitize_key( $get( 'view' ) );

		// 3.2 links used status=fixed for the Resolved tab and view=url|type.
		$status = 'fixed' === $status ? 'resolved' : $status;
		$view   = 'type' === $view ? 'check' : $view;

		return array(
			'status'   => array_key_exists( $status, self::status_labels() ) ? $status : 'open',
			'severity' => in_array( $severity, self::severities(), true ) ? $severity : '',
			'checker'  => sanitize_key( $get( 'checker' ) ),
			'fix_type' => in_array( $fix_type, array( 'auto', 'guided', 'dev', 'server' ), true ) ? $fix_type : '',
			'search'   => sanitize_text_field( $get( 's' ) ),
			'type'     => sanitize_key( $get( 'type' ) ),
			'view'     => 'check' === $view ? 'check' : 'page',
			'paged'    => max( 1, absint( $get( 'paged' ) ) ),
			// 3.3: only issues that were not open in the previous completed scan.
			'new'      => '' !== $get( 'new' ) && '0' !== $get( 'new' ) ? '1' : '',
		);
	}

	/**
	 * Query args that reproduce a filter set (for links, export, pagination).
	 *
	 * @param array $filters Filters (issue_filters()).
	 * @param array $change  Overrides.
	 * @return array
	 */
	public static function filter_args( $filters, $change = array() ) {
		$filters = array_merge( $filters, $change );
		$args    = array();

		$map = array(
			'status'   => 'status',
			'severity' => 'severity',
			'checker'  => 'checker',
			'fix_type' => 'fix_type',
			'search'   => 's',
			'type'     => 'type',
			'view'     => 'view',
			'paged'    => 'paged',
			'new'      => 'new',
		);

		foreach ( $map as $key => $arg ) {
			if ( ! isset( $filters[ $key ] ) || '' === (string) $filters[ $key ] ) {
				continue;
			}

			if ( ( 'status' === $key && 'open' === $filters[ $key ] ) || ( 'view' === $key && 'page' === $filters[ $key ] ) || ( 'paged' === $key && 1 === (int) $filters[ $key ] ) ) {
				continue;
			}

			$args[ $arg ] = $filters[ $key ];
		}

		return $args;
	}

	/**
	 * Issue types that have a one-click fix in this build.
	 *
	 * @return string[]
	 */
	public static function one_click_types() {
		static $types = null;

		if ( null !== $types ) {
			return $types;
		}

		$types = array();

		if ( ! class_exists( 'WTSA_Fix_Registry' ) ) {
			return $types;
		}

		foreach ( WTSA_Fix_Registry::instance()->get_issue_to_fixer_map() as $issue_type => $action ) {
			if ( ! in_array( $action, WTSA_Fixer_Manager::free_actions(), true ) ) {
				continue;
			}
			$types[] = (string) $issue_type;
		}

		return $types;
	}

	/**
	 * Totals for the status tabs while "New since the last scan" is ticked.
	 *
	 * The tabs otherwise show get_issue_summary(), which counts every issue;
	 * with the filter on, a tab then promised more rows than it listed. Only
	 * the "new" filter is applied here: the other filters narrow the list
	 * inside a tab, this one changes what the tabs are about.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array<string,int> status slug => count.
	 */
	public static function count_new_by_status( $scan_id ) {
		global $wpdb;

		$table  = $wpdb->prefix . 'wtsa_issues';
		$counts = array();
		$base   = array(
			'status'   => 'open',
			'severity' => '',
			'checker'  => '',
			'fix_type' => '',
			'search'   => '',
			'type'     => '',
			'new'      => '1',
		);

		foreach ( array_keys( self::status_labels() ) as $status ) {
			$where = self::where_sql( $scan_id, array_merge( $base, array( 'status' => $status ) ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- where_sql() returns a prepared fragment.
			$counts[ $status ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
		}

		return $counts;
	}

	/**
	 * WHERE clause for an issue list.
	 *
	 * @param int   $scan_id Scan ID.
	 * @param array $f       Filters.
	 * @return string Prepared SQL fragment.
	 */
	private static function where_sql( $scan_id, $f ) {
		global $wpdb;

		$where = $wpdb->prepare( 'scan_id = %d', (int) $scan_id );

		switch ( $f['status'] ) {
			case 'fix_active':
				$where .= ' AND is_fixed = 0 AND ignored = 0 AND fix_active = 1';
				break;
			case 'ignored':
				$where .= ' AND ignored = 1';
				break;
			case 'resolved':
				$where .= ' AND is_fixed = 1 AND ignored = 0';
				break;
			default:
				$where .= ' AND is_fixed = 0 AND ignored = 0 AND fix_active = 0';
				break;
		}

		if ( '' !== $f['severity'] ) {
			$where .= $wpdb->prepare( ' AND severity = %s', $f['severity'] );
		}

		if ( '' !== $f['checker'] ) {
			$where .= $wpdb->prepare( ' AND checker = %s', $f['checker'] );
		}

		if ( '' !== $f['type'] ) {
			$where .= $wpdb->prepare( ' AND issue_type = %s', $f['type'] );
		}

		if ( '' !== $f['search'] ) {
			$like   = '%' . $wpdb->esc_like( $f['search'] ) . '%';
			$where .= $wpdb->prepare( ' AND ( url LIKE %s OR title LIKE %s OR issue_type LIKE %s )', $like, $like, $like );
		}

		if ( '' !== $f['fix_type'] ) {
			$auto = self::one_click_types();
			$in   = empty( $auto ) ? "''" : implode( ',', array_map( array( $wpdb, 'prepare' ), array_fill( 0, count( $auto ), '%s' ), $auto ) );

			if ( 'auto' === $f['fix_type'] ) {
				$where .= " AND fix_type = 'auto' AND issue_type IN ({$in})";
			} elseif ( 'guided' === $f['fix_type'] ) {
				$where .= " AND ( fix_type = 'guided' OR ( fix_type = 'auto' AND issue_type NOT IN ({$in}) ) )";
			} else {
				$where .= $wpdb->prepare( ' AND fix_type = %s', $f['fix_type'] );
			}
		}

		// 3.3 "new": not open (same URL + issue type) in the previous completed
		// scan. Keep this definition in step with any "new since the last
		// scan" count shown elsewhere. Without an earlier
		// scan there is nothing to compare with and the filter is a no-op.
		if ( ! empty( $f['new'] ) ) {
			$table = $wpdb->prefix . 'wtsa_issues';
			$scans = $wpdb->prefix . 'wtsa_scans';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$prev = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$scans} WHERE status = 'completed' AND id < %d ORDER BY id DESC LIMIT 1", (int) $scan_id ) );

			if ( $prev > 0 ) {
				$where .= $wpdb->prepare(
					" AND NOT EXISTS ( SELECT 1 FROM {$table} wtsa_prev WHERE wtsa_prev.scan_id = %d AND wtsa_prev.issue_type = {$table}.issue_type AND wtsa_prev.url_hash = {$table}.url_hash AND wtsa_prev.is_fixed = 0 AND wtsa_prev.ignored = 0 AND wtsa_prev.fix_active = 0 )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$prev
				);
			}
		}

		return $where;
	}

	/**
	 * SQL condition for "site-wide" (or its negation).
	 *
	 * @param bool $site_wide True for site-wide rows, false for page rows.
	 * @return string
	 */
	private static function site_wide_sql( $site_wide ) {
		global $wpdb;

		$types = WTSA_Issue_Classifier::get_site_wide_types();
		$like  = '%' . $wpdb->esc_like( '"site_wide":true' ) . '%';
		$in    = empty( $types ) ? "''" : implode( ',', array_map( array( $wpdb, 'prepare' ), array_fill( 0, count( $types ), '%s' ), array_values( $types ) ) );

		if ( $site_wide ) {
			return '( issue_type IN (' . $in . ') OR ' . $wpdb->prepare( 'details LIKE %s', $like ) . ' )';
		}

		return '( issue_type NOT IN (' . $in . ') AND ( details IS NULL OR ' . $wpdb->prepare( 'details NOT LIKE %s', $like ) . ' ) )';
	}

	/**
	 * Full rows by ID, details decoded, keyed by ID.
	 *
	 * @param int[] $ids IDs.
	 * @return array<int,array>
	 */
	private static function rows_by_id( $ids ) {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );

		if ( empty( $ids ) ) {
			return array();
		}

		$table = $wpdb->prefix . 'wtsa_issues';
		$rows  = array();

		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id IN ({$placeholders})", $chunk ), ARRAY_A );

			foreach ( (array) $found as $row ) {
				$row['details']           = ! empty( $row['details'] ) ? json_decode( $row['details'], true ) : array();
				$row['details']           = is_array( $row['details'] ) ? $row['details'] : array();
				$rows[ (int) $row['id'] ] = $row;
			}
		}

		return $rows;
	}

	/**
	 * The Issues screen data for one scan and filter set.
	 *
	 * @param int   $scan_id Scan ID.
	 * @param array $f       Filters (issue_filters()).
	 * @return array {
	 *     @type array[] $site_wide Site-wide issues (view 'page'): row + ids.
	 *     @type array[] $pages     Page groups (view 'page'): url, title, post_id, counts, issues.
	 *     @type array[] $types     Check groups (view 'check').
	 *     @type int     $total     Groups for pagination.
	 *     @type int     $pages_total Number of pages.
	 *     @type array   $severity  Severity counts within the current tab and filters.
	 * }
	 */
	public static function get_issue_list( $scan_id, $f ) {
		global $wpdb;

		$table    = $wpdb->prefix . 'wtsa_issues';
		$where    = self::where_sql( $scan_id, $f );
		$per_page = self::GROUPS_PER_PAGE;
		$offset   = ( (int) $f['paged'] - 1 ) * $per_page;
		$sev_sql  = "MAX(CASE severity WHEN 'critical' THEN 3 WHEN 'warning' THEN 2 ELSE 1 END)";

		$result = array(
			'site_wide'   => array(),
			'pages'       => array(),
			'types'       => array(),
			'total'       => 0,
			'pages_total' => 1,
			'severity'    => array( 'critical' => 0, 'warning' => 0, 'notice' => 0 ),
		);

		// Severity counts for the cards, without the severity filter itself
		// so the other cards stay meaningful while one is selected - and
		// without the check (type) filter, because a card links to its
		// severity across every check (the "Check" chip narrows the list).
		$sev_where = self::where_sql( $scan_id, array_merge( $f, array( 'severity' => '', 'type' => '' ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		foreach ( (array) $wpdb->get_results( "SELECT severity, COUNT(*) AS n FROM {$table} WHERE {$sev_where} GROUP BY severity", ARRAY_A ) as $row ) {
			if ( isset( $result['severity'][ $row['severity'] ] ) ) {
				$result['severity'][ $row['severity'] ] = (int) $row['n'];
			}
		}

		if ( 'check' === $f['view'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$result['total'] = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT issue_type) FROM {$table} WHERE {$where}" );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$groups = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT issue_type, MIN(id) AS sample_id, COUNT(*) AS occurrences, COUNT(DISTINCT url_hash) AS pages, {$sev_sql} AS sev
					FROM {$table} WHERE {$where}
					GROUP BY issue_type
					ORDER BY sev DESC, occurrences DESC
					LIMIT %d OFFSET %d",
					$per_page,
					$offset
				),
				ARRAY_A
			);

			$samples = self::rows_by_id( wp_list_pluck( (array) $groups, 'sample_id' ) );
			$map     = array( 3 => 'critical', 2 => 'warning', 1 => 'notice' );

			foreach ( (array) $groups as $group ) {
				$sample = isset( $samples[ (int) $group['sample_id'] ] ) ? $samples[ (int) $group['sample_id'] ] : null;

				if ( ! $sample ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE {$where} AND issue_type = %s", $group['issue_type'] ) ) );

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$urls = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT MIN(id) AS id, MIN(url) AS url, MAX(post_id) AS post_id FROM {$table} WHERE {$where} AND issue_type = %s GROUP BY url_hash ORDER BY url ASC LIMIT 10",
						$group['issue_type']
					),
					ARRAY_A
				);

				$result['types'][] = array(
					'issue'       => $sample,
					'severity'    => $map[ (int) $group['sev'] ],
					'occurrences' => (int) $group['occurrences'],
					'pages'       => (int) $group['pages'],
					'ids'         => $ids,
					'urls'        => (array) $urls,
					'site_wide'   => WTSA_Issue_Classifier::is_site_wide( $group['issue_type'], $sample ),
				);
			}
		} else {
			$site_cond = self::site_wide_sql( true );
			$page_cond = self::site_wide_sql( false );

			// Site-wide issues: one row per type, all IDs kept for the actions.
			// Shown on the first page only.
			if ( 1 === (int) $f['paged'] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$site = $wpdb->get_results(
					"SELECT issue_type, MIN(id) AS sample_id, GROUP_CONCAT(id) AS ids, COUNT(*) AS occurrences, {$sev_sql} AS sev
					FROM {$table} WHERE {$where} AND {$site_cond}
					GROUP BY issue_type
					ORDER BY sev DESC, issue_type ASC",
					ARRAY_A
				);

				$samples = self::rows_by_id( wp_list_pluck( (array) $site, 'sample_id' ) );

				foreach ( (array) $site as $group ) {
					if ( isset( $samples[ (int) $group['sample_id'] ] ) ) {
						$issue        = $samples[ (int) $group['sample_id'] ];
						$issue['ids'] = array_map( 'intval', explode( ',', (string) $group['ids'] ) );

						// GROUP_CONCAT stops at group_concat_max_len; fetch the rest.
						if ( count( $issue['ids'] ) < (int) $group['occurrences'] ) {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
							$issue['ids'] = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE {$where} AND {$site_cond} AND issue_type = %s", $group['issue_type'] ) ) );
						}

						$result['site_wide'][] = $issue;
					}
				}
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$result['total'] = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT url_hash) FROM {$table} WHERE {$where} AND {$page_cond}" );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$groups = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT url_hash, MIN(url) AS url, MAX(post_id) AS post_id, COUNT(*) AS issue_count,
						SUM(CASE WHEN severity = 'critical' THEN 1 ELSE 0 END) AS critical_count,
						SUM(CASE WHEN severity = 'warning' THEN 1 ELSE 0 END) AS warning_count,
						SUM(CASE WHEN severity = 'notice' THEN 1 ELSE 0 END) AS notice_count,
						{$sev_sql} AS sev
					FROM {$table} WHERE {$where} AND {$page_cond}
					GROUP BY url_hash
					ORDER BY sev DESC, issue_count DESC
					LIMIT %d OFFSET %d",
					$per_page,
					$offset
				),
				ARRAY_A
			);

			foreach ( (array) $groups as $group ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT id FROM {$table} WHERE {$where} AND {$page_cond} AND url_hash = %s ORDER BY FIELD(severity, 'critical', 'warning', 'notice'), title ASC",
						$group['url_hash']
					)
				);

				$rows   = self::rows_by_id( $ids );
				$issues = array();

				foreach ( $ids as $id ) {
					if ( isset( $rows[ (int) $id ] ) ) {
						$row        = $rows[ (int) $id ];
						$row['ids'] = array( (int) $id );
						$issues[]   = $row;
					}
				}

				$post_id = (int) $group['post_id'];

				$result['pages'][] = array(
					'url'      => $group['url'],
					'url_hash' => $group['url_hash'],
					'post_id'  => $post_id,
					'title'    => $post_id > 0 ? get_the_title( $post_id ) : self::url_title( $group['url'] ),
					'counts'   => array(
						'critical' => (int) $group['critical_count'],
						'warning'  => (int) $group['warning_count'],
						'notice'   => (int) $group['notice_count'],
					),
					'severity' => array( 3 => 'critical', 2 => 'warning', 1 => 'notice' )[ (int) $group['sev'] ],
					'issues'   => $issues,
				);
			}
		}

		$result['pages_total'] = max( 1, (int) ceil( $result['total'] / $per_page ) );

		return $result;
	}

	/**
	 * A readable title for a URL without a post.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function url_title( $url ) {
		if ( untrailingslashit( (string) $url ) === untrailingslashit( home_url( '/' ) ) ) {
			return __( 'Home page', 'technical-site-auditor' );
		}

		$path = wp_parse_url( (string) $url, PHP_URL_PATH );

		return $path ? $path : (string) $url;
	}

	/**
	 * When each issue was first seen, across scans, for a set of rows.
	 *
	 * Page issues are matched on URL + type, site-wide ones on type. An
	 * issue counts as "new" when no earlier scan had it - only shown when
	 * there is an earlier completed scan to compare with.
	 *
	 * @param array[] $rows Issue rows (id, url_hash, issue_type, created_at).
	 * @param array   $scan Scan row.
	 * @return array<int,array{first:string,new:bool}> Issue ID => info.
	 */
	public static function first_seen( $rows, $scan ) {
		global $wpdb;

		$out = array();

		if ( empty( $rows ) || ! is_array( $scan ) ) {
			return $out;
		}

		$table = $wpdb->prefix . 'wtsa_issues';
		$scans = $wpdb->prefix . 'wtsa_scans';

		static $has_earlier = array();

		if ( ! isset( $has_earlier[ (int) $scan['id'] ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$has_earlier[ (int) $scan['id'] ] = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$scans} WHERE status = 'completed' AND id < %d LIMIT 1", (int) $scan['id'] ) );
		}

		$compare = $has_earlier[ (int) $scan['id'] ];
		$start   = ! empty( $scan['started_at'] ) ? strtotime( $scan['started_at'] ) : 0;
		$types   = array();
		$hashes  = array();

		foreach ( $rows as $row ) {
			$types[ $row['issue_type'] ] = true;
			$hashes[ $row['url_hash'] ]  = true;
		}

		$type_in = implode( ',', array_map( array( $wpdb, 'prepare' ), array_fill( 0, count( $types ), '%s' ), array_keys( $types ) ) );
		$hash_in = implode( ',', array_map( array( $wpdb, 'prepare' ), array_fill( 0, count( $hashes ), '%s' ), array_keys( $hashes ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$by_page = $wpdb->get_results( "SELECT url_hash, issue_type, MIN(created_at) AS first FROM {$table} WHERE issue_type IN ({$type_in}) AND url_hash IN ({$hash_in}) GROUP BY url_hash, issue_type", ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$by_type = $wpdb->get_results( "SELECT issue_type, MIN(created_at) AS first FROM {$table} WHERE issue_type IN ({$type_in}) GROUP BY issue_type", ARRAY_A );

		$page_map = array();
		$type_map = array();

		foreach ( (array) $by_page as $row ) {
			$page_map[ $row['url_hash'] . '|' . $row['issue_type'] ] = $row['first'];
		}

		foreach ( (array) $by_type as $row ) {
			$type_map[ $row['issue_type'] ] = $row['first'];
		}

		foreach ( $rows as $row ) {
			$site  = WTSA_Issue_Classifier::is_site_wide( $row['issue_type'], $row );
			$key   = $row['url_hash'] . '|' . $row['issue_type'];
			$first = $site
				? ( isset( $type_map[ $row['issue_type'] ] ) ? $type_map[ $row['issue_type'] ] : $row['created_at'] )
				: ( isset( $page_map[ $key ] ) ? $page_map[ $key ] : $row['created_at'] );

			$out[ (int) $row['id'] ] = array(
				'first' => $first,
				'new'   => $compare && $start > 0 && strtotime( $first ) >= $start,
			);
		}

		return $out;
	}

	/**
	 * Checks that ran in a scan and found nothing.
	 *
	 * Built from the checkers the scan ran (scans.settings['checkers']), not
	 * the ones enabled now, and without checkers the scanner had to skip
	 * after they failed. A type with any row in the scan - open, ignored or
	 * resolved - did not pass.
	 *
	 * @param array $scan Scan row.
	 * @return array<string,array> Checker name => list of check titles.
	 */
	public static function get_passed_checks( $scan ) {
		global $wpdb;

		if ( ! is_array( $scan ) ) {
			return array();
		}

		$settings = is_array( $scan['settings'] ) ? $scan['settings'] : array();
		$ran      = isset( $settings['checkers'] ) && is_array( $settings['checkers'] ) ? $settings['checkers'] : array();
		$checkers = WTSA_Core::instance()->get_checkers();
		$skipped  = array_keys( self::get_completeness( $scan )['checkers'] );
		$table    = $wpdb->prefix . 'wtsa_issues';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$found = array_flip( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT issue_type FROM {$table} WHERE scan_id = %d", (int) $scan['id'] ) ) );

		$passed = array();

		foreach ( $ran as $slug ) {
			if ( ! isset( $checkers[ $slug ] ) || in_array( $slug, $skipped, true ) ) {
				continue;
			}

			try {
				$definitions = (array) $checkers[ $slug ]->get_issue_definitions();
			} catch ( Throwable $e ) {
				continue;
			}

			foreach ( $definitions as $type => $definition ) {
				if ( isset( $found[ $type ] ) || ! is_array( $definition ) || empty( $definition['title'] ) ) {
					continue;
				}

				$passed[ $checkers[ $slug ]->get_name() ][] = $definition['title'];
			}
		}

		ksort( $passed );

		return $passed;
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
	 * Verify an AJAX request that touches backups or restores.
	 *
	 * @return void Dies on failure.
	 */
	private function verify_backup_ajax() {
		$this->verify_ajax();

		if ( ! self::can_manage_backups() ) {
			wp_send_json_error( array( 'message' => __( 'On a multisite network only a super admin can create, restore or delete backups.', 'technical-site-auditor' ) ) );
		}
	}

	/**
	 * Issue IDs from the request.
	 *
	 * @return int[]
	 */
	private function request_ids() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$ids = isset( $_POST['issue_ids'] ) ? (array) wp_unslash( $_POST['issue_ids'] ) : array();

		if ( empty( $ids ) && isset( $_POST['issue_id'] ) ) {
			$ids = array( wp_unslash( $_POST['issue_id'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return array_values( array_filter( array_map( 'absint', $ids ) ) );
	}

	/**
	 * AJAX: Start a scan.
	 *
	 * @return void
	 */
	public function ajax_start_scan() {
		$this->verify_ajax();

		$latest = self::get_latest_scan();

		if ( $latest && 'running' === $latest['status'] ) {
			wp_send_json_success(
				array(
					'scan_id'    => (int) $latest['id'],
					'total_urls' => (int) $latest['total_urls'],
					'message'    => __( 'A scan is already running - showing its progress.', 'technical-site-auditor' ),
				)
			);
		}

		try {
			$scanner = WTSA_Core::instance()->get_scanner();
			$scan_id = $scanner->start();
		} catch ( Throwable $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}

		$scan = WTSA_Core::instance()->get_database()->get_scan( $scan_id );

		wp_send_json_success(
			array(
				'scan_id'    => $scan_id,
				'total_urls' => $scan ? (int) $scan['total_urls'] : 0,
				'message'    => __( 'Scan started.', 'technical-site-auditor' ),
			)
		);
	}

	/**
	 * AJAX: Process the next batch and report progress.
	 *
	 * A failed or cancelled scan reports the server's message, so the UI can
	 * show it with a "Run again" button instead of hanging on "in progress".
	 *
	 * @return void
	 */
	public function ajax_get_progress() {
		$this->verify_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$scan_id = isset( $_POST['scan_id'] ) ? absint( $_POST['scan_id'] ) : 0;

		if ( ! $scan_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid scan ID.', 'technical-site-auditor' ) ) );
		}

		$database = WTSA_Core::instance()->get_database();

		try {
			$progress = WTSA_Core::instance()->get_scanner()->process_batch( $scan_id );
		} catch ( Throwable $e ) {
			// The batch threw; report the current state so polling continues.
			$scan = $database->get_scan( $scan_id );

			if ( ! $scan ) {
				wp_send_json_error( array( 'message' => $e->getMessage() ) );
			}

			$total    = (int) $scan['total_urls'];
			$progress = array(
				'status'       => (string) $scan['status'],
				'scanned_urls' => (int) $scan['scanned_urls'],
				'total_urls'   => $total,
				'issues_found' => (int) $scan['issues_found'],
				'progress'     => $total > 0 ? (int) round( ( (int) $scan['scanned_urls'] / $total ) * 100 ) : 0,
				'error'        => $e->getMessage(),
			);
		}

		if ( isset( $progress['status'] ) && in_array( $progress['status'], array( 'failed', 'cancelled' ), true ) && empty( $progress['message'] ) ) {
			$scan                = $database->get_scan( $scan_id );
			$progress['message'] = ( $scan && ! empty( $scan['error_message'] ) )
				? (string) $scan['error_message']
				: ( 'cancelled' === $progress['status']
					? __( 'The scan was cancelled.', 'technical-site-auditor' )
					: __( 'The scan stopped with an error. Turn on debug logging under Settings → Advanced and run it again to see why.', 'technical-site-auditor' ) );
		}

		if ( isset( $progress['status'] ) && 'completed' === $progress['status'] ) {
			$progress['pages_scanned'] = isset( $progress['pages_scanned'] ) ? (int) $progress['pages_scanned'] : (int) $progress['scanned_urls'];
			self::apply_ignored_checks( $scan_id );
		}

		wp_send_json_success( $progress );
	}

	/**
	 * AJAX: Cancel a scan.
	 *
	 * @return void
	 */
	public function ajax_cancel_scan() {
		$this->verify_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$scan_id = isset( $_POST['scan_id'] ) ? absint( $_POST['scan_id'] ) : 0;

		if ( ! $scan_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid scan ID.', 'technical-site-auditor' ) ) );
		}

		if ( WTSA_Core::instance()->get_scanner()->cancel( $scan_id ) ) {
			wp_send_json_success( array( 'message' => __( 'Scan cancelled.', 'technical-site-auditor' ) ) );
		}

		wp_send_json_error( array( 'message' => __( 'Could not cancel scan.', 'technical-site-auditor' ) ) );
	}

	/**
	 * AJAX: Save settings.
	 *
	 * Every Settings tab is its own form and sends settings[_tab]. Keys are
	 * only touched when the form that owns them was submitted, so saving one
	 * tab never resets a checkbox on another.
	 *
	 * @return void
	 */
	public function ajax_save_settings() {
		$this->verify_ajax();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$settings = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();
		$tab      = isset( $settings['_tab'] ) ? sanitize_key( $settings['_tab'] ) : '';

		$sanitized = array();

		if ( 'scanning' === $tab ) {
			$sanitized['scan_post_types'] = isset( $settings['scan_post_types'] ) && is_array( $settings['scan_post_types'] )
				? array_values( array_map( 'sanitize_key', array_filter( $settings['scan_post_types'] ) ) )
				: array();
			$sanitized['scan_taxonomies'] = isset( $settings['scan_taxonomies'] ) && is_array( $settings['scan_taxonomies'] )
				? array_values( array_map( 'sanitize_key', array_filter( $settings['scan_taxonomies'] ) ) )
				: array();
			$sanitized['scan_authors']    = ! empty( $settings['scan_authors'] );

			// Vulnerability lookups (3.4, default on): only when the form
			// carried the field.
			if ( isset( $settings['vulnerability_lookups_present'] ) ) {
				$sanitized['vulnerability_lookups'] = ! empty( $settings['vulnerability_lookups'] );
			}

			if ( isset( $settings['batch_size'] ) ) {
				$sanitized['batch_size'] = max( 1, min( 20, absint( $settings['batch_size'] ) ) );
			}

			if ( isset( $settings['request_timeout'] ) ) {
				$sanitized['request_timeout'] = max( 5, min( 30, absint( $settings['request_timeout'] ) ) );
			}

			if ( isset( $settings['exclude_urls'] ) ) {
				$raw                       = sanitize_textarea_field( (string) $settings['exclude_urls'] );
				$sanitized['exclude_urls'] = array_values( array_filter( array_map( 'trim', explode( "\n", $raw ) ) ) );
			}
		}

		if ( 'advanced' === $tab ) {
			$sanitized['delete_data_on_uninstall'] = ! empty( $settings['delete_data_on_uninstall'] );
			$sanitized['debug_logging']            = ! empty( $settings['debug_logging'] );

			// 404 log (3.4, default on): only when the form carried the field.
			if ( isset( $settings['monitor_404_present'] ) ) {
				$sanitized['monitor_404'] = ! empty( $settings['monitor_404'] );
			}

			if ( isset( $settings['debug_log_days'] ) ) {
				$sanitized['debug_log_days'] = max( 1, min( 30, absint( $settings['debug_log_days'] ) ) );
			}

			if ( isset( $settings['debug_log_max_size'] ) ) {
				$sanitized['debug_log_max_size'] = max( 1, min( 50, absint( $settings['debug_log_max_size'] ) ) );
			}

			$fix_options = isset( $_POST['fix_options'] ) && is_array( $_POST['fix_options'] ) ? wp_unslash( $_POST['fix_options'] ) : array();
		}

		if ( ! empty( $sanitized ) ) {
			$current = get_option( 'wtsa_settings', array() );
			update_option( 'wtsa_settings', array_merge( is_array( $current ) ? $current : array(), $sanitized ) );
		}

		// After the settings are stored: the AI-crawler apply inside can end
		// the request with an error, and the toggles above must not be lost.
		if ( isset( $fix_options ) ) {
			$this->save_fix_options( $fix_options );
		}

		if ( 'checks' === $tab ) {
			// Thresholds: only the known keys, each in the type of its default.
			if ( isset( $_POST['thresholds'] ) && is_array( $_POST['thresholds'] ) ) {
				$input    = wp_unslash( $_POST['thresholds'] );
				$defaults = WTSA_Core::default_thresholds();
				$current  = get_option( 'wtsa_thresholds', array() );
				$current  = is_array( $current ) ? $current : array();

				foreach ( $defaults as $key => $default ) {
					if ( ! isset( $input[ $key ] ) || '' === $input[ $key ] ) {
						continue;
					}

					$current[ $key ] = is_float( $default ) ? max( 0, (float) $input[ $key ] ) : absint( $input[ $key ] );
				}

				update_option( 'wtsa_thresholds', $current );
			}

			// Checkers: every registered checker gets an explicit on/off.
			$posted   = isset( $_POST['active_checkers'] ) && is_array( $_POST['active_checkers'] ) ? wp_unslash( $_POST['active_checkers'] ) : array();
			$checkers = array();

			foreach ( array_keys( WTSA_Core::instance()->get_checkers() ) as $slug ) {
				$checkers[ $slug ] = ! empty( $posted[ $slug ] );
			}

			update_option( 'wtsa_active_checkers', $checkers );

			// Affiliate hosts (3.4): one host per line; empty switches the
			// affiliate link check off.
			if ( isset( $_POST['affiliate_hosts'] ) && class_exists( 'WTSA_Checker_External_Links' ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reduced to valid host names by sanitize_affiliate_hosts().
				$affiliate_raw = is_string( $_POST['affiliate_hosts'] ) ? wp_unslash( $_POST['affiliate_hosts'] ) : '';

				update_option( 'wtsa_affiliate_hosts', WTSA_Checker_External_Links::sanitize_affiliate_hosts( sanitize_textarea_field( $affiliate_raw ) ) );
			}
		}

		
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'technical-site-auditor' ) ) );
	}

	/**
	 * Store the "Fix options" of Settings → Advanced.
	 *
	 * Each is configuration a fixer reads; none switches a fix on. Stored
	 * without autoload so WTSA_Runtime never mistakes them for an active fix.
	 *
	 * @param array $options Submitted fix options.
	 * @return void
	 */
	private function save_fix_options( $options ) {
		if ( isset( $options['xmlrpc_mode'] ) ) {
			update_option( 'wtsa_xmlrpc_mode', 'auth' === $options['xmlrpc_mode'] ? 'auth' : 'block', false );
		}

		// HSTS and Defer JavaScript are free fixes (3.3 rule), so their
		// options are saved in both builds, licence or not.
		if ( isset( $options['hsts_max_age'] ) ) {
			$age = absint( $options['hsts_max_age'] );

			if ( in_array( $age, self::hsts_max_age_choices(), true ) ) {
				update_option( 'wtsa_hsts_max_age', $age, false );
			}

			update_option( 'wtsa_hsts_include_subdomains', ! empty( $options['hsts_include_subdomains'] ) ? 1 : 0, false );
		}

		if ( isset( $options['defer_scripts_exclude'] ) ) {
			update_option( 'wtsa_defer_scripts_exclude', sanitize_text_field( $options['defer_scripts_exclude'] ), false );
		}

		// security.txt contact (3.4): empty means "the site admin address".
		if ( isset( $options['security_txt_contact'] ) ) {
			$contact = sanitize_email( is_string( $options['security_txt_contact'] ) ? trim( $options['security_txt_contact'] ) : '' );

			if ( '' === $contact ) {
				delete_option( 'wtsa_security_txt_contact' );
			} else {
				update_option( 'wtsa_security_txt_contact', $contact, false );
			}
		}

		
	}

	/**
	 * HSTS max-age choices in seconds (1 day ... 1 year).
	 *
	 * @return int[]
	 */
	public static function hsts_max_age_choices() {
		return array( 86400, 604800, 2592000, 15552000, 31536000 );
	}

	

	/**
	 * Send the outcome of a bulk state change.
	 *
	 * @param int    $count   Rows changed.
	 * @param string $message Message.
	 * @return void
	 */
	private function send_count( $count, $message ) {
		wp_send_json_success(
			array(
				'count'   => (int) $count,
				'message' => $message,
			)
		);
	}

	/**
	 * AJAX: Mark issues as resolved ("Mark as resolved").
	 *
	 * @return void
	 */
	public function ajax_mark_fixed() {
		$this->verify_ajax();
		$this->bulk_state( 'resolve' );
	}

	/**
	 * AJAX: Bulk "Mark as resolved".
	 *
	 * @return void
	 */
	public function ajax_bulk_fix() {
		$this->verify_ajax();
		$this->bulk_state( 'resolve' );
	}

	/**
	 * AJAX: Ignore issues.
	 *
	 * @return void
	 */
	public function ajax_mark_ignored() {
		$this->verify_ajax();
		$this->bulk_state( 'ignore' );
	}

	/**
	 * AJAX: Bulk ignore.
	 *
	 * @return void
	 */
	public function ajax_bulk_ignore() {
		$this->verify_ajax();
		$this->bulk_state( 'ignore' );
	}

	/**
	 * AJAX: Restore ignored issues.
	 *
	 * @return void
	 */
	public function ajax_mark_unignored() {
		$this->verify_ajax();
		$this->bulk_state( 'restore' );
	}

	/**
	 * AJAX: Bulk restore.
	 *
	 * @return void
	 */
	public function ajax_bulk_unignore() {
		$this->verify_ajax();
		$this->bulk_state( 'restore' );
	}

	/**
	 * AJAX: Reopen resolved issues.
	 *
	 * @return void
	 */
	public function ajax_mark_unfixed() {
		$this->verify_ajax();
		$this->bulk_state( 'reopen' );
	}

	/**
	 * AJAX: Bulk reopen.
	 *
	 * @return void
	 */
	public function ajax_bulk_unfixed() {
		$this->verify_ajax();
		$this->bulk_state( 'reopen' );
	}

	/**
	 * Change the state of the requested issues.
	 *
	 * @param string $change resolve|ignore|restore|reopen.
	 * @return void
	 */
	private function bulk_state( $change ) {
		$ids = $this->request_ids();

		if ( empty( $ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No issues selected.', 'technical-site-auditor' ) ) );
		}

		$database = WTSA_Core::instance()->get_database();
		$count    = 0;

		foreach ( $ids as $id ) {
			switch ( $change ) {
				case 'resolve':
					$done = $database->mark_fixed( $id );
					break;
				case 'ignore':
					$done = $database->mark_ignored( $id );
					break;
				case 'restore':
					$done = $database->mark_unignored( $id );
					break;
				default:
					$done = $database->mark_unfixed( $id );
					break;
			}

			if ( $done ) {
				++$count;
			}
		}

		$messages = array(
			/* translators: %d: number of issues */
			'resolve' => _n( '%d issue marked as resolved.', '%d issues marked as resolved.', $count, 'technical-site-auditor' ),
			/* translators: %d: number of issues */
			'ignore'  => _n( '%d issue ignored.', '%d issues ignored.', $count, 'technical-site-auditor' ),
			/* translators: %d: number of issues */
			'restore' => _n( '%d issue restored.', '%d issues restored.', $count, 'technical-site-auditor' ),
			/* translators: %d: number of issues */
			'reopen'  => _n( '%d issue reopened.', '%d issues reopened.', $count, 'technical-site-auditor' ),
		);

		$this->send_count( $count, sprintf( $messages[ $change ], $count ) );
	}

	/**
	 * AJAX: Ignore a check everywhere (this type on every page, now and in
	 * later scans).
	 *
	 * @return void
	 */
	public function ajax_ignore_check() {
		$this->verify_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$type = isset( $_POST['issue_type'] ) ? sanitize_key( wp_unslash( $_POST['issue_type'] ) ) : '';

		if ( '' === $type ) {
			wp_send_json_error( array( 'message' => __( 'Invalid issue type.', 'technical-site-auditor' ) ) );
		}

		$types   = self::get_ignored_checks();
		$types[] = $type;

		update_option( self::IGNORED_CHECKS_OPTION, array_values( array_unique( $types ) ), false );

		$scan  = self::get_latest_completed_scan();
		$count = $scan ? self::apply_ignored_checks( (int) $scan['id'] ) : 0;

		$this->send_count(
			$count,
			sprintf(
				/* translators: %d: number of issues */
				_n( 'Check ignored everywhere (%d issue hidden).', 'Check ignored everywhere (%d issues hidden).', $count, 'technical-site-auditor' ),
				$count
			)
		);
	}

	/**
	 * AJAX: Stop ignoring a check everywhere.
	 *
	 * @return void
	 */
	public function ajax_unignore_check() {
		$this->verify_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$type = isset( $_POST['issue_type'] ) ? sanitize_key( wp_unslash( $_POST['issue_type'] ) ) : '';

		if ( '' === $type ) {
			wp_send_json_error( array( 'message' => __( 'Invalid issue type.', 'technical-site-auditor' ) ) );
		}

		update_option( self::IGNORED_CHECKS_OPTION, array_values( array_diff( self::get_ignored_checks(), array( $type ) ) ), false );

		$count = WTSA_Core::instance()->get_database()->unignore_issue_type( $type );

		$this->send_count(
			$count,
			sprintf(
				/* translators: %d: number of issues */
				_n( 'The check is no longer ignored (%d issue restored).', 'The check is no longer ignored (%d issues restored).', $count, 'technical-site-auditor' ),
				$count
			)
		);
	}

	/**
	 * AJAX: Re-check one URL, or one site-wide check, of the latest scan.
	 *
	 * @return void
	 */
	public function ajax_recheck_url() {
		$this->verify_ajax();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$scan_id = isset( $_POST['scan_id'] ) ? absint( $_POST['scan_id'] ) : 0;
		$url     = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$mode    = isset( $_POST['mode'] ) && 'site' === $_POST['mode'] ? 'site' : 'page';
		$type    = isset( $_POST['issue_type'] ) ? sanitize_key( wp_unslash( $_POST['issue_type'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$ids = $this->request_ids();

		if ( ! $scan_id || ( 'page' === $mode && '' === $url ) || ( 'site' === $mode && '' === $type ) ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to re-check.', 'technical-site-auditor' ) ) );
		}

		$scanner = WTSA_Core::instance()->get_scanner();

		if ( ! $scanner || ! method_exists( $scanner, 'rescan_url' ) ) {
			wp_send_json_error( array( 'message' => __( 'Re-checking is not available.', 'technical-site-auditor' ) ) );
		}

		try {
			$result = $scanner->rescan_url( $scan_id, $url, $mode, $type );
		} catch ( Throwable $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		// Outcome for the rows the user re-checked.
		$rows = array();

		foreach ( $ids as $id ) {
			if ( in_array( $id, $result['resolved'], true ) ) {
				$rows[ $id ] = 'resolved';
			} elseif ( in_array( $id, $result['still'], true ) ) {
				$rows[ $id ] = 'still';
			} else {
				$rows[ $id ] = 'unknown';
			}
		}

		$parts = array(
			sprintf(
				/* translators: %d: number of issues */
				_n( '%d issue still detected.', '%d issues still detected.', count( $result['still'] ), 'technical-site-auditor' ),
				count( $result['still'] )
			),
			sprintf(
				/* translators: %d: number of issues */
				_n( '%d issue no longer detected and marked as resolved.', '%d issues no longer detected and marked as resolved.', count( $result['resolved'] ), 'technical-site-auditor' ),
				count( $result['resolved'] )
			),
		);

		if ( $result['added'] > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: number of issues */
				_n( '%d new issue found.', '%d new issues found.', $result['added'], 'technical-site-auditor' ),
				$result['added']
			);
		}

		wp_send_json_success(
			array(
				'message'  => implode( ' ', $parts ),
				'rows'     => $rows,
				'still'    => $result['still'],
				'resolved' => $result['resolved'],
				'added'    => (int) $result['added'],
			)
		);
	}

	/**
	 * Normalise a fixer result for the browser: success, message, and the
	 * optional warning and reason, which the UI always shows.
	 *
	 * @param array $result Fixer / manager result.
	 * @return array
	 */
	private static function fix_response( $result ) {
		$result = is_array( $result ) ? $result : array();
		$out    = array(
			'message' => isset( $result['message'] ) ? wp_strip_all_tags( (string) $result['message'] ) : '',
		);

		foreach ( array( 'warning', 'reason' ) as $key ) {
			if ( ! empty( $result[ $key ] ) && ( ! isset( $result['message'] ) || $result[ $key ] !== $result['message'] ) ) {
				$out[ $key ] = wp_strip_all_tags( (string) $result[ $key ] );
			}
		}

		if ( isset( $result['backup_id'] ) ) {
			$out['backup_id'] = (int) $result['backup_id'];
		}

		return $out;
	}

	/**
	 * AJAX: Apply a fix by action slug (Fixes page).
	 *
	 * Free build: only WTSA_Fixer_Manager::free_actions(). Pro: every fix
	 * with a licence, the free set without one.
	 *
	 * @return void
	 */
	public function ajax_apply_fix() {
		$this->verify_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$action = isset( $_POST['fix_action'] ) ? sanitize_key( wp_unslash( $_POST['fix_action'] ) ) : '';

		$this->apply_action( $action, true );
	}

	/**
	 * AJAX: Apply the fix for an issue type (Issues screen "Fix" button).
	 *
	 * Does NOT mark the issue resolved: the fix is applied, the issue stays
	 * until a re-check or the next scan no longer finds it.
	 *
	 * @return void
	 */
	public function ajax_apply_fix_for_issue() {
		$this->verify_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$issue_type = isset( $_POST['issue_type'] ) ? sanitize_key( wp_unslash( $_POST['issue_type'] ) ) : '';

		if ( '' === $issue_type ) {
			wp_send_json_error( array( 'message' => __( 'Invalid issue type.', 'technical-site-auditor' ) ) );
		}

		$action = self::get_issue_fix_action( $issue_type );

		if ( '' === $action ) {
			wp_send_json_error( array( 'message' => __( 'There is no one-click fix for this issue. Follow "How to fix" instead.', 'technical-site-auditor' ) ) );
		}

		$this->apply_action( $action, false, $issue_type );
	}

	/**
	 * Whether the apply request carries the user's confirmation (confirmed=1,
	 * sent by the confirmation dialog of a fix that asks first).
	 *
	 * @return bool
	 */
	private static function request_confirmed() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax() by every caller.
		return isset( $_POST['confirmed'] ) && '1' === sanitize_key( wp_unslash( $_POST['confirmed'] ) );
	}

	/**
	 * The confirmation a fix needs before it is applied, '' for none.
	 *
	 * The fixer's own get_confirm_text() (scoped to the issue type on the
	 * Issues path), else - Issues path only - the confirm text an open issue
	 * of that type carries in its details (WTSA_Checker_Base::create_issue(): staging sites,
	 * business decisions). Used by the Issues rows, the Fixes cards and the
	 * server-side check of the apply AJAX handlers, so all three agree.
	 *
	 * @param WTSA_Fixer_Base|null $fixer      Fixer.
	 * @param string               $issue_type Issue type ('' = the fixer as a whole).
	 * @return string Plain text.
	 */
	public static function confirm_text_for( $fixer, $issue_type = '' ) {
		static $cache = array();

		if ( ! $fixer ) {
			return '';
		}

		$key = $fixer->get_action() . '|' . $issue_type;

		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}

		$fixer->set_issue_scope( $issue_type );
		$text = (string) $fixer->get_confirm_text();

		// The issue's own text only matters for the Issues button; the Fixes
		// card (no issue type) asks what the fixer asks.
		$types = array( $issue_type );
		$scan  = '' === $text && '' !== $issue_type ? self::get_latest_completed_scan() : null;

		if ( $scan ) {
			global $wpdb;

			$table        = $wpdb->prefix . 'wtsa_issues';
			$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$raw = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT details FROM {$table} WHERE scan_id = %d AND issue_type IN ({$placeholders}) AND is_fixed = 0 AND ignored = 0 AND fix_type = 'auto' AND details LIKE %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					array_merge( array( (int) $scan['id'] ), $types, array( '%' . $wpdb->esc_like( '"confirm":' ) . '%' ) )
				)
			);

			$details = $raw ? json_decode( (string) $raw, true ) : null;

			if ( is_array( $details ) && ! empty( $details['confirm'] ) && is_string( $details['confirm'] ) ) {
				$text = $details['confirm'];
			}
		}

		$cache[ $key ] = wp_strip_all_tags( $text );

		return $cache[ $key ];
	}

	/**
	 * Refuse an apply request that needs a confirmation it did not carry.
	 *
	 * The dialog is the JS side; this is the server side, so a direct AJAX
	 * call cannot skip the question.
	 *
	 * @param WTSA_Fixer_Base $fixer      Fixer.
	 * @param string          $issue_type Issue type ('' = the fixer as a whole).
	 * @return void Sends a JSON error and exits when unconfirmed.
	 */
	private static function require_confirmation( $fixer, $issue_type = '' ) {
		$text = self::confirm_text_for( $fixer, $issue_type );

		if ( '' !== $text && ! self::request_confirmed() ) {
			wp_send_json_error(
				array(
					'message'       => __( 'This fix needs your confirmation first. Reload the page and click the button again.', 'technical-site-auditor' ),
					'needs_confirm' => $text,
				)
			);
		}
	}

	/**
	 * Apply one fix action and answer the AJAX request.
	 *
	 * @param string $action            Fixer action.
	 * @param bool   $mark_claimed      Mark the claimed issues of the latest scan resolved
	 *                                  (Fixes page behaviour; the Issues screen does not).
	 * @param string $issue_type        Issues screen: the issue type the Fix button was for
	 *                                  (the fixer acts on that type only).
	 * @return void
	 */
	private function apply_action( $action, $mark_claimed, $issue_type = '' ) {
		$manager = WTSA_Core::instance()->get_fixer_manager();
		$fixer   = ( $manager && '' !== $action ) ? $manager->get_fixer( $action ) : null;

		if ( ! $fixer ) {
			wp_send_json_error( array( 'message' => __( 'Unknown fix.', 'technical-site-auditor' ) ) );
		}

		$action = $fixer->get_action();

		if ( ! self::can_apply_action( $action ) ) {
			
			wp_send_json_error( array( 'message' => __( 'This fix is not available in this version.', 'technical-site-auditor' ) ) );
		}

		$requires = $fixer->get_optimizer_requires();

		if ( '' !== $requires && ! self::requirement_met( $requires ) ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: plugin or theme name */
						__( 'This fix requires %s.', 'technical-site-auditor' ),
						self::requirement_label( $requires )
					),
				)
			);
		}

		// A judgement call (staging site, business decision, every URL
		// changing) needs the user's yes - checked here, not only in JS.
		self::require_confirmation( $fixer, $issue_type );

		// The Issues button applies the fix for this one issue type.
		$fixer->set_issue_scope( $issue_type );

		$logger = WTSA_Core::instance()->get_logger();

		try {
			$result = $manager->apply_fix( $action );
		} catch ( Throwable $e ) {
			if ( $logger ) {
				$logger->error( 'Fix threw', array( 'fix' => $action, 'error' => $e->getMessage() ) );
			}

			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}

		$response = self::fix_response( $result );

		if ( empty( $result['success'] ) ) {
			if ( '' === $response['message'] ) {
				$response['message'] = __( 'The fix could not be applied.', 'technical-site-auditor' );
			}

			wp_send_json_error( $response );
		}

		if ( $fixer->is_one_time_cleanup() ) {
			update_option( 'wtsa_last_' . $action . '_run', time(), false );
		}

		if ( $mark_claimed && empty( $result['incomplete'] ) ) {
			self::mark_issues_fixed_by_types( (array) $fixer->get_related_issues() );
		}

		if ( '' === $response['message'] ) {
			$response['message'] = __( 'Fix applied.', 'technical-site-auditor' );
		}

		$response['action'] = $action;

		wp_send_json_success( $response );
	}

	/**
	 * AJAX: Undo one fix from its undo record.
	 *
	 * Never licence-gated: a lapsed licence must not lock a site out of
	 * restoring what the plugin changed. The free build undoes the free set.
	 *
	 * @return void
	 */
	public function ajax_revert_fix() {
		$this->verify_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$backup_id = isset( $_POST['backup_id'] ) ? absint( $_POST['backup_id'] ) : 0;
		$result    = $this->revert_record( $backup_id );
		$response  = self::fix_response( $result );

		if ( empty( $result['success'] ) ) {
			wp_send_json_error( $response );
		}

		wp_send_json_success( $response );
	}

	/**
	 * AJAX: Undo several fixes from their undo records.
	 *
	 * @return void
	 */
	public function ajax_revert_all_fixes() {
		$this->verify_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$ids = isset( $_POST['backup_ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['backup_ids'] ) ) ) : array();

		if ( empty( $ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No fixes to undo.', 'technical-site-auditor' ) ) );
		}

		$done   = array();
		$failed = array();

		foreach ( $ids as $id ) {
			$result = $this->revert_record( $id );

			if ( ! empty( $result['success'] ) ) {
				$done[] = $id;
			} else {
				$failed[ $id ] = isset( $result['message'] ) ? (string) $result['message'] : '';
			}
		}

		$message = sprintf(
			/* translators: 1: number undone, 2: number that failed */
			__( 'Undone: %1$d. Could not undo: %2$d.', 'technical-site-auditor' ),
			count( $done ),
			count( $failed )
		);

		if ( ! empty( $failed ) ) {
			$message .= ' ' . implode( ' ', array_unique( array_filter( $failed ) ) );
		}

		$payload = array(
			'message' => $message,
			'done'    => $done,
			'failed'  => array_keys( $failed ),
		);

		if ( empty( $done ) ) {
			wp_send_json_error( $payload );
		}

		wp_send_json_success( $payload );
	}

	/**
	 * Undo one undo record.
	 *
	 * @param int $backup_id Backup record ID.
	 * @return array Result (success, message, warning?).
	 */
	private function revert_record( $backup_id ) {
		$manager = WTSA_Core::instance()->get_fixer_manager();

		if ( ! $backup_id || ! $manager ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid undo record.', 'technical-site-auditor' ),
			);
		}

		$backup = new WTSA_Backup_Manager();
		$record = $backup->get_backup( $backup_id );

		if ( ! $record ) {
			return array(
				'success' => false,
				'message' => __( 'Undo record not found.', 'technical-site-auditor' ),
			);
		}

		$fixer = $manager->get_fixer( $record['fix_action'] );

		if ( ! $fixer || ! in_array( $fixer->get_action(), WTSA_Fixer_Manager::free_actions(), true ) ) {
			return array(
				'success' => false,
				'message' => __( 'This fix cannot be undone here. Turn it off from the "Active now" list instead.', 'technical-site-auditor' ),
			);
		}

		try {
			$result = $manager->revert_fix( $backup_id );
		} catch ( Throwable $e ) {
			return array(
				'success' => false,
				'message' => $e->getMessage(),
			);
		}

		if ( ! empty( $result['success'] ) && $fixer ) {
			self::reopen_issues_by_types( (array) $fixer->get_related_issues() );
		}

		return $result;
	}

	/**
	 * Mark the open issues of the given types in the latest scan resolved.
	 *
	 * Used when a fix is switched on from the Fixes page. Limited to the
	 * latest completed scan - 3.2 rewrote every scan in the history.
	 *
	 * @param string[] $issue_types Issue types.
	 * @return int Rows changed.
	 */
	public static function mark_issues_fixed_by_types( $issue_types ) {
		global $wpdb;

		$scan        = self::get_latest_completed_scan();
		$issue_types = array_values( array_filter( array_map( 'sanitize_key', (array) $issue_types ) ) );

		if ( empty( $issue_types ) || ! $scan ) {
			return 0;
		}

		$table        = $wpdb->prefix . 'wtsa_issues';
		$placeholders = implode( ',', array_fill( 0, count( $issue_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET is_fixed = 1, fixed_at = %s WHERE scan_id = %d AND issue_type IN ({$placeholders}) AND is_fixed = 0 AND ignored = 0",
				array_merge( array( wtsa_current_time(), (int) $scan['id'] ), $issue_types )
			)
		);
	}

	/**
	 * Reopen issues of the given types in the latest scan (a fix was undone).
	 *
	 * @param string[] $issue_types Issue types.
	 * @return int Rows changed.
	 */
	public static function reopen_issues_by_types( $issue_types ) {
		global $wpdb;

		$scan        = self::get_latest_completed_scan();
		$issue_types = array_values( array_filter( array_map( 'sanitize_key', (array) $issue_types ) ) );

		if ( empty( $issue_types ) || ! $scan ) {
			return 0;
		}

		$table        = $wpdb->prefix . 'wtsa_issues';
		$placeholders = implode( ',', array_fill( 0, count( $issue_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET is_fixed = 0, fixed_at = NULL WHERE scan_id = %d AND issue_type IN ({$placeholders}) AND is_fixed = 1",
				array_merge( array( (int) $scan['id'] ), $issue_types )
			)
		);
	}

	/**
	 * AJAX: Turn off a fix that has no usable undo record.
	 *
	 * The free build's "Active now" list (leftovers from a Pro licence and
	 * free fixes applied before undo records existed). Each fixer's own
	 * revert() runs with its stored backup; without a backup only a fix
	 * whose state is its own option is switched off - a fix that changed a
	 * file or server configuration is refused with what to remove by hand,
	 * instead of a "deactivated" that undid nothing.
	 *
	 * mode=all turns off every listed fix and reports each failure.
	 *
	 * @return void
	 */
	public function ajax_cleanup_optimizations() {
		$this->verify_ajax();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'single';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$manager = WTSA_Core::instance()->get_fixer_manager();

		if ( ! $manager ) {
			wp_send_json_error( array( 'message' => __( 'Fix list unavailable.', 'technical-site-auditor' ) ) );
		}

		if ( 'all' === $mode ) {
			$done   = 0;
			$failed = array();

			// One cache purge for the whole list.
			WTSA_Fixer_Manager::defer_cache_purge();

			foreach ( self::get_active_fix_rows() as $row ) {
				if ( 'switch' !== $row['undo'] ) {
					continue;
				}

				$result = $this->switch_off( $row['slug'] );

				if ( ! empty( $result['success'] ) ) {
					++$done;
				} else {
					$failed[] = $row['name'] . ': ' . $result['message'];
				}
			}

			$message = sprintf(
				/* translators: 1: number turned off, 2: number that could not be */
				__( 'Turned off: %1$d. Could not turn off: %2$d.', 'technical-site-auditor' ),
				$done,
				count( $failed )
			);

			if ( ! empty( $failed ) ) {
				$message .= ' ' . implode( ' ', $failed );
			}

			wp_send_json_success( WTSA_Fixer_Manager::flush_deferred_cache_purge( array( 'message' => $message ) ) );
		}

		$result   = $this->switch_off( $slug );
		$response = self::fix_response( $result );

		if ( empty( $result['success'] ) ) {
			wp_send_json_error( $response );
		}

		wp_send_json_success( $response );
	}

	/**
	 * Switch one fix off through its fixer.
	 *
	 * @param string $slug Fix slug (canonical or legacy).
	 * @return array Result: success, message, optional warning.
	 */
	private function switch_off( $slug ) {
		$manager = WTSA_Core::instance()->get_fixer_manager();
		$fixer   = $manager->get_fixer( $slug );
		$options = $manager->get_optimization_options();
		$slug    = $fixer ? $fixer->get_action() : $slug;

		if ( ! $fixer ) {
			// A fix whose fixer is not registered in this build (left behind
			// by a Pro licence): its option is the whole state we know of.
			if ( isset( $options[ $slug ] ) ) {
				foreach ( $options[ $slug ]['options'] as $option ) {
					delete_option( $option );
				}

				return array(
					'success' => true,
					'message' => sprintf(
						/* translators: %s: fix name */
						__( '%s turned off.', 'technical-site-auditor' ),
						$options[ $slug ]['name']
					),
				);
			}

			return array(
				'success' => false,
				'message' => __( 'Unknown fix.', 'technical-site-auditor' ),
			);
		}

		$backup = new WTSA_Backup_Manager();
		$record = null;

		foreach ( $fixer->get_all_actions() as $action ) {
			$record = $backup->get_active_fix( $action );

			if ( $record && ! empty( $record['id'] ) ) {
				break;
			}
		}

		try {
			if ( $record && ! empty( $record['id'] ) && ! empty( $record['can_revert'] ) ) {
				$data   = isset( $record['original_data'] ) && is_array( $record['original_data'] ) ? $record['original_data'] : array();
				$result = $fixer->revert( $data, (int) $record['id'] );

				if ( ! empty( $result['success'] ) ) {
					$backup->mark_reverted( (int) $record['id'] );
				}
			} elseif ( $fixer->has_file_state() ) {
				return array(
					'success' => false,
					'message' => sprintf(
						/* translators: %s: fix name */
						__( '"%s" changed a file or the server configuration and no undo record exists, so it cannot be undone automatically. Remove the change by hand (the block marked "WTSA" in .htaccess, the constant in wp-config.php, or the generated file). Nothing was changed.', 'technical-site-auditor' ),
						$fixer->get_label()
					),
				);
			} elseif ( $fixer->can_revert_without_backup() ) {
				$result = $fixer->revert( array() );
			} else {
				// The fix's own option is its whole state.
				$result = array( 'success' => true );
			}
		} catch ( Throwable $e ) {
			return array(
				'success' => false,
				'message' => $e->getMessage(),
			);
		}

		if ( empty( $result['success'] ) ) {
			return is_array( $result ) ? $result : array(
				'success' => false,
				'message' => __( 'The fix could not be turned off.', 'technical-site-auditor' ),
			);
		}

		WTSA_Fixer_Manager::delete_fixer_options( $fixer );
		WTSA_Fixer_Manager::forget_verification( (string) $fixer->get_action() );

		if ( class_exists( 'WTSA_Fixer_Base' ) ) {
			WTSA_Fixer_Base::flush_active_actions();
		}

		self::reopen_issues_by_types( (array) $fixer->get_related_issues() );

		$out = array(
			'success' => true,
			'message' => ! empty( $result['message'] ) ? (string) $result['message'] : sprintf(
				/* translators: %s: fix name */
				__( '%s turned off.', 'technical-site-auditor' ),
				$fixer->get_label()
			),
		);

		if ( ! empty( $result['warning'] ) ) {
			$out['warning'] = (string) $result['warning'];
		}

		return WTSA_Fixer_Manager::with_cache_purge( $out, $fixer );
	}

	/**
	 * AJAX: Clear debug log.
	 *
	 * @return void
	 */
	public function ajax_clear_log() {
		$this->verify_ajax();

		$logger = WTSA_Core::instance()->get_logger();

		if ( ! $logger ) {
			wp_send_json_error( array( 'message' => __( 'Logger not available.', 'technical-site-auditor' ) ) );
		}

		if ( $logger->clear() ) {
			wp_send_json_success( array( 'message' => __( 'Log cleared.', 'technical-site-auditor' ) ) );
		}

		wp_send_json_error( array( 'message' => __( 'Could not clear log file.', 'technical-site-auditor' ) ) );
	}

	/**
	 * AJAX: send the test e-mail (Settings - Advanced).
	 *
	 * Rate-limited to one per WTSA_Mail_Monitor::TEST_INTERVAL seconds per
	 * site. The result is recorded in the options email_send_failed reads.
	 *
	 * @return void
	 */
	public function ajax_send_test_email() {
		$this->verify_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		$to = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';

		$result = WTSA_Mail_Monitor::send_test( $to );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: Download debug log.
	 *
	 * @return void
	 */
	public function ajax_download_log() {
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

		header( 'Content-Type: text/plain' );
		header( 'Content-Disposition: attachment; filename="wtsa-debug-' . gmdate( 'Y-m-d-His' ) . '.log"' );
		header( 'Content-Length: ' . filesize( $log_path ) );
		header( 'Cache-Control: no-cache, must-revalidate' );
		header( 'Pragma: no-cache' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $log_path );
		exit;
	}

	/**
	 * AJAX (GET): Export the issues of a scan as CSV.
	 *
	 * Exports exactly what the Issues screen shows for the given filters
	 * (status tab, severity, category, fix type, search). Status comes from
	 * the is_fixed / ignored / fix_active columns; headers are translated.
	 *
	 * @return void
	 */
	public function ajax_export_issues() {
		if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( sanitize_key( $_GET['nonce'] ), 'wtsa_export_issues' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'technical-site-auditor' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'technical-site-auditor' ) );
		}

		global $wpdb;

		$scan_id = isset( $_GET['scan_id'] ) ? absint( $_GET['scan_id'] ) : 0;

		if ( ! $scan_id ) {
			$latest  = self::get_latest_completed_scan();
			$scan_id = $latest ? (int) $latest['id'] : 0;
		}

		if ( ! $scan_id ) {
			wp_die( esc_html__( 'No scan data available.', 'technical-site-auditor' ) );
		}

		$filters  = self::issue_filters( wp_unslash( $_GET ) );
		$where    = self::where_sql( $scan_id, $filters );
		$table    = $wpdb->prefix . 'wtsa_issues';
		$checkers = WTSA_Core::instance()->get_checkers();
		$statuses = self::status_labels();
		$labels   = array(
			'auto'   => wtsa_get_fix_type_label( 'auto' ),
			'guided' => wtsa_get_fix_type_label( 'guided' ),
			'dev'    => wtsa_get_fix_type_label( 'dev' ),
			'server' => wtsa_get_fix_type_label( 'server' ),
		);

		$output = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		fputcsv(
			$output,
			array(
				__( 'URL', 'technical-site-auditor' ),
				__( 'Issue', 'technical-site-auditor' ),
				__( 'Issue type', 'technical-site-auditor' ),
				__( 'Severity', 'technical-site-auditor' ),
				__( 'Fix type', 'technical-site-auditor' ),
				__( 'Status', 'technical-site-auditor' ),
				__( 'Category', 'technical-site-auditor' ),
				__( 'Description', 'technical-site-auditor' ),
				__( 'Details', 'technical-site-auditor' ),
				__( 'Detected', 'technical-site-auditor' ),
			),
			',',
			'"',
			'\\'
		);

		$offset = 0;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE {$where} ORDER BY FIELD(severity, 'critical', 'warning', 'notice'), url ASC LIMIT 1000 OFFSET %d",
					$offset
				),
				ARRAY_A
			);

			foreach ( (array) $rows as $row ) {
				$row['details'] = ! empty( $row['details'] ) ? json_decode( $row['details'], true ) : array();
				$row['details'] = is_array( $row['details'] ) ? $row['details'] : array();
				$details        = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( str_replace( array( '<br>', '</li>', '</p>', '</div>' ), ' ', self::format_details( $row ) ) ) ) );
				$fix_type       = self::display_fix_type( $row['issue_type'], $row['fix_type'] );

				$cells = array(
					$row['url'],
					$row['title'],
					$row['issue_type'],
					wtsa_get_severity_label( $row['severity'] ),
					isset( $labels[ $fix_type ] ) ? $labels[ $fix_type ] : $fix_type,
					$statuses[ self::row_status( $row ) ],
					isset( $checkers[ $row['checker'] ] ) ? $checkers[ $row['checker'] ]->get_name() : $row['checker'],
					(string) $row['description'],
					function_exists( 'mb_substr' ) ? mb_substr( $details, 0, 2000 ) : substr( $details, 0, 2000 ),
					$row['created_at'],
				);

				fputcsv( $output, array_map( 'wtsa_csv_safe_cell', $cells ), ',', '"', '\\' );
			}

			$offset += 1000;
		} while ( is_array( $rows ) && count( $rows ) === 1000 );

		rewind( $output );
		$csv = stream_get_contents( $output );
		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="wtsa-issues-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download; cells neutralised by wtsa_csv_safe_cell().
		echo "\xEF\xBB\xBF" . $csv;
		exit;
	}

	/**
	 * Export URL for a filter set.
	 *
	 * @param int   $scan_id Scan ID.
	 * @param array $filters Filters.
	 * @return string
	 */
	public static function export_url( $scan_id, $filters ) {
		$args = array_merge(
			self::filter_args( $filters, array( 'paged' => 1, 'view' => 'page' ) ),
			array(
				'action'  => 'wtsa_export_issues',
				'scan_id' => (int) $scan_id,
				'nonce'   => wp_create_nonce( 'wtsa_export_issues' ),
			)
		);

		if ( ! isset( $args['status'] ) ) {
			$args['status'] = 'open';
		}

		return add_query_arg( $args, admin_url( 'admin-ajax.php' ) );
	}

	
}
