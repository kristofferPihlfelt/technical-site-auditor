<?php
/**
 * 404 Page Checker.
 *
 * Checks that 404 pages return correct status and have helpful content.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_404 class.
 *
 * Checks 404 page configuration (site-wide).
 */
class WTSA_Checker_404 extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return '404_page';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( '404 Page', 'technical-site-auditor' );
	}

	/**
	 * This is a site-wide checker.
	 *
	 * @return bool
	 */
	public function is_per_url() {
		return false;
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'404_returns_200'   => array(
				'title'       => __( '404 page returns wrong status', 'technical-site-auditor' ),
				'description' => __( '404 page should return HTTP 404 status, not 200. This is a soft 404.', 'technical-site-auditor' ),
				'why_matters' => __( 'Soft 404s (returning 200 OK for missing pages) waste crawl budget as Google keeps trying to index non-existent content. Google Search Console flags these as errors. It also confuses analytics and can inflate your indexed page count with worthless URLs.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check your 404.php template - it might have a plugin redirecting or showing content with 200 status. Ensure no redirect plugins are catching 404s. Test with: curl -I yoursite.com/random-nonexistent-page - should return HTTP 404.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'dev',
			),
			'404_no_navigation' => array(
				'title'       => __( '404 page missing navigation', 'technical-site-auditor' ),
				'description' => __( '404 page should have navigation to help users find content.', 'technical-site-auditor' ),
				'why_matters' => __( 'A 404 page without navigation is a dead end. Users who land on broken links will immediately leave (100% bounce rate). Good 404 pages with navigation can recover 10-20% of lost visitors by guiding them to valid content.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit your theme\'s 404.php file. Include your main navigation menu using wp_nav_menu(), add links to popular pages, and include your site header/footer. Consider adding suggested posts or a site search box.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'404_no_search'     => array(
				'title'       => __( '404 page missing search', 'technical-site-auditor' ),
				'description' => __( '404 page should have a search form to help users find content.', 'technical-site-auditor' ),
				'why_matters' => __( 'Users landing on 404 pages often typed a wrong URL or followed a broken link. A search form lets them quickly find what they were looking for instead of leaving. This simple addition can recover lost visitors and reduce bounce rate.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add <?php get_search_form(); ?> to your 404.php template. This displays WordPress\'s built-in search form. Place it prominently with a message like "Try searching for what you were looking for".', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run 404 page checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		// Generate a random non-existent URL.
		$test_url = home_url( '/tsa-nonexistent-page-test-' . wp_rand( 10000, 99999 ) . '/' );

		$response = wp_remote_get(
			$test_url,
			array(
				'timeout'     => 30,
				'redirection' => 0,
				'sslverify'   => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $issues;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );

		// Check 1: Status code should be 404.
		if ( 200 === $status_code ) {
			$issues[] = $this->create_issue(
				'404_returns_200',
				home_url( '/404/' ),
				array(
					'actual_status' => 200,
					'expected'      => 404,
					'note'          => 'Soft 404 detected - page returns 200 OK for non-existent URL',
				)
			);
		} elseif ( 404 !== $status_code && 410 !== $status_code ) {
			$issues[] = $this->create_issue(
				'404_returns_200',
				home_url( '/404/' ),
				array(
					'actual_status' => $status_code,
					'expected'      => 404,
					'note'          => 'Page returns ' . $status_code . ' instead of 404',
				)
			);
		}

		// Skip content checks if no body.
		if ( empty( $body ) ) {
			return $issues;
		}

		// Parse the HTML.
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( mb_convert_encoding( $body, 'HTML-ENTITIES', 'UTF-8' ), LIBXML_NOERROR );
		libxml_clear_errors();
		$xpath = new DOMXPath( $dom );

		// Check 2: Navigation links.
		$nav_elements = $xpath->query(
			'//nav//a | ' .
			'//*[contains(@class, "menu")]//a | ' .
			'//*[contains(@class, "navigation")]//a | ' .
			'//*[contains(@id, "menu")]//a | ' .
			'//header//a'
		);

		$min_nav_links = $this->threshold( 'min_404_nav_links', 3 );

		if ( $nav_elements->length < $min_nav_links ) {
			$issues[] = $this->create_issue(
				'404_no_navigation',
				home_url( '/404/' ),
				array(
					'nav_links_found' => $nav_elements->length,
					'minimum'         => $min_nav_links,
				)
			);
		}

		// Check 3: Search form.
		$search_forms = $xpath->query(
			'//form[contains(@action, "search")] | ' .
			'//form[contains(@class, "search")] | ' .
			'//form[contains(@role, "search")] | ' .
			'//input[@type="search"] | ' .
			'//*[contains(@class, "search-form")]'
		);

		if ( 0 === $search_forms->length ) {
			$issues[] = $this->create_issue(
				'404_no_search',
				home_url( '/404/' )
			);
		}

		return $issues;
	}
}
