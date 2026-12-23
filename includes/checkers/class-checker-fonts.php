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
	 * Font CDNs other than Google that benefit from a preconnect hint. Google
	 * is handled by google_fonts_remote (self-host instead of preconnecting).
	 *
	 * @var string[]
	 */
	private static $other_font_hosts = array(
		'fonts.bunny.net',
		'use.typekit.net',
		'p.typekit.net',
		'api.fontshare.com',
		'fast.fonts.net',
		'cloud.typography.com',
	);

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'too_many_font_families'  => array(
				'title'       => __( 'Too many font families', 'technical-site-auditor' ),
				'description' => __( 'Loading many font families increases page weight and delays text rendering. Counted from the Google Fonts URLs found on the page.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Most sites need two families at most: one for headings and one for body text. 1) Block themes: open Appearance → Editor → Styles → Typography and check which fonts are actually used for text, headings, buttons and links; remove the others under Manage fonts (Font Library). 2) Classic themes: check the Customizer typography settings and your page builder\'s global fonts, and remove families used for one heading only. 3) Remove weights and italics you do not use - each one is a separate download. 4) Consider a system font stack for body text, which needs no download at all.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'font_no_display_swap'    => array(
				'title'       => __( 'Google Fonts without a display parameter', 'technical-site-auditor' ),
				'description' => __( 'Google Fonts URLs should include a display parameter (display=swap, optional or fallback) so text is shown in a fallback font while the web font loads.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add &display=swap to each Google Fonts URL listed in the details (any value - swap, optional or fallback - is fine). 1) If the URL comes from your theme or a plugin setting, update the theme or plugin, or paste fresh embed code from fonts.google.com, which includes display=swap by default. 2) If the URL is hard-coded in a template, a Custom HTML block or a header-scripts plugin, edit it there. 3) For an @import inside CSS, edit the stylesheet that contains it. 4) Self-hosted fonts need font-display: swap in each @font-face rule instead. The one-click fix only rewrites Google Fonts stylesheets loaded the WordPress way (wp_enqueue_style); the details say where each URL comes from.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_font_display_swap',
				'collapse'    => true,
			),
			'google_fonts_remote'     => array(
				'title'       => __( 'Google Fonts loaded from Google servers', 'technical-site-auditor' ),
				'description' => __( 'This page loads fonts from fonts.googleapis.com / fonts.gstatic.com. Self-hosting the same fonts is usually a small change with two benefits: one less third-party dependency on the critical path, and no visitor data sent to a third party.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Self-host the fonts. 1) Block themes (WordPress 6.5+): Appearance → Editor → Styles → Typography → Manage fonts lets you install Google Fonts into the Font Library, which downloads the files to wp-content/uploads/fonts and serves them from your own domain; then select those fonts and remove the Google-hosted ones. 2) Classic themes: check the theme or page builder settings for a "load Google Fonts locally" option (many themes and Elementor have one), or use a plugin such as OMGF or Local Google Fonts. 3) By hand: download the woff2 files for the families, weights and styles you use, put them in your child theme, write @font-face rules with font-display: swap, remove the Google Fonts <link> or @import, and remove the preconnect hints to the Google domains. Preload only the one or two faces used above the fold. Until you self-host, preconnect hints to fonts.googleapis.com and fonts.gstatic.com shorten the wait.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'font_preconnect_missing' => array(
				'title'       => __( 'Missing preconnect for font domains', 'technical-site-auditor' ),
				'description' => __( 'Web fonts are loaded from another domain without a preconnect hint, so the browser only starts connecting to that domain once it has found the font stylesheet. Not reported for Google Fonts on a page where self-hosting is already recommended.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add preconnect hints for the font domains listed in the details, as early as possible in <head>: <link rel="preconnect" href="https://fonts.example.com" crossorigin> (font files need crossorigin; a stylesheet host such as fonts.googleapis.com does not). In a theme, print them from a wp_head callback with a low priority number, or return them from the wp_resource_hints filter for the \'preconnect\' relation. Many performance plugins have a "preconnect" field.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_preconnect_hints',
				'collapse'    => true,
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
		$xpath  = isset( $context['xpath'] ) ? $context['xpath'] : null;
		$url    = $context['url'];

		if ( ! $xpath ) {
			return $issues;
		}

		$font_families        = array();
		$missing_display_swap = array();
		$remote_sources       = array();
		$other_hosts_used     = array();

		// Link elements, excluding <noscript>/<template> copies (async font
		// loaders print a <noscript> fallback of the same stylesheet).
		$links = $xpath->query( '//link[@href and not(ancestor::noscript) and not(ancestor::template)]' );

		foreach ( $links as $link ) {
			$href = trim( $link->getAttribute( 'href' ) );
			$rel  = strtolower( trim( $link->getAttribute( 'rel' ) ) );

			// preconnect/dns-prefetch hints are not font loads - counting them
			// would report remote fonts on sites that only kept the hints.
			if ( in_array( $rel, array( 'preconnect', 'dns-prefetch' ), true ) ) {
				continue;
			}

			$host = strtolower( (string) wp_parse_url( $this->absolute( $href ), PHP_URL_HOST ) );

			if ( 'fonts.googleapis.com' === $host && false !== stripos( $href, '/css' ) ) {
				$remote_sources[] = $this->truncate_url( $href );
				$font_families    = array_merge( $font_families, $this->parse_families( $href ) );

				if ( ! $this->has_display_param( $href ) ) {
					// WordPress prints enqueued stylesheets with id="{handle}-css";
					// only those go through style_loader_src, which is what the
					// add_font_display_swap fix filters.
					$id     = $link->getAttribute( 'id' );
					$source = ( '' !== $id && '-css' === substr( $id, -4 ) ) ? 'enqueued' : 'link';

					$missing_display_swap[] = array(
						'url'    => $href,
						'source' => $source,
					);
				}
			} elseif ( 'fonts.gstatic.com' === $host && 'preload' === $rel ) {
				// Preloaded font files served straight from Google's CDN.
				$remote_sources[] = $this->truncate_url( $href );
			} elseif ( in_array( $host, self::$other_font_hosts, true ) ) {
				$other_hosts_used[ $host ] = true;
			}
		}

		// @import (url() and plain string form) and inline @font-face in
		// <style> blocks.
		$styles = $xpath->query( '//style[not(ancestor::noscript) and not(ancestor::template)]' );

		foreach ( $styles as $style ) {
			$css = $style->textContent;

			if ( preg_match_all( '/@import\s+(?:url\(\s*)?[\'"]?((?:https?:)?\/\/fonts\.googleapis\.com\/[^\'")\s;]+)/i', $css, $matches ) ) {
				foreach ( $matches[1] as $import_url ) {
					$import_url = html_entity_decode( $import_url, ENT_QUOTES );

					$remote_sources[] = '@import: ' . $this->truncate_url( $import_url );
					$font_families    = array_merge( $font_families, $this->parse_families( $import_url ) );

					if ( ! $this->has_display_param( $import_url ) ) {
						$missing_display_swap[] = array(
							'url'    => $import_url,
							'source' => '@import',
						);
					}
				}
			}

			// Inline @font-face rules pointing straight at Google's font CDN.
			if ( preg_match_all( '/url\(\s*[\'"]?((?:https?:)?\/\/fonts\.gstatic\.com[^\'")\s]+)/i', $css, $gstatic_matches ) ) {
				foreach ( $gstatic_matches[1] as $gstatic_url ) {
					$remote_sources[] = $this->truncate_url( $gstatic_url );
				}
			}

			foreach ( self::$other_font_hosts as $other_host ) {
				if ( false !== stripos( $css, '//' . $other_host . '/' ) ) {
					$other_hosts_used[ $other_host ] = true;
				}
			}
		}

		// Check 1: Too many font families.
		$unique_families = array_values( array_unique( $font_families ) );
		$max_families    = (int) $this->threshold( 'max_font_families', 3 );

		if ( count( $unique_families ) > $max_families ) {
			$issues[] = $this->create_issue(
				'too_many_font_families',
				$url,
				array(
					'count'    => count( $unique_families ),
					'max'      => $max_families,
					'families' => $unique_families,
					'items'    => $this->label_items( $unique_families ),
				)
			);
		}

		// Check 2: display parameter.
		if ( ! empty( $missing_display_swap ) ) {
			$labels  = array();
			$sources = array();

			foreach ( $missing_display_swap as $entry ) {
				$sources[ $entry['source'] ] = true;

				$labels[] = array(
					'label' => $this->source_label( $entry['source'] ) . ': ' . $this->truncate_url( $entry['url'] ),
					'url'   => preg_match( '#^(https?:)?//#i', $entry['url'] ) ? $entry['url'] : '',
				);
			}

			$details = array(
				'count'   => count( $missing_display_swap ),
				'sources' => array_keys( $sources ),
				'items'   => array_slice( $labels, 0, 50 ),
			);

			// The fix filters style_loader_src, i.e. Google Fonts enqueued
			// through WordPress. Hard-coded links and @import are untouched.
			if ( ! isset( $sources['enqueued'] ) ) {
				$details['fix_type'] = 'guided';
				$details['note']     = __( 'These Google Fonts URLs are hard-coded in the page or imported from CSS, not loaded through wp_enqueue_style(), so the display-swap fix cannot rewrite them. Edit the place they come from.', 'technical-site-auditor' );
			}

			$issues[] = $this->create_issue( 'font_no_display_swap', $url, $details );
		}

		// Check 3: Fonts served from Google rather than self-hosted.
		$remote_sources = array_values( array_unique( $remote_sources ) );
		$google_remote  = ! empty( $remote_sources );

		if ( $google_remote ) {
			$missing_hints = $this->missing_preconnects( $xpath, array( 'fonts.googleapis.com', 'fonts.gstatic.com' ) );

			$issues[] = $this->create_issue(
				'google_fonts_remote',
				$url,
				array(
					'count'              => count( $remote_sources ),
					'sources'            => array_slice( $remote_sources, 0, 5 ),
					'families'           => array_slice( $unique_families, 0, 10 ),
					'items'              => $this->label_items( array_slice( $remote_sources, 0, 50 ) ),
					'missing_preconnect' => $missing_hints,
				)
			);
		}

		// Check 4: Preconnect. For Google Fonts the advice is to self-host
		// (google_fonts_remote, which also lists the missing hints), and
		// telling the same page to add preconnects to Google AND remove them
		// contradicted itself - so only other font CDNs are reported here.
		if ( ! empty( $other_hosts_used ) ) {
			$missing = $this->missing_preconnects( $xpath, array_keys( $other_hosts_used ) );

			if ( ! empty( $missing ) ) {
				$issues[] = $this->create_issue(
					'font_preconnect_missing',
					$url,
					array(
						// add_preconnect_hints reads these hosts from the latest
						// scan, so the issue stays auto (3.3).
						'missing' => $missing,
						'items'   => $this->label_items( $missing ),
					)
				);
			}
		}

		return $issues;
	}

	/**
	 * Font family names from a Google Fonts stylesheet URL.
	 *
	 * Handles both APIs after URL-decoding (themes often encode ':' and '|'
	 * as %3A and %7C, which used to make "Roboto%3A400%2C700%7COpen" one
	 * family): css2 repeats the parameter (family=Roboto:wght@400;700&
	 * family=Open+Sans) and css v1 separates families with '|'
	 * (family=Roboto:400,700|Open+Sans).
	 *
	 * @param string $font_url Google Fonts URL.
	 * @return string[] Family names.
	 */
	private function parse_families( $font_url ) {
		$font_url = html_entity_decode( (string) $font_url, ENT_QUOTES );
		$query    = (string) wp_parse_url( $this->absolute( $font_url ), PHP_URL_QUERY );
		$families = array();

		if ( '' === $query ) {
			return $families;
		}

		foreach ( explode( '&', $query ) as $pair ) {
			if ( 0 !== stripos( $pair, 'family=' ) ) {
				continue;
			}

			// urldecode() also turns '+' into a space.
			$value = urldecode( substr( $pair, 7 ) );

			foreach ( explode( '|', $value ) as $single ) {
				$name = trim( (string) preg_replace( '/:.*$/', '', $single ) );

				if ( '' !== $name ) {
					$families[] = $name;
				}
			}
		}

		return $families;
	}

	/**
	 * Whether a Google Fonts URL carries a display parameter (any value).
	 *
	 * @param string $font_url Google Fonts URL.
	 * @return bool True when display= is present.
	 */
	private function has_display_param( $font_url ) {
		$decoded = urldecode( html_entity_decode( (string) $font_url, ENT_QUOTES ) );

		return (bool) preg_match( '/[?&]display=[a-z]+/i', $decoded );
	}

	/**
	 * Hosts from the list that have neither a preconnect nor a dns-prefetch
	 * hint on the page.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string[] $hosts Hosts to look for.
	 * @return string[] Hosts without a hint.
	 */
	private function missing_preconnects( $xpath, $hosts ) {
		$missing = array();

		foreach ( $hosts as $host ) {
			$hints = $xpath->query( '//link[(@rel="preconnect" or @rel="dns-prefetch") and contains(@href, "' . $host . '")]' );

			if ( ! $hints || 0 === $hints->length ) {
				$missing[] = $host;
			}
		}

		return $missing;
	}

	/**
	 * Human label for where a font URL came from.
	 *
	 * @param string $source 'enqueued', 'link' or '@import'.
	 * @return string Label.
	 */
	private function source_label( $source ) {
		switch ( $source ) {
			case 'enqueued':
				return __( 'Enqueued stylesheet', 'technical-site-auditor' );
			case '@import':
				return __( '@import in CSS', 'technical-site-auditor' );
			default:
				return __( 'Hard-coded <link>', 'technical-site-auditor' );
		}
	}

	/**
	 * Plain strings to the generic 'items' list.
	 *
	 * @param string[] $labels Labels.
	 * @return array List of array( 'label' => string, 'url' => '' ).
	 */
	private function label_items( $labels ) {
		$items = array();

		foreach ( array_slice( array_values( $labels ), 0, 50 ) as $label ) {
			$items[] = array(
				'label' => (string) $label,
				'url'   => '',
			);
		}

		return $items;
	}

	/**
	 * Give a protocol-relative URL a scheme so wp_parse_url() reads its host.
	 *
	 * @param string $url URL.
	 * @return string URL.
	 */
	private function absolute( $url ) {
		return 0 === strpos( $url, '//' ) ? 'https:' . $url : $url;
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
