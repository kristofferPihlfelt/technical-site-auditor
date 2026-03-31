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
			'batch_size' => wtsa_get_option( 'batch_size', 50 ),
			'checkers'   => array_keys( WTSA_Core::instance()->get_active_checkers() ),
		);

		$settings = wp_parse_args( $settings, $defaults );

		// Create scan record.
		$scan_id = $this->database->create_scan( $settings );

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
	 * Process a batch of URLs.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array Progress data.
	 */
	public function process_batch( $scan_id ) {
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

		$batch_size   = isset( $settings['batch_size'] ) ? (int) $settings['batch_size'] : 50;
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

		// Process each URL in the batch.
		foreach ( $batch as $url_data ) {
			$url = is_array( $url_data ) ? $url_data['url'] : $url_data;

			// Fetch URL content.
			$response = $this->fetch_url( $url );

			if ( is_wp_error( $response ) ) {
				// Log error but continue.
				++$scanned_urls;
				continue;
			}

			// Create context for checkers.
			$context = $this->create_context( $url, $url_data, $response );

			// Run per-URL checkers.
			foreach ( $per_url_checkers as $checker ) {
				$issues = $checker->check( $context );

				if ( ! empty( $issues ) ) {
					$all_issues = array_merge( $all_issues, $issues );
				}
			}

			++$scanned_urls;
		}

		// Filter out issues where an active fix is already applied.
		if ( ! empty( $all_issues ) ) {
			$all_issues = $this->filter_fixed_issues( $all_issues );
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
		}

		return array(
			'status'       => $status,
			'scanned_urls' => $scanned_urls,
			'total_urls'   => $total_urls,
			'issues_found' => $new_issues_found,
			'progress'     => $total_urls > 0 ? round( ( $scanned_urls / $total_urls ) * 100 ) : 0,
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

		// Get published posts.
		$args = array(
			'post_type'      => $post_types,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		);

		$post_ids = get_posts( $args );

		foreach ( $post_ids as $post_id ) {
			$urls[] = array(
				'url'       => get_permalink( $post_id ),
				'post_id'   => $post_id,
				'post_type' => get_post_type( $post_id ),
				'type'      => 'singular',
			);
		}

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
				$terms = get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => true,
						'fields'     => 'ids',
					)
				);

				if ( ! is_wp_error( $terms ) ) {
					foreach ( $terms as $term_id ) {
						$term_link = get_term_link( (int) $term_id, $taxonomy );
						if ( ! is_wp_error( $term_link ) ) {
							$urls[] = array(
								'url'      => $term_link,
								'term_id'  => $term_id,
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
		$timeout    = wtsa_get_option( 'request_timeout', 30 );
		$user_agent = wtsa_get_option( 'user_agent', 'WTSA Bot/' . WTSA_VERSION );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => $timeout,
				'user-agent' => $user_agent,
				'sslverify'  => false, // Allow self-signed certs.
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return array(
			'status_code' => wp_remote_retrieve_response_code( $response ),
			'headers'     => wp_remote_retrieve_headers( $response )->getAll(),
			'body'        => wp_remote_retrieve_body( $response ),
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
		$html = $response['body'];

		// Create DOMDocument.
		$dom = new DOMDocument();

		// Suppress warnings for malformed HTML.
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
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
			'url'         => $url,
			'html'        => $html,
			'dom'         => $dom,
			'xpath'       => $xpath,
			'headers'     => $response['headers'],
			'status_code' => $response['status_code'],
			'post_id'     => $post_id,
			'post_type'   => $post_type,
			'term_id'     => $term_id,
			'is_front'    => $is_front,
			'is_archive'  => $is_archive,
			'is_singular' => $is_singular,
			'type'        => $type,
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
}
