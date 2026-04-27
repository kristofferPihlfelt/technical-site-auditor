<?php
/**
 * Robots Checker.
 *
 * Checks for robots.txt, sitemap, canonical, and indexing issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Robots class.
 *
 * Checks indexing and crawling issues.
 */
class WTSA_Checker_Robots extends WTSA_Checker_Base {

	/**
	 * Cached robots.txt content.
	 *
	 * @var string|null
	 */
	private static $robots_txt = null;

	/**
	 * Cached sitemap check results.
	 *
	 * @var array
	 */
	private static $sitemap_cache = array();

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'robots';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Robots & Indexing', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'noindex_important'        => array(
				'title'       => __( 'Important page has noindex', 'technical-site-auditor' ),
				'description' => __( 'An important page (front page, posts, products) has noindex meta tag.', 'technical-site-auditor' ),
				'why_matters' => __( 'noindex tells Google to remove or not add this page to search results. If your homepage, product pages, or blog posts are noindexed, you\'re blocking all organic traffic to them.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check your SEO plugin settings for this page - remove the noindex setting. In Yoast: Edit → Advanced → "Allow search engines to show this post". Also check Settings → General → "Discourage search engines" is unchecked.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'missing_canonical'        => array(
				'title'       => __( 'Missing canonical tag', 'technical-site-auditor' ),
				'description' => __( 'Page is missing a canonical tag, which helps prevent duplicate content issues.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without canonical tags, Google may index multiple versions of the same page (with/without www, with query parameters, etc.). This splits your SEO value and can cause ranking confusion.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add canonical tags, or install an SEO plugin (Yoast, Rank Math) which adds them automatically. The canonical should point to the preferred, clean version of each URL.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'add_canonical',
			),
			'canonical_mismatch'       => array(
				'title'       => __( 'Canonical URL mismatch', 'technical-site-auditor' ),
				'description' => __( 'The canonical URL does not match the current URL.', 'technical-site-auditor' ),
				'why_matters' => __( 'A mismatched canonical tells Google this page is a duplicate of another URL. Google will index the canonical URL instead of this one. If unintentional, this page won\'t appear in search results.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Verify this is intentional (e.g., paginated pages pointing to page 1). If not, update the canonical in your SEO plugin to self-reference, or check why another URL is set as canonical.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'robots_txt_blocking'      => array(
				'title'       => __( 'robots.txt blocking important content', 'technical-site-auditor' ),
				'description' => __( 'robots.txt may be blocking important pages or assets from crawling.', 'technical-site-auditor' ),
				'why_matters' => __( 'If robots.txt blocks your CSS/JS, Google can\'t render your pages properly for mobile-first indexing. If it blocks content directories, those pages won\'t be indexed at all.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit your robots.txt file (in your root directory or via an SEO plugin). Remove overly broad rules like "Disallow: /wp-content/". Keep /wp-admin/ blocked but allow /wp-content/ and /wp-includes/.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'robots_txt_syntax'        => array(
				'title'       => __( 'robots.txt syntax issues', 'technical-site-auditor' ),
				'description' => __( 'robots.txt has syntax errors that may confuse search engine crawlers.', 'technical-site-auditor' ),
				'why_matters' => __( 'Invalid syntax can cause crawlers to misinterpret your directives. A malformed rule might accidentally block important content or fail to block what you intended.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check your robots.txt for correct formatting. Each directive should be on its own line: "User-agent: *", "Disallow: /path/". Use Google Search Console\'s robots.txt Tester to validate.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'missing_sitemap'          => array(
				'title'       => __( 'Missing sitemap', 'technical-site-auditor' ),
				'description' => __( 'No sitemap found. Sitemaps help search engines discover content.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without a sitemap, Google relies solely on crawling to discover your pages. New content may take longer to be indexed, and some pages might never be found if they lack internal links.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress 5.5+ includes a basic sitemap at /wp-sitemap.xml. For better sitemaps, install Yoast SEO or Rank Math. Submit your sitemap to Google Search Console for faster indexing.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'sitemap_404'              => array(
				'title'       => __( 'Sitemap returns 404', 'technical-site-auditor' ),
				'description' => __( 'The sitemap URL returns a 404 error.', 'technical-site-auditor' ),
				'why_matters' => __( 'If your robots.txt references a sitemap that doesn\'t exist, Google logs an error in Search Console. It also means you\'re not getting the indexing benefits of having a sitemap.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Either create the sitemap at the specified URL (using an SEO plugin), or update your robots.txt to remove/correct the Sitemap: line to point to a valid sitemap URL.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'sitemap_noindex'          => array(
				'title'       => __( 'Sitemap has noindex URLs', 'technical-site-auditor' ),
				'description' => __( 'Sitemap contains URLs that have noindex directive.', 'technical-site-auditor' ),
				'why_matters' => __( 'Sitemaps should only contain URLs you want indexed. Including noindex URLs is contradictory and confuses search engines about your intent. It also wastes crawl budget.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Configure your SEO plugin to automatically exclude noindex URLs from the sitemap. Most SEO plugins do this by default - check your sitemap settings.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'empty_category_indexed'   => array(
				'title'       => __( 'Empty category is indexed', 'technical-site-auditor' ),
				'description' => __( 'Category/tag archive with no posts is being indexed.', 'technical-site-auditor' ),
				'why_matters' => __( 'Empty category pages are "thin content" - they offer no value to visitors and waste Google\'s crawl budget. They can hurt your site\'s overall quality signals.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to noindex empty taxonomy pages. Or configure your SEO plugin to automatically noindex empty archives. Alternatively, add content to these categories or delete them.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'noindex_empty_taxonomy',
			),
			'author_page_thin'         => array(
				'title'       => __( 'Thin author page indexed', 'technical-site-auditor' ),
				'description' => __( 'Author page with few posts may be considered thin content.', 'technical-site-auditor' ),
				'why_matters' => __( 'Author pages with 1-2 posts provide little value and may be seen as thin content. On single-author blogs, author pages often duplicate the main blog, causing duplicate content issues.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'For single-author sites: noindex author archives in your SEO plugin. For multi-author sites: wait until authors have 3+ posts before indexing, or add author bios to make pages more valuable.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'attachment_indexed'       => array(
				'title'       => __( 'Attachment page indexed', 'technical-site-auditor' ),
				'description' => __( 'Media attachment pages are thin content and should not be indexed.', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress creates a page for every uploaded image. These pages typically show just the image with no meaningful content. Having hundreds of thin attachment pages hurts site quality.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to noindex attachment pages. Better: enable "Redirect attachment URLs to attachment" in Yoast SEO or "Redirect Attachments" in Rank Math to redirect them to the parent post or media file.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'noindex_attachments',
			),
		);
	}

	/**
	 * Check if this is a per-URL checker.
	 *
	 * This checker handles both per-URL and site-wide checks.
	 *
	 * @return bool
	 */
	public function is_per_url() {
		return true;
	}

	/**
	 * Run robots checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = $context['xpath'];
		$url    = $context['url'];

		// Check 1: Noindex on important pages.
		$noindex_issues = $this->check_noindex( $xpath, $url, $context );
		$issues         = array_merge( $issues, $noindex_issues );

		// Check 2: Canonical tag.
		$canonical_issues = $this->check_canonical( $xpath, $url );
		$issues           = array_merge( $issues, $canonical_issues );

		// Check 3: Empty taxonomy archives.
		if ( ! empty( $context['is_taxonomy'] ) ) {
			$taxonomy_issues = $this->check_empty_taxonomy( $xpath, $url, $context );
			$issues          = array_merge( $issues, $taxonomy_issues );
		}

		// Check 4: Thin author pages.
		if ( ! empty( $context['is_author'] ) ) {
			$author_issues = $this->check_author_page( $xpath, $url, $context );
			$issues        = array_merge( $issues, $author_issues );
		}

		// Check 5: Attachment pages.
		if ( ! empty( $context['post_type'] ) && 'attachment' === $context['post_type'] ) {
			$attachment_issues = $this->check_attachment( $xpath, $url );
			$issues            = array_merge( $issues, $attachment_issues );
		}

		// Site-wide checks (only run once).
		if ( ! empty( $context['is_front'] ) ) {
			$site_issues = $this->check_site_wide( $context );
			$issues      = array_merge( $issues, $site_issues );
		}

		return $issues;
	}

	/**
	 * Check for noindex on important pages.
	 *
	 * @param DOMXPath $xpath   XPath instance.
	 * @param string   $url     Page URL.
	 * @param array    $context Context array.
	 * @return array Issues found.
	 */
	private function check_noindex( $xpath, $url, $context ) {
		$issues = array();

		// Check for robots meta tag.
		$robots_meta = $xpath->query( '//head/meta[@name="robots"]/@content' );

		if ( $robots_meta->length > 0 ) {
			$robots_content = strtolower( $robots_meta->item( 0 )->nodeValue );

			if ( strpos( $robots_content, 'noindex' ) !== false ) {
				// Check if this is an important page.
				$is_important = false;

				if ( ! empty( $context['is_front'] ) ) {
					$is_important = true;
				} elseif ( ! empty( $context['is_singular'] ) ) {
					$post_type = ! empty( $context['post_type'] ) ? $context['post_type'] : 'post';
					// Posts and pages are important, attachments are not.
					if ( in_array( $post_type, array( 'post', 'page', 'product' ), true ) ) {
						$is_important = true;
					}
				}

				if ( $is_important ) {
					$issues[] = $this->create_issue(
						'noindex_important',
						$url,
						array(
							'robots' => $robots_content,
							'type'   => ! empty( $context['post_type'] ) ? $context['post_type'] : 'page',
						)
					);
				}
			}
		}

		// Also check X-Robots-Tag header.
		if ( ! empty( $context['headers'] ) ) {
			$headers       = $context['headers'];
			$x_robots_tag  = '';

			if ( isset( $headers['x-robots-tag'] ) ) {
				$x_robots_tag = strtolower( $headers['x-robots-tag'] );
			}

			if ( strpos( $x_robots_tag, 'noindex' ) !== false ) {
				$is_important = ! empty( $context['is_front'] ) || ! empty( $context['is_singular'] );

				if ( $is_important ) {
					$issues[] = $this->create_issue(
						'noindex_important',
						$url,
						array(
							'source'  => 'X-Robots-Tag header',
							'content' => $x_robots_tag,
						)
					);
				}
			}
		}

		return $issues;
	}

	/**
	 * Check canonical tag.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_canonical( $xpath, $url ) {
		$issues = array();

		$canonical = $xpath->query( '//head/link[@rel="canonical"]/@href' );

		if ( 0 === $canonical->length ) {
			$issues[] = $this->create_issue( 'missing_canonical', $url );
		} else {
			$canonical_url = trim( $canonical->item( 0 )->nodeValue );

			// Normalize URLs for comparison.
			$normalized_url       = untrailingslashit( strtolower( $url ) );
			$normalized_canonical = untrailingslashit( strtolower( $canonical_url ) );

			// Remove query strings for comparison.
			$normalized_url       = preg_replace( '/\?.*$/', '', $normalized_url );
			$normalized_canonical = preg_replace( '/\?.*$/', '', $normalized_canonical );

			// Check if they match.
			if ( $normalized_url !== $normalized_canonical ) {
				// This might be intentional (pagination, etc), but flag if significantly different.
				$url_path       = wp_parse_url( $normalized_url, PHP_URL_PATH );
				$canonical_path = wp_parse_url( $normalized_canonical, PHP_URL_PATH );

				// If paths are different (not just trailing slash), report.
				// Ensure paths are strings (wp_parse_url can return null).
				$url_path       = is_string( $url_path ) ? $url_path : '/';
				$canonical_path = is_string( $canonical_path ) ? $canonical_path : '/';

				if ( $url_path !== $canonical_path ) {
					// Check if it's pagination pointing to page 1.
					$is_pagination = preg_match( '/\/page\/\d+\/?$/', $url_path );
					$is_base_url   = rtrim( $canonical_path, '/' ) === rtrim( preg_replace( '/\/page\/\d+\/?$/', '', $url_path ), '/' );

					if ( ! ( $is_pagination && $is_base_url ) ) {
						$issues[] = $this->create_issue(
							'canonical_mismatch',
							$url,
							array(
								'canonical' => $canonical_url,
								'current'   => $url,
							)
						);
					}
				}
			}
		}

		return $issues;
	}

	/**
	 * Check empty taxonomy archives.
	 *
	 * @param DOMXPath $xpath   XPath instance.
	 * @param string   $url     Page URL.
	 * @param array    $context Context array.
	 * @return array Issues found.
	 */
	private function check_empty_taxonomy( $xpath, $url, $context ) {
		$issues = array();

		// Check if noindex already exists.
		$robots_meta = $xpath->query( '//head/meta[@name="robots"]/@content' );
		$has_noindex = false;

		if ( $robots_meta->length > 0 ) {
			$has_noindex = strpos( strtolower( $robots_meta->item( 0 )->nodeValue ), 'noindex' ) !== false;
		}

		if ( $has_noindex ) {
			return $issues;
		}

		// Look for "no posts found" or similar indicators.
		$no_posts_indicators = array(
			'//*[contains(@class, "no-results")]',
			'//*[contains(@class, "not-found")]',
			'//*[contains(text(), "Nothing Found")]',
			'//*[contains(text(), "No posts")]',
			'//*[contains(text(), "Inga inlägg")]', // Swedish.
		);

		$is_empty = false;

		foreach ( $no_posts_indicators as $indicator ) {
			$result = $xpath->query( $indicator );
			if ( $result->length > 0 ) {
				$is_empty = true;
				break;
			}
		}

		// Also check for article count.
		$articles = $xpath->query( '//article | //*[contains(@class, "post")] | //*[contains(@class, "entry")]' );
		if ( $articles->length === 0 ) {
			$is_empty = true;
		}

		if ( $is_empty ) {
			$issues[] = $this->create_issue(
				'empty_category_indexed',
				$url,
				array(
					'taxonomy' => ! empty( $context['taxonomy'] ) ? $context['taxonomy'] : 'category',
				)
			);
		}

		return $issues;
	}

	/**
	 * Check author page for thin content.
	 *
	 * @param DOMXPath $xpath   XPath instance.
	 * @param string   $url     Page URL.
	 * @param array    $context Context array.
	 * @return array Issues found.
	 */
	private function check_author_page( $xpath, $url, $context ) {
		$issues = array();

		// Check if noindex already exists.
		$robots_meta = $xpath->query( '//head/meta[@name="robots"]/@content' );
		if ( $robots_meta->length > 0 && strpos( strtolower( $robots_meta->item( 0 )->nodeValue ), 'noindex' ) !== false ) {
			return $issues;
		}

		// Count posts on the page.
		$articles = $xpath->query( '//article | //*[contains(@class, "post")] | //*[contains(@class, "hentry")]' );

		$min_author_posts = $this->threshold( 'min_author_posts', 3 );

		if ( $articles->length < $min_author_posts ) {
			$issues[] = $this->create_issue(
				'author_page_thin',
				$url,
				array(
					'post_count' => $articles->length,
					'minimum'    => $min_author_posts,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check attachment page.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_attachment( $xpath, $url ) {
		$issues = array();

		// Check if noindex already exists.
		$robots_meta = $xpath->query( '//head/meta[@name="robots"]/@content' );
		if ( $robots_meta->length > 0 && strpos( strtolower( $robots_meta->item( 0 )->nodeValue ), 'noindex' ) !== false ) {
			return $issues;
		}

		// Attachment pages without noindex should be flagged.
		$issues[] = $this->create_issue(
			'attachment_indexed',
			$url
		);

		return $issues;
	}

	/**
	 * Run site-wide checks.
	 *
	 * @param array $context Context array.
	 * @return array Issues found.
	 */
	private function check_site_wide( $context ) {
		$issues = array();

		// Check robots.txt.
		$robots_issues = $this->check_robots_txt();
		$issues        = array_merge( $issues, $robots_issues );

		// Check sitemap.
		$sitemap_issues = $this->check_sitemap();
		$issues         = array_merge( $issues, $sitemap_issues );

		return $issues;
	}

	/**
	 * Check robots.txt.
	 *
	 * @return array Issues found.
	 */
	private function check_robots_txt() {
		$issues = array();

		$robots_url = home_url( '/robots.txt' );
		$response   = wp_remote_get(
			$robots_url,
			array(
				'timeout'   => 10,
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $issues;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );

		if ( 200 !== $status_code || empty( $body ) ) {
			return $issues;
		}

		self::$robots_txt = $body;

		// Problematic patterns that actually hurt SEO.
		// We only flag patterns that block important content.
		$problematic_found = array();

		// Blocking entire site.
		if ( preg_match( '/^Disallow:\s*\/\s*$/m', $body ) ) {
			$problematic_found[] = 'Disallow: /';
		}

		// Blocking all of wp-content (CSS, JS, images).
		if ( preg_match( '/^Disallow:\s*\/wp-content\/\s*$/m', $body ) ) {
			$problematic_found[] = 'Disallow: /wp-content/';
		}

		// Blocking all of wp-includes (required scripts).
		if ( preg_match( '/^Disallow:\s*\/wp-includes\/\s*$/m', $body ) ) {
			$problematic_found[] = 'Disallow: /wp-includes/';
		}

		// Blocking all CSS (only if it's a wildcard pattern ending with .css).
		// Match patterns like: /*.css, *.css, .css but NOT specific files like /path/to/file.css
		if ( preg_match( '/^Disallow:\s*[\/*]*\*?\.css\s*$/mi', $body ) ) {
			$problematic_found[] = 'Disallow: *.css';
		}

		// Blocking all JS (only if it's a wildcard pattern ending with .js).
		// Match patterns like: /*.js, *.js, .js but NOT specific files or .json files
		if ( preg_match( '/^Disallow:\s*[\/*]*\*?\.js\s*$/mi', $body ) ) {
			$problematic_found[] = 'Disallow: *.js';
		}

		// Note: These are FINE to block and should NOT trigger issues:
		// - /wp-admin/ (admin area)
		// - /readme.html, /license.txt (WordPress info files)
		// - /author/ (author archives if not wanted)
		// - /trackback/, /xmlrpc.php (legacy features)
		// - /feed/, /comments/ (feeds if not wanted)
		// - Specific files like /wp-content/uploads/wpo-plugins-tables-list.json

		if ( ! empty( $problematic_found ) ) {
			$issues[] = $this->create_issue(
				'robots_txt_blocking',
				$robots_url,
				array(
					'patterns' => $problematic_found,
					'pattern'  => implode( ', ', $problematic_found ), // For backwards compat.
				)
			);
		}

		// Check for syntax errors.
		$lines         = explode( "\n", $body );
		$syntax_errors = array();

		foreach ( $lines as $line_num => $line ) {
			$line = trim( $line );

			// Skip empty lines and comments.
			if ( empty( $line ) || strpos( $line, '#' ) === 0 ) {
				continue;
			}

			// Valid directives (case-insensitive).
			$valid_directives = array( 'user-agent:', 'disallow:', 'allow:', 'sitemap:', 'crawl-delay:', 'host:', 'clean-param:' );
			$is_valid         = false;

			foreach ( $valid_directives as $directive ) {
				if ( stripos( $line, $directive ) === 0 ) {
					$is_valid = true;
					break;
				}
			}

			if ( ! $is_valid && ! empty( $line ) ) {
				$syntax_errors[] = array(
					'line'    => $line_num + 1,
					'content' => substr( $line, 0, 50 ),
				);
			}
		}

		if ( ! empty( $syntax_errors ) ) {
			$issues[] = $this->create_issue(
				'robots_txt_syntax',
				$robots_url,
				array(
					'line'   => $syntax_errors[0]['line'],
					'errors' => $syntax_errors,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check sitemap.
	 *
	 * @return array Issues found.
	 */
	private function check_sitemap() {
		$issues = array();

		// Common sitemap locations.
		$sitemap_urls = array(
			home_url( '/sitemap.xml' ),
			home_url( '/sitemap_index.xml' ),
			home_url( '/wp-sitemap.xml' ),
		);

		// Check robots.txt for sitemap declarations.
		if ( ! empty( self::$robots_txt ) ) {
			if ( preg_match_all( '/Sitemap:\s*(.+)/i', self::$robots_txt, $matches ) ) {
				$sitemap_urls = array_merge( $sitemap_urls, array_map( 'trim', $matches[1] ) );
			}
		}

		$sitemap_urls = array_unique( $sitemap_urls );
		$found_sitemap = false;

		foreach ( $sitemap_urls as $sitemap_url ) {
			$response = wp_remote_head(
				$sitemap_url,
				array(
					'timeout'   => 10,
					'sslverify' => false,
				)
			);

			if ( is_wp_error( $response ) ) {
				continue;
			}

			$status_code = wp_remote_retrieve_response_code( $response );

			if ( 200 === $status_code ) {
				$found_sitemap = true;
				break;
			} elseif ( 404 === $status_code ) {
				// Check if this was explicitly declared in robots.txt.
				if ( ! empty( self::$robots_txt ) && stripos( self::$robots_txt, $sitemap_url ) !== false ) {
					$issues[] = $this->create_issue(
						'sitemap_404',
						$sitemap_url
					);
				}
			}
		}

		if ( ! $found_sitemap ) {
			$issues[] = $this->create_issue(
				'missing_sitemap',
				home_url()
			);
		}

		return $issues;
	}

	/**
	 * Clear cache.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		self::$robots_txt    = null;
		self::$sitemap_cache = array();
	}
}
