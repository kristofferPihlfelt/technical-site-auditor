<?php
/**
 * Links Checker.
 *
 * Checks for broken internal links, redirect links, and anchor text issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Links class.
 *
 * Checks internal link issues.
 */
class WTSA_Checker_Links extends WTSA_Checker_Base {

	/**
	 * Cache of checked URLs.
	 *
	 * @var array
	 */
	private static $url_cache = array();

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'links';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Internal Links', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'broken_internal_link' => array(
				'title'       => __( 'Broken internal link', 'technical-site-auditor' ),
				'description' => __( 'Internal link points to a page that returns 404.', 'technical-site-auditor' ),
				'why_matters' => __( 'Broken links frustrate users who hit dead ends, increasing bounce rate. Google sees broken links as poor site quality, which can hurt rankings. They also waste crawl budget on non-existent pages.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit the page and update or remove the broken link. If the target page was deleted, either restore it, redirect it to a relevant page, or remove the link entirely. Check if the URL has a typo.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'link_via_redirect'    => array(
				'title'       => __( 'Link via redirect', 'technical-site-auditor' ),
				'description' => __( 'Internal link points to a URL that redirects.', 'technical-site-auditor' ),
				'why_matters' => __( 'Redirect chains add latency (100-300ms per redirect) and waste crawl budget. Google may eventually stop following long redirect chains. Direct links are always faster and more reliable.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to update links to point directly to the final destination URL. Or manually edit the content and change old URLs to current ones. This speeds up navigation for users too.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'update_redirect_link',
			),
			'click_here_anchor'    => array(
				'title'       => __( 'Generic anchor text', 'technical-site-auditor' ),
				'description' => __( 'Link uses generic anchor text like "click here" which is bad for SEO and accessibility.', 'technical-site-auditor' ),
				'why_matters' => __( 'Google uses anchor text to understand what the linked page is about. "Click here" tells Google nothing. Screen reader users navigating by links hear a list of meaningless "click here" phrases.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Replace generic text with descriptive anchors. Instead of "Click here to see our pricing", use "View our pricing plans". The anchor text should describe the destination page\'s content.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'empty_anchor'         => array(
				'title'       => __( 'Empty anchor text', 'technical-site-auditor' ),
				'description' => __( 'Link has no visible text or accessible name.', 'technical-site-auditor' ),
				'why_matters' => __( 'Links without text are invisible to screen reader users and provide no SEO value. Users cannot understand where the link goes. This is an accessibility violation (WCAG 2.4.4).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add text content to the link. If the link contains an image, add alt text to the image. For icon links, add aria-label or visually hidden text. Every link needs an accessible name.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'orphan_page'          => array(
				'title'       => __( 'Orphan page', 'technical-site-auditor' ),
				'description' => __( 'Page has no internal links pointing to it.', 'technical-site-auditor' ),
				'why_matters' => __( 'Orphan pages are hard for Google to discover and may not get crawled regularly. Without internal links, the page receives no PageRank from other pages, hurting its ranking potential.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add internal links to this page from related content. Link from blog posts, category pages, or add to navigation menus. Consider creating a pillar/hub page that links to related orphan pages.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'email_missing_mailto' => array(
				'title'       => __( 'Email link missing mailto:', 'technical-site-auditor' ),
				'description' => __( 'Email address is linked without the mailto: protocol.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without mailto:, clicking the link navigates to a non-existent page instead of opening the email client. Users cannot easily contact you, and search engines see it as a broken link.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit the link and change the href from "email@example.com" to "mailto:email@example.com". In most editors, select the link and update the URL field.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run link checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = $context['xpath'];
		$url    = $context['url'];

		$site_url = home_url();

		// Get all links.
		$links = $xpath->query( '//a[@href]' );

		// Generic anchor text patterns.
		$generic_patterns = array(
			'click here',
			'here',
			'read more',
			'more',
			'learn more',
			'continue',
			'this',
			'this link',
			'link',
			'click',
			'more info',
			'more information',
			'details',
			'läs mer',
			'mer',
			'klicka här',
			'här',
		);

		$broken_links       = array();
		$redirect_links     = array();
		$generic_anchors    = array();
		$empty_anchors      = 0;
		$naked_email_links  = array();

		foreach ( $links as $link ) {
			$href = $link->getAttribute( 'href' );

			// Skip empty, anchors, javascript, mailto, tel.
			if ( empty( $href ) ||
				strpos( $href, '#' ) === 0 ||
				strpos( $href, 'javascript:' ) === 0 ||
				strpos( $href, 'mailto:' ) === 0 ||
				strpos( $href, 'tel:' ) === 0 ) {
				continue;
			}

			// Check for email addresses without mailto: prefix.
			if ( preg_match( '/^[^@\s\/]+@[^@\s\/]+\.[^@\s\/]+$/', $href ) ) {
				if ( count( $naked_email_links ) < 10 ) {
					$naked_email_links[] = $href;
				}
				continue; // Don't process as regular link.
			}

			// Normalize URL.
			$normalized = $this->normalize_url( $href, $url );

			// Only check internal links.
			if ( ! $this->is_internal_url( $normalized ) ) {
				continue;
			}

			// Check 1: Link status (broken/redirect).
			$status = $this->check_internal_link( $normalized );

			if ( 404 === $status || 410 === $status ) {
				if ( count( $broken_links ) < 10 ) {
					$broken_links[] = array(
						'href'   => $href,
						'status' => $status,
					);
				}
			} elseif ( $status >= 301 && $status <= 308 ) {
				if ( count( $redirect_links ) < 10 ) {
					$redirect_links[] = $href;
				}
			}

			// Check 2: Anchor text quality.
			$anchor_text = $this->get_link_accessible_text( $link );

			if ( empty( $anchor_text ) ) {
				++$empty_anchors;
			} else {
				$clean_text = strtolower( trim( $anchor_text ) );

				foreach ( $generic_patterns as $pattern ) {
					if ( $clean_text === $pattern ) {
						if ( count( $generic_anchors ) < 10 ) {
							$generic_anchors[] = array(
								'href'   => $href,
								'anchor' => $anchor_text,
							);
						}
						break;
					}
				}
			}
		}

		// Create issues.
		if ( ! empty( $broken_links ) ) {
			$issues[] = $this->create_issue(
				'broken_internal_link',
				$url,
				array(
					'count' => count( $broken_links ),
					'links' => $broken_links,
				)
			);
		}

		if ( ! empty( $redirect_links ) ) {
			$issues[] = $this->create_issue(
				'link_via_redirect',
				$url,
				array(
					'count' => count( $redirect_links ),
					'links' => $redirect_links,
				)
			);
		}

		if ( ! empty( $generic_anchors ) ) {
			$issues[] = $this->create_issue(
				'click_here_anchor',
				$url,
				array(
					'count'   => count( $generic_anchors ),
					'anchors' => $generic_anchors,
				)
			);
		}

		if ( $empty_anchors > 0 ) {
			$issues[] = $this->create_issue(
				'empty_anchor',
				$url,
				array(
					'count' => $empty_anchors,
				)
			);
		}

		if ( ! empty( $naked_email_links ) ) {
			$issues[] = $this->create_issue(
				'email_missing_mailto',
				$url,
				array(
					'count'  => count( $naked_email_links ),
					'emails' => $naked_email_links,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check internal link status.
	 *
	 * @param string $url URL to check.
	 * @return int HTTP status code.
	 */
	private function check_internal_link( $url ) {
		// Check cache.
		if ( isset( self::$url_cache[ $url ] ) ) {
			return self::$url_cache[ $url ];
		}

		// Try to resolve URL to post.
		$post_id = url_to_postid( $url );

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post && 'publish' === $post->post_status ) {
				self::$url_cache[ $url ] = 200;
				return 200;
			} elseif ( $post && 'trash' === $post->post_status ) {
				self::$url_cache[ $url ] = 410;
				return 410;
			}
		}

		// For URLs that don't resolve to posts (archives, etc.), make HEAD request.
		$response = wp_remote_head(
			$url,
			array(
				'timeout'     => 2, // Reduced from 5s for performance.
				'redirection' => 0,
				'sslverify'   => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			self::$url_cache[ $url ] = 0;
			return 0;
		}

		$status = wp_remote_retrieve_response_code( $response );

		self::$url_cache[ $url ] = $status;

		return $status;
	}

	/**
	 * Get accessible text for a link.
	 *
	 * @param DOMElement $link Link element.
	 * @return string Accessible text.
	 */
	private function get_link_accessible_text( $link ) {
		// Check for text content.
		$text = trim( $link->textContent );

		if ( ! empty( $text ) ) {
			return $text;
		}

		// Check for aria-label.
		$aria_label = $link->getAttribute( 'aria-label' );
		if ( ! empty( $aria_label ) ) {
			return $aria_label;
		}

		// Check for title.
		$title = $link->getAttribute( 'title' );
		if ( ! empty( $title ) ) {
			return $title;
		}

		// Check for image with alt.
		$imgs = $link->getElementsByTagName( 'img' );
		if ( $imgs->length > 0 ) {
			$alt = $imgs->item( 0 )->getAttribute( 'alt' );
			if ( ! empty( $alt ) ) {
				return $alt;
			}
		}

		// Check for aria-labelledby.
		$aria_labelledby = $link->getAttribute( 'aria-labelledby' );
		if ( ! empty( $aria_labelledby ) ) {
			return '[aria-labelledby]';
		}

		return '';
	}

	/**
	 * Clear URL cache.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		self::$url_cache = array();
	}
}
