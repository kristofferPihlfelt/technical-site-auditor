<?php
/**
 * Iframes Checker.
 *
 * Checks for iframe lazy loading, title attribute, and dimensions.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Iframes class.
 *
 * Checks iframe and embed issues.
 */
class WTSA_Checker_Iframes extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'iframes';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Iframes & Embeds', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'iframe_no_lazy'       => array(
				'title'       => __( 'Iframe missing lazy loading', 'technical-site-auditor' ),
				'description' => __( 'Iframes should have loading="lazy" for better performance.', 'technical-site-auditor' ),
				'why_matters' => __( 'Iframes (YouTube videos, maps, embedded content) often load megabytes of data. Without lazy loading, they download immediately even when off-screen, slowing initial page load and wasting bandwidth for users who never scroll down.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add loading="lazy" to iframes. Or manually add the attribute: <iframe loading="lazy" ...>. Note: Don\'t lazy-load iframes that are immediately visible above the fold - only those below.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'lazy_load_iframes',
			),
			'iframe_no_title'      => array(
				'title'       => __( 'Iframe missing title attribute', 'technical-site-auditor' ),
				'description' => __( 'Iframes should have a title for accessibility.', 'technical-site-auditor' ),
				'why_matters' => __( 'Screen readers announce iframes without titles as just "iframe" - useless for blind users who can\'t see what\'s inside. Titles let users know whether to interact with the embed ("YouTube video: Product demo") or skip it.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add a descriptive title attribute to each iframe: <iframe title="Google Map showing store location" ...> or <iframe title="Product demonstration video" ...>. Describe the content\'s purpose, not just "video" or "map".', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'iframe_no_dimensions' => array(
				'title'       => __( 'Iframe missing dimensions', 'technical-site-auditor' ),
				'description' => __( 'Iframes without width/height can cause CLS issues.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without dimensions, browsers don\'t know how much space to reserve. When the iframe loads, it suddenly takes up space, pushing content down (layout shift). This hurts Cumulative Layout Shift (CLS) - a Core Web Vital.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add width and height attributes to iframes: <iframe width="560" height="315" ...>. Use CSS aspect-ratio or padding-bottom trick for responsive iframes. YouTube embeds: 16:9 ratio = width="560" height="315" or aspect-ratio: 16/9.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run iframe checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = $context['xpath'];
		$url    = $context['url'];

		$iframes = $xpath->query( '//iframe' );

		$no_lazy_count = 0;
		$no_lazy_src   = array();
		$no_title_count = 0;
		$no_title_src   = array();
		$no_dims_count = 0;
		$no_dims_src   = array();

		foreach ( $iframes as $iframe ) {
			$src     = $iframe->getAttribute( 'src' );
			$loading = $iframe->getAttribute( 'loading' );
			$title   = $iframe->getAttribute( 'title' );
			$width   = $iframe->getAttribute( 'width' );
			$height  = $iframe->getAttribute( 'height' );

			// Skip iframes without src.
			if ( empty( $src ) ) {
				continue;
			}

			// Check 1: Lazy loading.
			if ( empty( $loading ) || 'lazy' !== $loading ) {
				++$no_lazy_count;
				if ( count( $no_lazy_src ) < 5 ) {
					$no_lazy_src[] = $this->truncate_src( $src );
				}
			}

			// Check 2: Title for accessibility.
			if ( empty( $title ) ) {
				++$no_title_count;
				if ( count( $no_title_src ) < 5 ) {
					$no_title_src[] = $this->truncate_src( $src );
				}
			}

			// Check 3: Dimensions for CLS.
			$style               = $iframe->getAttribute( 'style' );
			$has_style_dimensions = false;

			if ( ! empty( $style ) ) {
				$has_style_dimensions = preg_match( '/width\s*:/', $style ) && preg_match( '/height\s*:/', $style );
			}

			if ( empty( $width ) && empty( $height ) && ! $has_style_dimensions ) {
				++$no_dims_count;
				if ( count( $no_dims_src ) < 5 ) {
					$no_dims_src[] = $this->truncate_src( $src );
				}
			}
		}

		// Create issues.
		if ( $no_lazy_count > 0 ) {
			$issues[] = $this->create_issue(
				'iframe_no_lazy',
				$url,
				array(
					'count'   => $no_lazy_count,
					'iframes' => $no_lazy_src,
				)
			);
		}

		if ( $no_title_count > 0 ) {
			$issues[] = $this->create_issue(
				'iframe_no_title',
				$url,
				array(
					'count'   => $no_title_count,
					'iframes' => $no_title_src,
				)
			);
		}

		if ( $no_dims_count > 0 ) {
			$issues[] = $this->create_issue(
				'iframe_no_dimensions',
				$url,
				array(
					'count'   => $no_dims_count,
					'iframes' => $no_dims_src,
				)
			);
		}

		return $issues;
	}

	/**
	 * Truncate src for display.
	 *
	 * @param string $src Source URL.
	 * @return string Truncated source.
	 */
	private function truncate_src( $src ) {
		if ( strlen( $src ) > 80 ) {
			return substr( $src, 0, 40 ) . '...' . substr( $src, -35 );
		}
		return $src;
	}
}
