<?php
/**
 * Redirects Checker.
 *
 * Checks for redirect issues like chains, loops, and incorrect status codes.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Redirects class.
 *
 * Checks redirect issues (site-wide).
 */
class WTSA_Checker_Redirects extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'redirects';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Redirects', 'technical-site-auditor' );
	}

	/**
	 * This checker runs once per scan.
	 *
	 * @return bool
	 */
	public function is_per_url() {
		return false;
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'redirect_loop'    => array(
				'title'       => __( 'Redirect loop detected', 'technical-site-auditor' ),
				'description' => __( 'URL redirects back to itself or creates a loop.', 'technical-site-auditor' ),
				'why_matters' => __( 'Redirect loops cause browsers to display "ERR_TOO_MANY_REDIRECTS" errors. The page becomes completely inaccessible. Users cannot reach the content and Google cannot crawl it.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check your redirect rules in: 1) .htaccess file 2) Redirect plugins (Redirection, Yoast) 3) wp-config.php (SITE_URL/HOME settings). The loop often happens when Rule A redirects to B, and Rule B redirects back to A.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'redirect_chain'   => array(
				'title'       => __( 'Redirect chain detected', 'technical-site-auditor' ),
				'description' => __( 'Multiple redirects before reaching final destination.', 'technical-site-auditor' ),
				'why_matters' => __( 'Each redirect in a chain adds 100-300ms latency. A chain of 3+ redirects noticeably slows page loads. Google also passes less PageRank through long chains, hurting SEO.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to update the redirect to point directly to the final destination. Or manually update your redirect rules to skip intermediate URLs and go straight to the final page.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'fix_redirect_chain',
			),
			'redirect_to_404'  => array(
				'title'       => __( 'Redirect to 404', 'technical-site-auditor' ),
				'description' => __( 'Redirect points to a page that returns 404.', 'technical-site-auditor' ),
				'why_matters' => __( 'This redirect leads to a dead end. Users following old links get redirected only to find a 404 error. The redirect gives false hope that content exists. It\'s a poor user experience.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Either: 1) Update the redirect to point to a valid destination page, or 2) Delete the redirect entirely (the original URL will 404 directly, which is cleaner), or 3) Restore the missing destination page.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'should_be_301'    => array(
				'title'       => __( 'Temporary redirect should be permanent', 'technical-site-auditor' ),
				'description' => __( 'Using 302 redirect where 301 would be more appropriate.', 'technical-site-auditor' ),
				'why_matters' => __( '302 (temporary) redirects tell search engines the move is not permanent, so they keep the old URL indexed. For permanent moves (like HTTP→HTTPS or old→new URL), use 301 to transfer SEO value properly.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Change the redirect status code from 302 to 301 in your redirect plugin or .htaccess file. Use 301 for permanent moves, 302 only for truly temporary redirects (like A/B testing).', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run redirect checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		// Get redirects from the redirect module or Redirection plugin if available.
		$redirects = $this->get_redirects();

		foreach ( $redirects as $redirect ) {
			$redirect_issues = $this->check_redirect( $redirect );
			$issues          = array_merge( $issues, $redirect_issues );
		}

		// Also check common redirect scenarios.
		$common_issues = $this->check_common_redirects();
		$issues        = array_merge( $issues, $common_issues );

		return $issues;
	}

	/**
	 * Get list of redirects from various sources.
	 *
	 * @return array List of redirects.
	 */
	private function get_redirects() {
		$redirects = array();

		// Check our own redirect module.
		if ( class_exists( 'WTSA_Module_Redirects' ) ) {
			$module_redirects = get_option( 'wtsa_redirects', array() );
			foreach ( $module_redirects as $redirect ) {
				$redirects[] = array(
					'source'      => $redirect['source'],
					'destination' => $redirect['destination'],
					'status'      => isset( $redirect['status'] ) ? $redirect['status'] : 301,
					'origin'      => 'WTSA',
				);
			}
		}

		// Check Redirection plugin.
		if ( class_exists( 'Red_Item' ) ) {
			global $wpdb;
			$table = $wpdb->prefix . 'redirection_items';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) === $table ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$items = $wpdb->get_results(
					"SELECT url, action_data, action_code FROM {$table} WHERE status = 'enabled'",
					ARRAY_A
				);

				foreach ( $items as $item ) {
					$redirects[] = array(
						'source'      => $item['url'],
						'destination' => $item['action_data'],
						'status'      => (int) $item['action_code'],
						'origin'      => 'Redirection',
					);
				}
			}
		}

		// Check Yoast SEO Premium redirects.
		$yoast_redirects = get_option( 'wpseo-premium-redirects-base', array() );
		foreach ( $yoast_redirects as $redirect ) {
			$redirects[] = array(
				'source'      => $redirect['origin'],
				'destination' => $redirect['url'],
				'status'      => (int) $redirect['type'],
				'origin'      => 'Yoast SEO',
			);
		}

		return $redirects;
	}

	/**
	 * Check a single redirect for issues.
	 *
	 * @param array $redirect Redirect data.
	 * @return array Issues found.
	 */
	private function check_redirect( $redirect ) {
		$issues = array();
		$source = $redirect['source'];
		$dest   = $redirect['destination'];
		$status = $redirect['status'];

		// Normalize URLs.
		if ( strpos( $dest, 'http' ) !== 0 && strpos( $dest, '/' ) === 0 ) {
			$dest = home_url( $dest );
		}

		// Check 1: Redirect loop (source === destination).
		$source_path = wp_parse_url( home_url( $source ), PHP_URL_PATH );
		$dest_path   = wp_parse_url( $dest, PHP_URL_PATH );

		if ( $source_path === $dest_path ) {
			$issues[] = $this->create_issue(
				'redirect_loop',
				home_url( $source ),
				array(
					'source'      => $source,
					'destination' => $dest,
					'origin'      => $redirect['origin'],
				)
			);
			return $issues; // No need to check further.
		}

		// Check 2: Redirect chain.
		$chain = $this->follow_redirects( $dest );

		if ( $chain['hops'] > 1 ) {
			$issues[] = $this->create_issue(
				'redirect_chain',
				home_url( $source ),
				array(
					'source'   => $source,
					'hops'     => $chain['hops'],
					'chain'    => $chain['chain'],
					'final'    => $chain['final'],
					'origin'   => $redirect['origin'],
				)
			);
		}

		// Check 3: Redirect to 404.
		if ( 404 === $chain['final_status'] ) {
			$issues[] = $this->create_issue(
				'redirect_to_404',
				home_url( $source ),
				array(
					'source'      => $source,
					'destination' => $chain['final'],
					'origin'      => $redirect['origin'],
				)
			);
		}

		// Check 4: Should be 301.
		if ( 302 === $status || 307 === $status ) {
			$issues[] = $this->create_issue(
				'should_be_301',
				home_url( $source ),
				array(
					'source'         => $source,
					'current_status' => $status,
					'origin'         => $redirect['origin'],
				)
			);
		}

		return $issues;
	}

	/**
	 * Follow redirects to find chain and final destination.
	 *
	 * @param string $url URL to follow.
	 * @return array Chain info.
	 */
	private function follow_redirects( $url ) {
		$chain        = array( $url );
		$hops         = 0;
		$max_hops     = 10;
		$final        = $url;
		$final_status = 0;

		while ( $hops < $max_hops ) {
			$response = wp_remote_head(
				$final,
				array(
					'timeout'     => 5,
					'redirection' => 0,
					'sslverify'   => false,
				)
			);

			if ( is_wp_error( $response ) ) {
				break;
			}

			$status = wp_remote_retrieve_response_code( $response );

			if ( $status >= 301 && $status <= 308 ) {
				$location = wp_remote_retrieve_header( $response, 'location' );

				if ( empty( $location ) ) {
					break;
				}

				// Make absolute URL.
				if ( strpos( $location, 'http' ) !== 0 ) {
					$location = home_url( $location );
				}

				// Check for loop.
				if ( in_array( $location, $chain, true ) ) {
					$final_status = 'loop';
					break;
				}

				$chain[] = $location;
				$final   = $location;
				++$hops;
			} else {
				$final_status = $status;
				break;
			}
		}

		return array(
			'hops'         => $hops,
			'chain'        => $chain,
			'final'        => $final,
			'final_status' => $final_status,
		);
	}

	/**
	 * Check common redirect scenarios.
	 *
	 * @return array Issues found.
	 */
	private function check_common_redirects() {
		$issues = array();

		// Check www vs non-www.
		$site_url = home_url();
		$has_www  = strpos( $site_url, '://www.' ) !== false;

		// Test the opposite.
		if ( $has_www ) {
			$test_url = str_replace( '://www.', '://', $site_url );
		} else {
			$parsed   = wp_parse_url( $site_url );
			$test_url = $parsed['scheme'] . '://www.' . $parsed['host'];
		}

		$response = wp_remote_head(
			$test_url,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'sslverify'   => false,
			)
		);

		if ( ! is_wp_error( $response ) ) {
			$status = wp_remote_retrieve_response_code( $response );

			// Should redirect to the canonical version.
			if ( 200 === $status ) {
				// Both versions work - potential duplicate content.
				// This is more of an SEO issue, handled by robots checker.
			}
		}

		// Check HTTP to HTTPS redirect.
		if ( is_ssl() ) {
			$http_url = str_replace( 'https://', 'http://', $site_url );

			$response = wp_remote_head(
				$http_url,
				array(
					'timeout'     => 5,
					'redirection' => 0,
					'sslverify'   => false,
				)
			);

			if ( ! is_wp_error( $response ) ) {
				$status   = wp_remote_retrieve_response_code( $response );
				$location = wp_remote_retrieve_header( $response, 'location' );

				// Check if using 302 instead of 301.
				if ( 302 === $status && strpos( $location, 'https://' ) === 0 ) {
					$issues[] = $this->create_issue(
						'should_be_301',
						$http_url,
						array(
							'source'         => 'HTTP to HTTPS redirect',
							'current_status' => 302,
							'note'           => 'HTTP to HTTPS should use 301 permanent redirect',
						)
					);
				}
			}
		}

		return $issues;
	}
}
