<?php
/**
 * Scanner class.
 *
 * Handles URL discovery and batch processing for scans.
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
	 * Constructor.
	 *
	 * @param WTSA_Database $database Database instance.
	 */
	public function __construct( $database ) {
		$this->database = $database;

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
				'settings'   => array_merge( $settings, array( 'urls' => $urls ) ),
			)
		);

		return $scan_id;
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
	 * @return array Progress data.
	 */
	public function process_batch( $scan_id ) {
		// Register shutdown handler to catch fatal errors.
		$current_url_ref = null;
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

		$scan = $this->database->get_scan( $scan_id );

		if ( ! $scan ) {
			return array(
				'status'  => 'failed',
				'message' => __( 'Scan not found.', 'technical-site-auditor' ),
			);
		}

		if ( 'running' !== $scan['status'] ) {
			// Get actual issue count from database to ensure accuracy.
			$issue_counts = $this->database->get_issue_counts( $scan_id );
			$scanned      = (int) $scan['scanned_urls'];
			$total        = (int) $scan['total_urls'];

			return array(
				'status'       => $scan['status'],
				'scanned_urls' => $scanned,
				'total_urls'   => $total,
				'issues_found' => (int) $issue_counts['total'],
				'progress'     => 'completed' === $scan['status'] ? 100 : ( $total > 0 ? round( ( $scanned / $total ) * 100 ) : 0 ),
			);
		}

		$settings = $scan['settings'];
		$urls     = isset( $settings['urls'] ) ? $settings['urls'] : array();

		if ( empty( $urls ) ) {
			// No URLs, complete scan.
			$this->database->update_scan(
				$scan_id,
				array(
					'status'       => 'completed',
					'completed_at' => wtsa_current_time(),
				)
			);

			return array(
				'status'       => 'completed',
				'scanned_urls' => 0,
				'total_urls'   => 0,
				'issues_found' => 0,
				'progress'     => 100,
			);
		}

		// Use batch size from settings (user can adjust based on their server).
		$batch_size = isset( $settings['batch_size'] ) ? (int) $settings['batch_size'] : 5;
		$batch_size = max( 1, min( 20, $batch_size ) ); // Sanity limits: 1-20.

		// Calculate and set PHP time limit based on user settings.
		// Formula: (batch_size × request_timeout) + 30 seconds buffer for processing.
		$request_timeout = wtsa_get_option( 'request_timeout', 10 );
		$request_timeout = max( 5, min( 30, (int) $request_timeout ) );
		$time_limit      = ( $batch_size * $request_timeout ) + 30;
		@set_time_limit( $time_limit ); // phpcs:ignore

		// Try to increase memory limit if needed.
		$memory_limit = (int) ini_get( 'memory_limit' );
		if ( $memory_limit > 0 && $memory_limit < 256 ) {
			@ini_set( 'memory_limit', '256M' ); // phpcs:ignore
		}

		$scanned_urls = (int) $scan['scanned_urls'];
		$total_urls   = (int) $scan['total_urls'];

		// Get batch of URLs to process.
		$batch = array_slice( $urls, $scanned_urls, $batch_size );

		if ( empty( $batch ) ) {
			// All URLs processed.
			$this->database->update_scan(
				$scan_id,
				array(
					'status'       => 'completed',
					'completed_at' => wtsa_current_time(),
				)
			);

			// Get actual issue count from database.
			$issue_counts = $this->database->get_issue_counts( $scan_id );

			return array(
				'status'       => 'completed',
				'scanned_urls' => $scanned_urls,
				'total_urls'   => $total_urls,
				'issues_found' => (int) $issue_counts['total'],
				'progress'     => 100,
			);
		}

		// Get active checkers.
		$checkers = WTSA_Core::instance()->get_active_checkers();

		// Separate per-URL and site-wide checkers.
		$per_url_checkers   = array();
		$site_wide_checkers = array();

		foreach ( $checkers as $slug => $checker ) {
			if ( method_exists( $checker, 'is_per_url' ) && ! $checker->is_per_url() ) {
				$site_wide_checkers[ $slug ] = $checker;
			} else {
				$per_url_checkers[ $slug ] = $checker;
			}
		}

		// Run site-wide checkers only on first batch.
		$all_issues = array();

		if ( 0 === $scanned_urls ) {
			foreach ( $site_wide_checkers as $checker ) {
				$context = $this->create_site_context();
				$issues  = $checker->check( $context );

				if ( ! empty( $issues ) ) {
					$all_issues = array_merge( $all_issues, $issues );
				}
			}
		}

		// Get list of failed URLs to skip (URLs that crashed previous attempts).
		$failed_urls = get_transient( 'wtsa_failed_urls_' . $scan_id );
		$failed_urls = is_array( $failed_urls ) ? $failed_urls : array();

		// Track URLs to mark as permanently failed (batched update).
		$new_permanently_failed = array();

		// Process each URL in the batch.
		foreach ( $batch as $url_data ) {
			$url = is_array( $url_data ) ? $url_data['url'] : $url_data;
			$current_url_ref = $url; // For shutdown handler.

			// Skip URLs that have failed twice (try, retry once, then skip).
			$fail_count = isset( $failed_urls[ $url ] ) ? (int) $failed_urls[ $url ] : 0;
			if ( $fail_count >= 2 ) {
				// Queue for permanent failed list (batched save later).
				$new_permanently_failed[ $url ] = $url;
				++$scanned_urls;
				continue;
			}

			// Mark URL as being processed BEFORE we start (so crash = counted as attempt).
			// This is the critical transient write - if PHP crashes, this URL gets +1 fail count.
			$failed_urls[ $url ] = $fail_count + 1;
			set_transient( 'wtsa_failed_urls_' . $scan_id, $failed_urls, 3600 );

			// Save "problem URL" for display in case of crash.
			set_transient( 'wtsa_problem_url_' . $scan_id, $url, 3600 );

			// Fetch URL content.
			$response = $this->fetch_url( $url );

			if ( is_wp_error( $response ) ) {
				// URL failed but not fatally - remove from fail tracking.
				unset( $failed_urls[ $url ] );
				++$scanned_urls;
				continue;
			}

			// Skip rate limiting and error pages.
			$status_code = isset( $response['status_code'] ) ? (int) $response['status_code'] : 200;
			if ( $status_code >= 400 ) {
				// URL returned error - remove from fail tracking.
				unset( $failed_urls[ $url ] );
				++$scanned_urls;
				continue;
			}

			// Create context for checkers.
			$context = $this->create_context( $url, $url_data, $response );

			// Run per-URL checkers.
			foreach ( $per_url_checkers as $checker ) {
				try {
					// For oversized pages, only run checkers that can handle missing xpath.
					// The 'assets' checker reports page size issues and handles missing xpath.
					if ( ! empty( $context['parse_error'] ) && 'assets' !== $checker->get_slug() ) {
						continue;
					}

					$issues = $checker->check( $context );
					if ( ! empty( $issues ) ) {
						$all_issues = array_merge( $all_issues, $issues );
					}
				} catch ( Exception $e ) {
					// Skip failed checker, continue with others.
					continue;
				}
			}

			// URL processed successfully - remove from failed list (in memory).
			unset( $failed_urls[ $url ] );
			++$scanned_urls;
		}

		// Batch save: Update failed URLs transient once at end of batch.
		set_transient( 'wtsa_failed_urls_' . $scan_id, $failed_urls, 3600 );

		// Batch save: Update permanently failed URLs.
		if ( ! empty( $new_permanently_failed ) ) {
			$permanently_failed = get_option( 'wtsa_failed_urls_' . $scan_id, array() );
			$permanently_failed = array_merge( $permanently_failed, $new_permanently_failed );
			update_option( 'wtsa_failed_urls_' . $scan_id, $permanently_failed, false );
		}

		// Batch save: Update scan progress once at end of batch.
		$this->database->update_scan( $scan_id, array( 'scanned_urls' => $scanned_urls ) );

		// Filter out issues where an active fix is already applied.
		if ( ! empty( $all_issues ) ) {
			$all_issues = $this->filter_fixed_issues( $all_issues );
		}

		// Deduplicate issues before saving (same URL + same issue_type = duplicate).
		if ( ! empty( $all_issues ) ) {
			$all_issues = $this->deduplicate_issues( $all_issues );
		}

		// Save issues.
		$issues_inserted = 0;
		if ( ! empty( $all_issues ) ) {
			$issues_inserted = $this->database->save_issues( $scan_id, $all_issues );
		}

		// Update scan progress.
		$new_issues_found = (int) $scan['issues_found'] + $issues_inserted;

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
			$status = 'completed';
			$this->database->update_scan(
				$scan_id,
				array(
					'status'       => 'completed',
					'completed_at' => wtsa_current_time(),
				)
			);

			// Get actual issue count from database to ensure accuracy.
			$issue_counts     = $this->database->get_issue_counts( $scan_id );
			$new_issues_found = (int) $issue_counts['total'];

			// Clean up temporary transient.
			delete_transient( 'wtsa_failed_urls_' . $scan_id );
			delete_transient( 'wtsa_problem_url_' . $scan_id );
		}

		// Get permanently failed URLs to return to frontend.
		$permanently_failed = get_option( 'wtsa_failed_urls_' . $scan_id, array() );

		// Get current problem URL (for display in case of crash).
		$problem_url = get_transient( 'wtsa_problem_url_' . $scan_id );

		return array(
			'status'       => $status,
			'scanned_urls' => $scanned_urls,
			'total_urls'   => $total_urls,
			'issues_found' => $new_issues_found,
			'progress'     => $total_urls > 0 ? round( ( $scanned_urls / $total_urls ) * 100 ) : 0,
			'failed_urls'  => array_values( $permanently_failed ),
			'failed_count' => count( $permanently_failed ),
			'problem_url'  => $problem_url ? $problem_url : '',
		);
	}

	/**
	 * Get scan progress.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array Progress data.
	 */
	public function get_progress( $scan_id ) {
		$scan = $this->database->get_scan( $scan_id );

		if ( ! $scan ) {
			return array(
				'status'  => 'failed',
				'message' => __( 'Scan not found.', 'technical-site-auditor' ),
			);
		}

		$total   = (int) $scan['total_urls'];
		$scanned = (int) $scan['scanned_urls'];

		return array(
			'status'       => $scan['status'],
			'scanned_urls' => $scanned,
			'total_urls'   => $total,
			'issues_found' => (int) $scan['issues_found'],
			'progress'     => $total > 0 ? round( ( $scanned / $total ) * 100 ) : 0,
		);
	}

	/**
	 * Cancel a running scan.
	 *
	 * @param int $scan_id Scan ID.
	 * @return bool True on success, false on failure.
	 */
	public function cancel( $scan_id ) {
		$scan = $this->database->get_scan( $scan_id );

		if ( ! $scan || 'running' !== $scan['status'] ) {
			return false;
		}

		return $this->database->update_scan(
			$scan_id,
			array(
				'status'       => 'cancelled',
				'completed_at' => wtsa_current_time(),
			)
		);
	}

	/**
	 * Discover URLs to scan.
	 *
	 * @param array $settings Scan settings.
	 * @return array Array of URL data.
	 */
	public function discover_urls( $settings = array() ) {
		$urls = array();

		$post_types = isset( $settings['post_types'] )
			? $settings['post_types']
			: wtsa_get_option( 'scan_post_types', array( 'post', 'page' ) );

		// Get published posts with full objects for faster permalink generation.
		$args = array(
			'post_type'              => $post_types,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'no_found_rows'          => true,  // Skip counting total rows.
			'update_post_meta_cache' => false, // Don't fetch post meta.
			'update_post_term_cache' => false, // Don't fetch terms.
		);

		$posts = get_posts( $args );

		foreach ( $posts as $post ) {
			$urls[] = array(
				'url'       => get_permalink( $post ), // Pass object, not ID - faster.
				'post_id'   => $post->ID,
				'post_type' => $post->post_type,
				'type'      => 'singular',
			);
		}

		// Free memory.
		unset( $posts );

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
	 * Fetch a URL's content.
	 *
	 * @param string $url URL to fetch.
	 * @return array|WP_Error Response data or error.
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

		$body = wp_remote_retrieve_body( $response );

		// Limit body size to prevent memory issues (max 2MB).
		if ( strlen( $body ) > 2 * 1024 * 1024 ) {
			$body = substr( $body, 0, 2 * 1024 * 1024 );
		}

		return array(
			'status_code' => wp_remote_retrieve_response_code( $response ),
			'headers'     => wp_remote_retrieve_headers( $response )->getAll(),
			'body'        => $body,
		);
	}

	/**
	 * Create context object for per-URL checkers.
	 *
	 * @param string $url      URL.
	 * @param array  $url_data URL metadata.
	 * @param array  $response HTTP response data.
	 * @return array Context object.
	 */
	private function create_context( $url, $url_data, $response ) {
		$html      = $response['body'];
		$html_size = strlen( $html );

		// Track page size category for reporting.
		// < 500 KB = normal, 500KB-1MB = large (warning), > 1MB = too large (critical).
		$is_large     = $html_size > 500 * 1024;  // > 500 KB.
		$is_too_large = $html_size > 1024 * 1024; // > 1 MB.

		// Safety check: if HTML is empty, return minimal context.
		if ( empty( trim( $html ) ) ) {
			return $this->create_minimal_context( $url, $url_data, $response, 'Empty HTML', $html_size );
		}

		// For extremely large pages (> 3 MB), skip DOM parsing - it will likely crash.
		if ( $html_size > 3 * 1024 * 1024 ) {
			return $this->create_minimal_context( $url, $url_data, $response, 'Page extremely large', $html_size );
		}

		// Try DOM parsing even for large pages (up to 3 MB).
		// This gives the server a chance to handle it.
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );

		// Set a reasonable entity limit to prevent memory issues.
		$old_entity_loader = null;
		if ( function_exists( 'libxml_disable_entity_loader' ) && PHP_VERSION_ID < 80000 ) {
			$old_entity_loader = libxml_disable_entity_loader( true );
		}

		$load_success = @$dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT );

		// Restore entity loader.
		if ( null !== $old_entity_loader && function_exists( 'libxml_disable_entity_loader' ) && PHP_VERSION_ID < 80000 ) {
			libxml_disable_entity_loader( $old_entity_loader );
		}

		if ( ! $load_success ) {
			libxml_clear_errors();
			return $this->create_minimal_context( $url, $url_data, $response, 'DOM parse failed', $html_size );
		}

		libxml_clear_errors();

		// Create XPath.
		$xpath = new DOMXPath( $dom );

		// Determine context type.
		$post_id   = isset( $url_data['post_id'] ) ? $url_data['post_id'] : null;
		$term_id   = isset( $url_data['term_id'] ) ? $url_data['term_id'] : null;
		$post_type = isset( $url_data['post_type'] ) ? $url_data['post_type'] : null;
		$type      = isset( $url_data['type'] ) ? $url_data['type'] : 'unknown';

		$is_front    = 'home' === $type || ( $post_id && (int) get_option( 'page_on_front' ) === $post_id );
		$is_archive  = 'archive' === $type;
		$is_singular = 'singular' === $type;

		return array(
			'url'          => $url,
			'html'         => $html,
			'html_size'    => $html_size,
			'is_large'     => $is_large,
			'is_too_large' => $is_too_large,
			'dom'          => $dom,
			'xpath'        => $xpath,
			'headers'      => $response['headers'],
			'status_code'  => $response['status_code'],
			'post_id'      => $post_id,
			'post_type'    => $post_type,
			'term_id'      => $term_id,
			'is_front'     => $is_front,
			'is_archive'   => $is_archive,
			'is_singular'  => $is_singular,
			'type'         => $type,
		);
	}

	/**
	 * Create context object for site-wide checkers.
	 *
	 * @return array Context object.
	 */
	private function create_site_context() {
		return array(
			'type'     => 'site-wide',
			'site_url' => home_url( '/' ),
		);
	}

	/**
	 * Create minimal context when DOM parsing fails or page is too large.
	 *
	 * This allows the scan to continue even if a page can't be fully parsed.
	 * Checkers should handle missing dom/xpath gracefully.
	 *
	 * @param string $url       URL.
	 * @param array  $url_data  URL metadata.
	 * @param array  $response  HTTP response data.
	 * @param string $reason    Reason for minimal context.
	 * @param int    $html_size Size of HTML in bytes.
	 * @return array Minimal context object.
	 */
	private function create_minimal_context( $url, $url_data, $response, $reason = '', $html_size = 0 ) {
		$post_id   = isset( $url_data['post_id'] ) ? $url_data['post_id'] : null;
		$term_id   = isset( $url_data['term_id'] ) ? $url_data['term_id'] : null;
		$post_type = isset( $url_data['post_type'] ) ? $url_data['post_type'] : null;
		$type      = isset( $url_data['type'] ) ? $url_data['type'] : 'unknown';

		$is_front    = 'home' === $type || ( $post_id && (int) get_option( 'page_on_front' ) === $post_id );
		$is_archive  = 'archive' === $type;
		$is_singular = 'singular' === $type;

		// Calculate size if not provided.
		if ( $html_size <= 0 ) {
			$html_size = strlen( $response['body'] );
		}

		// Size flags.
		$is_large     = $html_size > 500 * 1024;  // > 500 KB.
		$is_too_large = $html_size > 1024 * 1024; // > 1 MB.

		// Don't store the full HTML for very large pages (memory).
		$html = $response['body'];
		if ( $html_size > 1024 * 1024 ) {
			$html = ''; // Don't store > 1 MB HTML in context.
		}

		return array(
			'url'           => $url,
			'html'          => $html,
			'html_size'     => $html_size,
			'is_large'      => $is_large,
			'is_too_large'  => $is_too_large,
			'dom'           => null, // DOM not available.
			'xpath'         => null, // XPath not available.
			'headers'       => $response['headers'],
			'status_code'   => $response['status_code'],
			'post_id'       => $post_id,
			'post_type'     => $post_type,
			'term_id'       => $term_id,
			'is_front'      => $is_front,
			'is_archive'    => $is_archive,
			'is_singular'   => $is_singular,
			'type'          => $type,
			'parse_error'   => true,
			'parse_reason'  => $reason,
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
	 * Filter out issues where an active fix is already applied.
	 *
	 * This prevents issues from reappearing after a fix has been applied.
	 *
	 * @param array $issues Array of issues from checkers.
	 * @return array Filtered issues.
	 */
	private function filter_fixed_issues( $issues ) {
		if ( empty( $issues ) ) {
			return $issues;
		}

		// Get fixer manager.
		$fixer_manager = WTSA_Core::instance()->get_fixer_manager();
		if ( ! $fixer_manager ) {
			return $issues;
		}

		// Build a map of issue types to their active fixers.
		$active_fix_types = array();
		$all_fixers       = $fixer_manager->get_all();

		foreach ( $all_fixers as $fixer ) {
			// Only check fixers that are currently active.
			if ( $fixer->is_active() ) {
				$related_issues = $fixer->get_related_issues();
				foreach ( $related_issues as $issue_type ) {
					$active_fix_types[ $issue_type ] = true;
				}
			}
		}

		// If no active fixes, return all issues.
		if ( empty( $active_fix_types ) ) {
			return $issues;
		}

		// Filter out issues that have an active fix.
		return array_filter(
			$issues,
			function ( $issue ) use ( $active_fix_types ) {
				$issue_type = isset( $issue['issue_type'] ) ? $issue['issue_type'] : '';
				// Keep the issue if there's no active fix for this type.
				return ! isset( $active_fix_types[ $issue_type ] );
			}
		);
	}

	/**
	 * Deduplicate issues array.
	 *
	 * Removes duplicate issues based on URL + issue_type combination.
	 * This prevents the same issue from being reported multiple times
	 * for the same page (e.g., if a checker runs multiple times).
	 *
	 * @param array $issues Array of issues.
	 * @return array Deduplicated issues.
	 */
	private function deduplicate_issues( $issues ) {
		if ( empty( $issues ) ) {
			return $issues;
		}

		$seen       = array();
		$unique     = array();

		foreach ( $issues as $issue ) {
			$url        = isset( $issue['url'] ) ? $issue['url'] : '';
			$issue_type = isset( $issue['issue_type'] ) ? $issue['issue_type'] : '';

			// Create a unique key for this URL + issue_type combination.
			$key = md5( $url . '|' . $issue_type );

			// Skip if we've already seen this combination.
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$unique[]     = $issue;
		}

		return $unique;
	}
}
