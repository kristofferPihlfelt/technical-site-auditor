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
		$definitions = array(
			'404_returns_200'       => array(
				'title'       => __( 'Missing pages return 200 OK (soft 404)', 'technical-site-auditor' ),
				'description' => __( 'A request for a URL that does not exist returned HTTP 200 instead of 404, so search engines and tools cannot tell missing pages from real ones.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Test with curl -I https://yoursite.com/this-page-does-not-exist/ and note the status. WordPress itself answers 404 for unknown URLs, so something overrides it. Common causes: a "redirect/serve all 404s" option in an SEO or redirect plugin, a maintenance or coming-soon plugin, a page builder 404 template that calls status_header( 200 ), or a theme 404.php that loads a normal page. Deactivate candidates one at a time (or use the Health Check & Troubleshooting plugin) until the test returns 404, then fix that setting or template. In a custom 404.php never call status_header( 200 ); WordPress has already sent 404.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'dev',
			),
			'404_template_error'    => array(
				'title'       => __( '404 page fails with a server error', 'technical-site-auditor' ),
				'description' => __( 'A request for a URL that does not exist returned a 5xx server error instead of the 404 page, so the 404 template itself is broken.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open a non-existent URL on your site in a browser and check the PHP error log (wp-content/debug.log with WP_DEBUG_LOG enabled, or your host\'s error log) for the fatal error it causes. The culprit is usually the theme\'s 404.php or 404 block template, or a plugin hooked into the 404 request. Switch temporarily to a default theme to confirm, then fix or update the theme or plugin that fails.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'dev',
			),
			'404_redirects_instead' => array(
				'title'       => __( 'Non-existent URLs redirect instead of returning 404', 'technical-site-auditor' ),
				'description' => __( 'A request for a URL that does not exist returned a redirect instead of HTTP 404.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Find what catches unknown URLs: a redirect plugin with a "redirect all 404s to the homepage" option (Redirection, Rank Math, All in One SEO and several 404-specific plugins offer one), a snippet in the theme hooking template_redirect, or a server or CDN rewrite rule. Turn that behaviour off so missing URLs return HTTP 404 again, then add individual redirects only for URLs that really moved. Verify with curl -I https://yoursite.com/this-page-does-not-exist/ - it should return HTTP 404.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'404_no_navigation'     => array(
				'title'       => __( 'No navigation detected on 404 page', 'technical-site-auditor' ),
				'description' => __( 'Few or no navigation links were detected on the 404 page. Menus rendered only by JavaScript are not detected by this check.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Block themes: go to Appearance → Editor → Templates → Page: 404 and make sure the template includes the Header template part (with a Navigation block) and the Footer; add a few links to popular pages if you like. Classic themes: edit 404.php in a child theme and make sure it calls get_header() and get_footer(), or add wp_nav_menu( array( \'theme_location\' => \'primary\' ) ) where the menu should appear (the location name depends on the theme).', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'404_no_search'         => array(
				'title'       => __( '404 page missing search', 'technical-site-auditor' ),
				'description' => __( 'No search form was found on the 404 page. A search box helps visitors who followed a broken link find what they were looking for.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Block themes: go to Appearance → Editor → Templates → Page: 404 and add a Search block below the message. Classic themes: in a child theme\'s 404.php add <?php get_search_form(); ?> where the form should appear, with a short line such as "Try searching for what you were looking for".', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			// 3.4: from the 404 log (WTSA_404_Monitor), see check_site_wide().
			'four_oh_four_hits'     => array(
				'title'       => __( 'Visitors are landing on pages that do not exist (404)', 'technical-site-auditor' ),
				'description' => __( 'Real visits to this site were answered with "404 Not Found". The addresses listed were each requested at least 3 times by at least 2 different visitors; requests from bots, security scanners and logged-in editors are not counted.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'For each address decide what the visitor was looking for. If the page moved or was renamed, add a 301 redirect from the old address to the page that replaced it (a redirect plugin or the redirect manager of your SEO plugin does this). If the address is wrong in a link on your own site, correct the link. If the content is gone for good and nothing replaces it, leave the 404: it is the honest answer. Do not redirect everything to the home page. The log can be switched off under Settings → Advanced.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
		);

		

		return $definitions;
	}

	/**
	 * Site fact (3.4): 404s on real visits, from the 404 log.
	 *
	 * Reports the addresses that answered 404 to at least
	 * WTSA_404_Monitor::MIN_HUMAN_HITS requests classified human, from at
	 * least MIN_VISITORS distinct visitors, and were requested since the
	 * previous completed scan. The window is never shorter than 7 days:
	 * with the bare "since the last scan" rule a second scan an hour later
	 * would find the log quiet and report the problem as gone.
	 *
	 * Known false positive ruled out: probe traffic. The log itself drops
	 * script, dotfile, wp-content/wp-admin/wp-login and scanner paths before
	 * writing, and only hits with a browser user agent count towards the
	 * thresholds (bots are logged, not counted).
	 *
	 * Two database queries, no network request.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues.
	 */
	public function check_site_wide( $context ) {
		if ( ! class_exists( 'WTSA_404_Monitor' ) || ! WTSA_404_Monitor::is_enabled() || ! WTSA_404_Monitor::table_ready() || ! WTSA_404_Monitor::table_exists() ) {
			return array();
		}

		$args = array(
			'reported' => true,
			'since'    => $this->four_oh_four_window_start( is_array( $context ) && ! empty( $context['scan_id'] ) ? (int) $context['scan_id'] : 0 ),
		);

		$total = WTSA_404_Monitor::count_rows( $args );

		if ( $total < 1 ) {
			return array();
		}

		$items = array();

		foreach ( WTSA_404_Monitor::get_rows( $args + array( 'limit' => 20 ) ) as $row ) {
			$items[] = array(
				'label' => sprintf(
					/* translators: 1: address (path), 2: number of visits */
					_n( '%1$s (%2$d visit)', '%1$s (%2$d visits)', (int) $row['human_hits'], 'technical-site-auditor' ),
					WTSA_404_Monitor::display_path( $row['path'] ),
					(int) $row['human_hits']
				),
				'url'   => WTSA_404_Monitor::url_for( $row['path'] ),
				'path'  => (string) $row['path'],
				'hits'  => (int) $row['human_hits'],
			);
		}

		return array(
			$this->create_issue(
				'four_oh_four_hits',
				home_url(),
				array(
					'count' => $total,
					'items' => $items,
				)
			),
		);
	}

	/**
	 * Start of the window four_oh_four_hits looks at, as a UTC datetime:
	 * the previous completed scan, but at least 7 days back.
	 *
	 * @param int $scan_id The running scan (0 when unknown).
	 * @return string UTC "Y-m-d H:i:s".
	 */
	private function four_oh_four_window_start( $scan_id ) {
		global $wpdb;

		$floor = time() - 7 * DAY_IN_SECONDS;
		$table = $wpdb->prefix . 'wtsa_scans';

		if ( $scan_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$completed = $wpdb->get_var( $wpdb->prepare( "SELECT completed_at FROM {$table} WHERE status = %s AND id < %d ORDER BY id DESC LIMIT 1", 'completed', $scan_id ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$completed = $wpdb->get_var( $wpdb->prepare( "SELECT completed_at FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT 1", 'completed' ) );
		}

		if ( ! $completed ) {
			// First scan: everything the log holds (30 days at most).
			return gmdate( 'Y-m-d H:i:s', time() - WTSA_404_Monitor::RETENTION_DAYS * DAY_IN_SECONDS - DAY_IN_SECONDS );
		}

		// Scan times are stored in site time; the log is UTC.
		$previous = strtotime( get_gmt_from_date( (string) $completed ) . ' UTC' );

		return gmdate( 'Y-m-d H:i:s', $previous ? min( $previous, $floor ) : $floor );
	}

	/**
	 * Run 404 page checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		// The shared site-wide time budget is used up: skip rather than make
		// the first batch time out.
		if ( is_array( $context ) && ! empty( $context['deadline'] ) && time() > (int) $context['deadline'] ) {
			return $issues;
		}

		// Generate a random non-existent URL.
		//
		// The trailing slash has to match the site's permalink structure. A
		// site whose permalinks do not end in a slash canonicalises the slashed
		// form with a 301, and asking for the slashed URL with redirection => 0
		// then sees that redirect instead of the 404 one hop later - reported
		// as "404 redirects instead of returning 404" on a site that is behaving
		// perfectly correctly.
		$permalink_structure = (string) get_option( 'permalink_structure' );
		$slug                = 'tsa-nonexistent-page-test-' . wp_rand( 10000, 99999 );
		$trailing            = ( '' === $permalink_structure || '/' === substr( $permalink_structure, -1 ) ) ? '/' : '';
		$test_url            = home_url( '/' . $slug . $trailing );

		$response = wp_remote_get(
			$test_url,
			array(
				'timeout'             => $this->probe_timeout( $context ),
				'redirection'         => 0,
				'sslverify'           => false,
				'limit_response_size' => 512 * 1024,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $issues;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );

		// Check 1: Status code should be 404.
		if ( 200 === $status_code ) {
			$issues[] = $this->create_issue(
				'404_returns_200',
				home_url(),
				array(
					'tested_url'    => $test_url,
					'actual_status' => 200,
					'expected'      => 404,
					'note'          => __( 'Soft 404 detected - page returns 200 OK for non-existent URL', 'technical-site-auditor' ),
				)
			);
		} elseif ( $status_code >= 300 && $status_code < 400 ) {
			// A redirect for an unknown URL is its own finding, not a 200-style
			// soft 404: the status is technically valid, but the behaviour hides
			// broken links. Reported under its own issue type.
			$location = wp_remote_retrieve_header( $response, 'location' );

			if ( is_array( $location ) ) {
				$location = end( $location );
			}

			$details = array(
				'tested_url'    => $test_url,
				'actual_status' => $status_code,
				'expected'      => 404,
				'note'          => sprintf(
					/* translators: %d: HTTP status code. */
					__( 'Page returns a %d redirect instead of 404', 'technical-site-auditor' ),
					$status_code
				),
			);

			if ( is_string( $location ) && '' !== $location ) {
				$details['redirects_to'] = $location;
			}

			$issues[] = $this->create_issue(
				'404_redirects_instead',
				home_url(),
				$details
			);

			// The body of a redirect response is not the 404 template, so the
			// navigation/search checks below would describe the wrong document.
			return $issues;
		} elseif ( 500 === $status_code || 501 === $status_code ) {
			// The 404 template itself crashes. Not a soft 404.
			$issues[] = $this->create_issue(
				'404_template_error',
				home_url(),
				array(
					'tested_url'    => $test_url,
					'actual_status' => $status_code,
					'expected'      => 404,
				)
			);

			return $issues;
		} elseif ( 404 !== $status_code && 410 !== $status_code ) {
			// 401/403/429 (password protection, WAF or bot challenge against
			// the loopback request), 503 (maintenance / coming-soon mode) and
			// other codes say nothing about the 404 template: inconclusive.
			return $issues;
		}

		// Skip content checks if no body.
		if ( empty( $body ) ) {
			return $issues;
		}

		// Parse the HTML.
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $body, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT );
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
				home_url(),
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
				home_url()
			);
		}

		return $issues;
	}

	/**
	 * Timeout for the 404 probe, bounded by the shared site-wide deadline.
	 *
	 * @param array $context Site-wide context.
	 * @return int Seconds (at least 3, at most 10).
	 */
	private function probe_timeout( $context ) {
		$timeout = 10;

		if ( is_array( $context ) && ! empty( $context['deadline'] ) ) {
			$timeout = min( $timeout, (int) $context['deadline'] - time() );
		}

		return max( 3, $timeout );
	}
}
