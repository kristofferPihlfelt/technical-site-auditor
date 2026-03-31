<?php
/**
 * Breadcrumbs Checker.
 *
 * Checks if breadcrumbs are present on pages.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Breadcrumbs class.
 *
 * Checks breadcrumb implementation (per-URL).
 */
class WTSA_Checker_Breadcrumbs extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'breadcrumbs';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Breadcrumbs', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'breadcrumbs_missing'      => array(
				'title'       => __( 'Breadcrumbs missing', 'technical-site-auditor' ),
				'description' => __( 'Page does not have breadcrumb navigation.', 'technical-site-auditor' ),
				'why_matters' => __( 'Breadcrumbs help users understand site structure and navigate back to parent pages. Google shows breadcrumbs in search results, improving click-through rates. They also create internal links that spread PageRank throughout your site hierarchy.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Enable breadcrumbs in your SEO plugin (Yoast, Rank Math, AIOSEO all have breadcrumb features). Or add the Breadcrumb NavXT plugin. For WooCommerce, breadcrumbs are built-in - check theme settings. Add to template: yoast_breadcrumb() or rank_math_the_breadcrumbs().', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'breadcrumbs_no_schema'    => array(
				'title'       => __( 'Breadcrumbs missing schema markup', 'technical-site-auditor' ),
				'description' => __( 'Breadcrumbs exist but lack structured data.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without BreadcrumbList schema, Google cannot display your breadcrumbs in search results. Schema markup enables the clickable breadcrumb trail that appears below page titles in SERPs, increasing visibility and click-through rates.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Use SEO plugin breadcrumbs (Yoast, Rank Math) - they include schema automatically. If using custom breadcrumbs, add BreadcrumbList JSON-LD markup. Test with Google Rich Results Test. Simple fix: replace custom breadcrumbs with plugin version that includes schema.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'breadcrumbs_home_missing' => array(
				'title'       => __( 'Breadcrumbs missing home link', 'technical-site-auditor' ),
				'description' => __( 'Breadcrumb trail should start with a link to the homepage.', 'technical-site-auditor' ),
				'why_matters' => __( 'Breadcrumb trails should always start with "Home" linking to your homepage. This provides consistent navigation and establishes clear hierarchy. Missing home links break the navigation path and can confuse both users and search engines about site structure.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check your breadcrumb plugin settings - there should be a "Show Home" or "Include Homepage" option. In Yoast: SEO → Search Appearance → Breadcrumbs. In Rank Math: General Settings → Breadcrumbs. Enable the homepage link option.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run breadcrumbs checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = $context['xpath'];
		$url    = $context['url'];

		// Skip homepage - breadcrumbs not typically needed there.
		if ( $this->is_homepage( $url ) ) {
			return $issues;
		}

		// Look for common breadcrumb patterns.
		$breadcrumbs = $this->find_breadcrumbs( $xpath );

		// Check 1: No breadcrumbs found.
		if ( ! $breadcrumbs['found'] ) {
			$issues[] = $this->create_issue(
				'breadcrumbs_missing',
				$url,
				array(
					'page_type' => $this->get_page_type( $url ),
				)
			);
			return $issues; // No point checking further.
		}

		// Check 2: Breadcrumbs without schema markup.
		if ( ! $breadcrumbs['has_schema'] ) {
			$issues[] = $this->create_issue(
				'breadcrumbs_no_schema',
				$url,
				array(
					'selector' => $breadcrumbs['selector'],
				)
			);
		}

		// Check 3: Breadcrumbs missing home link.
		if ( ! $breadcrumbs['has_home'] ) {
			$issues[] = $this->create_issue(
				'breadcrumbs_home_missing',
				$url
			);
		}

		return $issues;
	}

	/**
	 * Find breadcrumbs in the page.
	 *
	 * @param DOMXPath $xpath XPath object.
	 * @return array Breadcrumb info.
	 */
	private function find_breadcrumbs( $xpath ) {
		$result = array(
			'found'      => false,
			'has_schema' => false,
			'has_home'   => false,
			'selector'   => '',
		);

		// Check for schema.org BreadcrumbList.
		$schema_breadcrumbs = $xpath->query(
			'//*[@itemtype="https://schema.org/BreadcrumbList"] | ' .
			'//*[@itemtype="http://schema.org/BreadcrumbList"] | ' .
			'//script[@type="application/ld+json"]'
		);

		foreach ( $schema_breadcrumbs as $node ) {
			if ( $node->nodeName === 'script' ) {
				$json = $node->textContent;
				if ( strpos( $json, 'BreadcrumbList' ) !== false ) {
					$result['found']      = true;
					$result['has_schema'] = true;
					$result['selector']   = 'JSON-LD';

					// Check for home in JSON-LD schema.
					$home_url = home_url();
					if ( strpos( $json, $home_url ) !== false || strpos( $json, '"Home"' ) !== false || strpos( $json, '"Hem"' ) !== false ) {
						$result['has_home'] = true;
					}
					break;
				}
			} else {
				$result['found']      = true;
				$result['has_schema'] = true;
				$result['selector']   = 'Microdata';

				// Check for home link in microdata.
				$home_links = $xpath->query( './/*[@itemprop="item"][@href="' . home_url() . '"] | .//*[@itemprop="item"][@href="/"]', $node );
				$result['has_home'] = $home_links->length > 0;
				break;
			}
		}

		// Check for common breadcrumb classes/elements if not found via schema.
		if ( ! $result['found'] ) {
			$common_selectors = array(
				'//*[contains(@class, "breadcrumb")]',
				'//*[contains(@class, "breadcrumbs")]',
				'//*[contains(@id, "breadcrumb")]',
				'//nav[@aria-label="Breadcrumb"]',
				'//nav[@aria-label="breadcrumb"]',
				'//*[contains(@class, "woocommerce-breadcrumb")]',
				'//*[contains(@class, "rank-math-breadcrumb")]',
				'//*[contains(@class, "yoast-breadcrumb")]',
				'//*[contains(@class, "aioseo-breadcrumbs")]',
			);

			foreach ( $common_selectors as $selector ) {
				$nodes = $xpath->query( $selector );
				if ( $nodes->length > 0 ) {
					$breadcrumb_node = $nodes->item( 0 );

					// Verify this is an ACTUAL breadcrumb by checking for multiple links.
					// Real breadcrumbs have at least 2 links (Home + current page context).
					$links = $xpath->query( './/a', $breadcrumb_node );
					if ( $links->length >= 2 ) {
						$result['found']    = true;
						$result['selector'] = $selector;

						// Check for home link.
						$home_url     = home_url();
						$has_home     = false;

						foreach ( $links as $link ) {
							$href = $link->getAttribute( 'href' );
							if ( $href === '/' || $href === $home_url || rtrim( $href, '/' ) === rtrim( $home_url, '/' ) ) {
								$has_home = true;
								break;
							}
						}

						$result['has_home'] = $has_home;
						break;
					} elseif ( $links->length === 1 ) {
						// Single link might be a breadcrumb area with only current page.
						// Check if text contains common breadcrumb separators.
						$text = $breadcrumb_node->textContent;
						if ( strpos( $text, '»' ) !== false || strpos( $text, '>' ) !== false || strpos( $text, '/' ) !== false ) {
							$result['found']    = true;
							$result['selector'] = $selector;
							$result['has_home'] = false;
							break;
						}
					}
					// If no links or just one link without separators, it's not a real breadcrumb.
				}
			}
		}

		return $result;
	}

	/**
	 * Check if URL is homepage.
	 *
	 * @param string $url URL to check.
	 * @return bool
	 */
	private function is_homepage( $url ) {
		$home = trailingslashit( home_url() );
		$url  = trailingslashit( $url );

		return $url === $home;
	}

	/**
	 * Get page type for context.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function get_page_type( $url ) {
		// Try to determine page type from URL structure.
		$path = wp_parse_url( $url, PHP_URL_PATH );

		if ( empty( $path ) || $path === '/' ) {
			return 'homepage';
		}

		if ( preg_match( '#/category/|/tag/#', $path ) ) {
			return 'archive';
		}

		if ( preg_match( '#/product/|/shop/#', $path ) ) {
			return 'product';
		}

		if ( preg_match( '#/\d{4}/\d{2}/#', $path ) ) {
			return 'post';
		}

		return 'page';
	}
}
