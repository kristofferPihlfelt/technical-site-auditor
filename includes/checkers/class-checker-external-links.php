<?php
/**
 * External Links Checker.
 *
 * Checks for broken external links, missing noopener, and nofollow issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_External_Links class.
 *
 * Checks external link issues with caching for performance.
 */
class WTSA_Checker_External_Links extends WTSA_Checker_Base {

	/**
	 * Runtime cache for link checks.
	 *
	 * @var array
	 */
	private static $link_cache = array();

	/**
	 * Max number of external links to check per page.
	 * Reduced from 25 to 10 for performance (each link = HTTP request).
	 *
	 * @var int
	 */
	const MAX_LINKS_PER_PAGE = 10;

	/**
	 * Cache duration in seconds (24 hours).
	 *
	 * @var int
	 */
	const CACHE_DURATION = 86400;

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'external_links';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'External Links', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'external_link_404'     => array(
				'title'       => __( 'Broken external link', 'technical-site-auditor' ),
				'description' => __( 'External link returns 404 or other error status.', 'technical-site-auditor' ),
				'why_matters' => __( 'Broken external links frustrate users who expect to reach useful resources. Google sees linking to dead pages as poor quality. It also reflects badly on your credibility and research.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit the post/page and either: 1) Update the link to a working URL (use archive.org if the original is gone), 2) Remove the link entirely, or 3) Find an alternative resource to link to.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'external_link_timeout' => array(
				'title'       => __( 'External link timeout', 'technical-site-auditor' ),
				'description' => __( 'External link took too long to respond.', 'technical-site-auditor' ),
				'why_matters' => __( 'Slow external sites may be down, overloaded, or blocking requests. While this might be temporary, persistent timeouts suggest the link may be unreliable for your visitors.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check if the site is actually down (visit it manually). If it\'s frequently slow or unreliable, consider linking to an alternative source or removing the link.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'external_no_noopener'  => array(
				'title'       => __( 'External link missing rel="noopener"', 'technical-site-auditor' ),
				'description' => __( 'External links with target="_blank" should have rel="noopener" for security.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without noopener, the linked page can access your page\'s window object via window.opener. Malicious sites can use this to redirect your page to a phishing site. This is a known security vulnerability.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add rel="noopener" to all target="_blank" links. Or manually add rel="noopener noreferrer" to external links in your content.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_noopener',
			),
			'nofollow_internal'     => array(
				'title'       => __( 'Internal link has nofollow', 'technical-site-auditor' ),
				'description' => __( 'Internal links should not have rel="nofollow" as it wastes link equity.', 'technical-site-auditor' ),
				'why_matters' => __( 'nofollow tells Google not to pass PageRank through the link. On internal links, this wastes your own SEO value. You\'re essentially telling Google to ignore parts of your own site.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Remove rel="nofollow" from internal links. This is often added by plugins or themes by mistake. Check your link settings in page builders, or edit the HTML directly to remove the nofollow attribute.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run external link checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues   = array();
		$xpath    = $context['xpath'];
		$url      = $context['url'];
		$site_url = home_url();

		// Get all links.
		$links = $xpath->query( '//a[@href]' );

		$external_links      = array();
		$noopener_issues     = array();
		$nofollow_issues     = array();
		$timeout             = $this->threshold( 'external_link_timeout', 2 );

		foreach ( $links as $link ) {
			$href   = $link->getAttribute( 'href' );
			$rel    = strtolower( $link->getAttribute( 'rel' ) );
			$target = $link->getAttribute( 'target' );

			// Skip empty, anchors, javascript, mailto, tel.
			if ( empty( $href ) ||
				strpos( $href, '#' ) === 0 ||
				strpos( $href, 'javascript:' ) === 0 ||
				strpos( $href, 'mailto:' ) === 0 ||
				strpos( $href, 'tel:' ) === 0 ) {
				continue;
			}

			// Skip naked email addresses (handled by links checker).
			if ( preg_match( '/^[^@\s\/]+@[^@\s\/]+\.[^@\s\/]+$/', $href ) ) {
				continue;
			}

			// Normalize URL.
			$normalized = $this->normalize_url( $href, $url );

			// Determine if internal or external.
			$is_external = ! $this->is_internal_url( $normalized ) && preg_match( '#^https?://#i', $normalized );

			if ( $is_external ) {
				// Check 1: noopener for target="_blank".
				if ( '_blank' === $target && strpos( $rel, 'noopener' ) === false ) {
					if ( count( $noopener_issues ) < 10 ) {
						$noopener_issues[] = $this->truncate_url( $href );
					}
				}

				// Collect unique external links for status check.
				$external_links[ $normalized ] = true;
			} else {
				// Check 2: Internal link with nofollow.
				if ( strpos( $rel, 'nofollow' ) !== false ) {
					if ( count( $nofollow_issues ) < 10 ) {
						$nofollow_issues[] = array(
							'href' => $this->truncate_url( $href ),
							'rel'  => $rel,
						);
					}
				}
			}
		}

		// Create noopener issues.
		if ( ! empty( $noopener_issues ) ) {
			$issues[] = $this->create_issue(
				'external_no_noopener',
				$url,
				array(
					'count' => count( $noopener_issues ),
					'links' => $noopener_issues,
				)
			);
		}

		// Create nofollow issues.
		if ( ! empty( $nofollow_issues ) ) {
			$issues[] = $this->create_issue(
				'nofollow_internal',
				$url,
				array(
					'count' => count( $nofollow_issues ),
					'links' => $nofollow_issues,
				)
			);
		}

		// Check external link status (with cache and limit).
		$links_to_check = array_slice( array_keys( $external_links ), 0, self::MAX_LINKS_PER_PAGE );
		$broken_links   = array();
		$timeout_links  = array();

		foreach ( $links_to_check as $external_url ) {
			$status = $this->check_external_link( $external_url, $timeout );

			if ( 'error' === $status ) {
				$broken_links[] = array(
					'href'   => $this->truncate_url( $external_url ),
					'status' => 'Connection error',
				);
			} elseif ( 'timeout' === $status ) {
				$timeout_links[] = array(
					'href'    => $this->truncate_url( $external_url ),
					'timeout' => $timeout,
				);
			} elseif ( is_numeric( $status ) && $status >= 400 ) {
				$broken_links[] = array(
					'href'   => $this->truncate_url( $external_url ),
					'status' => (int) $status,
				);
			}
		}

		// Create broken link issues.
		if ( ! empty( $broken_links ) ) {
			$issues[] = $this->create_issue(
				'external_link_404',
				$url,
				array(
					'count' => count( $broken_links ),
					'links' => $broken_links,
				)
			);
		}

		// Create timeout issues.
		if ( ! empty( $timeout_links ) ) {
			$issues[] = $this->create_issue(
				'external_link_timeout',
				$url,
				array(
					'count' => count( $timeout_links ),
					'links' => $timeout_links,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check external link status with HEAD request.
	 *
	 * Uses two levels of caching:
	 * 1. Runtime cache (self::$link_cache) - fast access within same request
	 * 2. Persistent cache (transients) - saves results between scans (24h)
	 *
	 * @param string $url     URL to check.
	 * @param int    $timeout Timeout in seconds.
	 * @return string|int Status code or 'error'/'timeout'.
	 */
	private function check_external_link( $url, $timeout ) {
		// Level 1: Runtime cache.
		if ( isset( self::$link_cache[ $url ] ) ) {
			return self::$link_cache[ $url ];
		}

		// Level 2: Persistent cache (transient).
		$cache_key = 'wtsa_extlink_' . md5( $url );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			self::$link_cache[ $url ] = $cached;
			return $cached;
		}

		// No cache - make HEAD request.
		$response = wp_remote_head(
			$url,
			array(
				'timeout'     => $timeout,
				'redirection' => 3,
				'sslverify'   => false,
				'user-agent'  => 'Mozilla/5.0 (compatible; WTSA Link Checker/1.0)',
			)
		);

		if ( is_wp_error( $response ) ) {
			$error = $response->get_error_message();

			if ( strpos( $error, 'timed out' ) !== false || strpos( $error, 'timeout' ) !== false ) {
				$result = 'timeout';
			} else {
				$result = 'error';
			}
		} else {
			$result = wp_remote_retrieve_response_code( $response );
		}

		// Save in both cache levels.
		self::$link_cache[ $url ] = $result;

		// Persistent cache: longer for 200/301, shorter for errors.
		$cache_duration = ( 200 === $result || 301 === $result )
			? self::CACHE_DURATION  // 24 hours for OK.
			: 3600;                 // 1 hour for errors.

		set_transient( $cache_key, $result, $cache_duration );

		return $result;
	}

	/**
	 * Truncate URL for display.
	 *
	 * @param string $url URL to truncate.
	 * @return string Truncated URL.
	 */
	private function truncate_url( $url ) {
		if ( strlen( $url ) > 70 ) {
			return substr( $url, 0, 35 ) . '...' . substr( $url, -30 );
		}
		return $url;
	}

	/**
	 * Clear cache.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		self::$link_cache = array();
	}
}
