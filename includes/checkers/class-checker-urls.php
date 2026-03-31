<?php
/**
 * URLs Checker.
 *
 * Checks for URL structure issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_URLs class.
 *
 * Checks URL structure issues (per-URL).
 */
class WTSA_Checker_URLs extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'urls';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'URL Structure', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'url_too_long'                => array(
				'title'       => __( 'URL too long', 'technical-site-auditor' ),
				'description' => __( 'Very long URLs can cause issues and are harder to share.', 'technical-site-auditor' ),
				'why_matters' => __( 'URLs over 75 characters get truncated in search results and are hard to share. Very long URLs also suggest overly complex slugs with unnecessary words. Google may weight early words in URLs more.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit the post/page and shorten the permalink slug. Keep only essential keywords, remove stop words (a, the, and, in). Example: "/how-to-make-the-best-chocolate-chip-cookies-ever-recipe/" → "/best-chocolate-chip-cookies/"', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'url_has_uppercase'           => array(
				'title'       => __( 'URL contains uppercase', 'technical-site-auditor' ),
				'description' => __( 'URLs should be lowercase to avoid duplicate content.', 'technical-site-auditor' ),
				'why_matters' => __( 'URLs are case-sensitive on many servers. /About-Us and /about-us can be treated as different pages, causing duplicate content. Lowercase URLs are also standard convention.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit the post/page and change the permalink slug to lowercase. After saving, create a 301 redirect from the old uppercase URL to the new lowercase one to preserve any existing links/SEO.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'url_has_special_chars'       => array(
				'title'       => __( 'URL contains special characters', 'technical-site-auditor' ),
				'description' => __( 'Special characters in URLs can cause encoding issues.', 'technical-site-auditor' ),
				/* translators: The percent signs are literal URL encoding examples, not placeholders. */
				'why_matters' => __( 'Special characters (ä, ö, å, ñ, etc.) require URL encoding (%C3%A4), making URLs ugly and error-prone when copied. Some systems may fail to handle encoded URLs correctly.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit the slug and replace special characters with ASCII equivalents: ä→a, ö→o, å→a, ñ→n. WordPress usually does this automatically, but imported content may have issues.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'url_too_deep'                => array(
				'title'       => __( 'URL path too deep', 'technical-site-auditor' ),
				'description' => __( 'Deep URL paths can indicate poor site structure.', 'technical-site-auditor' ),
				'why_matters' => __( 'URLs like /category/subcategory/year/month/post/ suggest content is buried deep in your site hierarchy. Deep content receives less PageRank and may be seen as less important by Google.', 'technical-site-auditor' ),
				/* translators: The percent signs are WordPress permalink tags, not placeholders. */
				'how_to_fix'  => __( 'Simplify your permalink structure. Go to Settings → Permalinks and remove unnecessary elements. Consider flat structures like /%postname%/ instead of /%category%/%postname%/.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'inconsistent_trailing_slash' => array(
				'title'       => __( 'Inconsistent trailing slash', 'technical-site-auditor' ),
				'description' => __( 'URLs should consistently have or not have trailing slashes.', 'technical-site-auditor' ),
				'why_matters' => __( 'example.com/page and example.com/page/ can be seen as different URLs. Inconsistent slashes can cause duplicate content, split link equity, and confuse analytics tracking.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Your permalink structure determines the standard. Check Settings → Permalinks. Set up 301 redirects for the non-canonical version. Most SEO plugins handle this, or add rules to .htaccess.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run URL checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$url    = $context['url'];
		$path   = wp_parse_url( $url, PHP_URL_PATH );

		if ( empty( $path ) ) {
			$path = '/';
		}

		// Check 1: URL length.
		$max_length = $this->threshold( 'max_url_length', 75 );

		if ( strlen( $path ) > $max_length ) {
			$issues[] = $this->create_issue(
				'url_too_long',
				$url,
				array(
					'length' => strlen( $path ),
					'max'    => $max_length,
				)
			);
		}

		// Check 2: Uppercase characters.
		if ( preg_match( '/[A-Z]/', $path ) ) {
			$issues[] = $this->create_issue(
				'url_has_uppercase',
				$url,
				array(
					'correct' => strtolower( $url ),
				)
			);
		}

		// Check 3: Special characters (excluding standard URL chars).
		// Allow: a-z, 0-9, -, _, /, .
		if ( preg_match( '/[^a-z0-9\-\_\/\.]/i', $path ) ) {
			// Find the special characters.
			preg_match_all( '/[^a-z0-9\-\_\/\.]/i', $path, $matches );
			$special_chars = array_unique( $matches[0] );

			$issues[] = $this->create_issue(
				'url_has_special_chars',
				$url,
				array(
					'chars' => implode( '', $special_chars ),
				)
			);
		}

		// Check 4: URL depth.
		$segments  = array_filter( explode( '/', trim( $path, '/' ) ) );
		$max_depth = $this->threshold( 'max_url_depth', 4 );

		if ( count( $segments ) > $max_depth ) {
			$issues[] = $this->create_issue(
				'url_too_deep',
				$url,
				array(
					'depth' => count( $segments ),
					'max'   => $max_depth,
				)
			);
		}

		// Check 5: Trailing slash consistency.
		// Only check on non-file URLs (those without extensions).
		if ( '/' !== $path && ! preg_match( '/\.[a-z0-9]+$/i', $path ) ) {
			$permalink_structure = get_option( 'permalink_structure' );
			$should_have_slash   = substr( $permalink_structure, -1 ) === '/';
			$has_slash           = substr( $path, -1 ) === '/';

			if ( $should_have_slash !== $has_slash ) {
				$issues[] = $this->create_issue(
					'inconsistent_trailing_slash',
					$url,
					array(
						'has_slash'    => $has_slash,
						'should_have'  => $should_have_slash,
						'correct_url'  => $should_have_slash ? trailingslashit( $url ) : untrailingslashit( $url ),
					)
				);
			}
		}

		return $issues;
	}
}
