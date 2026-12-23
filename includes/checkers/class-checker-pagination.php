<?php
/**
 * Pagination Checker.
 *
 * Checks the canonical URL of paginated archive pages (page 2 and later).
 *
 * rel="next"/rel="prev" is deliberately not checked: Google has not used
 * it since 2019 and it has no accessibility function.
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
			'pagination_self_canonical' => array(
				'title'       => __( 'Paginated page has an unexpected canonical URL', 'technical-site-auditor' ),
				'description' => __( 'Page 2 (or later) of an archive declares a canonical URL that is neither the page itself nor page 1 of the archive, so search engines are told to index some other page instead of this one.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Each page of a paginated archive should name itself as canonical (…/page/2/ → …/page/2/); that is what WordPress, Yoast SEO, Rank Math and All in One SEO do by default. 1) Open the canonical shown in the details and find who sets it: check the SEO plugin\'s settings for the archive type (category, tag, blog, shop) and any per-term "canonical URL" field (Posts → Categories → edit the category → SEO settings). 2) Clear a custom canonical on the term or archive. 3) If a theme or snippet filters the canonical (search the child theme for "canonical"), remove it. 4) Clear caches and check the page source of /page/2/ again.', 'technical-site-auditor' ),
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
		$xpath  = isset( $context['xpath'] ) ? $context['xpath'] : null;
		$url    = isset( $context['url'] ) ? $context['url'] : '';

		if ( ! $xpath instanceof DOMXPath || '' === $url ) {
			return $issues;
		}

		// The scanner discovers page 2 of the blog and main archives as
		// type 'paged'; /page/N/ URLs found any other way count too.
		$via_query_param = false;
		$is_paginated    = ( isset( $context['type'] ) && 'paged' === $context['type'] ) || $this->is_paginated_url( $url, $via_query_param );

		// ?page=/?paged= on a singular post is not archive pagination
		// (plugins and <!--nextpage--> reuse these parameters).
		if ( $is_paginated && $via_query_param && ! empty( $context['is_singular'] ) ) {
			return $issues;
		}

		if ( ! $is_paginated ) {
			return $issues;
		}

		// A query-parameter match is only trusted when the page really shows
		// archive pagination (carousels and post navigation do not count).
		if ( $via_query_param && ! $this->has_archive_pagination( $xpath ) ) {
			return $issues;
		}

		$canonical = $xpath->query( '//head/link[@rel="canonical"]/@href' );

		if ( ! $canonical || 0 === $canonical->length ) {
			return $issues; // Missing canonicals are reported by the meta checker.
		}

		$canonical_url = trim( $canonical->item( 0 )->nodeValue );
		$canonical_abs = $this->normalize_url( $canonical_url, $url );
		$base_url      = $this->get_base_url( $url );

		$normalized_url       = $this->normalize_for_compare( $url );
		$normalized_canonical = $this->normalize_for_compare( $canonical_abs );
		$normalized_base      = $this->normalize_for_compare( $base_url );

		if ( $normalized_canonical === $normalized_url || $normalized_canonical === $normalized_base ) {
			return $issues;
		}

		$details = array(
			'canonical' => $canonical_url,
			'expected'  => $url,
			'page_one'  => $base_url,
		);

		if ( $via_query_param ) {
			$details['note'] = __( 'Pagination was detected via a ?page=/?paged= query parameter.', 'technical-site-auditor' );
		}

		$issues[] = $this->create_issue( 'pagination_self_canonical', $url, $details );

		return $issues;
	}

	/**
	 * Normalize a URL for comparison: scheme, www, case of the host,
	 * fragment and trailing slash are ignored.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function normalize_for_compare( $url ) {
		$url = trim( (string) $url );
		$url = preg_replace( '/#.*$/', '', $url );
		$url = preg_replace( '#^(?:https?:)?//#i', '', $url );
		$url = preg_replace( '#^www\.#i', '', $url );

		$slash = strpos( $url, '/' );
		if ( false !== $slash ) {
			$url = strtolower( substr( $url, 0, $slash ) ) . substr( $url, $slash );
		} else {
			$url = strtolower( $url );
		}

		return untrailingslashit( $url );
	}

	/**
	 * Whether the page shows archive pagination.
	 *
	 * Carousels, sliders, post-to-post navigation (previous/next post) and
	 * comment pagination are not archive pagination and are ignored.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @return bool
	 */
	private function has_archive_pagination( $xpath ) {
		$excluded = 'not(ancestor::*[contains(@class, "carousel") or contains(@class, "slider") or contains(@class, "swiper") or contains(@class, "slick") or contains(@class, "splide") or contains(@class, "flickity") or contains(@class, "post-navigation") or contains(@class, "nav-links") and contains(@class, "post-") or contains(@class, "comment-navigation") or contains(@class, "comments-pagination") or contains(@class, "wp-block-post-navigation-link")])';

		$links = $xpath->query(
			'(//a[contains(concat(" ", normalize-space(@class), " "), " page-numbers ")] | ' .
			'//nav[contains(@class, "pagination") or contains(@class, "navigation pagination")]//a | ' .
			'//*[contains(@class, "wp-block-query-pagination")]//a | ' .
			'//*[contains(@class, "woocommerce-pagination")]//a | ' .
			'//a[contains(@class, "next") and contains(@class, "page-numbers")])[' . $excluded . ']'
		);

		return $links && $links->length > 0;
	}

	/**
	 * Check if URL is a paginated page (page 2+).
	 *
	 * @param string $url             URL to check.
	 * @param bool   $via_query_param Set to true when pagination was detected
	 *                                via a ?page=/?paged= query parameter,
	 *                                which plugins may reuse for other things.
	 * @return bool True if paginated.
	 */
	private function is_paginated_url( $url, &$via_query_param = false ) {
		$via_query_param = false;

		// Check /page/N/ pattern.
		if ( preg_match( '/\/page\/(\d+)\/?(?:[?#]|$)/', $url, $matches ) ) {
			return (int) $matches[1] > 1;
		}

		// Check ?page=N or ?paged=N pattern (N must be > 1).
		$parsed = wp_parse_url( $url );

		if ( ! empty( $parsed['query'] ) ) {
			parse_str( $parsed['query'], $query );

			if ( ( isset( $query['page'] ) && (int) $query['page'] > 1 ) || ( isset( $query['paged'] ) && (int) $query['paged'] > 1 ) ) {
				$via_query_param = true;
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
		return rtrim( $base, '?&' );
	}
}
