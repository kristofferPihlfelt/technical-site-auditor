<?php
/**
 * Schema Checker.
 *
 * Checks for JSON-LD schema markup issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Schema class.
 *
 * Checks structured data / schema.org issues.
 */
class WTSA_Checker_Schema extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'schema';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Schema / Structured Data', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'missing_organization_schema' => array(
				'title'       => __( 'Missing Organization schema', 'technical-site-auditor' ),
				'description' => __( 'Site should have Organization or LocalBusiness schema for brand identity.', 'technical-site-auditor' ),
				'why_matters' => __( 'Organization schema helps Google understand your brand, display your logo in search results, and populate Knowledge Panels. Without it, Google may not correctly identify your business entity.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Configure Organization schema in your SEO plugin (Yoast → Search Appearance → Organizations, or Rank Math → Titles & Meta → Local SEO). Add your logo, name, and social profiles.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_breadcrumb_schema'   => array(
				'title'       => __( 'Missing BreadcrumbList schema', 'technical-site-auditor' ),
				'description' => __( 'Pages should have breadcrumb schema for better navigation in search results.', 'technical-site-auditor' ),
				'why_matters' => __( 'Breadcrumb schema can appear in search results, showing users the page hierarchy (Home > Category > Post). This improves click-through rates by giving context before users click.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Enable breadcrumbs in your SEO plugin (Yoast → Search Appearance → Breadcrumbs → Enable). Your theme may need to call yoast_breadcrumb() or rank_math_the_breadcrumbs() to display them.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'schema_syntax_error'         => array(
				'title'       => __( 'Schema JSON syntax error', 'technical-site-auditor' ),
				'description' => __( 'JSON-LD markup has syntax errors and may not be parsed correctly.', 'technical-site-auditor' ),
				'why_matters' => __( 'Invalid JSON means search engines can\'t read your structured data at all. You get zero benefit from schema that doesn\'t parse. Google Search Console will show structured data errors.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Find the broken schema in your page source (search for "application/ld+json"). Check for missing commas, unclosed brackets, or unescaped quotes. Use Google\'s Rich Results Test to validate.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'schema_validation_error'     => array(
				'title'       => __( 'Schema missing required fields', 'technical-site-auditor' ),
				'description' => __( 'Schema is present but missing required or recommended fields.', 'technical-site-auditor' ),
				'why_matters' => __( 'Incomplete schema may not qualify for rich results. For example, Article schema needs headline, datePublished, and author to be eligible for article carousels and rich snippets.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check Google\'s Rich Results Test for specific missing fields. Configure your SEO plugin to include all required properties. For custom schema, add the missing fields to your JSON-LD.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_article_schema'      => array(
				'title'       => __( 'Blog post missing Article schema', 'technical-site-auditor' ),
				'description' => __( 'Blog posts should have Article or BlogPosting schema for rich results.', 'technical-site-auditor' ),
				'why_matters' => __( 'Article schema enables rich results like Top Stories carousels, article badges, and enhanced snippets with publish dates. Posts without it miss out on these visibility opportunities.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Enable Article schema in your SEO plugin. Yoast and Rank Math add this automatically for posts. If using custom post types, configure them as "Article" in schema settings.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_faq_schema'          => array(
				'title'       => __( 'FAQ content without FAQ schema', 'technical-site-auditor' ),
				'description' => __( 'Pages with FAQ-style content could benefit from FAQPage schema.', 'technical-site-auditor' ),
				'why_matters' => __( 'FAQ schema can display your questions directly in search results as expandable accordions. This dramatically increases your search result size and click-through rate.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Use an FAQ block plugin that adds schema automatically, or manually add FAQPage schema. Yoast\'s FAQ block and Rank Math\'s FAQ module handle this. Each Q&A needs Question and acceptedAnswer.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_local_business'      => array(
				'title'       => __( 'Contact page missing LocalBusiness schema', 'technical-site-auditor' ),
				'description' => __( 'Contact or about pages could benefit from LocalBusiness schema.', 'technical-site-auditor' ),
				'why_matters' => __( 'LocalBusiness schema helps your business appear in local search results, Google Maps, and Knowledge Panels. It\'s essential for any business with a physical location or service area.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Configure Local SEO in your SEO plugin. Add your business name, address, phone, hours, and geo coordinates. Yoast Local SEO (premium) or Rank Math Pro have dedicated local business modules.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run schema checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = $context['xpath'];
		$dom    = $context['dom'];
		$url    = $context['url'];

		// Extract all JSON-LD schemas from the page.
		$schemas      = $this->extract_schemas( $xpath );
		$schema_types = $this->get_schema_types( $schemas );

		// Check 1: JSON syntax errors (already caught during extraction).
		if ( isset( $schemas['_errors'] ) && ! empty( $schemas['_errors'] ) ) {
			$issues[] = $this->create_issue(
				'schema_syntax_error',
				$url,
				array(
					'errors' => array_slice( $schemas['_errors'], 0, 3 ),
				)
			);
		}

		// Check 2: Organization schema (only on front page).
		if ( ! empty( $context['is_front'] ) ) {
			$org_issues = $this->check_organization_schema( $schema_types, $url );
			$issues     = array_merge( $issues, $org_issues );
		}

		// Check 3: Breadcrumb schema (on singular pages, not front).
		if ( ! empty( $context['is_singular'] ) && empty( $context['is_front'] ) ) {
			$breadcrumb_issues = $this->check_breadcrumb_schema( $schema_types, $url );
			$issues            = array_merge( $issues, $breadcrumb_issues );
		}

		// Check 4: Article schema for blog posts.
		if ( ! empty( $context['post_type'] ) && 'post' === $context['post_type'] ) {
			$article_issues = $this->check_article_schema( $schema_types, $url );
			$issues         = array_merge( $issues, $article_issues );
		}

		// Check 5: FAQ schema detection.
		$faq_issues = $this->check_faq_schema( $xpath, $schema_types, $url );
		$issues     = array_merge( $issues, $faq_issues );

		// Check 6: LocalBusiness schema for contact/about pages.
		if ( $this->is_contact_page( $xpath, $url, $context ) ) {
			$local_issues = $this->check_local_business_schema( $schema_types, $url );
			$issues       = array_merge( $issues, $local_issues );
		}

		// Check 7: Schema validation (check required fields).
		$validation_issues = $this->validate_schemas( $schemas, $url );
		$issues            = array_merge( $issues, $validation_issues );

		return $issues;
	}

	/**
	 * Extract JSON-LD schemas from page.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @return array Parsed schemas and errors.
	 */
	private function extract_schemas( $xpath ) {
		$schemas = array(
			'items'   => array(),
			'_errors' => array(),
			'_source' => 'unknown',
		);

		$script_tags = $xpath->query( '//script[@type="application/ld+json"]' );

		foreach ( $script_tags as $script ) {
			$json = trim( $script->textContent );

			if ( empty( $json ) ) {
				continue;
			}

			$data = json_decode( $json, true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				$schemas['_errors'][] = json_last_error_msg();
				continue;
			}

			// Detect schema source (Yoast, Rank Math, etc.).
			if ( 'unknown' === $schemas['_source'] ) {
				$schemas['_source'] = $this->detect_schema_source( $data, $json );
			}

			// Handle @graph structure.
			if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
				foreach ( $data['@graph'] as $item ) {
					$item['_source'] = $schemas['_source'];
					$schemas['items'][] = $item;
				}
			} else {
				$data['_source'] = $schemas['_source'];
				$schemas['items'][] = $data;
			}
		}

		return $schemas;
	}

	/**
	 * Detect which plugin/source generated the schema.
	 *
	 * @param array  $data Parsed JSON-LD data.
	 * @param string $json Raw JSON string.
	 * @return string Source identifier.
	 */
	private function detect_schema_source( $data, $json ) {
		// Yoast SEO: Uses @id with /#organization, /#website, etc. and yoast.com references.
		if ( strpos( $json, 'yoast.com' ) !== false || strpos( $json, '#organization' ) !== false ) {
			return 'Yoast SEO';
		}

		// Rank Math: Uses @id with #Organization, #website patterns.
		if ( strpos( $json, 'rankmath' ) !== false || isset( $data['@context']['rank-math'] ) ) {
			return 'Rank Math';
		}

		// Schema Pro / Astra: Uses specific patterns.
		if ( strpos( $json, 'schema-pro' ) !== false ) {
			return 'Schema Pro';
		}

		// WooCommerce: Product schemas often have woocommerce patterns.
		if ( strpos( $json, 'woocommerce' ) !== false || ( isset( $data['@type'] ) && 'Product' === $data['@type'] ) ) {
			return 'WooCommerce';
		}

		// All in One SEO.
		if ( strpos( $json, 'aioseo' ) !== false ) {
			return 'All in One SEO';
		}

		// SEOPress.
		if ( strpos( $json, 'seopress' ) !== false ) {
			return 'SEOPress';
		}

		// Check if it looks like default WordPress.
		if ( isset( $data['@type'] ) && in_array( $data['@type'], array( 'WebSite', 'WebPage' ), true ) ) {
			// Could be default WP or a simple plugin.
			return 'WordPress/Plugin';
		}

		return 'Custom/Theme';
	}

	/**
	 * Get all schema @type values.
	 *
	 * @param array $schemas Extracted schemas.
	 * @return array List of schema types.
	 */
	private function get_schema_types( $schemas ) {
		$types = array();

		if ( empty( $schemas['items'] ) ) {
			return $types;
		}

		foreach ( $schemas['items'] as $item ) {
			if ( isset( $item['@type'] ) ) {
				if ( is_array( $item['@type'] ) ) {
					$types = array_merge( $types, $item['@type'] );
				} else {
					$types[] = $item['@type'];
				}
			}
		}

		return array_unique( $types );
	}

	/**
	 * Check for Organization schema.
	 *
	 * @param array  $schema_types Available schema types.
	 * @param string $url          Page URL.
	 * @return array Issues found.
	 */
	private function check_organization_schema( $schema_types, $url ) {
		$issues = array();

		$org_types = array(
			'Organization',
			'LocalBusiness',
			'Corporation',
			'EducationalOrganization',
			'GovernmentOrganization',
			'MedicalOrganization',
			'NewsMediaOrganization',
			'NGO',
			'PerformingGroup',
			'SportsOrganization',
		);

		$has_org = false;
		foreach ( $org_types as $type ) {
			if ( in_array( $type, $schema_types, true ) ) {
				$has_org = true;
				break;
			}
		}

		if ( ! $has_org ) {
			// Check if WebSite schema exists (partial credit).
			if ( ! in_array( 'WebSite', $schema_types, true ) ) {
				$issues[] = $this->create_issue( 'missing_organization_schema', $url );
			}
		}

		return $issues;
	}

	/**
	 * Check for BreadcrumbList schema.
	 *
	 * @param array  $schema_types Available schema types.
	 * @param string $url          Page URL.
	 * @return array Issues found.
	 */
	private function check_breadcrumb_schema( $schema_types, $url ) {
		$issues = array();

		if ( ! in_array( 'BreadcrumbList', $schema_types, true ) ) {
			$issues[] = $this->create_issue( 'missing_breadcrumb_schema', $url );
		}

		return $issues;
	}

	/**
	 * Check for Article schema on blog posts.
	 *
	 * @param array  $schema_types Available schema types.
	 * @param string $url          Page URL.
	 * @return array Issues found.
	 */
	private function check_article_schema( $schema_types, $url ) {
		$issues = array();

		$article_types = array(
			'Article',
			'BlogPosting',
			'NewsArticle',
			'TechArticle',
			'ScholarlyArticle',
			'SocialMediaPosting',
		);

		$has_article = false;
		foreach ( $article_types as $type ) {
			if ( in_array( $type, $schema_types, true ) ) {
				$has_article = true;
				break;
			}
		}

		if ( ! $has_article ) {
			$issues[] = $this->create_issue( 'missing_article_schema', $url );
		}

		return $issues;
	}

	/**
	 * Check for FAQ schema when FAQ-like content exists.
	 *
	 * @param DOMXPath $xpath        XPath instance.
	 * @param array    $schema_types Available schema types.
	 * @param string   $url          Page URL.
	 * @return array Issues found.
	 */
	private function check_faq_schema( $xpath, $schema_types, $url ) {
		$issues = array();

		// Look for FAQ-like content patterns.
		$faq_indicators = $xpath->query(
			'//*[contains(@class, "faq") or contains(@id, "faq")] | ' .
			'//h2[contains(translate(., "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "faq") or contains(translate(., "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "frequently asked")] | ' .
			'//details/summary'
		);

		// Need at least 3 FAQ elements to suggest schema.
		$min_faq_elements = $this->threshold( 'min_faq_elements', 3 );

		if ( $faq_indicators->length >= $min_faq_elements ) {
			if ( ! in_array( 'FAQPage', $schema_types, true ) ) {
				$issues[] = $this->create_issue(
					'missing_faq_schema',
					$url,
					array(
						'faq_elements' => $faq_indicators->length,
					)
				);
			}
		}

		return $issues;
	}

	/**
	 * Check if this is a contact page.
	 *
	 * @param DOMXPath $xpath   XPath instance.
	 * @param string   $url     Page URL.
	 * @param array    $context Context array.
	 * @return bool True if contact page.
	 */
	private function is_contact_page( $xpath, $url, $context ) {
		// Check URL patterns.
		$contact_patterns = array( '/contact', '/kontakt', '/about', '/om-oss', '/om' );

		foreach ( $contact_patterns as $pattern ) {
			if ( stripos( $url, $pattern ) !== false ) {
				return true;
			}
		}

		// Check page title.
		$title = $xpath->query( '//title' );
		if ( $title->length > 0 ) {
			$title_text = strtolower( $title->item( 0 )->textContent );
			if ( strpos( $title_text, 'contact' ) !== false ||
				strpos( $title_text, 'kontakt' ) !== false ||
				strpos( $title_text, 'about' ) !== false ||
				strpos( $title_text, 'om oss' ) !== false ) {
				return true;
			}
		}

		// Check for contact forms.
		$contact_forms = $xpath->query( '//form[contains(@class, "contact") or contains(@id, "contact") or contains(@action, "contact")]' );
		if ( $contact_forms->length > 0 ) {
			return true;
		}

		return false;
	}

	/**
	 * Check for LocalBusiness schema.
	 *
	 * @param array  $schema_types Available schema types.
	 * @param string $url          Page URL.
	 * @return array Issues found.
	 */
	private function check_local_business_schema( $schema_types, $url ) {
		$issues = array();

		$local_types = array(
			'LocalBusiness',
			'Restaurant',
			'Store',
			'ProfessionalService',
			'MedicalBusiness',
			'LegalService',
			'FinancialService',
			'RealEstateAgent',
			'TravelAgency',
			'AutoRepair',
			'BeautySalon',
			'DaySpa',
			'Dentist',
			'FoodEstablishment',
		);

		$has_local = false;
		foreach ( $local_types as $type ) {
			if ( in_array( $type, $schema_types, true ) ) {
				$has_local = true;
				break;
			}
		}

		// Also accept Organization.
		if ( in_array( 'Organization', $schema_types, true ) ) {
			$has_local = true;
		}

		if ( ! $has_local ) {
			$issues[] = $this->create_issue( 'missing_local_business', $url );
		}

		return $issues;
	}

	/**
	 * Validate schemas have required fields.
	 *
	 * @param array  $schemas Extracted schemas.
	 * @param string $url     Page URL.
	 * @return array Issues found.
	 */
	private function validate_schemas( $schemas, $url ) {
		$issues = array();

		if ( empty( $schemas['items'] ) ) {
			return $issues;
		}

		$validation_errors = array();
		$source            = isset( $schemas['_source'] ) ? $schemas['_source'] : 'unknown';

		foreach ( $schemas['items'] as $item ) {
			if ( empty( $item['@type'] ) ) {
				continue;
			}

			$type        = is_array( $item['@type'] ) ? $item['@type'][0] : $item['@type'];
			$item_source = isset( $item['_source'] ) ? $item['_source'] : $source;

			switch ( $type ) {
				case 'Article':
				case 'BlogPosting':
				case 'NewsArticle':
					$required = array( 'headline', 'datePublished', 'author' );
					$missing  = array();

					foreach ( $required as $field ) {
						if ( empty( $item[ $field ] ) ) {
							$missing[] = $field;
						}
					}

					if ( ! empty( $missing ) ) {
						$validation_errors[] = array(
							'type'    => $type,
							'missing' => $missing,
							'source'  => $item_source,
						);
					}
					break;

				case 'Product':
					$required = array( 'name' );
					$missing  = array();

					foreach ( $required as $field ) {
						if ( empty( $item[ $field ] ) ) {
							$missing[] = $field;
						}
					}

					// Check for offers (price).
					if ( empty( $item['offers'] ) ) {
						$missing[] = 'offers';
					}

					if ( ! empty( $missing ) ) {
						$validation_errors[] = array(
							'type'    => $type,
							'missing' => $missing,
							'source'  => $item_source,
						);
					}
					break;

				case 'LocalBusiness':
				case 'Organization':
					$recommended = array( 'name', 'address' );
					$missing     = array();

					foreach ( $recommended as $field ) {
						if ( empty( $item[ $field ] ) ) {
							$missing[] = $field;
						}
					}

					if ( ! empty( $missing ) ) {
						$validation_errors[] = array(
							'type'    => $type,
							'missing' => $missing,
							'source'  => $item_source,
						);
					}
					break;

				case 'FAQPage':
					if ( empty( $item['mainEntity'] ) ) {
						$validation_errors[] = array(
							'type'    => $type,
							'missing' => array( 'mainEntity' ),
							'source'  => $item_source,
						);
					}
					break;
			}
		}

		if ( ! empty( $validation_errors ) ) {
			$issues[] = $this->create_issue(
				'schema_validation_error',
				$url,
				array(
					'errors' => array_slice( $validation_errors, 0, 5 ),
					'source' => $source,
				)
			);
		}

		return $issues;
	}
}
