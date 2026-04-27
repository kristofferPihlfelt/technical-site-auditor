<?php
/**
 * Assets Checker.
 *
 * Checks for CSS and JavaScript optimization issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Assets class.
 *
 * Checks CSS and JavaScript issues (per-URL).
 */
class WTSA_Checker_Assets extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'assets';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'CSS & JavaScript', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'render_blocking_css'  => array(
				'title'       => __( 'Render-blocking CSS', 'technical-site-auditor' ),
				'description' => __( 'CSS files blocking initial render.', 'technical-site-auditor' ),
				'why_matters' => __( 'Browsers must download and parse all CSS before rendering any content. Multiple render-blocking stylesheets delay First Contentful Paint (FCP). This directly impacts Core Web Vitals and user perception of load speed.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Use a caching plugin (WP Rocket, LiteSpeed Cache) with Critical CSS generation. This inlines above-the-fold CSS and defers the rest. Alternatively, add media="print" onload="this.media=\'all\'" to defer non-critical stylesheets.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'render_blocking_js'   => array(
				'title'       => __( 'Render-blocking JavaScript', 'technical-site-auditor' ),
				'description' => __( 'JavaScript files blocking initial render.', 'technical-site-auditor' ),
				'why_matters' => __( 'Scripts in <head> without defer/async block HTML parsing until downloaded and executed. This delays everything else from loading. A single slow script can add seconds to perceived load time.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add defer attribute to scripts. Or manually add defer to <script> tags. Note: jQuery and jQuery-dependent scripts may need to stay synchronous. Test thoroughly after changes.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'defer_render_blocking_js',
			),
			'too_many_css_files'   => array(
				'title'       => __( 'Too many CSS files', 'technical-site-auditor' ),
				'description' => __( 'Many separate CSS files increase HTTP requests.', 'technical-site-auditor' ),
				'why_matters' => __( 'Each CSS file requires a separate HTTP connection. Even with HTTP/2 multiplexing, many small files create overhead from headers and connection management. Combining files reduces total transfer size and improves caching efficiency.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Use a caching plugin with CSS minification and combination (WP Rocket, Autoptimize, LiteSpeed Cache). These merge multiple CSS files into one. Also audit plugins - each often adds its own stylesheet. Disable unused plugin styles.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'too_many_js_files'    => array(
				'title'       => __( 'Too many JavaScript files', 'technical-site-auditor' ),
				'description' => __( 'Many separate JS files increase HTTP requests.', 'technical-site-auditor' ),
				'why_matters' => __( 'Multiple JavaScript files increase request overhead and complicate dependency management. Each script adds potential parse/compile time. WordPress sites often load 15-30+ scripts, many unused on most pages.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Use Asset CleanUp or Perfmatters to disable scripts on pages that don\'t need them. Combine remaining scripts with Autoptimize or WP Rocket. Check which plugins add scripts - contact forms shouldn\'t load JS sitewide, only on pages with forms.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'large_inline_css'     => array(
				'title'       => __( 'Large inline CSS', 'technical-site-auditor' ),
				'description' => __( 'Excessive inline CSS increases HTML size.', 'technical-site-auditor' ),
				'why_matters' => __( 'Large inline styles bloat every HTML response and cannot be cached separately. Page builders often inline 100KB+ of CSS. This increases Time to First Byte (TTFB) and wastes bandwidth on repeat visits since inline content cannot be browser-cached.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check page builder settings - Elementor and Divi can generate external CSS files instead. Enable "Generate CSS files" in builder settings. For custom themes, move large <style> blocks to external stylesheets that can be cached.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'font_display_missing' => array(
				'title'       => __( 'font-display: swap missing', 'technical-site-auditor' ),
				'description' => __( 'Web fonts should use font-display: swap to prevent FOIT.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without font-display: swap, browsers show invisible text while fonts load (FOIT - Flash of Invisible Text). This can mean 2-3 seconds of blank content. With swap, system fonts display immediately, then swap to web fonts when loaded.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add &display=swap to Google Fonts URLs. For local fonts, add font-display: swap; to your @font-face CSS rules. Modern browsers all support this property.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_font_display_swap',
			),
			'no_preconnect'        => array(
				'title'       => __( 'Missing preconnect hints', 'technical-site-auditor' ),
				'description' => __( 'Add preconnect for external resources like Google Fonts.', 'technical-site-auditor' ),
				'why_matters' => __( 'Preconnect establishes early connections to external domains (DNS + TCP + TLS). For Google Fonts, this saves 100-300ms per font domain. Without preconnect, connection setup happens only when the browser discovers the resource.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add preconnect links. Or manually add to <head>: <link rel="preconnect" href="https://fonts.googleapis.com"> and <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>. The crossorigin attribute is required for font files.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_preconnect_hints',
			),
			'page_html_large'      => array(
				'title'       => __( 'Page HTML is large', 'technical-site-auditor' ),
				'description' => __( 'The HTML document is larger than recommended (over 500 KB).', 'technical-site-auditor' ),
				'why_matters' => __( 'Large HTML increases download time and parsing overhead. Page builders often inline excessive CSS. While not critical, this affects mobile users and slower connections. Aim for under 500 KB of HTML.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check page builder settings for "Generate CSS files" option instead of inline CSS. Remove unused sections and elements. Consider if all that content is necessary on one page.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'page_html_too_large'  => array(
				'title'       => __( 'Page HTML is too large', 'technical-site-auditor' ),
				'description' => __( 'The HTML document size is excessive (over 1 MB), often due to page builder bloat.', 'technical-site-auditor' ),
				'why_matters' => __( 'HTML over 1MB severely impacts performance. Page builders like Divi and Elementor can inline megabytes of CSS into HTML. This hurts Time to First Byte (TTFB), wastes bandwidth, and makes pages slow especially on mobile.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'This needs immediate attention: 1) In Divi: Dashboard → Theme Options → Builder → Enable "Static CSS File Generation". 2) In Elementor: Settings → Advanced → CSS Print Method → External File. 3) Remove unused page builder elements. 4) Split very long pages into multiple pages.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run asset checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$url    = $context['url'];

		// Check for large/oversized HTML (always check this first, even without xpath).
		$html_size    = isset( $context['html_size'] ) ? $context['html_size'] : 0;
		$is_large     = isset( $context['is_large'] ) ? $context['is_large'] : ( $html_size > 500 * 1024 );
		$is_too_large = isset( $context['is_too_large'] ) ? $context['is_too_large'] : ( $html_size > 1024 * 1024 );

		if ( $is_too_large ) {
			// Critical: > 1 MB HTML.
			$size_kb = round( $html_size / 1024 );
			$size_mb = round( $html_size / ( 1024 * 1024 ), 1 );
			$issues[] = $this->create_issue(
				'page_html_too_large',
				$url,
				array(
					'size_bytes' => $html_size,
					'size_kb'    => $size_kb,
					'size_mb'    => $size_mb,
					'message'    => sprintf( 'HTML size: %s MB (%s KB)', $size_mb, number_format( $size_kb ) ),
				)
			);
		} elseif ( $is_large ) {
			// Warning: 500 KB - 1 MB HTML.
			$size_kb = round( $html_size / 1024 );
			$issues[] = $this->create_issue(
				'page_html_large',
				$url,
				array(
					'size_bytes' => $html_size,
					'size_kb'    => $size_kb,
					'message'    => sprintf( 'HTML size: %s KB', number_format( $size_kb ) ),
				)
			);
		}

		// Skip DOM-based checks if xpath is not available (page too large).
		$xpath = isset( $context['xpath'] ) ? $context['xpath'] : null;
		if ( ! $xpath ) {
			return $issues;
		}

		// Check 1: Count CSS files.
		$css_files = $xpath->query( '//link[@rel="stylesheet"]' );
		$max_css   = $this->threshold( 'max_css_files', 10 );

		if ( $css_files->length > $max_css ) {
			$issues[] = $this->create_issue(
				'too_many_css_files',
				$url,
				array(
					'count' => $css_files->length,
					'max'   => $max_css,
				)
			);
		}

		// Check 2: Count JS files.
		$js_files = $xpath->query( '//script[@src]' );
		$max_js   = $this->threshold( 'max_js_files', 15 );

		if ( $js_files->length > $max_js ) {
			$issues[] = $this->create_issue(
				'too_many_js_files',
				$url,
				array(
					'count' => $js_files->length,
					'max'   => $max_js,
				)
			);
		}

		// Check 3: Render-blocking CSS (in head without media query).
		$blocking_css = $xpath->query( '//head//link[@rel="stylesheet" and not(@media) or @media="all"]' );

		if ( $blocking_css->length > 5 ) {
			$stylesheets = array();
			foreach ( $blocking_css as $link ) {
				if ( count( $stylesheets ) < 5 ) {
					$stylesheets[] = $this->truncate_url( $link->getAttribute( 'href' ) );
				}
			}

			$issues[] = $this->create_issue(
				'render_blocking_css',
				$url,
				array(
					'count'       => $blocking_css->length,
					'stylesheets' => $stylesheets,
				)
			);
		}

		// Check 4: Render-blocking JS (in head without defer/async).
		$blocking_js = $xpath->query(
			'//head//script[@src and not(@defer) and not(@async) and not(@type="module")]'
		);

		if ( $blocking_js->length > 0 ) {
			$scripts = array();
			foreach ( $blocking_js as $script ) {
				if ( count( $scripts ) < 5 ) {
					$scripts[] = $this->truncate_url( $script->getAttribute( 'src' ) );
				}
			}

			$issues[] = $this->create_issue(
				'render_blocking_js',
				$url,
				array(
					'count'   => $blocking_js->length,
					'scripts' => $scripts,
				)
			);
		}

		// Check 5: Inline CSS size.
		$inline_styles = $xpath->query( '//style' );
		$total_inline  = 0;

		foreach ( $inline_styles as $style ) {
			$total_inline += strlen( $style->textContent );
		}

		$max_inline = $this->threshold( 'max_inline_css_kb', 100 ) * 1024;

		if ( $total_inline > $max_inline ) {
			$issues[] = $this->create_issue(
				'large_inline_css',
				$url,
				array(
					'size_kb' => round( $total_inline / 1024, 1 ),
					'max_kb'  => $max_inline / 1024,
				)
			);
		}

		// Check 6: Preconnect for Google Fonts.
		$gfonts     = $xpath->query( '//link[contains(@href, "fonts.googleapis.com")]' );
		$preconnect = $xpath->query( '//link[@rel="preconnect"]' );

		if ( $gfonts->length > 0 ) {
			$has_gstatic_preconnect = false;
			$has_gapis_preconnect   = false;

			foreach ( $preconnect as $link ) {
				$href = $link->getAttribute( 'href' );
				if ( strpos( $href, 'fonts.gstatic.com' ) !== false ) {
					$has_gstatic_preconnect = true;
				}
				if ( strpos( $href, 'fonts.googleapis.com' ) !== false ) {
					$has_gapis_preconnect = true;
				}
			}

			$missing = array();
			if ( ! $has_gstatic_preconnect ) {
				$missing[] = 'fonts.gstatic.com';
			}
			if ( ! $has_gapis_preconnect ) {
				$missing[] = 'fonts.googleapis.com';
			}

			if ( ! empty( $missing ) ) {
				$issues[] = $this->create_issue(
					'no_preconnect',
					$url,
					array(
						'resource' => 'Google Fonts',
						'missing'  => $missing,
					)
				);
			}
		}

		return $issues;
	}

	/**
	 * Truncate URL for display - keeps important parts visible.
	 *
	 * Shows: /wp-content/plugins/plugin-name/...filename.ext
	 *
	 * @param string $url URL to truncate.
	 * @return string Truncated URL.
	 */
	private function truncate_url( $url ) {
		// Extract path from full URL.
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! $path ) {
			$path = $url;
		}

		// Remove query string for cleaner display.
		$path = preg_replace( '/\?.*$/', '', $path );

		// If short enough, return as-is.
		if ( strlen( $path ) <= 80 ) {
			return $path;
		}

		// Get filename.
		$filename = basename( $path );
		$dir      = dirname( $path );

		// Try to show plugin/theme name context.
		if ( preg_match( '#/wp-content/(plugins|themes)/([^/]+)/#', $path, $matches ) ) {
			$type = $matches[1];
			$name = $matches[2];
			return "/wp-content/{$type}/{$name}/.../{$filename}";
		}

		// For cache plugins, show cache folder name.
		if ( preg_match( '#/wp-content/(cache|wpo-cache)/([^/]+)/#', $path, $matches ) ) {
			$type = $matches[1];
			$name = $matches[2];
			return "/wp-content/{$type}/{$name}/.../{$filename}";
		}

		// Default: show last part of path.
		$dir_parts = explode( '/', trim( $dir, '/' ) );
		if ( count( $dir_parts ) > 3 ) {
			$shortened_dir = '/' . implode( '/', array_slice( $dir_parts, 0, 3 ) ) . '/...';
		} else {
			$shortened_dir = $dir;
		}

		return $shortened_dir . '/' . $filename;
	}
}
