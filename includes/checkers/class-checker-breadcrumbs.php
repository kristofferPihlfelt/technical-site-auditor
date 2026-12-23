<?php
/**
 * Breadcrumbs Checker.
 *
 * Checks if breadcrumbs are present on pages.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Breadcrumbs class.
 *
 * Checks breadcrumb implementation (per-URL).
 */
class WTSA_Checker_Breadcrumbs extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'breadcrumbs';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Breadcrumbs', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'breadcrumbs_missing'      => array(
				'title'       => __( 'Breadcrumbs missing', 'technical-site-auditor' ),
				'description' => __( 'No breadcrumb trail was detected on this page, neither as BreadcrumbList structured data nor as common breadcrumb markup. Breadcrumbs help visitors see where they are and give search engines the page hierarchy.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Turn on the breadcrumbs of the SEO plugin you already use and place them in the template. 1) Yoast SEO: Yoast SEO → Settings → Advanced → Breadcrumbs → enable; Rank Math: Rank Math SEO → General Settings → Breadcrumbs → enable; All in One SEO: All in One SEO → General Settings → Breadcrumbs. 2) Block themes: open Appearance → Editor → Templates (or the Header template part), and insert the plugin\'s breadcrumbs block above the title (WooCommerce product and shop templates can use the "Store Breadcrumbs" block). 3) Classic themes: use the theme\'s breadcrumb option if it has one, otherwise add the plugin\'s template function (for example yoast_breadcrumb() or rank_math_the_breadcrumbs()) to a child theme template. A small site with only a few top-level pages can do without breadcrumbs.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
				// page_type used to split the group (post / page / product); no
				// detail is part of the fingerprint, so a site without breadcrumbs
				// is one row. ('collapse_group' is deliberately never set.)
				'collapse_keys' => array( 'collapse_group' ),
			),
			'breadcrumbs_no_schema'    => array(
				'title'       => __( 'Breadcrumbs without structured data', 'technical-site-auditor' ),
				'description' => __( 'A breadcrumb trail is shown, but the page has no BreadcrumbList structured data (JSON-LD or microdata), so search engines get the trail only as plain links.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Use breadcrumbs that output BreadcrumbList data. The breadcrumbs of Yoast SEO, Rank Math, All in One SEO, SEOPress and Breadcrumb NavXT do; if the visible trail comes from the theme or a page builder, either switch to the SEO plugin\'s breadcrumbs (and turn the theme\'s off so only one trail shows) or enable the builder\'s "schema" option for its breadcrumb widget. Check the result with Google\'s Rich Results Test.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'breadcrumbs_home_missing' => array(
				'title'       => __( 'Breadcrumbs do not start at the homepage', 'technical-site-auditor' ),
				'description' => __( 'The breadcrumb trail does not begin with a link to the homepage.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Enable the homepage item in your breadcrumb settings. Yoast SEO: Yoast SEO → Settings → Advanced → Breadcrumbs, set "Anchor text for the homepage". Rank Math: Rank Math SEO → General Settings → Breadcrumbs → "Show Homepage Link". All in One SEO: General Settings → Breadcrumbs → "Show homepage link". Breadcrumb NavXT: Settings → Breadcrumb NavXT → General → "Place the home page in the breadcrumb trail". For theme or builder breadcrumbs, look for a "show home" option in their settings.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
		);
	}

	/**
	 * Run breadcrumbs checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = isset( $context['xpath'] ) ? $context['xpath'] : null;
		$url    = isset( $context['url'] ) ? $context['url'] : '';

		if ( ! $xpath instanceof DOMXPath || '' === $url ) {
			return $issues;
		}

		// Skip homepage - breadcrumbs not typically needed there.
		if ( $this->is_homepage( $url ) ) {
			return $issues;
		}

		// Look for common breadcrumb patterns.
		$breadcrumbs = $this->find_breadcrumbs( $xpath, $url );

		// Check 1: No breadcrumbs found. A truncated document cannot prove
		// absence.
		if ( ! $breadcrumbs['found'] ) {
			if ( ! empty( $context['html_truncated'] ) ) {
				return $issues;
			}

			$issues[] = $this->create_issue(
				'breadcrumbs_missing',
				$url,
				array(
					'page_type' => $this->get_page_type( $url ),
				)
			);
			return $issues; // No point checking further.
		}

		// Check 2: Breadcrumbs without schema markup.
		if ( ! $breadcrumbs['has_schema'] ) {
			$issues[] = $this->create_issue(
				'breadcrumbs_no_schema',
				$url,
				array(
					'selector' => $breadcrumbs['selector'],
				)
			);
		}

		// Check 3: Breadcrumbs missing home link.
		if ( ! $breadcrumbs['has_home'] ) {
			$issues[] = $this->create_issue(
				'breadcrumbs_home_missing',
				$url
			);
		}

		return $issues;
	}

	/**
	 * Find breadcrumbs in the page.
	 *
	 * @param DOMXPath $xpath XPath object.
	 * @param string   $url   Page URL (base for relative links).
	 * @return array Breadcrumb info.
	 */
	private function find_breadcrumbs( $xpath, $url = '' ) {
		$result = array(
			'found'      => false,
			'has_schema' => false,
			'has_home'   => false,
			'selector'   => '',
		);

		$home = $this->normalize_url_for_compare( home_url( '/' ) );

		// JSON-LD BreadcrumbList.
		foreach ( $xpath->query( '//script[@type="application/ld+json"]' ) as $node ) {
			$json = $node->textContent;
			if ( false !== strpos( $json, 'BreadcrumbList' ) ) {
				$result['found']      = true;
				$result['has_schema'] = true;
				$result['selector']   = 'JSON-LD';
				$result['has_home']   = $this->breadcrumb_json_starts_at_home( $json );
				return $result;
			}
		}

		// Microdata BreadcrumbList: compare the first ListItem's item URL.
		$microdata = $xpath->query( '//*[@itemtype="https://schema.org/BreadcrumbList" or @itemtype="http://schema.org/BreadcrumbList"]' );
		if ( $microdata && $microdata->length > 0 ) {
			$node                 = $microdata->item( 0 );
			$result['found']      = true;
			$result['has_schema'] = true;
			$result['selector']   = 'Microdata';

			$first = $xpath->query( './/*[@itemprop="itemListElement"]', $node )->item( 0 );
			$scope = $first ? $first : $node;
			$item  = $xpath->query( './/*[@itemprop="item"]', $scope )->item( 0 );

			if ( $item ) {
				$href = $item->getAttribute( 'href' );
				if ( '' === $href ) {
					$href = $item->getAttribute( 'itemid' );
				}
				if ( '' === $href ) {
					$href = $item->getAttribute( 'content' );
				}
				$result['has_home'] = $this->is_home_href( $href, $url, $home );
			}

			return $result;
		}

		// Visible breadcrumb markup. Class names are matched as whole tokens
		// (a body class such as "has-breadcrumbs" or a wrapper called
		// "breadcrumb-wrapper-outer" around the whole page must not count),
		// and the page skeleton (html, body, main) is never a breadcrumb.
		$skeleton = 'not(self::html) and not(self::body) and not(self::main) and not(self::header) and not(self::footer)';
		$tokens   = array( 'breadcrumb', 'breadcrumbs', 'woocommerce-breadcrumb', 'wp-block-woocommerce-breadcrumbs', 'rank-math-breadcrumb', 'yoast-breadcrumbs', 'aioseo-breadcrumbs', 'breadcrumb-trail', 'breadcrumbs-wrapper', 'seopress-breadcrumb', 'et_pb_breadcrumbs', 'elementor-breadcrumbs' );
		$parts    = array();

		foreach ( $tokens as $token ) {
			$parts[] = 'contains(concat(" ", normalize-space(@class), " "), " ' . $token . ' ")';
		}

		$common_selectors = array(
			'//nav[contains(translate(@aria-label, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "breadcrumb")]',
			'//*[(' . implode( ' or ', $parts ) . ') and ' . $skeleton . ']',
			'//*[(@id="breadcrumbs" or @id="breadcrumb") and ' . $skeleton . ']',
		);

		foreach ( $common_selectors as $selector ) {
			$nodes = $xpath->query( $selector );

			if ( ! $nodes || 0 === $nodes->length ) {
				continue;
			}

			$breadcrumb_node = $nodes->item( 0 );
			$links           = $xpath->query( './/a[@href]', $breadcrumb_node );

			// A real trail has a handful of links; a container with dozens
			// is a wrapper or a menu, not a breadcrumb.
			if ( $links->length > 12 ) {
				continue;
			}

			if ( $links->length >= 1 ) {
				$text = $breadcrumb_node->textContent;

				// One link only counts when a separator shows it is a trail.
				if ( 1 === $links->length && ! preg_match( '#\s[»›/>|]\s#u', $text ) && 0 === $xpath->query( './/li', $breadcrumb_node )->length ) {
					continue;
				}

				$result['found']    = true;
				$result['selector'] = $selector;

				foreach ( $links as $link ) {
					if ( $this->is_home_href( $link->getAttribute( 'href' ), $url, $home ) ) {
						$result['has_home'] = true;
						break;
					}
				}

				return $result;
			}
		}

		return $result;
	}

	/**
	 * Whether an href points at the homepage.
	 *
	 * @param string $href Link target (absolute or relative).
	 * @param string $base Page URL for relative links.
	 * @param string $home Normalized home URL.
	 * @return bool
	 */
	private function is_home_href( $href, $base, $home ) {
		$href = trim( (string) $href );

		if ( '' === $href ) {
			return false;
		}

		return $this->normalize_url_for_compare( $this->normalize_url( $href, $base ) ) === $home;
	}

	/**
	 * Check whether BreadcrumbList JSON-LD starts with the homepage.
	 *
	 * Decodes the JSON, locates BreadcrumbList node(s) (top level, arrays and
	 * @graph are supported) and checks whether the first itemListElement's
	 * item URL equals the home URL.
	 *
	 * @param string $json Raw JSON-LD string.
	 * @return bool True if the first breadcrumb item is the homepage.
	 */
	private function breadcrumb_json_starts_at_home( $json ) {
		$data = json_decode( $json, true );

		if ( null === $data ) {
			// Undecodable JSON - fall back to a conservative string check.
			return strpos( $json, '"Home"' ) !== false || strpos( $json, '"Hem"' ) !== false;
		}

		$lists = array();
		$this->collect_breadcrumb_lists( $data, $lists );

		if ( empty( $lists ) ) {
			return false;
		}

		$home = $this->normalize_url_for_compare( home_url() );

		foreach ( $lists as $list ) {
			if ( empty( $list['itemListElement'] ) || ! is_array( $list['itemListElement'] ) ) {
				continue;
			}

			$first = reset( $list['itemListElement'] );
			if ( ! is_array( $first ) ) {
				continue;
			}

			$item_url = '';
			if ( isset( $first['item'] ) ) {
				if ( is_string( $first['item'] ) ) {
					$item_url = $first['item'];
				} elseif ( is_array( $first['item'] ) && isset( $first['item']['@id'] ) ) {
					$item_url = $first['item']['@id'];
				}
			} elseif ( isset( $first['@id'] ) && is_string( $first['@id'] ) ) {
				$item_url = $first['@id'];
			}

			if ( ! empty( $item_url ) && $this->normalize_url_for_compare( $item_url ) === $home ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Recursively collect BreadcrumbList nodes from decoded JSON-LD data.
	 *
	 * @param mixed $data  Decoded JSON-LD data.
	 * @param array $lists Found BreadcrumbList nodes (by reference).
	 * @return void
	 */
	private function collect_breadcrumb_lists( $data, &$lists ) {
		if ( ! is_array( $data ) ) {
			return;
		}

		$type = isset( $data['@type'] ) ? $data['@type'] : null;
		if ( 'BreadcrumbList' === $type || ( is_array( $type ) && in_array( 'BreadcrumbList', $type, true ) ) ) {
			$lists[] = $data;
			return;
		}

		foreach ( $data as $key => $value ) {
			// Only recurse into arrays (numeric lists and @graph etc.).
			if ( is_array( $value ) && 'itemListElement' !== $key ) {
				$this->collect_breadcrumb_lists( $value, $lists );
			}
		}
	}

	/**
	 * Normalize a URL for loose comparison (scheme, www and trailing slash).
	 *
	 * @param string $url URL to normalize.
	 * @return string Normalized URL.
	 */
	private function normalize_url_for_compare( $url ) {
		$url = strtolower( trim( (string) $url ) );
		$url = preg_replace( '#[?\#].*$#', '', $url );
		$url = preg_replace( '#^(?:https?:)?//#', '', $url );
		$url = preg_replace( '#^www\.#', '', $url );
		$url = preg_replace( '#/index\.php$#', '', $url );

		return untrailingslashit( $url );
	}

	/**
	 * Check if URL is homepage.
	 *
	 * @param string $url URL to check.
	 * @return bool
	 */
	private function is_homepage( $url ) {
		return $this->normalize_url_for_compare( $url ) === $this->normalize_url_for_compare( home_url() );
	}

	/**
	 * Get page type for context.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function get_page_type( $url ) {
		// Try to determine page type from URL structure.
		$path = wp_parse_url( $url, PHP_URL_PATH );

		if ( empty( $path ) || $path === '/' ) {
			return 'homepage';
		}

		if ( preg_match( '#/category/|/tag/#', $path ) ) {
			return 'archive';
		}

		if ( preg_match( '#/product/|/shop/#', $path ) ) {
			return 'product';
		}

		if ( preg_match( '#/\d{4}/\d{2}/#', $path ) ) {
			return 'post';
		}

		return 'page';
	}
}
