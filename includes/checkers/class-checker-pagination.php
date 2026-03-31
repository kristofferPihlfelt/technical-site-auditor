<?php
/**
 * Pagination Checker.
 *
 * Checks for rel="next/prev" and canonical issues on paginated pages.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Pagination class.
 *
 * Checks pagination SEO issues.
 */
class WTSA_Checker_Pagination extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'pagination';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Pagination SEO', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'pagination_no_rel'         => array(
				'title'       => __( 'Paginated page missing rel="next/prev"', 'technical-site-auditor' ),
				'description' => __( 'Paginated pages should indicate relationship with rel="next" and rel="prev" links.', 'technical-site-auditor' ),
				'why_matters' => __( 'While Google says they no longer use rel="next/prev" for indexing, other search engines (Bing, Yandex) still do. These tags help consolidate ranking signals across paginated content and prevent page 2/3/etc from appearing in search results instead of page 1.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add link tags in the <head> section: <link rel="prev" href="...page/1/"> and <link rel="next" href="...page/3/">. Most SEO plugins (Yoast, Rank Math) add these automatically. Check your SEO plugin settings or add them manually in your theme\'s header.php.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'pagination_self_canonical' => array(
				'title'       => __( 'Paginated page has unusual canonical', 'technical-site-auditor' ),
				'description' => __( 'Paginated pages should have self-referencing canonical or point to page 1.', 'technical-site-auditor' ),
				'why_matters' => __( 'Each paginated page shows unique content, so canonical should either be self-referencing (pointing to itself) or point to page 1 for consolidation. Pointing to a random page confuses search engines about which version should rank.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Review your canonical URL settings in your SEO plugin. For blog archives, either set self-referencing canonicals (each page points to itself) or all pages point to page 1. Be consistent. Most SEO plugins handle this correctly by default.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run pagination checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = $context['xpath'];
		$url    = $context['url'];

		// Determine if this is a paginated page.
		$is_paginated = $this->is_paginated_url( $url );

		// If not explicitly paginated in URL, check for pagination links.
		if ( ! $is_paginated ) {
			$pagination_links = $xpath->query(
				'//a[contains(@class, "page-numbers")] | ' .
				'//a[contains(@class, "pagination")] | ' .
				'//nav[contains(@class, "pagination")]//a | ' .
				'//div[contains(@class, "pagination")]//a'
			);

			// If no pagination found, skip this checker.
			if ( 0 === $pagination_links->length ) {
				return $issues;
			}
		}

		// Check rel="next" and rel="prev".
		$rel_next = $xpath->query( '//head/link[@rel="next"]' );
		$rel_prev = $xpath->query( '//head/link[@rel="prev"]' );

		// Check 1: Missing rel="prev" on paginated pages (page 2+).
		if ( $is_paginated && 0 === $rel_prev->length ) {
			$issues[] = $this->create_issue(
				'pagination_no_rel',
				$url,
				array(
					'missing' => 'rel="prev"',
				)
			);
		}

		// Check 2: Missing rel="next" when there's a "next" link.
		$next_links = $xpath->query(
			'//a[contains(@class, "next")] | ' .
			'//a[@rel="next"] | ' .
			'//a[contains(text(), "Next")] | ' .
			'//a[contains(text(), "Nästa")]'
		);

		if ( $next_links->length > 0 && 0 === $rel_next->length ) {
			$issues[] = $this->create_issue(
				'pagination_no_rel',
				$url,
				array(
					'missing' => 'rel="next"',
				)
			);
		}

		// Check 3: Canonical on paginated pages.
		$canonical = $xpath->query( '//head/link[@rel="canonical"]/@href' );

		if ( $is_paginated && $canonical->length > 0 ) {
			$canonical_url = trim( $canonical->item( 0 )->nodeValue );

			// Calculate base URL (page 1).
			$base_url = $this->get_base_url( $url );

			// Canonical should be either self-referencing or pointing to base.
			$normalized_url       = untrailingslashit( strtolower( $url ) );
			$normalized_canonical = untrailingslashit( strtolower( $canonical_url ) );
			$normalized_base      = untrailingslashit( strtolower( $base_url ) );

			// If canonical doesn't match current URL or base URL, flag it.
			if ( $normalized_canonical !== $normalized_url && $normalized_canonical !== $normalized_base ) {
				$issues[] = $this->create_issue(
					'pagination_self_canonical',
					$url,
					array(
						'canonical' => $canonical_url,
						'expected'  => array( $url, $base_url ),
					)
				);
			}
		}

		return $issues;
	}

	/**
	 * Check if URL is a paginated page (page 2+).
	 *
	 * @param string $url URL to check.
	 * @return bool True if paginated.
	 */
	private function is_paginated_url( $url ) {
		// Check /page/N/ pattern.
		if ( preg_match( '/\/page\/(\d+)\/?/', $url, $matches ) ) {
			return (int) $matches[1] > 1;
		}

		// Check ?page=N or ?paged=N pattern.
		$parsed = wp_parse_url( $url );

		if ( ! empty( $parsed['query'] ) ) {
			parse_str( $parsed['query'], $query );

			if ( isset( $query['page'] ) && (int) $query['page'] > 1 ) {
				return true;
			}
			if ( isset( $query['paged'] ) && (int) $query['paged'] > 1 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get base URL (page 1) from paginated URL.
	 *
	 * @param string $url Paginated URL.
	 * @return string Base URL.
	 */
	private function get_base_url( $url ) {
		// Remove /page/N/ pattern.
		$base = preg_replace( '/\/page\/\d+\/?/', '/', $url );

		// Remove ?page=N or ?paged=N parameters.
		$base = preg_replace( '/([?&])paged?=\d+(&|$)/', '$1', $base );

		// Clean up trailing ? or &.
		$base = rtrim( $base, '?&' );

		return $base;
	}
}
