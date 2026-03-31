<?php
/**
 * Fonts Checker.
 *
 * Checks for Google Fonts optimization issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Fonts class.
 *
 * Checks font loading issues.
 */
class WTSA_Checker_Fonts extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'fonts';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Font Loading', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'too_many_font_families'  => array(
				'title'       => __( 'Too many font families', 'technical-site-auditor' ),
				'description' => __( 'Loading many font families increases page weight and render time.', 'technical-site-auditor' ),
				'why_matters' => __( 'Each font family adds 50-200KB to page weight. Loading 5+ families can add 500KB+. Fonts are render-blocking - text remains invisible until fonts load. Too many fonts also hurt visual consistency and brand coherence.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Audit which fonts are actually used in your design. Most sites need only 2-3 families: one for headings, one for body text, maybe one accent. Remove unused fonts from theme settings. Consider system font stacks for body text to eliminate font loading entirely.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'font_no_display_swap'    => array(
				'title'       => __( 'Google Fonts without display=swap', 'technical-site-auditor' ),
				'description' => __( 'Google Fonts should use display=swap to prevent FOIT (Flash of Invisible Text).', 'technical-site-auditor' ),
				'why_matters' => __( 'Without display=swap, browsers hide text for up to 3 seconds while waiting for fonts. Users see blank space where text should be. With swap, fallback fonts show immediately, then swap to web fonts when loaded - much better user experience.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add &display=swap to Google Fonts URLs. This tells browsers to use fallback fonts immediately. Google Fonts newer embed URLs include this by default - you may have old embed code. Get fresh code from fonts.google.com.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_font_display_swap',
			),
			'font_preconnect_missing' => array(
				'title'       => __( 'Missing preconnect for font domains', 'technical-site-auditor' ),
				'description' => __( 'Add preconnect hints for Google Fonts domains to speed up font loading.', 'technical-site-auditor' ),
				'why_matters' => __( 'Google Fonts uses two domains: fonts.googleapis.com (CSS) and fonts.gstatic.com (font files). Preconnect establishes connections before they\'re needed, saving 100-300ms per domain. This time savings directly speeds up font loading.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add preconnect hints. Or add manually in <head>: <link rel="preconnect" href="https://fonts.googleapis.com"> and <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>. Place these before your Google Fonts stylesheet link.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_preconnect_hints',
			),
		);
	}

	/**
	 * Run font checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = $context['xpath'];
		$url    = $context['url'];

		// Find Google Fonts links.
		$gfont_links = $xpath->query( '//link[contains(@href, "fonts.googleapis.com")]' );

		$font_families       = array();
		$missing_display_swap = array();

		// Check link elements.
		foreach ( $gfont_links as $link ) {
			$href = $link->getAttribute( 'href' );

			// Extract font families.
			if ( preg_match_all( '/family=([^&:]+)/', $href, $matches ) ) {
				foreach ( $matches[1] as $family ) {
					$font_families[] = urldecode( str_replace( '+', ' ', $family ) );
				}
			}

			// Check for display=swap.
			if ( strpos( $href, 'display=swap' ) === false && strpos( $href, 'display%3Dswap' ) === false ) {
				$missing_display_swap[] = $this->truncate_url( $href );
			}
		}

		// Check @import in style tags.
		$styles = $xpath->query( '//style' );

		foreach ( $styles as $style ) {
			$css = $style->textContent;

			// Find @import for Google Fonts.
			if ( preg_match_all( '/@import\s+url\([\'"]?(https?:\/\/fonts\.googleapis\.com[^\'")\s]+)[\'"]?\)/', $css, $matches ) ) {
				foreach ( $matches[1] as $import_url ) {
					// Extract font families.
					if ( preg_match_all( '/family=([^&:]+)/', $import_url, $family_matches ) ) {
						foreach ( $family_matches[1] as $family ) {
							$font_families[] = urldecode( str_replace( '+', ' ', $family ) );
						}
					}

					// Check for display=swap.
					if ( strpos( $import_url, 'display=swap' ) === false ) {
						$missing_display_swap[] = '@import: ' . $this->truncate_url( $import_url );
					}
				}
			}
		}

		// Check 1: Too many font families.
		$unique_families = array_unique( $font_families );
		$max_families    = $this->threshold( 'max_font_families', 3 );

		if ( count( $unique_families ) > $max_families ) {
			$issues[] = $this->create_issue(
				'too_many_font_families',
				$url,
				array(
					'count'    => count( $unique_families ),
					'max'      => $max_families,
					'families' => $unique_families,
				)
			);
		}

		// Check 2: display=swap.
		if ( ! empty( $missing_display_swap ) ) {
			$issues[] = $this->create_issue(
				'font_no_display_swap',
				$url,
				array(
					'count' => count( $missing_display_swap ),
					'urls'  => array_slice( $missing_display_swap, 0, 5 ),
				)
			);
		}

		// Check 3: Preconnect (only if Google Fonts are used).
		if ( count( $font_families ) > 0 ) {
			$preconnect_issues = $this->check_preconnect( $xpath, $url );
			$issues            = array_merge( $issues, $preconnect_issues );
		}

		return $issues;
	}

	/**
	 * Check for preconnect hints.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_preconnect( $xpath, $url ) {
		$issues = array();

		$preconnect_gstatic = $xpath->query( '//link[@rel="preconnect" and contains(@href, "fonts.gstatic.com")]' );
		$preconnect_gapis   = $xpath->query( '//link[@rel="preconnect" and contains(@href, "fonts.googleapis.com")]' );

		// Also check dns-prefetch as partial alternative.
		$dnsprefetch_gstatic = $xpath->query( '//link[@rel="dns-prefetch" and contains(@href, "fonts.gstatic.com")]' );
		$dnsprefetch_gapis   = $xpath->query( '//link[@rel="dns-prefetch" and contains(@href, "fonts.googleapis.com")]' );

		$missing_preconnect = array();

		// fonts.googleapis.com is less critical (already connected for the CSS).
		// fonts.gstatic.com is the one that really benefits from preconnect.
		if ( 0 === $preconnect_gstatic->length && 0 === $dnsprefetch_gstatic->length ) {
			$missing_preconnect[] = 'fonts.gstatic.com';
		}

		if ( 0 === $preconnect_gapis->length && 0 === $dnsprefetch_gapis->length ) {
			$missing_preconnect[] = 'fonts.googleapis.com';
		}

		if ( ! empty( $missing_preconnect ) ) {
			$issues[] = $this->create_issue(
				'font_preconnect_missing',
				$url,
				array(
					'missing' => $missing_preconnect,
				)
			);
		}

		return $issues;
	}

	/**
	 * Truncate URL for display.
	 *
	 * @param string $url URL to truncate.
	 * @return string Truncated URL.
	 */
	private function truncate_url( $url ) {
		if ( strlen( $url ) > 80 ) {
			return substr( $url, 0, 40 ) . '...' . substr( $url, -35 );
		}
		return $url;
	}
}
