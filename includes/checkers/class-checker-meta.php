<?php
/**
 * Meta Checker.
 *
 * Checks for title, meta description, viewport, OG tags, and Twitter Cards.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Meta class.
 *
 * Checks meta tag issues.
 */
class WTSA_Checker_Meta extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'meta';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Meta & Head', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'missing_title'          => array(
				'title'       => __( 'Missing title tag', 'technical-site-auditor' ),
				'description' => __( 'Page is missing a title tag, which is critical for SEO.', 'technical-site-auditor' ),
				'why_matters' => __( 'The title tag is THE most important on-page SEO element. It appears in search results, browser tabs, and social shares. Without it, Google may create one for you (often poorly) and your click-through rate will suffer dramatically.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add a title tag in your SEO plugin (Yoast, Rank Math, etc.) or in your theme\'s header.php. WordPress themes normally set this automatically. If it\'s missing, check that your theme supports title-tag in functions.php.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'title_too_short'        => array(
				'title'       => __( 'Title too short', 'technical-site-auditor' ),
				'description' => __( 'Title tag is shorter than recommended for SEO.', 'technical-site-auditor' ),
				'why_matters' => __( 'Short titles (under 30 characters) waste valuable search result real estate. You have ~60 characters to convince searchers to click your result instead of competitors. Short titles also limit your keyword targeting.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Expand your title to 50-60 characters. Include your primary keyword, add descriptive words, or append your brand name. Example: "Shoes" → "Running Shoes for Men - Free Shipping | BrandName"', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'title_too_long'         => array(
				'title'       => __( 'Title too long', 'technical-site-auditor' ),
				'description' => __( 'Title tag may be truncated in search results.', 'technical-site-auditor' ),
				'why_matters' => __( 'Google truncates titles over ~60 characters with "..." This cuts off your message mid-sentence, looking unprofessional and hiding important keywords or calls-to-action from searchers.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Shorten your title to 50-60 characters. Put the most important keywords first. Remove unnecessary words like "and", "the", "a". Use pipes (|) or dashes (-) instead of longer separators.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'missing_meta_desc'      => array(
				'title'       => __( 'Missing meta description', 'technical-site-auditor' ),
				'description' => __( 'Page is missing a meta description.', 'technical-site-auditor' ),
				'why_matters' => __( 'The meta description is your "ad copy" in search results. Without one, Google extracts random text from your page, which often looks disjointed and unappealing. Good descriptions can increase click-through rates by 5-10%.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add a meta description using your SEO plugin. Write 120-160 characters that summarize the page and include a call-to-action. Include your primary keyword naturally. Make it compelling enough to click.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'meta_desc_too_short'    => array(
				'title'       => __( 'Meta description too short', 'technical-site-auditor' ),
				'description' => __( 'Meta description is shorter than recommended.', 'technical-site-auditor' ),
				'why_matters' => __( 'Descriptions under 120 characters don\'t use the available space in search results. You\'re missing an opportunity to convince searchers to click with more compelling information.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Expand your meta description to 120-160 characters. Add more details about what the page offers, include a benefit, or add a call-to-action like "Learn more" or "Get started today."', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'meta_desc_too_long'     => array(
				'title'       => __( 'Meta description too long', 'technical-site-auditor' ),
				'description' => __( 'Meta description may be truncated in search results.', 'technical-site-auditor' ),
				'why_matters' => __( 'Google cuts off descriptions over ~160 characters with "..." Your carefully crafted message gets chopped off mid-sentence, potentially hiding your most compelling selling point.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Trim your description to 150-160 characters. Front-load the most important information. Remove redundant phrases. Ensure your main value proposition and call-to-action fit within the limit.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_viewport'       => array(
				'title'       => __( 'Missing viewport meta', 'technical-site-auditor' ),
				'description' => __( 'Page is missing viewport meta tag, which is important for mobile.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without the viewport meta tag, your site displays as a desktop page zoomed out on mobile. Google\'s mobile-first indexing will penalize your rankings, and mobile users will immediately leave.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add <meta name="viewport" content="width=device-width, initial-scale=1"> to your theme\'s header.php in the <head> section. Modern WordPress themes include this by default - update your theme if it\'s missing.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'dev',
			),
			'missing_favicon'        => array(
				'title'       => __( 'Missing favicon', 'technical-site-auditor' ),
				'description' => __( 'No favicon link found in the page head.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'why_matters' => __( 'The favicon appears in browser tabs, bookmarks, and history. Without one, your site looks unprofessional with a generic icon. It also makes your tabs harder to identify among many open tabs.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Appearance → Customize → Site Identity → Site Icon. Upload a square image (512x512 pixels recommended). WordPress will automatically generate all required favicon sizes.', 'technical-site-auditor' ),
				'fix_type'    => 'guided',
			),
			'missing_og_tags'        => array(
				'title'       => __( 'Missing Open Graph tags', 'technical-site-auditor' ),
				'description' => __( 'Page is missing Open Graph meta tags for social sharing.', 'technical-site-auditor' ),
				'why_matters' => __( 'When someone shares your page on Facebook, LinkedIn, or other platforms, Open Graph tags control the title, description, and image shown. Without them, social platforms guess poorly, often showing wrong or missing images.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Install an SEO plugin like Yoast or Rank Math - they automatically add Open Graph tags. Or add og:title, og:description, og:image, and og:url meta tags to your theme\'s header.php.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_og_image'       => array(
				'title'       => __( 'Missing og:image', 'technical-site-auditor' ),
				'description' => __( 'Open Graph image is missing for better social sharing.', 'technical-site-auditor' ),
				'why_matters' => __( 'Social shares without images get 2-3x fewer clicks than those with images. Facebook and LinkedIn will show a blank space or generic fallback, making your content look unprofessional and reducing engagement.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Set a featured image for every post/page. In your SEO plugin, set a default fallback image under Social settings. Images should be at least 1200x630 pixels for best display on all platforms.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_language_meta'  => array(
				'title'       => __( 'Missing language declaration', 'technical-site-auditor' ),
				'description' => __( 'HTML lang attribute or Content-Language meta is missing.', 'technical-site-auditor' ),
				'why_matters' => __( 'The lang attribute helps search engines serve your content to the right audience. Screen readers use it to select the correct pronunciation. Without it, accessibility suffers and Google may not target the right language market.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add the lang attribute. Or go to Settings → General and set your Site Language. WordPress adds the lang attribute automatically based on this setting.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_html_lang',
			),
			'missing_twitter_card'   => array(
				'title'       => __( 'Missing Twitter Card meta', 'technical-site-auditor' ),
				'description' => __( 'Page lacks Twitter Card meta tags.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without Twitter Card tags, tweets linking to your site show plain URLs without images or rich previews. Cards with images get significantly more engagement, retweets, and clicks.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Install an SEO plugin that supports Twitter Cards (Yoast, Rank Math). Or add twitter:card, twitter:title, twitter:description, and twitter:image meta tags. Use "summary_large_image" for best visual impact.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_twitter_title'  => array(
				'title'       => __( 'Missing Twitter title', 'technical-site-auditor' ),
				'description' => __( 'Twitter Card is missing title meta.', 'technical-site-auditor' ),
				'why_matters' => __( 'Twitter will fall back to Open Graph title or guess from the page. This often results in truncated or inappropriate titles that don\'t represent your content well.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add twitter:title meta tag, or configure your SEO plugin to include Open Graph tags (which Twitter will use as fallback). Keep Twitter titles under 70 characters for best display.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_twitter_image'  => array(
				'title'       => __( 'Missing Twitter image', 'technical-site-auditor' ),
				'description' => __( 'Twitter Card is missing image meta for better sharing.', 'technical-site-auditor' ),
				'why_matters' => __( 'Tweets with images receive 150% more retweets than those without. Missing Twitter images means your content looks plain and gets less engagement when shared.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add twitter:image meta tag or ensure og:image is set (Twitter uses it as fallback). Images should be at least 800x418 pixels, ideally 1200x628 for large cards.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_canonical'      => array(
				'title'       => __( 'Missing canonical tag', 'technical-site-auditor' ),
				'description' => __( 'Page is missing canonical URL, which can cause duplicate content issues.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without a canonical tag, Google may index multiple versions of the same page (with/without www, with parameters, etc.). This splits your SEO value between duplicates and can cause ranking drops.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add canonical tags. Or install an SEO plugin which adds them automatically. The canonical should point to the preferred, clean version of each URL.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'add_canonical',
			),
			'canonical_mismatch'     => array(
				'title'       => __( 'Canonical URL mismatch', 'technical-site-auditor' ),
				'description' => __( 'Canonical URL does not match the actual page URL.', 'technical-site-auditor' ),
				'why_matters' => __( 'A mismatched canonical tells Google to ignore this page and index a different URL instead. If unintentional, this page won\'t rank because Google thinks it\'s a duplicate.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check if this is intentional (e.g., pagination pointing to page 1). If not, update the canonical in your SEO plugin to match the actual URL, or set it to self-referencing.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'canonical_with_params'  => array(
				'title'       => __( 'Canonical contains query parameters', 'technical-site-auditor' ),
				'description' => __( 'Canonical URL should typically be clean without tracking/filter parameters.', 'technical-site-auditor' ),
				'why_matters' => __( 'Canonical URLs with tracking parameters (utm_source, ref, etc.) or filter parameters can cause indexing issues. Google may index parameter versions or split link equity.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Update your SEO plugin or canonical generation code to strip query parameters. Canonical URLs should be the clean, parameter-free version of the page.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'pagination_no_rel'      => array(
				'title'       => __( 'Pagination missing rel next/prev', 'technical-site-auditor' ),
				'description' => __( 'Paginated pages should use rel="next" and rel="prev" for SEO.', 'technical-site-auditor' ),
				'why_matters' => __( 'While Google no longer uses rel next/prev for indexing, other search engines (Bing, Yandex) still do. These tags also help crawlers discover all pages in a paginated series.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Enable rel next/prev in your SEO plugin settings. For custom implementations, add <link rel="prev/next" href="..."> tags in the head section of paginated pages.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'noindex_important'      => array(
				'title'       => __( 'Important page is noindexed', 'technical-site-auditor' ),
				'description' => __( 'This page has noindex but appears to be important content.', 'technical-site-auditor' ),
				'why_matters' => __( 'A noindex tag tells Google not to show this page in search results. If this is valuable content, you\'re blocking potential organic traffic. This is often set accidentally.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check your SEO plugin settings for this page - remove the noindex setting. Also check for noindex in robots.txt or X-Robots-Tag headers. In Yoast, edit the post and go to Advanced → Allow search engines to show this post.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'filter_url_indexed'     => array(
				'title'       => __( 'Filter URL is indexed', 'technical-site-auditor' ),
				'description' => __( 'Filter/faceted URLs should have noindex to prevent thin content.', 'technical-site-auditor' ),
				'why_matters' => __( 'Filter URLs (e.g., ?color=red&size=large) create thousands of thin, duplicate pages. Google may waste crawl budget on these, dilute your site\'s quality signals, and even penalize for duplicate content.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add noindex to filter pages via your filter plugin settings, SEO plugin, or robots meta tag. For WooCommerce, configure your SEO plugin to noindex filtered product archives.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'hreflang_missing'       => array(
				'title'       => __( 'Missing hreflang tags', 'technical-site-auditor' ),
				'description' => __( 'Multilingual sites should have hreflang tags for proper language targeting.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without hreflang, Google may show the wrong language version to users or treat translations as duplicates. French users might see English pages, hurting both user experience and regional rankings.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Configure hreflang in your multilingual plugin (WPML, Polylang, TranslatePress). Each page should link to all its language versions. Include x-default for the main version.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'og_image_small'         => array(
				'title'       => __( 'OG image too small', 'technical-site-auditor' ),
				'description' => __( 'Open Graph image should be at least 1200x630 pixels.', 'technical-site-auditor' ),
				'why_matters' => __( 'Small OG images appear blurry or pixelated when shared on Facebook and LinkedIn. They may also be cropped incorrectly or not display at all, reducing engagement with your shared content.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Replace the OG image with one at least 1200x630 pixels (1.91:1 ratio). Update the featured image or set a specific social image in your SEO plugin. Re-scrape the URL using Facebook\'s Sharing Debugger.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'self_referencing_canonical' => array(
				'title'       => __( 'Canonical URL is self-referencing', 'technical-site-auditor' ),
				'description' => __( 'Good! Page has a proper self-referencing canonical.', 'technical-site-auditor' ),
				'why_matters' => __( 'A self-referencing canonical confirms to Google that this is the preferred version of the page. This is SEO best practice and helps prevent duplicate content issues.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'No action needed! Self-referencing canonicals are the correct setup for most pages.', 'technical-site-auditor' ),
				'severity'    => 'info',
				'fix_type'    => 'none',
			),
		);
	}

	/**
	 * Run meta checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = $context['xpath'];
		$dom    = $context['dom'];
		$url    = $context['url'];

		// Thresholds.
		$min_title_length     = $this->threshold( 'min_title_length', 30 );
		$max_title_length     = $this->threshold( 'max_title_length', 60 );
		$min_meta_desc_length = $this->threshold( 'min_meta_desc_length', 120 );
		$max_meta_desc_length = $this->threshold( 'max_meta_desc_length', 160 );

		// Check 1: Title tag.
		$title_node = $xpath->query( '//head/title' );

		if ( 0 === $title_node->length ) {
			$issues[] = $this->create_issue( 'missing_title', $url );
		} else {
			$title_text   = trim( $title_node->item( 0 )->textContent );
			$title_length = mb_strlen( $title_text );

			if ( empty( $title_text ) ) {
				$issues[] = $this->create_issue( 'missing_title', $url );
			} elseif ( $title_length < $min_title_length ) {
				$issues[] = $this->create_issue(
					'title_too_short',
					$url,
					array(
						'length'  => $title_length,
						'minimum' => $min_title_length,
						'title'   => $title_text,
					)
				);
			} elseif ( $title_length > $max_title_length ) {
				$issues[] = $this->create_issue(
					'title_too_long',
					$url,
					array(
						'length'  => $title_length,
						'maximum' => $max_title_length,
						'title'   => $title_text,
					)
				);
			}
		}

		// Check 2: Meta description.
		$meta_desc = $xpath->query( '//head/meta[@name="description"]/@content' );

		if ( 0 === $meta_desc->length ) {
			$issues[] = $this->create_issue( 'missing_meta_desc', $url );
		} else {
			$desc_text   = trim( $meta_desc->item( 0 )->nodeValue );
			$desc_length = mb_strlen( $desc_text );

			if ( empty( $desc_text ) ) {
				$issues[] = $this->create_issue( 'missing_meta_desc', $url );
			} elseif ( $desc_length < $min_meta_desc_length ) {
				$issues[] = $this->create_issue(
					'meta_desc_too_short',
					$url,
					array(
						'length'  => $desc_length,
						'minimum' => $min_meta_desc_length,
					)
				);
			} elseif ( $desc_length > $max_meta_desc_length ) {
				$issues[] = $this->create_issue(
					'meta_desc_too_long',
					$url,
					array(
						'length'  => $desc_length,
						'maximum' => $max_meta_desc_length,
					)
				);
			}
		}

		// Check 3: Viewport.
		$viewport = $xpath->query( '//head/meta[@name="viewport"]' );

		if ( 0 === $viewport->length ) {
			$issues[] = $this->create_issue( 'missing_viewport', $url );
		}

		// Check 4: Favicon.
		$favicon = $xpath->query( '//head/link[contains(@rel, "icon")]' );

		if ( 0 === $favicon->length ) {
			$issues[] = $this->create_issue( 'missing_favicon', $url );
		}

		// Check 5: Open Graph tags.
		$og_title = $xpath->query( '//head/meta[@property="og:title"]' );
		$og_desc  = $xpath->query( '//head/meta[@property="og:description"]' );
		$og_image = $xpath->query( '//head/meta[@property="og:image"]' );
		$og_url   = $xpath->query( '//head/meta[@property="og:url"]' );

		if ( 0 === $og_title->length && 0 === $og_desc->length ) {
			$issues[] = $this->create_issue( 'missing_og_tags', $url );
		} elseif ( 0 === $og_image->length ) {
			$issues[] = $this->create_issue( 'missing_og_image', $url );
		}

		// Check 6: Language declaration.
		$html = $dom->getElementsByTagName( 'html' )->item( 0 );
		$lang = $html ? $html->getAttribute( 'lang' ) : '';

		$content_language = $xpath->query( '//head/meta[@http-equiv="Content-Language"]' );

		if ( empty( $lang ) && 0 === $content_language->length ) {
			$issues[] = $this->create_issue( 'missing_language_meta', $url );
		}

		// Check 7: Twitter Cards.
		$twitter_card  = $xpath->query( '//head/meta[@name="twitter:card"]' );
		$twitter_title = $xpath->query( '//head/meta[@name="twitter:title"]' );
		$twitter_image = $xpath->query( '//head/meta[@name="twitter:image"]' );

		if ( 0 === $twitter_card->length ) {
			$issues[] = $this->create_issue( 'missing_twitter_card', $url );
		} else {
			if ( 0 === $twitter_title->length ) {
				// Twitter can fall back to og:title, so check that too.
				if ( 0 === $og_title->length ) {
					$issues[] = $this->create_issue( 'missing_twitter_title', $url );
				}
			}
			if ( 0 === $twitter_image->length ) {
				// Twitter can fall back to og:image, so check that too.
				if ( 0 === $og_image->length ) {
					$issues[] = $this->create_issue( 'missing_twitter_image', $url );
				}
			}
		}

		// Check 8: Canonical URL.
		$canonical = $xpath->query( '//head/link[@rel="canonical"]/@href' );

		if ( 0 === $canonical->length ) {
			$issues[] = $this->create_issue( 'missing_canonical', $url );
		} else {
			$canonical_url = trim( $canonical->item( 0 )->nodeValue );
			$current_url   = $url;

			// Normalize URLs for comparison (remove trailing slash, protocol).
			$normalized_canonical = $this->normalize_canonical_url( $canonical_url );
			$normalized_current   = $this->normalize_canonical_url( $current_url );

			// Check for query parameters in canonical.
			$parsed_canonical = wp_parse_url( $canonical_url );
			if ( ! empty( $parsed_canonical['query'] ) ) {
				// Check if it's a filter/tracking parameter.
				$bad_params = array( 'utm_', 'ref=', 'filter_', 'sort=', 'orderby=' );
				foreach ( $bad_params as $param ) {
					if ( strpos( $parsed_canonical['query'], $param ) !== false ) {
						$issues[] = $this->create_issue(
							'canonical_with_params',
							$url,
							array(
								'canonical' => $canonical_url,
								'params'    => $parsed_canonical['query'],
							)
						);
						break;
					}
				}
			}

			// Check for canonical mismatch (only if current URL is clean).
			$parsed_current = wp_parse_url( $current_url );
			if ( empty( $parsed_current['query'] ) && $normalized_canonical !== $normalized_current ) {
				// This might be intentional (e.g., paginated to main), so lower severity.
				$issues[] = $this->create_issue(
					'canonical_mismatch',
					$url,
					array(
						'canonical' => $canonical_url,
						'current'   => $current_url,
					)
				);
			}
		}

		// Check 9: Pagination rel next/prev.
		$rel_next = $xpath->query( '//head/link[@rel="next"]' );
		$rel_prev = $xpath->query( '//head/link[@rel="prev"]' );

		// Check if this looks like a paginated page.
		$is_paginated = preg_match( '/\/page\/\d+|[?&]paged?=\d+/i', $url );

		if ( $is_paginated && 0 === $rel_prev->length ) {
			$issues[] = $this->create_issue( 'pagination_no_rel', $url );
		}

		// Check 10: Filter URL indexed.
		$filter_params = array( 'filter_', 'orderby=', 'order=', 'min_price=', 'max_price=' );
		$is_filter_url = false;

		foreach ( $filter_params as $param ) {
			if ( strpos( $url, $param ) !== false ) {
				$is_filter_url = true;
				break;
			}
		}

		if ( $is_filter_url ) {
			// Check for noindex.
			$robots = $xpath->query( '//head/meta[@name="robots"]/@content' );
			$has_noindex = false;

			if ( $robots->length > 0 ) {
				$robots_content = strtolower( $robots->item( 0 )->nodeValue );
				if ( strpos( $robots_content, 'noindex' ) !== false ) {
					$has_noindex = true;
				}
			}

			if ( ! $has_noindex ) {
				$issues[] = $this->create_issue(
					'filter_url_indexed',
					$url,
					array(
						'recommendation' => __( 'Add noindex to filter/faceted URLs', 'technical-site-auditor' ),
					)
				);
			}
		}

		// Check 11: Hreflang (for multilingual sites).
		$hreflang = $xpath->query( '//head/link[@rel="alternate"][@hreflang]' );

		// Check if WPML or Polylang is active.
		$is_multilingual = defined( 'ICL_SITEPRESS_VERSION' ) ||
						   defined( 'POLYLANG_VERSION' ) ||
						   class_exists( 'TRP_Translate_Press' );

		if ( $is_multilingual && 0 === $hreflang->length ) {
			$issues[] = $this->create_issue( 'hreflang_missing', $url );
		}

		return $issues;
	}

	/**
	 * Normalize URL for comparison.
	 *
	 * @param string $url URL to normalize.
	 * @return string Normalized URL.
	 */
	private function normalize_canonical_url( $url ) {
		$parsed = wp_parse_url( $url );
		$path   = isset( $parsed['path'] ) ? $parsed['path'] : '/';
		$path   = rtrim( $path, '/' );
		$host   = isset( $parsed['host'] ) ? strtolower( $parsed['host'] ) : '';

		return $host . $path;
	}
}
