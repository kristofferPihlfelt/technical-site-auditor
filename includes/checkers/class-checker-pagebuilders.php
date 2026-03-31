<?php
/**
 * Page Builders Checker.
 *
 * Checks for page builder optimization settings.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_PageBuilders class.
 *
 * Checks page builder issues (site-wide).
 */
class WTSA_Checker_PageBuilders extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'pagebuilders';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Page Builders', 'technical-site-auditor' );
	}

	/**
	 * This checker runs once per scan.
	 *
	 * @return bool
	 */
	public function is_per_url() {
		return false;
	}

	/**
	 * Check if this checker is available.
	 *
	 * @return bool True if a page builder is detected.
	 */
	public function is_available() {
		return defined( 'ELEMENTOR_VERSION' ) || defined( 'ET_BUILDER_VERSION' );
	}

	/**
	 * Get issue definitions.
	 *
	 * Only returns definitions for page builders that are actually installed.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		$definitions = array();

		// Elementor-specific definitions (only if Elementor is installed).
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$definitions['elementor_assets_not_optimized'] = array(
				'title'       => __( 'Elementor: Asset loading not optimized', 'technical-site-auditor' ),
				'description' => __( 'Enable improved asset loading in Elementor settings.', 'technical-site-auditor' ),
				'why_matters' => __( 'Elementor\'s improved asset loading reduces unused CSS/JS by only loading widgets that are actually used on each page. Without this, Elementor loads styles for ALL widgets on every page, adding 200-400KB of unused CSS.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to enable optimized asset loading. Or manually: Go to Elementor → Settings → Experiments and enable "Improved Asset Loading". Clear your cache after enabling. This can reduce CSS size by 50-70%.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'elementor_optimize',
			);
			$definitions['elementor_google_fonts_global']  = array(
				'title'       => __( 'Elementor: Google Fonts loaded globally', 'technical-site-auditor' ),
				'description' => __( 'Google Fonts are loaded on all pages, even non-Elementor pages.', 'technical-site-auditor' ),
				'why_matters' => __( 'When Elementor loads Google Fonts globally, even non-Elementor pages (like blog posts using classic editor) download font files they don\'t need. This wastes bandwidth and slows down pages that don\'t use those fonts.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to change Google Fonts loading. Or go to Elementor → Settings → General → Google Fonts and choose "Load only where used" or "Disable" (if using plugin like OMGF to self-host fonts). Self-hosting fonts is fastest.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'elementor_optimize',
			);
			$definitions['elementor_fa_global']            = array(
				'title'       => __( 'Elementor: Font Awesome loaded globally', 'technical-site-auditor' ),
				'description' => __( 'Font Awesome is loaded on all pages.', 'technical-site-auditor' ),
				'why_matters' => __( 'Font Awesome adds 100-300KB of icon fonts/CSS to every page, even if no icons are used. Loading it globally when only a few pages use icons wastes significant bandwidth. Most pages use 0-5 icons but load thousands.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to disable global Font Awesome loading. Or go to Elementor → Settings → Advanced → Load Font Awesome 4 Support and disable it. If you use FA icons, Elementor will still load them where needed. Consider using SVG icons instead.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'elementor_optimize',
			);
		}

		// Divi-specific definitions (only if Divi is installed).
		if ( defined( 'ET_BUILDER_VERSION' ) ) {
			$definitions['divi_static_css_disabled']   = array(
				'title'       => __( 'Divi: Static CSS disabled', 'technical-site-auditor' ),
				'description' => __( 'Enable static CSS generation for better performance.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without static CSS, Divi generates styles dynamically on each page load via PHP. This increases server CPU usage and Time to First Byte (TTFB). Static CSS files are generated once, cached by browsers, and served instantly.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to enable static CSS. Or go to Divi → Theme Options → Builder → Advanced → Static CSS File Generation and turn it ON. Clear your cache. CSS files are now stored in wp-content/et-cache/ for fast loading.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'divi_optimize',
			);
			$definitions['divi_critical_css_disabled'] = array(
				'title'       => __( 'Divi: Critical CSS disabled', 'technical-site-auditor' ),
				'description' => __( 'Enable critical CSS for faster initial render.', 'technical-site-auditor' ),
				'why_matters' => __( 'Critical CSS inlines above-the-fold styles in HTML, allowing content to render before external CSS loads. Without it, users see blank pages while Divi\'s large CSS files download. This directly impacts Largest Contentful Paint (LCP).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to enable critical CSS. Or go to Divi → Theme Options → Builder → Advanced → Critical CSS and turn it ON. Divi will extract critical CSS for each page. Ensure Static CSS is also enabled for best results.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'divi_optimize',
			);
		}

		// Generic page builder definitions (apply if any builder is installed).
		if ( $this->is_available() ) {
			$definitions['pagebuilder_not_used']  = array(
				'title'       => __( 'Page builder installed but not used', 'technical-site-auditor' ),
				'description' => __( 'Page builder is active but no content uses it.', 'technical-site-auditor' ),
				'why_matters' => __( 'Page builders add significant overhead: 200-500KB of CSS/JS, database queries, and admin complexity. If no content uses the builder, you\'re paying this performance cost for nothing. It\'s like paying rent for an empty apartment.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'If you plan to use the builder, no action needed. If not using it, deactivate the plugin to eliminate overhead. Note: Check that no pages are using it first - sometimes builder markup exists but isn\'t obvious. Check post meta for _elementor_edit_mode or similar.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			);
			$definitions['high_dom_complexity'] = array(
				'title'       => __( 'High DOM complexity detected', 'technical-site-auditor' ),
				'description' => __( 'Page builder output has very high DOM node count.', 'technical-site-auditor' ),
				'why_matters' => __( 'Page builders often create deeply nested wrapper divs. Pages with 1500+ DOM nodes slow down JavaScript execution, increase memory usage, and hurt Interaction to Next Paint (INP). Complex DOMs make simple CSS selectors slower.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Simplify page structure: combine sections, remove unnecessary wrappers, use fewer nested containers. Consider Elementor Flexbox containers instead of sections. For complex layouts, sometimes custom code is more efficient than builders. Aim for under 1500 DOM nodes.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			);
		}

		return $definitions;
	}

	/**
	 * Run page builder checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		// Elementor checks.
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$elementor_issues = $this->check_elementor();
			$issues           = array_merge( $issues, $elementor_issues );
		}

		// Divi checks.
		if ( defined( 'ET_BUILDER_VERSION' ) ) {
			$divi_issues = $this->check_divi();
			$issues      = array_merge( $issues, $divi_issues );
		}

		// Check if page builder is installed but not used.
		$unused_issues = $this->check_unused_builders();
		$issues        = array_merge( $issues, $unused_issues );

		return $issues;
	}

	/**
	 * Check Elementor settings.
	 *
	 * @return array Issues found.
	 */
	private function check_elementor() {
		$issues = array();

		// Check improved asset loading experiment.
		$experiments = get_option( 'elementor_experiment-e_optimized_assets_loading' );

		if ( 'active' !== $experiments ) {
			$issues[] = $this->create_issue( 'elementor_assets_not_optimized', home_url() );
		}

		// Check Google Fonts loading.
		$google_fonts = get_option( 'elementor_google_font' );

		if ( '0' !== $google_fonts && 'disabled' !== $google_fonts ) {
			$issues[] = $this->create_issue( 'elementor_google_fonts_global', home_url() );
		}

		// Check Font Awesome loading.
		$fa_loading = get_option( 'elementor_load_fa4_shim' );

		if ( '0' !== $fa_loading && 'inactive' !== $fa_loading ) {
			$issues[] = $this->create_issue( 'elementor_fa_global', home_url() );
		}

		return $issues;
	}

	/**
	 * Check Divi settings.
	 *
	 * @return array Issues found.
	 */
	private function check_divi() {
		$issues = array();

		// Check static CSS.
		if ( function_exists( 'et_get_option' ) ) {
			$static_css = et_get_option( 'et_pb_static_css_file', 'on' );

			if ( 'on' !== $static_css ) {
				$issues[] = $this->create_issue( 'divi_static_css_disabled', home_url() );
			}

			// Check critical CSS (varies by Divi version).
			$critical_css = et_get_option( 'et_pb_critical_css', 'off' );

			if ( 'on' !== $critical_css ) {
				$issues[] = $this->create_issue( 'divi_critical_css_disabled', home_url() );
			}
		}

		return $issues;
	}

	/**
	 * Check for unused page builders.
	 *
	 * @return array Issues found.
	 */
	private function check_unused_builders() {
		$issues = array();
		global $wpdb;

		// Check Elementor.
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$elementor_posts = $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->postmeta}
				WHERE meta_key = '_elementor_edit_mode'
				AND meta_value = 'builder'"
			);

			if ( 0 === (int) $elementor_posts ) {
				$issues[] = $this->create_issue(
					'pagebuilder_not_used',
					home_url(),
					array(
						'builder' => 'Elementor',
					)
				);
			}
		}

		// Check Divi.
		if ( defined( 'ET_BUILDER_VERSION' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$divi_posts = $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->postmeta}
				WHERE meta_key = '_et_pb_use_builder'
				AND meta_value = 'on'"
			);

			if ( 0 === (int) $divi_posts ) {
				$issues[] = $this->create_issue(
					'pagebuilder_not_used',
					home_url(),
					array(
						'builder' => 'Divi',
					)
				);
			}
		}

		return $issues;
	}
}
