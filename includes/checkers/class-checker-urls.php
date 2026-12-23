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
				'description' => __( 'The URL path is longer than the configured limit. Long URLs are harder to read, share and remember; length itself is not a ranking problem.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit the post or page, open the URL/slug field (in the block editor: the Summary panel → URL; in the classic editor: Edit next to the permalink) and shorten the slug to its essential words, for example "/how-to-make-the-best-chocolate-chip-cookies-ever-recipe/" → "/best-chocolate-chip-cookies/". WordPress redirects the old slug of a published post automatically, but add a redirect yourself for pages and for URLs linked from elsewhere. If every post is long because of a date-based permalink structure, consider whether you need the date in the URL (Settings → Permalinks); changing the structure needs redirects for all old URLs.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'url_has_uppercase'           => array(
				'title'       => __( 'URL contains uppercase', 'technical-site-auditor' ),
				'description' => __( 'The URL path contains uppercase letters. WordPress serves case variants of a slug as the same page, so mixed-case links create duplicate URLs.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress never creates uppercase slugs itself, so look for the plugin or import that set it (custom permalink plugins are the usual source). Edit the post or page and change the slug to lowercase, then add a 301 redirect from the old mixed-case URL to the new one (Site Auditor → Tools → Redirects or your redirect plugin) and update internal links that use the old form.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'url_has_special_chars'       => array(
				'title'       => __( 'URL contains problematic characters', 'technical-site-auditor' ),
				'description' => __( 'The URL path contains characters such as spaces, quotes, brackets or ampersands that break easily when links are copied or shared. Letters in any alphabet are fine.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit the post or page and change the slug: replace spaces with hyphens and remove quotes, brackets and other punctuation. WordPress cleans slugs typed in the editor automatically, so these usually come from imports or plugins. Add a 301 redirect from the old URL if it was already published or linked.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'url_too_deep'                => array(
				'title'       => __( 'URL path too deep', 'technical-site-auditor' ),
				'description' => __( 'The URL has more path segments than the configured limit. Depth itself is not a ranking factor, but deep paths often mirror content that is many clicks from the home page.', 'technical-site-auditor' ),
				/* translators: The percent signs are WordPress permalink tags, not placeholders. */
				'how_to_fix'  => __( 'For pages, reduce nesting by giving the page a higher-level parent (Page Attributes → Parent) and link to it from your menus or hub pages. For posts, a structure such as /%postname%/ or /%category%/%postname%/ under Settings → Permalinks is flatter than one with dates. Changing the structure of an existing site changes every URL, so only do it with redirects in place; often it is enough to link deep content from higher-level pages.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'inconsistent_trailing_slash' => array(
				'title'       => __( 'Inconsistent trailing slash', 'technical-site-auditor' ),
				'description' => __( 'This URL does not follow the site\'s trailing-slash convention. WordPress usually 301-redirects the other form for normal posts and pages, so this mostly means a plugin builds its URLs without user_trailingslashit().', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check which plugin or custom code generates this URL (custom post types, archives or links built by hand). It should pass the URL through user_trailingslashit() so it follows Settings → Permalinks. Until that is fixed, make sure the other form redirects with 301 to this one (WordPress does this for most URLs; test with curl -I) and use the canonical form in menus and internal links.', 'technical-site-auditor' ),
				'severity'    => 'notice',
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
		$url    = isset( $context['url'] ) ? (string) $context['url'] : '';
		$path   = wp_parse_url( $url, PHP_URL_PATH );
		$type   = isset( $context['type'] ) ? (string) $context['type'] : '';

		// Page 2+ of an archive inherits its length and depth from the base
		// URL, which is checked on its own.
		$is_paged = ( 'paged' === $type );

		if ( empty( $path ) ) {
			$path = '/';
		}

		// Decode percent-escapes before all checks so encoded characters
		// (e.g. %C3%B6 = ö) are judged on their real value.
		$decoded_path = rawurldecode( $path );

		// Check 1: URL length (measured on the decoded path).
		$max_length  = $this->threshold( 'max_url_length', 75 );
		$path_length = function_exists( 'mb_strlen' ) ? mb_strlen( $decoded_path ) : strlen( $decoded_path );

		if ( ! $is_paged && $path_length > $max_length ) {
			$issues[] = $this->create_issue(
				'url_too_long',
				$url,
				array(
					'length' => $path_length,
					'max'    => $max_length,
				)
			);
		}

		// Check 2: Uppercase characters (on the decoded path, so encoded
		// lowercase letters such as %C3%B6 do not trigger).
		if ( preg_match( '/[A-Z]/', $decoded_path ) ) {
			// Only lowercase the path portion - query values must be preserved.
			$corrected = $url;
			$path_pos  = strpos( $url, $path );

			if ( '' !== $path && false !== $path_pos ) {
				$corrected = substr_replace( $url, strtolower( $path ), $path_pos, strlen( $path ) );
			}

			$issues[] = $this->create_issue(
				'url_has_uppercase',
				$url,
				array(
					'correct' => $corrected,
				)
			);
		}

		// Check 3: Genuinely problematic characters (spaces, quotes,
		// brackets etc.). Letters in any alphabet (\p{L}), digits, and normal
		// URL path characters are fine; percent-escapes were decoded above.
		if ( preg_match( '/[^\p{L}\p{M}\p{N}\-\_\/\.\~]/u', $decoded_path ) ) {
			// Find the special characters.
			preg_match_all( '/[^\p{L}\p{M}\p{N}\-\_\/\.\~]/u', $decoded_path, $matches );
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
		$segments  = array_filter( explode( '/', trim( $decoded_path, '/' ) ) );
		$max_depth = $this->threshold( 'max_url_depth', 4 );

		if ( ! $is_paged && count( $segments ) > $max_depth ) {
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
			$permalink_structure = (string) get_option( 'permalink_structure' );
			$should_have_slash   = '' !== $permalink_structure && '/' === substr( $permalink_structure, -1 );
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
