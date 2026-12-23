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
				'title'       => __( 'Front page has no Organization or Person schema', 'technical-site-auditor' ),
				'description' => __( 'The front page\'s structured data names no Organization (or subtype such as LocalBusiness or OnlineStore) and no Person, so search engines are not told who is behind the site.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Tell your SEO plugin who the site represents: Yoast SEO → Settings → Site representation (choose Organization or Person, add the name and logo); Rank Math → Titles & Meta → Local SEO (or Knowledge Graph) → Person or Organization; SEOPress → Titles & Metas → Home / Social Networks → Knowledge Graph; All in One SEO → Search Appearance → Global Settings → Knowledge Graph. Add the name, logo and social profiles. Without an SEO plugin, output an Organization (or Person) JSON-LD block on the front page from a child theme or a schema plugin. A local business should use the matching LocalBusiness subtype with address and opening hours.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_breadcrumb_schema'   => array(
				'title'       => __( 'Missing BreadcrumbList schema', 'technical-site-auditor' ),
				'description' => __( 'The page has no BreadcrumbList structured data. Google can use it to show the page\'s position in the site (Home › Category › Page) in desktop search results.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Most SEO plugins add BreadcrumbList schema to their graph automatically - Yoast SEO and Rank Math do so even when the visible breadcrumb trail is not shown; check that breadcrumbs are enabled (Yoast SEO → Settings → Advanced → Breadcrumbs; Rank Math → General Settings → Breadcrumbs; SEOPress → Titles & Metas / Breadcrumbs (Pro); All in One SEO → General Settings → Breadcrumbs). WooCommerce adds its own BreadcrumbList on shop pages. Re-test the page in Google\'s Rich Results Test.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'schema_syntax_error'         => array(
				'title'       => __( 'Schema JSON syntax error', 'technical-site-auditor' ),
				'description' => __( 'A JSON-LD block on the page is not valid JSON, so search engines ignore it completely.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'View the page source and search for application/ld+json to find the block; the details show the parser error. Typical causes are a trailing comma, an unescaped quote or line break inside a value, or HTML pasted into a custom schema field. Fix it where it is produced: the custom schema field of your SEO or schema plugin, a theme template, or a code snippet (build the JSON with wp_json_encode() instead of string concatenation). Validate the result with the Schema Markup Validator (validator.schema.org) or Google\'s Rich Results Test.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'schema_validation_error'     => array(
				'title'       => __( 'Structured data is missing properties', 'technical-site-auditor' ),
				'description' => __( 'A schema node is missing properties Google needs for a rich result (for example headline on an Article, name and address on a LocalBusiness, offers, review or aggregateRating on a Product), or recommended properties. The details say which are required and which are only recommended.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check the details for the node type, the missing properties and the source that emits it (usually your SEO plugin, WooCommerce or the theme). 1) For SEO-plugin output, fill in the data the plugin builds the node from: post title and author for Article, the business name and address in the plugin\'s Local SEO or site representation settings for LocalBusiness. 2) For WooCommerce products, give the product a price so it gets an offer. 3) For custom JSON-LD, add the properties to the block. Then test the page in Google\'s Rich Results Test, which lists exactly which fields block the rich result. Organization nodes are only checked for name; address is optional for them.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'missing_article_schema'      => array(
				'title'       => __( 'Blog post missing Article schema', 'technical-site-auditor' ),
				'description' => __( 'This post has no Article, BlogPosting or NewsArticle structured data, which Google uses to understand the headline, author, date and image of a post.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Yoast SEO, Rank Math, SEOPress and All in One SEO add Article schema to posts by default. If one is active, check the schema type for posts in its settings (Yoast SEO → Settings → Content types → Posts → Schema; Rank Math → Titles & Meta → Posts → Schema Type) and that the post is not set to "None" in its schema tab. Without an SEO plugin, install one or add BlogPosting JSON-LD to single posts from a child theme. Test with Google\'s Rich Results Test.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'missing_faq_schema'          => array(
				'title'       => __( 'FAQ content without FAQ schema (optional)', 'technical-site-auditor' ),
				'description' => __( 'The page appears to contain a list of questions and answers (detected heuristically) but no FAQPage structured data. Google stopped showing FAQ rich results in Search in May 2026, so the markup no longer earns anything there; it is only worth adding for other search engines and AI assistants that read it. Optional.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Optional, and Google no longer rewards it. If you still want the markup, build the FAQ with a block that outputs FAQPage schema: the Yoast SEO FAQ block, the Rank Math FAQ block, or a dedicated FAQ plugin. Each question needs a Question node with an acceptedAnswer. Only mark up questions and answers that are visible on the page. If the detected elements are not an FAQ (for example an accordion of product details), ignore this issue.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_local_business'      => array(
				'title'       => __( 'Contact page missing LocalBusiness schema', 'technical-site-auditor' ),
				'description' => __( 'This looks like a contact or about page (detected heuristically) and no Organization, LocalBusiness or Person structured data was found on it. Relevant for businesses with a physical location or service area.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'If the business has a location customers visit or a service area, add LocalBusiness schema (or a more specific subtype such as Restaurant, Dentist or Store) with name, address, phone and opening hours: Yoast Local SEO, Rank Math → Titles & Meta → Local SEO, SEOPress Pro → Local Business, or a schema plugin. Keep the name, address and phone identical to your Google Business Profile. An online-only business can ignore this issue - an Organization or Person on the site is enough.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'schema_duplicate_emission'   => array(
				'title'       => __( 'Same schema type emitted by more than one source', 'technical-site-auditor' ),
				'description' => __( 'The same schema type appears in two or more separate JSON-LD blocks on the page, typically an SEO plugin and WooCommerce, the theme or a page builder each printing their own. Search engines usually merge or pick one, but the copies can disagree.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Keep one source per schema type. The details name the blocks and their likely source. Switch off the secondary output: most themes and page builders have a schema or structured data toggle; Yoast SEO and Rank Math have WooCommerce integrations that take over Product and BreadcrumbList; a plugin that adds schema you do not need can be configured or removed. Then confirm in Google\'s Rich Results Test that each entity appears once with the right values.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'schema_product_merchant_fields' => array(
				'title'       => __( 'Product schema missing merchant listing fields', 'technical-site-auditor' ),
				'description' => __( 'Product schema has no product identifier (gtin, or mpn together with brand), or an offer uses an invalid availability value or a price without priceCurrency.', 'technical-site-auditor' ),
				'collapse'    => true,
				'collapse_keys' => array( 'problem_set' ),
				'how_to_fix'  => __( 'Fill in the identifiers on the products themselves: WooCommerce 9.2 and later has a GTIN, UPC, EAN or ISBN field in the product\'s Inventory tab, and WooCommerce includes it in its Product schema; add brand and MPN through your SEO plugin\'s WooCommerce/product schema settings or a product identifier plugin. For offer problems, output availability as a full schema.org URL (for example https://schema.org/InStock) and always include priceCurrency next to price - check the theme or plugin that builds the offer. Verify with Google\'s Rich Results Test.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'schema_broken_graph_refs'    => array(
				'title'       => __( 'Broken @id references in schema graph', 'technical-site-auditor' ),
				'description' => __( 'The JSON-LD @graph references node @ids (for example "#organization") that no node on the page defines.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'A broken reference usually means part of the graph was switched off while other nodes still point to it: a theme or snippet filtering out the Organization or WebSite piece (look for wpseo_schema_* or rank_math/json_ld filters in the theme or a snippets plugin), or two plugins each printing half of the graph. Re-enable the missing piece in the SEO plugin (for example complete the site representation settings so the Organization node is printed), or remove the filter that strips it, then re-test with Google\'s Rich Results Test.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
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
		$xpath  = isset( $context['xpath'] ) ? $context['xpath'] : null;
		$url    = isset( $context['url'] ) ? (string) $context['url'] : '';

		// Pages the scanner could not parse carry no DOM - nothing to read.
		if ( ! ( $xpath instanceof DOMXPath ) || '' === $url ) {
			return $issues;
		}

		// Extract all JSON-LD schemas from the page.
		$schemas      = $this->extract_schemas( $xpath );
		$schema_types = $this->get_schema_types( $schemas );

		// Check 1: JSON syntax errors (already caught during extraction). Not
		// on a page the scanner cut off at its 2 MB limit: a JSON-LD block that
		// was cut in half is the scanner's doing, not a syntax error.
		if ( isset( $schemas['_errors'] ) && ! empty( $schemas['_errors'] ) && empty( $context['html_truncated'] ) ) {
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
			$breadcrumb_issues = $this->check_breadcrumb_schema( $schema_types, $url, $xpath );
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

		// Archives and term pages legitimately emit one JSON-LD block per
		// listed item, which is a listing layout - not two plugins fighting
		// over the same entity, and not a merchant listing page.
		$is_listing = $this->is_item_listing( $schemas, $context );

		// Check 8: Same schema type emitted by multiple script blocks.
		if ( ! $is_listing ) {
			$duplicate_issues = $this->check_duplicate_emission( $schemas, $url );
			$issues           = array_merge( $issues, $duplicate_issues );
		}

		// Check 9: Product merchant listing fields (WooCommerce sites only).
		if ( class_exists( 'WooCommerce' ) && ! $is_listing ) {
			$merchant_issues = $this->check_product_merchant_fields( $schemas, $url );
			$issues          = array_merge( $issues, $merchant_issues );
		}

		// Check 10: Broken @id references inside @graph structures.
		$graph_ref_issues = $this->check_broken_graph_refs( $schemas, $url );
		$issues           = array_merge( $issues, $graph_ref_issues );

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
			'blocks'  => array(),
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

			if ( ! is_array( $data ) ) {
				continue;
			}

			// Detect schema source (Yoast, Rank Math, etc.).
			if ( 'unknown' === $schemas['_source'] ) {
				$schemas['_source'] = $this->detect_schema_source( $data, $json );
			}

			// Keep each script block separately (with its own source guess) so
			// cross-block checks like duplicate emission can tell blocks apart.
			$block_source = $this->detect_schema_source( $data, $json );

			$schemas['blocks'][] = array(
				'data'   => $data,
				'source' => $block_source,
			);

			// Handle @graph structure.
			if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
				foreach ( $data['@graph'] as $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					$item['_source'] = $block_source;
					$schemas['items'][] = $item;
				}
			} else {
				$data['_source'] = $block_source;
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
		// Yoast SEO: only claim Yoast when the JSON actually contains a
		// Yoast marker - '#organization' ids are used by many plugins.
		if ( false !== stripos( $json, 'yoast' ) ) {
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

		// WooCommerce: only attribute Product schema to WooCommerce when the
		// plugin is actually active.
		if ( strpos( $json, 'woocommerce' ) !== false ||
			( class_exists( 'WooCommerce' ) && isset( $data['@type'] ) && 'Product' === $data['@type'] ) ) {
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

		// Check if it looks like SEO-plugin output without a clear marker.
		if ( isset( $data['@type'] ) && in_array( $data['@type'], array( 'WebSite', 'WebPage' ), true ) ) {
			return 'your SEO plugin';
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
			$this->collect_types( $item, $types );
		}

		return array_unique( $types );
	}

	/**
	 * Recursively collect @type values, including nested entities such as
	 * publisher, mainEntity, and @graph children.
	 *
	 * @param mixed $node  Schema node (array or scalar).
	 * @param array $types Collected types (by reference).
	 * @param int   $depth Current recursion depth.
	 * @return void
	 */
	private function collect_types( $node, &$types, $depth = 0 ) {
		if ( $depth > 10 || ! is_array( $node ) ) {
			return;
		}

		if ( isset( $node['@type'] ) ) {
			if ( is_array( $node['@type'] ) ) {
				foreach ( $node['@type'] as $type ) {
					if ( is_string( $type ) ) {
						$types[] = $type;
					}
				}
			} elseif ( is_string( $node['@type'] ) ) {
				$types[] = $node['@type'];
			}
		}

		foreach ( $node as $key => $value ) {
			if ( '@type' === $key || '_source' === $key ) {
				continue;
			}

			if ( is_array( $value ) ) {
				$this->collect_types( $value, $types, $depth + 1 );
			}
		}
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

		// Person counts: Yoast SEO and Rank Math let a site represent a person.
		foreach ( $schema_types as $type ) {
			if ( 'Person' === $type || $this->is_organization_type( $type ) ) {
				return $issues;
			}
		}

		// WebSite schema alone is NOT enough - an actual Organization (or
		// subtype) or Person node is required.
		$issues[] = $this->create_issue( 'missing_organization_schema', $url );

		return $issues;
	}

	/**
	 * Whether a schema.org type is Organization or one of its subtypes,
	 * including LocalBusiness and all of its subtypes.
	 *
	 * schema.org has several hundred of them, so a list of the common ones is
	 * combined with the naming patterns schema.org uses for the rest
	 * (...Organization, ...Business, ...Store, ...Service, ...Agency, ...).
	 *
	 * @param string $type Schema type.
	 * @return bool
	 */
	private function is_organization_type( $type ) {
		if ( ! is_string( $type ) || '' === $type ) {
			return false;
		}

		// Accept full IRIs (https://schema.org/Dentist).
		$type = preg_replace( '#^https?://schema\.org/#i', '', $type );

		static $known = null;

		if ( null === $known ) {
			$known = array_flip(
				array(
					// Organization and direct subtypes.
					'Organization', 'Airline', 'Consortium', 'Corporation', 'EducationalOrganization', 'CollegeOrUniversity',
					'ElementarySchool', 'HighSchool', 'MiddleSchool', 'Preschool', 'School', 'FundingScheme', 'GovernmentOrganization',
					'LibrarySystem', 'MedicalOrganization', 'NGO', 'NewsMediaOrganization', 'OnlineBusiness', 'OnlineStore',
					'PerformingGroup', 'DanceGroup', 'MusicGroup', 'TheaterGroup', 'PoliticalParty', 'Project', 'FundingAgency',
					'ResearchProject', 'ResearchOrganization', 'SearchRescueOrganization', 'SportsOrganization', 'SportsTeam',
					'WorkersUnion', 'Cooperative', 'Hospital', 'Pharmacy', 'Physician', 'DiagnosticLab', 'VeterinaryCare',
					// LocalBusiness and subtypes.
					'LocalBusiness', 'AnimalShelter', 'ArchiveOrganization', 'AutomotiveBusiness', 'AutoBodyShop', 'AutoDealer',
					'AutoPartsStore', 'AutoRental', 'AutoRepair', 'AutoWash', 'GasStation', 'MotorcycleDealer', 'MotorcycleRepair',
					'ChildCare', 'Dentist', 'DryCleaningOrLaundry', 'EmergencyService', 'FireStation', 'PoliceStation',
					'EmploymentAgency', 'EntertainmentBusiness', 'AdultEntertainment', 'AmusementPark', 'ArtGallery', 'Casino',
					'ComedyClub', 'MovieTheater', 'NightClub', 'FinancialService', 'AccountingService', 'AutomatedTeller',
					'BankOrCreditUnion', 'InsuranceAgency', 'FoodEstablishment', 'Bakery', 'BarOrPub', 'Brewery', 'CafeOrCoffeeShop',
					'Distillery', 'FastFoodRestaurant', 'IceCreamShop', 'Restaurant', 'Winery', 'GovernmentOffice', 'PostOffice',
					'HealthAndBeautyBusiness', 'BeautySalon', 'DaySpa', 'HairSalon', 'HealthClub', 'NailSalon', 'TattooParlor',
					'HomeAndConstructionBusiness', 'Electrician', 'GeneralContractor', 'HVACBusiness', 'HousePainter', 'Locksmith',
					'MovingCompany', 'Plumber', 'RoofingContractor', 'InternetCafe', 'LegalService', 'Attorney', 'Notary', 'Library',
					'LodgingBusiness', 'BedAndBreakfast', 'Campground', 'Hostel', 'Hotel', 'Motel', 'Resort', 'SkiResort',
					'VacationRental', 'MedicalBusiness', 'MedicalClinic', 'Optician', 'ProfessionalService', 'RadioStation',
					'RealEstateAgent', 'RecyclingCenter', 'SelfStorage', 'ShoppingCenter', 'SportsActivityLocation', 'BowlingAlley',
					'ExerciseGym', 'GolfCourse', 'PublicSwimmingPool', 'SportsClub', 'StadiumOrArena', 'TennisComplex', 'Store',
					'TelevisionStation', 'TouristInformationCenter', 'TravelAgency',
				)
			);
		}

		if ( isset( $known[ $type ] ) ) {
			return true;
		}

		return 1 === preg_match( '/(Organization|Business|Store|Service|Agency|Contractor|Clinic|Restaurant|Shop|Group|Center|Office)$/', $type );
	}

	/**
	 * Whether a schema.org type is LocalBusiness or one of its subtypes.
	 *
	 * Used to decide which properties are required: Google requires name and
	 * address for LocalBusiness, but lists no required properties for a plain
	 * Organization.
	 *
	 * @param string $type Schema type.
	 * @return bool
	 */
	private function is_local_business_type( $type ) {
		if ( ! $this->is_organization_type( $type ) ) {
			return false;
		}

		$not_local = array(
			'Organization', 'Airline', 'Consortium', 'Corporation', 'EducationalOrganization', 'FundingScheme',
			'GovernmentOrganization', 'LibrarySystem', 'MedicalOrganization', 'NGO', 'NewsMediaOrganization',
			'OnlineBusiness', 'OnlineStore', 'PerformingGroup', 'DanceGroup', 'MusicGroup', 'TheaterGroup', 'PoliticalParty',
			'Project', 'FundingAgency', 'ResearchProject', 'ResearchOrganization', 'SearchRescueOrganization',
			'SportsOrganization', 'SportsTeam', 'WorkersUnion', 'Cooperative', 'CollegeOrUniversity', 'School',
			'ElementarySchool', 'HighSchool', 'MiddleSchool', 'Preschool',
		);

		return ! in_array( preg_replace( '#^https?://schema\.org/#i', '', $type ), $not_local, true );
	}

	/**
	 * Check for BreadcrumbList schema.
	 *
	 * @param array         $schema_types Available schema types.
	 * @param string        $url          Page URL.
	 * @param DOMXPath|null $xpath        XPath of the page.
	 * @return array Issues found.
	 */
	private function check_breadcrumb_schema( $schema_types, $url, $xpath = null ) {
		$issues = array();

		// Breadcrumb markup as microdata or RDFa (many themes, older Yoast
		// and WooCommerce templates) is structured data too; only JSON-LD
		// was read here, so those sites were told the markup was missing.
		if ( $xpath instanceof DOMXPath ) {
			$inline = $xpath->query( '//*[contains(@itemtype, "schema.org/BreadcrumbList") or contains(concat(" ", normalize-space(@typeof), " "), " BreadcrumbList ")]' );

			if ( $inline && $inline->length > 0 ) {
				return $issues;
			}
		}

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

		if ( in_array( 'FAQPage', $schema_types, true ) ) {
			return $issues;
		}

		// Elements outside site navigation and chrome only: menus and
		// accordions in the header/footer are not FAQ content.
		$outside_chrome = 'not(ancestor::nav) and not(ancestor::header) and not(ancestor::footer) and not(ancestor::aside)'
			. ' and not(ancestor::*[@role="navigation"]) and not(ancestor::*[contains(@class, "menu")])';

		// Question-like headings and accordion titles: their text ends in a
		// question mark. Counted once each, so a wrapper with "faq" in its
		// class no longer counts as an item, and neither do the answers.
		$candidates = $xpath->query( '//body//*[self::h2 or self::h3 or self::h4 or self::h5 or self::dt or self::summary or self::button][' . $outside_chrome . ']' );
		$questions  = 0;

		if ( $candidates ) {
			foreach ( $candidates as $node ) {
				$text = trim( preg_replace( '/\s+/u', ' ', (string) $node->textContent ) );

				if ( '' !== $text && preg_match( '/[?？¿]\s*$/u', $text ) ) {
					++$questions;
				}
			}
		}

		// The page must also present itself as an FAQ - a heading naming it or
		// a container marked as one - unless it is clearly a list of questions.
		$faq_marker = $xpath->query(
			'//body//*[(contains(translate(@class, "FAQ", "faq"), "faq") or contains(translate(@id, "FAQ", "faq"), "faq")) and ' . $outside_chrome . '] | ' .
			'//body//*[self::h1 or self::h2 or self::h3][contains(translate(., "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "faq")'
			. ' or contains(translate(., "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "frequently asked")'
			. ' or contains(translate(., "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "vanliga frågor")'
			. ' or contains(translate(., "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "häufig gestellte")]'
		);

		$min_questions = (int) $this->threshold( 'min_faq_elements', 3 );
		$has_marker    = $faq_marker && $faq_marker->length > 0;

		if ( ( $has_marker && $questions >= $min_questions ) || $questions >= max( 6, $min_questions * 2 ) ) {
			$issues[] = $this->create_issue(
				'missing_faq_schema',
				$url,
				array(
					'questions' => $questions,
				)
			);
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
		// Check URL path segments - whole-segment matches only, so
		// '/shop/omega-watches/' does not match 'om'.
		$contact_segments = array( 'om', 'om-oss', 'kontakt', 'kontakta-oss', 'contact', 'contact-us', 'about', 'about-us' );

		$path     = (string) wp_parse_url( $url, PHP_URL_PATH );
		$segments = array_filter( explode( '/', strtolower( $path ) ) );

		foreach ( $segments as $segment ) {
			if ( in_array( $segment, $contact_segments, true ) ) {
				return true;
			}
		}

		// Check page title - must equal or start with the phrase.
		$title = $xpath->query( '//title' );
		if ( $title->length > 0 ) {
			$title_text    = strtolower( trim( $title->item( 0 )->textContent ) );
			$title_phrases = array( 'contact', 'kontakt', 'about', 'om oss' );

			foreach ( $title_phrases as $phrase ) {
				if ( $title_text === $phrase || 0 === strpos( $title_text, $phrase . ' ' ) || 0 === strpos( $title_text, $phrase . ',' ) ) {
					return true;
				}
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

		// Any organisation type (LocalBusiness subtypes included) or a Person
		// describes who is behind the contact page.
		foreach ( $schema_types as $type ) {
			if ( 'Person' === $type || $this->is_organization_type( $type ) ) {
				return $issues;
			}
		}

		$issues[] = $this->create_issue( 'missing_local_business', $url );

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
			if ( ! is_array( $item ) || empty( $item['@type'] ) ) {
				continue;
			}

			$types = $this->get_node_types( $item );
			$type  = empty( $types ) ? '' : (string) reset( $types );

			if ( '' === $type ) {
				continue;
			}

			$item_source = isset( $item['_source'] ) ? $item['_source'] : $source;
			$required    = array();
			$recommended = array();

			if ( in_array( $type, array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) ) {
				// Google lists no strictly required Article properties, but
				// headline is needed to be understood as one; datePublished
				// and author are recommended.
				$required    = $this->missing_fields( $item, array( 'headline' ) );
				$recommended = $this->missing_fields( $item, array( 'datePublished', 'author' ) );
			} elseif ( 'Product' === $type ) {
				$required = $this->missing_fields( $item, array( 'name' ) );

				// Product snippets need at least ONE of offers, review or
				// aggregateRating.
				if ( empty( $item['offers'] ) && empty( $item['review'] ) && empty( $item['aggregateRating'] ) ) {
					$required[] = 'offers/review/aggregateRating (at least one)';
				}
			} elseif ( $this->is_local_business_type( $type ) ) {
				$required = $this->missing_fields( $item, array( 'name', 'address' ) );
			} elseif ( $this->is_organization_type( $type ) ) {
				// No required properties for Organization; address is optional
				// and SEO plugins rightly leave it out, so only name is checked.
				$recommended = $this->missing_fields( $item, array( 'name' ) );
			} elseif ( 'FAQPage' === $type ) {
				$required = $this->missing_fields( $item, array( 'mainEntity' ) );
			}

			if ( ! empty( $required ) || ! empty( $recommended ) ) {
				$error = array(
					'type'   => $type,
					'source' => $item_source,
				);

				if ( ! empty( $required ) ) {
					$error['missing'] = $required;
				}

				if ( ! empty( $recommended ) ) {
					$error['recommended'] = $recommended;
				}

				$validation_errors[] = $error;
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

	/**
	 * Which of the given properties are missing or empty on a node.
	 *
	 * @param array $item   Schema node.
	 * @param array $fields Property names.
	 * @return array Missing property names.
	 */
	private function missing_fields( $item, $fields ) {
		$missing = array();

		foreach ( $fields as $field ) {
			if ( empty( $item[ $field ] ) ) {
				$missing[] = $field;
			}
		}

		return $missing;
	}

	/**
	 * Get the root-level nodes of a single JSON-LD script block.
	 *
	 * Handles three shapes: a single node, a @graph wrapper, and a bare
	 * top-level array of nodes. Only root nodes are returned - nested
	 * entities (publisher, mainEntity, etc.) are intentionally excluded so
	 * they don't count as separate emissions.
	 *
	 * @param array $data Parsed block data.
	 * @return array List of node arrays.
	 */
	private function get_block_root_nodes( $data ) {
		$nodes = array();

		if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
			foreach ( $data['@graph'] as $node ) {
				if ( is_array( $node ) ) {
					$nodes[] = $node;
				}
			}
			return $nodes;
		}

		// Bare top-level array of nodes (numeric keys, no @type on wrapper).
		if ( ! isset( $data['@type'] ) && ! isset( $data['@context'] ) && array_values( $data ) === $data ) {
			foreach ( $data as $node ) {
				if ( is_array( $node ) ) {
					$nodes[] = $node;
				}
			}
			return $nodes;
		}

		$nodes[] = $data;

		return $nodes;
	}

	/**
	 * Get the @type value(s) of a node as a list of strings.
	 *
	 * @param array $node Schema node.
	 * @return array List of type strings.
	 */
	private function get_node_types( $node ) {
		$types = array();

		if ( ! isset( $node['@type'] ) ) {
			return $types;
		}

		if ( is_array( $node['@type'] ) ) {
			foreach ( $node['@type'] as $type ) {
				if ( is_string( $type ) ) {
					$types[] = $type;
				}
			}
		} elseif ( is_string( $node['@type'] ) ) {
			$types[] = $node['@type'];
		}

		return $types;
	}

	/**
	 * Whether the page is an item listing (shop/category/term archive) rather
	 * than a page describing a single entity.
	 *
	 * On a listing, per-item JSON-LD is the normal WooCommerce/theme output:
	 * one Product block per tile. Those blocks are neither duplicate emissions
	 * of one entity nor merchant listing pages, so both of those checks are
	 * skipped for them.
	 *
	 * Decided from the scan context when it says so, otherwise from the markup
	 * itself: two or more Product nodes that each carry their own, different
	 * url are a listing of different products, whereas two plugins describing
	 * the same product both point at the same url.
	 *
	 * @param array $schemas Extracted schemas.
	 * @param array $context Scan context.
	 * @return bool True when the page looks like an item listing.
	 */
	private function is_item_listing( $schemas, $context ) {
		if ( is_array( $context ) ) {
			if ( ! empty( $context['is_archive'] ) || ! empty( $context['term_id'] ) ) {
				return true;
			}

			if ( ! empty( $context['type'] ) && in_array( $context['type'], array( 'archive', 'term', 'taxonomy' ), true ) ) {
				return true;
			}
		}

		if ( empty( $schemas['blocks'] ) || ! is_array( $schemas['blocks'] ) ) {
			return false;
		}

		$product_nodes = 0;
		$urls          = array();

		foreach ( $schemas['blocks'] as $block ) {
			if ( empty( $block['data'] ) ) {
				continue;
			}

			foreach ( $this->get_block_root_nodes( $block['data'] ) as $node ) {
				if ( ! in_array( 'Product', $this->get_node_types( $node ), true ) ) {
					continue;
				}

				++$product_nodes;

				foreach ( array( 'url', '@id' ) as $key ) {
					if ( ! empty( $node[ $key ] ) && is_string( $node[ $key ] ) ) {
						$urls[] = untrailingslashit( strtok( strtolower( trim( $node[ $key ] ) ), '#' ) );
						break;
					}
				}
			}
		}

		if ( $product_nodes < 2 ) {
			return false;
		}

		// Every Product must identify itself, and all of them must be different
		// products - otherwise this is one product described more than once.
		if ( count( $urls ) !== $product_nodes ) {
			return false;
		}

		return count( array_unique( $urls ) ) === $product_nodes;
	}

	/**
	 * Check for the same schema type being emitted by multiple distinct
	 * JSON-LD script blocks (e.g. SEO plugin + theme both outputting Product).
	 *
	 * Multiple same-type nodes inside ONE block (e.g. several Products in a
	 * single @graph on a category page) are legitimate and are NOT flagged -
	 * only types that appear in two or more separate script blocks are.
	 * Listing pages (see is_item_listing()) are excluded entirely by the
	 * caller.
	 *
	 * @param array  $schemas Extracted schemas.
	 * @param string $url     Page URL.
	 * @return array Issues found.
	 */
	private function check_duplicate_emission( $schemas, $url ) {
		$issues = array();

		if ( empty( $schemas['blocks'] ) || count( $schemas['blocks'] ) < 2 ) {
			return $issues;
		}

		$tracked_types = array(
			'Product',
			'Article',
			'BlogPosting',
			'NewsArticle',
			'Organization',
			'WebSite',
			'BreadcrumbList',
			'LocalBusiness',
		);

		// Map type => list of blocks (index + source) that emit it.
		$emissions = array();

		foreach ( $schemas['blocks'] as $block_index => $block ) {
			$block_types = array();

			foreach ( $this->get_block_root_nodes( $block['data'] ) as $node ) {
				foreach ( $this->get_node_types( $node ) as $type ) {
					$block_types[] = $type;
				}
			}

			// Count each type at most once per block.
			foreach ( array_unique( $block_types ) as $type ) {
				if ( ! in_array( $type, $tracked_types, true ) ) {
					continue;
				}

				$emissions[ $type ][] = array(
					'block'  => $block_index + 1,
					'source' => $block['source'],
				);
			}
		}

		$duplicates = array();

		foreach ( $emissions as $type => $blocks ) {
			if ( count( $blocks ) < 2 ) {
				continue;
			}

			$sources = array();
			foreach ( $blocks as $block ) {
				$sources[] = $block['source'];
			}

			$duplicates[] = array(
				'type'    => $type,
				'blocks'  => count( $blocks ),
				'sources' => $sources,
			);
		}

		if ( ! empty( $duplicates ) ) {
			$issues[] = $this->create_issue(
				'schema_duplicate_emission',
				$url,
				array(
					'duplicates' => array_slice( $duplicates, 0, 5 ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Check Product schema for Google merchant listing fields: product
	 * identifiers (gtin variants, or mpn+brand), offer availability values, and
	 * priceCurrency next to price. WooCommerce sites only (guarded in check()).
	 *
	 * @param array  $schemas Extracted schemas.
	 * @param string $url     Page URL.
	 * @return array Issues found.
	 */
	private function check_product_merchant_fields( $schemas, $url ) {
		$issues = array();

		if ( empty( $schemas['items'] ) ) {
			return $issues;
		}

		$problems = array();

		foreach ( $schemas['items'] as $item ) {
			if ( ! is_array( $item ) || ! in_array( 'Product', $this->get_node_types( $item ), true ) ) {
				continue;
			}

			$product_problems = array();

			// Product identifiers: any gtin variant, or mpn together with brand.
			$has_gtin = false;
			foreach ( array( 'gtin', 'gtin8', 'gtin12', 'gtin13', 'gtin14' ) as $field ) {
				if ( ! empty( $item[ $field ] ) ) {
					$has_gtin = true;
					break;
				}
			}

			$has_mpn_brand = ! empty( $item['mpn'] ) && ! empty( $item['brand'] );

			if ( ! $has_gtin && ! $has_mpn_brand ) {
				$product_problems[] = __( 'no product identifier (add gtin, or mpn together with brand)', 'technical-site-auditor' );
			}

			// Offer-level checks.
			foreach ( $this->get_offer_nodes( $item ) as $offer ) {
				if ( isset( $offer['availability'] ) && ! $this->is_valid_availability( $offer['availability'] ) ) {
					$product_problems[] = sprintf(
						/* translators: %s: the invalid availability value. */
						__( 'invalid offer availability value "%s" (use e.g. https://schema.org/InStock)', 'technical-site-auditor' ),
						is_scalar( $offer['availability'] ) ? (string) $offer['availability'] : wp_json_encode( $offer['availability'] )
					);
				}

				if ( isset( $offer['price'] ) && '' !== $offer['price'] && empty( $offer['priceCurrency'] ) ) {
					$product_problems[] = __( 'offer has price but no priceCurrency', 'technical-site-auditor' );
				}
			}

			if ( ! empty( $product_problems ) ) {
				$problems[] = array(
					'product'  => ! empty( $item['name'] ) && is_string( $item['name'] ) ? $item['name'] : __( '(unnamed product)', 'technical-site-auditor' ),
					'problems' => array_slice( array_unique( $product_problems ), 0, 5 ),
					'source'   => isset( $item['_source'] ) ? $item['_source'] : 'unknown',
				);
			}
		}

		if ( ! empty( $problems ) ) {
			// What is wrong, without the product names: the same gap on every
			// product page is one finding about the store's product data.
			$problem_set = array();

			foreach ( $problems as $problem ) {
				$problem_set = array_merge( $problem_set, $problem['problems'] );
			}

			$problem_set = array_values( array_unique( $problem_set ) );
			sort( $problem_set );

			$issues[] = $this->create_issue(
				'schema_product_merchant_fields',
				$url,
				array(
					'products'    => array_slice( $problems, 0, 5 ),
					'problem_set' => $problem_set,
				)
			);
		}

		return $issues;
	}

	/**
	 * Normalize a Product's offers into a flat list of offer arrays.
	 *
	 * Handles a single Offer object, a list of Offers, and AggregateOffer
	 * with nested offers.
	 *
	 * @param array $item Product node.
	 * @return array List of offer arrays.
	 */
	private function get_offer_nodes( $item ) {
		$offers = array();

		if ( empty( $item['offers'] ) || ! is_array( $item['offers'] ) ) {
			return $offers;
		}

		// Single offer object vs. list of offers.
		$list = array_values( $item['offers'] ) === $item['offers'] ? $item['offers'] : array( $item['offers'] );

		foreach ( $list as $offer ) {
			if ( ! is_array( $offer ) ) {
				continue;
			}

			$offers[] = $offer;

			// AggregateOffer may wrap individual offers.
			if ( ! empty( $offer['offers'] ) && is_array( $offer['offers'] ) ) {
				$nested = array_values( $offer['offers'] ) === $offer['offers'] ? $offer['offers'] : array( $offer['offers'] );
				foreach ( $nested as $nested_offer ) {
					if ( is_array( $nested_offer ) ) {
						$offers[] = $nested_offer;
					}
				}
			}
		}

		return $offers;
	}

	/**
	 * Check whether an offer availability value is a valid schema.org
	 * ItemAvailability (full URL or bare token).
	 *
	 * @param mixed $value Availability value.
	 * @return bool True if valid.
	 */
	private function is_valid_availability( $value ) {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return false;
		}

		$valid_tokens = array(
			'InStock',
			'OutOfStock',
			'PreOrder',
			'PreSale',
			'BackOrder',
			'Discontinued',
			'InStoreOnly',
			'LimitedAvailability',
			'OnlineOnly',
			'SoldOut',
			'MadeToOrder',
			'Reserved',
		);

		$value = trim( $value );

		// Full schema.org URL form.
		if ( preg_match( '#^https?://schema\.org/([A-Za-z]+)$#', $value, $matches ) ) {
			return in_array( $matches[1], $valid_tokens, true );
		}

		// Bare token form.
		return in_array( $value, $valid_tokens, true );
	}

	/**
	 * Check for internal @id references inside @graph structures that point
	 * to nodes not defined anywhere in the page's JSON-LD.
	 *
	 * Only same-site references (page host) and #fragment-style ids - the
	 * typical Yoast/Rank Math pattern - are flagged; cross-domain @id
	 * references are skipped since they may resolve externally.
	 *
	 * @param array  $schemas Extracted schemas.
	 * @param string $url     Page URL.
	 * @return array Issues found.
	 */
	private function check_broken_graph_refs( $schemas, $url ) {
		$issues = array();

		if ( empty( $schemas['blocks'] ) ) {
			return $issues;
		}

		$defined_ids = array();
		$references  = array();
		$has_graph   = false;

		foreach ( $schemas['blocks'] as $block ) {
			// Definitions may live in any block on the page.
			$this->collect_defined_ids( $block['data'], $defined_ids );

			// References are only checked within @graph blocks.
			if ( isset( $block['data']['@graph'] ) && is_array( $block['data']['@graph'] ) ) {
				$has_graph = true;
				$this->collect_id_references( $block['data']['@graph'], $references );
			}
		}

		if ( ! $has_graph || empty( $references ) ) {
			return $issues;
		}

		$page_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$broken    = array();

		foreach ( array_unique( $references ) as $ref ) {
			if ( isset( $defined_ids[ $ref ] ) ) {
				continue;
			}

			// Bare fragment style (#organization) is always internal.
			$is_internal = ( 0 === strpos( $ref, '#' ) );

			// Same-host absolute URLs (https://example.com/page/#org).
			if ( ! $is_internal && '' !== $page_host ) {
				$ref_host    = strtolower( (string) wp_parse_url( $ref, PHP_URL_HOST ) );
				$is_internal = ( $ref_host === $page_host );
			}

			if ( $is_internal ) {
				$broken[] = $ref;
			}
		}

		if ( ! empty( $broken ) ) {
			$issues[] = $this->create_issue(
				'schema_broken_graph_refs',
				$url,
				array(
					'broken_refs' => array_slice( $broken, 0, 5 ),
					'total'       => count( $broken ),
					'source'      => isset( $schemas['_source'] ) ? $schemas['_source'] : 'unknown',
				)
			);
		}

		return $issues;
	}

	/**
	 * Recursively collect @id values of nodes that DEFINE an entity (nodes
	 * carrying properties beyond a lone @id).
	 *
	 * @param mixed $node  Schema node.
	 * @param array $ids   Defined ids as keys (by reference).
	 * @param int   $depth Current recursion depth.
	 * @return void
	 */
	private function collect_defined_ids( $node, &$ids, $depth = 0 ) {
		if ( $depth > 10 || ! is_array( $node ) ) {
			return;
		}

		if ( isset( $node['@id'] ) && is_string( $node['@id'] ) ) {
			$keys = array_diff( array_keys( $node ), array( '@id', '_source' ) );

			// A node with @id plus at least one other property defines the entity.
			if ( ! empty( $keys ) ) {
				$ids[ $node['@id'] ] = true;
			}
		}

		foreach ( $node as $value ) {
			if ( is_array( $value ) ) {
				$this->collect_defined_ids( $value, $ids, $depth + 1 );
			}
		}
	}

	/**
	 * Recursively collect internal references: objects whose ONLY key is @id,
	 * used as property values ({"@id": "...#organization"}).
	 *
	 * @param mixed $node  Schema node.
	 * @param array $refs  Collected reference ids (by reference).
	 * @param int   $depth Current recursion depth.
	 * @return void
	 */
	private function collect_id_references( $node, &$refs, $depth = 0 ) {
		if ( $depth > 10 || ! is_array( $node ) ) {
			return;
		}

		$keys = array_keys( $node );

		if ( array( '@id' ) === $keys && is_string( $node['@id'] ) ) {
			$refs[] = $node['@id'];
			return;
		}

		foreach ( $node as $value ) {
			if ( is_array( $value ) ) {
				$this->collect_id_references( $value, $refs, $depth + 1 );
			}
		}
	}
}
