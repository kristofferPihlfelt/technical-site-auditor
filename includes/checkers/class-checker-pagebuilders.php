<?php
/**
 * Page Builders Checker.
 *
 * Checks Elementor and Divi settings that affect front-end performance, and
 * page builders that are active but not used by any published content.
 *
 * Third-party option keys used here (verify when the builders change):
 * - Elementor: elementor_google_font ('1' default = load, '0' = off),
 *   elementor_local_google_fonts ('1' = load from this server),
 *   elementor_font_display ('auto' default, 'swap', ...),
 *   elementor_css_print_method ('external' default, 'internal').
 * - Divi: et_pb_static_css_file and the critical CSS switch (et_critical_css
 *   in Divi 4.10+, et_pb_critical_css in older notes) in the theme options.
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
		return $this->build_definitions( defined( 'ELEMENTOR_VERSION' ), defined( 'ET_BUILDER_VERSION' ), $this->is_available() );
	}

	/**
	 * Every page-builder definition, whether or not the builder is installed.
	 *
	 * For catalogue-level consumers (WTSA_Fix_Registry::validate_mappings(),
	 * the build catalogue): elementor_optimize and divi_optimize claim slugs
	 * that get_issue_definitions() only defines on sites with that builder.
	 *
	 * @since 3.3.0
	 *
	 * @return array
	 */
	public function get_all_issue_definitions() {
		return $this->build_definitions( true, true, true );
	}

	/**
	 * Build the definitions for the given builders.
	 *
	 * @param bool $elementor Include the Elementor definitions.
	 * @param bool $divi      Include the Divi definitions.
	 * @param bool $any       Include the generic page-builder definitions.
	 * @return array
	 */
	private function build_definitions( $elementor, $divi, $any ) {
		$definitions = array();

		// Elementor-specific definitions (only if Elementor is installed).
		if ( $elementor ) {
			$definitions['elementor_google_fonts_global'] = array(
				'title'       => __( 'Elementor: Google Fonts loaded from Google\'s servers', 'technical-site-auditor' ),
				'description' => __( 'Elementor loads the Google Fonts used in your designs from fonts.googleapis.com, so visitors\' browsers connect to Google on pages that use them, and "Load Google Fonts Locally" is off.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) Go to Elementor → Settings → Performance and switch "Load Google Fonts Locally" on (Elementor 3.12 and later), then regenerate files under Elementor → Tools → "Regenerate CSS & Data" and clear your page cache. Elementor then serves the fonts from your own server. 2) If your Elementor version lacks that option, either update Elementor, or set Elementor → Settings → Advanced → "Google Fonts" to Disable and load the fonts yourself (for example through a font plugin or by uploading them as Custom Fonts). Disabling without a replacement makes texts fall back to system fonts. 3) Check the theme and other plugins too - they can load Google Fonts independently of Elementor.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			);
			$definitions['elementor_font_display_not_swap'] = array(
				'title'       => __( 'Elementor: Google Fonts without font-display: swap', 'technical-site-auditor' ),
				'description' => __( 'Elementor\'s "Google Fonts Load" (font-display) setting is not "Swap", so browsers may hide text until the web font has downloaded.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Elementor → Settings → Advanced and set "Google Fonts Load" to "Swap" (text shows immediately in a fallback font and switches when the font arrives; "Optional" and "Fallback" are also fine). Save, then go to Elementor → Tools → "Regenerate CSS & Data" and clear your page cache.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'elementor_optimize',
			);
			$definitions['elementor_css_print_inline'] = array(
				'title'       => __( 'Elementor: CSS printed inline', 'technical-site-auditor' ),
				'description' => __( 'Elementor\'s "CSS Print Method" is set to "Internal Embedding", so each page carries its Elementor CSS inline instead of in cacheable files.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Elementor → Settings → Performance (Advanced in older versions) and set "CSS Print Method" to "External File", which is Elementor\'s default. Save, regenerate files under Elementor → Tools → "Regenerate CSS & Data" and clear your page cache. Keep "Internal Embedding" only if your host does not allow Elementor to write files to wp-content/uploads/elementor/css/.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'elementor_optimize',
			);
		}

		// Divi-specific definitions (only if Divi is installed).
		if ( $divi ) {
			$definitions['divi_static_css_disabled']   = array(
				'title'       => __( 'Divi: Static CSS file generation disabled', 'technical-site-auditor' ),
				'description' => __( 'Divi builds its page CSS on every request instead of writing it to cached static files.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Divi → Theme Options → Builder → Advanced and switch "Static CSS File Generation" on. Save, then click "Clear" next to it (or Divi → Theme Options → Builder → Advanced → Static CSS File Generation → Clear) and clear your page cache. The files are written to wp-content/et-cache/, which must be writable.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'divi_optimize',
			);
			$definitions['divi_critical_css_disabled'] = array(
				'title'       => __( 'Divi: Critical CSS disabled', 'technical-site-auditor' ),
				'description' => __( 'Divi\'s Critical CSS feature is off, so the full Divi stylesheet must download before the page is drawn.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Divi → Theme Options → General → Performance and switch "Critical CSS" on (available since Divi 4.10). Save, clear Divi\'s static CSS (Builder → Advanced → Static CSS File Generation → Clear) and your page cache, then check a few pages for layout shifts. If a caching or optimization plugin generates critical CSS too, keep only one of them.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			);
		}

		// Generic page builder definitions (apply if any builder is installed).
		if ( $any ) {
			$definitions['pagebuilder_not_used'] = array(
				'title'       => __( 'Page builder active but not used', 'technical-site-auditor' ),
				'description' => __( 'A page builder plugin is active, but no published post, page or template is built with it.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'If you plan to use the builder, leave it. Otherwise: 1) check drafts and private pages too - the check only counts published content; 2) for Elementor, also check Templates → Theme Builder for headers or footers in use; 3) deactivate the builder plugin under Plugins → Installed Plugins and look at a few pages; 4) delete it when nothing changed. When the builder is part of your theme (the Divi or Extra theme), it can only be removed by switching themes, so this is not reported for them.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			);
		}

		return $definitions;
	}

	/**
	 * Run the settings-based page builder checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$issues = array_merge( $issues, $this->check_elementor_settings() );
		}

		if ( defined( 'ET_BUILDER_VERSION' ) ) {
			$issues = array_merge( $issues, $this->check_divi() );
		}

		return array_merge( $issues, $this->check_unused_builders() );
	}

	/**
	 * Site-wide pass: Elementor Google Fonts, decided from the homepage the
	 * scanner fetched where possible.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues found.
	 */
	public function check_site_wide( $context ) {
		if ( ! defined( 'ELEMENTOR_VERSION' ) || ! $this->elementor_loads_google_fonts() ) {
			return array();
		}

		if ( get_option( 'elementor_local_google_fonts' ) ) {
			return array();
		}

		$html    = ( is_array( $context ) && isset( $context['home_html'] ) ) ? (string) $context['home_html'] : '';
		$details = array();

		if ( '' !== $html ) {
			// Elementor enqueues remote Google Fonts with the handle
			// "google-fonts-N" (id="google-fonts-N-css").
			if ( ! preg_match( '/<link[^>]+id=["\']google-fonts-\d+-css["\'][^>]+fonts\.googleapis\.com|<link[^>]+fonts\.googleapis\.com[^>]+id=["\']google-fonts-\d+-css["\']/i', $html ) ) {
				return array();
			}
			$details['evidence'] = __( 'Elementor\'s Google Fonts stylesheet (fonts.googleapis.com) is loaded on the homepage.', 'technical-site-auditor' );
		} else {
			$details['evidence'] = __( 'Based on Elementor\'s settings; the homepage could not be inspected.', 'technical-site-auditor' );
		}

		return array( $this->create_issue( 'elementor_google_fonts_global', home_url( '/' ), $details ) );
	}

	/**
	 * Whether Elementor's Google Fonts setting allows loading Google Fonts.
	 *
	 * The option is unset until the settings page is saved; unset means the
	 * default, which is to load them.
	 *
	 * @return bool
	 */
	private function elementor_loads_google_fonts() {
		$value = get_option( 'elementor_google_font', '1' );

		return ! in_array( (string) $value, array( '0', 'disabled', '' ), true ) || false === $value;
	}

	/**
	 * Elementor settings the elementor_optimize fix changes.
	 *
	 * @return array Issues found.
	 */
	private function check_elementor_settings() {
		$issues = array();

		if ( $this->elementor_loads_google_fonts() ) {
			$display = (string) get_option( 'elementor_font_display', 'auto' );

			if ( ! in_array( $display, array( 'swap', 'optional', 'fallback' ), true ) ) {
				$issues[] = $this->create_issue(
					'elementor_font_display_not_swap',
					home_url( '/' ),
					array(
						'current' => '' === $display ? 'auto' : $display,
					)
				);
			}
		}

		if ( 'internal' === get_option( 'elementor_css_print_method' ) ) {
			$issues[] = $this->create_issue( 'elementor_css_print_inline', home_url( '/' ) );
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

		if ( ! function_exists( 'et_get_option' ) ) {
			return $issues;
		}

		if ( 'on' !== et_get_option( 'et_pb_static_css_file', 'on' ) ) {
			$issues[] = $this->create_issue( 'divi_static_css_disabled', home_url( '/' ) );
		}

		// Critical CSS is on by default since Divi 4.10, so an unset option
		// counts as enabled. Only an explicit 'off' under either known key
		// is reported (the key is not verified against Divi 5).
		$critical_off = false;
		foreach ( array( 'et_critical_css', 'et_pb_critical_css' ) as $key ) {
			if ( 'off' === et_get_option( $key, 'on' ) ) {
				$critical_off = true;
				break;
			}
		}

		if ( $critical_off ) {
			$issues[] = $this->create_issue( 'divi_critical_css_disabled', home_url( '/' ) );
		}

		return $issues;
	}

	/**
	 * Check for active page builders no published content uses.
	 *
	 * One issue lists every unused builder. Only published content counts;
	 * revisions, drafts and trashed posts do not.
	 *
	 * @return array Issues found.
	 */
	private function check_unused_builders() {
		global $wpdb;

		$unused = array();

		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$used = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_edit_mode' AND m.meta_value = 'builder'
				LEFT JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = '_elementor_template_type'
				WHERE p.post_status = 'publish'
				AND p.post_type <> 'revision'
				AND ( t.meta_value IS NULL OR t.meta_value <> 'kit' )"
			);

			if ( 0 === $used ) {
				$unused[] = array(
					'label' => 'Elementor',
					'url'   => admin_url( 'plugins.php?plugin_status=active' ),
				);
			}
		}

		// Divi as a theme (Divi, Extra) cannot be removed separately; only
		// the Divi Builder plugin is reported.
		$template = strtolower( (string) get_template() );
		if ( defined( 'ET_BUILDER_VERSION' ) && ! in_array( $template, array( 'divi', 'extra' ), true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$used = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_et_pb_use_builder' AND m.meta_value = 'on'
				WHERE p.post_status = 'publish'
				AND p.post_type <> 'revision'"
			);

			if ( 0 === $used ) {
				$unused[] = array(
					'label' => 'Divi Builder',
					'url'   => admin_url( 'plugins.php?plugin_status=active' ),
				);
			}
		}

		if ( empty( $unused ) ) {
			return array();
		}

		return array(
			$this->create_issue(
				'pagebuilder_not_used',
				home_url( '/' ),
				array(
					'builder' => implode( ', ', wp_list_pluck( $unused, 'label' ) ),
					'count'   => count( $unused ),
					'items'   => $unused,
				)
			),
		);
	}
}
