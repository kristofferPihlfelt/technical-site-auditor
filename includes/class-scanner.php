<?php
/**
 * Scanner class.
 *
 * Handles URL discovery and batch processing for scans.
 *
 * =============================================================================
 * ONE SCAN, REQUEST BY REQUEST (3.3)
 * =============================================================================
 *
 *   start()          discover URLs, clear per-scan state, status 'running'
 *   process_batch()  1. site-wide pass, once per scan (resumable): every active
 *                       checker's check_site_wide(), plus check() of the
 *                       site-wide checkers, under ONE shared deadline
 *                    2. the next batch of URLs through the per-URL checkers
 *                    3. "fix active" marking, dedupe, save
 *   complete_scan()  collapse template facts, finalize() pass, persist the
 *                    completeness record, drop the per-scan transients
 *
 * Robustness rules:
 *
 * - Every checker call is wrapped in try/catch ( Throwable ). A checker that
 *   throws is logged (WTSA_Logger) and recorded in the scan's
 *   settings['checker_failures']; after MAX_CHECKER_THROWS throws in one scan
 *   it is skipped for the rest of that scan. Nothing a checker does can stop
 *   the scan from moving on.
 * - A site-wide task that takes the whole request down (fatal error, time
 *   limit) is remembered as "in flight" and marked failed by the next
 *   request instead of being retried forever.
 * - The URL a request was working on when it died is counted as a crash by
 *   the NEXT request; it is never counted as failed while it is still being
 *   processed. Two crashes on the same URL and it is skipped.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Scanner class.
 *
 * Discovers URLs and runs checkers on them.
 */
class WTSA_Scanner {

	/**
	 * Database instance.
	 *
	 * @var WTSA_Database
	 */
	private $database;

	/**
	 * Whether the last URL discovery was truncated by the max-URLs cap.
	 *
	 * @var bool
	 */
	private $last_discovery_truncated = false;

	/**
	 * memory_limit / max_execution_time as they were before the scanner
	 * changed anything in this request. See snapshot_original_ini().
	 *
	 * @var array|null
	 */
	private static $original_ini = null;

	/**
	 * Checkers already logged for returning empty/malformed issues.
	 *
	 * @var array<string,bool>
	 */
	private $logged_empty = array();

	/**
	 * Per-request cache: issue type => action of an active claiming fixer.
	 *
	 * @var array<string,string>|null
	 */
	private $active_fix_map = null;

	/**
	 * How long per-scan failure tracking is kept.
	 *
	 * Long on purpose: it has to outlive the whole scan, because the
	 * end-of-scan pass reads it to tell checkers how complete the scan was.
	 *
	 * @var int
	 */
	const FAILURE_TRACKING_TTL = DAY_IN_SECONDS;

	/**
	 * Maximum number of failed URLs stored with a reason.
	 *
	 * The counter stays accurate beyond this; only the detail list is capped,
	 * so a site that fails every request cannot blow up the transient.
	 *
	 * @var int
	 */
	const MAX_TRACKED_FAILURES = 500;

	/**
	 * Seconds granted to the end-of-scan pass.
	 *
	 * The finalize pass runs at the tail of an ordinary batch request, whose
	 * time limit was sized for fetching that batch and is by then mostly spent.
	 * The pass runs exactly once per scan and is never retried, so it gets its
	 * own budget rather than the batch's leftovers.
	 *
	 * @var int
	 */
	const FINALIZE_TIME_LIMIT = 300;

	/**
	 * Shared time budget (seconds) of one request's share of the site-wide pass.
	 *
	 * Exposed to checkers as $context['deadline']. A task that cannot START
	 * before the deadline is run by the next request (the pass is resumable).
	 *
	 * @var int
	 */
	const SITE_WIDE_TIME_BUDGET = 90;

	/**
	 * A request whose site-wide work took longer than this returns before
	 * fetching URLs, so no single AJAX request runs into a proxy timeout.
	 *
	 * @var int
	 */
	const SITE_WIDE_YIELD_AFTER = 30;

	/**
	 * Throws after which a checker is skipped for the rest of a scan.
	 *
	 * @var int
	 */
	const MAX_CHECKER_THROWS = 3;

	/**
	 * Maximum page body handed to the checkers (bytes).
	 *
	 * @var int
	 */
	const MAX_BODY_BYTES = 2097152;

	/**
	 * Share of scanned pages a template fact must appear on to be collapsed.
	 *
	 * @var float
	 */
	const COLLAPSE_RATIO = 0.8;

	/**
	 * Minimum number of pages for a collapse.
	 *
	 * @var int
	 */
	const COLLAPSE_MIN_PAGES = 5;

	/**
	 * Sample URLs kept on a collapsed issue.
	 *
	 * @var int
	 */
	const COLLAPSE_SAMPLE_URLS = 5;

	/**
	 * Constructor.
	 *
	 * @param WTSA_Database $database Database instance.
	 */
	public function __construct( $database ) {
		$this->database = $database;

		// Earliest point the scanner controls: read the PHP limits before
		// anything in this class raises them.
		self::snapshot_original_ini();

		// Allow HTTP requests to own site (needed for self-hosted/private IP).
		add_filter( 'http_request_host_is_external', array( $this, 'allow_local_http_requests' ), 10, 3 );
	}

	/**
	 * Allow HTTP requests to the site's own domain.
	 *
	 * WordPress blocks requests to private IPs by default, but the scanner
	 * needs to fetch pages from its own site.
	 *
	 * @param bool   $external Whether the host is external.
	 * @param string $host     The host being checked.
	 * @param string $url      The full URL.
	 * @return bool
	 */
	public function allow_local_http_requests( $external, $host, $url ) {
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );

		if ( $host === $site_host ) {
			return true;
		}

