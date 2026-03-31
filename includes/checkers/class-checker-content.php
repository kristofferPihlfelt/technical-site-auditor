<?php
/**
 * Content Checker.
 *
 * Checks for H1, headings structure, content length, and link density.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Content class.
 *
 * Checks content structure issues.
 */
class WTSA_Checker_Content extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'content';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Content Structure', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'missing_h1'          => array(
				'title'       => __( 'Missing H1 heading', 'technical-site-auditor' ),
				'description' => __( 'Every page should have exactly one H1 heading for SEO.', 'technical-site-auditor' ),
				'why_matters' => __( 'The H1 is the most important heading for SEO. Google uses it to understand your page topic. Without it, search engines struggle to rank your content and users cannot scan the page properly.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add a single H1 heading at the top of your content that clearly describes the page topic. In WordPress, the post/page title is often used as H1 by your theme. Check your theme settings or manually add an H1 in the content editor.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'multiple_h1'         => array(
				'title'       => __( 'Multiple H1 headings', 'technical-site-auditor' ),
				'description' => __( 'Page has more than one H1 heading. Best practice is to have exactly one.', 'technical-site-auditor' ),
				'why_matters' => __( 'Multiple H1 tags confuse search engines about which heading represents the main topic. This dilutes your SEO focus and can hurt rankings for your primary keyword.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Keep only one H1 (usually your post title). Change other H1s to H2s. Common causes: theme shows logo in H1, page builders add extra H1s, or widget titles use H1. Check your theme\'s header settings and use H2-H6 for subheadings.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'empty_h1'            => array(
				'title'       => __( 'Empty H1 heading', 'technical-site-auditor' ),
				'description' => __( 'H1 heading has no text content.', 'technical-site-auditor' ),
				'why_matters' => __( 'An empty H1 provides zero SEO value and signals poor content quality to Google. It also creates a confusing experience for screen reader users.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Either remove the empty H1 tag from your content/theme, or add meaningful text describing the page topic. If your theme generates an empty H1, contact the theme developer or edit the template file.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'image_only_h1'       => array(
				'title'       => __( 'H1 contains only image', 'technical-site-auditor' ),
				'description' => __( 'H1 heading contains only an image. Text content is preferred for SEO.', 'technical-site-auditor' ),
				'why_matters' => __( 'Search engines primarily read text, not images. An image-only H1 (like a logo) gives Google no useful information about your page content, wasting your most valuable heading.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add actual text to your H1 heading. If you need an image in the H1, also include descriptive text (visible or visually hidden using CSS class "screen-reader-text"). Alternatively, move the logo out of the H1 and use a text-based H1 for your page title.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'heading_skip'        => array(
				'title'       => __( 'Heading level skipped', 'technical-site-auditor' ),
				'description' => __( 'Heading hierarchy should not skip levels (e.g., H1 to H3 without H2).', 'technical-site-auditor' ),
				'why_matters' => __( 'Screen readers use heading levels to navigate. Skipping from H1 to H3 confuses assistive technology users. It also signals to Google that your content structure is disorganized.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Review your content structure. Headings should flow H1 → H2 → H3 without skipping. Either add the missing intermediate level or change the skipped heading to the correct level. Use your theme/page builder\'s heading settings to adjust.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'dev',
			),
			'duplicate_headings'  => array(
				'title'       => __( 'Duplicate headings', 'technical-site-auditor' ),
				'description' => __( 'Multiple headings have identical text content.', 'technical-site-auditor' ),
				'why_matters' => __( 'Identical headings suggest repetitive content, which can hurt SEO. They also make it harder for screen reader users to navigate, as all sections sound the same.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Make each heading unique and descriptive. Instead of multiple "Features" headings, use "Product Features", "Service Features", etc. Each heading should clearly describe its section\'s specific content.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'thin_content'        => array(
				'title'       => __( 'Thin content', 'technical-site-auditor' ),
				'description' => __( 'Page has very little text content, which may affect SEO negatively.', 'technical-site-auditor' ),
				'why_matters' => __( 'Google considers thin content (under 300 words) as low-quality. These pages rarely rank well because they don\'t provide enough value to readers. They may even be filtered out of search results entirely.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Expand the content to at least 300+ words. Add more detail, examples, FAQs, or related information. If the page doesn\'t warrant more content (like a contact page), consider adding it to robots.txt or merging it with related pages.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'long_paragraphs'     => array(
				'title'       => __( 'Very long paragraphs', 'technical-site-auditor' ),
				'description' => __( 'Some paragraphs are very long. Consider breaking them up for readability.', 'technical-site-auditor' ),
				'why_matters' => __( 'Long paragraphs (300+ words) are hard to read, especially on mobile. Users scan content, and walls of text cause them to leave. This increases bounce rate, which negatively affects SEO.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Break long paragraphs into shorter chunks of 2-4 sentences each. Use subheadings to separate topics. Add bullet points or numbered lists where appropriate. Aim for paragraphs under 100 words.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'high_link_density'   => array(
				'title'       => __( 'High link density', 'technical-site-auditor' ),
				'description' => __( 'Page has an unusually high number of links.', 'technical-site-auditor' ),
				'why_matters' => __( 'Pages with 100+ links look spammy to Google. Search engines divide link equity among all links, so too many links dilute SEO value. It also overwhelms users and signals low-quality content.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Reduce the number of links by removing redundant navigation, consolidating footer links, or using nofollow on less important links. Aim for under 100 links per page. Consider if each link truly adds value for users.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run content checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = $context['xpath'];
		$url    = $context['url'];

		// Skip non-singular pages for some checks.
		$is_singular = ! empty( $context['is_singular'] ) || ! empty( $context['post_id'] );

		// Get all H1 headings.
		$h1s = $xpath->query( '//h1' );

		// Check 1: Missing H1.
		if ( 0 === $h1s->length ) {
			$issues[] = $this->create_issue( 'missing_h1', $url );
		}

		// Check 2: Multiple H1.
		if ( $h1s->length > 1 ) {
			$h1_texts = array();
			foreach ( $h1s as $h1 ) {
				$h1_texts[] = trim( $h1->textContent );
			}
			$issues[] = $this->create_issue(
				'multiple_h1',
				$url,
				array(
					'count'    => $h1s->length,
					'h1_texts' => $h1_texts,
				)
			);
		}

		// Check 3: Empty H1 or Image-only H1.
		if ( $h1s->length > 0 ) {
			foreach ( $h1s as $h1 ) {
				$text = trim( $h1->textContent );
				$imgs = $h1->getElementsByTagName( 'img' );

				if ( empty( $text ) && 0 === $imgs->length ) {
					$issues[] = $this->create_issue( 'empty_h1', $url );
				} elseif ( empty( $text ) && $imgs->length > 0 ) {
					// Check if image has alt.
					$img = $imgs->item( 0 );
					$alt = $img->getAttribute( 'alt' );
					if ( empty( $alt ) ) {
						$issues[] = $this->create_issue( 'image_only_h1', $url );
					}
				}
			}
		}

		// Check 4: Heading hierarchy skip.
		$heading_skip_issues = $this->check_heading_hierarchy( $xpath, $url );
		$issues              = array_merge( $issues, $heading_skip_issues );

		// Check 5: Duplicate headings.
		$duplicate_issues = $this->check_duplicate_headings( $xpath, $url );
		$issues           = array_merge( $issues, $duplicate_issues );

		// For singular pages only:
		if ( $is_singular ) {
			// Check 6: Thin content.
			$word_count       = $this->count_main_content_words( $xpath );
			$min_content_words = $this->threshold( 'min_content_words', 300 );

			if ( $word_count < $min_content_words ) {
				$issues[] = $this->create_issue(
					'thin_content',
					$url,
					array(
						'word_count' => $word_count,
						'minimum'    => $min_content_words,
					)
				);
			}

			// Check 7: Long paragraphs.
			$long_para_issues = $this->check_long_paragraphs( $xpath, $url );
			$issues           = array_merge( $issues, $long_para_issues );
		}

		// Check 8: High link density.
		$links     = $xpath->query( '//a[@href]' );
		$max_links = 100; // Threshold.

		if ( $links->length > $max_links ) {
			$issues[] = $this->create_issue(
				'high_link_density',
				$url,
				array(
					'count' => $links->length,
					'max'   => $max_links,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check heading hierarchy for skips.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_heading_hierarchy( $xpath, $url ) {
		$issues = array();

		// Get all headings in document order.
		$headings = $xpath->query( '//h1 | //h2 | //h3 | //h4 | //h5 | //h6' );

		if ( $headings->length < 2 ) {
			return $issues;
		}

		$last_level = 0;

		foreach ( $headings as $heading ) {
			$tag_name = strtolower( $heading->nodeName );
			$level    = (int) substr( $tag_name, 1 );

			// First heading sets the baseline.
			if ( 0 === $last_level ) {
				$last_level = $level;
				continue;
			}

			// Check if we skipped a level (e.g., H1 to H3).
			if ( $level > $last_level + 1 ) {
				$issues[] = $this->create_issue(
					'heading_skip',
					$url,
					array(
						'from'    => 'H' . $last_level,
						'to'      => 'H' . $level,
						'skipped' => 'H' . ( $last_level + 1 ),
					)
				);
				// Only report once.
				break;
			}

			$last_level = $level;
		}

		return $issues;
	}

	/**
	 * Check for duplicate headings.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_duplicate_headings( $xpath, $url ) {
		$issues = array();

		$headings = $xpath->query( '//h2 | //h3 | //h4' );

		$heading_texts = array();

		foreach ( $headings as $heading ) {
			$text = trim( $heading->textContent );
			if ( ! empty( $text ) && strlen( $text ) > 3 ) {
				$heading_texts[] = $text;
			}
		}

		// Find duplicates.
		$counts     = array_count_values( $heading_texts );
		$duplicates = array();

		foreach ( $counts as $text => $count ) {
			if ( $count > 1 ) {
				$duplicates[] = $text;
			}
		}

		if ( ! empty( $duplicates ) ) {
			$issues[] = $this->create_issue(
				'duplicate_headings',
				$url,
				array(
					'duplicates' => array_slice( $duplicates, 0, 5 ),
					'count'      => count( $duplicates ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Count words in main content area.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @return int Word count.
	 */
	private function count_main_content_words( $xpath ) {
		// Try to find main content area.
		$main_selectors = array(
			'//main',
			'//*[@id="content"]',
			'//*[@id="main"]',
			'//article',
			'//*[contains(@class, "entry-content")]',
			'//*[contains(@class, "post-content")]',
			'//*[contains(@class, "page-content")]',
		);

		$content_node = null;

		foreach ( $main_selectors as $selector ) {
			$nodes = $xpath->query( $selector );
			if ( $nodes->length > 0 ) {
				$content_node = $nodes->item( 0 );
				break;
			}
		}

		// Fall back to body.
		if ( ! $content_node ) {
			$body = $xpath->query( '//body' );
			if ( $body->length > 0 ) {
				$content_node = $body->item( 0 );
			}
		}

		if ( ! $content_node ) {
			return 0;
		}

		$text = $content_node->textContent;

		return $this->count_words( $text );
	}

	/**
	 * Check for very long paragraphs.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_long_paragraphs( $xpath, $url ) {
		$issues = array();

		$paragraphs    = $xpath->query( '//p' );
		$max_words     = 300;
		$long_count    = 0;
		$longest_words = 0;

		foreach ( $paragraphs as $p ) {
			$text       = trim( $p->textContent );
			$word_count = str_word_count( $text );

			if ( $word_count > $max_words ) {
				++$long_count;
				if ( $word_count > $longest_words ) {
					$longest_words = $word_count;
				}
			}
		}

		if ( $long_count > 0 ) {
			$issues[] = $this->create_issue(
				'long_paragraphs',
				$url,
				array(
					'count'   => $long_count,
					'longest' => $longest_words,
					'max'     => $max_words,
				)
			);
		}

		return $issues;
	}
}