		return $external;
	}

	/**
	 * Snapshot memory_limit and max_execution_time before the scanner's own
	 * set_time_limit() / ini_set() calls.
	 *
	 * Checkers that judge the server's limits (memory_limit_low,
	 * max_execution_low) used to read the scanner's own overrides. The values
	 * are the raw ini strings ('256M', '1G', '-1', '30'), taken once per PHP
	 * request. Note that WordPress itself may already have raised
	 * memory_limit for admin requests (wp_raise_memory_limit()), which is why
	 * WP_MEMORY_LIMIT / WP_MAX_MEMORY_LIMIT are included as well.
	 *
	 * @since 3.3.0
	 *
	 * @return array {
	 *     @type string $memory_limit        Raw ini value.
	 *     @type string $max_execution_time  Raw ini value.
	 *     @type string $wp_memory_limit     WP_MEMORY_LIMIT ('' when undefined).
	 *     @type string $wp_max_memory_limit WP_MAX_MEMORY_LIMIT ('' when undefined).
	 * }
	 */
	public static function snapshot_original_ini() {
		if ( null === self::$original_ini ) {
			self::$original_ini = array(
				'memory_limit'        => (string) ini_get( 'memory_limit' ),
				'max_execution_time'  => (string) ini_get( 'max_execution_time' ),
				'wp_memory_limit'     => defined( 'WP_MEMORY_LIMIT' ) ? (string) WP_MEMORY_LIMIT : '',
				'wp_max_memory_limit' => defined( 'WP_MAX_MEMORY_LIMIT' ) ? (string) WP_MAX_MEMORY_LIMIT : '',
			);
		}

		return self::$original_ini;
	}

	/**
	 * Give this request enough time and memory for the work ahead.
	 *
	 * memory_limit is compared in BYTES (wp_convert_hr_to_bytes()): the old
	 * (int) cast read '1G' as 1 and "raised" a 1 GB limit to 256 MB. An
	 * unlimited (-1) limit is never touched.
	 *
	 * @param int $time_limit Seconds for set_time_limit() (restarts the clock).
	 * @return void
	 */
	private function raise_limits( $time_limit ) {
		self::snapshot_original_ini();

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( (int) $time_limit ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$current = trim( (string) ini_get( 'memory_limit' ) );

		if ( '' === $current || '-1' === $current ) {
			return;
		}

		$bytes = function_exists( 'wp_convert_hr_to_bytes' ) ? (int) wp_convert_hr_to_bytes( $current ) : (int) $current;

		if ( $bytes > 0 && $bytes < 256 * 1024 * 1024 ) {
			@ini_set( 'memory_limit', '256M' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.IniSet.memory_limit_Disallowed
		}
	}

	/**
	 * Load the admin include files checkers rely on.
	 *
	 * A scheduled scan runs from WP-Cron, where wp-admin/includes/plugin.php
	 * (get_plugins(), is_plugin_active()) is not loaded - the inactive_plugins
	 * and plugin hygiene checks fataled or silently skipped there.
	 *
	 * @return void
	 */
	private function ensure_admin_includes() {
		if ( ! function_exists( 'get_plugins' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}

	/**
	 * Start a new scan.
	 *
	 * @param array $settings Optional scan settings.
	 * @return int Scan ID.
	 */
	public function start( $settings = array() ) {
		$defaults = array(
			'post_types' => wtsa_get_option( 'scan_post_types', array( 'post', 'page' ) ),
			'batch_size' => wtsa_get_option( 'batch_size', 5 ),
			'checkers'   => array_keys( WTSA_Core::instance()->get_active_checkers() ),
		);

		$settings = wp_parse_args( $settings, $defaults );

		// Create scan record.
		$scan_id = $this->database->create_scan( $settings );

		// Clean up any old failed URLs data for this scan.
		delete_option( 'wtsa_failed_urls_' . $scan_id );
		delete_transient( 'wtsa_failed_urls_' . $scan_id );
		delete_transient( 'wtsa_problem_url_' . $scan_id );
		delete_transient( 'wtsa_scan_failures_' . $scan_id );
		delete_transient( 'wtsa_scan_inflight_' . $scan_id );
		delete_transient( 'wtsa_sitewide_state_' . $scan_id );
		delete_transient( 'wtsa_checker_failures_' . $scan_id );

		// A fix applied since the last scan must be visible in this one, so
		// the robots checker's sitemap sample cache never outlives a scan.
		$this->clear_sitemap_sample_cache();

		// Discover URLs.
		$urls = $this->discover_urls( $settings );

		// No URL limit - both free and premium can scan all discovered URLs.
		// Premium value is in auto-fix, modules, and scheduled scans.

		// Update scan with URL count.
		$this->database->update_scan(
			$scan_id,
			array(
				'status'     => 'running',
				'started_at' => wtsa_current_time(),
				'total_urls' => count( $urls ),
				'settings'   => array_merge(
					$settings,
					array(
						'urls'           => $urls,
						'urls_truncated' => $this->last_discovery_truncated,
					)
				),
			)
		);

		return $scan_id;
	}

	/**
	 * Delete every cached sitemap sample (wtsa_sitemap_sample_*).
	 *
	 * Transients stored in the options table are deleted by prefix. With a
	 * persistent object cache they cannot be enumerated, but since 3.3 the
	 * robots checker keys them by scan ID, so a new scan never reads an old
	 * entry there either.
	 *
	 * @return void
	 */
	private function clear_sitemap_sample_cache() {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_wtsa_sitemap_sample_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_wtsa_sitemap_sample_' ) . '%'
			)
		);
	}

	/**
	 * Get logger instance.
	 *
	 * @return WTSA_Logger|null
	 */
	private function get_logger() {
		return WTSA_Core::instance()->get_logger();
	}

	/**
	 * Log a message if logging is enabled.
	 *
	 * @param string $message Message to log.
	 * @param string $level   Log level.
	 * @param array  $context Additional context.
	 */
	private function log( $message, $level = 'info', $context = array() ) {
		$logger = $this->get_logger();
		if ( $logger ) {
			$logger->log( $message, $level, $context );
		}
	}

	/**
	 * Process a batch of URLs.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array Progress data: status, scanned_urls (cursor: URLs
	 *               handled), pages_scanned (URLs that produced page data),
	 *               total_urls, issues_found, progress, phase ('site_wide'
	 *               or 'urls'),
	 *               failed_urls (URLs skipped after repeated crashes),
	 *               failed_count (every URL that produced no page data:
	 *               request errors, HTTP >= 400, unparsable, skipped),
	 *               failed_by_reason, problem_url.
	 */
	public function process_batch( $scan_id ) {
		// One batch request per scan at a time. The browser retries after
		// its own timeout while a long site-wide request may still be
		// running; a second worker would find the in-flight task and record
		// it as crashed, then both would write stale copies of the state.
		// The transient expires on its own should PHP die before finally.
		$lock_key = 'wtsa_batch_lock_' . (int) $scan_id;

		if ( get_transient( $lock_key ) ) {
			$progress                 = $this->build_progress( $scan_id );
			$progress['rate_limited'] = true;

			return $progress;
		}

		set_transient( $lock_key, time(), 200 );

		try {
			return $this->run_batch( $scan_id );
		} finally {
			delete_transient( $lock_key );
		}
	}

	/**
	 * The batch itself (see process_batch(), which holds the lock).
	 *
	 * @param int $scan_id Scan ID.
	 * @return array Progress data.
	 */
	private function run_batch( $scan_id ) {
		self::snapshot_original_ini();

		$request_start = time();

		// Register shutdown handler to catch fatal errors.
		// Static guard: register only ONCE per request, even when the cron
		// path calls process_batch() repeatedly in the same process.
		static $shutdown_registered = false;
		static $current_url_ref     = null;

		if ( ! $shutdown_registered ) {
			$shutdown_registered = true;
			register_shutdown_function( function() use ( $scan_id, &$current_url_ref ) {
				$error = error_get_last();
				if ( $error && in_array( $error['type'], array( E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE ), true ) ) {
					$logger = WTSA_Core::instance()->get_logger();
					if ( $logger ) {
						$logger->error( 'FATAL ERROR during scan', array(
							'url'     => $current_url_ref,
							'error'   => $error['message'],
							'file'    => $error['file'],
							'line'    => $error['line'],
						) );
					}
				}
			} );
		}

		$scan = $this->database->get_scan( $scan_id );

		if ( ! $scan ) {
			return array(
				'status'  => 'failed',
				'message' => __( 'Scan not found.', 'technical-site-auditor' ),
			);
		}

		if ( 'running' !== $scan['status'] ) {
			return $this->build_progress( $scan_id, $scan );
		}

		$this->ensure_admin_includes();

		$settings = is_array( $scan['settings'] ) ? $scan['settings'] : array();

		// Use batch size from settings (user can adjust based on their server).
		$batch_size = isset( $settings['batch_size'] ) ? (int) $settings['batch_size'] : 5;
		$batch_size = max( 1, min( 20, $batch_size ) ); // Sanity limits: 1-20.

		// Formula: (batch_size × request_timeout) + 30 seconds buffer for processing.
		$request_timeout = wtsa_get_option( 'request_timeout', 10 );
		$request_timeout = max( 5, min( 30, (int) $request_timeout ) );
		$time_limit      = ( $batch_size * $request_timeout ) + 30;

		// Get active checkers.
		$checkers = WTSA_Core::instance()->get_active_checkers();

		// ---------------------------------------------------------------
		// 1. Site-wide pass (once per scan, resumable across requests).
		// ---------------------------------------------------------------
		if ( empty( $settings['site_wide_completed'] ) ) {
			$this->raise_limits( self::SITE_WIDE_TIME_BUDGET + 60 );

			$pass = $this->run_site_wide_pass( $scan_id, $checkers );

			if ( $pass['inserted'] > 0 ) {
				$fresh = $this->database->get_scan( $scan_id );
				$base  = is_array( $fresh ) ? (int) $fresh['issues_found'] : (int) $scan['issues_found'];

				$this->database->update_scan( $scan_id, array( 'issues_found' => $base + (int) $pass['inserted'] ) );
			}

			// Not finished (deadline), or finished but slow: hand back to the
			// caller before fetching any page. The next poll continues.
			if ( ! $pass['completed'] || ( time() - $request_start ) > self::SITE_WIDE_YIELD_AFTER ) {
				return $this->build_progress( $scan_id, null, $pass['completed'] ? 'urls' : 'site_wide' );
			}

			$scan = $this->database->get_scan( $scan_id );

			if ( ! $scan || 'running' !== $scan['status'] ) {
				return $this->build_progress( $scan_id, $scan );
			}

			$settings = is_array( $scan['settings'] ) ? $scan['settings'] : array();
		}

		// ---------------------------------------------------------------
		// 2. The next batch of URLs.
		// ---------------------------------------------------------------
		$this->raise_limits( $time_limit );

		// Per-URL checkers get this as $context['deadline']: the time the
		// batch should be done by, so a slow checker (external links) can
		// stop starting new requests before PHP kills the request.
		$batch_deadline = time() + max( 10, $time_limit - 10 );

		$urls = isset( $settings['urls'] ) ? $settings['urls'] : array();

		if ( empty( $urls ) ) {
			// No URLs, complete scan.
			$completion = $this->complete_scan( $scan_id, $scan, 0, 0 );

			return $this->build_progress( $scan_id, null, 'urls', $completion['status'] );
		}

		$scanned_urls = (int) $scan['scanned_urls'];
		$total_urls   = (int) $scan['total_urls'];

		// Get batch of URLs to process.
		$batch = array_slice( $urls, $scanned_urls, $batch_size );

		if ( empty( $batch ) ) {
			// All URLs processed.
			$completion = $this->complete_scan( $scan_id, $scan, $scanned_urls, $total_urls );

			return $this->build_progress( $scan_id, null, 'urls', $completion['status'] );
		}

		// Per-URL checkers only; the site-wide ones ran in the pass above.
		$per_url_checkers = array();

		foreach ( $checkers as $slug => $checker ) {
			if ( ! method_exists( $checker, 'is_per_url' ) || $checker->is_per_url() ) {
				$per_url_checkers[ $slug ] = $checker;
			}
		}

		$all_issues = array();

		// Crash counts per URL (URLs that took a previous request down).
		$failed_urls = get_transient( 'wtsa_failed_urls_' . $scan_id );
		$failed_urls = is_array( $failed_urls ) ? $failed_urls : array();

		// The URL the previous request was working on when it died. Counted
		// as a crash only now - while a URL is being processed it is never
		// reported as failed.
		$inflight = get_transient( 'wtsa_scan_inflight_' . $scan_id );

		if ( is_string( $inflight ) && '' !== $inflight ) {
			$failed_urls[ $inflight ] = ( isset( $failed_urls[ $inflight ] ) ? (int) $failed_urls[ $inflight ] : 0 ) + 1;
			delete_transient( 'wtsa_scan_inflight_' . $scan_id );
			set_transient( 'wtsa_failed_urls_' . $scan_id, $failed_urls, self::FAILURE_TRACKING_TTL );
		}

		// Track URLs to mark as permanently failed (batched update).
		$new_permanently_failed = array();

		// Track URLs that were processed but produced no page data. These are
		// what makes a "completed" scan less than complete, so the end-of-scan
		// pass can tell checkers how much of the site it really saw.
		$batch_failures = array();

		// Track request failures to diagnose blocked loopback requests.
		$is_first_batch  = ( 0 === $scanned_urls );
		$attempted_count = 0;
		$wp_error_count  = 0;
		$last_error      = '';

		// Process each URL in the batch.
		foreach ( $batch as $url_data ) {
			$url             = is_array( $url_data ) ? $url_data['url'] : $url_data;
			$current_url_ref = $url; // For shutdown handler.

			// Skip URLs that crashed twice (try, retry once, then skip).
			$crashes = isset( $failed_urls[ $url ] ) ? (int) $failed_urls[ $url ] : 0;
			if ( $crashes >= 2 ) {
				$new_permanently_failed[ $url ] = $url;
				unset( $failed_urls[ $url ] );
				++$scanned_urls;
				continue;
			}

			// In flight: if this request dies now, the next one counts it.
			set_transient( 'wtsa_scan_inflight_' . $scan_id, $url, self::FAILURE_TRACKING_TTL );

			// Save the URL being worked on, for the progress display.
			set_transient( 'wtsa_problem_url_' . $scan_id, $url, 3600 );

			++$attempted_count;

			$outcome = $this->process_url( $scan_id, $url, $url_data, $per_url_checkers, $batch_deadline );

			if ( ! empty( $outcome['wp_error'] ) ) {
				++$wp_error_count;
				$last_error = $outcome['wp_error'];
			}

			if ( '' !== $outcome['failure'] ) {
				$batch_failures[ $url ] = $outcome['failure'];
			}

			if ( ! empty( $outcome['issues'] ) ) {
				$all_issues = array_merge( $all_issues, $outcome['issues'] );
			}

			// Survived: no crash to count for this URL.
			unset( $failed_urls[ $url ] );
			++$scanned_urls;
		}

		$current_url_ref = null;
		delete_transient( 'wtsa_scan_inflight_' . $scan_id );

		// Loopback diagnosis: if EVERY request in the first batch failed with
		// a WP_Error, the server almost certainly blocks loopback requests.
		// Mark the scan failed with a clear message instead of grinding
		// through every URL without results.
		if ( $is_first_batch && $attempted_count > 0 && $wp_error_count === $attempted_count ) {
			$error_message = sprintf(
				/* translators: %s: last HTTP error message */
				__( 'Your server appears to block loopback requests, so the scanner cannot fetch your own pages. Ask your host to allow HTTP requests from the server to your own domain. Last error: %s', 'technical-site-auditor' ),
				$last_error
			);

			$this->record_scan_failures( $scan_id, $batch_failures );

			$this->database->update_scan(
				$scan_id,
				array(
					'status'        => 'failed',
					'completed_at'  => wtsa_current_time(),
					'error_message' => $error_message,
				)
			);

			$this->persist_completeness( $scan_id );

			$this->log( 'Scan failed: all first-batch requests returned WP_Error (loopback blocked?)', 'error', array( 'scan_id' => $scan_id ) );

			delete_transient( 'wtsa_failed_urls_' . $scan_id );
			delete_transient( 'wtsa_problem_url_' . $scan_id );

			return array(
				'status'       => 'failed',
				'message'      => $error_message,
				'scanned_urls' => $scanned_urls,
				'total_urls'   => $total_urls,
				'issues_found' => 0,
				'progress'     => 0,
			);
		}

		// Batch save: Update failed URLs transient once at end of batch.
		set_transient( 'wtsa_failed_urls_' . $scan_id, $failed_urls, self::FAILURE_TRACKING_TTL );

		// Batch save: Record URLs that yielded no page data this batch.
		$this->record_scan_failures( $scan_id, $batch_failures );

		// Batch save: Update permanently failed URLs.
		if ( ! empty( $new_permanently_failed ) ) {
			$permanently_failed = get_option( 'wtsa_failed_urls_' . $scan_id, array() );
			$permanently_failed = is_array( $permanently_failed ) ? $permanently_failed : array();
			$permanently_failed = array_merge( $permanently_failed, $new_permanently_failed );
			update_option( 'wtsa_failed_urls_' . $scan_id, $permanently_failed, false );
		}

		// Batch save: Update scan progress once at end of batch.
		$this->database->update_scan( $scan_id, array( 'scanned_urls' => $scanned_urls ) );

		// Flag (never drop) issues whose fix is active, then dedupe and save.
		$issues_inserted = 0;

		if ( ! empty( $all_issues ) ) {
			try {
				$all_issues      = $this->filter_fixed_issues( $all_issues );
				$all_issues      = $this->deduplicate_issues( $all_issues );
				$issues_inserted = (int) $this->database->save_issues( $scan_id, $all_issues );
			} catch ( Throwable $e ) {
				$this->log(
					'Saving batch issues failed',
					'error',
					array(
						'scan_id' => $scan_id,
						'error'   => $e->getMessage(),
						'file'    => $e->getFile(),
						'line'    => $e->getLine(),
					)
				);
			}
		}

		// Update scan progress.
		$fresh            = $this->database->get_scan( $scan_id );
		$new_issues_found = ( is_array( $fresh ) ? (int) $fresh['issues_found'] : (int) $scan['issues_found'] ) + $issues_inserted;

		$this->database->update_scan(
			$scan_id,
			array(
				'scanned_urls' => $scanned_urls,
				'issues_found' => $new_issues_found,
			)
		);

		// Check if complete.
		$status = 'running';
		if ( $scanned_urls >= $total_urls ) {
			// complete_scan() marks the scan completed, collapses template
			// facts, runs the end-of-scan pass, re-reads the issue count,
			// persists the completeness record and only then drops the
			// per-scan transients. It reaches here whether or not URLs in this
			// batch failed - a partially failed batch still completes the
			// scan. It reports back the status the scan actually ended up in,
			// which is not 'completed' when the scan was cancelled while this
			// batch ran.
			$completion = $this->complete_scan( $scan_id, $scan, $scanned_urls, $total_urls );
			$status     = $completion['status'];
		}

		return $this->build_progress( $scan_id, null, 'urls', $status );
	}

	/**
	 * Fetch one URL and run the per-URL checkers on it.
	 *
	 * Never throws: anything thrown while fetching, parsing or by a checker
	 * is caught, logged and turned into a failure reason or a recorded
	 * checker failure.
	 *
	 * @param int    $scan_id          Scan ID.
	 * @param string $url              URL.
	 * @param mixed  $url_data         URL record from discovery.
	 * @param array  $per_url_checkers Checker slug => instance.
	 * @param int    $deadline         Unix timestamp the batch should end by.
	 * @return array {
	 *     @type array  $issues   Issues found (create_issue() shape).
	 *     @type string $failure  Failure reason ('' when the page was read).
	 *     @type string $wp_error Request error message ('' when none).
	 * }
	 */
	private function process_url( $scan_id, $url, $url_data, $per_url_checkers, $deadline ) {
		$result = array(
			'issues'   => array(),
			'failure'  => '',
			'wp_error' => '',
		);

		try {
			$response = $this->fetch_url( $url );

			if ( is_wp_error( $response ) ) {
				$result['wp_error'] = $response->get_error_message();
				$result['failure']  = 'request_failed: ' . $result['wp_error'];

				return $result;
			}

			// Error pages yield no page data: a failure, not a scanned page.
			$status_code = isset( $response['status_code'] ) ? (int) $response['status_code'] : 200;
			if ( $status_code >= 400 ) {
				$result['failure'] = 'http_' . $status_code;

				return $result;
			}

			// Create context for checkers.
			$context = $this->create_context( $url, $url_data, $response, $scan_id, $deadline );

			// Fetched, but nothing could be read out of it: empty body, or
			// HTML the DOM parser rejected. Every checker except 'assets' is
			// skipped below, so the page yields no page data and has to count
			// as a failure - otherwise a scan of 5000 URLs where 300 were never
			// parsed still calls itself complete. The reason keeps "fetched but
			// not parsed" apart from "not fetched at all".
			if ( ! empty( $context['parse_error'] ) ) {
				$parse_reason = ( isset( $context['parse_reason'] ) && '' !== $context['parse_reason'] )
					? $context['parse_reason']
					: 'unknown';

				$result['failure'] = 'not_parsed: ' . $parse_reason;
			}

			$throws = $this->get_checker_failures( $scan_id );

			foreach ( $per_url_checkers as $slug => $checker ) {
				// For unparsable pages, only run checkers that can handle a
				// missing xpath. The 'assets' checker reports page size
				// issues and handles missing xpath.
				if ( ! empty( $context['parse_error'] ) && 'assets' !== $slug ) {
					continue;
				}

				// A checker that keeps throwing is retired for this scan.
				if ( isset( $throws[ $slug ]['count'] ) && (int) $throws[ $slug ]['count'] >= self::MAX_CHECKER_THROWS ) {
					continue;
				}

				try {
					$issues = $checker->check( $context );
				} catch ( Throwable $e ) {
					$throws = $this->record_checker_failure( $scan_id, $slug, 'check', $e, $url );
					continue;
				}

				$issues = $this->normalize_issues( $issues, $slug );

				if ( ! empty( $issues ) ) {
					$result['issues'] = array_merge( $result['issues'], $issues );
				}
			}

			// Attach the page's post to its own findings. Checkers rarely pass
			// post_id themselves, but the "Edit page" link and the content
			// fixers (redirecting links, mailto links) read it from the issue.
			$page_post_id = isset( $context['post_id'] ) ? (int) $context['post_id'] : 0;

			if ( $page_post_id > 0 && ! empty( $result['issues'] ) ) {
				$page_key = $this->normalize_compare_url( $url );

				foreach ( $result['issues'] as $index => $issue ) {
					if ( empty( $issue['post_id'] ) && isset( $issue['url'] ) && $this->normalize_compare_url( $issue['url'] ) === $page_key ) {
						$result['issues'][ $index ]['post_id'] = $page_post_id;
					}
				}
			}
		} catch ( Throwable $e ) {
			$result['failure'] = 'error: ' . $e->getMessage();

			$this->log(
				'Processing a URL failed',
				'error',
				array(
					'scan_id' => $scan_id,
					'url'     => $url,
					'error'   => $e->getMessage(),
					'file'    => $e->getFile(),
					'line'    => $e->getLine(),
				)
			);
		}

		return $result;
	}

	/**
	 * Build the progress array returned to the admin screen and the cron loop.
	 *
	 * @param int         $scan_id         Scan ID.
	 * @param array|null  $scan            Scan row (re-read when null).
	 * @param string      $phase           'site_wide' or 'urls'.
	 * @param string|null $status_override Status to report instead of the row's.
	 * @return array
	 */
	private function build_progress( $scan_id, $scan = null, $phase = 'urls', $status_override = null ) {
		if ( ! is_array( $scan ) ) {
			$scan = $this->database->get_scan( $scan_id );
		}

		if ( ! is_array( $scan ) ) {
			return array(
				'status'  => 'failed',
				'message' => __( 'Scan not found.', 'technical-site-auditor' ),
			);
		}

		$status   = null !== $status_override ? $status_override : (string) $scan['status'];
		$scanned  = (int) $scan['scanned_urls'];
		$total    = (int) $scan['total_urls'];
		$settings = ( isset( $scan['settings'] ) && is_array( $scan['settings'] ) ) ? $scan['settings'] : array();

		if ( 'running' === $status ) {
			$failures  = $this->get_scan_failures( $scan_id );
			$count     = (int) $failures['count'];
			$by_reason = $this->summarize_failures( $failures['urls'] );
		} else {
			$count     = isset( $settings['failed_count'] ) ? (int) $settings['failed_count'] : 0;
			$by_reason = ( isset( $settings['failed_by_reason'] ) && is_array( $settings['failed_by_reason'] ) ) ? $settings['failed_by_reason'] : array();
		}

		// The issue count is read from the issues table so it is always exact.
		$issue_counts = $this->database->get_issue_counts( $scan_id );

		$permanently_failed = get_option( 'wtsa_failed_urls_' . $scan_id, array() );
		$problem_url        = get_transient( 'wtsa_problem_url_' . $scan_id );

		if ( 'completed' === $status ) {
			$progress = 100;
		} else {
			$progress = $total > 0 ? (int) round( ( $scanned / $total ) * 100 ) : 0;
		}

		return array(
			'status'           => $status,
			'phase'            => $phase,
			// scanned_urls is the processing cursor (every URL handled, read
			// or not); pages_scanned counts the ones that produced page data.
			'scanned_urls'     => $scanned,
			'pages_scanned'    => max( 0, $scanned - $count ),
			'total_urls'       => $total,
			'issues_found'     => isset( $issue_counts['total'] ) ? (int) $issue_counts['total'] : (int) $scan['issues_found'],
			'progress'         => $progress,
			'failed_urls'      => is_array( $permanently_failed ) ? array_values( $permanently_failed ) : array(),
			'failed_count'     => $count,
			'failed_by_reason' => $by_reason,
			'problem_url'      => ( 'running' === $status && $problem_url ) ? $problem_url : '',
		);
	}

	// =========================================================================
	// SITE-WIDE PASS
	// =========================================================================

	/**
	 * Run the once-per-scan site-wide pass (or the next part of it).
	 *
	 * Tasks, in checker order: check() of every site-wide checker
	 * (is_per_url() false) and check_site_wide() of EVERY active checker.
	 * Each task runs at most once per scan; progress lives in the transient
	 * wtsa_sitewide_state_<scan>, so a pass cut short by its deadline resumes
	 * in the next request. All tasks of one request share one deadline
	 * (SITE_WIDE_TIME_BUDGET), passed to the checkers as
	 * $context['deadline']; a task is only STARTED before the deadline.
	 *
	 * A task that throws is logged and recorded as failed. A task that kills
	 * the request (fatal error, time limit) is found "in flight" by the next
	 * request and recorded as failed instead of being retried forever - that
	 * is what made a single TypeError stall 3.2 scans for good.
	 *
	 * Issues are saved per task, so the work of a finished task is never lost
	 * to a later one that dies.
	 *
	 * @param int   $scan_id  Scan ID.
	 * @param array $checkers Active checkers (slug => instance).
	 * @return array {
	 *     @type bool $completed Whether every task has run (or failed).
	 *     @type int  $inserted  Issues inserted by this request.
	 * }
	 */
	private function run_site_wide_pass( $scan_id, $checkers ) {
		$state_key = 'wtsa_sitewide_state_' . $scan_id;
		$state     = get_transient( $state_key );

		if ( ! is_array( $state ) || ! isset( $state['done'] ) || ! is_array( $state['done'] ) ) {
			$state = array(
				'done'     => array(),
				'inflight' => '',
			);
		}

		if ( ! empty( $state['inflight'] ) && is_string( $state['inflight'] ) ) {
			list( $dead_slug, $dead_method ) = array_pad( explode( '::', $state['inflight'], 2 ), 2, '' );

			$this->record_checker_failure(
				$scan_id,
				$dead_slug,
				$dead_method,
				__( 'The request ended while this check was running (fatal error or time limit). It was skipped for this scan.', 'technical-site-auditor' )
			);

			$state['done'][ $state['inflight'] ] = 'failed';
			$state['inflight']                   = '';

			set_transient( $state_key, $state, self::FAILURE_TRACKING_TTL );
		}

		$deadline  = time() + self::SITE_WIDE_TIME_BUDGET;
		$context   = null;
		$inserted  = 0;
		$completed = true;
		$home      = $this->normalize_compare_url( home_url( '/' ) );

		foreach ( $checkers as $slug => $checker ) {
			$per_url = ! method_exists( $checker, 'is_per_url' ) || $checker->is_per_url();
			$methods = array();

			if ( ! $per_url ) {
				$methods[] = 'check';
			}

			if ( method_exists( $checker, 'check_site_wide' ) ) {
				$methods[] = 'check_site_wide';
			}

			foreach ( $methods as $method ) {
				$task = $slug . '::' . $method;

				if ( isset( $state['done'][ $task ] ) ) {
					continue;
				}

				if ( time() >= $deadline ) {
					$completed = false;
					break 2;
				}

				if ( null === $context ) {
					$context = $this->create_site_context( $scan_id, $deadline );
				}

				$state['inflight'] = $task;
				set_transient( $state_key, $state, self::FAILURE_TRACKING_TTL );

				$status = 'ok';
				$issues = array();

				try {
					$issues = $checker->$method( $context );
				} catch ( Throwable $e ) {
					$status = 'failed';
					$this->record_checker_failure( $scan_id, $slug, $method, $e );
				}

				$issues = $this->normalize_issues( $issues, $slug );

				// A per-URL checker's site facts at the home URL are site-wide
				// (WTSA_Issue_Classifier rule 4). Issues it reports at another
				// URL (one empty term archive, one author page) stay per page.
				if ( $per_url && 'check_site_wide' === $method ) {
					foreach ( $issues as &$issue ) {
						if ( $this->normalize_compare_url( $issue['url'] ) === $home ) {
							$details              = ( isset( $issue['details'] ) && is_array( $issue['details'] ) ) ? $issue['details'] : array();
							$details['site_wide'] = true;
							$issue['details']     = $details;
						}
					}
					unset( $issue );
				}

				if ( ! empty( $issues ) ) {
					try {
						$issues    = $this->filter_fixed_issues( $issues );
						$issues    = $this->deduplicate_issues( $issues );
						$inserted += (int) $this->database->save_issues( $scan_id, $issues );
					} catch ( Throwable $e ) {
						$this->log(
							'Saving site-wide issues failed',
							'error',
							array(
								'scan_id' => $scan_id,
								'task'    => $task,
								'error'   => $e->getMessage(),
							)
						);
					}
				}

				$state['done'][ $task ] = $status;
				$state['inflight']      = '';
				set_transient( $state_key, $state, self::FAILURE_TRACKING_TTL );
			}
		}

		if ( $completed ) {
			$fresh = $this->database->get_scan( $scan_id );

			if ( is_array( $fresh ) ) {
				$settings                        = is_array( $fresh['settings'] ) ? $fresh['settings'] : array();
				$settings['site_wide_completed'] = true;
				$settings['site_wide_tasks']     = $state['done'];

				$this->database->update_scan( $scan_id, array( 'settings' => $settings ) );
			}

			delete_transient( $state_key );
		}

		return array(
			'completed' => $completed,
			'inserted'  => $inserted,
		);
	}

	/**
	 * Normalise a URL for an equality test (scheme/host case, trailing slash).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function normalize_compare_url( $url ) {
		$url = strtolower( trim( (string) $url ) );
		$url = preg_replace( '/#.*$/', '', $url );

		return untrailingslashit( $url );
	}

	/**
	 * Drop empty and malformed issues a checker returned.
	 *
	 * create_issue() returns array() for a slug the checker does not define.
	 * Such an entry used to reach save_issues() and fail there with notices;
	 * it is now dropped and logged once per checker per request.
	 *
	 * @param mixed  $issues Checker return value.
	 * @param string $slug   Checker slug.
	 * @return array Usable issues.
	 */
	private function normalize_issues( $issues, $slug ) {
		if ( ! is_array( $issues ) || empty( $issues ) ) {
			return array();
		}

		$valid   = array();
		$dropped = 0;

		foreach ( $issues as $issue ) {
			if ( ! is_array( $issue ) || empty( $issue )
				|| empty( $issue['issue_type'] ) || ! is_string( $issue['issue_type'] )
				|| empty( $issue['url'] ) || ! is_string( $issue['url'] ) ) {
				++$dropped;
				continue;
			}

			if ( empty( $issue['checker'] ) ) {
				$issue['checker'] = (string) $slug;
			}

			$valid[] = $issue;
		}

		if ( $dropped > 0 && ! isset( $this->logged_empty[ $slug ] ) ) {
			$this->logged_empty[ $slug ] = true;

			$this->log(
				'Checker returned empty or malformed issues (create_issue() with an undefined slug?) - dropped',
				'warning',
				array(
					'checker' => $slug,
					'dropped' => $dropped,
				)
			);
		}

		return $valid;
	}

	/**
	 * Record that a checker threw (or died) during a scan.
	 *
	 * Kept in the transient wtsa_checker_failures_<scan> while the scan runs
	 * and copied into scans.settings['checker_failures'] at the end.
	 *
	 * @param int              $scan_id Scan ID.
	 * @param string           $slug    Checker slug.
	 * @param string           $method  'check', 'check_site_wide' or 'finalize'.
	 * @param Throwable|string $error   What went wrong.
	 * @param string           $url     URL being checked, when per URL.
	 * @return array The updated failure map.
	 */
	private function record_checker_failure( $scan_id, $slug, $method, $error, $url = '' ) {
		$message = $error instanceof Throwable ? $error->getMessage() : (string) $error;
		$where   = $error instanceof Throwable ? $error->getFile() . ':' . $error->getLine() : '';

		$this->log(
			'Checker failed - continuing without it',
			'error',
			array(
				'scan_id' => $scan_id,
				'checker' => $slug,
				'method'  => $method,
				'url'     => $url,
				'error'   => $message,
				'where'   => $where,
			)
		);

		$failures = $this->get_checker_failures( $scan_id );

		if ( ! isset( $failures[ $slug ] ) || ! is_array( $failures[ $slug ] ) ) {
			$failures[ $slug ] = array( 'count' => 0 );
		}

		$failures[ $slug ]['count']   = (int) $failures[ $slug ]['count'] + 1;
		$failures[ $slug ]['method']  = (string) $method;
		$failures[ $slug ]['message'] = function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 300 ) : substr( $message, 0, 300 );
		$failures[ $slug ]['url']     = (string) $url;
		$failures[ $slug ]['retired'] = 'check' !== $method || $failures[ $slug ]['count'] >= self::MAX_CHECKER_THROWS;

		set_transient( 'wtsa_checker_failures_' . $scan_id, $failures, self::FAILURE_TRACKING_TTL );

		return $failures;
	}

	/**
	 * Checker failures recorded for a scan so far.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array Slug => { count, method, message, url, retired }.
	 */
	private function get_checker_failures( $scan_id ) {
		$failures = get_transient( 'wtsa_checker_failures_' . $scan_id );

		return is_array( $failures ) ? $failures : array();
	}

	// =========================================================================
	// SCAN COMPLETION
	// =========================================================================

	/**
	 * Mark a scan completed and run the end-of-scan pass.
	 *
	 * Single place where a scan transitions to 'completed'. All three
	 * completion paths in process_batch() (no URLs at all, empty batch, last
	 * batch processed) route through here, so anything that must happen once
	 * per finished scan happens once, in a fixed order:
	 *
	 *   1. mark the scan completed,
	 *   2. collapse template facts ('collapse' => true definitions found on
	 *      >= 80 % of the pages) into one site-wide issue each,
	 *   3. run every enabled checker's finalize() and insert what it returns,
	 *   4. re-read the issue count from the database - AFTER (3), so the stored
	 *      count includes the finalizers' issues,
	 *   5. persist the completeness record (failed_count, failed_by_reason,
	 *      urls_truncated, finalize_completed, checker_failures) into
	 *      scans.settings - it must survive the transients,
	 *   6. only then drop the per-scan transients, so a finalizer can still
	 *      read the state its per-URL pass accumulated.
	 *
	 * A cancelled or failed scan never gets here: cancel() and the loopback
	 * failure path set their own status and return without calling this. The
	 * status is re-read here rather than trusted from the batch's own copy,
	 * because cancel() can land while the last batch is still fetching pages.
	 *
	 * @param int   $scan_id      Scan ID.
	 * @param array $scan         Scan row as read at the start of the batch.
	 * @param int   $scanned_urls URLs processed.
	 * @param int   $total_urls   URLs the scan set out to process.
	 * @return array {
	 *     @type string $status       Status the scan ended up in ('completed', or
	 *                                the status that stopped completion).
	 *     @type int    $issues_found Issue count for the scan.
	 *     @type bool   $completed    Whether this call completed the scan.
	 * }
	 */
	private function complete_scan( $scan_id, $scan, $scanned_urls, $total_urls ) {
		// The batch read its copy of the scan row before it spent a minute or
		// more fetching pages. If the user cancelled in the meantime, writing
		// 'completed' here would silently revert the cancellation and run the
		// end-of-scan pass on a scan that stopped mid-list - exactly what
		// cancel() exists to prevent. The same applies to a scan that was
		// deleted or already failed under us.
		$fresh = $this->database->get_scan( $scan_id );

		if ( ! is_array( $fresh ) ) {
			$this->log( 'Scan disappeared before completion', 'warning', array( 'scan_id' => $scan_id ) );

			return array(
				'status'       => 'failed',
				'issues_found' => 0,
				'completed'    => false,
			);
		}

		$current_status = isset( $fresh['status'] ) ? (string) $fresh['status'] : '';

		if ( 'running' !== $current_status ) {
			$this->log(
				'Scan is no longer running - skipping completion and finalization',
				'info',
				array(
					'scan_id' => $scan_id,
					'status'  => $current_status,
				)
			);

			$counts = $this->database->get_issue_counts( $scan_id );

			return array(
				'status'       => $current_status,
				'issues_found' => isset( $counts['total'] ) ? (int) $counts['total'] : 0,
				'completed'    => false,
			);
		}

		// Work from the fresh row from here on - run_finalizers() reads the
		// once-per-scan flag out of its settings.
		$scan = $fresh;

		$this->database->update_scan(
			$scan_id,
			array(
				'status'       => 'completed',
				'completed_at' => wtsa_current_time(),
			)
		);

		// The pass below runs at the tail of an ordinary batch request whose
		// time limit was sized for fetching that batch and is by now mostly
		// spent. It runs exactly once per scan and is never retried, so re-arm
		// the clock instead of letting it inherit the leftovers.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( self::FINALIZE_TIME_LIMIT ); // phpcs:ignore
		}

		try {
			$this->collapse_template_issues( $scan_id, $scanned_urls );
		} catch ( Throwable $e ) {
			$this->log(
				'Collapsing template issues failed',
				'error',
				array(
					'scan_id' => $scan_id,
					'error'   => $e->getMessage(),
					'file'    => $e->getFile(),
					'line'    => $e->getLine(),
				)
			);
		}

		try {
			$this->run_finalizers( $scan_id, $scan, $scanned_urls, $total_urls );
		} catch ( Throwable $e ) {
			// run_finalizers() guards each checker itself; this catches the
			// rest of it. The scan is already marked completed, so swallow and
			// log rather than taking the batch request down.
			$this->log(
				'End-of-scan pass failed',
				'error',
				array(
					'scan_id' => $scan_id,
					'error'   => $e->getMessage(),
					'file'    => $e->getFile(),
					'line'    => $e->getLine(),
				)
			);
		} finally {
			// Everything below must happen even when a finalizer takes the
			// request down with it: the stored issue count would otherwise stay
			// at the pre-finalize value and the per-scan transients would sit
			// there until their (deliberately long) TTL expired.
			//
			// Get actual issue count from database to ensure accuracy. Must run
			// after finalization or the finalizers' issues would be missing from
			// the stored count.
			$issue_counts = $this->database->get_issue_counts( $scan_id );
			$issues_found = isset( $issue_counts['total'] ) ? (int) $issue_counts['total'] : 0;

			$this->database->update_scan( $scan_id, array( 'issues_found' => $issues_found ) );

			// The completeness record must outlive the transients it is read
			// from - persist it first.
			$this->persist_completeness( $scan_id );

			// Clean up per-scan transients - deliberately last, see above.
			delete_transient( 'wtsa_failed_urls_' . $scan_id );
			delete_transient( 'wtsa_problem_url_' . $scan_id );
			delete_transient( 'wtsa_scan_failures_' . $scan_id );
			delete_transient( 'wtsa_scan_inflight_' . $scan_id );
			delete_transient( 'wtsa_sitewide_state_' . $scan_id );
			delete_transient( 'wtsa_checker_failures_' . $scan_id );
		}

		/**
		 * Fires once per scan, after it was completed: issues saved, template
		 * issues collapsed, the end-of-scan pass run, the issue count and the
		 * completeness record stored. Not fired for failed or cancelled scans.
		 *
		 * @since 3.3.0
		 *
		 * @param int $scan_id Scan ID.
		 */
		do_action( 'wtsa_scan_completed', (int) $scan_id );

		return array(
			'status'       => 'completed',
			'issues_found' => $issues_found,
			'completed'    => true,
		);
	}

	/**
	 * Run every enabled checker's end-of-scan pass.
	 *
	 * Runs exactly once per scan. Defensive throughout: a checker that throws,
	 * returns junk, or returns issues missing required fields is logged and
	 * skipped - scan completion is never allowed to fail because of one.
	 *
	 * @param int   $scan_id      Scan ID.
	 * @param array $scan         Scan row as read at the start of the batch.
	 * @param int   $scanned_urls URLs processed.
	 * @param int   $total_urls   URLs the scan set out to process.
	 * @return int Number of issues inserted.
	 */
	private function run_finalizers( $scan_id, $scan, $scanned_urls, $total_urls ) {
		// Re-read the scan row: the settings may have been written by another
		// request since this batch started, and the once-per-scan flag lives
		// there.
		$fresh = $this->database->get_scan( $scan_id );

		if ( is_array( $fresh ) ) {
			$scan = $fresh;
		}

		$settings = ( isset( $scan['settings'] ) && is_array( $scan['settings'] ) ) ? $scan['settings'] : array();

		// Exactly once per scan. The flag lives on the scan row rather than in
		// a transient so it cannot be evicted by an object-cache flush, and it
		// disappears together with the scan. It is claimed BEFORE the
		// finalizers run: if one of them kills the request, the scan stays
		// completed and finalization is not retried - a missing report is
		// better than duplicated issues on every subsequent poll.
		if ( ! empty( $settings['finalized'] ) ) {
			return 0;
		}

		$settings['finalized'] = true;
		$this->database->update_scan( $scan_id, array( 'settings' => $settings ) );

		$context = $this->create_finalize_context( $scan_id, $settings, $scanned_urls, $total_urls );

		$checkers   = WTSA_Core::instance()->get_active_checkers();
		$all_issues = array();

		foreach ( $checkers as $slug => $checker ) {
			// Every checker inherits a no-op finalize() from WTSA_Checker_Base,
			// but the guard keeps this working for anything registered by a
			// third party that does not extend the base class.
			if ( ! method_exists( $checker, 'finalize' ) ) {
				continue;
			}

			try {
				$issues = $checker->finalize( $scan_id, $context );
			} catch ( Throwable $e ) {
				$this->record_checker_failure( $scan_id, $slug, 'finalize', $e );
				continue;
			}

			if ( ! is_array( $issues ) || empty( $issues ) ) {
				continue;
			}

			$valid = $this->sanitize_finalize_issues( $this->normalize_issues( $issues, $slug ), $slug, $scan_id );

			if ( ! empty( $valid ) ) {
				$all_issues = array_merge( $all_issues, $valid );
			}
		}

		$inserted = 0;

		if ( ! empty( $all_issues ) ) {
			try {
				// Same path as per-URL issues: flag what an active fix claims
				// (never drop it), dedupe within the batch, then save - where
				// WTSA_Issue_Classifier's site-wide dedupe applies as usual.
				$all_issues = $this->filter_fixed_issues( $all_issues );
				$all_issues = $this->deduplicate_issues( $all_issues );

				if ( ! empty( $all_issues ) ) {
					$inserted = (int) $this->database->save_issues( $scan_id, $all_issues );
				}
			} catch ( Throwable $e ) {
				$this->log(
					'Saving finalize() issues failed',
					'error',
					array(
						'scan_id' => $scan_id,
						'error'   => $e->getMessage(),
					)
				);
			}
		}

		// Record that the pass ran all the way through. 'finalized' above is
		// claimed BEFORE the checkers run (see there), so a scan row carrying
		// 'finalized' without 'finalize_completed' was killed somewhere inside
		// the pass - the only trace left of a finalization that never finished,
		// and the only way a UI can tell that a completed scan is missing its
		// end-of-scan results.
		$latest = $this->database->get_scan( $scan_id );

		if ( is_array( $latest ) && isset( $latest['settings'] ) && is_array( $latest['settings'] ) ) {
			$settings = $latest['settings'];
		}

		$settings['finalize_completed'] = true;
		$this->database->update_scan( $scan_id, array( 'settings' => $settings ) );

		/**
		 * Fires once, after a scan completed and every checker's finalize()
		 * has run and its issues have been saved.
		 *
		 * @since 3.2.1
		 *
		 * @param int   $scan_id  Scan ID.
		 * @param array $context  End-of-scan context (see WTSA_Checker_Base::finalize()).
		 * @param int   $inserted Number of issues inserted by the pass.
		 */
		do_action( 'wtsa_scan_finalized', $scan_id, $context, $inserted );

		return $inserted;
	}

	/**
	 * Build the context handed to every checker's finalize().
	 *
	 * See WTSA_Checker_Base::finalize() for the documented contract.
	 *
	 * @param int   $scan_id      Scan ID.
	 * @param array $settings     Scan settings.
	 * @param int   $scanned_urls URLs processed.
	 * @param int   $total_urls   URLs the scan set out to process.
	 * @return array Finalize context.
	 */
	private function create_finalize_context( $scan_id, $settings, $scanned_urls, $total_urls ) {
		$urls = ( isset( $settings['urls'] ) && is_array( $settings['urls'] ) )
			? array_values( $settings['urls'] )
			: array();

		// Discovery stops at the max-URLs cap; when it did, the scan never saw
		// the whole site no matter how cleanly it ran.
		$truncated = ! empty( $settings['urls_truncated'] );

		$failures = $this->get_scan_failures( $scan_id );

		// "Completed" is not the same as "complete". A scan is only complete
		// when it covered its entire list: discovery was not cut short, every
		// URL in the list was processed, and none of them failed to produce a
		// page. Checkers that conclude something about the WHOLE site must
		// honour this instead of assuming a completed scan saw everything.
		$complete = ! $truncated
			&& 0 === $failures['count']
			&& $scanned_urls >= $total_urls;

		$meta = $settings;
		unset( $meta['urls'] );

		return array(
			'type'         => 'finalize',
			'scan_id'      => (int) $scan_id,
			'site_url'     => home_url( '/' ),
			'urls'         => $urls,
			'url_count'    => count( $urls ),
			'scanned_urls' => (int) $scanned_urls,
			'total_urls'   => (int) $total_urls,
			'failed_urls'  => $failures['urls'],
			'failed_count' => (int) $failures['count'],
			'truncated'    => (bool) $truncated,
			'complete'     => (bool) $complete,
			'settings'     => $meta,
			'original_ini' => self::snapshot_original_ini(),
		);
	}

	/**
	 * Validate and normalize issues returned by a checker's finalize().
	 *
	 * finalize() is new API, so treat its output as untrusted: the insert path
	 * reads a fixed set of keys and a malformed issue would otherwise take the
	 * whole completion down with it.
	 *
	 * @param array  $issues  Issues returned by the checker.
	 * @param string $slug    Checker slug (used as fallback and for logging).
	 * @param int    $scan_id Scan ID (for logging).
	 * @return array Usable issues.
	 */
	private function sanitize_finalize_issues( $issues, $slug, $scan_id ) {
		$valid   = array();
		$skipped = 0;

		foreach ( $issues as $issue ) {
			if ( ! is_array( $issue )
				|| empty( $issue['issue_type'] ) || ! is_string( $issue['issue_type'] )
				|| empty( $issue['url'] ) || ! is_string( $issue['url'] ) ) {
				++$skipped;
				continue;
			}

			$issue['checker']     = ! empty( $issue['checker'] ) ? $issue['checker'] : $slug;
			$issue['severity']    = ! empty( $issue['severity'] ) ? $issue['severity'] : 'warning';
			$issue['fix_type']    = ! empty( $issue['fix_type'] ) ? $issue['fix_type'] : 'guided';
			$issue['title']       = ! empty( $issue['title'] ) ? $issue['title'] : $issue['issue_type'];
			$issue['description'] = isset( $issue['description'] ) ? $issue['description'] : '';

			$valid[] = $issue;
		}

		if ( $skipped > 0 ) {
			$this->log(
				'Discarded malformed issues from checker finalize()',
				'warning',
				array(
					'scan_id' => $scan_id,
					'checker' => $slug,
					'skipped' => $skipped,
				)
			);
		}

		return $valid;
	}

	// =========================================================================
	// FAILURE TRACKING
	// =========================================================================

	/**
	 * Record URLs that were counted as scanned but produced no page data.
	 *
	 * Reasons are prefixed so a consumer can tell the kinds apart:
	 * 'request_failed: ...' and 'http_<code>' were never fetched,
	 * 'not_parsed: <reason>' was fetched but could not be read,
	 * 'error: ...' threw while being processed, and
	 * 'skipped_after_repeated_failures' was abandoned after crashing twice.
	 *
	 * @param int   $scan_id  Scan ID.
	 * @param array $failures Map of URL => reason.
	 * @return void
	 */
	private function record_scan_failures( $scan_id, $failures ) {
		if ( empty( $failures ) ) {
			return;
		}

		$state = get_transient( 'wtsa_scan_failures_' . $scan_id );

		if ( ! is_array( $state ) || ! isset( $state['urls'], $state['count'] ) || ! is_array( $state['urls'] ) ) {
			$state = array(
				'urls'  => array(),
				'count' => 0,
			);
		}

		foreach ( $failures as $url => $reason ) {
			if ( isset( $state['urls'][ $url ] ) ) {
				continue;
			}

			++$state['count'];

			if ( count( $state['urls'] ) < self::MAX_TRACKED_FAILURES ) {
				$state['urls'][ $url ] = (string) $reason;
			}
		}

		set_transient( 'wtsa_scan_failures_' . $scan_id, $state, self::FAILURE_TRACKING_TTL );
	}

	/**
	 * Get every URL of a scan that produced no page data.
	 *
	 * Merges the two tracks the scanner keeps: URLs whose request failed or
	 * answered with an error status, and URLs abandoned after repeated crashes.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array {
	 *     @type array $urls  Map of URL => reason (capped, see MAX_TRACKED_FAILURES).
	 *     @type int   $count Accurate number of failed URLs.
	 * }
	 */
	private function get_scan_failures( $scan_id ) {
		$urls  = array();
		$count = 0;

		$state = get_transient( 'wtsa_scan_failures_' . $scan_id );

		if ( is_array( $state ) && isset( $state['urls'] ) && is_array( $state['urls'] ) ) {
			$urls  = $state['urls'];
			$count = isset( $state['count'] ) ? (int) $state['count'] : count( $urls );
		}

		$permanently_failed = get_option( 'wtsa_failed_urls_' . $scan_id, array() );

		if ( is_array( $permanently_failed ) ) {
			foreach ( $permanently_failed as $failed_url ) {
				if ( ! is_string( $failed_url ) || '' === $failed_url || isset( $urls[ $failed_url ] ) ) {
					continue;
				}

				++$count;

				if ( count( $urls ) < self::MAX_TRACKED_FAILURES ) {
					$urls[ $failed_url ] = 'skipped_after_repeated_failures';
				}
			}
		}

		return array(
			'urls'  => $urls,
			'count' => $count,
		);
	}

	/**
	 * Group failure reasons by kind.
	 *
	 * Keys: 'request_failed', 'http_<code>' (one key per status), 'not_parsed',
	 * 'error', 'skipped_after_repeated_failures'. Computed over the tracked
	 * list, which is capped at MAX_TRACKED_FAILURES - 'failed_count' is the
	 * exact total.
	 *
	 * @param array $urls Map of URL => reason.
	 * @return array<string,int>
	 */
	private function summarize_failures( $urls ) {
		$summary = array();

		foreach ( (array) $urls as $reason ) {
			$reason = (string) $reason;
			$colon  = strpos( $reason, ':' );
			$key    = false === $colon ? $reason : substr( $reason, 0, $colon );
			$key    = '' === $key ? 'unknown' : $key;

			$summary[ $key ] = isset( $summary[ $key ] ) ? $summary[ $key ] + 1 : 1;
		}

		ksort( $summary );

		return $summary;
	}

	/**
	 * Copy the scan's completeness record into scans.settings.
	 *
	 * Written before the per-scan transients are deleted (completion, the
	 * loopback failure, cancel), so the UI and the next scan's comparison can
	 * still say how much of the site a finished scan really saw:
	 *
	 *   failed_count        exact number of URLs without page data
	 *   failed_by_reason    see summarize_failures()
	 *   failed_urls_sample  up to 50 URL => reason pairs
	 *   urls_truncated      discovery hit the max-URLs cap
	 *   finalize_completed  the end-of-scan pass ran to the end
	 *   checker_failures    slug => { count, method, message, url, retired }
	 *
	 * @param int $scan_id Scan ID.
	 * @return void
	 */
	private function persist_completeness( $scan_id ) {
		$scan = $this->database->get_scan( $scan_id );

		if ( ! is_array( $scan ) ) {
			return;
		}

		$settings = ( isset( $scan['settings'] ) && is_array( $scan['settings'] ) ) ? $scan['settings'] : array();
		$failures = $this->get_scan_failures( $scan_id );

		$settings['failed_count']       = (int) $failures['count'];
		$settings['failed_by_reason']   = $this->summarize_failures( $failures['urls'] );
		$settings['failed_urls_sample'] = array_slice( $failures['urls'], 0, 50, true );
		$settings['urls_truncated']     = ! empty( $settings['urls_truncated'] );
		$settings['finalize_completed'] = ! empty( $settings['finalize_completed'] );

		$checker_failures = $this->get_checker_failures( $scan_id );

		if ( ! empty( $checker_failures ) || ! isset( $settings['checker_failures'] ) ) {
			$existing                     = ( isset( $settings['checker_failures'] ) && is_array( $settings['checker_failures'] ) ) ? $settings['checker_failures'] : array();
			$settings['checker_failures'] = array_merge( $existing, $checker_failures );
		}

		$this->database->update_scan( $scan_id, array( 'settings' => $settings ) );
	}


	// =========================================================================
	// RE-CHECK ONE URL (Issues screen, 3.3)
	// =========================================================================

	/**
	 * Issue types that only the end-of-scan pass (finalize()) produces.
	 *
	 * A re-check of one page cannot reproduce them - they need the whole
	 * scan in view - so rescan_url() never re-evaluates them and never
	 * reports them as resolved.
	 *
	 * @since 3.3.0
	 *
	 * @return string[]
	 */
	public static function finalize_issue_types() {
		/**
		 * Filter the issue types produced only by a checker's finalize().
		 *
		 * @since 3.3.0
		 *
		 * @param string[] $types Issue type slugs.
		 */
		$types = apply_filters(
			'wtsa_finalize_issue_types',
			array( 'orphan_page', 'link_depth_deep', 'duplicate_titles', 'duplicate_meta_descriptions', 'og_image_small' )
		);

		return is_array( $types ) ? array_values( array_map( 'strval', $types ) ) : array();
	}

	/**
	 * Re-check one URL (or one site-wide check) of a stored scan.
	 *
	 * Reuses the scan's own machinery - fetch_url(), create_context() and the
	 * same checkers the scan ran - and reconciles the result with the stored
	 * rows instead of replacing them, so the user's own states survive:
	 *
	 * - a stored issue the re-check still finds stays as it is (and is
	 *   reopened when it had been marked resolved - it is not resolved);
	 * - a stored issue the re-check no longer finds is marked resolved
	 *   (is_fixed = 1): verified, not claimed;
	 * - an issue the re-check finds that was not stored is added.
	 *
	 * Two modes:
	 *
	 * - 'page' (default): the per-URL checkers on $url. Site-wide rows,
	 *   collapsed template facts and finalize-only types are left alone.
	 * - 'site': one site-wide check, given as $issue_type - the owning
	 *   checker's site-wide methods run once and every non-collapsed row of
	 *   that type in the scan is reconciled.
	 *
	 * Nothing is changed when the page cannot be fetched.
	 *
	 * @since 3.3.0
	 *
	 * @param int    $scan_id    Scan ID.
	 * @param string $url        URL to re-check (page mode).
	 * @param string $mode       'page' or 'site'.
	 * @param string $issue_type Issue type to re-check (site mode).
	 * @return array|WP_Error {
	 *     @type string $mode     The mode that ran.
	 *     @type int[]  $still    IDs of stored issues that are still detected.
	 *     @type int[]  $resolved IDs of stored issues now marked resolved.
	 *     @type int    $added    Number of newly stored issues.
	 * }
	 */
	public function rescan_url( $scan_id, $url, $mode = 'page', $issue_type = '' ) {
		global $wpdb;

		$scan_id = (int) $scan_id;
		$scan    = $this->database->get_scan( $scan_id );

		if ( ! is_array( $scan ) ) {
			return new WP_Error( 'wtsa_no_scan', __( 'Scan not found.', 'technical-site-auditor' ) );
		}

		if ( 'running' === $scan['status'] ) {
			return new WP_Error( 'wtsa_scan_running', __( 'A scan is running. Re-check after it has finished.', 'technical-site-auditor' ) );
		}

		self::snapshot_original_ini();
		$this->ensure_admin_includes();
		$this->raise_limits( 120 );

		$settings = is_array( $scan['settings'] ) ? $scan['settings'] : array();
		$checkers = WTSA_Core::instance()->get_active_checkers();

		// Only the checkers this scan ran: a checker enabled since would add
		// findings the rest of the report knows nothing about.
		if ( ! empty( $settings['checkers'] ) && is_array( $settings['checkers'] ) ) {
			$checkers = array_intersect_key( $checkers, array_flip( $settings['checkers'] ) );
		}

		$deadline = time() + 90;
		$finalize = array_flip( self::finalize_issue_types() );
		$issues   = array();
		$table    = $wpdb->prefix . 'wtsa_issues';

		if ( 'site' === $mode ) {
			$issue_type = sanitize_key( $issue_type );
			$owner      = null;
			$owner_slug = '';

			foreach ( $checkers as $slug => $checker ) {
				try {
					$definitions = $checker->get_issue_definitions();
				} catch ( Throwable $e ) {
					continue;
				}

				if ( isset( $definitions[ $issue_type ] ) ) {
					$owner      = $checker;
					$owner_slug = $slug;
					break;
				}
			}

			if ( ! $owner || isset( $finalize[ $issue_type ] ) ) {
				return new WP_Error( 'wtsa_not_rechecked', __( 'This check can only be repeated with a full scan.', 'technical-site-auditor' ) );
			}

			$context = $this->create_site_context( $scan_id, $deadline );
			$per_url = ! method_exists( $owner, 'is_per_url' ) || $owner->is_per_url();
			$home    = $this->normalize_compare_url( home_url( '/' ) );
			$methods = $per_url ? array( 'check_site_wide' ) : array( 'check', 'check_site_wide' );

			foreach ( $methods as $method ) {
				if ( ! method_exists( $owner, $method ) ) {
					continue;
				}

				try {
					$found = $this->normalize_issues( $owner->$method( $context ), $owner_slug );
				} catch ( Throwable $e ) {
					return new WP_Error( 'wtsa_check_failed', $e->getMessage() );
				}

				foreach ( $found as $issue ) {
					if ( $issue['issue_type'] !== $issue_type ) {
						continue;
					}

					if ( $per_url && 'check_site_wide' === $method && $this->normalize_compare_url( $issue['url'] ) === $home ) {
						$details              = ( isset( $issue['details'] ) && is_array( $issue['details'] ) ) ? $issue['details'] : array();
						$details['site_wide'] = true;
						$issue['details']     = $details;
					}

					$issues[] = $issue;
				}
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$stored = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, url, url_hash, issue_type, details, is_fixed FROM {$table} WHERE scan_id = %d AND issue_type = %s",
					$scan_id,
					$issue_type
				),
				ARRAY_A
			);
		} else {
			$mode     = 'page';
			$url      = esc_url_raw( (string) $url );
			$url_data = array( 'url' => $url );

			foreach ( ( isset( $settings['urls'] ) && is_array( $settings['urls'] ) ) ? $settings['urls'] : array() as $candidate ) {
				$candidate_url = is_array( $candidate ) ? ( isset( $candidate['url'] ) ? $candidate['url'] : '' ) : (string) $candidate;

				if ( $this->normalize_compare_url( $candidate_url ) === $this->normalize_compare_url( $url ) ) {
					$url_data = is_array( $candidate ) ? $candidate : array( 'url' => $candidate_url );
					$url      = $candidate_url;
					break;
				}
			}

			// Only pages of this site can be re-checked: the request URL is
			// admin-supplied, and findings are stored under it in the report.
			$home_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
			$url_host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

			if ( '' === $url || ! wp_http_validate_url( $url ) || '' === $url_host || $url_host !== $home_host ) {
				return new WP_Error( 'wtsa_bad_url', __( 'Invalid URL.', 'technical-site-auditor' ) );
			}

			$per_url_checkers = array();

			foreach ( $checkers as $slug => $checker ) {
				if ( ! method_exists( $checker, 'is_per_url' ) || $checker->is_per_url() ) {
					$per_url_checkers[ $slug ] = $checker;
				}
			}

			$outcome = $this->process_url( $scan_id, $url, $url_data, $per_url_checkers, $deadline );

			if ( '' !== $outcome['failure'] && 0 !== strpos( $outcome['failure'], 'not_parsed' ) ) {
				return new WP_Error(
					'wtsa_fetch_failed',
					sprintf(
						/* translators: %s: failure reason */
						__( 'The page could not be checked (%s). Nothing was changed.', 'technical-site-auditor' ),
						'' !== $outcome['wp_error'] ? $outcome['wp_error'] : $outcome['failure']
					)
				);
			}

			$issues = $outcome['issues'];

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$stored = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, url, url_hash, checker, issue_type, details, is_fixed FROM {$table} WHERE scan_id = %d AND url_hash = %s",
					$scan_id,
					wtsa_url_hash( $url )
				),
				ARRAY_A
			);

			// Only rows this re-check can speak for.
			$in_scope = array();

			foreach ( (array) $stored as $row ) {
				$details = ! empty( $row['details'] ) ? json_decode( $row['details'], true ) : array();
				$details = is_array( $details ) ? $details : array();

				// Aggregates built in finalize() ('pages' => N, e.g. template
				// links) speak for many pages; one page's re-check cannot
				// resolve them.
				if ( ! empty( $details['site_wide'] ) || ! empty( $details['collapsed'] )
					|| ! empty( $details['pages'] )
					|| isset( $finalize[ $row['issue_type'] ] )
					|| ! isset( $per_url_checkers[ $row['checker'] ] )
					|| WTSA_Issue_Classifier::is_site_wide( $row['issue_type'] ) ) {
					continue;
				}

				$in_scope[] = $row;
			}

			$stored = $in_scope;

			// Template facts that were collapsed into one site-wide issue stay
			// there; the page does not get its own copy back.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$collapsed_types = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT issue_type FROM {$table} WHERE scan_id = %d AND details LIKE %s",
					$scan_id,
					'%' . $wpdb->esc_like( '"collapsed":true' ) . '%'
				)
			);
			$collapsed_types = array_flip( (array) $collapsed_types );

			// A type can be collapsed for most pages while this page kept its
			// own row (its details fell in a smaller group, e.g. archives).
			// Such a row must be compared with what the page shows now -
			// dropping the finding would mark it resolved without a fix.
			$own_types = array();

			foreach ( $stored as $row ) {
				$own_types[ $row['issue_type'] ] = true;
			}

			$issues = array_values(
				array_filter(
					$issues,
					function ( $issue ) use ( $collapsed_types, $own_types, $finalize ) {
						$d = ( isset( $issue['details'] ) && is_array( $issue['details'] ) ) ? $issue['details'] : array();

						return ( ! isset( $collapsed_types[ $issue['issue_type'] ] ) || isset( $own_types[ $issue['issue_type'] ] ) )
							&& empty( $d['site_wide'] ) && empty( $d['pages'] )
							&& ! isset( $finalize[ $issue['issue_type'] ] )
							&& ! WTSA_Issue_Classifier::is_site_wide( $issue['issue_type'], $issue );
					}
				)
			);
		}

		$issues = $this->deduplicate_issues( $this->filter_fixed_issues( $issues ) );

		// Identity: type + dedupe key (+ URL in page mode).
		$identity = function ( $type, $details, $row_url ) use ( $mode ) {
			$key = ( is_array( $details ) && isset( $details['dedupe_key'] ) && is_scalar( $details['dedupe_key'] ) ) ? (string) $details['dedupe_key'] : '';

			return $type . '|' . $key . ( 'page' === $mode ? '|' . wtsa_url_hash( $row_url ) : '' );
		};

		$found = array();

		foreach ( $issues as $issue ) {
			$details = isset( $issue['details'] ) && is_array( $issue['details'] ) ? $issue['details'] : array();

			$found[ $identity( $issue['issue_type'], $details, $issue['url'] ) ] = $issue;
		}

		$still    = array();
		$resolved = array();
		$known    = array();

		foreach ( (array) $stored as $row ) {
			$details = ! empty( $row['details'] ) ? json_decode( $row['details'], true ) : array();
			$details = is_array( $details ) ? $details : array();

			if ( 'site' === $mode && ! empty( $details['collapsed'] ) ) {
				continue;
			}

			$key           = $identity( $row['issue_type'], $details, $row['url'] );
			$known[ $key ] = true;

			if ( isset( $found[ $key ] ) ) {
				$still[] = (int) $row['id'];

				// Still detected: bring the stored row up to date so it does
				// not keep yesterday's counts, URLs or fix_active flag.
				$this->database->refresh_issue( (int) $row['id'], $found[ $key ] );

				if ( ! empty( $row['is_fixed'] ) ) {
					$this->database->mark_unfixed( (int) $row['id'] );
				}
			} elseif ( empty( $row['is_fixed'] ) ) {
				$this->database->mark_fixed( (int) $row['id'] );
				$resolved[] = (int) $row['id'];
			}
		}

		$new = array();

		foreach ( $found as $key => $issue ) {
			if ( ! isset( $known[ $key ] ) ) {
				$new[] = $issue;
			}
		}

		$added = empty( $new ) ? 0 : (int) $this->database->save_issues( $scan_id, $new );

		$this->log(
			'Re-check finished',
			'info',
			array(
				'scan_id'  => $scan_id,
				'mode'     => $mode,
				'url'      => $url,
				'type'     => $issue_type,
				'still'    => count( $still ),
				'resolved' => count( $resolved ),
				'added'    => $added,
			)
		);

		return array(
			'mode'     => $mode,
			'still'    => $still,
			'resolved' => $resolved,
			'added'    => $added,
		);
	}

	/**
	 * Get scan progress.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array Progress data (same shape as process_batch()).
	 */
	public function get_progress( $scan_id ) {
		return $this->build_progress( $scan_id );
	}

	/**
	 * Cancel a running scan.
	 *
	 * Deliberately does NOT run the end-of-scan pass: a cancelled scan stopped
	 * somewhere in the middle of its URL list, so any checker conclusion of the
	 * form "nothing on this site does X" would be drawn from partial data.
	 *
	 * @param int $scan_id Scan ID.
	 * @return bool True on success, false on failure.
	 */
	public function cancel( $scan_id ) {
		$scan = $this->database->get_scan( $scan_id );

		if ( ! $scan || 'running' !== $scan['status'] ) {
			return false;
		}

		$cancelled = $this->database->update_scan(
			$scan_id,
			array(
				'status'       => 'cancelled',
				'completed_at' => wtsa_current_time(),
			)
		);

		// Keep a record of how far the scan got.
		$this->persist_completeness( $scan_id );

		// Drop the two live-progress transients the admin screen polls, so a
		// stopped scan does not keep showing the URL it was working on.
		delete_transient( 'wtsa_failed_urls_' . $scan_id );
		delete_transient( 'wtsa_problem_url_' . $scan_id );

		// The accumulated per-scan state (wtsa_scan_failures_<id> and the links
		// checker's wtsa_link_graph_<id>) is deliberately NOT deleted here. A
		// batch of this scan may still be in flight in another request: it
		// would simply write both back after this ran, and until it noticed the
		// cancellation it would keep reading state this method had emptied
		// underneath it. Both are keyed by scan ID, expire on their own, and
		// are dropped for good by WTSA_Database::delete_scan().
		return $cancelled;
	}

	/**
	 * Discover URLs to scan.
	 *
	 * Types in the returned records (the per-URL context's 'type'):
	 *
	 * - 'home'       the front page (added when no post is the front page)
	 * - 'singular'   published posts of the configured post types
	 * - 'archive'    non-empty terms of the configured taxonomies (empty terms
	 *                are NOT discovered - the robots checker reports them
	 *                from check_site_wide())
	 * - 'paged'      page 2 of the blog home and of the largest archives,
	 *                when they have more entries than posts_per_page
	 * - 'attachment' up to 5 attachment pages, only while
	 *                wp_attachment_pages_enabled is on
	 * - 'author'     author archives of up to 5 users with published posts
	 *
	 * @param array $settings Scan settings.
	 * @return array Array of URL data.
	 */
	public function discover_urls( $settings = array() ) {
		$urls = array();

		$this->last_discovery_truncated = false;

		$post_types = isset( $settings['post_types'] )
			? $settings['post_types']
			: wtsa_get_option( 'scan_post_types', array( 'post', 'page' ) );

		/**
		 * Filter the maximum number of URLs a scan may discover.
		 *
		 * @param int $max_urls Maximum URL count (default 5000).
		 */
		$max_urls = (int) apply_filters( 'wtsa_max_discovered_urls', 5000 );
		$max_urls = max( 1, $max_urls );

		// Fetch published post IDs in pages of 500 to keep memory flat.
		$page = 1;

		do {
			$post_ids = get_posts(
				array(
					'post_type'              => $post_types,
					'post_status'            => 'publish',
					'posts_per_page'         => 500,
					'paged'                  => $page,
					'fields'                 => 'ids',
					'no_found_rows'          => true,  // Skip counting total rows.
					'update_post_meta_cache' => false, // Don't fetch post meta.
					'update_post_term_cache' => false, // Don't fetch terms.
				)
			);

			foreach ( $post_ids as $post_id ) {
				if ( count( $urls ) >= $max_urls ) {
					$this->last_discovery_truncated = true;
					break 2;
				}

				$urls[] = array(
					'url'       => get_permalink( $post_id ),
					'post_id'   => $post_id,
					'post_type' => get_post_type( $post_id ),
					'type'      => 'singular',
				);
			}

			$batch_count = count( $post_ids );
			unset( $post_ids );
			++$page;
		} while ( 500 === $batch_count );

		// Add homepage if not included.
		$front_page_id = (int) get_option( 'page_on_front' );
		$home_url      = home_url( '/' );

		$has_home = false;
		foreach ( $urls as $url_data ) {
			if ( $url_data['url'] === $home_url || ( $front_page_id && $url_data['post_id'] === $front_page_id ) ) {
				$has_home = true;
				break;
			}
		}

		if ( ! $has_home ) {
			array_unshift(
				$urls,
				array(
					'url'     => $home_url,
					'post_id' => $front_page_id ?: null,
					'type'    => 'home',
				)
			);
		}

		// Add taxonomies if configured.
		$scan_taxonomies = isset( $settings['taxonomies'] )
			? $settings['taxonomies']
			: wtsa_get_option( 'scan_taxonomies', array( 'category', 'post_tag' ) );

		if ( ! empty( $scan_taxonomies ) ) {
			foreach ( $scan_taxonomies as $taxonomy ) {
				// Get full term objects for faster link generation.
				$terms = get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => true,
					)
				);

				if ( ! is_wp_error( $terms ) ) {
					foreach ( $terms as $term ) {
						if ( count( $urls ) >= $max_urls ) {
							$this->last_discovery_truncated = true;
							break 2;
						}

						$term_link = get_term_link( $term ); // Pass object, not ID.
						if ( ! is_wp_error( $term_link ) ) {
							$urls[] = array(
								'url'      => $term_link,
								'term_id'  => $term->term_id,
								'taxonomy' => $taxonomy,
								'type'     => 'archive',
							);
						}
					}
				}
			}
		}

		// Page 2 of listings, a sample of attachment pages, author archives.
		$extra = array_merge(
			$this->discover_paged_urls( is_array( $scan_taxonomies ) ? $scan_taxonomies : array() ),
			$this->discover_attachment_urls( $post_types ),
			$this->discover_author_urls( $settings )
		);

		foreach ( $extra as $url_data ) {
			if ( count( $urls ) >= $max_urls ) {
				$this->last_discovery_truncated = true;
				break;
			}

			$urls[] = $url_data;
		}

		// One record per URL (a page 2 or an attachment can coincide with a
		// URL found earlier); the first, most specific record wins.
		$seen   = array();
		$unique = array();

		foreach ( $urls as $url_data ) {
			$key = isset( $url_data['url'] ) ? (string) $url_data['url'] : '';

			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$unique[]     = $url_data;
		}

		$urls = $unique;

		// Exclude URLs if configured.
		$exclude_urls = wtsa_get_option( 'exclude_urls', array() );
		if ( ! empty( $exclude_urls ) ) {
			$urls = array_filter(
				$urls,
				function ( $url_data ) use ( $exclude_urls ) {
					$url = $url_data['url'];
					foreach ( $exclude_urls as $pattern ) {
						if ( fnmatch( $pattern, $url ) ) {
							return false;
						}
					}
					return true;
				}
			);
			$urls = array_values( $urls );
		}

		/**
		 * Filter discovered URLs.
		 *
		 * @param array $urls     Array of URL data.
		 * @param array $settings Scan settings.
		 */
		return apply_filters( 'wtsa_discovered_urls', $urls, $settings );
	}

	/**
	 * Page 2 of the blog home and of the largest archives (type 'paged').
	 *
	 * Only listings that actually have a second page: more published entries
	 * than posts_per_page. For archives, the 5 largest qualifying terms per
	 * configured taxonomy.
	 *
	 * @param array $taxonomies Taxonomies configured for scanning.
	 * @return array URL records.
	 */
	private function discover_paged_urls( $taxonomies ) {
		$per_page = max( 1, (int) get_option( 'posts_per_page', 10 ) );
		$records  = array();

		// Blog home: the front page when it lists posts, else the posts page.
		$blog_url = '';

		if ( 'page' === get_option( 'show_on_front' ) ) {
			$posts_page = (int) get_option( 'page_for_posts' );

			if ( $posts_page > 0 && 'publish' === get_post_status( $posts_page ) ) {
				$blog_url = (string) get_permalink( $posts_page );
			}
		} else {
			$blog_url = home_url( '/' );
		}

		$counts    = function_exists( 'wp_count_posts' ) ? wp_count_posts( 'post' ) : null;
		$published = ( is_object( $counts ) && isset( $counts->publish ) ) ? (int) $counts->publish : 0;

		if ( '' !== $blog_url && $published > $per_page ) {
			$records[] = array(
				'url'        => $this->paged_url( $blog_url, 2 ),
				'type'       => 'paged',
				'paged'      => 2,
				'parent_url' => $blog_url,
			);
		}

		foreach ( $taxonomies as $taxonomy ) {
			if ( ! is_string( $taxonomy ) || ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => true,
					'orderby'    => 'count',
					'order'      => 'DESC',
					'number'     => 5,
				)
			);

			if ( is_wp_error( $terms ) ) {
				continue;
			}

			foreach ( $terms as $term ) {
				if ( (int) $term->count <= $per_page ) {
					continue;
				}

				$link = get_term_link( $term );

				if ( is_wp_error( $link ) ) {
					continue;
				}

				$records[] = array(
					'url'        => $this->paged_url( $link, 2 ),
					'term_id'    => (int) $term->term_id,
					'taxonomy'   => $taxonomy,
					'type'       => 'paged',
					'paged'      => 2,
					'parent_url' => $link,
				);
			}
		}

		return $records;
	}

	/**
	 * URL of page N of a listing, in the site's permalink style.
	 *
	 * @param string $base Listing URL.
	 * @param int    $page Page number.
	 * @return string
	 */
	private function paged_url( $base, $page ) {
		global $wp_rewrite;

		$page = max( 2, (int) $page );

		if ( is_object( $wp_rewrite ) && method_exists( $wp_rewrite, 'using_permalinks' ) && $wp_rewrite->using_permalinks() ) {
			$query = '';
			$pos   = strpos( $base, '?' );

			if ( false !== $pos ) {
				$query = substr( $base, $pos );
				$base  = substr( $base, 0, $pos );
			}

			$pagination_base = ! empty( $wp_rewrite->pagination_base ) ? $wp_rewrite->pagination_base : 'page';

			return trailingslashit( $base ) . user_trailingslashit( $pagination_base . '/' . $page, 'paged' ) . $query;
		}

		return add_query_arg( 'paged', $page, $base );
	}

	/**
	 * A sample of attachment pages (type 'attachment').
	 *
	 * Only while attachment pages exist at all: WordPress 6.4+ has the
	 * wp_attachment_pages_enabled option (off on new installs); before 6.4
	 * attachment pages were always on.
	 *
	 * @param array|string $post_types Post types already scanned.
	 * @return array URL records (at most 5).
	 */
	private function discover_attachment_urls( $post_types ) {
		if ( ! (int) get_option( 'wp_attachment_pages_enabled', 1 ) ) {
			return array();
		}

		if ( in_array( 'attachment', (array) $post_types, true ) ) {
			return array(); // Already discovered with the singular posts.
		}

		$ids = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => 5,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$records = array();

		foreach ( (array) $ids as $id ) {
			$link = get_permalink( $id );

			if ( ! $link ) {
				continue;
			}

			$records[] = array(
				'url'       => $link,
				'post_id'   => (int) $id,
				'post_type' => 'attachment',
				'type'      => 'attachment',
			);
		}

		return $records;
	}

	/**
	 * Author archives of users with published posts (type 'author').
	 *
	 * Up to 5 (the most prolific authors), or up to 50 when the scan_authors
	 * setting is on.
	 *
	 * @param array $settings Scan settings.
	 * @return array URL records.
	 */
	private function discover_author_urls( $settings ) {
		$all   = isset( $settings['scan_authors'] ) ? ! empty( $settings['scan_authors'] ) : (bool) wtsa_get_option( 'scan_authors', false );
		$limit = $all ? 50 : 5;

		$users = get_users(
			array(
				'has_published_posts' => true,
				'number'              => $limit,
				'orderby'             => 'post_count',
				'order'               => 'DESC',
				'fields'              => array( 'ID' ),
			)
		);

		$records = array();

		foreach ( (array) $users as $user ) {
			$user_id = is_object( $user ) ? (int) $user->ID : (int) $user;

			if ( $user_id <= 0 ) {
				continue;
			}

			$link = get_author_posts_url( $user_id );

			if ( ! $link ) {
				continue;
			}

			$records[] = array(
				'url'       => $link,
				'author_id' => $user_id,
				'type'      => 'author',
			);
		}

		return $records;
	}

	/**
	 * Fetch a URL's content.
	 *
	 * @param string $url URL to fetch.
	 * @return array|WP_Error {
	 *     @type int    $status_code HTTP status.
	 *     @type array  $headers     Response headers.
	 *     @type string $body        Body, capped at MAX_BODY_BYTES.
	 *     @type int    $body_size   Bytes as downloaded, before the cap.
	 *     @type bool   $truncated   Whether the cap cut the body.
	 *     @type string $final_url   URL after redirects.
	 *     @type bool   $redirected  Whether the request was redirected.
	 * }
	 */
	private function fetch_url( $url ) {
		$timeout    = wtsa_get_option( 'request_timeout', 10 );
		$timeout    = max( 5, min( 30, (int) $timeout ) ); // Sanity limits: 5-30s.
		$user_agent = wtsa_get_option( 'user_agent', 'WTSA Bot/' . WTSA_VERSION );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => $timeout,
				'user-agent'  => $user_agent,
				'sslverify'   => false, // Allow self-signed certs.
				'redirection' => 3,     // Max 3 redirects to prevent loops.
				'blocking'    => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body      = (string) wp_remote_retrieve_body( $response );
		$body_size = strlen( $body );
		$truncated = false;

		// Limit body size to prevent memory issues (max 2 MB). The real size
		// is kept, so the page-size checks report what was downloaded.
		if ( $body_size > self::MAX_BODY_BYTES ) {
			$body      = substr( $body, 0, self::MAX_BODY_BYTES );
			$truncated = true;
		}

		// Where the request ended up after redirects (Requests response).
		$final_url  = $url;
		$redirected = false;

		if ( isset( $response['http_response'] ) && is_object( $response['http_response'] ) && method_exists( $response['http_response'], 'get_response_object' ) ) {
			$raw = $response['http_response']->get_response_object();

			if ( is_object( $raw ) ) {
				if ( ! empty( $raw->url ) && is_string( $raw->url ) ) {
					$final_url = $raw->url;
				}

				if ( isset( $raw->redirects ) ) {
					$redirected = (int) $raw->redirects > 0;
				}
			}
		}

		if ( ! $redirected && $final_url !== $url ) {
			$redirected = true;
		}

		$headers = wp_remote_retrieve_headers( $response );
		$headers = is_object( $headers ) && method_exists( $headers, 'getAll' ) ? $headers->getAll() : (array) $headers;

		return array(
			'status_code' => (int) wp_remote_retrieve_response_code( $response ),
			'headers'     => $headers,
			'body'        => $body,
			'body_size'   => $body_size,
			'truncated'   => $truncated,
			'final_url'   => $final_url,
			'redirected'  => $redirected,
		);
	}

	/**
	 * Context type flags derived from a URL record.
	 *
	 * @param array $url_data URL record.
	 * @return array
	 */
	private function context_base( $url_data ) {
		$url_data  = is_array( $url_data ) ? $url_data : array();
		$post_id   = isset( $url_data['post_id'] ) ? $url_data['post_id'] : null;
		$type      = isset( $url_data['type'] ) ? $url_data['type'] : 'unknown';

		return array(
			'post_id'     => $post_id,
			'post_type'   => isset( $url_data['post_type'] ) ? $url_data['post_type'] : null,
			'term_id'     => isset( $url_data['term_id'] ) ? $url_data['term_id'] : null,
			'taxonomy'    => isset( $url_data['taxonomy'] ) ? $url_data['taxonomy'] : null,
			'author_id'   => isset( $url_data['author_id'] ) ? (int) $url_data['author_id'] : null,
			'paged'       => isset( $url_data['paged'] ) ? (int) $url_data['paged'] : null,
			'parent_url'  => isset( $url_data['parent_url'] ) ? $url_data['parent_url'] : null,
			'is_front'    => 'home' === $type || ( $post_id && (int) get_option( 'page_on_front' ) === (int) $post_id ),
			'is_archive'  => in_array( $type, array( 'archive', 'paged', 'author' ), true ),
			'is_singular' => in_array( $type, array( 'singular', 'attachment' ), true ),
			'type'        => $type,
		);
	}

	/**
	 * Create context object for per-URL checkers.
	 *
	 * See WTSA_Checker_Base::check() for the documented keys.
	 *
	 * @param string $url      URL.
	 * @param array  $url_data URL metadata.
	 * @param array  $response HTTP response data (fetch_url()).
	 * @param int    $scan_id  Scan the URL belongs to.
	 * @param int    $deadline Unix timestamp the batch should end by.
	 * @return array Context object.
	 */
	private function create_context( $url, $url_data, $response, $scan_id = 0, $deadline = 0 ) {
		$html      = $response['body'];
		$html_size = strlen( $html );

		// Safety check: if HTML is empty, return minimal context.
		if ( empty( trim( $html ) ) ) {
			return $this->create_minimal_context( $url, $url_data, $response, 'Empty HTML', $html_size, $scan_id, $deadline );
		}

		// The body is capped at MAX_BODY_BYTES by fetch_url(), so the DOM
		// parser never sees more than 2 MB. (The old "> 3 MB" bail-out could
		// never trigger and is gone.)
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );

		// Set a reasonable entity limit to prevent memory issues.
		$old_entity_loader = null;
		if ( function_exists( 'libxml_disable_entity_loader' ) && PHP_VERSION_ID < 80000 ) {
			$old_entity_loader = libxml_disable_entity_loader( true ); // phpcs:ignore PHPCompatibility.FunctionUse.RemovedFunctions.libxml_disable_entity_loaderDeprecated
		}

		$load_success = @$dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		// Restore entity loader.
		if ( null !== $old_entity_loader && function_exists( 'libxml_disable_entity_loader' ) && PHP_VERSION_ID < 80000 ) {
			libxml_disable_entity_loader( $old_entity_loader ); // phpcs:ignore PHPCompatibility.FunctionUse.RemovedFunctions.libxml_disable_entity_loaderDeprecated
		}

		if ( ! $load_success ) {
			libxml_clear_errors();
			return $this->create_minimal_context( $url, $url_data, $response, 'DOM parse failed', $html_size, $scan_id, $deadline );
		}

		libxml_clear_errors();

		// Create XPath.
		$xpath = new DOMXPath( $dom );

		$actual = isset( $response['body_size'] ) ? (int) $response['body_size'] : $html_size;

		return array_merge(
			$this->context_base( $url_data ),
			array(
				'scan_id'          => (int) $scan_id,
				'url'              => $url,
				'final_url'        => isset( $response['final_url'] ) ? (string) $response['final_url'] : $url,
				'redirected'       => ! empty( $response['redirected'] ),
				'html'             => $html,
				'html_size'        => $html_size,
				'html_size_actual' => $actual,
				'html_truncated'   => ! empty( $response['truncated'] ),
				// Size flags use the real size: <500 KB normal, >500 KB large
				// (warning), >1 MB too large (critical).
				'is_large'         => $actual > 500 * 1024,
				'is_too_large'     => $actual > 1024 * 1024,
				'dom'              => $dom,
				'xpath'            => $xpath,
				'headers'          => $response['headers'],
				'status_code'      => $response['status_code'],
				'original_ini'     => self::snapshot_original_ini(),
				'deadline'         => (int) $deadline,
			)
		);
	}

	/**
	 * Create context object for the site-wide pass.
	 *
	 * See WTSA_Checker_Base::check_site_wide() for the documented keys.
	 * Fetches the home page once per request of the pass.
	 *
	 * is_https is decided from home_url()'s scheme plus a real HTTPS request
	 * that got an answer - never from is_ssl(), which is false in WP-CLI,
	 * system cron and behind a TLS-terminating proxy. It is therefore also
	 * false when no HTTPS request got through at all (loopbacks blocked); a
	 * checker that would report "no HTTPS" should look at home_error first.
	 *
	 * @param int $scan_id  Scan the context belongs to.
	 * @param int $deadline Unix timestamp shared by the pass.
	 * @return array Context object.
	 */
	private function create_site_context( $scan_id = 0, $deadline = 0 ) {
		$home     = home_url( '/' );
		$response = $this->fetch_url( $home );
		$ok       = ! is_wp_error( $response );

		$is_https_scheme = 'https' === strtolower( (string) wp_parse_url( $home, PHP_URL_SCHEME ) );
		$https_verified  = null;

		if ( $is_https_scheme ) {
			// One certificate-verifying request, separate from the tolerant
			// fetch above (which allows self-signed certificates).
			$probe = wp_remote_head(
				$home,
				array(
					'timeout'     => 10,
					'sslverify'   => true,
					'redirection' => 0,
				)
			);

			$https_verified = ! is_wp_error( $probe );
		}

		return array(
			'type'           => 'site-wide',
			'scan_id'        => (int) $scan_id,
			'site_url'       => $home,
			'home_url'       => $home,
			'home_html'      => $ok ? $response['body'] : '',
			'home_headers'   => $ok ? $response['headers'] : array(),
			'home_status'    => $ok ? (int) $response['status_code'] : 0,
			'home_final_url' => $ok ? (string) $response['final_url'] : $home,
			'home_error'     => $ok ? '' : $response->get_error_message(),
			'is_https'       => $is_https_scheme && ( $ok || true === $https_verified ),
			'https_verified' => $https_verified,
			'original_ini'   => self::snapshot_original_ini(),
			'deadline'       => (int) $deadline,
		);
	}

	/**
	 * Create minimal context when DOM parsing fails or the body is empty.
	 *
	 * This allows the scan to continue even if a page can't be fully parsed.
	 * Checkers should handle missing dom/xpath gracefully.
	 *
	 * @param string $url       URL.
	 * @param array  $url_data  URL metadata.
	 * @param array  $response  HTTP response data.
	 * @param string $reason    Reason for minimal context.
	 * @param int    $html_size Size of HTML in bytes.
	 * @param int    $scan_id   Scan the URL belongs to.
	 * @param int    $deadline  Unix timestamp the batch should end by.
	 * @return array Minimal context object.
	 */
	private function create_minimal_context( $url, $url_data, $response, $reason = '', $html_size = 0, $scan_id = 0, $deadline = 0 ) {
		// Calculate size if not provided.
		if ( $html_size <= 0 ) {
			$html_size = strlen( $response['body'] );
		}

		$actual = isset( $response['body_size'] ) ? (int) $response['body_size'] : $html_size;

		// Don't store the full HTML for very large pages (memory).
		$html = $response['body'];
		if ( $html_size > 1024 * 1024 ) {
			$html = ''; // Don't store > 1 MB HTML in context.
		}

		return array_merge(
			$this->context_base( $url_data ),
			array(
				'scan_id'          => (int) $scan_id,
				'url'              => $url,
				'final_url'        => isset( $response['final_url'] ) ? (string) $response['final_url'] : $url,
				'redirected'       => ! empty( $response['redirected'] ),
				'html'             => $html,
				'html_size'        => $html_size,
				'html_size_actual' => $actual,
				'html_truncated'   => ! empty( $response['truncated'] ),
				'is_large'         => $actual > 500 * 1024,
				'is_too_large'     => $actual > 1024 * 1024,
				'dom'              => null, // DOM not available.
				'xpath'            => null, // XPath not available.
				'headers'          => $response['headers'],
				'status_code'      => $response['status_code'],
				'original_ini'     => self::snapshot_original_ini(),
				'deadline'         => (int) $deadline,
				'parse_error'      => true,
				'parse_reason'     => $reason,
			)
		);
	}

	/**
	 * Get all discovered URLs (without starting a scan).
	 *
	 * @param array $settings Optional settings.
	 * @return array Array of URL data.
	 */
	public function get_urls( $settings = array() ) {
		return $this->discover_urls( $settings );
	}

	/**
	 * Issue type => action of an active fixer that claims it.
	 *
	 * Built once per request. A fixer whose is_active() throws counts as
	 * inactive.
	 *
	 * @return array<string,string>
	 */
	private function get_active_fix_map() {
		if ( null !== $this->active_fix_map ) {
			return $this->active_fix_map;
		}

		$this->active_fix_map = array();

		$fixer_manager = WTSA_Core::instance()->get_fixer_manager();

		if ( ! $fixer_manager ) {
			return $this->active_fix_map;
		}

		foreach ( $fixer_manager->get_all() as $fixer ) {
			try {
				if ( ! $fixer->is_active() ) {
					continue;
				}

				foreach ( (array) $fixer->get_related_issues() as $issue_type ) {
					// First registered active claimant wins, like the registry.
					if ( ! isset( $this->active_fix_map[ $issue_type ] ) ) {
						$this->active_fix_map[ $issue_type ] = $fixer->get_action();
					}
				}
			} catch ( Throwable $e ) {
				$this->log(
					'Fixer is_active() failed while marking issues',
					'warning',
					array( 'error' => $e->getMessage() )
				);
			}
		}

		return $this->active_fix_map;
	}

	/**
	 * Mark issues whose type a currently active fix claims.
	 *
	 * 3.3 semantics: this NEVER drops an issue. Until 3.2 every issue whose
	 * claiming fixer reported is_active() was removed before saving, whether
	 * or not the problem was still there - which is how about fifteen
	 * half-working or dead fixes stayed invisible (an "active" fix hid the
	 * very finding that proved it did not work). Now the checker decides:
	 * if it still detects the problem, the issue is saved, flagged
	 *
	 *     $issue['fix_active']            = true
	 *     $issue['details']['fix_active'] = true
	 *     $issue['details']['fix_action'] = '<fixer action slug>'
	 *
	 * and WTSA_Database::save_issues() stores the flag in the fix_active
	 * column, so the Issues screen can show it under "Fix active, still
	 * detected". An issue disappears only when the checker no longer finds it.
	 * The method keeps its historical name so callers and docs stay valid.
	 *
	 * @param array $issues Array of issues from checkers.
	 * @return array The same issues, flagged where a claiming fix is active.
	 */
	private function filter_fixed_issues( $issues ) {
		if ( empty( $issues ) ) {
			return $issues;
		}

		$map = $this->get_active_fix_map();

		if ( empty( $map ) ) {
			return $issues;
		}

		foreach ( $issues as &$issue ) {
			$issue_type = isset( $issue['issue_type'] ) ? $issue['issue_type'] : '';

			if ( ! isset( $map[ $issue_type ] ) ) {
				continue;
			}

			$details               = ( isset( $issue['details'] ) && is_array( $issue['details'] ) ) ? $issue['details'] : array();
			$details['fix_active'] = true;
			$details['fix_action'] = $map[ $issue_type ];

			$issue['details']    = $details;
			$issue['fix_active'] = true;
		}
		unset( $issue );

		return $issues;
	}

	/**
	 * Deduplicate issues array.
	 *
	 * Identity: URL + issue_type, plus details['dedupe_key'] when the issue
	 * sets one (several images with alt_is_filename on one page are several
	 * issues; the same image reported twice is one). The same rule applies
	 * in WTSA_Database::save_issues(), which also covers site-wide issues.
	 *
	 * @param array $issues Array of issues.
	 * @return array Deduplicated issues.
	 */
	private function deduplicate_issues( $issues ) {
		if ( empty( $issues ) ) {
			return $issues;
		}

		$seen   = array();
		$unique = array();

		foreach ( $issues as $issue ) {
			$url        = isset( $issue['url'] ) ? $issue['url'] : '';
			$issue_type = isset( $issue['issue_type'] ) ? $issue['issue_type'] : '';
			$dedupe_key = ( isset( $issue['details']['dedupe_key'] ) && is_scalar( $issue['details']['dedupe_key'] ) )
				? (string) $issue['details']['dedupe_key']
				: '';

			$key = md5( $url . '|' . $issue_type . '|' . $dedupe_key );

			// Skip if we've already seen this combination.
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$unique[]     = $issue;
		}

		return $unique;
	}

	// =========================================================================
	// TEMPLATE FACTS (collapse => true)
	// =========================================================================

	/**
	 * Detail keys that differ from page to page for the same template fact.
	 *
	 * Left out of the fingerprint so "the same element on every page" is
	 * recognised even though each issue carries its own URL, post ID or
	 * count. A definition can replace this rule with 'collapse_keys'.
	 *
	 * @return string[]
	 */
	private static function volatile_detail_keys() {
		return array(
			'url',
			'page_url',
			'final_url',
			'post_id',
			'post_title',
			'page_title',
			'dedupe_key',
			'fix_active',
			'fix_action',
			'site_wide',
			'collapsed',
			'pages',
			'sample_urls',
			'count',
			'total',
			'size',
			'bytes',
			'html_size',
			'word_count',
			'line',
			'position',
		);
	}

	/**
	 * Fingerprint of an issue's details for the collapse pass.
	 *
	 * md5 of the JSON of the details after (1) keeping only $keys when given,
	 * otherwise dropping volatile_detail_keys(), and (2) sorting recursively -
	 * associative arrays by key, lists by value - so order never matters.
	 * Deliberately simple: two issues collapse together exactly when their
	 * remaining details are identical.
	 *
	 * @param array      $details Issue details.
	 * @param array|null $keys    Optional 'collapse_keys' from the definition.
	 * @return string
	 */
	public static function details_fingerprint( $details, $keys = null ) {
		$details = is_array( $details ) ? $details : array();

		if ( is_array( $keys ) && ! empty( $keys ) ) {
			$details = array_intersect_key( $details, array_flip( $keys ) );
		} else {
			$details = array_diff_key( $details, array_flip( self::volatile_detail_keys() ) );
		}

		return md5( (string) wp_json_encode( self::sort_recursive( $details ) ) );
	}

	/**
	 * Sort an array recursively (see details_fingerprint()).
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function sort_recursive( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $key => $item ) {
			$value[ $key ] = self::sort_recursive( $item );
		}

		if ( array_values( $value ) === $value ) {
			usort(
				$value,
				function ( $a, $b ) {
					return strcmp( (string) wp_json_encode( $a ), (string) wp_json_encode( $b ) );
				}
			);
		} else {
			ksort( $value );
		}

		return $value;
	}

	/**
	 * Fold template facts into one site-wide issue each.
	 *
	 * For every active definition with 'collapse' => true: the scan's issues
	 * of that type are grouped by details_fingerprint(); a group found on at
	 * least COLLAPSE_RATIO of the pages that produced page data (and on at
	 * least COLLAPSE_MIN_PAGES pages) is replaced by ONE issue at home_url()
	 * with
	 *
	 *     details['pages']       number of pages it was found on
	 *     details['sample_urls'] the first COLLAPSE_SAMPLE_URLS of them
	 *     details['collapsed']   true
	 *     details['site_wide']   true (WTSA_Issue_Classifier rule 4)
	 *     details['dedupe_key']  'collapsed:<fingerprint>'
	 *
	 * Groups below the threshold stay per page. The new issue is inserted
	 * before the old rows are deleted, so a failed insert never loses them.
	 * Runs once per scan (settings['collapse_done']).
	 *
	 * @param int $scan_id      Scan ID.
	 * @param int $scanned_urls URLs processed.
	 * @return int Number of collapsed issues created.
	 */
	private function collapse_template_issues( $scan_id, $scanned_urls ) {
		$scan = $this->database->get_scan( $scan_id );

		if ( ! is_array( $scan ) ) {
			return 0;
		}

		$settings = ( isset( $scan['settings'] ) && is_array( $scan['settings'] ) ) ? $scan['settings'] : array();

		if ( ! empty( $settings['collapse_done'] ) ) {
			return 0;
		}

		$settings['collapse_done'] = true;
		$this->database->update_scan( $scan_id, array( 'settings' => $settings ) );

		// Pages that produced page data.
		$failures = $this->get_scan_failures( $scan_id );
		$pages    = max( 0, (int) $scanned_urls - (int) $failures['count'] );

		if ( $pages < self::COLLAPSE_MIN_PAGES ) {
			return 0;
		}

		$threshold = max( self::COLLAPSE_MIN_PAGES, (int) ceil( self::COLLAPSE_RATIO * $pages ) );

		// Collapsible types from the active checkers' definitions.
		$types = array();

		foreach ( WTSA_Core::instance()->get_active_checkers() as $slug => $checker ) {
			try {
				$definitions = $checker->get_issue_definitions();
			} catch ( Throwable $e ) {
				continue;
			}

			foreach ( (array) $definitions as $issue_type => $definition ) {
				if ( is_array( $definition ) && ! empty( $definition['collapse'] ) && ! isset( $types[ $issue_type ] ) ) {
					$types[ $issue_type ] = ( isset( $definition['collapse_keys'] ) && is_array( $definition['collapse_keys'] ) )
						? $definition['collapse_keys']
						: null;
				}
			}
		}

		$home    = home_url( '/' );
		$created = 0;

		foreach ( $types as $issue_type => $keys ) {
			$rows = $this->database->get_scan_issues_by_type( $scan_id, $issue_type );

			if ( count( $rows ) < $threshold ) {
				continue;
			}

			$groups = array();

			foreach ( $rows as $row ) {
				if ( ! empty( $row['details']['collapsed'] ) ) {
					continue;
				}

				$fingerprint = self::details_fingerprint( $row['details'], $keys );

				if ( ! isset( $groups[ $fingerprint ] ) ) {
					$groups[ $fingerprint ] = array(
						'row'  => $row,
						'ids'  => array(),
						'urls' => array(),
					);
				}

				$groups[ $fingerprint ]['ids'][]                  = (int) $row['id'];
				$groups[ $fingerprint ]['urls'][ $row['url_hash'] ] = $row['url'];
			}

			foreach ( $groups as $fingerprint => $group ) {
				$count = count( $group['urls'] );

				if ( $count < $threshold ) {
					continue;
				}

				$row     = $group['row'];
				$details = array_diff_key( $row['details'], array_flip( array( 'url', 'page_url', 'final_url', 'post_id', 'dedupe_key', 'site_wide' ) ) );

				$details['pages']       = $count;
				$details['sample_urls'] = array_slice( array_values( $group['urls'] ), 0, self::COLLAPSE_SAMPLE_URLS );
				$details['collapsed']   = true;
				$details['site_wide']   = true;
				$details['dedupe_key']  = 'collapsed:' . $fingerprint;

				$issue = array(
					'checker'     => $row['checker'],
					'issue_type'  => $issue_type,
					'url'         => $home,
					'severity'    => $row['severity'],
					'fix_type'    => $row['fix_type'],
					'title'       => $row['title'],
					'description' => $row['description'],
					'details'     => $details,
					'fix_active'  => ! empty( $row['fix_active'] ),
				);

				if ( (int) $this->database->save_issues( $scan_id, array( $issue ) ) > 0 ) {
					$this->database->delete_issues( $scan_id, $group['ids'] );
					++$created;
				}
			}
		}

		if ( $created > 0 ) {
			$this->log(
				'Collapsed template issues into site-wide issues',
				'info',
				array(
					'scan_id' => $scan_id,
					'created' => $created,
					'pages'   => $pages,
				)
			);
		}

		return $created;
	}
}
